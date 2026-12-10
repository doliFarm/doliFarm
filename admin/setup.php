<?php
/* Copyright (C) 2004-2017  Laurent Destailleur     <eldy@users.sourceforge.net>
 * Copyright (C) 2024       Frédéric France         <frederic.france@free.fr>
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
 * \file    dolifarm/admin/setup.php
 * \ingroup dolifarm
 * \brief   Dolifarm setup page.
 */

// Load Dolibarr environment
$res = 0;
// Try main.inc.php into web root known defined into CONTEXT_DOCUMENT_ROOT (not always defined)
if (!$res && !empty($_SERVER["CONTEXT_DOCUMENT_ROOT"])) {
	$res = @include str_replace("..", "", $_SERVER["CONTEXT_DOCUMENT_ROOT"])."/main.inc.php";
}
// Try main.inc.php into web root detected using web root calculated from SCRIPT_FILENAME
$tmp = empty($_SERVER['SCRIPT_FILENAME']) ? '' : $_SERVER['SCRIPT_FILENAME'];
$tmp2 = realpath(__FILE__);
$i = strlen($tmp) - 1;
$j = strlen($tmp2) - 1;
while ($i > 0 && $j > 0 && isset($tmp[$i]) && isset($tmp2[$j]) && $tmp[$i] == $tmp2[$j]) {
	$i--;
	$j--;
}
if (!$res && $i > 0 && file_exists(substr($tmp, 0, ($i + 1))."/main.inc.php")) {
	$res = @include substr($tmp, 0, ($i + 1))."/main.inc.php";
}
if (!$res && $i > 0 && file_exists(dirname(substr($tmp, 0, ($i + 1)))."/main.inc.php")) {
	$res = @include dirname(substr($tmp, 0, ($i + 1)))."/main.inc.php";
}
// Try main.inc.php using relative path
if (!$res && file_exists("../../main.inc.php")) {
	$res = @include "../../main.inc.php";
}
if (!$res && file_exists("../../../main.inc.php")) {
	$res = @include "../../../main.inc.php";
}
if (!$res) {
	die("Include of main fails");
}

// Libraries
require_once DOL_DOCUMENT_ROOT."/core/lib/admin.lib.php";
require_once '../lib/dolifarm.lib.php';
//require_once "../class/myclass.class.php";

/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var HookManager $hookmanager
 * @var Translate $langs
 * @var User $user
 */

// Translations
$langs->loadLangs(array("admin", "dolifarm@dolifarm"));

// Initialize a technical object to manage hooks of page. Note that conf->hooks_modules contains an array of hook context
/** @var HookManager $hookmanager */
$hookmanager->initHooks(array('dolifarmsetup', 'globalsetup'));

// Parameters
$action = GETPOST('action', 'aZ09');
$backtopage = GETPOST('backtopage', 'alpha');
$modulepart = GETPOST('modulepart', 'aZ09');	// Used by actions_setmoduleoptions.inc.php

$value = GETPOST('value', 'alpha');
$label = GETPOST('label', 'alpha');
$scandir = GETPOST('scan_dir', 'alpha');
$type = 'myobject';

$error = 0;
$setupnotempty = 0;

// Access control
if (!$user->admin) {
	accessforbidden();
}


// Set this to 1 to use the factory to manage constants. Warning, the generated module will be compatible with version v15+ only
$useFormSetup = 1;

if (!class_exists('FormSetup')) {
	require_once DOL_DOCUMENT_ROOT.'/core/class/html.formsetup.class.php';
}
$formSetup = new FormSetup($db);

// Access control
if (!$user->admin) {
	accessforbidden();
}


// Parameters of the module (FormSetup items)

// Expiry dates: days before the date when it is shown as near, agenda events
$formSetup->newItem('ExpiryDates')->setAsTitle();
$item = $formSetup->newItem('DOLIFARM_EXPIRY_DAYS');
$item->defaultFieldValue = '60';
$item->cssClass = 'maxwidth75';
$item->helpText = $langs->transnoentities('DOLIFARM_EXPIRY_DAYSHelp');
$item = $formSetup->newItem('DOLIFARM_EXPIRY_AGENDA')->setAsYesNo();
$item->helpText = $langs->transnoentities('DOLIFARM_EXPIRY_AGENDAHelp');

// Page opened after the login: Help me, the area of doliFarm, or Help me until the setup is complete (dolifarmLoginPageUrl())
$formSetup->newItem('LoginPageTitle')->setAsTitle();
$item = $formSetup->newItem('DOLIFARM_LOGIN_PAGE')->setAsSelect(array(
	'start' => $langs->transnoentities('LoginPageStart'),
	'area' => $langs->transnoentities('LoginPageArea'),
	'auto' => $langs->transnoentities('LoginPageAuto'),
));
$item->defaultFieldValue = 'auto';
$item->helpText = $langs->transnoentities('DOLIFARM_LOGIN_PAGEHelp');

// Rules of the state of the farms in the portfolio of the PROFESSIONAL dashboard (lib/dolifarm_portfolio.lib.php)
$formSetup->newItem('DashPortfolioRules')->setAsTitle();
foreach (array('DOLIFARM_DASH_EXPIRY_DAYS' => '30', 'DOLIFARM_DASH_DRAFT_DAYS' => '7', 'DOLIFARM_DASH_IDLE_DAYS' => '30', 'DOLIFARM_DASH_PROCESS_DAYS' => '30') as $dashconst => $dashdefault) {
	$item = $formSetup->newItem($dashconst);
	$item->defaultFieldValue = $dashdefault;
	$item->cssClass = 'maxwidth75';
	$item->helpText = $langs->transnoentities($dashconst.'Help');
}

