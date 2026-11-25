<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn\Tests\Unit;

use OpenEMR\Modules\Dorn\ConnectivityInfo;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ConnectivityInfoTest extends TestCase
{
    /** @return iterable<string, array{int, string, string}> */
    public static function responses(): iterable
    {
        yield 'linked' => [200, 'HLTH1', ConnectivityInfo::ACCOUNT_LINKED];
        yield 'ok but no account' => [200, '', ConnectivityInfo::ACCOUNT_ERROR];
        yield 'signed in but not a Dorn customer' => [403, '', ConnectivityInfo::ACCOUNT_NOT_LINKED];
        yield 'token refused' => [401, '', ConnectivityInfo::ACCOUNT_REFUSED];
        yield 'unreachable' => [0, '', ConnectivityInfo::ACCOUNT_UNREACHABLE];
        yield 'server error' => [500, '', ConnectivityInfo::ACCOUNT_ERROR];
    }

    #[DataProvider('responses')]
    public function testAccountState(int $status, string $account, string $expected): void
    {
        self::assertSame($expected, ConnectivityInfo::accountState($status, $account));
    }
}
