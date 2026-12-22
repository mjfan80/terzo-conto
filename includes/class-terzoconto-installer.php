<?php

if (! defined('ABSPATH')) {
    exit;
}

class TerzoConto_Installer {
    private const DB_VERSION_OPTION = 'terzoconto_db_version';
    private const PLUGIN_VERSION_OPTION = 'terzoconto_plugin_version';
    private const SEED_VERSION_OPTION = 'terzoconto_seed_version';
    private const MIGRATION_LOCK_OPTION = 'terzoconto_migrating';

    public static function install(): void {
        $current_version = get_option(self::DB_VERSION_OPTION, false);

        try {
            if (
                $current_version === false
                || version_compare((string) $current_version, TERZOCONTO_DB_VERSION, '<')
            ) {
                self::install_or_update();
                return;
            }

            self::register_attachment_taxonomy();
            self::maybe_create_tables();
            self::maybe_seed_defaults();
            update_option(self::DB_VERSION_OPTION, TERZOCONTO_DB_VERSION, false);
            update_option(self::PLUGIN_VERSION_OPTION, TERZOCONTO_VERSION, false);
        } catch (Throwable $exception) {
            error_log(sprintf('[TerzoConto] Activation install failed at DB version %s: %s', (string) $current_version, $exception->getMessage()));
        }
    }

    public static function install_or_update(): void {
        $current_version = get_option(self::DB_VERSION_OPTION, false);
        $current_plugin_version = get_option(self::PLUGIN_VERSION_OPTION, false);

        try {
            if ($current_version === false || version_compare((string) $current_version, TERZOCONTO_DB_VERSION, '<')) {
                if (! add_option(self::MIGRATION_LOCK_OPTION, 1, '', 'no')) {
                    return;
                }

                try {
                    $current_version = get_option(self::DB_VERSION_OPTION, false);
                    if ($current_version === false || version_compare((string) $current_version, TERZOCONTO_DB_VERSION, '<')) {
                        self::maybe_create_tables();
                        if (! self::required_tables_exist()) {
                            throw new RuntimeException('TerzoConto database tables are incomplete.');
                        }

                        self::maybe_seed_defaults();
                        self::run_migrations((string) $current_version);
                        update_option(self::DB_VERSION_OPTION, TERZOCONTO_DB_VERSION, false);
                    }
                } finally {
                    delete_option(self::MIGRATION_LOCK_OPTION);
                }
            }

            if (version_compare((string) $current_plugin_version, TERZOCONTO_VERSION, '<')) {
                update_option(self::PLUGIN_VERSION_OPTION, TERZOCONTO_VERSION, false);
            }

            self::register_attachment_taxonomy();
        } catch (Throwable $exception) {
            error_log(sprintf('[TerzoConto] Upgrade failed from DB version %s to %s: %s', (string) $current_version, TERZOCONTO_DB_VERSION, $exception->getMessage()));
        }
    }

    private static function maybe_create_tables(): void {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charset_collate = $wpdb->get_charset_collate();
        $prefix = $wpdb->prefix;

        $tables = self::get_schema_statements($prefix, $charset_collate);

        foreach ($tables as $statement) {
            dbDelta($statement);
        }
    }

