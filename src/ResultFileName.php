<?php

/**
 * Names the file a DORN result's HL7 is saved to.
 *
 * The order number comes from the Labs API response, so it is untrusted: a value such as
 * "../../../sites/default/sqlconf.php" must not reach the path the result is written to.
 * The name keeps only the last path component and replaces every character outside
 * [A-Za-z0-9._-] with an underscore, so it is always a single file in the lab's results directory
 * ("result_" and ".hl7" around it keep even "." or ".." from naming a directory).
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @author    Michael A. Smith <michael@opencoreemr.com>
 * @copyright Copyright (c) 2026 OpenCoreEMR Inc <https://opencoreemr.com/>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn;

final class ResultFileName
{
    /**
     * @param int|string|null $orderNumber the result's orderNumber from the Labs API; null when it sent none
     * @return string result_<order number>.hl7, safe to append to a directory path
     */
    public static function forOrderNumber(int|string|null $orderNumber): string
    {
        return 'result_' . self::segment($orderNumber) . '.hl7';
    }

    private static function segment(int|string|null $orderNumber): string
    {
        if ($orderNumber === null) {
            return '';
        }
        if (is_int($orderNumber)) {
            return (string) $orderNumber;
        }
        $segment = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($orderNumber));
        if ($segment === null) {
            throw new \UnexpectedValueException('Could not reduce the DORN order number to a file name');
        }
        return $segment;
    }
}
