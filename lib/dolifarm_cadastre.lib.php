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
 *  \file       lib/dolifarm_cadastre.lib.php
 *  \ingroup    dolifarm
 *  \brief      Italian cadastre (public INSPIRE services of the Agenzia delle Entrate): parcel at a point (WMS), polygon of the
 *              parcel (WFS), position of a comune (plots of the farm, then OpenStreetMap Nominatim)
 *
 *  The WFS answers only to small boxes (about 0.01 degrees for the parcels, 0.06 for the sheets) and to no attribute filter:
 *  the automatic search (class DoliFarmCadastreGeo) reads the sheets of a comune box by box, then the parcels of a sheet.
 */

require_once DOL_DOCUMENT_ROOT.'/core/lib/geturl.lib.php';

/**
 * Cadastral parcel at a point, with the WMS GetFeatureInfo
 *
 * @param	float	$lat	Latitude (ETRS89 / WGS84)
 * @param	float	$lon	Longitude
 * @return	array{error:string,reference:string}	Error: '' or a lang key (CadastralPointOutsideItaly, CadastralServiceUnavailable, CadastralParcelNotFound)
 */
function dolifarmCadastreWmsReference($lat, $lon)
{
	if ($lat < 35 || $lat > 48 || $lon < 6 || $lon > 19) {
		return array('error' => 'CadastralPointOutsideItaly', 'reference' => '');
	}
	// GetFeatureInfo on a tiny box centred on the point (EPSG:4258 = ETRS89, axis order lon,lat in WMS 1.1.1)
	$delta = 0.00001;
	$bbox = sprintf('%.6F,%.6F,%.6F,%.6F', $lon - $delta, $lat - $delta, $lon + $delta, $lat + $delta);
	$url = 'https://wms.cartografia.agenziaentrate.gov.it/inspire/wms/ows01.php?language=ita&SERVICE=WMS&VERSION=1.1.1&REQUEST=GetFeatureInfo'
		.'&LAYERS=CP.CadastralParcel&QUERY_LAYERS=CP.CadastralParcel&STYLES=&FORMAT=image/png&SRS=EPSG:4258'
		.'&BBOX='.$bbox.'&WIDTH=101&HEIGHT=101&X=50&Y=50&INFO_FORMAT=text/html&FEATURE_COUNT=1';
	$result = getURLContent($url, 'GET', '', 1, array(), array('https'), 0, -1, 10, 20);
	if (empty($result['http_code']) || $result['http_code'] != 200) {
		dol_syslog('dolifarmCadastreWmsReference: WMS error '.($result['curl_error_msg'] ?? ''), LOG_ERR);
		return array('error' => 'CadastralServiceUnavailable', 'reference' => '');
	}
	// Example: <th ...>NationalCadastralReference</th><td>F943_027100.47</td>
	$reg = array();
	if (!preg_match('/NationalCadastralReference\s*<\/th>\s*<td>\s*([^<\s]+)\s*<\/td>/i', (string) $result['content'], $reg)) {
		return array('error' => 'CadastralParcelNotFound', 'reference' => '');
	}
	return array('error' => '', 'reference' => $reg[1]);
}

/**
 * Parts of a national cadastral reference: comune code (4) + section (1, "_" when the comune has no sections) + sheet (4)
 * + annex (1) + development (1) + "." + parcel. Examples: F943_027100.47 (Noto), H501A096400.594 (Roma, section A)
 *
 * @param	string	$reference	National cadastral reference
 * @return	array{comune_code:string,section:string,sheet:string,parcel:string}|null	Null when the reference has another form
 */
function dolifarmCadastreSplitReference($reference)
{
	$parts = array();
	if (!preg_match('/^([A-Z]\d{3})([A-Z0-9_])([0-9A-Z]{4})([0-9A-Z])([0-9A-Z])\.(.+)$/', (string) $reference, $parts)) {
		return null;
	}
	return array('comune_code' => $parts[1], 'section' => ($parts[2] == '_' ? '' : $parts[2]), 'sheet' => ltrim($parts[3], '0'), 'parcel' => $parts[6]);
}

