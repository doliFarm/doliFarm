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
 * \file    lib/dolifarm_inputs.lib.php
 * \ingroup dolifarm
 * \brief   Technical inputs: tabs shared by the lists of the plant protection products, of the fertilisers and of the
 *          corroborants and by the page of the rules, column and filter of the organic check (only when organic
 *          farming is in use), column of the uses of the label of the plant protection products
 */

dol_include_once('/dolifarm/lib/dolifarm_bio.lib.php');
dol_include_once('/dolifarm/lib/dolifarm_organic.lib.php');

/**
 * Tabs of the technical inputs: plant protection products, fertilisers, corroborants, rules (this one only when
 * organic farming is in use). Each tab is shown only to who can read it.
 *
 * @param	string	$active		Active tab: ppp, fert, corr, norm
 * @return	string				HTML of the tabs (to close with dol_get_fiche_end())
 */
function dolifarmInputsTabs(string $active): string
{
	global $langs, $user;

	$langs->load('dolifarm@dolifarm');
	$menu = 'mainmenu=dolifarm&leftmenu=dolifarminputs';
	$tabs = array();
	if ($user->hasRight('dolifarm', 'dolifarmagrodrug', 'read')) {
		$tabs['ppp'] = array(dol_buildpath('/dolifarm/dolifarmagrodrug_list.php', 1).'?'.$menu, 'InputsTabPpp');
	}
	if ($user->hasRight('dolifarm', 'dolifarmfertilizer', 'read')) {
		$tabs['fert'] = array(dol_buildpath('/dolifarm/dolifarmfertilizer_list.php', 1).'?'.$menu, 'InputsTabFert');
		$tabs['corr'] = array(dol_buildpath('/dolifarm/dolifarmfertilizer_list.php', 1).'?inputkind=corr&'.$menu, 'InputsTabCorr');
	}
	if (dolifarmBioInUse()) {
		$tabs['norm'] = array(dol_buildpath('/dolifarm/dolifarm_inputs.php', 1).'?tab=norm&'.$menu, 'InputsTabNorm');
	}
	$head = array();
	$h = 0;
	foreach ($tabs as $key => $tab) {
		$head[$h][0] = $tab[0];
		$head[$h][1] = $langs->trans($tab[1]);
		$head[$h][2] = $key;
		$h++;
	}
	return dol_get_fiche_head($head, $active, '', -1, '');
}

/**
 * Results of the organic check ticked in the filter of a list
 *
 * @return	string[]	Among yes, verify, no; empty for no filter
 */
function dolifarmInputsBioGetFilter(): array
{
	$values = GETPOST('search_bio', 'array');
	return array_values(array_intersect(array('yes', 'verify', 'no'), is_array($values) ? $values : array()));
}

/**
 * Filter of the lists on the result of the organic check: one checkbox per result, the list is reloaded as soon as a
 * box is ticked or cleared (no box ticked: all the products)
 *
 * @param	string[]	$values		Results ticked
 * @return	string					HTML
 */
function dolifarmInputsBioCheckboxes(array $values): string
{
	global $langs;

	$out = '<div class="divsearchfield dolifarm-biofilter">'.$langs->trans('InputsBioResult').': ';
	foreach (array('yes' => 'OrganicResultYes', 'verify' => 'OrganicResultVerify', 'no' => 'OrganicResultNo') as $key => $label) {
		$out .= '<label class="marginrightonly nowraponall"><input type="checkbox" name="search_bio[]" value="'.$key.'"'.(in_array($key, $values, true) ? ' checked' : '').'> '.dolifarmOrganicBadge($key).'</label> ';
	}
	$out .= '</div>';
	// Reload the list from its first page when a box changes
	$out .= '<script>$(function () { $(".dolifarm-biofilter input[type=checkbox]").on("change", function () { var f = $(this).closest("form"); f.find("input[name=page]").val(""); f.find("input[name=action]").val("list"); f.submit(); }); });</script>';
	return $out;
}

