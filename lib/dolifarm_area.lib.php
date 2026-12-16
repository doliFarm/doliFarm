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
 * \file    dolifarm/lib/dolifarm_area.lib.php
 * \ingroup dolifarm
 * \brief   Dashboard of the area of doliFarm (dolifarmindex.php, docs/dashboard_progetto.md): situation of the three
 *          areas of the work (Farm dossier, Field notebook, Field data), setup to complete, alerts, activity of the
 *          campaign, farms, state of the external databases. Every box is computed on a scope: one farm or all the
 *          farms the user can see, with one query for each data.
 */

dol_include_once('/dolifarm/lib/dolifarm_farm.lib.php');
dol_include_once('/dolifarm/lib/dolifarm_access.lib.php');
dol_include_once('/dolifarm/lib/dolifarm_expiry.lib.php');
dol_include_once('/dolifarm/lib/dolifarm_landuse.lib.php');
dol_include_once('/dolifarm/lib/dolifarm_start.lib.php');
dol_include_once('/dolifarm/lib/dolifarm_icons.lib.php');

/**
 * Days after which a draft treatment is late: the record must be written within 30 days (Reg. (EU) 2023/564)
 */
const DOLIFARM_AREA_DRAFT_TREATMENT_DAYS = 30;

/**
 * Url of the page of the records to check of doliTrace (doliTrace 1.8.0, audit 02 CAMPO-11) with the drafts of a kind
 * and of a farm, or the url given when the installed doliTrace has not that page
 *
 * @param	string	$fallback	Url to use without the page
 * @param	string	$kind		operation, harvest, treatment, or '' for all
 * @param	int		$socid		Farm, 0 for all
 * @param	string	$state		Filter of the state of the page (drafts, validatedwarn...)
 * @return	string
 */
function dolifarmAreaReviewUrl($fallback, $kind = '', $socid = 0, $state = 'drafts')
{
	if (!isModEnabled('dolitrace') || !file_exists(dol_buildpath('/dolitrace/dolitrace_review.php', 0))) {
		return $fallback;
	}
	$q = array_filter(array('socid' => (int) $socid, 'kind' => $kind, 'state' => $state));
	return dol_buildpath('/dolitrace/dolitrace_review.php', 1).'?mainmenu=dolifarm&leftmenu=dolitrace&'.http_build_query($q);
}

/**
 * Managed farms the user can see, by name
 *
 * @param	DoliDB	$db		Database handler
 * @param	User	$user	User
 * @param	int		$sale	Filter on the sales representative (dolifarmSaleFilterValue()), 0 for none
 * @return	array<int,string>	Id of the third party => name
 */
function dolifarmAreaFarms($db, $user, $sale = 0)
{
	$farms = array();
	$ids = dolifarmManagedFarmIds();
	$visible = dolifarmSocVisibleIds($user);
	if ($visible !== null) {
		$ids = array_intersect($ids, $visible);
	}
	if (!empty($user->socid)) {
		$ids = array_intersect($ids, array((int) $user->socid));
	}
	if (empty($ids)) {
		return $farms;
	}
	$sql = "SELECT s.rowid, s.nom FROM ".$db->prefix()."societe as s";
	$sql .= " WHERE s.rowid IN (".$db->sanitize(implode(',', array_map('intval', $ids))).") AND s.entity IN (".getEntity('societe').")";
	$sql .= dolifarmSqlSaleFilter($sale, 's.rowid');
	$sql .= " ORDER BY s.nom ASC";
	foreach (dolifarmAreaRows($db, $sql) as $obj) {
		$farms[(int) $obj->rowid] = (string) $obj->nom;
	}
	return $farms;
}

/**
 * Rows of a query, or an empty array (error logged)
 *
 * @param	DoliDB	$db		Database handler
 * @param	string	$sql	Query
 * @return	array<int,object>
 */
function dolifarmAreaRows($db, $sql)
{
	$rows = array();
	$resql = $db->query($sql);
	if (!$resql) {
		dol_syslog('dolifarmAreaRows '.$db->lasterror(), LOG_ERR);
		return $rows;
	}
	while ($obj = $db->fetch_object($resql)) {
		$rows[] = $obj;
	}
	$db->free($resql);
	return $rows;
}

/**
 * First row of a query, or null
 *
 * @param	DoliDB	$db		Database handler
 * @param	string	$sql	Query
 * @return	?object
 */
function dolifarmAreaRow($db, $sql)
{
	$rows = dolifarmAreaRows($db, $sql);
	return $rows[0] ?? null;
}

/**
 * List of farms for SQL
 *
 * @param	DoliDB	$db		Database handler
 * @param	int[]	$socids	Farms
 * @return	string			"1,2,3", "0" when empty
 */
function dolifarmAreaIn($db, array $socids)
{
	$socids = array_filter(array_map('intval', $socids));
	return empty($socids) ? '0' : $db->sanitize(implode(',', $socids));
}

/**
 * Situation of the areas of the work: farm dossier, field notebook, field data, organic registers, production plans
 *
 * Each area has 'title', 'icon', 'url', 'state' (done, warn, todo, na), 'facts' (texts), 'config' (setup to complete)
 * and 'work' (things to do), as lists of array(text, url, label of the link).
 *
 * @param	DoliDB		$db			Database handler
 * @param	User		$user		User
 * @param	Translate	$langs		Languages
 * @param	int[]		$socids		Farms of the scope
 * @param	bool		$withsetup	True to add the required steps of "Help me" still to do (not for one row of the farms)
 * @return	array<string,array<string,mixed>>	Keys dossier, notebook, field, bio, plans (order of the audit 01 of the dashboard)
 */
