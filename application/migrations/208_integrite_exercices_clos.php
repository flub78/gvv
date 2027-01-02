<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

/**
 * Clôtures conservées à la réouverture, avec historique, photographie des
 * soldes et écarts acceptés ; écritures rattachées à leur clôture et écritures
 * inverses.
 *
 * Voir doc/design_notes/integrite_exercices_clos_design.md (§2 et §9)
 */
class Migration_Integrite_exercices_clos extends CI_Migration {

    const AUDIT = "`created_at` datetime DEFAULT NULL,
            `created_by` varchar(25) DEFAULT NULL,
            `updated_at` datetime DEFAULT NULL,
            `updated_by` varchar(25) DEFAULT NULL";
    const MOTEUR = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            COLLATE=utf8mb4_unicode_ci';

    public function up()
    {
        $audit = self::AUDIT;
        $moteur = self::MOTEUR;
        $this->executer("ALTER TABLE `clotures`
            ADD COLUMN `statut` enum('en_vigueur','retiree') NOT NULL
                DEFAULT 'en_vigueur'
                COMMENT 'retiree : exercice rouvert, sans effet',
            ADD COLUMN `photo_apres_coup` tinyint(1) NOT NULL DEFAULT 0
                COMMENT 'Photographie prise après le jour de la clôture',
            ADD COLUMN `created_at` datetime DEFAULT NULL,
            ADD COLUMN `created_by` varchar(25) DEFAULT NULL,
            ADD COLUMN `updated_at` datetime DEFAULT NULL,
            ADD COLUMN `updated_by` varchar(25) DEFAULT NULL,
            ADD KEY `section_date` (`section`, `date`)");

        $this->executer("CREATE TABLE `clotures_soldes` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `cloture_id` bigint(20) unsigned NOT NULL,
            `compte_id` int(11) NOT NULL
                COMMENT 'Sans clé étrangère : survit au compte',
            `codec` varchar(10) NOT NULL DEFAULT '',
            `nom` varchar(124) NOT NULL DEFAULT '',
            `debit` decimal(14,2) NOT NULL DEFAULT 0.00,
            `credit` decimal(14,2) NOT NULL DEFAULT 0.00,
            $audit,
            PRIMARY KEY (`id`),
            UNIQUE KEY `cloture_compte` (`cloture_id`, `compte_id`),
            CONSTRAINT `fk_clotures_soldes_cloture` FOREIGN KEY (`cloture_id`)
                REFERENCES `clotures` (`id`) ON DELETE CASCADE
            ) $moteur COMMENT='Photographie des soldes à la date de gel'");

        $this->executer("CREATE TABLE `clotures_historique` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `cloture_id` bigint(20) unsigned DEFAULT NULL,
            `section` int(11) NOT NULL,
            `action` varchar(20) NOT NULL,
            `ancienne_date` date DEFAULT NULL,
            `nouvelle_date` date DEFAULT NULL,
            `motif` text DEFAULT NULL,
            $audit,
            PRIMARY KEY (`id`),
            KEY `section` (`section`),
            KEY `cloture_id` (`cloture_id`),
            CONSTRAINT `fk_clotures_historique_cloture`
                FOREIGN KEY (`cloture_id`)
                REFERENCES `clotures` (`id`) ON DELETE SET NULL
            ) $moteur COMMENT='Clôtures, réouvertures, écarts acceptés'");

        $this->executer("CREATE TABLE `clotures_ecarts` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `historique_id` int(11) NOT NULL,
            `compte_id` int(11) NOT NULL,
            `codec` varchar(10) NOT NULL DEFAULT '',
            `nom` varchar(124) NOT NULL DEFAULT '',
            `debit_avant` decimal(14,2) NOT NULL DEFAULT 0.00,
            `credit_avant` decimal(14,2) NOT NULL DEFAULT 0.00,
            `debit_apres` decimal(14,2) NOT NULL DEFAULT 0.00,
            `credit_apres` decimal(14,2) NOT NULL DEFAULT 0.00,
            $audit,
            PRIMARY KEY (`id`),
            KEY `historique_id` (`historique_id`),
            CONSTRAINT `fk_clotures_ecarts_historique`
                FOREIGN KEY (`historique_id`)
                REFERENCES `clotures_historique` (`id`) ON DELETE CASCADE
            ) $moteur COMMENT='Changements autorisés d''une photographie'");

        $this->executer("ALTER TABLE `ecritures`
            ADD COLUMN `cloture_id` bigint(20) unsigned DEFAULT NULL
                COMMENT 'Écriture de clôture : sa clôture' AFTER `categorie`,
            ADD COLUMN `annule_id` int(11) DEFAULT NULL
                COMMENT 'Écriture inverse : celle qu''elle annule'
                AFTER `cloture_id`,
            ADD KEY `cloture_id` (`cloture_id`),
            ADD UNIQUE KEY `annule_id` (`annule_id`),
            ADD CONSTRAINT `fk_ecritures_cloture` FOREIGN KEY (`cloture_id`)
                REFERENCES `clotures` (`id`) ON DELETE SET NULL,
            ADD CONSTRAINT `fk_ecritures_annule` FOREIGN KEY (`annule_id`)
                REFERENCES `ecritures` (`id`) ON DELETE SET NULL");

        $this->photographier();
        return TRUE;
    }

    /** Photographie, après coup, la dernière clôture de chaque section */
    private function photographier()
    {
        $dernieres = '(SELECT MAX(c.id) AS id FROM clotures c
            JOIN (SELECT section, MAX(date) AS date FROM clotures
                GROUP BY section) d
            ON d.section = c.section AND d.date = c.date
            GROUP BY c.section)';
        $this->executer("UPDATE clotures SET photo_apres_coup = 1
            WHERE id IN (SELECT id FROM $dernieres x)");
        $this->executer("INSERT INTO clotures_soldes (cloture_id, compte_id,
                codec, nom, debit, credit, created_at, created_by)
            SELECT g.id, c.id, c.codec, LEFT(c.nom, 124),
                COALESCE((SELECT SUM(e.montant) FROM ecritures e
                    WHERE e.compte1 = c.id AND e.date_op <= g.date), 0),
                COALESCE((SELECT SUM(e.montant) FROM ecritures e
                    WHERE e.compte2 = c.id AND e.date_op <= g.date), 0),
                NOW(), 'migration'
            FROM clotures g JOIN comptes c ON c.club = g.section
            WHERE g.photo_apres_coup = 1");
    }

    public function down()
    {
        // L'ancien code croirait clos les exercices rouverts
        $this->executer("DELETE FROM `clotures` WHERE `statut` = 'retiree'");
        $this->executer("ALTER TABLE `ecritures`
            DROP FOREIGN KEY `fk_ecritures_cloture`,
            DROP FOREIGN KEY `fk_ecritures_annule`,
            DROP KEY `cloture_id`, DROP KEY `annule_id`,
            DROP COLUMN `cloture_id`, DROP COLUMN `annule_id`");
        foreach (array('clotures_ecarts', 'clotures_historique',
            'clotures_soldes') as $table) {
            $this->executer("DROP TABLE IF EXISTS `$table`");
        }
        $this->executer("ALTER TABLE `clotures`
            DROP KEY `section_date`, DROP COLUMN `statut`,
            DROP COLUMN `photo_apres_coup`, DROP COLUMN `created_at`,
            DROP COLUMN `created_by`, DROP COLUMN `updated_at`,
            DROP COLUMN `updated_by`");
        return TRUE;
    }

    /** Une erreur de la base arrête la migration avec son message */
    private function executer($sql)
    {
        if (!$this->db->query($sql)) {
            $message = 'Migration 208 : ' . $this->db->_error_message();
            gvv_error($message);
            throw new RuntimeException($message);
        }
    }
}
