<?php

/**
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 *
 * @author    Brad Sharp <brad.sharp@claimrev.com>
 * @copyright Copyright (c) 2022-2026 Brad Sharp <brad.sharp@claimrev.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

require_once __DIR__ . "/../../../../globals.php";

use OpenEMR\Common\Acl\AccessDeniedHelper;
use OpenEMR\Common\Acl\AclMain;
use OpenEMR\Core\Header;
use OpenEMR\Modules\Dorn\Bootstrap;
use OpenEMR\Modules\Dorn\ConnectivityInfo;

$tab = "connectivity";

if (!AclMain::aclCheckCore('admin', 'users')) {
    AccessDeniedHelper::denyWithTemplate("ACL check failed for admin/users: DORN - Connectivity", xl("DORN - Connectivity"));
}

$installedVersion = Bootstrap::MODULE_VERSION;
?>
<!DOCTYPE html>
<html lang="">
<head>
    <?php Header::setupHeader(['opener']); ?>
    <title><?php echo xlt("DORN - Connectivity"); ?></title>
</head>
<body class="container-fluid">
    <div class="row">
        <div class="col">
            <?php require '../templates/navbar.php'; ?>
        </div>
    </div>
    <?php $connectivityInfo = new ConnectivityInfo(); ?>
    <div class="row">
        <div class="col">
            <div class="card mt-3">
                <div class="card-header">
                    <h5 class="mb-0"><?php echo xlt("Client Connection Information"); ?></h5>
                </div>
                <div class="card-body">
                    <ul class="mb-0">
                        <li><?php echo xlt("Environment"); ?>: <?php echo text($connectivityInfo->environment); ?></li>
                        <li><?php echo xlt("Identity Provider (ZITADEL)"); ?>: <?php echo text($connectivityInfo->zitadelAuthority); ?></li>
                        <li><?php echo xlt("Project"); ?>: <?php echo text($connectivityInfo->zitadelProjectId); ?></li>
                        <li><?php echo xlt("Service User ID"); ?>: <?php echo $connectivityInfo->keyInfo !== null ? text($connectivityInfo->keyInfo['userId']) : xlt("No key configured (see the Setup tab)"); ?></li>
                        <li><?php echo xlt("API Server"); ?>: <?php echo text($connectivityInfo->api_server); ?></li>
                        <li><?php echo xlt("Account Number"); ?>: <?php echo text($connectivityInfo->accountNumber); ?></li>
                        <li><?php echo xlt("Token"); ?>: <?php echo $connectivityInfo->hasToken ? xlt("Yes") : xlt("No"); ?></li>
                        <?php if ($connectivityInfo->accountState === ConnectivityInfo::ACCOUNT_NOT_LINKED) { ?>
                            <li class="text-danger"><?php echo xlt("Signed in, but this service user is not linked to a DORN account. Ask ClaimRev to link it."); ?></li>
                        <?php } elseif ($connectivityInfo->accountState === ConnectivityInfo::ACCOUNT_REFUSED) { ?>
                            <li class="text-danger"><?php echo xlt("The DORN API refused the sign-in. Check that the key and the environment match (a staging key will not work in production)."); ?></li>
                        <?php } elseif ($connectivityInfo->accountState === ConnectivityInfo::ACCOUNT_UNREACHABLE) { ?>
                            <li class="text-danger"><?php echo xlt("Signed in, but the DORN API could not be reached."); ?></li>
                        <?php } elseif ($connectivityInfo->accountState === ConnectivityInfo::ACCOUNT_ERROR) { ?>
                            <li class="text-danger"><?php echo xlt("The DORN API could not return the account."); ?> <?php echo xlt("HTTP status"); ?> <?php echo text((string) $connectivityInfo->accountHttpStatus); ?></li>
                        <?php } ?>
                        <?php if ($connectivityInfo->tokenError !== '') { ?>
                            <li class="text-danger"><?php echo xlt("Sign-in error"); ?>: <?php echo text($connectivityInfo->tokenError); ?></li>
                        <?php } ?>
                    </ul>
                </div>
            </div>

            <div class="card mt-3">
                <div class="card-header">
                    <h5 class="mb-0"><?php echo xlt("Module Version"); ?></h5>
                </div>
                <div class="card-body">
                    <ul class="mb-0">
                        <li><?php echo xlt("Installed Version"); ?>: <strong><?php echo text($installedVersion); ?></strong></li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
