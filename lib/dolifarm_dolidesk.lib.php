<?php
/* Copyright (C) 2026 Luigi Grillo - doliFarm.com <info@dolifarm.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

/**
 *  \file       lib/dolifarm_dolidesk.lib.php
 *  \ingroup    dolifarm
 *  \brief      Move of PEC and SDI recipient code of the third parties to the module doliDesk (doliFarm 1.17.0)
 *
 * Up to doliFarm 1.16 the PEC address and the SDI recipient code were the extrafields dolifarm_pec and dolifarm_sdi, with the
 * button "Fill from VAT number" (VIES). From 1.17.0 they belong to doliDesk (extrafields dolidesk_pec and dolidesk_sdi). When
 * doliDesk is enabled, the values are copied where the new field is empty; an old field is deleted only when all its values
 * are in the new one. Otherwise it stays, hidden, and the setup of doliFarm shows how many third parties differ.
 */

/**
 * Old and new extrafield of each value moved to doliDesk
 */
const DOLIFARM_DOLIDESK_FIELDS = array('dolifarm_pec' => 'dolidesk_pec', 'dolifarm_sdi' => 'dolidesk_sdi');

/**
 * Whether a column exists in the table of the extrafields of the third parties
 *
 * @param	DoliDB	$db		Database handler
 * @param	string	$name	Name of the column
 * @return	bool
 */
function dolifarmDoliDeskColumnExists($db, $name)
{
	$resql = $db->DDLDescTable($db->prefix().'societe_extrafields', $name);
	return ($resql && $db->num_rows($resql) > 0);
}

/**
 * Old extrafields of doliFarm for PEC and SDI still present
 *
 * @param	DoliDB	$db		Database handler
 * @return	string[]		Names of the old fields
 */
function dolifarmDoliDeskOldFields($db)
{
	$out = array();
	foreach (array_keys(DOLIFARM_DOLIDESK_FIELDS) as $old) {
		if (dolifarmDoliDeskColumnExists($db, $old)) {
			$out[] = $old;
		}
	}
	return $out;
}

/**
 * Copy of PEC and SDI from the old fields of doliFarm to the fields of doliDesk, then deletion of the old fields fully copied.
 * Idempotent: nothing to do when doliDesk is disabled, when its fields do not exist yet or when the old fields are gone.
 *
 * @param	DoliDB	$db		Database handler
 * @param	bool	$force	True to delete the old fields also when some values differ (the values of doliDesk are kept)
 * @return	array{copied:int,different:int,deleted:string[],error:string}	Values copied, third parties with different values, fields deleted
 */
function dolifarmDoliDeskMigratePecSdi($db, $force = false)
{
	$out = array('copied' => 0, 'different' => 0, 'deleted' => array(), 'error' => '');
	if (!isModEnabled('dolidesk')) {
		return $out;
	}
	include_once DOL_DOCUMENT_ROOT.'/core/class/extrafields.class.php';
	$table = $db->prefix().'societe_extrafields';

	foreach (DOLIFARM_DOLIDESK_FIELDS as $old => $new) {
		if (!dolifarmDoliDeskColumnExists($db, $old) || !dolifarmDoliDeskColumnExists($db, $new)) {
			continue;
		}
		// Copy where the field of doliDesk is still empty
		$sql = "UPDATE ".$table." SET ".$new." = ".$old;
		$sql .= " WHERE ".$old." IS NOT NULL AND ".$old." <> '' AND (".$new." IS NULL OR ".$new." = '')";
		$resql = $db->query($sql);
		if (!$resql) {
			$out['error'] = $db->lasterror();
			dol_syslog('dolifarmDoliDeskMigratePecSdi: '.$out['error'], LOG_ERR);
			return $out;
		}
		$out['copied'] += $db->affected_rows($resql);

		// Values of the old field not equal to the new one (both filled and changed after the copy)
		$sql = "SELECT COUNT(*) as nb FROM ".$table." WHERE ".$old." IS NOT NULL AND ".$old." <> '' AND (".$new." IS NULL OR ".$new." <> ".$old.")";
		$resql = $db->query($sql);
		$obj = ($resql ? $db->fetch_object($resql) : null);
		$different = ($obj ? (int) $obj->nb : -1);
		if ($different < 0) {
			$out['error'] = $db->lasterror();
			return $out;
		}
		$extrafields = new ExtraFields($db);
		if ($different == 0 || $force) {
			// Every value is in doliDesk: the old field goes away (definition and column)
			if ($extrafields->delete($old, 'thirdparty') < 0) {
				$out['error'] = $extrafields->error;
				dol_syslog('dolifarmDoliDeskMigratePecSdi: delete '.$old.' '.$out['error'], LOG_ERR);
				return $out;
			}
			$out['deleted'][] = $old;
		} else {
			// Kept for a check by hand, hidden in the cards while doliDesk is enabled
			$out['different'] += $different;
			$sql = "UPDATE ".$db->prefix()."extrafields SET enabled = '".$db->escape('isModEnabled("dolifarm") && !isModEnabled("dolidesk")')."'";
			$sql .= " WHERE elementtype = 'societe' AND name = '".$db->escape($old)."'";
			$db->query($sql);
		}
	}
	if ($out['copied'] || $out['deleted']) {
		dol_syslog('dolifarmDoliDeskMigratePecSdi: copied '.$out['copied'].', deleted '.implode(',', $out['deleted']).', different '.$out['different']);
	}
	return $out;
}

