<?php

/**
 * What a DORN order status (OrderStatusViewModel.orderStatusShortKeyCode, the dorn_order_status short keys) does to the
 * OpenEMR order (procedure_order.order_status, list ord_status: pending, routed, complete, canceled):
 *  - any status that shows the order reached DORN moves a pending (or blank) order to routed;
 *  - a lab's nack (NackOrderRetrieved) or a DORN Error is a rejection: the status stays and a notice is raised;
 *  - a complete or canceled order is never changed, and nothing moves an order backwards.
 *
 * Pure, so it is unit-tested.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @author    Brad Sharp <brad.sharp@claimrev.com>
 * @copyright Copyright (c) 2026 Brad Sharp <brad.sharp@claimrev.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn\Webhook;

final class OrderStatusMap
{
    private const REACHED_DORN = [
        'orderreceived', 'orderqueued', 'orderretrieved', 'ackorderretrieved', 'resultreceived', 'resultqueued',
        'resultretrieved', 'ackresultretrieved', 'nackresultretrieved', 'resulttimedout',
    ];
    private const REJECTED = ['nackorderretrieved', 'error'];
    private const NOT_ROUTED_YET = ['', 'pending'];

    /** @return array{status: ?string, rejected: bool} the new order_status (null: leave it) and whether to raise a notice */
    public static function decide(string $dornStatus, string $currentStatus): array
    {
        $dorn = strtolower(trim($dornStatus));
        if (in_array($dorn, self::REJECTED, true)) {
            return ['status' => null, 'rejected' => true];
        }
        if (in_array($dorn, self::REACHED_DORN, true) && in_array(strtolower(trim($currentStatus)), self::NOT_ROUTED_YET, true)) {
            return ['status' => 'routed', 'rejected' => false];
        }
        return ['status' => null, 'rejected' => false];
    }
}
