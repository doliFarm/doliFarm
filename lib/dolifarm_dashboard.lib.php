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
 * \file    dolifarm/lib/dolifarm_dashboard.lib.php
 * \ingroup dolifarm
 * \brief   Profile of the dashboard of doliFarm (audit 01, DASH-01): FARM (one farm: what to do today) or PROFESSIONAL
 *          (portfolio of farms: which farms need attention). The profile is automatic, or chosen for a user by the
 *          administrator (user parameter DOLIFARM_DASHBOARD_PROFILE, doliFarm setup).
 */

/** Name of the user parameter with the profile chosen by the administrator */
const DOLIFARM_DASHBOARD_PARAM = 'DOLIFARM_DASHBOARD_PROFILE';

/**
 * Profiles of the dashboard
 *
 * @param	Translate	$langs	Languages
 * @return	array<string,string>	Code => label
 */
function dolifarmDashboardProfiles($langs)
{
	return array(
		'farm' => $langs->trans('DashProfileFarm'),
		'professional' => $langs->trans('DashProfileProfessional'),
	);
}

/**
 * Profile chosen by the administrator for a user, or '' (automatic)
 *
 * @param	User	$user	User (its parameters are loaded by fetch())
 * @return	string			'farm', 'professional' or ''
 */
function dolifarmDashboardForcedProfile($user)
{
	$value = getDolUserString(DOLIFARM_DASHBOARD_PARAM, '', $user);
	return (in_array($value, array('farm', 'professional'), true) ? $value : '');
}

/**
 * Profile of the dashboard of a user
 *
 * Chosen by the administrator, otherwise automatic: FARM in the single-farm mode or for a user who sees one farm only,
 * PROFESSIONAL for a user who sees more farms in the multi-farm mode.
 *
 * @param	User				$user	User
 * @param	array<int,string>	$farms	Farms the user can see (dolifarmAreaFarms())
 * @return	string						'farm' or 'professional'
 */
function dolifarmDashboardProfile($user, array $farms)
{
	$forced = dolifarmDashboardForcedProfile($user);
	if ($forced) {
		return $forced;
	}
	return ((getDolGlobalInt('DOLIFARM_MULTIFARM') && count($farms) > 1) ? 'professional' : 'farm');
}

/**
 * Save the profile chosen for a user ('' = automatic)
 *
 * @param	DoliDB	$db			Database handler
 * @param	int		$userid		Id of the user
 * @param	string	$profile	'farm', 'professional' or ''
 * @return	int					>0 if OK, <0 if KO
 */
function dolifarmDashboardSetProfile($db, $userid, $profile)
{
	global $conf;

	require_once DOL_DOCUMENT_ROOT.'/user/class/user.class.php';
	require_once DOL_DOCUMENT_ROOT.'/core/lib/functions2.lib.php';
	$tmpuser = new User($db);
	if ($tmpuser->fetch((int) $userid) <= 0) {
		return -1;
	}
	$profile = (in_array($profile, array('farm', 'professional'), true) ? $profile : '');
	return dol_set_user_param($db, $conf, $tmpuser, array(DOLIFARM_DASHBOARD_PARAM => $profile));
}

/**
 * Users with a profile chosen by the administrator
 *
 * @param	DoliDB	$db		Database handler
 * @return	array<int,array{id:int,login:string,name:string,profile:string}>
 */
function dolifarmDashboardForcedUsers($db)
{
	global $conf;

	$rows = array();
	$sql = "SELECT u.rowid, u.login, u.firstname, u.lastname, p.value";
	$sql .= " FROM ".$db->prefix()."user_param as p";
	$sql .= " INNER JOIN ".$db->prefix()."user as u ON u.rowid = p.fk_user";
	$sql .= " WHERE p.param = '".$db->escape(DOLIFARM_DASHBOARD_PARAM)."' AND p.entity = ".((int) $conf->entity);
	$sql .= " ORDER BY u.lastname, u.firstname, u.login";
	$resql = $db->query($sql);
	if (!$resql) {
		dol_syslog(__FUNCTION__.' '.$db->lasterror(), LOG_ERR);
		return $rows;
	}
	while ($obj = $db->fetch_object($resql)) {
		$rows[] = array('id' => (int) $obj->rowid, 'login' => (string) $obj->login, 'name' => trim($obj->firstname.' '.$obj->lastname), 'profile' => (string) $obj->value);
	}
	$db->free($resql);
	return $rows;
}