// Managed farms: the farm of the setup (single-farm mode) or the affiliated farms (multi-farm mode)
$formSetup->newItem('FarmMode')->setAsTitle();
$item = $formSetup->newItem('DOLIFARM_MULTIFARM')->setAsYesNo();
$item->helpText = $langs->transnoentities('DOLIFARM_MULTIFARMHelp');
// The switch saves by ajax: reload the page so the farm of the single-farm mode appears or disappears
$item->fieldParams['forcereload'] = 1;
// Single-farm mode: the farm of the installation, proposed in the new objects
if (!getDolGlobalInt('DOLIFARM_MULTIFARM')) {
	$item = $formSetup->newItem('DOLIFARM_FARM_SOCID');
	$item->helpText = $langs->transnoentities('DOLIFARM_FARM_SOCIDHelp');
	// Input and output are built after the actions, so they show the value just saved
	$farmsocitem = $item;
	$item->setValueFromPostCallBack(function () use ($item) {
		$item->fieldValue = (string) max(0, GETPOSTINT('DOLIFARM_FARM_SOCID'));
		return 1;
	});
}
// State of the managed farms, not saved: built after the actions
$managedfarmsitem = $formSetup->newItem('DolifarmManagedFarms');
$managedfarmsitem->helpText = $langs->transnoentities('DolifarmManagedFarmsHelp');
$managedfarmsitem->setValueFromPostCallBack(function () {
	return 0;
});
$managedfarmsitem->setSaveCallBack(function () {
	return 0;
});

// Organic farming: functions shown only when a managed farm is organic, or always (audit 02, CAMPO-18)
$formSetup->newItem('OrganicFunctions')->setAsTitle();
$bioshowitem = $formSetup->newItem('DOLIFARM_BIO_SHOW')->setAsYesNo();
$bioshowitem->helpText = $langs->transnoentities('DOLIFARM_BIO_SHOWHelp');

// Warehouses used when the farm dossier has none (single-farm mode)
if (isModEnabled('stock')) {
	dol_include_once('/dolifarm/lib/dolifarm_warehouse.lib.php');
	$warehouses = array('' => '') + dolifarmWarehouseOptions($db);
	$formSetup->newItem('FarmWarehouses')->setAsTitle();
	$item = $formSetup->newItem('DOLIFARM_WAREHOUSE_INPUTS')->setAsSelect($warehouses);
	$item->helpText = $langs->transnoentities('DOLIFARM_WAREHOUSE_INPUTSHelp');
	$item = $formSetup->newItem('DOLIFARM_WAREHOUSE_PRODUCTS')->setAsSelect($warehouses);
	$item->helpText = $langs->transnoentities('DOLIFARM_WAREHOUSE_PRODUCTSHelp');
}

// Key of the EPPO API: never printed in the page, checked with a call before it is saved (constant of entity 0,
// stored encrypted by dolibarr_set_const). An empty field keeps the key, the checkbox removes it.
$formSetup->newItem('EppoApi')->setAsTitle();
$item = $formSetup->newItem('DOLIFARM_EPPO_API_KEY');
$item->nameText = $langs->transnoentities('EppoApiKey');
$item->helpText = $langs->transnoentities('EppoApiKeyHelp');
$eppokeyset = (getDolGlobalString('DOLIFARM_EPPO_API_KEY') !== '');
$item->fieldInputOverride = '<input type="password" class="flat minwidth300" name="DOLIFARM_EPPO_API_KEY" value="" autocomplete="new-password" placeholder="'.dol_escape_htmltag($eppokeyset ? $langs->transnoentities('EppoApiKeyIsSet') : '').'">';
if ($eppokeyset) {
	$item->fieldInputOverride .= ' <label><input type="checkbox" name="DOLIFARM_EPPO_API_KEY_remove" value="1"> '.$langs->trans('EppoApiKeyRemove').'</label>';
}
$item->fieldOutputOverride = ($eppokeyset ? img_picto('', 'tick', 'class="pictofixedwidth"').$langs->trans('EppoApiKeySet') : '<span class="opacitymedium">'.$langs->trans('EppoApiKeyNotSet').'</span>');
$item->setValueFromPostCallBack(function () use ($db, $langs, $conf) {
	if (GETPOST('DOLIFARM_EPPO_API_KEY_remove', 'int')) {
		dolibarr_del_const($db, 'DOLIFARM_EPPO_API_KEY', 0);
		setEventMessages($langs->trans('EppoApiKeyRemoved'), null, 'mesgs');
		return 0;
	}
	$apikey = trim(GETPOST('DOLIFARM_EPPO_API_KEY', 'password'));
	// The header copies the posted values in the link of the print view: the key must not be there
	unset($_POST['DOLIFARM_EPPO_API_KEY'], $_GET['DOLIFARM_EPPO_API_KEY']);
	if ($apikey === '') {
		return 0;
	}
	dol_include_once('/dolifarm/class/dolifarmepposync.class.php');
	$previous = getDolGlobalString('DOLIFARM_EPPO_API_KEY');
	$conf->global->DOLIFARM_EPPO_API_KEY = $apikey;
	$sync = new DoliFarmEppoSync($db);
	if ($sync->checkKey() > 0) {
		dolibarr_set_const($db, 'DOLIFARM_EPPO_API_KEY', $apikey, 'chaine', 0, 'Key of the EPPO API', 0);
		setEventMessages($langs->trans('EppoApiKeySaved'), null, 'mesgs');
	} else {
		$conf->global->DOLIFARM_EPPO_API_KEY = $previous;
		setEventMessages($sync->error, null, 'errors');
	}
	// The constant is written here (entity 0), not by the form
	return 0;
});

// End of definition of parameters


$setupnotempty += count($formSetup->items);


$dirmodels = array_merge(array('/'), (array) $conf->modules_parts['models']);

$moduledir = 'dolifarm';
// Objects with a numbering module (constants DOLIFARM_<OBJECT>_ADDON and DOLIFARM_<OBJECT>_ADVANCED_MASK)
$myTmpObjects = array();
foreach (array(
	'dolifarmfarmdossier' => 'DoliFarmFarmDossier',
	'dolifarmplot' => 'DoliFarmPlot',
	'dolifarmlivestock' => 'DoliFarmLivestock',
	'dolifarmbuilding' => 'DoliFarmBuilding',
	'dolifarmmachine' => 'DoliFarmMachine',
	'dolifarmoperator' => 'DoliFarmOperator',
	'dolifarmagrodrug' => 'DoliFarmAgroDrug',
	'dolifarmfertilizer' => 'DoliFarmFertilizer',
	'dolifarmcrops' => 'DoliFarmCrops',
) as $tmpkey => $tmpclass) {
	dol_include_once('/dolifarm/class/'.$tmpkey.'.class.php');
	$myTmpObjects[$tmpkey] = array('label' => $langs->trans($tmpclass), 'includerefgeneration' => 1, 'includedocgeneration' => 0, 'class' => $tmpclass);
}

