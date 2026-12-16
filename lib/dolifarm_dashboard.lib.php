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
	// Title of a zone of the dashboard (Today, Supply chain, Supporting information): the same for all the zones
	$out = '<div class="dolifarm-zone-head"><h2 class="dolifarm-zone-title">'.img_picto('', $picto, 'class="pictofixedwidth"').dol_escape_htmltag($title).'</h2>';
	if ($more !== '') {
		$out .= '<div class="dolifarm-zone-more">'.$more.'</div>';
	}
	return $out.'</div>';
}

/**
 * Line of the state of the farm under the heading: one card for each area (situation), the whole card is the link
 *
 * @param	array<string,array<string,mixed>>	$areas	Result of dolifarmAreaSituation()
 * @param	Translate							$langs	Languages
 * @return	string
 */
function dolifarmDashboardStatusStripHtml($areas, $langs)
{
	if (empty($areas)) {
		return '';
	}
	return '<div class="dolifarm-dash-card dolifarm-status-strip" aria-label="'.dol_escape_htmltag($langs->trans('DashSectionFarm')).'"><div class="dolifarm-area-grid">'.dolifarmAreaCardsHtml($areas, $langs).'</div></div>';
}

/**
 * Heading of the dashboard of one farm (new look, phase G1): name with the overall state, then CUAA, province,
 * campaign, last record of the field notebook and last day of the observed weather (only what is known)
 *
 * @param	DoliDB								$db		Database handler
 * @param	User								$user	User
 * @param	Translate							$langs	Languages
 * @param	int									$socid	Farm
 * @param	array<string,array<string,mixed>>	$areas	Result of dolifarmAreaSituation() for the farm
 * @return	array{title:string,sub:string}		Html of the title and of the line under it
 */
