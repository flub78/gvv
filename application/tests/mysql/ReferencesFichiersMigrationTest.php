<?php

use PHPUnit\Framework\TestCase;

/**
 * Test MySQL de la migration 187 : références de fichiers en forme canonique.
 *
 * La migration agit sur toutes les lignes des colonnes concernées. Le test
 * photographie ces colonnes et la table de sauvegarde de la migration avant
 * de commencer, et les rétablit à l'identique en tearDown, y compris en cas
 * d'échec ; ses propres lignes sont supprimées.
 *
 * @feature Stockage des fichiers
 */
class ReferencesFichiersMigrationTest extends TestCase
{
    private $db;
    private $snapshot = array();
    private $backup_rows = null;
    private $attachment_ids = array();
    private $newsletter_id = null;

    protected function setUp(): void
    {
        $CI = &get_instance();
        $this->db = $CI->db;
        if (!class_exists('CI_Migration')) {
            require_once BASEPATH . 'libraries/Migration.php';
        }
        require_once APPPATH . 'migrations/187_references_fichiers_relatives.php';

        foreach (Migration_References_fichiers_relatives::columns() as $table => list($key, $columns)) {
            if (!$this->db->table_exists($table)) {
                continue;
            }
            foreach (array_keys($columns) as $column) {
                if (!$this->db->field_exists($column, $table)) {
                    continue;
                }
                foreach ($this->db->query("SELECT `$key` AS k, `$column` AS v FROM `$table`")->result_array() as $row) {
                    $this->snapshot[$table][$column][$key][$row['k']] = $row['v'];
                }
            }
        }
        // Date de modification relevée en dernier, donc remise en dernier :
        // remettre les autres colonnes la change.
        foreach (array_keys($this->snapshot) as $table) {
            if ($this->db->field_exists('updated_at', $table)
                && !isset($this->snapshot[$table]['updated_at'])) {
                $key = key(reset($this->snapshot[$table]));
                foreach ($this->db->query("SELECT `$key` AS k, `updated_at` AS v FROM `$table`")->result_array() as $row) {
                    $this->snapshot[$table]['updated_at'][$key][$row['k']] = $row['v'];
                }
            }
        }
        $backup = Migration_References_fichiers_relatives::BACKUP_TABLE;
        if ($this->db->table_exists($backup)) {
            $this->backup_rows = $this->db->query("SELECT * FROM `$backup`")->result_array();
        }
    }

    protected function tearDown(): void
    {
        // Une migration interrompue par une erreur laisse sa transaction ouverte
        // (AUTOCOMMIT=0) : sans cette annulation, la remise en état ci-dessous
        // ne serait jamais validée.
        $this->db->trans_rollback();
        $this->db->_trans_status = TRUE;
        foreach ($this->attachment_ids as $id) {
            $this->db->query("DELETE FROM attachments WHERE id = " . (int) $id);
        }
        if ($this->newsletter_id) {
            $this->db->query("DELETE FROM newsletters WHERE id = " . (int) $this->newsletter_id);
        }
        // Colonnes rétablies à l'identique
        foreach ($this->snapshot as $table => $columns) {
            foreach ($columns as $column => $by_key) {
                foreach ($by_key as $key => $values) {
                    $current = array();
                    foreach ($this->db->query("SELECT `$key` AS k, `$column` AS v FROM `$table`")->result_array() as $row) {
                        $current[$row['k']] = $row['v'];
                    }
                    foreach ($values as $k => $v) {
                        if (array_key_exists($k, $current) && $current[$k] !== $v) {
                            $this->db->query("UPDATE `$table` SET `$column` = "
                                . ($v === null ? 'NULL' : $this->db->escape($v))
                                . " WHERE `$key` = " . $this->db->escape($k));
                        }
                    }
                }
            }
        }
        // Table de sauvegarde de la migration rétablie dans son état d'origine
        $backup = Migration_References_fichiers_relatives::BACKUP_TABLE;
        if ($this->backup_rows === null) {
            $this->db->query("DROP TABLE IF EXISTS `$backup`");
        } else {
            if (!$this->db->table_exists($backup)) {
                $this->create_backup_table();
            }
            $this->db->query("DELETE FROM `$backup`");
            foreach ($this->backup_rows as $row) {
                $this->db->query("INSERT INTO `$backup` (" . implode(',', array_map(function ($c) { return "`$c`"; }, array_keys($row)))
                    . ") VALUES (" . implode(',', array_map(function ($v) { return $v === null ? 'NULL' : $this->db->escape($v); }, $row)) . ")");
            }
        }
    }

