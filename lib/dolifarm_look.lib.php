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
 * \file    lib/dolifarm_look.lib.php
 * \ingroup dolifarm
 * \brief   Look of the suite, the same of the pages "Contatti": header of a page with the main button, card of the
 *          filters with one search box and chips. Classes df-* of css/dolifarm.css; doliDesk is not needed.
 */

/**
 * Header of a page: title, subtitle, links and main button on the right
 *
 * @param	string		$title		Title, already translated
 * @param	string		$subtitle	Subtitle (HTML), empty for none
 * @param	string[]	$actions	Links and buttons on the right (HTML), the main button last
 * @return	string					HTML
 */
function dolifarmLookHeader($title, $subtitle = '', $actions = array())
{
	$out = '<div class="df-header"><div>';
	$out .= '<h1>'.dol_escape_htmltag($title).'</h1>';
	if ($subtitle !== '') {
		$out .= '<p>'.$subtitle.'</p>';
	}
	$out .= '</div>';
	if ($actions) {
		$out .= '<div class="df-actions">'.implode('', $actions).'</div>';
	}
	$out .= '</div>';
	return $out;
}

/**
 * Main green button of a header
 *
 * @param	string	$label	Label, already translated
 * @param	string	$url	Url
 * @return	string			HTML
 */
function dolifarmLookButton($label, $url)
{
	return '<a class="df-button" href="'.dol_escape_htmltag($url).'">+ '.dol_escape_htmltag($label).'</a>';
}

/**
 * Card of the filters of a list, inside the form of the list: one search box (field search_all of the list) and groups
 * of chips (links that keep the other filters)
 *
 * @param	string	$searchall		Current text of the search
 * @param	string	$label			Label of the search box, already translated
 * @param	string	$placeholder	Example in the search box, already translated
 * @param	array<int,array{label:string,chips:array<int,array{label:string,url:string,on:bool}>}>	$groups	Groups of chips
 * @return	string					HTML
 */
function dolifarmLookListFilters($searchall, $label, $placeholder, $groups = array())
{
	global $langs;

	$out = '<div class="df-card df-filters">';
	$out .= '<label class="df-search">'.dol_escape_htmltag($label);
	$out .= '<span class="df-search-row"><input type="search" name="search_all" value="'.dol_escape_htmltag($searchall).'" placeholder="'.dol_escape_htmltag($placeholder).'">';
	$out .= '<button type="submit" class="df-button df-button-small" name="button_search" value="1">'.$langs->trans('Search').'</button></span></label>';
	if ($groups) {
		$out .= '<div class="df-chips">';
		$first = true;
		foreach ($groups as $group) {
			if (!$first) {
				$out .= '<span class="df-gap"></span>';
			}
			$first = false;
			$out .= '<span class="df-chips-label">'.dol_escape_htmltag($group['label']).'</span>';
			foreach ($group['chips'] as $chip) {
				$out .= '<a class="df-chip'.($chip['on'] ? ' df-on' : '').'" href="'.dol_escape_htmltag($chip['url']).'">'.dol_escape_htmltag($chip['label']).'</a>';
			}
		}
		$out .= '</div>';
	}
	$out .= '</div>';
	return $out;
}

/**
 * Chips of the status of a list: "All" and one chip for each status of the object
 *
 * @param	CommonObject	$object		Object of the list (fields['status']['arrayofkeyval'] and LibStatut())
 * @param	string			$current	Current value of the filter on the status ('' = all)
 * @param	string			$param		Parameters of the list (filters), without the status
 * @param	string			$searchall	Current text of the search, kept by the chips
 * @return	array{label:string,chips:array<int,array{label:string,url:string,on:bool}>}
 */
function dolifarmLookStatusChips($object, $current, $param, $searchall = '')
{
	global $langs;

	$keep = preg_replace('/&search_status(\[\])?=[^&]*/', '', $param);
	if ($searchall !== '') {
		$keep .= '&search_all='.urlencode($searchall);
	}
	$base = $_SERVER['PHP_SELF'].'?search_status=';
	$chips = array(array('label' => $langs->trans('All'), 'url' => $base.$keep, 'on' => ((string) $current === '')));
	foreach (array_keys($object->fields['status']['arrayofkeyval'] ?? array()) as $code) {
		$chips[] = array('label' => strip_tags($object->LibStatut((int) $code, 1)), 'url' => $base.urlencode((string) $code).$keep, 'on' => ((string) $current === (string) $code));
	}
	return array('label' => $langs->trans('Status'), 'chips' => $chips);
}

/**
 * Fields of the search box of a list: the fields of the object among the candidates, the farm (directly or through the
 * production plan), the production plan and the product, with the tables of dolifarmLookSearchJoins()
 *
 * @param	CommonObject	$object		Object of the list
 * @param	string[]		$candidates	Fields of the object to search into, when the object has them
 * @return	array<string,string>		Field => label, for $fieldstosearchall
 */
function dolifarmLookSearchFields($object, $candidates)
{
	$out = array();
	foreach ($candidates as $field) {
		if (isset($object->fields[$field]) && !empty($object->fields[$field]['enabled'])) {
			$out['t.'.$field] = $object->fields[$field]['label'];
		}
	}
	if (isset($object->fields['fk_soc']) || isset($object->fields['fk_cropplan'])) {
		$out['lksoc.nom'] = 'ThirdParty';
	}
	if (isset($object->fields['fk_cropplan'])) {
		$out['lkcp.ref'] = 'DolifarmLookPlan';
	}
	if (isset($object->fields['fk_product'])) {
		$out['lkprod.ref'] = 'DolifarmLookProductRef';
		$out['lkprod.label'] = 'DolifarmLookProductLabel';
	}
	return $out;
}

/**
 * Tables of the fields of dolifarmLookSearchFields(), to add to the FROM of the list (one row each: no duplicates)
 *
 * @param	DoliDB			$db		Database handler
 * @param	CommonObject	$object	Object of the list
 * @return	string					SQL
 */
function dolifarmLookSearchJoins($db, $object)
{
	$sql = '';
	if (isset($object->fields['fk_cropplan'])) {
		$sql .= " LEFT JOIN ".$db->prefix()."dolitrace_cropplan as lkcp ON lkcp.rowid = t.fk_cropplan";
	}
	if (isset($object->fields['fk_soc'])) {
		$sql .= " LEFT JOIN ".$db->prefix()."societe as lksoc ON lksoc.rowid = t.fk_soc";
	} elseif (isset($object->fields['fk_cropplan'])) {
		$sql .= " LEFT JOIN ".$db->prefix()."societe as lksoc ON lksoc.rowid = lkcp.fk_soc";
	}
	if (isset($object->fields['fk_product'])) {
		$sql .= " LEFT JOIN ".$db->prefix()."product as lkprod ON lkprod.rowid = t.fk_product";
	}
	return $sql;
}

/**
 * Label of the search box from the fields searched: "Search by reference, title, farm, ..."
 *
 * @param	array<string,string>	$fieldstosearchall	Field => label
 * @return	string									Label, translated
 */
function dolifarmLookSearchLabel($fieldstosearchall)
{
	global $langs;

	$labels = array();
	foreach ($fieldstosearchall as $label) {
		$labels[dol_strtolower($langs->transnoentitiesnoconv($label))] = 1;
	}
	return $langs->trans('DolifarmLookSearchBy', implode(', ', array_keys($labels)));
}
