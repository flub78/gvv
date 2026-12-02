<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH . 'libraries/Gvv_storage.php';

/**
 * Migration 187 : références de fichiers enregistrées en forme canonique
 *
 * Les chemins de fichiers enregistrés en base deviennent relatifs à la racine
 * de leur type (uploads ou storage) : « ./uploads/documents/x.pdf » devient
 * « documents/x.pdf ». Le code les résout par Gvv_storage, qui accepte aussi,
 * de façon permanente, les formes historiques (sauvegardes anciennes).
 *
 * Seules les valeurs reconnues sont réécrites ; les autres sont laissées
 * telles quelles et listées dans le journal. Les valeurs d'origine sont
 * conservées dans migration_187_references pour que la descente les rétablisse
 * exactement. Les valeurs écrites après la montée reçoivent à la descente le
 * préfixe historique de leur colonne.
 *
 * @see doc/plans/multitenant_plan.md §3.4.3
 * @see doc/design_notes/multitenant_detailed_design.md §1.4, §1.6 phase 3
 */
class Migration_References_fichiers_relatives extends CI_Migration {

    const BACKUP_TABLE = 'migration_187_references';
    /** Numéro affiché dans le journal (la migration 188 réutilise ce mécanisme) */
    const NUMBER = 187;

    /**
     * table => [clé primaire, [colonne => [type, préfixe historique, condition SQL facultative]]]
     * Le préfixe sert à la descente des valeurs écrites après la montée ; la
     * condition limite les lignes traitées (colonne générique).
     */
    public static function columns() {
        return array(
            'attachments'           => array('id', array(
                'file'        => array('uploads', './uploads/'),
                'file_backup' => array('uploads', './uploads/'),
            )),
            'archived_documents'    => array('id', array(
                'file_path'   => array('uploads', './uploads/'),
            )),
            'newsletters'           => array('id', array(
                'pdf_path'    => array('uploads', './uploads/'),
                'draft_path'  => array('storage', null),
            )),
            'form_submission_files' => array('id', array(
                'storage_path' => array('uploads', 'uploads/'),
            )),
            'vols_decouverte_looks' => array('id', array(
                'fond_recto_path' => array('uploads', 'uploads/'),
                'fond_verso_path' => array('uploads', 'uploads/'),
            )),
            'membres'               => array('mlogin', array(
                'signature_path' => array('uploads', 'uploads/'),
            )),
            'acceptance_items'      => array('id', array(
                'pdf_path'    => array('uploads', 'uploads/'),
            )),
        );
    }

