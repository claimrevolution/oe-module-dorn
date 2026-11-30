<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn\Tests\Unit;

use OpenEMR\Modules\Dorn\DornEnvironment;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DornEnvironmentTest extends TestCase
{
    /** @return iterable<string, array{mixed, ?string}> */
    public static function values(): iterable
    {
        yield 'test' => ['test', 'test'];
        yield 'production' => ['production', 'production'];
        yield 'any case and spaces' => [' Production ', 'production'];
        yield 'TEST' => ['TEST', 'test'];
        yield 'blank' => ['', null];
        yield 'unknown word' => ['staging', null];
        yield 'null' => [null, null];
        yield 'not a string' => [1, null];
    }

    #[DataProvider('values')]
    public function testParse(mixed $value, ?string $expected): void
    {
        self::assertSame($expected, DornEnvironment::parse($value));
    }

    public function testLabels(): void
    {
        self::assertSame('Test (UAT)', DornEnvironment::label('test'));
        self::assertSame('Production', DornEnvironment::label('production'));
        self::assertSame('Unknown', DornEnvironment::label(null));
    }

    /** @return iterable<string, array{?string, ?string, bool}> */
    public static function mismatches(): iterable
    {
        yield 'test key, test setup' => ['test', 'test', false];
        yield 'production key, production setup' => ['production', 'production', false];
        yield 'production key, test setup' => ['production', 'test', true];
        yield 'test key, production setup' => ['test', 'production', true];
        yield 'no setup yet' => ['production', null, false];
        yield 'environment unknown (old API, not linked)' => [null, 'test', false];
        yield 'nothing known' => [null, null, false];
    }

    #[DataProvider('mismatches')]
    public function testMismatchBlocksOnlyWhenBothSidesAreKnownAndDiffer(?string $current, ?string $setup, bool $expected): void
    {
        self::assertSame($expected, DornEnvironment::isMismatch($current, $setup));
    }

    public function testMismatchMessageAndButtonNameTheOldSetup(): void
    {
        self::assertSame('Your DORN setup was made on DORN test. Retire it to start on production.', DornEnvironment::mismatchMessage('test'));
        self::assertSame('Your DORN setup was made on DORN production. Retire it to start on test.', DornEnvironment::mismatchMessage('production'));
        self::assertSame('Retire DORN test setup', DornEnvironment::retireButtonLabel('test'));
        self::assertSame('Retire DORN production setup', DornEnvironment::retireButtonLabel('production'));
    }

    public function testRetiredNameAddsTheSuffixOnce(): void
    {
        self::assertSame('LabCorp (DORN test)', DornEnvironment::retiredName('LabCorp', 'test'));
        self::assertSame('LabCorp (DORN test)', DornEnvironment::retiredName('LabCorp (DORN test)', 'test'));
        self::assertSame('Quest (A1) (DORN production)', DornEnvironment::retiredName('Quest (A1) ', 'production'));
    }

    public function testRetiredNameStillFitsTheColumn(): void
    {
        $name = DornEnvironment::retiredName(str_repeat('x', 300), 'test');

        self::assertSame(255, mb_strlen($name));
        self::assertStringEndsWith(' (DORN test)', $name);
    }

    /** @return iterable<string, array{array<int, mixed>, ?string}> */
    public static function routeEnvironments(): iterable
    {
        yield 'no routes' => [[], null];
        yield 'all test' => [['test', 'test'], 'test'];
        yield 'production' => [['production'], 'production'];
        yield 'unknown rows are ignored' => [[null, 'test', ''], 'test'];
        yield 'only unknown rows' => [[null], null];
        yield 'mixed is left to staff' => [['test', 'production'], null];
    }

    /** @param array<int, mixed> $environments */
    #[DataProvider('routeEnvironments')]
    public function testSetupFromRoutes(array $environments, ?string $expected): void
    {
        self::assertSame($expected, DornEnvironment::setupFromRoutes($environments));
    }
}