function dolifarmAreaSituation($db, $user, $langs, array $socids, $withsetup = true)
{
	$langs->loadLangs(isModEnabled('dolitrace') ? array('dolifarm@dolifarm', 'dolitrace@dolitrace') : array('dolifarm@dolifarm'));
	$p = $db->prefix();
	$year = (int) dol_print_date(dol_now(), '%Y');
	$in = dolifarmAreaIn($db, $socids);
	$admin = !empty($user->admin);

	// Required steps of "Help me" still to do (they already follow the role of the user)
	$setup = array('dossier' => array(), 'notebook' => array());
	if ($withsetup) {
		foreach (dolifarmStartSteps($db, $user) as $step) {
			if (!$step['optional'] && !$step['done']) {
				$setup[$step['group'] == 'Notebook' ? 'notebook' : 'dossier'][] = array($langs->trans($step['label']), $step['url'], $langs->trans('StartDo'));
			}
		}
	}
	$areas = array();

	// Farm dossier
	$area = array(
		'title' => $langs->trans(getDolGlobalInt('DOLIFARM_MULTIFARM') ? 'DoliFarmFarmDossiers' : 'DoliFarmFarmDossierMenu'),
		'icon' => dolifarm_get_fa_icon('farmdossier'), 'url' => dol_buildpath('/dolifarm/dolifarmfarmdossier_list.php', 1),
		'facts' => array(), 'config' => $setup['dossier'], 'work' => array(),
	);
	$obj = dolifarmAreaRow($db, "SELECT COUNT(DISTINCT d.fk_soc) as farms FROM ".$p."dolifarm_farmdossier as d WHERE d.fk_soc IN (".$in.") AND d.entity IN (".getEntity('dolifarmfarmdossier').") AND d.status IN (0, 1)");
	$withdossier = $obj ? (int) $obj->farms : 0;
	$obj = dolifarmAreaRow($db, "SELECT COUNT(d.rowid) as nb FROM ".$p."dolifarm_farmdossier as d WHERE d.fk_soc IN (".$in.") AND d.entity IN (".getEntity('dolifarmfarmdossier').") AND d.status IN (0, 1) AND (d.fk_warehouse_inputs IS NULL OR d.fk_warehouse_inputs <= 0 OR d.fk_warehouse_products IS NULL OR d.fk_warehouse_products <= 0)");
	$nowarehouse = (isModEnabled('stock') && $obj) ? (int) $obj->nb : 0;
	$obj = dolifarmAreaRow($db, "SELECT COUNT(t.rowid) as nb, SUM(t.size_total) as size FROM ".$p."dolifarm_plot as t WHERE t.fk_soc IN (".$in.") AND t.entity IN (".getEntity('dolifarmplot').") AND t.status IN (0, 1)");
	$nbplots = $obj ? (int) $obj->nb : 0;
	if (count($socids) > 1) {
		$area['facts'][] = $langs->trans('AreaFarmsDossiers', count($socids), $withdossier);
	}
	$area['facts'][] = $langs->trans('AreaPlots', $nbplots, price((float) ($obj->size ?? 0), 0, $langs, 0, 0, 2));
	if (count($socids) > $withdossier) {
		$area['config'][] = array($langs->trans('AreaFarmsWithoutDossier', count($socids) - $withdossier), dol_buildpath('/dolifarm/dolifarmfarmdossier_import.php', 1), $langs->trans('AreaImportDossier'));
	}
	if ($nowarehouse > 0) {
		$area['config'][] = array($langs->trans('AreaDossiersWithoutWarehouse', $nowarehouse), dol_buildpath('/dolifarm/dolifarmfarmdossier_list.php', 1), $langs->trans('AreaSee'));
	}
	// Land uses of the graphic plans without a crop: the import creates no production plan for them
	if (isModEnabled('dolitrace')) {
		$codes = array();
		$sql = "SELECT DISTINCT t.land_use_code FROM ".$p."dolifarm_dossierpcg as t";
		$sql .= " LEFT JOIN ".$p."dolifarm_c_landuse as c ON c.code = t.land_use_code";
		$sql .= " WHERE t.fk_soc IN (".$in.") AND t.entity IN (".getEntity('dolifarmfarmdossier').")";
		$sql .= " AND (c.rowid IS NULL OR (c.active = 1 AND (c.crop_ref IS NULL OR c.crop_ref = '')))";
		foreach (dolifarmAreaRows($db, $sql) as $row) {
			$code = trim((string) $row->land_use_code);
			if ($code !== '' && $code !== '000' && !in_array($code, dolifarmLandUseNonSau(), true)) {
				$codes[] = $code;
			}
		}
		if (!empty($codes)) {
			sort($codes);
			if ($admin) {
				$area['config'][] = array($langs->trans('AreaLandUseUnlinked', implode(', ', $codes)), DOL_URL_ROOT.'/admin/dict.php?mainmenu=home', $langs->trans('AreaLinkLandUses'));
			} else {
				$area['config'][] = array($langs->trans('AreaLandUseUnlinked', implode(', ', $codes)).' '.$langs->trans('AreaAskAdmin'), '', '');
			}
		}
	}
	$area['state'] = (empty($socids) || $withdossier == 0 ? 'todo' : (empty($area['config']) ? 'done' : 'warn'));
	$areas['dossier'] = $area;

	// Field notebook: operations, register of the treatments, harvests of the year and their drafts
	$area = array(
		'title' => $langs->trans('AreaNotebook'), 'icon' => dolifarm_get_fa_icon('dolitrace'),
		'url' => dol_buildpath('/dolitrace/dolitraceindex.php', 1), 'facts' => array(), 'config' => array(), 'work' => array(), 'state' => 'na',
	);
	$plansarea = array(
		'title' => $langs->trans('AreaPlansArea'), 'icon' => dolifarm_get_fa_icon('cropplan'),
		'url' => dol_buildpath('/dolitrace/dolitracecropplan_list.php', 1).'?mainmenu=dolifarm'.(count($socids) == 1 ? '&search_fk_soc='.((int) reset($socids)) : ''),
		'facts' => array(), 'config' => array(), 'work' => array(), 'state' => 'na',
	);
	$yearstart = "'".$db->idate(dol_mktime(0, 0, 0, 1, 1, $year))."'";
	if (!isModEnabled('dolitrace')) {
		$area['facts'][] = $langs->trans('AreaModuleOff', 'doliTrace');
		$area['url'] = '';
		$plansarea['facts'][] = $langs->trans('AreaModuleOff', 'doliTrace');
		$plansarea['url'] = '';
	} else {
		// Production plans of the year
		if (!$user->hasRight('dolitrace', 'dolitracecropplan', 'read')) {
			$plansarea['facts'][] = $langs->trans('AreaNoPermission');
			$plansarea['url'] = '';
		} else {
			$plansarea['config'] = $setup['notebook'];
			$plans = array(0 => 0, 1 => 0, 2 => 0);
			$sql = "SELECT t.status, COUNT(t.rowid) as nb FROM ".$p."dolitrace_cropplan as t";
			$sql .= " WHERE t.fk_soc IN (".$in.") AND t.entity IN (".getEntity('dolitracecropplan').") AND t.season = ".$year." GROUP BY t.status";
			foreach (dolifarmAreaRows($db, $sql) as $row) {
				$plans[(int) $row->status] = (int) $row->nb;
			}
			$obj = dolifarmAreaRow($db, "SELECT COUNT(DISTINCT t.fk_soc) as farms FROM ".$p."dolitrace_cropplan as t WHERE t.fk_soc IN (".$in.") AND t.entity IN (".getEntity('dolitracecropplan').") AND t.season = ".$year." AND t.status IN (0, 1, 2)");
			$farmswithplans = $obj ? (int) $obj->farms : 0;
			$plansarea['facts'][] = $langs->trans('AreaPlans', $year, $plans[0], $plans[1], $plans[2]);
			$listurl = $plansarea['url'];
			if ($withdossier > $farmswithplans) {
				$plansarea['work'][] = array(count($socids) == 1 ? $langs->trans('AreaNoPlans', $year) : $langs->trans('AreaFarmsWithoutPlans', $year, $withdossier - $farmswithplans), $listurl, $langs->trans(count($socids) == 1 ? 'AreaCreatePlans' : 'AreaSee'));
			}
			if ($plans[0] > 0) {
				$plansarea['work'][] = array($langs->trans('AreaDraftPlans', $plans[0]), $listurl.'&search_status=0', $langs->trans('AreaStart'));
			}
			$plansarea['state'] = ($plans[0] + $plans[1] + $plans[2] == 0 ? 'todo' : (empty($plansarea['config']) && empty($plansarea['work']) ? 'done' : 'warn'));
		}

		// Records of the year and drafts to complete
		$counts = array();
		$readany = false;
		if ($user->hasRight('dolitrace', 'dolitraceoperation', 'read')) {
			$readany = true;
			$obj = dolifarmAreaRow($db, "SELECT COUNT(o.rowid) as nb, SUM(CASE WHEN o.status = 0 THEN 1 ELSE 0 END) as draft FROM ".$p."dolitrace_operation as o INNER JOIN ".$p."dolitrace_cropplan as c ON c.rowid = o.fk_cropplan WHERE c.fk_soc IN (".$in.") AND o.entity IN (".getEntity('dolitraceoperation').") AND (o.date_op >= ".$yearstart." OR o.status = 0)");
			$counts[] = $langs->trans('AreaNbOperations', (int) ($obj->nb ?? 0));
			if ((int) ($obj->draft ?? 0) > 0) {
				$area['work'][] = array($langs->trans('AreaDraftOperations', (int) $obj->draft), dolifarmAreaReviewUrl(dol_buildpath('/dolitrace/dolitraceoperation_list.php', 1).'?mainmenu=dolifarm&search_status=0', 'operation', count($socids) == 1 ? (int) reset($socids) : 0), $langs->trans('AreaComplete'));
			}
		}
		if ($user->hasRight('dolitrace', 'dolitracetreatment', 'read')) {
			$readany = true;
			$obj = dolifarmAreaRow($db, "SELECT COUNT(t.rowid) as nb, SUM(CASE WHEN t.status = 0 THEN 1 ELSE 0 END) as draft FROM ".$p."dolitrace_treatment as t WHERE t.fk_soc IN (".$in.") AND t.entity IN (".getEntity('dolitracetreatment').") AND t.status <> 9 AND (t.date_start >= ".$yearstart." OR t.status = 0)");
			$counts[] = $langs->trans('AreaNbTreatments', (int) ($obj->nb ?? 0));
			if ((int) ($obj->draft ?? 0) > 0) {
				$area['work'][] = array($langs->trans('AreaDraftTreatments', (int) $obj->draft), dolifarmAreaReviewUrl(dol_buildpath('/dolitrace/dolitracetreatment_list.php', 1).'?mainmenu=dolifarm&search_status=0'.(count($socids) == 1 ? '&search_fk_soc='.((int) reset($socids)) : ''), 'treatment', count($socids) == 1 ? (int) reset($socids) : 0), $langs->trans('AreaValidate'));
			}
		}
		if ($user->hasRight('dolitrace', 'dolitraceharvest', 'read')) {
			$readany = true;
			$obj = dolifarmAreaRow($db, "SELECT COUNT(h.rowid) as nb, SUM(CASE WHEN h.status = 0 THEN 1 ELSE 0 END) as draft FROM ".$p."dolitrace_harvest as h INNER JOIN ".$p."dolitrace_cropplan as c ON c.rowid = h.fk_cropplan WHERE c.fk_soc IN (".$in.") AND h.entity IN (".getEntity('dolitraceharvest').") AND (h.date_harvest >= ".$yearstart." OR h.status = 0)");
			$counts[] = $langs->trans('AreaNbHarvests', (int) ($obj->nb ?? 0));
			if ((int) ($obj->draft ?? 0) > 0) {
				$area['work'][] = array($langs->trans('AreaDraftHarvests', (int) $obj->draft), dolifarmAreaReviewUrl(dol_buildpath('/dolitrace/dolitraceharvest_list.php', 1).'?mainmenu=dolifarm&search_status=0', 'harvest', count($socids) == 1 ? (int) reset($socids) : 0), $langs->trans('AreaComplete'));
			}
		}
		if (!$readany) {
			$area['facts'][] = $langs->trans('AreaNoPermission');
		} else {
			$area['facts'][] = $year.': '.implode(', ', $counts);
			$area['state'] = (empty($area['work']) ? 'done' : 'warn');
		}
	}
	$areas['notebook'] = $area;

	// Field data
	$area = array(
		'title' => $langs->trans('AreaField'), 'icon' => 'fa-satellite-dish',
		'url' => dol_buildpath('/dolifield/dolifieldindex.php', 1), 'facts' => array(), 'config' => array(), 'work' => array(), 'state' => 'na',
	);
	if (!isModEnabled('dolifield')) {
		$area['facts'][] = $langs->trans('AreaModuleOff', 'doliField');
		$area['url'] = '';
	} elseif (!$user->hasRight('dolifield', 'read')) {
		$area['facts'][] = $langs->trans('AreaNoPermission');
	} else {
		$sql = "SELECT COUNT(DISTINCT w.fk_plot) as nb, MAX(d.day) as lastday FROM ".$p."dolifield_weather_plot as w";
		$sql .= " INNER JOIN ".$p."dolifarm_plot as pl ON pl.rowid = w.fk_plot";
		$sql .= " LEFT JOIN ".$p."dolifield_weather_daily as d ON d.fk_station = w.fk_station AND d.day <= '".$db->idate(dol_now(), 'gmt')."'";
		$sql .= " WHERE pl.fk_soc IN (".$in.") AND pl.status IN (0, 1) AND w.entity IN (".getEntity('dolifarmplot').")";
		$obj = dolifarmAreaRow($db, $sql);
		$linked = $obj ? (int) $obj->nb : 0;
		$area['facts'][] = $langs->trans('AreaWeatherPlots', $linked, $nbplots);
		if ($obj && $obj->lastday) {
			$area['facts'][] = $langs->trans('AreaWeatherLastDay', dol_print_date($db->jdate($obj->lastday), 'day'));
		}
		if ($linked < $nbplots) {
			$area['config'][] = array($langs->trans('AreaPlotsWithoutWeather', $nbplots - $linked), dol_buildpath('/dolifield/dolifield_weather.php', 1), $langs->trans('AreaLinkWeather'));
		}
		$area['state'] = ($linked == 0 ? 'todo' : (empty($area['config']) ? 'done' : 'warn'));
	}
	$areas['field'] = $area;

	// Organic registers: certificate of the farm, plots organic or in conversion, inspections of the control body
	$area = array(
		'title' => $langs->trans('AreaBio'), 'icon' => 'fa-leaf',
		'url' => (isModEnabled('dolitrace') ? dol_buildpath('/dolitrace/dolitrace_bioregister.php', 1).(count($socids) == 1 ? '?socid='.((int) reset($socids)) : '') : ''),
		'facts' => array(), 'config' => array(), 'work' => array(), 'state' => 'na',
	);
	$obj = dolifarmAreaRow($db, "SELECT COUNT(t.rowid) as nb FROM ".$p."dolifarm_plot as t WHERE t.fk_soc IN (".$in.") AND t.entity IN (".getEntity('dolifarmplot').") AND t.status IN (0, 1) AND t.fk_status_bio IS NOT NULL AND t.fk_status_bio <> '' AND t.fk_status_bio <> 'CONV'");
	$bioplots = $obj ? (int) $obj->nb : 0;
	$certs = array();
	$sql = "SELECT x.fk_object, x.dolifarm_bio_cert as cert, x.dolifarm_bio_cert_end as dateend FROM ".$p."societe_extrafields as x";
	$sql .= " WHERE x.fk_object IN (".$in.") AND ((x.dolifarm_bio_cert IS NOT NULL AND x.dolifarm_bio_cert <> '') OR x.dolifarm_bio_cert_end IS NOT NULL)";
	$resql = $db->query($sql);
	if ($resql) {
		while ($row = $db->fetch_object($resql)) {
			$certs[(int) $row->fk_object] = array('cert' => (string) $row->cert, 'end' => $db->jdate($row->dateend));
		}
		$db->free($resql);
	}
	if ($bioplots == 0 && empty($certs)) {
		$area['facts'][] = $langs->trans(count($socids) == 1 ? 'AreaBioNone' : 'AreaBioNoneFarms');
		$area['url'] = '';
	} else {
		$area['facts'][] = $langs->trans('AreaBioPlots', $bioplots);
		$state = 'done';
		if (count($socids) == 1) {
			$cert = reset($certs);
			if (empty($cert) || $cert['cert'] === '') {
				$area['config'][] = array($langs->trans('AreaBioNoCert'), DOL_URL_ROOT.'/societe/card.php?socid='.((int) reset($socids)).'&action=edit', $langs->trans('AreaComplete'));
				$state = 'warn';
			} else {
				$area['facts'][] = $langs->trans('AreaBioCert', $cert['cert'], $cert['end'] ? dol_print_date($cert['end'], 'day') : '-');
				if ($cert['end'] && $cert['end'] < dol_now()) {
					$state = 'todo';	// The expiry date is also in the list of what needs attention
				}
			}
		} else {
			$area['facts'][] = $langs->trans('AreaBioCertFarms', count($certs));
		}
		// Inspections of the control body: open ones to close, non-conformities of the last 12 months
		if (isModEnabled('dolitrace') && $user->hasRight('dolitrace', 'dolitracebioinspection', 'read')) {
			$sql = "SELECT i.rowid, i.ref, i.date_inspection, i.status, i.outcome FROM ".$p."dolitrace_bioinspection as i";
			$sql .= " WHERE i.fk_soc IN (".$in.") AND i.entity IN (".getEntity('dolitracebioinspection').")";
			$sql .= " ORDER BY i.date_inspection DESC";
			$last = null;
			$limit = dol_time_plus_duree(dol_now(), -1, 'y');
			foreach (dolifarmAreaRows($db, $sql) as $row) {
				$date = $db->jdate($row->date_inspection);
				$url = dol_buildpath('/dolitrace/dolitracebioinspection_card.php', 1).'?id='.((int) $row->rowid);
				if ($last === null) {
					$last = $row;
				}
				if ((int) $row->status == 0) {
					$area['work'][] = array($langs->trans('AreaBioOpenInspection', $row->ref, dol_print_date($date, 'day')), $url, $langs->trans('AreaComplete'));
				} elseif ($row->outcome == 'NONCONFORM' && $date >= $limit) {
					$area['work'][] = array($langs->trans('AreaBioNonConform', $row->ref, dol_print_date($date, 'day')), $url, $langs->trans('AreaSee'));
				}
			}
			if ($last && count($socids) == 1) {
				$area['facts'][] = $langs->trans('AreaBioLastInspection', dol_print_date($db->jdate($last->date_inspection), 'day'), $langs->trans('BioInspectionOutcome'.($last->outcome ?: 'PENDING')));
			} elseif (count($socids) == 1) {
				$area['facts'][] = $langs->trans('AreaBioNoInspection');
			}
			if (!empty($area['work']) && $state == 'done') {
				$state = 'warn';
			}
		}
		$area['state'] = $state;
	}
	$areas['bio'] = $area;
	$areas['plans'] = $plansarea;

	return $areas;
}