/**
 * Polygon of a parcel from the WFS: the parcels of a small box around a point inside it, the one with the reference
 *
 * @param	float	$lat		Latitude of a point of the parcel
 * @param	float	$lon		Longitude
 * @param	string	$reference	National cadastral reference of the parcel
 * @return	array<string,mixed>|null	GeoJSON geometry (Polygon or MultiPolygon, lon/lat), null if not found
 */
function dolifarmCadastreParcelGeometry($lat, $lon, $reference)
{
	// Boxes from small to larger: a large parcel may have its parts outside the smallest box, but its polygon is whole anyway
	foreach (array(0.0003, 0.0015) as $delta) {
		$result = dolifarmCadastreWfsGet('CP:CadastralParcel', $lat - $delta, $lon - $delta, $lat + $delta, $lon + $delta, 0);
		if ($result['error'] !== '') {
			return null;
		}
		$geometry = dolifarmCadastreParseGml($result['content'], $reference);
		if ($geometry !== null) {
			return $geometry;
		}
	}
	return null;
}

/**
 * GetFeature of the WFS on a box, asked again once when the service answers with an exception (it happens now and then)
 *
 * @param	string	$typename	CP:CadastralParcel or CP:CadastralZoning
 * @param	float	$latmin		South
 * @param	float	$lonmin		West
 * @param	float	$latmax		North
 * @param	float	$lonmax		East
 * @param	int		$retrypause	Seconds to wait before asking again, 0 = no second request
 * @return	array{error:string,content:string}	Error: '' or the lang key CadastralServiceUnavailable
 */
function dolifarmCadastreWfsGet($typename, $latmin, $lonmin, $latmax, $lonmax, $retrypause = 3)
{
	$message = '';
	$bbox = '';
	// The service refuses some boxes ("Richiesta non valida") because of the text of the coordinates: the same box a few
	// millionths of a degree larger passes. So the next attempts use slightly larger boxes, harmless for the result
	$enlarge = array(0, 0.000001, 0.000002, 0.000007);
	$tries = ($retrypause > 0 ? count($enlarge) : 2);
	$refused = false;
	for ($try = 0; $try < $tries; $try++) {
		if ($try > 0 && $retrypause > 0) {
			// Short pause after a refusal of the text, longer after an error of the service
			sleep($refused ? 1 : $retrypause);
		}
		// WFS 2.0 with the CRS of the service (EPSG:6706, RDN2008: axis order lat,lon)
		$e = $enlarge[$try];
		$bbox = sprintf('%.6F,%.6F,%.6F,%.6F', $latmin - $e, $lonmin - $e, $latmax + $e, $lonmax + $e).',urn:ogc:def:crs:EPSG::6706';
		$url = 'https://wfs.cartografia.agenziaentrate.gov.it/inspire/wfs/owfs01.php?SERVICE=WFS&VERSION=2.0.0&REQUEST=GetFeature'
			.'&TYPENAMES='.urlencode($typename).'&BBOX='.$bbox;	// Commas not encoded: the service refuses more boxes written with %2C
		$result = getURLContent($url, 'GET', '', 1, array(), array('https'), 0, -1, 10, 90);
		$content = (string) ($result['content'] ?? '');
		if (!empty($result['http_code']) && $result['http_code'] == 200 && $content !== '' && strpos(substr($content, 0, 500), 'ExceptionReport') === false) {
			return array('error' => '', 'content' => $content);
		}
		$refused = (!empty($result['http_code']) && $result['http_code'] == 200 && strpos($content, 'InvalidFormat') !== false);
		$message = ($result['curl_error_msg'] ?? '').' '.($result['http_code'] ?? '').' '.dol_trunc(strip_tags(substr($content, 0, 400)), 200);
	}
	dol_syslog('dolifarmCadastreWfsGet: WFS error '.$typename.' '.$bbox.' '.$message, LOG_ERR);
	return array('error' => 'CadastralServiceUnavailable', 'content' => '');
}

