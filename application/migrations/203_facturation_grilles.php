<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Migration 203 : grilles tarifaires de la facturation configurable
 *
 * Une configuration (domaine, section, version, date d'effet) contient des
 * lignes de grille, dont les critères disent à quels vols elles
 * s'appliquent. Chaque achat garde la configuration qui l'a produit.
 *
 * Voir doc/design_notes/configuration_facturation_design.md (§3)
 */
class Migration_Facturation_grilles extends CI_Migration {

    const AUDIT = "`created_by` varchar(25) DEFAULT NULL,
            `created_at` datetime DEFAULT NULL,
            `updated_by` varchar(25) DEFAULT NULL,
            `updated_at` datetime DEFAULT NULL,";

    const OPTIONS = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            COLLATE=utf8mb4_general_ci';

    public function up()
    {
        $this->executer("CREATE TABLE `facturation_configs` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `domaine` varchar(16) NOT NULL COMMENT 'avion ou planeur',
            `club` int(11) DEFAULT NULL
                COMMENT 'Section, NULL = configuration commune',
            `version` int(11) NOT NULL COMMENT 'Numéro dans le domaine',
            `statut` enum('brouillon','active','archivee') NOT NULL
                DEFAULT 'brouillon',
            `date_effet` date NOT NULL
                COMMENT 'Premier jour de vol concerné',
            `commentaire` varchar(255) DEFAULT NULL,
            " . self::AUDIT . "
            PRIMARY KEY (`id`),
            UNIQUE KEY `uk_facturation_configs_version`
                (`domaine`, `version`),
            KEY `idx_facturation_configs_vigueur`
                (`domaine`, `statut`, `date_effet`),
            CONSTRAINT `fk_facturation_configs_club` FOREIGN KEY (`club`)
                REFERENCES `sections` (`id`)
        ) " . self::OPTIONS);

        $this->executer("CREATE TABLE `facturation_lignes` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `config_id` int(11) NOT NULL,
            `composante` varchar(32) NOT NULL COMMENT 'Grille de la ligne',
            `rang` int(11) NOT NULL COMMENT 'Ordre dans la grille',
            `produit_source` varchar(32) NOT NULL
                COMMENT 'Aucun, produit nommé ou tarif de la machine',
            `produit` varchar(32) DEFAULT NULL,
            `produit_defaut` varchar(32) DEFAULT NULL
                COMMENT 'Si la machine n''a pas le tarif demandé',
            `quantite_fonction` varchar(32) NOT NULL DEFAULT 'duree',
            `quantite_parametre` decimal(8,4) NOT NULL DEFAULT 1.0000,
            `libelle` varchar(80) NOT NULL DEFAULT '',
            `facture_a` varchar(16) NOT NULL DEFAULT 'payeur'
                COMMENT 'payeur = partage habituel, ou pilote',
            `ignorer_prix_nul` tinyint(1) NOT NULL DEFAULT 0,
            " . self::AUDIT . "
            PRIMARY KEY (`id`),
            UNIQUE KEY `uk_facturation_lignes_rang`
                (`config_id`, `composante`, `rang`),
            CONSTRAINT `fk_facturation_lignes_config`
                FOREIGN KEY (`config_id`)
                REFERENCES `facturation_configs` (`id`) ON DELETE CASCADE
        ) " . self::OPTIONS);

        $this->executer("CREATE TABLE `facturation_criteres` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `ligne_id` int(11) NOT NULL,
            `critere` varchar(32) NOT NULL,
            `valeur` varchar(64) NOT NULL
                COMMENT 'Une ligne par valeur acceptée',
            " . self::AUDIT . "
            PRIMARY KEY (`id`),
            UNIQUE KEY `uk_facturation_criteres_valeur`
                (`ligne_id`, `critere`, `valeur`),
            CONSTRAINT `fk_facturation_criteres_ligne`
                FOREIGN KEY (`ligne_id`)
                REFERENCES `facturation_lignes` (`id`) ON DELETE CASCADE
        ) " . self::OPTIONS);

        $this->executer("ALTER TABLE `achats`
            ADD COLUMN `facturation_config_id` int(11) DEFAULT NULL
                COMMENT 'Configuration de facturation appliquée'
                AFTER `mvt_pompe`,
            ADD CONSTRAINT `fk_achats_facturation_config`
                FOREIGN KEY (`facturation_config_id`)
                REFERENCES `facturation_configs` (`id`)");
        return TRUE;
    }

    public function down()
    {
        $this->executer('ALTER TABLE `achats`'
            . ' DROP FOREIGN KEY `fk_achats_facturation_config`');
        $this->executer('ALTER TABLE `achats`'
            . ' DROP COLUMN `facturation_config_id`');
        $this->executer('DROP TABLE `facturation_criteres`');
        $this->executer('DROP TABLE `facturation_lignes`');
        $this->executer('DROP TABLE `facturation_configs`');
        return TRUE;
    }

    /** Une erreur de la base arrête la migration avec son message */
    private function executer($sql)
    {
        if (!$this->db->query($sql)) {
            $message = 'Migration 203 : ' . $this->db->_error_message();
            gvv_error($message);
            throw new RuntimeException($message);
        }
    }
}