/**
 * Alerts of the scope, the most serious first
 *
 * @param	DoliDB		$db		Database handler
 * @param	User		$user	User
 * @param	Translate	$langs	Languages
 * @param	int[]		$socids	Farms of the scope
 * @return	array<int,array{0:string,1:string,2:string,3:string}>	Rows: level (error, warning), text, url, label of the link
 */
function dolifarmAreaAlerts($db, $user, $langs, array $socids)
{
	$langs->loadLangs(array('dolifarm@dolifarm'));
	$alerts = array();
	$p = $db->prefix();
	$in = dolifarmAreaIn($db, $socids);
	$now = dol_now();
	$one = (count($socids) == 1 ? (int) reset($socids) : 0);

	// Revoked plant protection products still in the warehouses of the technical inputs of the farms
	if (isModEnabled('stock') && $user->hasRight('dolifarm', 'dolifarmagrodrug', 'read')) {
		$sql = "SELECT a.rowid, a.ref, a.label, a.date_revocation, SUM(ps.reel) as qty FROM ".$p."dolifarm_agrodrug as a";
		$sql .= " INNER JOIN ".$p."product_stock as ps ON ps.fk_product = a.fk_product";
		$sql .= " INNER JOIN ".$p."dolifarm_farmdossier as d ON d.fk_warehouse_inputs = ps.fk_entrepot AND d.status IN (0, 1)";
		$sql .= " WHERE d.fk_soc IN (".$in.") AND a.entity IN (".getEntity('dolifarmagrodrug').") AND a.date_revocation IS NOT NULL";
		$sql .= " GROUP BY a.rowid, a.ref, a.label, a.date_revocation HAVING SUM(ps.reel) > 0 ORDER BY a.date_revocation";
		$revoked = $future = array();
		foreach (dolifarmAreaRows($db, $sql) as $row) {
			if ($db->jdate($row->date_revocation) <= $now) {
				$revoked[] = (string) ($row->label ?: $row->ref);
			} else {
				$future[] = (string) ($row->label ?: $row->ref).' ('.dol_print_date($db->jdate($row->date_revocation), 'day').')';
			}
		}
		$url = dol_buildpath('/dolifarm/dolifarmagrodrug_list.php', 1);
		if ($revoked) {
			$alerts[] = array('error', $langs->trans('AreaAlertRevoked', count($revoked), dol_trunc(implode(', ', $revoked), 120)), $url, $langs->trans('AreaSee'));
		}
		if ($future) {
			$alerts[] = array('warning', $langs->trans('AreaAlertRevoking', count($future), dol_trunc(implode(', ', $future), 120)), $url, $langs->trans('AreaSee'));
		}
	}

	if (isModEnabled('dolitrace')) {
		// Stock movements to regularize (unit, warehouse or quantity that could not be moved)
		$nb = 0;
		if ($user->hasRight('dolitrace', 'dolitracetreatment', 'read')) {
			$obj = dolifarmAreaRow($db, "SELECT COUNT(DISTINCT tp.fk_treatment) as nb FROM ".$p."dolitrace_treatment_product as tp INNER JOIN ".$p."dolitrace_treatment as t ON t.rowid = tp.fk_treatment WHERE t.fk_soc IN (".$in.") AND t.entity IN (".getEntity('dolitracetreatment').") AND tp.stock_status = 2");
			if ($obj && (int) $obj->nb > 0) {
				$alerts[] = array('warning', $langs->trans('AreaAlertStockTreatments', (int) $obj->nb), dol_buildpath('/dolitrace/dolitracetreatment_list.php', 1).'?mainmenu=dolifarm'.($one ? '&search_fk_soc='.$one : ''), $langs->trans('AreaSee'));
			}
			// Draft treatments older than the delay of the record
			$limit = dol_time_plus_duree($now, -DOLIFARM_AREA_DRAFT_TREATMENT_DAYS, 'd');
			$obj = dolifarmAreaRow($db, "SELECT COUNT(t.rowid) as nb FROM ".$p."dolitrace_treatment as t WHERE t.fk_soc IN (".$in.") AND t.entity IN (".getEntity('dolitracetreatment').") AND t.status = 0 AND t.date_creation < '".$db->idate($limit)."'");
			if ($obj && (int) $obj->nb > 0) {
				$alerts[] = array('error', $langs->trans('AreaAlertOldDrafts', (int) $obj->nb, DOLIFARM_AREA_DRAFT_TREATMENT_DAYS), dolifarmAreaReviewUrl(dol_buildpath('/dolitrace/dolitracetreatment_list.php', 1).'?mainmenu=dolifarm&search_status=0'.($one ? '&search_fk_soc='.$one : ''), 'treatment', $one), $langs->trans('AreaValidate'));
			}
		}
		if ($user->hasRight('dolitrace', 'dolitraceoperation', 'read')) {
			$obj = dolifarmAreaRow($db, "SELECT COUNT(o.rowid) as nb FROM ".$p."dolitrace_operation as o INNER JOIN ".$p."dolitrace_cropplan as c ON c.rowid = o.fk_cropplan WHERE c.fk_soc IN (".$in.") AND o.entity IN (".getEntity('dolitraceoperation').") AND o.stock_status = 2");
			$nb = $obj ? (int) $obj->nb : 0;
			if ($nb > 0) {
				$alerts[] = array('warning', $langs->trans('AreaAlertStockOperations', $nb), dol_buildpath('/dolitrace/dolitraceoperation_list.php', 1).'?mainmenu=dolifarm', $langs->trans('AreaSee'));
			}
		}
	}

	// Weather stations of the plots with an error or without recent data: only for the administrators, who can fix the
	// scheduled jobs and the sources (the other users can do nothing about it)
	if (isModEnabled('dolifield') && $user->hasRight('dolifield', 'read') && !empty($user->admin)) {
		$sql = "SELECT s.rowid, s.label, s.last_error, s.forecast_error, s.date_last_load FROM ".$p."dolifield_weather_station as s";
		$sql .= " WHERE s.rowid IN (SELECT w.fk_station FROM ".$p."dolifield_weather_plot as w INNER JOIN ".$p."dolifarm_plot as pl ON pl.rowid = w.fk_plot WHERE pl.fk_soc IN (".$in."))";
		$errors = $old = array();
		$limit = dol_time_plus_duree($now, -3, 'd');
		foreach (dolifarmAreaRows($db, $sql) as $row) {
			if ((string) $row->last_error !== '' || (string) $row->forecast_error !== '') {
				$errors[] = (string) $row->label;
			} elseif ($row->date_last_load && $db->jdate($row->date_last_load) < $limit) {
				$old[] = (string) $row->label;
			}
		}
		$url = dol_buildpath('/dolifield/dolifield_weather.php', 1);
		if ($errors) {
			$alerts[] = array('warning', $langs->trans('AreaAlertStationErrors', count($errors), dol_trunc(implode(', ', $errors), 100)), $url, $langs->trans('AreaSee'));
		}
		if ($old) {
			$alerts[] = array('warning', $langs->trans('AreaAlertStationOld', count($old), dol_trunc(implode(', ', $old), 100)), $url, $langs->trans('AreaSee'));
		}
	}

	usort($alerts, function ($a, $b) {
		return ($a[0] == $b[0] ? 0 : ($a[0] == 'error' ? -1 : 1));
	});
	return $alerts;
}

