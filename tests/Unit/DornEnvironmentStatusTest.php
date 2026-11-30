<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn\Tests\Unit;

use OpenEMR\Modules\Dorn\DornEnvironmentStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DornEnvironmentStatusTest extends TestCase
{
    private const NOW = 1_800_000_000;

    public function testATestAccount(): void
    {
        $status = DornEnvironmentStatus::fromResponse(
            200,
            '{"environment":"test","configurationName":"DORN test","isSuccess":true,"responseMessage":null}',
            self::NOW
        );

        self::assertTrue($status->isKnown());
        self::assertTrue($status->isTest());
        self::assertSame('test', $status->environment);
        self::assertSame('Test (UAT) - DORN test', $status->label());
        self::assertSame('', $status->unknownReason());
    }

    public function testAProductionAccountWithoutAName(): void
    {
        $status = DornEnvironmentStatus::fromResponse(200, '{"environment":"Production"}', self::NOW);

        self::assertTrue($status->isKnown());
        self::assertFalse($status->isTest());
        self::assertSame('Production', $status->label());
    }

    /** @return iterable<string, array{int, string, string}> */
    public static function failures(): iterable
    {
        yield 'API older than the endpoint' => [404, '', DornEnvironmentStatus::STATE_NOT_SUPPORTED];
        yield 'service user not linked' => [403, '', DornEnvironmentStatus::STATE_NOT_LINKED];
        yield 'token refused' => [401, '', DornEnvironmentStatus::STATE_REFUSED];
        yield 'no answer' => [0, '', DornEnvironmentStatus::STATE_UNREACHABLE];
        yield 'server error' => [500, '{"isSuccess":false}', DornEnvironmentStatus::STATE_ERROR];
        yield '200 that is not JSON' => [200, 'oops', DornEnvironmentStatus::STATE_ERROR];
        yield '200 with an unknown environment' => [200, '{"environment":"staging"}', DornEnvironmentStatus::STATE_ERROR];
        yield '200 that reports a failure' => [200, '{"environment":"test","isSuccess":false}', DornEnvironmentStatus::STATE_ERROR];
    }

    #[DataProvider('failures')]
    public function testFailuresLeaveTheEnvironmentUnknown(int $httpStatus, string $body, string $state): void
    {
        $status = DornEnvironmentStatus::fromResponse($httpStatus, $body, self::NOW);

        self::assertSame($state, $status->state);
        self::assertFalse($status->isKnown());
        self::assertFalse($status->isTest());
        self::assertNull($status->environment);
        self::assertSame('Unknown', $status->label());
        self::assertNotSame('', $status->unknownReason());
    }

    public function testNoKeyIsUnknown(): void
    {
        $status = DornEnvironmentStatus::noKey();

        self::assertFalse($status->isKnown());
        self::assertFalse($status->isFresh(self::NOW));
    }

    public function testAKnownEnvironmentIsCachedLongerThanAFailure(): void
    {
        $known = DornEnvironmentStatus::fromResponse(200, '{"environment":"test"}', self::NOW);
        $failed = DornEnvironmentStatus::fromResponse(404, '', self::NOW);

        self::assertTrue($known->isFresh(self::NOW + DornEnvironmentStatus::KNOWN_TTL_SECONDS - 1));
        self::assertFalse($known->isFresh(self::NOW + DornEnvironmentStatus::KNOWN_TTL_SECONDS));
        self::assertTrue($failed->isFresh(self::NOW + DornEnvironmentStatus::FAILURE_TTL_SECONDS - 1));
        self::assertFalse($failed->isFresh(self::NOW + DornEnvironmentStatus::FAILURE_TTL_SECONDS));
        // A clock that went backwards doesn't keep an entry forever.
        self::assertFalse($known->isFresh(self::NOW - 1));
    }

    public function testRoundTripsThroughTheCache(): void
    {
        $status = DornEnvironmentStatus::fromResponse(200, '{"environment":"production","configurationName":"DORN production"}', self::NOW);

        $restored = DornEnvironmentStatus::fromArray(json_decode((string) json_encode($status->toArray()), true));

        self::assertEquals($status, $restored);
    }

    /** @return iterable<string, array{mixed}> */
    public static function badCacheValues(): iterable
    {
        yield 'not an array' => ['x'];
        yield 'null (bad JSON)' => [null];
        yield 'no state' => [['environment' => 'test']];
        yield 'known without an environment' => [['state' => 'known', 'environment' => 'staging']];
    }

    #[DataProvider('badCacheValues')]
    public function testABadCacheValueIsIgnored(mixed $data): void
    {
        self::assertNull(DornEnvironmentStatus::fromArray($data));
    }
}
