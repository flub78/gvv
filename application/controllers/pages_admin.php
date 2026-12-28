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
    protected $modification_level = 'club-admin';
    protected $post_only_methods = array('delete', 'enregistrer',
        'apercu', 'televerser', 'supprimer_image', 'enregistrer_emplacement',
        'supprimer_emplacement', 'importer');

    function __construct() {
        parent::__construct();
        $this->require_roles(['club-admin']);
        $this->lang->load('pages');
        $this->load->library('pages_statiques');
        $this->load->model('pages_model');
        $this->load->model('pages_emplacements_model');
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

    /**
     * Emplacement présenté dans le formulaire des rattachements : saisie
     * refusée à reprendre, emplacement à modifier, ou nouveau (libellé tiré
     * du titre de la page).
     */
    private function emplacement_edite(array $page) {
        $saisie = $this->session->flashdata('emplacement_saisie');
        if (is_array($saisie)) {
            return $saisie;
        }
        $id = (int) $this->input->get('emplacement');
        if ($id) {
            $ligne = $this->pages_emplacements_model->de_la_page_par_id(
                $page['id'], $id);
            if ($ligne) {
                return $ligne;
            }
        }
        return array('id' => 0, 'type' => 'menu', 'menu' => 'membres',
            'tableau_de_bord' => 'user', 'rubrique' => '',
            'libelle' => $page['titre'], 'icone' => '', 'couleur' => '',
            'ordre' => 0);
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
            'emplacements' => $page['id']
                ? $this->pages_emplacements_model->de_la_page($page['id'])
                : array(),
            'emplacement' => $page['id']
                ? $this->emplacement_edite($page) : NULL,
            'menus' => $this->pages_statiques->menus(),
            'menus_reserves' => array_values(array_filter(
                array_keys(Pages_statiques::MENUS),
                array($this->pages_statiques, 'menu_reserve'))),
            'tableaux' => $this->pages_statiques->tableaux_de_bord(),
            'couleurs' => Pages_statiques::COULEURS,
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
     * Ajoute ou modifie un emplacement (entrée de menu ou carte de tableau
     * de bord) d'une page. Une saisie refusée est réaffichée avec les
     * erreurs, dans le cadre des rattachements.
     */
    public function enregistrer_emplacement($page_id = '') {
        $page = $this->pages_model->get_by_id('id', (int) $page_id);
        if (empty($page)) {
            show_404();
            return;
        }
        $retour = 'pages_admin/edit/' . $page['id'] . '#rattachements';
        $id = (int) $this->input->post('emplacement_id');
        if ($id && !$this->pages_emplacements_model->de_la_page_par_id(
                $page['id'], $id)) {
            $this->session->set_flashdata('emplacement_erreur',
                $this->lang->line('pages_emplacement_inconnu'));
            redirect($retour);
            return;
        }
        $champs = array('type', 'menu', 'tableau_de_bord', 'rubrique',
            'libelle', 'icone', 'couleur', 'ordre');
        $saisie = array();
        foreach ($champs as $c) {
            $saisie[$c] = (string) $this->input->post($c);
        }
        $res = $this->pages_statiques->valider_emplacement($saisie);
        if (isset($res['erreurs'])) {
            $messages = array();
            foreach ($res['erreurs'] as $cle) {
                $messages[] = $this->lang->line($cle);
            }
            $this->session->set_flashdata('emplacement_erreur',
                implode(' ', $messages));
            $this->session->set_flashdata('emplacement_saisie',
                array('id' => $id) + $saisie);
            redirect($retour);
            return;
        }
        $donnees = $res['donnees'];
        if ($id) {
            $this->pages_emplacements_model->update('id', $donnees, $id);
        } else {
            $donnees['page_id'] = $page['id'];
            $this->pages_emplacements_model->create($donnees);
        }
        if ($this->db->_error_number()) {
            $this->session->set_flashdata('emplacement_erreur',
                $this->lang->line('pages_admin_erreur_base') . ' '
                . $this->db->_error_message());
            $this->session->set_flashdata('emplacement_saisie',
                array('id' => $id) + $saisie);
            redirect($retour);
            return;
        }
        $message = sprintf($this->lang->line($id
            ? 'pages_emplacement_modifie' : 'pages_emplacement_ajoute'),
            $this->decrire_emplacement($donnees));
        if ($donnees['type'] === 'menu'
            && $this->pages_statiques->menu_reserve($donnees['menu'])) {
            $message .= ' ' . sprintf(
                $this->lang->line('pages_emplacement_menu_reserve'),
                $this->lang->line('pages_menu_visible_' . $donnees['menu']));
        }
        if ($page['etat'] !== 'publiee') {
            $message .= ' ' . $this->lang->line('pages_emplacement_brouillon');
        }
        $this->session->set_flashdata('emplacement_succes', $message);
        redirect($retour);
    }

    /**
     * Description d'un emplacement pour les messages : « menu Membres »,
     * « tableau de bord Formation, rubrique Consignes ».
     */
    private function decrire_emplacement(array $l) {
        if ($l['type'] === 'menu') {
            $menus = $this->pages_statiques->menus();
            return sprintf($this->lang->line('pages_emplacement_dans_menu'),
                $menus[$l['menu']]);
        }
        $tableaux = $this->pages_statiques->tableaux_de_bord();
        $texte = sprintf($this->lang->line('pages_emplacement_sur_tableau'),
            $tableaux[$l['tableau_de_bord']]);
        if (!empty($l['rubrique'])) {
            $texte .= sprintf(
                $this->lang->line('pages_emplacement_rubrique_de'),
                $l['rubrique']);
        }
        return $texte;
    }

    public function supprimer_emplacement($page_id = '', $id = '') {
        $page = $this->pages_model->get_by_id('id', (int) $page_id);
        if (empty($page)) {
            show_404();
            return;
        }
        $ligne = $this->pages_emplacements_model->de_la_page_par_id(
            $page['id'], (int) $id);
        if ($ligne && $this->pages_emplacements_model->supprimer(
                $page['id'], $ligne['id'])) {
            $this->session->set_flashdata('emplacement_succes', sprintf(
                $this->lang->line('pages_emplacement_supprime'),
                $this->decrire_emplacement($ligne)));
        } else {
            $this->session->set_flashdata('emplacement_erreur',
                $this->lang->line('pages_emplacement_inconnu'));
        }
        redirect('pages_admin/edit/' . $page['id'] . '#rattachements');
    }

    /**
     * Crée une page à partir d'une archive exportée (d'ici ou d'un autre
     * club). Succès : la page importée s'ouvre en modification ; refus :
     * retour à la liste avec la raison.
     */
    public function importer() {
        $fichier = isset($_FILES['archive']) ? $_FILES['archive'] : NULL;
        if (!$fichier || $fichier['error'] !== UPLOAD_ERR_OK
            || !is_uploaded_file($fichier['tmp_name'])) {
            $trop_grand = $fichier && in_array($fichier['error'],
                array(UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE), TRUE);
            $this->session->set_flashdata('error', $trop_grand
                ? sprintf($this->lang->line('pages_import_trop_grande'),
                    ini_get('upload_max_filesize'))
                : $this->lang->line('pages_import_absente'));
            redirect('pages_admin/page');
            return;
        }
        $res = $this->pages_statiques->importer($fichier['tmp_name']);
        if (isset($res['erreur'])) {
            $this->session->set_flashdata('error', sprintf(
                $this->lang->line('pages_import_refusee'),
                sprintf($this->lang->line($res['erreur']), $res['param'])));
            redirect('pages_admin/page');
            return;
        }
        $page = $res['page'];
        $message = sprintf($this->lang->line('pages_import_ok'),
            $page['titre']);
        if ($page['slug'] !== $res['slug_voulu']) {
            $message .= ' ' . sprintf(
                $this->lang->line('pages_admin_slug_change'),
                $res['slug_voulu'], $page['slug']);
        }
        $this->session->set_flashdata('success', $message);
        redirect('pages_admin/edit/' . $page['id']);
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
