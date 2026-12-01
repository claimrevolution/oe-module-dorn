<?php

/**
 * The OpenEMR facilities and providers "+ Add from OpenEMR" offers on Configure Primary. Reads
 * only. It needs OpenEMR's database functions, so it has no unit test; PrimaryFormMapper, which
 * turns its rows into a form, does.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @author    Brad Sharp <brad.sharp@claimrev.com>
 * @copyright Copyright (c) 2026 Brad Sharp <brad.sharp@claimrev.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn;

final class PrimarySources
{
    // Every column named here exists on OpenEMR 7.0.0 and later.
    private const PROVIDER_COLUMNS = "`id`, `fname`, `mname`, `lname`, `suffix`, `npi`, `email`, `phone`, `phonew1`, "
        . "`street`, `streetb`, `city`, `state`, `zip`, `facility_id`";
    // Active, authorized users with a login and an NPI: providers, not address-book entries.
    private const PROVIDER_WHERE = "`active` = 1 AND `authorized` = 1 AND `npi` IS NOT NULL AND `npi` <> '' "
        . "AND `username` IS NOT NULL AND `username` <> ''";

    /**
     * Facilities with an NPI, billing locations first. SELECT * because `inactive` only exists
     * from 7.0.2; PrimaryFormMapper::isActiveFacility() treats a missing column as active.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function facilities(): array
    {
        $facilities = [];
        $result = sqlStatement("SELECT * FROM `facility` WHERE `facility_npi` IS NOT NULL AND `facility_npi` <> '' ORDER BY `billing_location` DESC, `name`");
        while ($row = sqlFetchArray($result)) {
            if (PrimaryFormMapper::isActiveFacility($row)) {
                $facilities[] = $row;
            }
        }
        return $facilities;
    }

    /** @return array<string, mixed>|null */
    public static function facility(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $row = sqlQuery("SELECT * FROM `facility` WHERE `id` = ?", [$id]);
        return is_array($row) && $row !== [] ? $row : null;
    }

    /** @return array<int, array<string, mixed>> */
    public static function providers(): array
    {
        $providers = [];
        $result = sqlStatement("SELECT " . self::PROVIDER_COLUMNS . " FROM `users` WHERE " . self::PROVIDER_WHERE . " ORDER BY `lname`, `fname`");
        while ($row = sqlFetchArray($result)) {
            $providers[] = $row;
        }
        return $providers;
    }

    /** @return array<string, mixed>|null */
    public static function provider(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $row = sqlQuery("SELECT " . self::PROVIDER_COLUMNS . " FROM `users` WHERE `id` = ? AND " . self::PROVIDER_WHERE, [$id]);
        return is_array($row) && $row !== [] ? $row : null;
    }
}
