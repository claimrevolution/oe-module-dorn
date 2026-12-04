<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn\Tests\Unit;

use OpenEMR\Modules\Dorn\DisplayHelper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DisplayHelperTest extends TestCase
{
    /** @return iterable<string, array{mixed, string}> */
    public static function booleans(): iterable
    {
        yield 'true' => [true, 'Yes'];
        yield 'false' => [false, 'No'];
        yield 'null' => [null, 'No'];
        yield 'one' => [1, 'Yes'];
        yield 'string true' => ['true', 'Yes'];
        yield 'string false' => ['false', 'No'];
        yield 'empty string' => ['', 'No'];
    }

    #[DataProvider('booleans')]
    public function testYesNo(mixed $value, string $expected): void
    {
        self::assertSame($expected, DisplayHelper::yesNo($value));
    }

    public function testErrorRowsAreSeparatedFromData(): void
    {
        $ok = (object) ['isSuccess' => true, 'labName' => 'Quest'];
        $noFlag = (object) ['labName' => 'Labcorp'];
        $failed = (object) ['isSuccess' => false, 'responseMessage' => 'DORN timed out'];

        $split = DisplayHelper::splitErrorRows([$ok, $failed, $noFlag]);

        self::assertSame([$ok, $noFlag], $split['rows']);
        self::assertSame(['DORN timed out'], $split['errors']);
    }

    public function testASingleFailedResponseIsAnError(): void
    {
        $split = DisplayHelper::splitErrorRows((object) ['isSuccess' => false, 'responseMessage' => 'Error Posting Data!']);

        self::assertSame([], $split['rows']);
        self::assertSame(['Error Posting Data!'], $split['errors']);
    }

    public function testNothingUsableGivesNoRows(): void
    {
        self::assertSame(['rows' => [], 'errors' => []], DisplayHelper::splitErrorRows(''));
        self::assertSame(['rows' => [], 'errors' => []], DisplayHelper::splitErrorRows(null));
    }

    /** @return iterable<string, array{string, string, string, string}> */
    public static function addresses(): iterable
    {
        yield 'all parts' => ['Tulsa', 'OK', '74103', 'Tulsa, OK 74103'];
        yield 'padded' => [' Tulsa ', ' OK', '74103 ', 'Tulsa, OK 74103'];
        yield 'no zip' => ['Tulsa', 'OK', '', 'Tulsa, OK'];
        yield 'no city' => ['', 'OK', '74103', 'OK 74103'];
        yield 'city only' => ['Tulsa', '', '', 'Tulsa'];
        yield 'nothing' => ['', '', '', ''];
    }

    #[DataProvider('addresses')]
    public function testCityStateZip(string $city, string $state, string $zip, string $expected): void
    {
        self::assertSame($expected, DisplayHelper::formatCityStateZip($city, $state, $zip));
    }

    public function testLabTypeFilterMatchesPartOfTheTypeIgnoringCase(): void
    {
        $quest = (object) ['name' => 'Quest', 'labTypeName' => 'Reference Lab'];
        $local = (object) ['name' => 'Local', 'labTypeName' => 'Hospital'];
        $untyped = (object) ['name' => 'Other'];

        self::assertSame([$quest], DisplayHelper::filterByLabType([$quest, $local, $untyped], ' reference '));
        self::assertSame([$quest, $local, $untyped], DisplayHelper::filterByLabType([$quest, $local, $untyped], ''));
        self::assertSame([], DisplayHelper::filterByLabType('', 'Hospital'));
    }
}
