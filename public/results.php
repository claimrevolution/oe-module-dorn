<?php

/**
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 *
 * @author    Brad Sharp <brad.sharp@claimrev.com>
 * @author    Jerry Padgett <sjpadgett@gmail.com>
 * @copyright Copyright (c) 2022-2025 Brad Sharp <brad.sharp@claimrev.com>
 * @copyright Copyright (c) 2024-2025 Jerry Padgett <sjpadgett@gmail.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

require_once __DIR__ . "/../../../../globals.php";

use OpenEMR\Common\Acl\AccessDeniedHelper;
use OpenEMR\Common\Acl\AclMain;
use OpenEMR\Modules\Dorn\CsrfHelper;
use OpenEMR\Core\Header;
use OpenEMR\Modules\Dorn\ConnectorApi;
use OpenEMR\Modules\Dorn\DisplayHelper;
use OpenEMR\Modules\Dorn\Webhook\DornInbox;
use OpenEMR\Modules\Dorn\Webhook\InboxDecision;
use OpenEMR\Modules\Dorn\Webhook\ReadyItems;
use OpenEMR\Modules\Dorn\Webhook\WebhookSettings;
use OpenEMR\Modules\Dorn\ZitadelKeyStore;

//this is needed along with setupHeader() to get the pop up to appear

$tab = "results";
if (!AclMain::aclCheckCore('patients', 'lab')) {
    AccessDeniedHelper::denyWithTemplate("ACL check failed for patients/lab: DORN Pending Results", xl("DORN Pending Results"));
}

// What the Labs API says is waiting, shown above the search; nothing when the Labs API can't say.
$ready = ZitadelKeyStore::getKeyInfo() !== null ? ConnectorApi::getReadyItems() : ReadyItems::unavailable();
$inboxStates = DornInbox::resultStates($ready->resultGuids());
$importMode = WebhookSettings::importMode();

$datas = [];
$apiErrors = [];
$apiUnreachable = false;
if (!empty($_POST)) {
    if (isset($_POST['SubmitButton'])) {
        //check if form was submitted
        $response = ConnectorApi::searchPendingLabResults($_POST['form_labAcctNumber'] ?? '', $_POST['form_startDateTime'] ?? '', $_POST['form_endDateTime'] ?? '');
        $apiUnreachable = $response === '';
        $split = DisplayHelper::splitErrorRows($response);
        $datas = $split['rows'];
        $apiErrors = $split['errors'];
    }
}

?>
<!DOCTYPE html>
<html>
<head>
    <?php Header::setupHeader(['opener']); ?>
    <title><?php echo xlt("DORN Pending Results"); ?>  </title>
</head>
<script>
    function getResults(resultGuid) {
        // dialog calls restoreSession() to keep session alive
        // will keep
        top.restoreSession();
        let addTitle = '<i class="fa fa-download" style="width:20px;" aria-hidden="true"></i> ' + <?php echo xlj("Import Results"); ?>;
        let scriptTitle = 'get_lab_results.php?resultGuid=' + encodeURIComponent(resultGuid) + '&csrf_token_form=' + <?php echo js_url(CsrfHelper::collectCsrfToken()); ?>;
        dlgopen(scriptTitle, '_blank', 800, 750, false, addTitle);
    }

    // Reject only: accepting is part of the import (ReceiveHl7Results ACKs a result once it is
    // filed), so a standalone accept would take the result off DORN without importing it.
    // The popup asks for the reason and sends it.
    function rejectResults(resultGuid) {
        top.restoreSession();
        let addTitle = '<i class="fa fa-ban" style="width:20px;" aria-hidden="true"></i> ' + <?php echo xlj("Reject Results"); ?>;
        let scriptTitle = 'ack_lab_results.php?resultGuid=' + encodeURIComponent(resultGuid) + '&rejectResults=true&csrf_token_form=' + <?php echo js_url(CsrfHelper::collectCsrfToken()); ?>;
        dlgopen(scriptTitle, '_blank', 600, 450, false, addTitle);
    }
</script>
<body class="container-fluid">
    <div class="row">
        <div class="col">
            <?php
            require '../templates/navbar.php';
            ?>
        </div>
    </div>
    <?php if ($ready->available) { ?>
    <div class="row">
        <div class="col">
            <div class="card mb-3">
                <div class="card-body">
                    <h5 class="card-title"><?php echo xlt("Results ready"); ?> <span class="badge badge-primary"><?php echo text((string) count($ready->results)); ?></span></h5>
                    <?php if ($ready->results === []) { ?>
                        <p class="mb-0"><?php echo xlt("No results are waiting."); ?></p>
                    <?php } else { ?>
                        <table class="table table-sm table-striped mb-0">
                            <thead>
                            <tr>
                                <th scope="col"><?php echo xlt("Lab Name"); ?></th>
                                <th scope="col"><?php echo xlt("OrderNumber"); ?></th>
                                <th scope="col"><?php echo xlt("Has Abnormal Flags"); ?></th>
                                <th scope="col"><?php echo xlt("First Seen (UTC)"); ?></th>
                                <th scope="col"><?php echo xlt("Import"); ?></th>
                                <th scope="col"><?php echo xlt("Actions"); ?></th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($ready->results as $item) {
                                $inbox = $inboxStates[$item['resultGuid']] ?? null;
                                ?>
                                <tr>
                                    <td><?php echo text($item['labName']); ?></td>
                                    <td><?php echo text($item['orderNumber']); ?></td>
                                    <td><?php echo xlt(DisplayHelper::yesNo($item['hasAbnormalFlags'])); ?></td>
                                    <td><?php echo $item['firstSeenUtc'] !== '' ? text(gmdate('Y-m-d H:i', (int) strtotime($item['firstSeenUtc']))) : ''; ?></td>
                                    <td>
                                        <?php echo xlt(InboxDecision::readyLabel($inbox, $importMode)); ?>
                                        <?php if ($inbox !== null && $inbox['lastError'] !== '' && !$inbox['importing']) { ?>
                                            <div class="small text-danger"><?php echo text($inbox['lastError']); ?></div>
                                        <?php } ?>
                                    </td>
                                    <td>
                                        <button type="button" class="btn btn-primary btn-sm" onclick="getResults(<?php echo attr_js($item['resultGuid']); ?>)"><?php echo xlt('Retrieve Results'); ?></button>
                                        <button type="button" class="btn btn-danger btn-sm" onclick="rejectResults(<?php echo attr_js($item['resultGuid']); ?>)"><?php echo xlt('Reject Results'); ?></button>
                                    </td>
                                </tr>
                            <?php } ?>
                            </tbody>
                        </table>
                    <?php } ?>
                </div>
            </div>
        </div>
    </div>
    <?php } ?>
    <div class="row">
        <div class="col">
            <div class="card">
                <div class="card-body">
                    <h5 class="card-title"><?php echo xlt("DORN - Lab Pending Results"); ?></h5>
                    <div class="row">
                        <div class="col">
                            <form method="post" action="results.php">
                                <div class="row">
                                    <div class="col-md-4">
                                        <div class="form-group">
                                            <label for="form_labAcctNumber"><?php echo xlt("Lab Account Number") ?>:</label>
                                            <input type="text" class="form-control" id="form_labAcctNumber" name="form_labAcctNumber" value="<?php echo isset($_POST['form_labAcctNumber']) ? attr($_POST['form_labAcctNumber']) : '' ?>" />
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="form-group">
                                            <label for="form_startDateTime"><?php echo xlt("Start Date") ?>:</label>
                                            <input type="date" class="form-control" id="form_startDateTime" name="form_startDateTime" value="<?php echo isset($_POST['form_startDateTime']) ? attr($_POST['form_startDateTime']) : '' ?>" />
                                        </div>
                                    </div>

                                    <div class="col-md-4">
                                        <div class="form-group">
                                            <label for="form_endDateTime"><?php echo xlt("End Date") ?>:</label>
                                            <input type="date" class="form-control" id="form_endDateTime" name="form_endDateTime" value="<?php echo isset($_POST['form_endDateTime']) ? attr($_POST['form_endDateTime']) : '' ?>" />
                                        </div>
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="col-md-3">
                                        <button type="submit" name="SubmitButton" class="btn btn-primary mb-1" onclick="$('#loading').removeClass(('d-none'));"><?php echo xlt("Submit") ?></button>
                                        <i class="fa fa-gear fa-spin fa-2x text-primary d-none" id="loading" role="status" aria-hidden="true"></i>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col">
                            <?php
                            require '../templates/api_errors.php';
                            if (empty($datas)) {
                                echo xlt("No results found");
                            } else {
                                ?>
                                <table class="table table-striped table-hover">
                                    <thead>
                                    <tr>
                                        <th scope="col"><?php echo xlt("Lab Name") ?></th>
                                        <th scope="col"><?php echo xlt("AccountNumber") ?></th>
                                        <th scope="col"><?php echo xlt("Create Date(Utc)") ?></th>
                                        <th scope="col"><?php echo xlt("OrderNumber") ?></th>
                                        <th scope="col"><?php echo xlt("Status") ?></th>
                                        <th scope="col"><?php echo xlt("Has Abnormal Flags") ?></th>
                                        <th scope="col"><?php echo xlt("Actions") ?></th>
                                    </tr>
                                    </thead>
                                    <tbody>
                                    <?php
                                    foreach ($datas as $data) {
                                        ?>
                                        <tr>
                                            <td scope="row"><?php echo text($data->labName); ?></td>
                                            <td scope="row"><?php echo text($data->accountNumber); ?></td>
                                            <td scope="row"><?php echo !empty($data->createdDateTimeUtc) ? text(date('Y-m-d H:i:s', strtotime((string) $data->createdDateTimeUtc))) : ''; ?></td>
                                            <td scope="row"><?php echo text($data->orderNumber); ?></td>
                                            <td scope="row">
                                                <?php echo text($data->status); ?>
                                                <?php if ($ready->isResultReady($data->resultGuid ?? null)) { ?>
                                                    <span class="badge badge-info ml-1"><?php echo xlt("Ready"); ?></span>
                                                <?php } ?>
                                            </td>
                                            <td scope="row"><?php echo xlt(DisplayHelper::yesNo($data->hasAbnormalFlags ?? false)); ?></td>
                                            <td scope="row">
                                                <button type="button" class="btn btn-primary" onclick="getResults(<?php echo attr_js($data->resultGuid); ?>)"><?php echo xlt('Retrieve Results'); ?></button>

                                                <?php if (empty($data->isPending)) {
                                                    ?>
                                                    <button type="button" class="btn btn-danger" onclick="rejectResults(<?php echo attr_js($data->resultGuid); ?>)"><?php echo xlt('Reject Results'); ?></button>
                                                <?php } ?>
                                            </td>
                                        </tr>
                                        <?php
                                    }//end foreach
                                    ?>
                                    </tbody>
                                </table>
                                <?php
                            }//end empty data
                            ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
