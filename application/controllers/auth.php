<?php
/**
 * Auth Controller
 *
 * Playwright tests:
 *   - npx playwright test tests/balance-search-debug.spec.js
 *   - npx playwright test tests/compta_frozen_entry_buttons.spec.js
 *   - npx playwright test tests/compta_journal_serverside.spec.js
 *   - npx playwright test tests/email-lists-simple-creation.spec.js
 *   - npx playwright test tests/email-lists-validation-simple.spec.js
 *   - npx playwright test tests/email-lists-validation.spec.js
 *   - npx playwright test tests/email-lists-workflow-v14.spec.js
 *   - npx playwright test tests/email_lists_sublists_smoke.spec.js
 *   - npx playwright test tests/legacy-users-accounts.spec.js
 *   - npx playwright test tests/login-page-capture.spec.js
 *   - npx playwright test tests/migration-test.spec.js
 *   - npx playwright test tests/presences-fullcalendar.spec.js
 *   - npx playwright test tests/resultat-par-sections.spec.js
 *   - npx playwright test tests/resultat_par_sections_detail_links.spec.js
 *   - npx playwright test tests/section-unique.spec.js
 *   - npx playwright test tests/sections_ordre_affichage.spec.js
 *   - npx playwright test tests/smoke.spec.js
 */
class Auth extends CI_Controller {
    // Used for registering and changing password form validation
    var $min_username = 4;
    var $max_username = 20;

    function __construct() {
        parent::__construct();

        $this->load->library('Form_validation');
        $this->load->library('DX_Auth');

        $this->load->helper('url');
        $this->load->helper('form');
        $this->load->helper('cookie');

        $this->lang->load('auth');
        $this->load->model('sections_model');
    }

    function index() {
        $this->login();
    }

    /* Callback function */
    function username_check($username) {
        $result = $this->dx_auth->is_username_available($username);
        if (! $result) {
            $this->form_validation->set_message('username_check', $this->lang->line("auth_existing_user"));
        }

        return $result;
    }

    function email_check($email) {
        $result = $this->dx_auth->is_email_available($email);
        if (! $result) {
            $this->form_validation->set_message('email_check', $this->lang->line("auth_existing_email"));
        }

        return $result;
    }

    function captcha_check($code) {
        $result = TRUE;

        if ($this->dx_auth->is_captcha_expired()) {
            // Will replace this error msg with $lang
            $this->form_validation->set_message('captcha_check', $this->lang->line("auth_expired_code"));
            $result = FALSE;
        } elseif (! $this->dx_auth->is_captcha_match($code)) {
            $this->form_validation->set_message('captcha_check', $this->lang->line("auth_incorrect_captcha"));
            $result = FALSE;
        }

        return $result;
    }

    function recaptcha_check() {
        $result = $this->dx_auth->is_recaptcha_match();
        if (! $result) {
            $this->form_validation->set_message('recaptcha_check', $this->lang->line("auth_incorrect_captcha"));
        }

        return $result;
    }

    /**
     * Les deux saisies d'un nouveau mot de passe sont-elles identiques ?
     * Compare les saisies telles quelles, avant tout filtre.
     */
    function confirmation_check($valeur, $champs) {
        list($champ, $confirmation) = explode(',', $champs);
        if ($this->dx_auth->saisie_mot_de_passe($champ)
            === $this->dx_auth->saisie_mot_de_passe($confirmation)) {
            return TRUE;
        }
        $this->form_validation->set_message('confirmation_check', $this->lang->line('gvv_error_confirm_password'));
        return FALSE;
    }

    /* End of Callback function */

