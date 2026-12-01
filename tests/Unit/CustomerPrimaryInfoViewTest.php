<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn\Tests\Unit;

use OpenEMR\Modules\Dorn\models\CustomerPrimaryInfoView;
use PHPUnit\Framework\TestCase;

final class CustomerPrimaryInfoViewTest extends TestCase
{
    public function testASearchItemCarriesItsRouteCountAndLastChange(): void
    {
        $primary = CustomerPrimaryInfoView::fromApi((object) [
            'npi' => '1234567893', 'primaryId' => '08be1147-0000-0000-0000-000000000001', 'primaryName' => 'Clinic',
            'primaryState' => 'OK', 'routeCount' => 4, 'lastModifiedUtc' => '2026-12-01T15:04:05Z',
        ]);

        self::assertSame('1234567893', $primary->npi);
        self::assertSame('08be1147-0000-0000-0000-000000000001', $primary->primaryId);
        self::assertSame(4, $primary->routeCount);
        self::assertSame('2026-12-01T15:04:05Z', $primary->lastModifiedUtc);
        self::assertSame('', $primary->primaryAddress2);
    }

    public function testAnOlderLabsApiLeavesTheNewFieldsUnknown(): void
    {
        $primary = CustomerPrimaryInfoView::fromApi((object) ['npi' => '1234567893', 'primaryId' => '']);

        self::assertNull($primary->primaryId);
        self::assertNull($primary->routeCount);
        self::assertNull($primary->lastModifiedUtc);
    }

    public function testTheSaveBodyLeavesOutTheLabsApisOwnFields(): void
    {
        $primary = CustomerPrimaryInfoView::loadByPost(['form_npi' => '1234567893', 'form_name' => 'Clinic']);
        $primary->routeCount = 3;
        $primary->lastModifiedUtc = '2026-12-01T15:04:05Z';

        $body = json_decode((string) json_encode($primary), true);

        self::assertSame('1234567893', $body['npi']);
        self::assertNull($body['primaryId']);
        self::assertArrayNotHasKey('routeCount', $body);
        self::assertArrayNotHasKey('lastModifiedUtc', $body);
        self::assertSame(
            ['accountNumber', 'npi', 'primaryId', 'primaryName', 'primaryPhone', 'primaryEmail', 'primaryAddress1',
                'primaryAddress2', 'primaryCity', 'primaryState', 'primaryZipCode'],
            array_keys($body)
        );
    }
}