    public function up() {
        $this->db->query("CREATE TABLE IF NOT EXISTS `" . static::BACKUP_TABLE . "` (
            `id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
            `table_name` VARCHAR(64) NOT NULL,
            `column_name` VARCHAR(64) NOT NULL,
            `row_key` VARCHAR(64) NOT NULL,
            `original_value` VARCHAR(1024) NOT NULL,
            `created_at` DATETIME NULL,
            `updated_at` DATETIME NULL,
            `created_by` VARCHAR(50) NULL,
            `updated_by` VARCHAR(50) NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uk_" . static::BACKUP_TABLE . "` (`table_name`, `column_name`, `row_key`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
          COMMENT='Valeurs d''origine des références de fichiers (descente de la migration " . static::NUMBER . ")'");
        // La montée ne s'exécute que sous son niveau : une table déjà présente
        // date d'une montée antérieure à la restauration d'une sauvegarde plus
        // ancienne, et ses valeurs ne correspondent plus aux données.
        $this->db->query("DELETE FROM `" . static::BACKUP_TABLE . "`");

        $now = date('Y-m-d H:i:s');
        $rewritten = 0;
        $this->db->trans_start();
        foreach (static::columns() as $table => list($key, $columns)) {
            if (!$this->db->table_exists($table)) {
                continue;
            }
            foreach ($columns as $column => $column_spec) {
                list($type, $prefix) = $column_spec;
                $where = isset($column_spec[2]) ? ' AND (' . $column_spec[2] . ')' : '';
                if (!$this->db->field_exists($column, $table)) {
                    continue;
                }
                $rows = $this->db->query("SELECT `$key` AS k, `$column` AS v FROM `$table`
                    WHERE `$column` IS NOT NULL AND `$column` <> '' AND `$column` <> '0'" . $where)->result_array();
                foreach ($rows as $row) {
                    try {
                        $canonical = Gvv_storage::canonique($type, $row['v']);
                    } catch (InvalidArgumentException $e) {
                        log_message('error', "Migration " . static::NUMBER . ": $table.$column [{$row['k']}] non reconnu, laissé tel quel : {$row['v']}");
                        continue;
                    }
                    if ($canonical === $row['v']) {
                        continue;
                    }
                    $this->db->insert(static::BACKUP_TABLE, array(
                        'table_name'     => $table,
                        'column_name'    => $column,
                        'row_key'        => (string) $row['k'],
                        'original_value' => $row['v'],
                        'created_at'     => $now,
                        'updated_at'     => $now,
                        'created_by'     => 'migration',
                        'updated_by'     => 'migration',
                    ));
                    $this->db->where($key, $row['k'])->update($table, array($column => $canonical));
                    $rewritten++;
                }
            }
        }
        $this->db->trans_complete();
        log_message('info', "Migration " . static::NUMBER . ": $rewritten références de fichiers réécrites en forme canonique");
        return $this->db->trans_status();
    }

    public function down() {
        if (!$this->db->table_exists(static::BACKUP_TABLE)) {
            return true;
        }
        $this->db->trans_start();
        foreach (static::columns() as $table => list($key, $columns)) {
            if (!$this->db->table_exists($table)) {
                continue;
            }
            foreach ($columns as $column => $column_spec) {
                list($type, $prefix) = $column_spec;
                $where = isset($column_spec[2]) ? ' AND (' . $column_spec[2] . ')' : '';
                if (!$this->db->field_exists($column, $table)) {
                    continue;
                }
                $saved = array();
                foreach ($this->db->where(array('table_name' => $table, 'column_name' => $column))
                        ->get(static::BACKUP_TABLE)->result_array() as $b) {
                    $saved[$b['row_key']] = $b['original_value'];
                }
                $rows = $this->db->query("SELECT `$key` AS k, `$column` AS v FROM `$table`
                    WHERE `$column` IS NOT NULL AND `$column` <> '' AND `$column` <> '0'" . $where)->result_array();
                foreach ($rows as $row) {
                    $k = (string) $row['k'];
                    if (isset($saved[$k])) {
                        // Valeur d'origine, sauf si la ligne a changé de fichier depuis
                        try {
                            $same = Gvv_storage::canonique($type, $saved[$k]) === $row['v'];
                        } catch (InvalidArgumentException $e) {
                            $same = false;
                        }
                        if ($same) {
                            $this->db->where($key, $row['k'])->update($table, array($column => $saved[$k]));
                            continue;
                        }
                    }
                    $historic = $this->historic_form($type, $prefix, $row['v']);
                    if ($historic !== null && $historic !== $row['v']) {
                        $this->db->where($key, $row['k'])->update($table, array($column => $historic));
                    }
                }
            }
        }
        $this->db->trans_complete();
        if ($this->db->trans_status()) {
            $this->db->query("DROP TABLE `" . static::BACKUP_TABLE . "`");
        }
        return $this->db->trans_status();
    }

    /**
     * Forme historique d'une valeur canonique écrite après la montée.
     * Une valeur déjà historique (préfixe ou chemin absolu) est laissée.
     */
    private function historic_form($type, $prefix, $value) {
        if ($value[0] === '/' || strpos($value, './') === 0
            || ($prefix !== null && strpos($value, $prefix) === 0)) {
            return null;
        }
        if ($prefix === null) {
            return Gvv_storage::racine($type) . '/' . $value;
        }
        return $prefix . $value;
    }
}
