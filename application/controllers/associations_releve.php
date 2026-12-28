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
 * @filesource associations_releve.php
 * @package controllers
 * Controleur de gestion des associations de relevés avec les comptes GVV.
 */
include('./application/libraries/Gvv_Controller.php');
class Associations_releve extends Gvv_Controller {

    // Tout le travail est fait par le parent
    protected $controller = 'associations_releve';
    protected $model = 'associations_releve_model';
    protected $modification_level = 'ca';
    protected $rules = array();

    // Actions qui modifient des données : POST exigé (voir MY_Controller)
    protected $post_only_methods = array('delete', 'associate');

    function __construct() {
        parent::__construct();
        // Page de gestion : la lecture aussi est réservée aux responsables.
        // associate() contrôle lui-même les droits et explique son refus.
        if ($this->router->fetch_method() !== 'associate') {
            $this->require_roles(array('ca', 'bureau', 'tresorier'));
        }
    }


    /**
     * Génération des éléments statiques à passer au formulaire en cas de création,
     * modification ou ré-affichage après erreur.
     * Sont statiques les parties qui ne changent pas d'un élément sur l'autre.
     *
     * @param $action CREATION
     *            | MODIFICATION | VISUALISATION
     * @see constants.php
     */
    protected function form_static_element($action) {
        $this->data['action'] = $action;
        $this->data['fields'] = $this->fields;
        $this->data['controller'] = $this->controller;
        if ($action == "visualisation") {
            $this->data['readonly'] = "readonly";
        }

        $this->data['saisie_par'] = $this->dx_auth->get_username();

        $this->load->model('comptes_model');
        $compte_selector = $this->comptes_model->selector_with_null([], TRUE);
        $this->gvvmetadata->set_selector('compte_selector', $compte_selector);
    }

    /**
     * Transforme les données brutes en base en données affichables
     * Default implementation returns the data attribute
     *
     * @param $action CREATION
     *            | MODIFICATION | VISUALISATION
     */
    function form2database($action = '') {
        $processed_data = parent::form2database($action);

        if (!$processed_data['id_compte_gvv']) {
            unset($processed_data['id_compte_gvv']);
        }
        return $processed_data;
    }

    /**
     * Associe un relevé bancaire (IBAN) à un compte GVV et répond en JSON.
     * Réservé au trésorier de la section du compte.
     */
    public function associate() {
        $string_releve = $this->input->post('string_releve');
        $cptGVV = $this->input->post('cptGVV');

        $refus = $this->_refus_association($string_releve, $cptGVV);
        $result = !$refus && $this->gvv_model->create(array(
            'string_releve' => $string_releve,
            'id_compte_gvv' => (int) $cptGVV
        ));

        $this->lang->load('associations_releve');
        $message = $refus ?: ($result ? 'associe' : 'echec');
        $this->output
            ->set_content_type('application/json')
            ->set_output(json_encode(array(
                'success' => (bool) $result,
                'message' => $this->lang->line(
                    'gvv_associations_releve_' . $message))));
    }

    /**
     * @return string|null fin de la clé de langue du motif de refus, NULL si
     *         l'association est permise
     */
    private function _refus_association($string_releve, $compte_id) {
        if (!is_string($string_releve) || trim($string_releve) === ''
                || !is_string($compte_id) || !ctype_digit($compte_id)) {
            return 'invalide';
        }
        $this->load->model('comptes_model');
        $compte = $this->comptes_model->get_by_id('id', (int) $compte_id);
        if (!$compte) {
            return 'invalide';
        }
        if (!$this->dx_auth->is_admin()
                && !$this->allow_roles('tresorier', (int) $compte['club'])) {
            return 'refus';
        }
        return NULL;
    }

}
