<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Migration 197 : ajout de exemption_vol_recent dans la table membres
 *
 * Un pilote sans vol récent doit indiquer un instructeur dans sa
 * réservation (paramètre reservation_vol_recent_jours). Ce champ en
 * dispense un membre.
 */
class Migration_Membres_exemption_vol_recent extends CI_Migration {

    public function up()
    {
        $this->load->dbforge();
        if (!$this->db->field_exists('exemption_vol_recent', 'membres')) {
            $this->dbforge->add_column('membres', array(
                'exemption_vol_recent' => array(
                    'type'       => 'TINYINT',
                    'constraint' => 1,
                    'default'    => 0,
                    'null'       => FALSE,
                    'comment'    => 'Dispense de l\'instructeur exigé sans vol récent lors des réservations (0=contrôle actif, 1=exempté)',
                    'after'      => 'exemption_solde',
                ),
            ));
        }
    }

    public function down()
    {
        $this->load->dbforge();
        if ($this->db->field_exists('exemption_vol_recent', 'membres')) {
            $this->dbforge->drop_column('membres', 'exemption_vol_recent');
        }
    }
}
