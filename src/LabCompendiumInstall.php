<?php

/**
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 *
 * @author    Brad Sharp <brad.sharp@claimrev.com>
 * @copyright Copyright (c) 2022-2025 Brad Sharp <brad.sharp@claimrev.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

namespace OpenEMR\Modules\Dorn;

use OpenEMR\Modules\Dorn\ConnectorApi;
use OpenEMR\Modules\Dorn\LabRouteSetup;

class LabCompendiumInstall
{
    /**
     * Echoes a string wrapped in an HTML <li>.
     */
    protected static function echoLi(string $msg): void
    {
        echo '<li>' . text($msg) . '</li>';
        ob_flush();
        flush();
    }

    /**
     * The procedure_providers ids of this lab's local DORN routes.
     *
     * @return array<int, int>
     */
    public static function getProviderIds($labGuid): array
    {
        $ppids = [];
        $result = LabRouteSetup::getProcedureIdProviderByLabGuid($labGuid);
        while ($record = sqlFetchArray($result)) {
            if (!empty($record["ppid"])) {
                $ppids[] = (int) $record["ppid"];
            }
        }
        return $ppids;
    }

    /**
     * Replaces the compendium (procedure_type / procedure_questions rows) of every local provider
     * linked to this lab, in one transaction. Returns false, without stamping the install date on
     * DORN, when there is no local route for the lab or anything fails.
     */
    public static function install($labGuid): bool
    {
        $ppids = self::getProviderIds($labGuid);
        if (empty($ppids)) {
            self::echoLi(xl('This lab has no route in OpenEMR yet. Create a route for it first, then install the compendium.'));
            return false;
        }

        $compendiumResponse = ConnectorApi::getCompendium($labGuid);
        if (!(is_object($compendiumResponse) && !empty($compendiumResponse->isSuccess) && !empty($compendiumResponse->compendium))) {
            $errMsg = (is_object($compendiumResponse) && !empty($compendiumResponse->responseMessage))
                ? $compendiumResponse->responseMessage
                : xl('Unknown error retrieving the compendium from the lab service.');
            self::echoLi(xl('Error getting compendium') . ': ' . $errMsg);
            return false;
        }

        // A large compendium (LabCorp, Quest) is thousands of rows, more than PHP's default time limit allows.
        set_time_limit(0);

        // A SQL error in OpenEMR's helpers ends the request, and the open transaction is then rolled
        // back with the connection, so the old compendium is never left half replaced.
        sqlBeginTrans();
        try {
            foreach ($ppids as $lab_id) {
                self::echoLi(xl('Removing the old compendium for procedure provider') . ' ' . $lab_id);
                LabCompendiumInstall::uninstall($lab_id);
                $parentId = LabCompendiumInstall::loadGroupRecord($compendiumResponse->compendium, $lab_id);
                foreach ($compendiumResponse->compendium->orderableItems ?? [] as $item) {
                    LabCompendiumInstall::loadOrderableItem($item, $parentId, $lab_id);
                }
            }
            sqlCommitTrans();
        } catch (\Throwable $e) {
            sqlRollbackTrans();
            error_log('DORN compendium install failed for lab ' . $labGuid . ': ' . $e->getMessage());
            self::echoLi(xl('The compendium could not be installed; nothing was changed') . ': ' . $e->getMessage());
            return false;
        }

        $stamp = ConnectorApi::setCompendiumLastUpdate($labGuid);
        self::echoLi(xl('Compendium has been updated for lab') . ': ' . ($compendiumResponse->compendium->labName ?? ''));
        if (!(is_object($stamp) && !empty($stamp->isSuccess))) {
            // The tests are installed; only the install date shown in Lab Setup is stale.
            self::echoLi(xl('The install date could not be recorded with the lab service.'));
        }
        return true;
    }

    public static function loadGroupRecord($compendium, $lab_id)
    {
        $sql = "SELECT * FROM procedure_type WHERE parent = ? AND lab_id = ? AND procedure_type = ?";
        $parentRecord = sqlQuery($sql, [0, $lab_id, 'grp']);

        if ($parentRecord) {
            $sql = "SELECT * FROM procedure_type WHERE parent = ? AND lab_id = ? AND procedure_type = ? AND description = ?";
            $orderingTests = sqlQuery($sql, [$parentRecord["procedure_type_id"], $lab_id, "grp", "Ordering Tests"]);
            if ($orderingTests) {
                $orderingTestsId = $orderingTests["procedure_type_id"];
                return $orderingTestsId;
            }
            // The top group exists without its "Ordering Tests" child: add the child under it rather
            // than a second top group.
            $id = $parentRecord["procedure_type_id"];
        } else {
            $sql = "INSERT INTO procedure_type (name, lab_id, procedure_type, description)
            VALUES (?, ?, ?, ?)";

            $sqlArr = [$compendium->labName, $lab_id, 'grp', 'DORN:' . $compendium->labName . ' Orders'];
            $id = sqlInsert($sql, $sqlArr);
        }

        $sql = "INSERT INTO procedure_type (parent,name, lab_id, procedure_type, description)
                VALUES (?, ?, ?, ?, ?)";

        $sqlArr = [$id, $compendium->labName, $lab_id, 'grp', 'Ordering Tests'];
        $id = sqlInsert($sql, $sqlArr);

        return $id;
    }

    public static function loadOrderableItem($item, $parentId, $lab_id)
    {
        $code = $item->code ?? '';
        $name = $item->name ?? '';
        $loinc = $item->loinc ?? '';

        // Matched on the test code alone, so a test whose LOINC or name the lab changes keeps its row.
        $sql = "SELECT procedure_type_id FROM procedure_type
            WHERE lab_id = ? AND parent = ? AND procedure_code = ? AND procedure_type = ?
            ORDER BY activity DESC, procedure_type_id LIMIT 1";
        $procOrder = sqlQuery($sql, [$lab_id, $parentId, $code, "ord"]);
        if ($procOrder) {
            $id = $procOrder["procedure_type_id"];
            $sql = "UPDATE procedure_type SET activity = ?, name = ?, standard_code = ? WHERE procedure_type_id = ?";
            sqlStatement($sql, [1, $name, $loinc, $id]);
        } else {
            $sql = "INSERT INTO procedure_type (parent, name, lab_id, procedure_type, procedure_code, standard_code)
            VALUES (?, ?, ?, ?, ?, ?)";

            $sqlArr = [$parentId, $name, $lab_id ?? '', 'ord', $code, $loinc];
            $id = sqlInsert($sql, $sqlArr);
        }

        foreach ($item->components ?? [] as $component) {
            LabCompendiumInstall::loadResult($component, $id, $lab_id);
        }
        $aoeCount = 1;
        foreach ($item->aoe ?? [] as $aoe) {
            LabCompendiumInstall::loadAoe($aoe, $lab_id, $aoeCount, $item->code);
            $aoeCount++;
        }
    }

    public static function loadResult($component, $parentId, $lab_id)
    {
        $sql = "INSERT INTO procedure_type (parent, name, lab_id, procedure_type, procedure_code, standard_code)
        VALUES (?, ?, ?, ?, ?, ?)";
        $sqlArr = [$parentId, $component->name ?? '', $lab_id ?? '', 'res', $component->code ?? '', $component->loinc ?? ''];
        $id = sqlInsert($sql, $sqlArr);
    }

    public static function loadAoe($aoe, $lab_id, $aoeCount, $pcode)
    {
        ['fldtype' => $fldtype, 'options' => $options, 'tips' => $tips] = LabCompendiumInstall::questionFields($aoe);
        $qcode = LabCompendiumInstall::questionCode($aoe);
        $question = $aoe->question;
        $required = empty($aoe->answerRequired) ? 0 : 1;
        $activity = 1;
        // 0 lets OpenEMR's order form use its default text length (255); a fixed 15 cut answers short.
        $maxSize = 0;

        // check for existing record
        $qrow = sqlQuery(
            "SELECT * FROM procedure_questions WHERE lab_id = ? AND procedure_code = ? AND question_code = ?",
            [
                $lab_id,
                $pcode,
                $qcode
            ]
        );

        // new record
        if (empty($qrow ['procedure_code'])) {
            sqlStatement(
                "INSERT INTO procedure_questions SET seq = ?, lab_id = ?, procedure_code = ?, question_code = ?, question_text = ?, fldtype = ?, required = ?, tips = ?, activity = ?, options = ?, maxsize = ?",
                [
                    $aoeCount,
                    $lab_id,
                    $pcode,
                    $qcode,
                    $question,
                    $fldtype,
                    $required,
                    $tips,
                    $activity,
                    $options,
                    $maxSize
                ]
            );
        } else { // update record
            sqlStatement(
                "UPDATE procedure_questions SET seq = ?, question_text = ?, fldtype = ?, required = ?, tips = ?, activity = ?, options = ?, maxsize = ?  WHERE lab_id = ? AND procedure_code = ? AND question_code = ?",
                [
                    $aoeCount,
                    $question,
                    $fldtype,
                    $required,
                    $tips,
                    $activity,
                    $options,
                    $maxSize,
                    $lab_id,
                    $pcode,
                    $qcode,
                ]
            );
        }
    }

    public static function formatAnswers($answers, $v_answers): string
    {
        $returnValue = "";
        foreach ($answers as $k => $answer) {
            $verbose = $v_answers[$k] ?? '';
            if (empty($verbose)) {
                $verbose = $answer; // if no verbose answer, use the answer as the verbose answer
            }
            // OpenEMR's order form splits options on ';' and each option on ':' (description:code),
            // so those characters can't appear inside either part.
            $returnValue .= self::optionPart((string) $verbose) . ":" . self::optionPart((string) $answer) . ";";
        }
        return $returnValue;
    }

    private static function optionPart(string $value): string
    {
        return trim(str_replace([':', ';'], [' -', ','], $value));
    }

    /**
     * How one DORN question is stored in procedure_questions. OpenEMR's order form draws fldtype T as a
     * text box, M as checkboxes, and S (anything it doesn't know) as radio buttons, or a drop-down for
     * more than 5 options; it shows tips as the box's hint.
     *
     * @return array{fldtype: string, options: ?string, tips: string}
     */
    public static function questionFields(object $aoe): array
    {
        $type = (string) ($aoe->questionType ?? '');
        $answers = $aoe->answers ?? [];
        $verbose = $aoe->verboseAnswers ?? [];
        $fldtype = self::getQuestionType($type);

        if ($type === 'Yes/No' && empty($answers)) {
            $answers = ['Yes', 'No'];
        }
        if ($type === 'Formatted Input') {
            // DORN sends the input mask (e.g. ###.##) as the only "answer": it's a hint, not a choice.
            $format = trim(implode(' ', array_map(strval(...), $answers)));
            return ['fldtype' => 'T', 'options' => null, 'tips' => $format === '' ? '' : 'Format: ' . $format];
        }
        if ($fldtype === 'T') {
            return ['fldtype' => 'T', 'options' => null, 'tips' => ''];
        }
        return ['fldtype' => $fldtype, 'options' => self::formatAnswers($answers, $verbose) ?: null, 'tips' => ''];
    }

    /**
     * The question_code stored for a DORN question, and sent back in each answer's OBX-3. DORN checks
     * answers against its own questionCode ("The following provided QuestionsCodes are not valid"
     * for the lab's originalQuestionCode), so that is used whenever DORN sends one that fits
     * procedure_questions.question_code (varchar 31).
     */
    public static function questionCode(object $aoe): string
    {
        $dornCode = trim((string) ($aoe->questionCode ?? ''));
        if ($dornCode !== '' && strlen($dornCode) <= 31) {
            return $dornCode;
        }
        return trim((string) ($aoe->originalQuestionCode ?? ''));
    }

    public static function getQuestionType($questionType)
    {
        return match ($questionType) {
            'Free Text', 'Formatted Input' => 'T',
            'List', 'Yes/No' => 'S',
            'Multi-Select List' => 'M',
            default => self::unknownQuestionType((string) $questionType),
        };
    }

    private static function unknownQuestionType(string $questionType): string
    {
        // Still askable as free text, but logged so a new DORN type gets mapped properly.
        error_log('DORN compendium: unknown AOE question type "' . $questionType . '", loaded as free text');
        return 'T';
    }

    /**
     * Clears one procedure provider's compendium. Takes a procedure_providers id (ppid), not a lab
     * guid; install() calls it for each of the lab's providers.
     */
    public static function uninstall($lab_id)
    {
        sqlStatement("DELETE FROM procedure_type WHERE lab_id = ? AND (procedure_type = 'det' OR procedure_type = 'res') ", [$lab_id]);
        // Mark everything else for the indicated lab as inactive.
        sqlStatement("UPDATE procedure_type SET activity = 0, related_code = '' WHERE lab_id = ? AND procedure_type != 'grp' ", [$lab_id]);
        // Questions the new compendium still has are switched back on by loadAoe(); ones the lab dropped
        // stay off, so they are no longer asked (or required) on orders.
        sqlStatement("UPDATE procedure_questions SET activity = 0 WHERE lab_id = ?", [$lab_id]);
    }
}
