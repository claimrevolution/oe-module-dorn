<?php

/**
 * Cross-version access to the logged-in user's session.
 *
 * OpenEMR changed how the session is reached three times across the lines this
 * module supports:
 *  - master/flex: SessionWrapperFactory::getInstance()->getActiveSession(), a Symfony SessionInterface.
 *  - 8.0.x:       SessionWrapperFactory::getInstance()->getWrapper(), a SessionWrapperInterface.
 *  - 7.x:         no SessionWrapperFactory at all; the session is plain $_SESSION.
 * Calling getActiveSession() on 8.0.x, or the factory at all on 7.x, is a fatal error, so every
 * module call site goes through this helper instead.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @author    Brad Sharp <brad.sharp@claimrev.com>
 * @copyright Copyright (c) 2026 Brad Sharp <brad.sharp@claimrev.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn\Compat;

final class SessionCompat
{
    private const FACTORY_CLASS = 'OpenEMR\Common\Session\SessionWrapperFactory';

    /**
     * Read one session value (e.g. 'authUser', 'authProvider') on any supported line.
     */
    public static function get(string $key, mixed $default = null): mixed
    {
        $factory = self::factory();
        $session = $factory === null ? null : self::sessionFromFactory($factory);
        if ($session !== null) {
            return $session->get($key, $default);
        }

        return self::fromArray($_SESSION ?? [], $key, $default);
    }

    /**
     * The Symfony session from master's getActiveSession(), or null on lines that don't have it.
     * Only master's CsrfUtils takes a session argument, and it wants exactly this object.
     */
    public static function activeSymfonySession(): ?object
    {
        $factory = self::factory();
        if ($factory === null || !method_exists($factory, 'getActiveSession')) {
            return null;
        }

        return $factory->getActiveSession();
    }

    /**
     * Pick the session object a factory offers: master's getActiveSession(), else 8.0.x's getWrapper().
     * Returns null when the factory has neither, so the caller falls back to $_SESSION.
     */
    public static function sessionFromFactory(object $factory): ?object
    {
        if (method_exists($factory, 'getActiveSession')) {
            return $factory->getActiveSession();
        }
        if (method_exists($factory, 'getWrapper')) {
            return $factory->getWrapper();
        }

        return null;
    }

    /**
     * The 7.x path: read from a $_SESSION-shaped array.
     *
     * @param array<array-key, mixed> $session
     */
    public static function fromArray(array $session, string $key, mixed $default = null): mixed
    {
        return array_key_exists($key, $session) ? $session[$key] : $default;
    }

    private static function factory(): ?object
    {
        if (!class_exists(self::FACTORY_CLASS)) {
            return null;
        }

        return (self::FACTORY_CLASS)::getInstance();
    }
}
