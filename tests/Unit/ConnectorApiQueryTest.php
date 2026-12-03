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

    public function testPrimaryPathsEncodeTheId(): void
    {
        self::assertSame('/api/Customer/v1/PrimaryRoutes/a%2Fb%3Fc', ConnectorApi::primaryRoutesPath('a/b?c'));
        self::assertSame(
            '/api/Customer/v1/PrimaryRoutes/08be1147-0000-0000-0000-000000000001/Update',
            ConnectorApi::primaryRoutesUpdatePath('08be1147-0000-0000-0000-000000000001')
        );
        self::assertSame('/api/Customer/v1/PrimaryInfo/a%23b', ConnectorApi::primaryInfoPath('a#b'));
    }

    public function testThePrimaryRouteUpdateWaitsLongerThanOtherCalls(): void
    {
        // The Labs API updates the routes one at a time, a DORN GET and PUT each, and DORN may take 60 s per call.
        self::assertGreaterThanOrEqual(300, ConnectorApi::PRIMARY_ROUTES_UPDATE_TIMEOUT_SECONDS);
        self::assertSame(90, ConnectorApi::TOTAL_TIMEOUT_SECONDS);
    }

    public function testAFailedCallSaysWhetherItTimedOut(): void
    {
        $timedOut = ConnectorApi::failureResponse('Error Posting Data!', CURLE_OPERATION_TIMEDOUT);
        $refused = ConnectorApi::failureResponse('Error Posting Data!', CURLE_COULDNT_CONNECT);
        $httpError = ConnectorApi::failureResponse('Error Posting Data!', 0);

        self::assertFalse($timedOut->isSuccess);
        self::assertSame('Error Posting Data!', $timedOut->responseMessage);
        self::assertTrue($timedOut->timedOut);
        self::assertFalse($refused->timedOut);
        self::assertFalse($httpError->timedOut);
    }

    public function testCompendiumInstallDateIsUtc(): void
    {
        self::assertSame('2027-01-15T08:00:00Z', ConnectorApi::compendiumInstallDate(1_800_000_000));
    }

    public function testWebhookPaths(): void
    {
        self::assertSame('/api/Customer/v1/Webhook', ConnectorApi::WEBHOOK_PATH);
        self::assertSame('/api/Customer/v1/Webhook/Test', ConnectorApi::WEBHOOK_TEST_PATH);
        self::assertSame('/api/Customer/v1/ReadyItems', ConnectorApi::READY_ITEMS_PATH);
    }
}
