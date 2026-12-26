<?php

use PHPUnit\Framework\TestCase;

require_once APPPATH . 'libraries/Mot_de_passe.php';
require_once APPPATH . 'libraries/Renouvellement_mot_de_passe.php';
require_once __DIR__ . '/ComptesDeTest.php';

/**
 * Migration 202, jouée sur une table créée par le test : les permissions
 * du club ne sont pas touchées.
 *
 * @feature Authentification et autorisations
 */
class ArchivagePermissionsMigrationTest extends TestCase
{
    private $db;
    private $table;

    protected function setUp(): void
    {
        $this->db = get_instance()->db;
        $this->table = 'zperm' . substr(uniqid(), -9);
        $this->db->query("CREATE TABLE `{$this->table}` (`page` varchar(20))");
        $this->db->query("INSERT INTO `{$this->table}` VALUES ('vols')");
    }

    protected function tearDown(): void
    {
        $this->db->query("DROP TABLE IF EXISTS `{$this->table}`,"
            . " `{$this->table}_legacy`");
    }

    private function assertContenuDans($presente, $absente)
    {
        $this->assertSame('vols', $this->db
            ->query("SELECT page FROM `$presente`")->row()->page);
        $this->assertSame(0, $this->db
            ->query("SHOW TABLES LIKE '$absente'")->num_rows());
    }

    /**
     * Scénario: Les anciennes permissions sont archivées sans être perdues
     *   Étant donné un club qui a d'anciennes permissions enregistrées
     *   Quand la mise à jour de la base est appliquée
     *   Alors ces permissions sont archivées, avec leur contenu
     *   Et si la mise à jour est annulée, elles sont remises en place
     */
    public function testUpdate_ArchivesPermissionsAndIsReversible()
    {
        require_once BASEPATH . 'libraries/Migration.php';
        require_once APPPATH
            . 'migrations/202_archivage_permissions_par_role.php';
        $migration = new Migration_Archivage_permissions_par_role();
        $migration->db = new BaseRenommeePourTest($this->db,
            'role_permissions', $this->table);

        $migration->up();
        $this->assertContenuDans($this->table . '_legacy', $this->table);

        $migration->down();
        $this->assertContenuDans($this->table, $this->table . '_legacy');
    }
}
