<?php

/**
 * Handles one mod_dorn_inbox row (design 2026-11-30, "Module" 1, "Per type"), from notify.php after its response or from the
 * background service. What to do comes from InboxDecision; this class does the OpenEMR and Labs API work.
 *
 * The mode is WebhookSettings::importMode(): until an admin has turned notifications on or saved an import mode, it is
 * "only notify", so nothing is imported automatically before then.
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
use OpenEMR\Modules\Dorn\DisplayHelper;
use OpenEMR\Modules\Dorn\DornSettings;
use OpenEMR\Modules\Dorn\ReceiveHl7Results;

final class InboxProcessor
{
    public function processId(int $id): void
    {
        $row = DornInbox::claim($id);
        if ($row === null) {
            return;
        }
        $attempts = (int) $row['attempts'] + 1;
        try {
            match (InboxDecision::forPush((string) $row['type'], WebhookSettings::importMode())) {
                InboxDecision::IMPORT => $this->importResult($id, (string) $row['guid'], $attempts),
                InboxDecision::MARK_READY => $this->markReady($id),
                InboxDecision::UPDATE_ORDER => $this->updateOrder($id, (string) $row['guid'], (string) ($row['order_number'] ?? ''), $attempts),
                InboxDecision::FLAG_COMPENDIUM => $this->flagCompendium($id, (string) $row['guid']),
                default => DornInbox::finish($id, InboxDecision::STATE_DONE, null),
            };
        } catch (\Throwable $e) {
            error_log('DORN module: inbox row ' . $id . ' failed: ' . $e->getMessage());
            if (InboxDecision::afterError($attempts) === InboxDecision::RETRY) {
                DornInbox::retry($id, $e->getMessage(), InboxDecision::retryDelayMinutes($attempts));
            } else {
                DornInbox::finish($id, InboxDecision::STATE_FAILED, $e->getMessage());
            }
        }
    }

    /**
     * Auto-import: the same path as Retrieve Results, which acks only once the result is filed. There is no login here, so it
     * runs as the notice user (the admin who turned notifications on, else admin): they own the documents it files.
     */
    private function importResult(int $id, string $resultGuid, int $attempts): void
    {
        $models = (new ReceiveHl7Results())
            ->runAs(WebhookSettings::noticeUserId(), WebhookSettings::noticeUser())
            ->receiveResults($resultGuid, false);
        $parts = [];
        $messages = [];
        foreach ($models as $model) {
            $parts[] = ['success' => !empty($model->isSuccess), 'fetchFailed' => !empty($model->fetchFailed)];
            if (empty($model->isSuccess) && trim((string) ($model->message ?? '')) !== '') {
                $messages[] = trim((string) $model->message);
            }
        }
        $message = implode('; ', $messages);
        $outcome = InboxDecision::resultOutcome($parts, $attempts);
        if ($outcome === InboxDecision::DONE) {
            DornInbox::finish($id, InboxDecision::STATE_DONE, null);
            return;
        }
        if ($outcome === InboxDecision::RETRY) {
            DornInbox::retry($id, $message, InboxDecision::retryDelayMinutes($attempts));
            return;
        }
        DornInbox::finish($id, InboxDecision::STATE_FAILED, $message);
        DornNotices::raise(0, xl('DORN lab results could not be imported automatically. They are still pending at the lab: open DORN Lab Integration > Results, fix the problem and click Retrieve Results.')
            . ($message !== '' ? ' ' . $message : ''));
    }

    /** "Only notify me". */
    private function markReady(int $id): void
    {
        DornInbox::finish($id, InboxDecision::STATE_READY, null);
        DornNotices::raise(0, xl('New DORN lab results are ready. Open DORN Lab Integration > Results to review and import them.'));
    }

    private function updateOrder(int $id, string $orderGuid, string $orderNumber, int $attempts): void
    {
        // The order number is OpenEMR's procedure_order_id; only an order sent to a DORN lab is touched.
        $order = ctype_digit($orderNumber) ? QueryUtils::querySingleRow(
            "SELECT po.procedure_order_id, po.patient_id, po.order_status FROM procedure_order po "
            . "INNER JOIN mod_dorn_routes r ON r.ppid = po.lab_id WHERE po.procedure_order_id = ? LIMIT 1",
            [(int) $orderNumber]
        ) : null;
        if (!is_array($order)) {
            DornInbox::finish($id, InboxDecision::STATE_DONE, 'No DORN order ' . $orderNumber . ' in this OpenEMR.');
            return;
        }

        $split = DisplayHelper::splitErrorRows(ConnectorApi::searchOrderStatus($orderNumber, '', '', ''));
        $status = self::matchingStatus($split['rows'], $orderGuid);
        if ($status === null) {
            $error = $split['errors'] !== [] ? implode('; ', $split['errors']) : 'The Labs API returned no status for order ' . $orderNumber . '.';
            if (InboxDecision::afterError($attempts) === InboxDecision::RETRY) {
                DornInbox::retry($id, $error, InboxDecision::retryDelayMinutes($attempts));
            } else {
                DornInbox::finish($id, InboxDecision::STATE_FAILED, $error);
            }
            return;
        }

        $decision = OrderStatusMap::decide((string) ($status->orderStatusShortKeyCode ?? ''), (string) ($order['order_status'] ?? ''));
        if ($decision['status'] !== null) {
            QueryUtils::sqlStatementThrowException(
                "UPDATE procedure_order SET order_status = ? WHERE procedure_order_id = ?",
                [$decision['status'], (int) $order['procedure_order_id']]
            );
        }
        if ($decision['rejected']) {
            DornNotices::raise(
                (int) $order['patient_id'],
                xl('The lab did not accept DORN order') . ' ' . $orderNumber . ': '
                    . trim((string) ($status->orderStatusLong ?? '') . ' ' . (string) ($status->orderStatusDescrption ?? ''))
            );
        }
        DornInbox::finish($id, InboxDecision::STATE_DONE, null);
    }

    /** Never installs: Lab Setup shows "New compendium available" and staff click Install. */
    private function flagCompendium(int $id, string $labGuid): void
    {
        DornSettings::set(DornSettings::COMPENDIUM_AVAILABLE_PREFIX . $labGuid, gmdate('Y-m-d H:i:s'));
        DornInbox::finish($id, InboxDecision::STATE_DONE, null);
    }

    /**
     * The status row for the pushed order guid, else the first one SearchOrderStatus returned for the order number.
     *
     * @param array<int, mixed> $rows
     */
    private static function matchingStatus(array $rows, string $orderGuid): ?object
    {
        $first = null;
        foreach ($rows as $row) {
            if (!is_object($row)) {
                continue;
            }
            if (WebhookGuid::normalize($row->orderGuid ?? null) === $orderGuid) {
                return $row;
            }
            $first ??= $row;
        }
        return $first;
    }
}
