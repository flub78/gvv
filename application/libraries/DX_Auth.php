<?php
if (! defined('BASEPATH'))
    exit('No direct script access allowed');

require_once dirname(__FILE__) . '/Mot_de_passe.php';
require_once dirname(__FILE__) . '/Robustesse_mot_de_passe.php';
require_once dirname(__FILE__) . '/Renouvellement_mot_de_passe.php';
require_once dirname(__FILE__) . '/Comptes_inactifs.php';

/**
 * DX Auth Class
 *
 * Authentication library for Code Igniter.
 *
 * @author Dexcell
 * @version 1.0.6
 *          @based on CL Auth by Jason Ashdown (http://http://www.jasonashdown.co.uk/)
 * @link http://dexcell.shinsengumiteam.com/dx_auth
 * @license MIT License Copyright (c) 2008 Erick Hartanto
 *          @credits http://dexcell.shinsengumiteam.com/dx_auth/general/credits.html
 */
#[AllowDynamicProperties]
class DX_Auth {
    // Private
    var $_banned;
    var $_ban_reason;
    var $_auth_error;         // Contain user error when login
    var $_forgot_state;       // 'too_soon' | 'resend_available' | null
    var $_forgot_wait_seconds = 0; // secondes restantes dans l'état too_soon
    var $_captcha_image;
    function __construct() {
        $this->ci = & get_instance();

        log_message('debug', 'DX Auth Initialized');

        // Load required library
        $this->ci->load->library('Session');
        $this->ci->load->database();

        // Load DX Auth config
        $this->ci->load->config('dx_auth');

        // Load DX Auth language
        $this->ci->lang->load('dx_auth');

        // Load DX Auth event
        $this->ci->load->library('DX_Auth_Event');

        // Initialize
        $this->_init();

        $this->_controler_session();
    }

    /* Private function */
    function _init() {
        // When we load this library, auto Login any returning users
        $this->autologin();

        // Init helper config variable
        $this->email_activation = $this->ci->config->item('DX_email_activation');

        $this->allow_registration = $this->ci->config->item('DX_allow_registration');
        $this->captcha_registration = $this->ci->config->item('DX_captcha_registration');

        $this->captcha_login = $this->ci->config->item('DX_captcha_login');

        // URIs
        $this->banned_uri = $this->ci->config->item('DX_banned_uri');
        $this->deny_uri = $this->ci->config->item('DX_deny_uri');
        $this->login_uri = $this->ci->config->item('DX_login_uri');
        $this->logout_uri = $this->ci->config->item('DX_logout_uri');
        $this->register_uri = $this->ci->config->item('DX_register_uri');
        $this->activate_uri = $this->ci->config->item('DX_activate_uri');
        $this->forgot_password_uri = $this->ci->config->item('DX_forgot_password_uri');
        $this->reset_password_uri = $this->ci->config->item('DX_reset_password_uri');
        $this->change_password_uri = $this->ci->config->item('DX_change_password_uri');
        $this->cancel_account_uri = $this->ci->config->item('DX_cancel_account_uri');

        // Forms view
        $this->login_view = $this->ci->config->item('DX_login_view');
        $this->register_view = $this->ci->config->item('DX_register_view');
        $this->forgot_password_view = $this->ci->config->item('DX_forgot_password_view');
        $this->change_password_view = $this->ci->config->item('DX_change_password_view');
        $this->cancel_account_view = $this->ci->config->item('DX_cancel_account_view');

        // Pages view
        $this->deny_view = $this->ci->config->item('DX_deny_view');
        $this->banned_view = $this->ci->config->item('DX_banned_view');
        $this->logged_in_view = $this->ci->config->item('DX_logged_in_view');
        $this->logout_view = $this->ci->config->item('DX_logout_view');

        $this->register_success_view = $this->ci->config->item('DX_register_success_view');
        $this->activate_success_view = $this->ci->config->item('DX_activate_success_view');
        $this->forgot_password_success_view = $this->ci->config->item('DX_forgot_password_success_view');
        $this->reset_password_success_view = $this->ci->config->item('DX_reset_password_success_view');
        $this->change_password_success_view = $this->ci->config->item('DX_change_password_success_view');

        $this->register_disabled_view = $this->ci->config->item('DX_register_disabled_view');
        $this->activate_failed_view = $this->ci->config->item('DX_activate_failed_view');
        $this->reset_password_failed_view = $this->ci->config->item('DX_reset_password_failed_view');
    }
    function _array_in_array($needle, $haystack) {
        // Make sure $needle is an array for foreach
        if (! is_array($needle)) {
            $needle = array (
                    $needle
            );
        }

        // For each value in $needle, return TRUE if in $haystack
        foreach ( $needle as $pin ) {
            if (in_array($pin, $haystack))
                return TRUE;
        }
        // Return FALSE if none of the values from $needle are found in $haystack
        return FALSE;
    }
    function _email($to, $from, $subject, $message, $mailtype = 'text') {
        $this->ci->load->library('Email');
        $email = $this->ci->email;

        $email->from($from);
        $email->to($to);
        $email->subject($subject);
        $email->set_mailtype($mailtype);
        $email->message($message);

        gvv_info("MAIL auth to=$to subject=$subject");
        $result = $email->send();

        if (!$result) {
            gvv_error("Erreur lors de l'envoi d'email à " . $to . ": " . $email->print_debugger());
        }
        
        return $result;
    }

    // Set last ip and last login function when user login
    function _set_last_ip_and_last_login($user_id) {
        $data = array ();

        if ($this->ci->config->item('DX_login_record_ip')) {
            $data ['last_ip'] = $this->ci->input->ip_address();
        }

        if ($this->ci->config->item('DX_login_record_time')) {
            $data ['last_login'] = date('Y-m-d H:i:s', time());
        }

        if (! empty($data)) {
            // Load model
            $this->ci->load->model('dx_auth/users', 'users');
            // Update record
            $this->ci->users->set_user($user_id, $data);
        }
    }

    // Increase login attempt
    function _increase_login_attempt() {
        if ($this->ci->config->item('DX_count_login_attempts') and ! $this->is_max_login_attempts_exceeded()) {
            // Load model
            $this->ci->load->model('dx_auth/login_attempts', 'login_attempts');
            // Increase login attempts for current IP
            $this->ci->login_attempts->increase_attempt($this->ci->input->ip_address());
        }
    }

    // Clear login attempts
    function _clear_login_attempts() {
        if ($this->ci->config->item('DX_count_login_attempts')) {
            // Load model
            $this->ci->load->model('dx_auth/login_attempts', 'login_attempts');
            // Clear login attempts for current IP
            $this->ci->login_attempts->clear_attempts($this->ci->input->ip_address());
        }
    }

