<?php

/**
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 *
 * @author    Brad Sharp <brad.sharp@claimrev.com>
 * @copyright Copyright (c) 2022 Brad Sharp <brad.sharp@claimrev.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

require_once "../../../../globals.php";

use OpenEMR\Common\Acl\AccessDeniedHelper;
use OpenEMR\Common\Acl\AclMain;
use OpenEMR\Core\Header;
use OpenEMR\Modules\Dorn\ConnectorApi;
use OpenEMR\Modules\Dorn\CsrfHelper;
use OpenEMR\Modules\Dorn\DisplayHelper;
use OpenEMR\Modules\Dorn\LabRouteSetup;

//this is needed along with setupHeader() to get the pop up to appear

$tab = "routes";
$pageTitle = xl("DORN - Routes");
if (!AclMain::aclCheckCore('admin', 'users')) {
    AccessDeniedHelper::denyWithTemplate("ACL check failed for admin/users: DORN - Routes", $pageTitle);
}

$datas = [];
$apiErrors = [];
$apiUnreachable = false;
$deleteMessage = '';
$deleteOk = false;
$loadRoutes = false;

if (!empty($_POST)) {
    CsrfHelper::checkCsrfInput(INPUT_POST, dieOnFail: true);
    $loadRoutes = isset($_POST['SubmitButton']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    $labGuid = $_POST['labGuid'] ?? '';
    $accountNumber = $_POST['accountNumber'] ?? '';
    $result = ConnectorApi::deleteRoutesFromDorn($labGuid, $accountNumber);
    $deleteOk = is_object($result) && !empty($result->isSuccess);
    if ($deleteOk) {
        // DORN no longer has the route: drop it here too so OpenEMR stops offering it for orders.
        LabRouteSetup::removeLocalRoute($labGuid, $accountNumber);
        $deleteMessage = xl('The route was deleted.');
    } else {
        $deleteMessage = (is_object($result) && !empty($result->responseMessage))
            ? $result->responseMessage
            : xl('The route could not be deleted: no response from the lab service.');
    }
    $loadRoutes = true;
}

if ($loadRoutes) {
    $response = ConnectorApi::getRoutesFromDorn();
    $apiUnreachable = $response === '';
    $split = DisplayHelper::splitErrorRows($response);
    $datas = $split['rows'];
    $apiErrors = $split['errors'];
}
?>
<html lang="">
<head>
    <?php Header::setupHeader(); ?>
    <title> <?php echo text($pageTitle); ?>  </title>
</head>
<body>
    <div class="row">
        <div class="col">
            <?php
            require '../templates/navbar.php';
            ?>
        </div>
    </div>
    <div class="row">
        <div class="col">
            <div class="card">
                <div class="card-body">
                    <h5 class="card-title"><?php echo xlt("DORN - Routes"); ?></h5>
                    <div class="row">
                        <div class="col">
                            <form method="post" action="routes.php">
                                <input type="hidden" name="csrf_token_form" value="<?php echo attr(CsrfHelper::collectCsrfToken()); ?>" />
                                <div class="row">
                                    <div class="col-md-1">
                                        <button type="submit" name="SubmitButton" class="btn btn-primary" onclick="$('#loading').removeClass(('d-none'));"><?php echo xlt("Submit") ?></button>
                                        <i class="fa fa-gear fa-spin fa-2x text-primary d-none" id="loading" role="status" aria-hidden="true"></i>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col">
                            <?php if ($deleteMessage !== '') : ?>
                                <div class="alert <?php echo $deleteOk ? 'alert-success' : 'alert-danger'; ?> my-3" role="alert">
                                    <?php echo text($deleteMessage); ?>
                                </div>
                            <?php endif; ?>
                            <?php require '../templates/api_errors.php'; ?>
                            <?php if (empty($datas)) : ?>
                                <div class="alert alert-info my-3">
                                    <?php echo xlt("No routes found"); ?>
                                </div>
                            <?php else : ?>
                                <table class="table table-hover table-striped">
                                    <thead>
                                    <tr>
                                        <th scope="col"><?php echo xlt("Lab") ?></th>
                                        <th scope="col"><?php echo xlt("Lab Account Number") ?></th>
                                        <th scope="col"><?php echo xlt("Primary") ?></th>
                                        <th scope="col"><?php echo xlt("Phone") ?></th>
                                        <th scope="col"><?php echo xlt("Email") ?></th>
                                        <th scope="col"><?php echo xlt("Status") ?></th>
                                        <th scope="col"><?php echo xlt("Created (UTC)") ?></th>
                                        <th scope="col"><?php echo xlt("Actions") ?></th>
                                    </tr>
                                    </thead>
                                    <tbody>
                                    <?php foreach ($datas as $data) : ?>
                                        <tr>
                                            <td scope="row"><?php echo text($data->labName) ?></td>
                                            <td scope="row"><?php echo text($data->accountNumber) ?></td>
                                            <td scope="row"><?php echo text($data->primaryName) ?></td>
                                            <td scope="row"><?php echo text($data->primaryPhone) ?></td>
                                            <td scope="row">
                                                <?php if (!empty($data->primaryEmail)) : ?>
                                                    <a href="mailto:<?php echo attr($data->primaryEmail) ?>">
                                                        <?php echo text($data->primaryEmail) ?>
                                                    </a>
                                                <?php endif; ?>
                                            </td>
                                            <td scope="row"><?php echo text($data->status) ?></td>
                                            <td scope="row">
                                                <?php
                                                // Convert to OpenEMR’s short date format
                                                $created = oeFormatShortDate(date('Y-m-d', strtotime((string) $data->createdDateTimeUtc)));
                                                echo text($created);
                                                ?>
                                            </td>
                                            <td scope="row">
                                                <form method="post" action="routes.php" class="d-inline">
                                                    <input type="hidden" name="csrf_token_form" value="<?php echo attr(CsrfHelper::collectCsrfToken()); ?>">
                                                    <input type="hidden" name="action" value="delete">
                                                    <input type="hidden" name="labGuid" value="<?php echo attr($data->labGuid) ?>">
                                                    <input type="hidden" name="accountNumber" value="<?php echo attr($data->accountNumber) ?>">
                                                    <button class="btn btn-sm btn-danger" onclick="return confirm(<?php echo attr(xlj('Delete this route? It is removed from DORN and OpenEMR stops offering it for orders.')); ?>)">
                                                        <?php echo xlt('Delete') ?>
                                                    </button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                    </tbody>
                                </table>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

        </div>
    </div>
</body>
</html>