    /**
     * Login or display the login form
     */
    function _login() {
        $data['url_club'] = $this->config->item('url_club');
        $data['sections_selector'] = $this->sections_model->selector_with_all();
        $data['section_count'] =
            $this->sections_model->safe_count_all();

        // Read remembered values from cookies
        $remembered_username = get_cookie('gvv_remembered_username');
        $remembered_section = get_cookie('gvv_remembered_section');
        
        // Try reading directly from $_COOKIE if get_cookie returns null
        if (!$remembered_username && isset($_COOKIE['gvv_remembered_username'])) {
            $remembered_username = $_COOKIE['gvv_remembered_username'];
        }
        if (!$remembered_section && isset($_COOKIE['gvv_remembered_section'])) {
            $remembered_section = $_COOKIE['gvv_remembered_section'];
        }
        
        $data['remembered_username'] = $remembered_username ? $remembered_username : '';
        $data['remembered_section'] = $remembered_section ? $remembered_section : 1;
        $data['remember_me_checked'] = !empty($remembered_username);

        // default = planeur, I should use a better strategy
        // Why a default ? the user has to select one anyway
        $data['section'] = $data['remembered_section'];

        // The section selector cannot be initialized in the GVV controllers because some controllers do not inherit from GVV
        // put it in the session makes it easy to access everywhere
        if (! $this->session->userdata('section_selector')) {
            $this->load->model('sections_model');
            $section_selector = $this->sections_model->selector_with_all();
            $this->session->set_userdata('section_selector', $section_selector);
        }

        if (! $this->dx_auth->is_logged_in()) {
            $val = $this->form_validation;

            // Set error delimiters to use same styling as auth errors
            $val->set_error_delimiters('<p class="error">', '</p>');

            // Set form validation rules
            $val->set_rules('username', 'lang:auth_username', 'trim|required|xss_clean');
            $val->set_rules('password', 'lang:auth_password', 'required');
            $val->set_rules('remember', 'lang:auth_remember_me', 'integer');
            $val->set_rules('section', 'lang:gvv_sections_element', 'trim|integer');

            // Set captcha rules if login attempts exceed max attempts in config
            if ($this->dx_auth->is_max_login_attempts_exceeded()) {
                $val->set_rules('captcha', 'lang:auth_confirmation_code', 'trim|required|xss_clean|callback_captcha_check');
            }

            // there is a first layer of control with the auth CodeIgniter library
            // before others controls you have to be logged in with CodeIgniter
            if (
                $val->run() and
                $this->dx_auth->login($val->set_value('username'), $this->dx_auth->saisie_mot_de_passe('password'), $val->set_value('remember'))
            ) {
                // Login success — resolve actual username (input may have been an email)
                $logged_username = $this->dx_auth->get_username();
                gvv_info("Login: " . $logged_username);

                // set some session defaults

                // By default only display active items
                $session = [
                    'filter_active' => 1,
                    'filter_25' => 0,
                    'filter_membre_actif' => 2,
                    'filter_machine_actif' => 2
                ];

                // legacy gui mode was set by a checkbox on the login page
                if ($this->input->post('legacy_gui')) {
                    $session['legacy_gui'] = true;
                } else {
                    $this->session->unset_userdata('legacy_gui');
                }
                if ($this->input->post('section')) {
                    $section = $this->input->post('section');
                    $session['section'] = $section;
                }
                $this->session->set_userdata($session);

                // Handle remember me cookies - use PHP setcookie directly before redirect
                $cookie_expire = 30 * 24 * 60 * 60; // 30 days
                
                if ($val->set_value('remember')) {
                    // Use PHP setcookie directly to ensure cookies are set before redirect
                    setcookie('gvv_remembered_username', $logged_username, time() + $cookie_expire, '/');
                    
                    if ($this->input->post('section')) {
                        setcookie('gvv_remembered_section', $this->input->post('section'), time() + $cookie_expire, '/');
                    }
                } else {
                    // Delete cookies if remember is not checked
                    setcookie('gvv_remembered_username', '', time() - 3600, '/');
                    setcookie('gvv_remembered_section', '', time() - 3600, '/');
                }

                $requested_url =  $this->session->userdata('requested_url');

                if ($requested_url) {
                    $this->session->unset_userdata('requested_url');
                    // gvv_info("Login requested url redirecting to: " . $requested_url);

                    redirect($requested_url, 'location');                   
                } else {
                    // gvv_info("Login no requested url: ");
                    redirect('', 'location');
                }

            } else {
                // Check if the user is failed logged in because user is banned user or not
                if ($this->dx_auth->is_banned()) {
                    // Redirect to banned uri
                    $this->dx_auth->deny_access('banned');
                } else {
                    // Here we display the login form, either after a failure or at the first attempt

                    // Default is we don't show captcha until max login attempts eceeded
                    $data['show_captcha'] = FALSE;

                    // Show captcha if login attempts exceed max attempts in config
                    if ($this->dx_auth->is_max_login_attempts_exceeded()) {
                        // Create catpcha
                        $this->dx_auth->captcha();

                        // Set view data to show captcha on view file
                        $data['show_captcha'] = TRUE;
                    }

                    $this->load->config('program');
                    $data['locked'] = $this->config->item('locked');
                    $this->config->load('club', FALSE, TRUE);
                    $maintenance_message = $this->config->item('maintenance_message');
                    $data['maintenance_message'] = ($maintenance_message) ? $maintenance_message : '';

                    // Load login page view
                    load_last_view($this->dx_auth->login_view, $data);
                }
            }
        } else {
            $data['auth_message'] = $this->lang->line("auth_already_connected");
            load_last_view($this->dx_auth->logged_in_view, $data);
        }
    }

