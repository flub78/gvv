<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * GVV Base Controller
 *
 * Common ancestor for all GVV controllers. Uses Gvv_Authorization exclusively.
 *
 * @package    GVV
 * @subpackage Core
 */
class MY_Controller extends CI_Controller
{
    /**
     * Current user ID from session
     * @var int|null
     */
    protected $user_id;

    /**
     * Méthodes qui modifient des données : elles n'acceptent que POST, donc le
     * jeton CSRF. Un lien de l'application les déclenche avec l'attribut
     * data-gvv-post (assets/javascript/csrf.js).
     * @var string[]
     */
    protected $post_only_methods = array();

    /**
     * Constructor
     */
    public function __construct()
    {
        parent::__construct();

        $this->_refuse_get_on_post_only_method();

        // Common ancestor for both Gvv_Controller variants (libraries/ and
        // core/) — set here so every controller gets a consistent timezone,
        // not just the ones using libraries/Gvv_Controller.php (which also
        // sets it, redundantly but harmlessly, for its own callers). Without
        // this, controllers using core/Gvv_Controller.php (Welcome, Auth,
        // Login_as, ...) compute date()/time() in PHP's ini default (UTC)
        // while the rest of the app uses Europe/Paris, a 1-2h discrepancy
        // that silently breaks any cross-controller time comparison — e.g.
        // a motd_messages row inserted with a Europe/Paris start_date looked
        // like it started in the future to Welcome's UTC-based "now" and
        // stayed invisible on the dashboard for up to 2 hours.
        date_default_timezone_set('Europe/Paris');

        // Note: dx_auth is autoloaded in application/config/autoload.php

        $this->load->library('Gvv_Authorization');

        // Initialize user session
        $this->_init_auth();
    }

    /**
     * Refuse une méthode de $post_only_methods appelée autrement qu'en POST
     * (lien piégé, image sur un autre site) : statut 405 et message explicite,
     * en JSON pour un appel de script. Rien n'est modifié.
     *
     * @return void
     */
    private function _refuse_get_on_post_only_method()
    {
        if (empty($this->post_only_methods) || $this->input->is_cli_request()) {
            return;
        }
        if (!in_array(strtolower($this->router->fetch_method()), $this->post_only_methods, TRUE)) {
            return;
        }
        if (strtoupper($this->input->server('REQUEST_METHOD')) === 'POST') {
            return;
        }

        log_message('error', 'POST requis : ' . $this->input->server('REQUEST_METHOD') . ' refusé sur ' . $this->uri->uri_string());

        $this->lang->load('gvv');
        $title = $this->lang->line('gvv_post_required_title');
        $text = $this->lang->line('gvv_post_required_text');

        if ($this->security->is_script_request()) {
            set_status_header(405);
            header('Allow: POST');
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode(array('success' => FALSE, 'error' => 'post_required', 'message' => $text));
            exit;
        }
        header('Allow: POST');
        show_error($text, 405, $title);
    }

    /**
     * Initialize session context after login.
     *
     * @return void
     */
    private function _init_auth()
    {
        if (!$this->dx_auth->is_logged_in()) {
            return;
        }

        $this->user_id = $this->dx_auth->get_user_id();

        if (!$this->dx_auth->roles_par_section_disponibles()) {
            // Les contrôles suivants lisent des tables encore absentes
            $this->_base_a_migrer();
            return;
        }

        // Ensure section_selector is always available in session
        if (!$this->session->userdata('section_selector')) {
            $this->load->model('sections_model');
            $section_selector = $this->sections_model->selector_with_all();
            $this->session->set_userdata('section_selector', $section_selector);
        }

        $this->_check_login_permission();
        $this->_check_mandatory_acceptance();
    }

    /**
     * Base antérieure aux rôles par section (ancienne sauvegarde restaurée,
     * pas encore migrée) : l'application ne peut pas fonctionner.
     * L'administrateur peut restaurer une autre sauvegarde ; toute autre
     * page l'envoie sur la page de migration. Les autres membres sont
     * prévenus. Termine la requête, sauf pour la restauration.
     *
     * @return void
     */
    private function _base_a_migrer()
    {
        if ($this->dx_auth->is_admin()) {
            $restauration = array('restore', 'do_restore',
                'restore_from_backup');
            if (strtolower($this->router->fetch_class()) === 'admin'
                && in_array(strtolower($this->router->fetch_method()),
                    $restauration, TRUE)) {
                return;
            }
            redirect('migration');
        }
        $this->lang->load('gvv');
        show_error($this->lang->line('gvv_base_a_migrer_text'), 503,
            $this->lang->line('gvv_base_a_migrer_title'));
    }

