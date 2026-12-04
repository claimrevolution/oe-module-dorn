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
use OpenEMR\Core\Header;
use OpenEMR\Modules\Dorn\CsrfHelper;
use OpenEMR\Modules\Dorn\DornEnvironmentService;
use OpenEMR\Modules\Dorn\DornSettings;
use OpenEMR\Modules\Dorn\LabCompendiumInstall;
use OpenEMR\Modules\Dorn\Webhook\WebhookGuid;

if (!AclMain::aclCheckCore('admin', 'users')) {
    AccessDeniedHelper::denyWithTemplate("ACL check failed for admin/users: Compendium Install", xl("Compendium Install"));
}

// Opening the popup (GET) only asks for confirmation; the install itself is a POST with a token.
if (!empty($_POST)) {
    CsrfHelper::checkCsrfInput(INPUT_POST, dieOnFail: true);
} elseif (!empty($_GET)) {
    CsrfHelper::checkCsrfInput(INPUT_GET, dieOnFail: true);
}

$labGuid = (string) ($_POST['labGuid'] ?? $_GET['labGuid'] ?? '');
$isInstall = ($_POST['action'] ?? '') === 'install';
// A compendium installed with a key on the other DORN environment than the local setup would mix the two.
$environmentMismatch = DornEnvironmentService::mismatchedSetup();
?>
<!DOCTYPE html>
<html>
<head>
    <?php Header::setupHeader(['opener']); ?>
    <title><?php echo xlt("Install Compendium"); ?></title>
</head>
<body class="container-fluid">
<?php require __DIR__ . '/../templates/environment_banner.php'; ?>
<?php
if ($environmentMismatch !== null) {
    ?>
    <div class="alert alert-warning mt-3" role="alert"><?php echo xlt("The compendium was not installed."); ?></div>
    <button type="button" class="btn btn-secondary" onclick="dlgclose();"><?php echo xlt("Close"); ?></button>
    <?php
} elseif ($labGuid === '') {
    ?>
    <div class="alert alert-warning mt-3" role="alert"><?php echo xlt("No lab was given."); ?></div>
    <button type="button" class="btn btn-secondary" onclick="dlgclose();"><?php echo xlt("Close"); ?></button>
    <?php
} elseif (!$isInstall) {
    $hasRoute = !empty(LabCompendiumInstall::getProviderIds($labGuid));
    if (!$hasRoute) {
        ?>
        <div class="alert alert-warning mt-3" role="alert">
            <?php echo xlt("This lab has no route in OpenEMR yet. Create a route for it first, then install the compendium."); ?>
        </div>
        <button type="button" class="btn btn-secondary" onclick="dlgclose();"><?php echo xlt("Close"); ?></button>
        <?php
    } else {
        ?>
        <form method="post" action="compendium_install.php" class="mt-3">
            <input type="hidden" name="csrf_token_form" value="<?php echo attr(CsrfHelper::collectCsrfToken()); ?>" />
            <input type="hidden" name="labGuid" value="<?php echo attr($labGuid); ?>" />
            <input type="hidden" name="action" value="install" />
            <p><?php echo xlt("Installing the compendium replaces this lab's orderable tests, results and questions in OpenEMR with the lab's current list. Tests the lab no longer offers are made inactive."); ?></p>
            <p><?php echo xlt("This can take several minutes for a large lab."); ?></p>
            <button type="submit" class="btn btn-primary" onclick="$('#loading').removeClass('d-none');"><?php echo xlt("Install Compendium"); ?></button>
            <button type="button" class="btn btn-secondary ml-2" onclick="dlgclose();"><?php echo xlt("Cancel"); ?></button>
            <i class="fa fa-gear fa-spin fa-2x text-primary d-none" id="loading" role="status" aria-hidden="true"></i>
        </form>
        <?php
    }
} else {
    echo "<div style='background-color: white; color: black; padding: 5px;'>" .
        "<div>" . xlt('Compendium Install') . "</div><ul>";
    echo "<li>" . xlt('Starting Install.') . "</li>";
    echo "<li>" . xlt('Be Patient. Dialog will close when finished loading.') . "</li>";
    ob_flush();
    flush();
    $installed = LabCompendiumInstall::install($labGuid);
    if ($installed) {
        // The flag a compendium push left; ReadyItems drops the lab by itself once the Labs API has the install date.
        DornSettings::delete(DornSettings::COMPENDIUM_AVAILABLE_PREFIX . (WebhookGuid::normalize($labGuid) ?? strtolower($labGuid)));
        echo "</ul><div>" . xlt('Compendium Install Complete') . "</div></div>";
        // Close only after a clean install; on an error the dialog stays open so the message can be read.
        echo "<script>
setTimeout(function() {
    dlgclose();
}, 5000);
</script>";
    } else {
        echo "</ul><div class='alert alert-danger'>" . xlt('The compendium was not installed.') . "</div></div>";
        echo "<button type='button' class='btn btn-secondary' onclick='dlgclose();'>" . xlt('Close') . "</button>";
    }
    ob_flush();
    flush();
}
?>
</body>
</html>
