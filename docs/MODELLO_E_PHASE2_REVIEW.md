# Revisione della Fase 2 del Modello E

## Confronto della Fase 2 con `07af8d1`

PHPCS è stato eseguito con lo standard WordPress. Plugin Check 2.0.0 è stato eseguito in modalità aggiornamento con lo slug ufficiale `terzoconto-rendiconto-ets`. La tabella confronta la baseline con lo stato della Fase 2 ricevuto per la revisione.

| Controllo sul checkout | Baseline | Fase 2 ricevuta |
|---|---:|---:|
| PHPCS con WPCS | 9.701 errori, 587 avvisi | 9.603 errori, 589 avvisi |
| Plugin Check | 13 errori, 469 avvisi | 13 errori, 553 avvisi |

Tutti i 13 errori di Plugin Check coincidono per percorso, riga, colonna, codice, messaggio e documentazione associata.

| Percorso nella baseline | Riga | Segnalazione | Numero |
|---|---|---|---:|
| `.gitignore` | File | `hidden_files` | 1 |
| `dump_repo.sh` | File | `application_detected` | 1 |
| `includes/class-terzoconto-installer.php` | 551, 567, 591, 606, 622, 715 | `WordPress.Security.EscapeOutput.ExceptionNotEscaped` | 6 |
| `includes/class-terzoconto-installer.php` | 621 | `PluginCheck.Security.DirectDB.UnescapedDBParameter` e `WordPress.DB.PreparedSQL.NotPrepared` | 2 |
| `tests/modello-e-phase1.php` | 24 | `PluginCheck.Security.DirectDB.UnescapedDBParameter` e `WordPress.DB.PreparedSQL.NotPrepared` | 2 |
| `tests/modello-e-phase1.php` | File | `missing_direct_file_access_protection` | 1 |

Gli otto errori dell’installer riguardano il codice distribuito. Gli altri cinque riguardano i file esclusi dallo ZIP. Il controllo della fixture della Fase 1 cerca il guard WordPress standard. La fixture usa già un controllo specifico per WP-CLI e richiede un database esplicitamente autorizzato per il test.

### Aumenti per codice e file

I conteggi confrontano le occorrenze per singolo file e codice. Le diminuzioni in altri file sono riportate a parte. Nei nomi brevi, i repository sono i corrispondenti `class-terzoconto-*-repository.php` e i controller sono in `includes/admin/`.

| Codice | Controllo | File distribuiti con aumenti | Fixture con aumenti | Causa |
|---|---|---|---|---|
| `PluginCheck.Security.DirectDB.UnescapedDBParameter` | Plugin Check | Conti 1, esercizi 4, raccolte 1 | Fase 2 1 | Identificativi SQL derivati dal prefisso WordPress e da suffissi del plugin. Nella fixture compare anche SQL di prova. |
| `WordPress.DB.PreparedSQL.InterpolatedNotPrepared` | Plugin Check, avviso. WPCS, errore. | Anagrafiche 1, categorie 3, conti 3, esercizi 10, movimenti 2, raccolte 3 | Fase 2 1 | I nomi delle tabelle sono interpolati. I valori operativi usano placeholder. Il placeholder per identificativi `%i` è disponibile da WordPress 6.2. |
| `WordPress.DB.DirectDatabaseQuery.DirectQuery` | Entrambi | Anagrafiche 1, categorie 2, esercizi 4, movimenti 2 | Fase 2 7 | Tabelle personalizzate interrogate tramite `$wpdb`. |
| `WordPress.DB.DirectDatabaseQuery.NoCaching` | Entrambi | Anagrafiche 1, categorie 2, esercizi 4, movimenti 2 | Fase 2 7 | La validazione richiede lo stato corrente dei riferimenti durante le scritture. Le fixture leggono direttamente il database di prova. |
| `WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound` | Plugin Check | 0 | Fase 2 38 | Variabili dello script di integrazione. |
| `WordPress.Security.NonceVerification.Missing` | Plugin Check, avviso. WPCS, errore. | 0 | Fase 2 2 | Lettura delle superglobali nella fixture che simula le richieste ai controller. |
| `Generic.Formatting.MultipleStatementAlignment.NotSameWarning` | WPCS | Esercizi 1 | 0 | Allineamento delle assegnazioni adiacenti. |

