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
 * \file    lib/dolifarm_standard.lib.php
 * \ingroup dolifarm
 * \brief   Standard modules of an instance of doliFarm (decided on 05/12/2026 from the instance of development: 4 of the suite, 23 of Dolibarr): check of
 *          the modules enabled, list of the other modules enabled, activation of the missing ones (admin/modules.php).
 */

/**
 * Standard modules of an instance of doliFarm: class names, by group
 *
 * @return	array{suite:string[],dolibarr:string[]}
 */
function dolifarmStandardModules()
{
	return array(
		'suite' => array('modDolifarm', 'modDolitrace', 'modDoliDesk', 'modDoliField'),
		'dolibarr' => array(
			'modSociete', 'modUser', 'modCategorie', 'modAgenda', 'modResource',
			'modProduct', 'modService', 'modVariants', 'modStock', 'modProductBatch', 'modBom', 'modMrp',
			'modCommande', 'modExpedition', 'modFournisseur', 'modFacture', 'modBanque', 'modIncoterm', 'modSubtotals',
			'modCron', 'modDataPolicy', 'modBookmark', 'modFckeditor',
		),
	);
}

/**
 * Descriptor of a module from its class name, null when the module is not installed
 *
 * @param	DoliDB	$db		Database handler
 * @param	string	$class	Class name (modXxx)
 * @return	?DolibarrModules
 */
function dolifarmStandardModuleObject($db, $class)
{
	static $dirs = null;

	// Directories of the descriptors read once: dolGetModulesDirs() scans the custom directories at every call
	if ($dirs === null) {
		$dirs = dolGetModulesDirs();
	}
	foreach ($dirs as $dir) {
		$file = $dir.$class.'.class.php';
		if (is_readable($file)) {
			include_once $file;
			if (class_exists($class)) {
				return new $class($db);
			}
		}
	}
	return null;
}

/**
 * State of the standard modules and the other modules enabled
 *
 * @param	DoliDB	$db		Database handler
 * @return	array{rows:array<string,array<int,array{class:string,name:string,desc:string,state:string}>>,missing:string[],notinstalled:string[],extra:string[]}
 */
function dolifarmStandardCheck($db)
{
	global $conf;

	$res = array('rows' => array(), 'missing' => array(), 'notinstalled' => array(), 'extra' => array());
	$consts = array();
	foreach (dolifarmStandardModules() as $group => $classes) {
		foreach ($classes as $class) {
			$obj = dolifarmStandardModuleObject($db, $class);
			if (!$obj) {
				$state = 'notinstalled';
				$res['notinstalled'][] = $class;
				$name = preg_replace('/^mod/', '', $class);
				$desc = '';
			} else {
				$consts[] = $obj->const_name;
				$state = (getDolGlobalString($obj->const_name) ? 'on' : 'off');
				if ($state == 'off') {
					$res['missing'][] = $class;
				}
				$name = $obj->getName();
				$desc = $obj->getDesc();
			}
			$res['rows'][$group][] = array('class' => $class, 'name' => $name, 'desc' => $desc, 'state' => $state);
		}
	}
	// Other modules enabled: constants MAIN_MODULE_<NAME> (no suffix like _TRIGGERS or _CSS) not in the standard
	$sql = "SELECT name FROM ".$db->prefix()."const WHERE name LIKE 'MAIN\\_MODULE\\_%' AND value = '1' AND entity IN (0, ".((int) $conf->entity).")";
	$resql = $db->query($sql);
	while ($resql && ($row = $db->fetch_object($resql))) {
		if (preg_match('/^MAIN_MODULE_[A-Z0-9]+$/', $row->name) && !in_array($row->name, $consts, true)) {
			$res['extra'][$row->name] = substr($row->name, 12);
		}
	}
	ksort($res['extra']);
	$res['extra'] = array_values($res['extra']);
	return $res;
}