    // Get role data from database by id, used in _set_session() function
    // $parent_roles_id, $parent_roles_name is an array.
    function _get_role_data($role_id) {
        // Load models
        $this->ci->load->model('dx_auth/roles', 'roles');
        $this->ci->load->model('dx_auth/permissions', 'permissions');

        // Clear return value
        $role_name = '';
        $parent_roles_id = array ();
        $parent_roles_name = array ();
        $permission = array ();
        $parent_permissions = array ();

        /* Get role_name, parent_roles_id and parent_roles_name */

        // Get role query from role id
        $query = $this->ci->roles->get_role_by_id($role_id);

        // Check if role exist
        if ($query->num_rows() > 0) {
            // Get row
            $role = $query->row();

            // Get role name
            $role_name = $role->name;

            /*
             * Code below will search if user role_id have parent_id > 0 (which mean role_id have parent role_id)
             * and do it recursively until parent_id reach 0 (no parent) or parent_id not found.
             *
             * If anyone have better approach than this code, please let me know.
             */

            // Check if role has parent id
            if ($role->parent_id > 0) {
                // Add to result array
                $parent_roles_id [] = $role->parent_id;

                // Set variable used in looping
                $finished = FALSE;
                $parent_id = $role->parent_id;

                // Get all parent id
                while ( $finished == FALSE ) {
                    $i_query = $this->ci->roles->get_role_by_id($parent_id);

                    // If role exist
                    if ($i_query->num_rows() > 0) {
                        // Get row
                        $i_role = $i_query->row();

                        // Check if role doesn't have parent
                        if ($i_role->parent_id == 0) {
                            // Get latest parent name
                            $parent_roles_name [] = $i_role->name;
                            // Stop looping
                            $finished = TRUE;
                        } else {
                            // Change parent id for next looping
                            $parent_id = $i_role->parent_id;

                            // Add to result array
                            $parent_roles_id [] = $parent_id;
                            $parent_roles_name [] = $i_role->name;
                        }
                    } else {
                        // Remove latest parent_roles_id since parent_id not found
                        array_pop($parent_roles_id);
                        // Stop looping
                        $finished = TRUE;
                    }
                }
            }
        }

        /* End of Get role_name, parent_roles_id and parent_roles_name */

        /* Get user and parents permission */

        // Get user role permission
        $permission = $this->ci->permissions->get_permission_data($role_id);

        // Get user role parent permissions
        if (! empty($parent_roles_id)) {
            $parent_permissions = $this->ci->permissions->get_permissions_data($parent_roles_id);
        }

        /* End of Get user and parents permission */

        // Set return value
        $data ['role_name'] = $role_name;
        $data ['parent_roles_id'] = $parent_roles_id;
        $data ['parent_roles_name'] = $parent_roles_name;
        $data ['permission'] = $permission;
        $data ['parent_permissions'] = $parent_permissions;

        return $data;
    }

    /* Autologin related function */
    function _create_autologin($user_id) {
        $result = FALSE;

        // User wants to be remembered
        $user = array (
                'key_id' => bin2hex(random_bytes(16)),
                'user_id' => $user_id
        );

        // Load Models
        $this->ci->load->model('dx_auth/user_autologin', 'user_autologin');

        // Prune keys
        $this->ci->user_autologin->prune_keys($user ['user_id']);

        if ($this->ci->user_autologin->store_key($user ['key_id'], $user ['user_id'])) {
            // Set Users AutoLogin cookie
            $this->_auto_cookie($user);

            $result = TRUE;
        }

        return $result;
    }
    function autologin() {
        $result = FALSE;

        if (! $this->ci->session->userdata('DX_logged_in') and $auto = $this->_lire_cookie_autologin()) {
            // Load Models
            $this->ci->load->model('dx_auth/user_autologin', 'user_autologin');

            // Get key
            $query = $this->ci->user_autologin->get_key($auto ['key_id'], $auto ['user_id']);

            $compte = $query->row();
            if ($compte && ! $this->_compte_inactif($compte->id)) {
                // User verified, log them in
                $this->_set_session($compte);
                // Renew users cookie to prevent it from expiring
                $this->_auto_cookie($auto);

                // Set last ip and last login
                $this->_set_last_ip_and_last_login($auto ['user_id']);

                $result = TRUE;
            }
        }

        return $result;
    }
    function _delete_autologin() {
        // Load Cookie Helper
        $this->ci->load->helper('cookie');

        if ($auto = $this->_lire_cookie_autologin()) {
            // Load Models
            $this->ci->load->model('dx_auth/user_autologin', 'user_autologin');

            // Delete db entry
            $this->ci->user_autologin->delete_key($auto ['key_id'], $auto ['user_id']);
        }

        // Make cookie expired
        set_cookie($this->ci->config->item('DX_autologin_cookie_name'), '', - 1);
    }

    /**
     * Cookie de connexion automatique : « <utilisateur>.<clé> ». Toute autre
     * valeur est ignorée, dont l'ancien format, sérialisé.
     *
     * @return array|null user_id et key_id
     */
    private function _lire_cookie_autologin() {
        $cookie = $this->ci->input->cookie($this->ci->config->item('DX_autologin_cookie_name'));
        if (! is_string($cookie) or ! preg_match('/^(\d{1,10})\.([0-9a-f]{32})$/D', $cookie, $m)) {
            return NULL;
        }
        return array('user_id' => (int) $m[1], 'key_id' => $m[2]);
    }

    /**
     * @param object $data compte
     * @param bool $a_la_place TRUE : un administrateur prend la place de
     *        l'utilisateur, sans être soumis à ses obligations
     */
    function _set_session($data, $a_la_place = FALSE) {
        // Get role data
        $role_data = $this->_get_role_data($data->role_id);

        // Set session data array
        $user = array (
                'DX_user_id' => $data->id,
                'DX_username' => $data->username,
                'DX_role_id' => $data->role_id,
                'DX_role_name' => $role_data ['role_name'],
                'DX_parent_roles_id' => $role_data ['parent_roles_id'], // Array of parent role_id
                'DX_parent_roles_name' => $role_data ['parent_roles_name'], // Array of parent role_name
                'DX_permission' => $role_data ['permission'],
                'DX_parent_permissions' => $role_data ['parent_permissions'],
                'DX_a_la_place' => (bool) $a_la_place,
                'DX_logged_in' => TRUE
        );

        $this->ci->session->set_userdata($user);
        $this->_noter_date_mot_de_passe($data->id);
    }
    function _auto_cookie($data) {
        // Load Cookie Helper
        $this->ci->load->helper('cookie');

        $cookie = array (
                'name' => $this->ci->config->item('DX_autologin_cookie_name'),
                'value' => $data ['user_id'] . '.' . $data ['key_id'],
                'expire' => $this->ci->config->item('DX_autologin_cookie_life')
        );

        set_cookie($cookie);
    }

