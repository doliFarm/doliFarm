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
 * \file    lib/dolifarm_importresult.lib.php
 * \ingroup dolifarm
 * \brief   Checks of a farm dossier after its import (audit 02, CAMPO-13): what is still missing, with the action to do
 */

/**
 * Checks of a dossier after the import: drawings of the plots, land uses without a crop, production plans, warehouses
 *
 * @param	DoliDB					$db			Database handler
 * @param	User					$user		User
 * @param	DoliFarmFarmDossier		$dossier	Dossier
 * @return	array<int,array{level:string,text:string,url:string,link:string}>	level: ok, todo (to do), info (in progress)
 */
function dolifarmImportChecks($db, $user, $dossier)
{
	global $langs;

	$langs->loadLangs(array('dolifarm@dolifarm', 'stocks'));
	$p = $db->prefix();
	$id = (int) $dossier->id;
	$checks = array();
	$add = function ($level, $text, $url = '', $link = '') use (&$checks) {
		$checks[] = array('level' => $level, 'text' => $text, 'url' => $url, 'link' => $link);
	};
	$plotsurl = dol_buildpath('/dolifarm/dolifarmfarmdossier_plots.php', 1).'?id='.$id;

	// Plots and their drawings
	dol_include_once('/dolifarm/class/dolifarmcadastregeo.class.php');
	$sql = "SELECT COUNT(*) as nb, SUM(CASE WHEN t.shape_json IS NULL OR t.shape_json = '' THEN 1 ELSE 0 END) as noshape,";
	$sql .= " SUM(CASE WHEN (t.shape_json IS NULL OR t.shape_json = '') AND t.cadastre_geo_status = ".DoliFarmCadastreGeo::STATUS_QUEUED." THEN 1 ELSE 0 END) as queued,";
	$sql .= " SUM(CASE WHEN (t.shape_json IS NULL OR t.shape_json = '') AND t.cadastre_geo_status IN (".DoliFarmCadastreGeo::STATUS_NOTFOUND.", ".DoliFarmCadastreGeo::STATUS_AMBIGUOUS.", ".DoliFarmCadastreGeo::STATUS_ERROR.") THEN 1 ELSE 0 END) as notfound";
	$sql .= " FROM ".$p."dolifarm_plot as t WHERE t.fk_dossier = ".$id." AND (t.status IS NULL OR t.status <> 9)";
	$resql = $db->query($sql);
	$obj = ($resql ? $db->fetch_object($resql) : null);
	$nbplots = ($obj ? (int) $obj->nb : 0);
	if ($nbplots == 0) {
		$add('todo', $langs->transnoentities('ImportCheckNoPlot'), $plotsurl, $langs->transnoentities('ImportCheckOpenPlots'));
	} else {
		$noshape = (int) $obj->noshape;
		$queued = (int) $obj->queued;
		$notfound = (int) $obj->notfound;
		$other = $noshape - $queued - $notfound;
		if ($noshape == 0) {
			$add('ok', $langs->transnoentities('ImportCheckPlotsDrawn', $nbplots));
		}
		if ($queued > 0) {
			$add('info', $langs->transnoentities('ImportCheckPlotsQueued', $queued), $plotsurl, $langs->transnoentities('ImportCheckOpenPlots'));
		}
		if ($notfound > 0) {
			$add('todo', $langs->transnoentities('ImportCheckPlotsNotFound', $notfound), $plotsurl, $langs->transnoentities('ImportCheckDrawPlots'));
		}
		if ($other > 0) {
			$canwrite = $user->hasRight('dolifarm', 'dolifarmplot', 'write');
			$add('todo', $langs->transnoentities('ImportCheckPlotsNoShape', $other), ($canwrite ? $plotsurl.'&action=cadastregeo&token='.newToken() : $plotsurl), $langs->transnoentities($canwrite ? 'ImportCheckSearchCadastre' : 'ImportCheckOpenPlots'));
		}
	}

	// Land uses of the graphic plan without a crop: no production plan for them
	if (isModEnabled('dolitrace')) {
		dol_include_once('/dolifarm/lib/dolifarm_landuse.lib.php');
		$nonsau = (function_exists('dolifarmLandUseNonSau') ? dolifarmLandUseNonSau() : array());
		$codes = array();
		$sql = "SELECT DISTINCT t.land_use_code, t.land_use FROM ".$p."dolifarm_dossierpcg as t LEFT JOIN ".$p."dolifarm_c_landuse as c ON c.code = t.land_use_code";
		$sql .= " WHERE t.fk_dossier = ".$id." AND (c.rowid IS NULL OR (c.active = 1 AND (c.crop_ref IS NULL OR c.crop_ref = '')))";
		$resql = $db->query($sql);
		while ($resql && ($obj = $db->fetch_object($resql))) {
			$code = trim((string) $obj->land_use_code);
			if ($code !== '' && $code !== '000' && !in_array($code, $nonsau, true)) {
				$codes[$code] = trim($code.' '.$obj->land_use);
			}
		}
		if (count($codes)) {
			ksort($codes);
			if ($user->admin) {
				$add('todo', $langs->transnoentities('ImportCheckLandUses', implode('; ', $codes)), DOL_URL_ROOT.'/admin/dict.php?mainmenu=home', $langs->transnoentities('AreaLinkLandUses'));
			} else {
				$add('todo', $langs->transnoentities('ImportCheckLandUses', implode('; ', $codes)).' '.$langs->transnoentities('AreaAskAdmin'));
			}
		}

		// Production plans of the dossier
		$sql = "SELECT COUNT(*) as nb, SUM(CASE WHEN status = 0 THEN 1 ELSE 0 END) as drafts FROM ".$p."dolitrace_cropplan WHERE fk_dossier = ".$id." AND status <> 9";
		$resql = $db->query($sql);
		$obj = ($resql ? $db->fetch_object($resql) : null);
		$planurl = dol_buildpath('/dolifarm/farmdossier_cropplans.php', 1).'?id='.$id;
		if ($obj && (int) $obj->nb == 0 && $nbplots > 0) {
			$add('todo', $langs->transnoentities('ImportCheckNoPlan'), $planurl, $langs->transnoentities('ImportCheckOpenPlans'));
		} elseif ($obj && (int) $obj->drafts > 0) {
			$add('todo', $langs->transnoentities('ImportCheckPlansDraft', (int) $obj->drafts, (int) $obj->nb), $planurl, $langs->transnoentities('ImportCheckOpenPlans'));
		} elseif ($obj && (int) $obj->nb > 0) {
			$add('ok', $langs->transnoentities('ImportCheckPlansOk', (int) $obj->nb));
		}
	}

	// Warehouses of the farm: inputs (treatments) and harvested products
	if (isModEnabled('stock')) {
		$missing = array();
		if (empty($dossier->fk_warehouse_inputs) && !getDolGlobalInt('DOLIFARM_WAREHOUSE_INPUTS')) {
			$missing[] = $langs->transnoentitiesnoconv('WarehouseInputs');
		}
		if (empty($dossier->fk_warehouse_products) && !getDolGlobalInt('DOLIFARM_WAREHOUSE_PRODUCTS')) {
			$missing[] = $langs->transnoentitiesnoconv('WarehouseProducts');
		}
		if (count($missing)) {
			$add('todo', $langs->transnoentities('ImportCheckWarehouses', implode(', ', $missing)), dol_buildpath('/dolifarm/dolifarmfarmdossier_card.php', 1).'?id='.$id.'&action=edit&token='.newToken(), $langs->transnoentities('Modify'));
		} else {
			$add('ok', $langs->transnoentities('ImportCheckWarehousesOk'));
		}
	}
	return $checks;
}

