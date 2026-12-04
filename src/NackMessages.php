<?php

/**
 * Nack messages for AcknowledgeResult, labelled so the Labs API can turn them into DORN's code:text form
 * (design 2026-11-30, "Acknowledgements"):
 *  - "parse:" becomes 1001: (the HL7 couldn't be parsed here);
 *  - "rejected:" becomes 2001: (rejected by staff, followed by the reason they typed).
 * Anything unlabelled becomes 9999: on the Labs API.
 *
 * Pure: no OpenEMR calls, so it is unit-tested.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @author    Brad Sharp <brad.sharp@claimrev.com>
 * @copyright Copyright (c) 2026 Brad Sharp <brad.sharp@claimrev.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn;

final class NackMessages
{
    public const PARSE_LABEL = 'parse:';
    public const REJECTED_LABEL = 'rejected:';
    /** Longest text kept after a label. DORN stores nack messages, and a reason is free text. */
    public const MAX_TEXT_LENGTH = 500;

    /**
     * The parser's messages (ResultsAckPolicy::messages: '*' marks a fatal one, '>' an informational one) as parse: nacks.
     *
     * @param list<string> $parserMessages
     * @return list<string> never empty: a bare "parse:" when no message has text
     */
    public static function parseErrors(array $parserMessages): array
    {
        $labelled = [];
        foreach ($parserMessages as $message) {
            $text = self::clean(ltrim((string) $message, '*>'));
            if ($text !== '') {
                $labelled[] = self::PARSE_LABEL . $text;
            }
        }
        return $labelled !== [] ? $labelled : [self::PARSE_LABEL];
    }

    /**
     * A staff rejection. A blank reason is still labelled; the Labs API then sends "2001:Rejected by staff".
     *
     * @return list<string>
     */
    public static function staffRejection(string $reason): array
    {
        return [self::REJECTED_LABEL . self::clean($reason)];
    }

    /** One line of valid UTF-8 (postData's json_encode fails on anything else), cut to MAX_TEXT_LENGTH. */
    private static function clean(string $text): string
    {
        $text = mb_scrub($text, 'UTF-8');
        $text = (string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $text);
        $text = trim((string) preg_replace('/\s+/', ' ', $text));
        return mb_substr($text, 0, self::MAX_TEXT_LENGTH);
    }
}