$tmpobjectkey = GETPOST('object', 'aZ09');
if ($tmpobjectkey && !array_key_exists($tmpobjectkey, $myTmpObjects)) {
	accessforbidden('Bad value for object. Hack attempt ?');
}


/*
 * Actions
 */

// For retrocompatibility Dolibarr < 15.0
if (versioncompare(explode('.', DOL_VERSION), array(15)) < 0 && $action == 'update' && !empty($user->admin)) {
	$formSetup->saveConfFromPost();
}

$farmsbefore = getDolGlobalInt('DOLIFARM_MULTIFARM').'-'.getDolGlobalInt('DOLIFARM_FARM_SOCID');
include DOL_DOCUMENT_ROOT.'/core/actions_setmoduleoptions.inc.php';

// Managed farms changed (mode or own farm): the agenda events of the expiry dates follow them
if ($action == 'update' && $farmsbefore != getDolGlobalInt('DOLIFARM_MULTIFARM').'-'.getDolGlobalInt('DOLIFARM_FARM_SOCID')) {
	dol_include_once('/dolifarm/lib/dolifarm_farm.lib.php');
	dol_include_once('/dolifarm/lib/dolifarm_expiry.lib.php');
	dolifarmManagedFarmIds(true);
	if (dolifarmExpirySyncAll($db, $user) < 0) {
		setEventMessages($langs->trans('ExpirySyncError'), null, 'errors');
	}
}

// The expiry threshold must be a number of days
if ($action == 'update' && GETPOSTISSET('DOLIFARM_EXPIRY_DAYS')) {
	dolibarr_set_const($db, 'DOLIFARM_EXPIRY_DAYS', max(0, GETPOSTINT('DOLIFARM_EXPIRY_DAYS')), 'chaine', 0, '', $conf->entity);
}

if (isset($farmsocitem)) {
	// Only third parties of type "Azienda agricola" (and the one already chosen, to show it even if its type changed)
	$farmtypeid = dolifarmGetTypentId($db, 'TE_FARM');
	$farmfilter = ($farmtypeid > 0 ? '((s.fk_typent:=:'.((int) $farmtypeid).')'.(getDolGlobalInt('DOLIFARM_FARM_SOCID') > 0 ? ' OR (s.rowid:=:'.getDolGlobalInt('DOLIFARM_FARM_SOCID').')' : '').')' : '');
	$farmsocitem->fieldInputOverride = img_picto('', 'company', 'class="pictofixedwidth"').$formSetup->form->select_company(getDolGlobalInt('DOLIFARM_FARM_SOCID'), 'DOLIFARM_FARM_SOCID', $farmfilter, 1, 0, 0, array(), 0, 'minwidth300');
	$farmsocitem->fieldOutputOverride = '';
	if (getDolGlobalInt('DOLIFARM_FARM_SOCID') > 0) {
		require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
		$farmsoc = new Societe($db);
		if ($farmsoc->fetch(getDolGlobalInt('DOLIFARM_FARM_SOCID')) > 0) {
			$farmsocitem->fieldOutputOverride = $farmsoc->getNomUrl(1);
			// The farm dossier accepts only third parties of type "Azienda agricola"
			$farmtypentid = dolifarmGetTypentId($db, 'TE_FARM');
			if ($farmtypentid > 0 && (int) $farmsoc->typent_id != $farmtypentid) {
				$farmsocitem->fieldOutputOverride .= ' '.img_warning($langs->trans('DOLIFARM_FARM_SOCIDNotFarm')).' <span class="warning">'.$langs->trans('DOLIFARM_FARM_SOCIDNotFarm').'</span>';
				if ($action == 'update') {
					setEventMessages($langs->trans('DOLIFARM_FARM_SOCIDNotFarm'), null, 'warnings');
				}
			}
		}
	}
}

