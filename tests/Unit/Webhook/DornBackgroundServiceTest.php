<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn\Tests\Unit\Webhook;

use OpenEMR\Modules\Dorn\Webhook\DornBackgroundService;
use PHPUnit\Framework\TestCase;

final class DornBackgroundServiceTest extends TestCase
{
    private const MODULE = __DIR__ . '/../../..';

    public function testTheIncludeIsRelativeToOpenEmr(): void
    {
        self::assertSame(
            '/interface/modules/custom_modules/oe-module-dorn/background_service.php',
            DornBackgroundService::requireOncePath('oe-module-dorn')
        );
    }

    public function testTheNameFitsBackgroundServicesName(): void
    {
        self::assertLessThanOrEqual(31, strlen(DornBackgroundService::NAME));
    }

    /** The listener and table.sql can't use the class (they run before the module's namespace is loaded), so they repeat it. */
    public function testTheListenerTableSqlAndFunctionFileAgree(): void
    {
        $listener = (string) file_get_contents(self::MODULE . '/ModuleManagerListener.php');
        $tableSql = (string) file_get_contents(self::MODULE . '/table.sql');
        $functionFile = (string) file_get_contents(self::MODULE . '/background_service.php');

        self::assertStringContainsString("'" . DornBackgroundService::NAME . "'", $listener);
        self::assertStringContainsString('#IfNotRow background_services name ' . DornBackgroundService::NAME, $tableSql);
        self::assertStringContainsString("'" . DornBackgroundService::FUNCTION . "'", $tableSql);
        self::assertStringContainsString("'" . DornBackgroundService::requireOncePath('oe-module-dorn') . "'", $tableSql);
        self::assertStringContainsString('function ' . DornBackgroundService::FUNCTION . '(', $functionFile);
    }

    /** @return array{orderGuid: string, originalOrderNumber: string, status: string, statusUpdatedUtc: string} */
    private static function order(string $number, string $updated, string $guid = '0b7c2f4e-1a2b-4c3d-8e9f-001122334455'): array
    {
        return ['orderGuid' => $guid, 'originalOrderNumber' => $number, 'status' => 'accepted', 'statusUpdatedUtc' => $updated];
    }

    public function testWithoutACursorEveryOrderIsSweptOldestFirst(): void
    {
        $sweep = DornBackgroundService::ordersToSweep([
            self::order('12', '2026-12-03T10:05:00Z'),
            self::order('11', '2026-12-03T10:00:00.5Z'),
        ], null, 10);

        self::assertSame(['11', '12'], array_column($sweep['orders'], 'originalOrderNumber'));
        self::assertSame('2026-12-03T10:05:00.000000Z', $sweep['cursor']);
    }

    public function testOrdersAtOrBeforeTheCursorAreLeftAlone(): void
    {
        $sweep = DornBackgroundService::ordersToSweep([
            self::order('11', '2026-12-03T10:00:00Z'),
            self::order('12', '2026-12-03T10:05:00.25Z'),
        ], '2026-12-03T10:00:00.000000Z', 10);

        self::assertSame(['12'], array_column($sweep['orders'], 'originalOrderNumber'));
        self::assertSame('2026-12-03T10:05:00.250000Z', $sweep['cursor']);
    }

    public function testNothingNewKeepsTheCursor(): void
    {
        $sweep = DornBackgroundService::ordersToSweep([self::order('11', '2026-12-03T10:00:00Z')], '2026-12-03T10:00:00.000000Z', 10);

        self::assertSame([], $sweep['orders']);
        self::assertSame('2026-12-03T10:00:00.000000Z', $sweep['cursor']);
    }

    public function testTheBatchStopsAtTheLimitAndTheNextRunCarriesOn(): void
    {
        $orders = [self::order('1', '2026-12-03T10:00:00Z'), self::order('2', '2026-12-03T10:01:00Z'), self::order('3', '2026-12-03T10:02:00Z')];

        $first = DornBackgroundService::ordersToSweep($orders, null, 2);
        $second = DornBackgroundService::ordersToSweep($orders, $first['cursor'], 2);

        self::assertSame(['1', '2'], array_column($first['orders'], 'originalOrderNumber'));
        self::assertSame(['3'], array_column($second['orders'], 'originalOrderNumber'));
    }

