<?php
/**
 * Verifiche di integrazione delle interfacce e della classificazione annuale.
 *
 * @package TerzoConto
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require __DIR__ . '/modello-e-phase2.php';

$admin_esercizi = new TerzoConto_Admin_Esercizi( $repo_esercizi );
$admin_categorie = new TerzoConto_Admin_Categorie( $repo_categorie, $repo_esercizi );
$admin_esercizi->hooks();
$admin_categorie->hooks();

$invia = static function ( string $azione, array $campi, string $nonce ) use ( $verifica ): string {
	$_POST = wp_slash( $campi + array( '_wpnonce' => $nonce ) );
	$_REQUEST = $_POST;
	$url = '';
	$cattura = static function ( string $location ) use ( &$url ): string {
		$url = $location;
		throw new RuntimeException( 'fixture_redirect' );
	};
	$nega = static function (): callable {
		return static function (): void {
			throw new RuntimeException( 'fixture_denied' );
		};
	};
	add_filter( 'wp_redirect', $cattura, 0 );
	add_filter( 'wp_die_handler', $nega );
	try {
		do_action( 'admin_post_' . $azione );
		$verifica( false, 'Il controller non ha concluso la richiesta.' );
	} catch ( RuntimeException $error ) {
		if ( 'fixture_denied' === $error->getMessage() ) {
			return 'denied';
		}
		if ( 'fixture_redirect' !== $error->getMessage() ) {
			throw $error;
		}
	} finally {
		remove_filter( 'wp_redirect', $cattura, 0 );
		remove_filter( 'wp_die_handler', $nega );
		$_POST    = array();
		$_REQUEST = array();
	}
	parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
	return $query['esito'] ?? '';
};

$esercizio_post = static function ( int $anno, string $operazione, string $modalita, bool $conferma = true ) use ( $invia ): string {
	$azione = 'terzoconto_salva_esercizio';
	return $invia(
		$azione,
		array( 'anno' => $anno, 'operazione' => $operazione, 'modalita' => $modalita, 'conferma' => $conferma ? '1' : '' ),
		wp_create_nonce( $azione . '_' . $operazione . '_' . $anno )
	);
};
$categoria_post = static function ( int $anno, string $operazione, int $id, array $campi ) use ( $invia ): string {
	$azione = 'terzoconto_salva_categoria';
	return $invia(
		$azione,
		$campi + array( 'anno' => $anno, 'operazione' => $operazione, 'categoria' => $id ),
		wp_create_nonce( $azione . '_' . $operazione . '_' . $anno . '_' . $id )
	);
};
$render = static function ( callable $callback, array $query ): string {
	$get = $_GET;
	$_GET = $query;
	ob_start();
	try {
		$callback();
		return (string) ob_get_contents();
	} finally {
		ob_end_clean();
		$_GET = $get;
	}
};

$prima = $render( array( $admin_esercizi, 'render' ), array( 'anno' => '2023' ) );
$verifica( array() === $repo_esercizi->get_proposte( 2023, 'analitica' ), 'Un anno senza precedente ha riutilizzato la classificazione globale.' );
$verifica( false === strpos( $prima, 'value="semplificata"' ), 'Il form consente la semplificata prima del 2026.' );
$verifica( 'invalid' === $esercizio_post( 2023, 'apri', 'semplificata' ), 'Modalità ante 2026 accettata dal server.' );
$verifica( 'invalid' === $esercizio_post( 2040, 'apri', 'semplificata', false ), 'Esercizio aperto senza conferma.' );
$verifica( 'denied' === $invia( 'terzoconto_salva_esercizio', array( 'operazione' => 'apri', 'anno' => 2040 ), 'wrong' ), 'Nonce esercizio non verificato.' );
$utente_admin = get_current_user_id();
wp_set_current_user( 0 );
$verifica( 'denied' === $esercizio_post( 2040, 'apri', 'semplificata' ), 'Apertura consentita a un utente privo di capability.' );
wp_set_current_user( $utente_admin );
$verifica( null === $repo_esercizi->get( 2040 ), 'Un tentativo rifiutato ha creato l’esercizio.' );
$verifica( 'saved' === $esercizio_post( 2040, 'apri', 'semplificata' ), 'Apertura esplicita semplificata fallita.' );
$verifica( 'open_failed' === $esercizio_post( 2040, 'apri', 'analitica' ), 'Una proposta obsoleta ha sovrascritto la modalità.' );
$verifica( 'semplificata' === $repo_esercizi->get( 2040 )['modalita'], 'Modalità semplificata non salvata.' );

$nome_categoria = 'Categoria Fase 3 & prova';
$verifica( 'created' === $categoria_post( 2040, 'crea', 0, array( 'nome' => $nome_categoria, 'voce' => $id_macro ) ), 'Creazione della categoria annuale aggregata fallita.' );
$id_fase3 = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$categorie} WHERE nome = %s", $nome_categoria ) );
$verifica( $id_fase3 > 0 && null === $repo_esercizi->get_classificazione( 2034, $id_fase3 ), 'La nuova categoria ha alterato un esercizio storico.' );
$verifica( (int) $repo_esercizi->get_classificazione( 2040, $id_fase3 )['id'] === $id_macro, 'La categoria non ha ricevuto la voce scelta.' );

$anteprima = $render( array( $admin_esercizi, 'render' ), array( 'anno' => '2041' ) );
$verifica( false !== strpos( $anteprima, 'Categoria Fase 3 &amp; prova' ) && null === $repo_esercizi->get( 2041 ), 'Anteprima non eredita le mappature o ha scritto dati.' );
$verifica( 'semplificata' === $repo_esercizi->get_modalita_proposta( 2041 ), 'Modalità precedente non proposta.' );
$verifica( 'saved' === $esercizio_post( 2041, 'apri', 'semplificata' ), 'Apertura dell’esercizio seguente fallita.' );
$verifica( (int) $repo_esercizi->get_classificazione( 2041, $id_fase3 )['id'] === $id_macro, 'La proposta non è stata adottata.' );

$movimento_fase3 = array_replace( $base, array( 'data_movimento' => '2040-05-01', 'categoria_associazione_id' => $id_fase3 ) );
$verifica( ! is_wp_error( $service->create( $movimento_fase3 ) ), 'Macrovoce valida respinta dal registro semplificato.' );
$blocco = $report->get_dati_modello_d( 2040 );
$comparativo = $report->get_dati_modello_d( 2041 );
$verifica( $codice( $blocco, 'modello_d_non_rappresentabile' ) && $codice( $comparativo, 'modello_d_non_rappresentabile' )
	&& $comparativo->get_error_data() === array( 2040 ), 'Una macrovoce è stata ignorata nel rendiconto o nel comparativo.' );
$html_bloccato = $render( array( $admin, 'render_report' ), array( 'year' => '2041', 'tab' => 'modello_d' ) );
$verifica( false !== strpos( $html_bloccato, 'Rendiconto D non disponibile' ) && false === strpos( $html_bloccato, 'class="tc-modello-d"' ) && false === strpos( $html_bloccato, 'window.print()' ), 'La stampa espone un prospetto incompleto.' );

$assistita = $render( array( $admin_esercizi, 'render' ), array( 'anno' => '2040' ) );
$verifica( false !== strpos( $assistita, 'Completa le classificazioni' ) && false !== strpos( $assistita, 'prepara=1' ), 'Percorso assistito assente.' );
$verifica( 'mode_failed' === $esercizio_post( 2040, 'modifica', 'analitica' ), 'Passaggio completato con una macrovoce utilizzata.' );
$analitica = $render( array( $admin_categorie, 'render' ), array( 'anno' => '2040', 'categoria' => (string) $id_fase3, 'prepara' => '1' ) );
$verifica( 1 === preg_match( '~<select id="terzoconto-voce-annuale".*?</select>~s', $analitica, $selettore ), 'Selettore annuale assente.' );
$verifica( false !== strpos( $selettore[0], 'EA1' ) && false === strpos( $selettore[0], '<option value="' . $id_macro . '"' ), 'Il selettore analitico contiene una macrovoce.' );
$verifica( false === strpos( $selettore[0], '<option value="' . $id_imposte . '"' ), 'Il selettore non ha rispettato il verso delle registrazioni.' );

$id_ea1 = (int) $id_per_codice['EA1'];
$verifica( 'mapping_failed' === $categoria_post( 2040, 'assegna', $id_fase3, array( 'voce' => $id_imposte, 'conferma' => '1' ) ), 'Assegnazione di verso incompatibile accettata.' );
$verifica( 'saved' === $categoria_post( 2040, 'assegna', $id_fase3, array( 'voce' => $id_ea1, 'conferma' => '1' ) ), 'Riclassificazione analitica respinta.' );
$semplificata = $render( array( $admin_categorie, 'render' ), array( 'anno' => '2040', 'categoria' => (string) $id_fase3 ) );
$verifica( 1 === preg_match( '~<option value="' . $id_ea1 . '"[[:space:]]+selected~', $semplificata ), 'La selezione semplificata non conserva il dettaglio assegnato.' );
$verifica( 'saved' === $esercizio_post( 2040, 'modifica', 'analitica' ), 'Passaggio respinto dopo il completamento.' );
$verifica( (int) $repo_esercizi->get_classificazione( 2041, $id_fase3 )['id'] === $id_macro, 'La riclassificazione ha alterato un altro esercizio.' );
$d_2041 = $report->get_dati_modello_d( 2041 );
$verifica( ! is_wp_error( $d_2041 ) && 12.34 === $d_2041['A']['E'][0]['precedente'], 'Il prospetto non usa la classificazione annuale del comparativo.' );
$verifica( 'saved' === $esercizio_post( 2040, 'modifica', 'semplificata' )
	&& (int) $repo_esercizi->get_classificazione( 2040, $id_fase3 )['id'] === $id_ea1, 'Il passaggio alla semplificata ha alterato il dettaglio.' );

$verifica( 1 === $wpdb->insert( $annuali, array( 'anno' => 2042, 'categoria_associazione_id' => $nuova_categoria, 'voce_ministeriale_id' => $id_ea1 ) ), 'Impossibile creare la mappatura preesistente di prova.' );
$verifica( 'saved' === $esercizio_post( 2042, 'apri', 'analitica' )
	&& (int) $repo_esercizi->get_classificazione( 2042, $nuova_categoria )['id'] === $id_ea1
	&& null === $repo_esercizi->get_classificazione( 2042, $id_fase3 ), 'Apertura analitica ha sovrascritto una mappatura o copiato una macrovoce.' );

$verifica( 'created' === $categoria_post( 2042, 'crea', 0, array( 'nome' => 'Categoria patrimoniale fixture', 'voce' => $id_f1 ) ), 'Creazione della categoria patrimoniale fallita.' );
$id_patrimoniale = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$categorie} WHERE nome = %s", 'Categoria patrimoniale fixture' ) );
$patrimoniale = array_replace( $base, array( 'data_movimento' => '2042-06-01', 'tipo' => 'uscita', 'categoria_associazione_id' => $id_patrimoniale ) );
$verifica( 1 === $service->import_rows( array( $patrimoniale ) )['salvati'], 'L’import non usa la classificazione patrimoniale annuale.' );
$verifica( $codice( $report->get_dati_modello_d( 2042 ), 'modello_d_non_rappresentabile' ), 'Una voce patrimoniale è stata ignorata dal D.' );
$verifica( 1 === $wpdb->delete( $annuali, array( 'anno' => 2042, 'categoria_associazione_id' => $id_patrimoniale ) )
	&& $codice( $report->get_dati_modello_d( 2042 ), 'modello_d_non_rappresentabile' ), 'Un movimento privo di mappatura annuale è stato ignorato dal D.' );

$verifica( $repo_movimenti->create( array_replace( $movimento_fase3, array( 'tipo' => 'uscita' ) ) ), 'Impossibile creare la fixture storica eterogenea.' );
$assistenza_eterogenea = $render( array( $admin_esercizi, 'render' ), array( 'anno' => '2040' ) );
$verifica( false !== strpos( $assistenza_eterogenea, 'Esamina i singoli movimenti' ) && false === strpos( $assistenza_eterogenea, 'prepara=1' ), 'L’assistenza non distingue la categoria eterogenea.' );

WP_CLI::success( 'Interfacce annuali, classificazione assistita e protezione del rendiconto D verificate.' );
