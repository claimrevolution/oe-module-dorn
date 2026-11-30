<?php

/**
 * The module's own settings (mod_dorn_settings), for values that belong to this OpenEMR's DORN
 * setup rather than to a user: the DORN environment the setup was made in, and the cached answer
 * of the DornEnvironment endpoint.
 *
 * Reads return null and writes do nothing when the table can't be created (see DornSchema), so a
 * page never fails because of a setting.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @author    Brad Sharp <brad.sharp@claimrev.com>
 * @copyright Copyright (c) 2026 Brad Sharp <brad.sharp@claimrev.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn;

use OpenEMR\Common\Database\QueryUtils;

final class DornSettings
{
    /** "test" or "production": the DORN environment this OpenEMR's routes, providers and compendiums belong to. */
    public const SETUP_ENVIRONMENT = 'setup_environment';
    /** JSON of DornEnvironmentStatus::toArray(). */
    public const ENVIRONMENT_CACHE = 'dorn_environment_cache';

    public static function get(string $key): ?string
    {
        if (!DornSchema::ensure()) {
            return null;
        }
        try {
            $row = QueryUtils::querySingleRow("SELECT setting_value FROM `mod_dorn_settings` WHERE setting_key = ?", [$key]);
        } catch (\Throwable) {
            return null;
        }
        $value = is_array($row) ? ($row['setting_value'] ?? null) : null;
        return is_string($value) ? $value : null;
    }

    public static function set(string $key, string $value): void
    {
        if (!DornSchema::ensure()) {
            return;
        }
        QueryUtils::sqlStatementThrowException(
            "INSERT INTO `mod_dorn_settings` (setting_key, setting_value, updated_at) VALUES (?, ?, NOW()) "
            . "ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = NOW()",
            [$key, $value]
        );
    }

    public static function delete(string $key): void
    {
        if (!DornSchema::ensure()) {
            return;
        }
        QueryUtils::sqlStatementThrowException("DELETE FROM `mod_dorn_settings` WHERE setting_key = ?", [$key]);
    }
}
