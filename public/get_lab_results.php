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
    use OpenEMR\Modules\Dorn\ReceiveHl7Results;
    use OpenEMR\Modules\Dorn\Webhook\DornInbox;

if (!empty($_GET)) {
    CsrfHelper::checkCsrfInput(INPUT_GET, dieOnFail: true);
}

if (!empty($_POST)) {
    CsrfHelper::checkCsrfInput(INPUT_POST, dieOnFail: true);
}

// Same ACL as results.php, which opens this popup.
if (!AclMain::aclCheckCore('patients', 'lab')) {
    AccessDeniedHelper::denyWithTemplate("ACL check failed for patients/lab: Get Lab Results", xl("Get Lab Results"));
}

$resultsGuid = $_REQUEST['resultGuid'] ?? '';
$rejectResults = $_REQUEST['rejectResults'] ?? '';
if (empty($rejectResults)) {
    $rejectResults = false;
}

$busy = false;
if ($resultsGuid && DornInbox::isBeingImported((string) $resultsGuid)) {
    // notify.php or the background service is importing it right now; a second import would file it twice.
    $busy = true;
} elseif ($resultsGuid) {
    $hl7Results = new ReceiveHl7Results();
    $response = $hl7Results->receiveResults($resultsGuid, $rejectResults);
    $allFiled = is_array($response) && $response !== []
        && !in_array(false, array_map(fn($model): bool => !empty($model->isSuccess), $response), true);
    if ($allFiled) {
        // Filed and acked: no push or background sweep imports it again.
        DornInbox::markResultHandled((string) $resultsGuid);
    }
}

?>
<!DOCTYPE html>
<html>
    <head>
        <?php Header::setupHeader(['opener']); ?>
        <title><?php echo xlt("Alert"); ?></title>
    </head>
    <body>
    <?php
    if ($busy) {
        echo '<div class="alert alert-info" role="alert">';
        echo xlt('These results are being imported automatically right now. Check the Results tab again in a minute.');
        echo '</div>';
    } elseif (isset($response) && is_array($response)) {
        if (count($response) > 1) {
            echo '<div class="alert alert-info" role="alert">';
            echo xlt('Results are split.');
            echo '</div>';
        }

        foreach ($response as $resultModel) {
            echo '<div class="alert ' . ($resultModel->isSuccess ? 'alert-success' : 'alert-danger') . '" role="alert">';
            echo '<strong>' . ($resultModel->isSuccess ? xlt('Success') : xlt('Error')) . ':</strong> ' . text($resultModel->message ?? '');
            echo '</div>';
        }
    } else {
        echo '<div class="alert alert-warning" role="alert">';
        echo xlt('No results to display.');
        echo '</div>';
    }
    ?>
    </body>
</html>