// Managed farms: which ones, warnings when none, objects hidden because on other third parties
dol_include_once('/dolifarm/lib/dolifarm_farm.lib.php');
// Menu titles in the singular or in the plural according to the mode (the switch reloads this page)
dolifarmSyncMenuTitles($db);
// PEC and SDI recipient code, shared with doliDesk: the values of the old fields of doliFarm 1.16 go to the shared fields.
// "Keep the current values" deletes the old fields also when some values differ.
dol_include_once('/dolifarm/lib/dolifarm_pecsdi.lib.php');
dol_include_once('/dolifarm/lib/dolifarm_dolidesk.lib.php');
$pecsdimove = dolifarmPecSdiMigrate($db, ($action == 'pecsdikeepcurrent'));
if ($pecsdimove['error'] !== '') {
	setEventMessages($pecsdimove['error'], null, 'errors');
} elseif ($pecsdimove['copied'] || $pecsdimove['deleted']) {
	setEventMessages($langs->trans('DolifarmPecSdiMoved', $pecsdimove['copied']), null, 'mesgs');
}
$pecsdioldfields = dolifarmPecSdiOldFields($db);
dolifarmDoliDeskRoles($db, $user);	// doliDesk enabled after doliFarm: roles of the farming world added once
// Organic farming in use: computed again here too, as the mode and the managed farms change in this page
dol_include_once('/dolifarm/lib/dolifarm_bio.lib.php');
$bioinuse = dolifarmBioRefreshInUse($db);
$bioshowitem->nameText = $langs->trans('DOLIFARM_BIO_SHOW').'<br><span class="opacitymedium small">'.$langs->trans($bioinuse ? 'OrganicFunctionsInUse' : 'OrganicFunctionsNotInUse').'</span>';
// Multi-farm mode: dossier and warehouses of the affiliated farms and processors that do not have them yet
// (they are created when the third party is saved, so the farms affiliated before the switch of the mode lack them)
if ($action == 'syncaffiliated' && getDolGlobalInt('DOLIFARM_MULTIFARM')) {
	dol_include_once('/dolifarm/lib/dolifarm_affiliated.lib.php');
	require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
	$syncmessages = array();
	$syncerror = 0;
	foreach (dolifarmManagedFarmIds(true, true) as $syncsocid) {
		$syncsoc = new Societe($db);
		if ($syncsoc->fetch($syncsocid) > 0 && dolifarmSyncAffiliatedFarm($db, $syncsoc, $user, $syncmessages) < 0) {
			$syncerror++;
		}
	}
	setEventMessages($langs->trans($syncerror ? 'DolifarmAffiliatedSyncError' : 'DolifarmAffiliatedSyncDone'), $syncmessages, $syncerror ? 'errors' : 'mesgs');
	dol_include_once('/dolifarm/lib/dolifarm_expiry.lib.php');
	if (dolifarmExpirySyncAll($db, $user) < 0) {
		setEventMessages($langs->trans('ExpirySyncError'), null, 'errors');
	}
}
$managedids = dolifarmManagedFarmIds(true, true);	// Farms and processors
$managedhtml = '';
if (empty($managedids)) {
	$managedwarning = $langs->trans(getDolGlobalInt('DOLIFARM_MULTIFARM') ? 'DolifarmManagedFarmsNoneMultiAdmin' : 'DolifarmManagedFarmsNoneSingleAdmin');
	$managedhtml = img_warning($managedwarning).' <span class="warning">'.$managedwarning.'</span>';
} else {
	require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
	$managednames = array();
	foreach (array_slice($managedids, 0, 10) as $managedid) {
		$managedsoc = new Societe($db);
		if ($managedsoc->fetch($managedid) > 0) {
			$managednames[] = $managedsoc->getNomUrl(1);
		}
	}
	$managedhtml = $langs->trans('DolifarmManagedFarmsCount', count($managedids)).': '.implode(', ', $managednames).(count($managedids) > 10 ? ', ...' : '');
}
$nbhidden = dolifarmCountHiddenObjects($db);
if ($nbhidden > 0) {
	$managedhtml .= '<br>'.img_warning().' <span class="warning">'.$langs->trans('DolifarmManagedFarmsHidden', $nbhidden).'</span>';
}
// Affiliated farms without a dossier (affiliated before the switch to the multi-farm mode)
if (getDolGlobalInt('DOLIFARM_MULTIFARM') && !empty($managedids)) {
	$nodossier = 0;
	foreach (dolifarmManagedFarmIds() as $managedid) {
		if (dolifarmGetFarmDossier($db, $managedid) <= 0) {
			$nodossier++;
		}
	}
	if ($nodossier > 0) {
		$managedhtml .= '<br>'.img_warning().' <span class="warning">'.$langs->trans('DolifarmAffiliatedNoDossier', $nodossier).'</span>';
		$managedhtml .= ' <a class="butActionSmall" href="'.$_SERVER['PHP_SELF'].'?action=syncaffiliated&token='.newToken().'">'.$langs->trans('DolifarmAffiliatedSync').'</a>';
	}
}
$managedfarmsitem->fieldOverride = $managedhtml;

// Agricultural Home of Dolibarr: applied or restored only with this button, after a confirmation
dol_include_once('/dolifarm/lib/dolifarm_home.lib.php');
if ($action == 'confirm_applyfarmhome' && GETPOST('confirm', 'alpha') == 'yes') {
	$nbhome = dolifarmHomeApply($db);
	if ($nbhome > 0) {
		setEventMessages($langs->trans('FarmHomeApplied', $nbhome), null, 'mesgs');
	} else {
		setEventMessages($langs->trans($nbhome == -2 ? 'FarmHomeNoWidget' : 'Error'), null, 'errors');
	}
}
if ($action == 'confirm_restorehome' && GETPOST('confirm', 'alpha') == 'yes') {
	$nbhome = dolifarmHomeRestore($db);
	if ($nbhome >= 0) {
		setEventMessages($langs->trans('FarmHomeRestored', $nbhome), null, 'mesgs');
	} else {
		setEventMessages($langs->trans('Error'), null, 'errors');
	}
}

// Profile of the dashboard chosen for a user (FARM or PROFESSIONAL; empty = automatic)
dol_include_once('/dolifarm/lib/dolifarm_dashboard.lib.php');
if ($action == 'setdashprofile' && GETPOSTINT('dashuserid') > 0) {
	if (dolifarmDashboardSetProfile($db, GETPOSTINT('dashuserid'), GETPOST('dashprofile', 'aZ09')) > 0) {
		setEventMessages($langs->trans('DashProfileSaved'), null, 'mesgs');
	} else {
		setEventMessages($langs->trans('Error'), null, 'errors');
	}
}

// Put the agenda events of the expiry dates in step with the data (data saved before, imports)
if ($action == 'syncexpiry') {
	dol_include_once('/dolifarm/lib/dolifarm_expiry.lib.php');
	$nbsync = dolifarmExpirySyncAll($db, $user);
	if ($nbsync < 0) {
		setEventMessages($langs->trans("ExpirySyncError"), null, 'errors');
	} else {
		setEventMessages($langs->trans("ExpirySyncDone", $nbsync), null, 'mesgs');
	}
}

