<?php

/**
 * DORN Setup: the ZITADEL service-user key the module signs in to the DORN API with.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 *
 * @author    Brad Sharp <brad.sharp@claimrev.com>
 * @copyright Copyright (c) 2026 Brad Sharp <brad.sharp@claimrev.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

require_once __DIR__ . "/../../../../globals.php";

use OpenEMR\Common\Acl\AccessDeniedHelper;
use OpenEMR\Common\Acl\AclMain;
use OpenEMR\Core\Header;
use OpenEMR\Core\OEGlobalsBag;
use OpenEMR\Modules\Dorn\Bootstrap;
use OpenEMR\Modules\Dorn\Compat\KernelCompat;
use OpenEMR\Modules\Dorn\Compat\SessionCompat;
use OpenEMR\Modules\Dorn\ConnectorApi;
use OpenEMR\Modules\Dorn\CsrfHelper;
use OpenEMR\Modules\Dorn\DornAuthenticationException;
use OpenEMR\Modules\Dorn\DornEnvironment;
use OpenEMR\Modules\Dorn\DornEnvironmentService;
use OpenEMR\Modules\Dorn\DornSettings;
use OpenEMR\Modules\Dorn\Webhook\InboxDecision;
use OpenEMR\Modules\Dorn\Webhook\WebhookSettings;
use OpenEMR\Modules\Dorn\Webhook\WebhookStatus;
use OpenEMR\Modules\Dorn\Webhook\WebhookUrl;
use OpenEMR\Modules\Dorn\ZitadelKeyStore;

$tab = "setup";

if (!AclMain::aclCheckCore('admin', 'users')) {
    AccessDeniedHelper::denyWithTemplate("ACL check failed for admin/users: DORN - Setup", xl("DORN - Setup"));
}

$globalsConfig = (new Bootstrap(KernelCompat::resolve()->getEventDispatcher()))->getGlobalConfig();
$actionMessage = '';
$errorMessage = '';
$environmentNote = '';

/** Sign in with the stored key and ask the DORN API which account, and which DORN environment, it belongs to. */
$testConnection = function () use (&$actionMessage, &$errorMessage, &$environmentNote): void {
    DornEnvironmentService::clearCache();
    try {
        ZitadelKeyStore::clearToken();
        ConnectorApi::getAccessToken();
    } catch (DornAuthenticationException $e) {
        $errorMessage = xlt("Signing in with the key failed.") . ' ' . text($e->getMessage());
        return;
    }
    $result = ConnectorApi::getAccountNumberResult();
    if ($result['status'] === 200 && $result['account'] !== '') {
        $actionMessage = xlt("Connected to DORN as account") . ' ' . text($result['account']) . '.';
        $environment = DornEnvironmentService::current(true);
        if ($environment->isKnown()) {
            $actionMessage .= ' ' . xlt("DORN environment") . ': <strong>' . xlt(DornEnvironment::label($environment->environment)) . '</strong>'
                . ($environment->configurationName !== '' ? ' (' . text($environment->configurationName) . ')' : '') . '.';
        } else {
            $environmentNote = $environment->unknownReason();
        }
    } elseif ($result['status'] === 403) {
        $errorMessage = xlt("Signed in, but this service user is not linked to a DORN account. Ask ClaimRev to link it.");
    } elseif ($result['status'] === 401) {
        $errorMessage = xlt("The DORN API refused the sign-in. Check that the key and the environment match (a staging key will not work in production).");
    } else {
        $errorMessage = xlt("Signed in, but the DORN API could not be reached.") . ' ' . xlt("HTTP status") . ' ' . text((string) $result['status']);
    }
};

/** Asks the Labs API to ping notify.php with the stored secret; only a 2xx turns the webhook on. */
/**
 * Recording the notice user turns auto-import on, so it happens only once a test succeeds: when notifications are turned on
 * ($recordUser), or by the first successful test after a failed one.
 */
$testNotifications = function (bool $recordUser) use (&$actionMessage, &$errorMessage): void {
    $test = ConnectorApi::testWebhook();
    if (is_object($test) && !empty($test->isSuccess)) {
        $recorded = DornSettings::get(DornSettings::NOTICE_USER);
        if ($recordUser || $recorded === null || $recorded === '') {
            WebhookSettings::setNoticeUser((string) SessionCompat::get('authUser', ''));
        }
        // Turning on and a test both end here; a test gets its own message with the time, so a second click visibly did something.
        $actionMessage = $recordUser
            ? xlt("Notifications are on. The Labs API reached this OpenEMR and will tell it about new results, order updates and compendiums.")
            : xlt("Test sent at") . ' ' . text(gmdate('H:i:s')) . ' UTC: ' . xlt("the Labs API reached this OpenEMR and it answered. Notifications are on.");
        return;
    }
    $reason = is_object($test) ? trim((string) ($test->responseMessage ?? '')) : '';
    $errorMessage = xlt("The Labs API could not reach this OpenEMR, so notifications are not on.")
        . ($reason !== '' ? ' ' . text($reason) : '') . ' ' . xlt(WebhookStatus::UNREACHABLE_HELP);
};

