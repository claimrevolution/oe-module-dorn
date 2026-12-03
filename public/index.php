<?php

/**
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 *
 * @author    Brad Sharp <brad.sharp@claimrev.com>
 * @copyright Copyright (c) 2022-2025 Brad Sharp <brad.sharp@claimrev.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

require_once __DIR__ . "/../../../../globals.php";

use OpenEMR\Common\Acl\AclMain;
use OpenEMR\Core\Header;
use OpenEMR\Modules\Dorn\ConnectorApi;
use OpenEMR\Modules\Dorn\Webhook\ReadyItems;
use OpenEMR\Modules\Dorn\ZitadelKeyStore;

$tab = "home";

// Pull support/contact info from the API, falling back to static defaults so the
// page always renders even if the remote call fails.
$contactInfo = ConnectorApi::getSupportInfo();
$contactInfo = is_array($contactInfo) ? $contactInfo : [];
$supportPhone = (isset($contactInfo['phone']) && is_string($contactInfo['phone']) && $contactInfo['phone'] !== '')
    ? $contactInfo['phone'] : '1-918-842-9564';
$supportEmail = (isset($contactInfo['supportEmail']) && is_string($contactInfo['supportEmail']) && $contactInfo['supportEmail'] !== '')
    ? $contactInfo['supportEmail'] : 'support@claimrev.com';
$salesEmail = (isset($contactInfo['salesEmail']) && is_string($contactInfo['salesEmail']) && $contactInfo['salesEmail'] !== '')
    ? $contactInfo['salesEmail'] : 'info@claimrev.com';

// What is waiting, from the Labs API; nothing is shown when it can't say (no key yet, an older Labs API).
$ready = ZitadelKeyStore::getKeyInfo() !== null ? ConnectorApi::getReadyItems() : ReadyItems::unavailable();
$readyCounts = $ready->counts();
$isAdmin = AclMain::aclCheckCore('admin', 'users');

// ACL is covered by the menu item
?>
<!DOCTYPE html>
<html lang="">
<head>
    <?php Header::setupHeader(['opener']); ?>
    <title> <?php echo xlt("DORN Configuration"); ?>  </title>
</head>
<body class="container-fluid">
    <div class="row">
        <div class="col">
            <?php
            require '../templates/navbar.php';
            ?>
        </div>
    </div>
    <div class="row">
        <div class="col">
            <h3><?php echo xlt("DORN Configuration"); ?></h3>
        </div>
    </div>
    <?php if ($ready->available) { ?>
    <div class="row">
        <div class="col">
            <div class="card mb-3">
                <div class="card-body">
                    <h5 class="card-title"><?php echo xlt("Waiting for you"); ?></h5>
                    <ul class="mb-0">
                        <li>
                            <a href="results.php"><?php echo xlt("Results ready"); ?></a>: <?php echo text((string) $readyCounts['results']); ?>
                            <?php if ($readyCounts['abnormal'] > 0) { ?>
                                (<?php echo text((string) $readyCounts['abnormal']); ?> <?php echo xlt("with abnormal flags"); ?>)
                            <?php } ?>
                        </li>
                        <li><a href="orders.php"><?php echo xlt("Orders updated in the last 24 hours"); ?></a>: <?php echo text((string) $readyCounts['orders']); ?></li>
                        <?php if ($isAdmin) { ?>
                            <li><a href="lab_setup.php"><?php echo xlt("New compendiums"); ?></a>: <?php echo text((string) $readyCounts['compendiums']); ?></li>
                        <?php } ?>
                    </ul>
                </div>
            </div>
        </div>
    </div>
    <?php } ?>
    <div class="row">
        <div class="col">
            <?php
            require '../templates/contact.php';
            ?>
        </div>
    </div>
</body>
</html>
