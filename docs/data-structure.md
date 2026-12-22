# Struttura Dati

Il plugin crea 11 tabelle con il prefisso del sito WordPress.

### Tabelle Principali
- `terzoconto_movimenti`: Registro degli importi, delle date, del verso e dei riferimenti a categoria e conto. L'anno è quello solare della data del movimento.
- `terzoconto_categorie_modello_d`: Catalogo ministeriale unico. Conserva il nome storico della tabella e la chiave univoca `(area, numero, tipo)`.
- `terzoconto_categorie_associazione`: Categorie personalizzate. Il campo storico `modello_d_id` resta disponibile durante la transizione.
- `terzoconto_esercizi`: Un esercizio per anno solare, con modalità `analitica` o `semplificata`.
- `terzoconto_classificazioni_annuali`: Una voce ministeriale per coppia `(anno, categoria_associazione_id)`. La chiave primaria composta impedisce duplicati.
- `terzoconto_conti`: Gestione dei conti finanziari (Cassa, Banca).
- `terzoconto_raccolte_fondi`: Dati sulle raccolte occasionali e relative relazioni illustrative.
- `terzoconto_anagrafiche`: Database contatti (CF, PI, Indirizzi).
- `terzoconto_settings`: Configurazioni dell'Ente.
- `terzoconto_regole`: (Inattiva) Futura categorizzazione automatica.
- `terzoconto_comunicazioni_ae`: (Inattiva) Futura gestione invii telematici.

### Indici e Integrità
- `TerzoConto_Movimenti_Repository::next_progressivo()` calcola il progressivo nell'anno solare. L'indice `(anno, progressivo_annuale)` non impone l'univocità.
- La cancellazione di conti o raccolte è inibita se esistono movimenti associati (integrità referenziale gestita a livello applicativo).

## Catalogo ministeriale

| `livello` | Modello D | Modello E | Gerarchia |
|---|---|---|---|
| `analitica` | Voce di dettaglio | Selezionabile anche in modalità semplificata. Concorre alla macrovoce aggregata | `parent_id` punta alla macrovoce del medesimo blocco e verso |
| `macrovoce` | Esclusa dalle classificazioni analitiche | Selezionabile direttamente | Radice |
| `comune` | Voce esposta direttamente | Voce esposta direttamente | Radice fiscale |

Le 49 voci di gestione mantengono ID, codici e chiavi. Le dodici macrovoci usano il numero `0` nelle aree `A`–`F`. `F` è il codice interno del blocco patrimoniale, con quattro foglie per verso. `T1` e `T2` sono le chiavi interne distinte delle imposte di gestione e del blocco patrimoniale, entrambe con verso uscita. Il flag `mostra_in_semplificata` espone sempre `EA4`, `EA5`, `EC2` e `UC2` nella selezione di base. Giroconti, saldi iniziali, risultati e figurativi sono gestiti fuori dal catalogo.

`TerzoConto_Categorie_Repository::get_catalogo_ministeriale()` restituisce le voci ammesse dalla modalità. Il secondo argomento abilita tutte le foglie nella modalità semplificata. In questa fase nessuna schermata usa il nuovo selettore.

## Esercizi e classificazioni annuali

`TerzoConto_Esercizi_Repository` espone `get()`, `get_modalita_proposta()`, `create()`, `set_modalita()`, `get_classificazione()` e `set_classificazione()`. La modalità proposta legge l'anno solare immediatamente precedente e propone l'analitica se manca o se l'anno è anteriore al 2026. La creazione richiede la modalità confermata e inizializza solo l'esercizio. La mappatura dei nuovi esercizi si inserisce esplicitamente tramite il repository. La lettura annuale restituisce `null` per una mappatura assente.

La modalità semplificata è ammessa dal 2026. Le voci analitiche e comuni si possono utilizzare in entrambe le modalità. La scrittura di una macrovoce richiede un esercizio semplificato, e il ritorno alla modalità analitica richiede prima di sostituire le macrovoci assegnate. Le due scritture si serializzano sulla riga dell'esercizio con transazioni InnoDB. I metodi di scrittura gestiscono la propria transazione e vanno chiamati fuori da transazioni aperte dal chiamante.

### Migrazione schema 1.3.0

- L'installer aggiorna le tabelle e aggiunge i nodi per chiave logica senza ricreare gli ID esistenti. La versione pubblica resta `1.1.0`.
- Il seed e la migrazione condividono l'allocazione degli ID. Le successive estensioni devono aggiungere le voci tramite lo stesso metodo, che usa solo ID liberi nel catalogo e privi di riferimenti dalle categorie associative. Gli ID orfani restano riservati senza aggiungere righe al catalogo.
- Gli anni solari già rappresentati nel registro, anche da movimenti annullati, diventano esercizi analitici. Per ciascuno, la migrazione copia i collegamenti validi delle categorie associative, incluse quelle senza movimenti nell'anno. Riferimenti orfani restano nei dati originari e non generano una mappatura annuale.
- La riesecuzione può riempire righe mancanti e preserva le modalità e le mappature annuali già registrate. Movimenti e categorie associative esistenti mantengono i propri ID e riferimenti.
- `modello_d_id` alimenta la migrazione e i lettori della fase precedente. La mappatura annuale è autorevole per i nuovi metodi e le sue scritture non aggiornano il campo storico. La stampa D continua a usare il collegamento storico e le sole 49 voci A–E. Il passaggio dei lettori e dei percorsi di registrazione alla mappatura annuale va fatto insieme all'aggiornamento dei prospetti e alla verifica delle classificazioni mancanti.

Su un database già aggiornato con la prima implementazione dello schema 1.3.0, un ID riutilizzato può apparire come collegamento valido sia nelle categorie associative sia nelle mappature annuali. Lo schema non registra quali riferimenti fossero orfani prima dell'upgrade. La correzione mantiene lo schema a 1.3.0 e lascia intatte le assegnazioni già presenti. Un confronto con un backup precedente all'upgrade consente di accertarne l'origine.

Restano da completare il prospetto D, la generazione del Modello E e le interfacce annuali. Seguiranno la riconciliazione di giroconti e saldi iniziali, i figurativi, gli allegati del rendiconto, le comunicazioni delle erogazioni e gli adeguamenti degli importatori.

### Test di integrazione

Su un'installazione WordPress di prova vuota, con WP-CLI e un utente amministratore, impostare `TERZOCONTO_TEST_DISPOSABLE=1` nell'ambiente ed eseguire `wp eval-file /percorso/terzo-conto/tests/modello-e-phase1.php`. Il plugin deve essere inattivo. Il test verifica installazione, gerarchia, upgrade da 1.1.0, riesecuzione e HTML del D. Copre anche gli ID orfani nel seed e in una successiva estensione del catalogo, oltre al caso di un database già a schema 1.3.0. Il database di prova resta popolato al termine. Usarne uno vuoto per ogni esecuzione.
