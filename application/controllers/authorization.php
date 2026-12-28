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
 * @filesource authorization.php
 * @package controllers
 */
/**
 * Authorization Management Controller
 *
 * Provides admin interface for managing the new authorization system:
 * - User roles management
 * - Role permissions management
 * - Data access rules management
 * - Audit log viewer
 *
 * @see /doc/plans/2025_authorization_refactoring_plan.md
 */
class Authorization extends MY_Controller {

    // Actions qui modifient des données : POST exigé (voir MY_Controller)
    protected $post_only_methods = array('delete_role');
    protected $controller = 'authorization';

    /**
     * Constructor
     */
    function __construct() {
        parent::__construct();

        // Setup from Gvv_Controller
        date_default_timezone_set("Europe/Paris");
        $this->load->library('session');
        $this->load->helper('url');
        $this->load->helper('form');
        $this->load->helper('form_elements');
        $this->session->set_userdata('requested_url', current_url());

        $this->load->library('DX_Auth');
        $this->lang->load('gvv');

        $this->dx_auth->check_login();

        $this->require_roles(['club-admin']);

        $this->load->model('authorization_model');
        $this->load->library('Gvv_Authorization');
    }

    /**
     * Dashboard - Overview of authorization system
     */
    function index() {
        // Bouton de retour
        $this->lang->load('tableaux_de_bord');
        $this->load->vars(['nav_back_url' => $this->session->userdata('nav_from_url') ?: 'welcome/section/admin_sys', 'nav_back_label' => $this->session->userdata('nav_from_label') ?: $this->lang->line('db_section_admin_sys')]);

        $data = array();
        $data['controller'] = $this->controller;
        $data['title'] = $this->lang->line('authorization_title');

        // Get system statistics
        $data['total_roles'] = count($this->authorization_model->get_all_roles());
        $data['total_users'] = $this->db->count_all('users');

        // Get recent audit log entries
        $data['recent_audits'] = $this->authorization_model->get_audit_log(array(), 10);

        load_last_view('authorization/dashboard', $data);
    }

    /**
     * Manage user roles - List all users and their roles
     */
    function user_roles($message = '') {
        // Bouton de retour
        $this->lang->load('tableaux_de_bord');
        $this->load->vars(['nav_back_url' => 'authorization', 'nav_back_label' => $this->lang->line('authorization_title')]);

        $data = array();
        $data['controller'] = $this->controller;
        $data['title'] = $this->lang->line('authorization_users');
        $data['message'] = $message;

        // Get all users with their roles
        $this->db->select('u.id, u.username, u.email, m.mnom, m.mprenom');
        $this->db->from('users u');
        $this->db->join('membres m', 'u.username = m.mlogin', 'left');
        $this->db->order_by('u.username', 'ASC');
        $query = $this->db->get();
        $users = $query->result_array();

        // Get roles for each user (across ALL sections)
        foreach ($users as &$user) {
            $user['roles'] = $this->authorization_model->get_user_roles($user['id'], NULL);
        }

        $data['users'] = $users;
        $data['all_roles'] = $this->authorization_model->get_all_roles();
        $data['sections'] = $this->db->get('sections')->result_array();

        load_last_view('authorization/user_roles', $data);
    }

    /**
     * Get user roles - AJAX endpoint for updating UI
     */
    function get_user_roles() {
        if (!$this->input->is_ajax_request()) {
            show_404();
        }

        $user_id = $this->input->get('user_id');

        if (!$user_id) {
            echo json_encode(array('success' => FALSE, 'message' => 'Missing user_id'));
            return;
        }

        // Get ALL roles for this user across ALL sections
        // Pass NULL as section_id to get all roles
        $roles = $this->authorization_model->get_user_roles($user_id, NULL);

        echo json_encode(array('success' => TRUE, 'roles' => $roles));
    }

