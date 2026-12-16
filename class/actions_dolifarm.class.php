<?php
/* Copyright (C) 2023		Laurent Destailleur			<eldy@users.sourceforge.net>
 * Copyright (C) 2026		Luigi Grillo - doliFarm.com	<info@dolifarm.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file    class/actions_dolifarm.class.php
 * \ingroup dolifarm
 * \brief   Hooks of doliFarm (home page of Dolibarr: farm group of the dashboard of open elements)
 */



require_once DOL_DOCUMENT_ROOT.'/core/class/commonhookactions.class.php';

/**
 * Class ActionsDolifarm
 */
class ActionsDolifarm extends CommonHookActions
{
	/**
	 * @var DoliDB Database handler.
	 */
	public $db;

	/**
	 * @var string Error code (or message)
	 */
	public $error = '';

	/**
	 * @var string[] Errors
	 */
	public $errors = array();


	/**
	 * @var mixed[] Hook results. Propagated to $hookmanager->resArray for later reuse
	 */
	public $results = array();

	/**
	 * @var ?string String displayed by executeHook() immediately after return
	 */
	public $resprints;

	/**
	 * @var int		Priority of hook (50 is used if value is not defined)
	 */
	public $priority;


	/**
	 * Constructor
	 *
	 *  @param	DoliDB	$db      Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}


	/**
	 * Home page of Dolibarr: line of the expiries (licences, checks of the sprayers, authorisations...) in the dashboard
	 *
	 * @param	array<string,mixed>	$parameters	Parameters
	 * @param	object				$object		Not used
	 * @param	string				$action		Not used
	 * @param	HookManager			$hookmanager	Hook manager
	 * @return	int									0
	 */
	public function addOpenElementsDashboardLine($parameters, &$object, &$action, $hookmanager)
	{
		global $user, $langs;

		$this->results = array();
		if (!isModEnabled('dolifarm') || !in_array('index', explode(':', $parameters['context']))) {
			return 0;
		}
		dol_include_once('/dolifarm/lib/dolifarm_expiry.lib.php');
		require_once DOL_DOCUMENT_ROOT.'/core/class/workboardresponse.class.php';
		$langs->load('dolifarm@dolifarm');

		$all = dolifarmExpiryList($this->db, $user);
		$board = new WorkboardResponse();
		$board->img = img_picto('', 'fa-calendar-times');
		$board->label = $langs->trans('DashboardExpiries', dolifarmExpiryDays());
		$board->labelShort = $langs->trans('DashboardExpiriesShort');
		$board->url = dol_buildpath('/dolifarm/dolifarmindex.php', 1).'?mainmenu=dolifarm';
		$board->warning_delay = 0;
		$board->nbtodo = count($all);
		foreach ($all as $row) {
			if ($row['state'] == 'overdue') {
				$board->nbtodolate++;
			}
		}
		$this->results = array('dolifarm_expiry' => $board);
		return 0;
	}

	/**
	 * Home page of Dolibarr: group "Farm" of the dashboard of open elements
	 *
	 * @param	array<string,mixed>	$parameters	Parameters
	 * @param	object				$object		Not used
	 * @param	string				$action		Not used
	 * @param	HookManager			$hookmanager	Hook manager
	 * @return	int									0
	 */
	public function addOpenElementsDashboardGroup($parameters, &$object, &$action, $hookmanager)
	{
		$this->results = array();
		if (!isModEnabled('dolifarm') || !in_array('index', explode(':', $parameters['context']))) {
			return 0;
		}
		$this->results = array(
			'dolifarm' => array(
				'lang' => 'dolifarm@dolifarm',
				'groupName' => 'DashboardFarm',
				'stats' => array('dolifarm_expiry'),
			),
		);
		return 0;
	}

	/**
	 * After a successful login: the page "Getting started" opens at the first page shown, unless the user turned it off
	 *
	 * The redirect is not done here, because the login transaction is committed after this hook.
	 *
	 * @param	array<string,mixed>	$parameters	Hook metadatas (context, etc...)
	 * @param	User				$object		The user who logged in
	 * @param	?string				$action		Current action
	 * @param	HookManager			$hookmanager	Hook manager propagated to allow calling another hook
	 * @return	int									0
	 */
	public function afterLogin($parameters, &$object, &$action, $hookmanager)
	{
		dol_include_once('/dolifarm/lib/dolifarm_start.lib.php');
		if ($object instanceof User && dolifarmStartAtLogin($object, false)) {
			$_SESSION['dolifarm_start_pending'] = 1;
		}
		return 0;
	}