/**
 * Activity of the campaign: counts with their list, and the last records when the scope is one farm
 *
 * @param	DoliDB		$db		Database handler
 * @param	User		$user	User
 * @param	Translate	$langs	Languages
 * @param	int[]		$socids	Farms of the scope
 * @return	array{counts:array<int,array{0:string,1:string,2:string}>,last:array<int,array<string,mixed>>}	Counts: label, value, url
 */
function dolifarmAreaActivity($db, $user, $langs, array $socids)
{
	$langs->loadLangs(array('dolifarm@dolifarm'));
	$res = array('counts' => array(), 'last' => array());
	if (!isModEnabled('dolitrace')) {
		return $res;
	}
	$p = $db->prefix();
	$in = dolifarmAreaIn($db, $socids);
	$year = (int) dol_print_date(dol_now(), '%Y');
	$yearstart = "'".$db->idate(dol_mktime(0, 0, 0, 1, 1, $year))."'";
	$monthstart = "'".$db->idate(dol_get_first_day($year, (int) dol_print_date(dol_now(), '%m')))."'";
	$one = (count($socids) == 1 ? (int) reset($socids) : 0);
	$soc = ($one ? '&search_fk_soc='.$one : '');

	if ($user->hasRight('dolitrace', 'dolitraceoperation', 'read')) {
		$obj = dolifarmAreaRow($db, "SELECT SUM(CASE WHEN o.date_op >= ".$monthstart." THEN 1 ELSE 0 END) as month, COUNT(o.rowid) as nb FROM ".$p."dolitrace_operation as o INNER JOIN ".$p."dolitrace_cropplan as c ON c.rowid = o.fk_cropplan WHERE c.fk_soc IN (".$in.") AND o.entity IN (".getEntity('dolitraceoperation').") AND o.date_op >= ".$yearstart);
		$res['counts'][] = array($langs->trans('AreaActOperations', $year), $langs->trans('AreaActMonthYear', (int) ($obj->month ?? 0), (int) ($obj->nb ?? 0)), dol_buildpath('/dolitrace/dolitraceoperation_list.php', 1).'?mainmenu=dolifarm');
		if ($one) {
			$sql = "SELECT o.rowid, o.ref, o.label, o.date_op as date FROM ".$p."dolitrace_operation as o INNER JOIN ".$p."dolitrace_cropplan as c ON c.rowid = o.fk_cropplan";
			$sql .= " WHERE c.fk_soc = ".$one." AND o.entity IN (".getEntity('dolitraceoperation').") ORDER BY o.date_op DESC, o.rowid DESC".$db->plimit(5);
			foreach (dolifarmAreaRows($db, $sql) as $row) {
				$res['last'][] = array('date' => $db->jdate($row->date), 'type' => $langs->trans('AreaActOperation'), 'ref' => $row->ref, 'label' => (string) $row->label, 'url' => dol_buildpath('/dolitrace/dolitraceoperation_card.php', 1).'?id='.((int) $row->rowid), 'icon' => dolifarm_get_fa_icon('operation'));
			}
		}
	}
	if ($user->hasRight('dolitrace', 'dolitracetreatment', 'read')) {
		$obj = dolifarmAreaRow($db, "SELECT SUM(CASE WHEN t.status = 0 THEN 1 ELSE 0 END) as draft, SUM(CASE WHEN t.status = 1 THEN 1 ELSE 0 END) as valid FROM ".$p."dolitrace_treatment as t WHERE t.fk_soc IN (".$in.") AND t.entity IN (".getEntity('dolitracetreatment').") AND t.date_start >= ".$yearstart);
		$res['counts'][] = array($langs->trans('AreaActTreatments', $year), $langs->trans('AreaActDraftValid', (int) ($obj->draft ?? 0), (int) ($obj->valid ?? 0)), dol_buildpath('/dolitrace/dolitracetreatment_list.php', 1).'?mainmenu=dolifarm'.$soc);
		if ($one) {
			$sql = "SELECT t.rowid, t.ref, t.reason as label, t.date_start as date FROM ".$p."dolitrace_treatment as t";
			$sql .= " WHERE t.fk_soc = ".$one." AND t.entity IN (".getEntity('dolitracetreatment').") AND t.status <> 9 ORDER BY t.date_start DESC, t.rowid DESC".$db->plimit(5);
			foreach (dolifarmAreaRows($db, $sql) as $row) {
				$res['last'][] = array('date' => $db->jdate($row->date), 'type' => $langs->trans('AreaActTreatment'), 'ref' => $row->ref, 'label' => (string) $row->label, 'url' => dol_buildpath('/dolitrace/dolitracetreatment_card.php', 1).'?id='.((int) $row->rowid), 'icon' => 'fa-spray-can');
			}
		}
	}
	if ($user->hasRight('dolitrace', 'dolitraceharvest', 'read')) {
		$obj = dolifarmAreaRow($db, "SELECT COUNT(h.rowid) as nb FROM ".$p."dolitrace_harvest as h INNER JOIN ".$p."dolitrace_cropplan as c ON c.rowid = h.fk_cropplan WHERE c.fk_soc IN (".$in.") AND h.entity IN (".getEntity('dolitraceharvest').") AND h.date_harvest >= ".$yearstart);
		$res['counts'][] = array($langs->trans('AreaActHarvests', $year), (string) ((int) ($obj->nb ?? 0)), dol_buildpath('/dolitrace/dolitraceharvest_list.php', 1).'?mainmenu=dolifarm');
		if ($one) {
			$sql = "SELECT h.rowid, h.ref, h.label, h.date_harvest as date FROM ".$p."dolitrace_harvest as h INNER JOIN ".$p."dolitrace_cropplan as c ON c.rowid = h.fk_cropplan";
			$sql .= " WHERE c.fk_soc = ".$one." AND h.entity IN (".getEntity('dolitraceharvest').") ORDER BY h.date_harvest DESC, h.rowid DESC".$db->plimit(5);
			foreach (dolifarmAreaRows($db, $sql) as $row) {
				$res['last'][] = array('date' => $db->jdate($row->date), 'type' => $langs->trans('AreaActHarvest'), 'ref' => $row->ref, 'label' => (string) $row->label, 'url' => dol_buildpath('/dolitrace/dolitraceharvest_card.php', 1).'?id='.((int) $row->rowid), 'icon' => dolifarm_get_fa_icon('harvest'));
			}
		}
	}
	usort($res['last'], function ($a, $b) {
		return ((int) $b['date']) <=> ((int) $a['date']);
	});
	$res['last'] = array_slice($res['last'], 0, 6);
	return $res;
}

