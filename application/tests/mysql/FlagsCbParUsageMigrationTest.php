<?php

use PHPUnit\Framework\TestCase;

/**
 * PHPUnit Tests — Migration 100 : flags CB par usage
 *
 * Teste :
 * - up() ajoute has_vd_par_cb et has_approvisio_par_cb dans sections
 * - up() initialise les flags à 1 pour les sections avec enabled = '1' dans paiements_en_ligne_config
 * - down() supprime les deux colonnes
 */
class FlagsCbParUsageMigrationTest extends TestCase
{
    private $db;
    private $flags = array();
    private $sections_creees = array();

    protected function setUp(): void
    {
        $CI = &get_instance();
        $this->db = $CI->db;

        if (!class_exists('CI_Migration')) {
            require_once BASEPATH . 'libraries/Migration.php';
        }
        require_once APPPATH . 'migrations/100_flags_cb_par_usage.php';

        // Indicateurs relevés avant le test, remis tels quels après : un
        // administrateur a pu les régler à la main depuis la migration
        $this->flags = $this->columnExists('sections', 'has_vd_par_cb')
            ? $this->db->query("SELECT id, has_vd_par_cb, has_approvisio_par_cb
                                  FROM sections")->result_array()
            : array();

        // État propre avant le test : supprimer les colonnes si elles existent déjà
        if ($this->columnExists('sections', 'has_vd_par_cb')) {
            $this->db->query("ALTER TABLE `sections` DROP COLUMN `has_vd_par_cb`");
        }
        if ($this->columnExists('sections', 'has_approvisio_par_cb')) {
            $this->db->query("ALTER TABLE `sections` DROP COLUMN `has_approvisio_par_cb`");
        }
    }

    protected function tearDown(): void
    {
        // Restaurer l'état : remettre les colonnes si elles ont été supprimées par down()
        if (!$this->columnExists('sections', 'has_vd_par_cb')) {
            $this->db->query(
                "ALTER TABLE `sections` ADD COLUMN `has_vd_par_cb` TINYINT(1) NOT NULL DEFAULT 0 AFTER `bar_account_id`"
            );
        }
        if (!$this->columnExists('sections', 'has_approvisio_par_cb')) {
            $this->db->query(
                "ALTER TABLE `sections` ADD COLUMN `has_approvisio_par_cb` TINYINT(1) NOT NULL DEFAULT 0 AFTER `has_vd_par_cb`"
            );
        }

        // Sections et réglages de paiement créés par le test
        foreach ($this->sections_creees as $id) {
            $this->db->query("DELETE FROM paiements_en_ligne_config WHERE club = ?",
                array($id));
            $this->db->query("DELETE FROM sections WHERE id = ?", array($id));
        }
        $this->sections_creees = array();

        foreach ($this->flags as $row) {
            $this->db->query("UPDATE sections SET has_vd_par_cb = ?,
                                     has_approvisio_par_cb = ?
                               WHERE id = ?", array((int) $row['has_vd_par_cb'],
                (int) $row['has_approvisio_par_cb'], (int) $row['id']));
        }
    }

    /**
     * Section créée par le test, avec le paiement en ligne activé ou non :
     * le club testé n'en a pas forcément
     */
    private function section_paiement($enabled)
    {
        $this->db->insert('sections', array('nom' => 'Test CB ' . uniqid()));
        $id = (int) $this->db->insert_id();
        $this->sections_creees[] = $id;
        $this->db->insert('paiements_en_ligne_config', array(
            'plateforme' => 'helloasso', 'param_key' => 'enabled',
            'param_value' => $enabled, 'club' => $id));
        return $id;
    }

