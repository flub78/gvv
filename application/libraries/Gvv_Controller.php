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
 * @filesource vols_avion.php
 * @package controllers
 *
 * Contrôleur générique
 */

if (!class_exists('MY_Controller')) {
    require_once(APPPATH . 'core/MY_Controller.php');
}

/**
 * Le controleur GVV parent de la plupart des controleurs fournit les services
 * suivant:
 * - fonctions page, edit, create
 * - verification des droits d'accés
 * - une vue page et une vue forumlaire
 * - un modèle de référence
 */
class Gvv_Controller extends MY_Controller {
    protected $controller;
    protected $model;
    protected $kid;
    protected $modification_level;
    protected $view_level;
    public $table_view;
    protected $form_view;
    protected $unit_test = FALSE;

    // régles de validation
    protected $fields = array();

    // Données transmises au formulaire
    protected $data = array();

    // La suppression n'accepte que POST (voir MY_Controller)
    protected $post_only_methods = array('delete');

    /**
     * URL du tableau de bord parent (ex: 'welcome/section/flights').
     * Si défini, active le bouton de retour automatique dans bs_banner.
     */
    protected $back_dashboard = null;

    /**
     * Constructeur
     */
    function __construct() {
        $model_name = $this->model;

        parent::__construct();

        date_default_timezone_set("Europe/Paris");

        $current_url = current_url();
        $this->session->set_userdata('requested_url', $current_url);

        gvv_debug("URL: " . $current_url);

        $current_method = $this->router->fetch_method();
        $is_public = isset($this->public_methods)
            && in_array($current_method, $this->public_methods, true);

        if (!$is_public) {
            $this->dx_auth->check_login();
        }

        $this->lang->load('gvv');

        $this->load->helper('date');
        $this->load->helper('validation');

        $this->table_view = $this->controller . "/tableView";
        $this->form_view = $this->controller . "/formView";
        $this->popup_view = $this->controller . "/popupView";

        // remplit les selecteurs depuis la base
        $this->load->model($model_name, 'gvv_model');
        $this->kid = $this->gvv_model->primary_key();

        if (! $this->session->userdata('year')) {
            $this->session->set_userdata('year', date('Y'));
        }
        if (! $this->session->userdata('per_page')) {
            $this->session->set_userdata('per_page', PER_PAGE);
        }
        if (! $this->session->userdata('licence_type')) {
            $this->session->set_userdata('licence_type', 0);
        }
        // On a besoin du clotures_model pour connaitre les dates de gel
        $this->load->model('clotures_model');

        // Bouton de retour vers le tableau de bord parent
        if ($this->back_dashboard) {
            $this->set_nav_back($this->back_dashboard);
        }
    }

    /**
     * Injecte les variables nav_back_url / nav_back_label dans toutes les vues
     * suivantes, permettant à bs_banner.php d'afficher le bouton de retour.
     *
     * @param string $url       URL relative CI (ex: 'welcome/section/flights')
     * @param string $label_key Clé de langue dans tableaux_de_bord (défaut: db_btn_retour)
     */
    protected function set_nav_back($url, $label_key = 'db_btn_retour') {
        $this->lang->load('tableaux_de_bord');
        // Pour les retours vers un tableau de bord de section, utiliser la session si disponible
        if (strpos($url, 'welcome/section/') !== false) {
            $session_url = $this->session->userdata('nav_from_url');
            if ($session_url) {
                $label = $this->session->userdata('nav_from_label') ?: ($this->lang->line($label_key) ?: 'Retour');
                $this->load->vars(['nav_back_url' => $session_url, 'nav_back_label' => $label]);
                return;
            }
        }
        $label = $this->lang->line($label_key);
        if (!$label) $label = 'Retour';
        $this->load->vars(['nav_back_url' => $url, 'nav_back_label' => $label]);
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
        $this->data['has_modification_rights'] = $this->has_modification_rights();
    }

    /**
     * Returns whether the current user can modify data for this controller.
     *
     * In new authorization mode, checks can be scoped to an explicit section.
     * This keeps section-scoped roles working outside the current session
     * context when a controller handles cross-section routes.
     *
     * modification_level : un rôle, ou un tableau si plusieurs conviennent.
     *
     * @param int|null $section_id Optional section context override
     * @return bool
     */
    protected function has_modification_rights($section_id = NULL)
    {
        if (!isset($this->modification_level) || $this->modification_level === '') {
            return TRUE;
        }

        if ($this->dx_auth->is_admin()) {
            return TRUE;
        }

        return $this->allow_roles((array) $this->modification_level, $section_id);
    }

