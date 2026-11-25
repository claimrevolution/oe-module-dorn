<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn\Tests\Unit;

use OpenEMR\Modules\Dorn\models\CreateRouteFromPrimaryViewModel;
use PHPUnit\Framework\TestCase;

final class CreateRouteFromPrimaryViewModelTest extends TestCase
{
    public function testTheAcceptanceTimeIsSetAtSaveNotTakenFromTheForm(): void
    {
        $model = CreateRouteFromPrimaryViewModel::loadByPost([
            'form_labGuid' => 'lab-1',
            'form_eulaAcceptance' => '1',
            'form_eulaAcceptanceDateTimeUtc' => '1999-01-01T00:00:00Z',
        ], 1764072000);

        self::assertTrue($model->eulaAcceptance);
        self::assertSame('2025-11-25T12:00:00Z', $model->eulaAcceptanceDateTimeUtc);
        self::assertSame('lab-1', $model->labGuid);
    }

    public function testNoAcceptanceMeansNoAcceptanceTime(): void
    {
        $model = CreateRouteFromPrimaryViewModel::loadByPost(['form_eulaAcceptanceDateTimeUtc' => '2026-01-01T00:00:00Z']);

        self::assertFalse($model->eulaAcceptance);
        self::assertSame('', $model->eulaAcceptanceDateTimeUtc);
    }
}
