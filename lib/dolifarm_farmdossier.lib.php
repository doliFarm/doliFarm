<?php
/* Copyright (C) 2026       Luigi Grillo - doliFarm.com	<info@dolifarm.com>
 * Copyright (C) 2025       Frédéric France         <frederic.france@free.fr>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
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
 * \file    lib/dolifarm_farmdossier.lib.php
 * \ingroup dolifarm
 * \brief   Library files with common functions for DoliFarmFarmDossier
 */

/**
 * Prepare array of tabs for DoliFarmFarmDossier
 *
 * @param   DoliFarmFarmdossier $object                 DoliFarmFarmdossier
 * @return  array<array{string,string,string}>  Array of tabs
 */
function dolifarmfarmdossierPrepareHead($object)
{
    global $db, $langs, $conf, $user;

    $langs->load("dolifarm@dolifarm");

    // I tab sono attivati di default per garantire completezza
    // $showtabofpagecontact = getDolGlobalInt('MAIN_DOLIFARM_SHOW_PAGE_OF_CONTACT');
    // ... rimossi check condizionali ...

    $h = 0;
    $head = array();

    // ----------------------------------------------------------------------
    // TAB 1: SCHEDA RIEPILOGO (Card)
    // ----------------------------------------------------------------------
    $head[$h][0] = dolBuildUrl(dol_buildpath("/dolifarm/dolifarmfarmdossier_card.php", 1), ['id' => $object->id]);
    $head[$h][1] = $langs->trans("DoliFarmFarmDossier");
    $head[$h][2] = 'card';
    $h++;
    // ----------------------------------------------------------------------
    // TAB 2: Piani di produzione (Cropplans)
    // ----------------------------------------------------------------------
    if (isModEnabled('dolitrace')) {
        // Calcolo badge: Conta i cropplan collegati a questo dossier
        $nbCropplans = 0;
        $sql = "SELECT COUNT(rowid) as nb FROM ".MAIN_DB_PREFIX."dolitrace_cropplan WHERE fk_dossier = ".((int)$object->id);
        $resql = $db->query($sql);
        if ($resql && $obj = $db->fetch_object($resql)) {
            $nbCropplans = $obj->nb;
        }
        $head[$h][0] = dol_buildpath('/dolifarm/farmdossier_cropplans.php', 1).'?id='.$object->id;
        $head[$h][1] = $langs->trans("CropPlans");
        if ($nbCropplans > 0) {
            $head[$h][1] .= ' <span class="badge marginleftonlyshort">'.$nbCropplans.'</span>';
        }
        $head[$h][2] = 'cropplans';
        $h++;
    }
    
    // ----------------------------------------------------------------------
    // TAB 2: TERRENI (Plots)
    // ----------------------------------------------------------------------
    // Calcolo badge: Conta i terreni collegati a questo dossier
    $nbPlots = 0;
    $sql = "SELECT COUNT(rowid) as nb FROM ".MAIN_DB_PREFIX."dolifarm_plot WHERE fk_dossier = ".((int)$object->id);
    $resql = $db->query($sql);
    if ($resql && $obj = $db->fetch_object($resql)) {
        $nbPlots = $obj->nb;
    }

    $head[$h][0] = dolBuildUrl(dol_buildpath("/dolifarm/dolifarmfarmdossier_plots.php", 1), ['id' => $object->id]);
    $head[$h][1] = $langs->trans("Terreni");
    if ($nbPlots > 0) {
        $head[$h][1] .= ' <span class="badge marginleftonlyshort">'.$nbPlots.'</span>';
    }
    $head[$h][2] = 'plots';
    $h++;

    // ----------------------------------------------------------------------
    // TAB 3: MACCHINE (Machines)
    // ----------------------------------------------------------------------
    // Calcolo badge: Conta le macchine collegate a questo dossier
    $nbMach = 0;
    $sql = "SELECT COUNT(rowid) as nb FROM ".MAIN_DB_PREFIX."dolifarm_machine WHERE fk_dossier = ".((int)$object->id);
    $resql = $db->query($sql);
    if ($resql && $obj = $db->fetch_object($resql)) {
        $nbMach = $obj->nb;
    }

    $head[$h][0] = dolBuildUrl(dol_buildpath("/dolifarm/dolifarmfarmdossier_machines.php", 1), ['id' => $object->id]);
    $head[$h][1] = $langs->trans("DoliFarmMachines");
    if ($nbMach > 0) {
        $head[$h][1] .= ' <span class="badge marginleftonlyshort">'.$nbMach.'</span>';
    }
    $head[$h][2] = 'machines';
    $h++;

    // Livestock and buildings of the dossier
    foreach (array('livestock' => 'DoliFarmLivestocks', 'building' => 'DoliFarmBuildings') as $tabkey => $tablabel) {
        if (!$user->hasRight('dolifarm', 'dolifarm'.$tabkey, 'read')) {
            continue;
        }
        $nbRecords = 0;
        $sql = "SELECT COUNT(rowid) as nb FROM ".MAIN_DB_PREFIX."dolifarm_".$tabkey." WHERE fk_dossier = ".((int) $object->id);
        $resql = $db->query($sql);
        if ($resql && $obj = $db->fetch_object($resql)) {
            $nbRecords = (int) $obj->nb;
        }
        $head[$h][0] = dolBuildUrl(dol_buildpath("/dolifarm/dolifarmfarmdossier_".$tabkey.".php", 1), ['id' => $object->id]);
        $head[$h][1] = $langs->trans($tablabel);
        if ($nbRecords > 0) {
            $head[$h][1] .= ' <span class="badge marginleftonlyshort">'.$nbRecords.'</span>';
        }
        $head[$h][2] = $tabkey;
        $h++;
    }

    // Data read from the SIAN: graphic cultivation plan and documents of the paper dossier
    $nbSian = 0;
    foreach (array('dolifarm_dossierpcg', 'dolifarm_dossierdoc') as $siantable) {
        $resql = $db->query("SELECT COUNT(rowid) as nb FROM ".MAIN_DB_PREFIX.$siantable." WHERE fk_dossier = ".((int) $object->id));
        if ($resql && $obj = $db->fetch_object($resql)) {
            $nbSian += (int) $obj->nb;
        }
    }
    $head[$h][0] = dolBuildUrl(dol_buildpath("/dolifarm/dolifarmfarmdossier_sian.php", 1), ['id' => $object->id]);
    $head[$h][1] = $langs->trans("DossierSianTab");
    if ($nbSian > 0) {
        $head[$h][1] .= ' <span class="badge marginleftonlyshort">'.$nbSian.'</span>';
    }
    $head[$h][2] = 'sian';
    $h++;

    // ----------------------------------------------------------------------
    // TAB 4: CONTATTI (Contacts)
    // ----------------------------------------------------------------------
    $head[$h][0] = dolBuildUrl(dol_buildpath("/dolifarm/dolifarmfarmdossier_contact.php", 1), ['id' => $object->id]);
    $head[$h][1] = $langs->trans("Contacts");
    $head[$h][2] = 'contact';
    $h++;

    // ----------------------------------------------------------------------
    // TAB 5: NOTE (Notes)
    // ----------------------------------------------------------------------
    $nbNote = 0;
    if (!empty($object->note_private)) $nbNote++;
    if (!empty($object->note_public)) $nbNote++;
    
    $head[$h][0] = dolBuildUrl(dol_buildpath('/dolifarm/dolifarmfarmdossier_note.php', 1), ['id' => $object->id]);
    $head[$h][1] = $langs->trans('Notes');
    if ($nbNote > 0) {
        $head[$h][1] .= (!getDolGlobalInt('MAIN_OPTIMIZEFORTEXTBROWSER') ? '<span class="badge marginleftonlyshort">'.$nbNote.'</span>' : '');
    }
    $head[$h][2] = 'note';
    $h++;

    // ----------------------------------------------------------------------
    // TAB 6: DOCUMENTI (Documents)
    // ----------------------------------------------------------------------
    require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
    require_once DOL_DOCUMENT_ROOT.'/core/class/link.class.php';
    
    $upload_dir = $conf->dolifarm->dir_output."/dolifarmfarmdossier/".dol_sanitizeFileName($object->ref);
    $nbFiles = count(dol_dir_list($upload_dir, 'files', 0, '', '(\.meta|_preview.*\.png)$'));
    $nbLinks = Link::count($db, $object->element, $object->id);
    
    $head[$h][0] = dolBuildUrl(dol_buildpath("/dolifarm/dolifarmfarmdossier_document.php", 1), ['id' => $object->id]);
    $head[$h][1] = $langs->trans('Documents');
    if (($nbFiles + $nbLinks) > 0) {
        $head[$h][1] .= '<span class="badge marginleftonlyshort">'.($nbFiles + $nbLinks).'</span>';
    }
    $head[$h][2] = 'document';
    $h++;

    // ----------------------------------------------------------------------
    // TAB 7: AGENDA (Events)
    // ----------------------------------------------------------------------
    $head[$h][0] = dolBuildUrl(dol_buildpath("/dolifarm/dolifarmfarmdossier_agenda.php", 1), ['id' => $object->id]);
    $head[$h][1] = $langs->trans("Events");
    $head[$h][2] = 'agenda';
    $h++;

    // Show more tabs from modules
    // Entries must be declared in modules descriptor with line
    //$this->tabs = array(
    //  'entity:+tabname:Title:@dolifarm:/dolifarm/mypage.php?id=__ID__'
    //); // to add new tab
    //$this->tabs = array(
    //  'entity:-tabname:Title:@dolifarm:/dolifarm/mypage.php?id=__ID__'
    //); // to remove a tab
    complete_head_from_modules($conf, $langs, $object, $head, $h, 'dolifarmfarmdossier@dolifarm');

    complete_head_from_modules($conf, $langs, $object, $head, $h, 'dolifarmfarmdossier@dolifarm', 'remove');

    return $head;
}
/**
 * Banner of the dossier, the same in all its tabs: ref, farm with its CUAA, paying agency, validity with its expiry badge
 *
 * @param	DoliFarmFarmDossier	$object		Dossier
 * @param	int					$onlybanner	1 to print only the banner (no navigation), as dol_banner_tab()
 * @return	void
 */
