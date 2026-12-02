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
 * @param	array<int,string>	$farms		Farms: id => name
 * @param	?array<int,array{date:int,state:string,label:string,fk_soc:int}>	$expiries	Filled with the expiry dates counted (past or
 *																						within the threshold), by date
 * @return	array<int,array<string,mixed>>	Rows by id of the farm: socid, name, level (2 critical, 1 attention, 0 regular),
 *											reasons (level, text, area, code), sales, province, provincecode, provinceid,
 *											organic, processor, expiries, expired, nextexpiry, firstexpiry, anomalies, drafts,
 *											lastactivity, surface (ha), plots, plans (in progress), idleplans, stations,
 *											areas (code of area => worst level, -1 when the area is not used)
 */
function dolifarmPortfolioRows($db, $user, $langs, array $farms, ?array &$expiries = null)
{
	$langs->loadLangs(array('dolifarm@dolifarm'));
	$rows = array();
	$expiries = array();
	if (empty($farms)) {
		return $rows;
	}
	$p = $db->prefix();
	$in = dolifarmAreaIn($db, array_keys($farms));
	$now = dol_now();
	$th = dolifarmPortfolioThresholds();
	$legaldays = DOLIFARM_AREA_DRAFT_TREATMENT_DAYS;

	foreach ($farms as $socid => $name) {
		$rows[$socid] = array('socid' => $socid, 'name' => $name, 'level' => 0, 'reasons' => array(), 'sales' => array(), 'province' => '', 'provincecode' => '', 'provinceid' => 0,
			'organic' => false, 'processor' => false, 'expiries' => 0, 'expired' => 0, 'nextexpiry' => null, 'firstexpiry' => null, 'anomalies' => 0, 'drafts' => 0,
			'lastactivity' => null, 'surface' => 0.0, 'plots' => 0, 'plans' => 0, 'idleplans' => 0, 'stations' => 0, 'areas' => array());
	}
	// A reason: level, text, area of the map of control and code (for the most frequent problems, phase G6)
	$reason = function ($socid, $level, $text, $area = '', $code = '') use (&$rows) {
		if (isset($rows[$socid])) {
			$rows[$socid]['reasons'][] = array($level, $text, $area, $code);
			$rows[$socid]['level'] = max($rows[$socid]['level'], $level);
		}
	};

	// Province and type of the farm
	$sql = "SELECT s.rowid, s.fk_departement, d.nom as province, d.code_departement as provincecode, t.code as typent FROM ".$p."societe as s";
	$sql .= " LEFT JOIN ".$p."c_departements as d ON d.rowid = s.fk_departement";
	$sql .= " LEFT JOIN ".$p."c_typent as t ON t.id = s.fk_typent";
	$sql .= " WHERE s.rowid IN (".$in.")";
	foreach (dolifarmAreaRows($db, $sql) as $obj) {
		$rows[(int) $obj->rowid]['province'] = (string) $obj->province;
		$rows[(int) $obj->rowid]['provinceid'] = (int) $obj->fk_departement;
		$rows[(int) $obj->rowid]['provincecode'] = (string) $obj->provincecode;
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
			$reason($socid, 1, $langs->transnoentities('PortReasonNoDossier'), 'dossier', 'nodossier');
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
			$reason((int) $obj->fk_soc, 1, $langs->transnoentities('PortReasonNoCert'), 'bio', 'nocert');
		}
	}

	// Expiry dates: expired = critical, within the threshold = needs attention
	$limit = dol_time_plus_duree(dol_get_first_hour($now), $th['expiry'], 'd');
	foreach (dolifarmExpiryList($db, $user) as $exp) {
		$socid = ($exp['def']['element'] == 'societe' ? $exp['id'] : $exp['fk_soc']);
		if (!isset($rows[$socid]) || $exp['def']['milestone']) {
			continue;
		}
		// The organic certificate is of the area BIO, the others of the farm dossier
		$area = ($exp['def']['element'] == 'societe' ? 'bio' : 'dossier');
		if ($exp['state'] == 'overdue') {
			$reason($socid, 2, $langs->transnoentities('PortReasonExpired', $langs->transnoentities($exp['def']['label']), dol_print_date($exp['date'], 'day')), $area, 'expired');
			$rows[$socid]['expired']++;
		} elseif ($exp['date'] <= $limit) {
			$reason($socid, 1, $langs->transnoentities('PortReasonExpiring', $langs->transnoentities($exp['def']['label']), dol_print_date($exp['date'], 'day')), $area, 'expiring');
		} else {
			continue;
		}
		$expiries[] = array('date' => (int) $exp['date'], 'state' => (string) $exp['state'], 'fk_soc' => (int) $socid,
			'label' => $langs->transnoentities($exp['def']['label']).((string) $exp['label'] !== '' ? ': '.$exp['label'] : ''));
		$rows[$socid]['expiries']++;
		if ($rows[$socid]['firstexpiry'] === null || $exp['date'] < $rows[$socid]['firstexpiry']) {
			$rows[$socid]['firstexpiry'] = $exp['date'];
		}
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
			$reason((int) $obj->fk_soc, 2, $langs->transnoentities('PortReasonRevoked', (int) $obj->nb), 'chain', 'revoked');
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
				$reason($socid, 2, $langs->transnoentities('PortReasonStock', $stock[$socid]), 'chain', 'stock');
				$rows[$socid]['anomalies'] += $stock[$socid];
			}
			if (!empty($legal[$socid])) {
				$reason($socid, 2, $langs->transnoentities('PortReasonLegalDrafts', $legaldays, $legal[$socid]), 'notebook', 'legaldrafts');
			}
			if (!empty($drafts[$socid])) {
				$reason($socid, 1, $langs->transnoentities('PortReasonDrafts', $th['draft'], $drafts[$socid]), 'notebook', 'drafts');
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
				$reason((int) $obj->fk_soc, 1, $langs->transnoentities('PortReasonIdlePlans', $th['idle'], (int) $obj->nb), 'plans', 'idleplans');
				$rows[(int) $obj->fk_soc]['idleplans'] = (int) $obj->nb;
			}
		}

		// Treatments validated in the last 60 days with warnings: number saved at the validation (doliTrace 1.6.1), critical as decided (decision 4 of the audit 01)
		if ($readtreat && dolifarmPortfolioHasColumn($db, 'dolitrace_treatment', 'warnings_count')) {
			$sql = "SELECT t.fk_soc, COUNT(t.rowid) as nb FROM ".$p."dolitrace_treatment as t";
			$sql .= " WHERE t.fk_soc IN (".$in.") AND t.entity IN (".getEntity('dolitracetreatment').") AND t.status = 1 AND t.warnings_count > 0";
			$sql .= " AND t.date_start >= '".$db->idate(dol_time_plus_duree($now, -60, 'd'))."' GROUP BY t.fk_soc";
			foreach (dolifarmAreaRows($db, $sql) as $obj) {
				$reason((int) $obj->fk_soc, 2, $langs->transnoentities('PortReasonTreatWarnings', 60, (int) $obj->nb), 'notebook', 'treatwarnings');
			}
		}

		// Organic inspections to close, or with non-conformities in the last 12 months
		if ($user->hasRight('dolitrace', 'dolitracebioinspection', 'read')) {
			$sql = "SELECT i.fk_soc, COUNT(i.rowid) as nb FROM ".$p."dolitrace_bioinspection as i";
			$sql .= " WHERE i.fk_soc IN (".$in.") AND i.entity IN (".getEntity('dolitracebioinspection').")";
			$sql .= " AND (i.status = 0 OR (i.outcome = 'NONCONFORM' AND i.date_inspection >= '".$db->idate(dol_time_plus_duree($now, -1, 'y'))."'))";
			$sql .= " GROUP BY i.fk_soc";
			foreach (dolifarmAreaRows($db, $sql) as $obj) {
				$reason((int) $obj->fk_soc, 1, $langs->transnoentities('PortReasonInspections', (int) $obj->nb), 'bio', 'inspections');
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
		// Lots of harvest in the warehouses of the farm for more than the days, of products consumed by a bill of
		// materials: waiting for the processing (as in "Needs attention" of the dashboard of a farm)
		if (isModEnabled('dolitrace') && isModEnabled('bom') && isModEnabled('productbatch') && isModEnabled('stock') && $user->hasRight('stock', 'lire')) {
			$sql = "SELECT c.fk_soc, COUNT(DISTINCT pb.rowid) as nb FROM ".$p."product_batch as pb";
			$sql .= " INNER JOIN ".$p."product_stock as ps ON ps.rowid = pb.fk_product_stock";
			$sql .= " INNER JOIN ".$p."dolitrace_harvest as h ON h.fk_product_out = ps.fk_product AND (pb.batch = h.batch_number OR pb.batch LIKE CONCAT(h.batch_number, '-%'))";
			$sql .= " INNER JOIN ".$p."dolitrace_cropplan as c ON c.rowid = h.fk_cropplan";
			$sql .= " INNER JOIN ".$p."dolifarm_farmdossier as d ON d.fk_soc = c.fk_soc AND d.entity IN (".getEntity('dolifarmfarmdossier').") AND d.status IN (0, 1) AND (ps.fk_entrepot = d.fk_warehouse_inputs OR ps.fk_entrepot = d.fk_warehouse_products)";
			$sql .= " WHERE c.fk_soc IN (".$in.") AND h.status = 1 AND h.batch_number <> '' AND pb.qty > 0";
			$sql .= " AND h.date_harvest < '".$db->idate(dol_time_plus_duree($now, -$processdays, 'd'))."'";
			$sql .= " AND EXISTS (SELECT 1 FROM ".$p."bom_bomline as bl INNER JOIN ".$p."bom_bom as b ON b.rowid = bl.fk_bom WHERE bl.fk_product = ps.fk_product AND b.status = 1)";
			$sql .= " GROUP BY c.fk_soc";
			foreach (dolifarmAreaRows($db, $sql) as $obj) {
				$reason((int) $obj->fk_soc, 1, $langs->transnoentities('PortReasonLotsWaiting', $processdays, (int) $obj->nb), 'chain', 'lotswaiting');
				$rows[(int) $obj->fk_soc]['processor'] = true;
			}
		}
		foreach ($mos as $socid => $nb) {
			if ($nb['stopped']) {
				$reason($socid, 1, $langs->transnoentities('PortReasonMoStopped', $processdays, $nb['stopped']), 'chain', 'mostopped');
			}
			if ($nb['noproduct']) {
				$reason($socid, 1, $langs->transnoentities('PortReasonMoNoProduct', $nb['noproduct']), 'chain', 'monoproduct');
			}
			$reason($socid, 0, $langs->transnoentities('PortReasonMoOpen', $nb['open']), 'chain', 'moopen');
			$rows[$socid]['processor'] = true;
		}
	}

	// Land: plots and surface (conducted, else UAA, else total, as on the signs of the plots), not disabled
	$sql = "SELECT pl.fk_soc, COUNT(pl.rowid) as nb, SUM(CASE WHEN pl.size_conducted > 0 THEN pl.size_conducted WHEN pl.size_sau > 0 THEN pl.size_sau ELSE COALESCE(pl.size_total, 0) END) as ha";
	$sql .= " FROM ".$p."dolifarm_plot as pl WHERE pl.fk_soc IN (".$in.") AND pl.entity IN (".getEntity('dolifarmplot').") AND (pl.status IS NULL OR pl.status <> 9)";
	$sql .= " GROUP BY pl.fk_soc";
	foreach (dolifarmAreaRows($db, $sql) as $obj) {
		$rows[(int) $obj->fk_soc]['plots'] = (int) $obj->nb;
		$rows[(int) $obj->fk_soc]['surface'] = (float) $obj->ha;
	}

	// Production plans in progress
	if (isModEnabled('dolitrace') && $user->hasRight('dolitrace', 'dolitracecropplan', 'read')) {
		$sql = "SELECT c.fk_soc, COUNT(c.rowid) as nb FROM ".$p."dolitrace_cropplan as c";
		$sql .= " WHERE c.fk_soc IN (".$in.") AND c.entity IN (".getEntity('dolitracecropplan').") AND c.status = 1 GROUP BY c.fk_soc";
		foreach (dolifarmAreaRows($db, $sql) as $obj) {
			$rows[(int) $obj->fk_soc]['plans'] = (int) $obj->nb;
		}
	}

	// Weather stations of the plots (doliField): with an error or without data for more than 3 days
	if (isModEnabled('dolifield') && $user->hasRight('dolifield', 'read')) {
		$sql = "SELECT DISTINCT pl.fk_soc, s.rowid, s.last_error, s.forecast_error, s.date_last_load FROM ".$p."dolifield_weather_station as s";
		$sql .= " INNER JOIN ".$p."dolifield_weather_plot as w ON w.fk_station = s.rowid";
		$sql .= " INNER JOIN ".$p."dolifarm_plot as pl ON pl.rowid = w.fk_plot";
		$sql .= " WHERE pl.fk_soc IN (".$in.")";
		$stationlimit = dol_time_plus_duree($now, -3, 'd');
		$bad = array();
		foreach (dolifarmAreaRows($db, $sql) as $obj) {
			$rows[(int) $obj->fk_soc]['stations']++;
			if ((string) $obj->last_error !== '' || (string) $obj->forecast_error !== '' || ($obj->date_last_load && $db->jdate($obj->date_last_load) < $stationlimit)) {
				$bad[(int) $obj->fk_soc] = ($bad[(int) $obj->fk_soc] ?? 0) + 1;
			}
		}
		foreach ($bad as $socid => $nb) {
			$reason($socid, 1, $langs->transnoentities('PortReasonStations', $nb), 'field', 'stations');
		}
	}

	// The most serious reason first; worst level of each area (-1 when the area is not used by the farm)
	$trace = isModEnabled('dolitrace');
	foreach ($rows as $socid => $row) {
		usort($rows[$socid]['reasons'], function ($a, $b) {
			return $b[0] <=> $a[0];
		});
		$used = array('dossier' => true, 'notebook' => $trace, 'field' => ($row['stations'] > 0), 'bio' => $row['organic'], 'plans' => ($row['plans'] > 0), 'chain' => $row['processor']);
		$levels = array();
		foreach ($used as $code => $isused) {
			$levels[$code] = ($isused ? 0 : -1);
		}
		foreach ($row['reasons'] as $r) {
			if (isset($levels[$r[2]])) {
				$levels[$r[2]] = max($levels[$r[2]], (int) $r[0]);
			}
		}
		$rows[$socid]['areas'] = $levels;
	}
	usort($expiries, function ($a, $b) {
		return $a['date'] <=> $b['date'];
	});
	return $rows;
}

