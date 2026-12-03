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

class ReceiveResultsResponseModel
{
    public $labGuid;
    public $resultsGuid;
    public $resultsCount;
    public $log;
    public $isSuccess;
    public $isUnsolicited;
    public $orderNumber;
    public $message;
    public $resultsParseMsg;
    public $parseMsgArray;
    /** True when nothing came back from the Labs API (no result, or a failed DORN call): worth trying again later. */
    public $fetchFailed = false;

    public function __construct()
    {
    }
}