/**
 * State of the automatic update of the external databases, from the scheduled jobs and the data of the modules
 *
 * @param	DoliDB		$db		Database handler
 * @param	User		$user	User
 * @param	Translate	$langs	Languages
 * @return	array<int,array<string,mixed>>	Rows: source, module, data, lastrun, nextrun, state (ok, late, error, off), message, url
 */
function dolifarmAreaExternal($db, $user, $langs)
{
	$langs->loadLangs(array('dolifarm@dolifarm', 'cron'));
	$p = $db->prefix();
	$now = dol_now();
	$jobs = array();
	foreach (dolifarmAreaRows($db, "SELECT label, status, frequency, unitfrequency, datelastrun, lastresult, datenextrun FROM ".$p."cronjob WHERE label IN ('DolifarmPppSyncJob', 'DolifarmEppoSyncJob', 'DolifieldWeatherJob', 'DolifieldForecastJob') AND entity IN (0, ".((int) $GLOBALS['conf']->entity).")") as $row) {
		$jobs[(string) $row->label] = $row;
	}
	// State of a job: off (missing or disabled), late (never run or beyond two periods), error (last result), ok
	$jobstate = function ($label) use ($jobs, $db, $now) {
		$job = $jobs[$label] ?? null;
		if (!$job || empty($job->status)) {
			return array('off', null, null);
		}
		$last = $job->datelastrun ? $db->jdate($job->datelastrun) : null;
		$next = $job->datenextrun ? $db->jdate($job->datenextrun) : null;
		$period = max(1, (int) $job->frequency) * max(1, (int) $job->unitfrequency);
		if (!$last || $last < $now - 2 * $period) {
			return array('late', $last, $next);
		}
		if ((string) $job->lastresult !== '' && (string) $job->lastresult !== '0') {
			return array('error', $last, $next);
		}
		return array('ok', $last, $next);
	};
	$admin = !empty($user->admin);
	$rows = array();

	// Catalogue of the plant protection products (Ministry of Health)
	$obj = dolifarmAreaRow($db, "SELECT COUNT(*) as nb FROM ".$p."dolifarm_ppp_catalog");
	list($state, $last, $next) = $jobstate('DolifarmPppSyncJob');
	$sync = getDolGlobalInt('DOLIFARM_PPP_SYNC_DATE');
	$row = array('source' => $langs->trans('AreaExtPpp'), 'module' => 'doliFarm', 'data' => trim(getDolGlobalString('DOLIFARM_PPP_FILE').($sync ? ' - '.dol_print_date($sync, 'day') : '')), 'lastrun' => $last, 'nextrun' => $next, 'state' => $state, 'message' => '', 'url' => ($admin ? dol_buildpath('/dolifarm/admin/ppp.php', 1) : ''));
	if (!$obj || (int) $obj->nb == 0) {
		$row['state'] = 'off';
		$row['message'] = $langs->trans('AreaExtNeverLoaded');
	} else {
		$row['message'] = $langs->trans('AreaExtProducts', dolifarmAreaNumber((int) $obj->nb, $langs));
	}
	$rows[] = $row;

	// EPPO codes
	$obj = dolifarmAreaRow($db, "SELECT COUNT(*) as nb FROM ".$p."dolifarm_eppo_code");
	list($state, $last, $next) = $jobstate('DolifarmEppoSyncJob');
	$row = array('source' => $langs->trans('AreaExtEppo'), 'module' => 'doliFarm', 'data' => trim(dolifarmAreaDay(getDolGlobalString('DOLIFARM_EPPO_DATA_DATE')).(getDolGlobalString('DOLIFARM_EPPO_SYNC_DATE') ? ' / '.dolifarmAreaDay(getDolGlobalString('DOLIFARM_EPPO_SYNC_DATE')) : '')), 'lastrun' => $last, 'nextrun' => $next, 'state' => $state, 'message' => '', 'url' => ($admin ? dol_buildpath('/dolifarm/admin/eppo.php', 1) : ''));
	if (!$obj || (int) $obj->nb == 0) {
		$row['state'] = 'off';
		$row['message'] = $langs->trans('AreaExtNeverLoaded');
	} elseif (!getDolGlobalString('DOLIFARM_EPPO_API_KEY')) {
		$row['state'] = 'off';
		$row['message'] = $langs->trans('AreaExtNoApiKey');
	} else {
		$row['message'] = $langs->trans('AreaExtCodes', dolifarmAreaNumber((int) $obj->nb, $langs));
	}
	$rows[] = $row;

	// Weather of doliField: observed data and forecasts of the stations
	if (isModEnabled('dolifield')) {
		$obj = dolifarmAreaRow($db, "SELECT COUNT(s.rowid) as nb, MAX(s.date_last_load) as lastload, MAX(s.date_last_forecast) as lastforecast, SUM(CASE WHEN s.last_error IS NOT NULL AND s.last_error <> '' THEN 1 ELSE 0 END) as errors, SUM(CASE WHEN s.forecast_error IS NOT NULL AND s.forecast_error <> '' THEN 1 ELSE 0 END) as ferrors FROM ".$p."dolifield_weather_station as s WHERE s.entity IN (".getEntity('dolifarmplot').") AND s.status = 1");
		$nb = $obj ? (int) $obj->nb : 0;
		$url = dol_buildpath('/dolifield/dolifield_weather.php', 1);
		foreach (array('DolifieldWeatherJob' => array('AreaExtWeather', 'lastload', 'errors'), 'DolifieldForecastJob' => array('AreaExtForecast', 'lastforecast', 'ferrors')) as $label => $def) {
			list($state, $last, $next) = $jobstate($label);
			$data = ($obj && $obj->{$def[1]}) ? dol_print_date($db->jdate($obj->{$def[1]}), 'dayhour') : '';
			$row = array('source' => $langs->trans($def[0]), 'module' => 'doliField', 'data' => $data, 'lastrun' => $last, 'nextrun' => $next, 'state' => $state, 'message' => $langs->trans('AreaExtStations', $nb), 'url' => $url);
			if ($nb == 0) {
				$row['state'] = 'off';
				$row['message'] = $langs->trans('AreaExtNoStation');
			} elseif ($obj && (int) $obj->{$def[2]} > 0) {
				$row['state'] = 'error';
				$row['message'] = $langs->trans('AreaExtStationErrors', (int) $obj->{$def[2]}, $nb);
			}
			$rows[] = $row;
		}
	}
	// A job that never ran: the scheduler of the host is probably stopped (the data may have been loaded by hand)
	foreach ($rows as $key => $row) {
		if ($row['state'] == 'late' && empty($row['lastrun'])) {
			$rows[$key]['message'] = trim($row['message'].' - '.$langs->trans('AreaExtJobNeverRun'), ' -');
		}
	}
	return $rows;
}

