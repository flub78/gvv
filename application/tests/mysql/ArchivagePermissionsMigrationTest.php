<?php

use PHPUnit\Framework\TestCase;

require_once APPPATH . 'libraries/Mot_de_passe.php';
require_once APPPATH . 'libraries/Renouvellement_mot_de_passe.php';
require_once __DIR__ . '/ComptesDeTest.php';

/**
 * Migration 202, jouée sur une table créée par le test avec la structure
 * d'origine : les permissions du club ne sont pas touchées.
 *
 * @feature Authentification et autorisations
 */
class ArchivagePermissionsMigrationTest extends TestCase
{
    private $db;
    private $table;
    private $role_id;
    private $migration;

    protected function setUp(): void
    {
        $this->db = get_instance()->db;
        $this->table = 'zperm' . substr(uniqid(), -9);
        $this->db->insert('types_roles', array('nom' => $this->table));
        $this->role_id = (int) $this->db->insert_id();
        $this->creer_permissions('vols');

        require_once BASEPATH . 'libraries/Migration.php';
        require_once APPPATH
            . 'migrations/202_archivage_permissions_par_role.php';
        $this->migration = new Migration_Archivage_permissions_par_role();
        $this->migration->db = new BaseRenommeePourTest($this->db,
            'role_permissions', $this->table);
    }

    protected function tearDown(): void
    {
        $this->db->query("DROP TABLE IF EXISTS `{$this->table}`,"
            . " `{$this->table}_legacy`");
        $this->db->where('id', $this->role_id)->delete('types_roles');
    }

    /** Table des permissions d'avant la migration, avec une ligne */
    private function creer_permissions($page)
    {
        $cle = 'fk_' . $this->table;
        $this->assertNotFalse($this->db->query("CREATE TABLE `{$this->table}` (
            `types_roles_id` int(11) NOT NULL,
            `section_id` int(11) DEFAULT NULL,
            `controller` varchar(64) NOT NULL,
            CONSTRAINT `{$cle}_role` FOREIGN KEY (`types_roles_id`)
                REFERENCES `types_roles` (`id`) ON DELETE CASCADE,
            CONSTRAINT `{$cle}_section` FOREIGN KEY (`section_id`)
                REFERENCES `sections` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB"), 'création des permissions');
        $this->db->insert($this->table, array(
            'types_roles_id' => $this->role_id, 'controller' => $page));
    }

    private function pages($table)
    {
        return array_column($this->db->query(
            "SELECT controller FROM `$table`")->result_array(), 'controller');
    }

    private function assertAbsente($table)
    {
        $this->assertSame(0, $this->db
            ->query("SHOW TABLES LIKE '$table'")->num_rows());
    }

    private function supprimer_role()
    {
        $this->db->where('id', $this->role_id)->delete('types_roles');
    }

    /**
     * Scénario: Les anciennes permissions sont archivées sans être perdues
     *   Étant donné un club qui a d'anciennes permissions enregistrées
     *   Quand la mise à jour de la base est appliquée
     *   Alors ces permissions sont archivées, avec leur contenu
     *   Et si la mise à jour est annulée, elles sont remises en place
     *   Et elles disparaissent de nouveau avec le rôle qui les porte
     */
    public function testUpdate_ArchivesPermissionsAndIsReversible()
    {
        $this->migration->up();
        $this->assertSame(array('vols'), $this->pages($this->table . '_legacy'));
        $this->assertAbsente($this->table);

        $this->migration->down();
        $this->assertSame(array('vols'), $this->pages($this->table));
        $this->assertAbsente($this->table . '_legacy');

        $this->supprimer_role();
        $this->assertSame(array(), $this->pages($this->table));
    }

    /**
     * Scénario: L'archive survit à la suppression d'un rôle
     *   Étant donné un club dont les anciennes permissions sont archivées
     *   Quand un rôle qui en portait est supprimé
     *   Alors l'archive garde ses permissions
     *   Et la mise à jour peut encore être annulée
     */
    public function testArchive_SurvivesRoleDeletion()
    {
        $this->migration->up();
        $this->supprimer_role();
        $this->assertSame(array('vols'), $this->pages($this->table . '_legacy'));

        $this->migration->down();
        $this->assertSame(array(), $this->pages($this->table));
    }

    /**
     * Scénario: Une ancienne sauvegarde se restaure par-dessus une base à jour
     *   Étant donné un club dont les anciennes permissions sont archivées
     *   Quand une sauvegarde antérieure est restaurée sans effacer la base
     *   Et que la mise à jour est appliquée de nouveau
     *   Alors l'archive contient les permissions de la sauvegarde
     */
    public function testOldBackup_RestoredOverUpToDateDatabase()
    {
        $this->migration->up();
        $this->creer_permissions('avions');

        $this->migration->up();

        $this->assertSame(array('avions'),
            $this->pages($this->table . '_legacy'));
        $this->assertAbsente($this->table);
    }
}