    /**
     * Ensure current user has modification rights for this controller.
     *
     * Uses controller-level modification_level when defined. Visualisation mode
     * is exempt because it is read-only.
     *
     * @param string $action CREATION | MODIFICATION | VISUALISATION
     * @return bool
     */
    protected function ensure_modification_rights($action = MODIFICATION)
    {
        if ($action == VISUALISATION) {
            return TRUE;
        }

        if ($this->has_modification_rights()) {
            return TRUE;
        }

        $this->dx_auth->deny_access();
        return FALSE;
    }

    /**
     * Droit d'enregistrer le formulaire générique (create / formValidation).
     *
     * Par défaut, la création et la modification exigent modification_level,
     * comme edit() et delete(). Un contrôleur qui ouvre l'écriture à d'autres
     * rôles (saisie de ses propres vols, gestionnaires d'une table...) redéfinit
     * cette méthode en reprenant les règles de ses propres create() et edit().
     *
     * @param int $action CREATION | MODIFICATION | VISUALISATION
     * @return bool
     */
    protected function can_submit_form($action)
    {
        if ($action != CREATION && $action != MODIFICATION) {
            return TRUE;
        }
        return $this->has_modification_rights();
    }

    /**
     * Refuse l'ouverture ou l'enregistrement d'un formulaire sans droit
     * d'écriture : l'utilisateur est redirigé vers la page d'accès refusé.
     *
     * @param int $action CREATION | MODIFICATION | VISUALISATION
     * @return bool TRUE si l'écriture est autorisée
     */
    protected function ensure_can_submit_form($action)
    {
        if ($this->can_submit_form($action)) {
            return TRUE;
        }
        log_message('info', "GVV: écriture refusée sur {$this->controller} (action $action) pour "
            . $this->dx_auth->get_username());
        $this->dx_auth->deny_access();
        return FALSE;
    }

    /**
     * Identifiant de l'enregistrement visé par un formulaire de modification,
     * déterminé comme formValidation() le fait pour la mise à jour.
     *
     * @return mixed
     */
    protected function submitted_record_id()
    {
        $id = $this->input->post('original_' . $this->kid);
        if (!$id) {
            $id = $this->session->userdata('initial_id');
        }
        return $id;
    }

    /**
     * Retrieve raw POST value for a field (bypasses global XSS filtering)
     *
     * @param string $field
     * @return string|null
     */
    protected function raw_post_value($field) {
        $raw = '';
        if (isset($this->input->raw_input_stream)) {
            $raw = $this->input->raw_input_stream;
        }
        if ($raw === '') {
            $raw = file_get_contents('php://input');
        }
        if (!empty($raw)) {
            $raw_post = array();
            parse_str($raw, $raw_post);
            if (isset($raw_post[$field])) {
                return $raw_post[$field];
            }
        }
        return $this->input->post($field, false);
    }

    /**
     * Affiche le formulaire de création
     */
    function create() {
        if (func_num_args() > 0) {
            $no_view_loading = func_get_arg(0);
        }

        if (!$this->ensure_can_submit_form(CREATION)) {
            return;
        }

        // Méthode basée sur les méta-données
        $table = $this->gvv_model->table();
        $this->data = $this->gvvmetadata->defaults_list($table);

        // Pré-remplissage générique depuis les paramètres de requête (Lot 12 —
        // export d'une réponse de formulaire vers un formulaire de création GVV) :
        // ne surcharge que les colonnes déjà connues de la table, jamais de
        // nouvelle clé — un create() appelé sans paramètre reste inchangé.
        foreach ((array) $this->input->get() as $key => $value) {
            if (array_key_exists($key, $this->data) && !is_array($value)) {
                $this->data[$key] = $value;
            }
        }

        $this->form_static_element(CREATION);

        // Bouton retour → liste
        if ($this->back_dashboard) {
            $this->set_nav_back($this->controller . '/page', 'db_btn_retour_liste');
        }

        if (! isset($no_view_loading)) {
            return load_last_view($this->form_view, $this->data, $this->unit_test);
        } else {
            return "";
        }
    }

    /**
     * Supprime un élèment
     */
    function delete($id) {
        if (!$this->ensure_modification_rights(MODIFICATION)) {
            return;
        }

        // détruit en base
        $this->pre_delete($id);
        $this->gvv_model->delete(array(
            $this->kid => $id
        ));

        // réaffiche la liste (serait sympa de réafficher la même page)
        $this->pop_return_url();
        redirect($this->controller . "/page");
    }

