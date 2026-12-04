<?php

/**
 * Handles one mod_dorn_inbox row (design 2026-11-30, "Module" 1, "Per type"), from notify.php after its response or from the
 * background service. What to do comes from InboxDecision; this class does the OpenEMR and Labs API work.
 *
 * The mode is WebhookSettings::importMode(): until an admin has turned notifications on or saved an import mode, it is
 * "only notify", so nothing is imported automatically before then.
 *
 * A result is never filed twice: an import that threw, or whose run died holding the row, is failed with a notice rather
 * than tried again, since part of it may be in the chart. Only "nothing came back from the Labs API" retries an import.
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
    /** Raised when an import may have filed part of a result: a person has to look before it is retrieved again. */
    public const INTERRUPTED_NOTICE = "An automatic import of a lab result was interrupted; check the patient's chart before retrieving it again.";

    public function processId(int $id): void
    {
        $row = DornInbox::claim($id);
        if ($row === null) {
            return;
        }
        $token = (string) $row['claim_token'];
        // claim() has counted this try.
        $attempts = (int) $row['attempts'];
        $type = (string) $row['type'];

        $onClaim = InboxDecision::onClaim($type, !empty($row['interrupted']), $attempts);
        if ($onClaim === InboxDecision::INTERRUPTED) {
            DornInbox::finish($id, $token, InboxDecision::STATE_FAILED, 'The previous automatic import stopped before it finished.');
            DornNotices::raise(0, xl(self::INTERRUPTED_NOTICE));
            return;
        }
        if ($onClaim === InboxDecision::FAILED) {
            $lastError = trim((string) ($row['last_error'] ?? ''));
            DornInbox::finish($id, $token, InboxDecision::STATE_FAILED, $lastError !== '' ? $lastError : 'Stopped before it finished, on its last try.');
            return;
        }

        $action = InboxDecision::forPush($type, WebhookSettings::importMode());
        try {
            match ($action) {
                InboxDecision::IMPORT => $this->importResult($id, $token, (string) $row['guid'], $attempts),
                InboxDecision::MARK_READY => $this->markReady($id, $token),
                InboxDecision::UPDATE_ORDER => $this->updateOrder($id, $token, (string) $row['guid'], (string) ($row['order_number'] ?? ''), $attempts),
                InboxDecision::FLAG_COMPENDIUM => $this->flagCompendium($id, $token, (string) $row['guid']),
                default => DornInbox::finish($id, $token, InboxDecision::STATE_DONE, null),
            };
        } catch (\Throwable $e) {
            error_log('DORN module: inbox row ' . $id . ' failed: ' . $e->getMessage());
            if (InboxDecision::afterException($action, $attempts) === InboxDecision::RETRY) {
                DornInbox::retry($id, $token, $e->getMessage(), InboxDecision::retryDelayMinutes($attempts));
                return;
            }
            DornInbox::finish($id, $token, InboxDecision::STATE_FAILED, $e->getMessage());
            if ($action === InboxDecision::IMPORT) {
                DornNotices::raise(0, xl(self::INTERRUPTED_NOTICE));
            }
        }
    }

    /**
     * Auto-import: the same path as Retrieve Results, which acks only once the result is filed. There is no login here, so it
     * runs as the notice user (the admin who turned notifications on, else admin): they own the documents it files. The lease
     * is renewed before each part of a split result.
     */
    private function importResult(int $id, string $token, string $resultGuid, int $attempts): void
    {
        $models = (new ReceiveHl7Results())
            ->runAs(WebhookSettings::noticeUserId(), WebhookSettings::noticeUser())
            ->beforeEachPart(fn() => DornInbox::renew($id, $token))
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
            DornInbox::finish($id, $token, InboxDecision::STATE_DONE, null);
            return;
        }
        if ($outcome === InboxDecision::RETRY) {
            DornInbox::retry($id, $token, $message, InboxDecision::retryDelayMinutes($attempts));
            return;
        }
        DornInbox::finish($id, $token, InboxDecision::STATE_FAILED, $message);
        DornNotices::raise(0, xl('DORN lab results could not be imported automatically. They are still pending at the lab: open DORN Lab Integration > Results, fix the problem and click Retrieve Results.')
            . ($message !== '' ? ' ' . $message : ''));
    }

    /** "Only notify me". */
    private function markReady(int $id, string $token): void
    {
        DornInbox::finish($id, $token, InboxDecision::STATE_READY, null);
        DornNotices::raise(0, xl('New DORN lab results are ready. Open DORN Lab Integration > Results to review and import them.'));
    }

    private function updateOrder(int $id, string $token, string $orderGuid, string $orderNumber, int $attempts): void
    {
        // The order number is OpenEMR's procedure_order_id. Only an order sent to a DORN lab is touched, and only by a status
        // from the lab of a route whose ppid is the order's lab_id.
        $orderRows = ctype_digit($orderNumber) ? QueryUtils::fetchRecords(
            "SELECT po.procedure_order_id, po.patient_id, po.order_status, r.lab_guid FROM procedure_order po "
            . "INNER JOIN mod_dorn_routes r ON r.ppid = po.lab_id WHERE po.procedure_order_id = ?",
            [(int) $orderNumber]
        ) : [];
        if ($orderRows === []) {
            DornInbox::finish($id, $token, InboxDecision::STATE_DONE, 'No DORN order ' . $orderNumber . ' in this OpenEMR.');
            return;
        }
        $order = $orderRows[0];
        $routeLabGuids = array_map(fn(array $route): string => (string) ($route['lab_guid'] ?? ''), $orderRows);

        $response = ConnectorApi::searchOrderStatus($orderNumber, '', '', '');
        $split = DisplayHelper::splitErrorRows($response);
        $fetchFailed = $response === '' || $response === null || $response === false
            || ($split['rows'] === [] && $split['errors'] !== []);
        if ($fetchFailed) {
            $error = $split['errors'] !== [] ? implode('; ', $split['errors']) : 'The Labs API could not be reached for order ' . $orderNumber . '.';
            if (InboxDecision::afterError($attempts) === InboxDecision::RETRY) {
                DornInbox::retry($id, $token, $error, InboxDecision::retryDelayMinutes($attempts));
            } else {
                DornInbox::finish($id, $token, InboxDecision::STATE_FAILED, $error);
            }
            return;
        }
        $status = OrderStatusMap::pickStatus($split['rows'], $orderGuid, $routeLabGuids);
        if ($status === null) {
            DornInbox::finish($id, $token, InboxDecision::STATE_DONE, 'The Labs API has no status for this order from its lab; nothing was changed.');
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
        DornInbox::finish($id, $token, InboxDecision::STATE_DONE, null);
    }

    /** Never installs: Lab Setup shows "New compendium available" and staff click Install. */
    private function flagCompendium(int $id, string $token, string $labGuid): void
    {
        DornSettings::set(DornSettings::COMPENDIUM_AVAILABLE_PREFIX . $labGuid, gmdate('Y-m-d H:i:s'));
        DornInbox::finish($id, $token, InboxDecision::STATE_DONE, null);
    }
}
