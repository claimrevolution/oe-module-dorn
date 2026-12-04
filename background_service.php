<?php

/**
 * The function OpenEMR's background services call every 5 minutes (background_services row DORN_Results). Opening this file
 * directly only defines the function.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @author    Brad Sharp <brad.sharp@claimrev.com>
 * @copyright Copyright (c) 2026 Brad Sharp <brad.sharp@claimrev.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

if (!function_exists('oe_module_dorn_background_service')) {
    function oe_module_dorn_background_service(): void
    {
        try {
            \OpenEMR\Modules\Dorn\Webhook\DornBackgroundService::run();
        } catch (\Throwable $e) {
            // A failed run is retried on the next one; OpenEMR ignores what the function returns.
            error_log('DORN background service failed: ' . $e->getMessage());
        }
    }
}
