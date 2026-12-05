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
 * \file    dolifarm/lib/dolifarm_chain.lib.php
 * \ingroup dolifarm
 * \brief   Supply chain of the farm in the dashboard (audit 01, DASH-04): field, harvest, processing (MRP), stock,
 *          orders, invoices, with numbers and links; signals of the processing for "Needs attention".
 *          Read only: the processing is done with the manufacturing orders of Dolibarr (module MRP), which move the
 *          stock with its own classes.
 */

/**
 * Days after which a manufacturing order or a lot of harvest waiting for the processing is signalled
 *
 * @return	int
 */
function dolifarmChainDays()
{
	$days = getDolGlobalInt('DOLIFARM_DASH_PROCESS_DAYS', 30);
	return ($days > 0 ? $days : 30);
}

/**
 * Sql filter of the manufacturing orders of the farms: by warehouse of production or by third party of the order
 *
 * @param	DoliDB		$db			Database handler
 * @param	int[]		$socids		Farms
 * @param	?int[]		$warehouses	Result of dolifarmDashboardWarehouses()
 * @return	string					" AND ..." (empty: all the orders)
 */
function dolifarmChainMoFilter($db, array $socids, $warehouses)
{
	if ($warehouses === null) {
		return '';
	}
	$or = array("m.fk_soc IN (".dolifarmAreaIn($db, $socids).")");
	if (!empty($warehouses)) {
		$or[] = "m.fk_warehouse IN (".implode(',', array_map('intval', $warehouses)).")";
	}
	return " AND (".implode(' OR ', $or).")";
}

/**
 * Phases of the supply chain of one farm
 *
 * @param	DoliDB		$db			Database handler
 * @param	User		$user		User
 * @param	Translate	$langs		Languages
 * @param	int			$socid		Farm
 * @param	bool		$sales		Show orders and invoices (single farm mode only)
 * @return	array<int,array{code:string,label:string,picto:string,value:string,lines:array<int,array{0:string,1:string}>,url:string,state:string}>
 */