function dolifarmFarmDossierBanner($object, $onlybanner = 0)
{
	global $langs;

	dol_include_once('/dolifarm/lib/dolifarm_expiry.lib.php');
	dol_include_once('/dolifarm/lib/dolifarm_farm.lib.php');
	$langs->load('dolifarm@dolifarm');

	$shownav = 1;
	if (dolifarmSingleFarmSocid() > 0) {
		// Single farm: the menu opens this card, there is no list to go back to and no other dossier to browse
		$linkback = '';
		$shownav = 0;
	} else {
		// Previous/next only among the dossiers the user can see: hook printFieldListWhere of ActionsDolifarm
		$linkback = '<a href="'.dol_buildpath('/dolifarm/dolifarmfarmdossier_list.php', 1).'?restore_lastsearch_values=1">'.$langs->trans('BackToList').'</a>';
	}

	$morehtmlref = '<div class="refidno">';
	// Farm and its CUAA (tax code, idprof4 of the third party), the key of the dossier at AGEA
	if ($object->fk_soc > 0 && (is_object($object->thirdparty) || $object->fetch_thirdparty() > 0)) {
		$morehtmlref .= $object->thirdparty->getNomUrl(1);
		if (!empty($object->thirdparty->idprof4)) {
			$morehtmlref .= ' <span class="opacitymedium">- '.$langs->trans('CUAA').':</span> '.dol_escape_htmltag($object->thirdparty->idprof4);
		} else {
			$morehtmlref .= ' '.img_warning($langs->trans('CUAAMissingHelp')).' <span class="opacitymedium">'.$langs->trans('CUAAMissing').'</span>';
		}
	}
	// Paying agency and validity of the dossier
	$more = array();
	if (!empty($object->paying_agency)) {
		$more[] = '<span class="opacitymedium">'.$langs->trans($object->fields['paying_agency']['label']).':</span> '.$object->showOutputField($object->fields['paying_agency'], 'paying_agency', $object->paying_agency, '');
	}
	if (!empty($object->date_validity_end)) {
		// With the badge of the expiry (the only expiry date of a dossier)
		$more[] = '<span class="opacitymedium">'.$langs->trans($object->fields['date_validity_end']['label']).':</span> '.dol_print_date($object->date_validity_end, 'day').dolifarmExpiryBadge($object->date_validity_end, 0);
	}
	if ($more) {
		$morehtmlref .= '<br>'.implode(' &nbsp; ', $more);
	}
	$morehtmlref .= '</div>';

	dol_banner_tab($object, 'ref', $linkback, $shownav, 'ref', 'ref', $morehtmlref, '', 0, '', '', $onlybanner);
}

