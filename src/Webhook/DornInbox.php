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
 * meet on it, so a result is imported once.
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

    /** @return list<int> pending rows that are due and not held by another run, oldest first */
    public static function dueIds(int $limit): array
    {
        $rows = QueryUtils::fetchRecords(
            "SELECT id FROM `mod_dorn_inbox` WHERE state = ? AND (next_attempt_at IS NULL OR next_attempt_at <= NOW()) "
            . "AND (claimed_until IS NULL OR claimed_until < NOW()) ORDER BY id LIMIT " . max(1, $limit),
            [InboxDecision::STATE_PENDING]
        );
        return array_map(fn(array $row): int => (int) $row['id'], $rows);
    }

    /** @return array<string, mixed>|null the row, when this process now holds it for LEASE_MINUTES */
    public static function claim(int $id): ?array
    {
        $token = bin2hex(random_bytes(16));
        QueryUtils::sqlStatementThrowException(
            "UPDATE `mod_dorn_inbox` SET claim_token = ?, claimed_until = DATE_ADD(NOW(), INTERVAL " . self::LEASE_MINUTES . " MINUTE) "
            . "WHERE id = ? AND state = ? AND (next_attempt_at IS NULL OR next_attempt_at <= NOW()) "
            . "AND (claimed_until IS NULL OR claimed_until < NOW())",
            [$token, $id, InboxDecision::STATE_PENDING]
        );
        $row = QueryUtils::querySingleRow("SELECT * FROM `mod_dorn_inbox` WHERE id = ? AND claim_token = ?", [$id, $token]);
        return is_array($row) ? $row : null;
    }

    public static function finish(int $id, string $state, ?string $error): void
    {
        QueryUtils::sqlStatementThrowException(
            "UPDATE `mod_dorn_inbox` SET state = ?, last_error = ?, attempts = attempts + 1, handled_at = NOW(), "
            . "next_attempt_at = NULL, claim_token = NULL, claimed_until = NULL WHERE id = ?",
            [$state, self::cut($error), $id]
        );
    }

    public static function retry(int $id, string $error, int $delayMinutes): void
    {
        QueryUtils::sqlStatementThrowException(
            "UPDATE `mod_dorn_inbox` SET last_error = ?, attempts = attempts + 1, next_attempt_at = DATE_ADD(NOW(), INTERVAL ? MINUTE), "
            . "claim_token = NULL, claimed_until = NULL WHERE id = ?",
            [self::cut($error), max(1, $delayMinutes), $id]
        );
    }

    /** A result staff retrieved or rejected by hand: no push or sweep imports it again. */
    public static function markResultHandled(string $resultGuid): void
    {
        $guid = WebhookGuid::normalize($resultGuid);
        if ($guid === null || !DornSchema::ensure()) {
            return;
        }
        try {
            QueryUtils::sqlStatementThrowException(
                "INSERT INTO `mod_dorn_inbox` (type, guid, dedupe_key, source, state, attempts, received_at, handled_at) "
                . "VALUES (?, ?, ?, ?, ?, 0, NOW(), NOW()) ON DUPLICATE KEY UPDATE state = VALUES(state), last_error = NULL, "
                . "handled_at = NOW(), next_attempt_at = NULL, claim_token = NULL, claimed_until = NULL",
                [WebhookPush::TYPE_RESULT, $guid, InboxDecision::dedupeKey(WebhookPush::TYPE_RESULT, $guid), self::SOURCE_MANUAL, InboxDecision::STATE_DONE]
            );
        } catch (\Throwable $e) {
            error_log('DORN module: could not record a retrieved result: ' . $e->getMessage());
        }
    }

    /** True while the background service or notify.php holds this result's row, so a manual retrieve would import it twice. */
    public static function isBeingImported(string $resultGuid): bool
    {
        $state = self::resultStates([$resultGuid]);
        return ($state[WebhookGuid::normalize($resultGuid) ?? ''] ?? null)['importing'] ?? false;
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
