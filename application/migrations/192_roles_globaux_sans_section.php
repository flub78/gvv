<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Migration 192 : un rôle global (club-admin, super-tresorier) vaut dans
 * toutes les sections, y compris celles créées ensuite.
 *
 * Il est enregistré une seule fois, sans section. Les attributions faites
 * section par section (premier administrateur d'un club, comptes de test)
 * sont remplacées par une attribution sans section ; les anciennes lignes
 * sont révoquées, pas supprimées, et l'historique est conservé.
 */
class Migration_Roles_globaux_sans_section extends CI_Migration {

    const NOTE = 'Migration 192 : rôle global, toutes les sections';
    const MARQUE = ' [migration 192]';

    public function up() {
        // Une attribution sans section pour chaque compte qui n'a ce rôle
        // global que section par section
        $this->db->query(
            "INSERT INTO user_roles_per_section (user_id, types_roles_id, section_id, granted_at, notes)
             SELECT DISTINCT p.user_id, p.types_roles_id, NULL, NOW(), ?
               FROM user_roles_per_section p
               JOIN types_roles t ON t.id = p.types_roles_id AND t.scope = 'global'
              WHERE p.section_id IS NOT NULL AND p.revoked_at IS NULL
                AND NOT EXISTS (SELECT 1 FROM user_roles_per_section g
                                 WHERE g.user_id = p.user_id AND g.types_roles_id = p.types_roles_id
                                   AND g.section_id IS NULL AND g.revoked_at IS NULL)",
            array(self::NOTE));
        $ajoutees = $this->db->affected_rows();

        $this->db->query(
            "UPDATE user_roles_per_section p
               JOIN types_roles t ON t.id = p.types_roles_id AND t.scope = 'global'
                SET p.revoked_at = NOW(), p.notes = CONCAT(IFNULL(p.notes, ''), ?)
              WHERE p.section_id IS NOT NULL AND p.revoked_at IS NULL",
            array(self::MARQUE));
        log_message('info', "Migration 192: $ajoutees rôle(s) global(aux) sans section, "
            . $this->db->affected_rows() . ' attribution(s) par section révoquée(s)');
    }

    public function down() {
        $this->db->query(
            "UPDATE user_roles_per_section
                SET revoked_at = NULL, notes = NULLIF(REPLACE(notes, ?, ''), '')
              WHERE notes LIKE ?",
            array(self::MARQUE, '%' . self::MARQUE));
        $this->db->query('DELETE FROM user_roles_per_section WHERE notes = ? AND section_id IS NULL', array(self::NOTE));
    }
}