    /* End of Auto login related function */

    /* Helper function */

    /**
     * Refuse l'accès à qui n'est pas connecté. Les droits sur les pages sont
     * contrôlés par les rôles par section (Gvv_Authorization, require_roles) ;
     * l'ancien contrôle des adresses par rôle DX_Auth n'existe plus.
     */
    function check_uri_permissions($allow = TRUE) {
        if (!$this->is_logged_in()) {
            $this->deny_access('login');
        }
    }

    function deny_access($uri = 'deny') {
        $this->ci->load->helper('url');

        if ($uri == 'login') {
            redirect($this->ci->config->item('DX_login_uri'), 'location');
        } else if ($uri == 'banned') {
            redirect($this->ci->config->item('DX_banned_uri'), 'location');
        } else {
            redirect($this->ci->config->item('DX_deny_uri'), 'location');
        }
        exit();
    }

    // Get user id
    function get_user_id() {
        return $this->ci->session->userdata('DX_user_id');
    }

    // Get username string
    function get_username() {
        return $this->ci->session->userdata('DX_username');
    }

    // Get user role id
    function get_role_id() {
        return $this->ci->session->userdata('DX_role_id');
    }

    /**
     * Rôles de l'utilisateur connecté, d'après les rôles par section (seule
     * référence depuis la fin de l'ancien système d'autorisation).
     *
     * @param bool $section_courante TRUE : rôles de la section en session et
     *        rôles globaux ; FALSE : rôles de toutes les sections
     * @return string[] noms des rôles
     */
    private function _roles_par_section($section_courante) {
        if (!$this->is_logged_in()) {
            return array();
        }
        $section_id = NULL;
        if ($section_courante) {
            $section = $this->ci->session->userdata('section');
            $section_id = ((int) $section > 0) ? (int) $section : NULL;
        }
        if (!$this->roles_par_section_disponibles()) {
            return $this->_roles_avant_roles_par_section();
        }
        $this->ci->load->library('Gvv_Authorization');
        return array_column($this->ci->gvv_authorization->get_user_roles($this->get_user_id(), $section_id), 'role_name');
    }

    /** @var bool|null mémo de roles_par_section_disponibles() */
    private $_roles_par_section_disponibles = NULL;

    /**
     * Oublie ce qui a été lu du schéma de la base : à appeler quand la base
     * vient d'être remplacée dans la requête (restauration d'une sauvegarde).
     */
    function oublier_schema() {
        $this->_roles_par_section_disponibles = NULL;
        $this->_mots_de_passe_migres = NULL;
        $this->_renouvellement = NULL;
    }

    /** @var bool|null mémo de mots_de_passe_migres() */
    private $_mots_de_passe_migres = NULL;

    /**
     * La base accepte-t-elle les empreintes bcrypt ? Non avant la migration
     * 198 (mise à jour en cours, ancienne sauvegarde restaurée) : elles y
     * seraient tronquées et le compte perdu. L'ancien format reste alors en
     * vigueur.
     */
    function mots_de_passe_migres() {
        if ($this->_mots_de_passe_migres === NULL) {
            $query = $this->ci->db->query(
                "SHOW COLUMNS FROM users LIKE 'password\\_is\\_login'");
            $this->_mots_de_passe_migres = $query && $query->num_rows() > 0;
        }
        return $this->_mots_de_passe_migres;
    }

    /* Mots de passe */

    /**
     * Mot de passe d'un formulaire, tel que l'utilisateur l'a saisi. À
     * utiliser à la place de input->post(), qui le rend filtré.
     */
    function saisie_mot_de_passe($champ) {
        $brut = Mot_de_passe::saisie_brute($champ);
        return ($brut !== NULL) ? $brut : (string) $this->ci->input->post($champ);
    }

    /**
     * Saisie filtrée comme l'étaient les mots de passe de l'ancien format :
     * filtre global de CodeIgniter, puis règles trim et xss_clean.
     */
    private function _saisie_filtree($brut) {
        $filtre = trim($this->ci->input->_clean_input_data((string) $brut));
        return $this->ci->security->xss_clean($filtre);
    }

    /** Mot de passe reconnu, tel qu'il est à hacher, ou NULL s'il est faux */
    private function _reconnaitre($brut, $empreinte) {
        $filtre = Mot_de_passe::est_ancien_format($empreinte)
            ? $this->_saisie_filtree($brut) : '';
        return Mot_de_passe::reconnaitre($brut, $filtre, $empreinte,
            (string) $this->ci->config->item('DX_salt'));
    }

    /** Même durée d'échec, que le compte existe ou non */
    private function _simuler_verification($brut) {
        Mot_de_passe::simuler_verification($brut,
            $this->ci->config->item('DX_password_cost'));
    }

    /**
     * Champs de la table users qui enregistrent un nouveau mot de passe.
     */
    private function _champs_mot_de_passe($brut, $username) {
        if (! $this->mots_de_passe_migres()) {
            return array('password' => Mot_de_passe::hacher_ancien(
                $this->_saisie_filtree($brut),
                (string) $this->ci->config->item('DX_salt')));
        }
        return array(
            'password' => Mot_de_passe::hacher($brut,
                $this->ci->config->item('DX_password_cost')),
            'password_changed_at' => date('Y-m-d H:i:s'),
            'password_is_login' => (int) ($brut === (string) $username)
        );
    }

    /**
     * Après une connexion réussie : remplace une empreinte à l'ancien format
     * ou d'un autre coût, et note si le mot de passe est l'identifiant. La
     * date du changement reste la même, comme le mot de passe.
     */
    private function _actualiser_mot_de_passe($row, $mot_de_passe) {
        if (! $this->mots_de_passe_migres()) {
            return;
        }
        $data = array();
        $cout = $this->ci->config->item('DX_password_cost');
        if (Mot_de_passe::a_remplacer($row->password, $cout)
            && Mot_de_passe::hachable($mot_de_passe)) {
            $data['password'] = Mot_de_passe::hacher($mot_de_passe, $cout);
        }
        $is_login = (int) ($mot_de_passe === (string) $row->username);
        if ($is_login !== (int) $row->password_is_login) {
            $data['password_is_login'] = $is_login;
        }
        if ($data) {
            $this->ci->users->set_user($row->id, $data);
        }
    }

    /**
     * Ce qu'un proche connaît de la personne, pour refuser un mot de passe
     * qui en est tiré. À n'utiliser que pour l'utilisateur lui-même ou un
     * administrateur : le motif d'un refus révélerait sinon son nom.
     */
    function personne_du_compte($username, $email = '') {
        $personne = $this->personne_saisie($username, $email);
        if ((string) $username !== '') {
            $query = $this->ci->db->select('mnom, mprenom')->from('membres')
                ->where('mlogin', $username)->get();
            if ($query && $membre = $query->row()) {
                $personne['nom'] = $membre->mnom;
                $personne['prenom'] = $membre->mprenom;
            }
        }
        return $personne;
    }

