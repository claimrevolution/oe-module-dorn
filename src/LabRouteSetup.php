<?php

/**
 *
 * @package OpenEMR
 * @link    https://www.open-emr.org
 *
 * @author    Brad Sharp <brad.sharp@claimrev.com>
 * @copyright Copyright (c) 2022-2025 Brad Sharp <brad.sharp@claimrev.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

namespace OpenEMR\Modules\Dorn;

class LabRouteSetup
{
    public static function createUpdateProcedureProviders($ppid, $labName, $npi, $labGuid, $uuid, $labAccountNumber)
    {
        if ($ppid > 0) {
            LabRouteSetup::updateProcedureProviders($ppid, $labName, $npi, $labGuid, $uuid, $labAccountNumber);
        } else {
            $ppid = LabRouteSetup::createProcedureProviders($labName, $npi, $labGuid, $uuid, $labAccountNumber);
        }
        return $ppid;
    }

    public static function updateProcedureProviders($ppid, $labName, $npi, $labGuid, $uuid, $labAccountNumber)
    {
        $send_app_id = "OEMR";
        $send_fac_id = $labAccountNumber ?? '';
        $recv_app_id = "DORN";
        $recv_fac_id = "LAB";
        $DorP = "P";
        $direction = "B";
        $protocol = "DORN";
        $remote_host = "";
        $orders_path = "";
        $results_path = "";
        $notes = "created automatically - LabGuid:" . $labGuid;
        $lab_director = $uuid;
        $active = 1;
        $type = null;

        // Update the existing procedure provider
        $sql = "UPDATE procedure_providers SET
            name = ?, npi = ?, send_app_id = ?, send_fac_id = ?, recv_app_id = ?
            ,recv_fac_id = ?, DorP = ?, direction = ?, protocol = ?, remote_host = ?,orders_path = ?,results_path = ?,notes = ?
            ,lab_director = ?, active = ?,type = ?
        WHERE ppid = ?";
        $sqlarr = [
            $labName, $npi, $send_app_id, $send_fac_id, $recv_app_id,
            $recv_fac_id, $DorP, $direction, $protocol, $remote_host, $orders_path, $results_path, $notes,
            $lab_director, $active, $type, $ppid];
        sqlStatement($sql, $sqlarr);
    }
    public static function createProcedureProviders($labName, $npi, $labGuid, $uuid, $labAccountNumber)
    {
        $ppid = null;

        $send_app_id = "OEMR";
        $send_fac_id = $labAccountNumber ?? '';
        $recv_app_id = "DORN";
        $recv_fac_id = "LAB";
        $DorP = "P";
        $direction = "B";
        $protocol = "DORN";
        $remote_host = "";
        $orders_path = "";
        $results_path = "";
        $notes = "created automatically - LabGuid:" . $labGuid;
        $lab_director = $uuid;
        $active = 1;
        $type = null;

        // Orders pick the lab account through the provider (procedure_order.lab_id -> ppid ->
        // send_fac_id / mod_dorn_routes.lab_account_number), so each account needs its own
        // procedure_providers row. Reusing the NPI+lab row would send the new account's orders
        // under the old account number.
        $ppid = LabRouteSetup::findProcedureProvider($npi, $active, $notes, $send_fac_id);
        if ($ppid == null) {
            if (LabRouteSetup::findProcedureProvider($npi, $active, $notes) != null) {
                // Another account already has a row for this NPI and lab: name this one so the two
                // can be told apart in the order form's lab list.
                $labName = $labName . ' (' . $send_fac_id . ')';
            }
            $sql_pp_insert = "INSERT INTO procedure_providers (name, npi, send_app_id, send_fac_id, recv_app_id
            ,recv_fac_id, DorP, direction, protocol, remote_host,orders_path,results_path,notes
            ,lab_director, active,type)
            VALUES (?, ?, ?, ?, ?,?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

            $sql_pp_insert_sqlarr = [
                $labName, $npi, $send_app_id, $send_fac_id, $recv_app_id,
                $recv_fac_id, $DorP, $direction, $protocol, $remote_host, $orders_path, $results_path, $notes,
                $lab_director, $active, $type
            ];

            $result = sqlStatement($sql_pp_insert, $sql_pp_insert_sqlarr);

            if (sqlNumRows($result) <= 0) {
                $ppid = LabRouteSetup::findProcedureProvider($npi, $active, $notes, $send_fac_id);
            }
        }
        return $ppid;
    }
    /**
     * " AND <alias>.retired_at IS NULL" once DornSchema has added the column, so queries for the
     * current setup skip routes retired by "Retire DORN ... setup"; '' on an install it couldn't update.
     */
    public static function activeRouteFilter(string $alias = 'dr'): string
    {
        return DornSchema::ensure() ? " AND {$alias}.retired_at IS NULL" : '';
    }

    public static function getProcedureIdProviderByLabGuid($labGuid)
    {
        $sql = "SELECT DISTINCT dr.ppid
                FROM `mod_dorn_routes` dr
            WHERE dr.lab_guid = ?" . self::activeRouteFilter();
        $records = sqlStatement($sql, [$labGuid]);
        return $records;
    }
    public static function getRouteSetup($labGuid, $routeGuid)
    {
        $sql = "SELECT dr.lab_guid, dr.route_guid, dr.ppid, dr.uid, dr.lab_name, dr.text_line_break_character
                FROM `mod_dorn_routes` dr
                INNER JOIN procedure_providers pp on
                    pp.ppid = dr.ppid
                INNER JOIN users u on
                    u.id = dr.uid
            WHERE dr.lab_guid = ? AND dr.route_guid = ?" . self::activeRouteFilter();
        $record = sqlQuery($sql, [$labGuid, $routeGuid]);
        return $record;
    }
    /**
     * The active DORN provider row for this NPI and lab (matched through the notes), and for this
     * lab account when $sendFacId is given.
     */
    public static function findProcedureProvider($npi, $active, $notes, $sendFacId = null)
    {
        $sql_pp_search = "SELECT ppid FROM procedure_providers
        WHERE npi = ? AND active = ? AND notes LIKE CONCAT('%', ?, '%')";
        $binds = [$npi, $active, $notes];
        if ($sendFacId !== null) {
            $sql_pp_search .= " AND send_fac_id = ?";
            $binds[] = $sendFacId;
        }
        $record = sqlQuery($sql_pp_search . " ORDER BY ppid LIMIT 1", $binds);
        return $record['ppid'] ?? null;
    }
    /**
     * After DORN has deleted a route: remove its mod_dorn_routes row(s) and deactivate the
     * procedure_providers row it was linked to, unless another local route still uses that
     * provider, so OpenEMR stops offering the route for orders. Order history keeps its lab_id.
     * Retired routes are left alone: the route DORN deleted belongs to the key's environment.
     */
    public static function removeLocalRoute($labGuid, $labAccountNumber): void
    {
        $active = self::activeRouteFilter('mod_dorn_routes');
        $routes = sqlStatement(
            "SELECT DISTINCT ppid FROM mod_dorn_routes WHERE lab_guid = ? AND lab_account_number = ?" . $active,
            [$labGuid, $labAccountNumber]
        );
        $ppids = [];
        while ($row = sqlFetchArray($routes)) {
            if (!empty($row['ppid'])) {
                $ppids[] = (int) $row['ppid'];
            }
        }

        sqlStatement("DELETE FROM mod_dorn_routes WHERE lab_guid = ? AND lab_account_number = ?" . $active, [$labGuid, $labAccountNumber]);

        foreach ($ppids as $ppid) {
            $stillUsed = sqlQuery("SELECT 1 AS used FROM mod_dorn_routes WHERE ppid = ? LIMIT 1", [$ppid]);
            if (empty($stillUsed)) {
                sqlStatement("UPDATE procedure_providers SET active = 0 WHERE ppid = ?", [$ppid]);
            }
        }
    }

    /**
     * @param ?string $dornEnvironment the DORN environment the route was created in ("test" or
     *        "production"), or null when the API didn't say. Saving a route also un-retires it.
     */
    public static function createDornRoute($labName, $routeGuid, $labGuid, $ppid, $uid, $lineBreakChar, $labAccountNumber, ?string $dornEnvironment = null)
    {
        if (DornSchema::ensure()) {
            $sql = "INSERT INTO mod_dorn_routes (lab_guid, lab_name, ppid, route_guid, uid, text_line_break_character, lab_account_number, dorn_environment, retired_at)
                VALUES (?,?,?,?,?,?,?,?,NULL)
                ON DUPLICATE KEY UPDATE lab_name = VALUES(lab_name), ppid = VALUES(ppid),
                uid = VALUES(uid), text_line_break_character = VALUES(text_line_break_character), lab_account_number = VALUES(lab_account_number),
                dorn_environment = VALUES(dorn_environment), retired_at = NULL";
            $sqlarr = [$labGuid, $labName, $ppid, $routeGuid, $uid, $lineBreakChar, $labAccountNumber, $dornEnvironment];
        } else {
            $sql = "INSERT INTO mod_dorn_routes (lab_guid, lab_name, ppid, route_guid, uid, text_line_break_character, lab_account_number)
                VALUES (?,?,?,?,?,?,?)
                ON DUPLICATE KEY UPDATE lab_name = VALUES(lab_name), ppid = VALUES(ppid),
                uid = VALUES(uid), text_line_break_character = VALUES(text_line_break_character), lab_account_number = VALUES(lab_account_number)";
            $sqlarr = [$labGuid, $labName, $ppid, $routeGuid, $uid, $lineBreakChar, $labAccountNumber];
        }
        $result = sqlStatement($sql, $sqlarr);

        if (sqlNumRows($result) <= 0) {
            return true;
        }

        return false;
    }
}
