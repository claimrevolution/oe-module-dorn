<?php

/**
 * The DORN environment banner shown on every DORN screen: TEST while the key's account is on DORN
 * test (UAT), and a warning while the local setup still belongs to the other DORN environment.
 * Nothing is shown while the environment is unknown (no key, an older API, not linked).
 *
 * @package OpenEMR
 * @link    https://www.open-emr.org
 *
 * @author    Brad Sharp <brad.sharp@claimrev.com>
 * @copyright Copyright (c) 2026 Brad Sharp <brad.sharp@claimrev.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

use OpenEMR\Common\Acl\AclMain;
use OpenEMR\Modules\Dorn\DornEnvironment;
use OpenEMR\Modules\Dorn\DornEnvironmentService;

try {
    $dornBannerStatus = DornEnvironmentService::current();
    $dornBannerMismatch = DornEnvironmentService::mismatchedSetup();
} catch (\Throwable $e) {
    // The banner must never break a page.
    error_log('DORN environment banner: ' . $e->getMessage());
    $dornBannerStatus = null;
    $dornBannerMismatch = null;
}

if ($dornBannerStatus !== null && $dornBannerStatus->isTest()) { ?>
    <div class="alert alert-warning my-2 py-2" role="alert">
        <strong><?php echo xlt("TEST"); ?></strong>:
        <?php echo xlt("This OpenEMR is connected to DORN test (UAT). Orders go to the labs' test systems and are not real orders."); ?>
        <?php if ($dornBannerStatus->configurationName !== '') { ?>
            <span class="text-muted">(<?php echo text($dornBannerStatus->configurationName); ?>)</span>
        <?php } ?>
    </div>
<?php }
if ($dornBannerMismatch !== null) { ?>
    <div class="alert alert-danger my-2 py-2" role="alert">
        <?php echo xlt(DornEnvironment::mismatchMessage($dornBannerMismatch)); ?>
        <?php echo xlt("Until then, creating routes, installing compendiums and sending orders are blocked."); ?>
        <?php if (AclMain::aclCheckCore('admin', 'users')) { ?>
            <a href="setup.php" class="alert-link"><?php echo xlt("Go to the Setup tab"); ?></a>
        <?php } else { ?>
            <?php echo xlt("Ask an administrator to retire it on the DORN Setup tab."); ?>
        <?php } ?>
    </div>
<?php }
