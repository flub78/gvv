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
 * File: avion.php
 * controleur de gestion des droits
 *
 */
include ('./application/libraries/Gvv_Controller.php');

class Backend extends GVV_Controller {
    protected $controller = 'backend';
    protected $model = 'dx_auth/users';
    protected $back_dashboard = 'welcome/section/admin_sys';
    function __construct() {
        parent::__construct();

        $this->load->library('Table');
        $this->load->library('Pagination');
        $this->load->library('DX_Auth');

        $this->load->helper('form');
        $this->load->helper('url');

        $this->require_roles(['club-admin']);

        $this->lang->load('auth');
    }

    /**
     * Génération des éléments à passer au formulaire en cas de création,
     * modification ou réaffichage après erreur.
     */
    function form_static_element($action) {
        parent::form_static_element($action);
        // L'empreinte lue avec le compte ne sert pas au formulaire
        unset($this->data ['password']);
    }
    function index() {
        $this->users();
    }

    /**
     * La liste des comptes est celle de users()
     */
    function page($premier = 0, $message = '', $selection = array()) {
        redirect('backend/users');
    }
    function users($offset = 0) {
        $this->load->model('dx_auth/users', 'users');

        // Search checkbox in post array
        foreach ( $_POST as $key => $value ) {
            // If checkbox found
            if (substr($key, 0, 9) == 'checkbox_') {
                // If ban button pressed
                if (isset($_POST ['ban'])) {
                    // Ban user based on checkbox value (id)
                    $this->users->ban_user($value);
                }                 // If unban button pressed
                else if (isset($_POST ['unban'])) {
                    // Unban user
                    $this->users->unban_user($value);
                }
            }
        }

        /* Showing page to user */

        // Number of record showing per page
        if ($this->config->item('ajax')) {
            $row_count = 1000000;
        } else {
            $row_count = 100;
        }

        // Filtré, tout tient sur une page
        $data = $this->suivi_mots_de_passe();
        $filtre = $data ['role'] || $data ['etat'] !== '';
        if ($filtre) {
            $offset = 0;
            $row_count = 1000000;
        }

        // Get all users
        $data ['users'] = $this->users->get_all($offset, $row_count)->result();
        if ($filtre) {
            $data ['users'] = $this->filtrer($data ['users'], $data);
        }

        // Pagination config
        $p_config ['base_url'] = base_url() . '/index.php/backend/users/';
        $p_config ['uri_segment'] = 3;
        $p_config ['num_links'] = 2;
        $p_config ['total_rows'] = $this->users->get_all()->num_rows();
        $p_config ['per_page'] = $row_count;

        // Init pagination
        $this->pagination->initialize($p_config);
        // Create pagination links
        $data ['pagination'] = $filtre ? '' : $this->pagination->create_links();

        // Load view
        load_last_view('backend/users', $data);
    }

    /** États proposés par le filtre de la liste */
    private $etats = array('ancien', 'exige', 'inactif', 'jamais');

    /**
     * Suivi des mots de passe et filtres demandés, pour la liste.
     *
     * @return array suivi (par identifiant, voir Renouvellement_mot_de_passe),
     *         inactifs (identifiants), delai (mois), delai_actif, roles, role
     *         et etat (filtres, 0 et '' si absents)
     */
    private function suivi_mots_de_passe() {
        $renouvellement = new Renouvellement_mot_de_passe();
        $comptes = new Comptes_inactifs();
        // Base pas encore migrée : la liste s'affiche sans le suivi
        $migre = $this->dx_auth->mots_de_passe_migres();
        $actif = $comptes->delai();
        $delai = $actif ?: Comptes_inactifs::MOIS_PROPOSE;
        $roles = $renouvellement->roles();
        $criteres = filtre_recevoir('backend_users', array(
            'role' => filtre_proposes(array_column($roles, 'nom', 'id')),
            'etat' => $this->etats));
        return array(
            'suivi' => $migre ? $renouvellement->suivi() : array(),
            'inactifs' => $migre
                ? array_column($comptes->comptes($delai), 'id') : array(),
            'delai' => $delai,
            'delai_actif' => $actif !== NULL,
            'roles' => $roles,
            'role' => (int) $criteres['role'],
            'etat' => $criteres['etat'],
        );
    }

    /** Comptes qui ont le rôle et l'état choisis */
    private function filtrer(array $users, array $data) {
        $renouvellement = new Renouvellement_mot_de_passe();
        $titulaires = $data ['role']
            ? $renouvellement->titulaires($data ['role']) : NULL;
        return array_filter($users, function ($user) use ($data, $titulaires) {
            if ($titulaires !== NULL && ! in_array((int) $user->id, $titulaires, TRUE)) {
                return FALSE;
            }
            $suivi = isset($data ['suivi'][$user->id]) ? $data ['suivi'][$user->id] : NULL;
            switch ($data ['etat']) {
                case 'ancien':
                    return Mot_de_passe::est_ancien_format($user->password);
                case 'exige':
                    return $suivi && ($suivi->demande !== NULL || $suivi->echu);
                case 'inactif':
                    return in_array($user->id, $data ['inactifs']);
                case 'jamais':
                    return strpos((string) $user->last_login, '0000-00-00') === 0;
            }
            return TRUE;
        });
    }