if ($action == 'updateMask') {
	$maskconst = GETPOST('maskconst', 'aZ09');
	$maskvalue = GETPOST('maskvalue', 'alpha');

	if ($maskconst && preg_match('/_MASK$/', $maskconst)) {
		$res = dolibarr_set_const($db, $maskconst, $maskvalue, 'chaine', 0, '', $conf->entity);
		if (!($res > 0)) {
			$error++;
		}
	}

	if (!$error) {
		setEventMessages($langs->trans("SetupSaved"), null, 'mesgs');
	} else {
		setEventMessages($langs->trans("Error"), null, 'errors');
	}
} elseif ($action == 'specimen' && $tmpobjectkey) {
	$modele = GETPOST('module', 'alpha');

	$className = $myTmpObjects[$tmpobjectkey]['class'];
	$tmpobject = new $className($db);
	'@phan-var-force MyObject $tmpobject';
	$tmpobject->initAsSpecimen();

	// Search template files
	$file = '';
	$className = '';
	$dirmodels = array_merge(array('/'), (array) $conf->modules_parts['models']);
	foreach ($dirmodels as $reldir) {
		$file = dol_buildpath($reldir."core/modules/dolifarm/doc/pdf_".$modele."_".strtolower($tmpobjectkey).".modules.php", 0);
		if (file_exists($file)) {
			$className = "pdf_".$modele."_".strtolower($tmpobjectkey);
			break;
		}
	}

	if ($className !== '') {
		require_once $file;

		$module = new $className($db);
		'@phan-var-force ModelePDFMyObject $module';

		'@phan-var-force ModelePDFMyObject $module';

		if ($module->write_file($tmpobject, $langs) > 0) {
			header("Location: ".DOL_URL_ROOT."/document.php?modulepart=dolifarm-".strtolower($tmpobjectkey)."&file=SPECIMEN.pdf");
			return;
		} else {
			setEventMessages($module->error, null, 'errors');
			dol_syslog($module->error, LOG_ERR);
		}
	} else {
		setEventMessages($langs->trans("ErrorModuleNotFound"), null, 'errors');
		dol_syslog($langs->trans("ErrorModuleNotFound"), LOG_ERR);
	}
} elseif ($action == 'setmod') {
	// TODO Check if numbering module chosen can be activated by calling method canBeActivated
	if (!empty($tmpobjectkey)) {
		$constforval = 'DOLIFARM_'.strtoupper($tmpobjectkey)."_ADDON";
		dolibarr_set_const($db, $constforval, $value, 'chaine', 0, '', $conf->entity);
	}
} elseif ($action == 'set') {
	// Activate a model
	$ret = addDocumentModel($value, $type, $label, $scandir);
} elseif ($action == 'del') {
	$ret = delDocumentModel($value, $type);
	if ($ret > 0) {
		if (!empty($tmpobjectkey)) {
			$constforval = 'DOLIFARM_'.strtoupper($tmpobjectkey).'_ADDON_PDF';
			if (getDolGlobalString($constforval) == "$value") {
				dolibarr_del_const($db, $constforval, $conf->entity);
			}
		}
	}
} elseif ($action == 'setdoc') {
	// Set or unset default model
	if (!empty($tmpobjectkey)) {
		$constforval = 'DOLIFARM_'.strtoupper($tmpobjectkey).'_ADDON_PDF';
		if (dolibarr_set_const($db, $constforval, $value, 'chaine', 0, '', $conf->entity)) {
			// The constant that was read before the new set
			// We therefore requires a variable to have a coherent view
			$conf->global->{$constforval} = $value;
		}

		// We disable/enable the document template (into llx_document_model table)
		$ret = delDocumentModel($value, $type);
		if ($ret > 0) {
			$ret = addDocumentModel($value, $type, $label, $scandir);
		}
	}
} elseif ($action == 'unsetdoc') {
	if (!empty($tmpobjectkey)) {
		$constforval = 'DOLIFARM_'.strtoupper($tmpobjectkey).'_ADDON_PDF';
		dolibarr_del_const($db, $constforval, $conf->entity);
	}
}

$actionbeforeedit = $action;	// For the confirmations shown below (agricultural Home)
$action = 'edit';


/*
 * View
 */

$form = new Form($db);

$help_url = '';
$title = "DolifarmSetup";

llxHeader('', $langs->trans($title), $help_url, '', 0, 0, '', '', '', 'mod-dolifarm page-admin');

