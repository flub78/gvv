<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

/**
 * Grilles planeur : heures par an couvertes par une ligne (forfait limité),
 * et libellés plus longs.
 *
 * Voir doc/design_notes/configuration_facturation_design.md (§3.2)
 */
class Migration_Facturation_quota extends CI_Migration {

    public function up()
    {
        $this->executer("ALTER TABLE `facturation_lignes`
            ADD COLUMN `quantite_quota` int(11) DEFAULT NULL
                COMMENT 'Heures par an, au-delà la ligne suivante s''applique'
                AFTER `quantite_pas`,
            MODIFY COLUMN `quantite_seuil` int(11) DEFAULT NULL
                COMMENT 'Début des tranches (m), ou minutes non facturées',
            MODIFY COLUMN `libelle` varchar(120) NOT NULL DEFAULT ''");
        return TRUE;
    }

    public function down()
    {
        // Ces configurations n'ont pas de sens pour la version précédente
        $this->executer("DELETE c FROM `facturation_configs` c
            LEFT JOIN `achats` a ON a.`facturation_config_id` = c.`id`
            WHERE c.`domaine` = 'planeur' AND a.`id` IS NULL");
        $this->executer("UPDATE `facturation_lignes`
            SET `libelle` = LEFT(`libelle`, 80)");
        $this->executer("ALTER TABLE `facturation_lignes`
            DROP COLUMN `quantite_quota`,
            MODIFY COLUMN `quantite_seuil` int(11) DEFAULT NULL
                COMMENT 'Début des tranches',
            MODIFY COLUMN `libelle` varchar(80) NOT NULL DEFAULT ''");
        return TRUE;
    }

    /** Une erreur de la base arrête la migration avec son message */
    private function executer($sql)
    {
        if (!$this->db->query($sql)) {
            $message = 'Migration 207 : ' . $this->db->_error_message();
            gvv_error($message);
            throw new RuntimeException($message);
        }
    }
}
