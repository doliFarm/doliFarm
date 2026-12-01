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
