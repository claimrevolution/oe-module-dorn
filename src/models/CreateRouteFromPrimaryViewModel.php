<?php

/**
 *
 * @package OpenEMR
 * @link    https://www.open-emr.org
 *
 * @author    Brad Sharp <brad.sharp@claimrev.com>
 * @copyright Copyright (c) 2022-2025 Brad Sharp <brad.sharp@claimrev.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

 namespace OpenEMR\Modules\Dorn\models;

class CreateRouteFromPrimaryViewModel
{
    public $npi = "";
    public $labGuid;
    public $labAccountNumber;
    public mixed $clientSiteId;
    public mixed $eulaVersion;
    public bool $eulaAcceptance;
    public mixed $eulaAccepterFullName;
    public mixed $eulaAcceptanceDateTimeUtc;

    public function __construct()
    {
    }

    /**
     * @param array<string, mixed> $postData the Create Route form
     * @param int|null $now when the EULA is accepted (Unix time); the save time when null. The
     *                      acceptance time is always set here, never taken from the form.
     */
    public static function loadByPost($postData, ?int $now = null)
    {
        $model = new CreateRouteFromPrimaryViewModel();
        $model->npi = $postData["form_primaries"] ?? "";
        $model->labGuid = $postData["form_labGuid"] ?? "";
        $model->labAccountNumber = $postData["form_labAcctNumber"] ?? "";
        $model->clientSiteId = $postData["form_clientSiteId"] ?? "";
        $model->eulaVersion = $postData["form_eulaVersion"] ?? "";
        $model->eulaAccepterFullName = $postData["form_eulaAccepterFullName"] ?? "";
        $model->eulaAcceptance = isset($postData["form_eulaAcceptance"]) && (bool)$postData["form_eulaAcceptance"];
        $model->eulaAcceptanceDateTimeUtc = $model->eulaAcceptance
            ? gmdate('Y-m-d\TH:i:s\Z', $now ?? time())
            : "";

        return $model;
    }
}
