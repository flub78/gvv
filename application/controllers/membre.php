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
 * @filesource membres.php
 * @package controllers
 */
include('./application/libraries/Gvv_Controller.php');

// First, include Requests
include(APPPATH . '/third_party/Requests.php');

// Next, make sure Requests can load internal classes
Requests::register_autoloader();

/**
 * controleur de gestion des membres.
 */
class Membre extends Gvv_Controller {
    protected $controller = 'membre';
    protected $back_dashboard = 'welcome/section/admin_club';
    protected $model = 'membres_model';
    protected $kid = 'mlogin';
    protected $modification_level = 'ca'; // no edit delete buttons on list

    // régles de validation
    protected $rules = array(
        'mlogin' => 'alpha_dash|callback_not_numeric_only',
        'memail' => 'callback_email_unique'
    );

    /**
     * Constructor
     */
    function __construct() {
        parent::__construct();

        $method = $this->router->fetch_method();
        if ($method === 'delete') {
            $this->require_roles(['club-admin']);
        } elseif (in_array($method, ['create', 'formValidation'])) {
            $this->require_roles(['ca', 'bureau', 'tresorier']);
        } elseif ($method === 'delete_photo') {
            // Mêmes droits que le dépôt de la photo (formValidation)
            $this->require_roles(['ca', 'bureau', 'tresorier']);
        } else {
            $this->require_roles(['user']);
        }

        $this->load->helper('bitfields');
        $this->load->model('vols_avion_model');
        $this->load->model('vols_planeur_model');
        $this->lang->load('membre');
        $this->lang->load('events');
        $this->load->config('club');
        $this->load->helper('wsse');
        //$this->load->helper('form_elements');
    }

    /**
     * Affiche le formulaire de création
     * Accès restreint aux rôles CA et supérieurs
     */
    function create() {
        parent::create();
    }

    /**
     * Création et enregistrement d'une fiche : mêmes rôles que ceux admis par
     * le constructeur pour create et formValidation (CA, bureau, trésorier).
     */
    protected function can_submit_form($action) {
        if ($action != CREATION && $action != MODIFICATION) {
            return TRUE;
        }
        return $this->allow_roles(['ca', 'bureau', 'tresorier']);
    }

    /**
     * Hook activé après la mise à jour : synchronise memail → users.email
     */
    function post_update($data = array()) {
        parent::post_update($data);
        if (!empty($data['memail']) && !empty($data['mlogin'])) {
            $this->db->where('username', $data['mlogin'])
                     ->update('users', array('email' => $data['memail']));
        }
    }

    /**
     * Hook activé avant la mise à jour
     */
    function pre_update($id, &$data = array()) {
        parent::pre_update($id, $data);
        // In new auth, only club-admin may change name fields; ca may also change birthdate
        if (!$this->user_has_role('club-admin')) {
            unset($data['mnom'], $data['mprenom']);
        }
        if (!$this->user_has_role('ca')) {
            unset($data['mdaten']);
        }
    }

    /**
     * Charge les valeurs de certificats à présenter dans le formulaire
     */
    private function load_certificats($id) {
        // Load la liste des dates pour le membre
        $this->load->model('event_model');
        // 0=Autre,1=planeur,2=ULM,3=avion,4=FAI
        $this->event_model->evenement_de($id, array(
            'activite' => 0
        ), "vue_exp_autre");
        $this->event_model->evenement_de($id, array(
            'activite' => 1
        ), "vue_exp_vv");
        $this->event_model->evenement_de($id, array(
            'activite' => 2
        ), "vue_exp_ulm");
        $this->event_model->evenement_de($id, array(
            'activite' => 3
        ), "vue_exp_avion");
        $this->event_model->evenement_de($id, array(
            'activite' => 4
        ), "vue_exp_fai");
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
        $this->push_return_url("membre page");
        $this->data['action'] = VISUALISATION;
        $this->data = array_merge($this->data,
            filtre_lire('membre', $this->criteres()));
        // Le choix entre actifs et inactifs est réservé au CA
        $this->data['is_ca'] = $this->user_has_role('ca');

        $selection = $this->selection();

        // Load sections for filter
        $this->load->model('sections_model');
        $this->data['sections'] = $this->sections_model->section_list();
        $this->data['categories'] = $this->categories();

        // Sans choix de l'utilisateur, toutes les sections sont cochées
        $this->data['filter_sections'] = filtre_critere('membre', 'filter_sections')
            ?: array_column($this->data['sections'], 'id');

        $this->data['select_result'] = $this->garder_sections(
            $this->gvv_model->select_page(PER_PAGE, $premier, $selection));

        // La catégorie de facturation ne regarde que le membre et ceux qui
        // gèrent le club
        if (!$this->voit_categories()) {
            foreach ($this->data['select_result'] as &$membre) {
                if ($membre['mlogin'] !== $this->dx_auth->get_username()) {
                    $membre['categorie_fact_nom'] = '';
                }
            }
            unset($membre);
            $this->gvvmetadata->store_table($this->gvv_model->table,
                $this->data['select_result']);
        }

        // Now call parent with filtered data already in place
        $this->data['kid'] = $this->kid;
        $this->data['controller'] = $this->controller;
        $this->data['count'] = $this->gvv_model->count();
        $this->data['premier'] = $premier;
        $this->data['message'] = $message;
        $this->data['has_modification_rights'] = $this->has_modification_rights();

        return load_last_view($this->table_view, $this->data, $this->unit_test);
    }

    /**
     * Applique le choix des sections du filtre à une liste de membres, et
     * à la table que les vues et les exports affichent. Les membres sans
     * compte dans aucune section sont toujours gardés.
     *
     * @param array $membres
     * @return array membres gardés
     */
    private function garder_sections($membres) {
        $choisies = filtre_critere('membre', 'filter_sections');
        if ($choisies) {
            $membres = array_values(array_filter($membres,
                function ($membre) use ($choisies) {
                    $sections = $this->gvv_model->registered_in_sections($membre['mlogin']);
                    return !$sections || array_intersect($sections, $choisies);
                }));
            $this->gvvmetadata->store_table($this->gvv_model->table, $membres);
        }
        return $membres;
    }

    private function gere_categories() {
        return $this->user_has_role('tresorier')
            || $this->user_has_role('super-tresorier');
    }

