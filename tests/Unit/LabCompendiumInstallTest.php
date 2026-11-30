<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn\Tests\Unit;

use OpenEMR\Modules\Dorn\LabCompendiumInstall;
use PHPUnit\Framework\TestCase;

final class LabCompendiumInstallTest extends TestCase
{
    public function testFormatAnswersWritesDescriptionThenCode(): void
    {
        self::assertSame(
            'Fasting:Y;Not fasting:N;',
            LabCompendiumInstall::formatAnswers(['Y', 'N'], ['Fasting', 'Not fasting'])
        );
    }

    public function testFormatAnswersFallsBackToTheAnswerWhenThereIsNoVerboseText(): void
    {
        self::assertSame('Y:Y;No:N;', LabCompendiumInstall::formatAnswers(['Y', 'N'], ['', 'No']));
        self::assertSame('A:A;', LabCompendiumInstall::formatAnswers(['A'], []));
    }

    public function testFormatAnswersKeepsSeparatorsOutOfEachPart(): void
    {
        // OpenEMR splits on ';' then ':', so these must not survive inside a part.
        self::assertSame(
            'Ratio 1 -2, approx:R1 -2;',
            LabCompendiumInstall::formatAnswers(['R1:2'], ['Ratio 1:2; approx'])
        );
    }

    public function testFormatAnswersIsEmptyForNoAnswers(): void
    {
        self::assertSame('', LabCompendiumInstall::formatAnswers([], []));
    }

    public function testQuestionTypes(): void
    {
        self::assertSame('T', LabCompendiumInstall::getQuestionType('Free Text'));
        self::assertSame('S', LabCompendiumInstall::getQuestionType('List'));
        self::assertSame('M', LabCompendiumInstall::getQuestionType('Multi-Select List'));
        self::assertSame('T', LabCompendiumInstall::getQuestionType('Something New'));
    }
}