    /**
     * Comme personne_du_compte(), sans le nom du membre : pour un visiteur
     * qui s'inscrit, dont on ne connaît que la saisie.
     */
    function personne_saisie($username, $email = '') {
        return array('identifiant' => (string) $username,
            'email' => (string) $email,
            'club' => (string) $this->ci->config->item('nom_club'));
    }

    /**
     * Évalue un nouveau mot de passe (Robustesse_mot_de_passe), avec le
     * texte du refus dans « message ».
     */
    function evaluer_mot_de_passe($brut, array $personne) {
        $r = Robustesse_mot_de_passe::evaluer($brut, $personne);
        $r['message'] = ($r['motif'] === NULL)
            ? '' : $this->_message_refus($r['motif']);
        return $r;
    }

    private function _message_refus($motif) {
        $this->ci->lang->load('mot_de_passe');
        return Robustesse_mot_de_passe::message($motif, $this->ci->lang->language);
    }

    /**
     * Applique les règles des nouveaux mots de passe. Le refus est expliqué
     * par get_auth_error().
     *
     * @param string|null $empreinte empreinte actuelle du compte
     */
    private function _nouveau_mot_de_passe_accepte($brut, array $personne, $empreinte = NULL) {
        $r = $this->evaluer_mot_de_passe($brut, $personne);
        if ($r['accepte'] && $empreinte !== NULL
            && $this->_reconnaitre($brut, $empreinte) !== NULL) {
            $r = array('accepte' => FALSE,
                'message' => $this->_message_refus('actuel'));
        }
        if (! $r['accepte']) {
            $this->_auth_error = $r['message'];
        }
        return $r['accepte'];
    }

    /** Explique par get_auth_error() un nouveau mot de passe non enregistré */
    private function _enregistre($reussi) {
        if (! $reussi) {
            $this->_auth_error = $this->ci->lang->line('auth_password_not_saved');
        }
        return (bool) $reussi;
    }

    /**
     * Compte sans connexion depuis le délai choisi par l'administrateur ?
     * Jamais si GVV n'enregistre pas les connexions, ou avant la migration.
     */
    private function _compte_inactif($user_id) {
        if (! $this->ci->config->item('DX_login_record_time')
            || ! $this->mots_de_passe_migres()) {
            return FALSE;
        }
        $inactifs = new Comptes_inactifs();
        return $inactifs->est_inactif($user_id);
    }

    /** @var Renouvellement_mot_de_passe|null */
    private $_renouvellement = NULL;

    /** @var array|null voir changement_exige() */
    private $_changement_exige = NULL;

    private function _renouvellement() {
        if ($this->_renouvellement === NULL) {
            $this->_renouvellement = new Renouvellement_mot_de_passe();
        }
        return $this->_renouvellement;
    }

    /**
     * Changement de mot de passe exigé de l'utilisateur connecté, ou NULL.
     *
     * @return array|null motif (texte de l'administrateur, peut être vide),
     *         periode (mois, 0 pour une demande unique), change_le (date du mot
     *         de passe, vide si elle est inconnue) et age (mois)
     */
    function changement_exige() {
        return $this->_changement_exige;
    }

    /**
     * Contrôle d'une session ouverte, avant tout contrôleur : elle est fermée
     * si le mot de passe a été changé ailleurs, et limitée au changement de
     * mot de passe si celui-ci est exigé.
     */
    private function _controler_session() {
        if ($this->ci->input->is_cli_request() || ! $this->is_logged_in()
            || ! $this->mots_de_passe_migres()) {
            return;
        }
        $etat = $this->_renouvellement()->etat($this->get_user_id());
        if (! $etat) {
            return;
        }
        $connue = $this->ci->session->userdata('DX_mot_de_passe_du');
        if ($connue === FALSE) {
            // Session ouverte avant la mise à jour de GVV
            $this->_noter_date_mot_de_passe($this->get_user_id());
        } elseif ($connue !== (string) $etat->password_changed_at) {
            gvv_info('Session fermée, mot de passe changé : ' . $this->get_username());
            $this->ci->session->sess_destroy();
            $this->_interrompre('auth/login?error=password_changed', 401, 'mdp_session_fermee');
        }
        if ($etat->demande === NULL && ! $etat->echu) {
            // Plus rien n'est exigé : la page retenue n'a plus à être proposée
            if ($this->ci->session->userdata('DX_page_demandee')) {
                $this->ci->session->unset_userdata('DX_page_demandee');
            }
        } elseif (! $this->ci->session->userdata('DX_a_la_place')) {
            $unique = $etat->demande !== NULL;
            $this->_changement_exige = array(
                'motif' => (string) ($unique ? $etat->motif : $etat->motif_periode),
                'periode' => $unique ? 0 : (int) $etat->periode,
                'change_le' => (string) $etat->password_changed_at,
                'age' => (int) $etat->age);
            // banniere : images affichées aussi sur la page de changement
            if (! in_array(strtolower($this->ci->router->fetch_class()), array('auth', 'legal', 'banniere'), TRUE)) {
                $this->_retenir_page_demandee();
                // Message destiné à la page interrompue
                foreach (array('success', 'error') as $cle) {
                    if ($this->ci->session->flashdata($cle)) {
                        $this->ci->session->keep_flashdata($cle);
                    }
                }
                $this->_interrompre('auth/change_password', 403, 'mdp_changement_exige');
            }
        }
    }

    /** Renvoie vers une page, ou répond en JSON à un script, et s'arrête */
    private function _interrompre($page, $statut, $cle_message) {
        if (! $this->ci->security->is_script_request()) {
            redirect($page);
        }
        $this->ci->lang->load('mot_de_passe');
        set_status_header($statut);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(array('success' => FALSE, 'error' => $cle_message,
            'message' => $this->ci->lang->line($cle_message)));
        exit;
    }

    /** Première page demandée, proposée après le changement */
    private function _retenir_page_demandee() {
        if ($this->ci->input->server('REQUEST_METHOD') === 'GET'
            && ! $this->ci->security->is_script_request()
            && ! $this->ci->session->userdata('DX_page_demandee')) {
            $parametres = (string) $this->ci->input->server('QUERY_STRING');
            $this->ci->session->set_userdata('DX_page_demandee',
                $this->ci->uri->uri_string() . ($parametres === '' ? '' : '?' . $parametres));
        }
    }

    /** Page à proposer après le changement ('' : l'accueil), à usage unique */
    function page_demandee() {
        $page = (string) $this->ci->session->userdata('DX_page_demandee');
        $this->ci->session->unset_userdata('DX_page_demandee');
        return $page;
    }

