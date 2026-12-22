<?php

if (! defined('ABSPATH')) {
    exit;
}

class TerzoConto_Report_Service {

    /**
     * Genera il prospetto D e il comparativo dalle classificazioni registrate.
     *
     * @param int $year Anno richiesto.
     * @return array|WP_Error
     */
    public function get_dati_modello_d( int $year ) {
        global $wpdb;

        $mov       = esc_sql( $wpdb->prefix . 'terzoconto_movimenti' );
        $categorie = esc_sql( $wpdb->prefix . 'terzoconto_categorie_associazione' );
        $catalogo  = esc_sql( $wpdb->prefix . 'terzoconto_categorie_modello_d' );
        $annuali   = esc_sql( $wpdb->prefix . 'terzoconto_classificazioni_annuali' );
        $esercizi  = esc_sql( $wpdb->prefix . 'terzoconto_esercizi' );

        $somme = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT m.anno, md.id AS voce_id, SUM(m.importo) AS totale,
                        CASE WHEN (es.modalita = 'analitica' OR (es.modalita = 'semplificata' AND es.anno >= 2026)) AND ca.id IS NOT NULL
                             AND md.livello = 'analitica' AND md.area IN ('A', 'B', 'C', 'D', 'E') AND md.numero > 0
                             AND ((m.tipo = 'entrata' AND md.tipo = 'E') OR (m.tipo = 'uscita' AND md.tipo = 'U'))
                             THEN 1 ELSE 0 END AS rappresentabile
                 FROM {$mov} m
                 LEFT JOIN {$esercizi} es ON es.anno = m.anno
                 LEFT JOIN {$categorie} ca ON ca.id = m.categoria_associazione_id
                 LEFT JOIN {$annuali} a ON a.anno = m.anno AND a.categoria_associazione_id = ca.id
                 LEFT JOIN {$catalogo} md ON md.id = a.voce_ministeriale_id
                 WHERE m.anno IN (%d, %d) AND m.stato = 'attivo'
                 GROUP BY m.anno, md.id, rappresentabile
                 ORDER BY m.anno DESC",
                $year,
                $year - 1
            ),
            ARRAY_A
        );
        if ( '' !== $wpdb->last_error ) {
            return new WP_Error( 'modello_d_unavailable', __( 'Impossibile verificare le classificazioni del rendiconto D.', 'terzoconto-rendiconto-ets' ) );
        }

        $totali = array();
        $bloccati = array();
        foreach ( $somme as $riga ) {
            if ( ! (int) $riga['rappresentabile'] ) {
                $bloccati[ (int) $riga['anno'] ] = true;
            } else {
                $totali[ (int) $riga['anno'] ][ (int) $riga['voce_id'] ] = (float) $riga['totale'];
            }
        }
        if ( $bloccati ) {
            return new WP_Error(
                'modello_d_non_rappresentabile',
                sprintf(
                    /* translators: %s: years containing movements that cannot be represented in the current Model D. */
                    __( 'Rendiconto D non disponibile. Gli esercizi %s contengono movimenti con classificazioni mancanti, incoerenti o non rappresentabili nel prospetto attuale.', 'terzoconto-rendiconto-ets' ),
                    implode( ', ', array_keys( $bloccati ) )
                ),
                array_keys( $bloccati )
            );
        }

        $voci = $wpdb->get_results(
            "SELECT id, area, tipo, numero, codice, nome FROM {$catalogo}
             WHERE livello = 'analitica' AND area IN ('A', 'B', 'C', 'D', 'E') AND numero > 0
             ORDER BY area ASC, tipo DESC, numero ASC",
            ARRAY_A
        );
        if ( ! $voci ) {
            return new WP_Error( 'modello_d_unavailable', __( 'Impossibile leggere le voci del rendiconto D.', 'terzoconto-rendiconto-ets' ) );
        }

        $report = array();
        foreach ( array( 'A', 'B', 'C', 'D', 'E' ) as $area ) {
            $report[ $area ] = array( 'E' => array(), 'U' => array() );
        }

        foreach ( $voci as $voce ) {
            $id = (int) $voce['id'];
            $report[ $voce['area'] ][ $voce['tipo'] ][] = array(
                'codice'     => $voce['codice'],
                'nome'       => $voce['nome'],
                'numero'     => $voce['numero'],
                'corrente'   => $totali[ $year ][ $id ] ?? 0.0,
                'precedente' => $totali[ $year - 1 ][ $id ] ?? 0.0,
            );
        }

        return $report;
    }

    /**
     * Calcola i saldi dei conti (Cassa/Banca) al 31/12 dell'anno specificato
     */
    public function get_saldi_conti(int $year): array {
        global $wpdb;
        $mov = esc_sql($wpdb->prefix . 'terzoconto_movimenti');
        $conti = esc_sql($wpdb->prefix . 'terzoconto_conti');

        // Somma Entrate - Somma Uscite fino al 31/12 dell'anno
        return $wpdb->get_results(
            $wpdb->prepare(
                "
                SELECT c.nome, 
                       SUM(CASE WHEN m.tipo = 'entrata' THEN m.importo ELSE 0 END) - 
                       SUM(CASE WHEN m.tipo = 'uscita' THEN m.importo ELSE 0 END) as saldo
                FROM {$mov} m
                JOIN {$conti} c ON m.conto_id = c.id
                WHERE m.anno <= %d AND m.stato = 'attivo'
                GROUP BY c.id
                ORDER BY c.nome ASC
                ",
                $year
            ),
            ARRAY_A
        ) ?: [];
    }

    /**
     * Estrae i dati dettagliati per il report di una singola Raccolta Fondi
     */
    public function get_dati_raccolta(int $raccolta_id): array {
        global $wpdb;
        $mov = esc_sql($wpdb->prefix . 'terzoconto_movimenti');
        $cat_assoc = esc_sql($wpdb->prefix . 'terzoconto_categorie_associazione');

        // Entrate
        $entrate = $wpdb->get_results($wpdb->prepare("
            SELECT ca.nome as categoria, SUM(m.importo) as totale
            FROM {$mov} m JOIN {$cat_assoc} ca ON m.categoria_associazione_id = ca.id
            WHERE m.raccolta_fondi_id = %d AND m.tipo = 'entrata' AND m.stato = 'attivo'
            GROUP BY ca.id
        ", $raccolta_id), ARRAY_A) ?: [];

        // Uscite
        $uscite = $wpdb->get_results($wpdb->prepare("
            SELECT ca.nome as categoria, SUM(m.importo) as totale
            FROM {$mov} m JOIN {$cat_assoc} ca ON m.categoria_associazione_id = ca.id
            WHERE m.raccolta_fondi_id = %d AND m.tipo = 'uscita' AND m.stato = 'attivo'
            GROUP BY ca.id
        ", $raccolta_id), ARRAY_A) ?: [];

        $tot_entrate = array_sum(array_column($entrate, 'totale'));
        $tot_uscite = array_sum(array_column($uscite, 'totale'));

        return [
            'entrate' => $entrate,
            'uscite' => $uscite,
            'totale_entrate' => $tot_entrate,
            'totale_uscite' => $tot_uscite,
            'risultato' => $tot_entrate - $tot_uscite
        ];
    }

    public function export_csv_movimenti(array $movimenti): string {
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
        $fh = fopen('php://temp', 'r+');
        fputcsv($fh, ['id', 'data_movimento', 'importo', 'tipo', 'descrizione', 'stato']);
        foreach ($movimenti as $row) {
            fputcsv($fh, [
                $row['id'] ?? '', $row['data_movimento'] ?? '', $row['importo'] ?? '',
                $row['tipo'] ?? '', $row['descrizione'] ?? '', $row['stato'] ?? '',
            ]);
        }
        rewind($fh);
        return (string) stream_get_contents($fh);
    }
}