    private static function get_migrations(): array {
        return [
            // v1.1.0: aggiunge updated_at e indice su (anno, progressivo_annuale) nella tabella movimenti.
            '1.1.0' => static function (): void {
                global $wpdb;

                $table = $wpdb->prefix . 'terzoconto_movimenti';

                if (! self::table_exists($table)) {
                    return;
                }

                if (! self::column_exists($table, 'updated_at')) {
                   $table = esc_sql($table);

                    $result = $wpdb->query(
                        "ALTER TABLE {$table} ADD COLUMN updated_at DATETIME NOT NULL AFTER created_at"
                    );
                    if ($result === false) {
                        throw new RuntimeException(
                            sprintf(
                                'Unable to add column updated_at to %s: %s',
                                esc_html($table),
                                esc_html($wpdb->last_error)
                            )
                        );
                    }
                }

                if (! self::index_exists($table, 'anno_progressivo')) {
                    $table = esc_sql($table);
                    $result = $wpdb->query(
                        "ALTER TABLE {$table} ADD INDEX anno_progressivo (anno, progressivo_annuale)"
                    );
                    if ($result === false) {
                        throw new RuntimeException(
                            sprintf(
                                'Unable to add index anno_progressivo to %s: %s',
                                esc_html($table),
                                esc_html($wpdb->last_error)
                            )
                        );
                    }
                }
            },
            // v1.2.0: aggiunge codice_fiscale e relativo indice alla tabella anagrafiche.
            '1.2.0' => static function (): void {
                global $wpdb;

                $table = $wpdb->prefix . 'terzoconto_anagrafiche';

                if (! self::table_exists($table)) {
                    return;
                }

                if (! self::column_exists($table, 'codice_fiscale')) {
                    $table = esc_sql($table); 
                    $result = $wpdb->query( "ALTER TABLE {$table} ADD COLUMN codice_fiscale VARCHAR(16) NULL AFTER tipo" );
                    if ($result === false) {
                        throw new RuntimeException(
                            sprintf(
                                'Unable to add column codice_fiscale to %s: %s',
                                esc_html($table),
                                esc_html($wpdb->last_error)
                            )
                        );
                    }
                }

                if (! self::index_exists($table, 'codice_fiscale')) {
                    $table = esc_sql($table);
                    $result = $wpdb->query(
                        "ALTER TABLE {$table} ADD INDEX codice_fiscale (codice_fiscale)"
                    );
                    if ($result === false) {
                        throw new RuntimeException(
                            sprintf(
                                'Unable to add index codice_fiscale to %s: %s',
                                esc_html($table),
                                esc_html($wpdb->last_error)
                            )
                        );
                    }
                }
            },
            '1.3.0' => [self::class, 'migrate_modello_e'],
        ];
    }

    private static function run_migrations(string $current_version): void {
        $migrations = self::get_migrations();
        uksort($migrations, 'version_compare');

        foreach ($migrations as $version => $migration) {
            if (version_compare($current_version, $version, '<')
                && version_compare($version, TERZOCONTO_DB_VERSION, '<=')) {
                $migration();
            }
        }
    }

