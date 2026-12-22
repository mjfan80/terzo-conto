# Contribuire a Terzo Conto

Grazie per l'interesse nel contribuire a Terzo Conto!

## Standard di Codifica
- Seguiamo i [WordPress PHP Coding Standards](https://developer.wordpress.org/coding-standards/wordpress-coding-standards/php/).
- Usa `strict_types=1` dove possibile (stiamo transizionando verso una tipizzazione forte).
- La documentazione deve essere aggiornata per ogni nuova funzionalità.

## Segnalazione Bug
1. Verifica che il bug non sia già stato segnalato.
2. Usa il template delle Issue fornito su GitHub.
3. Includi la versione di PHP e WordPress in uso.

## Pull Requests
- Crea un branch per ogni feature (`feature/nome-funzionalita`).
- Non includere modifiche al `progressivo_annuale` senza test approfonditi.
- **Cosa NON fare:** Non modificare i file vendor (Select2) direttamente; usa le dipendenze fornite.

## Pacchetto WordPress.org

Eseguire `python tools/build-wordpress-package.py percorso/terzoconto.zip` con Python 3.9 o successivo. Lo ZIP contiene la directory `terzoconto-rendiconto-ets`, con i file di ingresso, il readme ufficiale, la licenza e i file eseguibili o statici in `includes/`, `assets/` e `languages/`. L’elenco consentito esclude test, documenti di sviluppo, script e metadati Git.

Eseguire Plugin Check sulla directory estratta e provare installazione e aggiornamento in un ambiente di collaudo. Per preparare il rilascio SVN usare il contenuto della directory estratta alla radice di `trunk/` e verificare l’elenco dei file da includere nel tag. Le risorse della scheda WordPress.org si gestiscono separatamente. [Guida WordPress.org a Subversion](https://developer.wordpress.org/plugins/wordpress-org/how-to-use-subversion/)