	/**
	 * Before the header of the first page after the login: open the page "Getting started"
	 *
	 * @param	array<string,mixed>	$parameters	Hook metadatas (context, etc...)
	 * @param	?CommonObject		$object		Not used
	 * @param	?string				$action		Current action
	 * @param	HookManager			$hookmanager	Hook manager propagated to allow calling another hook
	 * @return	int									0
	 */
	public function llxHeader($parameters, &$object, &$action, $hookmanager)
	{
		global $user;

		if (empty($_SESSION['dolifarm_start_pending'])) {
			return 0;
		}
		dol_include_once('/dolifarm/lib/dolifarm_start.lib.php');
		dol_include_once('/dolifarm/lib/dolifarm_area.lib.php');

		// Help me or the area of doliFarm, as chosen in the setup (DOLIFARM_LOGIN_PAGE)
		$startpage = dolifarmLoginPageUrl($this->db, $user);
		if (!($user instanceof User) || !dolifarmStartAtLogin($user) || (isset($_SERVER['PHP_SELF']) && $_SERVER['PHP_SELF'] === $startpage)) {
			unset($_SESSION['dolifarm_start_pending']);
			return 0;
		}
		// Not on a form submission (except the login form itself), a popup or a page without header: wait for the next page
		$islogin = (GETPOST('actionlogin', 'aZ09') === 'login');
		if (($_SERVER['REQUEST_METHOD'] !== 'GET' && !$islogin) || headers_sent() || GETPOST('dol_openinpopup', 'aZ09') || !empty($parameters['disablehead'])) {
			return 0;
		}
		unset($_SESSION['dolifarm_start_pending']);
		header('Location: '.$startpage);
		exit;
	}

	/**
	 * Card of a third party, before its actions: SDI recipient code saved in capitals without spaces. With doliDesk enabled
	 * doliDesk does it, on the same shared field.
	 *
	 * @param	array<string,mixed>	$parameters	Hook metadatas, with 'context'
	 * @param	?CommonObject		$object		Third party
	 * @param	?string				$action		Current action
	 * @param	HookManager			$hookmanager	Hook manager
	 * @return	int									0
	 */
	public function doActions($parameters, &$object, &$action, $hookmanager)
	{
		if (!in_array('thirdpartycard', explode(':', (string) ($parameters['context'] ?? '')), true) || !in_array($action, array('add', 'update'), true)
			|| !GETPOSTISSET('options_dolidesk_sdi') || !isModEnabled('dolifarm') || isModEnabled('dolidesk')) {
			return 0;
		}
		dol_include_once('/dolifarm/lib/dolifarm_pecsdi.lib.php');
		$_POST['options_dolidesk_sdi'] = dolifarmSdiNormalize(GETPOST('options_dolidesk_sdi', 'alphanohtml'));
		return 0;
	}

	/**
	 * One list of contacts of doliDesk (optional module): role "Managed farm" for the farms managed by the suite, only in
	 * multi-farm mode
	 *
	 * @param	array<string,mixed>	$parameters		Hook metadatas, with 'context'
	 * @param	mixed				$object			Not used
	 * @param	?string				$action			Current action
	 * @param	HookManager			$hookmanager	Hook manager
	 * @return	int									0
	 */
	public function dolideskContactRoles($parameters, &$object, &$action, $hookmanager)
	{
		global $langs;

		$this->results = array();
		// Dolibarr runs a module once per call, in the first of the contexts of the page: the list of contexts is in 'context'
		if (!array_intersect(array('dolideskcontactlist', 'dolideskcontactcard'), explode(':', (string) ($parameters['context'] ?? ''))) || !isModEnabled('dolifarm') || !getDolGlobalInt('DOLIFARM_MULTIFARM')) {
			return 0;	// With one farm the role says nothing
		}
		dol_include_once('/dolifarm/lib/dolifarm_farm.lib.php');
		$langs->load('dolifarm@dolifarm');
		$this->results['dolifarm_managed'] = array('label' => $langs->trans('DolifarmManagedFarmRole'), 'socids' => dolifarmManagedFarmIds());
		return 0;
	}