    private function voit_categories() {
        return $this->user_has_role('ca') || $this->gere_categories();
    }

    /**
     * Catégories de membres proposées par le filtre
     */
    private function categories() {
        $categories = array('' => $this->lang->line('membre_filter_all'));
        foreach ($this->config->item('categories_pilote') as $k => $v) {
            $categories[$k + 1] = $v;
        }
        return $categories;
    }

    /**
     * Critères du filtre et leurs valeurs possibles
     */
    private function criteres() {
        $this->lang->load('membre');
        $choix = array(
            'filter_membre_actif' => 'membres_filter_active_select',
            'filter_25' => 'membres_filter_age',
            'filter_validation' => 'membres_filter_validation'
        );
        foreach ($choix as $critere => $textes) {
            $choix[$critere] = filtre_proposes(
                filtre_sans_zero($this->lang->line($textes)));
        }
        $choix['filter_categorie'] = filtre_proposes($this->categories());
        $choix['filter_sections'] = NULL; // vérifié par filterValidation()
        return $choix;
    }

    /**
     * Active ou désactive le filtrage
     */
    public function filterValidation() {
        filtre_saisir('membre', $this->criteres());

        // Aucune section ou toutes : ce critère ne restreint rien
        $criteres = filtre_criteres('membre');
        $this->load->model('sections_model');
        $toutes = array_column($this->sections_model->section_list(), 'id');
        $cochees = isset($criteres['filter_sections'])
            && is_array($criteres['filter_sections'])
            ? array_filter($criteres['filter_sections'], 'is_string') : array();
        $cochees = array_values(array_intersect($toutes, $cochees));
        unset($criteres['filter_sections']);
        if ($cochees && count($cochees) < count($toutes)) {
            $criteres['filter_sections'] = $cochees;
        }
        filtre_enregistrer('membre', $criteres);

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
        $is_ca = $this->user_has_role('ca');

        $selection = "";
        $year = $this->session->userdata('year');
        $date25 = date_m25ans($year);

        // Non-CA members always see only active members
        if (!$is_ca) {
            $selection .= "(actif = 1)";
        }

        if (filtre_actif('membre')) {

            $filter_membre_actif = filtre_critere('membre', 'filter_membre_actif');
            if ($is_ca && $filter_membre_actif) {
                $filter_membre_actif = (int) $filter_membre_actif - 1;
                if ($selection) $selection .= " and ";
                $selection .= "(actif = \"$filter_membre_actif\" )";
            }

            $filter_25 = filtre_critere('membre', 'filter_25');

            if ($filter_25 == 1) {
                if ($selection) {
                    $selection .= " and ";
                }
                $selection .= "(mdaten >= \"$date25\" )";
            } else if ($filter_25 == 2) {
                if ($selection) {
                    $selection .= " and ";
                }
                $selection .= "(mdaten < \"$date25\" )";
            }

            $filter_categorie = filtre_critere('membre', 'filter_categorie');
            if ($filter_categorie) {
                $categorie = (int) $filter_categorie - 1;
                if ($selection) {
                    $selection .= " and ";
                }
                $selection .= "(categorie = \"$categorie\" )";
            }

            $filter_validation = filtre_critere('membre', 'filter_validation');
            if ($filter_validation) {
                if ($selection) {
                    $selection .= " and ";
                }
                if ($filter_validation == 1) {
                    // En attente de validation par le CA - inscription_date renseignée et validation_date vide ou dans le futur
                    $selection .= "(inscription_date IS NOT NULL AND inscription_date != '' AND (validation_date IS NULL OR validation_date > CURDATE()))";
                } else if ($filter_validation == 2) {
                    // Validés - validation_date is not null
                    $selection .= "(validation_date IS NOT NULL )";
                }
            }
        }

        if ($selection == "")
            $selection = array();

        return $selection;
    }

    /**
     * (non-PHPdoc)
     *
     * @see Gvv_Controller::edit()
     */
    function edit($id = '', $load_view = true, $action = MODIFICATION) {
        if (func_num_args() == 0) {
            $id = $this->gvv_model->default_id();
            // echo "id=$id<br>";
            if ($id == '') {
                $data = array();
                $data['title'] = $this->lang->line("gvv_error");
                $data['text'] = $this->lang->line("membre_error_no_file");
                load_last_view('message', $data);
                return;
            }
        } else {
            $id = urldecode(func_get_arg(0));
        }

        // Non-CA users cannot edit member records
        // Same logic applies for both auth systems: redirect own record to ma_fiche, deny access to others
        if (!$this->has_modification_rights()) {
            if ($action != VISUALISATION) {
                if ($id == $this->dx_auth->get_username()) {
                    redirect('membre/ma_fiche');
                    return;
                }
                $this->_deny_access();
                return;
            }
        }

        $non_existing = false;
        try {
            parent::edit($id, FALSE, $action);
        } catch (Exception $e) {
            // echo 'Exception reçue : ', $e->getMessage(), "\n";
            $non_existing = true;
        }
        $non_existing = $non_existing || (! array_key_exists('mnom', $this->data));
        if ($non_existing) {
            $data = array();
            $data['title'] = $this->lang->line("gvv_error");
            $data['text'] = $id . " " . $this->lang->line("membre_error_unknow");
            load_last_view('message', $data);
            return;
        }

        $this->load->model('sections_model');
        $sections = $this->sections_model->section_list();
        $registered_ids = $this->gvv_model->registered_in_sections($this->data['mlogin']);
        $member_sections = array_values(array_filter($sections, function($s) use ($registered_ids) {
            return in_array($s['id'], $registered_ids);
        }));
        $this->data['member_sections'] = $member_sections;
        $this->data['has_sections'] = count($sections) > 0;

        $this->load_certificats($id);

        if (!$load_view) {
            return;
        }

        // affiche le formulaire
        return load_last_view($this->form_view, $this->data, $this->unit_test);
    }

