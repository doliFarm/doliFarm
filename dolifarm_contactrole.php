<?php
/* Copyright (C) 2026      Luigi Grillo - doliFarm.com	<info@dolifarm.com>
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
 *  \file       dolifarm_contactrole.php
 *  \ingroup    dolifarm
 *  \brief      Entries of the farming roles (e.g. "Contractor") of the left menu of the contacts of doliDesk (optional
 *              module): opens the list of contacts of doliDesk filtered on the role of the tree "Roles" with that name.
 *              The id of the tag differs between the instances, so it is found here by its name.
 */

// Load Dolibarr environment
$res = 0;
if (!$res && !empty($_SERVER["CONTEXT_DOCUMENT_ROOT"])) {
	$res = @include str_replace("..", "", $_SERVER["CONTEXT_DOCUMENT_ROOT"])."/main.inc.php";
}
$tmp = empty($_SERVER['SCRIPT_FILENAME']) ? '' : $_SERVER['SCRIPT_FILENAME'];
$tmp2 = realpath(__FILE__);
$i = strlen($tmp) - 1;
$j = strlen($tmp2) - 1;
while ($i > 0 && $j > 0 && isset($tmp[$i]) && isset($tmp2[$j]) && $tmp[$i] == $tmp2[$j]) {
	$i--;
	$j--;
}
if (!$res && $i > 0 && file_exists(substr($tmp, 0, ($i + 1))."/main.inc.php")) {
	$res = @include substr($tmp, 0, ($i + 1))."/main.inc.php";
}
if (!$res && $i > 0 && file_exists(dirname(substr($tmp, 0, ($i + 1)))."/main.inc.php")) {
	$res = @include dirname(substr($tmp, 0, ($i + 1)))."/main.inc.php";
}
if (!$res && file_exists("../main.inc.php")) {
	$res = @include "../main.inc.php";
}
if (!$res && file_exists("../../main.inc.php")) {
	$res = @include "../../main.inc.php";
}
if (!$res && file_exists("../../../main.inc.php")) {
	$res = @include "../../../main.inc.php";
}
if (!$res) {
	die("Include of main fails");
}

$langs->loadLangs(array('dolifarm@dolifarm', 'companies'));

if (!isModEnabled('dolifarm') || !isModEnabled('dolidesk') || !isModEnabled('societe')) {
	accessforbidden('Module not enabled');
}
if (!$user->hasRight('societe', 'lire')) {
	accessforbidden();
}

$roles = array('contractor' => 'DolifarmRoleContractor', 'caa' => 'DolifarmRoleCaa', 'controlbody' => 'DolifarmRoleControlBody', 'processor' => 'DolifarmRoleProcessor');
$role = GETPOST('role', 'aZ09');
$params = array();
if (isset($roles[$role]) && isModEnabled('category') && dol_include_once('/dolidesk/lib/dolidesk_roles.lib.php') && function_exists('dolideskRoles')) {
	$name = dol_strtolower($langs->transnoentities($roles[$role]));
	foreach (dolideskRoles($db) as $catid => $label) {
		if (dol_strtolower(trim($label)) === $name) {
			$params['search_role'] = 'cat_'.((int) $catid);
			break;
		}
	}
}
// Role not found (renamed or deleted by the administrator): the whole list
header('Location: '.dolBuildUrl(dol_buildpath('/dolidesk/contacts.php', 1), $params));
exit;
