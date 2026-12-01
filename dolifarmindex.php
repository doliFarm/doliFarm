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
 *  \file       dolifarmindex.php
 *  \ingroup    dolifarm
 *  \brief      Dashboard of doliFarm (top menu, page after the login), by profile (audit 01, DASH-01):
 *              - FARM, one farm: what needs attention today, situation of the farm, supporting information;
 *              - PROFESSIONAL, all the farms the user can see: summary of the portfolio (regular, needs attention,
 *                critical), farms to check with their reasons, filters and pages, situation of the portfolio, supporting
 *                information; a farm opens its FARM view with "Back to the portfolio", which keeps the filters.
 */

// Load Dolibarr environment
$res = 0;
if (!$res && !empty($_SERVER["CONTEXT_DOCUMENT_ROOT"])) {
	$res = @include str_replace("..", "", $_SERVER["CONTEXT_DOCUMENT_ROOT"])."/main.inc.php";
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

require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
dol_include_once('/dolifarm/lib/dolifarm_area.lib.php');
dol_include_once('/dolifarm/lib/dolifarm_dashboard.lib.php');
dol_include_once('/dolifarm/lib/dolifarm_portfolio.lib.php');
dol_include_once('/dolifarm/lib/dolifarm_expiry.lib.php');

$langs->loadLangs(array("dolifarm@dolifarm", "boxes", "errors", "companies"));

if (!isModEnabled('dolifarm')) {
	accessforbidden('Module not enabled');
}

// Farms the user can see, profile of the dashboard
$multifarm = (bool) getDolGlobalInt('DOLIFARM_MULTIFARM');
$sale = ($multifarm ? dolifarmSaleFilterValue() : 0);
$farms = dolifarmAreaFarms($db, $user, $sale);
$profile = dolifarmDashboardProfile($user, $farms);

// Scope: one farm (FARM view) or all the farms (PROFESSIONAL view of the portfolio)
$socid = GETPOSTINT('socid');
if ($socid > 0 && !isset($farms[$socid])) {
	$socid = 0;
}
if (!$multifarm || count($farms) == 1 || ($profile == 'farm' && $socid <= 0)) {
	$socid = (int) array_key_first($farms);
}
$portfolio = ($profile == 'professional' && $socid <= 0);
$scope = ($socid > 0 ? array($socid) : array_keys($farms));
$canread = $user->hasRight('dolifarm', 'dolifarmfarmdossier', 'read');

// Portfolio (phase G6): state of every farm, expiry dates, operations planned; CSV export of the list filtered
$portrows = $portexpiries = array();
$portplanned = array('total' => 0, 'rows' => array(), 'byfarm' => array());
if ($portfolio) {
	$portfoliofilters = dolifarmPortfolioFilters();
	dolifarmDashboardRememberPortfolio(array_merge($portfoliofilters, array('search_sale' => $sale)));
	if ($canread && !empty($farms)) {
		$portrows = dolifarmPortfolioRows($db, $user, $langs, $farms, $portexpiries);
		$portplanned = dolifarmDashboardPlanned($db, $user, $langs, array_keys($farms));
		if (GETPOST('action', 'aZ09') == 'exportcsv') {
			dolifarmPortfolioCsv(dolifarmPortfolioLevelFilter(dolifarmPortfolioFilter($portrows, $portfoliofilters), $portfoliofilters), $langs);
			$db->close();
			exit;
		}
	}
}

// Sections hidden by the user (advanced personalization), saved in a parameter of the user
$selfurl = $_SERVER['PHP_SELF'].'?socid='.((int) $socid).($sale ? '&search_sale='.((int) $sale) : '');
// The dashboard of a farm and the portfolio have their own sections: saving one keeps the choices of the other
$dashcontext = ($portfolio ? 'portfolio' : 'farm');
if (GETPOST('action', 'aZ09') == 'savedashsections') {
	$ctxkeys = array_keys(dolifarmDashboardSections($langs, $dashcontext));
	$show = (GETPOSTISSET('resetdash') ? $ctxkeys : GETPOST('dashshow', 'array:aZ09'));
	$hiddennew = array_merge(array_diff(dolifarmDashboardHidden($user), $ctxkeys), array_diff($ctxkeys, is_array($show) ? $show : array()));
	if (dolifarmDashboardSaveHidden($db, $user, $hiddennew) > 0) {
		setEventMessages($langs->trans(GETPOSTISSET('resetdash') ? 'DashCustomizeResetDone' : 'DashCustomizeSaved'), null, 'mesgs');
	}
	header('Location: '.$selfurl);
	exit;
}
$hidden = dolifarmDashboardHidden($user);
// In the portfolio the codes have the prefix "port" (dolifarmDashboardSections())
$show = function ($code) use ($hidden, $portfolio) {
	return !in_array(($portfolio ? 'port' : '').$code, $hidden, true);
};

/*
 * View
 */

$title = $langs->trans("DoliFarmArea");
llxHeader("", $title, '', '', 0, 0, '', '', '', 'mod-dolifarm page-index');

// Everything in one container: it keeps the page as wide as the screen (css/dolifarm.css)
print dolifarmDashboardThemeCss();
print '<div class="dolifarm-dash">';

$morehtmlright = '';
// PROFESSIONAL on a farm: bar of the navigation between the farms above the title (phase G5), no choice in the header
$farmnav = ($profile == 'professional' && !$portfolio && count($farms) > 1);
if ($farmnav) {
	print dolifarmDashboardFarmNavHtml($farms, $socid, $langs);
}
// Choice of the farm (and of the portfolio for PROFESSIONAL), filter on the sales representative (multi-farm mode)
if (!$farmnav && $multifarm && count($farms) + ($sale ? 1 : 0) > 1) {
	$morehtmlright .= '<form method="GET" action="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'" class="inline-block">';
	$morehtmlright .= dolifarmSaleFilterHtml($sale);
	$morehtmlright .= '<div class="divsearchfield">'.img_picto('', 'company', 'class="pictofixedwidth"');
	$morehtmlright .= '<select name="socid" id="socid" class="flat maxwidth250" onchange="this.form.submit()">';
	if ($profile == 'professional') {
		$morehtmlright .= '<option value="0">'.$langs->trans('DashPortfolioOption', count($farms)).'</option>';
	}
	foreach ($farms as $id => $name) {
		$morehtmlright .= '<option value="'.$id.'"'.($id == $socid ? ' selected' : '').'>'.dol_escape_htmltag($name).'</option>';
	}
	$morehtmlright .= '</select>'.ajax_combobox('socid').'</div>';
	$morehtmlright .= '<input type="submit" class="button small" value="'.dol_escape_htmltag($langs->trans('Refresh')).'">';
	$morehtmlright .= '</form>';
}
// Profile: automatic or chosen by the administrator
$profilelabel = dolifarmDashboardProfiles($langs)[$profile];
$profilehelp = $langs->trans(dolifarmDashboardForcedProfile($user) ? 'DashProfileForcedHelp' : 'DashProfileAutoHelp');
$morehtmlright .= ' <span class="classfortooltip badge badge-secondary" title="'.dol_escape_htmltag($profilehelp).'">'.dol_escape_htmltag($profilelabel).'</span>';
list($customizelink, $customizeform) = dolifarmDashboardCustomizeHtml($hidden, $selfurl, $langs, $dashcontext);
$morehtmlright .= ' '.$customizelink;
$morehtmlright = '<div class="dolifarm-dash-head">'.$morehtmlright.'</div>';

// Title: the farm with its overall state and its facts (FARM view), or the portfolio
$farmheader = null;
if ($canread && $socid > 0 && isset($farms[$socid])) {
	$areas = dolifarmAreaSituation($db, $user, $langs, $scope);
	$farmheader = dolifarmDashboardFarmHeader($db, $user, $langs, $socid, $areas);
	print load_fiche_titre($farmheader['title'], $morehtmlright, dolifarm_get_fa_icon('dolifarm'), 0, '', 'dolifarm-dash-titlefarm');
	print $farmheader['sub'];
} elseif ($portfolio) {
	// Portfolio: overview of the farms, with farms, hectares, campaign, plans in progress, last activity
	print load_fiche_titre($langs->trans('DashNavPortfolio'), $morehtmlright, dolifarm_get_fa_icon('dolifarm'), 0, '', 'dolifarm-dash-titlefarm');
	if ($portrows) {
		print dolifarmPortfolioSubHtml($portrows, $langs);
	}
} else {
	print load_fiche_titre(dol_escape_htmltag($title), $morehtmlright, dolifarm_get_fa_icon('dolifarm'));
}

print $customizeform;

if (empty($farms) && !$sale) {
	print dolifarmNoManagedFarmWarning();
}

if ($canread && !empty($farms)) {
	if (!isset($areas) && !$portfolio) {
		$areas = dolifarmAreaSituation($db, $user, $langs, $scope);
	}
	$scopefarms = ($socid > 0 ? array($socid => $farms[$socid]) : $farms);

	if ($portfolio) {
		// 1. Portfolio: summary, farms to check with their reasons, filters; the order of the list is kept for the arrows
		$portlist = dolifarmPortfolioLevelFilter(dolifarmPortfolioFilter($portrows, $portfoliofilters), $portfoliofilters);
		$filtered = ($sale || $portfoliofilters['search_name'] !== '' || $portfoliofilters['search_province'] || !in_array($portfoliofilters['search_level'], array('', 'toaction'), true) || $portfoliofilters['search_type'] !== ''
			|| $portfoliofilters['search_area'] !== '' || $portfoliofilters['search_reason'] !== '' || $portfoliofilters['search_expiry']);
		dolifarmDashboardRememberPortfolioOrder(array_column($portlist, 'socid'), $filtered);
		print dolifarmPortfolioHtml($portrows, $portfoliofilters, $sale, $langs, 10, $portplanned['byfarm']);

		// Most frequent problems, planned in the next 7 days, next expiry dates, load by technician
		$items = array();
		if ($show('problems')) {
			$items[] = dolifarmPortfolioProblemsHtml($portrows, $portfoliofilters, $sale, $langs);
		}
		if ($show('planned') && isModEnabled('dolitrace')) {
			$items[] = dolifarmDashboardPlannedHtml($portplanned, $farms, $langs);
		}
		if ($show('expiries')) {
			$items[] = dolifarmPortfolioExpiriesHtml($portexpiries, $farms, $portfoliofilters, $sale, $langs);
		}
		if ($show('tech')) {
			$items[] = dolifarmPortfolioTechniciansHtml($portrows, $portplanned['byfarm'], $portfoliofilters, $sale, $langs);
		}
		if ($items) {
			print '<div class="dolifarm-support dolifarm-port-grid">';
			foreach ($items as $html) {
				print '<div class="dolifarm-support-item">'.$html.'</div>';
			}
			print '</div>';
		}

		// Supply chain of all the farms
		if ($show('chain')) {
			dol_include_once('/dolifarm/lib/dolifarm_chain.lib.php');
			print dolifarmChainHtml(dolifarmChainPhases($db, $user, $langs, array_keys($farms), false), $langs, $user, $langs->transnoentities('PortChainTitle'));
		}
	} elseif ($show('attention')) {
		// 1. What needs attention today: expiry dates, anomalies, drafts, things to do (5 rows, the others behind "Show all")
		print dolifarmDashboardAttentionHtml(dolifarmDashboardAttention($db, $user, $langs, $scopefarms, $areas), $scopefarms, $langs, 5);
	}

	// 2. Situation of the farm with the overall state (in the portfolio the map of control of the list takes its place)
	if ($show('situation') && !$portfolio) {
		print dolifarmAreaSituationHtml($areas, $langs->trans($portfolio ? 'DashSectionPortfolio' : 'DashSectionFarm').($socid > 0 ? ': '.$farms[$socid] : ' ('.count($farms).')'), $langs);
	}

	if (!$portfolio) {
		// 3. Supply chain: field, harvest, processing, stock, orders, invoices
		if ($show('chain')) {
			dol_include_once('/dolifarm/lib/dolifarm_chain.lib.php');
			print dolifarmChainHtml(dolifarmChainPhases($db, $user, $langs, $socid, !$multifarm), $langs, $user);
		}
		// 4. Quick actions: the most frequent records, from the field to the sale
		if ($show('quick')) {
			print dolifarmDashboardQuickActionsHtml(dolifarmDashboardQuickActions($user, $langs, $socid));
		}
	}

	// 5. Supporting information: weather, stock and sales, activity of the campaign, production plans
	// A grid of two columns, one on a phone (phase G4); every box is an item of the grid
	print dolifarmDashboardSection($langs->trans('DashSectionSupport'), 'fa-info-circle');
	$items = array();
	// Operations and treatments planned in the next 7 days (in the portfolio they are above, with the problems)
	if ($show('planned') && isModEnabled('dolitrace') && !$portfolio) {
		$items[] = dolifarmDashboardPlannedHtml(dolifarmDashboardPlanned($db, $user, $langs, $scope), $scopefarms, $langs);
	}
	// Weather of the next 48 hours on the plots of the farm (doliField)
	if ($show('weather') && isModEnabled('dolifield') && $user->hasRight('dolifield', 'read')) {
		include_once dol_buildpath('/dolifield/core/boxes/box_dolifield_weather.php', 0);
		if (class_exists('box_dolifield_weather')) {
			$box = new box_dolifield_weather($db, '');
			if ($socid > 0) {
				$box->filters = array('fk_soc' => $socid);
			}
			$box->loadBox(5);
			$items[] = $box->showBox($box->info_box_head, $box->info_box_contents, 1);
		}
	}
	// Stock under the alert, orders to ship, invoices to collect (only when the modules are enabled)
	if ($show('stock')) {
		$items[] = dolifarmDashboardStockBusinessHtml(dolifarmDashboardStockAlerts($db, $user, $scope), (($portfolio || $show('chain')) ? array() : dolifarmDashboardBusiness($db, $user, $langs)), $langs);
	}
	if ($show('activity')) {
		$items[] = dolifarmAreaActivityHtml(dolifarmAreaActivity($db, $user, $langs, $scope), array(), $langs);
	}
	// Production plans in progress with the time elapsed, products planned
	if ($show('plans') && isModEnabled('dolitrace')) {
		$items[] = dolifarmDashboardPlansHtml(dolifarmDashboardPlans($db, $user, $scope), $socid, $langs);
		include_once dol_buildpath('/dolifarm/core/boxes/dolifarmwidgettopplannedproducts.php', 0);
		if (class_exists('dolifarmwidgettopplannedproducts')) {
			$box = new dolifarmwidgettopplannedproducts($db, '');
			$box->loadBox(5);
			$items[] = $box->showBox($box->info_box_head, $box->info_box_contents, 1);
		}
	}
	print '<div class="dolifarm-support">';
	foreach (array_filter($items, 'strlen') as $html) {
		print '<div class="dolifarm-support-item">'.$html.'</div>';
	}
	print '</div>';
}

// External databases: for everybody, the links to the setup only for the administrators
if ($show('external')) {
	print dolifarmAreaExternalHtml(dolifarmAreaExternal($db, $user, $langs), $user, $langs);
}

print '</div>';

llxFooter();
$db->close();
