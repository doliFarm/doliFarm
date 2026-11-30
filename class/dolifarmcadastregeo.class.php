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
 *  \file       class/dolifarmcadastregeo.class.php
 *  \ingroup    dolifarm
 *  \brief      Automatic search of the polygon of the plots in the Italian cadastre (public WFS of the Agenzia delle Entrate)
 *
 *  The WFS has no search by comune, sheet and parcel: only boxes. So:
 *  1. the sheets of a comune are read once, box by box (0.05 degrees) from the centre of the comune while the boxes around
 *     have sheets of the comune, and kept in llx_dolifarm_cadastral_sheet;
 *  2. the parcels of a sheet are read box by box (0.01 degrees) on the box of the sheet, until the wanted ones are found.
 *  The plots are put in a queue (cadastre_geo_status = 1) and the scheduled job works on them, with a pause between the
 *  requests, so that the public service is not loaded. The polygon is written only on the plots without a drawing.
 */

dol_include_once('/dolifarm/lib/dolifarm_cadastre.lib.php');

/**
 * Automatic search of the polygon of the plots in the cadastre
 */
class DoliFarmCadastreGeo
{
	const STATUS_NONE = 0;
	const STATUS_QUEUED = 1;
	const STATUS_FOUND = 2;
	const STATUS_NOTFOUND = 3;
	const STATUS_AMBIGUOUS = 4;
	const STATUS_ERROR = 5;

	/** Side of the boxes used to read the sheets (the WFS answers up to about 0.06 degrees) */
	const SHEET_TILE = 0.05;
	/** Side of the boxes used to read the parcels (the WFS answers up to about 0.01 degrees) */
	const PARCEL_TILE = 0.01;
	/** Most boxes read for the sheets of one comune */
	const MAX_SHEET_TILES = 400;
	/** Most boxes read for the parcels of one sheet */
	const MAX_PARCEL_TILES = 100;

	/** @var DoliDB */
	public $db;
	/** @var string */
	public $error = '';
	/** @var string[] */
	public $errors = array();
	/** @var string Output of the scheduled job */
	public $output = '';
	/** @var array<int,int> Plots done by final status */
	public $counts = array();
	/** @var int Requests sent to the WFS */
	public $nbrequests = 0;

	/** @var int Time after which no new sheet or comune is started */
	private $deadline = 0;
	/** @var int Pause between two requests, in milliseconds */
	private $pausems = 1000;

	/**
	 * Constructor
	 *
	 * @param	DoliDB	$db		Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * SQL condition of the plots that can be searched: no drawing, comune, sheet and parcel filled
	 *
	 * @param	string	$alias	Alias of the plot table, with the dot
	 * @return	string
	 */
	public static function sqlSearchable($alias = '')
	{
		return "(".$alias."shape_json IS NULL OR ".$alias."shape_json = '') AND ".$alias."cadastral_comune <> '' AND ".$alias."cadastral_sheet <> '' AND ".$alias."cadastral_parcel <> ''";
	}

	/**
	 * Put plots in the queue of the search
	 *
	 * @param	int[]	$plotids	Plots
	 * @return	int		Number of plots put in the queue, <0 if KO
	 */
	public function queuePlots(array $plotids)
	{
		$plotids = array_filter(array_map('intval', $plotids));
		if (!count($plotids)) {
			return 0;
		}
		$sql = "UPDATE ".$this->db->prefix()."dolifarm_plot SET cadastre_geo_status = ".self::STATUS_QUEUED.", cadastre_geo_note = NULL";
		$sql .= " WHERE rowid IN (".$this->db->sanitize(implode(',', $plotids)).") AND entity IN (".getEntity('dolifarmplot').")";
		$sql .= " AND ".self::sqlSearchable();
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		return (int) $this->db->affected_rows($resql);
	}

	/**
	 * Plots of a dossier that can be put in the queue (searchable and not already in the queue)
	 *
	 * @param	int		$dossierid	Dossier
	 * @return	int[]
	 */
	public function plotsToQueue($dossierid)
	{
		$ids = array();
		$sql = "SELECT rowid FROM ".$this->db->prefix()."dolifarm_plot WHERE fk_dossier = ".((int) $dossierid);
		$sql .= " AND entity IN (".getEntity('dolifarmplot').") AND status <> 9 AND ".self::sqlSearchable();
		$sql .= " AND (cadastre_geo_status IS NULL OR cadastre_geo_status <> ".self::STATUS_QUEUED.")";
		$resql = $this->db->query($sql);
		while ($resql && ($obj = $this->db->fetch_object($resql))) {
			$ids[] = (int) $obj->rowid;
		}
		return $ids;
	}