	/**
	 * Typology of the products of doliDesk (optional module): the fields of the suite that do not fit a typology are
	 * folded in the card of the product (seed status only for the inputs, expected yield only for what comes from a
	 * processing, public story only for what is sold)
	 *
	 * @param	array<string,mixed>	$parameters		Hook metadatas, with 'context'
	 * @param	mixed				$object			Not used
	 * @param	?string				$action			Not used
	 * @param	HookManager			$hookmanager	Hook manager
	 * @return	int									0
	 */
	public function dolideskProductFields($parameters, &$object, &$action, $hookmanager)
	{
		$this->results = array();
		if (!in_array('dolideskproduct', explode(':', (string) ($parameters['context'] ?? '')), true) || !isModEnabled('dolifarm')) {
			return 0;
		}
		$seed = 'options_dolifarm_seed_status';
		$yield = 'options_dolitrace_yield_expected';
		$story = 'options_dolitrace_public_story';
		$this->results['fold'] = array(
			'input' => array($yield, $story),
			'raw' => array($seed, $yield),
			'semi' => array($seed, $story),
			'finished' => array($seed),
			'packaging' => array($seed, $yield, $story),
			'service' => array($seed, $yield, $story),
		);
		return 0;
	}

	/**
	 * Column "Expected" of "Stock and lots" of doliDesk (optional module): harvests still to come of the production plans
	 * and products of the treatments and operations in draft of doliTrace (read only, dolitrace_forecast.lib.php)
	 *
	 * @param	array<string,mixed>	$parameters		Hook metadatas, with 'context' and 'productids'
	 * @param	mixed				$object			Not used
	 * @param	?string				$action			Not used
	 * @param	HookManager			$hookmanager	Hook manager
	 * @return	int									0
	 */
	public function dolideskStockForecast($parameters, &$object, &$action, $hookmanager)
	{
		global $langs;

		$this->results = array();
		if (!in_array('dolideskstock', explode(':', (string) ($parameters['context'] ?? '')), true) || !isModEnabled('dolifarm') || !isModEnabled('dolitrace')
			|| !dol_include_once('/dolitrace/lib/dolitrace_forecast.lib.php') || !function_exists('dolitraceStockForecast')) {
			return 0;
		}
		$langs->load('dolitrace@dolitrace');
		$kinds = array('harvest' => 'DolitraceForecastHarvest', 'treatment' => 'DolitraceForecastTreatment', 'operation' => 'DolitraceForecastOperation', 'need' => 'DolitraceForecastNeed');
		// Keys "p<id>": the hook manager merges the results of the modules with array_merge_recursive
		foreach (dolitraceStockForecast($this->db, (array) ($parameters['productids'] ?? array())) as $productid => $items) {
			foreach ($items as $item) {
				$label = $langs->trans($kinds[$item['kind']]).' <a href="'.dol_escape_htmltag($item['url']).'">'.dol_escape_htmltag($item['ref']).'</a>';
				$this->results['p'.((int) $productid)][] = array('label' => $label, 'qty' => (float) $item['qty'], 'date' => (int) $item['date'], 'unit' => (string) $item['unit']);
			}
		}
		return 0;
	}

