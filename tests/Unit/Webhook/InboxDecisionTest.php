<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn\Tests\Unit\Webhook;

use OpenEMR\Modules\Dorn\Webhook\InboxDecision;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class InboxDecisionTest extends TestCase
{
    private const GUID = '6f9619ff-8b86-d011-b42d-00c04fc964ff';

    /** @return iterable<string, array{string, string, string}> */
    public static function pushes(): iterable
    {
        yield 'result, auto-import' => ['result', 'auto', InboxDecision::IMPORT];
        yield 'result, only notify' => ['result', 'notify', InboxDecision::MARK_READY];
        yield 'order status, auto-import' => ['orderstatus', 'auto', InboxDecision::UPDATE_ORDER];
        yield 'order status, only notify' => ['orderstatus', 'notify', InboxDecision::UPDATE_ORDER];
        yield 'compendium, auto-import' => ['compendium', 'auto', InboxDecision::FLAG_COMPENDIUM];
        yield 'compendium, only notify' => ['compendium', 'notify', InboxDecision::FLAG_COMPENDIUM];
        yield 'ping, auto-import' => ['ping', 'auto', InboxDecision::NOTHING];
        yield 'ping, only notify' => ['ping', 'notify', InboxDecision::NOTHING];
        yield 'unknown' => ['lab', 'auto', InboxDecision::NOTHING];
    }

    #[DataProvider('pushes')]
    public function testForPush(string $type, string $mode, string $expected): void
    {
        self::assertSame($expected, InboxDecision::forPush($type, $mode));
    }

    /** @return iterable<string, array{?string, string}> */
    public static function modes(): iterable
    {
        yield 'never set' => [null, InboxDecision::MODE_AUTO];
        yield 'blank' => ['', InboxDecision::MODE_AUTO];
        yield 'auto' => ['auto', InboxDecision::MODE_AUTO];
        yield 'notify' => ['notify', InboxDecision::MODE_NOTIFY];
        yield 'notify in capitals' => ['NOTIFY', InboxDecision::MODE_AUTO];
        yield 'anything else' => ['manual', InboxDecision::MODE_AUTO];
    }

    #[DataProvider('modes')]
    public function testMode(?string $stored, string $expected): void
    {
        self::assertSame($expected, InboxDecision::mode($stored));
    }

    /** @return iterable<string, array{list<array{success: bool, fetchFailed: bool}>, int, string}> */
    public static function resultOutcomes(): iterable
    {
        $filed = ['success' => true, 'fetchFailed' => false];
        $notFetched = ['success' => false, 'fetchFailed' => true];
        $notFiled = ['success' => false, 'fetchFailed' => false];

        yield 'filed' => [[$filed], 1, InboxDecision::DONE];
        yield 'split, both filed' => [[$filed, $filed], 1, InboxDecision::DONE];
        yield 'nothing came back, first try' => [[], 1, InboxDecision::RETRY];
        yield 'fetch failed, first try' => [[$notFetched], 1, InboxDecision::RETRY];
        yield 'fetch failed, second try' => [[$notFetched], 2, InboxDecision::RETRY];
        yield 'fetch failed, third try' => [[$notFetched], 3, InboxDecision::FAILED];
        yield 'not filed' => [[$notFiled], 1, InboxDecision::FAILED];
        yield 'split, one filed and one not fetched' => [[$filed, $notFetched], 1, InboxDecision::FAILED];
    }

    /** @param list<array{success: bool, fetchFailed: bool}> $parts */
    #[DataProvider('resultOutcomes')]
    public function testResultOutcome(array $parts, int $attempts, string $expected): void
    {
        self::assertSame($expected, InboxDecision::resultOutcome($parts, $attempts));
    }

    /** @return iterable<string, array{list<array{success: bool, fetchFailed: bool}>, string}> */
    public static function manualOutcomes(): iterable
    {
        $filed = ['success' => true, 'fetchFailed' => false];
        $notFetched = ['success' => false, 'fetchFailed' => true];
        $notFiled = ['success' => false, 'fetchFailed' => false];

        yield 'filed' => [[$filed], InboxDecision::DONE];
        yield 'split, both filed' => [[$filed, $filed], InboxDecision::DONE];
        yield 'nothing came back' => [[], InboxDecision::RELEASE];
        yield 'fetch failed' => [[$notFetched], InboxDecision::RELEASE];
        yield 'not filed' => [[$notFiled], InboxDecision::FAILED];
        yield 'split, one filed' => [[$filed, $notFiled], InboxDecision::FAILED];
        yield 'split, one filed, one not fetched' => [[$filed, $notFetched], InboxDecision::FAILED];
    }

    /** @param list<array{success: bool, fetchFailed: bool}> $parts */
    #[DataProvider('manualOutcomes')]
    public function testManualOutcome(array $parts, string $expected): void
    {
        self::assertSame($expected, InboxDecision::manualOutcome($parts));
    }

    /** @return iterable<string, array{int, string}> */
    public static function errors(): iterable
    {
        yield 'first try' => [1, InboxDecision::RETRY];
        yield 'second try' => [2, InboxDecision::RETRY];
        yield 'third try' => [3, InboxDecision::FAILED];
    }

    #[DataProvider('errors')]
    public function testAfterError(int $attempts, string $expected): void
    {
        self::assertSame($expected, InboxDecision::afterError($attempts));
    }

    public function testRetryDelay(): void
    {
        self::assertSame([5, 10], [InboxDecision::retryDelayMinutes(1), InboxDecision::retryDelayMinutes(2)]);
    }

    public function testOnlyResultsAreDeduplicated(): void
    {
        self::assertSame('result:' . self::GUID, InboxDecision::dedupeKey('result', self::GUID));
        self::assertNull(InboxDecision::dedupeKey('orderstatus', self::GUID));
        self::assertNull(InboxDecision::dedupeKey('compendium', self::GUID));
    }

    /** @return iterable<string, array{?array{state: string, lastError: string, importing: bool}, string, string}> */
    public static function readyLabels(): iterable
    {
        yield 'not tried, auto-import' => [null, 'auto', 'Waiting for automatic import'];
        yield 'not tried, only notify' => [null, 'notify', 'Waiting for you to retrieve'];
        yield 'being imported' => [['state' => 'pending', 'lastError' => '', 'importing' => true], 'auto', 'Importing now'];
        yield 'failed' => [['state' => 'failed', 'lastError' => 'Procedure order not found: 12', 'importing' => false], 'auto', 'Automatic import failed'];
        yield 'waiting for a retry' => [['state' => 'pending', 'lastError' => 'No results found', 'importing' => false], 'auto', 'Will try again shortly'];
        yield 'imported' => [['state' => 'done', 'lastError' => '', 'importing' => false], 'auto', 'Imported'];
        yield 'marked ready' => [['state' => 'ready', 'lastError' => '', 'importing' => false], 'notify', 'Waiting for you to retrieve'];
    }

    /** @param array{state: string, lastError: string, importing: bool}|null $inbox */
    #[DataProvider('readyLabels')]
    public function testReadyLabel(?array $inbox, string $mode, string $expected): void
    {
        self::assertSame($expected, InboxDecision::readyLabel($inbox, $mode));
    }
    /** @return iterable<string, array{string, bool, int, string}> */
    public static function claims(): iterable
    {
        yield "result, first claim" => ["result", false, 1, InboxDecision::PROCEED];
        yield "result, after a retry" => ["result", false, 2, InboxDecision::PROCEED];
        yield "result, the last run died while importing" => ["result", true, 2, InboxDecision::INTERRUPTED];
        yield "result, died on its last try" => ["result", true, 4, InboxDecision::INTERRUPTED];
        yield "order status, the last run died" => ["orderstatus", true, 2, InboxDecision::PROCEED];
        yield "order status, died on its last try" => ["orderstatus", true, 4, InboxDecision::FAILED];
        yield "compendium, the last run died" => ["compendium", true, 3, InboxDecision::PROCEED];
    }

    #[DataProvider("claims")]
    public function testOnClaim(string $type, bool $interrupted, int $attempts, string $expected): void
    {
        self::assertSame($expected, InboxDecision::onClaim($type, $interrupted, $attempts));
    }

    /** @return iterable<string, array{string, int, string}> */
    public static function exceptions(): iterable
    {
        yield "an import, first try" => [InboxDecision::IMPORT, 1, InboxDecision::FAILED];
        yield "an order update, first try" => [InboxDecision::UPDATE_ORDER, 1, InboxDecision::RETRY];
        yield "an order update, last try" => [InboxDecision::UPDATE_ORDER, 3, InboxDecision::FAILED];
        yield "a compendium flag, first try" => [InboxDecision::FLAG_COMPENDIUM, 1, InboxDecision::RETRY];
        yield "marking a result ready, first try" => [InboxDecision::MARK_READY, 1, InboxDecision::RETRY];
    }

    #[DataProvider("exceptions")]
    public function testAfterException(string $action, int $attempts, string $expected): void
    {
        self::assertSame($expected, InboxDecision::afterException($action, $attempts));
    }
}