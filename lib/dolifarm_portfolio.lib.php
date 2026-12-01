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
 * \file    dolifarm/lib/dolifarm_portfolio.lib.php
 * \ingroup dolifarm
 * \brief   Portfolio of the PROFESSIONAL dashboard (audit 01, DASH-05, DASH-10): state of each farm (critical, needs
 *          attention, regular) with its reasons, summary, filters. Built with one query for each rule grouped by farm,
 *          for portfolios of some hundreds of farms.
 *
 *  Rules (thresholds in the setup of doliFarm):
 *  - critical: something expired (dossier, organic certificate, licence, machine checks...), stock movements to
 *    regularize, revoked plant protection products in stock, drafts of the register older than 30 days;
 *  - needs attention: expiry dates within DOLIFARM_DASH_EXPIRY_DAYS, drafts older than DOLIFARM_DASH_DRAFT_DAYS, plans in
 *    progress without records for DOLIFARM_DASH_IDLE_DAYS, no farm dossier, organic farm without certificate,
 *    organic inspections to close or with non-conformities;
 *  - regular: the rest.
 */

/**
 * Thresholds of the rules (days)
 *
 * @return	array{expiry:int,draft:int,idle:int}
 */
function dolifarmPortfolioThresholds()
{
	// Empty or not valid: the default
	$days = function ($name, $default) {
		$value = getDolGlobalInt($name, $default);
		return ($value > 0 ? $value : $default);
	};
	return array('expiry' => $days('DOLIFARM_DASH_EXPIRY_DAYS', 30), 'draft' => $days('DOLIFARM_DASH_DRAFT_DAYS', 7), 'idle' => $days('DOLIFARM_DASH_IDLE_DAYS', 30));
}

/**
 * State of each farm of the portfolio
 *
 * @param	DoliDB				$db		Database handler
 * @param	User				$user	User
 * @param	Translate			$langs	Languages
 * @param	array<int,string>	$farms	Farms: id => name
 * @return	array<int,array<string,mixed>>	Rows by id of the farm: socid, name, level (2 critical, 1 attention, 0 regular),
 *											reasons (level, text), sales, province, provinceid, organic, processor,
 *											expiries, nextexpiry, anomalies, drafts, lastactivity
 */
