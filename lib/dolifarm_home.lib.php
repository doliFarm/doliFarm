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
 * \file    dolifarm/lib/dolifarm_home.lib.php
 * \ingroup dolifarm
 * \brief   Agricultural Home of Dolibarr (audit 01, DASH-07, DASH-08): the widgets of the farm first and few useful
 *          widgets of the management, applied by the administrator with a button of the setup (never automatically).
 *          The widgets left out stay available in Setup > Widgets; the previous Home is saved and can be restored.
 *          Only the default Home (fk_user = 0) changes: the users who arranged their own Home keep it.
 */

/** Constant with the Home saved before the agricultural one (JSON) */
const DOLIFARM_HOME_BACKUP = 'DOLIFARM_HOME_BACKUP';

/**
 * Widgets of the agricultural Home, by column (A left, B right) and order; those of modules not enabled are skipped
 *
 * @return	array<string,string>	File of the widget => place (A01, B01...)
 */
function dolifarmHomeLayout()
{
	return array(
		'dolifarm_AreaSituation.php@dolifarm' => 'A01',
		'dolifarm_Expiry.php@dolifarm' => 'A02',
		'dolifarm_CropPlansMonitoring.php@dolifarm' => 'A03',
		'box_actions.php' => 'A04',
		'dolifarm_AreaAlerts.php@dolifarm' => 'B01',
		'box_dolifield_weather.php@dolifield' => 'B02',
		'box_produits_alerte_stock.php' => 'B03',
		'box_factures_imp.php' => 'B04',
		'box_commandes.php' => 'B05',
	);
}

/**
 * Widgets of the default Home now
 *
 * @param	DoliDB	$db		Database handler
 * @return	array<int,array{box_id:int,file:string,box_order:string,maxline:?int}>
 */
function dolifarmHomeCurrent($db)
{
	global $conf;

	$rows = array();
	$sql = "SELECT b.box_id, d.file, b.box_order, b.maxline FROM ".$db->prefix()."boxes as b";
	$sql .= " INNER JOIN ".$db->prefix()."boxes_def as d ON d.rowid = b.box_id";
	$sql .= " WHERE b.entity = ".((int) $conf->entity)." AND b.position = 0 AND b.fk_user = 0 ORDER BY b.box_order";
	$resql = $db->query($sql);
	if ($resql) {
		while ($obj = $db->fetch_object($resql)) {
			$rows[] = array('box_id' => (int) $obj->box_id, 'file' => (string) $obj->file, 'box_order' => (string) $obj->box_order, 'maxline' => ($obj->maxline === null ? null : (int) $obj->maxline));
		}
		$db->free($resql);
	}
	return $rows;
}

/**
 * Widgets of the agricultural Home available here (their module is enabled)
 *
 * @param	DoliDB	$db		Database handler
 * @return	array<int,array{box_id:int,file:string,box_order:string}>
 */
function dolifarmHomeAvailable($db)
{
	global $conf;

	$layout = dolifarmHomeLayout();
	$rows = array();
	$sql = "SELECT d.rowid, d.file FROM ".$db->prefix()."boxes_def as d WHERE d.entity IN (0, ".((int) $conf->entity).")";
	$resql = $db->query($sql);
	if ($resql) {
		while ($obj = $db->fetch_object($resql)) {
			if (isset($layout[$obj->file])) {
				$rows[$obj->file] = array('box_id' => (int) $obj->rowid, 'file' => (string) $obj->file, 'box_order' => $layout[$obj->file]);
			}
		}
		$db->free($resql);
	}
	uasort($rows, function ($a, $b) {
		return strcmp($a['box_order'], $b['box_order']);
	});
	return array_values($rows);
}

/**
 * Number of users with their own Home (they are not changed)
 *
 * @param	DoliDB	$db		Database handler
 * @return	int
 */
function dolifarmHomeOwnUsers($db)
{
	global $conf;

	$resql = $db->query("SELECT COUNT(DISTINCT b.fk_user) as nb FROM ".$db->prefix()."boxes as b WHERE b.entity = ".((int) $conf->entity)." AND b.position = 0 AND b.fk_user > 0");
	$obj = ($resql ? $db->fetch_object($resql) : null);
	return $obj ? (int) $obj->nb : 0;
}

/**
 * Write a list of widgets as the default Home
 *
 * @param	DoliDB										$db		Database handler
 * @param	array<int,array<string,mixed>>				$rows	Widgets: box_id, box_order, maxline (optional)
 * @return	bool
 */
