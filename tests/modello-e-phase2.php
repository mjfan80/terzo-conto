<?php
/**
 * Verifiche di integrazione per l'integrità delle registrazioni.
 *
 * @package TerzoConto
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Riutilizza la protezione del database di prova e le fixture della migrazione.
require __DIR__ . '/modello-e-phase1.php';

$service  = new TerzoConto_Movimenti_Service( $repo_movimenti, $repo_raccolte );
$conti    = new TerzoConto_Conti_Repository();
$conto_id = (int) $conti->get_all()[0]['id'];
$verifica( $conti->create( 'Conto Fase 2', '', 1 ), 'Creazione secondo conto fallita.' );
$altro_conto = (int) $wpdb->insert_id;
$verifica( $repo_categorie->create_associazione( 'Categoria Fase 2', $id_ea4_storico, '', 2027 ), 'Creazione categoria fallita.' );
$nuova_categoria = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$categorie} WHERE nome = %s", 'Categoria Fase 2' ) );
$verifica( (int) $repo_esercizi->get_classificazione( 2027, $nuova_categoria )['id'] === $id_ea4_storico, 'Categoria nuova senza mappatura nell’esercizio selezionato.' );
$verifica( ! $repo_categorie->create_associazione( 'Macrovoce non esponibile', $id_macro, '', 2026 ), 'Categoria analitica assegnata a una macrovoce.' );

$prima_d = $render_d();
$base    = array(
	'data_movimento'            => '2030-07-12',
	'importo'                   => '12,34',
	'tipo'                      => 'entrata',
	'categoria_associazione_id' => $nuova_categoria,
	'conto_id'                  => $conto_id,
	'descrizione'               => 'Movimento Fase 2',
);
$codice  = static function ( $result, string $code ): bool {
	return is_wp_error( $result ) && in_array( $code, $result->get_error_codes(), true );
};
$verifica( $codice( $service->create( $base ), 'esercizio_mancante' ) && null === $repo_esercizi->get( 2030 ), 'Il primo movimento ha aperto implicitamente l’esercizio.' );
$verifica( $repo_esercizi->create( 2030, 'analitica' ), 'Apertura esplicita dell’esercizio di prova fallita.' );

foreach ( array(
	array( 'conto_id', 999999, 'invalid_conto' ),
	array( 'categoria_associazione_id', 999999, 'invalid_categoria_associazione' ),
	array( 'raccolta_fondi_id', 999999, 'invalid_raccolta' ),
	array( 'anagrafica_id', 999999, 'invalid_anagrafica' ),
	array( 'tipo', 'altro', 'invalid_tipo' ),
	array( 'tipo', 'uscita', 'verso_incoerente' ),
	array( 'data_movimento', '2030-02-29', 'invalid_data_movimento' ),
	array( 'importo', '0.001', 'invalid_importo' ),
	array( 'importo', '12abc', 'invalid_importo' ),
	array( 'stato', 'annullato', 'invalid_stato' ),
) as [$campo, $valore, $errore] ) {
	$result = $service->create( array_replace( $base, array( $campo => $valore ) ) );
	$verifica( $codice( $result, $errore ), "Rifiuto atteso: {$errore}." );
}
$verifica( ! is_wp_error( $service->create( $base ) ), 'Inserimento valido respinto.' );
$movimento_id = (int) $repo_movimenti->get_all()[0]['id'];
$d_2030       = $report->get_dati_modello_d( 2030 );
$verifica( $repo_esercizi->set_classificazione( 2030, $nuova_categoria, $id_ea5_nuovo ), 'Riclassificazione esplicita dello stesso verso respinta.' );
$d_riclassificato = $report->get_dati_modello_d( 2030 );
$verifica(
	(int) $repo_esercizi->get_classificazione( 2030, $nuova_categoria )['id'] === $id_ea5_nuovo
	&& $d_2030['A']['E'][3]['corrente'] === 12.34
	&& $d_riclassificato['A']['E'][4]['corrente'] === 12.34,
	'Il prospetto D non segue la riclassificazione annuale.'
);
$verifica( $repo_esercizi->get( 2030 )['modalita'] === 'analitica', 'Apertura analitica assente.' );
$verifica( (int) $repo_esercizi->get_classificazione( 2030, $categoria_id )['id'] === $id_ea4_storico, 'Esercizio nuovo senza mappature iniziali.' );
$verifica( $repo_esercizi->set_classificazione( 2030, $categoria_id, $id_imposte ), 'Impossibile predisporre la fixture nella categoria inutilizzata.' );
$categoria_divergente = array( 'categoria_associazione_id' => $categoria_id );
$verifica( $codice( $service->update( $movimento_id, $categoria_divergente ), 'verso_incoerente' ), 'La modifica singola ha aggirato il vincolo del verso.' );
$bulk_respinto = $service->update_bulk( array( $movimento_id ), $categoria_divergente );
$verifica( 0 === $bulk_respinto['salvati'] && $codice( $bulk_respinto['errori'][ $movimento_id ], 'verso_incoerente' ), 'La modifica massiva ha aggirato il vincolo del verso.' );
$verifica( $repo_esercizi->get_classificazione( 2030, $id_categoria_migrata ) === null, 'Inizializzata una voce patrimoniale.' );

$verifica(
	$repo_raccolte->create(
		array(
			'nome'                   => 'Raccolta Fase 2',
			'descrizione'            => '',
			'data_inizio'            => '2030-01-01',
			'data_fine'              => null,
			'stato'                  => 'aperta',
			'relazione_illustrativa' => '',
		)
	),
	'Fixture raccolta fallita.'
);
$raccolta_id   = (int) $wpdb->insert_id;
$anagrafiche   = new TerzoConto_Anagrafiche_Repository();
$anagrafica_id = $anagrafiche->create( array( 'nome' => 'Fixture Fase 2' ) );
$verifica( $anagrafica_id > 0, 'Fixture anagrafica fallita.' );
$verifica(
	! is_wp_error(
		$service->update(
			$movimento_id,
			array(
				'raccolta_fondi_id' => $raccolta_id,
				'anagrafica_id'     => $anagrafica_id,
			)
		)
	),
	'Riferimenti validi respinti.'
);
$verifica( (int) $repo_movimenti->find_by_id( $movimento_id )['anagrafica_id'] === $anagrafica_id, 'Anagrafica non persistita.' );
$verifica( ! $conti->delete( $conto_id ) && ! $repo_raccolte->delete( $raccolta_id ), 'Eliminato un riferimento in uso.' );
$verifica( $codice( $service->update( $movimento_id, array( 'data_movimento' => '2031-07-12' ) ), 'invalid_anno_change' ), 'Cambio di esercizio accettato.' );
$verifica( $repo_movimenti->mark_annullato( $movimento_id ), 'Annullamento esplicito fallito.' );
$verifica( ! $repo_esercizi->set_classificazione( 2030, $nuova_categoria, $id_imposte ), 'Una categoria usata da un annullato è stata riclassificata con verso diverso.' );
$verifica(
	! is_wp_error(
		$service->update(
			$movimento_id,
			array(
				'stato'       => 'attivo',
				'descrizione' => 'Descrizione modificata',
			)
		)
	),
	'Modifica di annullato fallita.'
);
$verifica( $repo_movimenti->find_by_id( $movimento_id )['stato'] === 'annullato', 'Modifica ha riattivato il movimento.' );
$verifica( $wpdb->update( $prefix . 'raccolte_fondi', array( 'stato' => 'chiusa' ), array( 'id' => $raccolta_id ) ) === 1, 'Chiusura raccolta fixture fallita.' );
$verifica( ! is_wp_error( $service->update( $movimento_id, array( 'descrizione' => 'Riferimenti conservati' ) ) ), 'Raccolta chiusa già associata respinta.' );
$verifica( $codice( $service->create( $base + array( 'raccolta_fondi_id' => $raccolta_id ) ), 'raccolta_chiusa' ), 'Nuova registrazione su raccolta chiusa accettata.' );

$verifica( $wpdb->update( $categorie, array( 'attiva' => 0 ), array( 'id' => $nuova_categoria ) ) === 1, 'Disattivazione categoria fixture fallita.' );
$verifica( $wpdb->update( $prefix . 'conti', array( 'attivo' => 0 ), array( 'id' => $conto_id ) ) === 1, 'Disattivazione conto fixture fallita.' );
$verifica( ! is_wp_error( $service->update( $movimento_id, array( 'descrizione' => 'Riferimenti storici disattivati' ) ) ), 'Modifica con riferimenti storici disattivati respinta.' );
$result = $service->create( $base );
$verifica( $codice( $result, 'categoria_disattivata' ) && $codice( $result, 'conto_disattivato' ), 'Nuovi riferimenti disattivati accettati.' );
$verifica( $wpdb->update( $categorie, array( 'attiva' => 1 ), array( 'id' => $nuova_categoria ) ) === 1, 'Riattivazione categoria fixture fallita.' );
$verifica( $wpdb->update( $prefix . 'conti', array( 'attivo' => 1 ), array( 'id' => $conto_id ) ) === 1, 'Riattivazione conto fixture fallita.' );

$bulk       = $service->update_bulk( array( $movimento_id, 999999, $movimento_id ), array( 'conto_id' => $altro_conto ) );
$aggiornato = $repo_movimenti->find_by_id( $movimento_id );
$verifica( $bulk['salvati'] === 1 && $codice( $bulk['errori'][999999], 'movimento_not_found' ), 'Conteggio parziale della modifica massiva errato.' );
$verifica( (int) $aggiornato['conto_id'] === $altro_conto && $aggiornato['stato'] === 'annullato' && (int) $aggiornato['anagrafica_id'] === $anagrafica_id, 'La modifica massiva ha alterato campi non selezionati.' );

$verifica( $repo_esercizi->create( 2031, 'semplificata' ), 'Apertura esplicita semplificata fallita.' );
$verifica( $repo_esercizi->set_classificazione( 2031, $nuova_categoria, $id_ea5_nuovo ), 'Fixture riclassificazione annuale fallita.' );
$ripetuto      = array_replace(
	$base,
	array(
		'data_movimento' => '2030-08-01',
		'descrizione'    => 'Duplicato Fase 2',
	)
);
$incompatibile = array_replace( $ripetuto, array( 'data_movimento' => '2031-08-01', 'tipo' => 'uscita' ) );
$altro_anno    = array_replace( $ripetuto, array( 'data_movimento' => '2032-08-01' ) );
$verifica( $codice( $service->import_rows( array( $altro_anno ) )['errori'][0], 'esercizio_mancante' ), 'L’import ha aperto implicitamente un esercizio.' );
$verifica( $repo_esercizi->create( 2032, 'analitica' ), 'Apertura esplicita dell’esercizio di import fallita.' );
$import        = $service->import_rows( array( $ripetuto, $incompatibile, $ripetuto, $altro_anno ) );
$verifica(
	$import['salvati'] === 2 && $codice( $import['errori'][1], 'verso_incoerente' )
	&& $codice( $import['errori'][2], 'duplicato' ),
	'Import multianno, controllo D o duplicato nel lotto errato.'
);
$verifica( $repo_esercizi->get( 2032 )['modalita'] === 'analitica', 'L’import ha alterato la modalità confermata.' );
$verifica( (int) $repo_esercizi->get_classificazione( 2031, $nuova_categoria )['id'] === $id_ea5_nuovo, 'L’import ha sovrascritto la classificazione annuale.' );
$verifica( $service->import_rows( array( $ripetuto ) )['salvati'] === 0, 'Duplicato persistito accettato senza conferma.' );
$verifica( $service->import_rows( array( $ripetuto + array( 'conferma_duplicato' => true ) ) )['salvati'] === 1, 'Conferma esplicita duplicato ignorata.' );

$nonce      = wp_create_nonce( 'terzoconto_action_nonce' );
$rows_admin = array(
	array_replace( $ripetuto, array( 'data_movimento' => '2030-08-03' ) ),
	$ripetuto,
);
foreach ( $rows_admin as &$row_admin ) {
	$row_admin['categoria_id'] = $row_admin['categoria_associazione_id'];
}
unset( $row_admin );
$_POST    = wp_slash(
	array(
		'terzoconto_action' => 'import_commit',
		'_wpnonce'          => $nonce,
		'rows'              => $rows_admin,
	)
);
$_REQUEST = $_POST;
$prima_import = $repo_movimenti->get_all();
$admin->handle_post_actions();
$verifica( $repo_movimenti->get_all() === $prima_import, 'Un invio troncato ha salvato una parte delle righe.' );
$_POST['import_rows_complete'] = '1';
$_REQUEST                     = $_POST;
$admin->handle_post_actions();
$anteprima = get_transient( 'terzoconto_import_preview_' . get_current_user_id() );
$verifica( count( $anteprima['rows'] ) === 1 && $anteprima['duplicates'] === array( 0 ), 'Il controller import non ripropone la sola riga duplicata.' );
$valida       = array_replace( $ripetuto, array( 'data_movimento' => '2030-08-04' ) );
$anteprima_id = wp_generate_uuid4();
set_transient( 'terzoconto_import_preview_' . get_current_user_id(), array( 'id' => $anteprima_id, 'rows' => array( $valida ), 'valid_rows' => array( $valida ), 'duplicates' => array() ) );
$_POST = wp_slash(
	array(
		'terzoconto_action'        => 'import_commit',
		'_wpnonce'                 => $nonce,
		'import_valid_rows'        => '1',
		'import_preview_id'        => wp_generate_uuid4(),
		'categoria_associazione_id' => (string) $nuova_categoria,
		'conto_id'                 => (string) $conto_id,
	)
);
$_REQUEST = $_POST;
$prima_anteprima = $repo_movimenti->get_all();
$admin->handle_post_actions();
$verifica( $repo_movimenti->get_all() === $prima_anteprima, 'Il form obsoleto ha importato una nuova anteprima.' );
$_POST['import_preview_id'] = $anteprima_id;
$_REQUEST                  = $_POST;
$admin->handle_post_actions();
$verifica( count( $repo_movimenti->get_all() ) === count( $prima_anteprima ) + 1, 'Il form non ha salvato la riga dell’anteprima corretta.' );
$_POST    = wp_slash(
	array(
		'terzoconto_action' => 'bulk_update_movimenti',
		'tc_bulk_nonce'     => $nonce,
		'movimento_ids'     => array( (string) $movimento_id, '999999' ),
		'bulk_conto_id'     => (string) $conto_id,
	)
);
$_REQUEST = $_POST;
$admin->handle_post_actions();
$avvisi = array_filter(
	get_settings_errors( 'terzoconto' ),
	static function ( array $notice ): bool {
		return 'warning' === $notice['type'];
	}
);
$notifiche = array_column( $avvisi, null, 'code' );
$verifica(
	$notifiche['import_done']['type'] === 'warning' && $notifiche['bulk_result']['type'] === 'warning'
	&& (int) $repo_movimenti->find_by_id( $movimento_id )['conto_id'] === $conto_id,
	'I controller non riportano o applicano gli esiti parziali.'
);
$_POST    = array();
$_REQUEST = array();

$verifica(
	$wpdb->delete(
		$annuali,
		array(
			'anno'                      => 2031,
			'categoria_associazione_id' => $nuova_categoria,
		)
	) === 1,
	'Rimozione mappatura fixture fallita.'
);
$verifica( $codice( $service->create( $incompatibile ), 'classificazione_mancante' ), 'Mappatura mancante mascherata dal collegamento globale.' );
$verifica( $repo_esercizi->set_classificazione( 2031, $nuova_categoria, $id_macro ), 'Fixture macrovoce fallita.' );
$verifica( $codice( $service->create( $incompatibile ), 'verso_incoerente' ), 'Macrovoce con verso errato accettata.' );
$verifica( $repo_esercizi->set_classificazione( 2031, $nuova_categoria, $id_imposte ), 'Fixture imposte fallita.' );
$result = $service->create( array_replace( $incompatibile, array( 'tipo' => 'entrata' ) ) );
$verifica( $codice( $result, 'verso_incoerente' ), 'Imposte con verso incoerente accettate.' );

$verifica( $repo_esercizi->create( 2033, 'analitica' ) && $repo_esercizi->create( 2034, 'analitica' ), 'Esercizi per la fixture di errore non creati.' );
$mappa_2033 = $repo_esercizi->get_classificazione( 2033, $nuova_categoria );
$esegui(
	"CREATE TRIGGER {$prefix}phase2_save_fail BEFORE INSERT ON {$movimenti} FOR EACH ROW
         BEGIN IF NEW.importo = 43.21 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'fixture'; END IF; END"
);
try {
	$import = $service->import_rows(
		array(
			array_replace(
				$base,
				array(
					'data_movimento' => '2033-01-01',
					'importo'        => '43.21',
				)
			),
			array_replace( $base, array( 'data_movimento' => '2034-01-01' ) ),
		)
	);
	$verifica( $import['salvati'] === 1 && $codice( $import['errori'][0], 'movimento_create_failed' ), 'Un errore SQL è stato contato come salvataggio.' );
	$verifica(
		$repo_esercizi->get_classificazione( 2033, $nuova_categoria ) === $mappa_2033,
		'Un errore SQL ha alterato la classificazione dell’esercizio.'
	);
} finally {
	$esegui( "DROP TRIGGER {$prefix}phase2_save_fail" );
}

$storici = array_column( $movimenti_prima, null, 'id' );
$orfano  = array_values(
	array_filter(
		$movimenti_prima,
		static function ( array $row ) use ( $categorie_orfane ): bool {
			return (int) $row['categoria_associazione_id'] === $categorie_orfane[20000];
		}
	)
)[0];
$verifica(
	$repo_movimenti->create(
		array_replace(
			$base,
			array(
				'data_movimento'    => '2031-11-09',
				'conto_id'          => 999999,
				'raccolta_fondi_id' => 999999,
				'anagrafica_id'     => 999999,
			)
		)
	),
	'Fixture storica anomala fallita.'
);
$nuovo_orfano   = (int) $wpdb->insert_id;
$prima_diagnosi = $repo_movimenti->get_all();
$diagnosi       = iterator_to_array( $service->diagnostica() );
$verifica(
	in_array( 'classificazione_mancante', $diagnosi[ $orfano['id'] ], true )
	&& array_diff( array( 'invalid_conto', 'invalid_raccolta', 'invalid_anagrafica', 'verso_incoerente' ), $diagnosi[ $nuovo_orfano ] ) === array(),
	'Diagnostica incompleta.'
);
$verifica( $repo_movimenti->get_all() === $prima_diagnosi, 'La diagnostica ha scritto nel registro.' );
foreach ( $storici as $id => $storico ) {
	$verifica( $repo_movimenti->find_by_id( (int) $id ) === $storico, 'Registrazione storica alterata.' );
}
$verifica( $render_d() === $prima_d, 'Il prospetto D per il 2026 è cambiato.' );
WP_CLI::success( 'Integrità delle registrazioni, importazioni e diagnostica verificate.' );