	/**
	 * Page "Stock and lots" of doliDesk (optional module): organic status of the lots, warehouses dedicated to an organic
	 * status (separate premises, decision D6 of audit 03/04), rows of treatments and operations of doliTrace to regularize
	 * (stock not enough: they do not block the register, decision D5)
	 *
	 * @param	array<string,mixed>	$parameters		Hook metadatas, with 'context', 'lots' (product, lot, warehouse) and 'warehouses'
	 * @param	mixed				$object			Not used
	 * @param	?string				$action			Current view
	 * @param	HookManager			$hookmanager	Hook manager
	 * @return	int									0
	 */
	public function dolideskStockInfo($parameters, &$object, &$action, $hookmanager)
	{
		global $langs, $user;

		$this->results = array();
		if (!in_array('dolideskstock', explode(':', (string) ($parameters['context'] ?? '')), true) || !isModEnabled('dolifarm')) {
			return 0;
		}
		$langs->loadLangs(array('dolifarm@dolifarm', 'dolitrace@dolitrace'));
		dol_include_once('/dolifarm/lib/dolifarm_bio.lib.php');
		$labels = array('BIO' => array($langs->trans('SeedStatusBio'), 'badge-status4'), 'INCONV' => array($langs->trans('SeedStatusInConversion'), 'badge-status1'), 'NONBIO' => array($langs->trans('SeedStatusNonBio'), 'badge-secondary'));
		$this->results['status_title'] = $langs->trans('DolifarmLotBioStatus');
		$this->results['status_labels'] = $labels;

		// Warehouses dedicated to an organic status
		$dedicated = array();
		$this->results['warehouse_note'] = array();
		foreach ((array) ($parameters['warehouses'] ?? array()) as $warehouseid) {
			$code = dolifarmBioWarehouseDedication($this->db, (int) $warehouseid);
			$dedicated[(int) $warehouseid] = $code;
			if (isset($labels[$code])) {
				$this->results['warehouse_note'][(int) $warehouseid] = $langs->trans('DolifarmWarehouseDedicatedTo', $labels[$code][0]);
			}
		}

		// Organic status of the lots: suffix of the lot, harvest of doliTrace, warehouse dedicated to a status
		$withtrace = (isModEnabled('dolitrace') && dol_include_once('/dolitrace/class/dolitraceharvest.class.php') && dol_include_once('/dolitrace/lib/dolitrace_processing.lib.php') && function_exists('dolitraceLotBioStatus'));
		$this->results['lot_status'] = array();
		foreach ((array) ($parameters['lots'] ?? array()) as $lot) {
			list($productid, $batch, $warehouseid) = array((int) $lot[0], (string) $lot[1], (int) $lot[2]);
			$status = '';
			if (str_ends_with($batch, '-BIO')) {
				$status = 'BIO';
			} elseif (str_ends_with($batch, '-INCONV')) {
				$status = 'INCONV';
			} elseif ($batch !== '' && $withtrace) {
				$status = (string) dolitraceLotBioStatus($this->db, $productid, $batch);
			}
			if ($status === '' && !empty($dedicated[$warehouseid])) {
				$status = $dedicated[$warehouseid];
			}
			if ($status !== '') {
				$this->results['lot_status'][$productid.'|'.$batch] = $status;
			}
		}

		// Rows to regularize of doliTrace (treatments and operations whose stock movement was not possible)
		if (isModEnabled('dolitrace')) {
			$rows = array();
			$restrict = '';
			if (!$user->hasRight('societe', 'client', 'voir')) {
				$restrict = " AND t.fk_soc IN (SELECT sc.fk_soc FROM ".$this->db->prefix()."societe_commerciaux as sc WHERE sc.fk_user = ".((int) $user->id).")";
			}
			$sources = array();
			if ($user->hasRight('dolitrace', 'dolitracetreatment', 'read')) {
				$sql = "SELECT t.rowid as id, t.ref, tp.fk_product, tp.product_label as plabel, tp.qty_total as qty, tp.qty_unit, tp.batch, tp.stock_error, tp.fk_warehouse";
				$sql .= " FROM ".$this->db->prefix()."dolitrace_treatment_product as tp INNER JOIN ".$this->db->prefix()."dolitrace_treatment as t ON t.rowid = tp.fk_treatment";
				$sql .= " WHERE tp.stock_status = 2 AND t.entity IN (".getEntity('dolitracetreatment').")".$restrict." ORDER BY t.ref";
				$sources[] = array($sql, '/dolitrace/dolitracetreatment_card.php');
			}
			if ($user->hasRight('dolitrace', 'dolitraceoperation', 'read')) {
				$sql = "SELECT t.rowid as id, t.ref, t.fk_product, pr.label as plabel, t.qty_used as qty, '' as qty_unit, t.batch_input as batch, t.stock_error, 0 as fk_warehouse";
				$sql .= " FROM ".$this->db->prefix()."dolitrace_operation as t LEFT JOIN ".$this->db->prefix()."product as pr ON pr.rowid = t.fk_product";
				$sql .= " WHERE t.stock_status = 2 AND t.entity IN (".getEntity('dolitraceoperation').")".$restrict." ORDER BY t.ref";
				$sources[] = array($sql, '/dolitrace/dolitraceoperation_card.php');
			}
			foreach ($sources as $source) {
				$resql = $this->db->query($source[0]);
				while ($resql && ($obj = $this->db->fetch_object($resql))) {
					$actions = array();
					if ((int) $obj->fk_product > 0 && isModEnabled('supplier_order') && $user->hasRight('fournisseur', 'commande', 'creer')) {
						$actions[] = '<a class="butActionSmall" href="'.DOL_URL_ROOT.'/fourn/commande/card.php?action=create">'.$langs->trans('DolifarmRegisterPurchase').'</a>';
					}
					if ((int) $obj->fk_product > 0 && $user->hasRight('stock', 'mouvement', 'creer')) {
						$url = DOL_URL_ROOT.'/product/stock/product.php?id='.((int) $obj->fk_product).'&action=correction&token='.newToken().((int) $obj->fk_warehouse > 0 ? '&dwid='.((int) $obj->fk_warehouse) : '');
						$actions[] = '<a class="butActionSmall" href="'.dol_escape_htmltag($url).'">'.$langs->trans('DoliDeskCorrectWithReason').'</a>';
					}
					$rows[] = array(
						'label' => (string) $obj->ref,
						'url' => dol_buildpath($source[1], 1).'?id='.((int) $obj->id),
						'product' => trim((string) $obj->plabel.((string) $obj->batch !== '' ? ' · '.$obj->batch : '').((float) $obj->qty ? ' · '.price((float) $obj->qty, 0, $langs, 0, -1, -1).((string) $obj->qty_unit !== '' ? ' '.$obj->qty_unit : '') : '')),
						'reason' => (string) $obj->stock_error,
						'actions' => implode(' ', $actions),
					);
				}
			}
			$this->results['to_regularize'] = $rows;
		}
		return 0;
	}