/**
 * Title of a section of the dashboard
 *
 * @param	string	$title	Title (already translated)
 * @param	string	$picto	Picto
 * @param	string	$more	Html on the right of the title
 * @return	string
 */
function dolifarmDashboardSection($title, $picto, $more = '')
{
	return '<div class="dolifarm-dash-section">'.load_fiche_titre(dol_escape_htmltag($title), $more, $picto, 0, '', 'dolifarm-dash-title').'</div>';
}

/**
 * Colours of the states of the dashboard for the dark mode of Dolibarr (THEME_DARKMODEENABLED: 1 follows the browser,
 * 2 always dark), as the theme does for its own colours. The light colours are in css/dolifarm.css.
 *
 * @return	string	HTML (empty without the dark mode)
 */
function dolifarmDashboardThemeCss()
{
	$mode = getDolGlobalInt('THEME_DARKMODEENABLED');
	if (!$mode) {
		return '';
	}
	$vars = '.dolifarm-dash { --dfd-ok: #8fd19e; --dfd-ok-bg: rgba(46, 125, 50, 0.25); --dfd-warn: #f5b971; --dfd-warn-bg: rgba(194, 104, 12, 0.25);'
		.' --dfd-err: #f19a92; --dfd-err-bg: rgba(180, 35, 24, 0.25); --dfd-info: #93bdf0; --dfd-info-bg: rgba(29, 95, 168, 0.25);'
		.' --dfd-na: #c3cad3; --dfd-na-bg: rgba(154, 165, 177, 0.2); --dfd-dot-ok: #4caf50; --dfd-dot-warn: #f0912c; --dfd-dot-err: #e5534b; --dfd-dot-info: #4390dc; }';
	return '<style>'.($mode == 2 ? $vars : '@media (prefers-color-scheme: dark) { '.$vars.' }').'</style>';
}

/**
 * Remember the view of the portfolio (filters), to come back to it from a farm
 *
 * @param	array<string,mixed>	$params	Parameters of the url of the portfolio
 * @return	void
 */
function dolifarmDashboardRememberPortfolio(array $params)
{
	$_SESSION['dolifarm_portfolio_params'] = array_filter($params, function ($v) {
		return $v !== '' && $v !== 0 && $v !== null;
	});
}

/**
 * Url of the view of the portfolio, with the filters remembered
 *
 * @return	string
 */
function dolifarmDashboardPortfolioUrl()
{
	$params = (isset($_SESSION['dolifarm_portfolio_params']) && is_array($_SESSION['dolifarm_portfolio_params']) ? $_SESSION['dolifarm_portfolio_params'] : array());
	$params['socid'] = 0;
	return dol_buildpath('/dolifarm/dolifarmindex.php', 1).'?'.http_build_query($params);
}

/**
 * What needs attention today (audit 01, DASH-02), the most serious first
 *
 * Expiry dates past or near, anomalies (alerts), drafts and things to do of the field notebook, of the production plans
 * and of the organic registers, records validated with warnings (one farm only), setup to complete.
 *
 * @param	DoliDB								$db		Database handler
 * @param	User								$user	User
 * @param	Translate							$langs	Languages
 * @param	array<int,string>					$farms	Farms of the scope: id => name
 * @param	array<string,array<string,mixed>>	$areas	Result of dolifarmAreaSituation() on the same scope
 * @return	array<int,array{level:string,text:string,link:string,url:string,action:string,date:?int,fk_soc:int}>
 */
