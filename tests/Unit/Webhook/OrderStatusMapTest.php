<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn\Tests\Unit\Webhook;

use OpenEMR\Modules\Dorn\Webhook\OrderStatusMap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OrderStatusMapTest extends TestCase
{
    /** @return iterable<string, array{string, string, ?string, bool}> */
    public static function statuses(): iterable
    {
        yield 'received, pending order' => ['OrderReceived', 'pending', 'routed', false];
        yield 'queued, blank status' => ['OrderQueued', '', 'routed', false];
        yield 'retrieved, already routed' => ['OrderRetrieved', 'routed', null, false];
        yield 'acknowledged by the lab' => ['AckOrderRetrieved', 'pending', 'routed', false];
        yield 'results queued' => ['ResultQueued', 'pending', 'routed', false];
        yield 'nacked by the lab' => ['NackOrderRetrieved', 'pending', null, true];
        yield 'error' => ['Error', 'routed', null, true];
        yield 'complete stays complete' => ['OrderRetrieved', 'complete', null, false];
        yield 'nacked after it was canceled' => ['NackOrderRetrieved', 'canceled', null, true];
        yield 'case does not matter' => ['orderretrieved', 'Pending', 'routed', false];
        yield 'unknown status' => ['SomethingNew', 'pending', null, false];
    }

    #[DataProvider('statuses')]
    public function testDecide(string $dornStatus, string $current, ?string $status, bool $rejected): void
    {
        self::assertSame(['status' => $status, 'rejected' => $rejected], OrderStatusMap::decide($dornStatus, $current));
    }

    private const ORDER = '0b7c2f4e-1a2b-4c3d-8e9f-001122334455';
    private const OTHER_ORDER = '9d3c1e2f-5a6b-4c7d-8e9f-554433221100';
    private const LAB = '6f9619ff-8b86-d011-b42d-00c04fc964ff';
    private const OTHER_LAB = '11111111-2222-3333-4444-555555555555';

    private static function row(string $orderGuid, string $labGuid, string $code = 'OrderReceived'): object
    {
        return (object) ['orderGuid' => $orderGuid, 'labGuid' => $labGuid, 'orderStatusShortKeyCode' => $code];
    }

    public function testThePushedOrderGuidPicksItsRow(): void
    {
        $match = self::row(strtoupper(self::ORDER), self::LAB, 'AckOrderRetrieved');

        self::assertSame($match, OrderStatusMap::pickStatus([self::row(self::OTHER_ORDER, self::LAB), $match], self::ORDER, [self::LAB]));
    }

    public function testAnotherOrderGuidIsNeverUsed(): void
    {
        self::assertNull(OrderStatusMap::pickStatus([self::row(self::OTHER_ORDER, self::LAB)], self::ORDER, [self::LAB]));
    }

    public function testAnotherLabsOrderWithTheSameNumberIsNeverUsed(): void
    {
        self::assertNull(OrderStatusMap::pickStatus([self::row(self::ORDER, self::OTHER_LAB)], self::ORDER, [self::LAB]));
    }

    public function testWithoutAnOrderGuidTheFirstRowOfTheOrdersLabIsUsed(): void
    {
        $match = self::row(self::ORDER, self::LAB);

        self::assertSame($match, OrderStatusMap::pickStatus([self::row(self::OTHER_ORDER, self::OTHER_LAB), $match], '', [strtoupper(self::LAB)]));
    }

    public function testRowsThatAreNotObjectsAreSkipped(): void
    {
        self::assertNull(OrderStatusMap::pickStatus(['text', null], '', [self::LAB]));
    }
}
