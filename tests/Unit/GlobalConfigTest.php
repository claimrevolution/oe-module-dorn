<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn\Tests\Unit;

use OpenEMR\Modules\Dorn\GlobalConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class GlobalConfigTest extends TestCase
{
    /** @return iterable<string, array{mixed, string, string, string}> */
    public static function environments(): iterable
    {
        yield 'production' => ['P', 'P', 'https://auth.claimrev.com', '394259562464542723'];
        yield 'staging' => ['S', 'S', 'https://auth-staging.claimrev.com', '394262572515196931'];
        // The development DORN API (dornapi) accepts the staging instance's tokens.
        yield 'development' => ['D', 'D', 'https://auth-staging.claimrev.com', '394262572515196931'];
        yield 'lower case and spaces' => [' s ', 'S', 'https://auth-staging.claimrev.com', '394262572515196931'];
        yield 'unset falls back to production' => [null, 'P', 'https://auth.claimrev.com', '394259562464542723'];
        yield 'unknown falls back to production' => ['X', 'P', 'https://auth.claimrev.com', '394259562464542723'];
    }

    #[DataProvider('environments')]
    public function testEachEnvironmentSignsInToItsZitadelInstance(mixed $setting, string $environment, string $authority, string $projectId): void
    {
        $config = new GlobalConfig([GlobalConfig::CONFIG_OPTION_ENVIRONMENT => $setting]);

        self::assertSame($environment, $config->getEnvironment());
        self::assertSame($authority, $config->getZitadelAuthority());
        self::assertSame($projectId, $config->getZitadelProjectId());
    }

    public function testTheApiServerComesFromGlobals(): void
    {
        $config = new GlobalConfig([GlobalConfig::CONFIG_OPTION_API_URL => 'https://dornapi.example.test']);

        self::assertSame('https://dornapi.example.test', $config->getApiServer());
    }

    /** @return iterable<string, array{mixed, mixed, string}> */
    public static function apiServers(): iterable
    {
        yield 'production default' => ['P', null, 'https://labs-claimrev-com-36l5lnbana-uc.a.run.app'];
        yield 'development default' => ['D', '', 'https://dornapi-urogaksyea-uc.a.run.app'];
        yield 'staging uses the development API' => ['S', '   ', 'https://dornapi-urogaksyea-uc.a.run.app'];
        yield 'unset environment is production' => [null, null, 'https://labs-claimrev-com-36l5lnbana-uc.a.run.app'];
        yield 'override wins' => ['P', 'https://dornapi.example.test', 'https://dornapi.example.test'];
        yield 'override loses its trailing slash' => ['D', ' https://dornapi.example.test/ ', 'https://dornapi.example.test'];
    }

    #[DataProvider('apiServers')]
    public function testTheApiServerFallsBackByEnvironment(mixed $environment, mixed $override, string $expected): void
    {
        $config = new GlobalConfig([
            GlobalConfig::CONFIG_OPTION_ENVIRONMENT => $environment,
            GlobalConfig::CONFIG_OPTION_API_URL => $override,
        ]);

        self::assertSame($expected, $config->getApiServer());
    }
}
