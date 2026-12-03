<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn\Tests\Unit\Webhook;

use OpenEMR\Modules\Dorn\Webhook\WebhookPush;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class WebhookPushTest extends TestCase
{
    private const GUID = '6f9619ff-8b86-d011-b42d-00c04fc964ff';

    public function testAResult(): void
    {
        $push = WebhookPush::parse('{"type":"result","guid":"6F9619FF-8B86-D011-B42D-00C04FC964FF"}');

        self::assertNotNull($push);
        self::assertSame('result', $push->type);
        self::assertSame(self::GUID, $push->guid);
        self::assertNull($push->orderNumber);
    }

    public function testAnOrderStatus(): void
    {
        $push = WebhookPush::parse('{"type":"orderstatus","guid":"' . self::GUID . '","orderNumber":" 1042 "}');

        self::assertSame('orderstatus', $push?->type);
        self::assertSame('1042', $push?->orderNumber);
    }

    public function testAPing(): void
    {
        self::assertSame('ping', WebhookPush::parse('{"type":"ping","guid":"' . self::GUID . '"}')?->type);
    }

    public function testAnOrderNumberIsKeptForOrderStatusOnly(): void
    {
        self::assertNull(WebhookPush::parse('{"type":"compendium","guid":"' . self::GUID . '","orderNumber":"1042"}')?->orderNumber);
    }

    /** @return iterable<string, array{string}> */
    public static function notPushes(): iterable
    {
        yield 'empty' => [''];
        yield 'not json' => ['type=result'];
        yield 'a list' => ['["result","' . self::GUID . '"]'];
        yield 'unknown type' => ['{"type":"lab","guid":"' . self::GUID . '"}'];
        yield 'type in capitals' => ['{"type":"Result","guid":"' . self::GUID . '"}'];
        yield 'no guid' => ['{"type":"result"}'];
        yield 'not a guid' => ['{"type":"result","guid":"12345"}'];
        yield 'order status without an order number' => ['{"type":"orderstatus","guid":"' . self::GUID . '"}'];
        yield 'order status with a blank order number' => ['{"type":"orderstatus","guid":"' . self::GUID . '","orderNumber":"  "}'];
        yield 'order number too long' => ['{"type":"orderstatus","guid":"' . self::GUID . '","orderNumber":"' . str_repeat('1', 51) . '"}'];
        yield 'too big' => ['{"type":"result","guid":"' . self::GUID . '","pad":"' . str_repeat('x', WebhookPush::MAX_BODY_BYTES) . '"}'];
    }

    #[DataProvider('notPushes')]
    public function testNotAPush(string $body): void
    {
        self::assertNull(WebhookPush::parse($body));
    }
}
