<?php

use PHPUnit\Framework\TestCase;

/**
 * Test MySQL de la migration 188 : références de fichiers de la configuration
 * et des bons de vol de découverte en forme canonique.
 *
 * La migration agit sur toutes les lignes des colonnes concernées. Le test
 * photographie ces colonnes et la table de sauvegarde de la migration avant
 * de commencer, et les rétablit à l'identique en tearDown, y compris en cas
 * d'échec ; ses propres lignes de configuration sont supprimées.
 *
 * @feature Sauvegarde et migrations
 */
class ReferencesFichiersConfigurationMigrationTest extends TestCase
{
    const CARTE_YEAR = 2098;

    private $db;
    private $snapshot = array();
    private $backup_rows = null;
    private $config_ids = array();
    private $vd_ids = array();
    private $migration;

    protected function setUp(): void
    {
        $CI = &get_instance();
        $this->db = $CI->db;
        if (!class_exists('CI_Migration')) {
            require_once BASEPATH . 'libraries/Migration.php';
        }
        require_once APPPATH . 'migrations/188_references_fichiers_configuration.php';
        $this->migration = new Migration_References_fichiers_configuration();

        foreach (Migration_References_fichiers_configuration::columns() as $table => list($key, $columns)) {
            foreach (array_keys($columns) as $column) {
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
        $backup = Migration_References_fichiers_configuration::BACKUP_TABLE;
        if ($this->db->table_exists($backup)) {
            $this->backup_rows = $this->db->query("SELECT * FROM `$backup`")->result_array();
        }
    }

    protected function tearDown(): void
    {
        // Une migration interrompue laisse sa transaction ouverte (AUTOCOMMIT=0)
        $this->db->trans_rollback();
        $this->db->_trans_status = TRUE;
        if ($this->vd_ids) {
            $this->db->query("DELETE FROM vols_decouverte WHERE id IN ("
                . implode(',', array_map('intval', $this->vd_ids)) . ")");
        }
        if ($this->config_ids) {
            $this->db->query("DELETE FROM configuration WHERE id IN (" . implode(',', array_map('intval', $this->config_ids)) . ")");
        }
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
        $backup = Migration_References_fichiers_configuration::BACKUP_TABLE;
        if ($this->backup_rows === null) {
            $this->db->query("DROP TABLE IF EXISTS `$backup`");
        } else {
            if (!$this->db->table_exists($backup)) {
                $this->migration->up();
            }
            $this->db->query("DELETE FROM `$backup`");
            foreach ($this->backup_rows as $row) {
                $this->db->query("INSERT INTO `$backup` (" . implode(',', array_map(function ($c) { return "`$c`"; }, array_keys($row)))
                    . ") VALUES (" . implode(',', array_map(function ($v) { return $v === null ? 'NULL' : $this->db->escape($v); }, $row)) . ")");
            }
        }
    }

    private function add_config($cle, $valeur, $file)
    {
        $this->db->insert('configuration', array('cle' => $cle, 'valeur' => $valeur, 'file' => $file));
        $this->config_ids[] = $this->db->insert_id();
        return $this->db->insert_id();
    }

    private function value($table, $column, $id)
    {
        $row = $this->db->select($column)->where('id', $id)->get($table)->row_array();
        return $row[$column];
    }

    /**
     * Scénario: Les fichiers de la configuration et les bons de vol de découverte
     *     sont référencés indépendamment de l'emplacement des fichiers
     *   Étant donné un fichier déposé depuis la page de configuration
     *   Et le fond d'une carte de membre
     *   Et un bon de vol de découverte déjà produit
     *   Et un paramètre ordinaire dont la valeur ressemble à un chemin
     *   Quand la base est mise à jour
     *   Alors les trois fichiers sont référencés relativement au répertoire des fichiers déposés
     *   Et le paramètre ordinaire est inchangé
     *   Et revenir à la version précédente rétablit exactement les références d'origine
     */
    public function testUpThenDown_RewritesFileReferencesAndRestoresThem()
    {
        $marker = 'test188_' . uniqid();
        $file_id = $this->add_config($marker . '_doc', '', './uploads/configuration/' . $marker . '.pdf');
        $fond_id = $this->add_config('carte_recto_' . self::CARTE_YEAR, 'uploads/configuration/' . $marker . '.png', null);
        $other_id = $this->add_config($marker . '_autre', 'uploads/ne_pas_toucher', null);

        // Bon créé par le test, supprimé dans tearDown() : le club testé n'en
        // a pas forcément
        $section = $this->db->query(
            "SELECT id FROM sections WHERE id <> 0 ORDER BY id LIMIT 1")->row_array();
        $this->db->insert('vols_decouverte', array(
            'date_vente' => date('Y-m-d'), 'club' => (int) $section['id'],
            'product' => 'TEST188', 'saisie_par' => 'phpunit',
            'beneficiaire' => $marker));
        $vd = array('id' => (int) $this->db->insert_id());
        $this->vd_ids[] = $vd['id'];
        $vd_original = 'uploads/vols_decouverte/vol_decouverte_' . $vd['id'] . '.pdf';
        $this->db->where('id', $vd['id'])->update('vols_decouverte', array('pdf_path' => $vd_original));

        $this->assertTrue((bool) $this->migration->up());
        $this->assertSame('configuration/' . $marker . '.pdf', $this->value('configuration', 'file', $file_id));
        $this->assertSame('configuration/' . $marker . '.png', $this->value('configuration', 'valeur', $fond_id));
        $this->assertSame('uploads/ne_pas_toucher', $this->value('configuration', 'valeur', $other_id));
        $this->assertSame('vols_decouverte/vol_decouverte_' . $vd['id'] . '.pdf', $this->value('vols_decouverte', 'pdf_path', $vd['id']));

        $this->assertTrue((bool) $this->migration->down());
        $this->assertSame('./uploads/configuration/' . $marker . '.pdf', $this->value('configuration', 'file', $file_id));
        $this->assertSame('uploads/configuration/' . $marker . '.png', $this->value('configuration', 'valeur', $fond_id));
        $this->assertSame($vd_original, $this->value('vols_decouverte', 'pdf_path', $vd['id']));
    }
}