    function login() {
        $this->session->unset_userdata('mobile');
        $this->_login();
    }

    function logout() {
        gvv_info("Logout: " . $this->dx_auth->get_username());

        // Il faut aller chercher les info de sessions avant de quitter la session

        // Note: We do NOT delete remember me cookies on logout
        // The cookies should persist so the login form is pre-filled on next visit

        $this->dx_auth->logout();
        redirect("auth/login");
    }

    function register() {
        if (! $this->dx_auth->is_logged_in() and $this->dx_auth->allow_registration) {
            $val = $this->form_validation;

            // Set form validation rules
            $val->set_rules('username', 'lang:auth_user_name', 'trim|required|xss_clean|min_length[' . $this->min_username . ']|max_length[' . $this->max_username . ']|callback_username_check|alpha_dash');
            $val->set_rules('password', 'lang:auth_password', 'required');
            $val->set_rules('confirm_password', "lang:auth_confirm_password", 'required|callback_confirmation_check[password,confirm_password]');
            $val->set_rules('email', 'lang:auth_mail', 'trim|required|xss_clean|valid_email|callback_email_check');

            if ($this->dx_auth->captcha_registration) {
                $val->set_rules('captcha', 'lang:auth_confirmation_code', 'trim|xss_clean|required|callback_captcha_check');
            }

            // Run form validation and register user if it's pass the validation
            if ($val->run() and $this->dx_auth->register($val->set_value('username'), $this->dx_auth->saisie_mot_de_passe('password'), $val->set_value('email'))) {
                // Set success message accordingly
                if ($this->dx_auth->email_activation) {
                    $data['auth_message'] = $this->lang->line("auth_success_registration_email");
                } else {
                    $data['auth_message'] = $this->lang->line("auth_success_registration") . ' ' . anchor(site_url($this->dx_auth->login_uri), 'Login');
                }

                // Load registration success page
                load_last_view($this->dx_auth->register_success_view, $data);
            } else {
                // Is registration using captcha
                if ($this->dx_auth->captcha_registration) {
                    $this->dx_auth->captcha();
                }

                // Load registration page
                load_last_view($this->dx_auth->register_view);
            }
        } elseif (! $this->dx_auth->allow_registration) {
            $data['auth_message'] = $this->lang->line("auth_registration_disabled");
            load_last_view($this->dx_auth->register_disabled_view, $data);
        } else {
            $data['auth_message'] = $this->lang->line("auth_disconnect_before");
            load_last_view($this->dx_auth->logged_in_view, $data);
        }
    }

    function register_recaptcha() {
        if (! $this->dx_auth->is_logged_in() and $this->dx_auth->allow_registration) {
            $val = $this->form_validation;

            // Set form validation rules
            $val->set_rules('username', 'lang:auth_sername', 'trim|required|xss_clean|min_length[' . $this->min_username . ']|max_length[' . $this->max_username . ']|callback_username_check|alpha_dash');
            $val->set_rules('password', 'lang:auth_password', 'required');
            $val->set_rules('confirm_password', 'lang:auth_confirm_password', 'required|callback_confirmation_check[password,confirm_password]');
            $val->set_rules('email', 'lang:auth_email', 'trim|required|xss_clean|valid_email|callback_email_check');

            // Is registration using captcha
            if ($this->dx_auth->captcha_registration) {
                // Set recaptcha rules.
                // IMPORTANT: Do not change 'recaptcha_response_field' because it's used by reCAPTCHA API,
                // This is because the limitation of reCAPTCHA, not DX Auth library
                $val->set_rules('recaptcha_response_field', 'lang:auth_confirmation_code', 'trim|xss_clean|required|callback_recaptcha_check');
            }

            // Run form validation and register user if it's pass the validation
            if ($val->run() and $this->dx_auth->register($val->set_value('username'), $this->dx_auth->saisie_mot_de_passe('password'), $val->set_value('email'))) {
                // Set success message accordingly
                if ($this->dx_auth->email_activation) {
                    $data['auth_message'] = $this->lang->line("auth_success_registration_email");
                } else {
                    $data['auth_message'] = $this->lang->line("auth_success_registration") . ' ' . anchor(site_url($this->dx_auth->login_uri), 'Login');
                }

                // Load registration success page
                load_last_view($this->dx_auth->register_success_view, $data);
            } else {
                // Load registration page
                load_last_view('auth/register_recaptcha_form');
            }
        } elseif (! $this->dx_auth->allow_registration) {
            $data['auth_message'] = $this->lang->line("auth_registration_disabled");
            load_last_view($this->dx_auth->register_disabled_view, $data);
        } else {
            $data['auth_message'] = $this->lang->line("auth_disconnect_before");
            load_last_view($this->dx_auth->logged_in_view, $data);
        }
    }