    /**
     * La session retient la date du mot de passe avec lequel elle est
     * ouverte ; vide si elle est inconnue.
     */
    private function _noter_date_mot_de_passe($user_id) {
        if ($this->mots_de_passe_migres() && $etat = $this->_renouvellement()->etat($user_id)) {
            $this->ci->session->set_userdata('DX_mot_de_passe_du', (string) $etat->password_changed_at);
        }
    }

    /**
     * Après l'enregistrement d'un nouveau mot de passe : les autres sessions
     * se fermeront (_controler_session()), celle-ci continue si c'est la
     * sienne, et les connexions automatiques sont annulées.
     *
     * @param bool $choisi TRUE si l'utilisateur l'a choisi lui-même : la
     *        demande en attente est alors satisfaite
     */
    private function _apres_changement($user_id, $choisi) {
        $this->ci->load->model('dx_auth/user_autologin', 'user_autologin');
        $this->ci->user_autologin->clear_keys($user_id);
        if ($choisi) {
            $this->_renouvellement()->satisfaire($user_id);
            $this->_changement_exige = NULL;
        }
        if ($this->is_logged_in() && (int) $this->get_user_id() === (int) $user_id) {
            $this->_noter_date_mot_de_passe($user_id);
        }
    }

    /* Fin des mots de passe */

    /**
     * La base a-t-elle les rôles par section ? Non pour une base antérieure
     * à la migration 42, par exemple une ancienne sauvegarde restaurée et pas
     * encore migrée.
     */
    function roles_par_section_disponibles() {
        if ($this->_roles_par_section_disponibles === NULL) {
            $this->_roles_par_section_disponibles = $this->ci->db
                ->query("SHOW TABLES LIKE 'user\\_roles\\_per\\_section'")
                ->num_rows() > 0;
        }
        return $this->_roles_par_section_disponibles;
    }

    /**
     * Rôles d'une base antérieure aux rôles par section, d'après l'ancien
     * rôle DX_Auth de l'utilisateur : « admin », le plus élevé, vaut
     * club-admin ; tout autre rôle, user. Lu dans la base à chaque requête,
     * pas dans la session, ouverte peut-être sur une autre base.
     *
     * @return string[] noms des rôles
     */
    private function _roles_avant_roles_par_section() {
        $query = $this->ci->db->query(
            'SELECT r.name FROM users u JOIN roles r ON r.id = u.role_id'
            . ' WHERE u.id = ?', array((int) $this->get_user_id()));
        $row = $query ? $query->row() : NULL;
        if (!$row) {
            return array();
        }
        return ($row->name === 'admin')
            ? array('club-admin', 'user') : array('user');
    }

    /**
     * Administrateur du club : rôle club-admin dans au moins une section.
     */
    function is_admin() {
        return in_array('club-admin', $this->_roles_par_section(FALSE), TRUE);
    }

    /**
     * L'utilisateur a-t-il l'un des rôles, dans la section en session ?
     * L'administrateur du club les a tous. Noms de l'ancien système acceptés :
     * « admin » désigne club-admin, « membre » le rôle user.
     *
     * @param string|string[] $roles noms de rôles
     */
    function is_role($roles = array()) {
        if ($this->is_admin()) {
            return TRUE;
        }
        $anciens = array('admin' => 'club-admin', 'membre' => 'user');
        $siens = $this->_roles_par_section(TRUE);
        foreach ((array) $roles as $role) {
            $role = strtolower((string) $role);
            if (in_array(isset($anciens[$role]) ? $anciens[$role] : $role, $siens, TRUE)) {
                return TRUE;
            }
        }
        return FALSE;
    }

    // Check if user is logged in
    function is_logged_in() {
        return $this->ci->session->userdata('DX_logged_in');
    }

    // Check if user is a banned user, call this only after calling login() and returning FALSE
    function is_banned() {
        return $this->_banned;
    }

    // Get ban reason, call this only after calling login() and returning FALSE
    function get_ban_reason() {
        return $this->_ban_reason;
    }

    // Check if username is available to use, by making sure there is no same username in the database
    function is_username_available($username) {
        // Load Models
        $this->ci->load->model('dx_auth/users', 'users');
        $this->ci->load->model('dx_auth/user_temp', 'user_temp');

        $users = $this->ci->users->check_username($username);
        $temp = $this->ci->user_temp->check_username($username);

        return $users->num_rows() + $temp->num_rows() == 0;
    }

    // Check if email is available to use, by making sure there is no same email in the database
    function is_email_available($email) {
        // Load Models
        $this->ci->load->model('dx_auth/users', 'users');
        $this->ci->load->model('dx_auth/user_temp', 'user_temp');

        $users = $this->ci->users->check_email($email);
        $temp = $this->ci->user_temp->check_email($email);

        return $users->num_rows() + $temp->num_rows() == 0;
    }

    // Check if login attempts bigger than max login attempts specified in config
    function is_max_login_attempts_exceeded() {
        $this->ci->load->model('dx_auth/login_attempts', 'login_attempts');

        return ($this->ci->login_attempts->check_attempts($this->ci->input->ip_address())->num_rows() >= $this->ci->config->item('DX_max_login_attempts'));
    }
    function get_auth_error() {
        return $this->_auth_error;
    }

    /* End of Helper function */

    /* Main function */