/**
 * Areas of the map of control of the portfolio (phase G6)
 *
 * @return	array<string,array{0:string,1:string}>	Code => short label, long label (keys of translation)
 */
function dolifarmPortfolioAreas()
{
	return array(
		'dossier' => array('PortAreaDossier', 'PortAreaDossierHelp'),
		'notebook' => array('PortAreaNotebook', 'PortAreaNotebookHelp'),
		'field' => array('PortAreaField', 'PortAreaFieldHelp'),
		'bio' => array('PortAreaBio', 'PortAreaBioHelp'),
		'plans' => array('PortAreaPlans', 'PortAreaPlansHelp'),
		'chain' => array('PortAreaChain', 'PortAreaChainHelp'),
	);
}

/**
 * Codes of the reasons of the portfolio, with their label in "Most frequent problems" (phase G6)
 *
 * @return	array<string,string>	Code => key of translation
 */
function dolifarmPortfolioReasonCodes()
{
	return array(
		'expired' => 'PortProblemExpired', 'expiring' => 'PortProblemExpiring', 'nodossier' => 'PortProblemNoDossier', 'nocert' => 'PortProblemNoCert',
		'revoked' => 'PortProblemRevoked', 'stock' => 'PortProblemStock', 'legaldrafts' => 'PortProblemLegalDrafts', 'drafts' => 'PortProblemDrafts',
		'idleplans' => 'PortProblemIdlePlans', 'inspections' => 'PortProblemInspections', 'stations' => 'PortProblemStations',
		'mostopped' => 'PortProblemMoStopped', 'monoproduct' => 'PortProblemMoNoProduct', 'moopen' => 'PortProblemMoOpen',
		'treatwarnings' => 'PortProblemTreatWarnings', 'lotswaiting' => 'PortProblemLotsWaiting',
	);
}