    private static function table_exists(string $table_name): bool {
        global $wpdb;
    
        $found = $wpdb->get_var(
            $wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table_name))
        );
    
        return $found === $table_name;
    }

    private static function required_tables_exist(): bool {
        global $wpdb;

        $required_tables = [
            $wpdb->prefix . 'terzoconto_movimenti',
            $wpdb->prefix . 'terzoconto_categorie_associazione',
            $wpdb->prefix . 'terzoconto_esercizi',
            $wpdb->prefix . 'terzoconto_classificazioni_annuali',
            $wpdb->prefix . 'terzoconto_categorie_modello_d',
            $wpdb->prefix . 'terzoconto_conti',
            $wpdb->prefix . 'terzoconto_raccolte_fondi',
            $wpdb->prefix . 'terzoconto_anagrafiche',
            $wpdb->prefix . 'terzoconto_settings',
            $wpdb->prefix . 'terzoconto_comunicazioni_ae',
            $wpdb->prefix . 'terzoconto_regole',
        ];

        foreach ($required_tables as $table_name) {
            if (! self::table_exists($table_name)) {
                return false;
            }
        }

        return true;
    }

    private static function column_exists(string $table_name, string $column_name): bool {
        global $wpdb;

        if (! self::table_exists($table_name)) {
            return false;
        }

       $table_name = esc_sql($table_name);

        $result = $wpdb->get_var(
            $wpdb->prepare(
                "SHOW COLUMNS FROM `$table_name` LIKE %s",
                $column_name
            )
        );

        return $result === $column_name;
    }

    private static function index_exists(string $table_name, string $index_name): bool {
        global $wpdb;

        if (! self::table_exists($table_name)) {
            return false;
        }

        $table_name = esc_sql($table_name);
        $result = $wpdb->get_var(
             $wpdb->prepare(
                "SHOW INDEX FROM `$table_name` WHERE Key_name = %s",
                $index_name
            )
        );

        return $result !== null;
    }

    private static function get_schema_statements(string $prefix, string $charset_collate): array {
        $tables = [];

        $tables["{$prefix}terzoconto_categorie_modello_d"] = "CREATE TABLE {$prefix}terzoconto_categorie_modello_d (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            area CHAR(1) NOT NULL,
            numero INT NOT NULL,
            tipo ENUM('E','U') NOT NULL,
            codice VARCHAR(10) NOT NULL,
            nome VARCHAR(191) NOT NULL,
            ordinamento INT NOT NULL DEFAULT 0,
            livello ENUM('analitica','macrovoce','comune') NOT NULL DEFAULT 'analitica',
            parent_id BIGINT UNSIGNED NULL,
            mostra_in_semplificata TINYINT(1) NOT NULL DEFAULT 0,
            PRIMARY KEY (id),
            UNIQUE KEY unique_voce (area, numero, tipo),
            KEY parent_id (parent_id)
        ) {$charset_collate};";

        $tables["{$prefix}terzoconto_esercizi"] = "CREATE TABLE {$prefix}terzoconto_esercizi (
            anno SMALLINT UNSIGNED NOT NULL,
            modalita ENUM('analitica','semplificata') NOT NULL DEFAULT 'analitica',
            PRIMARY KEY (anno)
        ) ENGINE=InnoDB {$charset_collate};";

        $tables["{$prefix}terzoconto_classificazioni_annuali"] = "CREATE TABLE {$prefix}terzoconto_classificazioni_annuali (
            anno SMALLINT UNSIGNED NOT NULL,
            categoria_associazione_id BIGINT UNSIGNED NOT NULL,
            voce_ministeriale_id BIGINT UNSIGNED NOT NULL,
            PRIMARY KEY (anno, categoria_associazione_id),
            KEY categoria_associazione_id (categoria_associazione_id),
            KEY voce_ministeriale_id (voce_ministeriale_id)
        ) ENGINE=InnoDB {$charset_collate};";

        $tables["{$prefix}terzoconto_categorie_associazione"] = "CREATE TABLE {$prefix}terzoconto_categorie_associazione (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            nome VARCHAR(191) NOT NULL,
            modello_d_id BIGINT UNSIGNED NOT NULL,
            descrizione TEXT NULL,
            attiva TINYINT(1) NOT NULL DEFAULT 1,
            PRIMARY KEY (id),
            KEY modello_d_id (modello_d_id)
        ) {$charset_collate};";

        $tables["{$prefix}terzoconto_conti"] = "CREATE TABLE {$prefix}terzoconto_conti (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            nome VARCHAR(191) NOT NULL,
            descrizione TEXT NULL,
            tracciabile TINYINT(1) NOT NULL DEFAULT 0,
            attivo TINYINT(1) NOT NULL DEFAULT 1,
            PRIMARY KEY (id)
        ) {$charset_collate};";

        $tables["{$prefix}terzoconto_raccolte_fondi"] = "CREATE TABLE {$prefix}terzoconto_raccolte_fondi (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            nome VARCHAR(191) NOT NULL,
            descrizione TEXT NULL,
            data_inizio DATE NOT NULL,
            data_fine DATE NULL,
            stato VARCHAR(20) NOT NULL DEFAULT 'aperta',
            relazione_illustrativa TEXT NULL,
            PRIMARY KEY (id)
        ) {$charset_collate};";

        $tables["{$prefix}terzoconto_movimenti"] = "CREATE TABLE {$prefix}terzoconto_movimenti (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            progressivo_annuale INT UNSIGNED NOT NULL,
            anno SMALLINT UNSIGNED NOT NULL,
            data_movimento DATE NOT NULL,
            importo DECIMAL(12,2) NOT NULL,
            tipo VARCHAR(10) NOT NULL,
            categoria_associazione_id BIGINT UNSIGNED NOT NULL,
            conto_id BIGINT UNSIGNED NOT NULL,
            raccolta_fondi_id BIGINT UNSIGNED NULL,
            anagrafica_id BIGINT UNSIGNED NULL,
            descrizione TEXT NULL,
            user_id BIGINT UNSIGNED NOT NULL,
            stato VARCHAR(20) NOT NULL DEFAULT 'attivo',
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY anno_progressivo (anno, progressivo_annuale),
            KEY categoria_associazione_id (categoria_associazione_id),
            KEY conto_id (conto_id),
            KEY raccolta_fondi_id (raccolta_fondi_id),
            KEY anagrafica_id (anagrafica_id)
        ) {$charset_collate};";

        $tables["{$prefix}terzoconto_anagrafiche"] = "CREATE TABLE {$prefix}terzoconto_anagrafiche (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tipo VARCHAR(20) NOT NULL DEFAULT 'persona',
            codice_fiscale VARCHAR(16) NULL,
            partita_iva VARCHAR(11) NULL,
            nome VARCHAR(100) NULL,
            cognome VARCHAR(100) NULL,
            ragione_sociale VARCHAR(200) NULL,
            email VARCHAR(200) NULL,
            telefono VARCHAR(50) NULL,
            indirizzo VARCHAR(200) NULL,
            cap VARCHAR(10) NULL,
            comune VARCHAR(100) NULL,
            provincia VARCHAR(2) NULL,
            created_at DATETIME NULL,
            updated_at DATETIME NULL,
            PRIMARY KEY (id),
            KEY codice_fiscale (codice_fiscale)
        ) {$charset_collate};";

        $tables["{$prefix}terzoconto_comunicazioni_ae"] = "CREATE TABLE {$prefix}terzoconto_comunicazioni_ae (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            anno INT NOT NULL,
            data_generazione DATETIME NULL,
            file_path VARCHAR(255) NULL,
            record_count INT NULL,
            utente_id BIGINT UNSIGNED NULL,
            created_at DATETIME NULL,
            PRIMARY KEY (id),
            KEY anno (anno)
        ) {$charset_collate};";

        $tables["{$prefix}terzoconto_settings"] = "CREATE TABLE {$prefix}terzoconto_settings (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            nome_ente VARCHAR(255) NULL,
            codice_fiscale VARCHAR(16) NULL,
            partita_iva VARCHAR(11) NULL,
            numero_runts VARCHAR(50) NULL,
            indirizzo VARCHAR(255) NULL,
            email VARCHAR(200) NULL,
            telefono VARCHAR(50) NULL,
            logo_url VARCHAR(255) NULL,
            created_at DATETIME NULL,
            updated_at DATETIME NULL,
            PRIMARY KEY (id)
        ) {$charset_collate};";

        $tables["{$prefix}terzoconto_regole"] = "CREATE TABLE {$prefix}terzoconto_regole (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            nome VARCHAR(191) NOT NULL,
            tipo_import VARCHAR(30) NOT NULL,
            criterio TEXT NOT NULL,
            categoria_associazione_id BIGINT UNSIGNED NULL,
            conto_id BIGINT UNSIGNED NULL,
            priorita INT NOT NULL DEFAULT 0,
            attiva TINYINT(1) NOT NULL DEFAULT 1,
            PRIMARY KEY (id)
        ) {$charset_collate};";

        return $tables;
    }

    private static function maybe_seed_defaults(): void {
        $seeded_version = get_option(self::SEED_VERSION_OPTION, '');

        if (
            $seeded_version !== false
            && version_compare((string) $seeded_version, TERZOCONTO_DB_VERSION, '>=')
        ) {
            return;
        }

        self::seed_defaults();
        update_option(self::SEED_VERSION_OPTION, TERZOCONTO_DB_VERSION, false);
    }

    private static function migrate_modello_e(): void {
        global $wpdb;

        $catalogo = $wpdb->prefix . 'terzoconto_categorie_modello_d';
        $categorie = $wpdb->prefix . 'terzoconto_categorie_associazione';
        $movimenti = $wpdb->prefix . 'terzoconto_movimenti';
        $esercizi = $wpdb->prefix . 'terzoconto_esercizi';
        $annuali = $wpdb->prefix . 'terzoconto_classificazioni_annuali';
        $nuovi_id = self::get_available_catalog_ids( $catalogo );

        $gestione = [
            'A' => [
                'U' => [5, __('Uscite da attività di interesse generale', 'terzoconto-rendiconto-ets')],
                'E' => [10, __('Entrate da attività di interesse generale', 'terzoconto-rendiconto-ets')],
            ],
            'B' => [
                'U' => [5, __('Uscite da attività diverse', 'terzoconto-rendiconto-ets')],
                'E' => [6, __('Entrate da attività diverse', 'terzoconto-rendiconto-ets')],
            ],
            'C' => [
                'U' => [3, __('Uscite da attività di raccolta fondi', 'terzoconto-rendiconto-ets')],
                'E' => [3, __('Entrate da attività di raccolta fondi', 'terzoconto-rendiconto-ets')],
            ],
            'D' => [
                'U' => [5, __('Uscite da attività finanziarie e patrimoniali', 'terzoconto-rendiconto-ets')],
                'E' => [5, __('Entrate da attività finanziarie e patrimoniali', 'terzoconto-rendiconto-ets')],
            ],
            'E' => [
                'U' => [5, __('Uscite di supporto generale', 'terzoconto-rendiconto-ets')],
                'E' => [2, __('Entrate di supporto generale', 'terzoconto-rendiconto-ets')],
            ],
        ];

        foreach ($gestione as $area => $tipi) {
            foreach ($tipi as $tipo => [$ultimo_numero, $nome]) {
                $parent_id = self::upsert_voce_ministeriale( $catalogo, $nuovi_id, $area, 0, $tipo, $nome, 0, 'macrovoce' );
                self::query_or_fail($wpdb->prepare(
                    "UPDATE {$catalogo} SET parent_id = %s,
                        mostra_in_semplificata = CASE
                            WHEN area = 'A' AND tipo = 'E' AND numero IN (4, 5) THEN 1
                            WHEN area = 'C' AND numero = 2 THEN 1
                            ELSE 0
                        END
                     WHERE area = %s AND tipo = %s AND numero BETWEEN 1 AND %d",
                    $parent_id,
                    $area,
                    $tipo,
                    $ultimo_numero
                ));
            }
        }

        $patrimonio = [
            'U' => [
                __('Uscite da investimenti in immobilizzazioni o da deflussi di capitale di terzi', 'terzoconto-rendiconto-ets'),
                __('Investimenti in immobilizzazioni inerenti alle attività di interesse generale', 'terzoconto-rendiconto-ets'),
                __('Investimenti in immobilizzazioni inerenti alle attività diverse', 'terzoconto-rendiconto-ets'),
                __('Investimenti in attività finanziarie e patrimoniali', 'terzoconto-rendiconto-ets'),
                __('Rimborso di finanziamenti per quota capitale e di prestiti', 'terzoconto-rendiconto-ets'),
            ],
            'E' => [
                __('Entrate da disinvestimenti in immobilizzazioni o da flussi di capitale di terzi', 'terzoconto-rendiconto-ets'),
                __('Disinvestimenti di immobilizzazioni inerenti alle attività di interesse generale', 'terzoconto-rendiconto-ets'),
                __('Disinvestimenti di immobilizzazioni inerenti alle attività diverse', 'terzoconto-rendiconto-ets'),
                __('Disinvestimenti di attività finanziarie e patrimoniali', 'terzoconto-rendiconto-ets'),
                __('Ricevimento di finanziamenti e di prestiti', 'terzoconto-rendiconto-ets'),
            ],
        ];

        foreach ($patrimonio as $tipo => $voci) {
            $parent_id = self::upsert_voce_ministeriale( $catalogo, $nuovi_id, 'F', 0, $tipo, $voci[0], 0, 'macrovoce' );
            foreach (array_slice($voci, 1, null, true) as $numero => $nome) {
                self::upsert_voce_ministeriale( $catalogo, $nuovi_id, 'F', $numero, $tipo, $nome, $numero, 'analitica', $parent_id );
            }
        }

        self::upsert_voce_ministeriale(
            $catalogo, $nuovi_id, 'T', 1, 'U',
            __( 'Imposte della gestione', 'terzoconto-rendiconto-ets' ),
            1, 'comune'
        );
        self::upsert_voce_ministeriale(
            $catalogo, $nuovi_id, 'T', 2, 'U',
            __( 'Imposte su investimenti, disinvestimenti e finanziamenti', 'terzoconto-rendiconto-ets' ),
            2, 'comune'
        );

        self::query_or_fail(
            "INSERT INTO {$esercizi} (anno, modalita)
             SELECT DISTINCT anno, 'analitica' FROM {$movimenti} WHERE anno BETWEEN 1 AND 9999
             ON DUPLICATE KEY UPDATE modalita = {$esercizi}.modalita"
        );
        self::query_or_fail(
            "INSERT INTO {$annuali} (anno, categoria_associazione_id, voce_ministeriale_id)
             SELECT anni.anno, ca.id, md.id
             FROM (SELECT DISTINCT anno FROM {$movimenti} WHERE anno BETWEEN 1 AND 9999) anni
             CROSS JOIN {$categorie} ca
             INNER JOIN {$catalogo} md ON md.id = ca.modello_d_id
             WHERE md.livello IN ('analitica', 'comune')
             ON DUPLICATE KEY UPDATE voce_ministeriale_id = {$annuali}.voce_ministeriale_id"
        );
    }

    private static function upsert_voce_ministeriale(
        string $table,
        Generator $nuovi_id,
        string $area,
        int $numero,
        string $tipo,
        string $nome,
        int $ordinamento,
        ?string $livello = null,
        ?string $parent_id = null
    ): string {
        global $wpdb;

        // Il nome della tabella proviene dall'installer e usa il prefisso di WordPress.
        $id = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT id FROM {$table} WHERE area = %s AND numero = %d AND tipo = %s",
                $area,
                $numero,
                $tipo
            )
        );
        if ( '' !== $wpdb->last_error ) {
            throw new RuntimeException( $wpdb->last_error );
        }

        if ( null !== $id ) {
            if ( null !== $livello ) {
                $aggiornata = $wpdb->update(
                    $table,
                    array(
                        'livello'   => $livello,
                        'parent_id' => $parent_id,
                    ),
                    array( 'id' => $id ),
                    array( '%s', '%s' ),
                    array( '%s' )
                );
                if ( false === $aggiornata ) {
                    throw new RuntimeException( $wpdb->last_error );
                }
            }
            return (string) $id;
        }

        $id = $nuovi_id->current();
        $nuovi_id->next();
        $inserita = $wpdb->insert(
            $table,
            array(
                'id'          => $id,
                'area'        => $area,
                'numero'      => $numero,
                'tipo'        => $tipo,
                'codice'      => $area . $numero,
                'nome'        => $nome,
                'ordinamento' => $ordinamento,
                'livello'     => $livello ?? 'analitica',
                'parent_id'   => $parent_id,
            ),
            array( '%d', '%s', '%d', '%s', '%s', '%s', '%d', '%s', '%s' )
        );
        if ( false === $inserita ) {
            throw new RuntimeException( $wpdb->last_error );
        }
        return (string) $id;
    }

    private static function get_available_catalog_ids( string $catalogo ): Generator {
        global $wpdb;

        $categorie = $wpdb->prefix . 'terzoconto_categorie_associazione';
        $id_riservati = $wpdb->get_col(
            "SELECT id FROM {$catalogo}
             UNION
             SELECT modello_d_id FROM {$categorie}"
        );
        if ( '' !== $wpdb->last_error ) {
            throw new RuntimeException( $wpdb->last_error );
        }

        // Anche un riferimento orfano riserva il suo ID senza creare una voce di catalogo.
        $riservati = array_fill_keys( $id_riservati, true );
        for ( $id = 1; ; $id++ ) {
            if ( ! isset( $riservati[ $id ] ) ) {
                yield $id;
            }
        }
    }

    private static function query_or_fail(string $sql): void {
        global $wpdb;

        if ($wpdb->query($sql) === false) {
            throw new RuntimeException($wpdb->last_error);
        }
    }

    private static function seed_defaults(): void {
        global $wpdb;

        $categorie_modello_d_table = $wpdb->prefix . 'terzoconto_categorie_modello_d';
        $categorie_associazione_table = $wpdb->prefix . 'terzoconto_categorie_associazione';
        $conti_table = $wpdb->prefix . 'terzoconto_conti';
        $nuovi_id = self::get_available_catalog_ids( $categorie_modello_d_table );

        $model_d = [
            ['A', 1, 'U', __('Materie prime, sussidiarie, di consumo e di merci', 'terzoconto-rendiconto-ets')],
            ['A', 2, 'U', __('Servizi', 'terzoconto-rendiconto-ets')],
            ['A', 3, 'U', __('Godimento beni di terzi', 'terzoconto-rendiconto-ets')],
            ['A', 4, 'U', __('Personale', 'terzoconto-rendiconto-ets')],
            ['A', 5, 'U', __('Uscite diverse di gestione', 'terzoconto-rendiconto-ets')],
            ['B', 1, 'U', __('Materie prime, sussidiarie, di consumo e di merci', 'terzoconto-rendiconto-ets')],
            ['B', 2, 'U', __('Servizi', 'terzoconto-rendiconto-ets')],
            ['B', 3, 'U', __('Godimento beni di terzi', 'terzoconto-rendiconto-ets')],
            ['B', 4, 'U', __('Personale', 'terzoconto-rendiconto-ets')],
            ['B', 5, 'U', __('Uscite diverse di gestione', 'terzoconto-rendiconto-ets')],
            ['C', 1, 'U', __('Uscite per raccolte fondi abituali', 'terzoconto-rendiconto-ets')],
            ['C', 2, 'U', __('Uscite per raccolte fondi occasionali', 'terzoconto-rendiconto-ets')],
            ['C', 3, 'U', __('Altre uscite', 'terzoconto-rendiconto-ets')],
            ['D', 1, 'U', __('Su rapporti bancari', 'terzoconto-rendiconto-ets')],
            ['D', 2, 'U', __('Su investimenti finanziari', 'terzoconto-rendiconto-ets')],
            ['D', 3, 'U', __('Su patrimonio edilizio', 'terzoconto-rendiconto-ets')],
            ['D', 4, 'U', __('Su altri beni patrimoniali', 'terzoconto-rendiconto-ets')],
            ['D', 5, 'U', __('Altre uscite', 'terzoconto-rendiconto-ets')],
            ['E', 1, 'U', __('Materie prime, sussidiarie, di consumo e di merci', 'terzoconto-rendiconto-ets')],
            ['E', 2, 'U', __('Servizi', 'terzoconto-rendiconto-ets')],
            ['E', 3, 'U', __('Godimento beni di terzi', 'terzoconto-rendiconto-ets')],
            ['E', 4, 'U', __('Personale', 'terzoconto-rendiconto-ets')],
            ['E', 5, 'U', __('Altre uscite', 'terzoconto-rendiconto-ets')],
            ['A', 1, 'E', __('Entrate da quote associative e apporti dei fondatori', 'terzoconto-rendiconto-ets')],
            ['A', 2, 'E', __('Entrate dagli associati per attività mutuali', 'terzoconto-rendiconto-ets')],
            ['A', 3, 'E', __('Entrate per prestazioni e cessioni ad associati e fondatori', 'terzoconto-rendiconto-ets')],
            ['A', 4, 'E', __('Erogazioni liberali', 'terzoconto-rendiconto-ets')],
            ['A', 5, 'E', __('Entrate del 5 per mille', 'terzoconto-rendiconto-ets')],
            ['A', 6, 'E', __('Contributi da soggetti privati', 'terzoconto-rendiconto-ets')],
            ['A', 7, 'E', __('Entrate per prestazioni e cessioni a terzi', 'terzoconto-rendiconto-ets')],
            ['A', 8, 'E', __('Contributi da enti pubblici', 'terzoconto-rendiconto-ets')],
            ['A', 9, 'E', __('Entrate da contratti con enti pubblici', 'terzoconto-rendiconto-ets')],
            ['A', 10, 'E', __('Altre entrate', 'terzoconto-rendiconto-ets')],
            ['B', 1, 'E', __('Entrate per prestazioni e cessioni ad associati e fondatori', 'terzoconto-rendiconto-ets')],
            ['B', 2, 'E', __('Contributi da soggetti privati', 'terzoconto-rendiconto-ets')],
            ['B', 3, 'E', __('Entrate per prestazioni e cessioni a terzi', 'terzoconto-rendiconto-ets')],
            ['B', 4, 'E', __('Contributi da enti pubblici', 'terzoconto-rendiconto-ets')],
            ['B', 5, 'E', __('Entrate da contratti con enti pubblici', 'terzoconto-rendiconto-ets')],
            ['B', 6, 'E', __('Altre entrate', 'terzoconto-rendiconto-ets')],
            ['C', 1, 'E', __('Entrate da raccolte fondi abituali', 'terzoconto-rendiconto-ets')],
            ['C', 2, 'E', __('Entrate da raccolte fondi occasionali', 'terzoconto-rendiconto-ets')],
            ['C', 3, 'E', __('Altre entrate', 'terzoconto-rendiconto-ets')],
            ['D', 1, 'E', __('Da rapporti bancari', 'terzoconto-rendiconto-ets')],
            ['D', 2, 'E', __('Da altri investimenti finanziari', 'terzoconto-rendiconto-ets')],
            ['D', 3, 'E', __('Da patrimonio edilizio', 'terzoconto-rendiconto-ets')],
            ['D', 4, 'E', __('Da altri beni patrimoniali', 'terzoconto-rendiconto-ets')],
            ['D', 5, 'E', __('Altre entrate', 'terzoconto-rendiconto-ets')],
            ['E', 1, 'E', __('Entrate da distacco del personale', 'terzoconto-rendiconto-ets')],
            ['E', 2, 'E', __('Altre entrate di supporto generale', 'terzoconto-rendiconto-ets')],
        ];

        foreach ($model_d as $index => [$area, $numero, $tipo, $nome]) {
            self::upsert_voce_ministeriale( $categorie_modello_d_table, $nuovi_id, $area, $numero, $tipo, $nome, $index + 1 );
        }

        $categorie_assoc_count = (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM {$categorie_associazione_table}"
        );

        if ($categorie_assoc_count === 0) {
            self::query_or_fail(
                "INSERT INTO {$categorie_associazione_table} (nome, modello_d_id, attiva)
                 SELECT nome, id, 1 FROM {$categorie_modello_d_table}
                 WHERE area IN ('A', 'B', 'C', 'D', 'E') AND numero > 0
                 ORDER BY ordinamento ASC"
            );
        }

        $accounts = ['Cassa', 'Conto corrente', 'PayPal', 'Satispay'];

        foreach ($accounts as $account) {
            $exists = $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT id FROM {$conti_table} WHERE nome = %s",
                    $account
                )
            );

            if (! $exists) {
                if ($wpdb->insert($conti_table, ['nome' => $account, 'attivo' => 1], ['%s', '%d']) === false) {
                    throw new RuntimeException($wpdb->last_error);
                }
            }
        }
    }

    public static function register_attachment_taxonomy(): void {
        register_taxonomy('terzoconto_allegato_movimento', 'attachment', [
            'labels' => [
                'name' => __('Allegati TerzoConto', 'terzoconto-rendiconto-ets'),
                'singular_name' => __('Allegato Movimento', 'terzoconto-rendiconto-ets'),
            ],
            'public' => false,
            'show_ui' => false,
            'rewrite' => false,
            'hierarchical' => false,
        ]);
    }
}
