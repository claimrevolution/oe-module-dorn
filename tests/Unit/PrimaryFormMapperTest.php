<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn\Tests\Unit;

use OpenEMR\Modules\Dorn\models\CustomerPrimaryInfoView;
use OpenEMR\Modules\Dorn\PrimaryFormMapper;
use PHPUnit\Framework\TestCase;

final class PrimaryFormMapperTest extends TestCase
{
    /** @return array<string, mixed> */
    private static function facility(): array
    {
        return [
            'id' => '3', 'name' => ' Tulsa Family Clinic ', 'phone' => '918-555-1234', 'email' => 'desk@tulsaclinic.com',
            'street' => '100 Main St', 'city' => 'Tulsa', 'state' => 'ok', 'postal_code' => '741031234',
            'facility_npi' => '1234567893', 'billing_location' => '1', 'inactive' => '0',
        ];
    }

    public function testAFacilityFillsEveryField(): void
    {
        $primary = PrimaryFormMapper::fromFacility(self::facility());

        self::assertNull($primary->primaryId);
        self::assertSame('1234567893', $primary->npi);
        self::assertSame('Tulsa Family Clinic', $primary->primaryName);
        self::assertSame('918-555-1234', $primary->primaryPhone);
        self::assertSame('desk@tulsaclinic.com', $primary->primaryEmail);
        self::assertSame('100 Main St', $primary->primaryAddress1);
        self::assertSame('', $primary->primaryAddress2);
        self::assertSame('Tulsa', $primary->primaryCity);
        self::assertSame('OK', $primary->primaryState);
        self::assertSame('74103-1234', $primary->primaryZipCode);
    }

    public function testMissingFacilityColumnsBecomeBlank(): void
    {
        $primary = PrimaryFormMapper::fromFacility(['name' => 'Clinic', 'phone' => null]);

        self::assertSame('Clinic', $primary->primaryName);
        self::assertSame('', $primary->npi);
        self::assertSame('', $primary->primaryPhone);
        self::assertSame('', $primary->primaryZipCode);
    }

    public function testAProviderWithoutAnAddressUsesTheirFacilitysAddressPhoneAndEmail(): void
    {
        $user = ['id' => '7', 'fname' => 'Ann', 'mname' => '', 'lname' => 'Lee', 'suffix' => '', 'npi' => '1245319599',
            'email' => '', 'phone' => '', 'phonew1' => '', 'street' => '', 'streetb' => '', 'city' => '', 'state' => '', 'zip' => ''];

        $primary = PrimaryFormMapper::fromProvider($user, self::facility());

        self::assertSame('1245319599', $primary->npi);
        self::assertSame('Ann Lee', $primary->primaryName);
        self::assertSame('100 Main St', $primary->primaryAddress1);
        self::assertSame('Tulsa', $primary->primaryCity);
        self::assertSame('OK', $primary->primaryState);
        self::assertSame('74103-1234', $primary->primaryZipCode);
        self::assertSame('918-555-1234', $primary->primaryPhone);
        self::assertSame('desk@tulsaclinic.com', $primary->primaryEmail);
    }

    public function testAProvidersOwnDetailsWinWhenSet(): void
    {
        $user = ['fname' => 'Ann', 'mname' => 'B', 'lname' => 'Lee', 'suffix' => 'MD', 'npi' => '1245319599',
            'email' => 'ann@lee.com', 'phone' => '918-555-0000', 'phonew1' => '918-555-9999',
            'street' => '5 Elm St', 'streetb' => 'Suite 2', 'city' => 'Broken Arrow', 'state' => 'ok', 'zip' => '74012'];

        $primary = PrimaryFormMapper::fromProvider($user, self::facility());

        self::assertSame('Ann B Lee MD', $primary->primaryName);
        self::assertSame('ann@lee.com', $primary->primaryEmail);
        self::assertSame('918-555-9999', $primary->primaryPhone);
        self::assertSame('5 Elm St', $primary->primaryAddress1);
        self::assertSame('Suite 2', $primary->primaryAddress2);
        self::assertSame('Broken Arrow', $primary->primaryCity);
        self::assertSame('OK', $primary->primaryState);
        self::assertSame('74012', $primary->primaryZipCode);
    }

    public function testAProviderWithNoFacilityStillGetsTheirNpiAndName(): void
    {
        $primary = PrimaryFormMapper::fromProvider(['fname' => 'Ann', 'lname' => 'Lee', 'npi' => '1245319599', 'phone' => '9185550000'], null);

        self::assertSame('1245319599', $primary->npi);
        self::assertSame('Ann Lee', $primary->primaryName);
        self::assertSame('9185550000', $primary->primaryPhone);
        self::assertSame('', $primary->primaryAddress1);
    }

    public function testInactiveFacilitiesAreLeftOut(): void
    {
        self::assertTrue(PrimaryFormMapper::isActiveFacility(['inactive' => '0']));
        self::assertTrue(PrimaryFormMapper::isActiveFacility([]));
        self::assertFalse(PrimaryFormMapper::isActiveFacility(['inactive' => '1']));
    }

    public function testFindsTheExistingPrimaryByNpiAndById(): void
    {
        $a = new CustomerPrimaryInfoView();
        $a->npi = '1234567893';
        $a->primaryId = '08BE1147-0000-0000-0000-000000000001';
        $b = new CustomerPrimaryInfoView();
        $b->npi = '1245319599';
        $b->primaryId = '08be1147-0000-0000-0000-000000000002';

        self::assertSame($b, PrimaryFormMapper::findByNpi([$a, $b], ' 1245319599 '));
        self::assertNull(PrimaryFormMapper::findByNpi([$a, $b], '1993999998'));
        self::assertNull(PrimaryFormMapper::findByNpi([$a, $b], ''));
        self::assertSame($a, PrimaryFormMapper::findById([$a, $b], '08be1147-0000-0000-0000-000000000001'));
        self::assertNull(PrimaryFormMapper::findById([$a, $b], ''));
    }

    public function testNineDigitZipsGetTheirDash(): void
    {
        self::assertSame('74103-1234', PrimaryFormMapper::zip('741031234'));
        self::assertSame('74103-1234', PrimaryFormMapper::zip(' 74103-1234 '));
        self::assertSame('74103', PrimaryFormMapper::zip('74103'));
        self::assertSame('7410', PrimaryFormMapper::zip('7410'));
    }
}
