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

`TerzoConto_Esercizi_Repository` espone `get()`, `get_modalita_proposta()`, `create()`, `set_modalita()`, `get_classificazione()` e `set_classificazione()`. La modalità proposta legge l'anno solare immediatamente precedente e propone l'analitica se manca o se l'anno è anteriore al 2026. La creazione esplicita richiede la modalità confermata e inizializza le mappature rappresentabili nel prospetto D. La lettura annuale restituisce `null` per una mappatura assente.

La modalità semplificata è ammessa dal 2026. Le voci analitiche e comuni si possono utilizzare in entrambe le modalità. La scrittura di una macrovoce richiede un esercizio semplificato, e il ritorno alla modalità analitica richiede prima di sostituire le macrovoci assegnate. Le due scritture si serializzano sulla riga dell'esercizio con transazioni InnoDB. I metodi di scrittura gestiscono la propria transazione e vanno chiamati fuori da transazioni aperte dal chiamante.

Finché il D usa il collegamento globale, `set_classificazione()` rifiuta una voce incompatibile se la categoria è già usata nell’anno, anche da un movimento annullato. Il controllo si esegue con lo stesso blocco annuale dei salvataggi. Una categoria inutilizzata può avere una mappatura preparatoria. Se questa diverge dal D, la validazione blocca l’uso della categoria nel registro.

### Registrazione e diagnostica

Inserimento, modifica, import CSV e modifica massiva passano da `TerzoConto_Movimenti_Service`. Il servizio risolve il verso e la classificazione ministeriale usando l’anno del movimento. Controlla riferimenti, data, importo e stato. Un conto o una categoria disattivati e una raccolta chiusa già associati possono essere conservati durante una modifica. I nuovi salvataggi partono in stato attivo. Le modifiche ordinarie e massive preservano lo stato, mentre l’azione dedicata annulla un movimento attivo.

I salvataggi dello stesso anno usano il blocco sulla riga dell’esercizio. Conto e raccolta selezionati restano bloccati fino al salvataggio. La loro cancellazione controlla l’assenza di movimenti nella stessa istruzione SQL. Se l’anno è privo di esercizio e di movimenti, il primo salvataggio apre l’esercizio in analitica. L’inizializzazione inserisce mappature esplicite a partire dalle sole voci D rappresentabili e avviene nella stessa transazione del salvataggio. La creazione di una categoria aggiunge la corrispondente mappatura a ogni esercizio già esistente. Le inizializzazioni mantengono le mappature presenti. Un esercizio già esistente con una mappatura mancante richiede una verifica e un’assegnazione esplicita. Le garanzie transazionali richiedono tabelle InnoDB.

| Componente | Classificazione utilizzata |
|---|---|
| Validazione dei salvataggi e diagnostica del registro | Mappatura annuale. La compatibilità con il prospetto D richiede anche lo stesso ID in `modello_d_id` e una voce analitica delle aree A–E |
| Inizializzazione delle mappature e migrazione 1.3.0 | Collegamento globale `modello_d_id` come origine della mappatura esplicita |
| Rendiconto D e relativi comparativi | Collegamento globale `modello_d_id` |
| Elenco movimenti, elenco categorie e selettori attuali nei movimenti, nell’import e nella modifica massiva | Etichette e gruppi ottenuti dal collegamento globale `modello_d_id` |

L’import CSV riesamina i duplicati a ogni salvataggio secondo la chiave di confronto esistente, composta da data, importo, descrizione e verso. Le righe duplicate richiedono conferma individuale. Il form per le righe valide è legato alla specifica anteprima e il form riga per riga verifica che l’invio sia completo. Dopo un esito parziale vengono riproposte le sole righe non salvate. La modifica massiva conta i movimenti salvati e indica l’ID di quelli respinti.

`TerzoConto_Movimenti_Service::diagnostica()` restituisce un generatore con ID del movimento e codici di anomalia, leggendo il registro a blocchi. Individua riferimenti orfani a categoria, conto, raccolta, anagrafica e voci ministeriali, mappature assenti, esercizi mancanti e incoerenze di data, importo, stato, modalità e verso. Il chiamante deve avere accesso al registro. La chiamata è di sola lettura.

### Migrazione schema 1.3.0

- L'installer aggiorna le tabelle e aggiunge i nodi per chiave logica senza ricreare gli ID esistenti. La versione pubblica resta `1.1.0`.
- Il seed e la migrazione condividono l'allocazione degli ID. Le successive estensioni devono aggiungere le voci tramite lo stesso metodo, che usa solo ID liberi nel catalogo e privi di riferimenti dalle categorie associative. Gli ID orfani restano riservati senza aggiungere righe al catalogo.
- Gli anni solari già rappresentati nel registro, anche da movimenti annullati, diventano esercizi analitici. Per ciascuno, la migrazione copia i collegamenti validi delle categorie associative, incluse quelle senza movimenti nell'anno. Riferimenti orfani restano nei dati originari e non generano una mappatura annuale.
- La riesecuzione può riempire righe mancanti e preserva le modalità e le mappature annuali già registrate. Movimenti e categorie associative esistenti mantengono i propri ID e riferimenti.
- `modello_d_id` alimenta la migrazione. Le scritture delle classificazioni annuali preservano il collegamento storico.

Su un database già aggiornato con la prima implementazione dello schema 1.3.0, un ID riutilizzato può apparire come collegamento valido sia nelle categorie associative sia nelle mappature annuali. Lo schema non registra quali riferimenti fossero orfani prima dell'upgrade. La correzione mantiene lo schema a 1.3.0 e lascia intatte le assegnazioni già presenti. Un confronto con un backup precedente all'upgrade consente di accertarne l'origine.

Le fasi successive sono descritte nella [roadmap del Modello E](MODELLO_E_DEVELOPMENT_PLAN.md).

### Test di integrazione

Su un'installazione WordPress di prova vuota, con WP-CLI e un utente amministratore, impostare `TERZOCONTO_TEST_DISPOSABLE=1` nell'ambiente ed eseguire `wp eval-file /percorso/terzo-conto/tests/modello-e-phase1.php`. Il plugin deve essere inattivo. Il test verifica installazione, gerarchia, upgrade da 1.1.0, riesecuzione e HTML del D. Copre anche gli ID orfani nel seed e in una successiva estensione del catalogo, oltre al caso di un database già a schema 1.3.0. Il database di prova resta popolato al termine. Usarne uno vuoto per ogni esecuzione.

Per eseguire la suite estesa, usare `wp eval-file /percorso/terzo-conto/tests/modello-e-phase2.php` sullo stesso tipo di ambiente vuoto. Il file include le regressioni della Fase 1 e richiede un utente del database di prova abilitato alla creazione di trigger per simulare un errore SQL.
