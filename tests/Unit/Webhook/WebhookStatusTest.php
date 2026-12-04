<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn\Tests\Unit\Webhook;

use OpenEMR\Modules\Dorn\Webhook\WebhookStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class WebhookStatusTest extends TestCase
{
    private const URL = 'https://emr.example.com/interface/modules/custom_modules/oe-module-dorn/public/notify.php?site=default';

    /** @return iterable<string, array{mixed, bool, string}> */
    public static function states(): iterable
    {
        $view = fn(array $fields): object => json_decode((string) json_encode(array_merge(
            ['isSuccess' => true, 'responseMessage' => '', 'registered' => true, 'url' => self::URL, 'enabled' => false,
                'verifiedUtc' => null, 'failingSinceUtc' => null, 'lastError' => null, 'lastPushUtc' => null],
            $fields
        )));

        yield 'the call failed' => ['', true, WebhookStatus::UNKNOWN];
        yield 'an older Labs API' => [json_decode('{"isSuccess":false,"responseMessage":"Not found"}'), true, WebhookStatus::UNKNOWN];
        yield 'nothing registered' => [$view(['registered' => false, 'url' => null]), false, WebhookStatus::OFF];
        yield 'registered, test failed' => [$view(['lastError' => 'The webhook answered 401 Unauthorized.']), true, WebhookStatus::NOT_CONNECTED];
        yield 'turned off here' => [$view([]), false, WebhookStatus::OFF];
        yield 'connected' => [$view(['enabled' => true, 'verifiedUtc' => '2026-12-01T10:00:00Z']), true, WebhookStatus::CONNECTED];
        yield 'failing' => [$view(['enabled' => true, 'failingSinceUtc' => '2026-12-01T11:00:00Z']), true, WebhookStatus::FAILING];
        yield 'secret lost here' => [$view(['enabled' => true]), false, WebhookStatus::NO_LOCAL_SECRET];
    }

    #[DataProvider('states')]
    public function testState(mixed $response, bool $hasLocalSecret, string $expected): void
    {
        self::assertSame($expected, WebhookStatus::fromResponse($response, $hasLocalSecret)->state);
    }

    public function testTheDetailsAreKept(): void
    {
        $status = WebhookStatus::fromResponse(json_decode((string) json_encode([
            'registered' => true, 'url' => self::URL, 'enabled' => true, 'verifiedUtc' => '2026-12-01T10:00:00Z',
            'failingSinceUtc' => '2026-12-01T11:00:00Z', 'lastError' => 'The webhook answered 500.', 'lastPushUtc' => '2026-12-01T10:30:00Z',
        ])), true);

        self::assertSame(self::URL, $status->url);
        self::assertSame('The webhook answered 500.', $status->lastError);
        self::assertSame('2026-12-01T10:00:00Z', $status->verifiedUtc);
        self::assertSame('2026-12-01T11:00:00Z', $status->failingSinceUtc);
        self::assertSame('2026-12-01T10:30:00Z', $status->lastPushUtc);
        self::assertTrue($status->isOn());
        self::assertSame('text-danger', $status->cssClass());
    }

    public function testOnlyConnectedAndFailingAreOn(): void
    {
        $on = array_filter(
            [WebhookStatus::OFF, WebhookStatus::NOT_CONNECTED, WebhookStatus::CONNECTED, WebhookStatus::FAILING, WebhookStatus::NO_LOCAL_SECRET, WebhookStatus::UNKNOWN],
            fn(string $state): bool => (new WebhookStatus($state))->isOn()
        );

        self::assertSame([WebhookStatus::CONNECTED, WebhookStatus::FAILING], array_values($on));
    }
}
