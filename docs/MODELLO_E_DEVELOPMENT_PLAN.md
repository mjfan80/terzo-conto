# Roadmap Modello E

Questo piano riguarda l’evoluzione del rendiconto per cassa. La numerazione è indipendente dal [piano di sviluppo originario](../DEVELOPMENT_PLAN.md).

Gli esiti del collaudo e della conformità della Fase 2 sono raccolti nella [revisione della Fase 2](MODELLO_E_PHASE2_REVIEW.md).

| Fase | Stato | Perimetro |
|---|---|---|
| 1. Infrastruttura contabile | Completata al commit `07af8d1` | Catalogo gerarchico, esercizi, classificazioni annuali e migrazione conservativa, inclusa la gestione degli ID ministeriali orfani |
| 2. Integrità delle registrazioni | Intervento corrente | Validazione condivisa, stati, riferimenti, importazioni e diagnostica |
| 3. Interfacce di configurazione | Pianificata | Modalità annuale, categorie, selettori e riclassificazione |
| 4. Giroconti e saldi iniziali | Pianificata | Registrazioni tecniche, saldi e classificazione dei conti |
| 5. Motore di rendicontazione D/E | Pianificata | Calcoli condivisi, voci patrimoniali, imposte, comparativi e quadrature |
| 6. Completamento dei prospetti | Pianificata | Stampa ministeriale, figurativi e annotazioni annuali |
| 7. Collaudo e rilascio | Pianificata | Test integrati, conformità WordPress, documentazione e retrocompatibilità |

## Decisioni consolidate

- L’esercizio coincide con l’anno solare del movimento. La modalità semplificata è disponibile dal 2026. Catalogo e mappature annuali sono descritti nella [struttura dati](data-structure.md).
- La validazione richiede la mappatura dell’anno del movimento. Il primo salvataggio riuscito in un anno senza esercizio né registrazioni apre l’anno in analitica e inizializza le mappature rappresentabili nel prospetto D attuale. Le categorie appena create ricevono la propria mappatura negli esercizi esistenti. Le inizializzazioni conservano le assegnazioni eventualmente già presenti.
- Il prospetto D in uso continua ad aggregare le 49 voci delle aree A–E tramite `modello_d_id`. Fino al nuovo motore, i salvataggi operativi richiedono che la voce annuale e quella globale coincidano. Il repository della Fase 1 continua a modellare anche le voci previste per le fasi successive.
- Una categoria con movimenti nell’esercizio, anche annullati, accetta soltanto la voce annuale compatibile con il D. Una mappatura preparatoria divergente può esistere per una categoria inutilizzata. Il primo movimento resta bloccato finché le due voci non coincidono.
- Le modifiche ordinarie conservano lo stato del movimento. L’annullamento è un’azione esplicita. Una categoria o un conto disattivati e una raccolta chiusa possono restare associati allo stesso movimento.
- L’import confronta data, importo, descrizione e verso al salvataggio, anche per le righe già registrate nello stesso invio. La conferma è per riga. Importazione e modifica massiva possono concludersi con esito parziale.
- La diagnostica legge i movimenti esistenti, compresi quelli annullati, e restituisce ID e codici di anomalia. La correzione dello storico richiede una decisione esplicita.

## Decisioni da approfondire

- Conferma della modalità annuale e modalità di proposta dall’esercizio precedente nell’interfaccia. Eventuale copia delle classificazioni personalizzate tra anni e flusso di riclassificazione delle anomalie.
- Regole di riconciliazione per giroconti e saldi iniziali, trattamento dei comparativi tra modalità e quadrature dei prospetti.
- Gestione dei figurativi, delle annotazioni e degli allegati al rendiconto, oltre al calendario per esportazioni delle erogazioni e adeguamenti degli importatori.

## Verifiche prima del rilascio

- Il plugin dichiara PHP 7.4 e WordPress 6.0. Il caricamento richiede almeno PHP 8.0 perché il parser di PHP 7.4 rifiuta i parametri `private` promossi nei costruttori. Le classi vengono incluse dal bootstrap anche nelle richieste pubbliche. [Header del plugin](../terzo-conto.php#L6) · [Bootstrap](../includes/class-terzoconto.php#L18) · [Manuale PHP](https://www.php.net/manual/en/language.oop5.decon.php)

  | Classe | Punto incompatibile | Correzione da collaudare |
  |---|---|---|
  | [`TerzoConto_Admin`](../includes/admin/class-terzoconto-admin.php#L21) | Otto parametri promossi alle righe 22–29, dai movimenti al report | Dichiarare otto proprietà tipizzate e assegnarle nel costruttore. Conservare firma, parametri opzionali e inizializzazione dei collaboratori. Provare gli ingressi admin. |
  | [`TerzoConto_Admin_Anagrafiche`](../includes/admin/class-terzoconto-admin-anagrafiche.php#L10) | Un parametro promosso per il repository anagrafiche | Esplicitare una proprietà e la relativa assegnazione. Provare aggancio admin e ricerca AJAX. |
  | [`TerzoConto_Admin_Settings`](../includes/admin/class-terzoconto-admin-settings.php#L8) | Un parametro promosso per il repository impostazioni | Esplicitare una proprietà e la relativa assegnazione. Provare lettura e salvataggio impostazioni. |

- Concordare la correzione dei costruttori o la revisione del requisito PHP. Dopo la decisione, eseguire lint, attivazione, aggiornamento e suite sui minimi concordati e ripetere la verifica su versioni WordPress e PHP correnti. Includere il percorso pubblico, i menu admin e MariaDB e MySQL. Il collaudo della Fase 2 è stato eseguito su WordPress 7.0.1 e PHP 8.2.29.
- Allineare il `Text Domain` preesistente nell’header, `terzo-conto`, allo slug ufficiale e al dominio delle stringhe, `terzoconto-rendiconto-ets`. Verificare il caricamento delle traduzioni e rivedere la chiamata a `load_plugin_textdomain()` segnalata da Plugin Check. [Header](../terzo-conto.php#L12) · [Caricamento](../includes/class-terzoconto.php#L55) · [Guida WordPress.org](https://developer.wordpress.org/plugins/internationalization/how-to-internationalize-your-plugin/#text-domains)
- Preparare il pacchetto con la procedura documentata, controllare il contenuto del tag SVN e ripetere Plugin Check e PHPCS con WPCS sui file distribuibili. Riesaminare le segnalazioni residue dell’installer, in particolare la gestione degli errori del database. [Procedura di preparazione](CONTRIBUTING.md#pacchetto-wordpressorg)