    /**
     * Affiche la fiche du membre connecté en lecture seule
     */
    function ma_fiche() {
        $mlogin = $this->dx_auth->get_username();
        $this->edit($mlogin, false, VISUALISATION);
        if (! array_key_exists('mnom', $this->data)) {
            // Pas de fiche membre pour ce compte connecté (ex: compte
            // technique/admin sans profil pilote) — edit() a déjà affiché un
            // message d'erreur ; ne pas poursuivre avec des données vides
            // (load_certificats()/le formulaire plantent sinon sur des
            // champs/metadonnées jamais chargés).
            return;
        }
        $this->data['action'] = VISUALISATION;
        $this->data['has_modification_rights'] = false;

        $active_section = $this->sections_model->section();
        $this->data['section_gestion_planeurs'] = empty($active_section) || !empty($active_section['gestion_planeurs']);
        $this->data['section_gestion_avions']   = empty($active_section) || !empty($active_section['gestion_avions']);

        return load_last_view($this->form_view, $this->data, $this->unit_test);
    }

    /**
     * Signature de référence de l'instructeur connecté (self-service).
     * Sert à pré-remplir les attestations/fiches de test qu'il génère
     * lui-même (voir forms_public.php::_resolve_gvv_source, case 'instructor').
     */
    function ma_signature() {
        if (!$this->user_has_role('instructeur')) {
            $this->_deny_access();
            return;
        }
        $this->_signature_form($this->dx_auth->get_username(), false);
    }

    /**
     * Import de la signature d'un instructeur par un admin-club, depuis sa fiche membre.
     */
    function signature($mlogin) {
        if (!$this->user_has_role('club-admin')) {
            $this->_deny_access();
            return;
        }
        $this->_signature_form($mlogin, true);
    }

    /**
     * Photo d'un membre, pour tout utilisateur connecté qui peut voir les
     * fiches des membres (droits du constructeur).
     */
    function photo($mlogin = '') {
        $membre = $this->gvv_model->get_by_id('mlogin', urldecode($mlogin));
        $file = $membre ? Membres_model::photo_path($membre['photo']) : null;
        $this->load->library('file_response');
        if (!$file || !$this->file_response->send('uploads', $file)) {
            show_404();
            return;
        }
        exit;
    }

    /**
     * Image de la signature de référence d'un membre : le membre lui-même ou
     * un administrateur du club, comme le formulaire de signature.
     */
    function signature_image($mlogin = '') {
        $mlogin = urldecode($mlogin);
        if ($mlogin !== $this->dx_auth->get_username() && !$this->user_has_role('club-admin')) {
            show_404();
            return;
        }
        $membre = $this->gvv_model->get_by_id('mlogin', $mlogin);
        $this->load->library('file_response');
        if (!$membre || !$this->file_response->send('uploads', (string) $membre['signature_path'])) {
            show_404();
            return;
        }
        exit;
    }

    /**
     * Supprime le fichier d'une photo de membre, dans photos/ ou à son
     * emplacement le plus ancien (racine des fichiers déposés).
     */
    private function _delete_photo_files($photo) {
        $name = basename((string) $photo);
        if ($name === '' || $name === '.' || $name === '..') {
            return;
        }
        foreach (array('photos/' . $name, $name) as $reference) {
            $file = gvv_file_path('uploads', $reference);
            if ($file) {
                unlink($file);
            }
        }
    }

    /**
     * Affiche et traite le formulaire de signature, partagé entre le self-service
     * instructeur (ma_signature) et l'import admin (signature/$mlogin).
     */
    private function _signature_form($mlogin, $is_admin) {
        $membre = $this->gvv_model->get_by_id('mlogin', $mlogin);
        if (!$membre) {
            show_404();
            return;
        }

        $upload_dir = 'signatures/membres';
        $this->load->library('forms_renderer');
        $message = '';

        if ($this->input->post('gvv_signature_submit')) {
            $sig_type = $this->input->post('signature_type');
            if (!in_array($sig_type, array('canvas', 'text', 'file'), true)) {
                $sig_type = 'canvas';
            }

            $new_file = null;
            if ($sig_type === 'file') {
                $result = $this->forms_renderer->upload_submitted_files(array('signature' => 'signature_file'), $upload_dir);
                if (!empty($result['errors'])) {
                    $message = '<div class="alert alert-danger">' . implode('<br>', $result['errors']) . '</div>';
                } elseif (!empty($result['files'])) {
                    $new_file = $result['files'][0];
                } else {
                    $message = '<div class="alert alert-warning">' . $this->lang->line('gvv_no_file_selected') . '</div>';
                }
            } else {
                $base64 = trim((string) $this->input->post('signature'));
                if ($base64 === '') {
                    $message = '<div class="alert alert-warning">' . $this->lang->line('gvv_no_file_selected') . '</div>';
                } else {
                    $new_file = $this->forms_renderer->make_signature_file($base64, $upload_dir, $mlogin);
                }
            }

            if ($new_file) {
                $old_path = gvv_file_path('uploads', $membre['signature_path']);
                if ($old_path) {
                    unlink($old_path);
                }
                $this->gvv_model->update('mlogin', array('signature_path' => $new_file['storage_path']), $mlogin);
                $this->session->set_flashdata('message', '<div class="alert alert-success">' . $this->lang->line('membre_signature_updated') . '</div>');
                redirect($is_admin ? "membre/signature/$mlogin" : "membre/ma_signature");
                return;
            } elseif ($message === '') {
                $message = '<div class="alert alert-danger">' . $this->lang->line('membre_signature_upload_error') . '</div>';
            }

            // Re-charger la fiche pour refléter un éventuel état inchangé
            $membre = $this->gvv_model->get_by_id('mlogin', $mlogin);
        }

        $this->data['mlogin']       = $mlogin;
        $this->data['membre']       = $membre;
        $this->data['is_admin']     = $is_admin;
        $this->data['message']      = $message !== '' ? $message : $this->session->flashdata('message');
        $sig_file = gvv_file_path('uploads', $membre['signature_path']);
        $this->data['existing_url'] = $sig_file
            ? site_url('membre/signature_image/' . rawurlencode($mlogin)) . '?t=' . filemtime($sig_file) : '';
        $this->data['signature_widget_html'] = $this->forms_renderer->render_signature_widget(
            'signature', '', false, '', $this->data['existing_url']
        );

        load_last_view('membre/bs_signatureView', $this->data);
    }

