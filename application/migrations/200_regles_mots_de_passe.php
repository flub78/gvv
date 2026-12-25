<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Migration 200 : renouvellement périodique des mots de passe
 *
 * Une ligne par règle, qui vise un utilisateur ou un rôle, jamais les deux.
 * Une règle n'est jamais effacée ni modifiée : elle est terminée (ended_at),
 * et remplacée par une autre si elle change.
 *
 * Voir doc/design_notes/securite_mots_de_passe_design.md
 */
class Migration_Regles_mots_de_passe extends CI_Migration {

    public function up()
    {
        return $this->executer("CREATE TABLE IF NOT EXISTS `password_rules` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `user_id` int(11) DEFAULT NULL COMMENT 'Utilisateur visé, ou NULL si un rôle est visé',
            `types_roles_id` int(11) DEFAULT NULL COMMENT 'Rôle visé, ou NULL si un utilisateur est visé',
            `months` smallint(5) unsigned NOT NULL COMMENT 'Âge maximal du mot de passe, en mois',
            `reason` varchar(255) DEFAULT NULL COMMENT 'Motif affiché à l''utilisateur',
            `ended_at` datetime DEFAULT NULL COMMENT 'Date d''arrêt ou de remplacement',
            `ended_by` varchar(25) DEFAULT NULL,
            `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            `created_by` varchar(25) DEFAULT NULL,
            `updated_by` varchar(25) DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `idx_password_rules_user` (`user_id`, `ended_at`),
            KEY `idx_password_rules_role` (`types_roles_id`, `ended_at`),
            CONSTRAINT `fk_password_rules_user` FOREIGN KEY (`user_id`)
                REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
            CONSTRAINT `fk_password_rules_role` FOREIGN KEY (`types_roles_id`)
                REFERENCES `types_roles` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
            COMMENT='Renouvellements périodiques des mots de passe'");
    }

    public function down()
    {
        return $this->executer('DROP TABLE IF EXISTS `password_rules`');
    }

    /** Une erreur de la base arrête la migration avec son message */
    private function executer($sql)
    {
        if (!$this->db->query($sql)) {
            $message = 'Migration 200 : ' . $this->db->_error_message();
            gvv_error($message);
            throw new RuntimeException($message);
        }
        return TRUE;
    }
}
