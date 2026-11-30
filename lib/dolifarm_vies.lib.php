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
 *  \file       lib/dolifarm_vies.lib.php
 *  \ingroup    dolifarm
 *  \brief      Card of a third party: data from the EU VAT number (VIES), PEC and SDI recipient code (Italian e-invoicing)
 */

/**
 * Member states of the VIES service (Greece is EL, Northern Ireland XI)
 */
const DOLIFARM_VIES_STATES = array('AT', 'BE', 'BG', 'CY', 'CZ', 'DE', 'DK', 'EE', 'EL', 'ES', 'FI', 'FR', 'HR', 'HU', 'IE', 'IT', 'LT', 'LU', 'LV', 'MT', 'NL', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK', 'XI');

/**
 * Name and address of a company from its VAT number, with the VIES REST service of the European Commission
 *
 * @param	DoliDB		$db			Database handler
 * @param	string		$vat		VAT number, with or without the code of the country (IT01234567890 or 01234567890)
 * @param	int			$countryid	Country chosen in the card, used when the number has no country code
 * @param	Translate	$langs		Languages
 * @return	array{ok:bool,valid:bool,message:string,name:string,address:string,zip:string,town:string,state_id:int,raw_address:string}
 */
function dolifarmViesLookup($db, $vat, $countryid, $langs)
{
	$out = array('ok' => false, 'valid' => false, 'message' => '', 'name' => '', 'address' => '', 'zip' => '', 'town' => '', 'state_id' => 0, 'raw_address' => '');

	$vat = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $vat));
	$cc = '';
	if (preg_match('/^([A-Z]{2})([0-9A-Z]+)$/', $vat, $reg) && in_array(($reg[1] == 'GR' ? 'EL' : $reg[1]), DOLIFARM_VIES_STATES)) {
		$cc = ($reg[1] == 'GR' ? 'EL' : $reg[1]);
		$number = $reg[2];
	} else {
		$number = $vat;
		if ($countryid > 0) {
			$resql = $db->query("SELECT code FROM ".$db->prefix()."c_country WHERE rowid = ".((int) $countryid));
			$obj = ($resql ? $db->fetch_object($resql) : null);
			$cc = ($obj ? ((string) $obj->code == 'GR' ? 'EL' : (string) $obj->code) : '');
		}
	}
	if ($number === '' || !in_array($cc, DOLIFARM_VIES_STATES)) {
		$out['message'] = $langs->transnoentities('DolifarmViesNoEuVat');
		return $out;
	}

	$url = 'https://ec.europa.eu/taxation_customs/vies/rest-api/ms/'.$cc.'/vat/'.urlencode($number);
	$response = getURLContent($url, 'GET', '', 1, array('Accept: application/json'), array('https'), 2, -1, 10, 20);
	$data = (empty($response['content']) ? null : json_decode((string) $response['content'], true));
	if (!is_array($data) || !isset($data['isValid'])) {
		dol_syslog('dolifarmViesLookup: no answer from VIES for '.$cc.' ('.($response['http_code'] ?? '').' '.($response['curl_error_msg'] ?? '').')', LOG_WARNING);
		$out['message'] = $langs->transnoentities('DolifarmViesUnavailable');
		return $out;
	}
	$out['ok'] = true;
	if (empty($data['isValid'])) {
		// INVALID: number not active; MS_UNAVAILABLE, TIMEOUT...: the service of the member state does not answer
		$code = (string) ($data['userError'] ?? '');
		$out['message'] = ($code === '' || $code === 'INVALID') ? $langs->transnoentities('DolifarmViesInvalid', $cc.$number) : $langs->transnoentities('DolifarmViesUnavailable').' ('.$code.')';
		$out['ok'] = ($code === '' || $code === 'INVALID');
		return $out;
	}
	$out['valid'] = true;
	$name = trim((string) ($data['name'] ?? ''));
	$address = trim((string) ($data['address'] ?? ''));
	$out['name'] = ($name === '---' ? '' : $name);
	$out['raw_address'] = ($address === '---' ? '' : $address);
	if ($out['raw_address'] !== '') {
		$parts = dolifarmViesParseAddress($out['raw_address']);
		$out['address'] = $parts['address'];
		$out['zip'] = $parts['zip'];
		$out['town'] = $parts['town'];
		if ($parts['state'] !== '') {
			$out['state_id'] = dolifarmViesStateId($db, $cc, $parts['state']);
		}
	}
	$out['message'] = ($out['name'] === '' && $out['raw_address'] === '') ? $langs->transnoentities('DolifarmViesValidNoData') : $langs->transnoentities('DolifarmViesFound');
	return $out;
}

/**
 * Address of VIES split in street, zip, town and province: the last line is "ZIP TOWN [PROVINCE]" (Italy: "20123 MILANO MI")
 *
 * @param	string	$address	Address as given by VIES, lines separated by new lines
 * @return	array{address:string,zip:string,town:string,state:string}
 */
function dolifarmViesParseAddress($address)
{
	$lines = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string) $address)), 'strlen'));
	$out = array('address' => implode("\n", $lines), 'zip' => '', 'town' => '', 'state' => '');
	if (count($lines) < 2) {
		return $out;
	}
	$last = $lines[count($lines) - 1];
	if (preg_match('/^([0-9]{4,5}|[A-Z]{1,2}-?[0-9]{3,5})\s+(.+?)(?:\s+([A-Z]{2}))?$/u', $last, $reg)) {
		$out['zip'] = $reg[1];
		$out['town'] = trim($reg[2]);
		$out['state'] = (isset($reg[3]) ? $reg[3] : '');
		array_pop($lines);
		$out['address'] = implode("\n", $lines);
	}
	return $out;
}

