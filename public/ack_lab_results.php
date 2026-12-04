<?php

/**
 * Reject Results (the Results tab's popup). Opening it (GET) asks for a reason; the rejection itself is a POST, so the reason,
 * which may name the patient, is never in a URL. The reason is sent labelled "rejected:", which the Labs API sends to DORN as
 * code 2001.
 *
 * @package OpenEMR
 * @link    https://www.open-emr.org
 *
 * @author    Brad Sharp <brad.sharp@claimrev.com>
 * @copyright Copyright (c) 2022-2026 Brad Sharp <brad.sharp@claimrev.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

    require_once __DIR__ . "/../../../../globals.php";

    use OpenEMR\Common\Acl\AccessDeniedHelper;
    use OpenEMR\Common\Acl\AclMain;
    use OpenEMR\Modules\Dorn\CsrfHelper;
    use OpenEMR\Core\Header;
    use OpenEMR\Modules\Dorn\ConnectorApi;
    use OpenEMR\Modules\Dorn\NackMessages;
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
    AccessDeniedHelper::denyWithTemplate("ACL check failed for patients/lab: Acknowledge Lab Results", xl("Acknowledge Lab Results"));
}

$resultsGuid = (string) ($_REQUEST['resultGuid'] ?? '');
$rejectResults = ($_REQUEST['rejectResults'] ?? '') === 'true';
$isReject = ($_POST['action'] ?? '') === 'reject';
$ackError = '';
$rejected = false;
if ($resultsGuid !== '' && !$rejectResults) {
    // Accepting without importing takes the result off DORN's pending list for good. Results are
    // accepted by importing them (get_lab_results.php), which ACKs once they are filed.
    $ackError = xl('Results are accepted by importing them. Use Retrieve Results instead.');
} elseif ($resultsGuid !== '' && $isReject) {
    // Take the result's inbox row first, as a retrieve does: an automatic import may be filing it right now, and rejecting it
    // underneath would leave it both filed and rejected.
    $lease = DornInbox::claimManual($resultsGuid);
    if ($lease === null) {
        $ackError = xl('These results are being imported automatically right now. Check the Results tab again in a minute.');
    } else {
        $ackResponse = ConnectorApi::sendAck($resultsGuid, true, NackMessages::staffRejection((string) ($_POST['reason'] ?? '')));
        // getData/postData returns "" on a transport/HTTP failure; flag an error on a
        // non-object return or an explicit isSuccess === false so we don't tell the
        // user the lab was notified when it wasn't.
        $ackFailed = ($ackResponse === "" || $ackResponse === false || $ackResponse === null)
            || (is_object($ackResponse) && property_exists($ackResponse, 'isSuccess') && !$ackResponse->isSuccess);
        try {
            if ($ackFailed) {
                DornInbox::release($lease['id'], $lease['token']);
            } else {
                // A push or the background service must not import it afterwards.
                DornInbox::finish($lease['id'], $lease['token'], InboxDecision::STATE_DONE, null);
            }
        } catch (\Throwable $e) {
            // The lease runs out by itself in a few minutes.
            error_log('DORN module: could not record a rejected result: ' . $e->getMessage());
        }
        if ($ackFailed) {
            $ackError = (is_object($ackResponse) && !empty($ackResponse->responseMessage))
                ? $ackResponse->responseMessage
                : xl('Could not reach the lab service — the acknowledgement may not have been sent.');
        } else {
            $rejected = true;
        }
    }
}

?>
<!DOCTYPE html>
<html>
    <head>
        <?php Header::setupHeader(['opener']);?>
        <title><?php echo xlt("Alert"); ?></title>
    </head>
    <body class="container-fluid">
    <?php
    if ($ackError !== '') {
        ?>
        <div class="alert alert-danger mt-3" role="alert"><?php echo text($ackError); ?></div>
        <?php
    } elseif ($rejected) {
        ?>
        <h3 class="mt-3"><?php echo xlt("Results Rejected"); ?></h3>
        <?php
    } elseif ($resultsGuid !== '') {
        ?>
        <form method="post" action="ack_lab_results.php" class="mt-3">
            <input type="hidden" name="csrf_token_form" value="<?php echo attr(CsrfHelper::collectCsrfToken()); ?>" />
            <input type="hidden" name="resultGuid" value="<?php echo attr($resultsGuid); ?>" />
            <input type="hidden" name="rejectResults" value="true" />
            <input type="hidden" name="action" value="reject" />
            <p><?php echo xlt("Reject these results? The lab is told they were not accepted, and they are not imported."); ?></p>
            <div class="form-group">
                <label for="reason"><?php echo xlt("Reason (sent to the lab)"); ?></label>
                <textarea class="form-control" id="reason" name="reason" rows="3" maxlength="500"></textarea>
            </div>
            <button type="submit" class="btn btn-danger"><?php echo xlt("Reject Results"); ?></button>
            <button type="button" class="btn btn-secondary ml-2" onclick="dlgclose();"><?php echo xlt("Cancel"); ?></button>
        </form>
        <?php
    } else {
        ?>
        <div class="alert alert-warning mt-3" role="alert"><?php echo xlt("No result was given."); ?></div>
        <?php
    }
    ?>
    </body>
</html>
