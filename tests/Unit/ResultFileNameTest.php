<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn\Tests\Unit;

use OpenEMR\Modules\Dorn\ResultFileName;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ResultFileNameTest extends TestCase
{
    /**
     * @return iterable<string, array{int|string|null, string}>
     *
     * @codeCoverageIgnore Data providers run before coverage instrumentation starts.
     */
    public static function orderNumbers(): iterable
    {
        yield 'plain' => ['ORD-12345', 'result_ORD-12345.hl7'];
        yield 'dots and underscores kept' => ['a.b_c', 'result_a.b_c.hl7'];
        yield 'integer' => [12345, 'result_12345.hl7'];
        yield 'parent traversal' => ['../../../sites/default/sqlconf.php', 'result_sqlconf.php.hl7'];
        yield 'absolute path' => ['/etc/passwd', 'result_passwd.hl7'];
        yield 'dot-dot alone' => ['..', 'result_...hl7'];
        // basename() splits on backslashes only on Windows; either way the name stays one safe segment.
        yield 'backslashes' => ['..\..\x', DIRECTORY_SEPARATOR === '\\' ? 'result_x.hl7' : 'result_.._.._x.hl7'];
        yield 'spaces and symbols' => ['A B;C$D', 'result_A_B_C_D.hl7'];
        yield 'null byte' => ['x' . chr(0) . 'y', 'result_x_y.hl7'];
        yield 'missing' => [null, 'result_.hl7'];
    }

    #[DataProvider('orderNumbers')]
    public function testForOrderNumber(int|string|null $orderNumber, string $expected): void
    {
        $name = ResultFileName::forOrderNumber($orderNumber);
        self::assertSame($expected, $name);
        // Whatever the input, the name is a single path segment.
        self::assertSame($name, basename($name));
        self::assertMatchesRegularExpression('/^[A-Za-z0-9._-]+$/', $name);
    }
}
