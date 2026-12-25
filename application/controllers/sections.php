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
 * @filesource sections.php
 * @package controllers
 * Controleur des sections / CRUD
 *
 * Sections
 *
 * Playwright tests:
 *   - npx playwright test tests/sections_ordre_affichage.spec.js
 */

/**
 * Include parent library
 */
include('./application/libraries/Gvv_Controller.php');

/**
 * Controleur de gestion des sections
 */
class Sections extends Gvv_Controller {
    protected $controller = 'sections';
    protected $back_dashboard = 'welcome/section/admin_sys';
    protected $model = 'sections_model';
    // Consultation ouverte à tous, écriture réservée
    protected $modification_level = 'club-admin';

    protected $rules = array();

    /**
     * Constructor
     */
    function __construct() {
        parent::__construct();

        $this->require_roles(['user']);

        $this->lang->load('sections');
        $this->load->model('comptes_model');
    }

    /**
     * Génération des éléments statiques du formulaire (sélecteurs)
     */
    protected function form_static_element($action) {
        parent::form_static_element($action);
        $this->gvvmetadata->set_selector('bar_compte_selector', $this->comptes_model->selector_comptes_700(TRUE));
        $this->gvvmetadata->set_selector('licence_type_selector', $this->licence_type_selector());
    }

    /**
     * Types de licence proposés comme licence exigée pour voler dans la
     * section (licences.type ; 0 est la cotisation), avec les sections qui
     * les exigent déjà
     *
     * @return array type => libellé ('' = aucune)
     */
    private function licence_type_selector() {
        $users = array();
        foreach ($this->db->select('nom, licence_type')->where('licence_type >', 0)->get('sections')->result_array() as $row) {
            $users[(int) $row['licence_type']][] = $row['nom'];
        }
        $selector = array('' => $this->lang->line('gvv_sections_licence_none'));
        for ($type = 1; $type <= 9; $type++) {
            $selector[$type] = sprintf($this->lang->line('gvv_sections_licence_type'), $type)
                . (isset($users[$type]) ? ' (' . implode(', ', $users[$type]) . ')' : '');
        }
        return $selector;
    }

    /**
     * Affiche le formulaire de création
     */
    // function create() {

    //     // Méthode basée sur les méta-données
    //     $table = $this->gvv_model->table();
    //     $this->data = $this->gvvmetadata->defaults_list($table);

    //     $this->form_static_element(CREATION);

    //     return load_last_view($this->form_view, $this->data, $this->unit_test);
    // }


    /**
     * Exclut les flags HelloAsso de la sauvegarde via le formulaire sections.
     * Ces champs sont gérés exclusivement par paiements_en_ligne/admin_config
     * et ne doivent pas être écrasés à 0 lorsque le formulaire sections est soumis.
     */
    function form2database($action = '') {
        $data = parent::form2database($action);
        unset($data['has_vd_par_cb']);
        unset($data['has_approvisio_par_cb']);
        return $data;
    }

    /**
     * Supprime un élément
     * TODO: interdire la suppression d'une section qui a des éléments
     */
    function delete($id) {
        parent::delete($id);
    }


    /**
     * Export de la liste des sections en CSV ou PDF
     */
    public function export($mode = 'csv') {
        
        $rows = $this->gvv_model->select_page(10000, 0);
        $fields = array('nom', 'description');
        $title = $this->lang->line('gvv_sections_title');

        if ($mode === 'csv') {
            return $this->gvvmetadata->csv_table('vue_sections', $rows, array(
                'title' => $title,
                'fields' => $fields,
            ));
        }

        if ($mode === 'xlsx') {
            return $this->gvvmetadata->xlsx_table('vue_sections', $rows, array(
                'title' => $title,
                'fields' => $fields,
            ));
        }

        $this->load->library('Pdf');
        $pdf = new Pdf();
        $pdf->AddPage('P');
        $width = array(60, 120);
        $this->gvvmetadata->pdf_table('vue_sections', $rows, $pdf, array(
            'title' => $title,
            'fields' => $fields,
            'width' => $width,
        ));
        $pdf->Output('I', pdf_filename($title));
    }
}
