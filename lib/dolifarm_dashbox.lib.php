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
 * \file    lib/dolifarm_dashbox.lib.php
 * \ingroup dolifarm
 * \brief   Widgets of the dashboard of doliFarm with the standard system of Dolibarr: an own area of widgets (code
 *          dolifarmDashBoxesArea()), where every user adds, removes and moves the boxes (llx_boxes, MAIN_BOXES_<code>).
 *          The boxes show the farm chosen on the dashboard; elsewhere (Home) all the farms of the user.
 */

include_once DOL_DOCUMENT_ROOT.'/core/boxes/modules_boxes.php';
include_once DOL_DOCUMENT_ROOT.'/core/class/infobox.class.php';

/**
 * Code of the area of the widgets of the dashboard (column position of llx_boxes; the codes of Dolibarr are below 100)
 *
 * @return	int
 */
function dolifarmDashBoxesArea()
{
	return 5001;
}

/**
 * Widgets of the area: file of the box => column and order. The first ones are shown by default, the others
 * (order Z) are only in the list "Add a widget"
 *
 * @param	bool	$all	True for all the widgets, false for the ones shown by default
 * @return	array<string,string>
 */
function dolifarmDashBoxesDefaults($all = true)
{
	$boxes = array(
		'dolifarm_DashPlanned.php@dolifarm' => 'A01',
		'dolifarm_DashStock.php@dolifarm' => 'A02',
		'dolifarm_DashPlans.php@dolifarm' => 'A03',
		'box_dolifield_weather.php@dolifield' => 'B01',
		'dolifarm_DashActivity.php@dolifarm' => 'B02',
		'dolifarmwidgettopplannedproducts.php@dolifarm' => 'B03',
		'dolifarm_Expiry.php@dolifarm' => 'Z01',
		'dolifarm_TotDossiers.php@dolifarm' => 'Z03',
		'dolifarm_TotPlots.php@dolifarm' => 'Z04',
		'dolifarm_TotMachines.php@dolifarm' => 'Z05',
	);
	return ($all ? $boxes : array_filter($boxes, function ($order) {
		return $order[0] != 'Z';
	}));
}

/**
 * Scope of the widgets: set by the dashboard before the widgets are loaded, else all the farms of the user
 *
 * @param	?array{socid:int,farms:array<int,string>,portfolio:bool,nobusiness:bool}	$set	Scope to set, null to read it
 * @return	array{socid:int,farms:array<int,string>,portfolio:bool,nobusiness:bool,dashboard:bool}
 */
function dolifarmDashBoxScope($set = null)
{
	global $db, $user;
	static $scope = null;

	if ($set !== null) {
		$scope = array_merge($set, array('dashboard' => true));
	}
	if ($scope === null) {
		dol_include_once('/dolifarm/lib/dolifarm_area.lib.php');
		$farms = dolifarmAreaFarms($db, $user);
		$scope = array('socid' => (count($farms) == 1 ? (int) array_key_first($farms) : 0), 'farms' => $farms, 'portfolio' => false, 'nobusiness' => false, 'dashboard' => false);
	}
	return $scope;
}

/**
 * Farm chosen on the dashboard, for the widgets of other modules (doliField): 0 outside the dashboard or for all farms
 *
 * @return	int
 */
function dolifarmDashBoxCurrentSocid()
{
	$scope = dolifarmDashBoxScope();
	return ($scope['dashboard'] ? (int) $scope['socid'] : 0);
}

/**
 * Widgets of the area: the default ones activated once for everybody (a widget of a module enabled later is added at
 * its first time), the personal setup of the user created at the first visit so that the list to add widgets is shown
 *
 * @param	DoliDB	$db		Database handler
 * @param	User	$user	User
 * @return	void
 */
