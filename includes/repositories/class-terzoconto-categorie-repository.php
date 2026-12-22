<?php

if (! defined('ABSPATH')) {
    exit;
}

class TerzoConto_Categorie_Repository {
    private string $table_assoc;
    private string $table_modeld;

    public function __construct() {
        global $wpdb;
        $this->table_assoc = $wpdb->prefix . 'terzoconto_categorie_associazione';
        $this->table_modeld = $wpdb->prefix . 'terzoconto_categorie_modello_d';
    }

    public function get_modello_d(): array {
        global $wpdb;
        $table_modeld = esc_sql($this->table_modeld);
        return $wpdb->get_results(
            "SELECT * FROM $table_modeld
             WHERE area IN ('A', 'B', 'C', 'D', 'E') AND numero > 0
             ORDER BY FIELD(tipo, 'U', 'E') ASC, area ASC, numero ASC",
            ARRAY_A
        ) ?: [];
    }

    /**
     * Legge le mappature annuali, incluse le categorie con riferimenti mancanti.
     *
     * @param int $anno Anno dell'esercizio.
     * @return array
     */
    public function get_mappature_annuali( int $anno ): array {
        global $wpdb;

        $annuali = esc_sql($wpdb->prefix . 'terzoconto_classificazioni_annuali');
        $movimenti = esc_sql($wpdb->prefix . 'terzoconto_movimenti');

        return $wpdb->get_results(
            $wpdb->prepare(
                "SELECT ca.id, ca.nome, ca.attiva, cl.voce_ministeriale_id AS mappatura_id,
                        va.id AS annuale_id, va.codice AS annuale_codice, va.nome AS annuale_nome,
                        va.livello AS annuale_livello, va.area AS annuale_area, va.tipo AS annuale_tipo, va.numero AS annuale_numero,
                        COALESCE(uso.totale, 0) AS movimenti,
                        COALESCE(uso.entrate, 0) AS entrate, COALESCE(uso.uscite, 0) AS uscite
                 FROM {$this->table_assoc} ca
                 LEFT JOIN {$annuali} cl ON cl.categoria_associazione_id = ca.id AND cl.anno = %d
                 LEFT JOIN {$this->table_modeld} va ON va.id = cl.voce_ministeriale_id
                 LEFT JOIN (
                    SELECT categoria_associazione_id, COUNT(*) AS totale,
                           SUM(tipo = 'entrata') AS entrate, SUM(tipo = 'uscita') AS uscite
                    FROM {$movimenti} WHERE anno = %d GROUP BY categoria_associazione_id
                 ) uso ON uso.categoria_associazione_id = ca.id
                 ORDER BY ca.nome, ca.id",
                $anno,
                $anno
            ),
            ARRAY_A
        ) ?: array();
    }

    public function find_by_id(int $id): ?array {
        global $wpdb;

        $categoria = $wpdb->get_row($wpdb->prepare(
            "SELECT id, attiva FROM {$this->table_assoc} WHERE id = %d",
            $id
        ), ARRAY_A);
        return is_array($categoria) ? $categoria : null;
    }

    public static function is_voce_modello_d(array $voce): bool {
        return $voce['livello'] === 'analitica' && (int) $voce['numero'] > 0
            && in_array($voce['area'], ['A', 'B', 'C', 'D', 'E'], true);
    }

    public function get_catalogo_ministeriale(string $modalita, bool $tutte_le_sottovoci = false): array {
        global $wpdb;

        $criteri = [
            'analitica' => "livello IN ('analitica', 'comune')",
            'semplificata' => $tutte_le_sottovoci
                ? "livello IN ('macrovoce', 'comune', 'analitica')"
                : "(livello IN ('macrovoce', 'comune') OR mostra_in_semplificata = 1)",
        ];
        if (! isset($criteri[$modalita])) {
            return [];
        }

        return $wpdb->get_results(
            "SELECT * FROM {$this->table_modeld} WHERE {$criteri[$modalita]}
             ORDER BY FIELD(tipo, 'U', 'E') ASC, area ASC, numero ASC",
            ARRAY_A
        ) ?: [];
    }

    public function create_associazione(string $nome, int $voce_id, string $descrizione, int $anno): bool {
        $esercizi = new TerzoConto_Esercizi_Repository();

        return $esercizi->in_transazione(function () use ($esercizi, $nome, $voce_id, $descrizione, $anno): bool {
            global $wpdb;

            $esercizio = $esercizi->get($anno, true);
            if ($esercizio === null) {
                return false;
            }

            $livello = $wpdb->get_var($wpdb->prepare("SELECT livello FROM {$this->table_modeld} WHERE id = %d", $voce_id));
            if (! $esercizi->livello_ammesso($anno, $esercizio['modalita'], (string) $livello)) {
                return false;
            }

            $creata = $wpdb->insert(
                $this->table_assoc,
                ['nome' => $nome, 'modello_d_id' => $voce_id, 'descrizione' => $descrizione, 'attiva' => 1],
                ['%s', '%d', '%s', '%d']
            );
            return $creata === 1 && $wpdb->insert(
                $wpdb->prefix . 'terzoconto_classificazioni_annuali',
                ['anno' => $anno, 'categoria_associazione_id' => (int) $wpdb->insert_id, 'voce_ministeriale_id' => $voce_id],
                ['%d', '%d', '%d']
            ) === 1;
        }, true);
    }
}