    function unactivated_users() {
        $this->load->model('dx_auth/user_temp', 'user_temp');

        /* Database related */

        // If activate button pressed
        if ($this->input->post('activate')) {
            // Search checkbox in post array
            foreach ( $_POST as $key => $value ) {
                // If checkbox found
                if (substr($key, 0, 9) == 'checkbox_') {
                    // Check if user exist, $value is username
                    if ($query = $this->user_temp->get_login($value) and $query->num_rows() == 1) {
                        // Activate user
                        $this->dx_auth->activate($value, $query->row()->activation_key);
                    }
                }
            }
        }

        /* Showing page to user */

        // Get offset and limit for page viewing
        $offset = ( int ) $this->uri->segment(3);
        // Number of record showing per page
        $row_count = 10;

        // Get all unactivated users
        $data ['users'] = $this->user_temp->get_all($offset, $row_count)->result();

        // Pagination config
        $p_config ['base_url'] = '/backend/unactivated_users/';
        $p_config ['uri_segment'] = 3;
        $p_config ['num_links'] = 2;
        $p_config ['total_rows'] = $this->user_temp->get_all()->num_rows();
        $p_config ['per_page'] = $row_count;

        // Init pagination
        $this->pagination->initialize($p_config);
        // Create pagination links
        $data ['pagination'] = $this->pagination->create_links();

        // Load view
        load_last_view('backend/unactivated_users', $data);
    }

    /**
     * Vérifie que l'élément n'existe pas déjà en base de données
     *
     * @param unknown_type $id
     */
    function check_uniq($id) {
        // if (!$this->dx_auth->is_username_available($this->data['username']))
        if (! $this->dx_auth->is_username_available($id)) {
            $this->form_validation->set_message('check_uniq', $this->lang->line("gvv_error_duplicate_user"));
            return FALSE;
        } else {
            return $id;
        }
    }

    /**
     * Crée un nouvel élèment
     */
    function create() {

        // initialise les valeurs par défaut
        $data ['username'] = '';
        $data ['email'] = '';
        $data ['action'] = CREATION;
        load_last_view('backend/formView', $data);
    }

    /**
     * Supprime un élèment
     */
    function delete($id) {
        $this->load->model('dx_auth/users', 'users');
        $this->lang->load('users');

        // détruit en base
        $result = $this->users->delete_user($id);

        // Check if deletion was successful
        if ($result === TRUE) {
            // Set success message
            $this->session->set_flashdata('success', $this->lang->line('user_delete_success'));
        }
        // If deletion failed, error message is already set by the model
        // Don't override it!

        // réaffiche la liste (serait sympa de réafficher la même page)
        redirect("backend/users");
    }

    /**
     * Validation du formulaire d'édition
     */
    public function formValidation($action, $return_on_success = false) {
        // Validates the form entries
        $this->form_validation->set_error_delimiters('<div class="error">', '</div>');

        // definit les règles de validation et charge les données
        $config = array (
                array (
                        'field' => 'username',
                        'label' => $this->lang->line("auth_user_name"),
                        'rules' => 'trim|required|max_length[25]'
                ),
                array (
                        'field' => 'password',
                        'label' => $this->lang->line("auth_password"),
                        'rules' => ($action == CREATION) ? 'required' : ''
                ),
                array (
                        'field' => 'passconf',
                        'label' => $this->lang->line("auth_confirm_password"),
                        'rules' => 'callback_equal_password'
                ),
                array (
                        'field' => 'email',
                        'label' => $this->lang->line("auth_email"),
                        'rules' => 'trim|required|valid_email'
                )
        );

        if ($action == CREATION) {
            $config [0] ['rules'] .= '|callback_check_uniq';
        }
        $this->form_validation->set_rules($config);

        $fields = array (
                'username',
                'email'
        );
        foreach ( $fields as $field ) {
            $this->data [$field] = $this->input->post($field);
        }

        if ($this->form_validation->run()) {
            // get the processed data. It must not be done before because all the
            // processing is done by the run method.

            $password = $this->dx_auth->saisie_mot_de_passe('password');
            if ($action == CREATION) {
                $accepte = $this->dx_auth->register($this->data['username'], $password, $this->data['email']);
            } else {
                // Load Models
                $this->load->model('dx_auth/users', 'users');
                $id = $this->input->post('id');
                // Mot de passe laissé vide : inchangé
                $accepte = ($password === '') || $this->dx_auth->force_password($id, $password,
                    $this->data['username'], $this->data['email']);
                $accepte = $accepte && $this->users->set_user($id, $this->data);
            }
            if ($accepte) {
                redirect("backend/users");
                return;
            }
            if (!$this->dx_auth->get_auth_error()) {
                $this->data['message'] = $this->lang->line("gvv_error_saving_user");
            }
        }

        // Display the form again
        $this->form_static_element($action);
        if ($action != CREATION) {
            $this->data['id'] = $this->input->post('id');
        }
        load_last_view('backend/formView', $this->data);
    }

    /**
     * Vérifie que le mot de passe et la confirmation sont egaux
     *
     * @return boolean
     */
    public function equal_password() {
        $this->form_validation->set_message('equal_password', $this->lang->line("gvv_error_confirm_password"));
        return $this->dx_auth->saisie_mot_de_passe('password') === $this->dx_auth->saisie_mot_de_passe('passconf');
    }

    /**
     * Anonymize all user emails by replacing them with emails from membres table
     * Only callable in development mode
     *
     * @return void
     */
    // REMOVED: anonymize_all() - Function removed, use admin/anonymize_all_data instead
}
?>