function dolifarmDashboardAttention($db, $user, $langs, array $farms, array $areas)
{
	require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
	dol_include_once('/dolifarm/lib/dolifarm_expiry.lib.php');

	$socids = array_keys($farms);
	$one = (count($socids) == 1 ? (int) reset($socids) : 0);
	$rows = array();
	$add = function ($level, $text, $url = '', $action = '', $date = null, $socid = 0, $link = '') use (&$rows) {
		$rows[] = array('level' => $level, 'text' => $text, 'link' => $link, 'url' => $url, 'action' => $action, 'date' => $date, 'fk_soc' => (int) $socid);
	};

	// Expiry dates past or within the days of the setup
	$objects = array();
	foreach (dolifarmExpiryList($db, $user, 0, $one ? array('fk_soc' => $one) : array()) as $row) {
		$def = $row['def'];
		$socid = ($def['element'] == 'societe' ? $row['id'] : $row['fk_soc']);
		if ($socid > 0 && !isset($farms[$socid])) {
			continue;	// Another third party, or a farm out of the scope
		}
		if ($socid <= 0 && $def['element'] == 'societe') {
			continue;
		}
		if (!isset($objects[$def['class']])) {
			if ($def['element'] != 'societe') {
				dol_include_once('/dolifarm/class/'.$def['element'].'.class.php');
			}
			$objects[$def['class']] = new $def['class']($db);
		}
		$object = $objects[$def['class']];
		$object->id = $row['id'];
		$object->ref = $row['ref'];
		$object->label = $row['label'];
		if ($def['element'] == 'societe') {
			$object->name = $object->nom = $row['ref'];
		}
		$level = ($row['state'] == 'overdue' ? 'error' : 'warning');
		$text = $langs->trans($def['label']).($row['state'] == 'overdue' ? ' - '.$langs->trans('DashExpired') : '');
		$add($level, $text, '', '', $row['date'], $socid, $object->getNomUrl(1));
	}

	// Anomalies: revoked products in stock, movements to regularize, old drafts of the register, weather stations
	foreach (dolifarmAreaAlerts($db, $user, $langs, $socids) as $alert) {
		$add($alert[0], $alert[1], $alert[2], $alert[3]);
	}

	// Processing (module MRP): orders not started, orders without production, lots of harvest waiting
	dol_include_once('/dolifarm/lib/dolifarm_chain.lib.php');
	foreach (dolifarmChainAttention($db, $user, $langs, $socids) as $signal) {
		$add($signal[0], $signal[1], '', '', $signal[3], $one, $signal[2]);
	}

	// Records of the register of the treatments validated in the last 60 days with warnings (one farm: they are computed)
	if ($one && isModEnabled('dolitrace') && $user->hasRight('dolitrace', 'dolitracetreatment', 'read')) {
		dol_include_once('/dolitrace/class/dolitracetreatment.class.php');
		$sql = "SELECT t.rowid FROM ".$db->prefix()."dolitrace_treatment as t";
		$sql .= " WHERE t.fk_soc = ".$one." AND t.entity IN (".getEntity('dolitracetreatment').") AND t.status = 1";
		$sql .= " AND t.date_start >= '".$db->idate(dol_time_plus_duree(dol_now(), -60, 'd'))."'";
		$sql .= " ORDER BY t.date_start DESC".$db->plimit(30);
		foreach (dolifarmAreaRows($db, $sql) as $obj) {
			$treatment = new DoliTraceTreatment($db);
			if ($treatment->fetch((int) $obj->rowid) <= 0) {
				continue;
			}
			$warnings = $treatment->getWarnings();
			if (!empty($warnings)) {
				$add('warning', $langs->trans('DashTreatmentWarnings', $treatment->ref, reset($warnings).(count($warnings) > 1 ? ' (+'.(count($warnings) - 1).')' : '')), '', '', $treatment->date_start, $one, $treatment->getNomUrl(1));
			}
		}
	}

	// Things to do and setup to complete of the areas
	foreach ($areas as $area) {
		foreach ($area['work'] as $item) {
			$add('todo', $item[0], $item[1], $item[2]);
		}
	}
	foreach ($areas as $area) {
		foreach ($area['config'] as $item) {
			$add('setup', $item[0], $item[1], $item[2]);
		}
	}

	$rank = array('error' => 0, 'warning' => 1, 'todo' => 2, 'setup' => 3);
	usort($rows, function ($a, $b) use ($rank) {
		$r = ($rank[$a['level']] ?? 9) <=> ($rank[$b['level']] ?? 9);
		if ($r) {
			return $r;
		}
		if ($a['date'] === null || $b['date'] === null) {
			return ($a['date'] === null) <=> ($b['date'] === null);
		}
		return $a['date'] <=> $b['date'];
	});
	return $rows;
}