function dolifarmChainPhases($db, $user, $langs, $socid, $sales)
{
	$p = $db->prefix();
	// One farm, or all the farms of the portfolio (phase G6)
	$socids = array_values(array_filter(array_map('intval', (array) $socid)));
	$socid = (count($socids) == 1 ? $socids[0] : 0);
	$in = dolifarmAreaIn($db, $socids);
	$year = (int) dol_print_date(dol_now(), '%Y');
	$yearstart = "'".$db->idate(dol_mktime(0, 0, 0, 1, 1, $year))."'";
	$warehouses = dolifarmDashboardWarehouses($db, $socids);
	$whsql = function ($field) use ($warehouses) {
		return ($warehouses === null ? '' : (empty($warehouses) ? ' AND 1 = 0' : ' AND '.$field.' IN ('.implode(',', array_map('intval', $warehouses)).')'));
	};
	$phases = array();
	$phase = function ($code, $label, $picto, $value, $lines, $url, $state = 'ok') use (&$phases) {
		$phases[] = array('code' => $code, 'label' => $label, 'picto' => $picto, 'value' => (string) $value, 'lines' => $lines, 'url' => $url, 'state' => $state);
	};
	$trace = (isModEnabled('dolitrace'));

	// 1. Field: production plans in progress
	if ($trace && $user->hasRight('dolitrace', 'dolitracecropplan', 'read')) {
		$obj = dolifarmAreaRow($db, "SELECT COUNT(t.rowid) as nb FROM ".$p."dolitrace_cropplan as t WHERE t.fk_soc IN (".$in.") AND t.entity IN (".getEntity('dolitracecropplan').") AND t.status = 1");
		$phase('field', $langs->trans('ChainField'), 'fa-seedling', (int) ($obj->nb ?? 0), array(array($langs->trans('ChainPlansInProgress'), '')), dol_buildpath('/dolitrace/dolitracecropplan_list.php', 1).'?'.($socid ? 'search_fk_soc='.$socid.'&' : '').'search_status=1');
	}

	// 2. Harvest: harvests of the year, lots of harvest in stock
	if ($trace && $user->hasRight('dolitrace', 'dolitraceharvest', 'read')) {
		$obj = dolifarmAreaRow($db, "SELECT COUNT(h.rowid) as nb FROM ".$p."dolitrace_harvest as h INNER JOIN ".$p."dolitrace_cropplan as c ON c.rowid = h.fk_cropplan WHERE c.fk_soc IN (".$in.") AND h.entity IN (".getEntity('dolitraceharvest').") AND h.status = 1 AND h.date_harvest >= ".$yearstart);
		$lines = array(array($langs->trans('ChainHarvestsOfYear', $year), ''));
		if (isModEnabled('productbatch') && isModEnabled('stock') && $user->hasRight('stock', 'lire')) {
			$sql = "SELECT COUNT(DISTINCT pb.rowid) as nb FROM ".$p."product_batch as pb";
			$sql .= " INNER JOIN ".$p."product_stock as ps ON ps.rowid = pb.fk_product_stock";
			$sql .= " INNER JOIN ".$p."dolitrace_harvest as h ON h.fk_product_out = ps.fk_product AND (pb.batch = h.batch_number OR pb.batch LIKE CONCAT(h.batch_number, '-%'))";
			$sql .= " INNER JOIN ".$p."dolitrace_cropplan as c ON c.rowid = h.fk_cropplan";
			$sql .= " WHERE c.fk_soc IN (".$in.") AND h.status = 1 AND h.batch_number <> '' AND pb.qty > 0".$whsql('ps.fk_entrepot');
			$lots = dolifarmAreaRow($db, $sql);
			$lines[] = array($langs->trans('ChainHarvestLotsInStock', (int) ($lots->nb ?? 0)), '');
		}
		$phase('harvest', $langs->trans('ChainHarvest'), 'fa-tractor', (int) ($obj->nb ?? 0), $lines, dol_buildpath('/dolitrace/dolitraceharvest_list.php', 1).'?search_status=1');
	}

	// 3. Processing: manufacturing orders, only with the module MRP
	if (isModEnabled('mrp') && $user->hasRight('mrp', 'read')) {
		$filter = dolifarmChainMoFilter($db, $socids, $warehouses);
		$sql = "SELECT SUM(CASE WHEN m.status = 1 THEN 1 ELSE 0 END) as toproduce, SUM(CASE WHEN m.status = 2 THEN 1 ELSE 0 END) as inprogress,";
		$sql .= " SUM(CASE WHEN m.status = 3 AND m.tms >= ".$yearstart." THEN 1 ELSE 0 END) as produced";
		$sql .= " FROM ".$p."mrp_mo as m WHERE m.entity IN (".getEntity('mo').")".$filter;
		$obj = dolifarmAreaRow($db, $sql);
		$open = (int) ($obj->toproduce ?? 0) + (int) ($obj->inprogress ?? 0);
		$phase('processing', $langs->trans('ChainProcessing'), 'fa-industry', $open, array(
			array($langs->trans('ChainMoToProduce', (int) ($obj->toproduce ?? 0)), DOL_URL_ROOT.'/mrp/mo_list.php?search_status=1'),
			array($langs->trans('ChainMoInProgress', (int) ($obj->inprogress ?? 0)), DOL_URL_ROOT.'/mrp/mo_list.php?search_status=2'),
			array($langs->trans('ChainMoProduced', (int) ($obj->produced ?? 0), $year), DOL_URL_ROOT.'/mrp/mo_list.php?search_status=3'),
		), DOL_URL_ROOT.'/mrp/mo_list.php', ($open > 0 ? 'todo' : 'ok'));
	}

	// 4. Stock: finished products (made by manufacturing orders) in stock, products under the alert
	if (isModEnabled('stock') && $user->hasRight('stock', 'lire') && $user->hasRight('produit', 'lire')) {
		$lines = array();
		$finished = 0;
		if (isModEnabled('mrp')) {
			$sql = "SELECT COUNT(DISTINCT ps.fk_product) as nb FROM ".$p."product_stock as ps";
			$sql .= " WHERE ps.reel > 0".$whsql('ps.fk_entrepot');
			$sql .= " AND ps.fk_product IN (SELECT mp.fk_product FROM ".$p."mrp_production as mp WHERE mp.role = 'produced')";
			$obj = dolifarmAreaRow($db, $sql);
			$finished = (int) ($obj->nb ?? 0);
			$lines[] = array($langs->trans('ChainFinishedInStock', $finished), '');
		}
		$alerts = dolifarmDashboardStockAlerts($db, $user, $socids, 0);
		$lines[] = array($langs->trans('ChainUnderAlert', (int) $alerts['total']), ($alerts['total'] ? DOL_URL_ROOT.'/product/reassort.php?search_toolowstock=1' : ''));
		$phase('stock', $langs->trans('ChainStock'), 'fa-warehouse', $finished, $lines, DOL_URL_ROOT.'/product/reassort.php', ($alerts['total'] ? 'warning' : 'ok'));
	}

	// 5. and 6. Orders and invoices (single farm: the sales of the installation are those of the farm)
	if ($sales && isModEnabled('order') && $user->hasRight('commande', 'lire')) {
		$obj = dolifarmAreaRow($db, "SELECT COUNT(c.rowid) as nb FROM ".$p."commande as c WHERE c.entity IN (".getEntity('commande').") AND c.fk_statut IN (1, 2)".dolifarmBusinessSocFilter($user, 'c.fk_soc'));
		$phase('orders', $langs->trans('ChainOrders'), 'fa-file-signature', (int) ($obj->nb ?? 0), array(array($langs->trans('BusinessOrdersToShip'), '')), DOL_URL_ROOT.'/commande/list.php?search_status=-2');
	}
	if ($sales && isModEnabled('invoice') && $user->hasRight('facture', 'lire')) {
		$sql = "SELECT COUNT(f.rowid) as nb, SUM(CASE WHEN f.date_lim_reglement < '".$db->idate(dol_get_first_hour(dol_now()))."' THEN 1 ELSE 0 END) as late";
		$sql .= " FROM ".$p."facture as f WHERE f.entity IN (".getEntity('invoice').") AND f.fk_statut = 1 AND f.paye = 0 AND f.type IN (0, 1, 3)".dolifarmBusinessSocFilter($user, 'f.fk_soc');
		$obj = dolifarmAreaRow($db, $sql);
		$lines = array(array($langs->trans('BusinessInvoicesUnpaid'), ''));
		if ((int) ($obj->late ?? 0) > 0) {
			$lines[] = array($langs->trans('ChainInvoicesLate', (int) $obj->late), DOL_URL_ROOT.'/compta/facture/list.php?search_status=1&sortfield=f.date_lim_reglement&sortorder=ASC');
		}
		$phase('invoices', $langs->trans('ChainInvoices'), 'fa-file-invoice-dollar', (int) ($obj->nb ?? 0), $lines, DOL_URL_ROOT.'/compta/facture/list.php?search_status=1', ((int) ($obj->late ?? 0) > 0 ? 'warning' : 'ok'));
	}
	return $phases;
}

