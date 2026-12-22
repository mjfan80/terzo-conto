<?php

// Eseguire con wp eval-file su un'installazione WordPress di prova vuota.
if (! defined('WP_CLI') || ! WP_CLI || getenv('TERZOCONTO_TEST_DISPOSABLE') !== '1') {
    exit("Usare WP-CLI con TERZOCONTO_TEST_DISPOSABLE=1 su un database di prova.\n");
}

global $wpdb;

$prefix = $wpdb->prefix . 'terzoconto_';
$tabelle = $wpdb->get_col($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($prefix) . '%'));
if ($tabelle || $wpdb->last_error !== '' || get_option('terzoconto_db_version') !== false) {
    WP_CLI::error('Il database deve essere privo di tabelle e configurazione Terzo Conto.');
}

require_once dirname(__DIR__) . '/terzo-conto.php';

$verifica = static function (bool $condizione, string $messaggio): void {
    if (! $condizione) {
        WP_CLI::error($messaggio);
    }
};
$esegui = static function (string $sql) use ($wpdb, $verifica): void {
    $verifica($wpdb->query($sql) !== false, 'Errore nella fixture SQL: ' . $wpdb->last_error);
};

$catalogo = $prefix . 'categorie_modello_d';
$categorie = $prefix . 'categorie_associazione';
$movimenti = $prefix . 'movimenti';
$annuali = $prefix . 'classificazioni_annuali';
$esercizi = $prefix . 'esercizi';

$repo_categorie = new TerzoConto_Categorie_Repository();
$repo_esercizi = new TerzoConto_Esercizi_Repository();
$repo_movimenti = new TerzoConto_Movimenti_Repository();
$report = new TerzoConto_Report_Service();
$catalogo_legacy = static function () use ($wpdb, $catalogo): array {
    return $wpdb->get_results(
        "SELECT id, area, numero, tipo, codice, nome, ordinamento FROM {$catalogo}
         WHERE area IN ('A', 'B', 'C', 'D', 'E') AND numero > 0 ORDER BY id",
        ARRAY_A
    );
};

TerzoConto_Installer::install();
$verifica(get_option('terzoconto_db_version') === TERZOCONTO_DB_VERSION, 'Installazione nuova incompleta.');
$verifica(count($repo_categorie->get_associazione()) === 49, 'Il seed associativo deve conservare le sole 49 voci iniziali.');
$verifica($repo_esercizi->get(2026) === null, 'Installazione vuota con esercizio spurio.');

$voci = $repo_categorie->get_catalogo_ministeriale('semplificata', true);
$voci_per_id = array_column($voci, null, 'id');
$id_per_codice = [];
$speciali = [];
$conteggi = ['analitica' => 0, 'macrovoce' => 0, 'comune' => 0];
foreach ($voci as $voce) {
    $codice = $voce['tipo'] . $voce['codice'];
    $id_per_codice[$codice] = (int) $voce['id'];
    $conteggi[$voce['livello']]++;
    if ((int) $voce['mostra_in_semplificata'] === 1) {
        $speciali[] = $codice;
    }

    if ($voce['livello'] === 'analitica') {
        $padre = $voci_per_id[$voce['parent_id']] ?? [];
        $verifica(($padre['livello'] ?? '') === 'macrovoce'
            && $padre['area'] === $voce['area'] && $padre['tipo'] === $voce['tipo'], "Padre errato per {$codice}.");
    } else {
        $verifica($voce['parent_id'] === null, "Radice non valida per {$codice}.");
    }
}
sort($speciali);
$verifica($conteggi === ['analitica' => 57, 'macrovoce' => 12, 'comune' => 2], 'Composizione del catalogo errata.');
$verifica($speciali === ['EA4', 'EA5', 'EC2', 'UC2'], 'Sottovoci di servizio errate.');
$verifica(count($repo_categorie->get_catalogo_ministeriale('analitica')) === 59, 'Il catalogo analitico contiene macrovoci.');
$verifica(count($repo_categorie->get_catalogo_ministeriale('semplificata')) === 18, 'Vista semplificata di base errata.');
$verifica(count($repo_categorie->get_modello_d()) === 49, 'Il lettore storico deve restituire 49 voci.');
WP_CLI::log('OK installazione nuova, livelli, padri, voci condivise e selezioni per modalità');

