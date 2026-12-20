<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Migration 196 : suppression de la table des procédures
 *
 * Le module Procédures est retiré : ses procédures ont été reprises en
 * pages statiques par la migration 194, qui garde l'identifiant de chacune
 * (pages.procedure_id) pour rediriger ses anciennes adresses
 * (doc/design_notes/pages_statiques_design.md §8).
 *
 * Avant la suppression, chaque procédure est écrite au journal avec la
 * page qui l'a reprise ; une procédure sans page est signalée.
 *
 * Les fichiers des procédures (uploads/procedures/) ne sont pas supprimés.
 *
 * La descente recrée la table vide. Les procédures ne sont récupérables
 * que depuis une sauvegarde ; les pages qui les ont reprises restent.
 */
class Migration_Suppression_procedures extends CI_Migration {

    public function up() {
        if (!$this->db->table_exists('procedures')) {
            return TRUE;
        }
        $this->tracer_procedures();
        return $this->executer('DROP TABLE `procedures`');
    }

    public function down() {
        return $this->executer("CREATE TABLE IF NOT EXISTS `procedures` (
            `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            `name` varchar(128) NOT NULL COMMENT 'Nom unique de la procédure',
            `title` varchar(255) NOT NULL COMMENT 'Titre affiché de la procédure',
            `description` text DEFAULT NULL COMMENT 'Description courte de la procédure',
            `markdown_file` varchar(255) DEFAULT NULL COMMENT 'Chemin vers le fichier markdown',
            `section_id` int(11) DEFAULT NULL COMMENT 'Section associée (NULL = globale)',
            `status` enum('draft','published','archived') DEFAULT 'draft' COMMENT 'Statut de la procédure',
            `version` varchar(20) DEFAULT '1.0' COMMENT 'Version de la procédure',
            `created_by` varchar(25) DEFAULT NULL COMMENT 'Utilisateur créateur',
            `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Date de création',
            `updated_by` varchar(25) DEFAULT NULL COMMENT 'Dernier utilisateur modificateur',
            `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Date de dernière modification',
            PRIMARY KEY (`id`),
            UNIQUE KEY `unique_name` (`name`),
            KEY `idx_section` (`section_id`),
            KEY `idx_status` (`status`),
            KEY `idx_created_by` (`created_by`),
            CONSTRAINT `fk_procedures_section` FOREIGN KEY (`section_id`)
                REFERENCES `sections` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            COMMENT='Gestion des procédures du club'");
    }

    /**
     * Écrit au journal chaque procédure et la page qui l'a reprise.
     */
    private function tracer_procedures() {
        $pages = $this->db->table_exists('pages');
        $procedures = $this->db->select('id, name, title, status')
            ->order_by('id')->get('procedures')->result_array();
        foreach ($procedures as $p) {
            $page = $pages ? $this->db->select('slug')
                ->where('procedure_id', $p['id'])->get('pages')->row_array()
                : NULL;
            $trace = 'Migration 196 : procédure ' . $p['id'] . ' « '
                . $p['name'] . ' » (' . $p['title'] . ', ' . $p['status']
                . ') ';
            if ($page) {
                gvv_info($trace . 'reprise en page « ' . $page['slug'] . ' »');
            } else {
                gvv_error($trace . 'supprimée sans page reprise');
            }
        }
    }

    /**
     * Exécute une requête ; une erreur de la base arrête la migration avec
     * son message.
     */
    private function executer($sql) {
        if (!$this->db->query($sql)) {
            $message = 'Migration 196 : ' . $this->db->_error_message();
            gvv_error($message);
            throw new RuntimeException($message);
        }
        return TRUE;
    }
}
