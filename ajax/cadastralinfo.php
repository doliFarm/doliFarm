<?php
/* Copyright (C) 2026 Luigi Grillo - doliFarm.com	<info@dolifarm.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file       ajax/cadastralinfo.php
 * \ingroup    dolifarm
 * \brief      Return the cadastral parcel at a point, read from the public WMS of the Agenzia delle Entrate, and its polygon (WFS).
 *
 * Input:  lat, lon (WGS84 decimal degrees), geometry=1 for the polygon
 * Output: JSON {success, reference, comune_code, comune_name, province, section, sheet, parcel, geometry, error}
 * Input with action=locate: comune, sheet, socid, id. Output: JSON {success, lat, lon, zoom, source, comune, error}
 * The requests to the services are built here with fixed parameters: this is not an open proxy.
 */

if (!defined('NOTOKENRENEWAL')) {
	define('NOTOKENRENEWAL', 1);
}
if (!defined('NOREQUIREMENU')) {
	define('NOREQUIREMENU', '1');
}
if (!defined('NOREQUIREHTML')) {
	define('NOREQUIREHTML', '1');
}
if (!defined('NOREQUIREAJAX')) {
	define('NOREQUIREAJAX', '1');
}
if (!defined('NOREQUIRESOC')) {
	define('NOREQUIRESOC', '1');
}

// Load Dolibarr environment
$res = 0;
if (!$res && !empty($_SERVER["CONTEXT_DOCUMENT_ROOT"])) {
	$res = @include $_SERVER["CONTEXT_DOCUMENT_ROOT"]."/main.inc.php";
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

/**
 * Print the JSON answer and stop
 *
 * @param	array<string,mixed>	$data	Data to return
 * @return	void
 */
function dolifarm_cadastralinfo_answer($data)
{
	top_httphead('application/json');
	print json_encode($data);
	exit;
}

if (!isModEnabled('dolifarm') || !$user->hasRight('dolifarm', 'dolifarmplot', 'read')) {
	http_response_code(403);
	dolifarm_cadastralinfo_answer(array('success' => false, 'error' => 'NotEnoughPermissions'));
}
// Read only: release the session lock, so the requests of the same map run in parallel
session_write_close();

dol_include_once('/dolifarm/lib/dolifarm_cadastre.lib.php');

// Where to look for a parcel of the plot: a plot of the farm in the comune, else the comune (OpenStreetMap, once)
if (GETPOST('action', 'aZ09') == 'locate') {
	$langs->load('dolifarm@dolifarm');
	dolifarm_cadastralinfo_answer(dolifarmCadastreLocate($db, $user, GETPOST('comune', 'alphanohtml'), GETPOST('sheet', 'alphanohtml'), GETPOSTINT('socid'), GETPOSTINT('id')));
}

$lat = (float) price2num(GETPOST('lat', 'alpha'));
$lon = (float) price2num(GETPOST('lon', 'alpha'));

$wms = dolifarmCadastreWmsReference($lat, $lon);
if ($wms['error'] !== '') {
	dolifarm_cadastralinfo_answer(array('success' => false, 'error' => $wms['error']));
}
$reference = $wms['reference'];

// Polygon of the parcel, asked when the user fills the plot with it (WFS: slower than the WMS)
$geometry = null;
if (GETPOSTINT('geometry')) {
	$geometry = dolifarmCadastreParcelGeometry($lat, $lon, $reference);
}

$parts = dolifarmCadastreSplitReference($reference);
if ($parts === null) {
	dolifarm_cadastralinfo_answer(array('success' => true, 'reference' => $reference, 'comune_code' => '', 'comune_name' => '', 'province' => '', 'section' => '', 'sheet' => '', 'parcel' => '', 'geometry' => $geometry));
}

// Name of the comune from its cadastral code (dictionary loaded from the ISTAT list)
$row = dolifarmCadastreComune($db, $parts['comune_code']);

dolifarm_cadastralinfo_answer(array(
	'success' => true,
	'reference' => $reference,
	'comune_code' => $parts['comune_code'],
	'comune_name' => ($row ? $row->label : ''),
	'province' => ($row ? (string) $row->province : ''),
	'section' => $parts['section'],
	'sheet' => $parts['sheet'],
	'parcel' => $parts['parcel'],
	'geometry' => $geometry,
));
