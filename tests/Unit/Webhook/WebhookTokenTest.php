<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn\Tests\Unit\Webhook;

use OpenEMR\Modules\Dorn\Tests\Support\InMemoryJtiStore;
use OpenEMR\Modules\Dorn\Tests\Support\PushTokens;
use OpenEMR\Modules\Dorn\Webhook\WebhookToken;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class WebhookTokenTest extends TestCase
{
    private const NOW = PushTokens::NOW;

    private static function check(string $token, ?InMemoryJtiStore $jtis = null, int $now = self::NOW): ?string
    {
        return WebhookToken::problem('Bearer ' . $token, PushTokens::SECRET, PushTokens::URL, $now, $jtis ?? new InMemoryJtiStore());
    }

    public function testAGoodTokenPasses(): void
    {
        self::assertNull(self::check(PushTokens::mint()));
    }

    public function testTheSameTokenTwiceIsAReplay(): void
    {
        $jtis = new InMemoryJtiStore();
        $token = PushTokens::mint();

        self::assertNull(self::check($token, $jtis));
        self::assertSame('jti replayed', self::check($token, $jtis));
    }

    public function testAnotherSecretFails(): void
    {
        self::assertSame('bad signature', self::check(PushTokens::mint(secret: PushTokens::OTHER_SECRET)));
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function refusedHeaders(): iterable
    {
        yield 'alg none' => [['alg' => 'none'], 'alg is not HS256'];
        yield 'HS512' => [['alg' => 'HS512'], 'alg is not HS256'];
        yield 'lower case' => [['alg' => 'hs256'], 'alg is not HS256'];
        yield 'no alg' => [['alg' => null], 'alg is not HS256'];
        yield 'crit' => [['crit' => ['exp']], 'crit header not supported'];
    }

    /** @param array<string, mixed> $header */
    #[DataProvider('refusedHeaders')]
    public function testRefusedHeaders(array $header, string $reason): void
    {
        self::assertSame($reason, self::check(PushTokens::mint(header: $header)));
    }

    public function testATamperedPayloadFails(): void
    {
        [$header, , $signature] = explode('.', PushTokens::mint());
        $claims = WebhookToken::base64Url((string) json_encode(
            ['iss' => 'labs-api', 'aud' => PushTokens::URL, 'iat' => self::NOW, 'exp' => self::NOW + 120, 'jti' => 'forged'],
            JSON_UNESCAPED_SLASHES
        ));

        self::assertSame('bad signature', self::check("$header.$claims.$signature"));
    }

    public function testAnotherIssuerFails(): void
    {
        self::assertSame('wrong issuer', self::check(PushTokens::mint(['iss' => 'dorn'])));
    }

    /** @return iterable<string, array{mixed}> */
    public static function wrongAudiences(): iterable
    {
        yield 'another site' => [str_replace('emr.example.com', 'other.example.com', PushTokens::URL)];
        yield 'another query' => [PushTokens::URL . '&x=1'];
        yield 'two audiences' => [[PushTokens::URL, 'https://other.example.com/notify.php']];
        yield 'missing' => [null];
    }

    #[DataProvider('wrongAudiences')]
    public function testWrongAudiences(mixed $aud): void
    {
        self::assertSame('wrong audience', self::check(PushTokens::mint(['aud' => $aud])));
    }

    public function testASingleAudienceInAListPasses(): void
    {
        self::assertNull(self::check(PushTokens::mint(['aud' => [PushTokens::URL]])));
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function refusedTimes(): iterable
    {
        yield 'expired' => [['iat' => self::NOW - 200, 'exp' => self::NOW - 80], 'expired'];
        // The Labs API's shape (exp = iat + 120) from a clock more than 60 s ahead.
        yield 'issued over 60 s ahead' => [['iat' => self::NOW + 61, 'exp' => self::NOW + 181], 'issued in the future'];
        // The lifetime is strict: exp - iat is never more than 120 s, whatever the clock skew.
        yield 'lifetime 121 s' => [['iat' => self::NOW, 'exp' => self::NOW + 121], 'lifetime over 120 seconds'];
        yield 'issued in the future' => [['iat' => self::NOW + 61, 'exp' => self::NOW + 120], 'issued in the future'];
        yield 'lifetime over 120 s' => [['iat' => self::NOW - 100, 'exp' => self::NOW + 100], 'lifetime over 120 seconds'];
        yield 'exp equal to iat' => [['iat' => self::NOW, 'exp' => self::NOW], 'lifetime over 120 seconds'];
        yield 'no exp' => [['exp' => null], 'exp or iat missing'];
        yield 'no iat' => [['iat' => null], 'exp or iat missing'];
        yield 'exp as text' => [['exp' => (string) (self::NOW + 120)], 'exp or iat missing'];
        yield 'nbf ahead' => [['nbf' => self::NOW + 61], 'not valid yet'];
    }

    /** @param array<string, mixed> $claims */
    #[DataProvider('refusedTimes')]
    public function testRefusedTimes(array $claims, string $reason): void
    {
        self::assertSame($reason, self::check(PushTokens::mint($claims)));
    }

    public function testTimesWithinTheClockSkewPass(): void
    {
        self::assertNull(self::check(PushTokens::mint(['iat' => self::NOW - 150, 'exp' => self::NOW - 30])));
        // A Labs API clock a little ahead: iat is truncated to seconds, so even sub-second drift looks like this.
        self::assertNull(self::check(PushTokens::mint(['iat' => self::NOW + 3, 'exp' => self::NOW + 123])));
        self::assertNull(self::check(PushTokens::mint(['iat' => self::NOW + 60, 'exp' => self::NOW + 180])));
    }

    /** @return iterable<string, array{mixed}> */
    public static function badJtis(): iterable
    {
        yield 'missing' => [null];
        yield 'empty' => [''];
        yield 'too long' => [str_repeat('a', 65)];
        yield 'a number' => [12345];
    }

    #[DataProvider('badJtis')]
    public function testABadJtiFails(mixed $jti): void
    {
        self::assertSame('jti missing', self::check(PushTokens::mint(['jti' => $jti])));
    }

    public function testARefusedTokenDoesNotUseUpItsJti(): void
    {
        $jtis = new InMemoryJtiStore();

        self::assertSame('bad signature', self::check(PushTokens::mint(['jti' => 'shared'], secret: PushTokens::OTHER_SECRET), $jtis));
        self::assertNull(self::check(PushTokens::mint(['jti' => 'shared']), $jtis));
    }

    /** @return iterable<string, array{string}> */
    public static function notBearerTokens(): iterable
    {
        yield 'empty' => [''];
        yield 'basic auth' => ['Basic dXNlcjpwYXNz'];
        yield 'one part' => ['Bearer abc'];
        yield 'two parts' => ['Bearer a.b'];
    }

    #[DataProvider('notBearerTokens')]
    public function testNotABearerToken(string $authorization): void
    {
        self::assertSame(
            'no bearer token',
            WebhookToken::problem($authorization, PushTokens::SECRET, PushTokens::URL, self::NOW, new InMemoryJtiStore())
        );
    }

    public function testNoSecretOrNoRegisteredUrlRefusesEverything(): void
    {
        $token = 'Bearer ' . PushTokens::mint();

        self::assertSame('no webhook is registered here', WebhookToken::problem($token, '', PushTokens::URL, self::NOW, new InMemoryJtiStore()));
        self::assertSame('no webhook is registered here', WebhookToken::problem($token, PushTokens::SECRET, '', self::NOW, new InMemoryJtiStore()));
    }

    public function testAJtiIsForgottenAfterTenMinutes(): void
    {
        $jtis = new InMemoryJtiStore();
        $later = self::NOW + 601;

        self::assertNull(self::check(PushTokens::mint(['jti' => 'again']), $jtis));
        self::assertNull(self::check(PushTokens::mint(['jti' => 'again', 'iat' => $later, 'exp' => $later + 120]), $jtis, $later));
    }
}
