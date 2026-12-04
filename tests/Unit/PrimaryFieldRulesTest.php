<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn\Tests\Unit;

use OpenEMR\Modules\Dorn\models\CustomerPrimaryInfoView;
use OpenEMR\Modules\Dorn\PrimaryFieldRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PrimaryFieldRulesTest extends TestCase
{
    private static function valid(): CustomerPrimaryInfoView
    {
        $primary = new CustomerPrimaryInfoView();
        $primary->npi = '1234567893';
        $primary->primaryName = 'Tulsa Family Clinic';
        $primary->primaryPhone = '9185551234';
        $primary->primaryEmail = 'front-desk@tulsaclinic.com';
        $primary->primaryAddress1 = '100 Main St';
        $primary->primaryAddress2 = '';
        $primary->primaryCity = 'Tulsa';
        $primary->primaryState = 'OK';
        $primary->primaryZipCode = '74103';
        return $primary;
    }

    public function testAValidPrimaryPasses(): void
    {
        self::assertSame([], PrimaryFieldRules::validate(self::valid(), true));
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function badFields(): iterable
    {
        yield 'npi blank' => ['npi', '', 'npiRequired'];
        yield 'npi short' => ['npi', '123456789', 'npiFormat'];
        yield 'npi letters' => ['npi', '12345678AB', 'npiFormat'];
        yield 'npi check digit' => ['npi', '1234567890', 'npiCheckDigit'];
        yield 'name blank' => ['primaryName', '   ', 'nameRequired'];
        yield 'name too long' => ['primaryName', str_repeat('a', 101), 'nameLength'];
        yield 'name apostrophe' => ['primaryName', "St. Mary's Clinic", 'nameChars'];
        yield 'name comma' => ['primaryName', 'Smith, MD', 'nameChars'];
        yield 'name brackets' => ['primaryName', 'Dr <Smith>', 'nameChars'];
        yield 'name accent' => ['primaryName', 'Clínica', 'nameChars'];
        yield 'phone blank' => ['primaryPhone', '', 'phone'];
        yield 'phone nine digits' => ['primaryPhone', '918-555-123', 'phone'];
        yield 'phone eleven digits not starting with 1' => ['primaryPhone', '2 (918) 555-1234', 'phone'];
        yield 'phone twelve digits starting with 1' => ['primaryPhone', '1-1918-555-1234', 'phone'];
        yield 'phone extension' => ['primaryPhone', '918-555-1234 x12', 'phone'];
        yield 'phone slashes' => ['primaryPhone', '918/555/1234', 'phone'];
        yield 'phone with a non-leading plus' => ['primaryPhone', '1 +608 210 5276', 'phone'];
        yield 'email blank' => ['primaryEmail', '', 'email'];
        yield 'email no domain dot' => ['primaryEmail', 'desk@clinic', 'email'];
        yield 'email space' => ['primaryEmail', 'front desk@clinic.com', 'email'];
        yield 'email underscore' => ['primaryEmail', 'front_desk@clinic.com', 'email'];
        yield 'email plus' => ['primaryEmail', 'desk+labs@clinic.com', 'email'];
        yield 'email too long' => ['primaryEmail', str_repeat('a', 249) . '@ab.com', 'emailLength'];
        yield 'address 1 blank' => ['primaryAddress1', '', 'address1'];
        yield 'address 1 too long' => ['primaryAddress1', str_repeat('a', 101), 'textLength'];
        yield 'address 1 braces' => ['primaryAddress1', 'Suite {9}', 'addressChars'];
        yield 'address 2 brackets' => ['primaryAddress2', 'Unit [2]', 'addressChars'];
        yield 'address 2 angle brackets' => ['primaryAddress2', 'Unit <2>', 'addressChars'];
        yield 'address 2 too long' => ['primaryAddress2', str_repeat('a', 101), 'textLength'];
        yield 'city blank' => ['primaryCity', '', 'city'];
        yield 'city not ascii' => ['primaryCity', 'Tulsá', 'addressChars'];
        yield 'city too long' => ['primaryCity', str_repeat('a', 101), 'textLength'];
        yield 'state blank' => ['primaryState', '', 'state'];
        yield 'state one letter' => ['primaryState', 'O', 'state'];
        yield 'state spelled out' => ['primaryState', 'Oklahoma', 'state'];
        yield 'state digits' => ['primaryState', '12', 'state'];
        yield 'zip blank' => ['primaryZipCode', '', 'zip'];
        yield 'zip four digits' => ['primaryZipCode', '7410', 'zip'];
        yield 'zip plus three' => ['primaryZipCode', '74103-123', 'zip'];
        yield 'zip with a space' => ['primaryZipCode', '74103 1234', 'zip'];
        yield 'zip ten digits' => ['primaryZipCode', '7410312345', 'zip'];
    }

    #[DataProvider('badFields')]
    public function testEachRuleNamesItsField(string $property, string $value, string $messageKey): void
    {
        $primary = self::valid();
        $primary->$property = $value;

        $errors = PrimaryFieldRules::validate($primary, true);

        $field = [
            'npi' => 'form_npi', 'primaryName' => 'form_name', 'primaryPhone' => 'form_phone',
            'primaryEmail' => 'form_email', 'primaryAddress1' => 'form_address1', 'primaryAddress2' => 'form_address2',
            'primaryCity' => 'form_city', 'primaryState' => 'form_state', 'primaryZipCode' => 'form_zip',
        ][$property];
        self::assertSame([$field => $messageKey], $errors);
        self::assertArrayHasKey($messageKey, PrimaryFieldRules::MESSAGES);
    }

    /** @return iterable<string, array{string, string}> */
    public static function goodVariants(): iterable
    {
        yield 'formatted phone' => ['primaryPhone', '(918) 555-1234'];
        yield 'dotted phone' => ['primaryPhone', '918.555.1234'];
        yield 'phone with a leading 1' => ['primaryPhone', '1 (918) 555-1234'];
        yield 'phone of 11 digits starting with 1' => ['primaryPhone', '19185551234'];
        yield 'phone with +1' => ['primaryPhone', '+1 918 555 1234'];
        yield 'phone with +1 and parentheses' => ['primaryPhone', '+1 (608) 210-5276'];
        yield 'zip plus four' => ['primaryZipCode', '74103-1234'];
        yield 'zip of nine digits' => ['primaryZipCode', '741031234'];
        yield 'lower-case state' => ['primaryState', 'ok'];
        yield 'name of 100' => ['primaryName', str_repeat('a', 100)];
        yield 'name with ampersand, underscore, dash and dot' => ['primaryName', 'Smith & Jones_Lab-Co.'];
        yield 'email with dots and dashes' => ['primaryEmail', 'front.desk-1@tulsa-clinic.co.us'];
        yield 'email of 255' => ['primaryEmail', str_repeat('a', 248) . '@ab.com'];
        yield 'address 1 with punctuation' => ['primaryAddress1', "100 Main St., #4, O'Neil Bldg"];
        yield 'address 1 of 100' => ['primaryAddress1', str_repeat('a', 100)];
        yield 'address 2 blank' => ['primaryAddress2', ''];
        yield 'address 2 set' => ['primaryAddress2', 'Suite 200'];
    }

    #[DataProvider('goodVariants')]
    public function testAcceptedVariants(string $property, string $value): void
    {
        $primary = self::valid();
        $primary->$property = $value;

        self::assertSame([], PrimaryFieldRules::validate($primary, true));
    }

    public function testASavedPrimarysNpiIsNotRechecked(): void
    {
        $primary = self::valid();
        $primary->npi = '1234567890';

        self::assertSame([], PrimaryFieldRules::validate($primary, false));
        self::assertSame(['form_npi' => 'npiCheckDigit'], PrimaryFieldRules::validate($primary, true));
    }

    public function testEveryFailingFieldIsReported(): void
    {
        $errors = PrimaryFieldRules::validate(new CustomerPrimaryInfoView(), true);

        self::assertSame(
            ['form_npi', 'form_name', 'form_phone', 'form_email', 'form_address1', 'form_city', 'form_state', 'form_zip'],
            array_keys($errors)
        );
    }

    public function testFailuresAreReportedInFormOrder(): void
    {
        $primary = self::valid();
        $primary->primaryZipCode = 'x';
        $primary->primaryAddress2 = 'Unit {2}';
        $primary->primaryName = '';

        self::assertSame(
            ['form_name' => 'nameRequired', 'form_address2' => 'addressChars', 'form_zip' => 'zip'],
            PrimaryFieldRules::validate($primary, false)
        );
    }

    public function testNormalizeTrimsUpperCasesTheStateAndKeepsOnlyThePhonesDigits(): void
    {
        $primary = self::valid();
        $primary->npi = ' 1234567893 ';
        $primary->primaryName = '  Tulsa Family Clinic ';
        $primary->primaryPhone = ' (918) 555-1234 ';
        $primary->primaryState = ' ok ';
        $primary->primaryZipCode = ' 74103 ';

        PrimaryFieldRules::normalize($primary);

        self::assertSame('1234567893', $primary->npi);
        self::assertSame('Tulsa Family Clinic', $primary->primaryName);
        self::assertSame('9185551234', $primary->primaryPhone);
        self::assertSame('OK', $primary->primaryState);
        self::assertSame('74103', $primary->primaryZipCode);
    }

    public function testNormalizeDropsAPhonesLeadingOne(): void
    {
        $primary = self::valid();
        $primary->primaryPhone = '1-918-555-1234';

        PrimaryFieldRules::normalize($primary);

        self::assertSame('9185551234', $primary->primaryPhone);
    }

    public function testNormalizeDropsAPhonesLeadingPlusOne(): void
    {
        $primary = self::valid();
        $primary->primaryPhone = '+1 (608) 210-5276';

        PrimaryFieldRules::normalize($primary);

        self::assertSame('6082105276', $primary->primaryPhone);
    }

    /** @return iterable<string, array{string, string}> */
    public static function zips(): iterable
    {
        yield 'five digits' => ['74103', '74103'];
        yield 'zip plus four' => ['74103-1234', '74103-1234'];
        yield 'nine digits' => ['741031234', '74103-1234'];
        yield 'padded nine digits' => [' 741031234 ', '74103-1234'];
        yield 'bad, left as typed' => ['7410', '7410'];
    }

    #[DataProvider('zips')]
    public function testNormalizeStoresTheZipTheWayTheLabsApiDoes(string $zip, string $stored): void
    {
        $primary = self::valid();
        $primary->primaryZipCode = $zip;

        PrimaryFieldRules::normalize($primary);

        self::assertSame($stored, $primary->primaryZipCode);
    }

    public function testNormalizeLeavesABadPhoneAsTyped(): void
    {
        $primary = self::valid();
        $primary->primaryPhone = '555-1234';

        PrimaryFieldRules::normalize($primary);

        self::assertSame('555-1234', $primary->primaryPhone);
    }

    public function testNormalizeTrimsUnicodeSpacesLikeTheLabsApi(): void
    {
        $primary = self::valid();
        $primary->primaryName = "\u{00A0}Tulsa Family Clinic\u{2003}";

        PrimaryFieldRules::normalize($primary);

        self::assertSame('Tulsa Family Clinic', $primary->primaryName);
        self::assertSame([], PrimaryFieldRules::validate($primary, true));
    }
}