/**
 * Box "Needs attention": the first rows visible, the others behind "Show all"
 *
 * @param	array<int,array<string,mixed>>	$rows		Result of dolifarmDashboardAttention()
 * @param	array<int,string>				$farms		Farms: id => name (a column of the farm when more than one)
 * @param	Translate						$langs		Languages
 * @param	int								$visible	Rows visible before "Show all"
 * @return	string
 */
function dolifarmDashboardAttentionHtml($rows, $farms, $langs, $visible = 8)
{
	$withfarm = (count($farms) > 1);
	$nberror = 0;
	foreach ($rows as $row) {
		$nberror += ($row['level'] == 'error' ? 1 : 0);
	}
	$title = $langs->trans('DashSectionAttention').' ('.count($rows).')'.($nberror ? ' '.dolGetBadge($langs->trans('AreaAlertNbErrors', $nberror), '', 'danger') : '');
	$cols = array('32px', '', ($withfarm ? '18%' : null), '7.5em', '9em');
	$out = dolifarmAreaBoxStart($title, 'fa-exclamation-triangle', $withfarm ? 5 : 4, '', 'dolifarm-att', array_values(array_filter($cols, 'is_string')));
	if (empty($rows)) {
		$out .= '<tr class="oddeven"><td colspan="'.($withfarm ? 5 : 4).'" class="center">'.img_picto('', 'fa-check-circle', 'class="pictofixedwidth" style="color: #2e7d32"').$langs->trans('DashAttentionNone').'</td></tr>';
		return $out.dolifarmAreaBoxEnd();
	}
	$icons = array(
		'error' => array('fa-times-circle', '#c62828', 'DashLevelError'),
		'warning' => array('fa-exclamation-circle', '#ef6c00', 'DashLevelWarning'),
		'todo' => array('fa-hand-point-right', '#1565c0', 'DashLevelTodo'),
		'setup' => array('fa-tools', '#757575', 'DashLevelSetup'),
	);
	$i = 0;
	foreach ($rows as $row) {
		$icon = $icons[$row['level']] ?? $icons['todo'];
		$out .= '<tr class="oddeven'.($i >= $visible ? ' dolifarm-att-more hideobject' : '').'">';
		$out .= '<td>'.img_picto($langs->trans($icon[2]), $icon[0], 'class="pictofixedwidth" style="color: '.$icon[1].'"').'</td>';
		$full = $row['text'].($row['link'] !== '' ? ': '.dol_string_nohtmltag($row['link']) : '');
		$out .= '<td title="'.dol_escape_htmltag($full).'">'.dol_escape_htmltag($row['text']).($row['link'] !== '' ? ': '.$row['link'] : '').'</td>';
		if ($withfarm) {
			$out .= '<td class="opacitymedium">'.($row['fk_soc'] > 0 && isset($farms[$row['fk_soc']]) ? dol_escape_htmltag($farms[$row['fk_soc']]) : '').'</td>';
		}
		$out .= '<td class="center">'.($row['date'] ? dol_print_date($row['date'], 'day') : '').'</td>';
		$out .= '<td class="right">'.($row['url'] !== '' ? '<a href="'.dol_escape_htmltag($row['url']).'">'.dol_escape_htmltag($row['action']).'</a>' : '').'</td>';
		$out .= '</tr>';
		$i++;
	}
	if (count($rows) > $visible) {
		$out .= '<tr class="oddeven dolifarm-att-toggle"><td colspan="'.($withfarm ? 5 : 4).'" class="center"><a href="#" onclick="jQuery(\'.dolifarm-att-more\').removeClass(\'hideobject\'); jQuery(\'.dolifarm-att-toggle\').hide(); return false;">'.$langs->trans('DashAttentionShowAll', count($rows)).'</a></td></tr>';
	}
	return $out.dolifarmAreaBoxEnd();
}

/**
 * Quick actions of the FARM dashboard (audit 01, DASH-09): only those allowed to the user, with their module enabled
 *
 * @param	User		$user	User
 * @param	Translate	$langs	Languages
 * @param	int			$socid	Farm of the dashboard (proposed in the new records that have it)
 * @return	array<int,array{0:string,1:string,2:string}>	Label, url, picto
 */