/**
 * DOM of an answer of the WFS
 *
 * @param	string	$gml	Answer of GetFeature
 * @return	DOMDocument|null	Null when it is not XML
 */
function dolifarmCadastreLoadGml($gml)
{
	if ($gml === '') {
		return null;
	}
	$dom = new DOMDocument();
	$previous = libxml_use_internal_errors(true);
	$loaded = $dom->loadXML($gml, LIBXML_NONET | LIBXML_PARSEHUGE);
	libxml_clear_errors();
	libxml_use_internal_errors($previous);
	return ($loaded ? $dom : null);
}

/**
 * Geometry of a parcel in the GML of the WFS (GML 3.2, positions lat lon)
 *
 * @param	string	$gml		Answer of GetFeature
 * @param	string	$reference	National cadastral reference wanted
 * @return	array<string,mixed>|null	GeoJSON geometry, null if the parcel is not in the answer
 */
function dolifarmCadastreParseGml($gml, $reference)
{
	$parcels = dolifarmCadastreParseParcels($gml, array($reference));
	return $parcels[$reference] ?? null;
}

/**
 * Parcels in the GML of the WFS
 *
 * @param	string			$gml		Answer of GetFeature
 * @param	string[]|null	$references	References wanted, null for all
 * @return	array<string,array<string,mixed>>	GeoJSON geometry (Polygon or MultiPolygon, lon/lat) by national reference
 */
function dolifarmCadastreParseParcels($gml, $references = null)
{
	$out = array();
	$dom = dolifarmCadastreLoadGml($gml);
	if ($dom === null) {
		return $out;
	}
	$wanted = ($references === null ? null : array_flip($references));
	foreach ($dom->getElementsByTagNameNS('*', 'CadastralParcel') as $feature) {
		$ref = '';
		foreach ($feature->getElementsByTagNameNS('*', 'NATIONALCADASTRALREFERENCE') as $node) {
			$ref = trim($node->textContent);
		}
		if ($ref === '' || ($wanted !== null && !isset($wanted[$ref]))) {
			continue;
		}
		$geometry = dolifarmCadastreFeatureGeometry($feature);
		if ($geometry !== null) {
			$out[$ref] = $geometry;
		}
	}
	return $out;
}

/**
 * GeoJSON geometry of a feature of the WFS
 *
 * @param	DOMElement	$feature	Feature
 * @return	array<string,mixed>|null	Polygon or MultiPolygon in lon/lat
 */
function dolifarmCadastreFeatureGeometry($feature)
{
	$gmlns = 'http://www.opengis.net/gml/3.2';
	$polygons = array();
	foreach ($feature->getElementsByTagNameNS($gmlns, 'Polygon') as $polygon) {
		$rings = array();
		foreach (array('exterior', 'interior') as $kind) {
			foreach ($polygon->getElementsByTagNameNS($gmlns, $kind) as $ringnode) {
				foreach ($ringnode->getElementsByTagNameNS($gmlns, 'posList') as $poslist) {
					$values = preg_split('/\s+/', trim($poslist->textContent));
					$ring = array();
					for ($i = 0; $i + 1 < count($values); $i += 2) {
						$ring[] = array(round((float) $values[$i + 1], 8), round((float) $values[$i], 8));
					}
					if (count($ring) >= 4) {
						$rings[] = $ring;
					}
				}
			}
		}
		if (count($rings)) {
			$polygons[] = $rings;
		}
	}
	if (count($polygons) == 1) {
		return array('type' => 'Polygon', 'coordinates' => $polygons[0]);
	}
	if (count($polygons) > 1) {
		return array('type' => 'MultiPolygon', 'coordinates' => $polygons);
	}
	return null;
}

