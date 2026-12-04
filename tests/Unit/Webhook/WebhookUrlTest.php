<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn\Tests\Unit\Webhook;

use OpenEMR\Modules\Dorn\Webhook\WebhookUrl;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class WebhookUrlTest extends TestCase
{
    private const PATH = '/interface/modules/custom_modules/oe-module-dorn/public/notify.php';

    /** @return iterable<string, array{string, string, string, string, string, string}> */
    public static function suggestions(): iterable
    {
        yield 'the site address' => ['https://emr.example.com', 'ignored.example.com', '', 'default', 'oe-module-dorn',
            'https://emr.example.com' . self::PATH . '?site=default'];
        yield 'a trailing slash and a webroot' => ['https://emr.example.com/', '', '/openemr', 'default', 'oe-module-dorn',
            'https://emr.example.com/openemr' . self::PATH . '?site=default'];
        yield 'no site address: the host of this page' => ['', 'emr.example.com:8443', '', 'default', 'oe-module-dorn',
            'https://emr.example.com:8443' . self::PATH . '?site=default'];
        yield 'http becomes https' => ['http://emr.example.com', '', '', 'default', 'oe-module-dorn',
            'https://emr.example.com' . self::PATH . '?site=default'];
        yield 'another site and module folder' => ['https://emr.example.com', '', '', 'clinic 2', 'oe-module-dorn-dev',
            'https://emr.example.com/interface/modules/custom_modules/oe-module-dorn-dev/public/notify.php?site=clinic%202'];
    }

    #[DataProvider('suggestions')]
    public function testSuggest(string $siteAddress, string $host, string $webRoot, string $siteId, string $module, string $expected): void
    {
        self::assertSame($expected, WebhookUrl::suggest($siteAddress, $host, $webRoot, $siteId, $module));
    }

    /** @return iterable<string, array{string, string}> */
    public static function refused(): iterable
    {
        yield 'empty' => ['', 'Enter the address the Labs API should send notifications to.'];
        yield 'too long' => ['https://emr.example.com/' . str_repeat('a', 500), 'The address is longer than 500 characters.'];
        yield 'not a URL' => ['emr.example.com/notify.php', 'The address is not a full URL (https://...).'];
        yield 'no host' => ['https://', 'The address is not a full URL (https://...).'];
        yield 'http' => ['http://emr.example.com' . self::PATH, 'The address must start with https://.'];
        yield 'a password' => ['https://user:pw@emr.example.com' . self::PATH, 'The address must not contain a user name or password.'];
        yield 'a fragment' => ['https://emr.example.com' . self::PATH . '#x', 'The address must not contain a # part.'];
        yield 'localhost' => ['https://localhost' . self::PATH, 'The address must be reachable from the internet. This one only works inside your network.'];
        yield 'loopback' => ['https://127.0.0.1' . self::PATH, 'The address must be reachable from the internet. This one only works inside your network.'];
        yield 'a private address' => ['https://192.168.1.20' . self::PATH, 'The address must be reachable from the internet. This one only works inside your network.'];
        yield 'IPv6 loopback' => ['https://[::1]' . self::PATH, 'The address must be reachable from the internet. This one only works inside your network.'];
        yield 'a name without a domain' => ['https://emrserver' . self::PATH, 'The address must be reachable from the internet. This one only works inside your network.'];
    }

    #[DataProvider('refused')]
    public function testRefused(string $url, string $problem): void
    {
        self::assertSame($problem, WebhookUrl::problem($url));
    }

    public function testAPublicHttpsAddressIsFine(): void
    {
        self::assertNull(WebhookUrl::problem('https://emr.example.com:8443' . self::PATH . '?site=default'));
    }
}