/**
 * Badge of a state
 *
 * @param	string		$state	done, warn, todo, na (areas); ok, late, error, off (external databases)
 * @param	Translate	$langs	Languages
 * @return	string				HTML
 */
function dolifarmAreaBadge($state, $langs)
{
	// Dot of the state and its label, as in the dashboard (phase G7): also in the widgets of the Home
	$states = array(
		'done' => array('AreaStateDone', 'ok'), 'warn' => array('AreaStateWarn', 'warn'), 'todo' => array('AreaStateTodo', 'err'), 'na' => array('AreaStateNa', 'na'),
		'ok' => array('AreaExtOk', 'ok'), 'late' => array('AreaExtLate', 'warn'), 'error' => array('AreaExtError', 'err'), 'off' => array('AreaExtOff', 'na'),
	);
	$s = $states[$state] ?? $states['na'];
	return '<span class="dolifarm-wg dolifarm-state"><span class="dolifarm-dash-dot '.$s[1].'"></span>'.$langs->trans($s[0]).'</span>';
}

/**
 * Start of a box with the look of the widgets of Dolibarr (not movable)
 *
 * @param	string	$title		Title (HTML allowed)
 * @param	string	$picto		Picto of the title
 * @param	int		$colspan	Number of columns
 * @param	string	$url		Link of the title, '' for none
 * @param	string	$morecss	More classes of the table
 * @param	string[]	$cols		Widths of the columns ('' for the free ones), for the tables with fixed columns
 * @return	string
 */
function dolifarmAreaBoxStart($title, $picto, $colspan, $url = '', $morecss = '', array $cols = array())
{
	$out = '<div class="box divboxtable dolifarm-area"><table class="noborder boxtable centpercent'.($morecss ? ' '.$morecss : '').'">';
	if ($cols) {
		$out .= '<colgroup>';
		foreach ($cols as $width) {
			$out .= '<col'.($width !== '' ? ' style="width: '.dol_escape_htmltag($width).'"' : '').'>';
		}
		$out .= '</colgroup>';
	}
	$out .= '<tr class="liste_titre box_titre"><th colspan="'.((int) $colspan).'">';
	$out .= '<div class="tdoverflowmax400 maxwidth250onsmartphone float">'.img_picto('', $picto, 'class="pictofixedwidth"').$title.'</div>';
	if ($url) {
		$out .= '<div class="floatright"><a href="'.dol_escape_htmltag($url).'">'.img_picto('', 'fa-external-link-alt', 'class="opacitymedium"').'</a></div>';
	}
	$out .= '</th></tr>';
	return $out;
}

