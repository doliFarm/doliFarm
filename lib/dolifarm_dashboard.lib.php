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
	$out = dolifarmAreaBoxStart($title, 'fa-exclamation-triangle', $withfarm ? 5 : 4);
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
		$out .= '<td class="width20">'.img_picto($langs->trans($icon[2]), $icon[0], 'class="pictofixedwidth" style="color: '.$icon[1].'"').'</td>';
		$out .= '<td class="tdoverflowmax500">'.dol_escape_htmltag($row['text']).($row['link'] !== '' ? ': '.$row['link'] : '').'</td>';
		if ($withfarm) {
			$out .= '<td class="tdoverflowmax150 opacitymedium">'.($row['fk_soc'] > 0 && isset($farms[$row['fk_soc']]) ? dol_escape_htmltag($farms[$row['fk_soc']]) : '').'</td>';
		}
		$out .= '<td class="nowraponall center">'.($row['date'] ? dol_print_date($row['date'], 'day') : '').'</td>';
		$out .= '<td class="right nowraponall">'.($row['url'] !== '' ? '<a href="'.dol_escape_htmltag($row['url']).'">'.dol_escape_htmltag($row['action']).'</a>' : '').'</td>';
		$out .= '</tr>';
		$i++;
	}
	if (count($rows) > $visible) {
		$out .= '<tr class="oddeven dolifarm-att-toggle"><td colspan="'.($withfarm ? 5 : 4).'" class="center"><a href="#" onclick="jQuery(\'.dolifarm-att-more\').removeClass(\'hideobject\'); jQuery(\'.dolifarm-att-toggle\').hide(); return false;">'.$langs->trans('DashAttentionShowAll', count($rows)).'</a></td></tr>';
	}
	return $out.dolifarmAreaBoxEnd();
}