/**
 * Table of the checks of a dossier
 *
 * @param	array<int,array{level:string,text:string,url:string,link:string}>	$checks	dolifarmImportChecks()
 * @return	string	HTML
 */
function dolifarmImportChecksHtml(array $checks)
{
	global $langs;

	$pictos = array('ok' => 'fa-check-circle', 'todo' => 'fa-exclamation-triangle', 'info' => 'fa-hourglass-half');
	$colors = array('ok' => 'color: var(--colortextlink, green)', 'todo' => 'color: #c27c0e', 'info' => '');
	$out = '<div class="div-table-responsive-no-min"><table class="noborder centpercent" id="dolifarm-import-checks">';
	$out .= '<tr class="liste_titre"><th>'.$langs->trans('ImportCheckWhat').'</th><th class="right">'.$langs->trans('ImportCheckAction').'</th></tr>';
	foreach ($checks as $check) {
		$out .= '<tr class="oddeven"><td><span class="fas '.$pictos[$check['level']].' pictofixedwidth" style="'.$colors[$check['level']].'"></span>'.dol_escape_htmltag($check['text']).'</td>';
		$out .= '<td class="right nowraponall">'.($check['url'] !== '' ? '<a class="button smallpaddingimp" href="'.dol_escape_htmltag($check['url']).'">'.dol_escape_htmltag($check['link']).'</a>' : '').'</td></tr>';
	}
	$out .= '</table></div>';
	return $out;
}
