<?php
if (!defined('BASEPATH')) exit('No direct script access allowed');

/**
 * Droits d'écriture communs aux contrôleurs des produits et des tarifs : le
 * rôle doit être détenu dans la section active et dans celle du produit.
 */
trait Droits_produits {

    /**
     * Par défaut, droits dans la section active (aucune : seuls les rôles
     * globaux comptent), et non dans une section quelconque.
     */
    protected function has_modification_rights($section_id = NULL) {
        if ($section_id === NULL) {
            $section_id = (int) $this->gvv_model->section_id();
        }
        return parent::has_modification_rights($section_id);
    }

    private function _peut_modifier_produit($produit_id) {
        $this->load->model('produits_model');
        $produit = $this->produits_model->get_by_id('id', $produit_id);
        return $produit && $this->has_modification_rights()
            && $this->has_modification_rights((int) $produit['club']);
    }
}