    /**
     * Affiche le formulaire de modification
     *
     * @param $id de
     *            l'élément à modifier
     * @param $load_view =
     *            TRUE si il faut afficher la vue
     * @param $action CREATION
     *            | MODIFICATION | VISUALISATION
     */
    function edit($id = "", $load_view = TRUE, $action = MODIFICATION) {
        if (!$this->ensure_modification_rights($action)) {
            return;
        }

        // charge les données
        $this->data = $this->gvv_model->get_by_id($this->kid, $id);

        // TODO le faire aussi en production
        // Cela améliorera la qualité du code de signaler tous les tentatives d'accès à des données inconnues
        // Cependant il faut être sur que les exceptions sont traitées partout
        if (ENVIRONMENT == 'development') {
            if (count($this->data) < 1) {
                throw new Exception("$id not found");
            }
        }
        $this->form_static_element($action);

        // Store the original ID for the form (for updates)
        $this->data['original_' . $this->kid] = $id;
        $this->data[$this->kid] = $id;
        $this->data['kid'] = $this->kid;

        // Bouton retour → liste
        if ($this->back_dashboard) {
            $this->set_nav_back($this->controller . '/page', 'db_btn_retour_liste');
        }

        if ($load_view) {
            return load_last_view($this->form_view, $this->data, $this->unit_test);
        }
    }

    /**
     * Vérifie que l'élément n'existe pas déjà en base de données
     *
     * @param unknown_type $id
     */
    // TODO a renomer en do_not_exist
    function check_uniq($id) {
        if ($id == "")
            return TRUE;

        if ($this->gvv_model->count(array(
            $this->kid => $id
        )) > 0) {
            $this->form_validation->set_message('check_uniq', $this->lang->line("check_uniq"));
            return FALSE;
        } else {
            return $id;
        }
    }

    /**
     * Validation des dates postérieures à la date de gel
     *
     * En mode RAN (Retrospective Adjustment Nullification), le contrôle de date de gel
     * est désactivé pour les administrateurs afin de permettre la saisie d'écritures
     * rétrospectives en 2024.
     */
    function valid_activity_date($date) {

        // Special date validation under watir
        if ($this->config->item('watir')) {
            gvv_debug("watir date format = " . $date);
            if (preg_match('/(\d{2,2})(\d{2,2})(\d{4,4})/', $date, $matches)) {
                $day = $matches[1];
                $month = $matches[2];
                $year = $matches[3];
                // force the date
                $date = $day . '/' . $month . '/' . $year;
            }
        }

        // check that it is a regular date
        if (! $this->valid_date($date)) {
            gvv_debug("non valide date " . $date);
            return false;
        }

        // Mode RAN: désactiver le contrôle de date de gel pour les admins
        $this->config->load('program');
        $ran_mode_enabled = $this->config->item('ran_mode_enabled') && $this->user_has_role('club-admin');

        if ($ran_mode_enabled) {
            gvv_debug("Mode RAN actif: contrôle de date de gel désactivé pour admin");
            return true;
        }

        $date_gel = $this->clotures_model->freeze_date(true);
        $this->form_validation->set_message('valid_activity_date', "Date antérieure ou égale au " . $date_gel);

        if (preg_match('/(\d+)\/(\d+)\/(\d+)/', $date, $matches)) {
            $day = $matches[1];
            $month = $matches[2];
            $year = $matches[3];

            $time = mktime(0, 0, 0, $month, $day, $year);

            if (preg_match('/(\d+)\/(\d+)\/(\d+)/', $date_gel, $matches)) {
                $day = $matches[1];
                $month = $matches[2];
                $year = $matches[3];
                $freeze_time = mktime(0, 0, 0, $month, $day, $year);
                return $time > $freeze_time;
            }
        } else {
            return FALSE;
        }
        return TRUE;
    }

    /**
     * Validation de la date
     *
     * Tout le boulot est fait dans le helper, mais je n'arrive pas à réferencer autre chose que des
     * fonctions locales dans les règles de validation.
     *
     * @param string $date
     * @return boolean
     */
    function valid_date($date) {
        if ($date == '')
            return '';
        $this->form_validation->set_message('valid_date', $this->lang->line("valid_activity_date"));

        if (preg_match('/(\d+)\/(\d+)\/(\d+)/', $date, $matches)) {
            $day = $matches[1];
            $month = $matches[2];
            $year = $matches[3];
            // echo "day=$day, month=$month, year=$year" . br();
            if (! checkdate($month, $day, $year)) {
                return FALSE;
            }
        } else {
            return FALSE;
        }

        if ($res = mysql_date($date)) {
            // do not return a modified date or the field will not be repopulated correctly
            return TRUE;
        } else {
            return FALSE;
        }
    }

    /**
     * Cette fonction accepte la virgule ou le point comme séparateur decimal
     */
    function valid_numeric($str) {
        if ($str == "") return TRUE;
        
        // At this point, decimal fields should already be cleaned by formValidation
        // We just need to verify the value is numeric
        return is_numeric($str);
    }

    /**
     * Validation des heures
     *
     * Tout le boulot est fait dans le helper, mais je n'arrive pas à réferencer autre chose que des
     * fonctions locales dans les règles de validation.
     *
     * @param unknown_type $time
     * @return boolean
     */
    function valid_time($time) {
        if ($res = mysql_time($time)) {
            return $res;
        } else {
            $this->form_validation->set_message('valid_time', $this->lang->line("valid_minute_time"));
            return FALSE;
        }
    }