/**
 * Search of the traceability (doliTrace): lot, code or reference, on the page of the traceability
 *
 * @param	?User		$user	User
 * @param	Translate	$langs	Languages
 * @return	string				'' without doliTrace or without the right
 */
function dolifarmChainTraceHtml($user, $langs)
{
	if (!$user || !isModEnabled('dolitrace') || !$user->hasRight('dolitrace', 'dolitraceharvest', 'read')) {
		return '';
	}
	$out = '<form class="dolifarm-chain-trace" method="GET" action="'.dol_escape_htmltag(dol_buildpath('/dolitrace/dolitrace_trace.php', 1)).'" role="search">';
	$out .= '<label for="dolifarm-trace-search">'.$langs->trans('DashTraceLabel').'</label>';
	$out .= '<input type="search" id="dolifarm-trace-search" name="search" class="maxwidth200" placeholder="'.dol_escape_htmltag($langs->trans('DashTracePlaceholder')).'">';
	$out .= '<input type="submit" class="button smallpaddingimp" value="'.dol_escape_htmltag($langs->trans('Search')).'">';
	$out .= '</form>';
	return $out;
}

/**
 * Html of the supply chain: one band with the numbered phases and the search of the traceability (phase G3)
 *
 * @param	array<int,array<string,mixed>>	$phases		Result of dolifarmChainPhases()
 * @param	Translate						$langs		Languages
 * @param	?User							$user		User (search of the traceability when allowed)
 * @param	string							$title		Title, the default "Supply chain" when empty
 * @param	bool							$withhead	False: no head (title and search are in the title of the zone, dolifarmChainTraceHtml())
 * @return	string
 */