/**
 * Sheets (CadastralZoning) in the GML of the WFS
 *
 * @param	string	$gml	Answer of GetFeature
 * @return	array<int,array{zoning_ref:string,comune_code:string,section:string,sheet:string,annex:string,label:string,lat_min:float,lon_min:float,lat_max:float,lon_max:float}>
 */
function dolifarmCadastreParseZoning($gml)
{
	$out = array();
	$dom = dolifarmCadastreLoadGml($gml);
	if ($dom === null) {
		return $out;
	}
	foreach ($dom->getElementsByTagNameNS('*', 'CadastralZoning') as $feature) {
		$values = array();
		foreach (array('NATIONALCADASTRALZONINGREFERENCE', 'LABEL') as $tag) {
			$values[$tag] = '';
			foreach ($feature->getElementsByTagNameNS('*', $tag) as $node) {
				$values[$tag] = trim($node->textContent);
			}
		}
		$parts = dolifarmCadastreSplitZoning($values['NATIONALCADASTRALZONINGREFERENCE']);
		if ($parts === null) {
			continue;
		}
		$corners = array();
		foreach (array('lowerCorner', 'upperCorner') as $tag) {
			foreach ($feature->getElementsByTagNameNS('http://www.opengis.net/gml/3.2', $tag) as $node) {
				$corners[$tag] = array_map('floatval', preg_split('/\s+/', trim($node->textContent)));
				break;
			}
		}
		if (count($corners) < 2 || count($corners['lowerCorner']) < 2 || count($corners['upperCorner']) < 2) {
			continue;
		}
		$out[] = array_merge($parts, array(
			'label' => $values['LABEL'],
			'lat_min' => $corners['lowerCorner'][0], 'lon_min' => $corners['lowerCorner'][1],
			'lat_max' => $corners['upperCorner'][0], 'lon_max' => $corners['upperCorner'][1],
		));
	}
	return $out;
}

/**
 * Parts of the reference of a sheet: comune code (4) + section (1, "_" when none) + sheet (4) + annex (1, "0" when none)
 * + development (1). Example: F943_0427C0 = Noto, sheet 427, annex C
 *
 * @param	string	$reference	National cadastral zoning reference
 * @return	array{zoning_ref:string,comune_code:string,section:string,sheet:string,annex:string}|null	Null for another form
 */
function dolifarmCadastreSplitZoning($reference)
{
	$parts = array();
	if (!preg_match('/^([A-Z]\d{3})([A-Z0-9_])([0-9A-Z]{4})([0-9A-Z])([0-9A-Z])$/', (string) $reference, $parts)) {
		return null;
	}
	return array(
		'zoning_ref' => $parts[0],
		'comune_code' => $parts[1],
		'section' => ($parts[2] == '_' ? '' : $parts[2]),
		'sheet' => (ltrim($parts[3], '0') === '' ? '0' : ltrim($parts[3], '0')),
		'annex' => ($parts[4] == '0' ? '' : $parts[4]),
	);
}

/**
 * Area of a GeoJSON polygon in hectares, with the same spherical formula of Leaflet (L.GeometryUtil.geodesicArea)
 *
 * @param	array<string,mixed>	$geometry	Polygon or MultiPolygon in lon/lat
 * @return	float	Hectares
 */
function dolifarmCadastreAreaHa($geometry)
{
	$ringarea = static function ($ring) {
		$area = 0.0;
		$n = count($ring);
		$d2r = M_PI / 180;
		for ($i = 0; $i < $n; $i++) {
			$p1 = $ring[$i];
			$p2 = $ring[($i + 1) % $n];
			$area += ($p2[0] - $p1[0]) * $d2r * (2 + sin($p1[1] * $d2r) + sin($p2[1] * $d2r));
		}
		return abs($area * 6378137.0 * 6378137.0 / 2.0);
	};
	$polygons = (($geometry['type'] ?? '') == 'Polygon' ? array($geometry['coordinates']) : (($geometry['type'] ?? '') == 'MultiPolygon' ? $geometry['coordinates'] : array()));
	$total = 0.0;
	foreach ($polygons as $rings) {
		foreach ($rings as $i => $ring) {
			$total += ($i == 0 ? 1 : -1) * $ringarea($ring);
		}
	}
	return $total / 10000;
}