/**
 * End of a box
 *
 * @return	string
 */
function dolifarmAreaBoxEnd()
{
	return '</table></div>';
}

/**
 * Line of a list: text with its link
 *
 * @param	array{0:string,1:string,2:string}	$item	Text, url, label of the link
 * @return	string
 */
function dolifarmAreaItemHtml($item)
{
	return dol_escape_htmltag($item[0]).($item[1] !== '' ? ' <a href="'.dol_escape_htmltag($item[1]).'">'.dol_escape_htmltag($item[2]).'</a>' : '');
}

/**
 * Box "Situation": the three areas side by side
 *
 * @param	array<string,array<string,mixed>>	$areas	Result of dolifarmAreaSituation()
 * @param	string								$title	Title
 * @param	Translate							$langs	Languages
 * @return	string
 */
function dolifarmAreaSituationHtml($areas, $title, $langs)
{
	$overall = dolifarmAreaOverallState($areas);
	$out = dolifarmAreaBoxStart(dol_escape_htmltag($title).' <span class="dolifarm-area-overall">'.$langs->trans('AreaOverall').': '.dolifarmAreaBadge($overall, $langs).'</span>', 'fa-tasks', 1);
	$out .= '<tr class="nohover"><td class="dolifarm-area-gridcell"><div class="dolifarm-area-grid">'.dolifarmAreaCardsHtml($areas, $langs).'</div></td></tr>'.dolifarmAreaBoxEnd();
	return $out;
}

/**
 * Cards of the areas of the situation (state dot, name, state and first fact), for a grid dolifarm-area-grid
 *
 * @param	array<string,array<string,mixed>>	$areas	Result of dolifarmAreaSituation()
 * @param	Translate							$langs	Languages
 * @return	string
 */
function dolifarmAreaCardsHtml($areas, $langs)
{
	$out = '';
	// One compact card for each area: icon and name, then what to do (or the first fact), the symbol of the state at the
	// bottom right; the text wraps, nothing is cut; all the facts and all the things to do in the tooltip. The state is told
	// by the shape of the symbol, not only by its colour (colour blindness); its label is kept for the screen readers and in
	// the tooltip
	$symbols = array('done' => 'fa-check-circle', 'warn' => 'fa-exclamation-triangle', 'todo' => 'fa-exclamation-circle', 'na' => 'fa-minus-circle');
	foreach ($areas as $area) {
		$statelabel = $langs->trans(dolifarmAreaStateLabel($area['state']));
		$tag = ($area['url'] ? 'a' : 'div');
		$facts = array_map('strval', $area['facts']);
		$todo = array();
		foreach (array_merge($area['work'] ?? array(), $area['config'] ?? array()) as $item) {
			$todo[] = rtrim(trim((string) $item[0]), '.');	// no final full stop: "(+1)" may follow
		}
		$tooltip = array_merge(array($area['title'].': '.$statelabel), $todo, $facts);
		$out .= '<'.$tag.($area['url'] ? ' href="'.dol_escape_htmltag($area['url']).'"' : '').' class="dolifarm-area-card dolifarm-area-'.$area['state'].'" title="'.dol_escape_htmltag(implode("\n", $tooltip)).'">';
		$out .= '<span class="dolifarm-area-name">'.img_picto('', $area['icon'], 'class="pictofixedwidth opacitymedium"').dol_escape_htmltag($area['title']);
		$out .= '<span class="dolifarm-sr-only">: '.dol_escape_htmltag($statelabel).'</span></span>';
		if ($todo && in_array($area['state'], array('warn', 'todo'), true)) {
			$out .= '<span class="dolifarm-area-fact">'.dol_escape_htmltag($todo[0]).(count($todo) > 1 ? ' <span class="opacitymedium">(+'.(count($todo) - 1).')</span>' : '').'</span>';
		} elseif ($facts) {
			$out .= '<span class="dolifarm-area-fact">'.dol_escape_htmltag($facts[0]).'</span>';
		}
		$out .= '<span class="fas '.$symbols[$area['state']].' dolifarm-area-symbol" aria-hidden="true"></span>';
		$out .= '</'.$tag.'>';
	}
	return $out;
}

/**
 * Translation key of the label of a state of an area
 *
 * @param	string	$state	done, warn, todo or na
 * @return	string
 */
function dolifarmAreaStateLabel($state)
{
	return array('done' => 'AreaStateDone', 'warn' => 'AreaStateWarn', 'todo' => 'AreaStateTodo')[$state] ?? 'AreaStateNa';
}

/**
 * Overall state of the situation: the worst state of the areas in use
 *
 * @param	array<string,array<string,mixed>>	$areas	Result of dolifarmAreaSituation()
 * @return	string									todo, warn, done or na
 */
function dolifarmAreaOverallState($areas)
{
	$rank = array('na' => 0, 'done' => 1, 'warn' => 2, 'todo' => 3);
	$overall = 'na';
	foreach ($areas as $area) {
		if (($rank[$area['state']] ?? 0) > $rank[$overall]) {
			$overall = $area['state'];
		}
	}
	return $overall;
}

/**
 * Box "Setup to complete", only when something is left
 *
 * @param	array<string,array<string,mixed>>	$areas	Result of dolifarmAreaSituation()
 * @param	Translate							$langs	Languages
 * @return	string								HTML, '' when nothing is left
 */
function dolifarmAreaConfigHtml($areas, $langs)
{
	$rows = '';
	$nb = 0;
	foreach ($areas as $area) {
		foreach ($area['config'] as $item) {
			$nb++;
			$rows .= '<tr class="oddeven"><td class="tdoverflowmax150 opacitymedium">'.img_picto('', $area['icon'], 'class="pictofixedwidth"').dol_escape_htmltag($area['title']).'</td><td>'.dolifarmAreaItemHtml($item).'</td></tr>';
		}
	}
	if ($nb == 0) {
		return '';
	}
	return dolifarmAreaBoxStart($langs->trans('AreaBoxConfig').' ('.$nb.')', 'fa-tools', 2).$rows.dolifarmAreaBoxEnd();
}

/**
 * Box "Alerts"
 *
 * @param	array<int,array{0:string,1:string,2:string,3:string}>	$alerts	Result of dolifarmAreaAlerts()
 * @param	Translate												$langs	Languages
 * @return	string
 */
function dolifarmAreaAlertsHtml($alerts, $langs)
{
	$nberror = 0;
	foreach ($alerts as $alert) {
		$nberror += ($alert[0] == 'error' ? 1 : 0);
	}
	$title = $langs->trans('AreaBoxAlerts').' ('.count($alerts).')'.($nberror ? ' '.dolGetBadge($langs->trans('AreaAlertNbErrors', $nberror), '', 'danger') : '');
	$out = dolifarmAreaBoxStart($title, 'fa-exclamation-triangle', 2);
	if (empty($alerts)) {
		$out .= '<tr class="oddeven"><td colspan="2" class="center"><span class="opacitymedium">'.$langs->trans('AreaAlertNone').'</span></td></tr>';
	}
	foreach ($alerts as $alert) {
		$icon = ($alert[0] == 'error' ? img_picto('', 'fa-times-circle', 'class="pictofixedwidth" style="color: #c62828"') : img_picto('', 'fa-exclamation-circle', 'class="pictofixedwidth" style="color: #ef6c00"'));
		$out .= '<tr class="oddeven"><td class="width20">'.$icon.'</td><td>'.dolifarmAreaItemHtml(array($alert[1], $alert[2], $alert[3])).'</td></tr>';
	}
	return $out.dolifarmAreaBoxEnd();
}

