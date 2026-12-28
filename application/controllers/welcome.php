<?php
if (! defined('BASEPATH'))
    exit('No direct script access allowed');

// Load Gvv_Controller base class
require_once(APPPATH . 'core/Gvv_Controller.php');

/**
 * GVV Gestion vol à voile
 * Copyright (C) 2011 Philippe Boissel & Frédéric Peignot
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <http://www.gnu.org/licenses/>.
 *
 * @filesource welcome.php
 * @package controllers
 *          Page d'acceuil
 *
 * Playwright tests:
 *   - npx playwright test tests/migration-test.spec.js
 *   - npx playwright test tests/resultat-par-sections.spec.js
 *   - npx playwright test tests/section-unique.spec.js
 */
class Welcome extends Gvv_Controller {

    function __construct() {
        parent::__construct();
        // Check if user is logged in or not
        $this->dx_auth->check_login();

        $this->require_roles(['user']);

        if ($this->config->item('calendar_id')) {
            gvv_debug('google account = ' . $this->config->item('calendar_id'));
            // Commenté ???
            // Uncaught Exception: Google PHP API Client requires the CURL PHP extension
            // $this->load->library('GoogleCal');
        }

        $this->load->helper('validation');
        $this->load->helper('markdown');
        // Store current URL to reload it after the certificate is granted
        $this->session->set_userdata('return_url', current_url());

        $this->lang->load('welcome');
        $this->lang->load('paiements_en_ligne');

        $this->load->library('migration');
        $this->config->load('migration');

        $this->load->model('clotures_model');
    }

    /**
     * Page d'accueil - Dashboard principal
     */
    public function index() {
        $data = $this->_prepare_dashboard_data();
        $this->push_return_url("welcome dashboard");
        // La page d'accueil n'appartient à aucune section : sans ceci, le bouton
        // "retour" des pages filles réutiliserait la section visitée
        // précédemment, restée en session, au lieu de revenir ici.
        $this->lang->load('tableaux_de_bord');
        $this->session->set_userdata('nav_from_url', 'welcome');
        $this->session->set_userdata('nav_from_label', $this->lang->line('db_btn_retour'));
        load_last_view('dashboard', $data);
    }

    /**
     * Sub-dashboard for a single section
     */
    public function section($name = 'user') {
        $allowed = array('user', 'flights', 'treasurer', 'formation', 'maintenance', 'admin_club', 'admin_sys', 'dev');
        if (!in_array($name, $allowed)) {
            redirect('welcome');
        }

        if ($name === 'dev') {
            if (!has_global_role('club-admin')) {
                redirect('welcome');
            }
        }

        // Mémoriser ce tableau de bord comme point de retour pour les pages de niveau inférieur
        $this->lang->load('tableaux_de_bord');
        $section_label_keys = array(
            'user'        => 'db_section_personal',
            'flights'     => 'db_section_flights',
            'treasurer'   => 'db_section_treasury',
            'formation'   => 'db_section_training',
            'maintenance' => 'db_section_maintenance',
            'admin_club'  => 'db_section_admin_club',
            'admin_sys'   => 'db_section_admin_sys',
            'dev'         => 'db_section_dev',
        );
        $label_key = isset($section_label_keys[$name]) ? $section_label_keys[$name] : 'db_btn_retour';
        $this->session->set_userdata('nav_from_url',   'welcome/section/' . $name);
        $this->session->set_userdata('nav_from_label', $this->lang->line($label_key));

        $data = $this->_section_data($name, $this->_prepare_dashboard_data());
        load_last_view('sub_dashboard', $data);
    }

    /**
     * Recherche dans le menu : cibles des tableaux de bord accessibles.
     *
     * Retourne en JSON les tableaux de bord que l'utilisateur peut ouvrir et
     * leurs cartes. Les vues sont générées puis lues, ce qui garantit de ne
     * proposer que ce que l'utilisateur verrait en les ouvrant. Les entrées
     * du menu sont lues par le navigateur dans la page elle-même.
     */
    public function recherche_menu() {
        $this->load->helper('recherche_menu');
        $this->lang->load('gvv');
        $base = $this->_prepare_dashboard_data();
        $accueil = $this->lang->line('gvv_menu_search_home');

        $html = $this->load->view('bs_dashboard', $base, TRUE);
        $res = array();
        foreach (recherche_menu_tuiles($html) as $tuile) {
            $tuile['chemin'] = $accueil;
            $res[] = $tuile;
            if (!preg_match('#welcome/section/(\w+)#', $tuile['url'], $m)) {
                continue;
            }
            $data = $this->_section_data($m[1], $base);
            $page = $this->load->view('bs_sub_dashboard', $data, TRUE);
            foreach (recherche_menu_cartes($page) as $carte) {
                $carte['chemin'] = $tuile['titre'];
                $res[] = $carte;
            }
        }

        // Pages sans emplacement : ni menu ni carte ne les montre
        $this->load->library('pages_statiques');
        $this->lang->load('pages');
        $chemin = $this->lang->line('pages_recherche_chemin');
        foreach ($this->pages_statiques->pages_sans_emplacement() as $p) {
            $res[] = array('titre' => $p['titre'], 'url' => $p['url'],
                'nouvel_onglet' => FALSE, 'chemin' => $chemin);
        }

        $this->output->set_content_type('application/json')
            ->set_output(json_encode($res));
    }

