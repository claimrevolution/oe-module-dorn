<?php

/**
 * Configure Primary's field rules, the same ones the Labs API applies in SaveCustomerPrimaryInfo
 * (DornApi PrimarySaveRules: the design's "Save rules" plus RouteFieldRules, DORN v2.1's route field
 * rules). The page checks them before calling the Labs API, and public/js/primary_config.js repeats
 * them in the browser.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @author    Brad Sharp <brad.sharp@claimrev.com>
 * @copyright Copyright (c) 2026 Brad Sharp <brad.sharp@claimrev.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn;

use OpenEMR\Modules\Dorn\models\CustomerPrimaryInfoView;

final class PrimaryFieldRules
{
    /** RouteFieldRules' limit for the name and each address line. */
    public const TEXT_MAX = 100;
    /** customer_primary_info.primary_email is varchar(255). */
    public const EMAIL_MAX = 255;

    /** English messages by key. The page shows them through xl() and gives the same map to the browser checks. */
    public const MESSAGES = [
        'npiRequired' => 'Enter the NPI.',
        'npiFormat' => 'An NPI is 10 digits.',
        'npiCheckDigit' => "This isn't a valid NPI: the check digit doesn't match.",
        'nameRequired' => 'Enter the name.',
        'nameLength' => 'The name can be at most 100 characters.',
        'nameChars' => 'The name can use only letters, digits, spaces, dashes, dots, ampersands and underscores.',
        'phone' => 'The phone needs 10 digits. Spaces, dashes, dots and parentheses are dropped, along with a leading + and a leading 1.',
        'email' => 'Enter a valid email address: letters, digits, dots and dashes, with no spaces.',
        'emailLength' => 'The email can be at most 255 characters.',
        'address1' => 'Enter address 1.',
        'city' => 'Enter the city.',
        'textLength' => 'At most 100 characters.',
        'addressChars' => 'Use plain characters only (no accents), and no braces or brackets.',
        'state' => 'The state is 2 letters.',
        'zip' => 'The ZIP is 5 digits, or 5+4.',
    ];

    // RouteFieldRules' patterns, so a saved primary is one DORN's routes accept.
    private const NAME_CHARS = '/^[A-Za-z0-9\-.&_ ]*$/';
    private const EMAIL = '/^[A-Za-z0-9.\-]+@[A-Za-z0-9\-]+(\.[A-Za-z0-9\-]+)+$/';
    private const ADDRESS_CHARS = '/^[\x20-\x7E]*$/';
    private const ADDRESS_FORBIDDEN = '{}<>[]';
    private const STATE = '/^[A-Z]{2}$/';
    // PrimarySaveRules' ZIP: 5 digits, or 5+4 with or without the dash.
    private const ZIP = '/^([0-9]{5})(?:-?([0-9]{4}))?$/';
    // PrimarySaveRules strips a leading + and any of these from a phone (so "+1 (608) 210-5276" works, but
    // "1 +608 210 5276" doesn't); any other character, or a + that isn't leading, makes it fail.
    private const PHONE_FORMATTING = '/^\+|[\s\-\(\)\.]/u';

    private const TEXT_FIELDS = [
        'npi', 'primaryName', 'primaryPhone', 'primaryEmail', 'primaryAddress1',
        'primaryAddress2', 'primaryCity', 'primaryState', 'primaryZipCode',
    ];

    /**
     * Trims every field, upper-cases the state, reduces a valid phone to its 10 digits and writes a
     * valid ZIP as 12345 or 12345-6789, which is what the Labs API stores. A phone or ZIP that fails
     * its rule is left as typed, so the form shows what was entered.
     */
    public static function normalize(CustomerPrimaryInfoView $primary): void
    {
        foreach (self::TEXT_FIELDS as $field) {
            $primary->$field = self::trim((string) $primary->$field);
        }
        $phone = self::phoneDigits($primary->primaryPhone);
        if ($phone !== null) {
            $primary->primaryPhone = $phone;
        }
        $primary->primaryState = strtoupper($primary->primaryState);
        if (preg_match(self::ZIP, $primary->primaryZipCode, $zip) === 1) {
            $primary->primaryZipCode = isset($zip[2]) ? $zip[1] . '-' . $zip[2] : $zip[1];
        }
    }

    /**
     * The failed rules, as form field name => MESSAGES key, in form order; empty when the primary can
     * be saved. The NPI is checked only for a new primary: a saved primary's NPI can't change, and
     * older rows with a bad check digit must stay editable.
     *
     * @return array<string, string>
     */
    public static function validate(CustomerPrimaryInfoView $primary, bool $isNew): array
    {
        $errors = [];
        if ($isNew) {
            $npi = self::trim((string) $primary->npi);
            if ($npi === '') {
                $errors['form_npi'] = 'npiRequired';
            } elseif (preg_match('/^[0-9]{10}$/', $npi) !== 1) {
                $errors['form_npi'] = 'npiFormat';
            } elseif (!Npi::isValid($npi)) {
                $errors['form_npi'] = 'npiCheckDigit';
            }
        }

        $name = self::trim((string) $primary->primaryName);
        if ($name === '') {
            $errors['form_name'] = 'nameRequired';
        } elseif (mb_strlen($name) > self::TEXT_MAX) {
            $errors['form_name'] = 'nameLength';
        } elseif (preg_match(self::NAME_CHARS, $name) !== 1) {
            $errors['form_name'] = 'nameChars';
        }

        if (self::phoneDigits((string) $primary->primaryPhone) === null) {
            $errors['form_phone'] = 'phone';
        }

        $email = self::trim((string) $primary->primaryEmail);
        if ($email === '') {
            $errors['form_email'] = 'email';
        } elseif (mb_strlen($email) > self::EMAIL_MAX) {
            $errors['form_email'] = 'emailLength';
        } elseif (preg_match(self::EMAIL, $email) !== 1) {
            $errors['form_email'] = 'email';
        }

        $address1 = self::trim((string) $primary->primaryAddress1);
        $problem = $address1 === '' ? 'address1' : self::addressLineProblem($address1);
        if ($problem !== null) {
            $errors['form_address1'] = $problem;
        }
        $problem = self::addressLineProblem(self::trim((string) $primary->primaryAddress2));
        if ($problem !== null) {
            $errors['form_address2'] = $problem;
        }
        $city = self::trim((string) $primary->primaryCity);
        $problem = $city === '' ? 'city' : self::addressLineProblem($city);
        if ($problem !== null) {
            $errors['form_city'] = $problem;
        }

        if (preg_match(self::STATE, strtoupper(self::trim((string) $primary->primaryState))) !== 1) {
            $errors['form_state'] = 'state';
        }
        if (preg_match(self::ZIP, self::trim((string) $primary->primaryZipCode)) !== 1) {
            $errors['form_zip'] = 'zip';
        }
        return $errors;
    }

    /**
     * The phone's 10 digits once a leading + and any spaces, dashes, dots and parentheses are dropped and
     * an 11-digit number starting with 1 loses the 1; null when that doesn't leave exactly 10 digits.
     */
    private static function phoneDigits(string $phone): ?string
    {
        $stripped = preg_replace(self::PHONE_FORMATTING, '', self::trim($phone));
        if ($stripped === null) {
            return null;
        }
        if (preg_match('/^1[0-9]{10}$/', $stripped) === 1) {
            $stripped = substr($stripped, 1);
        }
        return preg_match('/^[0-9]{10}$/', $stripped) === 1 ? $stripped : null;
    }

    /** RouteFieldRules' address line rule for a set line: at most 100 characters of printable ASCII, no braces or brackets. */
    private static function addressLineProblem(string $line): ?string
    {
        if ($line === '') {
            return null;
        }
        if (mb_strlen($line) > self::TEXT_MAX) {
            return 'textLength';
        }
        if (preg_match(self::ADDRESS_CHARS, $line) !== 1 || strpbrk($line, self::ADDRESS_FORBIDDEN) !== false) {
            return 'addressChars';
        }
        return null;
    }

    /** Trims Unicode whitespace, as .NET's string.Trim() does in the Labs API; plain trim() for invalid UTF-8. */
    private static function trim(string $value): string
    {
        $trimmed = preg_replace('/^\s+|\s+$/u', '', $value);
        return $trimmed ?? trim($value);
    }
}
