<?php
/**
 * Validazione e scrittura del registro movimenti.
 *
 * @package TerzoConto
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Applica le regole del registro ai salvataggi e alla diagnostica.
 */
class TerzoConto_Movimenti_Service {
	private TerzoConto_Movimenti_Repository $movimenti;
	private TerzoConto_Raccolte_Repository $raccolte;
	private TerzoConto_Esercizi_Repository $esercizi;
	private TerzoConto_Categorie_Repository $categorie;
	private TerzoConto_Conti_Repository $conti;
	private TerzoConto_Anagrafiche_Repository $anagrafiche;
	private TerzoConto_Import_Service $importatore;

	public function __construct( TerzoConto_Movimenti_Repository $movimenti, TerzoConto_Raccolte_Repository $raccolte ) {
		$this->movimenti   = $movimenti;
		$this->raccolte    = $raccolte;
		$this->esercizi    = new TerzoConto_Esercizi_Repository();
		$this->categorie   = new TerzoConto_Categorie_Repository();
		$this->conti       = new TerzoConto_Conti_Repository();
		$this->anagrafiche = new TerzoConto_Anagrafiche_Repository();
		$this->importatore = new TerzoConto_Import_Service();
	}

	/**
	 * Registra un nuovo movimento manuale.
	 *
	 * @param array $data Dati del movimento.
	 * @return array|WP_Error
	 */
	public function create( array $data ) {
		return $this->salva_nuovo( $data, false, false );
	}

	/**
	 * Valida e aggiorna un movimento esistente.
	 *
	 * @param int   $id        ID del movimento.
	 * @param array $modifiche Campi da aggiornare.
	 * @return array|WP_Error
	 */
	public function update( int $id, array $modifiche ) {
		$current = $id > 0 ? $this->movimenti->find_by_id( $id ) : null;
		if ( $current === null ) {
			return new WP_Error( 'movimento_not_found', __( 'Movimento non trovato.', 'terzoconto-rendiconto-ets' ) );
		}

		$anno   = (int) $current['anno'];
		$result = $this->esercizi->con_esercizio_bloccato(
			$anno,
			function ( ?string $modalita ) use ( $id, $modifiche, $anno ) {
				$current = $this->movimenti->find_by_id( $id );
				if ( $current === null ) {
					return new WP_Error( 'movimento_not_found', __( 'Movimento non trovato.', 'terzoconto-rendiconto-ets' ) );
				}
				// Lo stato è gestito esclusivamente dall'azione di annullamento.
				unset( $modifiche['stato'] );
				$normalizzati = $this->sanitize_movimento_data( $modifiche );
				$data         = array_replace(
					array_intersect_key( $current, $normalizzati ),
					array_intersect_key( $normalizzati, $modifiche )
				);
				$errors       = $this->validate( $data, $anno, $modalita, $current );
				if ( $errors->has_errors() ) {
					return $errors;
				}

				return $this->movimenti->update( $id, $data ) ? $data : false;
			}
		);

		return $result !== false ? $result : new WP_Error(
			'movimento_update_failed',
			__( 'Errore aggiornamento movimento.', 'terzoconto-rendiconto-ets' )
		);
	}

	/**
	 * Applica i campi a ogni movimento e restituisce il numero di successi
	 * e gli errori indicizzati per ID.
	 *
	 * @param int[] $ids       ID dei movimenti selezionati.
	 * @param array $modifiche Campi da aggiornare.
	 * @return array
	 */
	public function update_bulk( array $ids, array $modifiche ): array {
		$result = array(
			'salvati' => 0,
			'errori'  => array(),
		);
		foreach ( array_unique( $ids ) as $id ) {
			$updated = $this->update( (int) $id, $modifiche );
			if ( is_wp_error( $updated ) ) {
				$result['errori'][ $id ] = $updated;
			} else {
				++$result['salvati'];
			}
		}
		return $result;
	}

	/**
	 * Registra ogni riga separatamente. La conferma è specifica della riga.
	 *
	 * @param array $rows Righe da importare.
	 * @return array
	 */
	public function import_rows( array $rows ): array {
		$result = array(
			'salvati' => 0,
			'errori'  => array(),
		);
		foreach ( $rows as $indice => $row ) {
			$saved = $this->salva_nuovo( $row, true, ( $row['conferma_duplicato'] ?? false ) === true );
			if ( is_wp_error( $saved ) ) {
				$result['errori'][ $indice ] = $saved;
			} else {
				++$result['salvati'];
			}
		}
		return $result;
	}

	/**
	 * Elenca gli ID e i codici di anomalia del registro a blocchi, in sola lettura.
	 *
	 * @return Generator<int, string[]>
	 */
	public function diagnostica(): Generator {
		$rows = $this->movimenti->get_per_diagnostica( 0 );
		while ( $rows ) {
			foreach ( $rows as $row ) {
				$dopo_id   = (int) $row['id'];
				$anno      = (int) $row['anno'];
				$esercizio = $this->esercizi->get( $anno );
				$errors    = $this->validate( $row, $anno, $esercizio['modalita'] ?? null, $row, false, false );
				if ( $errors->has_errors() ) {
					yield $dopo_id => $errors->get_error_codes();
				}
			}
			$rows = $this->movimenti->get_per_diagnostica( $dopo_id );
		}
	}