if (!empty($_POST)) {
    CsrfHelper::checkCsrfInput(INPUT_POST, dieOnFail: true);
    if (isset($_POST['turnOnNotifications'])) {
        $url = trim((string) ($_POST['webhookUrl'] ?? ''));
        $problem = WebhookUrl::problem($url);
        if ($problem !== null) {
            $errorMessage = xlt("Notifications were not turned on.") . ' ' . xlt($problem);
        } else {
            $registration = ConnectorApi::registerWebhook($url);
            $secret = is_object($registration) && !empty($registration->isSuccess) ? ($registration->secret ?? null) : null;
            if (!is_string($secret) || $secret === '') {
                $reason = is_object($registration) ? trim((string) ($registration->responseMessage ?? '')) : '';
                $errorMessage = xlt("Notifications were not turned on.") . ($reason !== '' ? ' ' . text($reason) : '')
                    . ' ' . xlt(WebhookStatus::UNREACHABLE_HELP);
            } else {
                // Push tokens carry the URL exactly as the Labs API stored it, so keep that one, not what was typed.
                $registeredUrl = trim((string) ($registration->url ?? ''));
                WebhookSettings::saveRegistration($registeredUrl !== '' ? $registeredUrl : $url, $secret);
                $testNotifications(true);
            }
        }
    } elseif (isset($_POST['testNotifications'])) {
        $testNotifications(false);
    } elseif (isset($_POST['turnOffNotifications'])) {
        $off = ConnectorApi::deleteWebhook();
        // Forget the secret whatever the Labs API said: notify.php then refuses every push.
        WebhookSettings::clearSecret();
        if (is_object($off) && !empty($off->isSuccess)) {
            $actionMessage = xlt("Notifications are off. Results still arrive when you retrieve them on the Results tab.");
        } else {
            $errorMessage = xlt("Notifications are off here, but the Labs API could not be told. It stops sending once this OpenEMR refuses its notifications.");
        }
    } elseif (isset($_POST['saveImportMode'])) {
        WebhookSettings::setImportMode((string) ($_POST['importMode'] ?? ''));
        $actionMessage = xlt("Saved.");
    } elseif (isset($_POST['saveZitadelKey'])) {
        try {
            ZitadelKeyStore::saveKeyFile((string) ($_POST['zitadelKeyJson'] ?? ''));
            $testConnection();
        } catch (\InvalidArgumentException $e) {
            $errorMessage = xlt("The key was not saved.") . ' ' . text($e->getMessage());
        }
    } elseif (isset($_POST['testConnection'])) {
        $testConnection();
    } elseif (isset($_POST['removeZitadelKey'])) {
        ZitadelKeyStore::removeKey();
        DornEnvironmentService::clearCache();
        $actionMessage = xlt("Key removed. The module cannot reach DORN until a new key is saved.");
    } elseif (isset($_POST['retireSetup'])) {
        // Ask the API again rather than trusting the cache: retiring is only right once the key
        // really is on the other DORN environment.
        $current = DornEnvironmentService::current(true);
        $mismatch = DornEnvironmentService::mismatchedSetup();
        if ($mismatch === null || $current->environment === null || $mismatch !== ($_POST['setupEnvironment'] ?? '')) {
            $errorMessage = xlt("Nothing was retired: the DORN setup already matches the DORN environment of the key, or that environment could not be checked.");
        } else {
            try {
                $retired = DornEnvironmentService::retireSetup($mismatch, $current->environment);
                $actionMessage = xlt("Retired the old DORN setup") . ' (' . xlt(DornEnvironment::dornName($mismatch)) . '): '
                    . text((string) $retired['routes']) . ' ' . xlt("routes") . ', '
                    . text((string) $retired['providers']) . ' ' . xlt("procedure providers") . '. '
                    . xlt("Create the routes again in Lab Setup to start on") . ' ' . xlt(DornEnvironment::dornName($current->environment)) . '.';
            } catch (\Throwable $e) {
                error_log('DORN retire setup failed: ' . $e->getMessage());
                $errorMessage = xlt("The DORN setup could not be retired; nothing was changed. Details are in the OpenEMR error log.");
            }
        }
    }
}

