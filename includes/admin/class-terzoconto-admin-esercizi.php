<?php
/**
 * Configurazione degli esercizi contabili.
 *
 * @package TerzoConto
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Espone le operazioni annuali nel menu di Terzo Conto.
 */
class TerzoConto_Admin_Esercizi {
	public const PAGE = 'terzoconto-esercizi';
	private const ACTION = 'terzoconto_salva_esercizio';

	/** @var TerzoConto_Esercizi_Repository */
	private TerzoConto_Esercizi_Repository $esercizi;

	/**
	 * @param TerzoConto_Esercizi_Repository $esercizi Archivio degli esercizi.
	 */
	public function __construct( TerzoConto_Esercizi_Repository $esercizi ) {
		$this->esercizi = $esercizi;
	}

	/** Registra menu e salvataggio. */
	public function hooks(): void {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'save' ) );
	}

	/** Aggiunge la pagina al menu di Terzo Conto. */
	public function register_menu(): void {
		$title = __( 'Esercizi', 'terzoconto-rendiconto-ets' );
		add_submenu_page( 'terzoconto', $title, $title, 'manage_options', self::PAGE, array( $this, 'render' ) );
	}

	/** Mostra la modalità attuale o la proposta per l'anno selezionato. */
	public function render(): void {
		$this->require_capability();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only year and proposal selection.
		$anno = self::parse_year( wp_unslash( $_GET['anno'] ?? '' ) ) ?: (int) current_time( 'Y' );
		$anteprima = sanitize_key( wp_unslash( $_GET['proposta'] ?? '' ) );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$esercizio = $this->esercizi->get( $anno );
		$nuovo     = null === $esercizio;
		$modalita  = $esercizio['modalita'] ?? $this->esercizi->get_modalita_proposta( $anno );
		if ( $nuovo && $this->esercizi->modalita_valida( $anno, $anteprima ) ) {
			$modalita = $anteprima;
		}
		$operazione = $nuovo ? 'apri' : 'modifica';
		$esercizi   = $this->esercizi->get_all();

		echo '<div class="wrap"><h1>' . esc_html__( 'Esercizi contabili', 'terzoconto-rendiconto-ets' ) . '</h1>';
		$this->render_notice();
		?>
		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
			<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE ); ?>">
			<label for="terzoconto-anno"><?php esc_html_e( 'Anno', 'terzoconto-rendiconto-ets' ); ?></label>
			<input type="number" id="terzoconto-anno" name="anno" min="1000" max="9999" step="1" value="<?php echo esc_attr( (string) $anno ); ?>" required>
			<?php submit_button( __( 'Mostra esercizio', 'terzoconto-rendiconto-ets' ), 'secondary', 'visualizza', false ); ?>
		</form>
		<?php if ( $nuovo ) : ?>
			<?php $this->render_proposta( $anno, $modalita ); ?>
		<?php elseif ( 'semplificata' === $modalita ) : ?>
			<?php $this->render_preparazione_analitica( $anno ); ?>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
			<input type="hidden" name="anno" value="<?php echo esc_attr( (string) $anno ); ?>">
			<input type="hidden" name="operazione" value="<?php echo esc_attr( $operazione ); ?>">
			<?php wp_nonce_field( self::ACTION . '_' . $operazione . '_' . $anno ); ?>
			<p><label for="terzoconto-modalita"><?php esc_html_e( 'Modalità contabile', 'terzoconto-rendiconto-ets' ); ?></label>
				<select id="terzoconto-modalita" name="modalita" required>
					<option value="analitica" <?php selected( $modalita, 'analitica' ); ?>><?php esc_html_e( 'Analitica (Modello D)', 'terzoconto-rendiconto-ets' ); ?></option>
					<?php if ( $this->esercizi->modalita_valida( $anno, 'semplificata' ) ) : ?>
						<option value="semplificata" <?php selected( $modalita, 'semplificata' ); ?>><?php esc_html_e( 'Semplificata (Modello E)', 'terzoconto-rendiconto-ets' ); ?></option>
					<?php endif; ?>
				</select>
			</p>
			<p><label><input type="checkbox" name="conferma" value="1" required>
				<?php esc_html_e( 'Confermo la modalità per l’anno selezionato.', 'terzoconto-rendiconto-ets' ); ?>
			</label></p>
			<?php submit_button( $nuovo ? __( 'Apri esercizio', 'terzoconto-rendiconto-ets' ) : __( 'Salva modalità', 'terzoconto-rendiconto-ets' ) ); ?>
		</form>
		<?php if ( $esercizi ) : ?>
			<h2><?php esc_html_e( 'Esercizi configurati', 'terzoconto-rendiconto-ets' ); ?></h2>
			<table class="widefat striped">
				<thead><tr>
					<th scope="col"><?php esc_html_e( 'Anno', 'terzoconto-rendiconto-ets' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Modalità contabile', 'terzoconto-rendiconto-ets' ); ?></th>
				</tr></thead>
				<tbody>
					<?php foreach ( $esercizi as $riga ) : ?>
						<tr>
							<th scope="row"><a href="<?php echo esc_url( add_query_arg( array( 'page' => self::PAGE, 'anno' => (int) $riga['anno'] ), admin_url( 'admin.php' ) ) ); ?>"><?php echo esc_html( $riga['anno'] ); ?></a></th>
							<td><?php echo esc_html( 'semplificata' === $riga['modalita'] ? __( 'Semplificata (Modello E)', 'terzoconto-rendiconto-ets' ) : __( 'Analitica (Modello D)', 'terzoconto-rendiconto-ets' ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
		</div>
		<?php
	}

	private function render_proposta( int $anno, string $modalita ): void {
		$proposte = $this->esercizi->get_proposte( $anno, $modalita );
		?>
		<p><?php esc_html_e( 'Esercizio da aprire. La modalità proposta segue l’esercizio precedente, se disponibile e ammessa.', 'terzoconto-rendiconto-ets' ); ?></p>
		<?php if ( $this->esercizi->modalita_valida( $anno, 'semplificata' ) ) : ?>
			<p>
				<a href="<?php echo esc_url( add_query_arg( array( 'page' => self::PAGE, 'anno' => $anno, 'proposta' => 'analitica' ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Anteprima analitica', 'terzoconto-rendiconto-ets' ); ?></a>
				·
				<a href="<?php echo esc_url( add_query_arg( array( 'page' => self::PAGE, 'anno' => $anno, 'proposta' => 'semplificata' ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Anteprima semplificata', 'terzoconto-rendiconto-ets' ); ?></a>
			</p>
		<?php endif; ?>
		<?php if ( null === $proposte ) : ?>
			<p><?php esc_html_e( 'Impossibile leggere la proposta di classificazione.', 'terzoconto-rendiconto-ets' ); ?></p>
		<?php elseif ( $proposte ) : ?>
			<details>
				<summary><?php esc_html_e( 'Classificazioni proposte per l’apertura', 'terzoconto-rendiconto-ets' ); ?></summary>
				<ul>
					<?php foreach ( $proposte as $riga ) : ?>
						<li><?php echo esc_html( $riga['nome'] . ' — ' . $riga['annuale_tipo'] . $riga['annuale_codice'] . ' ' . $riga['annuale_nome'] ); ?></li>
					<?php endforeach; ?>
				</ul>
			</details>
		<?php else : ?>
			<p><?php esc_html_e( 'Nessuna classificazione compatibile da proporre.', 'terzoconto-rendiconto-ets' ); ?></p>
		<?php endif; ?>
		<?php
	}

	private function render_preparazione_analitica( int $anno ): void {
		$incomplete = $this->esercizi->get_categorie_incomplete( $anno );
		if ( null === $incomplete ) {
			echo '<p>' . esc_html__( 'Impossibile verificare le classificazioni obbligatorie.', 'terzoconto-rendiconto-ets' ) . '</p>';
			return;
		}
		if ( ! $incomplete ) {
			return;
		}
		?>
		<h2><?php esc_html_e( 'Completa le classificazioni per passare all’analitica', 'terzoconto-rendiconto-ets' ); ?></h2>
		<p><?php esc_html_e( 'Assegna una sottovoce analitica o una voce comune. Se i movimenti richiedono voci diverse, riclassificali singolarmente nel registro.', 'terzoconto-rendiconto-ets' ); ?></p>
		<table class="widefat striped">
			<thead><tr>
				<th scope="col"><?php esc_html_e( 'Categoria', 'terzoconto-rendiconto-ets' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Movimenti interessati', 'terzoconto-rendiconto-ets' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Intervento', 'terzoconto-rendiconto-ets' ); ?></th>
			</tr></thead>
			<tbody>
			<?php foreach ( $incomplete as $riga ) : ?>
				<?php
				$id = (int) $riga['categoria_associazione_id'];
				$numero = (int) $riga['movimenti'];
				$eterogenei = $numero !== (int) $riga['entrate'] && $numero !== (int) $riga['uscite'];
				$registro = add_query_arg( array( 'page' => 'terzoconto', 'anno' => $anno, 'categoria' => $id ), admin_url( 'admin.php' ) );
				$assegna = add_query_arg( array( 'page' => 'terzoconto-categorie', 'anno' => $anno, 'categoria' => $id, 'prepara' => 1 ), admin_url( 'admin.php' ) );
				?>
				<tr>
					<th scope="row"><?php echo esc_html( $riga['nome'] ?? __( 'Categoria inesistente', 'terzoconto-rendiconto-ets' ) ); ?></th>
					<td><?php echo esc_html( number_format_i18n( $numero ) ); ?></td>
					<td>
						<?php if ( ! $eterogenei && null !== $riga['nome'] ) : ?>
							<a href="<?php echo esc_url( $assegna . '#terzoconto-assegnazione' ); ?>"><?php esc_html_e( 'Assegna una voce analitica o comune', 'terzoconto-rendiconto-ets' ); ?></a><br>
						<?php endif; ?>
						<a href="<?php echo esc_url( $registro ); ?>"><?php esc_html_e( 'Esamina i singoli movimenti', 'terzoconto-rendiconto-ets' ); ?></a>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/** Salva la scelta esplicita per l'anno indicato nel modulo. */
	public function save(): void {
		$this->require_capability();

		// The operation and year identify the nonce that authorizes this request.
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$anno       = self::parse_year( wp_unslash( $_POST['anno'] ?? '' ) );
		$operazione = sanitize_key( wp_unslash( $_POST['operazione'] ?? '' ) );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		check_admin_referer( self::ACTION . '_' . $operazione . '_' . $anno );

		$modalita = sanitize_text_field( wp_unslash( $_POST['modalita'] ?? '' ) );
		$conferma = sanitize_text_field( wp_unslash( $_POST['conferma'] ?? '' ) );
		$esito    = 'invalid';
		if ( '1' === $conferma && $this->esercizi->modalita_valida( $anno, $modalita ) ) {
			if ( 'apri' === $operazione ) {
				$esito = $this->esercizi->create( $anno, $modalita, true ) ? 'saved' : 'open_failed';
			} elseif ( 'modifica' === $operazione ) {
				$esito = $this->esercizi->set_modalita( $anno, $modalita ) ? 'saved' : 'mode_failed';
			}
		}

		wp_safe_redirect( add_query_arg( array( 'page' => self::PAGE, 'anno' => $anno, 'esito' => $esito ), admin_url( 'admin.php' ) ), 303 );
		exit;
	}

	/**
	 * Converte un anno proveniente da un modulo.
	 *
	 * @param mixed $value Anno non ancora validato.
	 * @return int Anno oppure zero se non valido.
	 */
	public static function parse_year( $value ): int {
		return (int) filter_var( $value, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1000, 'max_range' => 9999 ) ) );
	}

	/** Verifica l'accesso alle operazioni di configurazione. */
	private function require_capability(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Non autorizzato.', 'terzoconto-rendiconto-ets' ), '', array( 'response' => 403 ) );
		}
	}

	/** Mostra il risultato del salvataggio precedente. */
	private function render_notice(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only notice key.
		$esito = sanitize_key( wp_unslash( $_GET['esito'] ?? '' ) );
		$messaggi = array(
			'saved'       => __( 'Modalità salvata.', 'terzoconto-rendiconto-ets' ),
			'invalid'     => __( 'Seleziona e conferma una modalità ammessa per l’anno.', 'terzoconto-rendiconto-ets' ),
			'open_failed' => __( 'Impossibile aprire l’esercizio. Verifica se l’anno è già configurato o contiene registrazioni storiche.', 'terzoconto-rendiconto-ets' ),
			'mode_failed' => __( 'Modalità invariata. Per passare all’analitica, completa le classificazioni obbligatorie indicate nella pagina.', 'terzoconto-rendiconto-ets' ),
		);
		if ( isset( $messaggi[ $esito ] ) ) {
			echo '<div class="notice notice-' . ( 'saved' === $esito ? 'success' : 'error' ) . '"><p>' . esc_html( $messaggi[ $esito ] ) . '</p></div>';
		}
	}
}