/**
 * Result of the organic check of a product
 *
 * @param	DoliDB	$db		Database handler
 * @param	string	$kind	agrodrug or fertilizer
 * @param	int		$id		Id of the product
 * @return	array{result:string,reasons:string[]}
 */
function dolifarmInputsBioCheck($db, string $kind, int $id): array
{
	$check = ($kind == 'agrodrug' ? dolifarmOrganicAgroDrugCheck($db, $id) : dolifarmOrganicFertilizerCheck($db, $id));
	return array('result' => (string) $check['result'], 'reasons' => (array) $check['reasons']);
}

/**
 * SQL filter of a list on the result of the organic check: the check is computed in PHP (annexes, authorisation,
 * uses), so the ids of the products with that result are selected first
 *
 * @param	DoliDB	$db		Database handler
 * @param	string	$kind	agrodrug or fertilizer
 * @param	string[]	$results	Among yes, verify and no
 * @return	string				SQL to add to the WHERE (" AND t.rowid IN (...)")
 */
function dolifarmInputsBioFilterSql($db, string $kind, array $results): string
{
	$table = ($kind == 'agrodrug' ? 'dolifarm_agrodrug' : 'dolifarm_fertilizer');
	$ids = array();
	$resql = $db->query("SELECT rowid FROM ".$db->prefix().$table." WHERE entity IN (".getEntity($kind == 'agrodrug' ? 'dolifarmagrodrug' : 'dolifarmfertilizer').")");
	while ($resql && ($obj = $db->fetch_object($resql))) {
		if (in_array(dolifarmInputsBioCheck($db, $kind, (int) $obj->rowid)['result'], $results, true)) {
			$ids[] = (int) $obj->rowid;
		}
	}
	return " AND t.rowid IN (".(empty($ids) ? '0' : implode(',', $ids)).")";
}

/**
 * Cell of the result of the organic check: badge and reasons
 *
 * @param	DoliDB	$db		Database handler
 * @param	string	$kind	agrodrug or fertilizer
 * @param	int		$id		Id of the product
 * @return	string			HTML of the content of the cell
 */
function dolifarmInputsBioCell($db, string $kind, int $id): string
{
	$check = dolifarmInputsBioCheck($db, $kind, $id);
	$out = dolifarmOrganicBadge($check['result']);
	if (count($check['reasons'])) {
		$out .= '<br><span class="opacitymedium small">'.dol_escape_htmltag(implode('; ', $check['reasons'])).'</span>';
	}
	return $out;
}

/**
 * Cell of the uses of the label of a plant protection product: their number with the link to the tab Uses, or "to be
 * entered" with a warning (the field register compares each treatment with these uses)
 *
 * @param	DoliDB	$db		Database handler
 * @param	int		$id		Id of the plant protection product
 * @return	string			HTML of the content of the cell
 */
function dolifarmInputsUsesCell($db, int $id): string
{
	global $langs;

	$nb = 0;
	$resql = $db->query("SELECT COUNT(rowid) as nb FROM ".$db->prefix()."dolifarm_agrodrug_use WHERE fk_agrodrug = ".$id);
	if ($resql && ($obj = $db->fetch_object($resql))) {
		$nb = (int) $obj->nb;
	}
	$url = dol_buildpath('/dolifarm/dolifarmagrodrug_uses.php', 1).'?id='.$id;
	if ($nb > 0) {
		return '<a href="'.$url.'" title="'.dol_escape_htmltag($langs->trans('InputsLabelUsesShow')).'"><span class="badge badge-secondary">'.$nb.'</span></a>';
	}
	return '<a href="'.$url.'" class="nowraponall" title="'.dol_escape_htmltag($langs->trans('InputsLabelUsesMissingHelp')).'">'.img_warning('').' '.$langs->trans('InputsLabelUsesMissing').'</a>';
}