	/**
	 * Simple card of doliDesk (optional module): box "Farm" with dossier, plots, organic certificate and production plans
	 *
	 * Shown for the third parties with a farm dossier or plots, to the users who can read them.
	 *
	 * @param	array<string,mixed>	$parameters		Hook metadatas, with 'context' and 'socid'
	 * @param	mixed				$object			Third party or contact
	 * @param	?string				$action			Current action
	 * @param	HookManager			$hookmanager	Hook manager
	 * @return	int									0
	 */
	public function dolideskContactCardBoxes($parameters, &$object, &$action, $hookmanager)
	{
		global $langs, $user;

		$this->results = array();
		$socid = (int) ($parameters['socid'] ?? 0);
		if ($socid <= 0 || !in_array('dolideskcontactcard', explode(':', (string) ($parameters['context'] ?? '')), true) || !isModEnabled('dolifarm')) {
			return 0;
		}
		$readdossier = $user->hasRight('dolifarm', 'dolifarmfarmdossier', 'read');
		$readplot = $user->hasRight('dolifarm', 'dolifarmplot', 'read');
		if (!$readdossier && !$readplot) {
			return 0;
		}
		$langs->loadLangs(array('dolifarm@dolifarm', 'dolitrace@dolitrace'));
		$lines = array();
		if ($readdossier) {
			$sql = "SELECT rowid, ref, date_validity_end FROM ".$this->db->prefix()."dolifarm_farmdossier";
			$sql .= " WHERE fk_soc = ".$socid." AND entity IN (".getEntity('dolifarmfarmdossier').")";
			$sql .= " ORDER BY rowid DESC".$this->db->plimit(1);
			$resql = $this->db->query($sql);
			if ($resql && ($obj = $this->db->fetch_object($resql))) {
				$end = $this->db->jdate($obj->date_validity_end);
				$lines[] = array('label' => $langs->trans('DoliFarmFarmDossier').' '.$obj->ref, 'url' => dol_buildpath('/dolifarm/dolifarmfarmdossier_card.php', 1).'?id='.((int) $obj->rowid),
					'value' => ($end ? $langs->trans('DolifarmValidUntil', dol_print_date($end, 'day')) : ''));
			}
		}
		if ($readplot) {
			$sql = "SELECT COUNT(rowid) as nb, SUM(CASE WHEN size_conducted > 0 THEN size_conducted WHEN size_sau > 0 THEN size_sau ELSE COALESCE(size_total, 0) END) as ha";
			$sql .= " FROM ".$this->db->prefix()."dolifarm_plot WHERE fk_soc = ".$socid." AND entity IN (".getEntity('dolifarmplot').")";
			$resql = $this->db->query($sql);
			$obj = ($resql ? $this->db->fetch_object($resql) : null);
			if ($obj && (int) $obj->nb > 0) {
				$lines[] = array('label' => $langs->trans('DoliFarmPlots'), 'url' => dol_buildpath('/dolifarm/dolifarmplot_list.php', 1).'?search_fk_soc='.$socid,
					'value' => ((int) $obj->nb).' &middot; '.price(round((float) $obj->ha, 2), 0, $langs, 0, -1, 2).' ha');
			}
		}
		if (empty($lines)) {
			return 0;	// Not a farm of the suite
		}
		// Organic certificate (extrafields of the third party)
		if (is_object($object) && isset($object->array_options) && !empty($object->array_options['options_dolifarm_bio_cert'])) {
			$end = $object->array_options['options_dolifarm_bio_cert_end'] ?? '';
			$end = (is_numeric($end) ? (int) $end : ($end ? $this->db->jdate($end) : 0));
			$lines[] = array('label' => $langs->trans('DolifarmBioCert').' '.$object->array_options['options_dolifarm_bio_cert'],
				'value' => ($end ? $langs->trans('DolifarmExpiresOn', dol_print_date($end, 'day')) : ''));
		}
		// Production plans in progress (doliTrace, optional)
		if (isModEnabled('dolitrace') && $user->hasRight('dolitrace', 'dolitracecropplan', 'read')) {
			$sql = "SELECT COUNT(rowid) as nb FROM ".$this->db->prefix()."dolitrace_cropplan WHERE fk_soc = ".$socid." AND status = 1 AND entity IN (".getEntity('dolitracecropplan').")";
			$resql = $this->db->query($sql);
			$obj = ($resql ? $this->db->fetch_object($resql) : null);
			$lines[] = array('label' => $langs->trans('DolifarmProductionPlansInProgress'), 'url' => dol_buildpath('/dolitrace/dolitracecropplan_list.php', 1).'?search_fk_soc='.$socid.'&search_status=1',
				'value' => (string) ((int) ($obj->nb ?? 0)));
		}
		$this->results['dolifarm_farm'] = array('title' => $langs->trans('DolifarmFarmBox'), 'picto' => 'fa-tractor', 'position' => 10, 'lines' => $lines);
		return 0;
	}

