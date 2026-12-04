<?php

/**
 * The DORN environment (test or production) ClaimRev puts a customer on, and the rules for an
 * OpenEMR whose DORN setup was built in one environment while its key is now in the other.
 *
 * Pure code: nothing here touches the database or the API, so it is unit tested.
 * Strings are returned untranslated; pages pass them through xlt().
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @author    Brad Sharp <brad.sharp@claimrev.com>
 * @copyright Copyright (c) 2026 Brad Sharp <brad.sharp@claimrev.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn;

final class DornEnvironment
{
    /** DORN's UAT system (palladium). */
    public const TEST = 'test';
    public const PRODUCTION = 'production';

    /** procedure_providers.name is varchar(255). */
    public const PROVIDER_NAME_MAX = 255;

    /** "test" or "production" from the API (any case, surrounding spaces ignored), otherwise null. */
    public static function parse(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $value = strtolower(trim($value));
        return in_array($value, [self::TEST, self::PRODUCTION], true) ? $value : null;
    }

    /** The label shown for an environment; "Unknown" when the API didn't say. */
    public static function label(?string $environment): string
    {
        return match ($environment) {
            self::TEST => 'Test (UAT)',
            self::PRODUCTION => 'Production',
            default => 'Unknown',
        };
    }

    /** The environment's name as the module's messages use it: "DORN test" or "DORN production". */
    public static function dornName(string $environment): string
    {
        return $environment === self::PRODUCTION ? 'DORN production' : 'DORN test';
    }

    /**
     * True when the key's environment and the environment the local setup was made in are both
     * known and differ. Then route creation, compendium install and ordering must wait until the
     * old setup is retired, so one OpenEMR never mixes the two. An unknown side never blocks.
     */
    public static function isMismatch(?string $currentEnvironment, ?string $setupEnvironment): bool
    {
        return $currentEnvironment !== null && $setupEnvironment !== null && $currentEnvironment !== $setupEnvironment;
    }

    /** The banner text for a mismatch (see isMismatch). */
    public static function mismatchMessage(string $setupEnvironment): string
    {
        return $setupEnvironment === self::PRODUCTION
            ? 'Your DORN setup was made on DORN production. Retire it to start on test.'
            : 'Your DORN setup was made on DORN test. Retire it to start on production.';
    }

    /** The label of the button that retires a setup made in $setupEnvironment. */
    public static function retireButtonLabel(string $setupEnvironment): string
    {
        return $setupEnvironment === self::PRODUCTION ? 'Retire DORN production setup' : 'Retire DORN test setup';
    }

    /** The suffix a retired procedure provider gets: " (DORN test)" or " (DORN production)". */
    public static function retiredSuffix(string $environment): string
    {
        return ' (' . self::dornName($environment) . ')';
    }

    /**
     * A retired procedure provider's name: the suffix added once (retiring twice doesn't stack it),
     * trimming the name so the result still fits the column.
     */
    public static function retiredName(string $name, string $environment, int $maxLength = self::PROVIDER_NAME_MAX): string
    {
        $suffix = self::retiredSuffix($environment);
        $name = rtrim($name);
        if (str_ends_with($name, $suffix)) {
            return $name;
        }
        $room = max(0, $maxLength - mb_strlen($suffix));
        if (mb_strlen($name) > $room) {
            $name = rtrim(mb_substr($name, 0, $room));
        }
        return $name . $suffix;
    }

    /**
     * The environment a setup was made in, from the environments of its active routes: the one
     * value they share, or null when there are none or they disagree (which the module never
     * writes, so it is left to staff rather than guessed).
     *
     * @param array<int, mixed> $routeEnvironments
     */
    public static function setupFromRoutes(array $routeEnvironments): ?string
    {
        $found = [];
        foreach ($routeEnvironments as $value) {
            $environment = self::parse($value);
            if ($environment !== null) {
                $found[$environment] = true;
            }
        }
        return count($found) === 1 ? (string) array_key_first($found) : null;
    }
}