$keyInfo = ZitadelKeyStore::getKeyInfo();
$csrf = CsrfHelper::collectCsrfToken();
$dornEnvironment = DornEnvironmentService::current();
$setupEnvironment = DornEnvironmentService::setupEnvironment();
$mismatchedSetup = DornEnvironmentService::mismatchedSetup();
$hasWebhookSecret = WebhookSettings::hasSecret();
$webhookStatus = $keyInfo !== null ? WebhookStatus::fromResponse(ConnectorApi::getWebhook(), $hasWebhookSecret) : null;
$webhookUrl = WebhookSettings::url() ?? WebhookUrl::suggest(
    (string) (OEGlobalsBag::getInstance()->get('site_addr_oath') ?? ''),
    (string) ($_SERVER['HTTP_HOST'] ?? ''),
    (string) (OEGlobalsBag::getInstance()->get('webroot') ?? ''),
    (string) SessionCompat::get('site_id', 'default'),
    basename(dirname(__DIR__))
);
$importMode = WebhookSettings::chosenImportMode();
?>
<!DOCTYPE html>
<html lang="">
<head>
    <?php Header::setupHeader(); ?>
    <title><?php echo xlt("DORN - Setup"); ?></title>
</head>
<body class="container-fluid">
    <div class="row">
        <div class="col">
            <?php require '../templates/navbar.php'; ?>

            <?php if ($actionMessage !== '') { ?>
                <div class="alert alert-success mt-3"><?php echo $actionMessage; ?></div>
            <?php } ?>
            <?php if ($errorMessage !== '') { ?>
                <div class="alert alert-danger mt-3"><?php echo $errorMessage; ?></div>
            <?php } ?>
            <?php if ($environmentNote !== '') { ?>
                <div class="alert alert-info mt-3"><?php echo xlt($environmentNote); ?></div>
            <?php } ?>

            <div class="card mt-3">
                <div class="card-header">
                    <h5 class="mb-0"><?php echo xlt("DORN Sign-In Key (ZITADEL)"); ?></h5>
                </div>
                <div class="card-body">
                    <p class="small text-muted">
                        <?php echo xlt("ClaimRev Environment"); ?>: <?php echo text($globalsConfig->getEnvironment()); ?>
                        &middot; <?php echo xlt("Identity provider"); ?>: <?php echo text($globalsConfig->getZitadelAuthority()); ?>
                        &middot; <?php echo xlt("DORN API"); ?>: <?php echo text((string) $globalsConfig->getApiServer()); ?>
                    </p>
                    <?php if ($keyInfo !== null) { ?>
                        <p class="text-success mb-2"><i class="fa fa-check"></i> <?php echo xlt("A key is configured. The module signs in to DORN with it."); ?></p>
                        <ul class="small mb-3">
                            <li><?php echo xlt("Key ID"); ?>: <?php echo text($keyInfo['keyId']); ?></li>
                            <li><?php echo xlt("Service User ID"); ?>: <?php echo text($keyInfo['userId']); ?></li>
                            <li><?php echo xlt("Key Expires"); ?>: <?php echo text($keyInfo['keyExpires'] !== '' && !str_starts_with($keyInfo['keyExpires'], '9999') ? $keyInfo['keyExpires'] : xl('Never')); ?></li>
                            <li><?php echo xlt("Saved"); ?>: <?php echo text($keyInfo['updatedAt']); ?></li>
                        </ul>
                        <form method="post" action="setup.php" class="d-inline">
                            <input type="hidden" name="csrf_token_form" value="<?php echo attr($csrf); ?>" />
                            <button type="submit" name="testConnection" class="btn btn-secondary btn-sm"><?php echo xlt("Test Connection"); ?></button>
                        </form>
                        <form method="post" action="setup.php" class="d-inline" onsubmit="return confirm(<?php echo attr(xlj("Remove the key? The module will not be able to reach DORN until a new one is saved.")); ?>);">
                            <input type="hidden" name="csrf_token_form" value="<?php echo attr($csrf); ?>" />
                            <button type="submit" name="removeZitadelKey" class="btn btn-outline-danger btn-sm"><?php echo xlt("Remove Key"); ?></button>
                        </form>
                        <hr />
                    <?php } else { ?>
                        <p class="text-warning"><?php echo xlt("No key is configured. The module cannot reach DORN until one is saved."); ?></p>
                    <?php } ?>
                    <p class="small"><?php echo xlt("ClaimRev provides the key file (JSON) for your service user. It must come from the same environment as above: a staging key will not work in production."); ?></p>
                    <form method="post" action="setup.php">
                        <input type="hidden" name="csrf_token_form" value="<?php echo attr($csrf); ?>" />
                        <div class="form-group">
                            <input type="file" class="form-control-file mb-2" id="zitadelKeyFile" accept=".json,application/json" />
                            <textarea class="form-control text-monospace small" id="zitadelKeyJson" name="zitadelKeyJson" rows="4" spellcheck="false" placeholder="<?php echo xla("Choose the key file above, or paste its contents here"); ?>"></textarea>
                        </div>
                        <button type="submit" name="saveZitadelKey" class="btn btn-primary btn-sm"><?php echo $keyInfo !== null ? xlt("Replace Key and Test Connection") : xlt("Save Key and Test Connection"); ?></button>
                    </form>
                    <script>
                        document.getElementById('zitadelKeyFile').addEventListener('change', function (e) {
                            const file = e.target.files[0];
                            if (!file) {
                                return;
                            }
                            const reader = new FileReader();
                            reader.onload = function () { document.getElementById('zitadelKeyJson').value = reader.result; };
                            reader.readAsText(file);
                        });
                    </script>
                </div>
            </div>

            <?php if ($keyInfo !== null) { ?>
            <div class="card mt-3">
                <div class="card-header">
                    <h5 class="mb-0"><?php echo xlt("DORN Environment"); ?></h5>
                </div>
                <div class="card-body">
                    <ul class="small mb-2">
                        <li><?php echo xlt("DORN environment of the key's account (set by ClaimRev)"); ?>:
                            <?php if ($dornEnvironment->isKnown()) { ?>
                                <strong><?php echo xlt(DornEnvironment::label($dornEnvironment->environment)); ?></strong>
                                <?php if ($dornEnvironment->configurationName !== '') { ?>
                                    (<?php echo text($dornEnvironment->configurationName); ?>)
                                <?php } ?>
                            <?php } else { ?>
                                <?php echo xlt("Unknown"); ?> &middot; <span class="text-muted"><?php echo xlt($dornEnvironment->unknownReason()); ?></span>
                            <?php } ?>
                        </li>
                        <li><?php echo xlt("This OpenEMR's DORN setup was made on"); ?>:
                            <?php echo $setupEnvironment !== null ? xlt(DornEnvironment::label($setupEnvironment)) : xlt("No routes yet"); ?>
                        </li>
                    </ul>
                    <p class="small text-muted mb-2"><?php echo xlt("One OpenEMR works with one DORN environment at a time. When the key is replaced with one whose account is on the other DORN environment (for example a test account's key with the practice's production key), retire the old setup first. Its routes are retired, the procedure providers it created are made inactive and renamed (for example LabCorp (DORN test)), and their compendium tests are made inactive. Nothing is deleted, so past orders keep their history. Then create the routes again for the new environment."); ?></p>
                    <?php if ($mismatchedSetup !== null) { ?>
                        <form method="post" action="setup.php" onsubmit="return confirm(<?php echo attr(xlj("Retire this DORN setup? Its routes, procedure providers and compendium tests stop being offered for orders. Nothing is deleted.")); ?>);">
                            <input type="hidden" name="csrf_token_form" value="<?php echo attr($csrf); ?>" />
                            <input type="hidden" name="setupEnvironment" value="<?php echo attr($mismatchedSetup); ?>" />
                            <button type="submit" name="retireSetup" class="btn btn-danger btn-sm"><?php echo xlt(DornEnvironment::retireButtonLabel($mismatchedSetup)); ?></button>
                        </form>
                    <?php } ?>
                </div>
            </div>
            <?php } ?>

            <?php if ($webhookStatus !== null) { ?>
            <div class="card mt-3">
                <div class="card-header">
                    <h5 class="mb-0"><?php echo xlt("Notifications"); ?></h5>
                </div>
                <div class="card-body">
                    <p class="small text-muted"><?php echo xlt("With notifications on, the Labs API tells this OpenEMR as soon as a result, an order update or a new compendium is ready, instead of waiting for someone to look."); ?></p>
                    <p class="mb-2"><?php echo xlt("Status"); ?>:
                        <strong class="<?php echo attr($webhookStatus->cssClass()); ?>"><?php echo xlt($webhookStatus->label()); ?></strong>
                    </p>
                    <ul class="small mb-3">
                        <?php if ($webhookStatus->url !== '') { ?>
                            <li><?php echo xlt("Address"); ?>: <?php echo text($webhookStatus->url); ?></li>
                        <?php } ?>
                        <?php if ($webhookStatus->verifiedUtc !== '') { ?>
                            <li><?php echo xlt("Last successful test (UTC)"); ?>: <?php echo text($webhookStatus->verifiedUtc); ?></li>
                        <?php } ?>
                        <?php if ($webhookStatus->lastPushUtc !== '') { ?>
                            <li><?php echo xlt("Last notification (UTC)"); ?>: <?php echo text($webhookStatus->lastPushUtc); ?></li>
                        <?php } ?>
                        <?php if ($webhookStatus->failingSinceUtc !== '') { ?>
                            <li><?php echo xlt("Failing since (UTC)"); ?>: <?php echo text($webhookStatus->failingSinceUtc); ?></li>
                        <?php } ?>
                        <?php if ($webhookStatus->lastError !== '') { ?>
                            <li><?php echo xlt("Last error"); ?>: <?php echo text($webhookStatus->lastError); ?></li>
                        <?php } ?>
                        <li><?php echo xlt("Notices go to"); ?>: <?php echo text(WebhookSettings::noticeUser()); ?></li>
                    </ul>
                    <form method="post" action="setup.php">
                        <input type="hidden" name="csrf_token_form" value="<?php echo attr($csrf); ?>" />
                        <div class="form-group">
                            <label for="webhookUrl"><?php echo xlt("Address the Labs API sends notifications to"); ?></label>
                            <input type="url" class="form-control" id="webhookUrl" name="webhookUrl" maxlength="500" required value="<?php echo attr($webhookUrl); ?>" />
                            <small class="form-text text-muted"><?php echo xlt("Suggested from this site's address. It must start with https:// and be reachable from the internet."); ?></small>
                        </div>
                        <button type="submit" name="turnOnNotifications" class="btn btn-primary btn-sm"><?php echo $webhookStatus->isOn() ? xlt("Register Again") : xlt("Turn On Notifications"); ?></button>
                    </form>
                    <?php if ($hasWebhookSecret) { ?>
                        <form method="post" action="setup.php" class="d-inline">
                            <input type="hidden" name="csrf_token_form" value="<?php echo attr($csrf); ?>" />
                            <button type="submit" name="testNotifications" class="btn btn-secondary btn-sm mt-2"><?php echo xlt("Send Test"); ?></button>
                        </form>
                    <?php } ?>
                    <?php if ($hasWebhookSecret || $webhookStatus->state !== WebhookStatus::OFF) { ?>
                        <form method="post" action="setup.php" class="d-inline" onsubmit="return confirm(<?php echo attr(xlj("Turn notifications off? Results then arrive only when someone retrieves them, or from the background service.")); ?>);">
                            <input type="hidden" name="csrf_token_form" value="<?php echo attr($csrf); ?>" />
                            <button type="submit" name="turnOffNotifications" class="btn btn-outline-danger btn-sm mt-2"><?php echo xlt("Turn Off"); ?></button>
                        </form>
                    <?php } ?>
                    <p class="small text-muted mt-2 mb-0"><?php echo xlt(WebhookStatus::UNREACHABLE_HELP); ?></p>
                    <hr />
                    <form method="post" action="setup.php">
                        <input type="hidden" name="csrf_token_form" value="<?php echo attr($csrf); ?>" />
                        <p class="mb-1"><?php echo xlt("When results are ready"); ?>:</p>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="importMode" id="importModeAuto" value="<?php echo attr(InboxDecision::MODE_AUTO); ?>" <?php echo $importMode === InboxDecision::MODE_AUTO ? 'checked' : ''; ?> />
                            <label class="form-check-label" for="importModeAuto"><?php echo xlt("Automatically import results into the chart"); ?></label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="importMode" id="importModeNotify" value="<?php echo attr(InboxDecision::MODE_NOTIFY); ?>" <?php echo $importMode === InboxDecision::MODE_NOTIFY ? 'checked' : ''; ?> />
                            <label class="form-check-label" for="importModeNotify"><?php echo xlt("Only notify me"); ?></label>
                        </div>
                        <small class="form-text text-muted mb-2"><?php echo xlt("Automatic import also runs from OpenEMR's background services every 5 minutes, so it works without notifications as long as background services run."); ?></small>
                        <button type="submit" name="saveImportMode" class="btn btn-secondary btn-sm"><?php echo xlt("Save"); ?></button>
                    </form>
                </div>
            </div>
            <?php } ?>
        </div>
    </div>
</body>
</html>