    // $login is username or email or both depending on setting in config file
    // $password : saisie telle quelle (saisie_mot_de_passe())
    function login($login, $password, $remember = TRUE) {
        // Load Models
        $this->ci->load->model('dx_auth/users', 'users');
        $this->ci->load->model('dx_auth/user_temp', 'user_temp');
        $this->ci->load->model('dx_auth/login_attempts', 'login_attempts');

        // Default return value
        $result = FALSE;

        if (! empty($login) and ! empty($password)) {
            // Get which function to use based on config
            if ($this->ci->config->item('DX_login_using_username') and $this->ci->config->item('DX_login_using_email')) {
                $get_user_function = 'get_login';
            } else if ($this->ci->config->item('DX_login_using_email')) {
                $get_user_function = 'get_user_by_email';
            } else {
                $get_user_function = 'get_user_by_username';
            }

            // Get user query
            if ($query = $this->ci->users->$get_user_function($login) and $query->num_rows() == 1) {
                // Get user record
                $row = $query->row();

                // Check if user is banned or not
                if ($row->banned > 0) {
                    // Set user as banned
                    $this->_banned = TRUE;
                    // Set ban reason
                    $this->_ban_reason = $row->ban_reason;
                }                 // If it's not a banned user then try to login
                else {
                    // Is password matched with hash in database ?
                    $reconnu = $this->_reconnaitre($password, $row->password);
                    // Même échec qu'un mot de passe faux : rien n'est révélé
                    if ($reconnu !== NULL && ! $this->_compte_inactif($row->id)) {
                        $this->_actualiser_mot_de_passe($row, $reconnu);

                        // Log in user
                        $this->_set_session($row);

                        if ($row->newpass) {
                            // Clear any Reset Passwords
                            $this->ci->users->clear_newpass($row->id);
                        }

                        if ($remember) {
                            // Create auto login if user want to be remembered
                            $this->_create_autologin($row->id);
                        }

                        // Set last ip and last login
                        $this->_set_last_ip_and_last_login($row->id);
                        // Clear login attempts
                        $this->_clear_login_attempts();

                        // Trigger event
                        $this->ci->dx_auth_event->user_logged_in($row->id);

                        // Set return value
                        $result = TRUE;
                    } else {
                        if (Mot_de_passe::est_ancien_format($row->password)) {
                            // Vérification bien plus rapide que bcrypt
                            $this->_simuler_verification($password);
                        }
                        // Increase login attempts
                        $this->_increase_login_attempt();
                        // Set error message
                        $this->_auth_error = $this->ci->lang->line('auth_login_failed');
                    }
                }
            }            // Check if login is still not activated
            elseif ($query = $this->ci->user_temp->$get_user_function($login) and $query->num_rows() == 1) {
                // Set error message
                $this->_auth_error = $this->ci->lang->line('auth_not_activated');
            } else {
                $this->_simuler_verification($password);
                // Increase login attempts
                $this->_increase_login_attempt();
                // Set error message
                $this->_auth_error = $this->ci->lang->line('auth_login_failed');
            }
        }

        return $result;
    }
    function logout() {
        // Trigger event
        $this->ci->dx_auth_event->user_logging_out($this->ci->session->userdata('DX_user_id'));

        // Delete auto login
        if ($this->ci->input->cookie($this->ci->config->item('DX_autologin_cookie_name'))) {
            $this->_delete_autologin();
        }

        // Destroy session
        $this->ci->session->sess_destroy();
    }

    /**
     * Crée un compte.
     *
     * @param string $password saisie telle quelle
     * @param bool $initial TRUE : mot de passe provisoire égal à
     *        l'identifiant (création d'une fiche de membre), sans contrôle ;
     *        l'utilisateur devra le changer à sa première connexion
     */
    function register($username, $password, $email, $initial = FALSE) {
        // Load Models
        $this->ci->load->model('dx_auth/users', 'users');
        $this->ci->load->model('dx_auth/user_temp', 'user_temp');

        $this->ci->load->helper('url');

        // Default return value
        $result = FALSE;

        if (! $initial) {
            // Seul un administrateur peut apprendre le nom du membre
            $personne = $this->is_admin()
                ? $this->personne_du_compte($username, $email)
                : $this->personne_saisie($username, $email);
            if (! $this->_nouveau_mot_de_passe_accepte($password, $personne)) {
                return FALSE;
            }
        }

        // New user array
        $new_user = array_merge(array (
                'username' => $username,
                'email' => $email,
                'last_ip' => $this->ci->input->ip_address()
        ), $this->_champs_mot_de_passe($password, $username));

        // Do we need to send email to activate user
        if ($this->ci->config->item('DX_email_activation')) {
            // Add activation key to user array
            $new_user ['activation_key'] = bin2hex(random_bytes(16));

            // Repris à l'activation, voir activate()
            unset($new_user ['password_changed_at'], $new_user ['password_is_login']);

            // Create temporary user in database which means the user still unactivated.
            $insert = $this->ci->user_temp->create_temp($new_user);
        } else {
            // Create user
            $insert = $this->ci->users->create_user($new_user);
            // Trigger event
            $this->ci->dx_auth_event->user_activated($this->ci->db->insert_id());
        }

        if ($insert) {
            unset($new_user ['password']);

            $result = $new_user;

            // Send email based on config

            // Check if user need to activate it's account using email
            if ($this->ci->config->item('DX_email_activation')) {
                // Create email
                $from = $this->ci->config->item('DX_webmaster_email');
                $subject = sprintf($this->ci->lang->line('auth_activate_subject'), $this->ci->config->item('DX_website_name'));

                // Activation Link
                $new_user ['activate_url'] = site_url($this->ci->config->item('DX_activate_uri') . "{$new_user['username']}/{$new_user['activation_key']}");

                // Trigger event and get email content
                $this->ci->dx_auth_event->sending_activation_email($new_user, $message);

                // Send email with activation link
                if (!$this->_email($email, $from, $subject, $message)) {
                    gvv_error("Email d'activation du compte non envoyé à " . $email);
                }
            } else {
                // Check if need to email account details
                if ($this->ci->config->item('DX_email_account_details')) {
                    // Create email
                    $from = $this->ci->config->item('DX_webmaster_email');
                    $subject = sprintf($this->ci->lang->line('auth_account_subject'), $this->ci->config->item('DX_website_name'));

                    // Trigger event and get email content
                    $this->ci->dx_auth_event->sending_account_email($new_user, $message);

                    // Send email with account details
                    if (!$this->_email($email, $from, $subject, $message)) {
                        gvv_error("Email des détails du compte non envoyé à " . $email);
                    }
                }
            }
        }

        return $result;
    }

    /*
     * Check if the supplied password is the user one
     */
    function is_password($username, $password) {
        // Load Models
        $this->ci->load->model('dx_auth/users', 'users');
        $this->ci->load->model('dx_auth/user_temp', 'user_temp');

        $this->ci->load->helper('url');

        $user_data = $this->ci->users->get_user_by_username($username);
        if ($user_data === FALSE) {
            return false; // requête échouée (ex: table users absente/erreur SQL)
        }
        $stored_hash = $user_data->result_array();
        if (count($stored_hash) < 1) {
            return false; // programmation defensive
        }
        $pass = $stored_hash [0] ['password'];

        return Mot_de_passe::verifier($password, $password, $pass,
            (string) $this->ci->config->item('DX_salt'));
    }
    function check_login() {
        // Check if user is logged in or not
        if (! $this->is_logged_in()) {
            redirect("auth/login");
        }

        if ($this->_mot_de_passe_est_identifiant()) {
            // username and password are identical
            redirect("auth/change_password/duplicate");
        }

        $this->ci->load->config('program');
        if ($this->ci->config->item('locked')) {
            if (! $this->is_admin()) {
                redirect("auth/logout");
            }
        }
        $this->check_uri_permissions();
    }

