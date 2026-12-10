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
 *  \file       lib/dolifarm_pecsdi.lib.php
 *  \ingroup    dolifarm
 *  \brief      PEC address and SDI recipient code of the third parties (Italian e-invoicing), shared with doliDesk
 *
 * The two fields are the extrafields dolidesk_pec and dolidesk_sdi of the third parties. They belong to doliFarm and to doliDesk
 * together: each of the two modules creates them when it is enabled, and they are shown when at least one of them is enabled.
 * The names come from doliFarm 1.17.0, which had moved them to doliDesk; up to 1.16 they were dolifarm_pec and dolifarm_sdi,
 * whose values are moved to the shared fields by the activation of doliFarm.
 * The format check and the SDI code in capitals are done by doliDesk when it is enabled, otherwise by doliFarm.
 */

/**
 * Shared fields: name => label key, type, position, size, help key
 */
const DOLIFARM_PECSDI_FIELDS = array(
	'dolidesk_pec' => array('DoliDeskPec', 'mail', 990, '255', 'DoliDeskPecHelp'),
	'dolidesk_sdi' => array('DoliDeskSdi', 'varchar', 991, '7', 'DoliDeskSdiHelp'),
);

/**
 * Old fields of doliFarm up to 1.16 and the shared field that takes their values
 */
const DOLIFARM_PECSDI_OLD = array('dolifarm_pec' => 'dolidesk_pec', 'dolifarm_sdi' => 'dolidesk_sdi');

/**
 * Condition of the shared fields: shown with doliFarm or doliDesk
 */
const DOLIFARM_PECSDI_ENABLED = 'isModEnabled("dolifarm") || isModEnabled("dolidesk")';

/**
 * Creation of the shared fields if missing, then visibility with doliFarm or doliDesk and texts from the given module.
 * Idempotent.
 *
 * @param	DoliDB	$db			Database handler
 * @param	string	$langfile	Translation file of the labels: 'dolifarm@dolifarm' or 'dolidesk@dolidesk'
 * @return	string				Error, '' if fine
 */
function dolifarmPecSdiEnsure($db, $langfile = 'dolifarm@dolifarm')
{
	include_once DOL_DOCUMENT_ROOT.'/core/class/extrafields.class.php';
	$extrafields = new ExtraFields($db);
	foreach (DOLIFARM_PECSDI_FIELDS as $name => $def) {
		// Does nothing when the field already exists
		$result = $extrafields->addExtraField($name, $def[0], $def[1], $def[2], $def[3], 'thirdparty', 0, 0, '', '', 1, '', '1', $def[4], '', '', $langfile, DOLIFARM_PECSDI_ENABLED);
		if ($result < 0) {
			dol_syslog('dolifarmPecSdiEnsure: '.$name.' '.$extrafields->error, LOG_ERR);
			return (string) $extrafields->error;
		}
	}
	return dolifarmPecSdiSetOwner($db, $langfile);
}

/**
 * Visibility with doliFarm or doliDesk and translation file of the labels of the shared fields
 *
 * @param	DoliDB	$db			Database handler
 * @param	string	$langfile	Translation file: 'dolifarm@dolifarm' or 'dolidesk@dolidesk'
 * @return	string				Error, '' if fine
 */
function dolifarmPecSdiSetOwner($db, $langfile)
{
	$sql = "UPDATE ".$db->prefix()."extrafields SET enabled = '".$db->escape(DOLIFARM_PECSDI_ENABLED)."', langs = '".$db->escape($langfile)."'";
	$sql .= " WHERE elementtype = 'societe' AND name IN ('dolidesk_pec', 'dolidesk_sdi')";
	if (!$db->query($sql)) {
		dol_syslog('dolifarmPecSdiSetOwner: '.$db->lasterror(), LOG_ERR);
		return $db->lasterror();
	}
	return '';
}

/**
 * SDI recipient code of the Italian e-invoicing: 7 characters (6 for the public administration), letters and digits
 *
 * @param	string	$code	Code as written
 * @return	string			Code in capitals without spaces
 */
function dolifarmSdiNormalize($code)
{
	return strtoupper(preg_replace('/\s+/', '', (string) $code));
}

/**
 * Check of the SDI recipient code and of the PEC address of a third party before saving
 *
 * @param	CommonObject	$object	Third party with array_options
 * @param	Translate		$langs	Languages, with dolifarm loaded
 * @return	string					Error, '' if fine
 */
function dolifarmCheckPecSdi($object, $langs)
{
	$sdi = dolifarmSdiNormalize($object->array_options['options_dolidesk_sdi'] ?? '');
	if ($sdi !== '' && !preg_match('/^[A-Z0-9]{6,7}$/', $sdi)) {
		return $langs->trans('ErrorDolifarmSdiFormat', $sdi);
	}
	$pec = trim((string) ($object->array_options['options_dolidesk_pec'] ?? ''));
	if ($pec !== '' && !isValidEmail($pec)) {
		return $langs->trans('ErrorDolifarmPecFormat', $pec);
	}
	return '';
}

/**
 * Whether a column exists in the table of the extrafields of the third parties
 *
 * @param	DoliDB	$db		Database handler
 * @param	string	$name	Name of the column
 * @return	bool
 */
