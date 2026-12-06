<?php

/**
 * Brings the module's tables up to date on installs that predate them.
 *
 * table.sql only runs when the module is installed, and the module has no versioned upgrade
 * scripts, so a site that updates the module's files keeps its old tables. Like ZitadelKeyStore
 * does for mod_dorn_auth, this adds what is missing the first time a page needs it:
 *  - mod_dorn_settings, the module's own key/value settings;
 *  - mod_dorn_routes.dorn_environment, the DORN environment a route was created in. Routes that
 *    existed before it are DORN test routes (DORN production was not offered before), so they
 *    are marked 'test';
 *  - mod_dorn_routes.retired_at, set when "Retire DORN ... setup" retires a route;
 *  - mod_dorn_inbox, the pushes from the Labs API until they are handled (2.0.0 webhook);
 *  - mod_dorn_webhook_jti, the push token ids seen in the last 10 minutes (replay protection);
 *  - the DORN_Results background service (background_services), on, for installs whose table.sql predates it.
 * The same statements are in table.sql for new installs.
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
use OpenEMR\Modules\Dorn\Webhook\DornBackgroundService;

final class DornSchema
{
    /** Bump when ensure() learns a new change; installs at this version skip the checks. */
    public const VERSION = 3;

    /** The version that added mod_dorn_routes.dorn_environment. */
    private const ENVIRONMENT_VERSION = 1;

    public const SETTINGS_TABLE = 'mod_dorn_settings';
    public const ROUTES_TABLE = 'mod_dorn_routes';

    public const CREATE_SETTINGS = "CREATE TABLE IF NOT EXISTS `mod_dorn_settings` ("
        . "`setting_key` VARCHAR(64) NOT NULL PRIMARY KEY, "
        . "`setting_value` TEXT DEFAULT NULL, "
        . "`updated_at` DATETIME DEFAULT NULL"
        . ") ENGINE=InnoDB";

    public const CREATE_INBOX = "CREATE TABLE IF NOT EXISTS `mod_dorn_inbox` ("
        . "`id` BIGINT(20) NOT NULL AUTO_INCREMENT PRIMARY KEY, "
        . "`type` VARCHAR(20) NOT NULL, "
        . "`guid` VARCHAR(36) NOT NULL, "
        . "`order_number` VARCHAR(50) DEFAULT NULL, "
        . "`dedupe_key` VARCHAR(64) DEFAULT NULL, "
        . "`source` VARCHAR(10) NOT NULL DEFAULT 'push', "
        . "`state` VARCHAR(20) NOT NULL DEFAULT 'pending', "
        . "`attempts` INT NOT NULL DEFAULT 0, "
        . "`next_attempt_at` DATETIME DEFAULT NULL, "
        . "`claim_token` VARCHAR(32) DEFAULT NULL, "
        . "`claimed_until` DATETIME DEFAULT NULL, "
        . "`last_error` TEXT DEFAULT NULL, "
        . "`received_at` DATETIME NOT NULL, "
        . "`handled_at` DATETIME DEFAULT NULL, "
        . "UNIQUE KEY `uq_mod_dorn_inbox_dedupe` (`dedupe_key`), "
        . "KEY `ix_mod_dorn_inbox_due` (`state`, `next_attempt_at`)"
        . ") ENGINE=InnoDB";

    public const CREATE_JTI = "CREATE TABLE IF NOT EXISTS `mod_dorn_webhook_jti` ("
        . "`jti` VARCHAR(64) NOT NULL PRIMARY KEY, "
        . "`seen_at` DATETIME NOT NULL, "
        . "KEY `ix_mod_dorn_webhook_jti_seen` (`seen_at`)"
        . ") ENGINE=InnoDB";

    private const SCHEMA_VERSION_KEY = 'schema_version';

    private static ?bool $ready = null;

    /**
     * Whether the settings table and the routes' environment columns are there, adding them when
     * they are not. Checked once per request; false (logged) when the database refused a change or
     * the module's tables were never installed, in which case callers skip the environment checks.
     */
    public static function ensure(): bool
    {
        if (self::$ready !== null) {
            return self::$ready;
        }
        try {
            $installed = self::installedVersion();
            if ($installed >= self::VERSION) {
                return self::$ready = true;
            }
            QueryUtils::sqlStatementThrowException(self::CREATE_SETTINGS);
            if (!QueryUtils::existsTable(self::ROUTES_TABLE)) {
                // table.sql never ran; nothing else in the module works either.
                return self::$ready = false;
            }
            if (!self::hasColumn(self::ROUTES_TABLE, 'dorn_environment')) {
                self::addColumn("ALTER TABLE `mod_dorn_routes` ADD COLUMN `dorn_environment` VARCHAR(20) DEFAULT NULL", 'dorn_environment');
            }
            // Key the backfill on the recorded version, not on whether the column was just added: the
            // version is written only after every step below succeeds, so a backfill that failed or was
            // cut off runs again on the next request. Routes created later with an unknown environment
            // keep their NULL, because by then the version is recorded.
            if (self::owesEnvironmentBackfill($installed)) {
                QueryUtils::sqlStatementThrowException(<<<'SQL'
                    UPDATE `mod_dorn_routes` SET `dorn_environment` = 'test' WHERE `dorn_environment` IS NULL
                    SQL);
            }
            if (!self::hasColumn(self::ROUTES_TABLE, 'retired_at')) {
                self::addColumn("ALTER TABLE `mod_dorn_routes` ADD COLUMN `retired_at` DATETIME DEFAULT NULL", 'retired_at');
            }
            QueryUtils::sqlStatementThrowException(self::CREATE_INBOX);
            QueryUtils::sqlStatementThrowException(self::CREATE_JTI);
            DornBackgroundService::register(basename(dirname(__DIR__)));
            QueryUtils::sqlStatementThrowException(
                "INSERT INTO `mod_dorn_settings` (setting_key, setting_value, updated_at) VALUES (?, ?, NOW()) "
                . "ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = NOW()",
                [self::SCHEMA_VERSION_KEY, (string) self::VERSION]
            );
            return self::$ready = true;
        } catch (\Throwable $e) {
            error_log('DORN module: could not update its tables, so DORN environment checks and notifications are off: ' . $e->getMessage());
            return self::$ready = false;
        }
    }

    /** True until a version that includes the 'test' backfill is recorded, so a failed or interrupted backfill runs again. */
    public static function owesEnvironmentBackfill(int $installedVersion): bool
    {
        return $installedVersion < self::ENVIRONMENT_VERSION;
    }

    private static function installedVersion(): int
    {
        if (!QueryUtils::existsTable(self::SETTINGS_TABLE)) {
            return 0;
        }
        $row = QueryUtils::querySingleRow(
            "SELECT setting_value FROM `mod_dorn_settings` WHERE setting_key = ?",
            [self::SCHEMA_VERSION_KEY]
        );
        return is_array($row) ? (int) ($row['setting_value'] ?? 0) : 0;
    }

    private static function hasColumn(string $table, string $column): bool
    {
        $row = QueryUtils::querySingleRow(
            "SELECT 1 AS found FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?",
            [$table, $column]
        );
        return is_array($row) && !empty($row['found']);
    }

    /** Runs an ADD COLUMN, tolerating another request that added the same column first. */
    private static function addColumn(string $alter, string $column): void
    {
        try {
            QueryUtils::sqlStatementThrowException($alter);
        } catch (\Throwable $e) {
            if (!self::hasColumn(self::ROUTES_TABLE, $column)) {
                throw $e;
            }
        }
    }
}