/**
 * Form to choose the file of a farm dossier to import (XML of doliFarm or PDF of the SIAN validation sheet); it sends
 * the file to dolifarmfarmdossier_import.php, that shows the preview before saving anything
 *
 * @param	int		$id			Dossier to go back to (card), 0 for the list
 * @param	bool	$compact	True for the box of the card: title and short help, the file field on its own line
 * @return	string				HTML
 */
function dolifarmDossierImportForm(int $id, bool $compact): string
{
	global $langs, $form, $db;

	if (!is_object($form)) {
		$form = new Form($db);
	}
	$out = '<form enctype="multipart/form-data" action="'.dol_buildpath('/dolifarm/dolifarmfarmdossier_import.php', 1).'" method="post" class="dolifarm-dossier-import">';
	$out .= '<input type="hidden" name="token" value="'.newToken().'">';
	$out .= '<input type="hidden" name="action" value="import_xml">';
	$out .= '<input type="hidden" name="id" value="'.((int) $id).'">';
	$out .= '<div class="div-table-responsive-no-min"><table class="noborder centpercent">';
	$out .= '<tr class="liste_titre"><td>'.img_picto('', 'fa-file-import', 'class="pictofixedwidth"').$form->textwithpicto($langs->trans($compact ? 'DossierImportXml' : 'DossierImportXmlFile'), $langs->trans('DossierImportFormatHelp')).'</td></tr>';
	$out .= '<tr class="oddeven"><td>';
	if ($compact) {
		$out .= '<div class="opacitymedium small marginbottomonly">'.$langs->trans('DossierImportCardHelp').'</div>';
	}
	$out .= '<input type="file" name="file_import" class="maxwidth100onsmartphone" accept=".xml,.pdf,text/xml,application/xml,application/pdf" required> ';
	$out .= '<input type="submit" class="button smallpaddingimp" value="'.dol_escape_htmltag($langs->trans('DossierImportButton')).'">';
	$out .= '</td></tr>';
	$out .= '</table></div>';
	$out .= '</form>';
	return $out;
}

