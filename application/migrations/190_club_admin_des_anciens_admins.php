<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Migration 190 : administrateurs de l'ancien système d'autorisation
 *
 * Fin de l'ancien système (doc/plans/2025_authorization_refactoring_plan.md,
 * phase 14) : les rôles par section deviennent la seule référence, et l'ancien
 * rôle DX_Auth « admin » (users.role_id = 2) cesse de donner tous les droits.
 * Un compte actif qui n'était administrateur que par cet ancien rôle perdrait
 * l'administration du club : il reçoit le rôle club-admin (portée globale,
 * comme les administrateurs existants). Aucune autre donnée n'est modifiée.
 */
class Migration_Club_admin_des_anciens_admins extends CI_Migration {

    const NOTE = 'Migration 190 : ancien rôle admin';

    public function up() {
        $role = $this->db->query("SELECT id FROM types_roles WHERE nom = 'club-admin'")->row();
        if (!$role) {
            return;
        }
        $this->db->query(
            "INSERT INTO user_roles_per_section (user_id, types_roles_id, section_id, granted_at, notes)
             SELECT u.id, ?, NULL, NOW(), ?
               FROM users u
              WHERE u.role_id = 2 AND u.banned = 0
                AND NOT EXISTS (SELECT 1 FROM user_roles_per_section p
                                 WHERE p.user_id = u.id AND p.types_roles_id = ? AND p.revoked_at IS NULL)",
            array((int) $role->id, self::NOTE, (int) $role->id));
        log_message('info', 'Migration 190: club-admin accordé à ' . $this->db->affected_rows() . ' ancien(s) admin');
    }

    public function down() {
        $this->db->query('DELETE FROM user_roles_per_section WHERE notes = ?', array(self::NOTE));
    }
}