    /**
     * Edit user roles - AJAX endpoint
     */
    function edit_user_roles() {
        if (!$this->input->is_ajax_request()) {
            show_404();
        }

        $user_id = $this->input->post('user_id');
        $types_roles_id = $this->input->post('types_roles_id');
        $section_id = $this->input->post('section_id');
        $action = $this->input->post('action'); // 'grant' or 'revoke'

        // Log the received parameters for debugging
        log_message('debug', 'edit_user_roles called with: user_id=' . var_export($user_id, true) . ', types_roles_id=' . var_export($types_roles_id, true) . ', section_id=' . var_export($section_id, true) . ', action=' . var_export($action, true));

        if (!$user_id || !$types_roles_id) {
            echo json_encode(array('success' => FALSE, 'message' => $this->lang->line('authorization_missing_required_fields')));
            return;
        }

        if (!$action || !in_array($action, array('grant', 'revoke'))) {
            echo json_encode(array('success' => FALSE, 'message' => $this->lang->line('authorization_invalid_action')));
            return;
        }

        // Validate section_id - it must be provided (0 for cross-section, or specific section ID)
        if ($section_id === '' || $section_id === 'null' || $section_id === NULL || $section_id === 'undefined') {
            echo json_encode(array('success' => FALSE, 'message' => $this->lang->line('authorization_missing_required_fields')));
            return;
        }

        // Convert section_id to integer
        $section_id = (int)$section_id;

        $current_user_id = $this->dx_auth->get_user_id();

        try {
            // Check if the library is loaded
            if (!isset($this->gvv_authorization)) {
                log_message('error', 'Gvv_Authorization library not loaded');
                echo json_encode(array('success' => FALSE, 'message' => $this->lang->line('authorization_error_occurred')));
                return;
            }

        // Check if the role is global or section-scoped
        $role = $this->authorization_model->get_role($types_roles_id);
        if (!$role) {
            echo json_encode(array('success' => FALSE, 'message' => $this->lang->line('authorization_role_not_found')));
            return;
        }

        if ($action === 'revoke' && $this->gvv_authorization->est_dernier_administrateur($user_id, $types_roles_id)) {
            echo json_encode(array('success' => FALSE, 'message' => $this->lang->line('authorization_last_admin')));
            return;
        }

        if ($section_id == -1) {
            // "Toutes sections" - only applies to section roles, not global roles
            if ($role['scope'] === 'global') {
                echo json_encode(array('success' => FALSE, 'message' => $this->lang->line('authorization_all_sections_not_global')));
                return;
            }

            $this->db->select('id');
            $this->db->from('sections');
            $this->db->where('id !=', 0); // Exclude the dummy section 0
            $this->db->where('id !=', 89); // Exclude the "Toutes sections" meta-section
            $query = $this->db->get();
            $sections = $query->result_array();

            foreach ($sections as $section) {
                if ($action === 'grant') {
                    $this->gvv_authorization->grant_role($user_id, $types_roles_id, $section['id'], $current_user_id, NULL);
                } else {
                    $this->gvv_authorization->revoke_role($user_id, $types_roles_id, $section['id'], $current_user_id);
                }
            }
            $result = TRUE;
            $message = $action === 'grant' ? $this->lang->line('authorization_role_granted_all_sections')
                : $this->lang->line('authorization_role_removed_all_sections');
        } else {
            // Special handling for global roles
            if ($role['scope'] === 'global') {
                // For global roles, section_id should be NULL (not 0)
                // Frontend sends 0, so convert it to NULL
                $global_section_id = NULL;

                if ($action === 'grant') {
                    // For global roles, grant with section_id = NULL
                    // But check if user already has it in ANY section
                    $existing_roles = $this->authorization_model->get_user_roles($user_id, NULL, TRUE);
                    $has_role = false;
                    foreach ($existing_roles as $existing_role) {
                        if ($existing_role['types_roles_id'] == $types_roles_id) {
                            $has_role = true;
                            break;
                        }
                    }

                    if ($has_role) {
                        $result = TRUE;
                        $message = $this->lang->line('authorization_role_already_assigned');
                    } else {
                        log_message('info', 'edit_user_roles: Granting global role - user_id=' . $user_id . ', types_roles_id=' . $types_roles_id);
                        $result = $this->gvv_authorization->grant_role($user_id, $types_roles_id, $global_section_id, $current_user_id, NULL);

                        if ($result === 'EXISTS') {
                            $message = $this->lang->line('authorization_role_already_assigned');
                            $result = TRUE;
                        } else if ($result === TRUE) {
                            $message = $this->lang->line('authorization_role_granted');
                        } else {
                            $message = $this->lang->line('authorization_error_granting_role');
                        }
                    }
                } else if ($action === 'revoke') {
                    // For global roles, revoke from ALL sections where user has it
                    log_message('info', 'edit_user_roles: Revoking global role from all sections - user_id=' . $user_id . ', types_roles_id=' . $types_roles_id);
                    $existing_roles = $this->authorization_model->get_user_roles($user_id, NULL, TRUE);
                    $revoked_count = 0;
                    foreach ($existing_roles as $existing_role) {
                        if ($existing_role['types_roles_id'] == $types_roles_id) {
                            if ($this->gvv_authorization->revoke_role($user_id, $types_roles_id, $existing_role['section_id'], $current_user_id)) {
                                $revoked_count++;
                            }
                        }
                    }
                    $result = $revoked_count > 0;
                    $message = $result ? $this->lang->line('authorization_role_removed') : $this->lang->line('authorization_role_not_assigned');
                } else {
                    $result = FALSE;
                    $message = $this->lang->line('authorization_invalid_action');
                }
            } else {
                // Normal section-scoped role handling
                if ($action === 'grant') {
                    log_message('info', 'edit_user_roles: Attempting grant - user_id=' . $user_id . ', types_roles_id=' . $types_roles_id . ', section_id=' . $section_id . ', current_user_id=' . $current_user_id);
                    $result = $this->gvv_authorization->grant_role($user_id, $types_roles_id, $section_id, $current_user_id, NULL);

                    if ($result === 'EXISTS') {
                        $message = $this->lang->line('authorization_role_already_assigned');
                        $result = TRUE; // Not an error, just already exists
                    } else if ($result === TRUE) {
                        $message = $this->lang->line('authorization_role_granted');
                    } else {
                        $message = $this->lang->line('authorization_error_granting_role');
                    }
                } else if ($action === 'revoke') {
                    log_message('info', 'edit_user_roles: Attempting revoke - user_id=' . $user_id . ', types_roles_id=' . $types_roles_id . ', section_id=' . $section_id . ', current_user_id=' . $current_user_id);
                    $result = $this->gvv_authorization->revoke_role($user_id, $types_roles_id, $section_id, $current_user_id);
                    $message = $result ? $this->lang->line('authorization_role_removed') : $this->lang->line('authorization_role_not_assigned');
                } else {
                    $result = FALSE;
                    $message = $this->lang->line('authorization_invalid_action');
                }
            }
        }

        log_message('debug', 'edit_user_roles result: ' . ($result ? 'success' : 'failure') . ', message: ' . $message);

        } catch (Exception $e) {
            log_message('error', 'edit_user_roles exception: ' . $e->getMessage());
            log_message('error', 'Exception trace: ' . $e->getTraceAsString());
            $result = FALSE;
            $message = $this->lang->line('authorization_error_occurred');
        }

        $roles = $this->authorization_model->get_user_roles($user_id, NULL);
        echo json_encode(array('success' => $result, 'message' => $message, 'roles' => $roles));
    }