    /**
     * Liste toutes les autorisations du membre connecté, par section
     *
     * Accessible uniquement aux utilisateurs du nouveau système d'autorisations.
     */
    function mes_autorisations() {
        $this->load->model('authorization_model');
        $user_id = $this->dx_auth->get_user_id();
        $roles = $this->authorization_model->get_user_roles($user_id, NULL);

        // Regrouper par section
        $roles_by_section = array();
        foreach ($roles as $role) {
            $section_name = $role['section_name'] ? $role['section_name'] : $this->lang->line('authorization_global_role');
            if (!isset($roles_by_section[$section_name])) {
                $roles_by_section[$section_name] = array();
            }
            $roles_by_section[$section_name][] = $role;
        }

        $data['roles_by_section'] = $roles_by_section;
        $data['title'] = $this->lang->line('authorization_my_authorizations_title');

        load_last_view('membre/mes_autorisations', $data);
    }

    /**
     * Le membre inconnu est signalé par edit(), avec son identifiant
     */
    protected function element_introuvable($id) {
        $this->data = array();
    }

    /**
     * (non-PHPdoc)
     *
     * @see Gvv_Controller::form2database()
     */
    function form2database($action = '') {
        $processed_data = parent::form2database($action);
        // unset date fields
        foreach (
            array(
                // 'mbradat',
                // 'mbraval',
                // 'mbrpdat',
                // 'mbrpval',
                'licfed',
                'mdaten'
            )
            // 'dateinstavion',
            // 'dateivv',
            // 'medical',
            // 'vallicencefed'
            as $field
        ) {
            if (!isset($processed_data[$field]) || $processed_data[$field] == '')
                unset($processed_data[$field]);
        }
        // memail porte un index unique : MySQL accepte plusieurs NULL mais un seul '',
        // un email vide doit donc être enregistré à NULL (cf. migration 107)
        if (array_key_exists('memail', $processed_data) && trim((string) $processed_data['memail']) === '') {
            $processed_data['memail'] = null;
        }
        if (empty($processed_data['photo'])) unset($processed_data['photo']);
        // Seul le trésorier la change, sur son écran (categories_facturation)
        unset($processed_data['categorie_facturation']);
        // Un membre ne peut pas se dispenser lui-même du contrôle
        if (!$this->user_has_role('ca')) {
            unset($processed_data['exemption_vol_recent']);
        }
        return $processed_data;
    }

    /**
     * Affiche une page d'éléments
     *
     * @param
     *            $premier
     */
    function trombinoscope($premier = 0, $message = '') {
        $this->page($premier, $message);
    }

    /**
     * (non-PHPdoc)
     *
     * @see Gvv_Controller::form_static_element()
     */
    function form_static_element($action = MODIFICATION) {
        $this->data['mniveau'] = array();
        // Utilisé seulement pour les certificats
        $this->data['has_modification_rights'] = $this->user_has_role('ca');
        parent::form_static_element($action);
        // Only club-admin may edit identity fields (name, firstname); ca may also edit birthdate
        $this->data['has_admin_rights'] = $this->user_has_role('club-admin');
        $this->data['has_birthdate_rights'] = $this->user_has_role('ca');
        $this->categorie_du_formulaire($action);
        $this->load->model('comptes_model');
        if ($this->user_has_role('ca')) {
            $this->data['pilote_selector'] = $this->membres_model->selector();
        }

        if ($action != CREATION)
            $this->data['compte_pilote'] = $this->comptes_model->compte_pilote_id($this->data['mlogin']);

        $this->data['cp'] = sprintf("%05d", $this->data['cp']);
        $inst_all = $this->membres_model->inst_selector_all();
        $this->gvvmetadata->set_selector('inst_glider_selector', $inst_all);
        $this->gvvmetadata->set_selector('inst_airplane_selector', $inst_all);
    }

    /** Catégorie de facturation, montrée sans pouvoir être modifiée */
    private function categorie_du_formulaire($action) {
        $mlogin = isset($this->data['mlogin']) ? $this->data['mlogin'] : '';
        $this->data['gere_categorie_facturation'] =
            $action != CREATION && $this->gere_categories();
        $this->data['voit_categorie_facturation'] = $action != CREATION
            && ($this->voit_categories()
                || $mlogin === $this->dx_auth->get_username());
        $this->load->model('categories_facturation_model');
        $membre = $this->gvv_model->get_by_id('mlogin', $mlogin);
        $categorie = empty($membre['categorie_facturation']) ? array()
            : $this->categories_facturation_model->get_by_id('id',
                $membre['categorie_facturation']);
        $this->data['nom_categorie_facturation'] =
            $categorie ? $categorie['nom'] : '';
    }

    /**
     * (non-PHPdoc)
     *
     * @see Gvv_Controller::post_create()
     */
    function post_create($data = array()) {
        $mlogin  = $data['mlogin'];
        $section = $this->membres_model->section();
        $section_id = $section ? $section['id'] : null;

        // Création du compte comptable
        if (!$section) {
            gvv_error("No section selected while creating an account for $mlogin");
        } else {
            $cpt = array(
                'nom'        => $data['mnom'] . " " . $data['mprenom'],
                'pilote'     => $mlogin,
                'desc'       => "Compte client 411 " . $section['nom'] . " " . $data['mnom'] . " " . $data['mprenom'],
                'codec'      => 411,
                'actif'      => 1,
                'debit'      => 0.0,
                'credit'     => 0.0,
                'club'       => $section_id,
                'saisie_par' => $this->dx_auth->get_username()
            );
            $this->load->model('comptes_model');
            if (!$this->comptes_model->get_by_pilote_codec($cpt['pilote'], $cpt['codec'], $section_id)) {
                $this->comptes_model->create($cpt);
            }

            // Et un second sur le compte général
            $section_general = $this->config->item('section_general');
            if ($section_general) {
                $cpt['club'] = $section_general;
                $cpt['desc'] = "Compte client 411 général " . $data['mnom'] . " " . $data['mprenom'];
                if (!$this->comptes_model->get_by_pilote_codec($cpt['pilote'], $cpt['codec'], $cpt['club'])) {
                    $this->comptes_model->create($cpt);
                }
            }
        }

        // Création du compte utilisateur DX_Auth (si pas encore existant)
        if ($this->dx_auth->is_username_available($mlogin)) {
            if (!$this->dx_auth->register($mlogin, $mlogin, $data['memail'], TRUE)) {
                gvv_error("Erreur sur la création de l'utilisateur $mlogin");
            }
        }

        // Récupération de l'ID utilisateur
        $user_row = $this->db->select('id')->from('users')->where('username', $mlogin)->get()->row();
        if (!$user_row) {
            return;
        }
        $user_id          = $user_row->id;
        $current_user_id  = $this->dx_auth->get_user_id();
        $current_username = $this->dx_auth->get_username();

        // Attribution du rôle 'user' dans la section active
        if ($section_id) {
            $role_row = $this->db->select('id')->from('types_roles')
                ->where('nom', 'user')->where('scope', 'section')->get()->row();
            if ($role_row) {
                $this->load->model('authorization_model');
                $this->load->library('Gvv_Authorization');
                $this->gvv_authorization->grant_role($user_id, $role_row->id, $section_id, $current_user_id, NULL);
                log_message('info', "membre/post_create: $current_username a attribué le rôle 'user' à $mlogin (section {$section['nom']})");
            } else {
                log_message('error', "membre/post_create: rôle 'user' introuvable dans types_roles");
            }
        }

        redirect('gestion_roles/index/' . $user_id);
    }

