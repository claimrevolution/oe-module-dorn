<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn\Tests\Unit;

use OpenEMR\Modules\Dorn\ResultsAckPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ResultsAckPolicyTest extends TestCase
{
    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function dryRuns(): iterable
    {
        yield 'clean' => [['mssgs' => [], 'needmatch' => false], ResultsAckPolicy::IMPORT];
        yield 'informational only' => [['mssgs' => ['>Document created: x.txt']], ResultsAckPolicy::IMPORT];
        yield 'no MSH' => [
            ['mssgs' => ['*Input does not begin with a MSH segment'], 'fatal' => true, 'parseError' => true],
            ResultsAckPolicy::REJECT,
        ];
        yield 'unknown segment' => [
            ['mssgs' => ["*Segment name 'ZZZ' is misplaced or unknown"], 'fatal' => true, 'parseError' => true],
            ResultsAckPolicy::REJECT,
        ];
        yield 'missing document category' => [
            ['mssgs' => ['*Document category for lab results does not exist: Lab Report'], 'fatal' => true],
            ResultsAckPolicy::LEAVE_PENDING,
        ];
        yield 'order not found' => [
            ['mssgs' => ['*Procedure order not found: 12'], 'fatal' => true, 'parseError' => false],
            ResultsAckPolicy::LEAVE_PENDING,
        ];
        yield 'parse flag without fatal' => [['mssgs' => [], 'parseError' => true], ResultsAckPolicy::IMPORT];
    }

    /** @param array<string, mixed> $parse */
    #[DataProvider('dryRuns')]
    public function testAfterDryRun(array $parse, string $expected): void
    {
        self::assertSame($expected, ResultsAckPolicy::afterDryRun($parse));
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function imports(): iterable
    {
        yield 'clean' => [['mssgs' => []], ResultsAckPolicy::ACK];
        yield 'informational only' => [['mssgs' => ['>Document created: x.txt'], 'needmatch' => false], ResultsAckPolicy::ACK];
        yield 'document save failed' => [['mssgs' => ['*Cannot save file'], 'fatal' => true], ResultsAckPolicy::LEAVE_PENDING];
        yield 'needs patient match' => [['mssgs' => [], 'needmatch' => true], ResultsAckPolicy::LEAVE_PENDING];
        yield 'parse error' => [
            ['mssgs' => ['*ZEF segment internal error'], 'fatal' => true, 'parseError' => true],
            ResultsAckPolicy::LEAVE_PENDING,
        ];
    }

    /** @param array<string, mixed> $parse */
    #[DataProvider('imports')]
    public function testAfterImport(array $parse, string $expected): void
    {
        self::assertSame($expected, ResultsAckPolicy::afterImport($parse));
    }

    public function testMessagesAreAPlainStringList(): void
    {
        self::assertSame(['*a', '>b'], ResultsAckPolicy::messages(['mssgs' => [3 => '*a', 7 => '>b']]));
        self::assertSame([], ResultsAckPolicy::messages([]));
    }
}