/**
 * Third parties whose PEC or SDI code differs between the old field of doliFarm and the field of doliDesk
 *
 * @param	DoliDB	$db		Database handler
 * @param	int		$limit	Maximum number of rows
 * @return	array<int,array{socid:int,name:string,field:string,old:string,new:string}>
 */
function dolifarmDoliDeskDifferences($db, $limit = 20)
{
	$out = array();
	foreach (DOLIFARM_DOLIDESK_FIELDS as $old => $new) {
		if (!dolifarmDoliDeskColumnExists($db, $old) || !dolifarmDoliDeskColumnExists($db, $new)) {
			continue;
		}
		$sql = "SELECT s.rowid, s.nom, e.".$old." as oldvalue, e.".$new." as newvalue";
		$sql .= " FROM ".$db->prefix()."societe_extrafields as e";
		$sql .= " INNER JOIN ".$db->prefix()."societe as s ON s.rowid = e.fk_object";
		$sql .= " WHERE e.".$old." IS NOT NULL AND e.".$old." <> '' AND (e.".$new." IS NULL OR e.".$new." <> e.".$old.")";
		$sql .= " AND s.entity IN (".getEntity('societe').")";
		$sql .= $db->plimit(max(1, (int) $limit) - count($out));
		$resql = $db->query($sql);
		while ($resql && ($obj = $db->fetch_object($resql))) {
			$out[] = array('socid' => (int) $obj->rowid, 'name' => (string) $obj->nom, 'field' => $old, 'old' => (string) $obj->oldvalue, 'new' => (string) $obj->newvalue);
		}
		if (count($out) >= $limit) {
			break;
		}
	}
	return $out;
}

/**
 * Roles of the farming world (contractor, CAA, control body, processor) in the tree "Roles" of doliDesk, added once: a role
 * deleted or renamed afterwards by the administrator is not created again
 *
 * @param	DoliDB	$db		Database handler
 * @param	User	$user	User creating the tags
 * @return	int				1 if added now, 0 if nothing to do, <0 if KO
 */
function dolifarmDoliDeskRoles($db, $user)
{
	global $conf, $langs;

	if (!isModEnabled('dolidesk') || !isModEnabled('category') || getDolGlobalInt('DOLIFARM_DOLIDESK_ROLES')) {
		return 0;
	}
	if (!dol_include_once('/dolidesk/lib/dolidesk_roles.lib.php') || !function_exists('dolideskRolesEnsure')) {
		return 0;
	}
	$langs->load('dolifarm@dolifarm');
	$labels = array();
	foreach (array('DolifarmRoleContractor', 'DolifarmRoleCaa', 'DolifarmRoleControlBody', 'DolifarmRoleProcessor') as $key) {
		$labels[] = $langs->transnoentities($key);
	}
	if (dolideskRolesEnsure($db, $user, $labels) <= 0) {
		return -1;
	}
	require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
	dolibarr_set_const($db, 'DOLIFARM_DOLIDESK_ROLES', '1', 'chaine', 0, '', $conf->entity);
	return 1;
}
