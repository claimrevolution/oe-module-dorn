<?php

/**
 * What the module does with a push or a ready result (design 2026-11-30, "Module" 1 and 4), and when it tries again.
 *
 *  - result: auto-import (the default) imports it through ReceiveHl7Results, which acks only once it is filed; "only notify me"
 *    marks it ready and raises a notice.
 *  - orderstatus: SearchOrderStatus for the order, then procedure_order.order_status (OrderStatusMap).
 *  - compendium: a "new compendium available" flag for Lab Setup. Compendiums are never installed automatically.
 *  - ping: nothing; notify.php already answered 204.
 *
 * A result import is tried again only when nothing came back from the Labs API (the fetch failed). A result that came back
 * and couldn't be filed is left pending at DORN with a notice: trying again would raise the same notice every few minutes.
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

final class InboxDecision
{
    public const MODE_AUTO = 'auto';
    public const MODE_NOTIFY = 'notify';

    public const IMPORT = 'import';
    public const MARK_READY = 'mark-ready';
    public const UPDATE_ORDER = 'update-order';
    public const FLAG_COMPENDIUM = 'flag-compendium';
    public const NOTHING = 'nothing';

    public const DONE = 'done';
    public const RETRY = 'retry';
    public const FAILED = 'failed';
    /** A manual retrieve that changed nothing: give the row back as it was. */
    public const RELEASE = 'release';
    /** onClaim(): go ahead, or the result's previous run died part way. */
    public const PROCEED = 'proceed';
    public const INTERRUPTED = 'interrupted';

    /** mod_dorn_inbox.state. */
    public const STATE_PENDING = 'pending';
    public const STATE_DONE = 'done';
    /** "Only notify me": a result that was announced, not imported. */
    public const STATE_READY = 'ready';
    public const STATE_FAILED = 'failed';

    /** The first try and two more, about 15 minutes apart in all. */
    public const MAX_ATTEMPTS = 3;

    /** The import mode stored in mod_dorn_settings; anything but "notify" is the default, auto-import. */
    public static function mode(?string $stored): string
    {
        return $stored === self::MODE_NOTIFY ? self::MODE_NOTIFY : self::MODE_AUTO;
    }

    public static function forPush(string $type, string $mode): string
    {
        return match ($type) {
            WebhookPush::TYPE_RESULT => self::mode($mode) === self::MODE_NOTIFY ? self::MARK_READY : self::IMPORT,
            WebhookPush::TYPE_ORDER_STATUS => self::UPDATE_ORDER,
            WebhookPush::TYPE_COMPENDIUM => self::FLAG_COMPENDIUM,
            default => self::NOTHING,
        };
    }

    /**
     * After ReceiveHl7Results::receiveResults: DONE when every part was filed, RETRY when nothing came back and there are tries
     * left, otherwise FAILED.
     *
     * @param list<array{success: bool, fetchFailed: bool}> $parts one per model receiveResults returned (a split result has several)
     * @param int $attempts tries made, counting this one
     */
    public static function resultOutcome(array $parts, int $attempts): string
    {
        $successes = array_column($parts, 'success');
        if ($parts !== [] && !in_array(false, $successes, true)) {
            return self::DONE;
        }
        foreach ($parts as $part) {
            if ($part['success'] || !$part['fetchFailed']) {
                return self::FAILED;
            }
        }
        return self::afterError($attempts);
    }

    /**
     * After a manual Retrieve Results: DONE when every part was filed; RELEASE when nothing came back from the Labs API, so the
     * row goes back as it was; otherwise FAILED, because part of the result may be in the chart and an automatic import must not
     * file it again. Staff can still retrieve a failed result by hand.
     *
     * @param list<array{success: bool, fetchFailed: bool}> $parts one per model receiveResults returned
     */
    public static function manualOutcome(array $parts): string
    {
        $successes = array_column($parts, 'success');
        if ($parts !== [] && !in_array(false, $successes, true)) {
            return self::DONE;
        }
        foreach ($parts as $part) {
            if ($part['success'] || !$part['fetchFailed']) {
                return self::FAILED;
            }
        }
        return self::RELEASE;
    }

    /** After an error that may pass (the Labs API unreachable, an exception): RETRY while there are tries left. */
    public static function afterError(int $attempts): string
    {
        return $attempts < self::MAX_ATTEMPTS ? self::RETRY : self::FAILED;
    }

    /**
     * Just after DornInbox::claim(). A result whose last run died while holding it (its lease ran out unfinished) may be partly
     * filed, so it is never imported again: INTERRUPTED (failed, with a notice). Other types are safe to redo, within
     * MAX_ATTEMPTS; a row that died on its last try is FAILED.
     *
     * @param int $attempts tries made, counting this one (claim() counts it)
     */
    public static function onClaim(string $type, bool $interrupted, int $attempts): string
    {
        if ($interrupted && $type === WebhookPush::TYPE_RESULT) {
            return self::INTERRUPTED;
        }
        return $attempts > self::MAX_ATTEMPTS ? self::FAILED : self::PROCEED;
    }

    /**
     * After an exception while handling a row. An import that threw may have filed part of the result, so it is FAILED, never
     * tried again; only "nothing came back" (resultOutcome) retries an import. Everything else retries as afterError().
     */
    public static function afterException(string $action, int $attempts): string
    {
        return $action === self::IMPORT ? self::FAILED : self::afterError($attempts);
    }

    /** Minutes until the next try: 5 after the first, 10 after the second. */
    public static function retryDelayMinutes(int $attempts): int
    {
        return 5 * max(1, $attempts);
    }

    /** mod_dorn_inbox.dedupe_key: one row per result, ever; order statuses and compendiums can repeat. */
    public static function dedupeKey(string $type, string $guid): ?string
    {
        return $type === WebhookPush::TYPE_RESULT ? 'result:' . $guid : null;
    }

    /**
     * The Results tab's "Import" column for a ready result.
     *
     * @param array{state: string, lastError: string, importing: bool}|null $inbox the result's mod_dorn_inbox row, if any
     */
    public static function readyLabel(?array $inbox, string $mode): string
    {
        if ($inbox === null) {
            return self::mode($mode) === self::MODE_AUTO ? 'Waiting for automatic import' : 'Waiting for you to retrieve';
        }
        if ($inbox['importing']) {
            return 'Importing now';
        }
        return match ($inbox['state']) {
            self::STATE_FAILED => 'Automatic import failed',
            self::STATE_PENDING => 'Will try again shortly',
            self::STATE_DONE => 'Imported',
            default => 'Waiting for you to retrieve',
        };
    }
}
