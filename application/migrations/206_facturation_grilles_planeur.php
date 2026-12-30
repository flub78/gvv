<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Migration 206 : lignes de grille des vols planeur
 *
 * Une quantité peut être un nombre de tranches (seuil et pas), et une ligne
 * peut être payée par ticket.
 *
 * Voir doc/design_notes/configuration_facturation_design.md (§3.2)
 */
class Migration_Facturation_grilles_planeur extends CI_Migration {

    public function up()
    {
        $this->executer("ALTER TABLE `facturation_lignes`
            ADD COLUMN `quantite_seuil` int(11) DEFAULT NULL
                COMMENT 'Début des tranches'
                AFTER `quantite_parametre`,
            ADD COLUMN `quantite_pas` int(11) DEFAULT NULL
                COMMENT 'Largeur d''une tranche'
                AFTER `quantite_seuil`,
            ADD COLUMN `paiement` varchar(16) NOT NULL DEFAULT 'tarif'
                COMMENT 'tarif, ou ticket = ticket s''il en reste'
                AFTER `facture_a`,
            ADD COLUMN `ticket_type` int(11) DEFAULT NULL
                COMMENT 'Type de ticket à décompter'
                AFTER `paiement`,
            MODIFY COLUMN `facture_a` varchar(32) NOT NULL DEFAULT 'payeur'
                COMMENT 'payeur = partage habituel, ou pilote'");
        return TRUE;
    }

    public function down()
    {
        // Ces configurations n'ont pas de sens pour la version précédente
        $this->executer("DELETE c FROM `facturation_configs` c
            LEFT JOIN `achats` a ON a.`facturation_config_id` = c.`id`
            WHERE c.`domaine` = 'planeur' AND a.`id` IS NULL");
        $this->executer("ALTER TABLE `facturation_lignes`
            DROP COLUMN `quantite_seuil`,
            DROP COLUMN `quantite_pas`,
            DROP COLUMN `paiement`,
            DROP COLUMN `ticket_type`,
            MODIFY COLUMN `facture_a` varchar(16) NOT NULL DEFAULT 'payeur'
                COMMENT 'payeur = partage habituel, ou pilote'");
        return TRUE;
    }

    /** Une erreur de la base arrête la migration avec son message */
    private function executer($sql)
    {
        if (!$this->db->query($sql)) {
            $message = 'Migration 206 : ' . $this->db->_error_message();
            gvv_error($message);
            throw new RuntimeException($message);
        }
    }
}
