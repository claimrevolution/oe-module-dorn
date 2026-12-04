<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn\Tests\Unit;

use OpenEMR\Modules\Dorn\Compat\AuditLoggerCompat;
use OpenEMR\Modules\Dorn\Compat\SessionCompat;
use PHPUnit\Framework\TestCase;

final class CompatTest extends TestCase
{
    public function testMasterFactoryUsesActiveSession(): void
    {
        $active = new \stdClass();
        $factory = new class ($active) {
            public function __construct(private object $active)
            {
            }

            public function getActiveSession(): object
            {
                return $this->active;
            }

            public function getWrapper(): object
            {
                return new \stdClass();
            }
        };

        self::assertSame($active, SessionCompat::sessionFromFactory($factory));
    }

    public function testEightZeroFactoryUsesWrapper(): void
    {
        $wrapper = new \stdClass();
        $factory = new class ($wrapper) {
            public function __construct(private object $wrapper)
            {
            }

            public function getWrapper(): object
            {
                return $this->wrapper;
            }
        };

        self::assertSame($wrapper, SessionCompat::sessionFromFactory($factory));
    }

    public function testFactoryWithNeitherFallsBack(): void
    {
        self::assertNull(SessionCompat::sessionFromFactory(new \stdClass()));
    }

    public function testSessionArrayLookup(): void
    {
        self::assertSame('admin', SessionCompat::fromArray(['authUser' => 'admin'], 'authUser'));
        self::assertNull(SessionCompat::fromArray(['authUser' => null], 'authUser', 'x'));
        self::assertSame('x', SessionCompat::fromArray([], 'authUser', 'x'));
    }

    public function testWithoutSessionFactoryReadsSuperglobal(): void
    {
        // No OpenEMR in the test run, so SessionWrapperFactory doesn't exist: the 7.x path.
        $saved = $_SESSION ?? null;
        $_SESSION = ['authUser' => 'dr-who', 'authProvider' => 'Default'];
        try {
            self::assertSame('dr-who', SessionCompat::get('authUser'));
            self::assertSame('Default', SessionCompat::get('authProvider'));
            self::assertSame('', SessionCompat::get('missing', ''));
            self::assertNull(SessionCompat::activeSymfonySession());
        } finally {
            if ($saved === null) {
                unset($_SESSION);
            } else {
                $_SESSION = $saved;
            }
        }
    }

    public function testAuditLoggerAccessorPerLine(): void
    {
        self::assertSame('getInstance', AuditLoggerCompat::accessorFor(SingletonTraitStyle::class));
        self::assertSame('instance', AuditLoggerCompat::accessorFor(WarywayStyle::class));
    }

    public function testAuditLoggerWithoutAccessorThrows(): void
    {
        $this->expectException(\RuntimeException::class);
        AuditLoggerCompat::accessorFor(\stdClass::class);
    }
}

final class SingletonTraitStyle
{
    public static function getInstance(): static
    {
        return new static();
    }
}

final class WarywayStyle
{
    public static function instance(): static
    {
        return new static();
    }
}