	/**
	 * Valida e salva un movimento in un'unica transazione.
	 *
	 * @param array $data               Dati del movimento.
	 * @param bool  $importazione       Indica se applicare le regole del CSV.
	 * @param bool  $conferma_duplicato Indica se è stato confermato il duplicato.
	 * @return array|WP_Error
	 */
	private function salva_nuovo( array $data, bool $importazione, bool $conferma_duplicato ) {
		$data = $this->sanitize_movimento_data( $data );
		$anno = $this->anno_della_data( $data['data_movimento'] );
		if ( $anno === null ) {
			return new WP_Error( 'invalid_data_movimento', __( 'Inserisci una data movimento valida.', 'terzoconto-rendiconto-ets' ) );
		}

		$result = $this->esercizi->con_esercizio_bloccato(
			$anno,
			function ( ?string $modalita ) use ( $data, $anno, $importazione, $conferma_duplicato ) {
				$errors = $this->validate( $data, $anno, $modalita, null, $importazione );
				if ( $errors->has_errors() ) {
					return $errors;
				}

				if ( $importazione && ! $conferma_duplicato ) {
					$candidati = $this->movimenti->get_possibili_duplicati( $data );
					if ( $candidati === null ) {
						return false;
					}
					if ( $this->importatore->detect_duplicates( array( $data ), $candidati ) ) {
						return new WP_Error( 'duplicato', __( 'Movimento duplicato. Conferma la riga per importarlo.', 'terzoconto-rendiconto-ets' ) );
					}
				}

				return $this->movimenti->create( $data ) ? $data : false;
			},
			true
		);

		return $result !== false ? $result : new WP_Error(
			'movimento_create_failed',
			__( 'Errore creazione movimento.', 'terzoconto-rendiconto-ets' )
		);
	}