function dolifarmPecSdiColumnExists($db, $name)
{
	$resql = $db->DDLDescTable($db->prefix().'societe_extrafields', $name);
	return ($resql && $db->num_rows($resql) > 0);
}

/**
 * Old fields of doliFarm 1.16 still present
 *
 * @param	DoliDB	$db		Database handler
 * @return	string[]		Names of the old fields
 */
function dolifarmPecSdiOldFields($db)
{
	$out = array();
	foreach (array_keys(DOLIFARM_PECSDI_OLD) as $old) {
		if (dolifarmPecSdiColumnExists($db, $old)) {
			$out[] = $old;
		}
	}
	return $out;
}

/**
 * Copy of PEC and SDI from the old fields of doliFarm 1.16 to the shared fields, then deletion of the old fields fully copied.
 * An old field with values different from the shared one stays, hidden, and the setup of doliFarm lists the differences.
 * Idempotent: nothing to do when the old fields are gone.
 *
 * @param	DoliDB	$db		Database handler
 * @param	bool	$force	True to delete the old fields also when some values differ (the values of the shared fields are kept)
 * @return	array{copied:int,different:int,deleted:string[],error:string}	Values copied, third parties with different values, fields deleted
 */
function dolifarmPecSdiMigrate($db, $force = false)
{
	$out = array('copied' => 0, 'different' => 0, 'deleted' => array(), 'error' => '');
	include_once DOL_DOCUMENT_ROOT.'/core/class/extrafields.class.php';
	$table = $db->prefix().'societe_extrafields';

	foreach (DOLIFARM_PECSDI_OLD as $old => $new) {
		if (!dolifarmPecSdiColumnExists($db, $old) || !dolifarmPecSdiColumnExists($db, $new)) {
			continue;
		}
		// Copy where the shared field is still empty
		$sql = "UPDATE ".$table." SET ".$new." = ".$old;
		$sql .= " WHERE ".$old." IS NOT NULL AND ".$old." <> '' AND (".$new." IS NULL OR ".$new." = '')";
		$resql = $db->query($sql);
		if (!$resql) {
			$out['error'] = $db->lasterror();
			dol_syslog('dolifarmPecSdiMigrate: '.$out['error'], LOG_ERR);
			return $out;
		}
		$out['copied'] += $db->affected_rows($resql);

		// Values of the old field not equal to the shared one (both filled and changed after the copy)
		$sql = "SELECT COUNT(*) as nb FROM ".$table." WHERE ".$old." IS NOT NULL AND ".$old." <> '' AND (".$new." IS NULL OR ".$new." <> ".$old.")";
		$resql = $db->query($sql);
		$obj = ($resql ? $db->fetch_object($resql) : null);
		if (!$obj) {
			$out['error'] = $db->lasterror();
			return $out;
		}
		$different = (int) $obj->nb;
		if ($different == 0 || $force) {
			// Every value is in the shared field: the old field goes away (definition and column)
			$extrafields = new ExtraFields($db);
			if ($extrafields->delete($old, 'thirdparty') < 0) {
				$out['error'] = $extrafields->error;
				dol_syslog('dolifarmPecSdiMigrate: delete '.$old.' '.$out['error'], LOG_ERR);
				return $out;
			}
			$out['deleted'][] = $old;
		} else {
			// Kept for a check by hand, hidden in the cards
			$out['different'] += $different;
			$sql = "UPDATE ".$db->prefix()."extrafields SET enabled = '0'";
			$sql .= " WHERE elementtype = 'societe' AND name = '".$db->escape($old)."'";
			$db->query($sql);
		}
	}
	if ($out['copied'] || $out['deleted']) {
		dol_syslog('dolifarmPecSdiMigrate: copied '.$out['copied'].', deleted '.implode(',', $out['deleted']).', different '.$out['different']);
	}
	return $out;
}

/**
 * Third parties whose PEC or SDI code differs between the old field of doliFarm 1.16 and the shared field
 *
 * @param	DoliDB	$db		Database handler
 * @param	int		$limit	Maximum number of rows
 * @return	array<int,array{socid:int,name:string,field:string,old:string,new:string}>
 */
function dolifarmPecSdiDifferences($db, $limit = 20)
{
	$out = array();
	foreach (DOLIFARM_PECSDI_OLD as $old => $new) {
		if (!dolifarmPecSdiColumnExists($db, $old) || !dolifarmPecSdiColumnExists($db, $new)) {
			continue;
		}
		$sql = "SELECT s.rowid, s.nom, e.".$old." as oldvalue, e.".$new." as newvalue";
		$sql .= " FROM ".$db->prefix()."societe_extrafields as e";
		$sql .= " INNER JOIN ".$db->prefix()."societe as s ON s.rowid = e.fk_object";
		$sql .= " WHERE e.".$old." IS NOT NULL AND e.".$old." <> '' AND (e.".$new." IS NULL OR e.".$new." <> e.".$old.")";
		$sql .= " AND s.entity IN (".getEntity('societe').")";
		$sql .= $db->plimit(max(1, (int) $limit - count($out)));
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