function dolifarmChainHtml(array $phases, $langs, $user = null, $title = '', $withhead = true)
{
	if (count($phases) < 2) {
		return '';
	}
	$out = '<div class="dolifarm-dash-section dolifarm-chain-band dolifarm-dash-card">';
	if ($withhead) {
		$out .= '<div class="dolifarm-chain-head"><span class="dolifarm-chain-heading">'.img_picto('', 'fa-stream', 'class="pictofixedwidth"').($title !== '' ? dol_escape_htmltag($title) : $langs->trans('ChainTitle')).'</span>';
		$out .= dolifarmChainTraceHtml($user, $langs).'</div>';
	}
	// One step for each phase: number and name, big value, the lines of detail; the title link covers the whole step
	$out .= '<div class="dolifarm-chain-steps">';
	foreach (array_values($phases) as $i => $ph) {
		$out .= '<div class="dolifarm-chain-step dolifarm-chain-'.dol_escape_htmltag($ph['state']).'">';
		$name = img_picto('', $ph['picto'], 'class="pictofixedwidth opacitymedium"').($i + 1).' · '.dol_escape_htmltag($ph['label']);
		$out .= '<span class="dolifarm-chain-name" title="'.dol_escape_htmltag($ph['label']).'">'.($ph['url'] ? '<a class="dolifarm-chain-link" href="'.dol_escape_htmltag($ph['url']).'">'.$name.'</a>' : $name).'</span>';
		$out .= '<span class="dolifarm-chain-value">'.dol_escape_htmltag($ph['value']).'</span>';
		$lines = array();
		foreach ($ph['lines'] as $line) {
			$text = dol_escape_htmltag($line[0]);
			$lines[] = ($line[1] ? '<a class="dolifarm-chain-sublink" href="'.dol_escape_htmltag($line[1]).'">'.$text.'</a>' : $text);
		}
		$out .= '<span class="dolifarm-chain-lines">'.implode(' · ', $lines).'</span>';
		$out .= '</div>';
	}
	$out .= '</div></div>';
	return $out;
}

/**
 * Signals of the processing for "Needs attention": orders not started, orders without production, lots of harvest
 * waiting for the processing (only products used in a bill of materials)
 *
 * @param	DoliDB		$db			Database handler
 * @param	User		$user		User
 * @param	Translate	$langs		Languages
 * @param	int[]		$socids		Farms
 * @param	int			$max		Rows for each signal
 * @return	array<int,array{0:string,1:string,2:string,3:?int}>	Level, text (html), link html, date
 */
