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
 * Administration des pages statiques, réservée à l'administrateur du club :
 * liste, création, modification (contenu, adresse, état, accès), images
 * jointes et suppression (doc/design_notes/pages_statiques_design.md).
 */
include('./application/libraries/Gvv_Controller.php');

class Pages_admin extends Gvv_Controller {

    protected $controller = 'pages_admin';
    protected $model = 'pages_model';
    protected $back_dashboard = 'welcome/section/admin_club';
    protected $rules = array();
    protected $post_only_methods = array('delete', 'enregistrer',
        'apercu', 'televerser', 'supprimer_image');

    function __construct() {
        parent::__construct();
        $this->require_roles(['club-admin']);
        $this->lang->load('pages');
        $this->load->library('pages_statiques');
        $this->load->model('pages_model');
    }

    /**
     * Liste des pages.
     */
    function page($premier = 0, $message = '', $selection = array()) {
        $this->push_return_url('pages_admin page');
        $data = array(
            'controller' => $this->controller,
            'select_result' => $this->pages_model->select_page(),
        );
        return load_last_view('pages_admin/tableView', $data);
    }

    /**
     * Le formulaire générique n'est pas utilisé : l'enregistrement passe par
     * enregistrer(), qui traite aussi l'adresse et les rôles.
     */
    public function formValidation($action, $return_on_success = false) {
        redirect('pages_admin/page');
    }

    function create() {
        $page = array(
            'id' => 0, 'slug' => '', 'titre' => '', 'markdown' => '',
            'etat' => 'brouillon', 'acces' => 'roles',
        );
        $this->formulaire($page, array('club-admin'));
    }

    function edit($id = '', $load_view = TRUE, $action = MODIFICATION) {
        $page = $this->pages_model->get_by_id('id', (int) $id);
        if (empty($page)) {
            $this->session->set_flashdata('error',
                $this->lang->line('pages_admin_introuvable'));
            redirect('pages_admin/page');
            return;
        }
        $this->formulaire($page, $this->pages_model->roles($page['id']));
    }

    private function formulaire(array $page, array $roles, $erreurs = array()) {
        $data = array(
            'page' => $page,
            'roles' => $roles,
            'roles_disponibles' => $this->pages_statiques->roles_disponibles(),
            'images' => $page['id']
                ? $this->pages_statiques->images($page) : array(),
            'erreurs' => $erreurs,
            'image_max_ko' => $this->config->item('pages_image_max_ko',
                'pages_statiques'),
        );
        $this->set_nav_back('pages_admin/page', 'db_btn_retour_liste');
        load_last_view('pages_admin/formView', $data);
    }

    /**
     * Crée ou modifie une page. En cas d'erreur le formulaire est réaffiché
     * avec la saisie ; sinon retour sur la page modifiée, avec un message.
     */
    public function enregistrer() {
        $id = (int) $this->input->post('id');
        $existante = $id ? $this->pages_model->get_by_id('id', $id) : NULL;
        if ($id && empty($existante)) {
            $this->session->set_flashdata('error',
                $this->lang->line('pages_admin_introuvable'));
            redirect('pages_admin/page');
            return;
        }

        $saisie = array(
            'id' => $id,
            'titre' => trim((string) $this->input->post('titre')),
            'slug' => trim((string) $this->input->post('slug')),
            'markdown' => (string) $this->input->post('markdown'),
            'etat' => $this->input->post('etat') === 'publiee'
                ? 'publiee' : 'brouillon',
            'acces' => in_array($this->input->post('acces'),
                array('public', 'connectes', 'roles'), TRUE)
                ? $this->input->post('acces') : 'roles',
        );
        $connus = $this->pages_statiques->roles_disponibles();
        $roles = array_values(array_intersect(
            (array) $this->input->post('roles'), array_keys($connus)));

        $erreurs = array();
        if ($saisie['titre'] === '') {
            $erreurs[] = $this->lang->line('pages_admin_titre_requis');
        }
        if ($saisie['acces'] === 'roles' && !$roles) {
            $erreurs[] = $this->lang->line('pages_admin_role_requis');
        }
        if ($erreurs) {
            $this->formulaire($saisie + ($existante ?: array()), $roles,
                $erreurs);
            return;
        }

        // Adresse : proposée par l'administrateur ou tirée du titre,
        // normalisée et rendue unique
        $demande = $saisie['slug'] !== '' ? $saisie['slug'] : $saisie['titre'];
        if ($existante && $saisie['slug'] === '') {
            $demande = $existante['slug'];
        }
        $slug = $this->pages_model->slug_libre($demande, $id);

        $donnees = array(
            'titre' => $saisie['titre'],
            'slug' => $slug,
            'markdown' => $saisie['markdown'],
            'etat' => $saisie['etat'],
            'acces' => $saisie['acces'],
        );
        if ($existante) {
            $this->pages_model->update('id', $donnees, $id);
        } else {
            $id = $this->pages_model->create($donnees);
        }
        if (!$id || $this->db->_error_number()) {
            $erreurs[] = $this->lang->line('pages_admin_erreur_base') . ' '
                . $this->db->_error_message();
            $this->formulaire($saisie, $roles, $erreurs);
            return;
        }
        $this->pages_model->definir_roles($id,
            $saisie['acces'] === 'roles' ? $roles : array());

        $message = $this->lang->line('pages_admin_enregistree');
        $voulu = Pages_model::normaliser_slug($demande);
        if ($slug !== $voulu) {
            $message .= ' ' . sprintf(
                $this->lang->line('pages_admin_slug_change'), $voulu, $slug);
        }
        $this->session->set_flashdata('success', $message);
        redirect('pages_admin/edit/' . $id);
    }

