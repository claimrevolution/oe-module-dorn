<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn\Tests\Unit;

use OpenEMR\Modules\Dorn\ConnectorApi;
use OpenEMR\Modules\Dorn\models\PrimaryRoutesResponse;
use OpenEMR\Modules\Dorn\models\PrimaryRoutesUpdateResponse;
use OpenEMR\Modules\Dorn\models\PrimaryRouteView;
use OpenEMR\Modules\Dorn\PrimaryRouteSummary;
use PHPUnit\Framework\TestCase;

final class PrimaryRouteSummaryTest extends TestCase
{
    private static function route(?array $differences, string $routeGuid = 'rg-1'): PrimaryRouteView
    {
        return PrimaryRouteView::fromApi((object) [
            'routeGuid' => $routeGuid,
            'labName' => 'Quest',
            'labAccountNumber' => 'A1',
            'routeStatus' => 'Active',
            'dorn' => $differences === null ? null : (object) [
                'name' => 'Old Clinic', 'phone' => '9185550000', 'email' => 'old@clinic.com',
                'address' => (object) ['address1' => '1 Old Rd', 'address2' => '', 'city' => 'Tulsa', 'state' => 'OK', 'zipCode' => '74103'],
            ],
            'dornError' => $differences === null ? 'DORN timed out' : null,
            'differences' => $differences ?? [],
        ]);
    }

    public function testAMatchingRoute(): void
    {
        self::assertSame(['kind' => 'matches', 'fields' => []], PrimaryRouteSummary::describe(self::route([])));
    }

    public function testADifferingRouteListsItsFieldsInTheUsualOrder(): void
    {
        $described = PrimaryRouteSummary::describe(self::route(['address', 'Phone', 'phone']));

        self::assertSame(['kind' => 'differs', 'fields' => ['phone', 'address']], $described);
    }

    public function testAnUnknownFieldIsKeptAsNamed(): void
    {
        self::assertSame(['phone', 'fax'], PrimaryRouteSummary::describe(self::route(['fax', 'phone']))['fields']);
    }

    public function testARouteDornCouldNotReadIsUnchecked(): void
    {
        $route = self::route(null);

        self::assertSame(['kind' => 'unchecked', 'fields' => []], PrimaryRouteSummary::describe($route));
        self::assertSame('DORN timed out', $route->dornError);
    }

    public function testTheUpdateBoxIsTickedOnlyWhenARouteDiffers(): void
    {
        self::assertTrue(PrimaryRouteSummary::tickUpdateByDefault([self::route([]), self::route(['email'])]));
        self::assertFalse(PrimaryRouteSummary::tickUpdateByDefault([self::route([]), self::route(null)]));
        self::assertFalse(PrimaryRouteSummary::tickUpdateByDefault([]));
    }

    public function testCounts(): void
    {
        $routes = [self::route([]), self::route(['name']), self::route(['phone']), self::route(null, '')];

        self::assertSame(2, PrimaryRouteSummary::differingCount($routes));
        self::assertSame(3, PrimaryRouteSummary::updatableCount($routes));
    }

    public function testDornsValuesForTheDifferingFields(): void
    {
        self::assertSame(
            ['phone' => '9185550000', 'address' => '1 Old Rd, Tulsa, OK 74103'],
            PrimaryRouteSummary::dornValues(self::route(['phone', 'address']))
        );
        self::assertSame([], PrimaryRouteSummary::dornValues(self::route([])));
        self::assertSame([], PrimaryRouteSummary::dornValues(self::route(null)));
    }

    public function testTheRoutesResponseReadsTheEnvelope(): void
    {
        $response = PrimaryRoutesResponse::fromApi((object) [
            'isSuccess' => true, 'responseMessage' => '', 'dornChecked' => false,
            'routes' => [(object) ['routeGuid' => null, 'labName' => 'Quest', 'differences' => null], 'junk'],
        ]);

        self::assertTrue($response->isSuccess);
        self::assertFalse($response->dornChecked);
        self::assertCount(1, $response->routes);
        self::assertNull($response->routes[0]->routeGuid);
        self::assertSame([], $response->routes[0]->differences);
    }

    public function testAnUnreachableRoutesCallIsFlagged(): void
    {
        $response = PrimaryRoutesResponse::fromApi('');

        self::assertTrue($response->unreachable);
        self::assertFalse($response->isSuccess);
        self::assertSame([], $response->routes);
    }

    public function testTheUpdateOutcomeCountsEachStatusAndTreatsUnknownAsRefused(): void
    {
        $response = PrimaryRoutesUpdateResponse::fromApi((object) [
            'isSuccess' => true,
            'results' => [
                (object) ['routeGuid' => 'a', 'status' => 'updated'],
                (object) ['routeGuid' => 'b', 'status' => 'Updated'],
                (object) ['routeGuid' => null, 'status' => 'skipped'],
                (object) ['routeGuid' => 'c', 'status' => 'refused', 'dornStatusCode' => 400, 'message' => 'Invalid phone'],
                (object) ['routeGuid' => 'd', 'status' => 'pending'],
            ],
        ]);

        $outcome = PrimaryRouteSummary::outcome($response->results);

        self::assertSame(['updated' => 2, 'skipped' => 1, 'refused' => 2], $outcome);
        self::assertSame('warning', PrimaryRouteSummary::outcomeLevel($outcome));
        self::assertSame(400, $response->results[3]->dornStatusCode);
        self::assertSame('Invalid phone', $response->results[3]->message);
        self::assertSame('success', PrimaryRouteSummary::outcomeLevel(['updated' => 1, 'skipped' => 1, 'refused' => 0]));
    }

    public function testAFailedUpdateCallHasNoResults(): void
    {
        $response = PrimaryRoutesUpdateResponse::fromApi((object) ['isSuccess' => false, 'responseMessage' => 'Error Posting Data!']);

        self::assertFalse($response->isSuccess);
        self::assertSame('Error Posting Data!', $response->responseMessage);
        self::assertSame([], $response->results);
        self::assertFalse($response->timedOut);
    }

    public function testATimedOutUpdateCallIsMarked(): void
    {
        $response = PrimaryRoutesUpdateResponse::fromApi(ConnectorApi::failureResponse('Error Posting Data!', CURLE_OPERATION_TIMEDOUT));

        self::assertFalse($response->isSuccess);
        self::assertTrue($response->timedOut);
    }
}
