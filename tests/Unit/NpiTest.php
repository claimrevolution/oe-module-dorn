<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn\Tests\Unit;

use OpenEMR\Modules\Dorn\Npi;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class NpiTest extends TestCase
{
    /** @return iterable<string, array{string, bool}> */
    public static function npis(): iterable
    {
        yield 'CMS example' => ['1234567893', true];
        yield 'another valid' => ['1245319599', true];
        yield 'check digit 8' => ['1993999998', true];
        yield 'check digit wrong' => ['1234567890', false];
        yield 'one digit changed' => ['1245319590', false];
        yield 'nine digits' => ['123456789', false];
        yield 'eleven digits' => ['12345678930', false];
        yield 'a letter' => ['123456789A', false];
        yield 'padded' => [' 1234567893', false];
        yield 'dashes' => ['123-456-7893', false];
        yield 'empty' => ['', false];
    }

    #[DataProvider('npis')]
    public function testCheckDigitUsesLuhnWithThe80840Prefix(string $npi, bool $valid): void
    {
        self::assertSame($valid, Npi::isValid($npi));
    }
}
