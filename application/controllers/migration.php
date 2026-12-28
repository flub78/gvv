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
 * Migration de la base de données
 *
 * @filesource migration.php
 * @package controllers
 *
 * Playwright tests:
 *   - npx playwright test tests/migration-test.spec.js
 *
 */
set_include_path(getcwd() . "/..:" . get_include_path());
class Migration extends CI_Controller {
    protected $controller = "migration";
    protected $unit_test = FALSE;

    /**
     * Constructor
     */
    function __construct() {
        parent::__construct();

        // Check if user is logged in or not
        if (! $this->dx_auth->is_logged_in()) {
            redirect("auth/login");
        }
        $this->dx_auth->check_uri_permissions();

        // Migrer la base (y compris la ramener à un niveau ancien, qui
        // supprime des tables et des colonnes) et afficher la configuration
        // PHP sont réservés aux administrateurs du club.
        $this->load->library('Gvv_Authorization');
        if (!$this->dx_auth->is_admin()
            && !$this->gvv_authorization->has_role($this->dx_auth->get_user_id(), 'club-admin', NULL)) {
            $this->dx_auth->deny_access();
        }

        $this->load->library('Database');
        $this->load->helper('file');
        $this->load->library('migration');
        $this->config->load('migration');

        // Bouton retour → tableau de bord Administration système
        $this->lang->load('tableaux_de_bord');
        $this->load->vars([
            'nav_back_url'   => $this->session->userdata('nav_from_url')   ?: 'welcome/section/admin_sys',
            'nav_back_label' => $this->session->userdata('nav_from_label') ?: $this->lang->line('db_section_admin_sys'),
        ]);
    }

    /**
     * Fait migrer la base vers une version données
     */
    public function to_level() {
        $target_level = $this->input->post('target_level');
        $program_level = $this->input->post('program_level');
        $base_level = $this->input->post('base_level');

        gvv_info ("Migration: depuis $base_level vers $target_level");

        if ($target_level != $base_level) {
            // Choix à faire par l'administrateur avant de migrer
            $this->load->library('migration_prealables');
            $doublons = $this->migration_prealables->doublons_email(
                (int) $this->migration->get_version(), (int) $target_level);
            if (!empty($doublons)) {
                load_last_view('migration/doublons_email', array(
                    'doublons' => $doublons,
                    'target_level' => $target_level,
                ));
                return;
            }
            try {
                # TRUE if already latest, FALSE if failed, int if upgraded
                if (! $this->migration->version($target_level)) {
                    echo "Migration to $target_level" . br();
                    show_error($this->migration->error_string());
                    return;
                }
            } catch (Throwable $e) {
                $msg = "Échec de la migration depuis $base_level vers $target_level : " . $e->getMessage();
                gvv_error("Migration: $msg");
                show_error($msg);
                return;
            }
            gvv_info("Migration: migration effectuée vers le niveau $target_level");
            $reached_level = $this->migration->get_version();
            if ($target_level != $reached_level) {
                gvv_error ("Migration: échec de la migration au niveau $target_level, niveau atteint $reached_level");
            } else {
                gvv_info ("Migration: succès de la migration au niveau $target_level");
            }
        }
        redirect(controller_url($this->controller));        
    }
    
    
    /**
     * Adresses email partagées : garde chaque adresse sur la fiche choisie
     * et l'efface des autres, puis revient à la page de migration.
     */
    public function doublons_email() {
        if (strtoupper($this->input->server('REQUEST_METHOD')) !== 'POST') {
            redirect(controller_url($this->controller));
        }
        $emails = (array) $this->input->post('email');
        $gardes = (array) $this->input->post('garde');
        $this->load->library('migration_prealables');
        $effacees = 0;
        $erreurs = array();
        foreach ($emails as $i => $email) {
            if (!isset($gardes[$i]) || $gardes[$i] === '') {
                continue;
            }
            try {
                $effacees += $this->migration_prealables->garder_email(
                    $email, $gardes[$i]);
            } catch (Exception $e) {
                $erreurs[] = $e->getMessage();
            }
        }
        $this->lang->load('migration');
        $message = sprintf($this->lang->line('migration_doublons_corriges'),
            $effacees);
        if ($erreurs) {
            $message .= ' ' . implode(' ', $erreurs);
        }
        $this->session->set_flashdata('migration_doublons', $message);
        redirect(controller_url($this->controller));
    }

    public function index() {
        $program_level = $this->config->item('migration_version');
        $data ['program_level'] = $program_level;
        $data ['base_level'] = $this->migration->get_version();

        $levels = array ();
        for($i = $program_level; $i >= 1; $i --) {
            $levels [$i] = $i;
        }
        $data ['levels'] = $levels;
        $this->load->library('operations_serveur');
        $data ['operations_a_faire'] = $this->operations_serveur->a_faire_sur_ce_serveur();

        load_last_view('migration/avant', $data);
    }

    /**
     * Just display phpinfo
     */
    public function info() {
        // Sans l'environnement ni les variables : ils contiennent les cookies
        // de session et parfois des secrets du serveur
        phpinfo(INFO_GENERAL | INFO_CONFIGURATION | INFO_MODULES);
    }
}