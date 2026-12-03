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
 * \file    dolifarmfarmdossier_import.php
 * \ingroup dolifarm
 * \brief   Import of a farm dossier (XML of doliFarm or PDF of the SIAN validation sheet): choice of the file, preview
 *          (nothing saved), confirmation, then the page of the outcome. Opened from the button next to "New" of the list
 *          of the dossiers and from the box of the card of a dossier (id = the dossier to go back to).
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

require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
dol_include_once('/dolifarm/class/dolifarmfarmdossier.class.php');
dol_include_once('/dolifarm/lib/dolifarm_farmdossier.lib.php');
dol_include_once('/dolifarm/lib/dolifarm_access.lib.php');

$langs->loadLangs(array('dolifarm@dolifarm', 'other'));

$action = GETPOST('action', 'aZ09');
$id = GETPOSTINT('id');

if (!isModEnabled('dolifarm') || $user->socid > 0 || !$user->hasRight('dolifarm', 'dolifarmfarmdossier', 'write')) {
	accessforbidden();
}
// Dossier to go back to (card of a dossier)
$dossier = null;
if ($id > 0) {
	$dossier = new DoliFarmFarmDossier($db);
	if ($dossier->fetch($id) <= 0) {
		accessforbidden($langs->trans('ErrorRecordNotFound'));
	}
	dolifarmCheckSocAccess($user, $dossier);
}
$backurl = ($dossier !== null ? dol_buildpath('/dolifarm/dolifarmfarmdossier_card.php', 1).'?id='.$dossier->id : dol_buildpath('/dolifarm/dolifarmfarmdossier_list.php', 1));


/*
 * Actions
 */

// 1) import_xml: the file is kept in the temp dir and imported in dry run (preview, nothing saved)
// 2) confirm_import_xml: the same file is imported for real, then the page of the outcome
$importpreview = null;
$importdir = $conf->dolifarm->dir_temp;
$importprefix = 'fascicolo_import_'.((int) $user->id).'_';
if (in_array($action, array('import_xml', 'confirm_import_xml', 'cancel_import_xml'), true)) {
	dol_include_once('/dolifarm/class/dolifarmimporter.class.php');
	if (!file_exists($importdir)) {
		dol_mkdir($importdir);
	}
}
if ($action == 'import_xml') {
	if (empty($_FILES['file_import']['name']) || !empty($_FILES['file_import']['error'])) {
		setEventMessages($langs->trans("ErrorFileNotUploaded"), null, 'errors');
	} else {
		// Only one pending preview per user
		foreach (dol_dir_list($importdir, 'files', 0, '^'.preg_quote($importprefix, '/')) as $old) {
			dol_delete_file($old['fullname'], 0, 0, 0, null, false, 0);
		}
		$importkey = bin2hex(random_bytes(8));
		$importext = (strtolower(pathinfo($_FILES['file_import']['name'], PATHINFO_EXTENSION)) == 'pdf') ? 'pdf' : 'xml';
		$importfile = $importdir.'/'.$importprefix.$importkey.'.'.$importext;
		$resmove = dol_move_uploaded_file($_FILES['file_import']['tmp_name'], $importfile, 1, 0, $_FILES['file_import']['error']);
		if (is_numeric($resmove) && $resmove > 0) {
			$importer = new DoliFarmImporter($db, $user);
			$importname = dol_sanitizeFileName($_FILES['file_import']['name']);
			if ($importer->importFromFile($importfile, true, $importname) < 0) {
				setEventMessages($langs->trans("DossierImportError").': '.$importer->error, $importer->errors, 'errors');
				dol_delete_file($importfile, 0, 0, 0, null, false, 0);
			} else {
				$importpreview = array('key' => $importkey, 'ext' => $importext, 'name' => $importname, 'importer' => $importer);
			}
		} else {
			setEventMessages($langs->trans("ErrorFailedToSaveFile"), null, 'errors');
		}
	}
	$action = '';
}
if ($action == 'confirm_import_xml') {
	$importkey = GETPOST('importkey', 'aZ09');
	$importext = (GETPOST('importext', 'aZ09') == 'pdf') ? 'pdf' : 'xml';
	$importfile = $importdir.'/'.$importprefix.$importkey.'.'.$importext;
	if (!preg_match('/^[0-9a-f]{16}$/', $importkey) || !is_file($importfile)) {
		setEventMessages($langs->trans("DossierImportFileExpired"), null, 'errors');
	} else {
		$importer = new DoliFarmImporter($db, $user);
		$res = $importer->importFromFile($importfile, false, dol_sanitizeFileName(GETPOST('importname', 'alphanohtml')));
		dol_delete_file($importfile, 0, 0, 0, null, false, 0);
		if ($res > 0) {
			// Outcome page (audit 02, CAMPO-13): figures, data to check, what is still missing
			$_SESSION['dolifarm_import_result'] = array('id' => (int) $res, 'name' => dol_sanitizeFileName(GETPOST('importname', 'alphanohtml')), 'date' => dol_now(),
				'stats' => $importer->stats, 'warnings' => $importer->warnings, 'log' => $importer->output_log);
			setEventMessages($langs->trans("DossierImportDone", $res), null, 'mesgs');
			header('Location: '.dol_buildpath('/dolifarm/dolifarmfarmdossier_importresult.php', 1).'?id='.((int) $res));
			exit;
		}
		setEventMessages($langs->trans("DossierImportError").': '.$importer->error, $importer->errors, 'errors');
	}
	$action = '';
}
if ($action == 'cancel_import_xml') {
	foreach (dol_dir_list($importdir, 'files', 0, '^'.preg_quote($importprefix, '/')) as $old) {
		dol_delete_file($old['fullname'], 0, 0, 0, null, false, 0);
	}
	header('Location: '.$backurl);
	exit;
}