    public function testOrdersSharingTheLastTimeStayInOneBatch(): void
    {
        $sweep = DornBackgroundService::ordersToSweep([
            self::order('1', '2026-12-03T10:00:00Z'),
            self::order('2', '2026-12-03T10:01:00Z'),
            self::order('3', '2026-12-03T10:01:00Z'),
        ], null, 2);

        self::assertSame(['1', '2', '3'], array_column($sweep['orders'], 'originalOrderNumber'));
    }

    public function testOrdersThatAreNotOpenEmrsOrBadlyDatedAreSkippedButPassed(): void
    {
        $sweep = DornBackgroundService::ordersToSweep([
            self::order('ABC-1', '2026-12-03T10:00:00Z'),
            self::order('7', 'not a date'),
            self::order('8', '2026-12-03T10:02:00Z'),
        ], null, 10);

        self::assertSame(['8'], array_column($sweep['orders'], 'originalOrderNumber'));
        self::assertSame('2026-12-03T10:02:00.000000Z', $sweep['cursor']);
    }

    public function testATimeWithAnOffsetIsReadAsUtc(): void
    {
        $sweep = DornBackgroundService::ordersToSweep([self::order('9', '2026-12-03T05:00:00-05:00')], null, 10);

        self::assertSame('2026-12-03T10:00:00.000000Z', $sweep['cursor']);
    }
    public function testACutBatchSavesTheTimeOfTheLastOrderHandled(): void
    {
        $orders = [self::order('1', '2026-12-03T10:00:00Z'), self::order('2', '2026-12-03T10:01:00Z'), self::order('3', '2026-12-03T10:02:00Z')];

        self::assertSame('2026-12-03T10:01:00.000000Z', DornBackgroundService::cursorAfterCut($orders, 2, null));
    }

    public function testACutBatchNeverSplitsOrdersSharingATime(): void
    {
        $orders = [self::order('1', '2026-12-03T10:00:00Z'), self::order('2', '2026-12-03T10:01:00Z'), self::order('3', '2026-12-03T10:01:00Z')];

        // Order 3 shares order 2's time, so the cursor stops before both and the next run takes them again.
        self::assertSame('2026-12-03T10:00:00.000000Z', DornBackgroundService::cursorAfterCut($orders, 2, null));
    }

    public function testACutBeforeAnyOrderKeepsTheCursor(): void
    {
        $orders = [self::order('1', '2026-12-03T10:00:00Z')];

        self::assertNull(DornBackgroundService::cursorAfterCut($orders, 0, null));
        self::assertSame('2026-12-03T09:00:00.000000Z', DornBackgroundService::cursorAfterCut($orders, 0, '2026-12-03T09:00:00.000000Z'));
    }

    public function testPushesCoverABatchOnlyWhenConnectedBeforeItsOldestChange(): void
    {
        $orders = [self::order('2', '2026-12-03T10:05:00Z'), self::order('1', '2026-12-03T10:00:00Z')];

        self::assertTrue(DornBackgroundService::pushesCover('2026-12-03T09:59:59Z', $orders));
        self::assertFalse(DornBackgroundService::pushesCover('2026-12-03T10:00:00Z', $orders), 'connected at the same moment');
        self::assertFalse(DornBackgroundService::pushesCover('2026-12-03T10:03:00Z', $orders), 'reconnected during the batch');
        self::assertFalse(DornBackgroundService::pushesCover('', $orders), 'never verified');
        self::assertFalse(DornBackgroundService::pushesCover('not a date', $orders));
        self::assertFalse(DornBackgroundService::pushesCover('2026-12-03T09:00:00Z', []));
    }
}
