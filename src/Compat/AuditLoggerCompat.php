<?php

/**
 * Cross-version accessor for OpenEMR's EventAuditLogger singleton.
 *
 * 8.0.x and master build EventAuditLogger on OpenEMR's SingletonTrait (getInstance()); 7.x builds it
 * on Waryway's Singleton trait, which only has instance(). Calling the wrong one is a fatal error.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @author    Brad Sharp <brad.sharp@claimrev.com>
 * @copyright Copyright (c) 2026 Brad Sharp <brad.sharp@claimrev.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn\Compat;

use OpenEMR\Common\Logging\EventAuditLogger;

final class AuditLoggerCompat
{
    public static function logger(): EventAuditLogger
    {
        $method = self::accessorFor(EventAuditLogger::class);

        return EventAuditLogger::$method();
    }

    /**
     * The static singleton accessor a class offers: getInstance() (8.0.x, master) or instance() (7.x).
     *
     * @param class-string $class
     */
    public static function accessorFor(string $class): string
    {
        if (method_exists($class, 'getInstance')) {
            return 'getInstance';
        }
        if (method_exists($class, 'instance')) {
            return 'instance';
        }

        throw new \RuntimeException("$class has no singleton accessor");
    }
}