function dolifarmPortfolioRows($db, $user, $langs, array $farms)
{
	$langs->loadLangs(array('dolifarm@dolifarm'));
	$rows = array();
	if (empty($farms)) {
		return $rows;
	}
	$p = $db->prefix();
	$in = dolifarmAreaIn($db, array_keys($farms));
	$now = dol_now();
	$th = dolifarmPortfolioThresholds();
	$legaldays = DOLIFARM_AREA_DRAFT_TREATMENT_DAYS;

	foreach ($farms as $socid => $name) {
		$rows[$socid] = array('socid' => $socid, 'name' => $name, 'level' => 0, 'reasons' => array(), 'sales' => array(), 'province' => '', 'provinceid' => 0,
			'organic' => false, 'processor' => false, 'expiries' => 0, 'nextexpiry' => null, 'anomalies' => 0, 'drafts' => 0, 'lastactivity' => null);
	}
	$reason = function ($socid, $level, $text) use (&$rows) {
		if (isset($rows[$socid])) {
			$rows[$socid]['reasons'][] = array($level, $text);
			$rows[$socid]['level'] = max($rows[$socid]['level'], $level);
		}
	};

	// Province and type of the farm
	$sql = "SELECT s.rowid, s.fk_departement, d.nom as province, t.code as typent FROM ".$p."societe as s";
	$sql .= " LEFT JOIN ".$p."c_departements as d ON d.rowid = s.fk_departement";
	$sql .= " LEFT JOIN ".$p."c_typent as t ON t.id = s.fk_typent";
	$sql .= " WHERE s.rowid IN (".$in.")";
	foreach (dolifarmAreaRows($db, $sql) as $obj) {
		$rows[(int) $obj->rowid]['province'] = (string) $obj->province;
		$rows[(int) $obj->rowid]['provinceid'] = (int) $obj->fk_departement;
		$rows[(int) $obj->rowid]['processor'] = ($obj->typent == 'TE_PROCESSOR');
	}
	// Technicians: the sales representatives of the third party
	$sql = "SELECT sc.fk_soc, u.rowid, u.firstname, u.lastname, u.login FROM ".$p."societe_commerciaux as sc";
	$sql .= " INNER JOIN ".$p."user as u ON u.rowid = sc.fk_user WHERE sc.fk_soc IN (".$in.") ORDER BY u.lastname, u.firstname";
	foreach (dolifarmAreaRows($db, $sql) as $obj) {
		$rows[(int) $obj->fk_soc]['sales'][(int) $obj->rowid] = (trim($obj->firstname.' '.$obj->lastname) ?: (string) $obj->login);
	}

	// Farm dossier
	$withdossier = array();
	foreach (dolifarmAreaRows($db, "SELECT DISTINCT d.fk_soc FROM ".$p."dolifarm_farmdossier as d WHERE d.fk_soc IN (".$in.") AND d.entity IN (".getEntity('dolifarmfarmdossier').") AND d.status IN (0, 1)") as $obj) {
		$withdossier[(int) $obj->fk_soc] = true;
	}
	foreach ($rows as $socid => $row) {
		if (empty($withdossier[$socid])) {
			$reason($socid, 1, $langs->transnoentities('PortReasonNoDossier'));
		}
	}

	// Organic farms: plots organic or in conversion, or a certificate
	$certs = array();
	$resql = $db->query("SELECT x.fk_object, x.dolifarm_bio_cert as cert FROM ".$p."societe_extrafields as x WHERE x.fk_object IN (".$in.") AND ((x.dolifarm_bio_cert IS NOT NULL AND x.dolifarm_bio_cert <> '') OR x.dolifarm_bio_cert_end IS NOT NULL)");
	if ($resql) {
		while ($obj = $db->fetch_object($resql)) {
			$certs[(int) $obj->fk_object] = (string) $obj->cert;
			$rows[(int) $obj->fk_object]['organic'] = true;
		}
		$db->free($resql);
	}
	foreach (dolifarmAreaRows($db, "SELECT DISTINCT t.fk_soc FROM ".$p."dolifarm_plot as t WHERE t.fk_soc IN (".$in.") AND t.entity IN (".getEntity('dolifarmplot').") AND t.status IN (0, 1) AND t.fk_status_bio IS NOT NULL AND t.fk_status_bio <> '' AND t.fk_status_bio <> 'CONV'") as $obj) {
		$rows[(int) $obj->fk_soc]['organic'] = true;
		if (!isset($certs[(int) $obj->fk_soc]) || $certs[(int) $obj->fk_soc] === '') {
			$reason((int) $obj->fk_soc, 1, $langs->transnoentities('PortReasonNoCert'));
		}
	}

	// Expiry dates: expired = critical, within the threshold = needs attention
	$limit = dol_time_plus_duree(dol_get_first_hour($now), $th['expiry'], 'd');
	foreach (dolifarmExpiryList($db, $user) as $exp) {
		$socid = ($exp['def']['element'] == 'societe' ? $exp['id'] : $exp['fk_soc']);
		if (!isset($rows[$socid]) || $exp['def']['milestone']) {
			continue;
		}
		if ($exp['state'] == 'overdue') {
			$reason($socid, 2, $langs->transnoentities('PortReasonExpired', $langs->transnoentities($exp['def']['label']), dol_print_date($exp['date'], 'day')));
		} elseif ($exp['date'] <= $limit) {
			$reason($socid, 1, $langs->transnoentities('PortReasonExpiring', $langs->transnoentities($exp['def']['label']), dol_print_date($exp['date'], 'day')));
		} else {
			continue;
		}
		$rows[$socid]['expiries']++;
		if ($exp['state'] != 'overdue' && ($rows[$socid]['nextexpiry'] === null || $exp['date'] < $rows[$socid]['nextexpiry'])) {
			$rows[$socid]['nextexpiry'] = $exp['date'];
		}
	}

	// Revoked plant protection products in the warehouses of the farms
	if (isModEnabled('stock') && $user->hasRight('dolifarm', 'dolifarmagrodrug', 'read')) {
		$sql = "SELECT d.fk_soc, COUNT(DISTINCT a.rowid) as nb FROM ".$p."dolifarm_agrodrug as a";
		$sql .= " INNER JOIN ".$p."product_stock as ps ON ps.fk_product = a.fk_product AND ps.reel > 0";
		$sql .= " INNER JOIN ".$p."dolifarm_farmdossier as d ON d.fk_warehouse_inputs = ps.fk_entrepot AND d.status IN (0, 1)";
		$sql .= " WHERE d.fk_soc IN (".$in.") AND a.entity IN (".getEntity('dolifarmagrodrug').") AND a.date_revocation IS NOT NULL AND a.date_revocation <= '".$db->idate($now)."'";
		$sql .= " GROUP BY d.fk_soc";
		foreach (dolifarmAreaRows($db, $sql) as $obj) {
			$reason((int) $obj->fk_soc, 2, $langs->transnoentities('PortReasonRevoked', (int) $obj->nb));
			$rows[(int) $obj->fk_soc]['anomalies'] += (int) $obj->nb;
		}
	}

	if (isModEnabled('dolitrace')) {
		$draftlimit = "'".$db->idate(dol_time_plus_duree($now, -$th['draft'], 'd'))."'";
		$legallimit = "'".$db->idate(dol_time_plus_duree($now, -$legaldays, 'd'))."'";
		$idlelimit = "'".$db->idate(dol_time_plus_duree($now, -$th['idle'], 'd'))."'";
		$stock = $drafts = $legal = $last = array();
		$readtreat = $user->hasRight('dolitrace', 'dolitracetreatment', 'read');
		$readop = $user->hasRight('dolitrace', 'dolitraceoperation', 'read');
		$readharv = $user->hasRight('dolitrace', 'dolitraceharvest', 'read');

		if ($readtreat) {
			// Stock movements to regularize
			$sql = "SELECT t.fk_soc, COUNT(DISTINCT t.rowid) as nb FROM ".$p."dolitrace_treatment_product as tp INNER JOIN ".$p."dolitrace_treatment as t ON t.rowid = tp.fk_treatment";
			$sql .= " WHERE t.fk_soc IN (".$in.") AND t.entity IN (".getEntity('dolitracetreatment').") AND tp.stock_status = 2 GROUP BY t.fk_soc";
			foreach (dolifarmAreaRows($db, $sql) as $obj) {
				$stock[(int) $obj->fk_soc] = ($stock[(int) $obj->fk_soc] ?? 0) + (int) $obj->nb;
			}
			// Drafts: older than the legal delay of the record (critical) or than the threshold (needs attention); last record
			$sql = "SELECT t.fk_soc, SUM(CASE WHEN t.status = 0 AND t.date_creation < ".$legallimit." THEN 1 ELSE 0 END) as legal,";
			$sql .= " SUM(CASE WHEN t.status = 0 AND t.date_creation < ".$draftlimit." THEN 1 ELSE 0 END) as old, MAX(CASE WHEN t.status = 1 THEN t.date_start END) as last";
			$sql .= " FROM ".$p."dolitrace_treatment as t WHERE t.fk_soc IN (".$in.") AND t.entity IN (".getEntity('dolitracetreatment').") GROUP BY t.fk_soc";
			foreach (dolifarmAreaRows($db, $sql) as $obj) {
				$legal[(int) $obj->fk_soc] = (int) $obj->legal;
				$drafts[(int) $obj->fk_soc] = ($drafts[(int) $obj->fk_soc] ?? 0) + (int) $obj->old - (int) $obj->legal;
				$last[(int) $obj->fk_soc][] = $db->jdate($obj->last);
			}
		}
		if ($readop) {
			$sql = "SELECT c.fk_soc, SUM(CASE WHEN o.stock_status = 2 THEN 1 ELSE 0 END) as stock, SUM(CASE WHEN o.status = 0 AND COALESCE(o.datec, o.tms) < ".$draftlimit." THEN 1 ELSE 0 END) as old,";
			$sql .= " MAX(CASE WHEN o.status = 1 THEN o.date_op END) as last";
			$sql .= " FROM ".$p."dolitrace_operation as o INNER JOIN ".$p."dolitrace_cropplan as c ON c.rowid = o.fk_cropplan";
			$sql .= " WHERE c.fk_soc IN (".$in.") AND o.entity IN (".getEntity('dolitraceoperation').") GROUP BY c.fk_soc";
			foreach (dolifarmAreaRows($db, $sql) as $obj) {
				$stock[(int) $obj->fk_soc] = ($stock[(int) $obj->fk_soc] ?? 0) + (int) $obj->stock;
				$drafts[(int) $obj->fk_soc] = ($drafts[(int) $obj->fk_soc] ?? 0) + (int) $obj->old;
				$last[(int) $obj->fk_soc][] = $db->jdate($obj->last);
			}
		}
		if ($readharv) {
			$sql = "SELECT c.fk_soc, SUM(CASE WHEN h.status = 0 AND COALESCE(h.datec, h.tms) < ".$draftlimit." THEN 1 ELSE 0 END) as old, MAX(CASE WHEN h.status = 1 THEN h.date_harvest END) as last";
			$sql .= " FROM ".$p."dolitrace_harvest as h INNER JOIN ".$p."dolitrace_cropplan as c ON c.rowid = h.fk_cropplan";
			$sql .= " WHERE c.fk_soc IN (".$in.") AND h.entity IN (".getEntity('dolitraceharvest').") GROUP BY c.fk_soc";
			foreach (dolifarmAreaRows($db, $sql) as $obj) {
				$drafts[(int) $obj->fk_soc] = ($drafts[(int) $obj->fk_soc] ?? 0) + (int) $obj->old;
				$last[(int) $obj->fk_soc][] = $db->jdate($obj->last);
			}
		}
		foreach ($rows as $socid => $row) {
			if (!empty($stock[$socid])) {
				$reason($socid, 2, $langs->transnoentities('PortReasonStock', $stock[$socid]));
				$rows[$socid]['anomalies'] += $stock[$socid];
			}
			if (!empty($legal[$socid])) {
				$reason($socid, 2, $langs->transnoentities('PortReasonLegalDrafts', $legaldays, $legal[$socid]));
			}
			if (!empty($drafts[$socid])) {
				$reason($socid, 1, $langs->transnoentities('PortReasonDrafts', $th['draft'], $drafts[$socid]));
			}
			$rows[$socid]['drafts'] = ($legal[$socid] ?? 0) + ($drafts[$socid] ?? 0);
			if (!empty($last[$socid])) {
				$rows[$socid]['lastactivity'] = max(array_map('intval', $last[$socid])) ?: null;
			}
		}

		// Plans in progress without records in the last days (operations, treatments, harvests of the plan)
		if ($user->hasRight('dolitrace', 'dolitracecropplan', 'read')) {
			$sql = "SELECT c.fk_soc, COUNT(c.rowid) as nb FROM ".$p."dolitrace_cropplan as c";
			$sql .= " WHERE c.fk_soc IN (".$in.") AND c.entity IN (".getEntity('dolitracecropplan').") AND c.status = 1";
			$sql .= " AND (c.date_start IS NULL OR c.date_start < ".$idlelimit.")";
			$sql .= " AND NOT EXISTS (SELECT 1 FROM ".$p."dolitrace_operation as o WHERE o.fk_cropplan = c.rowid AND o.date_op >= ".$idlelimit.")";
			$sql .= " AND NOT EXISTS (SELECT 1 FROM ".$p."dolitrace_treatment as t WHERE t.fk_cropplan = c.rowid AND t.date_start >= ".$idlelimit.")";
			$sql .= " AND NOT EXISTS (SELECT 1 FROM ".$p."dolitrace_harvest as h WHERE h.fk_cropplan = c.rowid AND h.date_harvest >= ".$idlelimit.")";
			$sql .= " GROUP BY c.fk_soc";
			foreach (dolifarmAreaRows($db, $sql) as $obj) {
				$reason((int) $obj->fk_soc, 1, $langs->transnoentities('PortReasonIdlePlans', $th['idle'], (int) $obj->nb));
			}
		}

		// Organic inspections to close, or with non-conformities in the last 12 months
		if ($user->hasRight('dolitrace', 'dolitracebioinspection', 'read')) {
			$sql = "SELECT i.fk_soc, COUNT(i.rowid) as nb FROM ".$p."dolitrace_bioinspection as i";
			$sql .= " WHERE i.fk_soc IN (".$in.") AND i.entity IN (".getEntity('dolitracebioinspection').")";
			$sql .= " AND (i.status = 0 OR (i.outcome = 'NONCONFORM' AND i.date_inspection >= '".$db->idate(dol_time_plus_duree($now, -1, 'y'))."'))";
			$sql .= " GROUP BY i.fk_soc";
			foreach (dolifarmAreaRows($db, $sql) as $obj) {
				$reason((int) $obj->fk_soc, 1, $langs->transnoentities('PortReasonInspections', (int) $obj->nb));
			}
		}
	}

	// Processing (module MRP), for the farms that process: manufacturing orders of the farm (third party of the order
	// or warehouse of its farm dossier) in progress, stopped without consumption, consumed without finished product
	if (isModEnabled('mrp') && $user->hasRight('mrp', 'read')) {
		$whfarm = array();
		$sql = "SELECT d.fk_soc, d.fk_warehouse_inputs, d.fk_warehouse_products FROM ".$p."dolifarm_farmdossier as d";
		$sql .= " WHERE d.fk_soc IN (".$in.") AND d.entity IN (".getEntity('dolifarmfarmdossier').") AND d.status IN (0, 1)";
		foreach (dolifarmAreaRows($db, $sql) as $obj) {
			foreach (array($obj->fk_warehouse_inputs, $obj->fk_warehouse_products) as $id) {
				if ((int) $id > 0) {
					$whfarm[(int) $id] = (int) $obj->fk_soc;
				}
			}
		}
		$processdays = (getDolGlobalInt('DOLIFARM_DASH_PROCESS_DAYS', 30) > 0 ? getDolGlobalInt('DOLIFARM_DASH_PROCESS_DAYS', 30) : 30);
		$sql = "SELECT m.fk_soc, m.fk_warehouse, m.status,";
		$sql .= " CASE WHEN m.status = 1 AND m.date_valid < '".$db->idate(dol_time_plus_duree($now, -$processdays, 'd'))."'";
		$sql .= " AND NOT EXISTS (SELECT 1 FROM ".$p."mrp_production as c WHERE c.fk_mo = m.rowid AND c.role = 'consumed') THEN 1 ELSE 0 END as stopped,";
		$sql .= " CASE WHEN m.status = 2 AND EXISTS (SELECT 1 FROM ".$p."mrp_production as c WHERE c.fk_mo = m.rowid AND c.role = 'consumed')";
		$sql .= " AND NOT EXISTS (SELECT 1 FROM ".$p."mrp_production as c WHERE c.fk_mo = m.rowid AND c.role = 'produced') THEN 1 ELSE 0 END as noproduct";
		$sql .= " FROM ".$p."mrp_mo as m WHERE m.entity IN (".getEntity('mo').") AND m.status IN (1, 2)";
		$sql .= " AND (m.fk_soc IN (".$in.")".($whfarm ? " OR m.fk_warehouse IN (".implode(',', array_keys($whfarm)).")" : "").")";
		$mos = array();
		foreach (dolifarmAreaRows($db, $sql) as $obj) {
			$socid = (isset($rows[(int) $obj->fk_soc]) ? (int) $obj->fk_soc : ($whfarm[(int) $obj->fk_warehouse] ?? 0));
			if (!$socid) {
				continue;
			}
			$mos[$socid] = $mos[$socid] ?? array('open' => 0, 'stopped' => 0, 'noproduct' => 0);
			$mos[$socid]['open']++;
			$mos[$socid]['stopped'] += (int) $obj->stopped;
			$mos[$socid]['noproduct'] += (int) $obj->noproduct;
		}
		foreach ($mos as $socid => $nb) {
			if ($nb['stopped']) {
				$reason($socid, 1, $langs->transnoentities('PortReasonMoStopped', $processdays, $nb['stopped']));
			}
			if ($nb['noproduct']) {
				$reason($socid, 1, $langs->transnoentities('PortReasonMoNoProduct', $nb['noproduct']));
			}
			$reason($socid, 0, $langs->transnoentities('PortReasonMoOpen', $nb['open']));
			$rows[$socid]['processor'] = true;
		}
	}

	// The most serious reason first
	foreach ($rows as $socid => $row) {
		usort($rows[$socid]['reasons'], function ($a, $b) {
			return $b[0] <=> $a[0];
		});
	}
	return $rows;
}