function dolifarmDashBoxesEnsure($db, $user)
{
	global $conf;

	require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';	// dolibarr_set_const()
	$area = dolifarmDashBoxesArea();
	$confuserzone = 'MAIN_BOXES_'.$area;
	$defaults = dolifarmDashBoxesDefaults();

	// Widgets already activated: "file:id of the definition" (id 0 for the values written before 1.17.1, file only)
	$done = array();
	foreach (array_filter(explode(',', getDolGlobalString('DOLIFARM_DASHBOXES_DONE'))) as $item) {
		$parts = explode(':', $item);
		$done[$parts[0]] = (int) ($parts[1] ?? 0);
	}

	// Definitions of the default widgets and whether they are activated in the area for everybody
	$in = array();
	foreach (array_keys($defaults) as $file) {
		$in[] = "'".$db->escape($file)."'";
	}
	$sql = "SELECT d.rowid, d.file, COUNT(b.rowid) as nb FROM ".$db->prefix()."boxes_def as d";
	$sql .= " LEFT JOIN ".$db->prefix()."boxes as b ON b.box_id = d.rowid AND b.position = ".((int) $area)." AND b.fk_user = 0 AND b.entity = ".((int) $conf->entity);
	$sql .= " WHERE d.entity = ".((int) $conf->entity)." AND d.file IN (".implode(',', $in).")";
	$sql .= " GROUP BY d.rowid, d.file";
	$resql = $db->query($sql);
	$changed = $reset = false;
	while ($resql && ($obj = $db->fetch_object($resql))) {
		$file = (string) $obj->file;
		$id = (int) $obj->rowid;
		$known = array_key_exists($file, $done);
		// A widget activated once is activated again only when its definition is new: disabling its module deletes the
		// definition and all its rows (also the personal ones), enabling it creates a new definition. A widget removed
		// by the administrator in the setup of the widgets keeps its definition and is not activated again.
		// Values written before 1.17.1 have no id: the widget counts as deleted only if it has no row left
		$again = ($known && $done[$file] != $id && ($done[$file] > 0 || (int) $obj->nb == 0));
		if ((!$known || $again) && (int) $obj->nb == 0) {
			$db->query("INSERT INTO ".$db->prefix()."boxes (box_id, position, box_order, fk_user, entity) VALUES (".$id.", ".((int) $area).", '".$db->escape($defaults[$file])."', 0, ".((int) $conf->entity).")");
		}
		// New definition of a widget shown before (not only of the ones still to add): the personal setups miss it
		if ($again && isset(dolifarmDashBoxesDefaults(false)[$file])) {
			$reset = true;
		}
		if (!$known || $done[$file] != $id) {
			$done[$file] = $id;
			$changed = true;
		}
	}
	if ($changed) {
		$items = array();
		foreach ($done as $file => $id) {
			$items[] = $file.':'.$id;
		}
		dolibarr_set_const($db, 'DOLIFARM_DASHBOXES_DONE', implode(',', $items), 'chaine', 0, '', $conf->entity);
	}
	// After a module was disabled and enabled again the personal setups miss its widgets: they are made again
	if ($reset) {
		dol_syslog(__FUNCTION__.' widgets of the area '.$area.' activated again after the reactivation of their module', LOG_DEBUG);
		$db->query("DELETE FROM ".$db->prefix()."user_param WHERE param = '".$db->escape($confuserzone)."' AND entity = ".((int) $conf->entity));
		unset($user->conf->$confuserzone);
	}

	// Personal setup at the first visit: the default widgets, in their order
	if (empty($user->conf->$confuserzone)) {
		$cols = array('A' => array(), 'B' => array());
		$shown = dolifarmDashBoxesDefaults(false);
		foreach (InfoBox::listBoxes($db, 'activated', $area, null, array(), 0) as $box) {
			// sourcefile "/module/core/boxes/file.php" is "file.php@module" in llx_boxes_def
			$file = preg_replace('#^/([^/]+)/core/boxes/(.+)$#', '$2@$1', (string) ($box->sourcefile ?? ''));
			if ((int) $box->fk_user == 0 && isset($shown[$file])) {
				$col = (strtoupper(substr((string) $box->box_order, 0, 1)) == 'B' ? 'B' : 'A');
				$cols[$col][] = (int) $box->box_id;
			}
		}
		if ($cols['A'] || $cols['B']) {
			InfoBox::saveboxorder($db, $area, 'A:'.implode(',', $cols['A']).'-B:'.implode(',', $cols['B']), $user->id);
			$user->conf->$confuserzone = 1;
		}
	}
}

/**
 * Widget of the dashboard made from a box of dolifarm_area/dolifarm_dashboard (dolifarmAreaBoxStart()): the title goes
 * in the head of the widget, the rows in its body
 */
