# CHANGELOG MODULE DOLIFARM FOR [DOLIBARR ERP CRM](https://www.dolibarr.org)

## 1.17.2 (2026-12-16)

- Dashboard, riquadro "Richiede attenzione oggi": ogni riga ha in grassetto il titolo con l'oggetto o il conteggio e sotto il dettaglio intero (va a capo, niente più testo tagliato), la data detta a parole ("Scadenza 31/12/2026 · tra 15 giorni", "superata" in rosso, "Eseguito il ...", "Dal ...") e, con più aziende, l'azienda; niente colonne della data e dell'azienda, riferimento del trattamento non più ripetuto, avvisi del trattamento tutti visibili. Livelli con simboli di forma diversa (triangolo, cerchio con !, matita, ingranaggio) oltre al colore, anche nei conteggi dell'intestazione, che sta su una riga senza "Prossima scadenza" (ripeteva una riga). Testi senza il punto finale, anche nella riga delle aree.
- Menu a sinistra: "Registri BIO" di doliTrace 1.13.1 è una sezione come Fascicoli, Quaderno di campagna e Sensori e meteo; sulle pagine dei registri e delle ispezioni bio si apre lei e non il Quaderno.
- Menu in alto nell'ordine del lavoro dell'azienda: Home, Campo, Lavorazioni, Logistica, Contatti, poi gli altri menu nell'ordine di Dolibarr (i nomi Lavorazioni, Logistica e Contatti sono di doliDesk; un menu che manca viene saltato).
- Classe `dolifarm-btn-neutral` per i link a forma di bottone (Apri, Vedi): grigio chiaro e testo scuro come i bottoni di Dolibarr, invece del viola del tema e del verde dei link della suite (usata da doliTrace 1.13.1).
- Avvisi delle stazioni meteo in errore o senza dati (dashboard e widget Avvisi) solo per gli amministratori: dipendono dai processi pianificati e dalle fonti, gli altri utenti non possono farci niente.

## 1.17.1 (2026-12-16)

- PEC e codice destinatario SDI dei terzi di nuovo anche in doliFarm, senza bisogno di doliDesk (la 1.17.0 li aveva spostati in doliDesk). I campi sono condivisi tra i due moduli (`dolidesk_pec`, `dolidesk_sdi`, nessun dato da spostare) e si vedono se è attivo doliFarm o doliDesk; ognuno dei due li crea all'attivazione. Senza doliDesk, doliFarm controlla il formato di PEC e SDI al salvataggio (scheda, API, import) e scrive il codice SDI in maiuscolo; con doliDesk lo fa doliDesk. I vecchi campi della 1.16 (`dolifarm_pec`, `dolifarm_sdi`) passano nei campi condivisi anche senza doliDesk (`lib/dolifarm_pecsdi.lib.php`). Il pulsante "Compila dalla P.IVA" (VIES) resta in doliDesk.
- Import del fascicolo: la PEC dell'azienda va anche nel campo PEC, se è vuoto.
- Dashboard, riga delle aree: il testo va a capo invece di essere tagliato (sui laptop si leggeva solo lo stato); al posto delle scritte "A posto" / "Qualcosa da fare" un simbolo in basso a destra della scheda, riconoscibile dalla forma oltre che dal colore (spunta, triangolo con !, cerchio con !, trattino); con qualcosa da fare la scheda dice la prima cosa da fare; lo stato resta nel tooltip e per i lettori di schermo.
- Dashboard, zona Oggi: Azioni rapide in una colonna stretta, un'azione per riga; più spazio a "Richiede attenzione oggi".
- Dashboard, vista portafoglio (multiazienda): scelta dell'agente e dell'azienda in una barra sotto l'intestazione, il titolo resta su una riga; nell'elenco delle aziende nome, motivo principale e tecnico vanno a capo invece di essere tagliati; Prossime scadenze e Carico per tecnico stanno nella loro colonna senza scorrimento orizzontale.
- Widget: Attività della campagna con i valori interi; Appezzamenti e Macchine agricole con riferimento, descrizione intera, azienda (solo multiazienda) e stato, senza la data di creazione. Corretto il link alla lista dei widget Fascicoli aziendali attivi, Appezzamenti e Macchine agricole, che portava a una pagina inesistente.
- Widget della dashboard: disattivando il modulo Dolibarr cancella i widget, che non venivano più ricreati (dashboard con le colonne vuote); ora alla prima apertura dopo la riattivazione tornano quelli predefiniti e la disposizione personale di ogni utente riparte da quella predefinita.

**Riattivare doliFarm.**

## 1.17.0 (2026-12-05)

