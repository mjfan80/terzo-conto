# Sviluppo di Terzo Conto

Terzo Conto è distribuito tramite il repository ufficiale WordPress.org. Applica queste istruzioni a tutto il repository.

- Segui le [Detailed Plugin Guidelines](https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/) e i [WordPress Coding Standards](https://developer.wordpress.org/coding-standards/wordpress-coding-standards/). Usa le API WordPress appropriate per amministrazione, dati, opzioni e ciclo di vita del plugin.
- Verifica le capability per ogni azione riservata e i nonce per le richieste che modificano dati. Esegui `wp_unslash()` sugli input HTTP quando necessario, sanifica e valida sul server, ed esegui l'escaping al momento dell'output secondo il contesto.
- Usa `$wpdb` e placeholder per i valori SQL. Ricava gli identificativi delle tabelle dal prefisso WordPress e da suffissi definiti nel plugin. Evita SQL generato da input utente.
- Rendi traducibili le stringhe visibili all'utente con le API di internazionalizzazione WordPress e il text domain previsto dal componente.
- Riduci al minimo il trattamento dei dati personali. Proteggi anagrafiche, allegati ed esportazioni con le capability appropriate ed evita di esporre dati personali nel log o negli errori.
- Conserva la compatibilità con le versioni minime dichiarate di WordPress e PHP. Segnala le incompatibilità preesistenti e concorda eventuali variazioni dei requisiti minimi.
- Progetta migrazioni non distruttive e idempotenti. Preserva gli identificativi, le registrazioni storiche e la classificazione dei singoli esercizi. Evidenzia le anomalie contabili e richiedi una decisione esplicita per correggere i dati storici.
- Aggiungi o aggiorna i test di regressione per ogni modifica significativa. Esegui PHPCS con WPCS e Plugin Check quando disponibili, distinguendo i risultati preesistenti dalle nuove segnalazioni e dichiarando le verifiche non eseguite.
- Aggiorna la documentazione tecnica quando cambiano schema, regole contabili o comportamento operativo.
