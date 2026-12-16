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
 *  \brief      Links with the optional module doliDesk: roles of the farming world in its tree "Roles"
 *
 * PEC and SDI recipient code, shared with doliDesk, are in lib/dolifarm_pecsdi.lib.php.
 */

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