/**
 * Comune of the dictionary from its cadastral code or its name (as in the AGEA dossier: capitals, maybe with the province)
 *
 * @param	DoliDB	$db		Database handler
 * @param	string	$text	Code (F943) or name (NOTO, Noto (SR))
 * @return	object|null		Row with rowid, code, label, province, geo_lat, geo_lon, sheets_date
 */
function dolifarmCadastreComune($db, $text)
{
	$text = trim((string) $text);
	if ($text === '') {
		return null;
	}
	// Homonymous comuni (Castro BG and LE): the province in brackets chooses, else the first one
	$province = '';
	$reg = array();
	if (preg_match('/\s*\(([A-Za-z]{2})\)\s*$/', $text, $reg)) {
		$province = strtoupper($reg[1]);
	}
	$name = trim(preg_replace('/\s*\([A-Za-z]{2}\)\s*$/', '', $text));
	$sql = "SELECT rowid, code, label, province, geo_lat, geo_lon, sheets_date FROM ".$db->prefix()."dolifarm_c_cadastral_comune WHERE active = 1 AND (";
	$sql .= (preg_match('/^[A-Za-z]\d{3}$/', $text) ? "code = '".$db->escape(strtoupper($text))."' OR " : "");
	$sql .= "UPPER(label) = '".$db->escape(dol_strtoupper($name))."')";
	$sql .= " ORDER BY ".($province !== '' ? "CASE WHEN province = '".$db->escape($province)."' THEN 0 ELSE 1 END, " : "")."rowid";
	$sql .= $db->plimit(1);
	$resql = $db->query($sql);
	return ($resql ? ($db->fetch_object($resql) ?: null) : null);
}

/**
 * Where to bring the map to look for a parcel: a drawn plot of the farm in the same comune (the same sheet first), else the
 * position of the comune (kept in the dictionary, found once with OpenStreetMap Nominatim)
 *
 * @param	DoliDB	$db		Database handler
 * @param	User	$user	User
 * @param	string	$comune	Comune as written in the plot (name or code)
 * @param	string	$sheet	Sheet, '' if not known
 * @param	int		$socid	Farm of the plot, 0 if not known
 * @param	int		$plotid	Plot being edited (left out), 0 for a new one
 * @return	array{success:bool,error:string,lat:float,lon:float,zoom:int,source:string,comune:string}
 */