    /**
     * Aperçu du markdown en cours de saisie (JSON).
     */
    public function apercu() {
        $page = array(
            'id' => (int) $this->input->post('id'),
            'slug' => (string) $this->input->post('slug'),
            'markdown' => (string) $this->input->post('markdown'),
        );
        $this->output->set_content_type('application/json');
        $this->output->set_output(json_encode(array(
            'html' => $this->pages_statiques->rendu($page),
        )));
    }

    /**
     * Joint une image à une page.
     */
    public function televerser($id = '') {
        $page = $this->pages_model->get_by_id('id', (int) $id);
        if (empty($page)) {
            show_404();
            return;
        }
        $fichier = isset($_FILES['image']) ? $_FILES['image'] : NULL;
        if (!$fichier || $fichier['error'] !== UPLOAD_ERR_OK) {
            $trop_grand = $fichier && in_array($fichier['error'],
                array(UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE), TRUE);
            $res = $trop_grand
                ? array('erreur' => 'pages_image_trop_grande',
                    'param' => $this->config->item('pages_image_max_ko',
                        'pages_statiques'))
                : array('erreur' => 'pages_image_absente', 'param' => '');
        } else {
            $res = $this->pages_statiques->ajouter_image($page,
                $fichier['tmp_name'], $fichier['name']);
        }
        if (isset($res['nom'])) {
            $this->session->set_flashdata('image_succes', sprintf(
                $this->lang->line('pages_image_ajoutee'), $res['nom']));
        } else {
            $this->session->set_flashdata('image_erreur', sprintf(
                $this->lang->line($res['erreur']), $res['param']));
        }
        redirect('pages_admin/edit/' . $page['id'] . '#images');
    }

    public function supprimer_image($id = '', $nom = '') {
        $page = $this->pages_model->get_by_id('id', (int) $id);
        if (empty($page)) {
            show_404();
            return;
        }
        $nom = rawurldecode($nom);
        if ($this->pages_statiques->supprimer_image($page, $nom)) {
            $this->session->set_flashdata('image_succes', sprintf(
                $this->lang->line('pages_image_supprimee'), $nom));
        } else {
            $this->session->set_flashdata('image_erreur',
                $this->lang->line('pages_image_inconnue'));
        }
        redirect('pages_admin/edit/' . $page['id'] . '#images');
    }

    /**
     * Supprime une page avec ses images et ses rattachements.
     */
    function delete($id) {
        $page = $this->pages_model->get_by_id('id', (int) $id);
        if (!empty($page) && $this->pages_statiques->supprimer_page($page)) {
            $this->session->set_flashdata('success', sprintf(
                $this->lang->line('pages_admin_supprimee'), $page['titre']));
        } else {
            $this->session->set_flashdata('error',
                $this->lang->line('pages_admin_introuvable'));
        }
        redirect('pages_admin/page');
    }
}
