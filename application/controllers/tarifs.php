<?php
/**
 *    GVV Gestion vol à voile
 *    Copyright (C) 2011  Philippe Boissel & Frédéric Peignot
 *
 *    This program is free software: you can redistribute it and/or modify
 *    it under the terms of the GNU General Public License as published by
 *    the Free Software Foundation, either version 3 of the License, or
 *    (at your option) any later version.
 *
 *    This program is distributed in the hope that it will be useful,
 *    but WITHOUT ANY WARRANTY; without even the implied warranty of
 *    MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *    GNU General Public License for more details.
 *
 *    You should have received a copy of the GNU General Public License
 *    along with this program.  If not, see <http://www.gnu.org/licenses/>.
 *
 * File: tarifs.php
 * controleur de gestion des tarifs (historique de prix d'un produit — voir
 * produits.php pour l'identité du produit). Sous-CRUD scoped par produit_id.
 */
include('./application/libraries/Gvv_Controller.php');
class Tarifs extends Gvv_Controller {
    protected $controller = 'tarifs';
    protected $back_dashboard = 'produits/page';
    protected $model = 'tarifs_model';
    // Consultation ouverte à tous, écriture réservée
    protected $modification_level = array('tresorier', 'ca');
    protected $rules = array();

    /**
     * Constructor
     */
    function __construct() {
        parent::__construct();

        $this->require_roles(['user']);

        $this->load->model('produits_model');
    }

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

    /**
     * Droit d'écriture dans la section active et dans celle du produit
     */
    private function _peut_modifier_produit($produit_id) {
        $produit = $this->produits_model->get_by_id('id', $produit_id);
        return $produit && $this->has_modification_rights()
            && $this->has_modification_rights((int) $produit['club']);
    }

    /** Même droit, pour le produit d'un tarif */
    private function _peut_modifier($id) {
        $tarif = $this->gvv_model->get_by_id($this->kid, $id);
        return $tarif && $this->_peut_modifier_produit($tarif['produit_id']);
    }

    /**
     * Contrôle le produit du tarif modifié, et celui auquel le formulaire
     * rattache le tarif.
     */
    protected function can_submit_form($action) {
        if (!parent::can_submit_form($action)) {
            return FALSE;
        }
        if ($action == MODIFICATION
                && !$this->_peut_modifier($this->submitted_record_id())) {
            return FALSE;
        }
        $produit_id = $this->input->get_post('produit_id');
        return !$produit_id || $this->_peut_modifier_produit($produit_id);
    }

    function edit($id = "", $load_view = TRUE, $action = MODIFICATION) {
        if ($action != VISUALISATION && !$this->_peut_modifier($id)) {
            $this->dx_auth->deny_access();
            return;
        }
        return parent::edit($id, $load_view, $action);
    }

    function delete($id) {
        if (!$this->_peut_modifier($id)) {
            $this->dx_auth->deny_access();
            return;
        }
        parent::delete($id);
    }

    /**
     * Active ou désactive le filtrage des tarifs affichés pour ce produit
     */
    function filterValidation() {
        $produit_id = $this->input->post('produit_id');
        $button = $this->input->post('button');
        if ($button == "Afficher tout") {
            gvv_debug("filterValidation tout");
            $session['filter_tarif_tout'] = true;
            $session['filter_tarif_date'] = '';
            $session['filter_tarif_public'] = 0;
            $this->session->set_userdata($session);
        } else {
            $session['filter_tarif_tout'] = false;
            $session['filter_tarif_date'] = $this->input->post('filter_tarif_date');
            $session['filter_tarif_public'] = $this->input->post('filter_tarif_public');
            $this->session->set_userdata($session);
            gvv_debug("filterValidation selection " . $session['filter_tarif_date'] . ", public=" . $session['filter_tarif_public']);
        }
        redirect($this->controller . '/page/' . $produit_id);
    }

    /**
     * Affiche les tarifs (historique de prix) d'un produit
     *
     * $selection n'est pas utilisé ici (tarifs.php a son propre mécanisme de
     * filtrage par session, cf. filterValidation()) — le paramètre existe
     * uniquement pour rester compatible avec la signature de
     * Gvv_Controller::page() (PHP 8 refuse une surcharge avec moins de
     * paramètres que le parent).
     *
     * @param $produit_id produit dont on affiche les tarifs
     * @param $premier élément
     *            à afficher
     * @param
     *            message message à afficher
     */
    function page($produit_id = null, $premier = 0, $message = '', $selection = array()) {
        if ($produit_id === null) {
            redirect(controller_url('produits') . '/page');
        }

        $produit = $this->produits_model->get_by_id('id', $produit_id);

        $this->data['produit'] = $produit;
        $this->data['produit_id'] = $produit_id;
        $this->data['select_result'] = $this->gvv_model->select_page($produit_id, PER_PAGE, $premier);
        $this->data['kid'] = $this->kid;
        $this->data['controller'] = $this->controller;
        $this->data['count'] = $this->gvv_model->count(array('produit_id' => $produit_id));
        $this->data['premier'] = $premier;
        $this->data['message'] = $message;
        $this->data['has_modification_rights'] = $this->_peut_modifier_produit($produit_id);
        $this->data['section'] = $this->gvv_model->section();

        if ($this->session->userdata('filter_tarif_tout')) {
            $this->data['filter_tarif_date'] = "";
            $this->data['filter_tarif_public'] = 0;
        } else {
            if ($this->session->userdata('filter_tarif_date')) {
                $this->data['filter_tarif_date'] = $this->session->userdata('filter_tarif_date');
            } else {
                $this->data['filter_tarif_date'] = "";
            }
            $this->data['filter_tarif_public'] = $this->session->userdata('filter_tarif_public');
        }

        // Fil d'ariane retour vers la liste des produits
        $this->set_nav_back('produits/page', 'db_btn_retour_liste');

        $this->push_return_url("Tarifs");

        return load_last_view($this->table_view, $this->data, $this->unit_test);
    }

}
