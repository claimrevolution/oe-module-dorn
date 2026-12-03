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
}
