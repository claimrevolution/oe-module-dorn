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

class ApiResponseViewModel
{
    public $isSuccess = false;
    public $responseMessage = "";
    /** Set by ConnectorApi only (never on the wire): the call gave up waiting, so the Labs API may still have done the work. */
    public $timedOut = false;
    public function __construct()
    {
    }
}
