<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn\Tests\Unit;

use OpenEMR\Modules\Dorn\DornGenHl7Order;
use OpenEMR\Modules\Dorn\GenHl7OrderBase;
use PHPUnit\Framework\TestCase;

final class QuestionIdentifierTest extends TestCase
{
    public function testAnswerObx3IsCodeTextAndLocal(): void
    {
        self::assertSame(
            'Capitol^What is the capital of Assyria?^L',
            (new GenHl7OrderBase())->buildHL7Field(DornGenHl7Order::questionIdentifier('Capitol', 'What is the capital of Assyria?'))
        );
    }

    public function testSeparatorsInTheQuestionTextAreEscaped(): void
    {
        self::assertSame(
            'TOTALVOLU^Volume \T\ time\S\24h^L',
            (new GenHl7OrderBase())->buildHL7Field(DornGenHl7Order::questionIdentifier('TOTALVOLU', 'Volume & time^24h'))
        );
    }
}
