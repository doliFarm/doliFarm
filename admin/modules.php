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
 * \file    admin/modules.php
 * \ingroup dolifarm
 * \brief   Check of the standard modules of an instance of doliFarm: suite and Dolibarr, other modules enabled,
 *          activation of the missing ones (lib/dolifarm_standard.lib.php)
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
if (!$res && file_exists("../../main.inc.php")) {
	$res = @include "../../main.inc.php";
}
if (!$res && file_exists("../../../main.inc.php")) {
	$res = @include "../../../main.inc.php";
}
if (!$res) {
	die("Include of main fails");
}

require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
require_once '../lib/dolifarm.lib.php';
require_once '../lib/dolifarm_standard.lib.php';

$langs->loadLangs(array("errors", "admin", "dolifarm@dolifarm"));

if (!$user->admin) {
	accessforbidden();
}

$action = GETPOST('action', 'aZ09');


/*
 * Actions
 */

// Activation of the standard modules installed and not enabled (with the modules they need, as the page of the modules)
if ($action == 'activatemissing') {
	$check = dolifarmStandardCheck($db);
	$done = $errors = array();
	foreach ($check['missing'] as $class) {
		$result = activateModule($class);
		if (!empty($result['errors'])) {
			$errors[] = $class.': '.implode(', ', $result['errors']);
		} else {
			$done[] = $class;
		}
	}
	if ($done) {
		setEventMessages($langs->trans('DolifarmStdActivated', implode(', ', $done)), null, 'mesgs');
	}
	if ($errors) {
		setEventMessages('', $errors, 'errors');
	}
	header('Location: '.$_SERVER['PHP_SELF']);
	exit;
}


/*
 * View
 */

$title = "DolifarmSetup";
llxHeader('', $langs->trans($title), '', '', 0, 0, '', '', '', 'mod-dolifarm page-admin_modules');

$linkback = '<a href="'.DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1">'.img_picto($langs->trans("BackToModuleList"), 'back', 'class="pictofixedwidth"').'<span class="hideonsmartphone">'.$langs->trans("BackToModuleList").'</span></a>';
print load_fiche_titre($langs->trans($title), $linkback, 'title_setup');

$head = dolifarmAdminPrepareHead();
print dol_get_fiche_head($head, 'modules', $langs->trans($title), -1, 'dolifarm@dolifarm');

$check = dolifarmStandardCheck($db);
print '<span class="opacitymedium">'.$langs->trans('DolifarmStdHelp').'</span><br><br>';

// Summary and activation of the missing modules
if ($check['missing'] || $check['notinstalled']) {
	print '<div class="warning">';
	if ($check['missing']) {
		print $langs->trans('DolifarmStdMissingNb', count($check['missing']));
	}
	if ($check['notinstalled']) {
		print ($check['missing'] ? '<br>' : '').$langs->trans('DolifarmStdNotInstalledNb', count($check['notinstalled']), dol_escape_htmltag(implode(', ', $check['notinstalled'])));
	}
	if ($check['missing']) {
		print '<form method="POST" action="'.$_SERVER['PHP_SELF'].'" class="margintoponly">';
		print '<input type="hidden" name="token" value="'.newToken().'">';
		print '<input type="hidden" name="action" value="activatemissing">';
		print '<input type="submit" class="button smallpaddingimp" value="'.dol_escape_htmltag($langs->trans('DolifarmStdActivate')).'">';
		print '</form>';
	}
	print '</div>';
} else {
	print '<div class="ok">'.img_picto('', 'fa-check-circle', 'class="pictofixedwidth"').$langs->trans('DolifarmStdAllOk').'</div>';
}
print '<br>';

$states = array(
	'on' => dolGetBadge($langs->trans('DolifarmStdActive'), '', 'status4'),
	'off' => dolGetBadge($langs->trans('DolifarmStdMissing'), '', 'status8'),
	'notinstalled' => dolGetBadge($langs->trans('DolifarmStdNotInstalled'), '', 'status9'),
);
foreach (array('suite' => 'DolifarmStdSuite', 'dolibarr' => 'DolifarmStdDolibarr') as $group => $label) {
	print '<div class="div-table-responsive-no-min">';
	print '<table class="noborder centpercent">';
	print '<tr class="liste_titre"><td>'.$langs->trans($label).' ('.count($check['rows'][$group]).')</td><td>'.$langs->trans('Description').'</td><td class="right">'.$langs->trans('Status').'</td></tr>';
	foreach ($check['rows'][$group] as $row) {
		print '<tr class="oddeven">';
		print '<td class="nowraponall">'.dol_escape_htmltag($row['name']).' <span class="opacitymedium small">'.dol_escape_htmltag($row['class']).'</span></td>';
		print '<td class="opacitymedium small">'.dol_escape_htmltag(dol_string_nohtmltag($row['desc'])).'</td>';
		print '<td class="right nowraponall">'.$states[$row['state']].'</td>';
		print '</tr>';
	}
	print '</table>';
	print '</div><br>';
}

// Other modules enabled: allowed, shown so that the administrator knows the instance is not the standard one
print '<div class="div-table-responsive-no-min">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre"><td>'.$langs->trans('DolifarmStdExtra').' ('.count($check['extra']).')</td></tr>';
print '<tr class="oddeven"><td>';
if ($check['extra']) {
	print '<span class="opacitymedium small">'.$langs->trans('DolifarmStdExtraHelp').'</span><br>';
	print dol_escape_htmltag(implode(', ', $check['extra']));
} else {
	print '<span class="opacitymedium">'.$langs->trans('DolifarmStdNoExtra').'</span>';
}
print '</td></tr>';
print '</table>';
print '</div>';

print dol_get_fiche_end();
llxFooter();
$db->close();