function dolifarmCadastreLocate($db, $user, $comune, $sheet, $socid, $plotid)
{
	$out = array('success' => false, 'error' => '', 'lat' => 0.0, 'lon' => 0.0, 'zoom' => 0, 'source' => '', 'comune' => '');
	$row = dolifarmCadastreComune($db, $comune);
	if ($row === null) {
		$out['error'] = 'CadastralComuneUnknown';
		return $out;
	}
	$out['comune'] = $row->label.($row->province ? ' ('.$row->province.')' : '');

	// 1. A plot of the same farm in the comune, with its position
	dol_include_once('/dolifarm/lib/dolifarm_access.lib.php');
	if ($socid > 0 && dolifarmUserCanSeeSoc($user, $socid)) {
		$sql = "SELECT geo_lat, geo_lon, cadastral_sheet FROM ".$db->prefix()."dolifarm_plot";
		$sql .= " WHERE entity IN (".getEntity('dolifarmplot').") AND fk_soc = ".((int) $socid)." AND rowid <> ".((int) $plotid);
		$sql .= " AND geo_lat IS NOT NULL AND geo_lon IS NOT NULL AND geo_lat <> 0 AND geo_lon <> 0";
		$sql .= " AND (UPPER(cadastral_comune) = '".$db->escape(dol_strtoupper($row->label))."' OR UPPER(cadastral_comune) = '".$db->escape($row->code)."'";
		$sql .= " OR UPPER(cadastral_comune) LIKE '".$db->escape($db->escapeforlike(dol_strtoupper($row->label)))." (%')";
		$sql .= " ORDER BY CASE WHEN cadastral_sheet = '".$db->escape((string) $sheet)."' THEN 0 ELSE 1 END, rowid DESC";
		$sql .= $db->plimit(1);
		$resql = $db->query($sql);
		if ($resql && ($obj = $db->fetch_object($resql))) {
			$samesheet = ((string) $sheet !== '' && (string) $obj->cadastral_sheet === (string) $sheet);
			return array_merge($out, array('success' => true, 'lat' => (float) $obj->geo_lat, 'lon' => (float) $obj->geo_lon, 'zoom' => ($samesheet ? 17 : 15), 'source' => ($samesheet ? 'sheet' : 'plot')));
		}
	}

	// 2. The comune: position kept in the dictionary, else asked once to OpenStreetMap Nominatim (only the name of the comune is sent)
	if ((float) $row->geo_lat == 0 || (float) $row->geo_lon == 0) {
		$position = dolifarmCadastreNominatim($row);
		if ($position === null) {
			$out['error'] = 'CadastralComuneNotLocated';
			return $out;
		}
		$db->query("UPDATE ".$db->prefix()."dolifarm_c_cadastral_comune SET geo_lat = ".((float) $position[0]).", geo_lon = ".((float) $position[1])." WHERE rowid = ".((int) $row->rowid));
		$row->geo_lat = $position[0];
		$row->geo_lon = $position[1];
	}
	return array_merge($out, array('success' => true, 'lat' => (float) $row->geo_lat, 'lon' => (float) $row->geo_lon, 'zoom' => 15, 'source' => 'comune'));
}

/**
 * Position of a comune with OpenStreetMap Nominatim: among the first results, the one that the cadastre says is in the comune
 *
 * @param	object	$row	Comune of the dictionary (code, label, province)
 * @return	array{0:float,1:float}|null	Latitude and longitude, null if not found or the service does not answer
 */
function dolifarmCadastreNominatim($row)
{
	$url = 'https://nominatim.openstreetmap.org/search?format=jsonv2&limit=5&countrycodes=it&accept-language=it&city='.urlencode((string) $row->label);
	// Usage policy of Nominatim: an identifying user agent, at most one request per second (one per comune, then kept)
	$result = getURLContent($url, 'GET', '', 1, array('User-Agent: doliFarm (Dolibarr module, https://dolifarm.com)', 'Accept: application/json'), array('https'), 2, -1, 10, 20);
	$data = (empty($result['content']) ? null : json_decode((string) $result['content'], true));
	if (!is_array($data) || !count($data)) {
		dol_syslog('dolifarmCadastreNominatim: no position for '.$row->code.' ('.($result['http_code'] ?? '').' '.($result['curl_error_msg'] ?? '').')', LOG_WARNING);
		return null;
	}
	$first = null;
	foreach (array_slice($data, 0, 3) as $place) {
		$lat = (float) ($place['lat'] ?? 0);
		$lon = (float) ($place['lon'] ?? 0);
		if ($lat == 0 || $lon == 0) {
			continue;
		}
		if ($first === null) {
			$first = array($lat, $lon);
		}
		// Homonymous comuni: the cadastre at the point says which one it is
		$wms = dolifarmCadastreWmsReference($lat, $lon);
		$parts = ($wms['reference'] !== '' ? dolifarmCadastreSplitReference($wms['reference']) : null);
		if ($parts !== null && $parts['comune_code'] === $row->code) {
			return array($lat, $lon);
		}
	}
	return $first;
}
