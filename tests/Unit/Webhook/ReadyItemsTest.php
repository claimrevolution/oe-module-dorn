<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn\Tests\Unit\Webhook;

use OpenEMR\Modules\Dorn\Webhook\ReadyItems;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReadyItemsTest extends TestCase
{
    private const LABCORP = '0b7f2a0e-6c55-4c1e-9a43-3d3f0b9f2a11';
    private const QUEST = '3b3b3b3b-0000-4000-8000-000000000003';

    /** The Labs API's answer, as ReadyItemsViewModel serialises it (camelCase, guids in lower case). */
    private const ANSWER = <<<'JSON'
        {"isSuccess":true,"responseMessage":"","asOfUtc":"2026-12-01T10:00:00Z",
         "results":[
           {"resultGuid":"6F9619FF-8B86-D011-B42D-00C04FC964FF","labGuid":"0b7f2a0e-6c55-4c1e-9a43-3d3f0b9f2a11","labName":"LabCorp",
            "orderNumber":"1042","hasAbnormalFlags":true,"firstSeenUtc":"2026-12-01T09:00:00Z"},
           {"resultGuid":"1c2d3e4f-0000-4000-8000-000000000001","labGuid":"0b7f2a0e-6c55-4c1e-9a43-3d3f0b9f2a11","labName":"LabCorp",
            "orderNumber":null,"hasAbnormalFlags":false,"firstSeenUtc":"2026-12-01T09:30:00Z"},
           {"resultGuid":null,"labName":"no guid"}],
         "orders":[
           {"orderGuid":"2a2a2a2a-0000-4000-8000-000000000002","originalOrderNumber":"1042","orderNumber":"1042",
            "labGuid":"0b7f2a0e-6c55-4c1e-9a43-3d3f0b9f2a11","status":"OrderRetrieved","statusUpdatedUtc":"2026-12-01T08:00:00Z"}],
         "compendiums":[
           {"labGuid":"3b3b3b3b-0000-4000-8000-000000000003","labName":"Quest","compendiumAvailableUtc":"2026-11-30T12:00:00Z","lastInstalledUtc":null}]}
        JSON;

    public function testAFullAnswer(): void
    {
        $ready = ReadyItems::fromResponse(200, self::ANSWER);

        self::assertTrue($ready->available);
        self::assertSame(['6f9619ff-8b86-d011-b42d-00c04fc964ff', '1c2d3e4f-0000-4000-8000-000000000001'], $ready->resultGuids());
        self::assertSame('1042', $ready->results[0]['orderNumber']);
        self::assertSame('', $ready->results[1]['orderNumber']);
        self::assertSame('OrderRetrieved', $ready->orders[0]['status']);
        self::assertSame(['results' => 2, 'abnormal' => 1, 'orders' => 1, 'compendiums' => 1], $ready->counts());
    }

    public function testAResultIsReadyWhateverItsCase(): void
    {
        $ready = ReadyItems::fromResponse(200, self::ANSWER);

        self::assertTrue($ready->isResultReady('6F9619FF-8B86-D011-B42D-00C04FC964FF'));
        self::assertFalse($ready->isResultReady('9c9c9c9c-0000-4000-8000-000000000009'));
        self::assertFalse($ready->isResultReady(null));
    }

    /** @return iterable<string, array{int, string}> */
    public static function unavailableAnswers(): iterable
    {
        yield 'an older Labs API' => [404, ''];
        yield 'not linked' => [403, ''];
        yield 'no answer' => [0, ''];
        yield 'not json' => [200, '<html></html>'];
        yield 'a failure' => [200, '{"isSuccess":false,"responseMessage":"Error"}'];
    }

    #[DataProvider('unavailableAnswers')]
    public function testUnavailable(int $status, string $body): void
    {
        $ready = ReadyItems::fromResponse($status, $body);

        self::assertFalse($ready->available);
        self::assertSame(['results' => 0, 'abnormal' => 0, 'orders' => 0, 'compendiums' => 0], $ready->counts());
    }

    public function testRowsWithoutAGuidAreSkipped(): void
    {
        $ready = ReadyItems::fromResponse(200, '{"results":[{"resultGuid":"x"},"text"],"compendiums":[{"labGuid":""}]}');

        self::assertSame([], $ready->resultGuids());
        self::assertSame([], $ready->compendiums);
    }

    public function testNewCompendiumsComeFromTheLabsApiWhenItAnswered(): void
    {
        $ready = ReadyItems::fromResponse(200, self::ANSWER);

        self::assertSame(
            [['labGuid' => self::QUEST, 'labName' => 'Quest', 'availableUtc' => '2026-11-30T12:00:00Z']],
            $ready->newCompendiums([self::LABCORP => '2026-12-01 10:00:00'], [self::LABCORP => 'LabCorp'])
        );
    }

    public function testNewCompendiumsFallBackToLocalFlags(): void
    {
        $flags = [strtoupper(self::LABCORP) => '2026-12-01 10:00:00', self::QUEST => '2026-12-02 08:00:00', 'not-a-guid' => 'x'];

        self::assertSame(
            [
                ['labGuid' => self::LABCORP, 'labName' => 'LabCorp', 'availableUtc' => '2026-12-01 10:00:00'],
                ['labGuid' => self::QUEST, 'labName' => '', 'availableUtc' => '2026-12-02 08:00:00'],
            ],
            ReadyItems::unavailable()->newCompendiums($flags, [self::LABCORP => 'LabCorp'])
        );
    }
}