	/**
	 * Whether the scheduled job of the search is enabled
	 *
	 * @return	bool
	 */
	public function isJobEnabled()
	{
		global $conf;

		$sql = "SELECT status FROM ".$this->db->prefix()."cronjob WHERE classesname = '/dolifarm/class/dolifarmcadastregeo.class.php' AND methodename = 'cronRun'";
		$sql .= " AND entity IN (0, ".((int) $conf->entity).")";
		$resql = $this->db->query($sql);
		$obj = ($resql ? $this->db->fetch_object($resql) : null);
		return ($obj && (int) $obj->status == 1);
	}

	/**
	 * Scheduled job: works on the plots in the queue for some minutes at most
	 *
	 * @return	int		0 if OK, 1 if KO (as wanted by the scheduled jobs)
	 */
	public function cronRun()
	{
		global $langs;

		$langs->load('dolifarm@dolifarm');
		$result = $this->run(getDolGlobalInt('DOLIFARM_CADASTRE_GEO_TIMELIMIT', 600));
		$this->output = $this->getSummary();
		if ($result < 0) {
			$this->output .= ($this->output ? "\n" : '').$this->error;
			return 1;
		}
		return 0;
	}

	/**
	 * Summary of the last run
	 *
	 * @return	string
	 */
	public function getSummary()
	{
		global $langs;

		return $langs->transnoentitiesnoconv('CadastreGeoSummary', $this->counts[self::STATUS_FOUND] ?? 0, $this->counts[self::STATUS_NOTFOUND] ?? 0, $this->counts[self::STATUS_AMBIGUOUS] ?? 0, $this->counts[self::STATUS_ERROR] ?? 0, $this->nbrequests);
	}

	/**
	 * Work on the plots in the queue, comune by comune and sheet by sheet; what is not finished in time stays in the queue
	 *
	 * @param	int			$timelimit	Seconds after which no new comune or sheet is started
	 * @param	int[]|null	$plotids	Only these plots (in the queue), null for all
	 * @return	int			Number of plots done, <0 if the service did not answer
	 */
	public function run($timelimit, $plotids = null)
	{
		global $langs;

		$langs->load('dolifarm@dolifarm');
		$this->deadline = time() + max(30, (int) $timelimit);
		$this->pausems = max(0, getDolGlobalInt('DOLIFARM_CADASTRE_GEO_PAUSE_MS', 1000));
		$this->counts = array();

		$sql = "SELECT rowid, fk_soc, cadastral_comune, cadastral_section, cadastral_sheet, cadastral_parcel FROM ".$this->db->prefix()."dolifarm_plot";
		$sql .= " WHERE cadastre_geo_status = ".self::STATUS_QUEUED." AND entity IN (".getEntity('dolifarmplot').")";
		if ($plotids !== null) {
			$sql .= " AND rowid IN (".$this->db->sanitize(implode(',', array_map('intval', $plotids) ?: array(0))).")";
		}
		$sql .= " ORDER BY rowid";
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		// Plots grouped by comune
		$groups = array();
		while ($obj = $this->db->fetch_object($resql)) {
			$row = dolifarmCadastreComune($this->db, (string) $obj->cadastral_comune);
			if ($row === null) {
				$this->finishPlot((int) $obj->rowid, self::STATUS_NOTFOUND, $langs->transnoentitiesnoconv('CadastreGeoComuneUnknown', $obj->cadastral_comune));
				continue;
			}
			if (!isset($groups[$row->code])) {
				$groups[$row->code] = array('comune' => $row, 'plots' => array());
			}
			$groups[$row->code]['plots'][] = $obj;
		}

		$done = array_sum($this->counts);
		foreach ($groups as $group) {
			if (time() >= $this->deadline) {
				break;
			}
			$result = $this->runComune($group['comune'], $group['plots']);
			$done = array_sum($this->counts);
			if ($result < 0) {
				return -1;
			}
		}
		return $done;
	}