function dolifarmHomeWrite($db, array $rows)
{
	global $conf;

	if (!$db->query("DELETE FROM ".$db->prefix()."boxes WHERE entity = ".((int) $conf->entity)." AND position = 0 AND fk_user = 0")) {
		return false;
	}
	foreach ($rows as $row) {
		$sql = "INSERT INTO ".$db->prefix()."boxes (box_id, position, box_order, fk_user, maxline, entity)";
		$sql .= " VALUES (".((int) $row['box_id']).", 0, '".$db->escape((string) $row['box_order'])."', 0, ".(isset($row['maxline']) && $row['maxline'] !== null ? (int) $row['maxline'] : 'NULL').", ".((int) $conf->entity).")";
		if (!$db->query($sql)) {
			return false;
		}
	}
	return true;
}

/**
 * Apply the agricultural Home, after saving the current one
 *
 * @param	DoliDB	$db		Database handler
 * @return	int				Number of widgets of the new Home, <0 if KO
 */
function dolifarmHomeApply($db)
{
	global $conf;

	require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
	$available = dolifarmHomeAvailable($db);
	if (empty($available)) {
		return -2;
	}
	$db->begin();
	// The first saved Home is kept: applying again does not overwrite it with the agricultural one
	if (!getDolGlobalString(DOLIFARM_HOME_BACKUP)) {
		$backup = json_encode(array('date' => dol_now(), 'rows' => dolifarmHomeCurrent($db)));
		if (dolibarr_set_const($db, DOLIFARM_HOME_BACKUP, $backup, 'chaine', 0, 'Home of Dolibarr before the agricultural one of doliFarm', $conf->entity) < 0) {
			$db->rollback();
			return -1;
		}
	}
	if (!dolifarmHomeWrite($db, $available)) {
		dol_syslog(__FUNCTION__.' '.$db->lasterror(), LOG_ERR);
		$db->rollback();
		return -1;
	}
	$db->commit();
	return count($available);
}

/**
 * Restore the Home saved before the agricultural one
 *
 * @param	DoliDB	$db		Database handler
 * @return	int				Number of widgets restored, <0 if KO (-2: nothing saved)
 */
function dolifarmHomeRestore($db)
{
	global $conf;

	require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
	$backup = json_decode(getDolGlobalString(DOLIFARM_HOME_BACKUP), true);
	if (!is_array($backup) || !isset($backup['rows']) || !is_array($backup['rows'])) {
		return -2;
	}
	// Only the widgets that still exist
	$exists = array();
	$resql = $db->query("SELECT d.rowid FROM ".$db->prefix()."boxes_def as d WHERE d.entity IN (0, ".((int) $conf->entity).")");
	while ($resql && ($obj = $db->fetch_object($resql))) {
		$exists[(int) $obj->rowid] = true;
	}
	$rows = array_values(array_filter($backup['rows'], function ($row) use ($exists) {
		return isset($exists[(int) $row['box_id']]);
	}));
	$db->begin();
	if (!dolifarmHomeWrite($db, $rows) || dolibarr_del_const($db, DOLIFARM_HOME_BACKUP, $conf->entity) < 0) {
		dol_syslog(__FUNCTION__.' '.$db->lasterror(), LOG_ERR);
		$db->rollback();
		return -1;
	}
	$db->commit();
	return count($rows);
}

/**
 * Name of a widget, as in Setup > Widgets
 *
 * @param	DoliDB		$db		Database handler
 * @param	string		$file	File of the widget (box_x.php or name.php@module)
 * @param	Translate	$langs	Languages
 * @return	string
 */
function dolifarmHomeBoxLabel($db, $file, $langs)
{
	$parts = explode('@', $file);
	$class = preg_replace('/\.php$/', '', $parts[0]);
	$path = (empty($parts[1]) ? DOL_DOCUMENT_ROOT.'/core/boxes/'.$parts[0] : dol_buildpath('/'.$parts[1].'/core/boxes/'.$parts[0], 0));
	if (!class_exists($class) && is_readable($path)) {
		include_once $path;
	}
	if (!class_exists($class)) {
		return $class;
	}
	$box = new $class($db, '');
	$langs->load('boxes');
	if (!empty($box->lang)) {
		$langs->load($box->lang);
	}
	return $langs->transnoentitiesnoconv((string) ($box->boxlabel ?? $class));
}