    /**
     * Données d'un sous-tableau de bord, à partir des données communes.
     */
    private function _section_data($name, $data) {
        $data['dashboard_section'] = $name;

        // Carte "Mes alarmes" de l'espace personnel : nombre d'alarmes actives
        if ($name === 'user' && $this->config->item('gestion_documentaire') && $this->db->table_exists('alarm_definitions')) {
            $this->load->library('Notification_manager');
            // Section active ; « Toutes » est enregistrée comme un identifiant sans section
            $alarm_section = (int) $this->session->userdata('section');
            if ($alarm_section && $this->db->where('id', $alarm_section)->count_all_results('sections') == 0) {
                $alarm_section = 0;
            }
            list($data['alarm_active_count'], $data['alarm_active_total']) = $this->notification_manager->active_counts_for(
                $data['username'], $alarm_section);
        }

        $this->load->model('dashboard_shortcuts_model');
        $this->load->helper('dashboard_shortcuts');
        $section_id = (int) $this->session->userdata('section');
        $shortcuts  = $this->dashboard_shortcuts_model->get_for_dashboard($name, $section_id > 0 ? $section_id : null);

        // Grouped by their 'section' sub-heading so bs_sub_dashboard.php can merge
        // each card into the matching existing section title, falling back to a
        // dedicated new section (or "Raccourcis" for uncategorized) — see
        // render_dashboard_shortcut_cards() in dashboard_shortcuts_helper.php.
        // Cartes des pages statiques placées sur ce tableau de bord, filtrées
        // par la règle d'accès des pages et rangées comme les raccourcis
        $this->load->library('pages_statiques');
        $shortcuts = array_merge($shortcuts,
            $this->pages_statiques->cartes($name));

        $data['shortcuts_by_section'] = array();
        foreach ($shortcuts as $s) {
            $key = (isset($s['section']) && trim((string) $s['section']) !== '') ? trim($s['section']) : '';
            $data['shortcuts_by_section'][$key][] = $s;
        }

        return $data;
    }