	/**
	 * Plots of one comune
	 *
	 * @param	object		$comune		Comune of the dictionary
	 * @param	object[]	$plots		Plots in the queue
	 * @return	int			0 if OK, <0 if the service did not answer (the plots are marked with the error)
	 */
	private function runComune($comune, array $plots)
	{
		global $langs;

		$comunename = $comune->label.($comune->province ? ' ('.$comune->province.')' : '');
		if (empty($comune->sheets_date)) {
			$result = $this->scanComune($comune, (int) $plots[0]->fk_soc);
			if ($result < 0) {
				$note = ($this->error === 'CadastralServiceUnavailable' ? $langs->transnoentitiesnoconv('CadastralServiceUnavailable') : $langs->transnoentitiesnoconv('CadastreGeoComuneNotScanned', $comunename).($this->error ? ' ('.$langs->transnoentitiesnoconv($this->error).')' : ''));
				foreach ($plots as $plot) {
					$this->finishPlot((int) $plot->rowid, ($this->error === 'CadastralServiceUnavailable' ? self::STATUS_ERROR : self::STATUS_NOTFOUND), $note);
				}
				return ($this->error === 'CadastralServiceUnavailable' ? -1 : 0);
			}
		}

		// Sheets where each plot may be: the same number, and the annex and the section when the plot has them
		$sheets = array();
		$wanted = array();
		$candidates = array();
		foreach ($plots as $plot) {
			$sheet = self::normalizeSheet((string) $plot->cadastral_sheet);
			$parcel = strtoupper(ltrim(trim((string) $plot->cadastral_parcel), '0'));
			$section = strtoupper(trim((string) $plot->cadastral_section));
			if ($sheet === null || !preg_match('/^[0-9A-Z]+$/', $parcel)) {
				$this->finishPlot((int) $plot->rowid, self::STATUS_NOTFOUND, $langs->transnoentitiesnoconv('CadastreGeoBadReference', $plot->cadastral_sheet, $plot->cadastral_parcel));
				continue;
			}
			$sql = "SELECT zoning_ref, section, sheet, annex, label, lat_min, lon_min, lat_max, lon_max FROM ".$this->db->prefix()."dolifarm_cadastral_sheet";
			$sql .= " WHERE comune_code = '".$this->db->escape($comune->code)."' AND sheet = '".$this->db->escape($sheet['sheet'])."'";
			if ($sheet['annex'] !== '') {
				$sql .= " AND annex = '".$this->db->escape($sheet['annex'])."'";
			}
			if ($section !== '') {
				$sql .= " AND section = '".$this->db->escape($section)."'";
			}
			$sql .= " ORDER BY annex, zoning_ref";
			$resql = $this->db->query($sql);
			$candidates[$plot->rowid] = array();
			while ($resql && ($obj = $this->db->fetch_object($resql))) {
				$sheets[$obj->zoning_ref] = $obj;
				$ref = $obj->zoning_ref.'.'.$parcel;
				$wanted[$obj->zoning_ref][$ref] = $ref;
				$candidates[$plot->rowid][] = $ref;
			}
			if (!count($candidates[$plot->rowid])) {
				unset($candidates[$plot->rowid]);
				$this->finishPlot((int) $plot->rowid, self::STATUS_NOTFOUND, $langs->transnoentitiesnoconv('CadastreGeoSheetNotFound', $plot->cadastral_sheet, $comunename));
			}
		}

		// Parcels, sheet by sheet
		$found = array();
		$read = array();
		$plotsbyid = array();
		foreach ($plots as $plot) {
			$plotsbyid[$plot->rowid] = $plot;
		}
		foreach ($wanted as $zoningref => $refs) {
			if (time() >= $this->deadline) {
				return 0;	// The plots not decided stay in the queue
			}
			$result = $this->fetchParcels($sheets[$zoningref], array_values($refs));
			if (!is_array($result)) {
				foreach ($candidates as $plotid => $plotrefs) {
					if (count(array_intersect($plotrefs, $refs))) {
						$this->finishPlot((int) $plotid, self::STATUS_ERROR, $langs->transnoentitiesnoconv($this->error, $sheets[$zoningref]->label));
						unset($candidates[$plotid]);
					}
				}
				if ($this->error === 'CadastralServiceUnavailable') {
					return -1;
				}
				continue;
			}
			$found += $result;
			$read[$zoningref] = true;
			// Plots whose sheets have all been read
			foreach ($candidates as $plotid => $plotrefs) {
				$pending = false;
				foreach ($plotrefs as $ref) {
					$pending = $pending || !isset($read[substr($ref, 0, (int) strpos($ref, '.'))]);
				}
				if (!$pending) {
					$this->decidePlot($plotsbyid[$plotid], $plotrefs, $found, $comunename);
					unset($candidates[$plotid]);
				}
			}
		}
		return 0;
	}

