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

    public function get(int $anno, bool $blocca = false): ?array {
        global $wpdb;

        $esercizio = $blocca
            ? $wpdb->get_row($wpdb->prepare("SELECT anno, modalita FROM {$this->esercizi} WHERE anno = %d FOR UPDATE", $anno), ARRAY_A)
            : $wpdb->get_row($wpdb->prepare("SELECT anno, modalita FROM {$this->esercizi} WHERE anno = %d", $anno), ARRAY_A);

        return is_array($esercizio) ? $esercizio : null;
    }

    /** @return array Esercizi in ordine decrescente. */
    public function get_all(): array {
        global $wpdb;

        return $wpdb->get_results("SELECT anno, modalita FROM {$this->esercizi} ORDER BY anno DESC", ARRAY_A) ?: [];
    }

    public function get_modalita_proposta(int $anno): string {
        $precedente = $this->get_precedente($anno);
        $proposta = $precedente['modalita'] ?? 'analitica';
        return $this->modalita_valida($anno, $proposta) ? $proposta : 'analitica';
    }

    private function get_precedente(int $anno): ?array {
        global $wpdb;

        return $wpdb->get_row($wpdb->prepare(
            "SELECT anno, modalita FROM {$this->esercizi} WHERE anno < %d ORDER BY anno DESC LIMIT 1",
            $anno
        ), ARRAY_A);
    }

    /**
     * Propone le assegnazioni dell'ultimo esercizio precedente compatibili con la nuova modalità.
     */
    public function get_proposte(int $anno, string $modalita): ?array {
        global $wpdb;

        $precedente = $this->get_precedente($anno);
        if ($wpdb->last_error !== '') {
            return null;
        }
        if ($precedente === null) {
            return [];
        }

        $categorie = new TerzoConto_Categorie_Repository();
        $righe = $categorie->get_mappature_annuali((int) $precedente['anno']);
        if ($wpdb->last_error !== '') {
            return null;
        }
        return array_values(array_filter(
            $righe,
            function (array $riga) use ($anno, $modalita): bool {
                return $riga['annuale_id'] !== null && $this->livello_ammesso($anno, $modalita, $riga['annuale_livello']);
            }
        ));
    }

    public function create(int $anno, string $modalita, bool $solo_nuovo = false): bool {
        if (! $this->modalita_valida($anno, $modalita)) {
            return false;
        }

        return $this->in_transazione(function () use ($anno, $modalita, $solo_nuovo): bool {
            return $this->inizializza_esercizio($anno, $modalita, $solo_nuovo);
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
                $incomplete = $this->get_categorie_incomplete($anno);
                if ($incomplete === null || $incomplete !== []) {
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
     * Categorie usate che richiedono un intervento prima dell'analitica.
     * Include i riferimenti associativi orfani e i movimenti annullati.
     */
    public function get_categorie_incomplete(int $anno): ?array {
        global $wpdb;

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT m.categoria_associazione_id, ca.nome, COUNT(*) AS movimenti,
                    SUM(m.tipo = 'entrata') AS entrate, SUM(m.tipo = 'uscita') AS uscite
             FROM {$this->movimenti} m
             LEFT JOIN {$this->categorie} ca ON ca.id = m.categoria_associazione_id
             LEFT JOIN {$this->annuali} a ON a.anno = m.anno AND a.categoria_associazione_id = ca.id
             LEFT JOIN {$this->catalogo} md ON md.id = a.voce_ministeriale_id
             WHERE m.anno = %d
             GROUP BY m.categoria_associazione_id, ca.nome, md.id, md.livello, md.tipo
             HAVING ca.nome IS NULL OR md.id IS NULL OR md.livello NOT IN ('analitica', 'comune')
                 OR COUNT(*) <> SUM(CASE WHEN (m.tipo = 'entrata' AND md.tipo = 'E')
                   OR (m.tipo = 'uscita' AND md.tipo = 'U') THEN 1 ELSE 0 END)
             ORDER BY ca.nome, m.categoria_associazione_id",
            $anno
        ), ARRAY_A);
        return $wpdb->last_error === '' ? $rows : null;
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
                "SELECT md.livello, md.tipo FROM {$this->categorie} ca
                 INNER JOIN {$this->catalogo} md ON md.id = %d WHERE ca.id = %d",
                $voce_id,
                $categoria_id
            ), ARRAY_A);

            if ($voce === null || ! $this->livello_ammesso($anno, $modalita, $voce['livello'])) {
                return false;
            }

            $tipo = $voce['tipo'] === 'E' ? 'entrata' : 'uscita';
            $incompatibile = $wpdb->get_var($wpdb->prepare(
                "SELECT 1 FROM {$this->movimenti}
                 WHERE anno = %d AND categoria_associazione_id = %d AND tipo <> %s LIMIT 1",
                $anno,
                $categoria_id,
                $tipo
            ));
            if ($incompatibile !== null || $wpdb->last_error !== '') {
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

        if ($creato !== 1) {
            return false;
        }

        $proposte = $this->get_proposte($anno, $modalita);
        if ($proposte === null) {
            return false;
        }
        foreach (array_chunk($proposte, 200) as $gruppo) {
            $valori = [];
            foreach ($gruppo as $riga) {
                array_push($valori, $anno, (int) $riga['id'], (int) $riga['annuale_id']);
            }
            $segnaposto = implode(', ', array_fill(0, count($gruppo), '(%d, %d, %d)'));
            if ($wpdb->query($wpdb->prepare(
                "INSERT INTO {$this->annuali} (anno, categoria_associazione_id, voce_ministeriale_id)
                 VALUES {$segnaposto}
                 ON DUPLICATE KEY UPDATE voce_ministeriale_id = {$this->annuali}.voce_ministeriale_id",
                $valori
            )) === false) {
                return false;
            }
        }
        return true;
    }

    /**
     * Serializza le scritture dello stesso anno.
     *
     * @return mixed Risultato dell'operazione, WP_Error oppure false.
     */
    public function con_esercizio_bloccato(int $anno, callable $operazione) {
        return $this->in_transazione(function () use ($anno, $operazione) {
            global $wpdb;

            $modalita = $wpdb->get_var($wpdb->prepare(
                "SELECT modalita FROM {$this->esercizi} WHERE anno = %d FOR UPDATE",
                $anno
            ));
            return $operazione(is_string($modalita) ? $modalita : null);
        });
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
