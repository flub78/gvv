<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

/**
 *    GVV Gestion vol à voile
 *    Copyright (C) 2011  Philippe Boissel & Frédéric Peignot
 *
 *    This program is free software: you can redistribute it and/or modify
 *    it under the terms of the GNU General Public License as published by
 *    the Free Software Foundation, either version 3 of the License, or
 *    (at your option) any later version.
 *
 * Pages statiques : tout ce qu'un lecteur fait sur une page.
 *
 * Connexion non obligatoire : l'accès se décide page par page, par la
 * bibliothèque Pages_statiques (doc/design_notes/pages_statiques_design.md).
 */
class Pages extends MY_Controller {

    function __construct() {
        parent::__construct();
        $this->lang->load('pages');
        $this->load->library('pages_statiques');
    }

    public function index() {
        redirect('welcome');
    }

    /**
     * Lecture d'une page : pages/<slug>
     */
    public function voir($slug = '') {
        $page = $this->page_accessible($slug);
        $data = array(
            'page'     => $page,
            'html'     => $this->pages_statiques->rendu($page),
            'is_admin' => $this->est_admin(),
        );
        load_last_view('pages/voir', $data);
    }

    /**
     * Image jointe à une page, servie seulement à qui peut voir la page.
     */
    public function image($slug = '', $nom = '') {
        $page = $this->page_accessible($slug);
        $reference = $this->pages_statiques->reference_image($page,
            rawurldecode($nom));
        $this->load->library('file_response');
        if ($reference === NULL
            || !$this->file_response->send('uploads', $reference)) {
            show_404();
            return;
        }
        exit;
    }

    /**
     * La page désignée par son slug, si l'utilisateur peut la voir. Sinon
     * la requête se termine : 404, connexion puis retour, ou refus.
     */
    private function page_accessible($slug) {
        $page = $this->pages_model->get_by_slug($slug);
        $user_id = $this->dx_auth->is_logged_in()
            ? $this->dx_auth->get_user_id() : NULL;

        switch ($this->pages_statiques->acces($page, $user_id)) {
            case Pages_statiques::OK:
                return $page;
            case Pages_statiques::CONNEXION:
                $this->session->set_userdata('requested_url', current_url());
                redirect('auth/login');
                exit;
            case Pages_statiques::REFUS:
                $this->output->set_status_header(403);
                load_last_view('pages/refus', array(
                    'page'  => $page,
                    'roles' => $this->pages_statiques->libelles_roles($page),
                ));
                $this->output->_display();
                exit;
            default:
                show_404();
                exit;
        }
    }

    private function est_admin() {
        return $this->dx_auth->is_logged_in()
            && $this->gvv_authorization->has_role(
                $this->dx_auth->get_user_id(), 'club-admin', NULL);
    }
}
