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
    private string $movimenti;

    public function __construct() {
        global $wpdb;

        $this->esercizi = $wpdb->prefix . 'terzoconto_esercizi';
        $this->annuali = $wpdb->prefix . 'terzoconto_classificazioni_annuali';
        $this->categorie = $wpdb->prefix . 'terzoconto_categorie_associazione';
        $this->catalogo = $wpdb->prefix . 'terzoconto_categorie_modello_d';
        $this->movimenti = $wpdb->prefix . 'terzoconto_movimenti';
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
        if (! $this->modalita_valida($anno, $modalita)) {
            return false;
        }

        return $this->in_transazione(function () use ($anno, $modalita): bool {
            return $this->inizializza_esercizio($anno, $modalita, false);
        }, true);
    }

    public function set_modalita(int $anno, string $modalita): bool {
        if (! $this->modalita_valida($anno, $modalita)) {
            return false;
        }

        return $this->con_esercizio_bloccato($anno, function (?string $attuale) use ($anno, $modalita): bool {
            global $wpdb;

            if ($attuale === null) {
                return false;
            }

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
        $voce = $this->risolvi_classificazione($anno, $categoria_id);
        return isset($voce['id']) ? $voce : null;
    }

    /**
     * Una riga senza ID ministeriale indica una mappatura con destinazione orfana.
     */
    public function risolvi_classificazione(int $anno, int $categoria_id): ?array {
        global $wpdb;

        $voce = $wpdb->get_row($wpdb->prepare(
            "SELECT md.* FROM {$this->annuali} ca
             LEFT JOIN {$this->catalogo} md ON md.id = ca.voce_ministeriale_id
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

        return $this->con_esercizio_bloccato($anno, function (?string $modalita) use ($anno, $categoria_id, $voce_id): bool {
            global $wpdb;

            if ($modalita === null) {
                return false;
            }

            $voce = $wpdb->get_row($wpdb->prepare(
                "SELECT md.*, ca.modello_d_id AS id_globale FROM {$this->categorie} ca
                 INNER JOIN {$this->catalogo} md ON md.id = %d WHERE ca.id = %d",
                $voce_id,
                $categoria_id
            ), ARRAY_A);

            if ($voce === null || ! $this->livello_ammesso($anno, $modalita, $voce['livello'])) {
                return false;
            }

            // Il D legge la voce globale anche per i movimenti registrati prima di questo cambio.
            if (! TerzoConto_Categorie_Repository::is_voce_modello_d($voce, (int) $voce['id_globale'])) {
                $in_uso = $wpdb->get_var($wpdb->prepare(
                    "SELECT 1 FROM {$this->movimenti} WHERE anno = %d AND categoria_associazione_id = %d LIMIT 1",
                    $anno,
                    $categoria_id
                ));
                if ($in_uso !== null || $wpdb->last_error !== '') {
                    return false;
                }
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

    public function modalita_valida(int $anno, string $modalita): bool {
        return $anno >= 1 && $anno <= 9999
            && ($modalita === 'analitica'
                || ($modalita === 'semplificata' && $anno >= self::PRIMO_ANNO_SEMPLIFICATO));
    }

    public function livello_ammesso(int $anno, string $modalita, string $livello): bool {
        return $this->modalita_valida($anno, $modalita)
            && (in_array($livello, ['analitica', 'comune'], true)
                || ($livello === 'macrovoce' && $modalita === 'semplificata'));
    }

    /**
     * Inizializza le mappature per una categoria appena creata.
     * Da chiamare nella stessa transazione dell'inserimento della categoria.
     */
    public function inizializza_categoria(int $categoria_id): bool {
        global $wpdb;

        return $wpdb->query($wpdb->prepare(
            "INSERT INTO {$this->annuali} (anno, categoria_associazione_id, voce_ministeriale_id)
             SELECT es.anno, ca.id, ca.modello_d_id FROM {$this->esercizi} es
             CROSS JOIN {$this->categorie} ca WHERE ca.id = %d
             ON DUPLICATE KEY UPDATE voce_ministeriale_id = {$this->annuali}.voce_ministeriale_id",
            $categoria_id
        )) !== false;
    }

    private function inizializza_esercizio(int $anno, string $modalita, bool $solo_nuovo): bool {
        global $wpdb;

        if ($solo_nuovo) {
            $creato = $wpdb->query($wpdb->prepare(
                "INSERT INTO {$this->esercizi} (anno, modalita)
                 SELECT %d, %s WHERE NOT EXISTS (SELECT 1 FROM {$this->movimenti} WHERE anno = %d)",
                $anno,
                $modalita,
                $anno
            ));
        } else {
            $creato = $wpdb->insert($this->esercizi, ['anno' => $anno, 'modalita' => $modalita], ['%d', '%s']);
        }

        return $creato === 1 && $wpdb->query($wpdb->prepare(
            "INSERT INTO {$this->annuali} (anno, categoria_associazione_id, voce_ministeriale_id)
             SELECT %d, ca.id, md.id FROM {$this->categorie} ca
             INNER JOIN {$this->catalogo} md ON md.id = ca.modello_d_id
             WHERE md.livello = 'analitica' AND md.area IN ('A', 'B', 'C', 'D', 'E') AND md.numero > 0
             ON DUPLICATE KEY UPDATE voce_ministeriale_id = {$this->annuali}.voce_ministeriale_id",
            $anno
        )) !== false;
    }

    /**
     * Serializza le scritture dello stesso anno. L'apertura operativa di un
     * anno senza registrazioni usa la modalità analitica finché manca la UI.
     *
     * @return mixed Risultato dell'operazione, WP_Error oppure false.
     */
    public function con_esercizio_bloccato(int $anno, callable $operazione, bool $inizializza = false) {
        $nuovo = $inizializza && $this->get($anno) === null;

        return $this->in_transazione(function () use ($anno, $operazione, $inizializza) {
            global $wpdb;

            $modalita = $wpdb->get_var($wpdb->prepare(
                "SELECT modalita FROM {$this->esercizi} WHERE anno = %d FOR UPDATE",
                $anno
            ));
            if ($modalita === null && $wpdb->last_error === '' && $inizializza
                && $this->inizializza_esercizio($anno, 'analitica', true)) {
                $modalita = 'analitica';
            }

            return $operazione(is_string($modalita) ? $modalita : null);
        }, $nuovo);
    }

    /**
     * Esegue un'operazione con un commit unico, fuori da altre transazioni.
     *
     * @return mixed Risultato dell'operazione, WP_Error oppure false.
     */
    public function in_transazione(callable $operazione, bool $inizializzazione = false) {
        global $wpdb;

        $errori_soppressi = $wpdb->suppress_errors(true);
        $iniziata = false;
        $confermato = false;
        try {
            $iniziata = $wpdb->query('START TRANSACTION') !== false;
            if (! $iniziata) {
                return false;
            }

            // Esercizi e categorie nuovi devono vedersi a vicenda prima di creare le mappature.
            if ($inizializzazione && $wpdb->get_var("SELECT id FROM {$this->catalogo} ORDER BY id LIMIT 1 FOR UPDATE") === null) {
                return false;
            }

            $risultato = $operazione();
            if ($risultato === false || is_wp_error($risultato)) {
                return $risultato;
            }
            $confermato = $wpdb->query('COMMIT') !== false;
            return $confermato ? $risultato : false;
        } finally {
            if ($iniziata && ! $confermato) {
                $wpdb->query('ROLLBACK');
            }
            $wpdb->suppress_errors($errori_soppressi);
        }
    }
}
