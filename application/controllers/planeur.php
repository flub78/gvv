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
 * controleur de gestion des planeurs.
 *
 * @filesource planeur.php
 * @package controllers
 */
include('./application/libraries/Gvv_Controller.php');

/**
 *
 * Controleur des planeurs
 *
 * @author Frédéric
 *
 */
class Planeur extends Gvv_Controller {
    protected $controller = 'planeur';
    protected $back_dashboard = 'welcome/section/admin_club';
    protected $model = 'planeurs_model';
    protected $kid = 'mpimmat';
    protected $modification_level = 'ca';
    protected $rules = array(
        'mpimmat' => "strtoupper|alpha_dash",
        'mpnumc' => "strtoupper|alpha_dash"
    );
    /**
     * Constructeur
     */
    function __construct() {
        parent::__construct();

        $method = $this->router->fetch_method();
        if (in_array($method, ['create', 'delete', 'formValidation'])) {
            $this->require_roles(['ca']);
        } else {
            $this->require_roles(['user']);
        }

        $this->load->model('produits_model');
        $this->load->model('membres_model');
    }

    /**
     * (non-PHPdoc)
     *
     * @see Gvv_Controller::form_static_element()
     */
    function form_static_element($action) {
        parent::form_static_element($action);
        $this->data['machine_selector'] = $this->gvv_model->selector();
        $pilote_selector = $this->membres_model->selector_with_null(array());

        $this->gvvmetadata->set_selector('owner_selector', $pilote_selector);
        $this->gvvmetadata->set_selector('produit_selector', $this->produits_model->selector());
    }

    /**
     * Affiche une page d'éléments
     *
     * @param $premier élément
     *            à afficher
     * @param
     *            message message à afficher
     */
    function page($premier = 0, $message = '', $selection = array()) {
        $this->data['action'] = VISUALISATION;
        $this->data = array_merge($this->data,
            filtre_lire('planeur', $this->criteres()));

        $selection = $this->selection();
        parent::page($premier, $message, $selection);
    }

    /**
     * Critères du filtre et leurs valeurs possibles
     */
    private function criteres() {
        $this->lang->load('planeur');
        return array(
            'filter_machine_actif' => filtre_proposes(filtre_sans_zero(
                $this->lang->line('planeur_filter_active_select'))),
            'filter_proprio' => filtre_proposes(filtre_sans_zero(
                $this->lang->line('planeur_filter_owner_select')))
        );
    }

    /**
     * Active ou désactive le filtrage
     */
    public function filterValidation() {
        filtre_saisir('planeur', $this->criteres());

        // Il faut rediriger et non pas appeller $this->page, sinon l'URL
        // enregistrée pour le retour est incorrecte
        redirect($this->controller . '/page');
    }

    /**
     * Retourne la selection format ActiveData utilisable par les requêtes
     * SQL pour filtrer les données en fonction des choix faits par l'utilisateur
     * dans la section de filtrage.
     */
    function selection() {
        $selection = "";
        if (filtre_actif('planeur')) {

            $filter_machine_active = filtre_critere('planeur', 'filter_machine_actif');
            if ($filter_machine_active) {
                $filter_machine_active = (int) $filter_machine_active - 1;
                $selection .= "(actif = \"$filter_machine_active\" )";
            }

            $filter_categorie = filtre_critere('planeur', 'filter_proprio');
            if ($filter_categorie) {
                $categorie = (int) $filter_categorie - 1;
                if ($selection) {
                    $selection .= " and ";
                }
                $selection .= "(mpprive = \"$categorie\" )";
            }
        }

        if ($selection == "")
            $selection = array();

        return $selection;
    }

    /**
     * (non-PHPdoc)
     *
     * @see My_Controller::create()
     */
    function create() {
        parent::create();
    }

    /**
     * Export de la liste des planeurs en CSV ou PDF
     */
    public function export($mode = 'csv') {
        // Access control
        if (!$this->user_has_role('ca')) {
            $this->_deny_access();
            return;
        }

        // Load language file
        $this->lang->load('planeur');

        // Build selection from current filters
        $selection = $this->selection();
        $rows = $this->gvv_model->select_page(10000, 0, $selection);

        // Columns to export (omit action/link columns like 'vols')
        $fields = array('mpimmat', 'mpmodele', 'mpconstruc', 'mpnumc', 'mpbiplace', 'mpautonome', 'mptreuil', 'mpprive', 'actif', 'fabrication');
        $title = $this->lang->line('gvv_planeur_title_list');

        if ($mode === 'csv') {
            return $this->gvvmetadata->csv_table('vue_planeurs', $rows, array(
                'title' => $title,
                'fields' => $fields,
            ));
        }

        if ($mode === 'xlsx') {
            return $this->gvvmetadata->xlsx_table('vue_planeurs', $rows, array(
                'title' => $title,
                'fields' => $fields,
            ));
        }

        // PDF
        $this->load->library('Pdf');
        $pdf = new Pdf();
        $pdf->set_title($title);
        $pdf->AddPage('L');
        $width = array(30, 45, 35, 25, 20, 20, 20, 20, 15, 30);
        $this->gvvmetadata->pdf_table('vue_planeurs', $rows, $pdf, array(
            'title' => $title,
            'fields' => $fields,
            'width' => $width,
        ));
        $pdf->Output('I', pdf_filename($title));
    }

    /**
     * Override delete to handle validation errors from model
     */
    function delete($id) {
        $this->lang->load('planeurs');
        
        // Call pre_delete hook
        $this->pre_delete($id);
        
        // Try to delete - model will return FALSE if blocked by references
        $result = $this->gvv_model->delete(array(
            $this->kid => $id
        ));
        
        // Check if deletion was successful
        if ($result === TRUE) {
            // Set success message
            $this->session->set_flashdata('success', $this->lang->line('planeur_delete_success'));
        }
        // If deletion failed, error message is already set by the model
        
        // Return to list page
        $this->pop_return_url();
        redirect($this->controller . "/page");
    }
}