- Grafica come la pagina Contatti di doliDesk (senza dipendere da doliDesk): stile comune in `css/dolifarm.css` per tutte le pagine di doliFarm e doliTrace (schede, tabelle, bottoni, link) e `lib/dolifarm_look.lib.php` (intestazione con bottone verde, riquadro di ricerca e chip). Applicato agli elenchi Appezzamenti e Fascicoli aziendali (ricerca anche per comune, foglio, particella, azienda, P.IVA, CF). Esteso agli elenchi Agrofarmaci, Fabbricati, Colture, Costi standard, Fertilizzanti, Consistenza zootecnica, Macchine, Operatori: la casella di ricerca cerca anche nei dati principali, nell'azienda, nel piano e nel prodotto e dice dove cerca. Gli elenchi con molte colonne scorrono dentro il riquadro invece di allargare la pagina. Colori come variabili (bottoni, link, intestazioni delle tabelle, titoli dei riquadri): con doliDesk si sceglie la palette Verde, Ocra o Terra nelle sue impostazioni. Stessa grafica anche nelle schede Appezzamenti, Macchine e Piani di produzione del fascicolo e nelle pagine di doliField. Dashboard: Azioni rapide al secondo posto, subito dopo "Da attenzionare"; le "Informazioni di supporto" sono widget standard di Dolibarr (area propria della dashboard): ogni utente li toglie, li aggiunge dal menu "Aggiungi widget" (anche Scadenze, Fascicoli, Appezzamenti, Macchine) e li sposta trascinandoli tra le due colonne; i widget mostrano l'azienda scelta. Nuovi widget Programmate nei prossimi 7 giorni, Magazzino e vendite, Attività della campagna, Piani di produzione in corso. Parte alta della dashboard riordinata: lo stato delle aree (Situazione) è una riga sotto l'intestazione dell'azienda, senza il riquadro che ripeteva nome e stato generale e senza il bollino dello stato generale accanto al nome; zona "Oggi" con Richiede attenzione e Azioni rapide affiancate (una sotto l'altra sugli schermi stretti); zone Oggi, Filiera e Informazioni di supporto con lo stesso titolo, la ricerca della tracciabilità nel titolo di Filiera, spazi regolari. **Riattivare doliFarm** (dichiarazione dei widget). Menu in alto "Campo" invece di "CAMPO" (Field, Champ, Campo nelle altre lingue). Configurazione: nuova scheda **Moduli** con i moduli standard di un'istanza doliFarm (4 della suite, 23 di Dolibarr), il loro stato, gli altri moduli attivi fuori standard e il bottone "Attiva i moduli mancanti"; se ne manca qualcuno, avviso nella scheda Impostazioni.

- Scadenze nell'agenda solo per le aziende gestite: in modalità azienda singola i fascicoli, i documenti e gli appezzamenti importati di altre aziende non creano più eventi (quelli già creati si tolgono con "Allinea le scadenze" nelle impostazioni); cambiando modalità o azienda propria, o con "Allinea aziende affiliate", gli eventi si riallineano da soli.

doliDesk 0.1.0 è facoltativo: se si installa, va attivato **prima** di riattivare doliFarm. Senza doliDesk PEC e codice SDI restano nei vecchi campi di doliFarm, con i loro dati, ma senza il pulsante VIES e senza il controllo del formato. Riattivare doliFarm.

- doliDesk (facoltativo): colonna "Prevista" di Scorte e lotti con i raccolti attesi dei piani di produzione e i trattamenti e le operazioni in bozza e il fabbisogno ancora da usare dei piani di doliTrace (hook `dolideskStockForecast`, solo con doliTrace attivo).
- doliDesk (facoltativo): voci "Aziende gestite" (solo multiazienda) e "Contoterzista" sotto "Elenco contatti" del menu di sinistra di doliDesk; il ruolo contoterzista è cercato per nome (`dolifarm_contactrole.php`), così il collegamento funziona su ogni istanza.
- PEC, codice destinatario SDI e pulsante "Compila dalla P.IVA" (VIES) passano al modulo doliDesk (audit 03 CONTATTI, piano doliDesk fase 1). Tolti da doliFarm: `lib/dolifarm_vies.lib.php`, `ajax/vies.php`, gli hook della scheda terzi (contesto `thirdpartycard`), il controllo PEC/SDI nel trigger, le chiavi di lingua di VIES.
- Migrazione (`lib/dolifarm_dolidesk.lib.php`), all'attivazione e all'apertura del setup: con doliDesk attivo i valori di `dolifarm_pec`/`dolifarm_sdi` vanno nei campi `dolidesk_pec`/`dolidesk_sdi` dove sono vuoti; un vecchio campo viene eliminato solo se tutti i suoi valori sono già in doliDesk. Se qualche terzo ha valori diversi, il vecchio campo resta nascosto e il setup ne mostra l'elenco con il pulsante "Tieni i valori di doliDesk".
- Elenco unico dei contatti di doliDesk: ruolo e filtro "Azienda gestita" (hook `dolideskContactRoles`, contesto `dolideskcontactlist`), solo in modalità multiazienda.
- Ruoli del mondo agricolo nell'albero "Ruoli" di doliDesk (Contoterzista, CAA, Organismo di controllo, Trasformatore), aggiunti una sola volta all'attivazione o all'apertura del setup (`DOLIFARM_DOLIDESK_ROLES`): un ruolo eliminato o rinominato dall'amministratore non viene ricreato.
- Tipologia dei prodotti di doliDesk: nella scheda del prodotto i campi della suite che non c'entrano con la tipologia (stato del seme, resa attesa, storia pubblica) restano ripiegati nei dati avanzati.
- Scorte e lotti di doliDesk: stato bio dei lotti (suffisso -BIO/-INCONV, raccolta di doliTrace, magazzino dedicato), nota "Locale dedicato" sui magazzini bio separati, righe di trattamenti e operazioni di doliTrace da regolarizzare con "Registra l'acquisto" e "Rettifica con causale".
- Scheda semplice di doliDesk: riquadro "Azienda agricola" per i terzi con fascicolo o appezzamenti (fascicolo e validità, appezzamenti ed ettari, certificato bio e scadenza, Piani di produzione in corso se doliTrace è attivo) e ruolo "Azienda gestita" nell'intestazione.
- Senza doliDesk i vecchi campi restano con i loro dati e il setup invita a installarlo; doliFarm funziona anche senza doliDesk.

## 1.16.2 (2026-12-03)

Da installare con doliTrace 1.12.1 e doliField 0.4.3. Nessuna riattivazione, nessuna modifica al database.

- Traduzione in spagnolo (`langs/es_ES/dolifarm.lang`), con le stesse chiavi dell'italiano. Nessuna riattivazione.

## 1.16.1 (2026-12-03)

Da installare con doliTrace 1.12.0. Nessuna riattivazione di doliFarm (si riattiva doliTrace), nessuna modifica al database.

- Icone delle nuove voci del menu del quaderno di campagna: Trattamenti, Fertilizzazioni, Altre operazioni.

## 1.16.0 (2026-12-03)

Interfaccia, passi 1-3: menu, fascicolo, mezzi tecnici. Da installare con doliTrace 1.11.0 (doliField 0.4.2 invariato). **Riattivare doliFarm e doliTrace** (menu). Nessuna modifica al database.

Interfaccia, passo 1: menu di sinistra. **Riattivare doliFarm** (voce App di campo).

- **Icone in tutte le voci del menu di sinistra** della suite (fascicolo, quaderno di campagna, sensori e meteo, aiuto), coerenti con gli oggetti: Dolibarr mostra l'icona solo nelle voci di primo livello, le altre la ricevono dall'hook `menuLeftMenuItems` (`dolifarm_menu_icon()` in `lib/dolifarm_icons.lib.php`). Una voce troppo lunga resta sulla sua riga e finisce con "...", il nome intero nel suggerimento.
- Icone nuove: quaderno di campagna `fa-book-open` (la tracciabilità resta `fa-route`), sensori e meteo `fa-satellite-dish` (prima una chiave inglese), mezzi tecnici `fa-boxes`; nuove chiavi `treatment`, `inputs`, `organic`, `traceability`, `weather`.
- "App di campo" diventa una voce principale subito dopo "Aiutami" (prima era una sua sottovoce).

Interfaccia, passo 2: fascicoli aziendali.

- **Importazione del fascicolo in una pagina sua** (`dolifarmfarmdossier_import.php`): scelta del file, anteprima, conferma, poi la pagina dell'esito come prima. L'elenco dei fascicoli non ha più il riquadro in alto: l'importazione è il pulsante accanto al "+". Nella scheda di un fascicolo, colonna di destra, un piccolo riquadro per importare (aggiornare) il fascicolo; "Torna indietro" riporta alla scheda.
- **Modalità singola azienda**: la voce "Fascicolo aziendale" del menu apre direttamente la scheda del fascicolo dell'azienda configurata (l'elenco se non ha ancora un fascicolo).
- I collegamenti "Importa il fascicolo" (pagina CAMPO, piano di produzione) aprono la pagina dell'importazione.
- **PDF del fascicolo** chiamato `fascicolo_<azienda>_<data>.pdf` (nome dell'azienda senza accenti né spazi, data della generazione) invece del riferimento (`test.pdf`). Rigenerato lo stesso giorno sostituisce il file; in giorni diversi i file restano tutti nei documenti. L'email della scheda allega l'ultimo generato. I PDF già generati non cambiano nome.
- Scheda del fascicolo: tolto il riquadro "Oggetti correlati" (collegamenti manuali di Dolibarr, mai usati); nella colonna di destra il nuovo riquadro "Contenuto del fascicolo": appezzamenti (con SAU e superficie condotta), piani di produzione (quanti in corso), macchine, consistenza zootecnica, fabbricati e dati SIAN, ognuno con il numero e il collegamento alla sua scheda. Utile soprattutto sul telefono, dove le schede diventano un menu a tendina senza i numeri.
- Intestazione del fascicolo (in tutte le sue schede): con una sola azienda niente "Torna alla lista" né frecce precedente/successivo. Corretto: in tutte le schede della suite (fascicolo, appezzamento, macchina, consistenza zootecnica, fabbricato, operatore, costi standard e, con doliTrace, piano di produzione, trattamento, operazione, raccolta, ispezione bio) le frecce passano solo tra gli oggetti delle aziende che l'utente può vedere: prima potevano aprire un oggetto di un'altra azienda e dare "Accesso negato". Un unico filtro nell'hook di doliFarm, nessuna riattivazione.
- Corretto: il cestino nel riquadro Documenti delle schede (fascicolo, appezzamento, macchina, fitosanitario, coltura, costi standard) dava "Impossibile rimuovere il file ''": il percorso del file era raddoppiato (difetto del modello di ModuleBuilder).

Interfaccia, passo 3: mezzi tecnici. **Riattivare doliFarm** (menu).

- **Menu:** una sola voce "Mezzi tecnici", con sotto "Operatori abilitati". Tolte le voci "Registro dei mezzi tecnici", "Fitosanitari" e "Fertilizzanti". Il "Registro dei mezzi tecnici" non era un registro (si confondeva con il registro di carico e scarico di doliTrace): era l'elenco dei prodotti con la verifica per il biologico.
- **Schede** Fitosanitari, Fertilizzanti, Corroboranti e Normativa: le prime tre sono gli elenchi standard di Dolibarr (ricerca per colonna, ordinamento, pagine, esportazione, azioni di massa); Corroboranti è l'elenco dei fertilizzanti filtrato. Normativa (fonti e allegati I e II del Reg. UE 2021/1165) solo con il biologico in uso. Le vecchie pagine `dolifarm_inputs.php?tab=...` portano all'elenco giusto.
- **Esito bio:** con il biologico in uso, negli elenchi c'è la colonna "Esito bio" (Ammesso, Da verificare, Non ammesso, con i motivi) e, sopra l'elenco, una casella di spunta per ogni esito: l'elenco si ricarica appena si spunta o si toglie una casella (più esiti insieme; nessuna spuntata: tutti i prodotti); il filtro resta passando di pagina e la crocetta dei filtri lo azzera. Senza biologico non compaiono.
- **Usi in etichetta** nell'elenco dei fitosanitari: numero degli impieghi autorizzati registrati nella scheda Usi del prodotto, con il collegamento; "da inserire" con l'avviso quando mancano (il quaderno confronta ogni trattamento con questi impieghi).
- **Elenco dei fertilizzanti** più stretto: una colonna N-P-K al posto di azoto, fosforo e potassio; "Tipo di fertilizzante" e "Ammesso in biologico" selezionabili ma non mostrati di default. Nei corroboranti niente "Natura del prodotto" né N-P-K. Le colonne scelte da un utente restano le sue.
- **Ricerca nel catalogo del Ministero della Salute** in una pagina propria (`dolifarmagrodrug_catalog.php`), aperta dal pulsante accanto a "+" nell'elenco dei Fitosanitari: per tutte le aziende, bio o no; verifica delle sostanze con l'allegato I solo con il biologico in uso; tabella in 4 colonne (prodotto con n. reg., titolare e attività; sostanze; scadenza con badge; pulsante). Se il catalogo non è mai stato scaricato, avviso (con il collegamento alla configurazione solo per gli amministratori).

## 1.15.1 (2026-12-03)

Meteo per appezzamento (decisione del 03/12/2026: il meteo si riferisce a un appezzamento, non all'azienda). Nessuna riattivazione.

- Tolto il riquadro "Meteo dell'azienda" dalla scheda del fascicolo (1.15.0). Gli avvisi delle previsioni nella dashboard restano.
- **Scheda dell'appezzamento**: riquadro Meteo sotto i dati della colonna destra (adesso, prossimi giorni, prima finestra adatta ai trattamenti, "Dettagli" verso la scheda Meteo).

## 1.15.0 (2026-12-03)

Meteo nella dashboard e nel fascicolo. Da installare con doliTrace 1.10.1 e doliField 0.4.1. Nessuna riattivazione.

- **Avvisi delle previsioni** nel riquadro "Da guardare" della dashboard dell'azienda: trattamenti e fertilizzazioni in bozza o convalidati dei prossimi 3 giorni con previsioni oltre le soglie di doliField (vento, pioggia durante o dopo, temperatura) sugli appezzamenti interessati, con la prima finestra adatta delle 48 ore. Una registrazione senza ora si controlla dalle 7 alle 19. L'avviso non diventa mai la "prossima scadenza" del titolo.
- **Riquadro "Meteo dell'azienda"** nella scheda del fascicolo, a destra dei dati: adesso (misurato dalla stazione o previsione), prossimi giorni (minima, massima, pioggia, vento massimo; giorni nella configurazione di doliField, predefinito 3), prima finestra adatta ai trattamenti, link alla scheda Meteo dell'appezzamento. Solo con doliField attivo e il permesso di lettura.

## 1.14.0 (2026-12-02)

Audit 02, fase 1: nome dell'area CAMPO e linguaggio. Da installare con doliTrace 1.9.0 e doliField 0.3.8. Nessuna riattivazione.

- **Nome dell'area: CAMPO** (audit 02, CAMPO-01, decisione D1): il menu in alto della suite si chiama "CAMPO" (en "FIELD", fr "CHAMP"); il marchio doliFarm resta nel titolo della pagina iniziale ("doliFarm - gestione agricola"). La sezione "Dati di campo" diventa "Sensori e meteo" (riquadri e pagina dopo l'accesso) e il pallino "Campo" della panoramica "Sensori", così "campo" non ha due significati. Nessuna riattivazione: le etichette sono tradotte alla visualizzazione.
- Dashboard e area doliFarm: le bozze di doliTrace mostrano "Bozza n. 16" invece di "(PROV16)".
- Pulsanti "Riapri" di fitosanitari, colture, stime dei costi, fascicoli e macchine e "Torna indietro" dei cartelli QR: prima mostravano le chiavi non tradotte "Re-Open" e "Back".

## 1.13.0 (2026-12-02)

Audit 02 (CAMPO): esito dell'import del fascicolo, biologico solo quando serve, collegamenti alle registrazioni da controllare di doliTrace. Da installare con doliTrace 1.8.0. doliFarm non va riattivato: `DOLIFARM_BIO_IN_USE` è calcolato dalla riattivazione di doliTrace (e dalla configurazione di doliFarm).

- **Biologico solo quando serve** (audit 02, CAMPO-18): se nessuna azienda gestita è biologica (nessun certificato nel soggetto terzo, nessun organismo di controllo nel fascicolo, nessun appezzamento biologico o in conversione), nella scheda dell'appezzamento la sezione "Agricoltura biologica" vuota o convenzionale non compare (resta in modifica e nella scheda "Biologico", per iniziare la conversione), nella scheda del fascicolo non compaiono organismo di controllo e data di adesione vuoti e nella scheda PDF dell'appezzamento non compare "Convenzionale". Nuova opzione "Mostra sempre le funzioni del biologico" nella configurazione, con lo stato attuale. Lo stato è tenuto nella costante `DOLIFARM_BIO_IN_USE`, ricalcolata alla riattivazione, nella configurazione e quando cambiano terzi, fascicoli e appezzamenti; la usano anche i menu di doliTrace.

- **Esito dell'import del fascicolo** (audit 02, CAMPO-13): dopo la conferma dell'import XML si apre una pagina con quanto importato (appezzamenti, piano grafico, macchine...), gli avvisi da verificare, il registro dell'import e i controlli del fascicolo con l'azione da fare: appezzamenti senza disegno (con la ricerca al catasto), in coda o non trovati; usi del suolo senza coltura collegata (per l'amministratore il link al dizionario); piani di produzione mancanti o in bozza; magazzini del fascicolo non indicati. I controlli si aprono anche dalla scheda del fascicolo con il pulsante "Controlli del fascicolo".

- Dashboard, attività programmate: un'operazione senza descrizione mostra l'etichetta del tipo (es. "Sarchiatura") invece del codice (audit 02, CAMPO-04).
- Dashboard, "Da attenzionare": operazioni, raccolte e trattamenti in bozza e trattamenti in bozza da più di 30 giorni aprono la pagina "Registrazioni da controllare" di doliTrace filtrata per tipo e azienda (audit 02, CAMPO-11), quando doliTrace la ha; prima aprivano gli elenchi, per operazioni e raccolte senza il filtro dell'azienda.
- Panoramica PROFESSIONAL: accanto al motivo principale di un'azienda con bozze o trattamenti convalidati con avvisi, un'icona apre le sue registrazioni da controllare.

## 1.12.0 (2026-12-01)

Panoramica PROFESSIONAL: due motivi che prima erano solo nella dashboard di un'azienda. Nessuna riattivazione di doliFarm; per i trattamenti con avvisi serve doliTrace 1.7.0 riattivato.

- **Trattamenti convalidati con avvisi** negli ultimi 60 giorni (patentino scaduto o mancante, controllo funzionale dell'irroratrice scaduto, dosi, intervalli...): azienda **critica**, area QdC (decisione 4 dell'audit 01). Si legge il numero di avvisi salvato alla convalida da doliTrace 1.6.1, senza ricalcolare ogni registrazione; con un doliTrace precedente il motivo non compare.
- **Lotti di raccolta in attesa di trasformazione**: lotti a magazzino nei magazzini del fascicolo da più dei giorni impostati (predefinito 30), di prodotti consumati da una distinta base attiva: azienda da attenzionare, area Filiera. Come nella dashboard dell'azienda; servono MRP, Distinte base e lotti.
- Entrambi compaiono in "Problemi più frequenti" (con il filtro), nella mappa di controllo e nel CSV.

## 1.11.0 (2026-12-01)

Nuova grafica della dashboard, fasi G5–G7 (PROFESSIONAL).

- **G5, navigazione tra le aziende**: nella dashboard di un'azienda il PROFESSIONAL ha in alto una barra con "Panoramica delle aziende", freccia all'azienda precedente e alla successiva, scelta dell'azienda con la posizione ("2 di 3") e l'ordine usato. Le frecce seguono l'elenco della panoramica come l'ultima volta che è stato mostrato, filtri e stato compresi (ricordato nella sessione); se l'azienda non è in quell'elenco, tutte le aziende in ordine di nome. Tolti dalla testata il pulsante "Torna al portafoglio" e la scelta dell'azienda con il filtro per commerciale, che restano nella panoramica.

- **G6, panoramica di tutte le aziende** (PROFESSIONAL senza azienda scelta):
  - titolo "Panoramica delle aziende" con aziende gestite, ettari, campagna, piani in corso e ultima registrazione;
  - indicatori: aziende gestite (ettari, appezzamenti), critiche, da attenzionare, regolari, scadenze entro la soglia (con le scadute), bozze del quaderno, programmate in 7 giorni; un clic filtra l'elenco; barra della distribuzione degli stati;
  - elenco con la **mappa di controllo**: un pallino per area (fascicolo, quaderno, campo, BIO, piani, filiera) col livello peggiore dei suoi motivi, grigio se l'area non è usata; colonne tecnico, scadenza, superficie e ultima attività (le ultime due sugli schermi larghi); nuovo filtro per area;
  - **esportazione CSV** dell'elenco filtrato (tutte le pagine), con tutti i motivi e i livelli per area;
  - riquadri "Problemi più frequenti" (un clic filtra l'elenco per quel problema), "Programmate nei prossimi 7 giorni", "Prossime scadenze" (le prime 6 e "Tutte"), "Carico per tecnico" (aziende, da controllare, bozze, programmate, più "Senza tecnico"; il nome filtra per tecnico);
  - "Filiera di tutte le aziende": la banda della filiera calcolata su tutte le aziende visibili;
  - i motivi del portafoglio hanno un codice di area e di motivo; nuovo motivo "Stazioni meteo con errori o senza dati da più di 3 giorni";
  - nella panoramica non c'è più la "Situazione" a schede (la sostituisce la mappa di controllo) e non si calcola più la situazione di tutte le aziende;
  - prova di carico con 254 aziende: pagina in 1,1–1,6 secondi.
- **G7, rifinitura:**
  - la panoramica si apre sulle **aziende da controllare** (decisione D4), 10 per pagina, con "N regolari nascoste · Mostra tutte"; "Tutti gli stati" mostra tutte le aziende;
  - **Personalizza** ha sezioni proprie per la panoramica (problemi, programmate, scadenze, carico per tecnico, filiera di tutte le aziende, meteo, attività, magazzino e vendite, piani, banche dati): nasconderle non tocca la dashboard dell'azienda, e viceversa;
  - widget della Home "Situazione", "Avvisi" e "Banche dati esterne" e stati delle banche dati nella dashboard: pallino colorato con l'etichetta, come nel resto della nuova grafica, al posto dei badge e delle icone a colori fissi;
  - superficie della panoramica: condotta, altrimenti SAU, altrimenti totale (come nei cartelli degli appezzamenti), così torna con quella del widget "Situazione";
  - nomi lunghi delle aziende su una riga, con il nome completo nel suggerimento.

## 1.10.1 (2026-12-01)

**Riattivazione necessaria** (scrive le traduzioni nuove).

- **Distinte base in italiano**: il core di Dolibarr 24 ha 16 testi di Distinte base e MRP rimasti in inglese nel file italiano, tra cui il menu "Bills of material", "Latest %s Bills of materials modified" e "MRP Area". Ora sono tradotti ("Distinte base", "Ultime %s distinte base modificate", "Area produzione", ...) con le altre correzioni delle traduzioni (Impostazioni > Traduzioni), dove l'amministratore può cambiarli. Le chiavi già sostituite dall'amministratore non vengono toccate.

## 1.10.0 (2026-12-01)

Nuova grafica della dashboard, fasi G1–G4 (`docs/piano_dashboard_grafica.md`). Nessuna riattivazione.

- **G1, testata dell'azienda**: il titolo è il nome dell'azienda con lo stato generale; sotto, CUAA, provincia, campagna, ultima registrazione del quaderno (operazioni, trattamenti e raccolte) e ultimo giorno di dati meteo. Mostra solo i dati che ci sono.
- **G1, "Richiede attenzione oggi"**: nel titolo i conteggi per gravità (urgenti, da attenzionare, da completare) e la prossima scadenza con i giorni che mancano.
- **G2, righe di "Richiede attenzione"**: pallino colorato della gravità al posto delle icone, titolo in grassetto, data attenuata, "Apri" anche sulle righe che avevano solo il collegamento all'oggetto (per esempio le scadenze). Da telefono ogni riga è una scheda: testo su 3 righe al massimo, poi data e azione.
- **G4, informazioni di supporto**: due colonne riempite dall'alto senza spazi vuoti, una sola da telefono. Nuovo riquadro "Programmate nei prossimi 7 giorni": operazioni e trattamenti con data da oggi in avanti, bozze comprese (etichetta "Bozza"), con appezzamento; si può nascondere da Personalizza. "Piani di produzione in corso" con la barra del tempo trascorso tra inizio e fine del piano (decisione D1) al posto del widget con data di creazione e stato. Scorte e vendite, attività della campagna e meteo restano come prima.
- **G3, filiera**: una fascia unica con i passi numerati (Campo, Raccolta, Trasformazione, Magazzino, Ordini, Fatture), numero grande e dettaglio su una riga; il clic in qualsiasi punto del passo apre l'elenco, i collegamenti del dettaglio restano cliccabili; il passo con segnalazioni ha lo sfondo arancio. Ricerca "Tracciabilità" (lotto, codice o riferimento) nella fascia, con doliTrace e il permesso di lettura delle raccolte. Trasformazione compare solo con MRP attivo: tolto l'invito ad attivarlo.
- **G3, azioni rapide**: titolo "Azioni rapide" e pulsanti chiari con icona in una griglia che va a capo, al posto della fila di pulsanti pieni; stesse regole di prima (permessi, moduli attivi, app di campo).
- **G2, situazione dell'azienda**: cinque schede compatte su una riga, cliccabili per intero, con pallino, nome, stato colorato e primo dato; tutti i dati nel suggerimento. Tolte le bordature laterali colorate e la numerazione. Vale anche per il portafoglio.

## 1.9.2 (2026-12-01)

Nuova grafica della dashboard, fase G0 (`docs/piano_dashboard_grafica.md`): base grafica e larghezze. Nessuna riattivazione.

- **Niente più scorrimento orizzontale**: la dashboard restava più larga dello schermo (a 1366 px chiedeva 1065 px su 1005 disponibili, per la tabella delle banche dati esterne con le celle senza a capo e per "Richiede attenzione"). Ora sta nella larghezza della pagina a 1366, 1024 e 390 px, nella vista dell'azienda e nel portafoglio; una tabella più larga scorre dentro il suo riquadro.
- **Richiede attenzione**: colonne fisse, testo lungo accorciato con il testo intero nel suggerimento; da telefono il testo va a capo.
- **Banche dati esterne**: una riga chiusa in fondo con il riepilogo ("tutte aggiornate", "N da controllare", "N non configurate"), aperta da sola quando qualcosa va controllato; i testi della tabella vanno a capo.
- **Testata**: farm, filtri, profilo e Personalizza vanno a capo invece di allargare la pagina; da telefono stanno sotto il titolo. Titoli dei riquadri interi (prima "Stato generale" era tagliato).
- **Stili**: tolti i blocchi di stile dalle librerie e dalla pagina, tutto in `css/dolifarm.css`; nuovi componenti (schede, etichette di stato, pallini, griglie) e colori di stato anche per il tema scuro di Dolibarr.

## 1.9.1 (2026-12-01)

- Widget della Home "Situazione", "Da fare e avvisi" e "Banche dati esterne": aggiunto il testo del collegamento alla dashboard; prima il core di Dolibarr scriveva nel log "Undefined array key subtext" (modules_boxes.php) a ogni apertura della Home. Nessuna riattivazione.

## 1.9.0 (2026-12-01)

Dashboard dell'audit 01 (29/11/2026): profili FARM e PROFESSIONAL, "Richiede attenzione", situazione dell'azienda, filiera con la trasformazione, azioni rapide, portafoglio, Home agricola, personalizzazione, correzioni dell'italiano. Dopo l'aggiornamento **riattivare doliFarm** (correzioni dei testi di Dolibarr). Da installare con doliTrace 1.6.0 e doliField 0.3.6.

Audit 01 della dashboard, fase 1: lingua e formati (DASH-06). Dopo l'aggiornamento **riattivare doliFarm** (correzioni dei testi di Dolibarr).

- **Date e ore di Dolibarr in italiano**: formato a 24 ore con i due punti e giorno/mese/anno ovunque (prima `11.01`, `11:01` e `10/30/2026 10:55:16 AM` sulla stessa pagina). Correzioni di 18 testi italiani di Dolibarr nella Home ("Imbuto di piombo" diventa "Lista delle opportunità", "Nessun comprare ordine registrato", "which I'm linked to"...). Sono scritte all'attivazione nella funzione standard Impostazioni > Traduzione, modificabili dall'amministratore; le chiavi già sostituite dall'amministratore non vengono toccate. Elenco in `lib/dolifarm_i18n.lib.php`.
- **Testi di doliFarm**: maiuscole all'italiana in titoli, menu, permessi e colture ("Nuovo fascicolo aziendale", "Grano duro"); "Produzione prevista per prodotto"; "Banche dati esterne"; "processo pianificato" come nel menu di Dolibarr (prima "lavoro pianificato").
- **Riquadro Banche dati esterne**: date dei codici EPPO in formato italiano; numeri con il separatore delle migliaia (17 710 prodotti).

Audit 01 della dashboard, fase 2: profilo e struttura (DASH-01).

- **Dashboard per profilo**: la pagina doliFarm è la dashboard dell'azienda (FARM) o del portafoglio (PROFESSIONAL), con le sezioni nell'ordine dell'audit: "Richiede attenzione", "Situazione dell'azienda" (o "del portafoglio"), "Informazioni di supporto". Il profilo è automatico (FARM per chi vede una sola azienda, PROFESSIONAL per chi ne vede più di una in modalità multi-azienda) e l'amministratore può sceglierlo per ogni utente in Configurazione > doliFarm, "Profilo della dashboard per utente".
- **Portafoglio**: in PROFESSIONAL le aziende da controllare, le più gravi per prime, sono in cima; aprendo un'azienda si vede la sua dashboard con "Torna al portafoglio", che ritrova i filtri.
- **Pagina dopo l'accesso**: il valore predefinito diventa "Aiutami finché la configurazione non è completa, poi Area doliFarm" (prima "Aiutami"); un valore vuoto o non valido vale come predefinito. Una scelta salvata dall'amministratore non cambia.

Audit 01 della dashboard, fase 3: "Richiede attenzione" e situazione in prima schermata (DASH-02, DASH-03).

- **Richiede attenzione**: un unico elenco in cima, le cose più gravi per prime: scadenze superate o vicine (con il link all'oggetto), anomalie (prodotti revocati in magazzino, scarichi da regolarizzare, bozze del registro oltre i 30 giorni, stazioni meteo), trattamenti convalidati negli ultimi 60 giorni con avvisi (dose, intervallo di sicurezza, patentino...; solo nella vista di un'azienda), bozze di operazioni, trattamenti, raccolte e piani, ispezioni bio da chiudere o con non conformità, configurazione da completare. Si vedono le prime 8 righe (10 nel portafoglio), le altre con "Mostra tutte". Senza nulla: "Niente da fare oggi".
- **Situazione dell'azienda**: cinque voci come nell'audit (Fascicolo aziendale, Quaderno di campagna, Dati di campo, Registri BIO, Piani di produzione) con il semaforo di ciascuna e lo **stato generale**; i riquadri vanno a capo sul telefono. Nuova voce Registri BIO: appezzamenti biologici o in conversione, certificato e scadenza, ultima ispezione e suo esito. Il quaderno conta operazioni, trattamenti e raccolte dell'anno e le loro bozze.
Audit 01 della dashboard, fase 8: chiusura.

- **Ordine delle sezioni** della dashboard dell'azienda come nel documento d'audit: Richiede attenzione (5 righe, le altre con "Mostra tutte"), Situazione dell'azienda, Filiera, Azioni rapide, Informazioni di supporto. Stesso ordine in "Personalizza".
- **Trasformazione nel portafoglio PROFESSIONAL**: per le aziende con ordini di produzione (dell'azienda o nei magazzini del suo fascicolo) i motivi "ordini in corso", "convalidati da più di 30 giorni senza consumi" (da attenzionare) e "senza prodotto finito" (da attenzionare); queste aziende rientrano nel filtro della tipologia "Trasformatore".

Audit 01 della dashboard, fase 5: trasformazione e filiera (DASH-04).

- **Filiera** nella dashboard dell'azienda: Campo → Raccolta → Trasformazione → Magazzino → Ordini → Fatture, una casella per fase con numeri e link (piani in corso, raccolte dell'anno e lotti di raccolta a magazzino, ordini di produzione da avviare, in corso e prodotti nell'anno, prodotti finiti a magazzino e sotto scorta, ordini da evadere, fatture da incassare e scadute). Senza il modulo MRP la casella Trasformazione invita ad attivarlo (link alla pagina dei moduli solo per l'amministratore). Ordini e fatture solo in modalità azienda singola. Si può nascondere con "Personalizza".
- **Segnalazioni della trasformazione** in "Richiede attenzione": ordini di produzione convalidati da più di 30 giorni senza consumi, ordini in corso con materia prima consumata ma senza prodotto finito, lotti di raccolta di prodotti usati in una distinta base a magazzino da più di 30 giorni. I giorni si impostano in Configurazione > doliFarm (`DOLIFARM_DASH_PROCESS_DAYS`).

Audit 01 della dashboard, fase 7: Home di Dolibarr e personalizzazione (DASH-07, DASH-11).

- **Home agricola di Dolibarr** (Configurazione > doliFarm): con un pulsante e una conferma l'amministratore mette nella Home predefinita i widget dell'azienda (situazione, scadenze, piani di produzione in corso, avvisi, meteo) e pochi widget di gestione (eventi da fare, scorte, fatture non pagate, ordini clienti). Gli altri widget restano disponibili in Impostazioni > Widget; gli utenti con una Home personale non vengono toccati. La Home precedente viene salvata e si ripristina con "Ripristina la Home precedente". Non si applica mai da sola.
- I widget Fascicoli attivi, Appezzamenti, Macchine e Piani di produzione in corso, quando non hanno dati, mostrano una riga breve invece di una tabella vuota.
- **Personalizza** nella dashboard: ogni utente può nascondere le sezioni che non usa (azioni rapide, attenzione, situazione, meteo, attività, magazzino e vendite, piani, banche dati esterne); "Dashboard standard" le rimostra tutte.

Audit 01 della dashboard, fase 4: azioni rapide e informazioni di supporto (DASH-08, DASH-09).

- **Azioni rapide** sotto il titolo della dashboard dell'azienda: operazione di campo, trattamento (con l'azienda già scelta), raccolta, trasformazione (ordine di produzione, se il modulo MRP è attivo), carico/scarico di magazzino, ordine cliente, fattura, app di campo. Si vedono solo quelle permesse all'utente e con il modulo attivo.
- **Informazioni di supporto**: meteo delle prossime 48 ore sugli appezzamenti dell'azienda (doliField), riquadro "Magazzino e vendite" con i prodotti sotto la scorta minima nei magazzini del fascicolo e, solo in modalità azienda singola, ordini da evadere, fatture da incassare e scadute; il riquadro non compare quando non c'è nulla.

Audit 01 della dashboard, fase 6: portafoglio PROFESSIONAL (DASH-05, DASH-10).

- **Sintesi del portafoglio**: aziende gestite, regolari, da attenzionare, critiche; un clic filtra l'elenco.
- **Aziende da controllare**: le critiche per prime, con motivo (gli altri nel suggerimento "+n"), tecnico (commerciale del terzo), provincia, scadenze e la prossima data, anomalie, bozze, ultima attività; 25 per pagina. Un clic apre la dashboard dell'azienda, "Torna al portafoglio" ritrova filtri e pagina.
- **Regole**: critica con qualcosa di scaduto (fascicolo, certificato bio, patentino, controlli delle macchine...), scarichi da regolarizzare, prodotti revocati in magazzino, trattamenti in bozza da più di 30 giorni; da attenzionare con scadenze entro 30 giorni, bozze più vecchie di 7 giorni, piani in corso senza registrazioni da 30 giorni, nessun fascicolo, azienda biologica senza certificato, ispezioni bio da chiudere o con non conformità. Le soglie si cambiano in Configurazione > doliFarm. Il calcolo usa una query per regola raggruppata per azienda: il tempo non cresce con il numero delle aziende.
- **Bozze vecchie**: contano dalla data di creazione; per operazioni e raccolte registrate prima di questa versione, che non l'hanno, dall'ultima modifica.
- **Filtri**: azienda, tecnico (commerciale), provincia, stato, tipo (aziende agricole, biologiche, trasformatori), con scadenze entro la soglia.
- Nel portafoglio non c'è più l'elenco unico "Richiede attenzione" né la tabella per azienda della fase 3, che faceva molte query per ogni azienda: le aziende da controllare ne prendono il posto.

## 1.8.0 (2026-12-01)

Ricerca automatica del poligono degli appezzamenti nel catasto (richiesta del 30/11/2026). Dopo l'aggiornamento **riattivare doliFarm** (nuova tabella dei fogli, nuove colonne, nuovo lavoro pianificato).

- **Recupera geometrie dal catasto**: pulsante nella tab Terreni del fascicolo (tutti gli appezzamenti senza disegno con comune, foglio e particella) e nella scheda dell'appezzamento. Gli appezzamenti vanno in coda; il lavoro pianificato "doliFarm - Poligoni dal catasto" (ogni 5 minuti, attivo) li elabora in background, con una pausa di 1 secondo tra le richieste al servizio pubblico dell'Agenzia delle Entrate.
- **Come funziona**: il servizio non cerca per comune, foglio e particella, solo per riquadri. I fogli di un comune si leggono una volta sola, a riquadri dal centro del comune finché i riquadri vicini hanno fogli del comune, e restano nella nuova tabella `llx_dolifarm_cadastral_sheet`; poi si leggono le particelle del foglio a riquadri, fermandosi quando sono trovate quelle cercate. Prove: Caltagirone 64 richieste (3 minuti), Noto 83 richieste (3 minuti e mezzo); con i fogli già letti bastano poche richieste.
- **Esito sull'appezzamento**: nuovi campi "Poligono dal catasto" (In coda, Trovato, Non trovato, Da scegliere, Errore) ed "Esito della ricerca nel catasto"; colonna Disegno nella tab Terreni. Il disegno è scritto solo se l'appezzamento non ne ha uno; si compilano anche posizione e riferimento catastale nazionale (se vuoto); le superfici del fascicolo non cambiano. Avvisi: superficie catastale del fascicolo diversa di oltre il 20% da quella del poligono (particella sbagliata?), conduzione parziale (il poligono è l'intera particella). Particella in più allegati dello stesso foglio: "Da scegliere".
- **Importazione del fascicolo**: le particelle senza disegno vanno in coda da sole.
- Richieste al WFS: le virgole del riquadro non sono più codificate e, quando il servizio rifiuta un riquadro ("Richiesta non valida", dipende dal testo delle coordinate), si riprova con il riquadro allargato di pochi milionesimi di grado.

## 1.7.4 (2026-11-30)

Dai test del 28/11/2026 (fase 8). Dopo l'aggiornamento **riattivare doliFarm** (nuova colonna delle macchine).

- **Macchina nel fascicolo**: nuovo campo "Nel fascicolo aziendale" (sì/no) della macchina, con l'aiuto; l'importazione del fascicolo lo imposta a sì per i mezzi del fascicolo, si può cambiare a mano. Colonna e filtro nella lista delle macchine, colonna nella tab Macchine del fascicolo. Le macchine già presenti restano a no fino alla prossima importazione del fascicolo; quelle dei dati demo sono nel fascicolo.

## 1.7.3 (2026-11-30)

Catasto e mappa, dai test del 28/11/2026 (fase 7, decisioni del 30/11/2026). Dopo l'aggiornamento **riattivare doliFarm** (posizione dei comuni nel dizionario).

- **Cerca la particella sulla mappa**: su un appezzamento senza disegno (per esempio importato dal fascicolo) il pulsante porta la mappa al comune dei dati catastali, con il catasto acceso, e chiede di cliccare la particella indicata. Il punto di partenza è un appezzamento disegnato della stessa azienda nel comune (zoom maggiore se è dello stesso foglio); se non c'è, il centro del comune, chiesto una volta a OpenStreetMap Nominatim (solo il nome del comune) e poi tenuto nel dizionario. Con un disegno il pulsante legge, come prima, la particella al suo centro.
- **Poligono dal catasto**: nel riquadro della particella cliccata, "Compila i dati catastali e il disegno" scarica dal WFS dell'Agenzia delle Entrate il poligono della particella e lo usa come disegno dell'appezzamento (coordinate e superficie grafica comprese). Con un disegno già presente i pulsanti sono due: solo i dati catastali, oppure sostituire il disegno con la particella. Se la particella cliccata non è quella della scheda (foglio e particella del fascicolo, anche con gli zeri iniziali) il riquadro lo segnala.
- Superficie grafica calcolata anche per poligoni con buchi o in più parti.
- Comuni omonimi: con la provincia tra parentesi (es. "CASTRO (LE)") si sceglie quello giusto.
- Il WFS dell'Agenzia non accetta ricerche per comune, foglio e particella (solo riquadri piccoli): per questo la ricerca resta guidata dal clic. Servono gli accessi HTTPS a `wms.cartografia.agenziaentrate.gov.it`, `wfs.cartografia.agenziaentrate.gov.it` e `nominatim.openstreetmap.org`.

## 1.7.2 (2026-11-30)

Terzi, dai test del 28/11/2026 (fase 6). Dopo l'aggiornamento **riattivare doliFarm** (nuovi campi extra e nuovo contesto degli hook).

- **PEC e codice destinatario SDI**: nuovi campi extra del terzo, perché Dolibarr 24 non ha campi propri per la fattura elettronica italiana. Il codice SDI si salva in maiuscolo senza spazi e deve avere 7 caratteri, lettere e cifre (6 per la pubblica amministrazione); la PEC deve essere un indirizzo valido. Un valore errato annulla il salvataggio, anche da API e importazioni.
- **Compila dalla P.IVA**: nella creazione e nella modifica del terzo, accanto alla partita IVA, un pulsante chiede al servizio VIES della Commissione europea nome e indirizzo registrati e compila i campi vuoti: ragione sociale, indirizzo, CAP, città e provincia. Si accetta la P.IVA con il codice del paese o, senza, quello del paese scelto. Se VIES non restituisce i dati (succede per alcune P.IVA, e per tutte quelle tedesche) lo dice. Serve l'accesso HTTPS del server a `ec.europa.eu`.

## 1.7.1 (2026-11-30)

Correzioni dai test del 28/11/2026 (fase 1). Dopo l'aggiornamento **riattivare doliFarm** (nuovo JavaScript).

- Il "+" accanto ai campi collegati (appezzamento, prodotto, operatore, terzo...) non fa più perdere i dati già scritti nella scheda: dopo la creazione si torna alla scheda con i valori inseriti e il nuovo elemento già scelto nel campo (`js/dolifarm_newlink.js`). Il nuovo elemento riceve l'azienda della scheda.
- Nelle schede i riferimenti agli altri elementi mostrano anche l'etichetta (per esempio "APPEZ2610-0001 - Campo Nord"), e le liste a tendina di appezzamenti, macchine, colture, agrofarmaci mostrano codice ed etichetta.
- Stato di agrofarmaci, colture e macchine non più modificabile nella scheda e tradotto nelle liste.

## 1.7.0 (2026-11-24)

Dashboard dell'area doliFarm. Dopo l'aggiornamento **riattivare doliFarm** (nuovi widget).

- L'area doliFarm (`dolifarmindex.php`, la pagina del top menu) diventa una dashboard, con un'azienda sola o con più aziende. In multi-azienda si sceglie l'ambito, **tutte le aziende** o **una azienda** (e il filtro commerciale); tutti i riquadri si calcolano sull'ambito e con le sole aziende che l'utente vede.
- **Situazione**: tre blocchi nell'ordine del lavoro, Fascicolo aziendale, Quaderno di campagna (doliTrace), Dati di campo (doliField), con il badge di stato (a posto, qualcosa da fare, da iniziare, non disponibile) e i numeri principali.
- **Da configurare** (solo se c'è qualcosa): passi obbligatori di Aiutami non fatti, aziende senza fascicolo, fascicoli senza magazzini, usi del suolo senza coltura (link ai dizionari solo per l'amministratore), appezzamenti senza meteo.
- **Avvisi**, dal più grave: agrofarmaci revocati o in revoca ancora nel magazzino dei mezzi tecnici, trattamenti e operazioni con lo scarico di magazzino da regolarizzare, trattamenti in bozza da più di 30 giorni, stazioni meteo in errore o senza dati da 3 giorni.
- **Scadenze**: il widget esistente, filtrato sull'azienda scelta.
- **Attività della campagna**: piani senza avvio o in bozza, operazioni del mese e dell'anno, trattamenti in bozza e convalidati, raccolte dell'anno; con un'azienda anche le ultime registrazioni.
- **Aziende** (ambito "tutte"): una riga per azienda con i tre badge, avvisi e scadenze, prima quelle con problemi; il nome restringe l'ambito.
- **Basi di dati esterne**: catalogo fitosanitari, codici EPPO, meteo rilevato e previsioni, con la data dei dati, l'ultima e la prossima esecuzione del lavoro pianificato e lo stato (aggiornato, in ritardo, errore, non configurato). Visibile a tutti; i link al setup e ai lavori pianificati solo per l'amministratore.
- Tolti dall'area i widget doppioni (totali di fascicoli, appezzamenti, macchine); restano monitoraggio dei piani e prodotti pianificati.
- Nuovi widget per la Home di Dolibarr: **Situazione delle aziende** e **Avvisi delle aziende** (aggiunti alla Home all'attivazione), **Basi di dati esterne** (da aggiungere a mano).
- Setup, nuova opzione "Pagina che si apre dopo l'accesso": Aiutami (come prima, predefinita), Area doliFarm, oppure Aiutami finché la configurazione non è completa e poi Area doliFarm.
- Sull'area doliFarm e su Aiutami le tre sezioni del menu a sinistra sono chiuse.

## 1.6.1 (2026-11-24)

Menu della suite. Dopo l'aggiornamento **riattivare doliFarm, doliTrace e doliField** (menu, hook e JavaScript del modulo).

- Un solo top menu, **doliFarm** (chiave `DolifarmTopMenu`), subito dopo Home (`js/dolifarm_menu.js`): doliTrace e doliField non hanno più un top menu.
- Menu a sinistra uguale in tutta la suite, nell'ordine del lavoro: **Fascicolo aziendale** (appezzamenti, allevamenti, fabbricati, macchine, mezzi tecnici, colture, stime dei costi), **Quaderno di campagna** (doliTrace), **Dati di campo** (doliField), poi Aiutami. Si apre solo la sezione della pagina corrente (hook `menuLeftMenuItems`).

## 1.6.0 (2026-11-24)

Importazione del fascicolo aziendale. Dopo l'aggiornamento **riattivare doliFarm** (nuove tabelle e dizionario "Usi del suolo AGEA").

- Nuovo formato XML del fascicolo (`schema/fascicolo-1.0.xsd`, namespace `urn:dolifarm:fascicolo:1`) basato sulla scheda di validazione AGEA (IO 122/2025) e sull'allegato 3 della circolare 2024; esempio con dati inventati in `schema/esempio_fascicolo.xml`. Il vecchio formato (Soggetto/DatiFascicolo/Terreni) non è più letto.
- Importatore riscritto: file validato contro lo schema, controllo di CUAA e partita IVA, anteprima senza salvataggio e poi conferma. Importa azienda (nuova azienda affiliata), rappresentante legale, CAA e operatore, organismo bio, fascicolo, particelle (titolo di conduzione AGEA, superfici, ZVN e Natura 2000, SAU dal piano di coltivazione), fabbricati, allevamenti, macchine, conto bancario.
- Reimportare lo stesso fascicolo o quello dell'anno dopo aggiorna i dati senza duplicarli; gli appezzamenti assenti dal fascicolo non vengono cancellati ma segnalati.
- Importazione anche dal **PDF della scheda di validazione** stampata dal SIAN: estrazione del testo senza librerie esterne (`DoliFarmPdfText`) e lettore della stampa (`DoliFarmFascicoloPdfReader`) che restituisce la stessa struttura del lettore XML. Dal PDF non si leggono i codici di conduzione (solo la descrizione), il codice fiscale dei proprietari e le sezioni senza un esempio (mezzi di produzione, manodopera, vincoli aziendali, titoli, albi: segnalate nell'anteprima). Una scansione senza testo non è leggibile.
- **Piano di coltivazione grafico** (isole, appezzamenti e coltivazioni) salvato nel fascicolo e mostrato nel nuovo tab "Dati SIAN"; a ogni importazione le righe della campagna sono sostituite.
- **Documenti del fascicolo cartaceo** (documento d'identità, CCIAA, visura...) con decorrenza e scadenza, nel tab "Dati SIAN"; la scadenza entra nel widget e nel riepilogo delle scadenze e nell'agenda.
- **Piani di produzione in bozza** di doliTrace dalle coltivazioni per particella: uno per appezzamento e coltura della campagna, mai due volte. Serve il collegamento uso del suolo AGEA → coltura nel nuovo dizionario "Usi del suolo AGEA", che si riempie da solo con i codici letti; gli usi non collegati sono segnalati.
- Allevamenti riconosciuti per codice BDN e data di inizio (l'indirizzo è stampato in modo diverso nel PDF e nell'XML).

## 1.5.14 (2026-11-18)

- Filtro dei campi collegati all'azienda (`dolifarmPrintThirdpartyFilter`) anche su un campo padre diverso dall'azienda (es. appezzamenti del fascicolo scelto), usato da doliTrace 1.5.9.

## 1.5.13 (2026-11-18)

Icona del menu. Dopo l'aggiornamento non serve riattivare il modulo: ricaricare la pagina con Ctrl+F5 (foglio di stile).

- Correzione: "App di campo", sotto "Aiutami" nel menu a sinistra, ha di nuovo l'icona del telefono (Dolibarr mostra l'icona solo per le voci principali: ora la aggiunge il foglio di stile).

## 1.5.12 (2026-11-18)

Menu. Dopo l'aggiornamento **riattivare doliFarm, doliTrace e doliField** (menu).

- Correzione: la voce "App di campo" non compariva sotto "Aiutami" (Dolibarr cerca la voce madre solo tra quelle con posizione più bassa).

## 1.5.11 (2026-11-18)

Menu della suite. Dopo l'aggiornamento **riattivare doliFarm, doliTrace e doliField** (menu) e ricaricare la pagina con Ctrl+F5 (foglio di stile).

- "Aiutami" e "App di campo" sono una sola sezione in fondo al menu a sinistra di doliFarm, doliTrace e doliField, dopo un separatore: "App di campo" è sotto "Aiutami". Gli utenti esterni non vedono più "App di campo" nel menu (la pagina Aiutami è solo per gli utenti interni).

## 1.5.10 (2026-11-18)

Menu della suite. Dopo l'aggiornamento **riattivare doliFarm, doliTrace e doliField** (menu) e ricaricare la pagina con Ctrl+F5 (foglio di stile).

- Top menu nell'ordine Fascicoli, QdC, Campo (posizioni 1001, 1002, 1003).
- "Primi passi" si chiama **Aiutami** ed è, con "App di campo", in fondo al menu a sinistra di doliFarm, doliTrace e doliField, dopo un separatore.

## 1.5.9 (2026-11-18)

Help per ruolo. Dopo l'aggiornamento non serve riattivare il modulo.

- Help in linea separato per ruolo: chi non è amministratore non vede le indicazioni di amministrazione (setup, dizionari, lavori pianificati); dove non può risolvere da solo il testo dice di chiedere all'amministratore. Nuova funzione `dolifarmHelpKey()` (`lib/dolifarm_help.lib.php`) usata da tutta la suite: chiave `<testo>` per gli utenti, `<testo>Admin` per gli amministratori.
- Testi separati: organismo di controllo bio, nessuna azienda configurata o gestita, azienda non gestita, agrofarmaco non nel catalogo; il riferimento automatico non cita più il setup.

## 1.5.8 (2026-11-18)

Cartelli QR degli appezzamenti. Dopo l'aggiornamento non serve riattivare il modulo.

- Cartelli QR degli appezzamenti (punto 22, prima parte della PWA di campo): pulsante "Cartello QR" nella scheda dell'appezzamento e azione di massa "Stampa i cartelli QR" nella lista. Formati: cartello A5 o A4 (uno per pagina) ed etichette A4 (2 x 4, 2 x 5, 3 x 8), con copie per appezzamento ed etichette già usate. Sul cartello: nome, riferimento, comune con foglio e particella, superficie, azienda, coltura in corso (piano di produzione di doliTrace) e il QR con l'indirizzo della scheda dell'appezzamento, che non è pubblico.

## 1.5.7 (2026-11-17)

Correzioni trovate nei test di accettazione sul Docker. Dopo l'aggiornamento non serve riattivare il modulo.

- Elenco degli appezzamenti: la ricerca "in tutti i campi" cerca anche in riferimento e titolo (prima solo nella particella SIGC).
- Visibilità per commerciale: nei moduli di creazione e modifica (fascicolo, appezzamento, macchina, fabbricato, allevamento, operatore, stima, registrazione, ispezione) il menu dell'azienda e il filtro delle liste propongono solo le aziende gestite che l'utente vede; prima comparivano tutte le aziende gestite, anche se il salvataggio veniva poi rifiutato.
- Documento del fascicolo (PDF): un campo a elenco non compilato (es. "Tipo di atto") non compare più con il valore 0.

## 1.5.6 (2026-11-06)

Correzioni dei dati demo su un'istanza che ha già dei dati. Dopo l'aggiornamento non serve riattivare il modulo.

- Fitosanitari: se c'è già un agrofarmaco con lo stesso riferimento ma un altro numero di registrazione, o non attivo, la demo crea il suo (DEMO-AGRO-IT-...) invece di riusarlo; prima l'import dei trattamenti cercava il numero nel catalogo del Ministero e dava errore se il catalogo non era sincronizzato.
- Ispezioni bio: ritrovate per azienda e giorno (il riferimento ISP-anno-nnn lo dà la classe), quindi un rilancio non le duplica più.
- Rilancio dopo un caricamento interrotto: se mancano trattamenti, l'ispezione chiusa dell'azienda viene riaperta con il motivo e richiusa alla fine, invece degli errori "dati congelati".
- Olive al frantoio alla fine di ogni annata: niente più avvisi di lotti con stato bio diverso nel magazzino dei prodotti.
- Pagina Dati demo: gli errori elencati a parte sopra il registro.

## 1.5.5 (2026-11-06)

Dati demo della suite, anche dal setup. Dopo l'aggiornamento non serve riattivare il modulo. Con doliTrace 1.3.2.

- Dati demo della suite: `scripts/demo_data.php` crea due aziende siciliane (agrumi e olivo bio sull'Etna, olivo, vite e seminativi nel Belice), un frantoio e tre annate (2024-2026) con le classi dei moduli: fascicoli, appezzamenti con periodi bio, mezzi, operatori, fitosanitari e concimi con acquisti e lotti, piani di produzione, operazioni, trattamenti importati e convalidati (magazzino e registro), raccolte con lotti, conferimento al frantoio e olio, ispezioni bio, costi standard, punti meteo di doliField. Solo per un'istanza demo (`php scripts/demo_data.php <login admin> --demo`), si può rilanciare senza doppioni.
- Acquisti della demo come ordini fornitore (fornitore di sementi bio certificato e fornitore di mezzi tecnici) ricevuti con il lotto alla data di consegna; le semine scaricano il seme (doliTrace 1.3.2), quindi acquisto, carico e scarico del seme compaiono nei registri bio.
- Scheda "Dati demo" nel setup di doliFarm, solo per gli amministratori e solo con la costante `DOLIFARM_DEMO_TOOLS` a 1 (istanza demo): mostra cosa c'è nell'istanza, chiede conferma e carica gli stessi dati dello script, con il registro del caricamento. La classe `DoliFarmDemo` (`class/dolifarmdemo.class.php`) è usata da entrambi.

## 1.5.4

Primi passi come guida. Dopo l'aggiornamento riattivare il modulo (menu e hook) e ricaricare la pagina con Ctrl+F5 (foglio di stile).

- Menu "Primi passi" in fondo al menu a sinistra, dopo un separatore, con l'icona dell'aiuto.
- La pagina Primi passi si apre dopo ogni accesso per gli utenti interni che vedono i fascicoli; con la casella "Apri questa pagina a ogni accesso" ogni utente può spegnerla (si riapre dal menu) e riaccenderla.
- Tolti i metodi di esempio di ModuleBuilder dalla classe degli hook.

## 1.5.3

Menu al singolare con una sola azienda. Dopo l'aggiornamento aprire una volta Configurazione di doliFarm (o riattivare il modulo) per aggiornare i titoli del menu.

- Gestione di una sola azienda: menu in alto "Fascicolo" e voce "Fascicolo aziendale"; con più aziende "Fascicoli" e "Fascicoli aziendali". I titoli si aggiornano al cambio di modalità.

## 1.5.2

Correzione. Non serve riattivare il modulo.

- Configurazione, riga "Aziende gestite": il conteggio degli oggetti nascosti cercava i costi standard in una tabella inesistente (errore nel log a ogni apertura della pagina).
- Modello di numerazione avanzato dei costi standard: usava la stessa tabella inesistente.

## 1.5.1

Correzione della gestione di una o più aziende. Dopo l'aggiornamento non serve riattivare il modulo (nessuna modifica al database); con più aziende controllare in Configurazione la riga "Aziende gestite".

- Modalità azienda singola: l'azienda (obbligatoria, scelta tra le aziende agricole) è sempre e solo quella in tutte le schermate, anche nei filtri di export, import, registri bio e ispezioni; senza azienda configurata nessun oggetto è gestito e le pagine lo segnalano. Il cambio di modalità ricarica la configurazione; con più aziende, pulsante per creare fascicolo e magazzini delle aziende affiliate prima del cambio. Primi passi, widget e home di doliTrace contano solo le aziende gestite.

## 1.5.0

Aziende gestite, catalogo dei fitosanitari nei trattamenti, costi standard delle operazioni, organismi di controllo bio e traduzioni complete. È la versione richiesta da doliTrace 1.3.0: aggiornare doliFarm prima di doliTrace. Dopo l'aggiornamento disattivare e riattivare il modulo: all'attivazione si aggiungono colonne (nome locale delle colture, tariffe dei costi standard), dizionari (organismi di controllo bio) e tipi di soggetto terzo (Trasformatore), e cambiano i menu. Requisito minimo PHP 8.2 e Dolibarr 23; provato su PHP 8.4, MySQL 8.4 e Dolibarr 24.0.2.

### Aziende gestite
- Multi-azienda: sono gestiti i soggetti terzi di tipo "Azienda agricola" o "Trasformatore" con il flag "Azienda affiliata"; azienda singola: quella della configurazione, fissa in tutte le schede. Gli oggetti di altri soggetti terzi sono nascosti in elenchi, registri e widget e non si salvano; la configurazione mostra le aziende gestite e gli oggetti nascosti.
- Tab "Azienda agricola" sul soggetto terzo: fascicolo corrente, terreni con riepiloghi per titolo di conduzione e stato bio, macchine, fabbricati, allevamenti, scadenze; con doliTrace piani, raccolte, operazioni, trattamenti e ispezioni.
- Tipo "Trasformatore": soggetto gestito senza fascicolo, con magazzini propri e certificazione bio; flag "Trasforma i propri prodotti" per le aziende agricole.

### Fascicolo e appezzamenti
- Documento PDF del fascicolo (modello "Fascicolo"): azienda, dati del fascicolo, terreni con totali e riepiloghi, macchine, fabbricati, allevamenti, piani di produzione.
- Stessa intestazione in tutti i tab del fascicolo (azienda con CUAA, organismo pagatore, validità).
- Appezzamento: tab "Storico piani di produzione" con colture, operazioni, trattamenti, azoto e rame per ettaro, resa e avviso di rotazione, CSV; i periodi bio rispettano i registri congelati da un'ispezione.
- Un solo termine: "Piano di produzione" / "Production plan" / "Plan de production".

### Mezzi tecnici e colture
- Menu "Mezzi tecnici": registro, fitosanitari, fertilizzanti, operatori abilitati.
- Fitosanitari dal catalogo del Ministero della Salute: la ricerca trova anche i prodotti autorizzati non ancora in anagrafica e la scelta crea l'agrofarmaco con il prodotto di magazzino; sincronizzazione settimanale attivata una volta all'attivazione.
- Prodotti ammessi in biologico in evidenza nelle ricerche (Ammessi, Da verificare, Non ammessi).
- Fertilizzanti: link alla consultazione del registro sul SIAN (il registro non è scaricabile).
- Organismi di controllo bio da dizionario (21 organismi autorizzati); il campo del soggetto terzo diventa un elenco, con migrazione dei testi esistenti.
- Colture: nome comune tradotto, nuovo campo "Nome locale", tipologia e unità di impianto da elenco.
- Pagina EPPO in tre passi (import del file, aggiornamento dall'API, lavoro settimanale) con stato e avviso se il cron non gira; elenco e sostituzione dei codici disattivati in uso; la lettura SIAN propone il codice sostitutivo.

### Costi
- Costi standard delle operazioni per ettaro (manodopera, macchine, servizi), per tipo di operazione, facoltativamente per azienda e con data di validità: base del calcolo dei costi delle operazioni e del preventivo dei piani in doliTrace.

### Altro
- Traduzioni italiane, inglesi e francesi complete (etichette, messaggi, guide); nome e descrizione del modulo.
- Numerazione: data di oggi quando l'oggetto non ha data di creazione.
- Ricerca generale riattivata in tutti gli elenchi.

## 1.4.0

Produzione biologica, mezzi tecnici e dati AGEA del quaderno di campagna. È la versione richiesta da doliTrace 1.2.0: aggiornare doliFarm prima di doliTrace. Dopo l'aggiornamento disattivare e riattivare il modulo (tabelle, colonne, dizionari, extrafield e menu nuovi). Requisito minimo PHP 8.2 e Dolibarr 23; provato su PHP 8.4, MySQL 8.4 e Dolibarr 24.0.2.

### Produzione biologica
- Appezzamento: storia dello stato bio (convenzionale, conversione, biologico, biodinamico) con motivo e riferimento, stato alla data, anni di conversione proposti dalla coltura (3 per frutteti, vigneti e frutta a guscio).
- Agrofarmaci: verifica per l'uso in biologico su tre livelli (sostanze attive nell'allegato I del Reg. UE 2021/1165 con le condizioni, autorizzazione in Italia, usi dell'etichetta), esito Ammesso / Non ammesso / Da verificare, conferma manuale con data e utente; contenuto di rame.
- Fertilizzanti: natura del prodotto, categoria dell'allegato II del Reg. UE 2021/1165, data della verifica, rame, efficienza dell'azoto, sostanza secca, densità dei liquidi.
- Prodotti: stato bio delle sementi e del materiale di moltiplicazione (biologico, in conversione, non biologico).
- Soggetti terzi: certificato bio, organismo di controllo e scadenza, anche nel widget delle scadenze.
- Magazzini: "Dedicato a (biologico)" per separare i prodotti bio, in conversione e non bio.

### Mezzi tecnici
- Catalogo dei prodotti fitosanitari del Ministero della Salute (open data): sincronizzazione da Setup → Prodotti fitosanitari, cron settimanale disattivato di default; avvisi per prodotti revocati o sospesi.
- Usi autorizzati dell'agrofarmaco (coltura e avversità EPPO, dose, intervallo di sicurezza e numero massimo di trattamenti per coltura), con i gruppi EPPO (es. agrumi) che coprono le loro specie; colture e avversità cercate su tutto il database EPPO.
- Lettura degli usi dal SIAN su richiesta, un prodotto alla volta: proposte da confermare, corrispondenze SIAN → EPPO salvate, etichetta PDF nei Documenti.
- Gruppi del modo d'azione FRAC/IRAC/HRAC e numero massimo di trattamenti per ciclo.
- Pagina "Registro dei mezzi tecnici" con la verifica bio di agrofarmaci e fertilizzanti.

### Quaderno di campagna AGEA
- Macchine: certificato e data del controllo funzionale dell'irroratrice; fabbricati con indirizzo e magazzino; voci AGEA nei dizionari; tipi di operazione per gli eventi colturali.

### Altro
- Visibilità per commerciale anche negli elenchi a discesa e filtro "Commerciale" facoltativo nelle liste; controllo lato server dell'azienda al salvataggio.
- Home: widget agricoli e gruppi della Vista globale.
- Licenza AGPL-3.0 o successiva, titolare Luigi Grillo - doliFarm.com.
- Pulizia: file SQL non usati, etichette delle note, traduzioni en/fr, pacchetto.

## 1.3.0

Visibilità delle aziende per commerciale e modalità azienda unica. È la versione richiesta da doliTrace 1.1.0 (registro dei trattamenti): aggiornare doliFarm prima di doliTrace. Dopo l'aggiornamento disattivare e riattivare il modulo.

### Visibilità per commerciale
- Stessa regola di Dolibarr: l'utente interno senza il permesso "vedere tutti i terzi" vede solo i terzi che segue (anche quelli dei subordinati con MAIN_SEE_SUBORDINATES), l'utente esterno solo il proprio; gli oggetti senza terzo restano visibili.
- Filtrate le liste di fascicoli, appezzamenti, macchine, fabbricati, allevamenti, operatori e stime dei costi, i widget e l'elenco delle scadenze.
- Schede e relative linguette controllano il terzo e l'entità dell'oggetto.
- Funzioni comuni in lib/dolifarm_access.lib.php, usate anche da doliTrace.
- Rimossi gli endpoint ajax inutilizzati generati da ModuleBuilder, che permettevano a un utente con permesso di scrittura di modificare qualsiasi campo di qualsiasi oggetto.

### Azienda unica
- Nuova impostazione "Azienda (modalità azienda singola)" (DOLIFARM_FARM_SOCID), disponibile quando la modalità multi-azienda è spenta.
- I moduli di creazione di fascicoli, appezzamenti, macchine, fabbricati, allevamenti, operatori e stime dei costi propongono l'azienda e il suo fascicolo in corso.
- Senza azienda indicata, il magazzino dell'azienda è quello dell'azienda unica, prima dei magazzini predefiniti del setup.
- Funzioni comuni in lib/dolifarm_farm.lib.php, usate anche da doliTrace.

## 1.2.0

Anagrafiche per il registro dei trattamenti e delle fertilizzazioni (Reg. UE 2023/564) e codici EPPO. Dopo l'aggiornamento disattivare e riattivare il modulo per applicare tabelle, indici, dizionari e job pianificati.

### Registro dei trattamenti
- Nuovo oggetto Operatore (riferimento OPER): terzo o contatto o utente, codice fiscale, patentino con tipo, numero, ente, rilascio e scadenza; la scadenza del patentino entra nelle scadenze.
- Nuovo oggetto Fertilizzante (riferimento FERT): prodotto, tipo (dizionario "Tipi di fertilizzante"), produttore, numero di registrazione, titolo di N, P2O5 e K2O, biologico.
- Colture: codice EPPO. Appezzamenti: identificativo della parcella IACS e tipo di coltivazione.

### Magazzini e aziende affiliate
- Fascicolo: magazzino dei mezzi tecnici e magazzino dei prodotti (con il modulo Magazzini attivo); nel setup i magazzini predefiniti per la modalità azienda singola.
- Modalità multi-azienda (setup): il campo "Azienda affiliata" del soggetto terzo crea il fascicolo in bozza e i magazzini AZ-<codice>, -IN e -PROD; togliendolo i magazzini vengono chiusi e il fascicolo disattivato, senza cancellare nulla.

### Codici EPPO
- Import del file "XML full" scaricato da data.eppo.int (anche compresso in gzip), dalla scheda "Codici EPPO" del setup o da riga di comando (scripts/eppo_import.php). Solo codici e nomi, secondo la EPPO Open Data Licence; attribuzione e data dei dati mostrate dove compaiono i codici.
- Colture: ricerca del codice per nome o codice, controllo del tipo (piante) e compilazione dal nome scientifico; nella scheda "Codici EPPO" il completamento delle colture senza codice.
- Aggiornamento dall'API EPPO dei codici creati o modificati (codici disattivati e codice sostitutivo): pulsante "Aggiorna ora" e job settimanale, disattivato per default. La chiave API si inserisce nelle impostazioni del modulo, viene verificata e salvata cifrata.
- Dopo l'aggiornamento: importare il file EPPO, inserire la chiave e attivare il job "Aggiornamento codici EPPO" nei lavori pianificati.

### Altro
- Riferimento assegnato alla creazione per macchine (non modificabile, come gli appezzamenti); per agrofarmaci, colture e fascicolo è facoltativo e, se vuoto, viene generato (AGRO, COLT, FASC).
- Schede Note e Documenti attive per tutti gli oggetti; rimossi i modelli di documento di esempio di ModuleBuilder.

## 1.1.1

Correzioni emerse dall'aggiornamento di un'installazione esistente alla 1.1.0. Dopo l'aggiornamento disattivare e riattivare il modulo.

- Attivazione: gli indici sulle colonne aggiunte dagli script update_*.sql (conduzione e riferimento catastale degli appezzamenti, CAA e validità del fascicolo) passano dai .key.sql agli update_*.sql; sulle installazioni vecchie l'attivazione falliva.
- Appezzamenti: i record senza uuid ne ricevono uno, così l'indice unico sull'uuid può essere creato; corretto il prefisso della tabella nel controllo di unicità.
- Widget: un errore SQL viene mostrato nel riquadro invece di bloccare l'intera pagina.

## 1.1.0

Requisito minimo: Dolibarr 23. Dopo l'aggiornamento disattivare e riattivare il modulo per applicare tabelle, indici e costanti.

### Fascicolo aziendale
- Testata della scheda di validazione AGEA, filtri per tipo di terzo, pulsante per creare un nuovo terzo dalla scheda.
- CUAA salvato sul soggetto terzo; correzioni dell'importatore XML.
- Nuove schede Consistenza zootecnica e Fabbricati, con badge nelle schede del fascicolo.

### Appezzamenti
- Dati di conduzione, poligono salvato, catasto AdE e layout a fasce.
- Riferimento APPEZ, filtro per fascicolo, periodi, note e scheda PDF con QR che apre la scheda dell'appezzamento.
- Mappa: proxy WMS catastale unico con whitelist degli host e verifica SSL.

### Allevamenti e fabbricati
- Nuovi oggetti con riferimento ALLEV e FABB, liste, schede, note, documenti ed extrafields.
- Dizionario "Specie allevate".

### Scadenze
- Scadenze di validità del fascicolo, fine conduzione di appezzamenti e fabbricati, autorizzazione degli agrofarmaci, fine conversione biologica.
- Nuovi campi delle macchine: prossima revisione, scadenza assicurazione, scadenza controllo irroratrice.
- Badge nelle liste e nelle schede, widget "doliFarm - Scadenze", eventi in agenda aggiornati dai trigger.
- Setup: giorni di preavviso, attivazione degli eventi in agenda, sincronizzazione delle scadenze già registrate.

### Numerazione e pulizia
- Prefissi FASC, MACCH, AGRO, COLT, STIMA e costanti di numerazione per oggetto.
- Indici unici su (ref, entity) per fascicolo e appezzamento.
- Permessi con hasRight() in tutte le pagine; codici dei trigger e costanti dei modelli allineati agli oggetti.
- Rimossi i residui di esempio di ModuleBuilder (hook, parametri demo).
- Script SQL non distruttivi e idempotenti; dati demo separati in sql/demo.

## 1.0

Initial version