    /**
     * Check if user has login permission (non-hierarchical: requires 'user' role)
     *
     * A user MUST have at least the 'user' role for the current section
     * to be allowed to login in the new authorization system.
     *
     * @return void Redirects to login if user lacks 'user' role
     */
    private function _check_login_permission()
    {
        // DX_Auth admins (role_id=2) bypass the login permission check.
        if ($this->dx_auth->is_admin()) {
            return;
        }

        $section_id = $this->session->userdata('section');

        // "Toutes" uses key 0 — falsy in PHP, so use strict comparison to distinguish
        // "not set" (FALSE) from "Toutes" ('0' or 0).
        $section_is_set = ($section_id !== FALSE && $section_id !== NULL);

        // "Toutes" : section_id does not correspond to a real section — skip check.
        if ($section_is_set) {
            $q = $this->db->where('id', (int) $section_id)->get('sections');
            if ($q->num_rows() === 0) {
                log_message('debug', "MY_Controller: section_id={$section_id} is not a real section (Toutes mode), skipping login permission check");
                return;
            }
        }

        log_message('debug', "MY_Controller: _check_login_permission called for user_id={$this->user_id}, section_id={$section_id}");

        $user_role_sections = $this->gvv_authorization->sections_with_user_role($this->user_id);

        // If no section is set, auto-select first section where user has 'user' role
        if (!$section_is_set) {
            log_message('debug', "MY_Controller: No section in session, auto-selecting first available section for user");

            if (!empty($user_role_sections)) {
                $section_id = $user_role_sections[0];
                $this->session->set_userdata('section', $section_id);
                log_message('debug', "MY_Controller: Auto-selected section {$section_id} for user");
            } else {
                $username = $this->dx_auth->get_username();
                log_message('error', "MY_Controller: User '$username' (ID: {$this->user_id}) has no 'user' role in ANY section");
                $this->dx_auth->logout();
                redirect('auth/login?error=no_user_role');
            }
        }

        // Check if user has the 'user' role for this section
        $has_user_role = in_array((int) $section_id, $user_role_sections, TRUE);
        log_message('debug', "MY_Controller: has_user_role=" . ($has_user_role ? 'true' : 'false') . " for section {$section_id}");

        if (!$has_user_role) {
            $username = $this->dx_auth->get_username();
            log_message('error', "MY_Controller: User '$username' (ID: {$this->user_id}) denied login - no 'user' role (id=1) for section {$section_id}");

            $this->db->where('user_id', $this->user_id);
            $this->db->where('section_id', $section_id);
            $this->db->where('revoked_at IS NULL');
            $this->db->select('types_roles_id');
            $other_roles = $this->db->get('user_roles_per_section');
            if ($other_roles && $other_roles->num_rows() > 0) {
                $role_ids = array();
                foreach ($other_roles->result() as $row) {
                    $role_ids[] = $row->types_roles_id;
                }
                log_message('error', "MY_Controller: User has other roles: " . implode(', ', $role_ids) . " but NOT 'user' role (1)");
            } else {
                log_message('error', "MY_Controller: User has NO roles at all for section {$section_id}");
            }

            $this->dx_auth->logout();
            redirect('auth/login?error=no_user_role');
        }

        log_message('debug', "MY_Controller: User (ID: {$this->user_id}) login authorized for section {$section_id} - has 'user' role (id=1)");
    }

    /**
     * Global block for mandatory_hard acceptance items (plan, Lot 3d.5): a
     * member with at least one unhandled mandatory_hard item is redirected
     * to the acceptance module on every request until they accept or
     * refuse it, except to reach the acceptance module itself or to log
     * out. club-admins are never blocked, regardless of obligation level
     * (cf. plan — they must keep full access to administer the club).
     * DX_Auth-only accounts with no membres row are exempt too: they
     * cannot create an acceptance_records row at all (FK constraint, see
     * Acceptance::accept()/refuse() error handling), so blocking them
     * would be a permanent lockout with no way out.
     * @return void
     */
    private function _check_mandatory_acceptance()
    {
        $class = strtolower($this->router->fetch_class());
        // Pages publiques : lisibles même avec une acceptation en attente
        // (les règles de confidentialité éclairent justement le document RGPD à accepter).
        if (in_array($class, array('acceptance', 'auth', 'legal', 'newsletter', 'newsletter_public'), true)) {
            return;
        }

        if ($this->dx_auth->is_admin() || $this->_has_role('club-admin')) {
            return;
        }

        $username = $this->dx_auth->get_username();
        $membre = $this->db->where('mlogin', $username)->get('membres')->row_array();
        if (empty($membre)) {
            return;
        }

        $this->load->model('acceptance_items_model');
        $pending = $this->acceptance_items_model->get_pending_items_for_user($username);
        foreach ($pending as $item) {
            if ($item['mandatory_level'] === 'mandatory_hard') {
                redirect('acceptance');
            }
        }
    }