    /**
     *
     * Validation des temps en minute
     *
     * @param unknown_type $time
     */
    function valid_minute_time($time) {
        $res = mysql_minutes($time);
        if ($res < 0) {
            $this->form_validation->set_message('valid_minute_time', $this->lang->line("valid_minute_time"));
            return FALSE;
        }
        if (!$res) {
            $this->form_validation->set_message('valid_minute_time', $this->lang->line("valid_minute_time"));
            return FALSE;
        }
        return $res;
    }

    /**
     *
     * Validation des requêtes sql
     *
     * @param unknown_type $sql
     */
    function safe_sql($sql) {
        if (preg_match('/drop/', $sql) || preg_match('/delete/', $sql)) {
            $this->form_validation->set_message('safe_sql', $this->lang->line("safe_sql"));
            gvv_debug("safe_sql unsafe $sql");
            return FALSE;
        }

        if (preg_match('/update/', $sql)) {
            $this->form_validation->set_message('safe_sql', $this->lang->line("safe_sql_update"));
            gvv_debug("safe_sql unsafe $sql");
            return FALSE;
        }

        if (! preg_match('/select/', $sql)) {
            $this->form_validation->set_message('safe_sql', $this->lang->line("safe_sql_select"));
            gvv_debug("safe_sql unsafe $sql");
            return FALSE;
        }
        return $sql;
    }

    /**
     * Validation des checkboxes
     *
     * @param $value checkbox
     *            field
     * @return 0 ou 1
     */
    function valid_checkbox($value) {
        if ($value == '')
            return 0;
        if ($value != 0)
            return 1;
        return 0;
    }

    /**
     * Destination après validation sans erreurs
     */
    function validationOkPage($processed_data, $button) {
        if ($button == $this->lang->line("gvv_button_create_and_continue")) {
            // Display the form again
            redirect($this->controller . "/create");
            return;
        }

        $this->pop_return_url();
    }

    /**
     * Transforme les données brutes en base en données compatibles avec le format de base de données
     * Default implementation returns the data attribute
     *
     * @param $action CREATION
     *            | MODIFICATION | VISUALISATION
     */
    function form2database($action = '') {
        $processed_data = array();
        if (isset($this->rules)) {
            // Méthode basée sur les méta-données
            $table = $this->gvv_model->table();
            // A la création, la clé auto-incrémentée ne doit pas être envoyée en base
            // (le champ caché du formulaire est vide et ferait échouer l'INSERT en mode strict)
            $fields_list = $this->gvvmetadata->fields_list($table, $action == CREATION);
            foreach ($fields_list as $field) {
                if (!isset($_POST[$field])) {
                    // No form widget for this DB column (e.g. an internal/computed
                    // field with no metadata entry, such as vols_decouverte.pdf_path):
                    // leave it untouched. $this->input->post() would return FALSE for
                    // a missing key, which CodeIgniter's DB escaping casts to 0,
                    // silently clobbering the column on every edit of the record.
                    continue;
                }
                $value = $this->input->post($field);
                if ($table === 'preparation_cards' && $field === 'html_fragment') {
                    $value = $this->raw_post_value($field);
                }
                $processed_data[$field] = $this->gvvmetadata->post2database($table, $field, $value);
            }

            if (in_array('club', $fields_list)) {
                $section_id = $this->gvv_model->section_id();
                $processed_data['club'] = $section_id;
            }
        }
        return $processed_data;
    }

    /**
     * Hook activé après la création d'un élément
     * Ce mécanisme permet de laisser le contrôleur parent faire la majeur
     * partie de boulot mais également de réaliser des traitements spécifiques
     * dans les enfants.
     *
     * @param $data enregistrement
     *            crée
     */
    function post_create($data = array()) {
        gvv_debug($this->controller . " creation " . var_export($data, true));
    }

    /**
     * Hook activé avant la destruction
     *
     * @param $id clé
     *            de l'élément à détruire
     */
    function pre_delete($id) {
        gvv_debug($this->controller . " delete $id");
    }

    /**
     * Hook activé après la mise à jour
     *
     * @param $data enregistrement
     *            modifié
     */
    function post_update($data = array()) {
        gvv_debug($this->controller . " post modification " . var_export($data, true));
    }

    /**
     * Hook activé avant la mise à jour
     */
    function pre_update($id, &$data = array()) {
        gvv_debug($this->controller . " pre modification $id " . var_export($data, true));
    }

