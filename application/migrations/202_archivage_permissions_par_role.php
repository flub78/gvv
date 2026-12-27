<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Migration 202 : archivage des permissions par rôle
 *
 * Les droits d'accès aux pages sont déclarés dans le code des contrôleurs :
 * plus rien ne lit role_permissions. La table est renommée, son contenu est
 * conservé (doc/plans/2025_authorization_refactoring_plan.md, 10.5).
 *
 * L'archive n'a plus de clés étrangères : la suppression d'un rôle ne
 * l'efface pas, et leurs noms restent libres pour la restauration d'une
 * sauvegarde antérieure, qui recrée role_permissions.
 */
class Migration_Archivage_permissions_par_role extends CI_Migration {

    /** Clés étrangères de role_permissions (migration 042) */
    private $cles = array(
        'fk_role_permissions_role' => array('types_roles_id', 'types_roles'),
        'fk_role_permissions_section' => array('section_id', 'sections'),
    );

    public function up()
    {
        // Sauvegarde antérieure restaurée sans effacer la base : ses
        // permissions remplacent celles archivées auparavant
        $this->executer('DROP TABLE IF EXISTS `role_permissions_legacy`');
        foreach ($this->cles as $cle => $cible) {
            if ($this->cle_presente($cle)) {
                $this->executer('ALTER TABLE `role_permissions`'
                    . " DROP FOREIGN KEY `$cle`");
            }
        }
        $this->executer('RENAME TABLE `role_permissions`'
            . ' TO `role_permissions_legacy`');
        return TRUE;
    }

    public function down()
    {
        $this->executer('RENAME TABLE `role_permissions_legacy`'
            . ' TO `role_permissions`');
        foreach ($this->cles as $cle => $cible) {
            if ($this->cle_presente($cle)) {
                continue;
            }
            list($colonne, $table) = $cible;
            // Rôle ou section supprimés depuis l'archivage
            $this->executer('DELETE p FROM `role_permissions` p'
                . " LEFT JOIN `$table` t ON t.id = p.`$colonne`"
                . " WHERE p.`$colonne` IS NOT NULL AND t.id IS NULL");
            $this->executer("ALTER TABLE `role_permissions` ADD CONSTRAINT"
                . " `$cle` FOREIGN KEY (`$colonne`)"
                . " REFERENCES `$table` (`id`) ON DELETE CASCADE");
        }
        return TRUE;
    }

    private function cle_presente($cle)
    {
        return $this->executer('SELECT 1'
            . ' FROM information_schema.TABLE_CONSTRAINTS'
            . ' WHERE CONSTRAINT_SCHEMA = DATABASE()'
            . " AND TABLE_NAME = 'role_permissions'"
            . " AND CONSTRAINT_NAME = '$cle'")->num_rows() > 0;
    }

    /** Une erreur de la base arrête la migration avec son message */
    private function executer($sql)
    {
        $resultat = $this->db->query($sql);
        if (!$resultat) {
            $message = 'Migration 202 : ' . $this->db->_error_message();
            gvv_error($message);
            throw new RuntimeException($message);
        }
        return $resultat;
    }
}
