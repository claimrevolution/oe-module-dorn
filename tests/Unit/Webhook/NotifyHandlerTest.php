<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn\Tests\Unit\Webhook;

use OpenEMR\Modules\Dorn\Tests\Support\InMemoryJtiStore;
use OpenEMR\Modules\Dorn\Tests\Support\PushTokens;
use OpenEMR\Modules\Dorn\Webhook\NotifyHandler;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class NotifyHandlerTest extends TestCase
{
    private const NOW = PushTokens::NOW;
    private const RESULT = '{"type":"result","guid":"6F9619FF-8B86-D011-B42D-00C04FC964FF"}';

    private static function handler(
        ?string $secret = PushTokens::SECRET,
        ?string $url = PushTokens::URL,
        ?InMemoryJtiStore $jtis = null
    ): NotifyHandler {
        return new NotifyHandler($secret, $url, $jtis ?? new InMemoryJtiStore());
    }

    public function testAGoodResultPushIsAccepted(): void
    {
        $outcome = self::handler()->handle('POST', 'Bearer ' . PushTokens::mint(), self::RESULT, self::NOW);

        self::assertSame(204, $outcome->status);
        self::assertSame('result', $outcome->push?->type);
        self::assertSame('6f9619ff-8b86-d011-b42d-00c04fc964ff', $outcome->push?->guid);
    }

    public function testAPingIsAccepted(): void
    {
        $body = '{"type":"ping","guid":"0b7f2a0e-6c55-4c1e-9a43-3d3f0b9f2a11"}';
        $outcome = self::handler()->handle('POST', 'Bearer ' . PushTokens::mint(), $body, self::NOW);

        self::assertSame(204, $outcome->status);
        self::assertSame('ping', $outcome->push?->type);
    }

    public function testOnlyPostIsAllowed(): void
    {
        self::assertSame(405, self::handler()->handle('GET', 'Bearer ' . PushTokens::mint(), self::RESULT, self::NOW)->status);
    }

    public function testNothingIsAcceptedWithoutAStoredSecret(): void
    {
        self::assertSame(401, self::handler(secret: null)->handle('POST', 'Bearer ' . PushTokens::mint(), self::RESULT, self::NOW)->status);
    }

    public function testNothingIsAcceptedWithoutARegisteredUrl(): void
    {
        self::assertSame(401, self::handler(url: null)->handle('POST', 'Bearer ' . PushTokens::mint(), self::RESULT, self::NOW)->status);
    }

    public function testABadTokenIs401EvenWithAGoodBody(): void
    {
        $outcome = self::handler()->handle('POST', 'Bearer ' . PushTokens::mint(secret: PushTokens::OTHER_SECRET), self::RESULT, self::NOW);

        self::assertSame(401, $outcome->status);
        self::assertSame('bad signature', $outcome->reason);
        self::assertNull($outcome->push);
    }

    public function testAGoodTokenWithABadBodyIs400(): void
    {
        $body = '{"type":"lab","guid":"6f9619ff-8b86-d011-b42d-00c04fc964ff"}';

        self::assertSame(400, self::handler()->handle('POST', 'Bearer ' . PushTokens::mint(), $body, self::NOW)->status);
    }

    public function testATokenForAnotherSiteIs401(): void
    {
        $otherSite = str_replace('site=default', 'site=clinic2', PushTokens::URL);
        $outcome = self::handler(url: $otherSite)->handle('POST', 'Bearer ' . PushTokens::mint(), self::RESULT, self::NOW);

        self::assertSame(401, $outcome->status);
        self::assertSame('wrong audience', $outcome->reason);
    }

    public function testAReplayedPushIs401(): void
    {
        $handler = self::handler(jtis: new InMemoryJtiStore());
        $token = 'Bearer ' . PushTokens::mint();

        self::assertSame(204, $handler->handle('POST', $token, self::RESULT, self::NOW)->status);
        self::assertSame(401, $handler->handle('POST', $token, self::RESULT, self::NOW + 5)->status);
    }

    /** @return iterable<string, array{array<string, mixed>, array<string, mixed>, string}> */
    public static function authorizationSources(): iterable
    {
        yield 'passed on by the server' => [['HTTP_AUTHORIZATION' => 'Bearer a'], [], 'Bearer a'];
        yield 'after a rewrite' => [['REDIRECT_HTTP_AUTHORIZATION' => 'Bearer b'], [], 'Bearer b'];
        yield 'only in the request headers' => [[], ['authorization' => 'Bearer c'], 'Bearer c'];
        yield 'none' => [[], ['Accept' => 'application/json'], ''];
    }

    /**
     * @param array<string, mixed> $server
     * @param array<string, mixed> $headers
     */
    #[DataProvider('authorizationSources')]
    public function testTheAuthorizationHeaderIsFoundWhereverTheServerPutIt(array $server, array $headers, string $expected): void
    {
        self::assertSame($expected, NotifyHandler::authorizationHeader($server, $headers));
    }

    public function testTheBodyIsReadOnlyAfterTheMethodAndTokenPass(): void
    {
        $reads = 0;
        $reader = function () use (&$reads): string {
            $reads++;
            return self::RESULT;
        };

        self::assertSame(405, self::handler()->handle('GET', 'Bearer ' . PushTokens::mint(), $reader, self::NOW)->status);
        $badToken = 'Bearer ' . PushTokens::mint(secret: PushTokens::OTHER_SECRET);
        self::assertSame(401, self::handler()->handle('POST', $badToken, $reader, self::NOW)->status);
        self::assertSame(0, $reads);

        $outcome = self::handler()->handle('POST', 'Bearer ' . PushTokens::mint(), $reader, self::NOW);
        self::assertSame(204, $outcome->status);
        self::assertSame(1, $reads);
    }
}