    /**
     * Prépare les données communes au dashboard principal et aux sous-dashboards
     */
    private function _prepare_dashboard_data() {
        $data = array();

        // Get current username
        $data['username'] = $this->dx_auth->get_username();

        // Récupérer le nom complet du membre si disponible
        $this->load->model('membres_model');
        $membre = $this->membres_model->get_by_id('mlogin', $data['username']);
        if (!empty($membre) && !empty($membre['mprenom']) && !empty($membre['mnom'])) {
            $data['user_name'] = $membre['mprenom'] . ' ' . $membre['mnom'];
        } else {
            $data['user_name'] = $data['username'];
        }

        // Comptes multi-sections pour le pilote courant
        $this->load->model('comptes_model');
        $this->load->model('sections_model');
        $this->load->model('ecritures_model');
        $raw_accounts = $this->comptes_model->get_pilote_comptes($data['username']);

        // Optimisation potentielle : calculer les soldes en batch si le modèle le permet,
        // sinon, revenir au comportement existant (une requête par compte).
        $account_ids = array();
        foreach ($raw_accounts as $account) {
            if (isset($account['id'])) {
                $account_ids[] = $account['id'];
            }
        }

        $balances_by_id = array();
        if (!empty($account_ids) && method_exists($this->ecritures_model, 'solde_comptes')) {
            // La méthode solde_comptes($ids) doit retourner un tableau [id_compte => solde]
            $balances_by_id = $this->ecritures_model->solde_comptes($account_ids);
        } else {
            // Fallback : comportement existant, une requête par compte
            foreach ($account_ids as $account_id) {
                $balances_by_id[$account_id] = $this->ecritures_model->solde_compte($account_id);
            }
        }

        foreach ($raw_accounts as &$account) {
            $account_id = isset($account['id']) ? $account['id'] : null;
            if ($account_id !== null && array_key_exists($account_id, $balances_by_id)) {
                $account['solde'] = $balances_by_id[$account_id];
            } else {
                // Par sécurité, si le solde est introuvable, conserver l'ancien comportement
                if ($account_id !== null) {
                    $account['solde'] = $this->ecritures_model->solde_compte($account_id);
                } else {
                    $account['solde'] = null;
                }
            }
        }
        unset($account);

        // Sections où le membre est actif : il y a le rôle 'user', le seul qui
        // permet d'y être en session. Ailleurs, il n'a qu'un ancien compte : ses
        // cartes n'apparaissent que s'il reste un solde (dashboard_comptes_helper).
        $this->load->helper('dashboard_comptes');
        $role_sections = array_flip($this->gvv_authorization->sections_with_user_role($this->user_id));
        foreach ($raw_accounts as &$account) {
            $actif_section = isset($role_sections[(int) $account['club']]);
            $account['actif_section'] = $actif_section;
            $account['carte_compte'] = dashboard_carte_compte_visible($account['solde'], $actif_section);
            $account['carte_approvisionnement'] = dashboard_carte_approvisionnement_visible($account['solde'], $actif_section);
        }
        unset($account);
        $data['user_accounts'] = $raw_accounts;

        // Active section data (gestion_planeurs, gestion_avions, libelle_menu_avions, …)
        $data['section'] = $this->sections_model->section();

        // Check user roles
        $raw_section_id = $this->session->userdata('section');
        $this->load->library('Gvv_Authorization');
        // When "Toutes" is selected, section_id doesn't match any real section.
        // Use NULL so has_role searches across all sections for cross-section checks.
        $q = $raw_section_id ? $this->db->where('id', (int)$raw_section_id)->get('sections') : NULL;
        $section_id = ($q && $q->num_rows() > 0) ? (int)$raw_section_id : NULL;
        $data['is_ca_any_section'] = $this->gvv_authorization->has_role($this->user_id, 'ca', NULL);
        $data['is_ca'] = $this->gvv_authorization->has_role($this->user_id, 'ca', $section_id);
        $data['is_bureau'] = $this->gvv_authorization->has_role($this->user_id, 'bureau', $section_id);
        $data['is_instructeur'] = $this->gvv_authorization->has_role($this->user_id, 'instructeur', $section_id);
        // Global check: treasurer accordion and read menu visible in all sections
        $data['is_treasurer'] = $this->gvv_authorization->has_role($this->user_id, 'tresorier', NULL);
        // Section-specific: write capabilities only for the current section
        $data['is_treasurer_in_section'] = $this->gvv_authorization->has_role($this->user_id, 'tresorier', $section_id);
        $data['is_mecano'] = $this->gvv_authorization->has_role($this->user_id, 'mecano', $section_id);
        $data['is_planchiste'] = $this->gvv_authorization->has_role($this->user_id, 'planchiste', $section_id);
        $data['is_auto_planchiste'] = $this->gvv_authorization->has_role($this->user_id, 'auto_planchiste', $section_id);
        $data['is_pilote_rem'] = $this->gvv_authorization->has_role($this->user_id, 'pilote_rem', $section_id);
        $data['is_backup_db'] = $this->gvv_authorization->has_role($this->user_id, 'backup_db', NULL);
        $data['is_admin'] = $this->gvv_authorization->has_role($this->user_id, 'club-admin', NULL);
        // Avertit les administrateurs d'une clé de chiffrement publiée (installation ancienne)
        $data['public_encryption_key'] = $data['is_admin']
            && MY_Security::is_public_encryption_key($this->config->item('encryption_key'));
        // Opérations serveur à faire (conception multi-clubs §14, EF41)
        if ($data['is_admin']) {
            $this->load->library('operations_serveur');
        }
        $data['operations_a_faire'] = $data['is_admin'] ? $this->operations_serveur->a_faire_sur_ce_serveur() : array();
        // Formation visibility: CA anywhere grants cross-section read access to formations.
        // In a specific section, instructeur and rp also qualify.
        $data['can_view_formation'] = $this->gvv_authorization->has_any_role(
            $this->user_id, ['ca', 'club-admin'], NULL
        ) || ($section_id !== NULL && $this->gvv_authorization->has_any_role(
            $this->user_id, ['instructeur', 'rp'], $section_id
        ));

        // Développement et tests, corrections des données du club :
        // administrateur du club ; outils hors de la base du club :
        // administrateur d'une instance indépendante (EF16)
        $data['is_dev_authorized'] = has_global_role('club-admin');
        $data['outils_installation'] = outils_installation_accessibles();
        $data['corrections_club'] = peut_corriger_donnees_club();

        // Paiements possibles, une entrée par section où le pilote a un compte :
        // bar si la section a has_bar=1 et que le pilote y est actif,
        // approvisionnement si has_approvisio_par_cb=1, HelloAsso activé, et que
        // le pilote y est actif ou débiteur. Pour une section où il est actif,
        // la carte bascule la section active avant d'ouvrir le paiement
        // (compta/aller_section) ; ailleurs, la page de paiement reçoit la
        // section (paiements_en_ligne/demande/<section>).
        $data['payment_sections'] = array();
        if (!empty($data['user_accounts'])) {
            $this->load->model('paiements_en_ligne_model');
            foreach ($data['user_accounts'] as $account) {
                $section_id = (int) $account['club'];
                $section_row = $this->db->where('id', $section_id)->get('sections')->row_array();
                $has_bar            = !empty($section_row['has_bar']) && !empty($section_row['bar_account_id'])
                    && $account['actif_section'];
                $enabled            = $this->paiements_en_ligne_model->get_config('helloasso', 'enabled', $section_id) === '1';
                $has_approvisio_par_cb = !empty($section_row['has_approvisio_par_cb']) && $enabled
                    && $account['carte_approvisionnement'];
                if ($has_bar || $has_approvisio_par_cb) {
                    $data['payment_sections'][] = array(
                        'section_id'           => $section_id,
                        'section_name'         => $account['section_name'],
                        'actif_section'        => $account['actif_section'],
                        'has_bar'              => $has_bar,
                        'has_approvisio_par_cb' => $has_approvisio_par_cb,
                    );
                }
            }
        }

        // Cartes "Payer ma cotisation", quelle que soit la section active : une
        // par section où le pilote est actif et qui propose un produit de
        // cotisation en vigueur, tant que la cotisation de l'année cible
        // (année suivante en décembre, année courante sinon) n'est pas payée.
        // Comme pour l'approvisionnement, la carte bascule la section active
        // avant d'ouvrir le paiement (compta/aller_section).
        $data['cotisation_sections'] = array();
        if (!empty($data['user_accounts'])
            && $this->db->table_exists('produits')
            && $this->db->field_exists('produit_id', 'tarifs')) {
            $annee_cible = ((int) date('m') === 12) ? (int) date('Y') + 1 : (int) date('Y');
            $this->load->model('licences_model');
            if (!$this->licences_model->check_cotisation_exists($data['username'], $annee_cible)) {
                $today = date('Y-m-d');
                foreach ($data['user_accounts'] as $account) {
                    if (!$account['actif_section']) continue;
                    $cotisation_count = (int) $this->db
                        ->from('tarifs')
                        ->join('produits', 'produits.id = tarifs.produit_id')
                        ->where('produits.club', (int) $account['club'])
                        ->where('produits.is_cotisation', 1)
                        ->where('tarifs.date <=', $today)
                        ->count_all_results();
                    if ($cotisation_count > 0) {
                        $data['cotisation_sections'][] = array(
                            'section_id'   => (int) $account['club'],
                            'section_name' => $account['section_name'],
                        );
                    }
                }
            }
        }

        // Configuration options
        $data['show_calendar'] = ($this->config->item('url_gcalendar') != '');
        $data['ticket_management_active'] = $this->config->item('ticket_management') == true;

        // Formations du pilote (si gestion formations activée)
        $data['user_formations'] = array();
        if ($this->config->item('gestion_formations')) {
            $this->load->model('formation_inscription_model');
            // Récupérer les formations ouvertes et clôturées récemment (derniers 6 mois)
            $formations = $this->formation_inscription_model->get_by_pilote($data['username']);
            $date_limite = date('Y-m-d', strtotime('-6 months'));
            $data['user_formations'] = array_filter($formations, function($f) use ($date_limite) {
                return $f['statut'] === 'ouverte' || 
                       ($f['statut'] === 'cloturee' && $f['date_cloture'] >= $date_limite);
            });
        }

        // Messages du jour (MOTD) : section repliable du dashboard principal
        $this->load->model('motd_model');
        $this->load->model('motd_replies_model');
        $this->load->model('motd_user_prefs_model');
        $motd_prefs = $this->motd_user_prefs_model->get_prefs($data['username']);
        $data['motd_sort_by'] = $motd_prefs['sort_by'];
        $motd_messages = $this->motd_model->active_messages_for_user($data['username'], $motd_prefs['sort_by'], TRUE);
        $motd_replies_by_message = $this->motd_replies_model->replies_for_messages(
            array_column($motd_messages, 'id')
        );
        $motd_has_priority_unread = FALSE;
        $motd_unread_count = 0;
        foreach ($motd_messages as &$motd_message) {
            $motd_message['replies'] = isset($motd_replies_by_message[$motd_message['id']])
                ? $motd_replies_by_message[$motd_message['id']]
                : array();
            if (empty($motd_message['acknowledged'])) {
                $motd_unread_count++;
                if (in_array($motd_message['level'], array('urgent', 'important'))) {
                    $motd_has_priority_unread = TRUE;
                }
            }
        }
        unset($motd_message);
        $data['motd_messages'] = $motd_messages;
        $data['motd_unread_count'] = $motd_unread_count;
        // Deplie si un message urgent/important n'a pas ete pris en compte,
        // sinon respecte la preference utilisateur (repliee par defaut).
        $data['motd_section_expanded'] = !empty($motd_messages)
            && ($motd_has_priority_unread || empty($motd_prefs['section_collapsed']));

        // Nombre de messages actifs que l'utilisateur a masques individuellement
        // (bouton "Afficher tous les messages" de la section, pour les retrouver).
        $motd_hidden_count = 0;
        $motd_all_messages = $this->motd_model->active_messages_for_user($data['username'], $motd_prefs['sort_by'], FALSE);
        foreach ($motd_all_messages as $motd_message) {
            if (!empty($motd_message['hidden'])) {
                $motd_hidden_count++;
            }
        }
        $data['motd_hidden_count'] = $motd_hidden_count;

        // Carte "Mes documents à accepter" : nombre de documents en attente
        $this->load->model('acceptance_items_model');
        $this->lang->load('acceptance');
        $data['acceptance_pending_count'] = count(
            $this->acceptance_items_model->get_pending_items_for_user($data['username'])
        );

        return $data;
    }