function dolifarmChainAttention($db, $user, $langs, array $socids, $max = 10)
{
	$rows = array();
	if (!isModEnabled('mrp') || !$user->hasRight('mrp', 'read') || empty($socids)) {
		return $rows;
	}
	require_once DOL_DOCUMENT_ROOT.'/mrp/class/mo.class.php';
	$p = $db->prefix();
	$days = dolifarmChainDays();
	$limit = "'".$db->idate(dol_time_plus_duree(dol_now(), -$days, 'd'))."'";
	$warehouses = dolifarmDashboardWarehouses($db, $socids);
	$filter = dolifarmChainMoFilter($db, $socids, $warehouses);
	$mo = new Mo($db);

	// Orders validated for more than the days, nothing consumed yet
	$sql = "SELECT m.rowid, m.ref, m.label, m.status, m.date_valid FROM ".$p."mrp_mo as m WHERE m.entity IN (".getEntity('mo').") AND m.status = 1";
	$sql .= " AND m.date_valid < ".$limit.$filter;
	$sql .= " AND NOT EXISTS (SELECT 1 FROM ".$p."mrp_production as mp WHERE mp.fk_mo = m.rowid AND mp.role = 'consumed')";
	$sql .= " ORDER BY m.date_valid".$db->plimit($max);
	foreach (dolifarmAreaRows($db, $sql) as $obj) {
		$mo->id = (int) $obj->rowid;
		$mo->ref = $obj->ref;
		$mo->label = $obj->label;
		$mo->status = (int) $obj->status;
		$rows[] = array('warning', $langs->trans('ChainMoNotStarted', $days), $mo->getNomUrl(1), $db->jdate($obj->date_valid));
	}

	// Orders in progress: raw material consumed, no finished product recorded
	$sql = "SELECT m.rowid, m.ref, m.label, m.status, m.tms FROM ".$p."mrp_mo as m WHERE m.entity IN (".getEntity('mo').") AND m.status = 2".$filter;
	$sql .= " AND EXISTS (SELECT 1 FROM ".$p."mrp_production as mp WHERE mp.fk_mo = m.rowid AND mp.role = 'consumed')";
	$sql .= " AND NOT EXISTS (SELECT 1 FROM ".$p."mrp_production as mp WHERE mp.fk_mo = m.rowid AND mp.role = 'produced')";
	$sql .= " ORDER BY m.tms".$db->plimit($max);
	foreach (dolifarmAreaRows($db, $sql) as $obj) {
		$mo->id = (int) $obj->rowid;
		$mo->ref = $obj->ref;
		$mo->label = $obj->label;
		$mo->status = (int) $obj->status;
		$rows[] = array('todo', $langs->trans('ChainMoNoProduction'), $mo->getNomUrl(1), $db->jdate($obj->tms));
	}

	// Lots of harvest in stock for more than the days, of products consumed by a bill of materials (raw material)
	if (isModEnabled('dolitrace') && isModEnabled('productbatch') && $user->hasRight('stock', 'lire') && isModEnabled('bom')) {
		$sql = "SELECT h.rowid, h.ref, h.date_harvest, pb.batch, pb.qty, pr.rowid as pid, pr.ref as pref FROM ".$p."product_batch as pb";
		$sql .= " INNER JOIN ".$p."product_stock as ps ON ps.rowid = pb.fk_product_stock";
		$sql .= " INNER JOIN ".$p."product as pr ON pr.rowid = ps.fk_product";
		$sql .= " INNER JOIN ".$p."dolitrace_harvest as h ON h.fk_product_out = ps.fk_product AND (pb.batch = h.batch_number OR pb.batch LIKE CONCAT(h.batch_number, '-%'))";
		$sql .= " INNER JOIN ".$p."dolitrace_cropplan as c ON c.rowid = h.fk_cropplan";
		$sql .= " WHERE c.fk_soc IN (".dolifarmAreaIn($db, $socids).") AND h.status = 1 AND h.batch_number <> '' AND pb.qty > 0";
		$sql .= " AND h.date_harvest < ".$limit;
		if ($warehouses !== null) {
			$sql .= (empty($warehouses) ? " AND 1 = 0" : " AND ps.fk_entrepot IN (".implode(',', array_map('intval', $warehouses)).")");
		}
		$sql .= " AND EXISTS (SELECT 1 FROM ".$p."bom_bomline as bl INNER JOIN ".$p."bom_bom as b ON b.rowid = bl.fk_bom WHERE bl.fk_product = ps.fk_product AND b.status = 1)";
		$sql .= " ORDER BY h.date_harvest".$db->plimit($max);
		foreach (dolifarmAreaRows($db, $sql) as $obj) {
			$url = DOL_URL_ROOT.'/product/stock/productlot_list.php?search_batch='.urlencode((string) $obj->batch);
			$link = '<a href="'.dol_escape_htmltag($url).'">'.img_picto('', 'lot', 'class="pictofixedwidth"').dol_escape_htmltag($obj->batch).'</a>';
			$rows[] = array('todo', $langs->trans('ChainLotWaiting', $obj->pref, price((float) $obj->qty, 0, $langs, 0, 0, 2), $days), $link, $db->jdate($obj->date_harvest));
		}
	}
	return $rows;
}