function dolifarmDashboardQuickActions($user, $langs, $socid)
{
	$actions = array();
	if (isModEnabled('dolitrace')) {
		if ($user->hasRight('dolitrace', 'dolitraceoperation', 'write')) {
			$actions[] = array($langs->trans('QuickOperation'), dol_buildpath('/dolitrace/dolitraceoperation_card.php', 1).'?action=create&mainmenu=dolifarm', dolifarm_get_fa_icon('operation'));
		}
		if ($user->hasRight('dolitrace', 'dolitracetreatment', 'write')) {
			$actions[] = array($langs->trans('QuickTreatment'), dol_buildpath('/dolitrace/dolitracetreatment_card.php', 1).'?action=create&mainmenu=dolifarm'.($socid > 0 ? '&fk_soc='.((int) $socid) : ''), 'fa-spray-can');
		}
		if ($user->hasRight('dolitrace', 'dolitraceharvest', 'write')) {
			$actions[] = array($langs->trans('QuickHarvest'), dol_buildpath('/dolitrace/dolitraceharvest_card.php', 1).'?action=create&mainmenu=dolifarm', dolifarm_get_fa_icon('harvest'));
		}
	}
	if (isModEnabled('mrp') && $user->hasRight('mrp', 'write')) {
		$actions[] = array($langs->trans('QuickTransformation'), DOL_URL_ROOT.'/mrp/mo_card.php?action=create', 'fa-industry');
	}
	if (isModEnabled('stock') && $user->hasRight('stock', 'mouvement', 'creer')) {
		$actions[] = array($langs->trans('QuickStockMove'), DOL_URL_ROOT.'/product/stock/massstockmove.php', 'fa-boxes');
	}
	if (isModEnabled('order') && $user->hasRight('commande', 'creer')) {
		$actions[] = array($langs->trans('QuickOrder'), DOL_URL_ROOT.'/commande/card.php?action=create', 'order');
	}
	if (isModEnabled('invoice') && $user->hasRight('facture', 'creer')) {
		$actions[] = array($langs->trans('QuickInvoice'), DOL_URL_ROOT.'/compta/facture/card.php?action=create', 'bill');
	}
	if (isModEnabled('dolitrace') && $user->hasRight('dolitrace', 'dolitracepwa', 'use')) {
		$actions[] = array($langs->trans('QuickFieldApp'), dol_buildpath('/dolitrace/dolitrace_pwa.php', 1), 'fa-mobile-alt');
	}
	return $actions;
}

/**
 * Bar of the quick actions
 *
 * @param	array<int,array{0:string,1:string,2:string}>	$actions	Result of dolifarmDashboardQuickActions()
 * @return	string
 */
function dolifarmDashboardQuickActionsHtml($actions)
{
	if (empty($actions)) {
		return '';
	}
	$out = '<div class="dolifarm-quick">';
	foreach ($actions as $action) {
		$out .= '<a class="button small dolifarm-quick-action" href="'.dol_escape_htmltag($action[1]).'">'.img_picto('', $action[2], 'class="pictofixedwidth"').dol_escape_htmltag($action[0]).'</a>';
	}
	$out .= '</div>';
	return $out;
}

/**
 * Products under their stock alert in the warehouses of the farms (the warehouses of their dossiers; all the
 * warehouses when the farms have none)
 *
 * @param	DoliDB		$db		Database handler
 * @param	User		$user	User
 * @param	int[]		$socids	Farms
 * @param	int			$max	Rows to return
 * @return	array{total:int,rows:array<int,array{id:int,ref:string,label:string,stock:float,alert:float}>}
 */