    /**
     * Affiche la liste des licenciés
     */
    function licences($premier = 0, $message = '') {
        $this->push_return_url("licences");

        $data['select_result'] = $this->gvv_model->select_licences($this->session->userdata('per_page'), $premier);
        $data['kid'] = $this->kid;

        $data['controller'] = $this->controller;
        $data['has_modification_rights'] = $this->has_modification_rights();
        return load_last_view("membre/licences", $data, $this->unit_test);
    }

    /**
     * Export de la liste des membres : ceux que le filtre retient, et eux
     * seuls.
     *
     * @param string $mode 'csv', 'xlsx' ou 'pdf'
     * @param string $liste 'licences' pour les membres de licences()
     */
    function export($mode = "pdf", $liste = '') {
        // Mêmes droits que les boutons d'export
        if (!$this->user_has_role('ca')) {
            $this->_deny_access();
            return;
        }

        // Les exports lisent la table que ces fonctions ont préparée
        if ($liste == 'licences') {
            $this->gvv_model->select_licences();
        } else {
            $this->garder_sections($this->gvv_model->select_page(
                PER_PAGE, 0, $this->selection()));
        }
        $attrs = array(
            'numbered' => 1,
            'fields' => array(
                'mnom',
                'mprenom',
                'madresse',
                'cp',
                'ville',
                'mdaten'
            )
        );
        if ($mode == 'xlsx') {
            $this->gvvmetadata->xlsx("membres", $attrs);
            return;
        }
        if ($mode == 'csv') {
            $this->gvvmetadata->csv("membres", $attrs);
            return;
        }

        $this->lang->load('membre');
        $titre = $this->lang->line('membre_title_list');
        $this->load->library('Pdf');
        $pdf = new Pdf();
        $pdf->set_title($titre);
        $pdf->AddPage('P');
        $this->gvvmetadata->pdf("membres", $pdf, $attrs + array(
            'title' => $titre,
            'width' => array(9, 36, 30, 52, 14, 32, 18)
        ));
        $pdf->Output('I', pdf_filename($titre));
    }

    /**
     *
     *
     * Redirection
     *
     * @param unknown_type $id
     */
    function certificats($id) {
        redirect("event/page/$id");
    }

    /**
     * Validation du formulaire avec gestion améliorée de l'upload de photo
     *
     * Amélioration par rapport à l'ancienne version:
     * - Upload dans uploads/photos/ au lieu de uploads/
     * - Nom de fichier: random_mlogin.png
     * - Compression automatique avec File_compressor
     * - Suppression de l'ancienne photo si elle existe
     */
    public function formValidation($action, $return_on_success = false) {
        $mlogin = $this->input->post('mlogin');

        // Vérifier si un fichier a été uploadé
        if (isset($_FILES['userfile']) && $_FILES['userfile']['error'] !== UPLOAD_ERR_NO_FILE) {
            // Configuration de l'upload
            $dirname = gvv_upload_path('photos/');

            // Générer un nom de fichier: random_mlogin.png
            $random = rand(100000, 999999);
            $storage_file = $random . '_' . $mlogin . '.png';

            $config['upload_path'] = $dirname;
            $config['allowed_types'] = 'jpg|jpeg|png|gif|webp';
            $config['max_size'] = '10000'; // 10MB
            $config['file_name'] = $storage_file;
            $config['overwrite'] = true;

            $this->load->library('upload', $config);

            if (!$this->upload->do_upload('userfile')) {
                // Erreur d'upload
                $this->data['message'] = '<div class="text-danger">' . $this->upload->display_errors() . '</div>';
                $this->form_static_element($action);
                load_last_view($this->form_view, $this->data);
                return;
            }

            // Upload réussi
            $upload_data = $this->upload->data();
            $file_path = $upload_data['full_path'];

            // Compression automatique
            $this->load->library('file_compressor');
            $compression_result = $this->file_compressor->compress($file_path, array(
                'max_width' => 1600,
                'max_height' => 1200,
                'quality' => 85
            ));

            if ($compression_result['success']) {
                log_message('info', "Member photo compressed: " . basename($file_path) .
                           " - Ratio: " . round($compression_result['stats']['compression_ratio'] * 100) . "%");
            } else {
                log_message('info', "Member photo compression skipped: " . $compression_result['error']);
            }

            if ($action != CREATION) {
                // Modification : supprimer l'ancienne photo et mettre à jour la BD directement
                $membre = $this->gvv_model->get_by_id('mlogin', $mlogin);
                if ($membre) {
                    $this->_delete_photo_files($membre['photo']);
                }
                $this->gvv_model->update('mlogin', array('photo' => $storage_file), $mlogin);
                redirect("membre/edit/$mlogin");
                return;
            } else {
                // Création : injecter le nom de fichier dans POST pour que parent::formValidation
                // crée le membre avec la photo incluse d'emblée
                $_POST['photo'] = $storage_file;
            }
        }

        // Continuer avec la validation normale
        $this->load_certificats($mlogin);
        parent::formValidation($action);
    }

    /**
     * Fonction temporaire de migration des dates de certificats
     */
    function export_certificats() {
        $this->gvv_model->export();
    }

