<?php

/**
 * mod_dorn_inbox: one row per push the Labs API delivered (and per ready result the background service found), until it is
 * handled. notify.php stores the row before answering 204, then handles it after the response when the server allows it;
 * the background service handles whatever is left.
 *
 * Rows are claimed with a 5-minute lease and a random token (UPDATE, then read the row back by token), so notify.php and the
 * background service never work on the same row, and a run that died gives its rows back. This avoids affectedRows(), which
 * isn't on QueryUtils on every OpenEMR line the module supports.
 *
 * A result has one row for good (dedupe_key "result:<guid>"): a repeated push, the background sweep and a manual retrieve all
 * meet on it, so a result is imported once. A manual retrieve or reject leases the row too (claimManual()).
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
use OpenEMR\Modules\Dorn\DornSchema;

final class DornInbox
{
    public const SOURCE_PUSH = 'push';
    public const SOURCE_SWEEP = 'sweep';
    public const SOURCE_MANUAL = 'manual';

    private const LEASE_MINUTES = 5;
    private const KEEP_DAYS = 30;
    private const ERROR_MAX = 2000;

    /** @return int the new row's id, or 0 when that result already has a row */
    public static function add(string $type, string $guid, ?string $orderNumber, string $source): int
    {
        return (int) QueryUtils::sqlInsert(
            "INSERT IGNORE INTO `mod_dorn_inbox` (type, guid, order_number, dedupe_key, source, state, attempts, received_at) "
            . "VALUES (?, ?, ?, ?, ?, ?, 0, NOW())",
            [$type, $guid, $orderNumber, InboxDecision::dedupeKey($type, $guid), $source, InboxDecision::STATE_PENDING]
        );
    }

    /**
     * @return list<int> pending rows that are due, not held by another run and with tries left, oldest first. A row whose
     * last run died on its last try (its claim token still set) is included once more, so it is finished as failed.
     */
    public static function dueIds(int $limit): array
    {
        $rows = QueryUtils::fetchRecords(
            "SELECT id FROM `mod_dorn_inbox` WHERE state = ? AND (next_attempt_at IS NULL OR next_attempt_at <= NOW()) "
            . "AND (claimed_until IS NULL OR claimed_until < NOW()) AND (attempts < ? OR claim_token IS NOT NULL) "
            . "ORDER BY id LIMIT " . max(1, $limit),
            [InboxDecision::STATE_PENDING, InboxDecision::MAX_ATTEMPTS]
        );
        return array_map(fn(array $row): int => (int) $row['id'], $rows);
    }

    /**
     * Takes the row for LEASE_MINUTES and counts the try now, so a run that dies still used it up.
     *
     * The row is read first and the UPDATE only matches it unchanged (same attempts and claim token), so two runs can't both
     * take it, and what was read says whether the previous run died holding it: its claim token was never cleared by finish()
     * or retry(). That comes back as 'interrupted'.
     *
     * @return array<string, mixed>|null the row (attempts counting this try, claim_token, interrupted), or null when another
     *                                   run holds it or it isn't due
     */
    public static function claim(int $id): ?array
    {
        $due = "state = ? AND (next_attempt_at IS NULL OR next_attempt_at <= NOW()) AND (claimed_until IS NULL OR claimed_until < NOW())";
        $before = QueryUtils::querySingleRow(
            "SELECT attempts, claim_token FROM `mod_dorn_inbox` WHERE id = ? AND " . $due . " AND (attempts < ? OR claim_token IS NOT NULL)",
            [$id, InboxDecision::STATE_PENDING, InboxDecision::MAX_ATTEMPTS]
        );
        if (!is_array($before)) {
            return null;
        }
        $previousToken = $before['claim_token'] ?? null;
        $token = bin2hex(random_bytes(16));
        QueryUtils::sqlStatementThrowException(
            "UPDATE `mod_dorn_inbox` SET attempts = attempts + 1, claim_token = ?, "
            . "claimed_until = DATE_ADD(NOW(), INTERVAL " . self::LEASE_MINUTES . " MINUTE) "
            . "WHERE id = ? AND " . $due . " AND attempts = ? AND claim_token <=> ?",
            [$token, $id, InboxDecision::STATE_PENDING, (int) $before['attempts'], $previousToken]
        );
        $row = QueryUtils::querySingleRow("SELECT * FROM `mod_dorn_inbox` WHERE id = ? AND claim_token = ?", [$id, $token]);
        if (!is_array($row)) {
            return null;
        }
        $row['interrupted'] = $previousToken !== null && $previousToken !== '';
        return $row;
    }

    /** Only the run holding $token can finish the row, so a run whose lease ran out can't overwrite a later run's work. */
    public static function finish(int $id, string $token, string $state, ?string $error): void
    {
        QueryUtils::sqlStatementThrowException(
            "UPDATE `mod_dorn_inbox` SET state = ?, last_error = ?, handled_at = NOW(), "
            . "next_attempt_at = NULL, claim_token = NULL, claimed_until = NULL WHERE id = ? AND claim_token = ?",
            [$state, self::cut($error), $id, $token]
        );
    }

    public static function retry(int $id, string $token, string $error, int $delayMinutes): void
    {
        QueryUtils::sqlStatementThrowException(
            "UPDATE `mod_dorn_inbox` SET last_error = ?, next_attempt_at = DATE_ADD(NOW(), INTERVAL ? MINUTE), "
            . "claim_token = NULL, claimed_until = NULL WHERE id = ? AND claim_token = ?",
            [self::cut($error), max(1, $delayMinutes), $id, $token]
        );
    }

    /** Keeps the lease while a long import (a split result) is still going. */
    public static function renew(int $id, string $token): void
    {
        QueryUtils::sqlStatementThrowException(
            "UPDATE `mod_dorn_inbox` SET claimed_until = DATE_ADD(NOW(), INTERVAL " . self::LEASE_MINUTES . " MINUTE) "
            . "WHERE id = ? AND claim_token = ?",
            [$id, $token]
        );
    }

    /**
     * Retrieve Results and Reject Results take the result's row the same way an automatic import does, so the two never run
     * at once: the row is added if the result has none (the dedupe key keeps it to one), then leased whatever its state, tries
     * or due time. Only a live lease (notify.php or the background service importing it, or another person's retrieve) refuses.
     * A lease that ran out is taken over, as claim() does.
     *
     * Without a usable inbox (no table, a guid that isn't one, a database error) nothing can be importing it automatically
     * either, so the caller goes ahead with id 0, which finish(), release() and renew() leave alone.
     *
     * @return array{id: int, token: string}|null null while another run holds the result
     */
    public static function claimManual(string $resultGuid): ?array
    {
        $guid = WebhookGuid::normalize($resultGuid);
        if ($guid === null || !DornSchema::ensure()) {
            return ['id' => 0, 'token' => ''];
        }
        $key = InboxDecision::dedupeKey(WebhookPush::TYPE_RESULT, $guid);
        $free = "(claimed_until IS NULL OR claimed_until <= NOW())";
        try {
            self::add(WebhookPush::TYPE_RESULT, $guid, null, self::SOURCE_MANUAL);
            $before = QueryUtils::querySingleRow(
                "SELECT id, claim_token FROM `mod_dorn_inbox` WHERE dedupe_key = ? AND " . $free,
                [$key]
            );
            if (!is_array($before)) {
                return null;
            }
            $id = (int) $before['id'];
            $token = bin2hex(random_bytes(16));
            QueryUtils::sqlStatementThrowException(
                "UPDATE `mod_dorn_inbox` SET claim_token = ?, claimed_until = DATE_ADD(NOW(), INTERVAL " . self::LEASE_MINUTES . " MINUTE) "
                . "WHERE id = ? AND " . $free . " AND claim_token <=> ?",
                [$token, $id, $before['claim_token'] ?? null]
            );
            $row = QueryUtils::querySingleRow("SELECT id FROM `mod_dorn_inbox` WHERE id = ? AND claim_token = ?", [$id, $token]);
        } catch (\Throwable $e) {
            error_log('DORN module: could not take a result for a manual retrieve: ' . $e->getMessage());
            return ['id' => 0, 'token' => ''];
        }
        return is_array($row) ? ['id' => $id, 'token' => $token] : null;
    }

    /** Gives a lease back without changing the row's state, tries or due time (a manual retrieve that changed nothing). */
    public static function release(int $id, string $token): void
    {
        QueryUtils::sqlStatementThrowException(
            "UPDATE `mod_dorn_inbox` SET claim_token = NULL, claimed_until = NULL WHERE id = ? AND claim_token = ?",
            [$id, $token]
        );
    }

    /**
     * True when an order status row for this OpenEMR order arrived at or after $changedAtEpoch, so the change has been (or is
     * about to be) applied and a sweep would only repeat it. received_at is NOW() in the session's time zone, which
     * UNIX_TIMESTAMP() reads back the same way.
     */
    public static function orderStatusSince(string $orderNumber, int $changedAtEpoch): bool
    {
        $row = QueryUtils::querySingleRow(
            "SELECT id FROM `mod_dorn_inbox` WHERE type = ? AND order_number = ? AND UNIX_TIMESTAMP(received_at) >= ? LIMIT 1",
            [WebhookPush::TYPE_ORDER_STATUS, $orderNumber, $changedAtEpoch]
        );
        return is_array($row);
    }

    /**
     * @param list<string> $resultGuids
     * @return array<string, array{state: string, lastError: string, importing: bool}> by lower-case result guid
     */
    public static function resultStates(array $resultGuids): array
    {
        $keys = [];
        foreach ($resultGuids as $guid) {
            $normal = WebhookGuid::normalize($guid);
            if ($normal !== null) {
                $keys[] = (string) InboxDecision::dedupeKey(WebhookPush::TYPE_RESULT, $normal);
            }
        }
        if ($keys === [] || !DornSchema::ensure()) {
            return [];
        }
        try {
            $rows = QueryUtils::fetchRecords(
                "SELECT guid, state, last_error, (claimed_until IS NOT NULL AND claimed_until > NOW()) AS importing FROM `mod_dorn_inbox` "
                . "WHERE dedupe_key IN (" . implode(', ', array_fill(0, count($keys), '?')) . ")",
                $keys
            );
        } catch (\Throwable $e) {
            error_log('DORN module: could not read the inbox: ' . $e->getMessage());
            return [];
        }
        $states = [];
        foreach ($rows as $row) {
            $states[(string) $row['guid']] = [
                'state' => (string) $row['state'],
                'lastError' => (string) ($row['last_error'] ?? ''),
                'importing' => !empty($row['importing']),
            ];
        }
        return $states;
    }

    /**
     * @param list<string> $resultGuids
     * @return list<string> the ones that already have a row
     */
    public static function knownResultGuids(array $resultGuids): array
    {
        return array_keys(self::resultStates($resultGuids));
    }

    /** Finished rows go after 30 days; ReadyItems never lists a result that old, so it can't come back. */
    public static function purge(): void
    {
        QueryUtils::sqlStatementThrowException(
            "DELETE FROM `mod_dorn_inbox` WHERE state <> ? AND handled_at < DATE_SUB(NOW(), INTERVAL " . self::KEEP_DAYS . " DAY)",
            [InboxDecision::STATE_PENDING]
        );
    }

    private static function cut(?string $error): ?string
    {
        return $error === null ? null : mb_substr(mb_scrub($error, 'UTF-8'), 0, self::ERROR_MAX);
    }
}