	/**
	 * Result for a plot when all its sheets have been read
	 *
	 * @param	object								$plot		Plot
	 * @param	string[]							$refs		References where the parcel may be
	 * @param	array<string,array<string,mixed>>	$found		Polygons found by reference
	 * @param	string								$comunename	Name of the comune
	 * @return	void
	 */
	private function decidePlot($plot, array $refs, array $found, $comunename)
	{
		global $langs;

		$matches = array_values(array_intersect($refs, array_keys($found)));
		if (count($matches) == 1) {
			$this->finishPlot((int) $plot->rowid, self::STATUS_FOUND, '', $found[$matches[0]], $matches[0]);
		} elseif (count($matches) > 1) {
			$this->finishPlot((int) $plot->rowid, self::STATUS_AMBIGUOUS, $langs->transnoentitiesnoconv('CadastreGeoAmbiguousNote', implode(', ', $matches)));
		} else {
			$this->finishPlot((int) $plot->rowid, self::STATUS_NOTFOUND, $langs->transnoentitiesnoconv('CadastreGeoParcelNotFound', $plot->cadastral_parcel, $plot->cadastral_sheet, $comunename));
		}
	}

	/**
	 * Sheet number and annex as written in a plot: 427, 0427, 427C, 427/C, 427 C
	 *
	 * @param	string	$text	Sheet of the plot
	 * @return	array{sheet:string,annex:string}|null	Null when it is not a sheet
	 */
	public static function normalizeSheet($text)
	{
		$reg = array();
		if (!preg_match('/^0*(\d{1,4})\s*[\/\-]?\s*([A-Z]?)$/', strtoupper(trim($text)), $reg)) {
			return null;
		}
		return array('sheet' => ($reg[1] === '' ? '0' : $reg[1]), 'annex' => $reg[2]);
	}

	/**
	 * Read the sheets of a comune: boxes from the centre of the comune, then the boxes around the ones with sheets of the comune
	 *
	 * @param	object	$comune		Comune of the dictionary
	 * @param	int		$socid		Farm of the plots (its drawn plots in the comune give the centre)
	 * @return	int		Number of boxes read, <0 if KO ($this->error = lang key)
	 */
	private function scanComune($comune, $socid)
	{
		global $user;

		$centre = dolifarmCadastreLocate($this->db, $user, $comune->code, '', $socid, 0);
		if (!$centre['success']) {
			$this->error = $centre['error'];
			return -1;
		}
		$tile = self::SHEET_TILE;
		$start = array((int) floor($centre['lat'] / $tile), (int) floor($centre['lon'] / $tile));
		$queue = array($start);
		$seen = array($start[0].'_'.$start[1] => true);
		$read = 0;
		$withcomune = 0;
		while (count($queue)) {
			if ($read >= self::MAX_SHEET_TILES) {
				$this->error = 'CadastreGeoComuneTooLarge';
				return -1;
			}
			list($i, $j) = array_shift($queue);
			$result = $this->wfs('CP:CadastralZoning', $i * $tile, $j * $tile, ($i + 1) * $tile, ($j + 1) * $tile);
			if ($result['error'] !== '') {
				$this->error = $result['error'];
				return -1;
			}
			$read++;
			$ofcomune = 0;
			foreach (dolifarmCadastreParseZoning($result['content']) as $sheet) {
				$this->saveSheet($sheet);
				$ofcomune += ($sheet['comune_code'] === $comune->code ? 1 : 0);
			}
			if ($ofcomune) {
				$withcomune++;
				for ($di = -1; $di <= 1; $di++) {
					for ($dj = -1; $dj <= 1; $dj++) {
						$key = ($i + $di).'_'.($j + $dj);
						if (!isset($seen[$key])) {
							$seen[$key] = true;
							$queue[] = array($i + $di, $j + $dj);
						}
					}
				}
			}
		}
		if (!$withcomune) {
			// The centre is not in the comune (homonymous place found by OpenStreetMap?)
			$this->error = 'CadastreGeoComuneNotAround';
			return -1;
		}
		$this->db->query("UPDATE ".$this->db->prefix()."dolifarm_c_cadastral_comune SET sheets_date = '".$this->db->idate(dol_now())."' WHERE rowid = ".((int) $comune->rowid));
		$comune->sheets_date = dol_now();
		dol_syslog(__METHOD__.' comune '.$comune->code.': '.$read.' boxes read', LOG_DEBUG);
		return $read;
	}