/**
 * Whether a column exists (a column added by a newer version of another module of the suite)
 *
 * @param	DoliDB	$db		Database handler
 * @param	string	$table	Table without prefix
 * @param	string	$column	Column
 * @return	bool
 */
function dolifarmPortfolioHasColumn($db, $table, $column)
{
	static $cache = array();
	$key = $table.'.'.$column;
	if (!isset($cache[$key])) {
		$resql = $db->DDLDescTable($db->prefix().$table, $column);
		$cache[$key] = ($resql && $db->num_rows($resql) > 0);
	}
	return $cache[$key];
}

/**
 * Url of the portfolio with its filters and some changes
 *
 * @param	array<string,mixed>	$filters	Result of dolifarmPortfolioFilters()
 * @param	int					$sale		Filter on the sales representative
 * @param	array<string,mixed>	$changes	Parameters to change ('' or 0 to remove one)
 * @return	string
 */
function dolifarmPortfolioLink(array $filters, $sale, array $changes = array())
{
	$q = array_filter(array_merge($filters, array('search_sale' => $sale, 'page' => 0), $changes), function ($v) {
		return $v !== '' && $v !== 0 && $v !== null;
	});
	return dol_buildpath('/dolifarm/dolifarmindex.php', 1).'?socid=0'.($q ? '&'.http_build_query($q) : '');
}

/**
 * Surface in hectares, for the screen
 *
 * @param	float		$ha		Hectares
 * @param	Translate	$langs	Languages
 * @return	string
 */
function dolifarmPortfolioHa($ha, $langs)
{
	return price(round((float) $ha, 2), 0, $langs, 0, -1, 2);
}

/**
 * Line under the title of the portfolio: farms, hectares, campaign, plans in progress, last activity (phase G6)
 *
 * @param	array<int,array<string,mixed>>	$allrows	Rows of all the farms (dolifarmPortfolioRows())
 * @param	Translate						$langs		Languages
 * @return	string
 */
function dolifarmPortfolioSubHtml(array $allrows, $langs)
{
	$ha = 0.0;
	$plans = $idle = 0;
	$last = null;
	foreach ($allrows as $row) {
		$ha += $row['surface'];
		$plans += $row['plans'];
		$idle += ($row['idleplans'] ? 1 : 0);
		if ($row['lastactivity'] && ($last === null || $row['lastactivity'] > $last)) {
			$last = $row['lastactivity'];
		}
	}
	$facts = array($langs->trans('PortSubManaged', count($allrows)));
	if ($ha > 0) {
		$facts[] = dolifarmPortfolioHa($ha, $langs).' ha';
	}
	$facts[] = $langs->trans('DashCampaign', dol_print_date(dol_now(), '%Y'));
	if (isModEnabled('dolitrace')) {
		$facts[] = $langs->trans('PortSubPlans', $plans).($idle ? ' ('.$langs->trans('PortSubIdle', $idle).')' : '');
	}
	if ($last) {
		$facts[] = $langs->trans('PortSubLast', dol_print_date($last, 'day'));
	}
	return '<div class="dolifarm-dash-sub opacitymedium">'.implode(' · ', $facts).'</div>';
}

