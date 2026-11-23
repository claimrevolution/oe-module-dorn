<?php

/**
 * PHPUnit bootstrap.
 *
 * OpenEMR is not installable as a dev dependency, so the unit tests cover the module's pure code
 * (ZITADEL key parsing and assertion signing, environment mapping), which needs nothing from core.
 */

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';