function dolifarmDashboardStockAlerts($db, $user, array $socids, $max = 5)
{
	$res = array('total' => 0, 'rows' => array());
	if (!isModEnabled('stock') || !$user->hasRight('stock', 'lire') || !$user->hasRight('produit', 'lire') || empty($socids)) {
		return $res;
	}
	$p = $db->prefix();
	$warehouses = dolifarmDashboardWarehouses($db, $socids);
	if ($warehouses !== null && empty($warehouses)) {
		return $res;	// Farms of a portfolio without warehouses: the stock of the installation is not theirs
	}
	$sql = "SELECT pr.rowid, pr.ref, pr.label, pr.seuil_stock_alerte as alert, SUM(COALESCE(ps.reel, 0)) as stock";
	$sql .= " FROM ".$p."product as pr";
	$sql .= " LEFT JOIN ".$p."product_stock as ps ON ps.fk_product = pr.rowid".($warehouses ? " AND ps.fk_entrepot IN (".implode(',', $warehouses).")" : "");
	$sql .= " WHERE pr.entity IN (".getEntity('product').") AND pr.fk_product_type = 0 AND pr.tosell + pr.tobuy > 0 AND pr.seuil_stock_alerte > 0";
	$sql .= " GROUP BY pr.rowid, pr.ref, pr.label, pr.seuil_stock_alerte";
	$sql .= " HAVING SUM(COALESCE(ps.reel, 0)) < pr.seuil_stock_alerte";
	$sql .= " ORDER BY SUM(COALESCE(ps.reel, 0)) / pr.seuil_stock_alerte, pr.ref";
	foreach (dolifarmAreaRows($db, $sql) as $obj) {
		$res['total']++;
		if (count($res['rows']) < $max) {
			$res['rows'][] = array('id' => (int) $obj->rowid, 'ref' => (string) $obj->ref, 'label' => (string) $obj->label, 'stock' => (float) $obj->stock, 'alert' => (float) $obj->alert);
		}
	}
	return $res;
}

/**
 * Warehouses of the farm dossiers of the farms
 *
 * @param	DoliDB		$db			Database handler
 * @param	int[]		$socids		Farms
 * @return	?int[]					Ids of the warehouses; null = all the warehouses (single farm without warehouses in
 *									the dossier: the stock of the installation is the stock of the farm)
 */
function dolifarmDashboardWarehouses($db, array $socids)
{
	$warehouses = array();
	if (!empty($socids)) {
		$sql = "SELECT d.fk_warehouse_inputs, d.fk_warehouse_products FROM ".$db->prefix()."dolifarm_farmdossier as d";
		$sql .= " WHERE d.fk_soc IN (".dolifarmAreaIn($db, $socids).") AND d.entity IN (".getEntity('dolifarmfarmdossier').") AND d.status IN (0, 1)";
		foreach (dolifarmAreaRows($db, $sql) as $obj) {
			foreach (array($obj->fk_warehouse_inputs, $obj->fk_warehouse_products) as $id) {
				if ((int) $id > 0) {
					$warehouses[(int) $id] = (int) $id;
				}
			}
		}
	}
	if (empty($warehouses) && !getDolGlobalInt('DOLIFARM_MULTIFARM')) {
		return null;
	}
	return array_values($warehouses);
}

/**
 * Commercial and accounting figures useful to a farm: orders to ship, unpaid and late invoices
 *
 * Only in the single-farm mode: there the sales of the installation are the sales of the farm (in a portfolio they are
 * the sales of the firm that manages the farms).
 *
 * @param	DoliDB		$db		Database handler
 * @param	User		$user	User
 * @param	Translate	$langs	Languages
 * @return	array<int,array{0:string,1:string,2:string}>	Label, value, url
 */