	/**
	 * Keep a sheet read from the WFS
	 *
	 * @param	array<string,mixed>	$sheet	Sheet (dolifarmCadastreParseZoning)
	 * @return	void
	 */
	private function saveSheet(array $sheet)
	{
		$table = $this->db->prefix()."dolifarm_cadastral_sheet";
		$values = array(
			'comune_code' => "'".$this->db->escape($sheet['comune_code'])."'",
			'section' => "'".$this->db->escape($sheet['section'])."'",
			'sheet' => "'".$this->db->escape($sheet['sheet'])."'",
			'annex' => "'".$this->db->escape($sheet['annex'])."'",
			'label' => "'".$this->db->escape(dol_trunc($sheet['label'], 16, 'right', 'UTF-8', 1))."'",
			'lat_min' => (float) $sheet['lat_min'],
			'lon_min' => (float) $sheet['lon_min'],
			'lat_max' => (float) $sheet['lat_max'],
			'lon_max' => (float) $sheet['lon_max'],
			'date_scan' => "'".$this->db->idate(dol_now())."'",
		);
		$resql = $this->db->query("SELECT rowid FROM ".$table." WHERE zoning_ref = '".$this->db->escape($sheet['zoning_ref'])."'");
		$obj = ($resql ? $this->db->fetch_object($resql) : null);
		if ($obj) {
			$set = array();
			foreach ($values as $field => $value) {
				$set[] = $field.' = '.$value;
			}
			$this->db->query("UPDATE ".$table." SET ".implode(', ', $set)." WHERE rowid = ".((int) $obj->rowid));
		} else {
			$values = array('zoning_ref' => "'".$this->db->escape($sheet['zoning_ref'])."'") + $values;
			$this->db->query("INSERT INTO ".$table." (".implode(', ', array_keys($values)).") VALUES (".implode(', ', $values).")");
		}
	}

	/**
	 * Parcels of a sheet: boxes on the box of the sheet, until all the wanted ones are found
	 *
	 * @param	object		$sheet		Sheet (row of llx_dolifarm_cadastral_sheet)
	 * @param	string[]	$refs		References wanted
	 * @return	array<string,array<string,mixed>>|int	Polygons found by reference, <0 if KO ($this->error = lang key)
	 */
	private function fetchParcels($sheet, array $refs)
	{
		$latmin = (float) $sheet->lat_min;
		$lonmin = (float) $sheet->lon_min;
		$nlat = max(1, (int) ceil(((float) $sheet->lat_max - $latmin) / self::PARCEL_TILE));
		$nlon = max(1, (int) ceil(((float) $sheet->lon_max - $lonmin) / self::PARCEL_TILE));
		if ($nlat * $nlon > self::MAX_PARCEL_TILES) {
			$this->error = 'CadastreGeoSheetTooLarge';
			return -1;
		}
		$steplat = ((float) $sheet->lat_max - $latmin) / $nlat;
		$steplon = ((float) $sheet->lon_max - $lonmin) / $nlon;
		$found = array();
		for ($i = 0; $i < $nlat; $i++) {
			for ($j = 0; $j < $nlon; $j++) {
				$result = $this->wfs('CP:CadastralParcel', $latmin + $i * $steplat, $lonmin + $j * $steplon, $latmin + ($i + 1) * $steplat, $lonmin + ($j + 1) * $steplon);
				if ($result['error'] !== '') {
					$this->error = $result['error'];
					return -1;
				}
				$found += dolifarmCadastreParseParcels($result['content'], $refs);
				if (count($found) == count($refs)) {
					return $found;
				}
			}
		}
		return $found;
	}

	/**
	 * Request to the WFS, after the pause from the previous one
	 *
	 * @param	string	$typename	Feature type
	 * @param	float	$latmin		South
	 * @param	float	$lonmin		West
	 * @param	float	$latmax		North
	 * @param	float	$lonmax		East
	 * @return	array{error:string,content:string}
	 */
	private function wfs($typename, $latmin, $lonmin, $latmax, $lonmax)
	{
		if ($this->nbrequests > 0 && $this->pausems > 0) {
			usleep($this->pausems * 1000);
		}
		$this->nbrequests++;
		return dolifarmCadastreWfsGet($typename, $latmin, $lonmin, $latmax, $lonmax);
	}

