<?php

/**
 * Shows the errors a list page got back from the DORN API, so a failed call
 * doesn't look like "no data".
 *
 * @package OpenEMR
 * @link    https://www.open-emr.org
 *
 * @author    Brad Sharp <brad.sharp@claimrev.com>
 * @copyright Copyright (c) 2026 Brad Sharp <brad.sharp@claimrev.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

/**
 * @var array<int, string> $apiErrors messages from rows with isSuccess === false ('' when the API gave none)
 * @var bool $apiUnreachable true when the call itself failed (ConnectorApi returned "")
 */

$apiErrors = $apiErrors ?? [];
$apiUnreachable = $apiUnreachable ?? false;

if ($apiUnreachable) { ?>
    <div class="alert alert-danger my-2" role="alert">
        <?php echo xlt("Could not get a response from the lab service. Check the Connectivity tab; details are in the OpenEMR error log."); ?>
    </div>
<?php }
foreach (array_unique($apiErrors) as $apiError) { ?>
    <div class="alert alert-danger my-2" role="alert">
        <?php echo $apiError !== '' ? text($apiError) : xlt("The lab service reported an error."); ?>
    </div>
<?php }