    /**
     * Imprime une cellule
     *
     * @param unknown_type $pdf
     * @param unknown_type $string
     */
    function pdf_cell($pdf, $txt) {
        $height = 5;
        $char_width = 1.5;
        $len = strlen($txt);
        $border = 0;
        $ln = 1;
        $fill = 0;
        $align = 'L';
        $link = "";

        // Cell($w, $h=0, $txt='', $border=0, $ln=0, $align='', $fill=false, $link='')
        $pdf->Cell($len * $char_width, $height, $txt, $border, $ln, $align, $fill, $link);
    }

    /**
     * Display a line in a pdf document
     *
     * @param unknown_type $pdf
     * @param unknown_type $txt
     * @param unknown_type $margin
     */
    function pdf_line($pdf, $txt, $margin = 0) {
        $pdf->SetX($margin);
        $this->pdf_cell($pdf, $txt);
    }

    /**
     * Imprime le bulletin d'hhesion à faire signer
     *
     * @param unknown_type $mlogin
     * @param $is_subscription: TRUE:
     *            imprime la demande d'adhésion, FALSE: imprime la fiche pilote
     */
    function adhesion($mlogin = '', $is_subscription = FALSE) {
        $this->load->helper('validation');

        if ($mlogin != "") {
            parent::edit($mlogin, false);
        }
        if (empty($this->data['mlogin'])) {
            // Bulletin vierge, à remplir à la main
            $this->data = array_merge(array_fill_keys(array('photo', 'mnom',
                'mprenom', 'madresse', 'cp', 'ville', 'mdaten', 'profession',
                'mtelf', 'mtelm', 'memail'), ''), $this->data);
        }
        $this->load->model('comptes_model');
        $this->load_certificats($mlogin);

        $this->load->library('Pdf');
        $pdf = new Pdf();
        $pdf->AddPage();

        $doc_title = $is_subscription
            ? $this->lang->line("membre_title_subscription")
            : $this->lang->line("membre_title_perso");
        $pdf->title($doc_title, 1);

        // photo
        if ($this->data['photo']) {
            $photofile = Membres_model::photo_path($this->data['photo']);
            if ($photofile) {
                $pdf->Image($photofile, 10, 40, 50);
            }
        } else {
            $pdf->cell(40, 50, $this->lang->line("membre_sheet_photo"), true, false, "C");
        }

        $photo_margin = 70;
        if ($is_subscription) {
            $this->pdf_line($pdf, $this->lang->line("membre_sheet_undersigned"), $photo_margin);
        }

        $txt = $this->lang->line("membre_sheet_name_and_firstanme") . ": " . $this->data['mnom'] . " " . $this->data['mprenom'];
        $this->pdf_line($pdf, $txt, $photo_margin);

        $txt = $this->lang->line("membre_sheet_address") . ": " . $this->data['madresse'] . " " . $this->data['cp'];
        $txt .= ", " . $this->data['ville'];
        $this->pdf_line($pdf, $txt, $photo_margin);

        $txt = $this->lang->line("membre_sheet_birthdate") . ": " . date_db2ht($this->data['mdaten']);
        $this->pdf_line($pdf, $txt, $photo_margin);

        $txt = $this->lang->line("membre_sheet_occupation") . ": " . $this->data['profession'];
        $this->pdf_line($pdf, $txt, $photo_margin);

        $txt = $this->lang->line("membre_sheet_telephone") . ": " . $this->data['mtelf'] . ", " . $this->lang->line("membre_sheet_mobile") . ": " . $this->data['mtelm'];
        $this->pdf_line($pdf, $txt, $photo_margin);

        $txt = $this->lang->line("membre_sheet_email") . ": " . $this->data['memail'];
        $this->pdf_line($pdf, $txt, $photo_margin);

        $pdf->SetXY(10, 100);
        $pdf->title($this->lang->line("membre_title_licences"), 4);

        // Load la liste des dates pour le membre
        $this->load->model('event_model');
        // 0=Autre,1=planeur,2=avion,3=ULM,4=FAI
        $events = $this->event_model->evenement_de($mlogin, array(), "vue_exp_aero");

        $this->gvvmetadata->pdf_table("events", $events, $pdf, array(
            'width' => array(
                50,
                30,
                30
            ),
            'fields' => array(
                'event_type',
                'date',
                'comment'
            )
        ));

        // $txt1 = $this->lang->line("membre_sheet_bia") . ": "
        // . $this->lang->line("membre_sheet_yes_no") . ", "
        // . $this->lang->line("membre_sheet_year") . ": . . . .";
        // $this->pdf_line($pdf, $txt1 , 10);

        // $txt2 = $this->lang->line("membre_sheet_glider_license") . " " . $this->data['mbrpnum']
        // . " " . $this->lang->line("membre_sheet_date") . " " . $this->data['mbrpdat']
        // . " " . $this->lang->line("membre_sheet_validity") ." " . $this->data['mbrpval'];
        // $this->pdf_line($pdf, $txt2 , 10);

        // $txt2 = "BB N° " . line_of (".", 40) . " du " . line_of (".", 40) . " validité " . line_of (".", 40);
        // $this->pdf_line($pdf, $txt2 , 10);

        // $txt2 = "PPL ou TT N° " . $this->data['mbranum'] . " du " . $this->data['mbradat'] . " validité " . $this->data['mbraval'];
        // $this->pdf_line($pdf, $txt2 , 10);

        $pdf->Ln(5);

        $comment = isset($this->data['comment']) ? $this->data['comment'] : '';

        $pdf->title($this->lang->line("membre_sheet_info"), 4);

        $pdf->cell(0, 50, $comment, true, false);
        $pdf->Ln(55);

        if ($is_subscription) {

            $club = ($this->config->item('nom_complet')) ? $this->config->item('nom_complet') : $this->config->item('nom_club');
            $this->pdf_line($pdf, $this->lang->line("membre_sheet_demande") . " " . $club, 10);

            $pdf->Ln();
            $this->pdf_line($pdf, $this->lang->line("membre_sheet_date") . " " . date("d/m/Y"), 150);
            $this->pdf_line($pdf, "Signature : ", 150);

            $pdf->AddPage();

            $content = $this->lang->line("membre_subscription_information");
            foreach ($content as $section) {
                $title = $section['title'];
                $txt = $section['text'];
                $txt = str_replace('$club', $club, $txt);

                if ($title) {
                    $pdf->title($title, 4);
                }

                foreach (explode("\n", $txt) as $line) {
                    $this->pdf_line($pdf, $line, 10);
                }

                $pdf->Ln(15);
            }
        }
        $pdf->Output('I', pdf_filename($doc_title));
    }

