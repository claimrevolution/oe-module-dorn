<?php

/**
 * The body of a Labs API push (WebhookPushBody): {"type": "result"|"orderstatus"|"compendium"|"ping", "guid": "...",
 * "orderNumber": "..."}. orderNumber is OpenEMR's own procedure_order_id and comes with orderstatus only. No PHI.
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

final class WebhookPush
{
    public const TYPE_RESULT = 'result';
    public const TYPE_ORDER_STATUS = 'orderstatus';
    public const TYPE_COMPENDIUM = 'compendium';
    public const TYPE_PING = 'ping';
    public const TYPES = [self::TYPE_RESULT, self::TYPE_ORDER_STATUS, self::TYPE_COMPENDIUM, self::TYPE_PING];

    /** Like the Labs API's notify endpoint: anything bigger isn't a push. */
    public const MAX_BODY_BYTES = 16384;
    /** lab_order.original_order_number's length on the Labs API. */
    public const MAX_ORDER_NUMBER_LENGTH = 50;

    private function __construct(
        public readonly string $type,
        public readonly string $guid,
        public readonly ?string $orderNumber,
    ) {
    }

    /** The push, or null for anything else (answered 400). */
    public static function parse(string $body): ?self
    {
        if ($body === '' || strlen($body) > self::MAX_BODY_BYTES) {
            return null;
        }
        $data = json_decode($body, true, 8);
        if (!is_array($data) || $data === [] || array_is_list($data)) {
            return null;
        }
        $type = $data['type'] ?? null;
        if (!is_string($type) || !in_array($type, self::TYPES, true)) {
            return null;
        }
        $guid = WebhookGuid::normalize($data['guid'] ?? null);
        if ($guid === null) {
            return null;
        }
        $orderNumber = null;
        if ($type === self::TYPE_ORDER_STATUS) {
            $raw = $data['orderNumber'] ?? null;
            $orderNumber = is_string($raw) ? trim($raw) : '';
            if ($orderNumber === '' || strlen($orderNumber) > self::MAX_ORDER_NUMBER_LENGTH) {
                return null;
            }
        }
        return new self($type, $guid, $orderNumber);
    }
}
