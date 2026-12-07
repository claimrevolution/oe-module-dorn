<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn\Tests\Unit;

use OpenEMR\Modules\Dorn\OrderProgress;
use PHPUnit\Framework\TestCase;

final class OrderProgressTest extends TestCase
{
    public function testASendRoutesAPendingOrBlankOrder(): void
    {
        self::assertSame('routed', OrderProgress::afterSend(''));
        self::assertSame('routed', OrderProgress::afterSend('pending'));
        self::assertSame('routed', OrderProgress::afterSend(' Pending '));
    }

    public function testASendNeverMovesAnOrderBackOrPastStaff(): void
    {
        self::assertNull(OrderProgress::afterSend('routed'));
        self::assertNull(OrderProgress::afterSend('complete'));
        self::assertNull(OrderProgress::afterSend('canceled'));
    }

    public function testResultsCompleteAnOrderOnceEveryTestIsFinished(): void
    {
        self::assertSame('complete', OrderProgress::afterResults('routed', 1, 1));
        self::assertSame('complete', OrderProgress::afterResults('', 2, 2));
        self::assertSame('complete', OrderProgress::afterResults('pending', 3, 3));
    }

    public function testResultsLeaveAnOrderWithTestsStillOpen(): void
    {
        self::assertNull(OrderProgress::afterResults('routed', 2, 1));
        self::assertNull(OrderProgress::afterResults('routed', 0, 0));
    }

    public function testResultsNeverChangeACompleteOrCanceledOrder(): void
    {
        self::assertNull(OrderProgress::afterResults('complete', 1, 1));
        self::assertNull(OrderProgress::afterResults('canceled', 1, 1));
    }

    public function testFinalAndCorrectedReportsFinishATest(): void
    {
        self::assertSame(['final', 'correct'], OrderProgress::FINISHED_REPORTS);
    }
}