    /**
     * Ouvre le formulaire de saisie pré-rempli avec les indormations du licencié
     * @param unknown $licence_number
     */
    function heva_create($licence_number) {

        $request = heva_request("/persons/$licence_number");

        if (!$request->success) {
            echo "status_code = " . $request->status_code . br();
            echo "success = " . $request->success . br();
            return;
        }

        $result = json_decode($request->body, true);
        // var_dump($result);

        // membre/create
        $this->data = $this->gvvmetadata->defaults_list('membres');
        // var_dump($this->data);
        $this->form_static_element(CREATION);

        // var_dump($this->data);
        $this->data['controller'] = 'membre';
        $this->data['action'] = CREATION;

        $this->data['mlogin'] = strtolower(substr($result['first_name'], 0, 1) . $result['last_name']);
        $this->data['mprenom'] = $result['first_name'];
        $this->data['mnom'] = ucwords(strtolower($result['last_name']));
        $this->data['licfed'] = $result['licence_number'];
        $this->data['mdaten'] = $result['date_of_birth'];
        if (isset($result['comment']))
            $this->data['comment'] = $result['comment'];
        if (isset($result['insee_category']))
            $this->data['profession'] = $result['insee_category'];
        if (isset($result['email']['value']))
            $this->data['memail'] = $result['email']['value'];
        if (isset($result['mobile']['value']))
            $this->data['mtelm'] = $result['mobile']['value'];
        if (isset($result['phone']['value']))
            $this->data['mtelf'] = $result['phone']['value'];

        if (isset($result['address']['address']))
            $this->data['madresse'] = ucwords(strtolower($result['address']['address']));

        if (isset($result['address']['postal_code']))
            $this->data['cp'] = $result['address']['postal_code'];
        if (isset($result['address']['city']))
            $this->data['ville'] = ucwords(strtolower($result['address']['city']));
        if (isset($result['address']['country']))
            $this->data['pays'] = $result['address']['country'];

        $this->data['msexe'] = ($result['civility'] == 'M.') ? "M" : "F";
        //$this->data['m25ans'] = ($result['date_of_birth'] == 'M.') ? 1 : 0;

        return load_last_view('membre/formView', $this->data, false);
    }

    /**
     * Associe un numéro de licence avec un pilote
     * @param unknown $mlogin
     * @param unknown $licence_number
     */
    function associe_licence($licence_number, $image) {

        // Verifie que le numéro n'est pas déjà affecté

        // va chercher la liste des membres qui aurait déjà ce numéro de licence
        if (false) {
            // la liste est non vide

            // message = Ce numéro de licence est déjà affecté aux membres X, Y et Z
            // Corrigez la situation en éditant les fiches pilotes manuellement
            return;
        }

        $data['title'] = "Association d'un numéro de licence avec un membre";
        $data['licence_number'] = $licence_number;
        $data['image'] = urldecode($image);
        $data['selector'] = $this->membres_model->selector(array('licfed' => NULL));

        return load_last_view("membre/associe", $data, $this->unit_test);
    }

    /**
     * Affecte le numéro de licence d'un membre
     * @param unknown $licence_number
     * @param unknown $mlogin
     */
    function associe($licence_number) {
        $mlogin = $this->input->post('mlogin');

        // echo "associe($licence_number, $mlogin) " . br();
        $this->gvv_model->update(
            'mlogin',
            array('licfed' => $licence_number),
            $mlogin
        );

        redirect("FFVV/licences");
    }

    /**
     * Supprime la photo d'un membre
     * @param string $mlogin Login du membre
     */
    function delete_photo($mlogin) {
        // Modification de données : POST seulement (un simple lien ne doit pas supprimer).
        if ($this->input->server('REQUEST_METHOD') !== 'POST') {
            $this->session->set_flashdata('error', $this->lang->line('membre_photo_delete_use_button'));
            redirect('membre/edit/' . rawurlencode($mlogin));
            return;
        }

        $mlogin = urldecode($mlogin);
        $membre = $this->gvv_model->get_by_id('mlogin', $mlogin);
        if (empty($membre)) {
            $this->session->set_flashdata('error', $mlogin . ' ' . $this->lang->line('membre_error_unknow'));
            redirect('membre/page');
            return;
        }
        $this->_delete_photo_files($membre['photo']);

        // Met à jour la base de données pour supprimer la référence à la photo
        $this->gvv_model->update(
            'mlogin',
            array('photo' => NULL),
            $mlogin
        );

        $this->session->set_flashdata('success', $this->lang->line('membre_photo_deleted'));
        // Redirige vers la page du membre
        redirect('membre/edit/' . rawurlencode($mlogin));
    }


    /**
     * Override delete to handle validation errors from model
     *
     * Le rôle est contrôlé ici et pas seulement dans le constructeur : le
     * bouton Supprimer du formulaire arrive par formValidation().
     */
    function delete($id) {
        $this->require_roles(['club-admin']);
        $this->lang->load('membres');
        
        // Call pre_delete hook
        $this->pre_delete($id);
        
        // Try to delete - model will return FALSE if blocked by references
        $result = $this->gvv_model->delete(array(
            $this->kid => $id
        ));
        
        // Check if deletion was successful
        if ($result === TRUE) {
            // Set success message
            $this->session->set_flashdata('success', $this->lang->line('membre_delete_success'));
        }
        // If deletion failed, error message is already set by the model
        // Don't override it!
        
        // Return to list page
        $this->pop_return_url();
        redirect($this->controller . "/page");
    }