	/**
	 * Write the result on a plot. The polygon is written only when the plot still has no drawing, with an UPDATE of its own
	 * columns (drawing, position, reference, result): it is not a change of the data of the farm, so no check or trigger of the
	 * plot is run. The area of the dossier is kept; the area of the polygon is used only when the plot has none.
	 *
	 * @param	int							$plotid		Plot
	 * @param	int							$status		STATUS_*
	 * @param	string						$note		Result for the user
	 * @param	array<string,mixed>|null	$geometry	Polygon found
	 * @param	string						$reference	National reference of the parcel found
	 * @return	void
	 */
	private function finishPlot($plotid, $status, $note, $geometry = null, $reference = '')
	{
		global $langs;

		$table = $this->db->prefix().'dolifarm_plot';
		$set = array();
		if ($geometry !== null) {
			$resql = $this->db->query("SELECT shape_json, cadastral_reference, size_total, size_cadastral, size_conducted FROM ".$table." WHERE rowid = ".((int) $plotid));
			$plot = ($resql ? $this->db->fetch_object($resql) : null);
			if (!$plot || !empty($plot->shape_json)) {
				// Deleted or drawn by hand in the meantime: nothing to write
				$status = self::STATUS_NONE;
				$note = '';
			} else {
				$area = dolifarmCadastreAreaHa($geometry);
				$bounds = self::bounds($geometry);
				$set[] = "shape_json = '".$this->db->escape((string) json_encode(array('type' => 'Feature', 'properties' => array(), 'geometry' => $geometry)))."'";
				$set[] = "geo_lat = ".round(($bounds[0] + $bounds[2]) / 2, 6);
				$set[] = "geo_lon = ".round(($bounds[1] + $bounds[3]) / 2, 6);
				if (empty($plot->cadastral_reference)) {
					$set[] = "cadastral_reference = '".$this->db->escape($reference)."'";
				}
				if (empty((float) $plot->size_total)) {
					$set[] = "size_total = ".round($area, 4);
				}
				$note = $langs->transnoentitiesnoconv('CadastreGeoFoundNote', $reference, price(round($area, 4), 0, $langs, 0, -1, 4));
				if ((float) $plot->size_cadastral > 0 && abs($area - (float) $plot->size_cadastral) > 0.2 * (float) $plot->size_cadastral) {
					// Another parcel with the same number (sheet or annex written in another way?)
					$note .= ' '.$langs->transnoentitiesnoconv('CadastreGeoAreaMismatch', price(round((float) $plot->size_cadastral, 4), 0, $langs, 0, -1, 4));
				} elseif ((float) $plot->size_conducted > 0 && (float) $plot->size_conducted < $area * 0.9) {
					// The whole parcel: the plot may be only a part of it
					$note .= ' '.$langs->transnoentitiesnoconv('CadastreGeoPartial', price(round((float) $plot->size_conducted, 4), 0, $langs, 0, -1, 4));
				}
			}
		}
		$set[] = "cadastre_geo_status = ".((int) $status);
		$set[] = "cadastre_geo_note = ".($note === '' ? "NULL" : "'".$this->db->escape(dol_trunc($note, 255, 'right', 'UTF-8', 1))."'");
		$set[] = "cadastre_geo_date = '".$this->db->idate(dol_now())."'";
		if (!$this->db->query("UPDATE ".$table." SET ".implode(', ', $set)." WHERE rowid = ".((int) $plotid))) {
			dol_syslog(__METHOD__.' plot '.$plotid.': '.$this->db->lasterror(), LOG_ERR);
			$status = self::STATUS_ERROR;
		}
		$this->counts[$status] = ($this->counts[$status] ?? 0) + 1;
	}

	/**
	 * Type of badge for a status
	 *
	 * @param	int		$status		STATUS_*
	 * @return	string	Badge type of dolGetBadge()
	 */
	public static function badgeType($status)
	{
		return match ((int) $status) {
			self::STATUS_QUEUED => 'status1',
			self::STATUS_FOUND => 'status4',
			self::STATUS_AMBIGUOUS => 'status1',
			self::STATUS_NOTFOUND, self::STATUS_ERROR => 'status8',
			default => 'status0',
		};
	}

	/**
	 * Box of a GeoJSON polygon
	 *
	 * @param	array<string,mixed>	$geometry	Polygon or MultiPolygon
	 * @return	array{0:float,1:float,2:float,3:float}	South, west, north, east
	 */
	public static function bounds($geometry)
	{
		$box = array(90.0, 180.0, -90.0, -180.0);
		$polygons = ($geometry['type'] == 'Polygon' ? array($geometry['coordinates']) : $geometry['coordinates']);
		foreach ($polygons as $rings) {
			foreach ($rings[0] as $point) {
				$box = array(min($box[0], $point[1]), min($box[1], $point[0]), max($box[2], $point[1]), max($box[3], $point[0]));
			}
		}
		return $box;
	}
}
