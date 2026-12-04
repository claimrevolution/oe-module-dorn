<?php

/**
 * The module's own settings (mod_dorn_settings), for values that belong to this OpenEMR's DORN
 * setup rather than to a user: the DORN environment the setup was made in, the cached answer
 * of the DornEnvironment endpoint, the webhook's settings (URL, encrypted secret, import mode,
 * notice user) and the compendium flags compendium pushes leave.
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
    /** The webhook URL exactly as the Labs API stored it: the aud every push token must carry. */
    public const WEBHOOK_URL = 'webhook_url';
    /** The webhook secret from PUT Webhook, encrypted with CryptoGen (never stored or shown in clear). */
    public const WEBHOOK_SECRET = 'webhook_secret';
    /** "auto" (the default) or "notify" (InboxDecision::MODE_*). */
    public const IMPORT_MODE = 'webhook_import_mode';
    /** The OpenEMR user who turned notifications on; notices go to them. */
    public const NOTICE_USER = 'notice_user';
    /** + lab guid: when a compendium push said the lab has a new compendium (UTC). Cleared by a successful install. */
    public const COMPENDIUM_AVAILABLE_PREFIX = 'compendium_available:';
    /** The newest ReadyItems order status change the background service has swept (UTC), so each change is handled once. */
    public const ORDERS_SWEPT_UNTIL = 'orders_swept_until';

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

    /**
     * Every setting whose key starts with $prefix, by the rest of the key.
     *
     * @return array<string, string>
     */
    public static function withPrefix(string $prefix): array
    {
        if (!DornSchema::ensure()) {
            return [];
        }
        try {
            $rows = QueryUtils::fetchRecords(
                "SELECT setting_key, setting_value FROM `mod_dorn_settings` WHERE setting_key LIKE ?",
                [addcslashes($prefix, '%_\\') . '%']
            );
        } catch (\Throwable) {
            return [];
        }
        $values = [];
        foreach ($rows as $row) {
            $values[substr((string) $row['setting_key'], strlen($prefix))] = (string) ($row['setting_value'] ?? '');
        }
        return $values;
    }

    public static function delete(string $key): void
    {
        if (!DornSchema::ensure()) {
            return;
        }
        QueryUtils::sqlStatementThrowException("DELETE FROM `mod_dorn_settings` WHERE setting_key = ?", [$key]);
    }
}