/**
 * Filters of the portfolio, from the request
 *
 * @return	array{search_name:string,search_province:int,search_level:string,search_type:string,search_expiry:int,page:int}
 */
function dolifarmPortfolioFilters()
{
	$level = GETPOST('search_level', 'aZ09');
	$type = GETPOST('search_type', 'aZ09');
	return array(
		'search_name' => trim(GETPOST('search_name', 'alphanohtml')),
		'search_province' => max(0, GETPOSTINT('search_province')),
		'search_level' => (in_array($level, array('critical', 'attention', 'regular', 'toaction'), true) ? $level : ''),
		'search_type' => (in_array($type, array('organic', 'processor', 'farm'), true) ? $type : ''),
		'search_expiry' => (GETPOSTINT('search_expiry') ? 1 : 0),
		'page' => max(0, GETPOSTINT('page')),
	);
}

/**
 * Rows that match the filters (all but the state, used by the summary), sorted: the most serious first
 *
 * @param	array<int,array<string,mixed>>	$rows		Result of dolifarmPortfolioRows()
 * @param	array<string,mixed>				$filters	Result of dolifarmPortfolioFilters()
 * @return	array<int,array<string,mixed>>
 */
function dolifarmPortfolioFilter(array $rows, array $filters)
{
	$out = array();
	foreach ($rows as $row) {
		if ($filters['search_name'] !== '' && stripos($row['name'], $filters['search_name']) === false) {
			continue;
		}
		if ($filters['search_province'] && $row['provinceid'] != $filters['search_province']) {
			continue;
		}
		if (($filters['search_type'] == 'organic' && !$row['organic']) || ($filters['search_type'] == 'processor' && !$row['processor']) || ($filters['search_type'] == 'farm' && $row['processor'])) {
			continue;
		}
		if ($filters['search_expiry'] && !$row['expiries']) {
			continue;
		}
		$out[] = $row;
	}
	usort($out, function ($a, $b) {
		return ($b['level'] <=> $a['level']) ?: (count($b['reasons']) <=> count($a['reasons'])) ?: strcasecmp($a['name'], $b['name']);
	});
	return $out;
}

