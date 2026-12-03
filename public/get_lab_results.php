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
    use OpenEMR\Modules\Dorn\Webhook\InboxDecision;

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
$importError = '';
if ($resultsGuid) {
    // Take the result's inbox row as notify.php and the background service do, so an automatic import can't run at the same time
    // and file it twice. A live lease means one is running right now.
    $lease = DornInbox::claimManual((string) $resultsGuid);
    if ($lease === null) {
        $busy = true;
    } else {
        $outcome = InboxDecision::FAILED;
        $error = '';
        try {
            $hl7Results = new ReceiveHl7Results();
            $response = $hl7Results
                ->beforeEachPart(fn() => DornInbox::renew($lease['id'], $lease['token']))
                ->receiveResults($resultsGuid, $rejectResults);
            $parts = [];
            $messages = [];
            foreach ($response as $model) {
                $parts[] = ['success' => !empty($model->isSuccess), 'fetchFailed' => !empty($model->fetchFailed)];
                if (empty($model->isSuccess) && trim((string) ($model->message ?? '')) !== '') {
                    $messages[] = trim((string) $model->message);
                }
            }
            $outcome = InboxDecision::manualOutcome($parts);
            $error = implode('; ', $messages);
        } catch (\Throwable $e) {
            // Part of it may be filed: fail the row so no automatic import files it again.
            error_log('DORN module: manual retrieve of ' . $resultsGuid . ' failed: ' . $e->getMessage());
            $error = $e->getMessage();
            $importError = xl("The import stopped with an error. Check the patient's chart before retrieving these results again. Details are in the OpenEMR error log.");
            unset($response);
        }
        try {
            match ($outcome) {
                // Filed and acked: no push or background sweep imports it again.
                InboxDecision::DONE => DornInbox::finish($lease['id'], $lease['token'], InboxDecision::STATE_DONE, null),
                // Nothing came back: the row goes back exactly as it was.
                InboxDecision::RELEASE => DornInbox::release($lease['id'], $lease['token']),
                default => DornInbox::finish($lease['id'], $lease['token'], InboxDecision::STATE_FAILED, $error),
            };
        } catch (\Throwable $e) {
            // The lease runs out by itself in a few minutes.
            error_log('DORN module: could not record a manual retrieve: ' . $e->getMessage());
        }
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
    } elseif ($importError !== '') {
        echo '<div class="alert alert-danger" role="alert">' . text($importError) . '</div>';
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