    /**
     * Message d'erreur d'une violation d'unicité (erreur MySQL 1062).
     *
     * Le message MySQL donne la valeur refusée et l'index (parse_duplicate_entry()) ;
     * les colonnes de l'index sont lues dans le schéma pour afficher le libellé du
     * ou des champs concernés. Si le message n'a pas la forme attendue, le message
     * générique est utilisé.
     *
     * @param string $mysql_message message de _error_message()
     * @return string message HTML-safe
     */
    protected function duplicate_entry_message($mysql_message) {
        $table = $this->gvv_model->table();
        $generic = $this->lang->line("gvv_error_duplicate_entry") . " (table: " . $table . ")";

        $this->load->helper('validation');
        $duplicate = parse_duplicate_entry($mysql_message);
        if (!$duplicate) {
            return $generic;
        }
        $value = $duplicate['value'];

        $index = $this->db->query("SHOW INDEX FROM `" . $table . "` WHERE Key_name = " . $this->db->escape($duplicate['key']));
        $labels = array();
        foreach ($index ? $index->result_array() : array() as $row) {
            $label = trim(strip_tags($this->gvvmetadata->field_long_name($table, $row['Column_name'])));
            $labels[] = rtrim($label, " *");
        }
        if (!$labels) {
            return $generic;
        }

        $value_txt = ($value === '') ? $this->lang->line("gvv_error_duplicate_empty_value") : $value;
        $line = (count($labels) > 1) ? "gvv_error_duplicate_fields" : "gvv_error_duplicate_field";
        return sprintf($this->lang->line($line),
            htmlspecialchars(implode(', ', $labels)), htmlspecialchars($value_txt), $table);
    }

