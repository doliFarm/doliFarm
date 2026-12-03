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
 * \file    dolifarmagrodrug_catalog.php
 * \ingroup dolifarm
 * \brief   Search in the catalogue of the plant protection products of the Ministry of Health (authorised products only),
 *          to create an agrodrug from the official data. Opened from the button of the list of the agrodrugs; for every
 *          farm, organic or not (the check of annex I of Reg. EU 2021/1165 only when organic farming is in use).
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

require_once DOL_DOCUMENT_ROOT.'/core/class/html.form.class.php';
dol_include_once('/dolifarm/lib/dolifarm_organic.lib.php');
dol_include_once('/dolifarm/lib/dolifarm_bio.lib.php');
dol_include_once('/dolifarm/lib/dolifarm_expiry.lib.php');
dol_include_once('/dolifarm/class/dolifarmpppsync.class.php');

$langs->loadLangs(array('dolifarm@dolifarm'));

if (!isModEnabled('dolifarm') || !$user->hasRight('dolifarm', 'dolifarmagrodrug', 'read')) {
	accessforbidden();
}
$search = trim(GETPOST('search', 'alphanohtml'));
$onlyannex = GETPOSTINT('onlyannex');
$bioinuse = dolifarmBioInUse();
$form = new Form($db);


/*
 * View
 */

$title = $langs->trans('InputsCatalogSearch');
llxHeader('', $title, '', '', 0, 0, '', '', '', 'mod-dolifarm page-agrodrug-catalog');

$linkback = '<a href="'.dol_buildpath('/dolifarm/dolifarmagrodrug_list.php', 1).'?restore_lastsearch_values=1">'.img_picto('', 'fa-arrow-left', 'class="pictofixedwidth"').$langs->trans('BackToList').'</a>';
print load_fiche_titre($title, $linkback, 'fa-landmark');
print '<span class="opacitymedium">'.$langs->trans('InputsCatalogHelp').'</span><br><br>';
$syncdate = getDolGlobalInt('DOLIFARM_PPP_SYNC_DATE');
if (!$syncdate) {
	// Admins get the link to the setup page of the catalogue, the others are told to ask (help segregated by role)
	print info_admin($langs->trans('InputsCatalogNotSynced').($user->admin ? ' <a href="'.dol_buildpath('/dolifarm/admin/ppp.php', 1).'">'.$langs->trans('Setup').'</a>' : ' '.$langs->trans('InputsCatalogAskAdmin')), 0, 0, 'warning');
}

print '<form method="GET" action="'.$_SERVER['PHP_SELF'].'">';
print '<input type="text" name="search" class="minwidth300 maxwidth200onsmartphone" value="'.dol_escape_htmltag($search).'" placeholder="'.dol_escape_htmltag($langs->trans('InputsCatalogSearchHelp')).'"> ';
if ($bioinuse) {
	print '<label><input type="checkbox" name="onlyannex" value="1"'.($onlyannex ? ' checked' : '').'> '.$langs->trans('InputsOnlyAnnex').'</label> ';
}
print '<input type="submit" class="button small" value="'.$langs->trans('Search').'">';
print '</form>';
if (dol_strlen($search) >= 3) {
	$rules = dolifarmOrganicRules($db);
	$existing = array();
	$resql = $db->query("SELECT rowid, reg_number FROM ".$db->prefix()."dolifarm_agrodrug WHERE reg_number IS NOT NULL AND entity IN (".getEntity('dolifarmagrodrug').")");
	while ($resql && ($obj = $db->fetch_object($resql))) {
		$existing[DoliFarmPppSync::regKey($obj->reg_number)] = (int) $obj->rowid;
	}
	$sql = "SELECT reg_key, reg_number, label, holder, activity, substances, admin_status, date_expiry FROM ".$db->prefix()."dolifarm_ppp_catalog";
	$sql .= " WHERE (label LIKE '%".$db->escape($db->escapeforlike($search))."%' OR substances LIKE '%".$db->escape($db->escapeforlike($search))."%' OR reg_key = '".$db->escape(DoliFarmPppSync::regKey($search))."')";
	$sql .= " ORDER BY label";
	$resql = $db->query($sql);
	print '<div class="div-table-responsive"><table class="noborder centpercent dolifarm-inputs">';
	print '<tr class="liste_titre"><td>'.$langs->trans('InputsProduct').'</td><td>'.$langs->trans($bioinuse ? 'OrganicSubstances' : 'Activesubstance').'</td><td>'.$langs->trans('Authexpirationdate').'</td><td></td></tr>';
	$nb = 0;
	while ($resql && ($obj = $db->fetch_object($resql)) && $nb < 100) {
		if (DoliFarmPppSync::statusClass($obj->admin_status) != 'authorized') {
			continue;
		}
		$all = true;
		$cells = array();
		foreach (explode('|', (string) $obj->substances) as $name) {
			$rule = dolifarmOrganicMatch($name, $rules);
			$all = ($all && $rule !== null && (int) $rule->annex_section > 0);
			$cells[] = dol_escape_htmltag(trim($name)).(!$bioinuse ? '' : ' '.($rule ? img_picto($rule->label.((string) $rule->conditions !== '' ? ': '.$rule->conditions : ''), (string) $rule->check_type === '' || $rule->check_type == 'COPPER' ? 'tick' : 'warning') : img_picto($langs->trans('OrganicNotInAnnex'), 'error')));
		}
		if ($onlyannex && !$all) {
			continue;
		}
		$nb++;
		$more = array_filter(array($langs->trans('InputsRegShort').' '.$obj->reg_number, (string) $obj->holder, (string) $obj->activity));
		print '<tr class="oddeven"><td class="minwidth150">'.dol_escape_htmltag($obj->label).'<br><span class="opacitymedium small">'.dol_escape_htmltag(implode(' · ', $more)).'</span></td>';
		print '<td class="small">'.implode('<br>', $cells).'</td><td class="small nowraponall">'.dol_print_date($db->jdate($obj->date_expiry), 'day').dolifarmExpiryBadge($db->jdate($obj->date_expiry)).'</td><td class="right nowraponall">';
		if (isset($existing[$obj->reg_key])) {
			print '<a href="'.dol_buildpath('/dolifarm/dolifarmagrodrug_card.php', 1).'?id='.$existing[$obj->reg_key].'">'.$langs->trans('InputsAlreadyThere').'</a>';
		} elseif ($user->hasRight('dolifarm', 'dolifarmagrodrug', 'write')) {
			print '<a class="button small" href="'.dol_buildpath('/dolifarm/dolifarmagrodrug_card.php', 1).'?action=create&reg_number='.urlencode($obj->reg_number).'&label='.urlencode($obj->label).'">'.$langs->trans('InputsCreateAgroDrug').'</a>';
		}
		print '</td></tr>';
	}
	if ($nb == 0) {
		print '<tr class="oddeven"><td colspan="4"><span class="opacitymedium">'.$langs->trans('NoRecordFound').'</span></td></tr>';
	}
	print '</table></div>';
	if ($nb >= 100) {
		print '<span class="opacitymedium">'.$langs->trans('InputsTooMany').'</span>';
	}
}

llxFooter();
$db->close();
