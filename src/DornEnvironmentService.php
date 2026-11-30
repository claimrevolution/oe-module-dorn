<?php

/**
 * This OpenEMR's DORN environment: the one ClaimRev put the key's account on (asked from the API
 * and cached), the one the local setup was made in, and retiring a setup after the key moves to
 * the other environment.
 *
 * The API's answer is cached in mod_dorn_settings for a few minutes (DornEnvironmentStatus TTLs)
 * rather than in the PHP session: the key is shared by the whole OpenEMR, the cache then serves
 * every user, and module code never has to write the session on OpenEMR lines that handle it
 * differently. Saving, testing or removing the key on the Setup tab clears it.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @author    Brad Sharp <brad.sharp@claimrev.com>
 * @copyright Copyright (c) 2026 Brad Sharp <brad.sharp@claimrev.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn;

use OpenEMR\Modules\Dorn\Compat\AuditLoggerCompat;
use OpenEMR\Modules\Dorn\Compat\SessionCompat;

final class DornEnvironmentService
{
    /** This request's answer, so a page that checks several times asks once. */
    private static ?DornEnvironmentStatus $current = null;

    /**
     * The key's DORN environment: from this request, else the cache while it is fresh, else the API.
     * $refresh skips the cache (Connectivity and the Setup tab's connection test do).
     */
    public static function current(bool $refresh = false): DornEnvironmentStatus
    {
        if (!$refresh && self::$current !== null) {
            return self::$current;
        }
        if (ZitadelKeyStore::getKeyInfo() === null) {
            return self::$current = DornEnvironmentStatus::noKey();
        }
        $now = time();
        if (!$refresh) {
            $raw = DornSettings::get(DornSettings::ENVIRONMENT_CACHE);
            $cached = $raw !== null ? DornEnvironmentStatus::fromArray(json_decode($raw, true)) : null;
            if ($cached !== null && $cached->isFresh($now)) {
                return self::$current = $cached;
            }
        }
        try {
            $result = ConnectorApi::getDornEnvironmentResult();
            $status = DornEnvironmentStatus::fromResponse($result['status'], $result['body'], $now);
        } catch (\Throwable $e) {
            error_log('DORN environment lookup failed: ' . $e->getMessage());
            $status = new DornEnvironmentStatus(DornEnvironmentStatus::STATE_ERROR, null, '', 0, $now);
        }
        try {
            DornSettings::set(DornSettings::ENVIRONMENT_CACHE, (string) json_encode($status->toArray()));
        } catch (\Throwable) {
            // Not cached: the next page asks again.
        }
        return self::$current = $status;
    }

    /** Forget the cached answer, e.g. after the key is saved or removed. */
    public static function clearCache(): void
    {
        self::$current = null;
        try {
            DornSettings::delete(DornSettings::ENVIRONMENT_CACHE);
        } catch (\Throwable) {
            // Nothing cached.
        }
    }

    /**
     * The DORN environment this OpenEMR's setup was made in, or null before any route exists (or
     * when the module couldn't add its columns). Installs from before this setting take it from
     * their active routes and remember it.
     */
    public static function setupEnvironment(): ?string
    {
        if (!DornSchema::ensure()) {
            return null;
        }
        $saved = DornEnvironment::parse(DornSettings::get(DornSettings::SETUP_ENVIRONMENT));
        if ($saved !== null) {
            return $saved;
        }
        $environments = [];
        $rows = sqlStatement("SELECT DISTINCT dorn_environment FROM mod_dorn_routes WHERE retired_at IS NULL");
        while ($row = sqlFetchArray($rows)) {
            $environments[] = $row['dorn_environment'] ?? null;
        }
        $derived = DornEnvironment::setupFromRoutes($environments);
        if ($derived !== null) {
            self::saveSetupEnvironment($derived);
        }
        return $derived;
    }

    /** After a route is created: the first route of a new setup decides its environment. */
    public static function recordRouteEnvironment(?string $environment): void
    {
        if ($environment !== null && self::setupEnvironment() === null) {
            self::saveSetupEnvironment($environment);
        }
    }

    /**
     * The environment of a setup the key no longer matches (see DornEnvironment::isMismatch), or
     * null when nothing is blocked. Route creation, compendium install and ordering check this.
     */
    public static function mismatchedSetup(): ?string
    {
        $status = self::current();
        if (!$status->isKnown()) {
            return null;
        }
        $setup = self::setupEnvironment();
        return DornEnvironment::isMismatch($status->environment, $setup) ? $setup : null;
    }

    /**
     * Retire the setup made in $setupEnvironment so the OpenEMR can start on $newEnvironment:
     * its active mod_dorn_routes rows are marked retired; the procedure providers they used are
     * deactivated and renamed with a " (DORN test)" style suffix, keeping them (and every past
     * order's lab) in place; their compendium tests are made inactive; and $newEnvironment becomes
     * the setup environment. Routes created while the environment was unknown are retired too.
     *
     * @return array{routes: int, providers: int}
     */
    public static function retireSetup(string $setupEnvironment, string $newEnvironment): array
    {
        if (!DornSchema::ensure()) {
            throw new \RuntimeException('The module could not update its tables; see the OpenEMR error log.');
        }
        $ppids = [];
        $routes = 0;
        $rows = sqlStatement(
            "SELECT ppid FROM mod_dorn_routes WHERE retired_at IS NULL AND (dorn_environment = ? OR dorn_environment IS NULL)",
            [$setupEnvironment]
        );
        while ($row = sqlFetchArray($rows)) {
            $routes++;
            if (!empty($row['ppid'])) {
                $ppids[(int) $row['ppid']] = true;
            }
        }

        $providers = 0;
        sqlBeginTrans();
        try {
            sqlStatement(
                "UPDATE mod_dorn_routes SET retired_at = NOW() WHERE retired_at IS NULL AND (dorn_environment = ? OR dorn_environment IS NULL)",
                [$setupEnvironment]
            );
            foreach (array_keys($ppids) as $ppid) {
                // A provider an active route of the new environment uses stays as it is.
                $stillUsed = sqlQuery("SELECT 1 AS used FROM mod_dorn_routes WHERE ppid = ? AND retired_at IS NULL LIMIT 1", [$ppid]);
                if (!empty($stillUsed)) {
                    continue;
                }
                $provider = sqlQuery("SELECT name FROM procedure_providers WHERE ppid = ?", [$ppid]);
                if (empty($provider)) {
                    continue;
                }
                sqlStatement(
                    "UPDATE procedure_providers SET active = 0, name = ? WHERE ppid = ?",
                    [DornEnvironment::retiredName((string) ($provider['name'] ?? ''), $setupEnvironment), $ppid]
                );
                sqlStatement("UPDATE procedure_type SET activity = 0 WHERE lab_id = ? AND procedure_type != 'grp'", [$ppid]);
                $providers++;
            }
            DornSettings::set(DornSettings::SETUP_ENVIRONMENT, $newEnvironment);
            sqlCommitTrans();
        } catch (\Throwable $e) {
            sqlRollbackTrans();
            throw $e;
        }

        try {
            AuditLoggerCompat::logger()->newEvent(
                'other',
                SessionCompat::get('authUser'),
                SessionCompat::get('authProvider'),
                1,
                "DORN: retired the " . DornEnvironment::dornName($setupEnvironment) . " setup ($routes routes, $providers procedure providers) to start on " . DornEnvironment::dornName($newEnvironment)
            );
        } catch (\Throwable) {
            // The retire is done; only its audit entry is missing.
        }
        return ['routes' => $routes, 'providers' => $providers];
    }

    private static function saveSetupEnvironment(string $environment): void
    {
        try {
            DornSettings::set(DornSettings::SETUP_ENVIRONMENT, $environment);
        } catch (\Throwable $e) {
            error_log('DORN module: could not save the setup environment: ' . $e->getMessage());
        }
    }
}
