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

    public function get_associazione(): array {
        global $wpdb;
    
        $table_assoc = esc_sql($this->table_assoc);
        $table_modeld = esc_sql($this->table_modeld);
    
        return $wpdb->get_results(
            $wpdb->prepare(
                "
                SELECT ca.*, 
                       md.nome AS modello_d_nome,
                       md.codice AS modello_d_codice,
                       md.tipo AS modello_d_tipo,
                       md.area AS modello_d_area,
                       md.numero AS modello_d_numero
                FROM {$table_assoc} ca
                INNER JOIN {$table_modeld} md ON md.id = ca.modello_d_id
                WHERE %d = %d
                ORDER BY FIELD(md.tipo, 'U', 'E') ASC,
                         md.area ASC,
                         md.numero ASC,
                         ca.nome ASC,
                         ca.id ASC
                ",
                1,
                1
            ),
            ARRAY_A
        ) ?: [];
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

    public function find_by_id(int $id): ?array {
        global $wpdb;

        $categoria = $wpdb->get_row($wpdb->prepare(
            "SELECT ca.id, ca.modello_d_id, ca.attiva, md.id AS modello_d_esistente
             FROM {$this->table_assoc} ca LEFT JOIN {$this->table_modeld} md ON md.id = ca.modello_d_id
             WHERE ca.id = %d",
            $id
        ), ARRAY_A);
        return is_array($categoria) ? $categoria : null;
    }

    public static function is_voce_modello_d(array $voce, ?int $id_globale = null): bool {
        return ($id_globale === null || (int) $voce['id'] === $id_globale)
            && $voce['livello'] === 'analitica' && (int) $voce['numero'] > 0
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

    public function create_associazione(string $nome, int $modello_d_id, string $descrizione): bool {
        $esercizi = new TerzoConto_Esercizi_Repository();

        return $esercizi->in_transazione(function () use ($esercizi, $nome, $modello_d_id, $descrizione): bool {
            global $wpdb;

            $voce = $wpdb->get_row($wpdb->prepare(
                "SELECT area, numero, livello FROM {$this->table_modeld} WHERE id = %d",
                $modello_d_id
            ), ARRAY_A);
            if (! is_array($voce) || ! self::is_voce_modello_d($voce)) {
                return false;
            }

            $creata = $wpdb->insert(
                $this->table_assoc,
                ['nome' => $nome, 'modello_d_id' => $modello_d_id, 'descrizione' => $descrizione, 'attiva' => 1],
                ['%s', '%d', '%s', '%d']
            );
            return $creata === 1 && $esercizi->inizializza_categoria((int) $wpdb->insert_id);
        }, true);
    }
}
