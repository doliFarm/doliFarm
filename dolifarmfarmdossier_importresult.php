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
 * \file    dolifarmfarmdossier_importresult.php
 * \ingroup dolifarm
 * \brief   Outcome of the import of a farm dossier (audit 02, CAMPO-13): records imported, data to check, what is
 *          still missing with the action to do. The figures of the import are kept in the session right after it;
 *          the checks are computed on the dossier and can be opened again from its card.
 */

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
if (!$res) {
	die("Include of main fails");
}

dol_include_once('/dolifarm/class/dolifarmfarmdossier.class.php');
dol_include_once('/dolifarm/lib/dolifarm_farmdossier.lib.php');
dol_include_once('/dolifarm/lib/dolifarm_access.lib.php');
dol_include_once('/dolifarm/lib/dolifarm_importresult.lib.php');

$langs->loadLangs(array('dolifarm@dolifarm', 'companies', 'other'));

$id = GETPOSTINT('id');

if (!isModEnabled('dolifarm') || !$user->hasRight('dolifarm', 'dolifarmfarmdossier', 'read')) {
	accessforbidden();
}
$object = new DoliFarmFarmDossier($db);
if ($id <= 0 || $object->fetch($id) <= 0) {
	accessforbidden($langs->trans('ErrorRecordNotFound'));
}
$object->fetch_thirdparty();
dolifarmCheckSocAccess($user, $object);

// Figures of the import just done (kept in the session by the list of the dossiers)
$result = $_SESSION['dolifarm_import_result'] ?? null;
if (!is_array($result) || (int) ($result['id'] ?? 0) != $object->id) {
	$result = null;
}


/*
 * View
 */

llxHeader('', $object->ref.' - '.$langs->trans('ImportResultTitle'), '', '', 0, 0, '', '', '', 'mod-dolifarm page-dossier-importresult');

$head = dolifarmfarmdossierPrepareHead($object);
print dol_get_fiche_head($head, 'card', $langs->trans('DoliFarmFarmDossier'), -1, $object->picto);
dolifarmFarmDossierBanner($object);
print '<div class="underbanner clearboth"></div>';
print dol_get_fiche_end();

print load_fiche_titre($langs->trans('ImportResultTitle'), '', 'fa-file-import');
if ($result !== null) {
	print '<div class="opacitymedium marginbottomonly">'.$langs->trans('ImportResultFile', dol_escape_htmltag((string) $result['name']), dol_print_date((int) $result['date'], 'dayhour')).'</div>';

	// Records imported
	print load_fiche_titre($langs->trans('ImportResultImported'), '', 'fa-check');
	print '<div class="div-table-responsive-no-min"><table class="noborder centpercent" id="dolifarm-import-stats">';
	print '<tr class="liste_titre"><th>'.$langs->trans('Type').'</th><th class="right">'.$langs->trans('ImportResultCreated').'</th><th class="right">'.$langs->trans('ImportResultUpdated').'</th></tr>';
	foreach ((array) $result['stats'] as $kind => $n) {
		print '<tr class="oddeven"><td>'.$langs->trans('DossierImportKind_'.$kind).'</td><td class="right">'.((int) $n['created']).'</td><td class="right">'.((int) $n['updated']).'</td></tr>';
	}
	print '</table></div><br>';

	// Data not imported or to check (conflicts with the data already there, sections skipped...)
	if (!empty($result['warnings'])) {
		print load_fiche_titre($langs->trans('ImportResultToCheck', count($result['warnings'])), '', 'fa-exclamation-triangle');
		print '<div class="div-table-responsive-no-min"><table class="noborder centpercent" id="dolifarm-import-warnings">';
		foreach ((array) $result['warnings'] as $msg) {
			print '<tr class="oddeven"><td>'.img_warning('', '', 'pictofixedwidth').dol_escape_htmltag((string) $msg).'</td></tr>';
		}
		print '</table></div><br>';
	}
} else {
	print '<div class="opacitymedium marginbottomonly">'.$langs->trans('ImportResultNoSession').'</div>';
}

// What is still missing, with the action to do
print load_fiche_titre($langs->trans('ImportResultChecks'), '', 'fa-tasks');
print dolifarmImportChecksHtml(dolifarmImportChecks($db, $user, $object));

// Log of the import
if ($result !== null && !empty($result['log'])) {
	print '<br><details><summary class="cursorpointer">'.$langs->trans('DossierImportLog').' ('.count($result['log']).')</summary>';
	print '<div class="div-table-responsive-no-min"><table class="noborder centpercent">';
	foreach ((array) $result['log'] as $msg) {
		print '<tr class="oddeven"><td class="small">'.dol_escape_htmltag((string) $msg).'</td></tr>';
	}
	print '</table></div></details>';
}

print '<div class="tabsAction"><a class="butAction" href="'.dol_buildpath('/dolifarm/dolifarmfarmdossier_card.php', 1).'?id='.$object->id.'">'.$langs->trans('ImportResultOpenDossier').'</a></div>';

llxFooter();
$db->close();
