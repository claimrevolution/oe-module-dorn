<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn\Tests\Unit;

use OpenEMR\Modules\Dorn\NackMessages;
use PHPUnit\Framework\TestCase;

final class NackMessagesTest extends TestCase
{
    public function testParseErrorsLabelEachMessageAndDropItsMarker(): void
    {
        self::assertSame(
            ['parse:Input does not begin with a MSH segment', 'parse:Document created: x.txt'],
            NackMessages::parseErrors(['*Input does not begin with a MSH segment', '>Document created: x.txt'])
        );
    }

    public function testParseErrorsWithoutTextStillSendOneLabel(): void
    {
        self::assertSame(['parse:'], NackMessages::parseErrors(['*', '   ']));
    }

    public function testParseErrorsWithNoMessagesStillSendOneLabel(): void
    {
        self::assertSame(['parse:'], NackMessages::parseErrors([]));
    }

    public function testAStaffRejectionKeepsTheReason(): void
    {
        self::assertSame(['rejected:Wrong patient'], NackMessages::staffRejection('Wrong patient'));
    }

    public function testABlankReasonIsStillLabelled(): void
    {
        self::assertSame(['rejected:'], NackMessages::staffRejection('   '));
    }

    public function testNewlinesAndTabsBecomeSingleSpaces(): void
    {
        self::assertSame(['rejected:Wrong patient name'], NackMessages::staffRejection("Wrong\r\npatient\tname"));
    }

    public function testALongReasonIsCut(): void
    {
        $message = NackMessages::staffRejection(str_repeat('a', 600))[0];

        self::assertSame(strlen('rejected:') + NackMessages::MAX_TEXT_LENGTH, strlen($message));
    }

    public function testInvalidUtf8StillEncodesAsJson(): void
    {
        self::assertNotFalse(json_encode(NackMessages::staffRejection("bad \xC3 byte")));
    }
}