/**
 * Box "Activity of the campaign"
 *
 * @param	array{counts:array<int,array{0:string,1:string,2:string}>,last:array<int,array<string,mixed>>}	$activity	Result of dolifarmAreaActivity()
 * @param	array<int,array{0:string,1:string,2:string}>	$work		Things to do of the field notebook (dolifarmAreaSituation())
 * @param	Translate										$langs		Languages
 * @return	string											HTML, '' without doliTrace
 */
function dolifarmAreaActivityHtml($activity, $work, $langs)
{
	if (empty($activity['counts']) && empty($work)) {
		return '';
	}
	$out = dolifarmAreaBoxStart($langs->trans('AreaBoxActivity'), dolifarm_get_fa_icon('dolitrace'), 3);
	foreach ($work as $item) {
		$out .= '<tr class="oddeven"><td colspan="3">'.img_picto('', 'fa-hand-point-right', 'class="pictofixedwidth" style="color: #ef6c00"').dolifarmAreaItemHtml($item).'</td></tr>';
	}
	foreach ($activity['counts'] as $count) {
		$out .= '<tr class="oddeven"><td colspan="2" class="dolifarm-dashbox-wrap"><a href="'.dol_escape_htmltag($count[2]).'">'.dol_escape_htmltag($count[0]).'</a></td><td class="right dolifarm-dashbox-wrap">'.dol_escape_htmltag($count[1]).'</td></tr>';
	}
	if (!empty($activity['last'])) {
		$out .= '<tr class="liste_titre"><td colspan="3">'.$langs->trans('AreaActLast').'</td></tr>';
		foreach ($activity['last'] as $row) {
			$out .= '<tr class="oddeven"><td class="nowraponall">'.dol_print_date($row['date'], 'day').'</td>';
			$out .= '<td class="tdoverflowmax150"><a href="'.dol_escape_htmltag($row['url']).'">'.img_picto('', $row['icon'], 'class="pictofixedwidth"').dol_escape_htmltag(dolifarmRefText($row['ref'])).'</a></td>';
			$out .= '<td class="tdoverflowmax200 opacitymedium" title="'.dol_escape_htmltag($row['label']).'">'.dol_escape_htmltag($row['type'].($row['label'] !== '' ? ' - '.$row['label'] : '')).'</td></tr>';
		}
	}
	return $out.dolifarmAreaBoxEnd();
}

/**
 * Box "External databases"
 *
 * @param	array<int,array<string,mixed>>	$rows	Result of dolifarmAreaExternal()
 * @param	User							$user	User
 * @param	Translate						$langs	Languages
 * @return	string
 */
function dolifarmAreaExternalHtml($rows, $user, $langs)
{
	if (empty($rows)) {
		return '';
	}
	$url = (!empty($user->admin) ? DOL_URL_ROOT.'/cron/list.php?search_module_name=dolifarm' : '');
	// Summary: the sources to check (error, late), else all up to date; the sources not configured apart
	$nb = array('ok' => 0, 'late' => 0, 'error' => 0, 'off' => 0);
	foreach ($rows as $row) {
		$nb[$row['state']] = ($nb[$row['state']] ?? 0) + 1;
	}
	$tocheck = $nb['error'] + $nb['late'];
	$summary = '<span class="dolifarm-ext-title">'.img_picto('', 'fa-sync-alt', 'class="pictofixedwidth"').$langs->trans('AreaBoxExternal').'</span>';
	if ($tocheck) {
		$summary .= '<span class="dolifarm-dash-chip '.($nb['error'] ? 'err' : 'warn').'">'.$langs->trans('AreaExtToCheck', $tocheck).'</span>';
	} elseif ($nb['ok']) {
		$summary .= '<span class="dolifarm-dash-chip ok">'.$langs->trans('AreaExtAllOk').'</span>';
	}
	if ($nb['off']) {
		$summary .= '<span class="dolifarm-dash-chip">'.$langs->trans('AreaExtOffNb', $nb['off']).'</span>';
	}
	if ($url) {
		$summary .= '<a href="'.dol_escape_htmltag($url).'" title="'.dol_escape_htmltag($langs->trans('AreaExtJobs')).'">'.img_picto('', 'fa-external-link-alt', 'class="opacitymedium"').'</a>';
	}
	$out = '<details class="dolifarm-ext dolifarm-dash-card"'.($tocheck ? ' open' : '').'><summary>'.$summary.'</summary>';
	$out .= '<div class="dolifarm-dash-scroll"><table class="noborder centpercent">';
	$out .= '<tr class="liste_titre"><td>'.$langs->trans('AreaExtSource').'</td><td>'.$langs->trans('AreaExtData').'</td><td class="center">'.$langs->trans('AreaExtLastRun').'</td>';
	$out .= '<td class="center">'.$langs->trans('AreaExtNextRun').'</td><td></td><td class="right">'.$langs->trans('Status').'</td></tr>';
	foreach ($rows as $row) {
		$source = dol_escape_htmltag($row['source']).' <span class="opacitymedium small">'.dol_escape_htmltag($row['module']).'</span>';
		$out .= '<tr class="oddeven"><td>'.($row['url'] ? '<a href="'.dol_escape_htmltag($row['url']).'">'.$source.'</a>' : $source).'</td>';
		$out .= '<td class="wordbreak">'.dol_escape_htmltag($row['data']).'</td>';
		$out .= '<td class="center nowraponall">'.($row['lastrun'] ? dol_print_date($row['lastrun'], 'dayhour') : '<span class="opacitymedium">'.$langs->trans('AreaExtNever').'</span>').'</td>';
		$out .= '<td class="center nowraponall">'.($row['nextrun'] ? dol_print_date($row['nextrun'], 'dayhour') : '').'</td>';
		$out .= '<td class="opacitymedium small">'.dol_escape_htmltag($row['message']).'</td>';
		$out .= '<td class="right nowraponall">'.dolifarmAreaBadge($row['state'], $langs).'</td></tr>';
	}
	return $out.'</table></div></details>';
}

/**
 * A date kept as text (YYYY-MM-DD) in the format of the user
 *
 * @param	string	$text	Date
 * @return	string
 */
function dolifarmAreaDay($text)
{
	return (preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($text)) ? dol_print_date(dol_stringtotime(trim($text).' 00:00:00'), 'day') : $text);
}

/**
 * Whole number with the thousands separator of the language (plain text: the space is a non-breaking space)
 *
 * @param	int			$number	Number
 * @param	Translate	$langs	Language
 * @return	string
 */
function dolifarmAreaNumber($number, $langs)
{
	$sep = $langs->transnoentitiesnoconv('SeparatorThousand');
	$sep = ($sep == 'Space' ? "\u{00A0}" : ($sep == 'None' || $sep == 'SeparatorThousand' ? '' : $sep));
	return number_format((int) $number, 0, '', $sep);
}

/**
 * Page to open after the login (setup DOLIFARM_LOGIN_PAGE)
 *
 * 'start': Help me; 'area': the area of doliFarm; 'auto' (default): Help me until the required steps of the setup
 * are done, then the area.
 *
 * @param	DoliDB	$db		Database handler
 * @param	User	$user	User
 * @return	string			Url relative to the web root of Dolibarr
 */
function dolifarmLoginPageUrl($db, $user)
{
	$mode = getDolGlobalString('DOLIFARM_LOGIN_PAGE', 'auto');
	if (!in_array($mode, array('start', 'area', 'auto'), true)) {
		$mode = 'auto';	// Empty or unknown value: the default
	}
	$area = dol_buildpath('/dolifarm/dolifarmindex.php', 1);
	if ($mode == 'area') {
		return $area;
	}
	if ($mode == 'auto') {
		foreach (dolifarmStartSteps($db, $user) as $step) {
			if (!$step['optional'] && !$step['done']) {
				return dol_buildpath('/dolifarm/dolifarm_start.php', 1);
			}
		}
		return $area;
	}
	return dol_buildpath('/dolifarm/dolifarm_start.php', 1);
}