    /**
     * Validation du formulaire d'édition
     *
     * @param $action CREATION
     *            | MODIFICATION | VISUALISATION
     */
    public function formValidation($action, $return_on_success = false) {
        $button = $this->input->post('button');
        $numlign = $this->input->post('numlign');
        $button_photo = $this->input->post('button_photo');

        if ($button == $this->lang->line("gvv_button_show_list")) {
            $this->page();
            return;
        } else if ($button == $this->lang->line("gvv_button_cancel")) {
            $this->pop_return_url();
            return;
        } elseif ($button == $this->lang->line("gvv_button_delete")) {
            $id = $this->input->post($this->kid);
            $this->delete($id);
            return;
        }

        if (!$this->ensure_can_submit_form($action)) {
            return;
        }

        // Validates the form entries
        $this->form_validation->set_error_delimiters('<div class="error">', '</div>');
        // definit les règles de validation et charge les données
        // On ne doit avoir que les champs de la base dans data

        if (isset($this->rules)) {
            // echo "Méthode basée sur les méta-données" . br(); exit;

            $table = $this->gvv_model->table();
            $fields_list = $this->gvvmetadata->fields_list($table);
            
            // Pre-process decimal and email fields before validation
            $this->load->helper('validation');
            $this->load->helper('email');
            foreach ($fields_list as $field) {
                $field_type    = $this->gvvmetadata->field_type($table, $field);
                $field_subtype = $this->gvvmetadata->field_subtype($table, $field);
                $value = $this->input->post($field);

                if ($table === 'preparation_cards' && $field === 'html_fragment') {
                    $value = $this->raw_post_value($field);
                }

                // Clean currency input for decimal fields before validation
                if ($field_type == 'decimal' && $value !== '' && $value !== null) {
                    $cleaned_value = clean_currency_input($value);
                    $_POST[$field] = $cleaned_value;
                    $this->data[$field] = $cleaned_value;
                } elseif ($field_subtype == 'email' && $value !== '' && $value !== null) {
                    // Strip "Name <email>" format: keep only the bare address
                    $cleaned_value = extract_email($value);
                    $_POST[$field] = $cleaned_value;
                    $this->data[$field] = $cleaned_value;
                } else {
                    $this->data[$field] = $value;
                }
            }

            // La section (club) n'est pas saisie : form2database() la prend
            // dans la section active. Seules les règles du contrôleur s'y
            // appliquent, pas celles que les méta-données déduisent du type
            // de la colonne (obligatoire si elle n'accepte pas NULL).
            $champs_saisis = array_values(array_diff($fields_list, array('club')));
            $this->gvvmetadata->set_rules($table, $champs_saisis, $this->rules, $action);
            if (in_array('club', $fields_list) && !empty($this->rules['club'])) {
                $this->form_validation->set_rules('club',
                    $this->gvvmetadata->field_name($table, 'club'),
                    $this->rules['club']);
            }
        }

        if ($this->form_validation->run($this)) {
            try {
                // get the processed data. It must not be done before because all the
                // processing is done by the run method.
                $processed_data = $this->form2database($action);
                if ($action == CREATION) {
                    # var_dump($processed_data); exit();
                    try {
                        $id = $this->gvv_model->create($processed_data);
                        $code = $this->db->_error_number();
                        if (!$id && $code) {
                            $msg = $this->db->_error_message();

                            if ($code == 1062) {
                                $msg = $this->duplicate_entry_message($msg);
                            } elseif ($code == 1451) {
                                $msg = "Erreur:" . $msg . $this->lang->line("gvv_error_foreign_key_constraint");
                            } else {
                                $msg = "Erreur: $code "  . $msg .$this->lang->line("gvv_error_create_record");
                            }
                            $this->data['message'] = '<div class="text-danger">' . $msg . '</div>';

                            $this->form_static_element($action);
                            load_last_view($this->form_view, $this->data);
                            return;
                        }
                    } catch (Exception $e) {
                        $msg = $e->getMessage();
                        $this->data['message'] = '<div class="text-danger">' . $msg . '</div>';
                        throw $e;
                    }
                    // only replace autoincremented id (not when PK was already provided, e.g. membres.mlogin)
                    if ($id && empty($processed_data[$this->kid])) {
                        gvv_debug("autoincremented id=$id, key=" . $this->kid);
                        $processed_data[$this->kid] = $id;
                        gvv_debug("processed_data = " . var_export($processed_data, true));
                    } else {
                        $msg = "No ID returned by create()\n ";
                        $this->data['message'] = '<div class="text-danger">' . $msg . '</div>';
                        $this->session->set_flashdata('popup', $msg);
                    }
                    $this->post_create($processed_data);
                    $create_txt = $this->lang->line("gvv_button_create");
                    $upload_txt = $this->lang->line("gvv_button_upload");
                    if (($button != $create_txt) && ($button_photo != $upload_txt) && $table != 'achats' && $table != 'volsp' && $table != 'volsa') {
                        gvv_debug("dialog? \$button=$button");
                        gvv_debug("dialog? \$create_text=$create_txt");
                        gvv_debug("dialog? \$button_photo=$button_photo");
                        gvv_debug("dialog? \$upload_text=$upload_txt");
                        gvv_debug("dialog? \$table=$table");


                        $image = $this->gvv_model->image($id);
                        $msg = $image . ' ' . $this->lang->line("gvv_succesful_creation");
                        $this->data['message'] = '<div class="text-success">' . $msg . '</div>';
                        // $this->session->set_flashdata('popup', $msg);
                        // Display the form again
                        $this->form_static_element($action);
                        load_last_view($this->form_view, $this->data);
                        return;
                    }
                } elseif ($action == MODIFICATION) {

                    // Get the original ID from POST data instead of session
                    $initial_id = $this->input->post('original_' . $this->kid);
                    if (!$initial_id) {
                        // Fallback to session for backward compatibility, but this shouldn't happen
                        $initial_id = $this->session->userdata('initial_id');
                        gvv_debug("Warning: Using session fallback for initial_id. This indicates a form without original_id field.");
                    }

                    $this->pre_update($this->kid, $processed_data);
                    $this->gvv_model->update($this->kid, $processed_data, $initial_id);

                    // Check for MySQL errors (similar to CREATE handling)
                    $code = $this->db->_error_number();
                    if ($code) {
                        $msg = $this->db->_error_message();

                        if ($code == 1062) {
                            $msg = $this->duplicate_entry_message($msg);
                        } elseif ($code == 1451 || $code == 1452) {
                            // 1451: Cannot delete or update a parent row
                            // 1452: Cannot add or update a child row (FK constraint)
                            $msg = "Erreur: " . $msg . " " . $this->lang->line("gvv_error_foreign_key_constraint");
                        } else {
                            $msg = "Erreur: $code " . $msg;
                        }

                        $this->data['message'] = '<div class="text-danger">' . $msg . '</div>';
                        $this->form_static_element($action);
                        load_last_view($this->form_view, $this->data);
                        return;
                    }

                    $this->post_update($processed_data);
                    if ($return_on_success)
                        return;
                    $this->pop_return_url();

                    return;
                }
                if ($return_on_success)
                    return;

                if ($button == $this->lang->line('gvv_button_logs_submitbutton')) {

                    $this->data['vol_ok'] = $msg;
                    $this->data['numligne'] = $numlign;
                    $this->load->view($this->popup_view, $this->data);
                } else {
                    $this->validationOkPage($processed_data, $button);
                }

                return;
            } catch (Exception $e) {
                $msg = $e->getMessage();
                $data = array();
                $data['title'] = 'Erreur';
                $data['text'] = $msg;
                // load_last_view('message', $data);
                $this->data['message'] = '<div class="text-danger">' . $msg . '</div>';
            }
        } else {
            // validation failed

            gvv_debug("form validation failed " . var_export(validation_errors(), true));
        }

        // Display the form again
        if ($button == $this->lang->line("gvv_button_logs_submitbutton"))
            load_last_view($this->popup_view, $this->data);
        else {
            $this->form_static_element($action);
            // $this->load->view($this->form_view, $this->data);
            load_last_view($this->form_view, $this->data);
        }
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
        $this->push_return_url("GVV controller page");
        // retourne le tableau de valeurs mais pas les boutons edit, delete
        $this->data['select_result'] = $this->gvv_model->select_page(PER_PAGE, $premier, $selection);

        $this->data['kid'] = $this->kid;
        $this->data['controller'] = $this->controller;
        $this->data['count'] = $this->gvv_model->count();
        $this->data['premier'] = $premier;
        $this->data['message'] = $message;
        $this->data['has_modification_rights'] = $this->has_modification_rights();

        return load_last_view($this->table_view, $this->data, $this->unit_test);
    }