	/**
	 * Left menu of the suite: only the section of the current page (Farm dossier, Field notebook, Organic registers,
	 * Field data) shows its entries, and every entry has the icon of its object
	 *
	 * The sections are the entries of level 0 of the top menu "dolifarm" (doliFarm, doliTrace twice and doliField);
	 * the section of a page is the module of its folder, the organic pages of doliTrace have their own. On the other pages, "Help me" and the area of doliFarm included, the sections are closed.
	 * Dolibarr shows the prefix of the entries of level 0 only: the icon of the other entries goes at the start of their
	 * title, in a tag <i> that the tooltip of the entry leaves out.
	 *
	 * @param	array<string,mixed>				$parameters	Hook metadatas, with 'mainmenu'
	 * @param	array<int,array<string,mixed>>	$object		Entries of the left menu
	 * @param	?string							$action		Current action
	 * @param	HookManager						$hookmanager	Hook manager propagated to allow calling another hook
	 * @return	int											0 if nothing to do, 1 to replace the entries by $this->results
	 */
	public function menuLeftMenuItems($parameters, &$object, &$action, $hookmanager)
	{
		$this->results = array();	// With 0, Dolibarr would add the results of a previous hook as a menu entry
		if (($parameters['mainmenu'] ?? '') !== 'dolifarm' || !is_array($object)) {
			return 0;
		}
		dol_include_once('/dolifarm/lib/dolifarm_icons.lib.php');
		$sections = array('dolifarm' => 'dolifarmfarmdossier', 'dolitrace' => 'dolitrace', 'dolitrace_bio' => 'dolitrace_bio', 'dolifield' => 'dolifield');
		$current = '';
		if (preg_match('#/(dolifarm|dolitrace|dolifield)/([^/]+)$#', (string) ($_SERVER['PHP_SELF'] ?? ''), $reg) && !in_array($reg[2], array('dolifarm_start.php', 'dolifarmindex.php'), true)) {
			$current = $sections[$reg[1]];
			// Organic registers and inspections: section "Organic registers" (2026-12-16)
			if ($reg[1] == 'dolitrace' && preg_match('/^dolitrace(_bioregister|bioinspection_)/', $reg[2])) {
				$current = $sections['dolitrace_bio'];
			}
		}
		// Single-farm mode: "Farm dossier" opens the card of the dossier of the farm (the list when it has none yet)
		$dossierurl = '';
		dol_include_once('/dolifarm/lib/dolifarm_farm.lib.php');
		$singlesocid = dolifarmSingleFarmSocid();
		if ($singlesocid > 0) {
			$sql = "SELECT rowid FROM ".$this->db->prefix()."dolifarm_farmdossier";
			$sql .= " WHERE fk_soc = ".((int) $singlesocid)." AND entity IN (".getEntity('dolifarmfarmdossier').")";
			$sql .= " ORDER BY rowid DESC".$this->db->plimit(1);
			$resql = $this->db->query($sql);
			if ($resql && ($obj = $this->db->fetch_object($resql))) {
				$dossierurl = '/dolifarm/dolifarmfarmdossier_card.php?id='.((int) $obj->rowid);
			}
		}
		$allopen = getDolGlobalInt('DOLIFARM_MENU_ALL_OPEN');
		$entries = array();
		$open = true;
		foreach ($object as $entry) {
			$icon = dolifarm_menu_icon((string) ($entry['leftmenu'] ?? ''));
			if (empty($entry['level'])) {
				$open = $allopen || !in_array((string) ($entry['leftmenu'] ?? ''), $sections, true) || $entry['leftmenu'] === $current;
				if ($icon !== '') {
					$entry['prefix'] = '<span class="fas '.$icon.' paddingright pictofixedwidth valignmiddle"></span>';
				}
				if ($dossierurl !== '' && ($entry['leftmenu'] ?? '') === 'dolifarmfarmdossier') {
					$entry['url'] = $dossierurl;
				}
				$entries[] = $entry;
			} elseif ($open) {
				if ($icon !== '' && strpos((string) $entry['titre'], '<i class="fas') !== 0) {
					$entry['titre'] = '<i class="fas '.$icon.' paddingright pictofixedwidth opacitymedium" aria-hidden="true"></i>'.$entry['titre'];
				}
				$entries[] = $entry;
			}
		}
		$this->results = $entries;
		return 1;
	}