function dolifarmDashboardBusiness($db, $user, $langs)
{
	$rows = array();
	if (getDolGlobalInt('DOLIFARM_MULTIFARM')) {
		return $rows;
	}
	$p = $db->prefix();
	if (isModEnabled('order') && $user->hasRight('commande', 'lire')) {
		$obj = dolifarmAreaRow($db, "SELECT COUNT(c.rowid) as nb, SUM(c.total_ht) as amount FROM ".$p."commande as c WHERE c.entity IN (".getEntity('commande').") AND c.fk_statut IN (1, 2)".dolifarmBusinessSocFilter($user, 'c.fk_soc'));
		if ((int) ($obj->nb ?? 0) > 0) {
			$rows[] = array($langs->trans('BusinessOrdersToShip'), $langs->transnoentities('BusinessCountAmount', (int) $obj->nb, price((float) $obj->amount, 0, $langs, 0, 0, 0, getDolCurrency())), DOL_URL_ROOT.'/commande/list.php?search_status=-2');
		}
	}
	if (isModEnabled('invoice') && $user->hasRight('facture', 'lire')) {
		$sql = "SELECT COUNT(f.rowid) as nb, SUM(f.total_ttc) as amount, SUM(CASE WHEN f.date_lim_reglement < '".$db->idate(dol_get_first_hour(dol_now()))."' THEN 1 ELSE 0 END) as late";
		$sql .= " FROM ".$p."facture as f WHERE f.entity IN (".getEntity('invoice').") AND f.fk_statut = 1 AND f.paye = 0 AND f.type IN (0, 1, 3)".dolifarmBusinessSocFilter($user, 'f.fk_soc');
		$obj = dolifarmAreaRow($db, $sql);
		if ((int) ($obj->nb ?? 0) > 0) {
			$rows[] = array($langs->trans('BusinessInvoicesUnpaid'), $langs->transnoentities('BusinessCountAmount', (int) $obj->nb, price((float) $obj->amount, 0, $langs, 0, 0, 0, getDolCurrency())), DOL_URL_ROOT.'/compta/facture/list.php?search_status=1');
		}
		if ((int) ($obj->late ?? 0) > 0) {
			$rows[] = array($langs->trans('BusinessInvoicesLate'), (string) ((int) $obj->late), DOL_URL_ROOT.'/compta/facture/list.php?search_status=1&sortfield=f.date_lim_reglement&sortorder=ASC');
		}
	}
	return $rows;
}

/**
 * Restriction of the sales figures for the users who see only their third parties
 *
 * @param	User	$user	User
 * @param	string	$field	Field of the third party
 * @return	string			SQL, '' when the user sees all the third parties
 */
function dolifarmBusinessSocFilter($user, $field)
{
	global $db;

	if ($user->socid > 0) {
		return " AND ".$field." = ".((int) $user->socid);
	}
	if (!$user->hasRight('societe', 'client', 'voir')) {
		return " AND ".$field." IN (SELECT sc.fk_soc FROM ".$db->prefix()."societe_commerciaux as sc WHERE sc.fk_user = ".((int) $user->id).")";
	}
	return '';
}

/**
 * Box "Stock and sales": products under the stock alert, orders to ship, invoices to collect
 *
 * @param	array{total:int,rows:array<int,array<string,mixed>>}	$stock		Result of dolifarmDashboardStockAlerts()
 * @param	array<int,array{0:string,1:string,2:string}>			$business	Result of dolifarmDashboardBusiness()
 * @param	Translate												$langs		Languages
 * @return	string													'' when there is nothing to show
 */
function dolifarmDashboardStockBusinessHtml($stock, $business, $langs)
{
	if (empty($stock['total']) && empty($business)) {
		return '';
	}
	$out = dolifarmAreaBoxStart($langs->trans('BoxStockSales'), 'fa-boxes', 3);
	if (!empty($stock['total'])) {
		$out .= '<tr class="liste_titre"><td colspan="2">'.$langs->trans('StockUnderAlert', $stock['total']).'</td><td class="right"><a href="'.DOL_URL_ROOT.'/product/reassort.php?search_toolowstock=1">'.$langs->trans('AreaSee').'</a></td></tr>';
		foreach ($stock['rows'] as $row) {
			$out .= '<tr class="oddeven"><td class="tdoverflowmax150"><a href="'.DOL_URL_ROOT.'/product/stock/product.php?id='.((int) $row['id']).'">'.img_picto('', 'product', 'class="pictofixedwidth"').dol_escape_htmltag($row['ref']).'</a></td>';
			$out .= '<td class="tdoverflowmax150 opacitymedium" title="'.dol_escape_htmltag($row['label']).'">'.dol_escape_htmltag($row['label']).'</td>';
			$out .= '<td class="right nowraponall"><span class="error">'.price($row['stock'], 0, $langs, 0, 0, 2).'</span> / '.price($row['alert'], 0, $langs, 0, 0, 2).'</td></tr>';
		}
	}
	if (!empty($business)) {
		$out .= '<tr class="liste_titre"><td colspan="3">'.$langs->trans('BusinessTitle').'</td></tr>';
		foreach ($business as $row) {
			$out .= '<tr class="oddeven"><td colspan="2"><a href="'.dol_escape_htmltag($row[2]).'">'.dol_escape_htmltag($row[0]).'</a></td><td class="right nowraponall">'.$row[1].'</td></tr>';
		}
	}
	return $out.dolifarmAreaBoxEnd();
}