    /**
     * Le mot de passe de l'utilisateur connecté est-il son identifiant ?
     * Lu dans le compte, et vérifié seulement s'il est marqué : l'identifiant
     * peut avoir été renommé depuis.
     */
    private function _mot_de_passe_est_identifiant() {
        $username = $this->get_username();
        $this->ci->load->model('dx_auth/users', 'users');
        $query = $this->ci->users->get_user_by_username($username);
        $row = $query ? $query->row() : NULL;
        if (! $row) {
            return FALSE;
        }
        $marque = isset($row->password_is_login);
        if ($marque && ! $row->password_is_login) {
            return FALSE;
        }
        $identique = $this->is_password($username, $username);
        if ($marque && ! $identique) {
            $this->ci->users->set_user($row->id,
                array('password_is_login' => 0));
        }
        return $identique;
    }

    function forgot_password($login, $force_resend = false) {
        $result = FALSE;
        $this->_forgot_state = NULL;

        if ($login) {
            $this->ci->load->model('dx_auth/users', 'users');
            $this->ci->load->helper('url');

            if ($query = $this->ci->users->get_login($login) and $query->num_rows() == 1) {
                $row = $query->row();

                if (! $row->newpass_key || strtotime($row->newpass_time) < time()) {
                    // Aucune demande en cours, ou clé expirée : générer une nouvelle clé
                    $result = $this->_send_reset_email($row);
                } else {
                    // Clé encore valide : calculer l'ancienneté de la demande
                    $expire      = (int)$this->ci->config->item('DX_forgot_password_expire');
                    $request_ts  = strtotime($row->newpass_time) - $expire;
                    $seconds_ago = time() - $request_ts;

                    if ($seconds_ago < 60) {
                        // Moins d'une minute : bloquer
                        $wait = 60 - (int)$seconds_ago;
                        $this->_forgot_state        = 'too_soon';
                        $this->_forgot_wait_seconds = $wait;
                        $this->_auth_error          = sprintf(
                            $this->ci->lang->line('auth_request_too_soon'), $wait
                        );
                    } elseif ($force_resend) {
                        // L'utilisateur a explicitement demandé le renvoi
                        $result = $this->_send_reset_email($row);
                    } else {
                        // Plus d'une minute : proposer le renvoi
                        $this->_forgot_state = 'resend_available';
                        $this->_auth_error   = $this->ci->lang->line('auth_email_already_sent');
                    }
                }
            } else {
                $this->_auth_error = $this->ci->lang->line('auth_username_or_email_not_exist');
            }
        }

        return $result;
    }

    private function _send_reset_email($row) {
        $data['key'] = bin2hex(random_bytes(16));
        $this->ci->users->newpass($row->id, NULL, $data['key']);

        $data['reset_password_uri'] = site_url(
            $this->ci->config->item('DX_reset_password_uri') . "{$row->username}/{$data['key']}"
        );

        $from    = $this->ci->config->item('DX_webmaster_email');
        $subject = $this->ci->lang->line('auth_forgot_password_subject');

        $this->ci->dx_auth_event->sending_forgot_password_email($data, $message);

        $result = $this->_email($row->email, $from, $subject, $message, 'html');
        if (!$result) {
            $this->_auth_error = $this->ci->lang->line('auth_forgot_password_email_error');
        }
        return $result;
    }
    function validate_reset_key($username, $key) {
        $this->ci->load->model('dx_auth/users', 'users');
        if (empty($username) || empty($key)) return FALSE;
        if ($query = $this->ci->users->get_user_by_username($username) and $query->num_rows() == 1) {
            return $this->ci->users->check_reset_key($query->row()->id, $key);
        }
        return FALSE;
    }

    function apply_reset_password($username, $key, $new_password) {
        $this->ci->load->model('dx_auth/users', 'users');
        if ($query = $this->ci->users->get_user_by_username($username) and $query->num_rows() == 1) {
            $row = $query->row();
            $user_id = $row->id;
            if (! $this->_nouveau_mot_de_passe_accepte($new_password,
                $this->personne_du_compte($row->username, $row->email), $row->password)) {
                return FALSE;
            }
            $champs = $this->_champs_mot_de_passe($new_password, $row->username);
            if ($this->_enregistre($this->ci->users->set_password_with_key($user_id, $key, $champs))) {
                $this->_apres_changement($user_id, TRUE);
                return TRUE;
            }
        }
        return FALSE;
    }

    function activate($username, $key = '') {
        // Load Models
        $this->ci->load->model('dx_auth/users', 'users');
        $this->ci->load->model('dx_auth/user_temp', 'user_temp');

        // Default return value
        $result = FALSE;

        if ($this->ci->config->item('DX_email_activation')) {
            // Delete user whose account expired (not activated until expired time)
            $this->ci->user_temp->prune_temp();
        }

        // Activate user
        if ($query = $this->ci->user_temp->activate_user($username, $key) and $query->num_rows() > 0) {
            // Get user
            $row = $query->row_array();

            $del = $row ['id'];

            // Unset any unwanted fields
            unset($row ['id']); // We don't want to copy the id across
            unset($row ['activation_key']);

            if ($this->mots_de_passe_migres()) {
                $row ['password_changed_at'] = $row ['created'];
            }

            // Create user
            if ($this->ci->users->create_user($row)) {
                // Trigger event
                $this->ci->dx_auth_event->user_activated($this->ci->db->insert_id());

                // Delete user from temp
                $this->ci->user_temp->delete_user($del);

                $result = TRUE;
            }
        }

        return $result;
    }
    function change_password($old_pass, $new_pass) {
        // Load Models
        $this->ci->load->model('dx_auth/users', 'users');

        // Default return value
        $result = FAlSE;

        // Search current logged in user in database
        if ($query = $this->ci->users->get_user_by_id($this->ci->session->userdata('DX_user_id')) and $query->num_rows() > 0) {
            // Get current logged in user
            $row = $query->row();

            // Check if old password correct
            if ($this->_reconnaitre($old_pass, $row->password) !== NULL) {
                if ($this->_nouveau_mot_de_passe_accepte($new_pass,
                    $this->personne_du_compte($row->username, $row->email), $row->password)) {
                    // Replace old password with new password
                    $champs = $this->_champs_mot_de_passe($new_pass, $row->username);
                    $result = $this->_enregistre($this->ci->users->set_user($row->id, $champs));

                    if ($result) {
                        $this->_apres_changement($row->id, ! $this->ci->session->userdata('DX_a_la_place'));
                        // Trigger event
                        $this->ci->dx_auth_event->user_changed_password($row->id, $champs ['password']);
                    }
                }
            } else {
                $this->_auth_error = $this->ci->lang->line('auth_incorrect_old_password');
            }
        }

        return $result;
    }

