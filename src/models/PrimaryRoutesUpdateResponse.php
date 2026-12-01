<?php

/**
 * POST api/Customer/v1/PrimaryRoutes/{primaryId}/Update, as ConnectorApi::updatePrimaryRoutes() returns it.
 * The call succeeds even when DORN refuses some routes; the results say which.
 *
 * @package OpenEMR
 * @link    https://www.open-emr.org
 * @author    Brad Sharp <brad.sharp@claimrev.com>
 * @copyright Copyright (c) 2026 Brad Sharp <brad.sharp@claimrev.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn\models;

final class PrimaryRoutesUpdateResponse
{
    public bool $isSuccess = false;
    public string $responseMessage = '';
    /** The module stopped waiting for the Labs API, which may still have updated some or all of the routes. */
    public bool $timedOut = false;
    /** @var array<int, PrimaryRouteUpdateResult> */
    public array $results = [];

    /** @param mixed $decoded what ConnectorApi::postData() returned */
    public static function fromApi(mixed $decoded): self
    {
        $response = new self();
        if (!is_object($decoded)) {
            return $response;
        }
        $response->isSuccess = !empty($decoded->isSuccess);
        $response->responseMessage = (string) ($decoded->responseMessage ?? '');
        $response->timedOut = !empty($decoded->timedOut);
        $results = $decoded->results ?? [];
        foreach (is_iterable($results) ? $results : [] as $row) {
            if (is_object($row)) {
                $response->results[] = PrimaryRouteUpdateResult::fromApi($row);
            }
        }
        return $response;
    }
}