abstract class DoliFarmDashBox extends ModeleBoxes
{
	/**
	 * @var string Module of the translations
	 */
	public $lang = 'dolifarm@dolifarm';

	/**
	 * @var string[] Modules needed
	 */
	public $depends = array('dolifarm');

	/**
	 * @var string Type of widget
	 */
	public $widgettype = '';

	/**
	 * Constructor
	 *
	 * @param	DoliDB	$db			Database handler
	 * @param	string	$param		More parameters
	 */
	public function __construct(DoliDB $db, $param = '')
	{
		global $user;

		parent::__construct($db, $param);
		$this->param = $param;
		$this->hidden = (!$user->hasRight('dolifarm', 'dolifarmfarmdossier', 'read') || !$this->isAvailable());
	}

	/**
	 * Whether the widget can be used (other modules, rights)
	 *
	 * @return	bool
	 */
	protected function isAvailable()
	{
		return true;
	}

	/**
	 * HTML of the box, made with dolifarmAreaBoxStart() and dolifarmAreaBoxEnd(); '' when there is nothing to show
	 *
	 * @param	array{socid:int,farms:array<int,string>,portfolio:bool,nobusiness:bool,dashboard:bool}	$scope	Farms
	 * @param	int		$max	Rows
	 * @return	string
	 */
	abstract protected function boxHtml($scope, $max);

	/**
	 * Link of the title of the widget, '' for none
	 *
	 * @param	array{socid:int,farms:array<int,string>,portfolio:bool,nobusiness:bool,dashboard:bool}	$scope	Farms
	 * @return	string
	 */
	protected function boxLink($scope)
	{
		return '';
	}

	/**
	 * Load data into info_box_contents array to show array later
	 *
	 * @param	int		$max	Maximum number of records to load
	 * @return	void
	 */
	public function loadBox($max = 5)
	{
		global $langs;

		$langs->loadLangs(array('dolifarm@dolifarm', 'boxes'));
		dol_include_once('/dolifarm/lib/dolifarm_area.lib.php');
		dol_include_once('/dolifarm/lib/dolifarm_dashboard.lib.php');
		$this->max = $max;
		$scope = dolifarmDashBoxScope();
		$html = $this->boxHtml($scope, max(5, (int) $max));
		$title = $langs->trans($this->boxlabel);
		$rows = '';
		// Title and rows of the box: the head <tr class="liste_titre box_titre"> is the first row
		if ($html !== '' && preg_match('/<th[^>]*>(.*?)<\/th><\/tr>(.*)<\/table><\/div>\s*$/s', $html, $m)) {
			$title = trim(dol_string_nohtmltag(preg_replace('/<div class="floatright">.*$/s', '', $m[1])));
			$rows = $m[2];
		}
		$link = $this->boxLink($scope);
		$this->info_box_head = array('text' => $title, 'limit' => 0, 'graph' => 0);
		if ($link) {
			$this->info_box_head['sublink'] = $link;
			$this->info_box_head['subpicto'] = 'fa-external-link-alt';
			$this->info_box_head['subtext'] = $title;
		}
		$this->info_box_contents = array();
		if ($rows === '') {
			$this->info_box_contents[0][] = array('td' => 'class="opacitymedium"', 'text' => $langs->trans('NoRecordFound'));
			return;
		}
		$this->info_box_contents[0][] = array('td' => 'class="nopaddingleftimp nopaddingrightimp"', 'textnoformat' => '<table class="noborder centpercent dolifarm-dashbox">'.$rows.'</table>');
	}

	/**
	 * Method to show box
	 *
	 * @param	?array<array{text?:string,sublink?:string,subpicto:?string,nbcol?:int,limit?:int,subclass?:string,graph?:int,target?:string}>	$head		Array with properties of box title
	 * @param	?array<array<array{tr?:string,td?:string,target?:string,text?:string,text2?:string,textnoformat?:string,tooltip?:string,logo?:string,url?:string,maxlength?:int,asis?:int,asis2?:int}>>	$contents	Array with properties of box lines
	 * @param	int<0,1>	$nooutput	No print, only return string
	 * @return	string
	 */
	public function showBox($head = null, $contents = null, $nooutput = 0)
	{
		return parent::showBox($this->info_box_head, $this->info_box_contents, $nooutput);
	}
}
