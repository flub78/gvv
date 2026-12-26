<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Migration 202 : archivage des permissions par rôle
 *
 * Les droits d'accès aux pages sont déclarés dans le code des contrôleurs :
 * plus rien ne lit role_permissions. La table est renommée, son contenu est
 * conservé (doc/plans/2025_authorization_refactoring_plan.md, 10.5).
 */
class Migration_Archivage_permissions_par_role extends CI_Migration {

    public function up()
    {
        return $this->renommer('role_permissions', 'role_permissions_legacy');
    }

    public function down()
    {
        return $this->renommer('role_permissions_legacy', 'role_permissions');
    }

    /** Une erreur de la base arrête la migration avec son message */
    private function renommer($ancien, $nouveau)
    {
        if (!$this->db->query("RENAME TABLE `$ancien` TO `$nouveau`")) {
            $message = 'Migration 202 : ' . $this->db->_error_message();
            gvv_error($message);
            throw new RuntimeException($message);
        }
        return TRUE;
    }
}
