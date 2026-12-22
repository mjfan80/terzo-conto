<?php

if (! defined('ABSPATH')) {
    exit;
}

class TerzoConto_Conti_Repository {
    private string $table;
    private string $movimenti_table;

    public function __construct() {
        global $wpdb;
        $this->table = $wpdb->prefix . 'terzoconto_conti';
        $this->movimenti_table = $wpdb->prefix . 'terzoconto_movimenti';
    }

    public function get_all(): array {
        global $wpdb;
        $table = esc_sql($this->table);

        return $wpdb->get_results(
            "SELECT * FROM $table ORDER BY nome ASC",
            ARRAY_A
        ) ?: [];
    }

    public function find_by_id(int $id, bool $blocca = false): ?array {
        global $wpdb;

        $id = absint($id);
        if ($id <= 0) {
            return null;
        }
        $table = esc_sql($this->table);

        $row = $blocca
            ? $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id = %d FOR UPDATE", $id), ARRAY_A)
            : $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id = %d", $id), ARRAY_A);
        return is_array($row) ? $row : null;
    }

    public function create(string $nome, string $descrizione, int $tracciabile = 0, int $attivo = 1): bool {
        global $wpdb;

        $descrizione = sanitize_textarea_field($descrizione);
        $tracciabile = absint($tracciabile);
        $attivo = absint($attivo);

        return (bool) $wpdb->insert(
            $this->table,
            [
                'nome' => $nome,
                'descrizione' => $descrizione,
                'tracciabile' => $tracciabile,
                'attivo' => $attivo,
            ],
            ['%s', '%s', '%d', '%d']
        );
    }

    public function update(int $id, string $nome, string $descrizione, int $tracciabile, int $attivo): bool {
        global $wpdb;

        $id = absint($id);
        if ($id <= 0) {
            return false;
        }

        $descrizione = sanitize_textarea_field($descrizione);
        $tracciabile = absint($tracciabile);
        $attivo = absint($attivo);

        return false !== $wpdb->update(
            $this->table,
            [
                'nome' => $nome,
                'descrizione' => $descrizione,
                'tracciabile' => $tracciabile,
                'attivo' => $attivo,
            ],
            ['id' => $id],
            ['%s', '%s', '%d', '%d'],
            ['%d']
        );
    }

    public function count_movimenti(int $conto_id): int {
        global $wpdb;

        $conto_id = absint($conto_id);
        if ($conto_id <= 0) {
            return 0;
        }
        $movimenti_table = esc_sql($this->movimenti_table);

        return (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM $movimenti_table WHERE conto_id = %d",
                $conto_id
            )
        );
    }

    public function can_delete(int $conto_id): bool {
        return $this->count_movimenti($conto_id) === 0;
    }

    public function delete(int $id): bool {
        global $wpdb;

        $id = absint($id);
        if ($id <= 0) {
            return false;
        }

        return 1 === $wpdb->query($wpdb->prepare(
            "DELETE FROM {$this->table} WHERE id = %d
             AND NOT EXISTS (SELECT 1 FROM {$this->movimenti_table} WHERE conto_id = %d)",
            $id,
            $id
        ));
    }
}