    /**
     * Defaut
     */
    function index() {
        $this->page();
    }


    /**
     * store the URL to return back with pop_return_url
     */
    // push_return_url, pop_return_url, validate_return_url, clean_old_url_stack
    // are inherited from MY_Controller (application/core/MY_Controller.php)

    /**
     * Enable ou disable a set of filter variables
     *
     * @param
     *            filter_variables list of variables names
     */
    function active_filter($filter_variables) {
        $button = $this->input->post('button');

        // TODO remove 'Filtrer' when initernational support is completed
        if (($button == "Filtrer") || ($button == $this->lang->line("gvv_str_select"))) {

            // Enable filtering
            foreach ($filter_variables as $field) {
                $session[$field] = $this->input->post($field);
                // echo "$field => " . $this->data[$field] . br();
            }

            $session['filter_active'] = 1;
            $this->session->set_userdata($session);
            // var_dump($session);
        } else {
            // Disable filtering
            foreach ($filter_variables as $field) {
                $this->session->unset_userdata($field);
            }
        }
    }

    /**
     * Load a set of filter variables from the session
     *
     * @param
     *            filter_variables list of variables names
     */
    function load_filter($filter_variables) {
        foreach ($filter_variables as $field) {
            $this->data[$field] = $this->session->userdata($field);
            // echo "$field => " . $this->data[$field] . br();
        }
    }

    /**
     *
     * Selection d'une nouvelle annnée
     *
     * @param unknown_type $year
     */
    function new_year($year) {
        if ($year != "all") {
            $this->session->set_userdata('year', $year);
            $this->session->set_userdata('balance_date', "31/12/$year");
            $this->session->set_userdata('all_year', $year);
        } else {
            $this->session->unset_userdata('all_year');
        }
        $this->pop_return_url();
    }

    /**
     * Définit le nombre d'éléments sur une page d'affichage
     *
     * @param unknown_type $per_page
     */
    function set_per_page($per_page) {
        // echo "set_per_page $per_page" . br();
        $session['per_page'] = $per_page;
        $this->session->set_userdata($session);
        $this->pop_return_url();
    }

    /**
     * Validation callback to check that a section is selected
     *
     * @return boolean
     */
    public function section_selected() {
        $section = $this->gvv_model->section();

        $this->form_validation->set_message('section_selected', $this->lang->line("section_selected"));
        if ($section) {
            gvv_debug("validation callback check section selected OK");
            return TRUE;
        } else {
            gvv_debug("validation callback check section selected Error, no section selected");
            return FALSE;
        }
    }

    // ========================================================================
    // CODE-BASED PERMISSIONS HELPERS (v2.0 - Phase 7)
    // ========================================================================

    /**
     * Require specific roles for controller/action access (helper)
     *
     * Wrapper for Gvv_Authorization::require_roles(). Automatically loads
     * the authorization library if not already loaded.
     *
     * @param array|string $roles Role name(s) required
     * @param int $section_id Section ID (NULL for global, defaults to $this->section_id if exists)
     * @param bool $replace TRUE to replace previous requirements
     * @return bool TRUE if user has required role
     *
     * @example
     * // In controller constructor
     * $this->require_roles(['ca', 'bureau']);
     *
     * // In specific method with section
     * $this->require_roles('planchiste', $this->section_id);
     */
    protected function require_roles($roles, $section_id = NULL, $replace = TRUE)
    {
        // Load authorization library if not loaded
        if (!isset($this->gvv_authorization)) {
            $this->load->library('Gvv_Authorization');
        }

        // Use controller's section_id if available and not specified
        if ($section_id === NULL && isset($this->section_id)) {
            $section_id = $this->section_id;
        }

        return $this->gvv_authorization->require_roles($roles, $section_id, $replace);
    }

    /**
     * Allow additional roles for controller/action access (helper)
     *
     * Wrapper for Gvv_Authorization::allow_roles(). Adds additional allowed
     * roles without replacing base requirements.
     *
     * @param array|string $roles Role name(s) to allow additionally
     * @param int $section_id Section ID (NULL for global, defaults to $this->section_id if exists)
     * @return bool TRUE if user has any allowed role
     *
     * @example
     * // In specific method (add auto_planchiste to allowed roles)
     * if (!$this->allow_roles('auto_planchiste')) {
     *     show_error('Access denied');
     * }
     */
    protected function allow_roles($roles, $section_id = NULL)
    {
        // Load authorization library if not loaded
        if (!isset($this->gvv_authorization)) {
            $this->load->library('Gvv_Authorization');
        }

        // Use controller's section_id if available and not specified
        if ($section_id === NULL && isset($this->section_id)) {
            $section_id = $this->section_id;
        }

        return $this->gvv_authorization->allow_roles($roles, $section_id);
    }

