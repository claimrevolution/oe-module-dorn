<?php

/**
 * Decides what to tell DORN about a result after the HL7 parser has run over it.
 *
 * DORN keeps a result pending until it is ACKed (filed) or NACKed (rejected back to the lab).
 * Both are final, so:
 *  - NACK only when the HL7 itself is bad (the parser marks those messages 'parseError').
 *    A local problem (missing document category, unknown order, a failed document save)
 *    is not the lab's fault: leave the result pending so it can be retrieved once it's fixed.
 *  - ACK only once the import ran without a fatal message. Otherwise nothing (or not everything)
 *    was filed, and an ACK would lose the result.
 *
 * Pure logic over the parser's return array: keys 'mssgs' (list of strings, '*' = fatal,
 * '>' = informational), 'fatal', 'parseError' and 'needmatch' (booleans, may be absent).
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @author    Brad Sharp <brad.sharp@claimrev.com>
 * @copyright Copyright (c) 2026 Brad Sharp <brad.sharp@claimrev.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn;

final class ResultsAckPolicy
{
    /** Dry run found nothing fatal: run the real import. */
    public const IMPORT = 'import';
    /** The HL7 is malformed: NACK it back to the lab. */
    public const REJECT = 'reject';
    /** Leave the result pending at DORN (no ACK, no NACK) and show the messages. */
    public const LEAVE_PENDING = 'leave-pending';
    /** The import filed the result: ACK it. */
    public const ACK = 'ack';

    /**
     * @param array<string, mixed> $parse the parser's return array from the dry run
     */
    public static function afterDryRun(array $parse): string
    {
        if (!empty($parse['fatal'])) {
            return !empty($parse['parseError']) ? self::REJECT : self::LEAVE_PENDING;
        }

        return self::IMPORT;
    }

    /**
     * @param array<string, mixed> $parse the parser's return array from the real import
     */
    public static function afterImport(array $parse): string
    {
        if (!empty($parse['fatal']) || !empty($parse['needmatch'])) {
            return self::LEAVE_PENDING;
        }

        return self::ACK;
    }

    /**
     * The parser's messages as a plain list of strings.
     *
     * @param array<string, mixed> $parse
     * @return list<string>
     */
    public static function messages(array $parse): array
    {
        return array_values(array_map('strval', (array) ($parse['mssgs'] ?? [])));
    }
}