/**
 * Province (state) of the country from its code (Italy: "MI")
 *
 * @param	DoliDB	$db		Database handler
 * @param	string	$cc		VIES code of the country
 * @param	string	$code	Code of the province
 * @return	int				Id of the state, 0 if not found
 */
function dolifarmViesStateId($db, $cc, $code)
{
	$sql = "SELECT d.rowid FROM ".$db->prefix()."c_departements as d";
	$sql .= " INNER JOIN ".$db->prefix()."c_regions as r ON r.code_region = d.fk_region";
	$sql .= " INNER JOIN ".$db->prefix()."c_country as c ON c.rowid = r.fk_pays";
	$sql .= " WHERE c.code = '".$db->escape($cc == 'EL' ? 'GR' : $cc)."' AND d.code_departement = '".$db->escape($code)."' AND d.active = 1";
	$resql = $db->query($sql);
	$obj = ($resql ? $db->fetch_object($resql) : null);
	return ($obj ? (int) $obj->rowid : 0);
}

/**
 * Button "Fill from VAT number" next to the VAT number in the card of a third party: the empty fields get the data of VIES
 *
 * @return	string	Script
 */
function dolifarmViesFormScript()
{
	global $langs;

	$langs->load('dolifarm@dolifarm');
	$url = dol_buildpath('/dolifarm/ajax/vies.php', 1);
	$label = $langs->trans('DolifarmViesFill');
	$help = $langs->trans('DolifarmViesFillHelp');
	$wait = $langs->trans('DolifarmViesWait');
	$filled = $langs->trans('DolifarmViesFilled');

	return '<script>
jQuery(function() {
	var vat = jQuery("#intra_vat");
	if (!vat.length || jQuery("#dolifarm-vies").length) { return; }
	var btn = jQuery('.json_encode('<a href="#" id="dolifarm-vies" class="paddingleft" title="'.dol_escape_htmltag($help).'"><span class="fa fa-magic paddingright"></span>'.dol_escape_htmltag($label).'</a><div id="dolifarm-vies-msg" class="small"></div>').');
	vat.parent().append(btn);
	jQuery("#dolifarm-vies").on("click", function(e) {
		e.preventDefault();
		var msg = jQuery("#dolifarm-vies-msg");
		msg.removeClass("error ok").text('.json_encode($wait).');
		jQuery.getJSON('.json_encode($url).', { vat: vat.val(), country_id: jQuery("#selectcountry_id").val() || "" }).done(function(r) {
			if (!r.valid) { msg.addClass("error").text(r.message); return; }
			var set = [];
			var fill = function(sel, val, label) {
				var el = jQuery(sel);
				if (!el.length || !val || String(el.val() || "").trim() !== "") { return; }
				el.val(val).trigger("change"); set.push(label);
			};
			fill("#name", r.name, '.json_encode($langs->trans('ThirdPartyName')).');
			fill("#address", r.address, '.json_encode($langs->trans('Address')).');
			fill("#zipcode", r.zip, '.json_encode($langs->trans('Zip')).');
			fill("#town", r.town, '.json_encode($langs->trans('Town')).');
			if (r.state_id > 0 && !(parseInt(jQuery("#state_id").val(), 10) > 0)) { jQuery("#state_id").val(String(r.state_id)).trigger("change"); set.push('.json_encode($langs->trans('State')).'); }
			var text = r.message + (r.name ? ": " + r.name : "") + (r.raw_address ? " - " + r.raw_address.replace(/\s*\n\s*/g, ", ").replace(/,\s*$/, "") : "");
			msg.addClass("ok").text(text + ". " + (set.length ? '.json_encode($filled).' + " " + set.join(", ") : '.json_encode($langs->trans('DolifarmViesNothingFilled')).'));
		}).fail(function() { msg.addClass("error").text('.json_encode($langs->trans('DolifarmViesUnavailable')).'); });
	});
});
</script>';
}

/**
 * SDI recipient code of the Italian e-invoicing: 7 characters (6 for the public administration), letters and digits
 *
 * @param	string	$code	Code as written
 * @return	string			Code in capitals without spaces
 */
function dolifarmSdiNormalize($code)
{
	return strtoupper(preg_replace('/\s+/', '', (string) $code));
}

/**
 * Check of the SDI recipient code and of the PEC address of a third party before saving
 *
 * @param	CommonObject	$object	Third party with array_options
 * @param	Translate		$langs	Languages
 * @return	string					Error, '' if fine
 */
function dolifarmCheckPecSdi($object, $langs)
{
	$sdi = dolifarmSdiNormalize($object->array_options['options_dolifarm_sdi'] ?? '');
	if ($sdi !== '' && !preg_match('/^[A-Z0-9]{6,7}$/', $sdi)) {
		return $langs->trans('ErrorDolifarmSdiFormat', $sdi);
	}
	$pec = trim((string) ($object->array_options['options_dolifarm_pec'] ?? ''));
	if ($pec !== '' && !isValidEmail($pec)) {
		return $langs->trans('ErrorDolifarmPecFormat', $pec);
	}
	return '';
}
