<?php
if (! defined('BASEPATH'))
    exit('No direct script access allowed');
/**
 * GVV Gestion vol à voile
 * Copyright (C) 2011 Philippe Boissel & Frédéric Peignot
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <http://www.gnu.org/licenses/>.
 *
 * @filesource avion.php
 * @package controllers
 *          Controleur de gestion des avions.
 */
// set_include_path(getcwd() . "/..:" . get_include_path());

// include_once ('application/libraries/Gvv_Controller.php');
include_once(APPPATH . '/libraries/Gvv_Controller.php');
// include_once (APPPATH . '/libraries/My_Controller.php');
class Avion extends Gvv_Controller {

    // Tout le travail est fait par le parent
    protected $controller = 'avion';
    protected $back_dashboard = 'welcome/section/admin_club';
    protected $model = 'avions_model';
    protected $modification_level = 'ca';
    protected $rules = array(
        'macimmat' => "strtoupper",
        'club' => "callback_section_selected",
        'autonomie_en_heures' => "callback_valid_autonomie"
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
        $this->lang->load('avion');
    }

    /**
     * Callback CI : vérifie que l'autonomie est vide ou comprise entre 1.0 et 8.0.
     */
    public function valid_autonomie($value) {
        if ($value === '' || $value === null) {
            return true;
        }
        $v = floatval($value);
        if ($v < 1.0 || $v > 8.0) {
            $this->form_validation->set_message('valid_autonomie',
                $this->lang->line('gvv_avion_error_autonomie_invalide'));
            return false;
        }
        return true;
    }

    /**
     * (non-PHPdoc)
     *
     * @see Gvv_Controller::form_static_element()
     */
    function form_static_element($action) {
        parent::form_static_element($action);
        $this->gvvmetadata->set_selector('produit_selector', $this->produits_model->selector(array(), "asc", 'nom'));
        $this->gvvmetadata->set_selector('owner_selector', $this->membres_model->selector_with_null(array()));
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
            filtre_lire('avion', $this->criteres()));
        $this->data['section'] = $this->gvv_model->section();

        $selection = $this->selection();
        parent::page($premier, $message, $selection);

        $this->form_static_element(MODIFICATION);
    }

    /**
     * Critères du filtre et leurs valeurs possibles
     */
    private function criteres() {
        $this->lang->load('avion');
        return array(
            'filter_machine_actif' => filtre_proposes(filtre_sans_zero(
                $this->lang->line('avion_filter_active_select'))),
            'filter_proprio' => filtre_proposes(filtre_sans_zero(
                $this->lang->line('avion_filter_owner_select')))
        );
    }

    /**
     * Active ou désactive le filtrage
     */
    public function filterValidation() {
        filtre_saisir('avion', $this->criteres());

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
        if (filtre_actif('avion')) {

            $filter_machine_active = filtre_critere('avion', 'filter_machine_actif');
            if ($filter_machine_active) {
                $filter_machine_active = (int) $filter_machine_active - 1;
                $selection .= "(actif = \"$filter_machine_active\" )";
            }

            $filter_categorie = filtre_critere('avion', 'filter_proprio');
            if ($filter_categorie) {
                $categorie = (int) $filter_categorie - 1;
                if ($selection) {
                    $selection .= " and ";
                }
                $selection .= "(maprive = \"$categorie\" )";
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
     * Compatibilite transitoire du champ format horametre.
     * Tant que la migration de colonne n'est pas appliquee, le champ poste
     * s'appelle 'horametre_mode' alors que la colonne peut encore etre
     * 'horametre_en_minutes'.
     */
    function form2database($action = '') {
        $processed_data = parent::form2database($action);

        $posted_mode = $this->input->post('horametre_mode');
        if ($posted_mode !== NULL) {
            if ($this->db->field_exists('horametre_mode', 'machinesa')) {
                $processed_data['horametre_mode'] = $posted_mode;
            }
            if ($this->db->field_exists('horametre_en_minutes', 'machinesa')) {
                $processed_data['horametre_en_minutes'] = $posted_mode;
            }
        }

        return $processed_data;
    }

    /**
     * Export de la liste des avions en CSV ou PDF
     */
    public function export($mode = 'csv') {
        if (!$this->user_has_role('ca')) {
            $this->_deny_access();
            return;
        }
        $selection = $this->selection();
        $rows = $this->gvv_model->select_page(10000, 0, $selection);

        // Do not include action/link column 'vols'
        $fields = array('macmodele', 'macconstruc', 'macimmat', 'section_name', 'macplaces', 'macrem', 'maprive', 'actif', 'fabrication');
        $title = $this->lang->line('gvv_avion_title_list');

        if ($mode === 'csv') {
            return $this->gvvmetadata->csv_table('vue_avions', $rows, array(
                'title' => $title,
                'fields' => $fields,
            ));
        }

        if ($mode === 'xlsx') {
            return $this->gvvmetadata->xlsx_table('vue_avions', $rows, array(
                'title' => $title,
                'fields' => $fields,
            ));
        }

        $this->load->library('Pdf');
        $pdf = new Pdf();
        $pdf->AddPage('L');
        $width = array(45, 35, 30, 40, 18, 18, 20, 15, 30);
        $this->gvvmetadata->pdf_table('vue_avions', $rows, $pdf, array(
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
        $this->lang->load('avions');
        
        // Call pre_delete hook
        $this->pre_delete($id);
        
        // Try to delete - model will return FALSE if blocked by references
        $result = $this->gvv_model->delete(array(
            $this->kid => $id
        ));
        
        // Check if deletion was successful
        if ($result === TRUE) {
            // Set success message
            $this->session->set_flashdata('success', $this->lang->line('avion_delete_success'));
        }
        // If deletion failed, error message is already set by the model
        
        // Return to list page
        $this->pop_return_url();
        redirect($this->controller . "/page");
    }
}
