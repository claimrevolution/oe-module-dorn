<?php

/**
 * GET api/Customer/v1/PrimaryRoutes/{primaryId}, as ConnectorApi::getPrimaryRoutes() returns it.
 *
 * @package OpenEMR
 * @link    https://www.open-emr.org
 * @author    Brad Sharp <brad.sharp@claimrev.com>
 * @copyright Copyright (c) 2026 Brad Sharp <brad.sharp@claimrev.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn\models;

final class PrimaryRoutesResponse
{
    public bool $isSuccess = false;
    public string $responseMessage = '';
    /** True when the call itself failed (ConnectorApi returned ""). */
    public bool $unreachable = false;
    /** True when DORN was read for every route. */
    public bool $dornChecked = false;
    /** @var array<int, PrimaryRouteView> */
    public array $routes = [];

    /** @param mixed $decoded what ConnectorApi::getData() returned */
    public static function fromApi(mixed $decoded): self
    {
        $response = new self();
        if ($decoded === '') {
            $response->unreachable = true;
            return $response;
        }
        if (!is_object($decoded)) {
            return $response;
        }
        $response->isSuccess = !empty($decoded->isSuccess);
        $response->responseMessage = (string) ($decoded->responseMessage ?? '');
        $response->dornChecked = !empty($decoded->dornChecked);
        $routes = $decoded->routes ?? [];
        foreach (is_iterable($routes) ? $routes : [] as $row) {
            if (is_object($row)) {
                $response->routes[] = PrimaryRouteView::fromApi($row);
            }
        }
        return $response;
    }
}