// Subheader
$linkback = '<a href="'.($backtopage ? $backtopage : DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1').'">'.img_picto($langs->trans("BackToModuleList"), 'back', 'class="pictofixedwidth"').'<span class="hideonsmartphone">'.$langs->trans("BackToModuleList").'</span></a>';

print load_fiche_titre($langs->trans($title), $linkback, 'title_setup');

// Configuration header
$head = dolifarmAdminPrepareHead();
print dol_get_fiche_head($head, 'settings', $langs->trans($title), -1, "dolifarm@dolifarm");

// Setup page goes here
echo '<span class="opacitymedium">'.$langs->trans("DolifarmSetupPage").'</span><br><br>';

// Standard modules of the instance: a warning when some are not enabled, the details in the tab Modules
dol_include_once('/dolifarm/lib/dolifarm_standard.lib.php');
$stdcheck = dolifarmStandardCheck($db);
if ($stdcheck['missing'] || $stdcheck['notinstalled']) {
	print '<div class="warning">'.$langs->trans('DolifarmStdSetupWarning', count($stdcheck['missing']) + count($stdcheck['notinstalled'])).' <a href="'.dol_buildpath('/dolifarm/admin/modules.php', 1).'">'.$langs->trans('DolifarmStdTab').'</a></div><br>';
}

// PEC and SDI recipient code: old fields of doliFarm 1.16 with values different from the shared fields
$pecsdidiffs = (empty($pecsdioldfields) ? array() : dolifarmPecSdiDifferences($db));
if (!empty($pecsdidiffs)) {
	print '<div class="warning">';
	print $langs->trans('DolifarmPecSdiDifferent').'<ul>';
	foreach ($pecsdidiffs as $diff) {
		print '<li><a href="'.DOL_URL_ROOT.'/societe/card.php?socid='.((int) $diff['socid']).'">'.dol_escape_htmltag($diff['name']).'</a>: ';
		print dol_escape_htmltag($diff['old']).' &rarr; '.($diff['new'] !== '' ? dol_escape_htmltag($diff['new']) : '<span class="opacitymedium">'.$langs->trans('DolifarmPecSdiEmpty').'</span>').'</li>';
	}
	print '</ul>';
	print '<a class="butActionSmall" href="'.dol_escape_htmltag($_SERVER['PHP_SELF'].'?action=pecsdikeepcurrent&token='.newToken()).'">'.$langs->trans('DolifarmPecSdiKeepCurrent').'</a>';
	print '</div><br>';
}
if (!isModEnabled('dolidesk')) {
	print '<div class="info">'.$langs->trans('DolifarmSuggestDoliDesk').'</div><br>';
}


/*if ($action == 'edit') {
 print $formSetup->generateOutput(true);
 print '<br>';
 } elseif (!empty($formSetup->items)) {
 print $formSetup->generateOutput();
 print '<div class="tabsAction">';
 print '<a class="butAction" href="'.$_SERVER["PHP_SELF"].'?action=edit&token='.newToken().'">'.$langs->trans("Modify").'</a>';
 print '</div>';
 }
 */
if (!empty($formSetup->items)) {
	print $formSetup->generateOutput(true);
	print '<br>';
}

if (isModEnabled('agenda') && getDolGlobalInt('DOLIFARM_EXPIRY_AGENDA', 1)) {
	print '<div class="opacitymedium">'.$langs->trans("ExpirySyncHelp").'</div>';
	print '<div class="tabsAction">';
	print '<a class="butAction" href="'.$_SERVER["PHP_SELF"].'?action=syncexpiry&token='.newToken().'">'.$langs->trans("ExpirySync").'</a>';
	print '</div>';
}

// Agricultural Home of Dolibarr
if (!isset($form) || !is_object($form)) {
	$form = new Form($db);
}
print load_fiche_titre($langs->trans('FarmHomeTitle'), '', 'home');
$homewidgets = dolifarmHomeAvailable($db);
$homecurrent = dolifarmHomeCurrent($db);
$homekeep = array_column($homewidgets, 'box_id');
$homeoff = count(array_filter($homecurrent, function ($row) use ($homekeep) {
	return !in_array($row['box_id'], $homekeep);
}));
$homelabels = array();
foreach ($homewidgets as $homewidget) {
	$homelabels[] = dol_escape_htmltag(($homewidget['box_order'][0] == 'A' ? $langs->trans('FarmHomeLeft') : $langs->trans('FarmHomeRight')).': '.dolifarmHomeBoxLabel($db, $homewidget['file'], $langs));
}
$homebackup = json_decode(getDolGlobalString(DOLIFARM_HOME_BACKUP), true);
print '<div class="opacitymedium marginbottomonly">'.$langs->trans('FarmHomeHelp').'</div>';
print '<div class="div-table-responsive-no-min"><table class="noborder centpercent">';
print '<tr class="oddeven"><td class="titlefield">'.$langs->trans('FarmHomeWidgets').'</td><td>'.implode('<br>', $homelabels).'</td></tr>';
print '<tr class="oddeven"><td>'.$langs->trans('FarmHomeNow').'</td><td>'.$langs->trans('FarmHomeNowCount', count($homecurrent), $homeoff).'</td></tr>';
$homeown = dolifarmHomeOwnUsers($db);
if ($homeown > 0) {
	print '<tr class="oddeven"><td>'.$langs->trans('FarmHomeOwnUsers').'</td><td>'.$langs->trans('FarmHomeOwnUsersCount', $homeown).'</td></tr>';
}
if (is_array($homebackup)) {
	print '<tr class="oddeven"><td>'.$langs->trans('FarmHomeSaved').'</td><td>'.$langs->trans('FarmHomeSavedOn', dol_print_date((int) ($homebackup['date'] ?? 0), 'dayhour'), count($homebackup['rows'] ?? array())).'</td></tr>';
}
print '</table></div>';
if ($actionbeforeedit == 'applyfarmhome') {
	print $form->formconfirm($_SERVER['PHP_SELF'], $langs->trans('FarmHomeApply'), $langs->trans('FarmHomeApplyConfirm', count($homewidgets), $homeoff), 'confirm_applyfarmhome', '', 0, 1);
}
if ($actionbeforeedit == 'restorehome') {
	print $form->formconfirm($_SERVER['PHP_SELF'], $langs->trans('FarmHomeRestore'), $langs->trans('FarmHomeRestoreConfirm'), 'confirm_restorehome', '', 0, 1);
}
print '<div class="tabsAction">';
if (is_array($homebackup)) {
	print '<a class="butAction" href="'.dol_escape_htmltag($_SERVER['PHP_SELF'].'?action=restorehome&token='.newToken()).'">'.$langs->trans('FarmHomeRestore').'</a>';
}
print '<a class="butAction" href="'.dol_escape_htmltag($_SERVER['PHP_SELF'].'?action=applyfarmhome&token='.newToken()).'">'.$langs->trans('FarmHomeApply').'</a>';
print '</div>';

// Profile of the dashboard for each user: automatic, or chosen here
print load_fiche_titre($langs->trans('DashProfileUsers'), '', 'user');
print '<div class="opacitymedium marginbottomonly">'.$langs->trans('DashProfileUsersHelp').'</div>';
$dashprofiles = dolifarmDashboardProfiles($langs);
print '<form method="POST" action="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="action" value="setdashprofile">';
print '<div class="div-table-responsive-no-min"><table class="noborder centpercent">';
print '<tr class="liste_titre"><td>'.$langs->trans('User').'</td><td>'.$langs->trans('DashProfile').'</td><td></td></tr>';
foreach (dolifarmDashboardForcedUsers($db) as $dashrow) {
	print '<tr class="oddeven"><td>'.img_picto('', 'user', 'class="pictofixedwidth"').dol_escape_htmltag($dashrow['name'] !== '' ? $dashrow['name'].' ('.$dashrow['login'].')' : $dashrow['login']).'</td>';
	print '<td>'.dol_escape_htmltag($dashprofiles[$dashrow['profile']] ?? $dashrow['profile']).'</td>';
	print '<td class="right"><a class="reposition" href="'.dol_escape_htmltag($_SERVER['PHP_SELF'].'?action=setdashprofile&dashprofile=&dashuserid='.$dashrow['id'].'&token='.newToken()).'">'.$langs->trans('DashProfileBackToAuto').'</a></td></tr>';
}
print '<tr class="oddeven"><td>'.$form->select_dolusers('', 'dashuserid', 1, null, 0, '', '', (string) $conf->entity, 0, 0, '((u.statut:=:1) AND (u.fk_soc:IS:NULL))', 0, '', 'maxwidth300').'</td>';
print '<td><select name="dashprofile" class="flat"><option value="">'.$langs->trans('DashProfileAuto').'</option>';
foreach ($dashprofiles as $code => $label) {
	print '<option value="'.$code.'">'.dol_escape_htmltag($label).'</option>';
}
print '</select></td>';
print '<td class="right"><input type="submit" class="button small" value="'.dol_escape_htmltag($langs->trans('Save')).'"></td></tr>';
print '</table></div></form><br>';



foreach ($myTmpObjects as $myTmpObjectKey => $myTmpObjectArray) {
	if (!empty($myTmpObjectArray['includerefgeneration'])) {
		// Numbering models

		$setupnotempty++;

		print load_fiche_titre($langs->trans("NumberingModules").": ".$myTmpObjectArray['label'], '', '');

		print '<table class="noborder centpercent">';
		print '<tr class="liste_titre">';
		print '<td>'.$langs->trans("Name").'</td>';
		print '<td>'.$langs->trans("Description").'</td>';
		print '<td class="nowrap">'.$langs->trans("Example").'</td>';
		print '<td class="center" width="60">'.$langs->trans("Status").'</td>';
		print '<td class="center" width="16">'.$langs->trans("ShortInfo").'</td>';
		print '</tr>'."\n";

		clearstatcache();

		foreach ($dirmodels as $reldir) {
			$dir = dol_buildpath($reldir."core/modules/".$moduledir);

			if (is_dir($dir)) {
				$handle = opendir($dir);
				if (is_resource($handle)) {
					while (($file = readdir($handle)) !== false) {
						if (strpos($file, 'mod_'.strtolower($myTmpObjectKey).'_') === 0 && substr($file, dol_strlen($file) - 3, 3) == 'php') {
							$file = substr($file, 0, dol_strlen($file) - 4);

							require_once $dir.'/'.$file.'.php';

							$module = new $file($db);
							'@phan-var-force ModeleNumRefMyObject $module';

							// Show modules according to features level
							if ($module->version == 'development' && getDolGlobalInt('MAIN_FEATURES_LEVEL') < 2) {
								continue;
							}
							if ($module->version == 'experimental' && getDolGlobalInt('MAIN_FEATURES_LEVEL') < 1) {
								continue;
							}

							if ($module->isEnabled()) {
								dol_include_once('/'.$moduledir.'/class/'.strtolower($myTmpObjectKey).'.class.php');

								print '<tr class="oddeven"><td>'.$module->getName($langs)."</td><td>\n";
								print $module->info($langs);
								print '</td>';

								// Show example of numbering model
								print '<td class="nowrap">';
								$tmp = $module->getExample();
								if (preg_match('/^Error/', $tmp)) {
									$langs->load("errors");
									print '<div class="error">'.$langs->trans($tmp).'</div>';
								} elseif ($tmp == 'NotConfigured') {
									print $langs->trans($tmp);
								} else {
									print $tmp;
								}
								print '</td>'."\n";

								print '<td class="center">';
								$constforvar = 'DOLIFARM_'.strtoupper($myTmpObjectKey).'_ADDON';
								$defaultifnotset = 'mod_'.$myTmpObjectKey.'_standard'; // Same default as getNextNumRef() of the classes
								$activenumberingmodel = getDolGlobalString($constforvar, $defaultifnotset);
								if ($activenumberingmodel == $file) {
									print img_picto($langs->trans("Activated"), 'switch_on');
								} else {
									print '<a href="'.$_SERVER["PHP_SELF"].'?action=setmod&token='.newToken().'&object='.strtolower($myTmpObjectKey).'&value='.urlencode($file).'">';
									print img_picto($langs->trans("Disabled"), 'switch_off');
									print '</a>';
								}
								print '</td>';

								$className = $myTmpObjectArray['class'];
								$mytmpinstance = new $className($db);
								'@phan-var-force MyObject $mytmpinstance';
								$mytmpinstance->initAsSpecimen();

								// Info
								$htmltooltip = '';
								$htmltooltip .= ''.$langs->trans("Version").': <b>'.$module->getVersion().'</b><br>';

								$nextval = $module->getNextValue($mytmpinstance);
								if ("$nextval" != $langs->trans("NotAvailable")) {  // Keep " on nextval
									$htmltooltip .= ''.$langs->trans("NextValue").': ';
									if ($nextval) {
										if (preg_match('/^Error/', $nextval) || $nextval == 'NotConfigured') {
											$nextval = $langs->trans($nextval);
										}
										$htmltooltip .= $nextval.'<br>';
									} else {
										$htmltooltip .= $langs->trans($module->error).'<br>';
									}
								}

								print '<td class="center">';
								print $form->textwithpicto('', $htmltooltip, 1, 'info');
								print '</td>';

								print "</tr>\n";
							}
						}
					}
					closedir($handle);
				}
			}
		}
		print "</table><br>\n";
	}

	if (!empty($myTmpObjectArray['includedocgeneration'])) {
		/*
		 * Document templates generators
		 */
		$setupnotempty++;
		$type = strtolower($myTmpObjectKey);

		print load_fiche_titre($langs->trans("DocumentModules", $myTmpObjectKey), '', '');

		// Load array def with activated templates
		$def = array();
		// TODO Replace with $def = getListOfModels($db, $type);
		$sql = "SELECT nom";
		$sql .= " FROM ".$db->prefix()."document_model";
		$sql .= " WHERE type = '".$db->escape($type)."'";
		$sql .= " AND entity = ".$conf->entity;
		$resql = $db->query($sql);
		if ($resql) {
			$i = 0;
			$num_rows = $db->num_rows($resql);
			while ($i < $num_rows) {
				$array = $db->fetch_array($resql);
				array_push($def, $array[0]);
				$i++;
			}
		} else {
			dol_print_error($db);
		}

		print '<table class="noborder centpercent">'."\n";
		print '<tr class="liste_titre">'."\n";
		print '<td>'.$langs->trans("Name").'</td>';
		print '<td>'.$langs->trans("Description").'</td>';
		print '<td class="center" width="60">'.$langs->trans("Status")."</td>\n";
		print '<td class="center" width="60">'.$langs->trans("Default")."</td>\n";
		print '<td class="center" width="38">'.$langs->trans("ShortInfo").'</td>';
		print '<td class="center" width="38">'.$langs->trans("Preview").'</td>';
		print "</tr>\n";

		clearstatcache();

		foreach ($dirmodels as $reldir) {
			foreach (array('', '/doc') as $valdir) {
				$realpath = $reldir."core/modules/".$moduledir.$valdir;
				$dir = dol_buildpath($realpath);

				if (is_dir($dir)) {
					$handle = opendir($dir);
					if (is_resource($handle)) {
						$filelist = array();
						while (($file = readdir($handle)) !== false) {
							$filelist[] = $file;
						}
						closedir($handle);
						arsort($filelist);

						foreach ($filelist as $file) {
							if (preg_match('/\.modules\.php$/i', $file) && preg_match('/^(pdf_|doc_)/', $file)) {
								if (file_exists($dir.'/'.$file)) {
									$name = substr($file, 4, dol_strlen($file) - 16);
									$className = substr($file, 0, dol_strlen($file) - 12);

									require_once $dir.'/'.$file;
									$module = new $className($db);
									'@phan-var-force ModelePDFMyObject $module';

									$modulequalified = 1;
									if ($module->version == 'development' && getDolGlobalInt('MAIN_FEATURES_LEVEL') < 2) {
										$modulequalified = 0;
									}
									if ($module->version == 'experimental' && getDolGlobalInt('MAIN_FEATURES_LEVEL') < 1) {
										$modulequalified = 0;
									}

									if ($modulequalified) {
										print '<tr class="oddeven"><td width="100">';
										print(empty($module->name) ? $name : $module->name);
										print "</td><td>\n";
										if (method_exists($module, 'info')) {
											print $module->info($langs);  // @phan-suppress-current-line PhanUndeclaredMethod
										} else {
											print $module->description;
										}
										print '</td>';

										// Active
										if (in_array($name, $def)) {
											print '<td class="center">'."\n";
											print '<a href="'.$_SERVER["PHP_SELF"].'?action=del&token='.newToken().'&value='.urlencode($name).'">';
											print img_picto($langs->trans("Enabled"), 'switch_on');
											print '</a>';
											print '</td>';
										} else {
											print '<td class="center">'."\n";
											print '<a href="'.$_SERVER["PHP_SELF"].'?action=set&token='.newToken().'&value='.urlencode($name).'&scan_dir='.urlencode($module->scandir).'&label='.urlencode($module->name).'">'.img_picto($langs->trans("Disabled"), 'switch_off').'</a>';
											print "</td>";
										}

										// Default
										print '<td class="center">';
										$constforvar = 'DOLIFARM_'.strtoupper($myTmpObjectKey).'_ADDON_PDF';
										if (getDolGlobalString($constforvar) == $name) {
											//print img_picto($langs->trans("Default"), 'on');
											// Even if choice is the default value, we allow to disable it. Replace this with previous line if you need to disable unset
											print '<a href="'.$_SERVER["PHP_SELF"].'?action=unsetdoc&token='.newToken().'&object='.urlencode(strtolower($myTmpObjectKey)).'&value='.urlencode($name).'&scan_dir='.urlencode($module->scandir).'&label='.urlencode($module->name).'&amp;type='.urlencode($type).'" alt="'.$langs->trans("Disable").'">'.img_picto($langs->trans("Enabled"), 'on').'</a>';
										} else {
											print '<a href="'.$_SERVER["PHP_SELF"].'?action=setdoc&token='.newToken().'&object='.urlencode(strtolower($myTmpObjectKey)).'&value='.urlencode($name).'&scan_dir='.urlencode($module->scandir).'&label='.urlencode($module->name).'" alt="'.$langs->trans("Default").'">'.img_picto($langs->trans("Disabled"), 'off').'</a>';
										}
										print '</td>';

										// Info
										$htmltooltip = ''.$langs->trans("Name").': '.$module->name;
										$htmltooltip .= '<br>'.$langs->trans("Type").': '.($module->type ? $module->type : $langs->trans("Unknown"));
										if ($module->type == 'pdf') {
											$htmltooltip .= '<br>'.$langs->trans("Width").'/'.$langs->trans("Height").': '.$module->page_largeur.'/'.$module->page_hauteur;
										}
										$htmltooltip .= '<br>'.$langs->trans("Path").': '.preg_replace('/^\//', '', $realpath).'/'.$file;

										$htmltooltip .= '<br><br><u>'.$langs->trans("FeaturesSupported").':</u>';
										$htmltooltip .= '<br>'.$langs->trans("Logo").': '.yn($module->option_logo, 1, 1);
										$htmltooltip .= '<br>'.$langs->trans("MultiLanguage").': '.yn($module->option_multilang, 1, 1);

										print '<td class="center">';
										print $form->textwithpicto('', $htmltooltip, 1, 'info');
										print '</td>';

										// Preview
										print '<td class="center">';
										if ($module->type == 'pdf') {
											$newname = preg_replace('/_'.preg_quote(strtolower($myTmpObjectKey), '/').'/', '', $name);
											print '<a href="'.$_SERVER["PHP_SELF"].'?action=specimen&module='.urlencode($newname).'&object='.urlencode($myTmpObjectKey).'">'.img_object($langs->trans("Preview"), 'pdf').'</a>';
										} else {
											print img_object($langs->transnoentitiesnoconv("PreviewNotAvailable"), 'generic');
										}
										print '</td>';

										print "</tr>\n";
									}
								}
							}
						}
					}
				}
			}
		}

		print '</table>';
	}
}

if (empty($setupnotempty)) {
	print '<br>'.$langs->trans("NothingToSetup");
}

// Organic control bodies: list of the dictionary, and certificates of third parties with a text not in the list
dol_include_once('/dolifarm/lib/dolifarm_biobody.lib.php');
print '<br>';
print load_fiche_titre($langs->trans('BioBodySetupTitle'), '', '');
print '<div class="opacitymedium">'.$langs->trans('BioBodySetupHelp', count(dolifarmBioBodyList($db)), '<a href="'.DOL_URL_ROOT.'/admin/dict.php?mainmenu=home">'.$langs->trans('DictionarySetup').'</a>').'</div>';
$unmatched = dolifarmBioBodyUnmatched($db);
if (count($unmatched)) {
	$links = array();
	foreach ($unmatched as $socid => $row) {
		$links[] = '<a href="'.DOL_URL_ROOT.'/societe/card.php?socid='.((int) $socid).'">'.dol_escape_htmltag($row['name']).'</a> ("'.dol_escape_htmltag($row['text']).'")';
	}
	print '<div class="warning">'.$langs->trans('BioBodyUnmatched', count($unmatched)).' '.implode(', ', $links).'</div>';
}

// Page end
print dol_get_fiche_end();

llxFooter();
$db->close();