Plugin Check conta 102 aumenti e 18 diminuzioni per file e codice. Le 18 diminuzioni sono nel controller admin. Riguardano la rimozione della query massiva diretta e i controlli sui nonce e sugli input. WPCS conta 33 aumenti e 31 diminuzioni di avvisi con lo stesso criterio. Le diminuzioni WPCS riguardano soprattutto l’allineamento e la query massiva rimossa. Gli errori WPCS residui comprendono formattazione, docblock, identificativi SQL e superglobali delle fixture.

Il riesame della revisione aggiunge 16 avvisi Plugin Check rispetto alla Fase 2 ricevuta. Cinque sono nel repository esercizi e riguardano l’ulteriore interrogazione del registro e gli identificativi delle tabelle. Undici sono nella fixture Fase 2, di cui otto per i nomi delle variabili e tre per le superglobali. WPCS aggiunge 17 avvisi, di cui quattro nel codice distribuito e tredici nei test. Riguardano la query del repository e l’allineamento delle assegnazioni.

| Controllo | Checkout finale | ZIP baseline | ZIP finale |
|---|---:|---:|---:|
| PHPCS con WPCS | 9.677 errori, 606 avvisi | 9.068 errori, 501 avvisi | 9.015 errori, 493 avvisi |
| Plugin Check | 13 errori, 569 avvisi | 8 errori, 312 avvisi | 8 errori, 345 avvisi |

Tutti i 13 errori del checkout finale coincidono individualmente con la baseline. Anche gli otto errori dello ZIP coincidono individualmente e appartengono all’installer preesistente. Lo ZIP registra 51 aumenti di avvisi Plugin Check nei repository e 18 diminuzioni nel controller admin secondo il confronto per file e codice. [Riferimento WordPress per gli identificativi SQL](https://developer.wordpress.org/reference/classes/wpdb/prepare/)

## Integrità e correzioni

- I quattro percorsi di salvataggio arrivano a `TerzoConto_Movimenti_Service`. Le chiamate di produzione a `create()` e `update()` del repository dei movimenti sono nel servizio, dopo la validazione. L’annullamento autorizzato cambia soltanto lo stato. La migrazione conserva il registro storico.
- La validazione verifica anche l’identità della voce annuale e globale. La revisione ha esteso lo stesso vincolo a `set_classificazione()` quando la categoria è già usata nell’anno, compresi gli annullati. Il controllo condivide il blocco annuale con il salvataggio. Una classificazione preparatoria incompatibile rende la categoria inutilizzabile per nuovi movimenti fino a quando le voci coincidono.
- Il form per le righe valide verifica l’identificativo dell’anteprima. Il form riga per riga rileva gli invii troncati e li rifiuta prima di salvare.

## Pacchetto e rilascio

Il repository esaminato non conteneva una procedura di preparazione verificabile. Il nuovo comando usa un elenco consentito e lascia nel checkout i test e i file di sviluppo. L’inventario dello ZIP finale contiene 28 file, comprese le risorse Select2, e lo ZIP è stato installato e attivato in WordPress. L’attivazione ha registrato lo schema `1.3.0`. La verifica riguarda l’artefatto locale. Il controllo del contenuto effettivamente pubblicato via SVN resta nella checklist di rilascio. [Script di preparazione](../tools/build-wordpress-package.py) · [Procedura di preparazione](CONTRIBUTING.md#pacchetto-wordpressorg) · [Roadmap](MODELLO_E_DEVELOPMENT_PLAN.md#verifiche-prima-del-rilascio)

La suite estesa è passata su WordPress 7.0.1 e PHP 8.2.29 con MariaDB 10.11.18 e MySQL 8.4.0. Le regressioni coprono una riclassificazione divergente dopo il salvataggio, i movimenti annullati, la modifica singola e massiva, l’import da anteprima obsoleta e l’invio troncato. Lint PHP e `git diff --check` sono passati.