/**
 * Summary of the portfolio and list of the farms to check, with filters and pages
 *
 * @param	array<int,array<string,mixed>>	$allrows	Rows of all the farms (dolifarmPortfolioRows())
 * @param	array<string,mixed>				$filters	Filters
 * @param	int								$sale		Filter on the sales representative (kept in the links)
 * @param	Translate						$langs		Languages
 * @param	int								$limit		Farms by page
 * @return	string
 */
function dolifarmPortfolioHtml(array $allrows, array $filters, $sale, $langs, $limit = 25)
{
	// Provinces of all the farms, for the filter
	$provinces = array();
	foreach ($allrows as $row) {
		if ($row['provinceid']) {
			$provinces[$row['provinceid']] = $row['province'];
		}
	}
	asort($provinces);
	$rows = dolifarmPortfolioFilter($allrows, $filters);
	$levels = array(2 => 'critical', 1 => 'attention', 0 => 'regular');
	$counts = array('critical' => 0, 'attention' => 0, 'regular' => 0);
	foreach ($rows as $row) {
		$counts[$levels[$row['level']]]++;
	}
	$self = dol_buildpath('/dolifarm/dolifarmindex.php', 1);
	$params = array_filter(array_merge($filters, array('search_sale' => $sale, 'page' => 0)), function ($v) {
		return $v !== '' && $v !== 0 && $v !== null;
	});
	$link = function (array $changes) use ($self, $params) {
		$q = array_filter(array_merge($params, $changes), function ($v) {
			return $v !== '' && $v !== 0 && $v !== null;
		});
		return $self.'?socid=0'.($q ? '&'.http_build_query($q) : '');
	};

	// Summary: managed, regular, needs attention, critical (a click filters the list)
	$tiles = array(
		array('', count($rows), 'PortManaged', '#455a64', 'fa-building'),
		array('regular', $counts['regular'], 'PortRegular', '#2e7d32', 'fa-check-circle'),
		array('attention', $counts['attention'], 'PortAttention', '#ef6c00', 'fa-exclamation-circle'),
		array('critical', $counts['critical'], 'PortCritical', '#c62828', 'fa-times-circle'),
	);
	$out = '<div class="dolifarm-port-tiles">';
	foreach ($tiles as $tile) {
		$selected = ($filters['search_level'] === $tile[0]);
		$out .= '<a class="dolifarm-port-tile'.($selected ? ' dolifarm-port-selected' : '').'" style="border-top-color: '.$tile[3].'" href="'.dol_escape_htmltag($link(array('search_level' => $tile[0]))).'">';
		$out .= '<span class="dolifarm-port-nb" style="color: '.$tile[3].'">'.img_picto('', $tile[4], 'class="pictofixedwidth"').((int) $tile[1]).'</span>';
		$out .= '<span class="dolifarm-port-label">'.$langs->trans($tile[2]).'</span></a>';
	}
	$out .= '</div>';

	// Rows of the state chosen
	if ($filters['search_level'] !== '') {
		$rows = array_values(array_filter($rows, function ($row) use ($filters, $levels) {
			return ($filters['search_level'] == 'toaction' ? $row['level'] > 0 : $levels[$row['level']] == $filters['search_level']);
		}));
	}

	// Filters
	$out .= '<form method="GET" action="'.dol_escape_htmltag($self).'" class="dolifarm-port-filters">';
	$out .= '<input type="hidden" name="socid" value="0">';
	if ($sale) {
		$out .= '<input type="hidden" name="search_sale" value="'.((int) $sale).'">';
	}
	$out .= '<input type="text" name="search_name" class="flat maxwidth150" placeholder="'.dol_escape_htmltag($langs->trans('ThirdParty')).'" value="'.dol_escape_htmltag($filters['search_name']).'"> ';
	$out .= '<select name="search_province" class="flat maxwidth150"><option value="0">'.$langs->trans('PortAllProvinces').'</option>';
	foreach ($provinces as $id => $label) {
		$out .= '<option value="'.((int) $id).'"'.($filters['search_province'] == $id ? ' selected' : '').'>'.dol_escape_htmltag($label).'</option>';
	}
	if ($filters['search_province'] && !isset($provinces[$filters['search_province']])) {
		$out .= '<option value="'.((int) $filters['search_province']).'" selected>'.((int) $filters['search_province']).'</option>';
	}
	$out .= '</select> ';
	$out .= '<select name="search_level" class="flat"><option value="">'.$langs->trans('PortAllStates').'</option>';
	foreach (array('toaction' => 'PortToAction', 'critical' => 'PortCritical', 'attention' => 'PortAttention', 'regular' => 'PortRegular') as $code => $label) {
		$out .= '<option value="'.$code.'"'.($filters['search_level'] === $code ? ' selected' : '').'>'.$langs->trans($label).'</option>';
	}
	$out .= '</select> ';
	$out .= '<select name="search_type" class="flat"><option value="">'.$langs->trans('PortAllTypes').'</option>';
	foreach (array('farm' => 'PortTypeFarm', 'organic' => 'PortTypeOrganic', 'processor' => 'PortTypeProcessor') as $code => $label) {
		$out .= '<option value="'.$code.'"'.($filters['search_type'] === $code ? ' selected' : '').'>'.$langs->trans($label).'</option>';
	}
	$out .= '</select> ';
	$th = dolifarmPortfolioThresholds();
	$out .= '<label class="nowraponall"><input type="checkbox" name="search_expiry" value="1"'.($filters['search_expiry'] ? ' checked' : '').'> '.$langs->trans('PortWithExpiry', $th['expiry']).'</label> ';
	$out .= '<input type="submit" class="button small" value="'.dol_escape_htmltag($langs->trans('Search')).'"> ';
	$out .= '<a href="'.dol_escape_htmltag($self.'?socid=0'.($sale ? '&search_sale='.((int) $sale) : '')).'">'.$langs->trans('RemoveFilter').'</a>';
	$out .= '</form>';

	// List of the farms to check, by pages
	$total = count($rows);
	$pages = max(1, (int) ceil($total / $limit));
	$page = min($filters['page'], $pages - 1);
	$title = $langs->trans('PortFarmsToCheck').' ('.$total.')';
	if ($pages > 1) {
		$title .= ' - '.$langs->trans('Page').' '.($page + 1).'/'.$pages;
	}
	$out .= dolifarmAreaBoxStart($title, 'company', 9);
	$out .= '<tr class="liste_titre"><td>'.$langs->trans('ThirdParty').'</td><td>'.$langs->trans('Status').'</td><td>'.$langs->trans('PortReason').'</td>';
	$out .= '<td>'.$langs->trans('PortTechnician').'</td><td>'.$langs->trans('PortProvince').'</td><td class="center">'.$langs->trans('AreaExpiries').'</td>';
	$out .= '<td class="center">'.$langs->trans('PortAnomalies').'</td><td class="center">'.$langs->trans('PortDrafts').'</td><td class="center">'.$langs->trans('PortLastActivity').'</td></tr>';
	if ($total == 0) {
		$out .= '<tr class="oddeven"><td colspan="9" class="center opacitymedium">'.$langs->trans('NoRecordFound').'</td></tr>';
	}
	$badges = array(2 => array('PortCritical', 'status8'), 1 => array('PortAttention', 'status1'), 0 => array('PortRegular', 'status4'));
	foreach (array_slice($rows, $page * $limit, $limit) as $row) {
		$url = $self.'?socid='.((int) $row['socid']);
		$out .= '<tr class="oddeven"><td class="tdoverflowmax200"><a href="'.dol_escape_htmltag($url).'" title="'.dol_escape_htmltag($langs->trans('AreaSeeFarm')).'">'.img_picto('', 'company', 'class="pictofixedwidth"').dol_escape_htmltag($row['name']).'</a>';
		$out .= ($row['organic'] ? ' '.img_picto($langs->trans('PortTypeOrganic'), 'fa-leaf', 'style="color: #2e7d32"') : '').($row['processor'] ? ' '.img_picto($langs->trans('PortTypeProcessor'), 'fa-industry', 'class="opacitymedium"') : '').'</td>';
		$out .= '<td class="nowraponall">'.dolGetBadge($langs->trans($badges[$row['level']][0]), '', $badges[$row['level']][1]).'</td>';
		$reasons = array_column($row['reasons'], 1);
		$first = (string) reset($reasons);
		$more = (count($reasons) > 1 ? ' <span class="badge badge-secondary classfortooltip" title="'.dol_escape_htmltag(implode('<br>', array_map('dol_escape_htmltag', array_slice($reasons, 1)))).'">+'.(count($reasons) - 1).'</span>' : '');
		$out .= '<td class="tdoverflowmax300" title="'.dol_escape_htmltag($first).'">'.dol_escape_htmltag($first).$more.'</td>';
		$out .= '<td class="tdoverflowmax150 opacitymedium">'.dol_escape_htmltag(implode(', ', $row['sales'])).'</td>';
		$out .= '<td class="tdoverflowmax100 opacitymedium">'.dol_escape_htmltag($row['province']).'</td>';
		$out .= '<td class="center nowraponall">'.($row['expiries'] ? dolGetBadge((string) $row['expiries'], '', 'warning').($row['nextexpiry'] ? ' <span class="opacitymedium small">'.dol_print_date($row['nextexpiry'], 'day').'</span>' : '') : '').'</td>';
		$out .= '<td class="center">'.($row['anomalies'] ? dolGetBadge((string) $row['anomalies'], '', 'danger') : '').'</td>';
		$out .= '<td class="center">'.($row['drafts'] ? dolGetBadge((string) $row['drafts'], '', 'info') : '').'</td>';
		$out .= '<td class="center nowraponall opacitymedium">'.($row['lastactivity'] ? dol_print_date($row['lastactivity'], 'day') : '').'</td></tr>';
	}
	if ($pages > 1) {
		$out .= '<tr class="oddeven"><td colspan="9" class="center">';
		$out .= ($page > 0 ? '<a class="paddingright" href="'.dol_escape_htmltag($link(array('page' => $page - 1))).'">'.img_picto('', 'fa-chevron-left', 'class="pictofixedwidth"').$langs->trans('Previous').'</a>' : '');
		$out .= ($page < $pages - 1 ? '<a class="paddingleft" href="'.dol_escape_htmltag($link(array('page' => $page + 1))).'">'.$langs->trans('Next').img_picto('', 'fa-chevron-right', 'class="paddingleft"').'</a>' : '');
		$out .= '</td></tr>';
	}
	$out .= dolifarmAreaBoxEnd();
	$out .= '<style>.dolifarm-port-tiles { display: flex; flex-wrap: wrap; gap: 10px; margin: 6px 0 10px 0; }';
	$out .= ' .dolifarm-port-tile { flex: 1 1 140px; display: flex; flex-direction: column; padding: 8px 12px; border: 1px solid #ddd; border-top: 4px solid; border-radius: 4px; text-decoration: none !important; }';
	$out .= ' .dolifarm-port-selected { background: rgba(0,0,0,0.04); box-shadow: inset 0 0 0 1px #999; } .dolifarm-port-nb { font-size: 1.6em; font-weight: bold; } .dolifarm-port-label { color: inherit; }';
	$out .= ' .dolifarm-port-filters { margin: 4px 0 8px 0; display: flex; flex-wrap: wrap; gap: 6px; align-items: center; }</style>';
	return $out;
}
