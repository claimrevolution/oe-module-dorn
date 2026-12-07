<?php

/**
 * Whether notify.php should look at a request at all. It runs with no OpenEMR login, so before anything that could
 * create or change a table (DornSchema::ensure, the jti store, the inbox) it checks, read-only, that the module is
 * enabled and notifications were turned on (a webhook secret is stored). Otherwise the request is answered 404 and
 * nothing in the database is touched.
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
use OpenEMR\Modules\Dorn\DornSettings;

final class NotifyGate
{
    /** Pure: open only for an enabled module with a stored secret. */
    public static function decide(bool $moduleActive, ?string $storedSecret): bool
    {
        return $moduleActive && $storedSecret !== null && $storedSecret !== '';
    }

    /** Reads only: never creates, alters or registers anything. Any failure keeps the gate shut. */
    public static function isOpen(string $moduleDirectory): bool
    {
        try {
            $module = QueryUtils::querySingleRow(
                "SELECT mod_active FROM modules WHERE mod_directory = ?",
                [$moduleDirectory]
            );
            $active = is_array($module) && (int) ($module['mod_active'] ?? 0) === 1;
            if (!$active || !QueryUtils::existsTable(DornSchema::SETTINGS_TABLE)) {
                return false;
            }
            $row = QueryUtils::querySingleRow(
                "SELECT setting_value FROM `" . DornSchema::SETTINGS_TABLE . "` WHERE setting_key = ?",
                [DornSettings::WEBHOOK_SECRET]
            );
            $secret = is_array($row) && is_string($row['setting_value'] ?? null) ? $row['setting_value'] : null;
            return self::decide($active, $secret);
        } catch (\Throwable $e) {
            error_log('DORN notify: could not check whether notifications are on: ' . $e->getMessage());
            return false;
        }
    }
}
