<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

// Load Gvv_Controller base class
require_once(APPPATH . 'core/Gvv_Controller.php');

/**
 * Login_as Controller
 *
 * Permet aux administrateurs de se connecter en tant qu'un autre utilisateur
 * sans connaître son mot de passe. Utile pour les tests et le débogage.
 *
 * SÉCURITÉ : réservée à l'administrateur du club (rôle club-admin). La
 * session d'un autre administrateur du club ne peut pas être prise : la prise
 * de session ne donne aucun droit que l'administrateur n'a pas déjà.
 *
 * @package controllers
 */
class Login_as extends Gvv_Controller {

    protected $modification_level = 'club-admin';

    public function __construct() {
        parent::__construct();

        // Vérifier que l'utilisateur est admin
        // Les admins peuvent déjà modifier les mots de passe, donc cette fonctionnalité
        // ne leur donne pas plus de privilèges qu'ils n'ont déjà
        if (!$this->dx_auth->is_admin()) {
            show_error('Accès réservé aux administrateurs.', 403);
        }

        $this->load->model('dx_auth/users', 'users');
        $this->load->library('Gvv_Authorization');
    }

    /**
     * Rôle le plus élevé d'un compte, d'après ses rôles par section.
     */
    private function _role_principal($user_id) {
        $roles = array_column($this->gvv_authorization->get_user_roles((int) $user_id, NULL), 'role_name');
        foreach (array('club-admin', 'super-tresorier', 'tresorier', 'bureau', 'ca', 'planchiste', 'auto_planchiste', 'user') as $role) {
            if (in_array($role, $roles, TRUE)) {
                return $role;
            }
        }
        return $roles ? $roles[0] : '-';
    }

    /**
     * Page principale - Liste des utilisateurs
     */
    public function index() {
        $data = array();

        // Récupérer tous les utilisateurs avec leurs rôles
        $query = $this->users->get_all();
        $users = $query->result();

        // Récupérer les infos des membres pour afficher les noms complets
        $this->load->model('membres_model');

        $users_list = array();
        foreach ($users as $user) {
            $membre = $this->membres_model->get_by_id('mlogin', $user->username);
            $display_name = $user->username;
            if (!empty($membre) && !empty($membre['mprenom']) && !empty($membre['mnom'])) {
                $display_name = $membre['mprenom'] . ' ' . $membre['mnom'] . ' (' . $user->username . ')';
            }

            $role_name = $this->_role_principal($user->id);

            $users_list[] = array(
                'id' => $user->id,
                'username' => $user->username,
                'display_name' => $display_name,
                'email' => $user->email,
                'role_name' => $role_name,
                'est_admin' => $role_name === 'club-admin',
                'banned' => $user->banned
            );
        }

        // Trier par nom d'affichage
        usort($users_list, function($a, $b) {
            return strcasecmp($a['display_name'], $b['display_name']);
        });

        $data['users'] = $users_list;
        $data['current_user'] = $this->dx_auth->get_username();

        load_last_view('login_as', $data);
    }

    /**
     * Effectue le changement d'utilisateur
     *
     * @param string $username Le nom d'utilisateur cible
     */
    public function switch_to($username = null) {
        if (empty($username)) {
            // Récupérer depuis POST
            $username = $this->input->post('username');
        }

        if (empty($username)) {
            $this->session->set_flashdata('error', 'Veuillez sélectionner un utilisateur.');
            redirect('login_as');
            return;
        }

        // Récupérer l'utilisateur cible
        $query = $this->users->get_user_by_username($username);

        if ($query->num_rows() != 1) {
            $this->session->set_flashdata('error', 'Utilisateur non trouvé: ' . htmlspecialchars($username));
            redirect('login_as');
            return;
        }

        $target_user = $query->row();

        // Vérifier que l'utilisateur n'est pas banni
        if ($target_user->banned > 0) {
            $this->session->set_flashdata('error', 'Impossible de se connecter en tant qu\'un utilisateur banni.');
            redirect('login_as');
            return;
        }

        // La session d'un autre administrateur du club ne peut pas être prise
        if ($this->gvv_authorization->has_role((int) $target_user->id, 'club-admin', NULL)) {
            $this->session->set_flashdata('error', sprintf($this->lang->line('gvv_login_as_admin_refuse'), htmlspecialchars($username)));
            redirect('login_as');
            return;
        }

        // Vérifier que l'utilisateur cible est membre de la section courante
        $section_id = $this->session->userdata('section');
        if ($section_id) {
            $this->load->model('membres_model');
            $sections = $this->membres_model->registered_in_sections($username);
            if (!in_array(intval($section_id), $sections)) {
                $this->session->set_flashdata('error',
                    'L\'utilisateur ' . htmlspecialchars($username) . ' n\'est pas membre de la section courante.');
                redirect('login_as');
                return;
            }
        }

        // Sauvegarder l'utilisateur admin original pour le log
        $original_user = $this->dx_auth->get_username();

        // Logger l'action AVANT le changement de session
        $this->load->helper('log');
        gvv_log('info', "LOGIN_AS: '$original_user' se connecte en tant que '$username'");

        // Effectuer le changement de session (bypass du mot de passe)
        $this->dx_auth->_set_session($target_user, TRUE);

        // Message de succès
        $this->session->set_flashdata('success', 'Vous êtes maintenant connecté en tant que: ' . $username);

        // Rediriger vers la page d'accueil
        redirect('welcome');
    }
}
