<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn\Tests\Unit;

use OpenEMR\Modules\Dorn\ConnectorApi;
use PHPUnit\Framework\TestCase;

final class ConnectorApiQueryTest extends TestCase
{
    public function testPendingResultsSendsTheDateNamesTheApiBinds(): void
    {
        $query = ConnectorApi::pendingResultsQuery('ACCT1', '2026-11-01', '2026-11-25');

        self::assertSame([
            'labAccountNumber' => 'ACCT1',
            'startDateTimeUtc' => '2026-11-01',
            'endDateTimeUtc' => '2026-11-25',
        ], $query);
    }

    public function testPendingResultsLeavesOutBlankFilters(): void
    {
        self::assertSame([], ConnectorApi::pendingResultsQuery('', null, ''));
    }

    public function testOrderStatusLeavesOutABlankPrimarySoTheApiSearchesAllOfThem(): void
    {
        self::assertSame(
            ['originalOrderNumber' => '1234', 'startDateTime' => '2026-11-01'],
            ConnectorApi::orderStatusQuery('1234', '', '2026-11-01', '')
        );
        self::assertSame(
            ['primaryId' => 'p-1', 'endDateTime' => '2026-11-25'],
            ConnectorApi::orderStatusQuery(null, 'p-1', null, '2026-11-25')
        );
    }

    public function testPathSegmentsAreEncoded(): void
    {
        self::assertSame('3f2b8c1e-0000-4000-8000-000000000001', ConnectorApi::pathSegment('3f2b8c1e-0000-4000-8000-000000000001'));
        self::assertSame('a%2Fb%3Fc%23d%20e', ConnectorApi::pathSegment('a/b?c#d e'));
    }
}
