<?php
/* Copyright (C) 2026		Luigi Grillo - doliFarm.com	<info@dolifarm.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */
/**
 *  \file       dolifarm_inputs.php
 *  \ingroup    dolifarm
 *  \brief      Technical inputs: entry of the menu "Technical inputs". The tabs plant protection products, fertilisers
 *              and corroborants are the lists of these objects (lib/dolifarm_inputs.lib.php): this page opens the first
 *              one the user can read, and shows the tab of the rules and of the annexes of Reg. EU 2021/1165 (only when
 *              organic farming is in use).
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
/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var HookManager $hookmanager
 * @var Translate $langs
 * @var User $user
 */

require_once DOL_DOCUMENT_ROOT.'/core/class/html.form.class.php';
dol_include_once('/dolifarm/lib/dolifarm_inputs.lib.php');

$langs->loadLangs(array('dolifarm@dolifarm'));

$tab = GETPOST('tab', 'aZ09');
$menu = 'mainmenu=dolifarm&leftmenu=dolifarminputs';
if ($tab != 'norm' || !dolifarmBioInUse() || (!$user->hasRight('dolifarm', 'dolifarmagrodrug', 'read') && !$user->hasRight('dolifarm', 'dolifarmfertilizer', 'read'))) {
	// Entry "Technical inputs" of the menu (and old links to the tabs): the list asked, or the first one the user can read
	$lists = array(
		'ppp' => array($user->hasRight('dolifarm', 'dolifarmagrodrug', 'read'), '/dolifarm/dolifarmagrodrug_list.php?'.$menu),
		'fert' => array($user->hasRight('dolifarm', 'dolifarmfertilizer', 'read'), '/dolifarm/dolifarmfertilizer_list.php?'.$menu),
		'corr' => array($user->hasRight('dolifarm', 'dolifarmfertilizer', 'read'), '/dolifarm/dolifarmfertilizer_list.php?inputkind=corr&'.$menu),
		'oper' => array($user->hasRight('dolifarm', 'dolifarmoperator', 'read'), '/dolifarm/dolifarmoperator_list.php?mainmenu=dolifarm&leftmenu=dolifarmoperator'),
	);
	if (isset($lists[$tab]) && $lists[$tab][0]) {
		$lists = array($tab => $lists[$tab]);
	}
	foreach ($lists as $list) {
		if ($list[0]) {
			header('Location: '.dol_buildpath($list[1], 1));
			exit;
		}
	}
	accessforbidden();
}


/*
 * View
 */

llxHeader('', $langs->trans('InputsTabNorm'), '', '', 0, 0, '', '', '', 'mod-dolifarm page-inputs');

print dolifarmInputsTabs('norm');

// Rules and sources
$links = array(
	'Reg. (UE) 2018/848' => 'https://eur-lex.europa.eu/legal-content/IT/TXT/?uri=CELEX:32018R0848',
	'Reg. di esecuzione (UE) 2021/1165, testo consolidato al 01/01/2026' => 'https://eur-lex.europa.eu/legal-content/IT/TXT/?uri=CELEX:02021R1165-20260101',
	'Reg. di esecuzione (UE) n. 540/2011 (sostanze attive approvate)' => 'https://eur-lex.europa.eu/legal-content/IT/TXT/?uri=CELEX:32011R0540',
	'D.Lgs. 75/2010 e registro dei fertilizzanti (MASAF)' => 'https://www.masaf.gov.it/flex/cm/pages/ServeBLOB.php/L/IT/IDPagina/17462',
	'Banca dati dei prodotti fitosanitari e corroboranti (SIAN)' => 'https://www.sian.it/mimfFitoPub/home.get',
	'Open data prodotti fitosanitari (Ministero della Salute)' => 'https://www.dati.salute.gov.it/it/dataset/fitosanitari/',
);
print '<span class="opacitymedium">'.$langs->trans('InputsNormHelp').'</span><br><br>';
print '<div class="div-table-responsive-no-min"><table class="noborder centpercent">';
print '<tr class="liste_titre"><td>'.$langs->trans('InputsSources').'</td></tr>';
foreach ($links as $label => $url) {
	print '<tr class="oddeven"><td><a href="'.$url.'" target="_blank" rel="noopener noreferrer">'.dol_escape_htmltag($label).'</a></td></tr>';
}
$syncdate = getDolGlobalInt('DOLIFARM_PPP_SYNC_DATE');
print '<tr class="oddeven"><td>'.$langs->trans('PppSyncDate').': '.($syncdate ? dol_print_date($syncdate, 'dayhour').' ('.dol_escape_htmltag(getDolGlobalString('DOLIFARM_PPP_FILE')).')' : $langs->trans('PppNeverSynced')).'</td></tr>';
print '</table></div>';

$sections = array(1 => 'InputsAnnexSection1', 2 => 'InputsAnnexSection2', 3 => 'InputsAnnexSection3', 4 => 'InputsAnnexSection4', 0 => 'InputsAnnexSection0');
$resql = $db->query("SELECT annex_section, annex_ref, cas, label, conditions, annex_version FROM ".$db->prefix()."dolifarm_organic_substance WHERE active = 1 ORDER BY annex_section = 0, annex_section, position");
print '<br>'.load_fiche_titre($langs->trans('InputsAnnex1'), '', '');
print '<div class="div-table-responsive"><table class="noborder centpercent">';
print '<tr class="liste_titre"><td>'.$langs->trans('InputsAnnexRef').'</td><td>'.$langs->trans('Label').'</td><td>CAS</td><td>'.$langs->trans('OrganicConditions').'</td></tr>';
$current = -1;
while ($resql && ($obj = $db->fetch_object($resql))) {
	if ((int) $obj->annex_section != $current) {
		$current = (int) $obj->annex_section;
		print '<tr class="liste_titre_sel"><td colspan="4">'.$langs->trans($sections[$current]).'</td></tr>';
	}
	print '<tr class="oddeven"><td>'.dol_escape_htmltag((string) $obj->annex_ref).'</td><td>'.dol_escape_htmltag($obj->label).'</td><td class="small">'.dol_escape_htmltag((string) $obj->cas).'</td><td class="small">'.dol_escape_htmltag((string) $obj->conditions).'</td></tr>';
}
print '</table></div>';

$resql = $db->query("SELECT label, conditions FROM ".$db->prefix()."dolifarm_organic_fertilizer WHERE active = 1 ORDER BY position");
print '<br>'.load_fiche_titre($langs->trans('InputsAnnex2'), '', '');
print '<div class="div-table-responsive"><table class="noborder centpercent">';
print '<tr class="liste_titre"><td>'.$langs->trans('Label').'</td><td>'.$langs->trans('OrganicConditions').'</td></tr>';
while ($resql && ($obj = $db->fetch_object($resql))) {
	print '<tr class="oddeven"><td>'.dol_escape_htmltag($obj->label).'</td><td class="small">'.dol_escape_htmltag((string) $obj->conditions).'</td></tr>';
}
print '</table></div>';

print dol_get_fiche_end();

llxFooter();
$db->close();