    private function create_backup_table()
    {
        $this->db->query("CREATE TABLE `" . Migration_References_fichiers_relatives::BACKUP_TABLE . "` (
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
            UNIQUE KEY `uk_migration_187_references` (`table_name`, `column_name`, `row_key`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
    }

    private function add_attachment($file)
    {
        $this->db->query("INSERT INTO attachments (referenced_table, referenced_id, description, file, club)
            VALUES ('tests', '187', 'test migration 187', " . $this->db->escape($file) . ", 0)");
        $id = $this->db->insert_id();
        $this->attachment_ids[] = $id;
        return $id;
    }

    private function value($table, $column, $id)
    {
        $row = $this->db->query("SELECT `$column` AS v FROM `$table` WHERE id = " . (int) $id)->row_array();
        return $row['v'];
    }

    /**
     * Scénario: Les références de fichiers deviennent indépendantes de l'emplacement des fichiers
     *   Étant donné des justificatifs et une édition de la veille enregistrés
     *     par une version précédente de GVV
     *   Quand la base est mise à jour
     *   Alors leurs références ne désignent plus que le chemin du fichier
     *     dans sa catégorie
     *   Et une référence qui n'est pas reconnue est laissée telle quelle
     */
    public function testUp_RewritesRecognizedReferencesToCanonicalForm()
    {
        $a1 = $this->add_attachment('./uploads/attachments/2025/Planeur/123456_facture.pdf');
        $a2 = $this->add_attachment('uploads/attachments/2025/Planeur/123457_recu.jpg');
        $a3 = $this->add_attachment('/srv/ailleurs/facture.pdf');
        $this->db->query("INSERT INTO newsletters (title, period_start, period_end, pdf_path, draft_path)
            VALUES ('test migration 187', '2026-01-01', '2026-01-31',
                    './uploads/newsletters/veille_187.pdf',
                    '/var/www/html/autre/application/storage/newsletter/editions/187/v1/brouillon.md')");
        $this->newsletter_id = $this->db->insert_id();

        $migration = new Migration_References_fichiers_relatives();
        $this->assertTrue($migration->up());

        $this->assertSame('attachments/2025/Planeur/123456_facture.pdf', $this->value('attachments', 'file', $a1));
        $this->assertSame('attachments/2025/Planeur/123457_recu.jpg', $this->value('attachments', 'file', $a2));
        $this->assertSame('/srv/ailleurs/facture.pdf', $this->value('attachments', 'file', $a3));
        $this->assertSame('newsletters/veille_187.pdf', $this->value('newsletters', 'pdf_path', $this->newsletter_id));
        $this->assertSame('newsletter/editions/187/v1/brouillon.md', $this->value('newsletters', 'draft_path', $this->newsletter_id));
    }

    /**
     * Scénario: Une sauvegarde antérieure à la mise à jour peut être restaurée puis remise à jour
     *   Étant donné une base mise à jour
     *   Et une sauvegarde prise avant la mise à jour, restaurée sans effacer la base
     *   Quand la base est de nouveau mise à jour
     *   Alors la mise à jour réussit
     *   Et les références restaurées désignent leur fichier dans sa catégorie
     *   Et revenir ensuite à la version précédente rétablit les références restaurées
     */
    public function testUp_AfterRestoringOlderBackup_Succeeds()
    {
        $a1 = $this->add_attachment('./uploads/attachments/2025/Planeur/423456_facture.pdf');
        $migration = new Migration_References_fichiers_relatives();
        $this->assertTrue($migration->up());

        // Restauration de la sauvegarde ancienne : la référence retrouve sa forme
        // d'avant la mise à jour, la table des valeurs d'origine reste en place.
        $this->db->query("UPDATE attachments SET file = './uploads/attachments/2025/Planeur/423457_autre.pdf' WHERE id = " . (int) $a1);

        $this->assertTrue($migration->up());
        $this->assertSame('attachments/2025/Planeur/423457_autre.pdf', $this->value('attachments', 'file', $a1));

        $this->assertTrue($migration->down());
        $this->assertSame('./uploads/attachments/2025/Planeur/423457_autre.pdf', $this->value('attachments', 'file', $a1));
    }

    /**
     * Scénario: Revenir à la version précédente rétablit les références d'origine
     *   Étant donné une base mise à jour dont les références de fichiers ont été simplifiées
     *   Et un justificatif déposé après la mise à jour
     *   Quand la mise à jour est annulée
     *   Alors chaque référence retrouve exactement sa valeur d'origine
     *   Et le justificatif déposé après la mise à jour reçoit la forme que
     *     l'ancienne version sait lire
     */
    public function testDown_RestoresOriginalValuesExactly()
    {
        $a1 = $this->add_attachment('./uploads/attachments/2025/Planeur/223456_facture.pdf');
        $this->db->query("INSERT INTO newsletters (title, period_start, period_end, draft_path)
            VALUES ('test migration 187', '2026-01-01', '2026-01-31',
                    '/var/www/html/autre/application/storage/newsletter/editions/188/v2/brouillon.md')");
        $this->newsletter_id = $this->db->insert_id();

        $migration = new Migration_References_fichiers_relatives();
        $this->assertTrue($migration->up());
        $a2 = $this->add_attachment('attachments/2026/Planeur/323456_nouveau.pdf');
        $this->assertTrue($migration->down());

        $this->assertSame('./uploads/attachments/2025/Planeur/223456_facture.pdf', $this->value('attachments', 'file', $a1));
        $this->assertSame('./uploads/attachments/2026/Planeur/323456_nouveau.pdf', $this->value('attachments', 'file', $a2));
        $this->assertSame('/var/www/html/autre/application/storage/newsletter/editions/188/v2/brouillon.md',
            $this->value('newsletters', 'draft_path', $this->newsletter_id));

        // Les lignes préexistantes que la migration avait réécrites retrouvent leur valeur d'avant-test,
        // sauf si la base était déjà migrée (elles sont alors rétablies par tearDown).
        if ($this->backup_rows === null) {
            foreach ($this->snapshot as $table => $columns) {
                foreach ($columns as $column => $by_key) {
                    foreach ($by_key as $key => $values) {
                        foreach ($this->db->query("SELECT `$key` AS k, `$column` AS v FROM `$table`")->result_array() as $row) {
                            if (array_key_exists($row['k'], $values)) {
                                $this->assertSame($values[$row['k']], $row['v'], "$table.$column [{$row['k']}]");
                            }
                        }
                    }
                }
            }
        }
    }
}