/*
 * View
 */

$form = new Form($db);
$title = $langs->trans('DossierImportXml');
llxHeader('', $title, '', '', 0, 0, '', '', '', 'mod-dolifarm page-dossier-import');

$linkback = '<a href="'.dol_escape_htmltag($backurl).'">'.img_picto('', 'fa-arrow-left', 'class="pictofixedwidth"').$langs->trans($dossier !== null ? 'GoBack' : 'BackToList').'</a>';
print load_fiche_titre($title, $linkback, 'fa-file-import');
if ($dossier !== null) {
	print '<div class="opacitymedium marginbottomonly">'.$langs->trans('DoliFarmFarmDossier').': '.$dossier->getNomUrl(1).'</div>';
}

if ($importpreview !== null) {
	// Preview of the import: summary, warnings, details, confirmation
	$importer = $importpreview['importer'];
	print '<div class="div-table-responsive-no-min">';
	print '<table class="noborder centpercent">';
	print '<tr class="liste_titre"><td colspan="2">'.$langs->trans('DossierImportPreview').' - '.dol_escape_htmltag($importpreview['name']).'</td></tr>';
	print '<tr class="oddeven"><td colspan="2"><span class="opacitymedium">'.$langs->trans('DossierImportPreviewHelp').'</span></td></tr>';
	foreach ($importer->stats as $kind => $n) {
		print '<tr class="oddeven"><td class="titlefield">'.$langs->trans('DossierImportKind_'.$kind).'</td>';
		print '<td>'.$langs->trans('DossierImportCreatedUpdated', $n['created'], $n['updated']).'</td></tr>';
	}
	if ($importer->warnings) {
		print '<tr class="liste_titre"><td colspan="2">'.img_warning().' '.$langs->trans('DossierImportWarnings').'</td></tr>';
		foreach ($importer->warnings as $msg) {
			print '<tr class="oddeven"><td colspan="2">'.dol_escape_htmltag($msg).'</td></tr>';
		}
	}
	print '<tr class="liste_titre"><td colspan="2">'.$langs->trans('DossierImportLog').'</td></tr>';
	foreach ($importer->output_log as $msg) {
		print '<tr class="oddeven"><td colspan="2">'.dol_escape_htmltag($msg).'</td></tr>';
	}
	print '</table>';
	print '</div>';
	print '<form action="'.$_SERVER["PHP_SELF"].'" method="post" class="center margintoponly">';
	print '<input type="hidden" name="token" value="'.newToken().'">';
	print '<input type="hidden" name="id" value="'.((int) $id).'">';
	print '<input type="hidden" name="importkey" value="'.dol_escape_htmltag($importpreview['key']).'">';
	print '<input type="hidden" name="importname" value="'.dol_escape_htmltag($importpreview['name']).'">';
	print '<input type="hidden" name="importext" value="'.dol_escape_htmltag($importpreview['ext']).'">';
	print '<button type="submit" class="button button-save" name="action" value="confirm_import_xml">'.$langs->trans('DossierImportConfirm').'</button> ';
	print '<button type="submit" class="button button-cancel" name="action" value="cancel_import_xml">'.$langs->trans('Cancel').'</button>';
	print '</form>';
} else {
	print dolifarmDossierImportForm($id, false);
}

llxFooter();
$db->close();
