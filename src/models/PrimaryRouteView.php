<?php

/**
 * One route of GET api/Customer/v1/PrimaryRoutes/{primaryId}: the local route and what DORN has on it.
 *
 * @package OpenEMR
 * @link    https://www.open-emr.org
 * @author    Brad Sharp <brad.sharp@claimrev.com>
 * @copyright Copyright (c) 2026 Brad Sharp <brad.sharp@claimrev.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn\models;

final class PrimaryRouteView
{
    /** Null when the route has no DORN route guid (it can't be read or updated on DORN). */
    public ?string $routeGuid = null;
    public string $labName = '';
    public string $labAccountNumber = '';
    public string $routeStatus = '';
    /** What DORN has on the route: name, phone, email, address {address1, address2, city, state, zipCode}; null when not read. */
    public ?object $dorn = null;
    /** Why DORN wasn't read; '' when it was. */
    public string $dornError = '';
    /** @var array<int, string> the fields that differ from the saved primary: name, phone, email, address */
    public array $differences = [];

    public static function fromApi(object $row): self
    {
        $route = new self();
        $guid = trim((string) ($row->routeGuid ?? ''));
        $route->routeGuid = $guid === '' ? null : $guid;
        $route->labName = (string) ($row->labName ?? '');
        $route->labAccountNumber = (string) ($row->labAccountNumber ?? '');
        $route->routeStatus = (string) ($row->routeStatus ?? '');
        $route->dorn = isset($row->dorn) && is_object($row->dorn) ? $row->dorn : null;
        $route->dornError = (string) ($row->dornError ?? '');
        $differences = $row->differences ?? [];
        foreach (is_iterable($differences) ? $differences : [] as $field) {
            if (is_string($field) && $field !== '') {
                $route->differences[] = $field;
            }
        }
        return $route;
    }
}
