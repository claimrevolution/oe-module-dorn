<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn\Tests\Unit\Webhook;

use OpenEMR\Modules\Dorn\Webhook\NotifyGate;
use PHPUnit\Framework\TestCase;

final class NotifyGateTest extends TestCase
{
    public function testOpenOnlyForAnEnabledModuleWithAStoredSecret(): void
    {
        self::assertTrue(NotifyGate::decide(true, 'v1:encrypted'));
    }

    public function testShutForADisabledModule(): void
    {
        self::assertFalse(NotifyGate::decide(false, 'v1:encrypted'));
    }

    public function testShutWhenNotificationsWereNeverTurnedOn(): void
    {
        self::assertFalse(NotifyGate::decide(true, null));
        self::assertFalse(NotifyGate::decide(true, ''));
    }
}