    function activate() {
        // Get username and key
        $username = $this->uri->segment(3);
        $key = $this->uri->segment(4);

        // Activate user
        if ($this->dx_auth->activate($username, $key)) {
            $data['auth_message'] = $this->lang->line("auth_account_enabled") . ' ' . anchor(site_url($this->dx_auth->login_uri), 'Login');
            load_last_view($this->dx_auth->activate_success_view, $data);
        } else {
            $data['auth_message'] = $this->lang->line("auth_incorrect_activation");
            load_last_view($this->dx_auth->activate_failed_view, $data);
        }
    }
    function forgot_password() {
        $val = $this->form_validation;

        $val->set_rules('login', 'lang:auth_user_or_email', 'trim|required|xss_clean');

        $force_resend = (bool)$this->input->post('resend_email');

        if ($val->run() and $this->dx_auth->forgot_password($val->set_value('login'), $force_resend)) {
            $this->load->model('dx_auth/users', 'users');
            $login = $val->set_value('login');
            if ($query = $this->users->get_login($login) and $query->num_rows() == 1) {
                gvv_info("Demande de réinitialisation de mot de passe envoyée à " . $query->row()->email);
            }

            $data['auth_message'] = $this->lang->line("auth_forgot_pw_msg");
            load_last_view($this->dx_auth->forgot_password_success_view, $data);
        } else {
            if ($this->dx_auth->_auth_error) {
                $data['auth_error'] = $this->dx_auth->_auth_error;
            }
            $data['forgot_state']    = $this->dx_auth->_forgot_state;
            $data['wait_seconds']    = $this->dx_auth->_forgot_wait_seconds;
            load_last_view($this->dx_auth->forgot_password_view, $data);
        }
    }
    function reset_password() {
        $username = $this->uri->segment(3);
        $key = $this->uri->segment(4);

        if (!$this->dx_auth->validate_reset_key($username, $key)) {
            $data['auth_message'] = $this->lang->line("auth_reinit_password_failed");
            load_last_view($this->dx_auth->reset_password_failed_view, $data);
            return;
        }

        if ($this->input->post('submit_new_password')) {
            // Form submitted — validate and apply the new password
            $val = $this->form_validation;
            $val->set_rules('new_password', 'lang:auth_new_password', 'required');
            $val->set_rules('confirm_new_password', 'lang:auth_confirm_password', 'required|callback_confirmation_check[new_password,confirm_new_password]');

            if ($val->run() && $this->dx_auth->apply_reset_password($username, $key, $this->dx_auth->saisie_mot_de_passe('new_password'))) {
                $data['auth_message'] = $this->lang->line("auth_reinit_password") . anchor(site_url($this->dx_auth->login_uri), $this->lang->line('auth_sign_in'));
                load_last_view($this->dx_auth->reset_password_success_view, $data);
                return;
            }
        }
        $data['username'] = $username;
        $data['key'] = $key;
        load_last_view('auth/bs_reset_password_form', $data);
    }

