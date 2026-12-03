<?php
/**
 * Library to manage FontAwesome Icons for DoliFarm Ecosystem
 * File: custom/dolifarm/lib/dolifarm_icons.lib.php
 */

/**
 * Restituisce il codice icona FontAwesome (v5 Free) per un dato oggetto/elemento.
 *
 * @param   string  $element_type   Il nome dell'oggetto (es. 'dolifarmplot', 'audit', 'machine')
 * @param   bool    $full_tag       Se TRUE restituisce il tag HTML <i>, se FALSE solo la stringa 'fa-xxx'
 * @return  string                  Codice icona o tag HTML
 */
function dolifarm_get_fa_icon($element_type, $full_tag = false) {
    
    // Normalizziamo l'input in minuscolo per evitare errori di case-sensitivity
    $key = strtolower($element_type);

    // Mappa Centrale delle Icone
    $icons = array(
        // --- DOLIFARM ---
        'dolifarm'              => 'fa-leaf',            // Modulo DoliFarm
        'dolifarmplot'          => 'fa-map-marked-alt',     // Appezzamenti
        'plot'                  => 'fa-map-marked-alt',     // Alias
        'dolifarmmachine'       => 'fa-tractor',            // Macchinari
        'machine'               => 'fa-tractor',            // Alias
        'dolifarmcrops'         => 'fa-seedling',           // Colture
        'crops'                 => 'fa-seedling',           // Alias
        'dolifarmagrodrug'      => 'fa-flask',              // Fitofarmaci
        'agrodrug'              => 'fa-flask',              // Alias
        'dolifarmfarmdossier'   => 'fa-file-contract',               // Fascicolo Aziendale
        'farmdossier'           => 'fa-file-contract',               // Alias
        'dolifarmestimatecosts' => 'fa-coins',              // Stima Costi
        'estimatecosts'         => 'fa-coins',              // Alias
        'dolifarmlivestock'     => 'fa-paw',                // Consistenza zootecnica
        'livestock'             => 'fa-paw',                // Alias
        'dolifarmbuilding'      => 'fa-warehouse',          // Fabbricati
        'building'              => 'fa-warehouse',          // Alias
        'dolifarmoperator'      => 'fa-user-shield',        // Operatori
        'operator'              => 'fa-user-shield',        // Alias
        'dolifarmfertilizer'    => 'fa-tint',               // Fertilizzanti
        'fertilizer'            => 'fa-tint',               // Alias

        // --- DOLITRACE ---
        'dolitrace'             => 'fa-book-open',          // Modulo DoliTrace (quaderno di campagna)
        'traceability'          => 'fa-route',              // Tracciabilità
        'dolitracetreatment'    => 'fa-spray-can',          // Trattamenti e fertilizzazioni
        'treatment'             => 'fa-spray-can',          // Alias
        'inputs'                => 'fa-boxes',              // Mezzi tecnici
        'organic'               => 'fa-leaf',               // Agricoltura biologica
        'dolitracecropplan'     => 'fa-clipboard-list',     // Piano Colturale
        'cropplan'              => 'fa-clipboard-list',     // Alias
        'dolitraceoperation'    => 'fa-tractor',              // Operazioni
        'operation'             => 'fa-tractor',              // Alias
        'dolitraceharvest'      => 'fa-shopping-basket',    // Raccolto
        'harvest'               => 'fa-shopping-basket',    // Alias

        // --- DOLIAGROPASS ---
        'doliagropass'          => 'fa-tasks',        // Modulo DoliAgroPass
        'doliagropassaudit'     => 'fa-clipboard-check',    // Audit
        'audit'                 => 'fa-clipboard-check',    // Alias
        'doliagropassindicator' => 'fa-chart-line',         // Indicatori
        'indicator'             => 'fa-chart-line',         // Alias

        // --- DEFAULT ---
        'default'               => 'fa-clipboard-check' ,               // Icona di fallback

        // -- DOLIFIELD --
        'dolifield'             => 'fa-satellite-dish',     // Modulo DoliField (sensori e meteo)
        'weather'               => 'fa-cloud-sun',          // Meteo
    );

    // Recupera l'icona o usa il default
    $icon_code = isset($icons[$key]) ? $icons[$key] : $icons['default'];

    // Restituzione
    if ($full_tag) {
        return '<i class="fa ' . $icon_code . '" aria-hidden="true"></i>';
    } else {
        return $icon_code;
    }
}


/**
 * Icon of an entry of the left menu of the suite (top menu "dolifarm"), by its leftmenu code
 *
 * Dolibarr shows the prefix of the entries of level 0 only: the icons of the other levels are added to the title by the
 * hook menuLeftMenuItems (ActionsDolifarm). The icons are the ones of the objects of the entries.
 *
 * @param	string	$leftmenu	Code leftmenu of the entry
 * @return	string				Font Awesome class 'fa-xxx', '' if none
 */
function dolifarm_menu_icon(string $leftmenu): string
{
	$objects = array(
		// Farm dossier (doliFarm)
		'dolifarmfarmdossier' => 'farmdossier',
		'dolifarmplot' => 'plot',
		'dolifarmlivestock' => 'livestock',
		'dolifarmbuilding' => 'building',
		'dolifarmmachine' => 'machine',
		'dolifarminputs' => 'inputs',
		'dolifarmagrodrug' => 'agrodrug',
		'dolifarmfertilizer' => 'fertilizer',
		'dolifarmoperator' => 'operator',
		'dolifarmcrops' => 'crops',
		'dolifarmestimatecosts' => 'estimatecosts',
		// Field notebook (doliTrace)
		'dolitrace' => 'dolitrace',
		'dolitrace_notebook' => 'operation',
		'dolitrace_notebook_register' => 'treatment',
		'dolitrace_notebook_treat' => 'agrodrug',
		'dolitrace_notebook_fert' => 'fertilizer',
		'dolitrace_notebook_other' => 'operation',
		'dolitrace_notebook_harvests' => 'harvest',
		'dolitracecropplan' => 'cropplan',
		'dolitrace_bio' => 'organic',
		'dolitrace_trace' => 'traceability',
		// Field data (doliField)
		'dolifield' => 'dolifield',
		'dolifield_weather' => 'weather',
	);
	$icons = array(
		'dolifarm_start' => 'fa-question-circle',
		'dolitrace_pwa' => 'fa-mobile-alt',
		'dolifarminputs_register' => 'fa-book',
		'dolitrace_notebook_all' => 'fa-list',
		'dolitrace_review' => 'fa-clipboard-check',
		'dolitrace_bioregister' => 'fa-book',
		'dolitrace_bioinspection' => 'fa-search',
		'dolifield_water' => 'fa-water',
		'dolifield_production' => 'fa-chart-bar',
		'dolifield_soil' => 'fa-layer-group',
		'dolifield_energy' => 'fa-solar-panel',
		'dolifield_satellite' => 'fa-satellite',
		'dolifield_videocam' => 'fa-video',
	);
	if (isset($objects[$leftmenu])) {
		return dolifarm_get_fa_icon($objects[$leftmenu]);
	}
	if (isset($icons[$leftmenu])) {
		return $icons[$leftmenu];
	}
	// Lists and creations of the objects (entries "List" and "New")
	if (preg_match('/_list$/', $leftmenu)) {
		return 'fa-list';
	}
	if (preg_match('/_new$/', $leftmenu)) {
		return 'fa-plus-circle';
	}
	return '';
}
