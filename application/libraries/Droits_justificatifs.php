<?php
if (!defined('BASEPATH')) exit('No direct script access allowed');

/**
 * Droits d'écriture sur les justificatifs, communs à la comptabilité et à la
 * page des justificatifs : le rôle doit être détenu dans la section dont
 * dépend le justificatif.
 */
trait Droits_justificatifs {

    /**
     * Section dont dépend un justificatif : celle de son écriture, sinon la
     * sienne (0 : aucune, réservé à l'administrateur).
     */
    private function _section_justificatif(array $attachment) {
        if ($attachment['referenced_table'] === 'ecritures') {
            $this->load->model('ecritures_model');
            $ecriture = $this->ecritures_model->get_by_id('id',
                (int) $attachment['referenced_id']);
            if ($ecriture) {
                return (int) $ecriture['club'];
            }
        }
        return (int) $attachment['club'];
    }

    private function _peut_modifier_justificatif(array $attachment) {
        return $this->has_modification_rights(
            $this->_section_justificatif($attachment));
    }
}
