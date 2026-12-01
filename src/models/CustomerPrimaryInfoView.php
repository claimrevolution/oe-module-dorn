<?php

/**
 *
 * @package OpenEMR
 * @link    https://www.open-emr.org
 *
 * @author    Brad Sharp <brad.sharp@claimrev.com>
 * @copyright Copyright (c) 2022-2026 Brad Sharp <brad.sharp@claimrev.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

namespace OpenEMR\Modules\Dorn\models;

class CustomerPrimaryInfoView implements \JsonSerializable
{
    public $accountNumber = "";
    public $npi = "";
    public $primaryId;
    public $primaryName = "";
    public $primaryPhone = "";
    public $primaryEmail = "";
    public $primaryAddress1 = "";
    public $primaryAddress2 = "";
    public $primaryCity = "";
    public $primaryState = "";
    public $primaryZipCode = "";
    /** From SearchPrimaryInfo: how many lab routes use this primary; null from a Labs API that doesn't say. Never sent. */
    public ?int $routeCount = null;
    /** From SearchPrimaryInfo: when the Labs API last saved it (ISO 8601, UTC); null when it doesn't say. Never sent. */
    public ?string $lastModifiedUtc = null;

    public function __construct()
    {
    }

    public static function loadByPost($postData)
    {
        $model = new CustomerPrimaryInfoView();
        // Account number is resolved server-side from the auth token; the form has
        // no such field. Guard every read so a missing field can't warn/fatal.
        $model->primaryId = $postData["form_primaryId"] ?? "";
        $model->accountNumber = $postData["form_account_number"] ?? "";
        $model->npi = $postData["form_npi"] ?? "";
        $model->primaryName = $postData["form_name"] ?? "";
        $model->primaryPhone = $postData["form_phone"] ?? "";
        $model->primaryEmail = $postData["form_email"] ?? "";
        $model->primaryAddress1 = $postData["form_address1"] ?? "";
        $model->primaryAddress2 = $postData["form_address2"] ?? "";
        $model->primaryCity = $postData["form_city"] ?? "";
        $model->primaryState = $postData["form_state"] ?? "";
        $model->primaryZipCode = $postData["form_zip"] ?? "";
        if ($model->primaryId == "") {
            $model->primaryId = null;
        }


        return $model;
    }

    /** One item of GET api/Customer/v1/SearchPrimaryInfo. */
    public static function fromApi(object $row): self
    {
        $model = new self();
        $model->accountNumber = (string) ($row->accountNumber ?? '');
        $model->npi = (string) ($row->npi ?? '');
        $primaryId = (string) ($row->primaryId ?? '');
        $model->primaryId = $primaryId === '' ? null : $primaryId;
        $model->primaryName = (string) ($row->primaryName ?? '');
        $model->primaryPhone = (string) ($row->primaryPhone ?? '');
        $model->primaryEmail = (string) ($row->primaryEmail ?? '');
        $model->primaryAddress1 = (string) ($row->primaryAddress1 ?? '');
        $model->primaryAddress2 = (string) ($row->primaryAddress2 ?? '');
        $model->primaryCity = (string) ($row->primaryCity ?? '');
        $model->primaryState = (string) ($row->primaryState ?? '');
        $model->primaryZipCode = (string) ($row->primaryZipCode ?? '');
        $model->routeCount = isset($row->routeCount) && is_numeric($row->routeCount) ? (int) $row->routeCount : null;
        $model->lastModifiedUtc = isset($row->lastModifiedUtc) && is_string($row->lastModifiedUtc) ? $row->lastModifiedUtc : null;
        return $model;
    }

    /**
     * The SaveCustomerPrimaryInfo body: the save fields only. routeCount and lastModifiedUtc are the
     * Labs API's to set, so they are never sent.
     *
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'accountNumber' => $this->accountNumber,
            'npi' => $this->npi,
            'primaryId' => $this->primaryId,
            'primaryName' => $this->primaryName,
            'primaryPhone' => $this->primaryPhone,
            'primaryEmail' => $this->primaryEmail,
            'primaryAddress1' => $this->primaryAddress1,
            'primaryAddress2' => $this->primaryAddress2,
            'primaryCity' => $this->primaryCity,
            'primaryState' => $this->primaryState,
            'primaryZipCode' => $this->primaryZipCode,
        ];
    }
}