/**
 * Box "Content of the dossier" of the card: one row per kind of object of the dossier, with its figures and the link
 * to its tab (in place of the linked objects of Dolibarr, never used by the dossiers). On the phone the tabs become a
 * drop-down list without the counts: the box shows them.
 *
 * @param	DoliDB				$db		Database handler
 * @param	User				$user	User
 * @param	DoliFarmFarmDossier	$object	Dossier
 * @return	string						HTML
 */
function dolifarmDossierContentBox($db, $user, $object): string
{
	global $langs;

	dol_include_once('/dolifarm/lib/dolifarm_icons.lib.php');
	$id = (int) $object->id;
	$p = $db->prefix();
	$count = static function (string $sql) use ($db): array {
		$resql = $db->query($sql);
		if ($resql && ($obj = $db->fetch_object($resql))) {
			return (array) $obj;
		}
		return array();
	};
	$rows = array();
	// Plots: number, UAA and area farmed
	$r = $count("SELECT COUNT(rowid) as nb, SUM(size_sau) as sau, SUM(size_conducted) as conducted FROM ".$p."dolifarm_plot WHERE fk_dossier = ".$id);
	$detail = array();
	if ((float) ($r['sau'] ?? 0) > 0) {
		$detail[] = $langs->trans('DossierContentSau', price2num((float) $r['sau'], 2));
	}
	if ((float) ($r['conducted'] ?? 0) > 0) {
		$detail[] = $langs->trans('DossierContentConducted', price2num((float) $r['conducted'], 2));
	}
	$rows[] = array('plot', 'Terreni', '/dolifarm/dolifarmfarmdossier_plots.php', (int) ($r['nb'] ?? 0), implode(' · ', $detail), $user->hasRight('dolifarm', 'dolifarmplot', 'read'));
	// Production plans: in progress out of all
	if (isModEnabled('dolitrace')) {
		$r = $count("SELECT COUNT(rowid) as nb, SUM(CASE WHEN status = 1 THEN 1 ELSE 0 END) as running FROM ".$p."dolitrace_cropplan WHERE fk_dossier = ".$id);
		$nb = (int) ($r['nb'] ?? 0);
		$rows[] = array('cropplan', 'CropPlans', '/dolifarm/farmdossier_cropplans.php', $nb, ($nb > 0 ? $langs->trans('DossierContentRunning', (int) ($r['running'] ?? 0)) : ''), $user->hasRight('dolitrace', 'dolitracecropplan', 'read'));
	}
	foreach (array('machine' => array('DoliFarmMachines', '/dolifarm/dolifarmfarmdossier_machines.php'), 'livestock' => array('DoliFarmLivestocks', '/dolifarm/dolifarmfarmdossier_livestock.php'), 'building' => array('DoliFarmBuildings', '/dolifarm/dolifarmfarmdossier_building.php')) as $key => $def) {
		$r = $count("SELECT COUNT(rowid) as nb FROM ".$p."dolifarm_".$key." WHERE fk_dossier = ".$id);
		$rows[] = array($key, $def[0], $def[1], (int) ($r['nb'] ?? 0), '', $user->hasRight('dolifarm', 'dolifarm'.$key, 'read'));
	}
	// Data read from the SIAN: rows of the graphic plan and documents of the paper dossier
	$pcg = $count("SELECT COUNT(rowid) as nb FROM ".$p."dolifarm_dossierpcg WHERE fk_dossier = ".$id);
	$doc = $count("SELECT COUNT(rowid) as nb FROM ".$p."dolifarm_dossierdoc WHERE fk_dossier = ".$id);
	$nbpcg = (int) ($pcg['nb'] ?? 0);
	$nbdoc = (int) ($doc['nb'] ?? 0);
	$rows[] = array('fa-file-alt', 'DossierSianTab', '/dolifarm/dolifarmfarmdossier_sian.php', $nbpcg + $nbdoc, ($nbpcg + $nbdoc > 0 ? $langs->trans('DossierContentSian', $nbpcg, $nbdoc) : ''), true);

	$out = '<div class="div-table-responsive-no-min dolifarm-dossier-content">';
	$out .= '<table class="noborder centpercent">';
	$out .= '<tr class="liste_titre"><td colspan="3">'.img_picto('', 'fa-folder-open', 'class="pictofixedwidth"').$langs->trans('DossierContentTitle').'</td></tr>';
	foreach ($rows as $row) {
		list($icon, $label, $url, $nb, $detail, $canread) = $row;
		if (!$canread) {
			continue;
		}
		$picto = (strpos($icon, 'fa-') === 0 ? $icon : dolifarm_get_fa_icon($icon));
		$out .= '<tr class="oddeven">';
		$out .= '<td class="tdoverflowmax200"><a href="'.dol_buildpath($url, 1).'?id='.$id.'">'.img_picto('', $picto, 'class="pictofixedwidth opacitymedium"').$langs->trans($label).'</a></td>';
		$out .= '<td class="right nowraponall"><span class="badge marginleftonlyshort'.($nb > 0 ? '' : ' opacitymedium').'">'.$nb.'</span></td>';
		$out .= '<td class="small opacitymedium">'.$detail.'</td>';
		$out .= '</tr>';
	}
	$out .= '</table></div>';
	return $out;
}
