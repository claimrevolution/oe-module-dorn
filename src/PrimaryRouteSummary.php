<?php

/**
 * What Configure Primary says about a primary's routes on DORN: "matches DORN", "DORN has a
 * different phone / address", or "couldn't check DORN"; whether "Also update the N lab routes on
 * DORN" starts ticked; and the tally of an update. Pure: the page translates the labels.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @author    Brad Sharp <brad.sharp@claimrev.com>
 * @copyright Copyright (c) 2026 Brad Sharp <brad.sharp@claimrev.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn;

use OpenEMR\Modules\Dorn\models\PrimaryRouteUpdateResult;
use OpenEMR\Modules\Dorn\models\PrimaryRouteView;

final class PrimaryRouteSummary
{
    public const MATCHES = 'matches';
    public const DIFFERS = 'differs';
    public const UNCHECKED = 'unchecked';

    /** The Labs API's difference names, in the order the page lists them, with their (untranslated) labels. */
    public const FIELD_LABELS = [
        'name' => 'name',
        'phone' => 'phone',
        'email' => 'email',
        'address' => 'address',
    ];

    /**
     * unchecked when DORN wasn't read for the route, differs when any field differs, else matches.
     * fields: the untranslated labels of the differing fields, known ones first in FIELD_LABELS
     * order, then any the module doesn't know as the Labs API named them.
     *
     * @return array{kind: string, fields: array<int, string>}
     */
    public static function describe(PrimaryRouteView $route): array
    {
        if ($route->dorn === null) {
            return ['kind' => self::UNCHECKED, 'fields' => []];
        }
        $differences = array_values(array_unique(array_map('strtolower', $route->differences)));
        if ($differences === []) {
            return ['kind' => self::MATCHES, 'fields' => []];
        }
        $fields = [];
        foreach (self::FIELD_LABELS as $key => $label) {
            if (in_array($key, $differences, true)) {
                $fields[] = $label;
            }
        }
        foreach ($differences as $key) {
            if (!array_key_exists($key, self::FIELD_LABELS)) {
                $fields[] = $key;
            }
        }
        return ['kind' => self::DIFFERS, 'fields' => $fields];
    }

    /** @param array<int, PrimaryRouteView> $routes */
    public static function differingCount(array $routes): int
    {
        return count(array_filter($routes, fn(PrimaryRouteView $r) => self::describe($r)['kind'] === self::DIFFERS));
    }

    /**
     * The routes an update can reach: those with a DORN route guid. This is the N in
     * "Also update the N lab routes on DORN".
     *
     * @param array<int, PrimaryRouteView> $routes
     */
    public static function updatableCount(array $routes): int
    {
        return count(array_filter($routes, fn(PrimaryRouteView $r) => $r->routeGuid !== null));
    }

    /**
     * The box starts ticked when any route differs. A route DORN couldn't be read for doesn't tick it.
     *
     * @param array<int, PrimaryRouteView> $routes
     */
    public static function tickUpdateByDefault(array $routes): bool
    {
        return self::differingCount($routes) > 0;
    }

    /**
     * What DORN has for each differing field, for the route table's tooltip. The address is
     * "address1 address2, City, ST 12345" with blank parts left out.
     *
     * @return array<string, string> label => DORN's value
     */
    public static function dornValues(PrimaryRouteView $route): array
    {
        $described = self::describe($route);
        if ($described['kind'] !== self::DIFFERS || $route->dorn === null) {
            return [];
        }
        $dorn = $route->dorn;
        $values = [];
        foreach ($described['fields'] as $field) {
            $values[$field] = match ($field) {
                'name' => trim((string) ($dorn->name ?? '')),
                'phone' => trim((string) ($dorn->phone ?? '')),
                'email' => trim((string) ($dorn->email ?? '')),
                'address' => self::formatAddress($dorn->address ?? null),
                default => '',
            };
        }
        return $values;
    }

    /**
     * How many routes were updated, skipped and refused. A status the module doesn't know counts as
     * refused, so it is never reported as a success.
     *
     * @param array<int, PrimaryRouteUpdateResult> $results
     * @return array{updated: int, skipped: int, refused: int}
     */
    public static function outcome(array $results): array
    {
        $tally = ['updated' => 0, 'skipped' => 0, 'refused' => 0];
        foreach ($results as $result) {
            $key = match ($result->status) {
                PrimaryRouteUpdateResult::UPDATED => 'updated',
                PrimaryRouteUpdateResult::SKIPPED => 'skipped',
                default => 'refused',
            };
            $tally[$key]++;
        }
        return $tally;
    }

    /**
     * The alert level for an update: success when nothing was refused, warning otherwise.
     *
     * @param array{updated: int, skipped: int, refused: int} $outcome
     */
    public static function outcomeLevel(array $outcome): string
    {
        return ($outcome['refused'] ?? 0) === 0 ? 'success' : 'warning';
    }

    private static function formatAddress(mixed $address): string
    {
        if (!is_object($address)) {
            return '';
        }
        $street = trim(trim((string) ($address->address1 ?? '')) . ' ' . trim((string) ($address->address2 ?? '')));
        $cityStateZip = DisplayHelper::formatCityStateZip($address->city ?? '', $address->state ?? '', $address->zipCode ?? '');
        if ($street !== '' && $cityStateZip !== '') {
            return $street . ', ' . $cityStateZip;
        }
        return $street . $cityStateZip;
    }
}