    /**
     * Manage roles - List all roles
     */
    function roles() {
        // Bouton de retour
        $this->lang->load('tableaux_de_bord');
        $this->load->vars(['nav_back_url' => 'authorization', 'nav_back_label' => $this->lang->line('authorization_title')]);

        $data = array();
        $data['controller'] = $this->controller;
        $data['title'] = $this->lang->line('authorization_roles');
        $data['message'] = $this->session->flashdata('message') ?: '';

        // Get all roles
        $data['roles'] = $this->authorization_model->get_all_roles();

        load_last_view('authorization/roles', $data);
    }

    /**
     * Manage role members - show who has a given role and allow add/remove
     */
    function role_members($role_id = NULL) {
        // Bouton de retour
        $this->lang->load('tableaux_de_bord');
        $this->load->vars(['nav_back_url' => 'authorization/roles', 'nav_back_label' => $this->lang->line('authorization_roles')]);

        if (!$role_id) {
            redirect('authorization/roles');
        }

        $role = $this->authorization_model->get_role($role_id);
        if (!$role) {
            show_404();
        }

        // Un rôle global est attribué sans section : la section active ne
        // filtre ni la liste ni les ajouts.
        $is_global = $role['scope'] === 'global';
        $current_section_id = $is_global ? 0 : (int)$this->session->userdata('section');

        $data = array();
        $data['controller'] = $this->controller;
        $data['title'] = $this->lang->line('authorization_role_members');
        $data['is_global'] = $is_global;
        $data['role'] = $role;
        $data['current_section_id'] = $current_section_id ?: NULL;
        $data['members'] = $this->authorization_model->get_users_with_role($role_id, $current_section_id ?: NULL);
        $data['sections'] = $this->authorization_model->get_all_sections();
        $data['all_users'] = $this->authorization_model->get_all_users_for_selection();

        load_last_view('authorization/role_members', $data);
    }

