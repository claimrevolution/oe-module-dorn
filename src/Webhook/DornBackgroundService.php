<?php

/**
 * The module's OpenEMR background service (design 2026-11-30, "Module" 4), every 5 minutes:
 *  - finishes mod_dorn_inbox rows nothing handled yet (no fastcgi_finish_request, a crash, a retry that is due);
 *  - with auto-import on, imports results ReadyItems lists that no push delivered, so auto-import works without a webhook;
 *  - while no webhook is connected, updates orders whose DORN status ReadyItems says changed, as an order status push would.
 *
 * It is a plain function in background_service.php (FUNCTION) because OpenEMR 7.x and 8.0.x call background services with
 * function_exists() and $name(); only master also takes "Class::method". REQUIRE_ONCE is relative to OpenEMR's root on every line.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @author    Brad Sharp <brad.sharp@claimrev.com>
 * @copyright Copyright (c) 2026 Brad Sharp <brad.sharp@claimrev.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn\Webhook;

use OpenEMR\Common\Database\QueryUtils;
use OpenEMR\Modules\Dorn\ConnectorApi;
use OpenEMR\Modules\Dorn\DornSchema;
use OpenEMR\Modules\Dorn\DornSettings;
use OpenEMR\Modules\Dorn\ZitadelKeyStore;

final class DornBackgroundService
{
    /** background_services.name is varchar(31). */
    public const NAME = 'DORN_Results';
    public const TITLE = 'DORN lab results and notifications';
    public const FUNCTION = 'oe_module_dorn_background_service';
    public const INTERVAL_MINUTES = 5;
    /** Stop starting new work after this long, so a run ends before the next one is due. */
    public const BUDGET_SECONDS = 240;
    public const INBOX_BATCH = 20;
    public const SWEEP_BATCH = 10;
    public const ORDER_BATCH = 20;

    private const CURSOR_FORMAT = 'Y-m-d\TH:i:s.u\Z';

    /** background_services.require_once: relative to OpenEMR's root, which 7.x/8.0.x prefix with fileroot and master resolves safely. */
    public static function requireOncePath(string $moduleDirectory): string
    {
        return '/interface/modules/custom_modules/' . $moduleDirectory . '/background_service.php';
    }

    /** Adds the service, on, when it is missing; an existing row (and its on/off state) is left alone. */
    public static function register(string $moduleDirectory): void
    {
        QueryUtils::sqlStatementThrowException(
            "INSERT IGNORE INTO `background_services` (`name`, `title`, `active`, `running`, `next_run`, `execute_interval`, `function`, `require_once`, `sort_order`) "
            . "VALUES (?, ?, 1, 0, NOW(), ?, ?, ?, 100)",
            [self::NAME, self::TITLE, self::INTERVAL_MINUTES, self::FUNCTION, self::requireOncePath($moduleDirectory)]
        );
    }

    public static function run(): void
    {
        $deadline = time() + self::BUDGET_SECONDS;
        if (!DornSchema::ensure() || ZitadelKeyStore::getKeyInfo() === null) {
            return;
        }
        // InboxProcessor imports as the notice user (WebhookSettings::noticeUserId() / noticeUser()), as notify.php does.
        $processor = new InboxProcessor();
        foreach (DornInbox::dueIds(self::INBOX_BATCH) as $id) {
            if (time() >= $deadline) {
                return;
            }
            $processor->processId($id);
        }
        if (time() >= $deadline) {
            return;
        }

        $ready = ConnectorApi::getReadyItems();
        if ($ready->available) {
            // importMode() is "only notify" until an admin turned notifications on or saved a mode: nothing is imported before.
            if (WebhookSettings::importMode() === InboxDecision::MODE_AUTO) {
                $guids = $ready->resultGuids();
                $new = array_slice(array_values(array_diff($guids, DornInbox::knownResultGuids($guids))), 0, self::SWEEP_BATCH);
                foreach ($new as $guid) {
                    if (time() >= $deadline) {
                        return;
                    }
                    $id = DornInbox::add(WebhookPush::TYPE_RESULT, $guid, null, DornInbox::SOURCE_SWEEP);
                    if ($id > 0) {
                        $processor->processId($id);
                    }
                }
            }
            if (time() < $deadline) {
                self::sweepOrders($ready, $processor, $deadline);
            }
        }
        DornInbox::purge();
    }

    /**
     * The order status changes from ReadyItems not swept yet, oldest first, at most $limit (orders sharing the last one's time
     * stay in the batch, so the cursor never splits them). Orders whose number isn't an OpenEMR procedure_order_id are passed
     * over, and orders without a readable time are ignored. The cursor is the newest time taken, in UTC.
     *
     * Pure, so it is unit-tested.
     *
     * @param list<array{orderGuid: string, originalOrderNumber: string, status: string, statusUpdatedUtc: string}> $orders
     * @return array{orders: list<array{orderGuid: string, originalOrderNumber: string, status: string, statusUpdatedUtc: string}>, cursor: ?string}
     */
    public static function ordersToSweep(array $orders, ?string $cursor, int $limit): array
    {
        $after = $cursor !== null ? self::utc($cursor) : null;
        $dated = [];
        foreach ($orders as $order) {
            $at = self::utc((string) ($order['statusUpdatedUtc'] ?? ''));
            if ($at !== null && ($after === null || $at > $after)) {
                $dated[] = ['at' => $at, 'order' => $order];
            }
        }
        usort($dated, fn(array $a, array $b): int => $a['at'] <=> $b['at']);

        $taken = [];
        $newest = $after;
        foreach ($dated as $item) {
            if (count($taken) >= max(1, $limit) && $item['at'] > $newest) {
                break;
            }
            $taken[] = $item['order'];
            $newest = $item['at'];
        }
        return [
            'orders' => array_values(array_filter($taken, fn(array $o): bool => ctype_digit((string) ($o['originalOrderNumber'] ?? '')))),
            'cursor' => $newest?->format(self::CURSOR_FORMAT),
        ];
    }

    /**
     * A site whose webhook is connected gets order status pushes, and sweeping would only repeat them (and their notices), so
     * then the cursor just moves on. Otherwise each change becomes an order status row, handled exactly like a push.
     */
    private static function sweepOrders(ReadyItems $ready, InboxProcessor $processor, int $deadline): void
    {
        $swept = DornSettings::get(DornSettings::ORDERS_SWEPT_UNTIL);
        $sweep = self::ordersToSweep($ready->orders, $swept, self::ORDER_BATCH);
        if ($sweep['cursor'] === null || $sweep['cursor'] === $swept) {
            return;
        }
        $pushesArrive = $sweep['orders'] !== [] && WebhookSettings::hasSecret()
            && WebhookStatus::fromResponse(ConnectorApi::getWebhook(), true)->state === WebhookStatus::CONNECTED;
        if (!$pushesArrive) {
            foreach ($sweep['orders'] as $order) {
                if (time() >= $deadline) {
                    // The cursor stays put and the next run takes this batch again; an update never moves an order backwards.
                    return;
                }
                $id = DornInbox::add(WebhookPush::TYPE_ORDER_STATUS, $order['orderGuid'], $order['originalOrderNumber'], DornInbox::SOURCE_SWEEP);
                if ($id > 0) {
                    $processor->processId($id);
                }
            }
        }
        DornSettings::set(DornSettings::ORDERS_SWEPT_UNTIL, $sweep['cursor']);
    }

    private static function utc(string $value): ?\DateTimeImmutable
    {
        if (trim($value) === '') {
            return null;
        }
        try {
            return (new \DateTimeImmutable($value, new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone('UTC'));
        } catch (\Exception) {
            return null;
        }
    }
}