function dolifarmDashboardFarmHeader($db, $user, $langs, $socid, array $areas)
{
	require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
	$soc = new Societe($db);
	$name = '';
	$facts = array();
	if ($soc->fetch($socid) > 0) {
		$name = $soc->name;
		if (trim((string) $soc->idprof4) !== '') {
			$facts[] = $langs->trans('CUAA').' '.dol_escape_htmltag($soc->idprof4);
		}
		if (!empty($soc->state)) {
			$facts[] = dol_escape_htmltag($soc->state);
		}
	}
	$facts[] = $langs->trans('DashCampaign', dol_print_date(dol_now(), '%Y'));

	$p = $db->prefix();
	$today = dol_get_first_hour(dol_now());
	$when = function ($ts) use ($langs, $today) {
		return ($ts >= $today ? $langs->trans('DashTodayAt', dol_print_date($ts, '%H:%M', 'tzuser')) : dol_print_date($ts, 'dayhour', 'tzuser'));
	};
	// Last record of the field notebook: the latest creation among operations, treatments and harvests of the farm
	if (isModEnabled('dolitrace')) {
		$last = 0;
		if ($user->hasRight('dolitrace', 'dolitraceoperation', 'read')) {
			$obj = dolifarmAreaRow($db, "SELECT MAX(COALESCE(o.datec, o.tms)) as d FROM ".$p."dolitrace_operation as o INNER JOIN ".$p."dolitrace_cropplan as c ON c.rowid = o.fk_cropplan WHERE c.fk_soc = ".((int) $socid)." AND o.entity IN (".getEntity('dolitraceoperation').")");
			$last = max($last, ($obj && $obj->d) ? (int) $db->jdate($obj->d) : 0);
		}
		if ($user->hasRight('dolitrace', 'dolitracetreatment', 'read')) {
			$obj = dolifarmAreaRow($db, "SELECT MAX(t.date_creation) as d FROM ".$p."dolitrace_treatment as t WHERE t.fk_soc = ".((int) $socid)." AND t.entity IN (".getEntity('dolitracetreatment').")");
			$last = max($last, ($obj && $obj->d) ? (int) $db->jdate($obj->d) : 0);
		}
		if ($user->hasRight('dolitrace', 'dolitraceharvest', 'read')) {
			$obj = dolifarmAreaRow($db, "SELECT MAX(COALESCE(h.datec, h.tms)) as d FROM ".$p."dolitrace_harvest as h INNER JOIN ".$p."dolitrace_cropplan as c ON c.rowid = h.fk_cropplan WHERE c.fk_soc = ".((int) $socid)." AND h.entity IN (".getEntity('dolitraceharvest').")");
			$last = max($last, ($obj && $obj->d) ? (int) $db->jdate($obj->d) : 0);
		}
		if ($last) {
			$facts[] = $langs->trans('DashLastNotebook', $when($last));
		}
	}
	// Observed weather: last day loaded for the weather points of the plots of the farm
	if (isModEnabled('dolifield') && $user->hasRight('dolifield', 'read')) {
		$obj = dolifarmAreaRow($db, "SELECT MAX(s.data_to) as d FROM ".$p."dolifield_weather_station as s INNER JOIN ".$p."dolifield_weather_plot as wp ON wp.fk_station = s.rowid INNER JOIN ".$p."dolifarm_plot as t ON t.rowid = wp.fk_plot WHERE t.fk_soc = ".((int) $socid)." AND s.status = 1");
		if ($obj && $obj->d) {
			$facts[] = $langs->trans('DashLastWeather', dol_print_date($db->jdate($obj->d), 'day'));
		}
	}

	// No overall state next to the name: the line of the areas under the heading shows the state area by area
	$title = dol_escape_htmltag($name);
	return array('title' => $title, 'sub' => '<div class="dolifarm-dash-sub opacitymedium">'.implode(' · ', $facts).'</div>');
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
	$vars = '.dolifarm-dash, .dolifarm-wg { --dfd-ok: #8fd19e; --dfd-ok-bg: rgba(46, 125, 50, 0.25); --dfd-warn: #f5b971; --dfd-warn-bg: rgba(194, 104, 12, 0.25);'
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
 * Remember the order of the farms of the list of the portfolio (filters and state applied), for the arrows of the
 * dashboard of a farm (phase G5)
 *
 * @param	int[]	$socids		Farms in the order of the list
 * @param	bool	$filtered	A filter of the list is active
 * @return	void
 */
function dolifarmDashboardRememberPortfolioOrder(array $socids, $filtered)
{
	$_SESSION['dolifarm_portfolio_order'] = array('ids' => array_values(array_map('intval', $socids)), 'filtered' => (bool) $filtered);
}

/**
 * Order of the farms for the navigation: the list of the portfolio remembered, when it has the farm; else all the
 * farms in the order of their name
 *
 * @param	array<int,string>	$farms	Farms the user can see: id => name
 * @param	int					$socid	Farm shown
 * @return	array{ids:int[],mode:string}	mode: filtered, portfolio or all
 */
function dolifarmDashboardFarmOrder(array $farms, $socid)
{
	$saved = (isset($_SESSION['dolifarm_portfolio_order']) && is_array($_SESSION['dolifarm_portfolio_order']) ? $_SESSION['dolifarm_portfolio_order'] : array());
	$ids = array_values(array_filter(array_map('intval', $saved['ids'] ?? array()), function ($id) use ($farms) {
		return isset($farms[$id]);
	}));
	if (in_array((int) $socid, $ids, true)) {
		return array('ids' => $ids, 'mode' => (!empty($saved['filtered']) ? 'filtered' : 'portfolio'));
	}
	$all = $farms;
	natcasesort($all);
	return array('ids' => array_map('intval', array_keys($all)), 'mode' => 'all');
}

/**
 * Bar of the navigation between the farms (PROFESSIONAL, dashboard of a farm): back to the portfolio, previous and
 * next farm, choice of the farm with its position, the order used (phase G5)
 *
 * @param	array<int,string>	$farms	Farms the user can see: id => name
 * @param	int					$socid	Farm shown
 * @param	Translate			$langs	Languages
 * @return	string
 */
function dolifarmDashboardFarmNavHtml(array $farms, $socid, $langs)
{
	$order = dolifarmDashboardFarmOrder($farms, $socid);
	$ids = $order['ids'];
	$pos = array_search((int) $socid, $ids, true);
	$n = count($ids);
	$self = dol_buildpath('/dolifarm/dolifarmindex.php', 1);
	$url = function ($id) use ($self) {
		return $self.'?socid='.((int) $id);
	};
	$out = '<nav class="dolifarm-farmnav dolifarm-dash-card" aria-label="'.dol_escape_htmltag($langs->trans('DashNavLabel')).'">';
	$out .= '<a class="dolifarm-farmnav-back" href="'.dol_escape_htmltag(dolifarmDashboardPortfolioUrl()).'">'.img_picto('', 'fa-chevron-left', 'class="pictofixedwidth"').$langs->trans('DashNavPortfolio').'</a>';
	$out .= '<div class="dolifarm-farmnav-move">';
	// Previous and next farm of the list (no arrow at the ends)
	$arrow = function ($index, $picto, $label) use ($ids, $url, $langs) {
		if ($index === null || !isset($ids[$index])) {
			return '<span class="dolifarm-farmnav-arrow disabled" aria-hidden="true">'.img_picto('', $picto).'</span>';
		}
		return '<a class="dolifarm-farmnav-arrow" href="'.dol_escape_htmltag($url($ids[$index])).'" title="'.dol_escape_htmltag($langs->trans($label)).'" aria-label="'.dol_escape_htmltag($langs->trans($label)).'">'.img_picto('', $picto).'</a>';
	};
	$out .= $arrow($pos === false ? null : $pos - 1, 'fa-chevron-left', 'DashNavPrev');
	$out .= '<form method="GET" action="'.dol_escape_htmltag($self).'" class="dolifarm-farmnav-form">';
	$out .= '<label for="dolifarm-farmnav-socid" class="hideonsmartphone sr-only">'.$langs->trans('DashNavChoose').'</label>';
	$out .= '<select name="socid" id="dolifarm-farmnav-socid" class="flat minwidth200 maxwidth300" onchange="this.form.submit()">';
	foreach ($ids as $i => $id) {
		$out .= '<option value="'.$id.'"'.($id == $socid ? ' selected' : '').'>'.dol_escape_htmltag($farms[$id]).'</option>';
	}
	$out .= '</select>'.ajax_combobox('dolifarm-farmnav-socid');
	$out .= '<noscript><input type="submit" class="button small" value="'.dol_escape_htmltag($langs->trans('Go')).'"></noscript>';
	$out .= '</form>';
	$out .= $arrow($pos === false ? null : $pos + 1, 'fa-chevron-right', 'DashNavNext');
	$out .= '<span class="dolifarm-farmnav-pos">'.($pos === false ? '' : $langs->trans('DashNavPosition', $pos + 1, $n)).'</span>';
	$out .= '</div>';
	$modes = array('filtered' => 'DashNavOrderFiltered', 'portfolio' => 'DashNavOrderPortfolio', 'all' => 'DashNavOrderAll');
	$out .= '<span class="dolifarm-farmnav-order opacitymedium">'.$langs->trans($modes[$order['mode']]).'</span>';
	$out .= '</nav>';
	return $out;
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
 * @return	array<int,array{level:string,text:string,link:string,url:string,action:string,date:?int,fk_soc:int,detail?:string,datekind?:string,noexpiry?:int}>
 *          text: title (with ": detail" when there is no detail); datekind: how to show the date (due, done, since, '' none)
 */
function dolifarmDashboardAttention($db, $user, $langs, array $farms, array $areas)
{
	require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
	dol_include_once('/dolifarm/lib/dolifarm_expiry.lib.php');

	$socids = array_keys($farms);
	$one = (count($socids) == 1 ? (int) reset($socids) : 0);
	$rows = array();
	$add = function ($level, $text, $url = '', $action = '', $date = null, $socid = 0, $link = '', array $more = array()) use (&$rows) {
		$rows[] = array_merge(array('level' => $level, 'text' => $text, 'link' => $link, 'url' => $url, 'action' => $action, 'date' => $date, 'fk_soc' => (int) $socid), $more);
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
		$add($level, $langs->trans($def['label']), '', '', $row['date'], $socid, $object->getNomUrl(1), array('datekind' => 'due'));
	}

	// Anomalies: revoked products in stock, movements to regularize, old drafts of the register, weather stations
	foreach (dolifarmAreaAlerts($db, $user, $langs, $socids) as $alert) {
		$add($alert[0], $alert[1], $alert[2], $alert[3]);
	}

	// Processing (module MRP): orders not started, orders without production, lots of harvest waiting
	dol_include_once('/dolifarm/lib/dolifarm_chain.lib.php');
	foreach (dolifarmChainAttention($db, $user, $langs, $socids) as $signal) {
		$add($signal[0], $signal[1], '', '', $signal[3], $one, $signal[2], array('datekind' => 'since'));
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
				// The whole warnings under the title: they are the reason of the row
				$add('warning', $langs->trans('DashTreatmentWarningsTitle'), '', '', $treatment->date_start, $one, $treatment->getNomUrl(1), array('detail' => implode('; ', $warnings), 'datekind' => 'done'));
			}
		}
	}

	// Treatments and fertilizations of the next 3 days with a forecast over the thresholds (doliField)
	if (isModEnabled('dolitrace') && isModEnabled('dolifield') && $user->hasRight('dolitrace', 'dolitracetreatment', 'read')
		&& dol_include_once('/dolitrace/lib/dolitrace_weather.lib.php') && function_exists('dolitraceWeatherPlannedAlerts')) {
		dol_include_once('/dolitrace/class/dolitracetreatment.class.php');
		$langs->load('dolifield@dolifield');
		foreach (dolitraceWeatherPlannedAlerts($db, $socids, 3) as $alert) {
			$treatment = new DoliTraceTreatment($db);
			$treatment->id = $alert['id'];
			$treatment->ref = $alert['ref'];
			$treatment->status = $alert['status'];
			$text = implode('; ', $alert['warnings']);
			if ($alert['window'] !== null) {
				$text .= ' - '.$langs->trans('DashWeatherWindow', dol_print_date($alert['window']['from'], '%a %H:%M', 'tzuserrel').'-'.dol_print_date($alert['window']['to'], 'hour', 'tzuserrel'));
			}
			$when = ($alert['allday'] ? dol_print_date($alert['date'], '%a %d/%m', 'tzuserrel') : dol_print_date($alert['date'], '%a %d/%m %H:%M', 'tzuserrel'));
			// The day of the treatment is in the title: no other date
			$add('warning', $langs->trans('DashWeatherPlanned', $when), '', '', $alert['date'], $alert['fk_soc'], $treatment->getNomUrl(1), array('detail' => $text, 'noexpiry' => 1));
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
 * Symbol of a level of "Needs attention": its shape tells the level, not only its colour (colour blindness)
 *
 * @param	string		$level	error, warning, todo or setup
 * @param	Translate	$langs	Languages
 * @return	string				HTML
 */
function dolifarmDashboardLevelSymbol($level, $langs)
{
	$levels = array(
		'error' => array('fa-exclamation-circle', 'err', 'DashLevelError'),
		'warning' => array('fa-exclamation-triangle', 'warn', 'DashLevelWarning'),
		'todo' => array('fa-pen', 'info', 'DashLevelTodo'),
		'setup' => array('fa-cog', 'na', 'DashLevelSetup'),
	);
	$l = $levels[$level] ?? $levels['todo'];
	return '<span class="fas '.$l[0].' dolifarm-att-symbol '.$l[1].'" role="img" aria-label="'.dol_escape_htmltag($langs->trans($l[2])).'" title="'.dol_escape_htmltag($langs->trans($l[2])).'"></span>';
}

/**
 * Box "Needs attention": the first rows visible, the others behind "Show all"
 *
 * Each row: symbol of the level, title in bold with the object, under it the whole detail, the date said in words and the
 * farm (more farms); the action on the right. Nothing is cut.
 *
 * @param	array<int,array<string,mixed>>	$rows		Result of dolifarmDashboardAttention()
 * @param	array<int,string>				$farms		Farms: id => name (the farm under the title when more than one)
 * @param	Translate						$langs		Languages
 * @param	int								$visible	Rows visible before "Show all"
 * @return	string
 */
function dolifarmDashboardAttentionHtml($rows, $farms, $langs, $visible = 8)
{
	$withfarm = (count($farms) > 1);
	// Counts by level, in the title on one line
	$nb = array('error' => 0, 'warning' => 0, 'todo' => 0);
	foreach ($rows as $row) {
		$level = ($row['level'] == 'setup' ? 'todo' : $row['level']);
		$nb[$level] = ($nb[$level] ?? 0) + 1;
	}
	$title = '<span class="dolifarm-att-title">'.$langs->trans('DashAttentionToday').' <span class="opacitymedium">· '.count($rows).'</span></span>';
	foreach (array('error' => array('err', 'DashCountError'), 'warning' => array('warn', 'DashCountWarning'), 'todo' => array('info', 'DashCountTodo')) as $level => $chip) {
		if ($nb[$level]) {
			$title .= ' <span class="dolifarm-dash-chip '.$chip[0].'">'.dolifarmDashboardLevelSymbol($level, $langs).$langs->trans($chip[1], $nb[$level]).'</span>';
		}
	}
	$out = dolifarmAreaBoxStart($title, 'fa-exclamation-triangle', 3, '', 'dolifarm-att', array('34px', '', '7em'));
	if (empty($rows)) {
		$out .= '<tr class="oddeven"><td colspan="3" class="center">'.img_picto('', 'fa-check-circle', 'class="pictofixedwidth" style="color: #2e7d32"').$langs->trans('DashAttentionNone').'</td></tr>';
		return $out.dolifarmAreaBoxEnd();
	}
	$today = dol_get_first_hour(dol_now());
	$i = 0;
	foreach ($rows as $row) {
		// Title and detail: the detail of the row, else the text after the first colon; no final full stop
		$text = (string) $row['text'];
		$detail = (string) ($row['detail'] ?? '');
		if ($detail === '' && ($pos = strpos($text, ': ')) !== false && $pos <= 90) {
			$detail = substr($text, $pos + 2);
			$text = substr($text, 0, $pos);
		}
		$text = rtrim(trim($text), ' :');
		$detail = rtrim(trim($detail), '.');
		// A detail that is only a number (drafts, ...) is a count next to the title
		$count = '';
		if (preg_match('/^\d+$/', $detail)) {
			$count = ' <span class="badge badge-secondary dolifarm-att-count">'.$detail.'</span>';
			$detail = '';
		}
		// Date in words: due date (with the days left), date of the record, or since when
		$date = '';
		$kind = (string) ($row['datekind'] ?? '');
		if (!empty($row['date']) && $kind !== '') {
			$day = dol_print_date($row['date'], 'day');
			if ($kind == 'due') {
				$days = (int) floor(($row['date'] - $today) / 86400);
				$when = ($days < 0 ? $langs->trans('DashDueOverdue') : lcfirst($days == 0 ? $langs->trans('ExpiryToday') : $langs->trans('ExpiryInDays', $days)));
				$date = '<span class="'.($days < 0 ? 'dolifarm-att-overdue' : '').'">'.$langs->trans('DashDue', $day).' · '.$when.'</span>';
			} elseif ($kind == 'done') {
				$date = $langs->trans('DashDone', $day);
			} else {
				$date = $langs->trans('DashSince', $day);
			}
		}
		$meta = array_filter(array(
			$detail !== '' ? '<span class="dolifarm-att-detail">'.dol_escape_htmltag($detail).'</span>' : '',
			$date,
			($withfarm && $row['fk_soc'] > 0 && isset($farms[$row['fk_soc']])) ? img_picto('', 'company', 'class="pictofixedwidth opacitymedium"').dol_escape_htmltag($farms[$row['fk_soc']]) : '',
		));

		$out .= '<tr class="oddeven dolifarm-att-row'.($i >= $visible ? ' dolifarm-att-more hideobject' : '').'">';
		$out .= '<td class="dolifarm-att-level">'.dolifarmDashboardLevelSymbol((string) $row['level'], $langs).'</td>';
		$out .= '<td class="dolifarm-att-text"><div class="dolifarm-att-head"><strong>'.dol_escape_htmltag($text).'</strong>'.$count.($row['link'] !== '' ? ' <span class="dolifarm-att-object">'.$row['link'].'</span>' : '').'</div>';
		$out .= ($meta ? '<div class="dolifarm-att-meta">'.implode('<span class="dolifarm-att-sep"> · </span>', $meta).'</div>' : '').'</td>';
		// Action: the one of the row, else "Open" on the object of the link
		$url = (string) $row['url'];
		$action = (string) $row['action'];
		if ($url === '' && $row['link'] !== '' && preg_match('/href="([^"]+)"/', $row['link'], $m)) {
			$url = html_entity_decode($m[1], ENT_QUOTES);
			$action = $langs->trans('DashOpen');
		}
		$out .= '<td class="dolifarm-att-action right">'.($url !== '' ? '<a href="'.dol_escape_htmltag($url).'">'.dol_escape_htmltag($action).'</a>' : '').'</td>';
		$out .= '</tr>';
		$i++;
	}
	if (count($rows) > $visible) {
		$out .= '<tr class="oddeven dolifarm-att-toggle"><td colspan="3" class="center"><a href="#" onclick="jQuery(\'.dolifarm-att-more\').removeClass(\'hideobject\'); jQuery(\'.dolifarm-att-toggle\').hide(); return false;">'.$langs->trans('DashAttentionShowAll', count($rows)).'</a></td></tr>';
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
function dolifarmDashboardQuickActionsHtml($actions, $boxed = false)
{
	if (empty($actions)) {
		return '';
	}
	global $langs;
	// Light buttons with their icon, in a grid that wraps (phase G3); in a box next to "Needs attention" (zone Today)
	$out = ($boxed ? dolifarmAreaBoxStart($langs->trans('DashPartQuick'), 'fa-bolt', 1, '', 'dolifarm-quick-box').'<tr class="nohover"><td>' : dolifarmDashboardSection($langs->trans('DashPartQuick'), 'fa-bolt'));
	$out .= '<div class="dolifarm-quick">';
	foreach ($actions as $action) {
		$out .= '<a class="dolifarm-quick-action" href="'.dol_escape_htmltag($action[1]).'">'.img_picto('', $action[2], 'class="pictofixedwidth"').'<span>'.dol_escape_htmltag($action[0]).'</span></a>';
	}
	$out .= '</div>';
	return $out.($boxed ? '</td></tr>'.dolifarmAreaBoxEnd() : '');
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
 * Activities planned in the next days: operations and treatments of the field notebook with a date from today on
 * (future records are allowed and can be validated, decision of 30/11/2026); drafts included, canceled excluded
 *
 * @param	DoliDB		$db		Database handler
 * @param	User		$user	User
 * @param	Translate	$langs	Languages
 * @param	int[]		$socids	Farms
 * @param	int			$days	Days from today
 * @param	int			$max	Rows to return
 * @return	array{total:int,rows:array<int,array{date:int,type:string,ref:string,label:string,plot:string,url:string,draft:bool,fk_soc:int,icon:string}>,byfarm:array<int,int>}
 */
function dolifarmDashboardPlanned($db, $user, $langs, array $socids, $days = 7, $max = 6)
{
	$res = array('total' => 0, 'rows' => array(), 'byfarm' => array());
	if (!isModEnabled('dolitrace') || empty($socids)) {
		return $res;
	}
	$p = $db->prefix();
	$in = dolifarmAreaIn($db, $socids);
	$from = "'".$db->idate(dol_get_first_hour(dol_now()))."'";
	$to = "'".$db->idate(dol_time_plus_duree(dol_get_first_hour(dol_now()), $days + 1, 'd'))."'";
	if ($user->hasRight('dolitrace', 'dolitraceoperation', 'read')) {
		$sql = "SELECT o.rowid, o.ref, o.label, o.fk_operation_type, ot.label as type_label, o.date_op as date, o.status, c.fk_soc, pl.label as plot";
		$sql .= " FROM ".$p."dolitrace_operation as o INNER JOIN ".$p."dolitrace_cropplan as c ON c.rowid = o.fk_cropplan";
		$sql .= " LEFT JOIN ".$p."dolifarm_plot as pl ON pl.rowid = c.fk_plot";
		$sql .= " LEFT JOIN ".$p."dolifarm_c_operation_type as ot ON ot.code = o.fk_operation_type";
		$sql .= " WHERE c.fk_soc IN (".$in.") AND o.entity IN (".getEntity('dolitraceoperation').") AND (o.status IS NULL OR o.status <> 9)";
		$sql .= " AND o.date_op >= ".$from." AND o.date_op < ".$to;
		foreach (dolifarmAreaRows($db, $sql) as $row) {
			$res['rows'][] = array('date' => (int) $db->jdate($row->date), 'type' => $langs->trans('AreaActOperation'), 'ref' => (string) $row->ref,
				'label' => (string) ($row->label ?: ($row->type_label ? $langs->trans((string) $row->type_label) : $row->fk_operation_type)), 'plot' => (string) $row->plot, 'draft' => ((int) $row->status == 0), 'fk_soc' => (int) $row->fk_soc,
				'url' => dol_buildpath('/dolitrace/dolitraceoperation_card.php', 1).'?id='.((int) $row->rowid), 'icon' => dolifarm_get_fa_icon('operation'));
		}
	}
	if ($user->hasRight('dolitrace', 'dolitracetreatment', 'read')) {
		$sql = "SELECT t.rowid, t.ref, t.reason as label, t.date_start as date, t.status, t.fk_soc, pl.label as plot";
		$sql .= " FROM ".$p."dolitrace_treatment as t LEFT JOIN ".$p."dolitrace_cropplan as c ON c.rowid = t.fk_cropplan";
		$sql .= " LEFT JOIN ".$p."dolifarm_plot as pl ON pl.rowid = c.fk_plot";
		$sql .= " WHERE t.fk_soc IN (".$in.") AND t.entity IN (".getEntity('dolitracetreatment').") AND t.status IN (0, 1)";
		$sql .= " AND t.date_start >= ".$from." AND t.date_start < ".$to;
		foreach (dolifarmAreaRows($db, $sql) as $row) {
			$res['rows'][] = array('date' => (int) $db->jdate($row->date), 'type' => $langs->trans('AreaActTreatment'), 'ref' => (string) $row->ref,
				'label' => (string) $row->label, 'plot' => (string) $row->plot, 'draft' => ((int) $row->status == 0), 'fk_soc' => (int) $row->fk_soc,
				'url' => dol_buildpath('/dolitrace/dolitracetreatment_card.php', 1).'?id='.((int) $row->rowid), 'icon' => 'fa-spray-can');
		}
	}
	usort($res['rows'], function ($a, $b) {
		return $a['date'] <=> $b['date'];
	});
	$res['total'] = count($res['rows']);
	foreach ($res['rows'] as $row) {
		$res['byfarm'][$row['fk_soc']] = ($res['byfarm'][$row['fk_soc']] ?? 0) + 1;
	}
	$res['rows'] = array_slice($res['rows'], 0, $max);
	return $res;
}

/**
 * Box "Planned in the next 7 days"
 *
 * @param	array{total:int,rows:array<int,array<string,mixed>>}	$planned	Result of dolifarmDashboardPlanned()
 * @param	array<int,string>										$farms		Farms of the scope: id => name (shown when more than one)
 * @param	Translate												$langs		Languages
 * @return	string
 */
function dolifarmDashboardPlannedHtml($planned, $farms, $langs)
{
	$out = dolifarmAreaBoxStart($langs->trans('DashPlannedTitle', 7).($planned['total'] > count($planned['rows']) ? ' <span class="opacitymedium">('.$planned['total'].')</span>' : ''), 'fa-calendar-alt', 2);
	if (empty($planned['rows'])) {
		$out .= '<tr class="oddeven"><td colspan="2" class="opacitymedium">'.$langs->trans('DashPlannedNone', 7).'</td></tr>';
		return $out.dolifarmAreaBoxEnd();
	}
	foreach ($planned['rows'] as $row) {
		$detail = array_filter(array($row['label'], $row['plot'], (count($farms) > 1 && isset($farms[$row['fk_soc']]) ? $farms[$row['fk_soc']] : '')), 'strlen');
		$text = '<a href="'.dol_escape_htmltag($row['url']).'">'.img_picto('', $row['icon'], 'class="pictofixedwidth"').dol_escape_htmltag($row['type'].' '.dolifarmRefText($row['ref'])).'</a>';
		$text .= ($detail ? ' <span class="opacitymedium">· '.dol_escape_htmltag(implode(' · ', $detail)).'</span>' : '');
		$text .= ($row['draft'] ? ' '.dolGetBadge($langs->trans('Draft'), '', 'status0') : '');
		$out .= '<tr class="oddeven"><td class="nowraponall dolifarm-planned-date">'.dol_print_date($row['date'], '%a %d/%m').'</td>';
		$out .= '<td class="tdoverflowmax300" title="'.dol_escape_htmltag(dol_string_nohtmltag($row['type'].' '.dolifarmRefText($row['ref']).($detail ? ' · '.implode(' · ', $detail) : ''))).'">'.$text.'</td></tr>';
	}
	return $out.dolifarmAreaBoxEnd();
}

/**
 * Production plans in progress with the time elapsed between their start and end dates (decision D1)
 *
 * @param	DoliDB		$db		Database handler
 * @param	User		$user	User
 * @param	int[]		$socids	Farms
 * @param	int			$max	Rows to return
 * @return	array{total:int,rows:array<int,array{id:int,ref:string,label:string,plot:string,pct:?int,end:?int}>}
 */
function dolifarmDashboardPlans($db, $user, array $socids, $max = 5)
{
	$res = array('total' => 0, 'rows' => array());
	if (!isModEnabled('dolitrace') || empty($socids) || !$user->hasRight('dolitrace', 'dolitracecropplan', 'read')) {
		return $res;
	}
	$p = $db->prefix();
	$sql = "SELECT c.rowid, c.ref, c.label, c.date_start, c.date_end, pl.label as plot FROM ".$p."dolitrace_cropplan as c";
	$sql .= " LEFT JOIN ".$p."dolifarm_plot as pl ON pl.rowid = c.fk_plot";
	$sql .= " WHERE c.fk_soc IN (".dolifarmAreaIn($db, $socids).") AND c.entity IN (".getEntity('dolitracecropplan').") AND c.status = 1";
	$sql .= " ORDER BY c.date_end IS NULL, c.date_end ASC, c.rowid DESC";
	$now = dol_now();
	foreach (dolifarmAreaRows($db, $sql) as $row) {
		$start = $row->date_start ? (int) $db->jdate($row->date_start) : 0;
		$end = $row->date_end ? (int) $db->jdate($row->date_end) : 0;
		$pct = ($start && $end > $start) ? (int) round(max(0, min(100, ($now - $start) * 100 / ($end - $start)))) : null;
		$res['rows'][] = array('id' => (int) $row->rowid, 'ref' => (string) $row->ref, 'label' => (string) $row->label, 'plot' => (string) $row->plot, 'pct' => $pct, 'end' => ($end ?: null));
	}
	$res['total'] = count($res['rows']);
	$res['rows'] = array_slice($res['rows'], 0, $max);
	return $res;
}

/**
 * Box "Production plans in progress" with the bar of the time elapsed
 *
 * @param	array{total:int,rows:array<int,array<string,mixed>>}	$plans	Result of dolifarmDashboardPlans()
 * @param	int														$socid	Farm of the dashboard (filter of the list), 0 for all
 * @param	Translate												$langs	Languages
 * @return	string
 */
function dolifarmDashboardPlansHtml($plans, $socid, $langs)
{
	$url = dol_buildpath('/dolitrace/dolitracecropplan_list.php', 1).'?mainmenu=dolifarm&search_status=1'.($socid > 0 ? '&search_fk_soc='.((int) $socid) : '');
	$out = dolifarmAreaBoxStart($langs->trans('DashPlansTitle').' <span class="opacitymedium">('.$plans['total'].')</span>', dolifarm_get_fa_icon('cropplan'), 1, $url);
	if (empty($plans['rows'])) {
		$out .= '<tr class="oddeven"><td class="opacitymedium">'.$langs->trans('BoxNoCurrentPlan').'</td></tr>';
		return $out.dolifarmAreaBoxEnd();
	}
	foreach ($plans['rows'] as $row) {
		$name = '<a href="'.dol_escape_htmltag(dol_buildpath('/dolitrace/dolitracecropplan_card.php', 1).'?id='.$row['id']).'">'.dol_escape_htmltag($row['label'] !== '' ? $row['label'] : dolifarmRefText($row['ref'])).'</a>';
		$name .= ($row['plot'] !== '' ? ' <span class="opacitymedium">· '.dol_escape_htmltag($row['plot']).'</span>' : '');
		if ($row['pct'] === null) {
			$state = '<span class="opacitymedium">'.$langs->trans('DashPlanNoDates').'</span>';
			$bar = '';
		} else {
			$state = '<span class="opacitymedium" title="'.dol_escape_htmltag($langs->trans('DashPlanElapsedHelp')).'">'.$langs->trans('DashPlanElapsed', $row['pct'].'%').'</span>';
			$bar = '<span class="dolifarm-plan-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="'.$row['pct'].'"><span style="width: '.$row['pct'].'%"></span></span>';
		}
		$out .= '<tr class="oddeven"><td><div class="dolifarm-plan-row"><span class="dolifarm-plan-name">'.$name.'</span>'.$state.'</div>'.$bar.'</td></tr>';
	}
	return $out.dolifarmAreaBoxEnd();
}

/**
 * Sections of the dashboard that a user can hide (audit 01, DASH-11: personalization as an advanced option)
 *
 * Sections of the portfolio have their own codes (prefix "port"): hiding one does not hide it in the dashboard of a farm.
 *
 * @param	Translate	$langs		Languages
 * @param	string		$context	'farm' (dashboard of a farm), 'portfolio' (overview of the farms) or 'all'
 * @return	array<string,string>	Code => label
 */
function dolifarmDashboardSections($langs, $context = 'farm')
{
	if ($context == 'all') {
		return array_merge(dolifarmDashboardSections($langs, 'farm'), dolifarmDashboardSections($langs, 'portfolio'));
	}
	if ($context == 'portfolio') {
		return array(
			'portproblems' => $langs->trans('PortProblemsTitle'),
			'portplanned' => $langs->trans('DashPlannedTitle', 7),
			'portexpiries' => $langs->trans('PortExpiriesTitle'),
			'porttech' => $langs->trans('PortTechTitle'),
			'portchain' => $langs->trans('PortChainTitle'),
			'portexternal' => $langs->trans('AreaBoxExternal'),
		);
	}
	return array(
		'attention' => $langs->trans('DashSectionAttention'),
		'quick' => $langs->trans('DashPartQuick'),
		'situation' => $langs->trans('DashSectionFarm'),
		'chain' => $langs->trans('ChainTitle'),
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
	$hidden = array_values(array_intersect(array_keys(dolifarmDashboardSections($langs, 'all')), $hidden));
	return dol_set_user_param($db, $conf, $user, array('DOLIFARM_DASH_HIDDEN' => implode(',', $hidden)));
}

/**
 * Link "Customize" and its form (hidden until the link is clicked)
 *
 * @param	string[]	$hidden	Sections hidden now
 * @param	string		$url	Url of the dashboard (with its parameters)
 * @param	Translate	$langs		Languages
 * @param	string		$context	'farm' or 'portfolio'
 * @return	array{0:string,1:string}	Html of the link, html of the form
 */
function dolifarmDashboardCustomizeHtml(array $hidden, $url, $langs, $context = 'farm')
{
	$sections = dolifarmDashboardSections($langs, $context);
	$hidden = array_values(array_intersect($hidden, array_keys($sections)));
	$link = '<a href="#" class="dolifarm-dash-customize" onclick="jQuery(\'#dolifarm-dash-custom\').toggle(); return false;" title="'.dol_escape_htmltag($langs->trans('DashCustomizeHelp')).'">'.img_picto('', 'fa-sliders-h', 'class="pictofixedwidth"').$langs->trans('DashCustomize').($hidden ? ' ('.count($hidden).')' : '').'</a>';
	$form = '<div id="dolifarm-dash-custom" class="hideobject"><form method="POST" action="'.dol_escape_htmltag($url).'">';
	$form .= '<input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="savedashsections">';
	$form .= dolifarmAreaBoxStart($langs->trans('DashCustomizeTitle'), 'fa-sliders-h', 1);
	$form .= '<tr class="oddeven"><td><span class="opacitymedium">'.$langs->trans('DashCustomizeHelp').'</span><div class="dolifarm-dash-checks">';
	foreach ($sections as $code => $label) {
		$form .= '<label class="nowraponall"><input type="checkbox" name="dashshow[]" value="'.$code.'"'.(in_array($code, $hidden) ? '' : ' checked').'> '.dol_escape_htmltag($label).'</label>';
	}
	$form .= '</div><div class="center"><input type="submit" class="button small" value="'.dol_escape_htmltag($langs->trans('Save')).'"> ';
	$form .= '<input type="submit" class="button small button-cancel" name="resetdash" value="'.dol_escape_htmltag($langs->trans('DashCustomizeReset')).'"></div></td></tr>';
	$form .= dolifarmAreaBoxEnd().'</form></div>';
	return array($link, $form);
}