    /**
     * Rename member login (mlogin) - correction des données du club :
     * développeurs en instance, administrateur du club hébergé (EF16)
     * Handles 3-step workflow: selection -> preview -> confirmation
     */
    public function renommer() {
        if (!peut_corriger_donnees_club()) {
            show_error('Accès réservé aux personnes autorisées à corriger les données du club.', 403);
            return;
        }

        $this->load->model('membres_model');
        $this->lang->load('gvv');

        // Step 1: Display selection form (GET)
        if ($this->input->server('REQUEST_METHOD') === 'GET') {
            $data['title'] = 'Renommer un utilisateur';
            $data['membres_selector'] = $this->membres_model->get_users_selector();

            $this->load->view('bs_header', $data);
            $this->load->view('bs_menu', $data);
            $this->load->view('bs_banner', $data);
            $this->load->view('membre/renommer_form', $data);
            $this->load->view('bs_footer');
            return;
        }

        // Step 2 or 3: POST handling
        $step = $this->input->post('step');

        if ($step === 'preview') {
            // Step 2: Preview impact
            $old_mlogin = $this->input->post('old_mlogin');
            $new_mlogin = trim($this->input->post('new_mlogin'));

            // Validate inputs
            if (empty($old_mlogin) || empty($new_mlogin)) {
                $this->session->set_flashdata('error', 'Veuillez sélectionner un membre et saisir un nouvel identifiant.');
                redirect('membre/renommer');
                return;
            }

            // Validate new mlogin format and uniqueness
            $validation = $this->membres_model->validate_new_mlogin($new_mlogin, $old_mlogin);
            if (!$validation['valid']) {
                $this->session->set_flashdata('error', implode('<br>', $validation['errors']));
                redirect('membre/renommer');
                return;
            }

            // Generate preview
            $preview = $this->membres_model->preview_rename($old_mlogin, $new_mlogin);
            
            if (isset($preview['error'])) {
                $this->session->set_flashdata('error', $preview['error']);
                redirect('membre/renommer');
                return;
            }

            // Display preview
            $data['title'] = 'Prévisualisation du renommage d\'utilisateur';
            $data['preview'] = $preview;

            $this->load->view('bs_header', $data);
            $this->load->view('bs_menu', $data);
            $this->load->view('bs_banner', $data);
            $this->load->view('membre/renommer_preview', $data);
            $this->load->view('bs_footer');
            return;
        }

        if ($step === 'execute') {
            // Step 3: Execute rename
            $old_mlogin = $this->input->post('old_mlogin');
            $new_mlogin = trim($this->input->post('new_mlogin'));

            // Validate inputs again (security)
            if (empty($old_mlogin) || empty($new_mlogin)) {
                $this->session->set_flashdata('error', 'Données invalides.');
                redirect('membre/renommer');
                return;
            }

            // Validate new mlogin again (security)
            $validation = $this->membres_model->validate_new_mlogin($new_mlogin, $old_mlogin);
            if (!$validation['valid']) {
                $this->session->set_flashdata('error', implode('<br>', $validation['errors']));
                redirect('membre/renommer');
                return;
            }

            // Execute atomic rename
            $performed_by = $this->dx_auth->get_username();
            $result = $this->membres_model->execute_rename($old_mlogin, $new_mlogin, $performed_by);

            // Display result
            $data['title'] = 'Résultat du renommage d\'utilisateur';
            $data['result'] = $result;
            $data['old_mlogin'] = $old_mlogin;
            $data['new_mlogin'] = $new_mlogin;
            $data['performed_by'] = $performed_by;
            
            // Set flash message
            if ($result['success']) {
                $this->session->set_flashdata('success', $result['message']);
            } else {
                $this->session->set_flashdata('error', $result['message']);
            }

            $this->load->view('bs_header', $data);
            $this->load->view('bs_menu', $data);
            $this->load->view('bs_banner', $data);
            $this->load->view('membre/renommer_result', $data);
            $this->load->view('bs_footer');
            return;
        }

        // Invalid step
        show_error('Étape invalide.', 400);
    }

    /**
     * Synchronise les noms des comptes 411 avec les membres anonymisés
     * Corrige les incohérences après anonymisation
     * Les comptes sont rattachés aux membres par comptes.pilote
     */
    public function sync_accounts() {
        // SÉCURITÉ CRITIQUE: Fonction uniquement disponible en mode développement
        if (ENVIRONMENT !== 'development') {
            $data['msg'] = "Les fonctions d'anonymisation ne sont disponibles qu'en mode développement.";
            load_last_view('error', $data);
            return;
        }

        if (!$this->user_has_role('ca')) {
            $this->_deny_access();
            return;
        }

        $this->load->model('comptes_model');
        
        // Comptes 411 qui référencent des membres (comptes.pilote → membres.mlogin)
        $this->db->select('m.mlogin, m.mnom, m.mprenom, c.id as compte_id, c.codec');
        $this->db->from('comptes c');
        $this->db->join('membres m', 'c.pilote = m.mlogin', 'inner');
        $this->db->where('c.codec LIKE', '411%');
        $this->db->where('c.pilote IS NOT NULL');
        $this->db->where('c.pilote !=', '');
        $query2 = $this->db->get();
        $results2 = $query2->result_array();
        
        $count_updated = 0;
        $compte_updates = array(); // Pour éviter les doublons
        
        foreach ($results2 as $row) {
            $compte_id = $row['compte_id'];
            $nouveau_nom = $row['mnom'] . ' ' . $row['mprenom'];
            $nouvelle_desc = 'Compte client ' . $row['mnom'] . ' ' . $row['mprenom'];
            
            if (!isset($compte_updates[$compte_id])) {
                $data_update_compte = array(
                    'id' => $compte_id,
                    'nom' => $nouveau_nom,
                    'desc' => $nouvelle_desc
                );
                
                $this->comptes_model->update('id', $data_update_compte);
                $compte_updates[$compte_id] = $nouveau_nom;
                $count_updated++;
            }
        }
        
        // Message de succès
        $data['title'] = "Synchronisation réussie";
        $data['text'] = "$count_updated comptes 411 ont été synchronisés avec les noms des membres anonymisés.";
        load_last_view('message', $data);
    }

    function not_numeric_only($str) {
        if (ctype_digit($str)) {
            $this->form_validation->set_message('not_numeric_only', $this->lang->line('mlogin_not_numeric'));
            return FALSE;
        }
        return TRUE;
    }

    function email_unique($email) {
        if (empty($email)) {
            return TRUE;
        }
        $mlogin = $this->input->post('mlogin');
        $count = $this->db->where('memail', $email)->where('mlogin !=', $mlogin)->count_all_results('membres');
        if ($count > 0) {
            $this->form_validation->set_message('email_unique', $this->lang->line('membre_email_already_used'));
            return FALSE;
        }
        return TRUE;
    }

}
