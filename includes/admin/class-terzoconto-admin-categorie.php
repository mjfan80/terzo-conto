<?php
/**
 * Categorie associative e classificazioni ministeriali annuali.
 *
 * @package TerzoConto
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Configurazione delle categorie per singolo esercizio.
 */
class TerzoConto_Admin_Categorie {
	private const PAGE = 'terzoconto-categorie';
	private const ACTION = 'terzoconto_salva_categoria';

	/** @var TerzoConto_Categorie_Repository */
	private TerzoConto_Categorie_Repository $categorie;

	/** @var TerzoConto_Esercizi_Repository */
	private TerzoConto_Esercizi_Repository $esercizi;

	/**
	 * @param TerzoConto_Categorie_Repository $categorie Archivio categorie.
	 * @param TerzoConto_Esercizi_Repository  $esercizi   Archivio esercizi.
	 */
	public function __construct( TerzoConto_Categorie_Repository $categorie, TerzoConto_Esercizi_Repository $esercizi ) {
		$this->categorie = $categorie;
		$this->esercizi  = $esercizi;
	}

	/** Registra le azioni amministrative. */
	public function hooks(): void {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'save' ) );
	}

	/** Aggiunge la pagina al menu di Terzo Conto. */
	public function register_menu(): void {
		$title = __( 'Categorie', 'terzoconto-rendiconto-ets' );
		add_submenu_page( 'terzoconto', $title, $title, 'manage_options', self::PAGE, array( $this, 'render' ) );
	}

	/** Mostra le categorie e i collegamenti dell'anno selezionato. */
	public function render(): void {
		$this->require_capability();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only filters.
		$anno = TerzoConto_Admin_Esercizi::parse_year( wp_unslash( $_GET['anno'] ?? '' ) ) ?: (int) current_time( 'Y' );
		$id   = (int) filter_var( wp_unslash( $_GET['categoria'] ?? '' ), FILTER_VALIDATE_INT );
		$tutte = '1' === sanitize_text_field( wp_unslash( $_GET['dettaglio'] ?? '' ) );
		$prepara = '1' === sanitize_text_field( wp_unslash( $_GET['prepara'] ?? '' ) );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$esercizio = $this->esercizi->get( $anno );
		$righe     = $this->categorie->get_mappature_annuali( $anno );
		echo '<div class="wrap"><h1>' . esc_html__( 'Categorie e classificazioni annuali', 'terzoconto-rendiconto-ets' ) . '</h1>';
		$this->render_notice();
		?>
		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
			<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE ); ?>">
			<label for="terzoconto-categorie-anno"><?php esc_html_e( 'Anno', 'terzoconto-rendiconto-ets' ); ?></label>
			<input id="terzoconto-categorie-anno" name="anno" type="number" min="1000" max="9999" step="1" value="<?php echo esc_attr( (string) $anno ); ?>" required>
			<?php submit_button( __( 'Mostra categorie', 'terzoconto-rendiconto-ets' ), 'secondary', 'visualizza', false ); ?>
		</form>
		<?php
		if ( null === $esercizio ) {
			$url = add_query_arg( array( 'page' => TerzoConto_Admin_Esercizi::PAGE, 'anno' => $anno ), admin_url( 'admin.php' ) );
			echo '<p><a href="' . esc_url( $url ) . '">' . esc_html__( 'Configura l’esercizio per assegnare le voci annuali.', 'terzoconto-rendiconto-ets' ) . '</a></p>';
		} else {
			echo '<p>' . esc_html(
				'semplificata' === $esercizio['modalita']
					? __( 'Modalità dell’esercizio: semplificata (Modello E).', 'terzoconto-rendiconto-ets' )
					: __( 'Modalità dell’esercizio: analitica (Modello D).', 'terzoconto-rendiconto-ets' )
			) . '</p>';
			foreach ( $righe as $riga ) {
				if ( $id === (int) $riga['id'] ) {
					$this->render_mapping_form( $anno, $prepara ? 'analitica' : $esercizio['modalita'], $riga, $tutte );
					break;
				}
			}
		}
		$this->render_table( $anno, $esercizio['modalita'] ?? null, $righe );
		if ( null !== $esercizio ) {
			$this->render_category_form( $anno, $esercizio['modalita'], $tutte );
		}
		echo '</div>';
	}

	/** Applica l'operazione autorizzata per categoria e anno. */
	public function save(): void {
		$this->require_capability();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- These fields identify the nonce.
		$anno      = TerzoConto_Admin_Esercizi::parse_year( wp_unslash( $_POST['anno'] ?? '' ) );
		$azione    = sanitize_key( wp_unslash( $_POST['operazione'] ?? '' ) );
		$categoria = (int) filter_var( wp_unslash( $_POST['categoria'] ?? '' ), FILTER_VALIDATE_INT );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		check_admin_referer( self::ACTION . '_' . $azione . '_' . $anno . '_' . $categoria );

		$voce  = (int) filter_var( wp_unslash( $_POST['voce'] ?? '' ), FILTER_VALIDATE_INT );
		$esito = 'invalid';
		if ( $anno > 0 && $voce > 0 ) {
			if ( 'crea' === $azione && 0 === $categoria ) {
				$nome = sanitize_text_field( wp_unslash( $_POST['nome'] ?? '' ) );
				$descrizione = sanitize_textarea_field( wp_unslash( $_POST['descrizione'] ?? '' ) );
				$lunghezza = function_exists( 'mb_strlen' ) ? mb_strlen( $nome, 'UTF-8' ) : strlen( $nome );
				if ( $lunghezza > 0 && $lunghezza <= 191 ) {
					$esito = $this->categorie->create_associazione( $nome, $voce, $descrizione, $anno ) ? 'created' : 'create_failed';
				}
			} elseif ( 'assegna' === $azione && $categoria > 0 && '1' === sanitize_text_field( wp_unslash( $_POST['conferma'] ?? '' ) ) ) {
				$esito = $this->esercizi->set_classificazione( $anno, $categoria, $voce ) ? 'saved' : 'mapping_failed';
			}
		}

		wp_safe_redirect( $this->category_url( $anno, max( 0, $categoria ), array( 'esito' => $esito ) ), 303 );
		exit;
	}

	private function render_table( int $anno, ?string $modalita, array $righe ): void {
		?>
		<table class="widefat striped">
			<thead>
			<tr>
				<th scope="col"><?php esc_html_e( 'Categoria', 'terzoconto-rendiconto-ets' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Movimenti nell’anno', 'terzoconto-rendiconto-ets' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Voce dell’esercizio', 'terzoconto-rendiconto-ets' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Stato classificazione', 'terzoconto-rendiconto-ets' ); ?></th>
			</tr>
			</thead>
			<tbody>
			<?php foreach ( $righe as $riga ) : ?>
				<tr>
					<th scope="row">
						<?php echo esc_html( $riga['nome'] ); ?>
						<?php if ( ! (int) $riga['attiva'] ) : ?>
							<br><?php esc_html_e( 'Disattivata', 'terzoconto-rendiconto-ets' ); ?>
						<?php endif; ?>
						<?php if ( null !== $modalita ) : ?>
							<div class="row-actions visible"><a href="<?php echo esc_url( $this->category_url( $anno, (int) $riga['id'] ) . '#terzoconto-assegnazione' ); ?>" aria-label="<?php /* translators: %s: category name. */ echo esc_attr( sprintf( __( 'Classifica %s', 'terzoconto-rendiconto-ets' ), $riga['nome'] ) ); ?>"><?php esc_html_e( 'Classifica', 'terzoconto-rendiconto-ets' ); ?></a></div>
						<?php endif; ?>
					</th>
					<td><?php echo esc_html( number_format_i18n( (int) $riga['movimenti'] ) ); ?></td>
					<td><?php echo null === $riga['annuale_nome'] ? '—' : esc_html( $riga['annuale_tipo'] . $riga['annuale_codice'] . ' — ' . $riga['annuale_nome'] ); ?></td>
					<td><?php echo esc_html( $this->mapping_status( $anno, $modalita, $riga ) ); ?></td>
				</tr>
			<?php endforeach; ?>
			<?php if ( ! $righe ) : ?>
				<tr><td colspan="4"><?php esc_html_e( 'Nessuna categoria disponibile.', 'terzoconto-rendiconto-ets' ); ?></td></tr>
			<?php endif; ?>
			</tbody>
		</table>
		<?php
	}

	private function mapping_status( int $anno, ?string $modalita, array $riga ): string {
		if ( null === $modalita ) {
			return __( 'Esercizio da configurare', 'terzoconto-rendiconto-ets' );
		}
		if ( null === $riga['mappatura_id'] ) {
			return __( 'Classificazione annuale mancante', 'terzoconto-rendiconto-ets' );
		}
		if ( null === $riga['annuale_id'] ) {
			return __( 'Voce annuale inesistente', 'terzoconto-rendiconto-ets' );
		}
		if ( ! $this->esercizi->livello_ammesso( $anno, $modalita, $riga['annuale_livello'] ) ) {
			return __( 'Voce non ammessa nella modalità corrente', 'terzoconto-rendiconto-ets' );
		}
		$voce = array( 'id' => $riga['annuale_id'], 'area' => $riga['annuale_area'], 'livello' => $riga['annuale_livello'], 'numero' => $riga['annuale_numero'] );
		if ( (int) $riga['movimenti'] !== (int) ( 'E' === $riga['annuale_tipo'] ? $riga['entrate'] : $riga['uscite'] ) ) {
			return __( 'Verso incoerente con il registro', 'terzoconto-rendiconto-ets' );
		}
		return TerzoConto_Categorie_Repository::is_voce_modello_d( $voce )
			? __( 'Rappresentabile nel rendiconto D', 'terzoconto-rendiconto-ets' )
			: __( 'Voce valida per l’esercizio, fuori dal prospetto D attuale', 'terzoconto-rendiconto-ets' );
	}

	private function render_mapping_form( int $anno, string $modalita, array $riga, bool $tutte ): void {
		$id       = (int) $riga['id'];
		$numero   = (int) $riga['movimenti'];
		$entrate  = (int) $riga['entrate'];
		$uscite   = (int) $riga['uscite'];
		$verso    = $numero === $entrate ? 'E' : 'U';
		$assegnata = (int) $riga['annuale_id'];
		$voci     = $this->categorie->get_catalogo_ministeriale( $modalita, $tutte );
		if ( ! $tutte && 'semplificata' === $modalita && $assegnata && ! in_array( $assegnata, array_map( 'intval', array_column( $voci, 'id' ) ), true ) ) {
			foreach ( $this->categorie->get_catalogo_ministeriale( $modalita, true ) as $voce ) {
				if ( $assegnata === (int) $voce['id'] ) {
					$voci[] = $voce;
					break;
				}
			}
		}
		$eterogenei = $numero > 0 && $numero !== $entrate && $numero !== $uscite;
		if ( $eterogenei ) {
			$voci = array();
		} elseif ( $numero > 0 ) {
			$voci = array_filter( $voci, static function ( array $voce ) use ( $verso ): bool {
				return $verso === $voce['tipo'];
			} );
		}
		$registro = add_query_arg( array( 'page' => 'terzoconto', 'anno' => $anno, 'categoria' => $id ), admin_url( 'admin.php' ) );
		?>
		<h2 id="terzoconto-assegnazione">
			<?php /* translators: %s: category name. */ echo esc_html( sprintf( __( 'Classificazione annuale di %s', 'terzoconto-rendiconto-ets' ), $riga['nome'] ) ); ?>
		</h2>
		<?php if ( $numero ) : ?>
			<p><?php /* translators: %d: number of movements affected by the category mapping. */ echo esc_html( sprintf( _n( '%d movimento interessato.', '%d movimenti interessati.', $numero, 'terzoconto-rendiconto-ets' ), $numero ) ); ?>
				<a href="<?php echo esc_url( $registro ); ?>"><?php esc_html_e( 'Apri i movimenti della categoria', 'terzoconto-rendiconto-ets' ); ?></a>
			</p>
		<?php endif; ?>
		<?php if ( $eterogenei ) : ?>
			<p><?php esc_html_e( 'La categoria contiene movimenti con versi differenti o non validi. Riclassifica i singoli movimenti nel registro prima di assegnare una voce comune.', 'terzoconto-rendiconto-ets' ); ?></p>
		<?php endif; ?>
		<?php if ( 'semplificata' === $modalita ) : ?>
			<p><a href="<?php echo esc_url( $this->category_url( $anno, $id, array( 'dettaglio' => $tutte ? 0 : 1 ) ) . '#terzoconto-assegnazione' ); ?>">
				<?php echo esc_html( $tutte ? __( 'Mostra selezione semplificata', 'terzoconto-rendiconto-ets' ) : __( 'Mostra tutte le sottovoci', 'terzoconto-rendiconto-ets' ) ); ?>
			</a></p>
		<?php endif; ?>
		<?php if ( ! $voci ) : ?>
			<p><?php esc_html_e( 'Nessuna voce compatibile disponibile per questa categoria.', 'terzoconto-rendiconto-ets' ); ?></p>
			<?php return; ?>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php $this->form_fields( 'assegna', $anno, $id ); ?>
			<p><label for="terzoconto-voce-annuale"><?php esc_html_e( 'Voce ministeriale dell’esercizio', 'terzoconto-rendiconto-ets' ); ?></label>
				<?php $this->render_select( 'terzoconto-voce-annuale', $voci, (int) $riga['annuale_id'] ); ?>
			</p>
			<p><label><input type="checkbox" name="conferma" value="1" required>
				<?php esc_html_e( 'Confermo la classificazione di questa categoria per l’anno selezionato.', 'terzoconto-rendiconto-ets' ); ?>
			</label></p>
			<?php submit_button( __( 'Salva classificazione', 'terzoconto-rendiconto-ets' ) ); ?>
		</form>
		<?php
	}

	private function render_category_form( int $anno, string $modalita, bool $tutte ): void {
		$voci = $this->categorie->get_catalogo_ministeriale( $modalita, $tutte );
		?>
		<h2 id="terzoconto-nuova-categoria"><?php esc_html_e( 'Nuova categoria associativa', 'terzoconto-rendiconto-ets' ); ?></h2>
		<?php if ( 'semplificata' === $modalita ) : ?>
			<p><a href="<?php echo esc_url( $this->category_url( $anno, 0, array( 'dettaglio' => $tutte ? 0 : 1 ) ) . '#terzoconto-nuova-categoria' ); ?>">
				<?php echo esc_html( $tutte ? __( 'Mostra selezione semplificata', 'terzoconto-rendiconto-ets' ) : __( 'Mostra tutte le sottovoci', 'terzoconto-rendiconto-ets' ) ); ?>
			</a></p>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php $this->form_fields( 'crea', $anno ); ?>
			<p><label for="terzoconto-categoria-nome"><?php esc_html_e( 'Nome', 'terzoconto-rendiconto-ets' ); ?></label>
				<input id="terzoconto-categoria-nome" name="nome" type="text" maxlength="191" required>
			</p>
			<p><label for="terzoconto-categoria-descrizione"><?php esc_html_e( 'Descrizione', 'terzoconto-rendiconto-ets' ); ?></label>
				<textarea id="terzoconto-categoria-descrizione" name="descrizione" rows="2"></textarea>
			</p>
			<p><label for="terzoconto-voce-iniziale"><?php esc_html_e( 'Voce ministeriale dell’esercizio', 'terzoconto-rendiconto-ets' ); ?></label>
				<?php $this->render_select( 'terzoconto-voce-iniziale', $voci, 0 ); ?>
			</p>
			<p class="description"><?php esc_html_e( 'La voce inizializza la classificazione della nuova categoria per l’anno selezionato.', 'terzoconto-rendiconto-ets' ); ?></p>
			<?php submit_button( __( 'Crea categoria', 'terzoconto-rendiconto-ets' ) ); ?>
		</form>
		<?php
	}

	private function render_select( string $id, array $voci, int $selected_id ): void {
		$gruppi = array( 'E' => __( 'Entrate', 'terzoconto-rendiconto-ets' ), 'U' => __( 'Uscite', 'terzoconto-rendiconto-ets' ) );
		?>
		<select id="<?php echo esc_attr( $id ); ?>" name="voce" required>
			<option value=""><?php esc_html_e( 'Seleziona voce', 'terzoconto-rendiconto-ets' ); ?></option>
			<?php foreach ( $gruppi as $tipo => $label ) : ?>
				<optgroup label="<?php echo esc_attr( $label ); ?>">
					<?php foreach ( $voci as $voce ) : ?>
						<?php if ( $tipo === $voce['tipo'] ) : ?>
							<option value="<?php echo esc_attr( (string) $voce['id'] ); ?>" <?php selected( $selected_id, (int) $voce['id'] ); ?>>
								<?php echo esc_html( $voce['tipo'] . $voce['codice'] . ' — ' . $voce['nome'] ); ?>
							</option>
						<?php endif; ?>
					<?php endforeach; ?>
				</optgroup>
			<?php endforeach; ?>
		</select>
		<?php
	}

	private function form_fields( string $operazione, int $anno, int $categoria = 0 ): void {
		?>
		<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
		<input type="hidden" name="operazione" value="<?php echo esc_attr( $operazione ); ?>">
		<input type="hidden" name="anno" value="<?php echo esc_attr( (string) $anno ); ?>">
		<input type="hidden" name="categoria" value="<?php echo esc_attr( (string) $categoria ); ?>">
		<?php
		wp_nonce_field( self::ACTION . '_' . $operazione . '_' . $anno . '_' . $categoria );
	}

	private function category_url( int $anno, int $categoria, array $args = array() ): string {
		return add_query_arg( $args + array( 'page' => self::PAGE, 'anno' => $anno, 'categoria' => $categoria ), admin_url( 'admin.php' ) );
	}

	private function require_capability(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Non autorizzato.', 'terzoconto-rendiconto-ets' ), '', array( 'response' => 403 ) );
		}
	}

	private function render_notice(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only notice key.
		$esito = sanitize_key( wp_unslash( $_GET['esito'] ?? '' ) );
		$messaggi = array(
			'created'        => __( 'Categoria creata.', 'terzoconto-rendiconto-ets' ),
			'saved'          => __( 'Classificazione annuale salvata.', 'terzoconto-rendiconto-ets' ),
			'invalid'        => __( 'Verifica i campi e la conferma prima di salvare.', 'terzoconto-rendiconto-ets' ),
			'create_failed'  => __( 'Impossibile creare la categoria. Verifica che l’esercizio esista e che la voce sia ammessa.', 'terzoconto-rendiconto-ets' ),
			'mapping_failed' => __( 'Impossibile salvare la classificazione. Verifica la modalità dell’esercizio e l’eventuale uso della categoria nel registro.', 'terzoconto-rendiconto-ets' ),
		);
		if ( isset( $messaggi[ $esito ] ) ) {
			$tipo = in_array( $esito, array( 'created', 'saved' ), true ) ? 'success' : 'error';
			echo '<div class="notice notice-' . esc_attr( $tipo ) . '"><p>' . esc_html( $messaggi[ $esito ] ) . '</p></div>';
		}
	}
}