/**
 * Sections of the dashboard that a user can hide (audit 01, DASH-11: personalization as an advanced option)
 *
 * @param	Translate	$langs	Languages
 * @return	array<string,string>	Code => label
 */
function dolifarmDashboardSections($langs)
{
	return array(
		'attention' => $langs->trans('DashSectionAttention'),
		'situation' => $langs->trans('DashSectionFarm'),
		'chain' => $langs->trans('ChainTitle'),
		'quick' => $langs->trans('DashPartQuick'),
		'weather' => $langs->trans('DashPartWeather'),
		'activity' => $langs->trans('AreaBoxActivity'),
		'stock' => $langs->trans('BoxStockSales'),
		'plans' => $langs->trans('AreaPlansArea'),
		'external' => $langs->trans('AreaBoxExternal'),
	);
}

/**
 * Sections hidden by the user
 *
 * @param	User	$user	User
 * @return	string[]
 */
function dolifarmDashboardHidden($user)
{
	$value = getDolUserString('DOLIFARM_DASH_HIDDEN', '', $user);
	return ($value === '' ? array() : explode(',', $value));
}

/**
 * Save the sections hidden by the user (empty: the default dashboard)
 *
 * @param	DoliDB		$db		Database handler
 * @param	User		$user	User
 * @param	string[]	$hidden	Codes of the sections to hide
 * @return	int					>0 if OK, <0 if KO
 */
function dolifarmDashboardSaveHidden($db, $user, array $hidden)
{
	global $conf, $langs;

	require_once DOL_DOCUMENT_ROOT.'/core/lib/functions2.lib.php';
	$hidden = array_values(array_intersect(array_keys(dolifarmDashboardSections($langs)), $hidden));
	return dol_set_user_param($db, $conf, $user, array('DOLIFARM_DASH_HIDDEN' => implode(',', $hidden)));
}

/**
 * Link "Customize" and its form (hidden until the link is clicked)
 *
 * @param	string[]	$hidden	Sections hidden now
 * @param	string		$url	Url of the dashboard (with its parameters)
 * @param	Translate	$langs	Languages
 * @return	array{0:string,1:string}	Html of the link, html of the form
 */
function dolifarmDashboardCustomizeHtml(array $hidden, $url, $langs)
{
	$link = '<a href="#" class="dolifarm-dash-customize" onclick="jQuery(\'#dolifarm-dash-custom\').toggle(); return false;" title="'.dol_escape_htmltag($langs->trans('DashCustomizeHelp')).'">'.img_picto('', 'fa-sliders-h', 'class="pictofixedwidth"').$langs->trans('DashCustomize').($hidden ? ' ('.count($hidden).')' : '').'</a>';
	$form = '<div id="dolifarm-dash-custom" class="hideobject"><form method="POST" action="'.dol_escape_htmltag($url).'">';
	$form .= '<input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="savedashsections">';
	$form .= dolifarmAreaBoxStart($langs->trans('DashCustomizeTitle'), 'fa-sliders-h', 1);
	$form .= '<tr class="oddeven"><td><span class="opacitymedium">'.$langs->trans('DashCustomizeHelp').'</span><div class="dolifarm-dash-checks">';
	foreach (dolifarmDashboardSections($langs) as $code => $label) {
		$form .= '<label class="nowraponall"><input type="checkbox" name="dashshow[]" value="'.$code.'"'.(in_array($code, $hidden) ? '' : ' checked').'> '.dol_escape_htmltag($label).'</label>';
	}
	$form .= '</div><div class="center"><input type="submit" class="button small" value="'.dol_escape_htmltag($langs->trans('Save')).'"> ';
	$form .= '<input type="submit" class="button small button-cancel" name="resetdash" value="'.dol_escape_htmltag($langs->trans('DashCustomizeReset')).'"></div></td></tr>';
	$form .= dolifarmAreaBoxEnd().'</form></div>';
	return array($link, $form);
}
