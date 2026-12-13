<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Migration 191 : fin de la migration par utilisateur vers le nouveau système
 * d'autorisation
 *
 * Le nouveau système est en vigueur pour tous les comptes : la liste des
 * comptes migrés (use_new_authorization), l'état de migration par compte
 * (authorization_migration_status) et le journal de comparaison des deux
 * systèmes (authorization_comparison_log) n'ont plus d'usage
 * (doc/plans/2025_authorization_refactoring_plan.md, phase 14).
 *
 * La descente recrée les tables vides : leur contenu ne décrivait qu'une
 * étape de transition terminée.
 */
class Migration_Fin_migration_par_utilisateur extends CI_Migration {

    const TABLES = array('authorization_comparison_log', 'authorization_migration_status', 'use_new_authorization');

    public function up() {
        foreach (self::TABLES as $table) {
            $this->db->query("DROP TABLE IF EXISTS `$table`");
        }
    }

    public function down() {
        $this->db->query("CREATE TABLE `use_new_authorization` (
              `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
              `username` varchar(255) NOT NULL,
              `created_at` datetime DEFAULT current_timestamp() COMMENT 'When user was added to migration list',
              `notes` varchar(500) DEFAULT NULL,
              PRIMARY KEY (`id`),
              KEY `username` (`username`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci");
        $this->db->query("CREATE TABLE `authorization_migration_status` (
              `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
              `user_id` int(11) NOT NULL,
              `migration_status` enum('pending','in_progress','completed','failed','rolled_back') NOT NULL DEFAULT 'pending',
              `use_new_system` tinyint(1) NOT NULL DEFAULT 0,
              `migrated_by` int(11) DEFAULT NULL,
              `migrated_at` datetime DEFAULT NULL,
              `completed_at` datetime DEFAULT NULL,
              `error_message` text DEFAULT NULL,
              `notes` text DEFAULT NULL,
              PRIMARY KEY (`id`),
              UNIQUE KEY `unique_user` (`user_id`),
              KEY `fk_auth_migration_migrator` (`migrated_by`),
              KEY `idx_migration_status` (`migration_status`,`use_new_system`),
              CONSTRAINT `fk_auth_migration_migrator` FOREIGN KEY (`migrated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
              CONSTRAINT `fk_auth_migration_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci");
        $this->db->query("CREATE TABLE `authorization_comparison_log` (
              `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
              `user_id` int(11) NOT NULL,
              `controller` varchar(100) NOT NULL,
              `action` varchar(100) NOT NULL,
              `section_id` int(11) DEFAULT NULL,
              `new_system_result` tinyint(1) NOT NULL,
              `legacy_system_result` tinyint(1) NOT NULL,
              `new_system_details` text DEFAULT NULL,
              `legacy_system_details` text DEFAULT NULL,
              `created_at` datetime NOT NULL,
              PRIMARY KEY (`id`),
              KEY `idx_user_id` (`user_id`),
              KEY `idx_created_at` (`created_at`),
              KEY `idx_controller_action` (`controller`,`action`),
              KEY `idx_mismatch` (`new_system_result`,`legacy_system_result`),
              CONSTRAINT `fk_comparison_log_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci");
    }
}
