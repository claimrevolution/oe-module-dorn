<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn\Tests\Unit;

use OpenEMR\Modules\Dorn\DornSchema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DornSchemaTest extends TestCase
{
    /**
     * @return iterable<string, array{int, bool}>
     *
     * @codeCoverageIgnore Data providers run before coverage instrumentation starts.
     */
    public static function installedVersions(): iterable
    {
        yield 'never recorded (1.x, or a backfill that failed or was cut off)' => [0, true];
        yield 'version that added dorn_environment' => [1, false];
        yield 'current version' => [DornSchema::VERSION, false];
    }

    #[DataProvider('installedVersions')]
    public function testOwesEnvironmentBackfill(int $installedVersion, bool $expected): void
    {
        self::assertSame($expected, DornSchema::owesEnvironmentBackfill($installedVersion));
    }
}
