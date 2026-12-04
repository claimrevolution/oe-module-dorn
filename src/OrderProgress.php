<?php

/**
 * Moves an OpenEMR order's status (procedure_order.order_status, list ord_status) forward as DORN work happens:
 *  - a successful send moves a pending (or blank) order to routed;
 *  - once every test on the order has a final or corrected report, the order is complete.
 * Nothing moves an order backwards, and a complete or canceled order is never changed. The same rules as the
 * notification path (Webhook\OrderStatusMap).
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @author    Brad Sharp <brad.sharp@claimrev.com>
 * @copyright Copyright (c) 2026 Brad Sharp <brad.sharp@claimrev.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn;

final class OrderProgress
{
    /** Report statuses (ReceiveHl7Results::rhl7ReportStatus) that finish a test. */
    public const FINISHED_REPORTS = ['final', 'correct'];

    /** Statuses nothing here changes. */
    private const SETTLED = ['complete', 'canceled'];

    /** The status after a successful send, or null to leave it. */
    public static function afterSend(string $current): ?string
    {
        return in_array(strtolower(trim($current)), ['', 'pending'], true) ? 'routed' : null;
    }

    /** The status once results are filed, or null to leave it: complete when every one of the order's tests is finished. */
    public static function afterResults(string $current, int $tests, int $finishedTests): ?string
    {
        if ($tests < 1 || $finishedTests < $tests || in_array(strtolower(trim($current)), self::SETTLED, true)) {
            return null;
        }
        return 'complete';
    }

    public static function markSent(int $orderId): void
    {
        self::apply($orderId, static fn(string $current): ?string => self::afterSend($current));
    }

    public static function markIfComplete(int $orderId): void
    {
        $tests = (int) (sqlQuery(
            "SELECT COUNT(*) AS n FROM procedure_order_code WHERE procedure_order_id = ?",
            [$orderId]
        )['n'] ?? 0);
        $placeholders = implode(',', array_fill(0, count(self::FINISHED_REPORTS), '?'));
        $finished = (int) (sqlQuery(
            "SELECT COUNT(DISTINCT pc.procedure_order_seq) AS n FROM procedure_order_code pc " .
            "JOIN procedure_report pr ON pr.procedure_order_id = pc.procedure_order_id " .
            "AND pr.procedure_order_seq = pc.procedure_order_seq AND pr.report_status IN ($placeholders) " .
            "WHERE pc.procedure_order_id = ?",
            array_merge(self::FINISHED_REPORTS, [$orderId])
        )['n'] ?? 0);
        self::apply($orderId, static fn(string $current): ?string => self::afterResults($current, $tests, $finished));
    }

    /**
     * Writes the new status only if the order still has the status it was decided from, so a change made meanwhile
     * (staff canceling it, say) is never overwritten. A failure is logged and never stops the send or import.
     *
     * @param callable(string): ?string $decide
     */
    private static function apply(int $orderId, callable $decide): void
    {
        try {
            $row = sqlQuery("SELECT order_status FROM procedure_order WHERE procedure_order_id = ?", [$orderId]);
            if (empty($row)) {
                return;
            }
            $current = (string) ($row['order_status'] ?? '');
            $next = $decide($current);
            if ($next === null || $next === $current) {
                return;
            }
            sqlStatement(
                "UPDATE procedure_order SET order_status = ? WHERE procedure_order_id = ? AND IFNULL(order_status, '') = ?",
                [$next, $orderId, $current]
            );
        } catch (\Throwable $e) {
            error_log('DORN: could not update the status of order ' . $orderId . ': ' . $e->getMessage());
        }
    }
}