    function nyi() {
        $data = array();
        $data['title'] = $this->lang->line("welcome_nyi_title");
        $data['text'] = $this->lang->line("welcome_nyi_text");
        load_last_view('message', $data);
    }

    /**
     * Page d'acceuil du comptable
     */
    public function compta() {
        $this->require_roles(['tresorier']);
        load_last_view('welcome/compta', array());
    }

    /**
     * Change l'année courante
     *
     * @param unknown_type $year
     */
    public function new_year($year) {
        $this->session->set_userdata('year', annee_valide($year));
        redirect("welcome/ca");
    }

    /**
     * Page d'acceuil du comptable
     */
    public function ca() {
        // Cross-section check (NULL) so any CA across all sections can access
        $this->gvv_authorization->require_roles(['ca'], NULL);
        $year = $this->session->userdata('year');
        if (! $year) {
            $year = Date("Y");
            $this->session->set_userdata('year', $year);
        }
        $data = array();
        $this->load->model('ecritures_model');
        $data['year'] = $year;
        $data['controller'] = 'welcome';
        $data['year_selector'] = $this->ecritures_model->getYearSelector("date_op");

        $section_id = $this->session->userdata('section');
        $q = $this->db->query(
            "SELECT gestion_planeurs, gestion_avions FROM sections WHERE id = ?",
            array((int)$section_id)
        );
        $section = $q->row_array();
        $data['any_planeurs'] = !empty($section['gestion_planeurs']);
        $data['any_avions']   = !empty($section['gestion_avions']);

        load_last_view('welcome/ca', $data);
    }

    public function about() {

        $this->config->load('version');

        $data = [];
        $data['pwd'] = getcwd();
        $data['commit'] = $this->config->item('commit');
        $data['commit_date'] = $this->config->item('commit_date');
        $data['commit_message'] = $this->config->item('commit_message');

        $data['user'] = exec('whoami');

        $data['date_gel'] = $this->config->item('date_gel');
        $data['dates_gel'] = $this->clotures_model->section_freeze_dates(true);

        $data['program_level'] = $this->config->item('migration_version');
        $data['base_level'] = $this->migration->get_version();

        $data['site_url'] = site_url();
        $data['base_url'] = base_url();

        load_last_view('welcome/about', $data);
    }
}

/* End of file welcome.php */
/* Location: ./application/controllers/welcome.php */