    /**
     * Require specific roles for controller/action access
     *
     * @param array|string $roles Role name(s) required
     * @param int $section_id Section ID (NULL defaults to session section)
     * @param bool $replace TRUE to replace previous requirements
     * @return bool TRUE if user has required role
     */
    protected function require_roles($roles, $section_id = NULL, $replace = TRUE)
    {
        if (!isset($this->gvv_authorization)) {
            $this->load->library('Gvv_Authorization');
        }

        if ($section_id === NULL) {
            $section_id = $this->session->userdata('section');
        }

        // Mode "Toutes" (session value 0) is falsy in PHP — use > 0 to avoid
        // treating 0 as a real section_id and convert it to NULL for a global check.
        if ((int)$section_id > 0) {
            $q = $this->db->where('id', (int) $section_id)->get('sections');
            if ($q->num_rows() === 0) {
                $section_id = NULL;
            }
        } else {
            $section_id = NULL;
        }

        return $this->gvv_authorization->require_roles($roles, $section_id, $replace);
    }

    /**
     * Deny access to current request
     *
     * @param string $redirect_to Unused, kept for compatibility
     */
    protected function _deny_access($redirect_to = '')
    {
        $this->dx_auth->deny_access();
    }

    /**
     * Check if user has a specific role
     *
     * @param string $role_name Role name to check
     * @return bool TRUE if user has role
     */
    protected function _has_role($role_name)
    {
        $raw = $this->session->userdata('section');
        // 0 = "Toutes les sections" sentinel (falsy but not NULL/FALSE).
        // Normalize to NULL so the authorization check spans all sections.
        $section_id = ($raw !== NULL && $raw !== FALSE && (int)$raw > 0) ? (int)$raw : NULL;
        return $this->gvv_authorization->has_role(
            $this->user_id,
            $role_name,
            $section_id
        );
    }

    public function user_has_role($role)
    {
        if ($this->dx_auth->is_admin()) return true;
        return $this->_has_role($role);
    }

    /**
     * Push current URL onto the return-URL stack so pop_return_url() can go back here.
     * Call this at the start of every "main" page (lists, dashboards, journals).
     */
    function push_return_url($context) {
        $this->session->set_userdata('back_url', current_url());
        gvv_debug("push back_url  $context: " . current_url());

        $url_stack = $this->session->userdata('return_url_stack');
        if (!is_array($url_stack)) {
            $url_stack = array();
        }

        $url = current_url();
        if ($this->validate_return_url($url)) {
            array_push($url_stack, $url);
            $this->session->set_userdata('return_url_stack', $url_stack);
            $this->session->set_userdata('url_stack_time', time());
        }
    }

    /**
     * Redirect back to the most recent URL pushed by push_return_url().
     * Falls back to <controller>/page if the stack is empty.
     */
    function pop_return_url($skip = 0) {
        $this->clean_old_url_stack();

        $url_stack = $this->session->userdata('return_url_stack');

        if (!empty($url_stack) && $skip && $skip < count($url_stack)) {
            array_pop($url_stack);
            $this->session->set_userdata('return_url_stack', $url_stack);
        }

        while (!empty($url_stack)) {
            $url = array_pop($url_stack);
            $this->session->set_userdata('return_url_stack', $url_stack);
            if ($url != current_url()) {
                redirect($url);
            }
        }

        $controller = isset($this->controller) ? $this->controller : $this->router->fetch_class();
        gvv_debug("pop default back_url $controller/page");
        redirect($controller . "/page");
    }

    /**
     * Validate that a return URL is safe (internal only).
     */
    protected function validate_return_url($url) {
        return (strpos($url, base_url()) === 0);
    }

    /**
     * Wipe the URL stack if it is older than 1 hour (prevents stale redirects).
     */
    protected function clean_old_url_stack() {
        $stack_time = $this->session->userdata('url_stack_time');
        if (!$stack_time || (time() - $stack_time > 3600)) {
            $this->session->unset_userdata('return_url_stack');
            $this->session->unset_userdata('url_stack_time');
        }
    }

    /**
     * Formats acceptés pour une pièce jointe, séparés par « | ».
     */
    protected function types_pieces_jointes() {
        $this->config->load('attachments', TRUE);
        return $this->config->item('allowed_file_types', 'attachments');
    }
}