    /** Indicateurs de paiement par carte d'une section */
    private function flags_section($id)
    {
        return $this->db->query("SELECT has_vd_par_cb, has_approvisio_par_cb
                                   FROM sections WHERE id = ?", array($id))->row_array();
    }

    private function columnExists($table, $column)
    {
        $t = $this->db->escape_str($table);
        $c = $this->db->escape_str($column);
        $row = $this->db->query(
            "SELECT COUNT(*) AS cnt FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '$t' AND COLUMN_NAME = '$c'"
        )->row_array();
        return isset($row['cnt']) && (int) $row['cnt'] > 0;
    }

    private function getColumnMeta($table, $column)
    {
        $t = $this->db->escape_str($table);
        $c = $this->db->escape_str($column);
        return $this->db->query(
            "SELECT COLUMN_DEFAULT, IS_NULLABLE, DATA_TYPE
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '$t' AND COLUMN_NAME = '$c'"
        )->row_array();
    }

    // ── up() ─────────────────────────────────────────────────────────────────

    public function testUpAddsHasVdParCbColumn()
    {
        $this->assertFalse($this->columnExists('sections', 'has_vd_par_cb'),
            'La colonne ne doit pas exister avant up()');

        $migration = new Migration_Flags_Cb_Par_Usage();
        $result = $migration->up();

        $this->assertTrue($result, 'up() doit retourner true');
        $this->assertTrue($this->columnExists('sections', 'has_vd_par_cb'),
            'La colonne has_vd_par_cb doit exister après up()');
    }

    public function testUpAddsHasApprovisioParCbColumn()
    {
        $migration = new Migration_Flags_Cb_Par_Usage();
        $migration->up();

        $this->assertTrue($this->columnExists('sections', 'has_approvisio_par_cb'),
            'La colonne has_approvisio_par_cb doit exister après up()');
    }

    public function testHasVdParCbDefaultIsZero()
    {
        $migration = new Migration_Flags_Cb_Par_Usage();
        $migration->up();

        $col = $this->getColumnMeta('sections', 'has_vd_par_cb');
        $this->assertEquals('0', $col['COLUMN_DEFAULT'], 'DEFAULT has_vd_par_cb doit être 0');
        $this->assertEquals('tinyint', $col['DATA_TYPE']);
        $this->assertEquals('NO', $col['IS_NULLABLE']);
    }

    public function testHasApprovisioParCbDefaultIsZero()
    {
        $migration = new Migration_Flags_Cb_Par_Usage();
        $migration->up();

        $col = $this->getColumnMeta('sections', 'has_approvisio_par_cb');
        $this->assertEquals('0', $col['COLUMN_DEFAULT'], 'DEFAULT has_approvisio_par_cb doit être 0');
        $this->assertEquals('tinyint', $col['DATA_TYPE']);
        $this->assertEquals('NO', $col['IS_NULLABLE']);
    }

    /**
     * @feature Paiements en ligne
     * Scénario: Une section qui payait déjà en ligne garde le paiement par carte
     *   Étant donné une section où le paiement en ligne était activé
     *   Quand la base est mise à jour
     *   Alors le paiement par carte est proposé pour les vols de découverte
     *   Et pour l'approvisionnement du compte pilote
     */
    public function testDataMigrationSetsFlags()
    {
        $id = $this->section_paiement('1');

        $migration = new Migration_Flags_Cb_Par_Usage();
        $migration->up();

        $this->assertEquals(array('has_vd_par_cb' => '1',
            'has_approvisio_par_cb' => '1'), $this->flags_section($id));
    }

    /**
     * @feature Paiements en ligne
     * Scénario: Une section sans paiement en ligne n'en reçoit pas
     *   Étant donné une section où le paiement en ligne était désactivé
     *   Quand la base est mise à jour
     *   Alors le paiement par carte n'est proposé ni pour les vols de découverte
     *   Ni pour l'approvisionnement du compte pilote
     */
    public function testDataMigrationDoesNotAffectDisabledSections()
    {
        $id = $this->section_paiement('0');

        $migration = new Migration_Flags_Cb_Par_Usage();
        $migration->up();

        $this->assertEquals(array('has_vd_par_cb' => '0',
            'has_approvisio_par_cb' => '0'), $this->flags_section($id));
    }

    // ── down() ───────────────────────────────────────────────────────────────

    public function testDownRemovesColumns()
    {
        $migration = new Migration_Flags_Cb_Par_Usage();
        $migration->up();
        $this->assertTrue($this->columnExists('sections', 'has_vd_par_cb'));
        $this->assertTrue($this->columnExists('sections', 'has_approvisio_par_cb'));

        $result = $migration->down();

        $this->assertTrue($result, 'down() doit retourner true');
        $this->assertFalse($this->columnExists('sections', 'has_vd_par_cb'),
            'has_vd_par_cb doit être supprimée après down()');
        $this->assertFalse($this->columnExists('sections', 'has_approvisio_par_cb'),
            'has_approvisio_par_cb doit être supprimée après down()');
    }
}
