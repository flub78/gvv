<?php

/**
 *    GVV Gestion vol à voile
 *    Copyright (C) 2011  Philippe Boissel & Frédéric Peignot
 *
 *    This program is free software: you can redistribute it and/or modify
 *    it under the terms of the GNU General Public License as published by
 *    the Free Software Foundation, either version 3 of the License, or
 *    (at your option) any later version.
 */
include('./application/libraries/Gvv_Controller.php');

class Dates_gel extends Gvv_Controller {

    protected $controller = 'dates_gel';
    protected $back_dashboard = 'welcome/section/dev';
    protected $model = 'clotures_model';
    protected $modification_level = 'admin';
    protected $rules = array();
    // delete() demande d'abord le motif : rien ne change sans formulaire
    protected $post_only_methods = array();

    function __construct() {
        parent::__construct();

        if (!$this->user_has_role('club-admin')) {
            show_error('Accès réservé aux administrateurs.', 403);
        }

        $this->load->library('Cloture_exercice');
        $this->lang->load('clotures');
        $this->lang->load('tableaux_de_bord');

        // Correction des données du club (EF16)
        if (!peut_corriger_donnees_club()) {
            show_error('Accès réservé aux personnes autorisées à corriger les données du club.', 403);
        }
    }

    /** Section active, NULL après avoir affiché pourquoi elle est nécessaire */
    private function require_section() {
        $section = $this->gvv_model->section();
        if (!$section || !isset($section['id'])) {
            $this->output->set_status_header(400);
            load_last_view('message', array(
                'title' => ($this->lang->line('authorization_error_occurred') ?: 'Error'),
                'text' => $this->lang->line('gvv_cloture_refus_section')
            ), $this->unit_test);
            return NULL;
        }
        return $section;
    }

    function page($premier = 0, $message = '', $selection = array()) {
        if (!($section = $this->require_section())) {
            return;
        }
        $gels = $this->gvv_model->en_vigueur($section['id']);
        foreach ($gels as &$gel) {
            $gel['ecritures'] = count($this->cloture_exercice->ecritures($gel));
        }
        unset($gel);
        return load_last_view($this->table_view, array(
            'gels' => $gels, 'active_section' => $section), $this->unit_test);
    }

    function create() {
        $this->formulaire('create');
    }

    function edit($id = '', $load_view = TRUE, $action = MODIFICATION) {
        $this->formulaire('edit', $id);
    }

    /** Demande le motif, puis supprime la date de gel */
    function delete($id) {
        $this->formulaire('delete', $id);
    }

    /** Ajout, remplacement ou suppression d'une date de gel, avec son motif */
    private function formulaire($operation, $id = '') {
        if (!($section = $this->require_section())) {
            return;
        }
        $gel = $id === '' ? array('id' => '', 'date' => '',
            'description' => '') : $this->gvv_model->get_by_id('id', (int) $id);
        if (!$gel || ($id !== '' && $gel['section'] != $section['id'])) {
            $this->element_introuvable($id);
            return;
        }
        $data = array('operation' => $operation, 'id' => $gel['id'],
            'date' => $gel['date'] ? date_db2ht($gel['date']) : '',
            'description' => $gel['description'], 'motif' => '',
            'erreur' => '', 'active_section' => $section);

        if ($this->input->post('enregistrer')) {
            foreach (array('date', 'description', 'motif') as $champ) {
                if ($this->input->post($champ) !== FALSE) {
                    $data[$champ] = trim((string) $this->input->post($champ));
                }
            }
            try {
                $this->enregistrer($section['id'], $data);
                $this->session->set_flashdata('success',
                    $this->lang->line('gvv_gel_ok_' . $operation));
                redirect('dates_gel/page');
                return;
            } catch (Cloture_refusee $e) {
                $data['erreur'] = $e->getMessage();
            } catch (Exception $e) {
                gvv_error('Date de gel : ' . $e->getMessage());
                $data['erreur'] = (new Cloture_refusee('erreur'))
                    ->getMessage();
            }
        }
        load_last_view($this->form_view, $data, $this->unit_test);
    }

    private function enregistrer($section, array $data) {
        $service = $this->cloture_exercice;
        if ($data['operation'] === 'delete') {
            $service->supprimer_gel($section, $data['id'], $data['motif']);
        } elseif ($data['operation'] === 'edit') {
            $service->changer_gel($section, $data['id'], $data['date'],
                $data['description'], $data['motif']);
        } else {
            $service->ajouter_gel($section, $data['date'],
                $data['description'], $data['motif']);
        }
    }

    /** L'enregistrement se fait dans create(), edit() et delete() */
    public function formValidation($action, $return_on_success = false) {
        redirect('dates_gel/page');
    }
}
