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
 *  \file       lib/dolifarm_i18n.lib.php
 *  \ingroup    dolifarm
 *  \brief      Corrections of the Italian texts and formats of Dolibarr (audit 01 of the dashboard, 01/12/2026)
 *
 *  The language files of Dolibarr are not changed: the corrections are written in the standard function "Traduzioni"
 *  (table llx_overwrite_trans, Setup > Translation), where the administrator can change or delete them. A key that the
 *  administrator has already replaced is left as it is. The same list is proposed to the Dolibarr project (Transifex).
 */

/**
 * Corrections of the Italian texts and formats of Dolibarr
 *
 * @return	array<string,string>	Key => Italian text
 */
function dolifarmTranslationFixes()
{
	return array(
		// Date and time: 24 hours and day/month/year everywhere (the Italian file mixes 11.01, 11:01 and 10/30/2026 10:55:16 AM)
		'FormatHourShort' => '%H:%M',
		'FormatHourSecShort' => '%H:%M:%S',
		'FormatDateHourShort' => '%d/%m/%Y %H:%M',
		'FormatDateHourSecShort' => '%d/%m/%Y %H:%M:%S',
		'FormatDateHourTextShort' => '%d %b %Y %H:%M',
		// Widgets of the Home
		'BoxTitleFunnelOfProspection' => 'Lista delle opportunità',
		'BoxTitleLastCustomerShipments' => 'Spedizioni ai clienti: ultime %s modificate',
		'BoxTitleOldestActionsToDo' => 'Eventi da fare: i %s più vecchi non completati',
		'BoxTitleFutureActions' => 'I prossimi %s eventi',
		'NoRecordedInvoices' => 'Nessuna fattura attiva registrata',
		'NoModifiedSupplierBills' => 'Nessuna fattura fornitore registrata',
		'NoSupplierOrder' => 'Nessun ordine di acquisto registrato',
		'NoRecordedProspects' => 'Nessun cliente potenziale registrato',
		'DolibarrStateBoard' => 'Statistiche',
		'StatusToPay' => 'Da pagare',
		'Progression' => 'Avanzamento',
		'Leads' => 'Opportunità',
		'LeadsOrProjects' => 'Opportunità | Commesse',
		'Opportunities' => 'Opportunità',
		'OpportunityPonderatedAmountDesc' => 'Importo delle opportunità ponderato con la probabilità',
		'OpenedProjectsOpportunities' => 'Opportunità aperte',
		'CurentlyOpenedTasks' => 'Attività aperte',
		'WhichIamLinkedTo' => 'a cui sono collegato',
		'WhichIamLinkedToProject' => 'delle commesse a cui sono collegato',
		// Bills of materials and manufacturing orders (modules BOM and MRP): keys left in English in the Italian file
		'MRPArea' => 'Area produzione',
		'MenuBOM' => 'Distinte base',
		'LatestBOMModified' => 'Ultime %s distinte base modificate',
		'BOMsSetup' => 'Impostazioni del modulo Distinte base',
		'BOMsNumberingModules' => 'Modelli di numerazione delle distinte base',
		'FreeLegalTextOnBOMs' => 'Testo libero sul documento della distinta base',
		'WatermarkOnDraftBOMs' => 'Filigrana sulle distinte base in bozza',
		'ManufacturingEfficiency' => 'Resa di produzione',
		'DeleteBillOfMaterials' => 'Elimina la distinta base',
		'ErrorModifyMoDateStart' => 'La data di inizio deve essere precedente alla data di fine attuale. %s',
		'ErrorObjectMustNotBeFinishedToModifyDateEnd' => 'Per modificare la data di fine, %s non deve essere terminato.',
		'ErrorObjectMustNotBeFinishedToModifyDateStart' => 'Per modificare la data di inizio, %s non deve essere terminato.',
		'BOM_SUB_BOM' => 'Usa distinte base secondarie',
		'UseSearchToSelectBom' => 'Attendere la pressione di un tasto prima di caricare la lista delle distinte base.<br>Migliora le prestazioni con molte distinte base, ma è meno comodo.',
		'ReInitialize' => 'Reinizializza',
		'ReInitializeHelp' => 'Reinizializza le righe da consumare e da produrre (se la distinta base è cambiata e la produzione non è iniziata)',
	);
}

/**
 * Write the corrections in the translations of Dolibarr (Italian), only for the keys not already replaced
 *
 * @param	DoliDB	$db		Database handler
 * @return	int				Number of corrections added, <0 if KO
 */
function dolifarmApplyTranslationFixes($db)
{
	global $conf;

	$added = 0;
	foreach (dolifarmTranslationFixes() as $key => $value) {
		$sql = "SELECT rowid FROM ".$db->prefix()."overwrite_trans WHERE transkey = '".$db->escape($key)."' AND lang = 'it_IT'";
		$sql .= " AND entity IN (0, ".((int) $conf->entity).")";
		$resql = $db->query($sql);
		if (!$resql) {
			return -1;
		}
		if ($db->num_rows($resql)) {
			continue;	// Already replaced by the administrator (or by a previous activation)
		}
		$sql = "INSERT INTO ".$db->prefix()."overwrite_trans (entity, lang, transkey, transvalue)";
		$sql .= " VALUES (".((int) $conf->entity).", 'it_IT', '".$db->escape($key)."', '".$db->escape($value)."')";
		if (!$db->query($sql)) {
			return -1;
		}
		$added++;
	}
	// The replacements are read only when this option is on (Setup > Translation turns it on too)
	if (!getDolGlobalInt('MAIN_ENABLE_OVERWRITE_TRANSLATION')) {
		dolibarr_set_const($db, 'MAIN_ENABLE_OVERWRITE_TRANSLATION', '1', 'chaine', 0, '', $conf->entity);
	}
	return $added;
}
