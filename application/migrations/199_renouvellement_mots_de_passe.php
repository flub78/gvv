<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Migration 199 : demandes de renouvellement de mot de passe
 *
 * Une ligne par utilisateur visé par une demande unique d'un administrateur.
 * Une demande n'est jamais effacée : elle est satisfaite (completed_at) ou
 * annulée (cancelled_at), ce qui garde la trace de qui a demandé quoi.
 *
 * Voir doc/design_notes/securite_mots_de_passe_design.md
 */
class Migration_Renouvellement_mots_de_passe extends CI_Migration {

    public function up()
    {
        return $this->executer("CREATE TABLE IF NOT EXISTS `password_renewals` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `user_id` int(11) NOT NULL COMMENT 'Utilisateur qui doit changer son mot de passe',
            `reason` varchar(255) DEFAULT NULL COMMENT 'Motif affiché à l''utilisateur',
            `completed_at` datetime DEFAULT NULL COMMENT 'Date du changement qui a satisfait la demande',
            `cancelled_at` datetime DEFAULT NULL COMMENT 'Date d''annulation ou de remplacement',
            `cancelled_by` varchar(25) DEFAULT NULL,
            `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            `created_by` varchar(25) DEFAULT NULL,
            `updated_by` varchar(25) DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `idx_password_renewals_pending` (`user_id`, `completed_at`, `cancelled_at`),
            CONSTRAINT `fk_password_renewals_user` FOREIGN KEY (`user_id`)
                REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
            COMMENT='Changements de mot de passe exigés par un administrateur'");
    }

    public function down()
    {
        return $this->executer('DROP TABLE IF EXISTS `password_renewals`');
    }

    /** Une erreur de la base arrête la migration avec son message */
    private function executer($sql)
    {
        if (!$this->db->query($sql)) {
            $message = 'Migration 199 : ' . $this->db->_error_message();
            gvv_error($message);
            throw new RuntimeException($message);
        }
        return TRUE;
    }
}
