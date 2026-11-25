<?php

/**
 *
 * @package OpenEMR
 * @link    https://www.open-emr.org
 *
 * @author    Brad Sharp <brad.sharp@claimrev.com>
 * @copyright Copyright (c) 2022-2025 Brad Sharp <brad.sharp@claimrev.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

namespace OpenEMR\Modules\Dorn;

class DisplayHelper
{
    public static function SelectOption($compareA, $compareB)
    {
        if ($compareA == $compareB) {
            return 'selected';
        }
        return ' ';
    }

    /**
     * The untranslated label for a boolean from the API ("Yes" or "No"), so the
     * page can pass it through xlt() instead of printing "1" or "".
     */
    public static function yesNo($value): string
    {
        if (is_string($value)) {
            $value = in_array(strtolower(trim($value)), ['1', 'true', 'yes', 'y'], true);
        }
        return $value ? 'Yes' : 'No';
    }

    /**
     * Splits an API list into the rows to show and the error messages of rows the
     * API returned with isSuccess === false (the API reports a failed DORN call as
     * such a row, which used to render as a blank line dated 1970).
     *
     * @return array{rows: array<int, mixed>, errors: array<int, string>}
     */
    public static function splitErrorRows($datas): array
    {
        $rows = [];
        $errors = [];
        if (is_object($datas) && property_exists($datas, 'isSuccess') && $datas->isSuccess === false) {
            $datas = [$datas];
        }
        if (!is_iterable($datas)) {
            return ['rows' => $rows, 'errors' => $errors];
        }
        foreach ($datas as $data) {
            if (is_object($data) && property_exists($data, 'isSuccess') && $data->isSuccess === false) {
                $message = trim((string) ($data->responseMessage ?? ''));
                $errors[] = $message;
                continue;
            }
            $rows[] = $data;
        }
        return ['rows' => $rows, 'errors' => $errors];
    }

    /**
     * The labs whose labTypeName contains $labType (case-insensitive); all of them when it is blank.
     * Labs/v1/SearchLabs has no lab type parameter, so Lab Setup filters the results here.
     *
     * @return array<int, mixed>
     */
    public static function filterByLabType($labs, $labType): array
    {
        if (!is_iterable($labs)) {
            return [];
        }
        $labs = is_array($labs) ? array_values($labs) : iterator_to_array($labs, false);
        $labType = trim((string) $labType);
        if ($labType === '') {
            return $labs;
        }
        return array_values(array_filter(
            $labs,
            fn($lab) => is_object($lab) && stripos((string) ($lab->labTypeName ?? ''), $labType) !== false
        ));
    }

    /**
     * "City, ST 12345", leaving out whatever part is blank.
     */
    public static function formatCityStateZip($city, $state, $zip): string
    {
        $city = trim((string) $city);
        $stateZip = trim(trim((string) $state) . ' ' . trim((string) $zip));
        if ($city !== '' && $stateZip !== '') {
            return $city . ', ' . $stateZip;
        }
        return $city . $stateZip;
    }
}
