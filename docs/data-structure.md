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

`TerzoConto_Categorie_Repository::get_catalogo_ministeriale()` restituisce le voci ammesse dalla modalità. La schermata Categorie usa la selezione semplificata di base, espone le altre foglie su richiesta e mantiene visibili le sottovoci già assegnate. Il prospetto D attuale espone le sole foglie A–E. Le altre voci sono disponibili per la classificazione annuale secondo la modalità.

## Esercizi e classificazioni annuali

Il menu **Esercizi** mostra gli anni configurati. Per aprire un anno si può consultare la proposta analitica o quella semplificata, ammessa dal 2026. La modalità suggerita e le assegnazioni vengono dall’ultimo esercizio precedente disponibile. Si copiano soltanto le voci ammesse dalla modalità confermata e si conservano le assegnazioni già presenti nell’anno di destinazione. Senza un esercizio precedente l’apertura esplicita lascia le categorie da classificare. La consultazione dell’anteprima è di sola lettura.

Nella schermata **Categorie** il selettore dell’anno cambia le mappature mostrate. Le categorie conservano la stessa identità tra gli esercizi. Creare una categoria dalla schermata inizializza la mappatura soltanto nell’esercizio selezionato. Gli esercizi successivi possono ereditarla. Cambiare una voce richiede conferma esplicita e modifica soltanto la coppia anno e categoria selezionata.

Il passaggio alla modalità semplificata conserva le sottovoci. Il ritorno all’analitica richiede di completare le assegnazioni mancanti, orfane, aggregate oppure incoerenti con il verso per le categorie utilizzate. La pagina Esercizi mostra il numero di registrazioni coinvolte, apre i selettori analitici e collega al registro filtrato. Se i movimenti richiedono voci distinte, l’operatore può spostarli uno per uno verso categorie già classificate e riprovare il cambio di modalità. I movimenti annullati concorrono ai controlli di configurazione. Il prospetto D considera i movimenti attivi.

### Registrazione e diagnostica

Inserimento, modifica, import CSV e modifica massiva passano da `TerzoConto_Movimenti_Service`. Il servizio risolve il verso e la classificazione ministeriale usando l’anno del movimento. Controlla riferimenti, data, importo e stato. Un conto o una categoria disattivati e una raccolta chiusa già associati possono essere conservati durante una modifica. I nuovi salvataggi partono in stato attivo. Le modifiche ordinarie e massive preservano lo stato, mentre l’azione dedicata annulla un movimento attivo.

I salvataggi e i cambi di configurazione dello stesso anno usano il blocco sulla riga dell’esercizio. Conto e raccolta selezionati restano bloccati fino al salvataggio. La loro cancellazione controlla l’assenza di movimenti nella stessa istruzione SQL. Registrazione e import richiedono un esercizio già aperto esplicitamente e una mappatura annuale valida. Le garanzie transazionali richiedono tabelle InnoDB.

| Componente | Classificazione utilizzata |
|---|---|
| Validazione, diagnostica ed elenco movimenti | Mappatura annuale per anno e categoria |
| Selettori di registrazione e import | Voci annuali compatibili per data e verso negli esercizi configurati |
| Modifica massiva | Scelte coerenti con le righe selezionate e validazione del singolo movimento secondo il suo anno e verso |
| Rendiconto D e comparativo | Aggregazione delle mappature annuali dei due esercizi. Il prospetto si blocca in presenza di movimenti attivi con riferimenti mancanti, incoerenti o voci fuori dalle foglie A–E |
| Migrazione 1.3.0 e compatibilità strutturale | `modello_d_id` è il riferimento storico per la migrazione e una colonna richiesta dallo schema. Per una nuova categoria ospita l’ID iniziale e resta indipendente dalle riclassificazioni annuali |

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

La suite delle interfacce si esegue con `wp eval-file /percorso/terzo-conto/tests/modello-e-phase3.php` in un ambiente vuoto dello stesso tipo. Include le regressioni precedenti con le aspettative aggiornate alla lettura annuale e verifica richieste amministrative, riclassificazione assistita e blocco del D.