/**
 * Filters of the portfolio, from the request
 *
 * @return	array{search_name:string,search_province:int,search_level:string,search_type:string,search_area:string,search_reason:string,search_expiry:int,page:int}
 */
function dolifarmPortfolioFilters()
{
	// By default the farms to check (decision D4); 'all' for all the farms
	$level = (GETPOSTISSET('search_level') ? GETPOST('search_level', 'aZ09') : 'toaction');
	$type = GETPOST('search_type', 'aZ09');
	$area = GETPOST('search_area', 'aZ09');
	$code = GETPOST('search_reason', 'aZ09');
	return array(
		'search_name' => trim(GETPOST('search_name', 'alphanohtml')),
		'search_province' => max(0, GETPOSTINT('search_province')),
		'search_level' => (in_array($level, array('all', 'critical', 'attention', 'regular', 'toaction'), true) ? $level : 'toaction'),
		'search_type' => (in_array($type, array('organic', 'processor', 'farm'), true) ? $type : ''),
		'search_area' => (isset(dolifarmPortfolioAreas()[$area]) ? $area : ''),
		'search_reason' => (isset(dolifarmPortfolioReasonCodes()[$code]) ? $code : ''),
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
		// Area of the map of control with a problem, problem chosen in "Most frequent problems"
		if (!empty($filters['search_area']) && ($row['areas'][$filters['search_area']] ?? -1) < 1) {
			continue;
		}
		if (!empty($filters['search_reason']) && !in_array($filters['search_reason'], array_column($row['reasons'], 3), true)) {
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
 * Rows of the state chosen in the filters (critical, attention, regular, to action)
 *
 * @param	array<int,array<string,mixed>>	$rows		Result of dolifarmPortfolioFilter()
 * @param	array<string,mixed>				$filters	Result of dolifarmPortfolioFilters()
 * @return	array<int,array<string,mixed>>
 */
function dolifarmPortfolioLevelFilter(array $rows, array $filters)
{
	if ($filters['search_level'] === '' || $filters['search_level'] === 'all') {
		return $rows;
	}
	$levels = array(2 => 'critical', 1 => 'attention', 0 => 'regular');
	return array_values(array_filter($rows, function ($row) use ($filters, $levels) {
		return ($filters['search_level'] == 'toaction' ? $row['level'] > 0 : $levels[$row['level']] == $filters['search_level']);
	}));
}

/**
 * Summary of the portfolio (indicators, distribution of the states) and list of the farms with the map of control,
 * filters, pages and CSV export (phase G6)
 *
 * @param	array<int,array<string,mixed>>	$allrows	Rows of all the farms (dolifarmPortfolioRows())
 * @param	array<string,mixed>				$filters	Filters
 * @param	int								$sale		Filter on the sales representative (kept in the links)
 * @param	Translate						$langs		Languages
 * @param	int								$limit		Farms by page
 * @param	array<int,int>					$planned	Operations and treatments planned in the next 7 days, by farm
 * @return	string
 */
function dolifarmPortfolioHtml(array $allrows, array $filters, $sale, $langs, $limit = 10, array $planned = array())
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
	$k = array('ha' => 0.0, 'plots' => 0, 'expiries' => 0, 'expired' => 0, 'expfarms' => 0, 'drafts' => 0, 'draftfarms' => 0, 'planned' => 0, 'plannedfarms' => 0);
	foreach ($rows as $row) {
		$counts[$levels[$row['level']]]++;
		$k['ha'] += $row['surface'];
		$k['plots'] += $row['plots'];
		$k['expiries'] += $row['expiries'];
		$k['expired'] += $row['expired'];
		$k['expfarms'] += ($row['expiries'] ? 1 : 0);
		$k['drafts'] += $row['drafts'];
		$k['draftfarms'] += ($row['drafts'] ? 1 : 0);
		$nb = (int) ($planned[$row['socid']] ?? 0);
		$k['planned'] += $nb;
		$k['plannedfarms'] += ($nb ? 1 : 0);
	}
	$self = dol_buildpath('/dolifarm/dolifarmindex.php', 1);
	$link = function (array $changes) use ($filters, $sale) {
		return dolifarmPortfolioLink($filters, $sale, $changes);
	};
	$th = dolifarmPortfolioThresholds();

	// 1. Indicators: a click filters the list
	$kpi = function ($href, $selected, $label, $value, $more = '', $dot = '') {
		$inner = '<span class="dolifarm-port-kpilabel">'.($dot ? '<span class="dolifarm-dash-dot '.$dot.'"></span>' : '').$label.'</span>';
		$inner .= '<span class="dolifarm-port-kpinb">'.((int) $value).($more !== '' ? ' <span class="dolifarm-port-kpimore">'.$more.'</span>' : '').'</span>';
		if ($href === '') {
			return '<div class="dolifarm-port-kpi">'.$inner.'</div>';
		}
		return '<a class="dolifarm-port-kpi'.($selected ? ' dolifarm-port-selected' : '').'" href="'.dol_escape_htmltag($href).'">'.$inner.'</a>';
	};
	$out = '<section class="dolifarm-port-summary dolifarm-dash-card" aria-label="'.dol_escape_htmltag($langs->trans('PortSummary')).'">';
	$out .= '<div class="dolifarm-port-kpis">';
	$out .= $kpi($link(array('search_level' => 'all')), ($filters['search_level'] === 'all'), $langs->trans('PortManaged'), count($rows), $langs->trans('PortKpiManagedSub', dolifarmPortfolioHa($k['ha'], $langs), $k['plots']));
	foreach (array('critical' => array('PortCritical', 'err'), 'attention' => array('PortAttention', 'warn'), 'regular' => array('PortRegular', 'ok')) as $code => $def) {
		$out .= $kpi($link(array('search_level' => $code)), ($filters['search_level'] === $code), $langs->trans($def[0]), $counts[$code], '', $def[1]);
	}
	$expmore = ($k['expired'] ? '<span class="dolifarm-port-red">'.$langs->trans('PortKpiExpired', $k['expired']).'</span>' : ($k['expfarms'] ? $langs->trans('PortKpiInFarms', $k['expfarms']) : ''));
	$out .= $kpi($link(array('search_expiry' => ($filters['search_expiry'] ? 0 : 1))), (bool) $filters['search_expiry'], $langs->trans('PortKpiExpiries', $th['expiry']), $k['expiries'], $expmore);
	if (isModEnabled('dolitrace')) {
		$out .= $kpi($link(array('search_area' => ($filters['search_area'] === 'notebook' ? '' : 'notebook'))), ($filters['search_area'] === 'notebook'), $langs->trans('PortKpiDrafts'), $k['drafts'], ($k['draftfarms'] ? $langs->trans('PortKpiInFarms', $k['draftfarms']) : ''));
		$out .= $kpi('', false, $langs->trans('PortKpiPlanned', 7), $k['planned'], ($k['plannedfarms'] ? $langs->trans('PortKpiInFarms', $k['plannedfarms']) : ''));
	}
	$out .= '</div>';
	// Distribution of the states
	if ($rows) {
		$out .= '<div class="dolifarm-port-bar" role="img" aria-label="'.dol_escape_htmltag($langs->transnoentities('PortDistribution', $counts['critical'], $counts['attention'], $counts['regular'])).'">';
		foreach (array('critical' => 'err', 'attention' => 'warn', 'regular' => 'ok') as $code => $cls) {
			if ($counts[$code]) {
				$out .= '<span class="'.$cls.'" style="flex: '.((int) $counts[$code]).'"></span>';
			}
		}
		$out .= '</div>';
	}
	$out .= '</section>';

	// 2. List: rows of the state chosen
	$rows = dolifarmPortfolioLevelFilter($rows, $filters);
	$total = count($rows);
	$pages = max(1, (int) ceil($total / $limit));
	$page = min($filters['page'], $pages - 1);
	$titles = array('toaction' => 'PortToAction', 'critical' => 'PortCritical', 'attention' => 'PortAttention', 'regular' => 'PortRegular');
	$headings = array_merge($titles, array('toaction' => 'PortFarmsToCheck', 'all' => 'PortFarmsAll', '' => 'PortFarmsAll'));
	$heading = $langs->trans($headings[$filters['search_level']]);
	$out .= '<section class="dolifarm-port-list dolifarm-dash-card" aria-labelledby="dolifarm-port-listtitle">';
	$out .= '<div class="dolifarm-port-listhead"><h2 id="dolifarm-port-listtitle" class="dolifarm-port-h2">'.$heading.' <span class="opacitymedium">· '.$total.', '.$langs->trans('PortOrderPriority').'</span></h2>';
	if ($total) {
		$out .= '<a class="button smallpaddingimp" href="'.dol_escape_htmltag($link(array('action' => 'exportcsv'))).'">'.img_picto('', 'fa-file-csv', 'class="pictofixedwidth"').$langs->trans('PortExportCsv').'</a>';
	}
	$out .= '</div>';

	// Filters
	$out .= '<form method="GET" action="'.dol_escape_htmltag($self).'" class="dolifarm-port-filters">';
	$out .= '<input type="hidden" name="socid" value="0">';
	if ($sale) {
		$out .= '<input type="hidden" name="search_sale" value="'.((int) $sale).'">';
	}
	if ($filters['search_reason'] !== '') {
		$out .= '<input type="hidden" name="search_reason" value="'.dol_escape_htmltag($filters['search_reason']).'">';
	}
	$out .= '<input type="search" name="search_name" class="flat maxwidth150" placeholder="'.dol_escape_htmltag($langs->trans('ThirdParty')).'" aria-label="'.dol_escape_htmltag($langs->trans('ThirdParty')).'" value="'.dol_escape_htmltag($filters['search_name']).'"> ';
	$out .= '<select name="search_level" class="flat" aria-label="'.dol_escape_htmltag($langs->trans('Status')).'"><option value="all"'.($filters['search_level'] === 'all' ? ' selected' : '').'>'.$langs->trans('PortAllStates').'</option>';
	foreach ($titles as $code => $label) {
		$out .= '<option value="'.$code.'"'.($filters['search_level'] === $code ? ' selected' : '').'>'.$langs->trans($label).'</option>';
	}
	$out .= '</select> ';
	$out .= '<select name="search_area" class="flat" aria-label="'.dol_escape_htmltag($langs->trans('PortAreaAll')).'"><option value="">'.$langs->trans('PortAreaAll').'</option>';
	foreach (dolifarmPortfolioAreas() as $code => $def) {
		$out .= '<option value="'.$code.'"'.($filters['search_area'] === $code ? ' selected' : '').'>'.$langs->trans($def[1]).'</option>';
	}
	$out .= '</select> ';
	$out .= '<select name="search_province" class="flat maxwidth150" aria-label="'.dol_escape_htmltag($langs->trans('PortProvince')).'"><option value="0">'.$langs->trans('PortAllProvinces').'</option>';
	foreach ($provinces as $id => $label) {
		$out .= '<option value="'.((int) $id).'"'.($filters['search_province'] == $id ? ' selected' : '').'>'.dol_escape_htmltag($label).'</option>';
	}
	if ($filters['search_province'] && !isset($provinces[$filters['search_province']])) {
		$out .= '<option value="'.((int) $filters['search_province']).'" selected>'.((int) $filters['search_province']).'</option>';
	}
	$out .= '</select> ';
	$out .= '<select name="search_type" class="flat" aria-label="'.dol_escape_htmltag($langs->trans('PortAllTypes')).'"><option value="">'.$langs->trans('PortAllTypes').'</option>';
	foreach (array('farm' => 'PortTypeFarm', 'organic' => 'PortTypeOrganic', 'processor' => 'PortTypeProcessor') as $code => $label) {
		$out .= '<option value="'.$code.'"'.($filters['search_type'] === $code ? ' selected' : '').'>'.$langs->trans($label).'</option>';
	}
	$out .= '</select> ';
	$out .= '<label class="nowraponall"><input type="checkbox" name="search_expiry" value="1"'.($filters['search_expiry'] ? ' checked' : '').'> '.$langs->trans('PortWithExpiry', $th['expiry']).'</label> ';
	$out .= '<input type="submit" class="button small" value="'.dol_escape_htmltag($langs->trans('Search')).'"> ';
	$out .= '<a href="'.dol_escape_htmltag($self.'?socid=0'.($sale ? '&search_sale='.((int) $sale) : '')).'">'.$langs->trans('RemoveFilter').'</a>';
	// Problem chosen in "Most frequent problems": shown, with the link to remove it
	if ($filters['search_reason'] !== '') {
		$out .= ' <a class="dolifarm-dash-chip info" href="'.dol_escape_htmltag($link(array('search_reason' => ''))).'" title="'.dol_escape_htmltag($langs->trans('RemoveFilter')).'">'.$langs->trans(dolifarmPortfolioReasonCodes()[$filters['search_reason']]).' '.img_picto('', 'fa-times').'</a>';
	}
	$out .= '</form>';

	// Table: farm, state, main reason, one dot for each area, technician, expiry date, surface, last activity
	$areas = dolifarmPortfolioAreas();
	$cls = array(-1 => 'na', 0 => 'ok', 1 => 'warn', 2 => 'err');
	$dotlabels = array(-1 => 'PortDotNa', 0 => 'PortDotOk', 1 => 'PortDotWarn', 2 => 'PortDotErr');
	$chips = array(2 => array('PortStateCritical', 'err'), 1 => array('PortStateAttention', 'warn'), 0 => array('PortStateRegular', 'ok'));
	$out .= '<div class="div-table-responsive-no-min"><table class="noborder centpercent dolifarm-port-table">';
	$out .= '<tr class="liste_titre"><th>'.$langs->trans('ThirdParty').'</th><th>'.$langs->trans('Status').'</th><th>'.$langs->trans('PortMainReason').'</th>';
	foreach ($areas as $def) {
		$out .= '<th class="center dolifarm-port-dotcell"><span class="classfortooltip" title="'.dol_escape_htmltag($langs->trans($def[1])).'">'.$langs->trans($def[0]).'</span></th>';
	}
	$out .= '<th>'.$langs->trans('PortTechnician').'</th><th>'.$langs->trans('PortNextExpiry').'</th>';
	$out .= '<th class="right dolifarm-port-wide">'.$langs->trans('PortSurface').'</th><th class="center dolifarm-port-wide">'.$langs->trans('PortLastActivity').'</th></tr>';
	if ($total == 0) {
		$out .= '<tr class="oddeven"><td colspan="13" class="center opacitymedium">'.$langs->trans('NoRecordFound').'</td></tr>';
	}
	foreach (array_slice($rows, $page * $limit, $limit) as $row) {
		$url = $self.'?socid='.((int) $row['socid']);
		$out .= '<tr class="oddeven"><td class="tdoverflowmax200"><a href="'.dol_escape_htmltag($url).'" title="'.dol_escape_htmltag($row['name'].' - '.$langs->transnoentities('AreaSeeFarm')).'">'.img_picto('', 'company', 'class="pictofixedwidth"').'<b>'.dol_escape_htmltag($row['name']).'</b></a>';
		$out .= ($row['provincecode'] !== '' ? ' <span class="opacitymedium small">'.dol_escape_htmltag($row['provincecode']).'</span>' : '');
		$out .= ($row['organic'] ? ' '.img_picto($langs->trans('PortTypeOrganic'), 'fa-leaf', 'style="color: #2e7d32"') : '').($row['processor'] ? ' '.img_picto($langs->trans('PortTypeProcessor'), 'fa-industry', 'class="opacitymedium"') : '').'</td>';
		$out .= '<td class="nowraponall"><span class="dolifarm-dash-chip '.$chips[$row['level']][1].'">'.$langs->trans($chips[$row['level']][0]).'</span></td>';
		$reasons = array_column($row['reasons'], 1);
		$first = (string) reset($reasons);
		$more = (count($reasons) > 1 ? ' <span class="badge badge-secondary classfortooltip" title="'.dol_escape_htmltag(implode('<br>', array_map('dol_escape_htmltag', array_slice($reasons, 1)))).'">+'.(count($reasons) - 1).'</span>' : '');
		// Drafts or treatments with warnings among the reasons: icon to the records of the farm on the page of the records
		// to check of doliTrace (audit 02, CAMPO-11)
		$codes = array_column($row['reasons'], 3);
		$reviewstate = (array_intersect(array('drafts', 'legaldrafts'), $codes) ? 'drafts' : (in_array('treatwarnings', $codes, true) ? 'validatedwarn' : ''));
		$reviewurl = ($reviewstate !== '' ? dolifarmAreaReviewUrl('', '', (int) $row['socid'], $reviewstate) : '');
		$review = ($reviewurl !== '' ? ' <a href="'.dol_escape_htmltag($reviewurl).'" title="'.dol_escape_htmltag($langs->transnoentities('PortSeeRecordsToCheck')).'">'.img_picto('', 'fa-clipboard-check', 'class="paddingleft"').'</a>' : '');
		$out .= '<td class="tdoverflowmax150" title="'.dol_escape_htmltag($first).'">'.dol_escape_htmltag($first).$more.$review.'</td>';
		foreach ($areas as $code => $def) {
			$lv = (int) ($row['areas'][$code] ?? -1);
			$label = $langs->transnoentities($def[1]).': '.$langs->transnoentities($dotlabels[$lv]);
			$out .= '<td class="center dolifarm-port-dotcell"><span class="dolifarm-dash-dot dolifarm-port-dot '.$cls[$lv].'" role="img" aria-label="'.dol_escape_htmltag($label).'" title="'.dol_escape_htmltag($label).'"></span></td>';
		}
		$out .= '<td class="tdoverflowmax100 opacitymedium" title="'.dol_escape_htmltag(implode(', ', $row['sales'])).'">'.dol_escape_htmltag(implode(', ', $row['sales'])).'</td>';
		$out .= '<td class="nowraponall'.($row['expired'] ? ' dolifarm-port-red' : '').'">'.($row['firstexpiry'] ? dol_print_date($row['firstexpiry'], 'day') : '').'</td>';
		$out .= '<td class="right nowraponall dolifarm-port-wide">'.($row['surface'] > 0 ? dolifarmPortfolioHa($row['surface'], $langs).' ha' : '').'</td>';
		$out .= '<td class="center nowraponall opacitymedium dolifarm-port-wide">'.($row['lastactivity'] ? dol_print_date($row['lastactivity'], 'day') : '').'</td></tr>';
	}
	$out .= '</table></div>';

	// Foot: rows shown, legend of the dots, pages
	$out .= '<div class="dolifarm-port-listfoot"><span class="dolifarm-port-legend">';
	if ($total) {
		$out .= '<span>'.$langs->trans('PortShownOf', $page * $limit + 1, min($total, ($page + 1) * $limit), $total).'</span>';
	}
	// The regular farms hidden by the default view, with the link to all the farms
	if ($filters['search_level'] === 'toaction' && $counts['regular'] > 0) {
		$out .= '<span>'.$langs->trans('PortRegularHidden', $counts['regular']).' · <a href="'.dol_escape_htmltag($link(array('search_level' => 'all'))).'">'.$langs->trans('PortShowAll').'</a></span>';
	}
	foreach (array(2, 1, 0, -1) as $lv) {
		$out .= '<span><span class="dolifarm-dash-dot dolifarm-port-dot '.$cls[$lv].'"></span> '.$langs->trans($dotlabels[$lv]).'</span>';
	}
	$out .= '</span>';
	if ($pages > 1) {
		$out .= '<span class="dolifarm-port-pages">';
		$out .= ($page > 0 ? '<a href="'.dol_escape_htmltag($link(array('page' => $page - 1))).'">'.img_picto('', 'fa-chevron-left', 'class="pictofixedwidth"').$langs->trans('Previous').'</a>' : '');
		$out .= ($page < $pages - 1 ? '<a href="'.dol_escape_htmltag($link(array('page' => $page + 1))).'">'.$langs->trans('Next').img_picto('', 'fa-chevron-right', 'class="paddingleft"').'</a>' : '');
		$out .= '</span>';
	}
	$out .= '</div></section>';
	return $out;
}

/**
 * Most frequent problems: codes of the reasons with the number of farms and a bar; a click filters the list (phase G6)
 *
 * @param	array<int,array<string,mixed>>	$allrows	Rows of all the farms
 * @param	array<string,mixed>				$filters	Filters
 * @param	int								$sale		Filter on the sales representative
 * @param	Translate						$langs		Languages
 * @param	int								$max		Problems shown
 * @return	string
 */
function dolifarmPortfolioProblemsHtml(array $allrows, array $filters, $sale, $langs, $max = 8)
{
	$codes = dolifarmPortfolioReasonCodes();
	$nb = $lvl = array();
	foreach ($allrows as $row) {
		$seen = array();
		foreach ($row['reasons'] as $r) {
			if ($r[0] < 1 || !isset($codes[$r[3]]) || isset($seen[$r[3]])) {
				continue;
			}
			$seen[$r[3]] = true;
			$nb[$r[3]] = ($nb[$r[3]] ?? 0) + 1;
			$lvl[$r[3]] = max($lvl[$r[3]] ?? 0, (int) $r[0]);
		}
	}
	// The most farms first, then the most serious
	uksort($nb, function ($a, $b) use ($nb, $lvl) {
		return ($nb[$b] <=> $nb[$a]) ?: ($lvl[$b] <=> $lvl[$a]);
	});
	$out = dolifarmAreaBoxStart($langs->trans('PortProblemsTitle').' <span class="opacitymedium small">'.$langs->trans('PortProblemsFarms').'</span>', 'fa-chart-bar', 2);
	if (empty($nb)) {
		$out .= '<tr class="oddeven"><td colspan="2" class="opacitymedium">'.$langs->trans('PortProblemsNone').'</td></tr>';
	} else {
		$top = max($nb);
		foreach (array_slice($nb, 0, $max, true) as $code => $n) {
			$selected = ($filters['search_reason'] === $code);
			$href = dolifarmPortfolioLink($filters, $sale, array('search_reason' => ($selected ? '' : $code)));
			$out .= '<tr class="oddeven"><td><a class="dolifarm-port-problem'.($selected ? ' dolifarm-port-selected' : '').'" href="'.dol_escape_htmltag($href).'">';
			$out .= '<span>'.$langs->trans($codes[$code]).'</span>';
			$out .= '<span class="dolifarm-port-pbar"><span class="'.($lvl[$code] >= 2 ? 'err' : 'warn').'" style="width: '.max(4, (int) round(100 * $n / $top)).'%"></span></span></a></td>';
			$out .= '<td class="right nowraponall"><b>'.((int) $n).'</b></td></tr>';
		}
	}
	$out .= dolifarmAreaBoxEnd();
	return $out;
}

/**
 * Next expiry dates of all the farms (past or within the threshold), the first ones and "All" (phase G6)
 *
 * @param	array<int,array{date:int,state:string,label:string,fk_soc:int}>	$expiries	Expiry dates, by date
 * @param	array<int,string>								$farms		Farms: id => name
 * @param	array<string,mixed>								$filters	Filters
 * @param	int												$sale		Filter on the sales representative
 * @param	Translate										$langs		Languages
 * @param	int												$max		Rows shown
 * @return	string
 */
function dolifarmPortfolioExpiriesHtml(array $expiries, array $farms, array $filters, $sale, $langs, $max = 6)
{
	$th = dolifarmPortfolioThresholds();
	$title = $langs->trans('PortExpiriesTitle');
	if (count($expiries) > $max) {
		$title .= ' <a class="small" href="'.dol_escape_htmltag(dolifarmPortfolioLink($filters, $sale, array('search_expiry' => 1, 'search_level' => 'all'))).'">'.$langs->trans('PortExpiriesAll', count($expiries)).'</a>';
	}
	$out = dolifarmAreaBoxStart($title, 'fa-hourglass-half', 3);
	if (empty($expiries)) {
		$out .= '<tr class="oddeven"><td colspan="3" class="opacitymedium">'.$langs->trans('PortExpiriesNone', $th['expiry']).'</td></tr>';
	}
	$today = dol_get_first_hour(dol_now());
	$self = dol_buildpath('/dolifarm/dolifarmindex.php', 1);
	foreach (array_slice($expiries, 0, $max) as $exp) {
		$overdue = ($exp['state'] == 'overdue');
		$days = (int) floor(($exp['date'] - $today) / 86400);
		$out .= '<tr class="oddeven"><td class="nowraponall'.($overdue ? ' dolifarm-port-red' : '').'">'.dol_print_date($exp['date'], 'day').'</td>';
		$out .= '<td class="tdoverflowmax300">'.dol_escape_htmltag($exp['label']).' · <a href="'.dol_escape_htmltag($self.'?socid='.((int) $exp['fk_soc'])).'">'.dol_escape_htmltag($farms[$exp['fk_soc']] ?? '').'</a></td>';
		$out .= '<td class="right nowraponall"><span class="dolifarm-dash-chip '.($overdue ? 'err' : 'warn').'">'.($overdue ? $langs->trans('PortExpiredChip') : $langs->trans('PortDaysChip', max(0, $days))).'</span></td></tr>';
	}
	$out .= dolifarmAreaBoxEnd();
	return $out;
}

/**
 * Load by technician: farms, farms to check, drafts, planned; one row "Without technician" (phase G6)
 *
 * @param	array<int,array<string,mixed>>	$allrows	Rows of all the farms
 * @param	array<int,int>					$planned	Planned in the next 7 days, by farm
 * @param	array<string,mixed>				$filters	Filters
 * @param	int								$sale		Filter on the sales representative
 * @param	Translate						$langs		Languages
 * @return	string
 */
function dolifarmPortfolioTechniciansHtml(array $allrows, array $planned, array $filters, $sale, $langs)
{
	$tech = array();
	foreach ($allrows as $row) {
		$sales = ($row['sales'] ?: array(-2 => $langs->trans('PortTechNone')));
		foreach ($sales as $id => $name) {
			if (!isset($tech[$id])) {
				$tech[$id] = array('name' => $name, 'farms' => 0, 'tocheck' => 0, 'worst' => 0, 'drafts' => 0, 'planned' => 0);
			}
			$tech[$id]['farms']++;
			$tech[$id]['tocheck'] += ($row['level'] > 0 ? 1 : 0);
			$tech[$id]['worst'] = max($tech[$id]['worst'], $row['level']);
			$tech[$id]['drafts'] += $row['drafts'];
			$tech[$id]['planned'] += (int) ($planned[$row['socid']] ?? 0);
		}
	}
	// By name, "Without technician" last
	uksort($tech, function ($a, $b) use ($tech) {
		return (($a == -2) <=> ($b == -2)) ?: strcasecmp($tech[$a]['name'], $tech[$b]['name']);
	});
	$trace = isModEnabled('dolitrace');
	$cols = ($trace ? 5 : 3);
	$out = dolifarmAreaBoxStart($langs->trans('PortTechTitle'), 'fa-user-tie', $cols);
	$out .= '<tr class="liste_titre"><td>'.$langs->trans('PortTechnician').'</td><td class="center">'.$langs->trans('PortTechFarms').'</td><td class="center">'.$langs->trans('PortTechToCheck').'</td>';
	$out .= ($trace ? '<td class="center">'.$langs->trans('PortTechDrafts').'</td><td class="center">'.$langs->trans('PortTechPlanned').'</td>' : '').'</tr>';
	$chip = array(2 => 'err', 1 => 'warn', 0 => 'ok');
	foreach ($tech as $id => $t) {
		$href = dolifarmPortfolioLink($filters, $sale, array('search_sale' => $id));
		$out .= '<tr class="oddeven"><td class="tdoverflowmax200"><a href="'.dol_escape_htmltag($href).'">'.dol_escape_htmltag($t['name']).'</a></td>';
		$out .= '<td class="center">'.$t['farms'].'</td>';
		$out .= '<td class="center">'.($t['tocheck'] ? '<span class="dolifarm-dash-chip '.$chip[$t['worst']].'">'.$t['tocheck'].'</span>' : '0').'</td>';
		if ($trace) {
			$out .= '<td class="center">'.$t['drafts'].'</td><td class="center">'.$t['planned'].'</td>';
		}
		$out .= '</tr>';
	}
	$out .= dolifarmAreaBoxEnd();
	return $out;
}

/**
 * CSV export of the list of the portfolio (filters applied, all the pages), sent to the browser (phase G6)
 *
 * @param	array<int,array<string,mixed>>	$rows	Rows of the list
 * @param	Translate						$langs	Languages
 * @return	void
 */
function dolifarmPortfolioCsv(array $rows, $langs)
{
	$sep = getDolGlobalString('EXPORT_CSV_SEPARATOR_TO_USE', ',');
	$areas = dolifarmPortfolioAreas();
	$levels = array(2 => 'PortStateCritical', 1 => 'PortStateAttention', 0 => 'PortStateRegular');
	$dots = array(-1 => 'PortDotNa', 0 => 'PortDotOk', 1 => 'PortDotWarn', 2 => 'PortDotErr');
	$t = function ($key) use ($langs) {
		return $langs->transnoentitiesnoconv($key);
	};
	// No formula in a spreadsheet from the texts of the users
	$cell = function ($value) {
		$value = (string) $value;
		return (preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value);
	};
	$decimal = function ($value) use ($langs) {
		return str_replace('.', $langs->transnoentitiesnoconv('SeparatorDecimal'), (string) round((float) $value, 4));
	};
	$head = array($t('ThirdParty'), $t('Status'), $t('PortProvince'), $t('PortTechnician'));
	foreach ($areas as $def) {
		$head[] = $t($def[1]);
	}
	$head = array_merge($head, array($t('PortCsvReasons'), $t('AreaExpiries'), $t('PortNextExpiry'), $t('PortSurface').' (ha)', $t('PortCsvPlots'), $t('PortCsvPlans'), $t('PortDrafts'), $t('PortAnomalies'), $t('PortLastActivity')));

	header('Content-Type: text/csv; charset=UTF-8');
	header('Content-Disposition: attachment; filename="dolifarm_portfolio_'.dol_print_date(dol_now(), '%Y%m%d').'.csv"');
	header('Cache-Control: private, no-store');
	$fh = fopen('php://output', 'w');
	fwrite($fh, "\xEF\xBB\xBF");
	fputcsv($fh, $head, $sep, '"', '');
	foreach ($rows as $row) {
		$line = array($cell($row['name']), $t($levels[$row['level']]), $cell($row['province']), $cell(implode(', ', $row['sales'])));
		foreach ($areas as $code => $def) {
			$line[] = $t($dots[(int) ($row['areas'][$code] ?? -1)]);
		}
		$line[] = $cell(implode(' | ', array_column($row['reasons'], 1)));
		$line[] = (int) $row['expiries'];
		$line[] = ($row['firstexpiry'] ? dol_print_date($row['firstexpiry'], 'day') : '');
		$line[] = ($row['surface'] > 0 ? $decimal($row['surface']) : '');
		$line[] = (int) $row['plots'];
		$line[] = (int) $row['plans'];
		$line[] = (int) $row['drafts'];
		$line[] = (int) $row['anomalies'];
		$line[] = ($row['lastactivity'] ? dol_print_date($row['lastactivity'], 'day') : '');
		fputcsv($fh, $line, $sep, '"', '');
	}
	fclose($fh);
}