    /**
     * Robustesse d'un mot de passe en cours de saisie, en JSON : niveau,
     * accepte, message. Rien n'est enregistré ni journalisé.
     *
     * Le nom du titulaire n'entre dans l'évaluation que pour lui-même ou pour
     * un administrateur : la réponse le révélerait sinon.
     */
    function robustesse() {
        $personne = $this->_personne_evaluee();
        if ($personne === NULL) {
            $this->output->set_status_header(403);
            return;
        }
        $r = $this->dx_auth->evaluer_mot_de_passe($this->dx_auth->saisie_mot_de_passe('mot_de_passe'), $personne);
        $this->lang->load('mot_de_passe');
        $this->output
            ->set_content_type('application/json')
            ->set_output(json_encode(array(
                'niveau' => $r['niveau'],
                'accepte' => $r['accepte'],
                'libelle' => $this->lang->line('mdp_niveau_' . $r['niveau']),
                'message' => $r['message'],
            )));
    }

    /**
     * Personne dont le mot de passe est évalué, ou NULL si l'appelant n'a
     * aucun mot de passe à choisir.
     */
    private function _personne_evaluee() {
        $username = (string) $this->input->post('username');
        $email = (string) $this->input->post('email');
        $key = (string) $this->input->post('key');

        if ($key !== '') {
            if (!$this->dx_auth->validate_reset_key($username, $key)) {
                return NULL;
            }
            $email = $this->users->get_user_by_username($username)->row()->email;
            return $this->dx_auth->personne_du_compte($username, $email);
        }
        if ($this->dx_auth->is_logged_in()) {
            if ($username !== '' && $this->dx_auth->is_admin()) {
                return $this->dx_auth->personne_du_compte($username, $email);
            }
            $this->load->model('dx_auth/users', 'users');
            $row = $this->users->get_user_by_id($this->dx_auth->get_user_id())->row();
            return $row ? $this->dx_auth->personne_du_compte($row->username, $row->email) : NULL;
        }
        if ($this->dx_auth->allow_registration) {
            // Inscription : seulement ce que la personne vient de saisir
            return $this->dx_auth->personne_saisie($username, $email);
        }
        return NULL;
    }

    function change_password($duplicate = "") {
        if (!$this->dx_auth->changement_exige()) {
            // Bouton retour → Mon espace personnel
            $this->lang->load('tableaux_de_bord');
            $this->load->vars([
                'nav_back_url'   => $this->session->userdata('nav_from_url')   ?: 'welcome/section/user',
                'nav_back_label' => $this->session->userdata('nav_from_label') ?: $this->lang->line('db_section_personal'),
            ]);
        }

        // Check if user logged in or not
        if ($this->dx_auth->is_logged_in()) {
            $val = $this->form_validation;

            // Set form validation
            // Les règles du nouveau mot de passe sont appliquées par DX_Auth
            $val->set_rules('old_password', 'lang:auth_previous_password', 'required');
            $val->set_rules('new_password', 'lang:auth_new_password', 'required');
            $val->set_rules('confirm_new_password', 'lang:auth_confirm_password', 'required|callback_confirmation_check[new_password,confirm_new_password]');

            // Validate rules and change password
            if ($val->run() and $this->dx_auth->change_password($this->dx_auth->saisie_mot_de_passe('old_password'), $this->dx_auth->saisie_mot_de_passe('new_password'))) {
                $this->lang->load('mot_de_passe');
                $data['auth_message'] = '<div class="alert alert-success" role="alert">'
                    . $this->lang->line("auth_password_changed") . '</div>'
                    . anchor(htmlspecialchars($this->dx_auth->page_demandee(), ENT_QUOTES, 'UTF-8'), $this->lang->line('mdp_continuer'),
                        'class="btn btn-primary" id="mdp_continuer"');
                load_last_view($this->dx_auth->change_password_success_view, $data);
            } else {
                $data = array(
                    'duplicate' => $duplicate
                );
                load_last_view($this->dx_auth->change_password_view, $data);
            }
        } else {
            // Redirect to login page
            $this->dx_auth->deny_access('login');
        }
    }

    function cancel_account() {
        // Check if user logged in or not
        if ($this->dx_auth->is_logged_in()) {
            $val = $this->form_validation;

            // Set form validation rules
            $val->set_rules('password', 'lang:auth_password', 'required');

            // Validate rules and change password
            if ($val->run() and $this->dx_auth->cancel_account($this->dx_auth->saisie_mot_de_passe('password'))) {
                // Redirect to homepage
                redirect('', 'location');
            } else {
                load_last_view($this->dx_auth->cancel_account_view);
            }
        } else {
            // Redirect to login page
            $this->dx_auth->deny_access('login');
        }
    }

    // URL deny
    function deny() {
        load_last_view('welcome/deny');
    }
}
