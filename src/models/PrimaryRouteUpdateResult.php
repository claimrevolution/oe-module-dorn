<?php

/**
 * One route's result from POST api/Customer/v1/PrimaryRoutes/{primaryId}/Update.
 *
 * @package OpenEMR
 * @link    https://www.open-emr.org
 * @author    Brad Sharp <brad.sharp@claimrev.com>
 * @copyright Copyright (c) 2026 Brad Sharp <brad.sharp@claimrev.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn\models;

final class PrimaryRouteUpdateResult
{
    public const UPDATED = 'updated';
    public const SKIPPED = 'skipped';
    public const REFUSED = 'refused';

    public ?string $routeGuid = null;
    public string $labName = '';
    public string $labAccountNumber = '';
    /** updated, skipped (no route guid) or refused; anything else the Labs API sends is kept lower-cased. */
    public string $status = '';
    /** DORN's HTTP status for a refused route; null when there is none. */
    public ?int $dornStatusCode = null;
    /** DORN's reason for a refusal, or the Labs API's note. */
    public string $message = '';

    public static function fromApi(object $row): self
    {
        $result = new self();
        $guid = trim((string) ($row->routeGuid ?? ''));
        $result->routeGuid = $guid === '' ? null : $guid;
        $result->labName = (string) ($row->labName ?? '');
        $result->labAccountNumber = (string) ($row->labAccountNumber ?? '');
        $result->status = strtolower(trim((string) ($row->status ?? '')));
        $result->dornStatusCode = isset($row->dornStatusCode) && is_numeric($row->dornStatusCode) ? (int) $row->dornStatusCode : null;
        $result->message = (string) ($row->message ?? '');
        return $result;
    }
}
