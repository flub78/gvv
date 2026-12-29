<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Migration 205 : catégories de facturation des membres
 *
 * La catégorie, affectée par le trésorier, remplace la case « moins de 25
 * ans » de la fiche. Les membres dont la case est cochée reçoivent la
 * catégorie du même nom. Elle est distincte de membres.categorie (Membre,
 * Extérieur…), qui sert aux filtres et aux statistiques.
 *
 * La colonne m25ans n'est plus lue ni modifiée. Elle reste en base pour
 * pouvoir revenir à la version précédente ; elle devient facultative, car la
 * fiche ne l'envoie plus.
 *
 * Voir doc/design_notes/configuration_facturation_design.md (§3.4)
 */
class Migration_Categories_facturation extends CI_Migration {

    public function up()
    {
        $this->executer("CREATE TABLE `categories_facturation` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `nom` varchar(64) NOT NULL,
            `role` varchar(32) DEFAULT NULL
                COMMENT 'Sens particulier pour GVV, NULL sinon',
            `actif` tinyint(1) NOT NULL DEFAULT 1
                COMMENT 'Peut être affectée à un membre',
            `created_by` varchar(25) DEFAULT NULL,
            `created_at` datetime DEFAULT NULL,
            `updated_by` varchar(25) DEFAULT NULL,
            `updated_at` datetime DEFAULT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uk_categories_facturation_nom` (`nom`),
            UNIQUE KEY `uk_categories_facturation_role` (`role`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            COLLATE=utf8mb4_general_ci");
        $this->executer("INSERT INTO `categories_facturation`
            (nom, role, created_at)
            VALUES ('Moins de 25 ans', 'moins_25_ans', NOW())");
        $this->executer("ALTER TABLE `membres`
            MODIFY `m25ans` tinyint(1) DEFAULT 0
                COMMENT 'Remplacé par categorie_facturation, plus utilisé',
            ADD `categorie_facturation` int(11) DEFAULT NULL
                COMMENT 'NULL = aucune catégorie particulière',
            ADD CONSTRAINT `fk_membres_categorie_facturation`
                FOREIGN KEY (`categorie_facturation`)
                REFERENCES `categories_facturation` (`id`)");
        $this->executer("UPDATE `membres` SET categorie_facturation =
                (SELECT id FROM categories_facturation
                    WHERE role = 'moins_25_ans')
            WHERE m25ans = 1");
    }

    /** La case reprend l'état actuel des catégories */
    public function down()
    {
        $this->executer("UPDATE `membres` m
            LEFT JOIN categories_facturation c
                ON c.id = m.categorie_facturation
            SET m.m25ans = COALESCE(c.role = 'moins_25_ans', 0)");
        $this->executer("ALTER TABLE `membres`
            DROP FOREIGN KEY `fk_membres_categorie_facturation`,
            DROP COLUMN `categorie_facturation`,
            MODIFY `m25ans` tinyint(1) NOT NULL DEFAULT 0
                COMMENT 'Moins de 25 ans'");
        $this->executer('DROP TABLE `categories_facturation`');
    }

    private function executer($sql)
    {
        if (!$this->db->query($sql)) {
            throw new RuntimeException('Migration 205 : '
                . $this->db->_error_message());
        }
    }
}