    /**
     * Mot de passe attribué par un administrateur, selon les mêmes règles que
     * celui choisi par l'utilisateur.
     *
     * @param string $new_pass saisie telle quelle
     * @param string $username identifiant du compte, saisi en même temps
     * @param string $email e-mail du compte, saisi en même temps
     * @return bool FALSE si refusé, motif dans get_auth_error()
     */
    function force_password($id, $new_pass, $username, $email) {
        // Load Models
        $this->ci->load->model('dx_auth/users', 'users');

        $query = $this->ci->users->get_user_by_id($id);
        $row = $query ? $query->row() : NULL;
        if (! $row) {
            $this->_auth_error = $this->ci->lang->line('auth_username_or_email_not_exist');
            return FALSE;
        }
        // Le nom du membre se lit avec l'identifiant enregistré
        $personne = array_merge(
            $this->personne_du_compte($row->username, $email),
            array('identifiant' => $username));
        if (! $this->_nouveau_mot_de_passe_accepte($new_pass, $personne, $row->password)) {
            return FALSE;
        }
        if (! $this->_enregistre($this->ci->users->set_user($id,
            $this->_champs_mot_de_passe($new_pass, $username)))) {
            return FALSE;
        }
        // Attribué à un autre, il n'a pas été choisi par lui
        $this->_apres_changement($id, (int) $id === (int) $this->get_user_id());
        return TRUE;
    }
    function cancel_account($password) {
        // Load Models
        $this->ci->load->model('dx_auth/users', 'users');

        // Default return value
        $result = FAlSE;

        // Search current logged in user in database
        if ($query = $this->ci->users->get_user_by_id($this->ci->session->userdata('DX_user_id')) and $query->num_rows() > 0) {
            // Get current logged in user
            $row = $query->row();

            // Check if password correct
            if ($this->_reconnaitre($password, $row->password) !== NULL) {
                // Trigger event
                $this->ci->dx_auth_event->user_canceling_account($this->ci->session->userdata('DX_user_id'));

                // Delete user
                $result = $this->ci->users->delete_user($this->ci->session->userdata('DX_user_id'));

                // Force logout
                $this->logout();
            } else {
                $this->_auth_error = $this->ci->lang->line('auth_incorrect_password');
            }
        }

        return $result;
    }

    /* End of main function */

    /* Captcha related function */
    function captcha() {
        $this->ci->load->helper('url');

        $this->ci->load->helper('dx_captcha');

        $captcha_dir = trim($this->ci->config->item('DX_captcha_path'), './');

        $vals = array (
                'img_path' => './' . $captcha_dir . '/',
                'img_url' => base_url() . $captcha_dir . '/',
                'font_path' => $this->ci->config->item('DX_captcha_fonts_path'),
                'font_size' => $this->ci->config->item('DX_captcha_font_size'),
                'img_width' => $this->ci->config->item('DX_captcha_width'),
                'img_height' => $this->ci->config->item('DX_captcha_height'),
                'show_grid' => $this->ci->config->item('DX_captcha_grid'),
                'expiration' => $this->ci->config->item('DX_captcha_expire')
        );

        $cap = create_captcha($vals);

        $store = array (
                'captcha_word' => $cap ['word'],
                'captcha_time' => $cap ['time']
        );

        // Plain, simple but effective
        $this->ci->session->set_flashdata($store);

        // Set our captcha
        $this->_captcha_image = $cap ['image'];
    }
    function get_captcha_image() {
        return $this->_captcha_image;
    }

    // Check if captcha already expired
    // Use this in callback function in your form validation
    function is_captcha_expired() {
        // Captcha Expired
        list ( $usec, $sec ) = explode(" ", microtime());
        $now = (( float ) $usec + ( float ) $sec);

        // Check if captcha already expired
        return (($this->ci->session->flashdata('captcha_time') + $this->ci->config->item('DX_captcha_expire')) < $now);
    }

    // Check is captcha match with code
    // Use this in callback function in your form validation
    function is_captcha_match($code) {
        if ($this->ci->config->item('DX_captcha_case_sensitive')) {
            // Just check if code is the same value with flash data captcha_word which created in captcha() function
            $result = ($code == $this->ci->session->flashdata('captcha_word'));
        } else {
            $result = strtolower($code) == strtolower($this->ci->session->flashdata('captcha_word'));
        }

        return $result;
    }

    /* End of captcha related function */

    /* Recaptcha function */
    function get_recaptcha_reload_link($text = 'Get another CAPTCHA') {
        return '<a href="javascript:Recaptcha.reload()">' . $text . '</a>';
    }
    function get_recaptcha_switch_image_audio_link($switch_image_text = 'Get an image CAPTCHA', $switch_audio_text = 'Get an audio CAPTCHA') {
        return '<div class="recaptcha_only_if_image"><a href="javascript:Recaptcha.switch_type(\'audio\')">' . $switch_audio_text . '</a></div>
        			<div class="recaptcha_only_if_audio"><a href="javascript:Recaptcha.switch_type(\'image\')">' . $switch_image_text . '</a></div>';
    }
    function get_recaptcha_label($image_text = 'Enter the words above', $audio_text = 'Enter the numbers you hear') {
        return '<span class="recaptcha_only_if_image">' . $image_text . '</span>
        			<span class="recaptcha_only_if_audio">' . $audio_text . '</span>';
    }

    // Get captcha image
    function get_recaptcha_image() {
        return '<div id="recaptcha_image"></div>';
    }

    // Get captcha input box
    // IMPORTANT: You should at least use this function when showing captcha even for testing, otherwise reCAPTCHA image won't show up
    // because reCAPTCHA javascript will try to find input type with id="recaptcha_response_field" and name="recaptcha_response_field"
    function get_recaptcha_input() {
        return '<input type="text" id="recaptcha_response_field" name="recaptcha_response_field" />';
    }

    // Get recaptcha javascript and non javasript html
    // IMPORTANT: you should put call this function the last, after you are using some of get_recaptcha_xxx function above.
    function get_recaptcha_html() {
        // Load reCAPTCHA helper function
        $this->ci->load->helper('recaptcha');

        // Add custom theme so we can get only image
        $options = "<script>
        			var RecaptchaOptions = {
        				 theme: 'custom',
        				 custom_theme_widget: 'recaptcha_widget'
        			};
        			</script>";

        // Get reCAPTCHA javascript and non javascript HTML
        $html = recaptcha_get_html($this->ci->config->item('DX_recaptcha_public_key'));

        return $options . $html;
    }

    // Check if entered captcha code match with the image.
    // Use this in callback function in your form validation
    function is_recaptcha_match() {
        $this->ci->load->helper('recaptcha');

        $resp = recaptcha_check_answer($this->ci->config->item('DX_recaptcha_private_key'), $_SERVER ["REMOTE_ADDR"], $_POST ["recaptcha_challenge_field"], $_POST ["recaptcha_response_field"]);

        return $resp->is_valid;
    }

    /* End of Recaptcha function */
}
?>