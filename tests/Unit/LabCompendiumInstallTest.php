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
        self::assertSame('S', LabCompendiumInstall::getQuestionType('Yes/No'));
        self::assertSame('T', LabCompendiumInstall::getQuestionType('Formatted Input'));
        self::assertSame('M', LabCompendiumInstall::getQuestionType('Multi-Select List'));
        self::assertSame('T', @LabCompendiumInstall::getQuestionType('Something New'));
    }

    /**
     * The five questions DORN's AutoLab test compendium sends, as the Labs API returned them.
     */
    public function testAutoLabQuestions(): void
    {
        self::assertSame(
            ['fldtype' => 'T', 'options' => null, 'tips' => ''],
            LabCompendiumInstall::questionFields(self::aoe('Free Text', []))
        );
        self::assertSame(
            ['fldtype' => 'S', 'options' => 'Yes:Yes;No:No;', 'tips' => ''],
            LabCompendiumInstall::questionFields(self::aoe('Yes/No', ['Yes', 'No']))
        );
        self::assertSame(
            ['fldtype' => 'S', 'options' => 'blue:blue;yellow:yellow;green:green;', 'tips' => ''],
            LabCompendiumInstall::questionFields(self::aoe('List', ['blue', 'yellow', 'green']))
        );
        self::assertSame(
            ['fldtype' => 'T', 'options' => null, 'tips' => 'Format: ###.##'],
            LabCompendiumInstall::questionFields(self::aoe('Formatted Input', ['###.##']))
        );
        self::assertSame(
            ['fldtype' => 'M', 'options' => 'Assur:Assur;Nineveh:Nineveh;', 'tips' => ''],
            LabCompendiumInstall::questionFields(self::aoe('Multi-Select List', ['Assur', 'Nineveh']))
        );
    }

    public function testYesNoWithoutAnswersStillOffersYesAndNo(): void
    {
        self::assertSame('Yes:Yes;No:No;', LabCompendiumInstall::questionFields(self::aoe('Yes/No', []))['options']);
    }

    public function testFormattedInputWithoutAFormatHasNoHint(): void
    {
        self::assertSame(
            ['fldtype' => 'T', 'options' => null, 'tips' => ''],
            LabCompendiumInstall::questionFields(self::aoe('Formatted Input', []))
        );
    }

    public function testQuestionCodeIsDornsOwnCode(): void
    {
        $aoe = (object) ['questionCode' => '_BzD8O8wEbum9n16WnT4sg', 'originalQuestionCode' => 'Capitol'];
        self::assertSame('_BzD8O8wEbum9n16WnT4sg', LabCompendiumInstall::questionCode($aoe));
    }

    public function testQuestionCodeFallsBackToTheLabsCodeWhenDornsIsMissingOrTooLong(): void
    {
        self::assertSame('Capitol', LabCompendiumInstall::questionCode((object) ['originalQuestionCode' => 'Capitol']));
        self::assertSame('Capitol', LabCompendiumInstall::questionCode((object) ['questionCode' => ' ', 'originalQuestionCode' => 'Capitol']));
        self::assertSame(
            'Capitol',
            LabCompendiumInstall::questionCode((object) ['questionCode' => str_repeat('x', 32), 'originalQuestionCode' => 'Capitol'])
        );
    }

    public function testFreeTextIgnoresAnyAnswersDornSends(): void
    {
        self::assertNull(LabCompendiumInstall::questionFields(self::aoe('Free Text', ['x']))['options']);
    }

    /**
     * @param list<string> $answers
     */
    private static function aoe(string $type, array $answers): object
    {
        return (object) [
            'originalQuestionCode' => 'Q',
            'question' => 'Question?',
            'questionType' => $type,
            'answerRequired' => false,
            'answers' => $answers,
            'verboseAnswers' => [],
        ];
    }
}
