<?php

/**
 * The NPI check digit: the Luhn algorithm over the NPI with the 80840 prefix (CMS, "NPI check digit").
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @author    Brad Sharp <brad.sharp@claimrev.com>
 * @copyright Copyright (c) 2026 Brad Sharp <brad.sharp@claimrev.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn;

final class Npi
{
    /** True for exactly 10 digits whose last digit is the Luhn check digit of "80840" + the first nine. */
    public static function isValid(string $npi): bool
    {
        if (preg_match('/^\d{10}$/', $npi) !== 1) {
            return false;
        }
        $digits = '80840' . $npi;
        $sum = 0;
        $double = false;
        for ($i = strlen($digits) - 1; $i >= 0; $i--) {
            $n = (int) $digits[$i];
            if ($double) {
                $n *= 2;
                if ($n > 9) {
                    $n -= 9;
                }
            }
            $sum += $n;
            $double = !$double;
        }
        return $sum % 10 === 0;
    }
}