// Ricostruisce lo schema 1.1.0 solo sulle tabelle di prova create sopra.
$esegui("DROP TABLE {$annuali}, {$esercizi}");
$esegui("DELETE FROM {$catalogo} WHERE NOT (area IN ('A','B','C','D','E') AND numero > 0)");
$esegui("ALTER TABLE {$catalogo} DROP INDEX parent_id, DROP COLUMN parent_id,
         DROP COLUMN livello, DROP COLUMN mostra_in_semplificata");
update_option('terzoconto_db_version', '1.1.0');
// Simula una ripresa dopo il seed storico. Il prossimo ID automatico è quello
// che la vecchia migrazione assegnerebbe alla sua prima macrovoce.
update_option('terzoconto_seed_version', TERZOCONTO_DB_VERSION);

$id_ea4 = $id_per_codice['EA4'];
$id_ea4_storico = $id_ea4 + 10000;
$categoria_id = (int) $wpdb->get_var("SELECT id FROM {$categorie} WHERE modello_d_id = {$id_ea4}") + 10000;
$esegui("UPDATE {$catalogo} SET id = {$id_ea4_storico} WHERE id = {$id_ea4}");
$esegui("UPDATE {$categorie} SET id = {$categoria_id}, modello_d_id = {$id_ea4_storico}, nome = 'Donazioni ETS'
         WHERE modello_d_id = {$id_ea4}");

// Il primo ID automatico e altri ID liberi devono restare riservati.
$esegui("ALTER TABLE {$catalogo} AUTO_INCREMENT = 20000");
$stato_catalogo = $wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS LIKE %s', $wpdb->esc_like($catalogo)), ARRAY_A);
$verifica((int) ($stato_catalogo['Auto_increment'] ?? 0) === 20000, 'Primo ID automatico della fixture inatteso.');
$categorie_orfane = [];
foreach ([$id_ea4, 20000, 20011, 20060, '18446744073709551615'] as $riferimento) {
    $verifica($wpdb->insert($categorie, [
        'nome' => "Riferimento orfano {$riferimento}",
        'modello_d_id' => $riferimento,
    ], ['%s', '%s']) !== false, 'Creazione categoria orfana fallita.');
    $categorie_orfane[$riferimento] = (int) $wpdb->insert_id;
}
$verifica($repo_movimenti->create([
    'data_movimento' => '2026-03-09',
    'tipo' => 'uscita',
    'importo' => '25.00',
    'categoria_associazione_id' => $categorie_orfane[20000],
    'conto_id' => 1,
    'descrizione' => 'Movimento storico con riferimento ministeriale orfano',
]), 'Creazione movimento orfano fallita.');

foreach ([2025 => '30.00', 2026 => '125.00'] as $anno => $importo) {
    $verifica($repo_movimenti->create([
        'data_movimento' => "{$anno}-03-10",
        'tipo' => 'entrata',
        'importo' => $importo,
        'categoria_associazione_id' => $categoria_id,
        'conto_id' => 1,
        'descrizione' => 'Fixture migrazione',
    ]), 'Creazione movimento storico fallita.');
}

wp_set_current_user((int) get_users(['role' => 'administrator', 'fields' => 'ID', 'number' => 1])[0]);
$repo_raccolte = new TerzoConto_Raccolte_Repository();
$admin = new TerzoConto_Admin(
    $repo_movimenti,
    new TerzoConto_Movimenti_Service($repo_movimenti, $repo_raccolte),
    $repo_categorie,
    new TerzoConto_Conti_Repository(),
    $repo_raccolte,
    new TerzoConto_Anagrafiche_Repository(),
    new TerzoConto_Import_Service(),
    $report
);
$_GET['year'] = '2026';
$_GET['tab'] = 'modello_d';
$render_d = static function () use ($admin): string {
    ob_start();
    $admin->render_report();
    return (string) ob_get_clean();
};

$voci_prima = $catalogo_legacy();
$categorie_prima = $repo_categorie->get_associazione();
$leggi_categorie = static function () use ($wpdb, $categorie): array {
    return $wpdb->get_results("SELECT * FROM {$categorie} ORDER BY id", ARRAY_A);
};
$categorie_storiche = $leggi_categorie();
$verifica_orfani = static function () use ($wpdb, $catalogo, $categorie, $annuali, $categorie_orfane, $verifica): void {
    $ids = implode(',', $categorie_orfane);
    $verifica((string) $wpdb->get_var("SELECT COUNT(*) FROM {$categorie} ca
        JOIN {$catalogo} md ON md.id = ca.modello_d_id WHERE ca.id IN ({$ids})") === '0',
        'Una nuova voce ha acquisito un ID referenziato da una categoria orfana.');
    $verifica((string) $wpdb->get_var("SELECT COUNT(*) FROM {$annuali} WHERE categoria_associazione_id IN ({$ids})") === '0',
        'Una categoria orfana ha acquisito una mappatura annuale.');
};
$movimenti_prima = $repo_movimenti->get_all();
$dati_prima = $report->get_dati_modello_d(2026);
$html_prima = $render_d();
$verifica($dati_prima['A']['E'][3]['corrente'] === 125.0
    && $dati_prima['A']['E'][3]['precedente'] === 30.0, 'La fixture non entra nel rendiconto D.');

TerzoConto_Installer::install_or_update();
$verifica(get_option('terzoconto_db_version') === TERZOCONTO_DB_VERSION, 'Aggiornamento 1.1.0 incompleto.');
$verifica($catalogo_legacy() === $voci_prima, 'ID, codici o etichette del catalogo storico alterati.');
$verifica_orfani();
$verifica($repo_categorie->get_associazione() === $categorie_prima, 'Categorie associative alterate.');
$verifica($leggi_categorie() === $categorie_storiche, 'Dati delle categorie storiche alterati.');
$verifica($repo_movimenti->get_all() === $movimenti_prima, 'Movimenti storici alterati.');
$verifica(count($repo_categorie->get_catalogo_ministeriale('semplificata', true)) === 71, 'Voci estranee nel catalogo aggiornato.');
foreach ([2025, 2026] as $anno) {
    $verifica($repo_esercizi->get($anno)['modalita'] === 'analitica', "Modalità storica errata per {$anno}.");
    $verifica((int) $repo_esercizi->get_classificazione($anno, $categoria_id)['id'] === $id_ea4_storico,
        "Snapshot storico errato per {$anno}.");
}
$verifica((int) $wpdb->get_var("SELECT COUNT(*) FROM {$annuali}") === 98, 'Snapshot incompleto.');
$dopo = $report->get_dati_modello_d(2026);
$verifica($dopo === $dati_prima && $render_d() === $html_prima, 'Il prospetto D è cambiato dopo l’upgrade.');
WP_CLI::log('OK upgrade 1.1.0, ID e storico preservati, dati e HTML del D invariati');

$id_macro = (int) $wpdb->get_var("SELECT id FROM {$catalogo} WHERE area = 'A' AND numero = 0 AND tipo = 'E'");
$id_imposte = (int) $wpdb->get_var("SELECT id FROM {$catalogo} WHERE area = 'T' AND numero = 1 AND tipo = 'U'");
$id_ea5 = $id_per_codice['EA5'];
$categoria_ea5 = (int) $wpdb->get_var("SELECT id FROM {$categorie} WHERE modello_d_id = {$id_ea5}");
$verifica($categoria_ea5 > 0, 'Categoria della fixture EA5 mancante.');
$verifica(! $repo_esercizi->set_modalita(2025, 'semplificata'), 'Semplificata disponibile prima del 2026.');
$verifica(! $repo_esercizi->create(2024, 'semplificata'), 'Creato un esercizio semplificato ante 2026.');
$verifica(! $repo_esercizi->set_classificazione(2026, $categoria_id, $id_macro), 'Macrovoce accettata in analitica.');
$verifica($repo_esercizi->set_modalita(2026, 'semplificata'), '2026 semplificato rifiutato.');
$verifica($repo_esercizi->get_modalita_proposta(2027) === 'semplificata', 'Modalità precedente non proposta.');
$verifica($repo_esercizi->create(2027, $repo_esercizi->get_modalita_proposta(2027)), 'Creazione esercizio fallita.');
$verifica((int) $repo_esercizi->get_classificazione(2027, $categoria_id)['id'] === $id_ea4_storico, 'Mappatura del nuovo esercizio non inizializzata.');
$verifica($repo_esercizi->get_classificazione(2027, $categorie_orfane[20000]) === null, 'Un riferimento orfano ha prodotto una mappatura.');
$verifica(! $repo_esercizi->set_classificazione(2027, 999999, $id_macro), 'Categoria inesistente accettata.');
$verifica(! $repo_esercizi->set_classificazione(2027, $categoria_id, 999999), 'Voce inesistente accettata.');
$verifica(! $repo_esercizi->set_classificazione(2028, $categoria_id, $id_macro), 'Esercizio inesistente accettato.');
$verifica($repo_esercizi->set_classificazione(2027, $categoria_id, $id_imposte), 'Voce fiscale comune rifiutata.');
$verifica($repo_esercizi->set_classificazione(2027, $categoria_id, $id_ea4_storico), 'Foglia D rifiutata in semplificata.');
$verifica(! $repo_esercizi->set_classificazione(2026, $categoria_id, $id_macro), 'Macrovoce ammessa su una categoria con storico.');
$verifica($repo_esercizi->set_classificazione(2026, $categoria_ea5, $id_macro), 'Macrovoce rifiutata per categoria senza movimenti.');
$verifica(! $repo_esercizi->set_modalita(2026, 'analitica'), 'Conversione in analitica con una macrovoce.');
$verifica((int) $repo_esercizi->get_classificazione(2025, $categoria_id)['id'] === $id_ea4_storico,
    'La scrittura annuale ha modificato un altro esercizio.');
$verifica($repo_categorie->get_associazione() === $categorie_prima, 'La scrittura annuale ha alterato il campo legacy.');

$snapshot = static function () use ($wpdb, $catalogo, $annuali, $esercizi): array {
    return [
        $wpdb->get_results("SELECT * FROM {$catalogo} ORDER BY id", ARRAY_A),
        $wpdb->get_results("SELECT * FROM {$annuali} ORDER BY anno, categoria_associazione_id", ARRAY_A),
        $wpdb->get_results("SELECT * FROM {$esercizi} ORDER BY anno", ARRAY_A),
    ];
};
$prima_della_ripetizione = $snapshot();
update_option('terzoconto_db_version', '1.1.0');
update_option('terzoconto_seed_version', '1.1.0');
TerzoConto_Installer::install_or_update();
$verifica(get_option('terzoconto_db_version') === TERZOCONTO_DB_VERSION
    && $snapshot() === $prima_della_ripetizione, 'Ripetizione della migrazione distruttiva.');
$verifica_orfani();
$verifica($leggi_categorie() === $categorie_storiche && $repo_movimenti->get_all() === $movimenti_prima,
    'La ripetizione ha modificato categorie o movimenti storici.');
$verifica($render_d() === $html_prima, 'Classificazione annuale visibile prematuramente nel D esistente.');
$verifica($repo_esercizi->set_classificazione(2026, $categoria_ea5, $id_ea5)
    && $repo_esercizi->set_modalita(2026, 'analitica'), 'Conversione con sole foglie rifiutata.');

// Una voce ministeriale mancante può essere reinserita già dal seed storico.
$esegui("DELETE FROM {$annuali} WHERE categoria_associazione_id = {$categoria_ea5}");
$esegui("DELETE FROM {$catalogo} WHERE id = {$id_ea5}");
$esegui("ALTER TABLE {$catalogo} AUTO_INCREMENT = 30000");
$verifica($wpdb->insert($categorie, [
    'nome' => 'Riferimento orfano sul prossimo ID automatico',
    'modello_d_id' => 30000,
]) !== false, 'Creazione categoria orfana del seed fallita.');
$categoria_orfana_seed = (int) $wpdb->insert_id;
$categorie_prima_del_seed = $leggi_categorie();
update_option('terzoconto_db_version', '1.1.0');
update_option('terzoconto_seed_version', '1.1.0');
TerzoConto_Installer::install_or_update();
$verifica(get_option('terzoconto_db_version') === TERZOCONTO_DB_VERSION, 'Upgrade con voce ministeriale mancante fallito.');
$id_ea5_nuovo = (int) $wpdb->get_var("SELECT id FROM {$catalogo} WHERE area = 'A' AND numero = 5 AND tipo = 'E'");
$verifica($id_ea5_nuovo > 0 && ! in_array($id_ea5_nuovo, [$id_ea5, 30000], true),
    'Il seed ha reinserito EA5 con un ID orfano.');
$verifica((string) $wpdb->get_var("SELECT COUNT(*) FROM {$catalogo} WHERE id IN ({$id_ea5}, 30000)") === '0',
    'Il seed ha riutilizzato un ID orfano.');
$verifica((string) $wpdb->get_var("SELECT COUNT(*) FROM {$annuali}
    WHERE categoria_associazione_id IN ({$categoria_ea5}, {$categoria_orfana_seed})") === '0',
    'Il seed ha permesso una classificazione annuale di riferimenti orfani.');
$verifica($leggi_categorie() === $categorie_prima_del_seed && $repo_movimenti->get_all() === $movimenti_prima,
    'Il seed ha modificato categorie o movimenti storici.');
$verifica(count($repo_categorie->get_catalogo_ministeriale('semplificata', true)) === 71, 'Voci estranee dopo il ripristino del seed.');

// Simula una successiva estensione partendo da un catalogo privo della seconda voce fiscale.
$id_t2 = (int) $wpdb->get_var("SELECT id FROM {$catalogo} WHERE area = 'T' AND numero = 2 AND tipo = 'U'");
$verifica($id_t2 > 0, 'Voce fiscale della fixture mancante.');
$esegui("DELETE FROM {$catalogo} WHERE id = {$id_t2}");
$esegui("ALTER TABLE {$catalogo} AUTO_INCREMENT = 40000");
foreach ([$id_t2, 40000] as $riferimento) {
    $verifica($wpdb->insert($categorie, [
        'nome' => "Riferimento orfano prima dell'estensione {$riferimento}",
        'modello_d_id' => $riferimento,
    ]) !== false, 'Creazione categoria orfana prima dell’estensione fallita.');
}
[$catalogo_prima_estensione, $annuali_prima_estensione, $esercizi_prima_estensione] = $snapshot();
$categorie_prima_estensione = $leggi_categorie();
update_option('terzoconto_db_version', '1.2.0');
TerzoConto_Installer::install_or_update();
[$catalogo_esteso, $annuali_dopo_estensione, $esercizi_dopo_estensione] = $snapshot();
$nuove_voci = array_values(array_filter($catalogo_esteso, static function (array $voce): bool {
    return $voce['area'] === 'T' && (int) $voce['numero'] === 2;
}));
$verifica(get_option('terzoconto_db_version') === TERZOCONTO_DB_VERSION && count($nuove_voci) === 1,
    'Estensione successiva del catalogo fallita.');
$id_voce_estensione = (int) $nuove_voci[0]['id'];
$verifica($id_voce_estensione > 0 && ! in_array($id_voce_estensione, [$id_t2, 40000], true),
    'L’estensione ha assegnato un ID orfano.');
$voci_precedenti = array_values(array_filter($catalogo_esteso, static function (array $voce) use ($id_voce_estensione): bool {
    return (int) $voce['id'] !== $id_voce_estensione;
}));
$verifica($voci_precedenti === $catalogo_prima_estensione && $annuali_dopo_estensione === $annuali_prima_estensione
    && $esercizi_dopo_estensione === $esercizi_prima_estensione && $leggi_categorie() === $categorie_prima_estensione
    && $repo_movimenti->get_all() === $movimenti_prima, 'L’estensione ha modificato riferimenti o dati storici.');

// A schema 1.3.0 un collegamento già acquisito è indistinguibile da uno valido.
$id_f1 = (int) $wpdb->get_var("SELECT id FROM {$catalogo} WHERE area = 'F' AND numero = 1 AND tipo = 'U'");
$verifica($id_f1 > 0 && $wpdb->insert($categorie, ['nome' => 'Categoria già migrata', 'modello_d_id' => $id_f1]) !== false,
    'Creazione fixture del database già aggiornato fallita.');
$id_categoria_migrata = (int) $wpdb->insert_id;
$esegui("INSERT INTO {$annuali} (anno, categoria_associazione_id, voce_ministeriale_id)
         VALUES (2026, {$id_categoria_migrata}, {$id_f1})");
$gia_aggiornato = $snapshot();
$categorie_gia_aggiornate = $leggi_categorie();
TerzoConto_Installer::install_or_update();
TerzoConto_Installer::install();
$verifica($snapshot() === $gia_aggiornato && $leggi_categorie() === $categorie_gia_aggiornate
    && $repo_movimenti->get_all() === $movimenti_prima, 'Il database già aggiornato è stato modificato.');
WP_CLI::log('OK riferimenti orfani nel seed storico, estensione successiva e database già aggiornato');
WP_CLI::success('Migrazione ripetibile, riferimenti orfani preservati e compatibilità D verificate.');
