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
}