    /**
     * Manage data access rules
     */
    function data_access_rules($types_roles_id = NULL, $message = '') {
        // Bouton de retour
        $this->lang->load('tableaux_de_bord');
        $this->load->vars(['nav_back_url' => 'authorization/roles', 'nav_back_label' => $this->lang->line('authorization_roles')]);

        $data = array();
        $data['controller'] = $this->controller;
        $data['title'] = $this->lang->line('authorization_data_access_rules');
        $data['message'] = $message;

        if ($types_roles_id === NULL) {
            // Show role selector
            $data['roles'] = $this->authorization_model->get_all_roles();
            load_last_view('authorization/select_role_data', $data);
            return;
        }

        // Get role details
        $data['role'] = $this->authorization_model->get_role($types_roles_id);
        if (!$data['role']) {
            show_404();
        }

        // Get data access rules for this role
        $data['rules'] = $this->authorization_model->get_data_access_rules($types_roles_id, '*');

        // Get all tables for dropdown
        $data['available_tables'] = $this->_get_available_tables();

        load_last_view('authorization/data_access_rules', $data);
    }

    /**
     * Add data access rule - AJAX endpoint
     */
    function add_data_access_rule() {
        if (!$this->input->is_ajax_request()) {
            show_404();
        }

        $types_roles_id = $this->input->post('types_roles_id');
        $table_name = $this->input->post('table_name');
        $access_scope = $this->input->post('access_scope');
        $field_name = $this->input->post('field_name');
        $section_field = $this->input->post('section_field');
        $description = $this->input->post('description');

        if (!$types_roles_id || !$table_name || !$access_scope) {
            echo json_encode(array('success' => FALSE, 'message' => 'Missing required parameters'));
            return;
        }

        $result = $this->authorization_model->add_data_access_rule(
            $types_roles_id,
            $table_name,
            $access_scope,
            $field_name,
            $section_field,
            $description
        );

        $message = $result ? 'Data access rule added successfully' : 'Rule already exists or error occurred';

        echo json_encode(array('success' => $result, 'message' => $message));
    }

    /**
     * Remove data access rule - AJAX endpoint
     */
    function remove_data_access_rule() {
        if (!$this->input->is_ajax_request()) {
            show_404();
        }

        $rule_id = $this->input->post('rule_id');

        if (!$rule_id) {
            echo json_encode(array('success' => FALSE, 'message' => 'Missing rule ID'));
            return;
        }

        $result = $this->authorization_model->remove_data_access_rule($rule_id);
        $message = $result ? 'Data access rule removed successfully' : 'Error removing rule';

        echo json_encode(array('success' => $result, 'message' => $message));
    }
    