    /**
     * Check if the current user has a given role.
     *
     * This method is public so it can be called from views_helper via $CI->user_has_role().
     *
     * @param string $role Role name to check
     * @return bool TRUE if user has the role
     */
    public function user_has_role($role)
    {
        // Admins bypass all role checks
        if ($this->dx_auth->is_admin()) {
            return true;
        }

        // Resolve section: explicit controller section_id first, then session section from model
        $section_id = NULL;
        if (isset($this->section_id)) {
            $section_id = $this->section_id;
        } elseif (isset($this->gvv_model) && method_exists($this->gvv_model, 'section_id')) {
            $section_id = $this->gvv_model->section_id();
        }
        // "Toutes les sections" stores 0 in session and model; normalize to NULL
        // so the authorization check spans all sections for menu visibility.
        if ((int)$section_id <= 0) {
            $section_id = NULL;
        }
        return $this->allow_roles([$role], $section_id);
    }

    /**
     * Check if user can edit/access a specific data row (helper)
     *
     * Wrapper for Gvv_Authorization::can_edit_row(). Checks row-level
     * security based on ownership or section membership.
     *
     * @param string $table_name Database table name
     * @param array $row_data Row data to check
     * @param string $access_type Type of access (view, edit, delete)
     * @param int $user_id User ID (NULL for current user)
     * @param int $section_id Section ID (NULL to use $this->section_id if available)
     * @return bool TRUE if user can access the row
     *
     * @example
     * // Check if user can edit flight
     * $vol = $this->vols_model->get($id);
     * if (!$this->can_edit_row('vols', $vol, 'edit')) {
     *     show_error('You can only edit your own flights');
     * }
     */
    protected function can_edit_row($table_name, $row_data, $access_type = 'edit', $user_id = NULL, $section_id = NULL)
    {
        // Load authorization library if not loaded
        if (!isset($this->gvv_authorization)) {
            $this->load->library('Gvv_Authorization');
        }

        // Use controller's section_id if available and not specified
        if ($section_id === NULL && isset($this->section_id)) {
            $section_id = $this->section_id;
        }

        return $this->gvv_authorization->can_edit_row($user_id, $table_name, $row_data, $section_id, $access_type);
    }

    /**
     * Sanitize filename for safe filesystem use
     * Removes/replaces problematic characters that can cause upload failures
     *
     * @param string $filename The filename to sanitize
     * @return string The sanitized filename
     */
    protected function sanitize_filename($filename) {
        if (empty($filename)) {
            return 'unknown_file';
        }

        // Remove or replace problematic characters
        $filename = trim($filename);
        
        // Replace common problematic characters
        $replacements = array(
            ' ' => '_',           // spaces
            '&' => '_and_',       // ampersand
            '+' => '_plus_',      // plus
            '#' => '_hash_',      // hash
            '%' => '_percent_',   // percent
            '?' => '_',           // question mark
            '!' => '_',           // exclamation
            '@' => '_at_',        // at symbol
            '*' => '_star_',      // asterisk
            '|' => '_',           // pipe
            '\\' => '_',          // backslash
            '/' => '_',           // forward slash (shouldn't be in filename anyway)
            ':' => '_',           // colon
            ';' => '_',           // semicolon
            '"' => '_',           // quotes
            "'" => '_',           // single quote
            '`' => '_',           // backtick
            '<' => '_',           // less than
            '>' => '_',           // greater than
            '[' => '_',           // square brackets
            ']' => '_',
            '{' => '_',           // curly brackets
            '}' => '_',
            '(' => '_',           // parentheses  
            ')' => '_',
            ',' => '_',           // comma
            '=' => '_',           // equals
        );

        $filename = str_replace(array_keys($replacements), array_values($replacements), $filename);
        
        // Remove any remaining special characters except dots, hyphens, and underscores
        $filename = preg_replace('/[^a-zA-Z0-9._-]/', '_', $filename);
        
        // Remove multiple consecutive underscores
        $filename = preg_replace('/_+/', '_', $filename);
        
        // Remove leading/trailing underscores
        $filename = trim($filename, '_');
        
        // Ensure we still have a filename
        if (empty($filename)) {
            $filename = 'sanitized_file';
        }
        
        // Limit length to prevent filesystem issues
        if (strlen($filename) > 200) {
            $filename = substr($filename, 0, 200);
        }
        
        return $filename;
    }
}