	private function validate( array $data, int $anno, ?string $modalita, ?array $current, bool $importazione = false, bool $blocca_riferimenti = true ): WP_Error {
		$errors    = new WP_Error();
		$anno_data = $this->anno_della_data( $data['data_movimento'] );
		if ( $anno_data === null ) {
			$errors->add( 'invalid_data_movimento', __( 'Inserisci una data movimento valida.', 'terzoconto-rendiconto-ets' ) );
		} elseif ( $anno_data !== $anno ) {
			$errors->add( 'invalid_anno_change', __( 'La data deve appartenere all’esercizio del movimento.', 'terzoconto-rendiconto-ets' ) );
		}

		if ( $modalita === null ) {
			$errors->add( 'esercizio_mancante', __( 'Esercizio contabile non disponibile.', 'terzoconto-rendiconto-ets' ) );
		} elseif ( ! $this->esercizi->modalita_valida( $anno, $modalita ) ) {
			$errors->add( 'modalita_non_valida', __( 'Modalità dell’esercizio non valida.', 'terzoconto-rendiconto-ets' ) );
		}

		$importo = (float) $data['importo'];
		if ( ! is_finite( $importo ) || $importo < 0.01 || $importo > 9999999999.99 || ( $importazione && $importo >= 1000000000 ) ) {
			$errors->add( 'invalid_importo', __( 'Inserisci un importo positivo entro il limite consentito.', 'terzoconto-rendiconto-ets' ) );
		}

		$verso = array(
			'entrata' => 'E',
			'uscita'  => 'U',
		);
		if ( ! isset( $verso[ $data['tipo'] ] ) ) {
			$errors->add( 'invalid_tipo', __( 'Tipo movimento non valido.', 'terzoconto-rendiconto-ets' ) );
		}

		$stati = $current === null ? array( 'attivo' ) : array( 'attivo', 'annullato' );
		if ( ! in_array( $data['stato'], $stati, true ) ) {
			$errors->add( 'invalid_stato', __( 'Stato del movimento non valido.', 'terzoconto-rendiconto-ets' ) );
		}

		$categoria_id = (int) $data['categoria_associazione_id'];
		$categoria    = $categoria_id > 0 ? $this->categorie->find_by_id( $categoria_id ) : null;
		if ( $categoria === null ) {
			$errors->add( 'invalid_categoria_associazione', __( 'Seleziona una categoria esistente.', 'terzoconto-rendiconto-ets' ) );
		} else {
			if ( $categoria['modello_d_esistente'] === null ) {
				$errors->add( 'classificazione_globale_orfana', __( 'La categoria punta a una voce globale inesistente.', 'terzoconto-rendiconto-ets' ) );
			}
			if ( ! (int) $categoria['attiva'] && $categoria_id !== (int) ( $current['categoria_associazione_id'] ?? 0 ) ) {
				$errors->add( 'categoria_disattivata', __( 'La categoria selezionata è disattivata.', 'terzoconto-rendiconto-ets' ) );
			}
			$voce = $this->esercizi->risolvi_classificazione( $anno, $categoria_id );
			if ( $voce === null ) {
				$errors->add( 'classificazione_mancante', __( 'La categoria è priva di classificazione per l’esercizio.', 'terzoconto-rendiconto-ets' ) );
			} elseif ( ! isset( $voce['id'] ) ) {
				$errors->add( 'classificazione_orfana', __( 'La classificazione annuale punta a una voce inesistente.', 'terzoconto-rendiconto-ets' ) );
			} else {
				if ( $modalita !== null && ! $this->esercizi->livello_ammesso( $anno, $modalita, $voce['livello'] ) ) {
					$errors->add( 'classificazione_non_ammessa', __( 'La voce annuale non è ammessa nella modalità dell’esercizio.', 'terzoconto-rendiconto-ets' ) );
				}
				if ( isset( $verso[ $data['tipo'] ] ) && $voce['tipo'] !== $verso[ $data['tipo'] ] ) {
					$errors->add( 'verso_incoerente', __( 'Il verso del movimento non corrisponde alla voce ministeriale annuale.', 'terzoconto-rendiconto-ets' ) );
				}
				if ( ! TerzoConto_Categorie_Repository::is_voce_modello_d( $voce, (int) $categoria['modello_d_id'] ) ) {
					$errors->add( 'classificazione_non_rendicontabile', __( 'La classificazione annuale non è compatibile con il rendiconto D attuale.', 'terzoconto-rendiconto-ets' ) );
				}
			}
		}

		$conto_id = (int) $data['conto_id'];
		$conto    = $conto_id > 0 ? $this->conti->find_by_id( $conto_id, $blocca_riferimenti ) : null;
		if ( $conto === null ) {
			$errors->add( 'invalid_conto', __( 'Seleziona un conto esistente.', 'terzoconto-rendiconto-ets' ) );
		} elseif ( ! (int) $conto['attivo'] && $conto_id !== (int) ( $current['conto_id'] ?? 0 ) ) {
			$errors->add( 'conto_disattivato', __( 'Il conto selezionato è disattivato.', 'terzoconto-rendiconto-ets' ) );
		}

		$raccolta_id = (int) $data['raccolta_fondi_id'];
		if ( $raccolta_id !== 0 ) {
			$raccolta = $raccolta_id > 0 ? $this->raccolte->find_by_id( $raccolta_id, $blocca_riferimenti ) : null;
			if ( $raccolta === null ) {
				$errors->add( 'invalid_raccolta', __( 'La raccolta fondi selezionata non esiste.', 'terzoconto-rendiconto-ets' ) );
			} elseif ( $raccolta['stato'] !== 'aperta' && ( $raccolta['stato'] !== 'chiusa' || $raccolta_id !== (int) ( $current['raccolta_fondi_id'] ?? 0 ) ) ) {
				$errors->add( 'raccolta_chiusa', __( 'La raccolta fondi selezionata non è aperta.', 'terzoconto-rendiconto-ets' ) );
			}
		}

		$anagrafica_id = (int) $data['anagrafica_id'];
		if ( $anagrafica_id !== 0 && ( $anagrafica_id < 0 || ! $this->anagrafiche->exists( $anagrafica_id ) ) ) {
			$errors->add( 'invalid_anagrafica', __( 'L’anagrafica selezionata non esiste.', 'terzoconto-rendiconto-ets' ) );
		}

		return $errors;
	}

	private function anno_della_data( string $value ): ?int {
		if ( preg_match( '/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $value, $parts )
			&& (int) $parts[1] >= 1000 && checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] ) ) {
			return (int) $parts[1];
		}
		return null;
	}

	private function sanitize_movimento_data( array $data ): array {
		$importo   = $data['importo'] ?? '';
		$importo   = is_scalar( $importo ) ? str_replace( ',', '.', trim( (string) $importo ) ) : '';
		$sanitized = array(
			'data_movimento' => sanitize_text_field( $data['data_movimento'] ?? '' ),
			'importo'        => is_numeric( $importo ) ? round( (float) $importo, 2 ) : 0.0,
			'tipo'           => sanitize_text_field( $data['tipo'] ?? '' ),
			'stato'          => sanitize_text_field( $data['stato'] ?? 'attivo' ),
			'descrizione'    => sanitize_text_field( $data['descrizione'] ?? '' ),
		);
		foreach ( array( 'categoria_associazione_id', 'conto_id', 'raccolta_fondi_id', 'anagrafica_id' ) as $field ) {
			$value               = $data[ $field ] ?? 0;
			$id                  = filter_var( $value, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 0 ) ) );
			$sanitized[ $field ] = $value === '' ? 0 : ( $id === false ? -1 : $id );
		}
		return $sanitized;
	}
}