    /**
     * Edit an existing role.
     * For system roles, only the description can be changed.
     */
    function edit_role($types_roles_id) {
        $role = $this->authorization_model->get_role($types_roles_id);

        if (!$role) {
            show_404();
        }

        if ($this->input->post()) {
            $description = $this->input->post('description');

            if (!$description) {
                $data = array();
                $data['controller'] = $this->controller;
                $data['title'] = $this->lang->line('authorization_edit_role');
                $data['message'] = $this->lang->line('authorization_missing_required_fields');
                $data['role'] = array_merge($role, array('description' => $description));
                $data['mode'] = 'edit';
                load_last_view('authorization/bs_role_form', $data);
                return;
            }

            if ($role['is_system_role']) {
                // System roles: only the description is editable
                $result = $this->authorization_model->update_role_description($types_roles_id, $description);
            } else {
                $nom = $this->input->post('nom');
                $scope = $this->input->post('scope');
                $translation_key = $this->input->post('translation_key');

                if (!$nom || !$scope) {
                    $data = array();
                    $data['controller'] = $this->controller;
                    $data['title'] = $this->lang->line('authorization_edit_role');
                    $data['message'] = $this->lang->line('authorization_missing_required_fields');
                    $data['role'] = array_merge($role, array('nom' => $nom, 'description' => $description, 'scope' => $scope, 'translation_key' => $translation_key));
                    $data['mode'] = 'edit';
                    load_last_view('authorization/bs_role_form', $data);
                    return;
                }

                $result = $this->authorization_model->update_role($types_roles_id, $nom, $description, $scope, $translation_key);
            }

            if ($result) {
                $this->session->set_flashdata('message', $this->lang->line('authorization_role_updated'));
                redirect('authorization/roles');
            } else {
                $data = array();
                $data['controller'] = $this->controller;
                $data['title'] = $this->lang->line('authorization_edit_role');
                $data['message'] = $this->lang->line('authorization_error_updating_role');
                $data['role'] = $role;
                $data['mode'] = 'edit';
                load_last_view('authorization/bs_role_form', $data);
            }
        } else {
            $data = array();
            $data['controller'] = $this->controller;
            $data['title'] = $this->lang->line('authorization_edit_role');
            $data['role'] = $role;
            $data['mode'] = 'edit';
            load_last_view('authorization/bs_role_form', $data);
        }
    }
    
    /**
     * Delete a role
     */
    function delete_role($types_roles_id) {
        $role = $this->authorization_model->get_role($types_roles_id);

        if (!$role) {
            redirect('authorization/roles/' . $this->lang->line('authorization_role_not_found'));
        }

        if ($role['is_system_role']) {
            redirect('authorization/roles/' . $this->lang->line('authorization_cannot_delete_system_role'));
        }

        // Check if role is in use
        $users_with_role = $this->authorization_model->get_users_with_role($types_roles_id, NULL, FALSE);
        if (!empty($users_with_role)) {
            $message = sprintf($this->lang->line('authorization_cannot_delete_role_in_use'), count($users_with_role));
            redirect('authorization/roles/' . $message);
        }

        $result = $this->authorization_model->delete_role($types_roles_id);
        
        if ($result) {
            redirect('authorization/roles/' . $this->lang->line('authorization_role_deleted'));
        } else {
            redirect('authorization/roles/' . $this->lang->line('authorization_error_deleting_role'));
        }
    }

    /**
     * View audit log
     */
    function audit_log($page = 0) {
        // Bouton de retour
        $this->lang->load('tableaux_de_bord');
        $this->load->vars(['nav_back_url' => 'authorization', 'nav_back_label' => $this->lang->line('authorization_title')]);

        $data = array();
        $data['controller'] = $this->controller;
        $data['title'] = $this->lang->line('authorization_audit_log');

        $per_page = 50;
        $offset = $page * $per_page;

        $actions = array('grant_role', 'revoke_role', 'access_denied');
        $data['utilisateurs'] = array_column($this->db->select('id, username')
            ->order_by('username')->get('users')->result_array(), 'username', 'id');
        $criteres = filtre_recevoir('authorization_audit_log', array(
            'action_type' => $actions,
            'user_id' => filtre_proposes($data['utilisateurs'])));
        $filters = array_filter(array(
            'action_type' => $criteres['action_type'],
            'target_user_id' => $criteres['user_id']));

        // Get audit log entries
        $data['audit_log'] = $this->authorization_model->get_audit_log($filters, $per_page, $offset);
        $data['page'] = $page;
        $data['per_page'] = $per_page;
        $data['criteres'] = $criteres;
        $data['actions'] = array();
        foreach ($actions as $action) {
            $data['actions'][$action] = $this->lang->line('authorization_' . $action);
        }

        load_last_view('authorization/audit_log', $data);
    }

    /**
     * Get list of available tables
     * @return array
     */
    private function _get_available_tables() {
        $query = $this->db->query('SHOW TABLES');
        $tables = array();

        foreach ($query->result_array() as $row) {
            $tables[] = array_values($row)[0];
        }

        sort($tables);
        return $tables;
    }

}
