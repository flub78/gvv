<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Migration 201 : exercice des écritures importées d'OpenFlyers
 *
 * L'import passait la date de l'opération, en texte, à date('Y', ...) :
 * l'exercice enregistré était 1970. Il redevient l'année de l'opération.
 * Ni les montants, ni les dates, ni les comptes ne changent.
 */
class Migration_Exercice_ecritures_openflyers extends CI_Migration {

    public function up()
    {
        $sql = "UPDATE `ecritures` SET `annee_exercise` = YEAR(`date_op`)
            WHERE `annee_exercise` = 1970 AND `date_op` > '1970-12-31'";
        if (!$this->db->query($sql)) {
            $message = 'Migration 201 : ' . $this->db->_error_message();
            gvv_error($message);
            throw new RuntimeException($message);
        }
        return TRUE;
    }

    /** Rien à rétablir : l'exercice 1970 était une erreur */
    public function down()
    {
        return TRUE;
    }
}