	/**
	 * Arrows previous/next of the banner of the cards of the suite (Form::showrefnav): only among the objects of the farms
	 * the user can see, the same rule of the lists and of the cards, which refuse the others ("Access denied")
	 *
	 * @param	array<string,mixed>	$parameters	Hook metadatas, with 'showrefnav' when called by the banner
	 * @param	?CommonObject		$object		Object of the card
	 * @param	?string				$action		Current action
	 * @param	HookManager			$hookmanager	Hook manager
	 * @return	int									0
	 */
	public function printFieldListWhere($parameters, &$object, &$action, $hookmanager)
	{
		global $user;

		if (empty($parameters['showrefnav']) || !is_object($object) || !in_array($object->module ?? '', array('dolifarm', 'dolitrace', 'dolifield'), true) || empty($object->fields)) {
			return 0;
		}
		dol_include_once('/dolifarm/lib/dolifarm_access.lib.php');
		dol_include_once('/dolifarm/lib/dolifarm_farm.lib.php');
		if (isset($object->fields['fk_soc'])) {
			$this->resprints = dolifarmSqlSocFilter($user, 'te.fk_soc', true, dolifarmAcceptsProcessors($object));
		} elseif (isset($object->fields['fk_cropplan']) && isModEnabled('dolitrace') && dol_include_once('/dolitrace/lib/dolitrace_access.lib.php')) {
			$this->resprints = dolitraceSqlCropplanSocFilter($user, 'te.fk_cropplan');
		}
		return 0;
	}
}
