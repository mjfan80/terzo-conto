<?php

if (! defined('ABSPATH')) {
    exit;
}

class TerzoConto_Esercizi_Repository {
    private const PRIMO_ANNO_SEMPLIFICATO = 2026;

    private string $esercizi;
    private string $annuali;
    private string $categorie;
    private string $catalogo;

    public function __construct() {
        global $wpdb;

        $this->esercizi = $wpdb->prefix . 'terzoconto_esercizi';
        $this->annuali = $wpdb->prefix . 'terzoconto_classificazioni_annuali';
        $this->categorie = $wpdb->prefix . 'terzoconto_categorie_associazione';
        $this->catalogo = $wpdb->prefix . 'terzoconto_categorie_modello_d';
    }

    public function get(int $anno): ?array {
        global $wpdb;

        $esercizio = $wpdb->get_row($wpdb->prepare(
            "SELECT anno, modalita FROM {$this->esercizi} WHERE anno = %d",
            $anno
        ), ARRAY_A);

        return is_array($esercizio) ? $esercizio : null;
    }

    public function get_modalita_proposta(int $anno): string {
        if ($anno >= self::PRIMO_ANNO_SEMPLIFICATO) {
            $precedente = $this->get($anno - 1);
            return $precedente['modalita'] ?? 'analitica';
        }

        return 'analitica';
    }

    public function create(int $anno, string $modalita): bool {
        global $wpdb;

        if (! $this->modalita_valida($anno, $modalita)) {
            return false;
        }

        return $wpdb->insert(
            $this->esercizi,
            ['anno' => $anno, 'modalita' => $modalita],
            ['%d', '%s']
        ) !== false;
    }

    public function set_modalita(int $anno, string $modalita): bool {
        if (! $this->modalita_valida($anno, $modalita)) {
            return false;
        }

        return $this->con_esercizio_bloccato($anno, function (string $attuale) use ($anno, $modalita): bool {
            global $wpdb;

            if ($attuale === $modalita) {
                return true;
            }

            if ($modalita === 'analitica') {
                $macrovoce = $wpdb->get_var($wpdb->prepare(
                    "SELECT 1 FROM {$this->annuali} ca
                     INNER JOIN {$this->catalogo} md ON md.id = ca.voce_ministeriale_id
                     WHERE ca.anno = %d AND md.livello = 'macrovoce' LIMIT 1",
                    $anno
                ));
                if ($macrovoce !== null || $wpdb->last_error !== '') {
                    return false;
                }
            }

            return $wpdb->update(
                $this->esercizi,
                ['modalita' => $modalita],
                ['anno' => $anno],
                ['%s'],
                ['%d']
            ) !== false;
        });
    }

    /**
     * Restituisce la classificazione dell'esercizio. Una mappatura assente resta tale.
     */
    public function get_classificazione(int $anno, int $categoria_id): ?array {
        global $wpdb;

        $voce = $wpdb->get_row($wpdb->prepare(
            "SELECT md.* FROM {$this->annuali} ca
             INNER JOIN {$this->catalogo} md ON md.id = ca.voce_ministeriale_id
             WHERE ca.anno = %d AND ca.categoria_associazione_id = %d",
            $anno,
            $categoria_id
        ), ARRAY_A);

        return is_array($voce) ? $voce : null;
    }

    public function set_classificazione(int $anno, int $categoria_id, int $voce_id): bool {
        if ($anno < 1 || $anno > 9999 || $categoria_id <= 0 || $voce_id <= 0) {
            return false;
        }

        return $this->con_esercizio_bloccato($anno, function (string $modalita) use ($anno, $categoria_id, $voce_id): bool {
            global $wpdb;

            $livello = $wpdb->get_var($wpdb->prepare(
                "SELECT md.livello FROM {$this->categorie} ca
                 INNER JOIN {$this->catalogo} md ON md.id = %d WHERE ca.id = %d",
                $voce_id,
                $categoria_id
            ));

            if (! in_array($livello, ['analitica', 'comune'], true)
                && ! ($livello === 'macrovoce' && $modalita === 'semplificata' && $anno >= self::PRIMO_ANNO_SEMPLIFICATO)) {
                return false;
            }

            return $wpdb->query($wpdb->prepare(
                "INSERT INTO {$this->annuali} (anno, categoria_associazione_id, voce_ministeriale_id)
                 VALUES (%d, %d, %d)
                 ON DUPLICATE KEY UPDATE voce_ministeriale_id = %d",
                $anno,
                $categoria_id,
                $voce_id,
                $voce_id
            )) !== false;
        });
    }

    private function modalita_valida(int $anno, string $modalita): bool {
        return $anno >= 1 && $anno <= 9999
            && ($modalita === 'analitica'
                || ($modalita === 'semplificata' && $anno >= self::PRIMO_ANNO_SEMPLIFICATO));
    }

    private function con_esercizio_bloccato(int $anno, callable $operazione): bool {
        global $wpdb;

        if ($wpdb->query('START TRANSACTION') === false) {
            return false;
        }

        $confermato = false;
        try {
            $modalita = $wpdb->get_var($wpdb->prepare(
                "SELECT modalita FROM {$this->esercizi} WHERE anno = %d FOR UPDATE",
                $anno
            ));
            $confermato = is_string($modalita) && $operazione($modalita) && $wpdb->query('COMMIT') !== false;
            return $confermato;
        } finally {
            if (! $confermato) {
                $wpdb->query('ROLLBACK');
            }
        }
    }
}
