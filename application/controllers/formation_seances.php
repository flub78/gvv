<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

/**
 * Formation Seances Controller
 *
 * Gère l'enregistrement des séances de formation :
 * - Séances liées à une inscription (inscription_id NOT NULL)
 * - Séances libres sans inscription (inscription_id IS NULL)
 * - Évaluations par sujet (-, A, R, Q)
 * - Gestion des conditions météo
 *
 * @package controllers
 * @author GVV Development Team
 * @see doc/prds/suivi_formation_prd.md
 * @see doc/plans/suivi_formation_plan.md Phase 4
 */
class Formation_seances extends MY_Controller {

    // Actions qui modifient des données : POST exigé (voir MY_Controller)
    protected $post_only_methods = array('delete');

    /**
     * Weather conditions list
     */
    private $meteo_options = array(
        'cavok', 'vent_faible', 'vent_modere', 'vent_fort',
        'thermiques', 'turbulences', 'nuageux', 'couvert',
        'pluie', 'vent_travers'
    );

    public function __construct() {
        parent::__construct();

        // Load required models
        $this->load->model('formation_seance_model');
        $this->load->model('formation_evaluation_model');
        $this->load->model('formation_inscription_model');
        $this->load->model('formation_programme_model');
        $this->load->model('formation_lecon_model');
        $this->load->model('formation_sujet_model');
        $this->load->model('membres_model');
        $this->load->model('planeurs_model');
        $this->load->model('avions_model');

        // Load libraries
        $this->load->library('gvvmetadata');
        $this->load->library('form_validation');

        // Load language files
        $this->lang->load('formation');
        $this->lang->load('gvv');

        // Check if feature is enabled
        if (!$this->config->item('gestion_formations')) {
            show_404();
        }

        // Check user authentication
        if (!$this->dx_auth->is_logged_in()) {
            redirect('auth/login');
        }

        // Seul le détail est accessible au pilote (pour ses propres séances),
        // le reste est réservé aux instructeurs / responsables
        $this->load->library('formation_access');
        if ($this->router->fetch_method() !== 'detail') {
            $this->formation_access->require_view_formations_or_403();
        }

        // Bouton retour → tableau de bord Formation
        $this->lang->load('tableaux_de_bord');
        $this->load->vars([
            'nav_back_url'   => $this->session->userdata('nav_from_url')   ?: 'welcome/section/formation',
            'nav_back_label' => $this->session->userdata('nav_from_label') ?: $this->lang->line('db_section_training'),
        ]);
    }

    /**
     * Liste des séances avec filtres et distinction inscription/libre
     */
    public function index() {
        log_message('debug', 'FORMATION_SEANCES: index() method called');

        $filters = array_filter(filtre_criteres('formation_seances'));

        // Get seances
        $seances = $this->formation_seance_model->select_page($filters);

        // Les choix dépendent de la section active, pas les critères gardés
        $membre = array($this->membres_model, 'image');
        $programme = function($id) {
            $programme = $this->formation_programme_model->get($id);
            return $programme ? $programme['titre'] : '';
        };

        // Prepare data for view
        $data = array(
            'controller' => 'formation_seances',
            'seances' => $seances,
            'filters' => $filters,
            'pilotes' => filtre_garder_choix(
                $this->membres_model->get_selector(),
                'formation_seances', 'pilote_id', $membre),
            'instructeurs' => filtre_garder_choix(
                $this->membres_model->get_selector_instructeurs(),
                'formation_seances', 'instructeur_id', $membre),
            'programmes' => filtre_garder_choix(
                $this->formation_programme_model->get_selector(),
                'formation_seances', 'programme_id', $programme),
            'categories' => filtre_garder_choix(
                $this->formation_seance_model->get_categories_selector(),
                'formation_seances', 'categorie_seance', 'strval')
        );

        $this->load->view('formation_seances/index', $data);
    }

    /**
     * Enregistre ou efface les critères de filtrage de la liste
     */
    public function filterValidation() {
        filtre_saisir('formation_seances', array(
            'pilote_id' => 'texte',
            'instructeur_id' => 'texte',
            'programme_id' => 'texte',
            'categorie_seance' => 'texte',
            'type' => array('formation', 'libre'),
            'nature' => array('vol', 'theorique'),
            'date_debut' => 'date',
            'date_fin' => 'date'));
        redirect('formation_seances');
    }

    /**
     * Formulaire de création d'une séance
     *
     * @param string mode - 'inscription' ou 'libre' (optionnel, depuis query string)
     * Query params:
     *   inscription_id - ID de l'inscription (mode inscription)
     *   pilote_id - ID du pilote (mode libre)
     */
    public function create() {
        log_message('debug', 'FORMATION_SEANCES: create() method called');

        $inscription_id = $this->input->post('inscription_id')
            ? $this->input->post('inscription_id')
            : $this->input->get('inscription_id');
        $inscription = null;
        $is_libre = true;

        // If inscription_id provided, load inscription data
        if ($inscription_id) {
            $inscription = $this->formation_inscription_model->get_with_details($inscription_id);
            if ($inscription && $inscription['statut'] === 'ouverte') {
                $is_libre = false;
            }
        }

        // Check POST mode_seance to preserve mode after validation failure
        if ($this->input->post('mode_seance') === 'libre') {
            $is_libre = true;
        } elseif ($this->input->post('mode_seance') === 'inscription') {
            $is_libre = false;
        }

        $programme_id = $inscription ? $inscription['programme_id'] : ($this->input->post('programme_id') ?: $this->input->get('programme_id'));
        $data = $this->_prepare_form_data($inscription, $is_libre, $programme_id);
        $data['action'] = 'create';
        $data['seance'] = array(
            'date_seance' => date('Y-m-d'),
            'nb_atterrissages' => 1,
            'duree' => '',
            'meteo' => '[]',
            'commentaires' => '',
            'prochaines_lecons' => '',
            'inscription_id' => $inscription_id ?: '',
            'pilote_id' => $inscription ? $inscription['pilote_id'] : '',
            'programme_id' => $inscription ? $inscription['programme_id'] : '',
            'instructeur_id' => '',
            'machine_id' => '',
            'categorie_seance' => $is_libre ? '' : 'Formation',
            'seance_theorique' => 0
        );

        // Repopulate from POST data after validation failure
        if ($_POST) {
            $data['seance']['date_seance'] = $this->input->post('date_seance') ?: $data['seance']['date_seance'];
            $data['seance']['nb_atterrissages'] = $this->input->post('nb_atterrissages') ?: $data['seance']['nb_atterrissages'];
            $data['seance']['duree'] = $this->input->post('duree') ?: $data['seance']['duree'];
            $data['seance']['commentaires'] = $this->input->post('commentaires') ?: $data['seance']['commentaires'];
            $data['seance']['prochaines_lecons'] = $this->input->post('prochaines_lecons') ?: $data['seance']['prochaines_lecons'];
            $data['seance']['instructeur_id'] = $this->input->post('instructeur_id') ?: $data['seance']['instructeur_id'];
            $data['seance']['machine_id'] = $this->input->post('machine_id') ?: $data['seance']['machine_id'];
            $data['seance']['pilote_id'] = $this->input->post('pilote_id') ?: $data['seance']['pilote_id'];
            $data['seance']['programme_id'] = $this->input->post('programme_id') ?: $data['seance']['programme_id'];
            $data['seance']['inscription_id'] = $this->input->post('inscription_id') ?: $data['seance']['inscription_id'];
            $data['seance']['seance_theorique'] = $this->input->post('seance_theorique') ? 1 : 0;
            // Handle multiple categories from checkboxes
            $categories = $this->input->post('categories_seance');
            if (!empty($categories) && is_array($categories)) {
                $data['seance']['categorie_seance'] = implode(', ', $categories);
            }

            // Rebuild meteo from POST checkboxes
            $meteo = array();
            foreach ($this->meteo_options as $option) {
                if ($this->input->post('meteo_' . $option)) {
                    $meteo[] = $option;
                }
            }
            $data['seance']['meteo'] = json_encode($meteo);

            // Load programme structure for libre mode so evaluations are displayed
            if ($is_libre && !empty($data['seance']['programme_id']) && empty($data['lecons'])) {
                $data['lecons'] = $this->_get_programme_structure($data['seance']['programme_id']);
            }
        }

        $this->load->view('formation_seances/form', $data);
    }

    /**
     * Enregistrement d'une nouvelle séance
     */
    public function store() {
        log_message('debug', 'FORMATION_SEANCES: store() method called');
        log_message('debug', 'FORMATION_SEANCES: POST data: ' . implode(', ', array_keys($_POST)));

        // Determine mode
        $is_libre = ($this->input->post('mode_seance') === 'libre');

        $seance_theorique = (bool) $this->input->post('seance_theorique');

        // Common validation rules
        $this->form_validation->set_rules('date_seance', $this->lang->line('formation_seance_date'), 'required');
        $this->form_validation->set_rules('instructeur_id', $this->lang->line('formation_seance_instructeur'), 'required');

        if (!$seance_theorique) {
            $this->form_validation->set_rules('machine_id', $this->lang->line('formation_seance_machine'), 'required');
            $this->form_validation->set_rules('duree', $this->lang->line('formation_seance_duree'), 'required');
            $this->form_validation->set_rules('nb_atterrissages', $this->lang->line('formation_seance_nb_atterrissages'), 'required|integer|greater_than[0]');
        }

        if ($is_libre) {
            $this->form_validation->set_rules('pilote_id', $this->lang->line('formation_seance_pilote'), 'required');
            // programme_id is optional for libre sessions (ré-entraînement)
            $this->form_validation->set_rules('programme_id', $this->lang->line('formation_seance_programme'), 'integer');
        } else {
            $this->form_validation->set_rules('inscription_id', $this->lang->line('formation_seance_inscription'), 'required|integer');
        }

        if ($this->form_validation->run() === FALSE) {
            log_message('debug', 'FORMATION_SEANCES: Validation failed: ' . validation_errors());
            return $this->_show_create_form_with_error(null);
        }

        // Build seance data
        $seance_data = $this->_build_seance_data($is_libre);

        if ($seance_data === false) {
            // Error message already set in _build_seance_data via $this->_form_error
            return $this->_show_create_form_with_error($this->_form_error);
        }

        // Vérification autonomie machine
        $autonomie_error = $this->_check_machine_autonomie($seance_data);
        if ($autonomie_error) {
            return $this->_show_create_form_with_error($autonomie_error);
        }

        // Collect evaluations
        $evaluations = $this->_collect_evaluations();

        // Create seance with evaluations
        $seance_id = $this->formation_seance_model->create_with_evaluations($seance_data, $evaluations);

        if (!$seance_id) {
            $db_error_msg = $this->db->_error_message();
            $db_error_num = $this->db->_error_number();
            $error_msg = $this->lang->line('formation_seance_create_error');
            if (!empty($db_error_msg)) {
                $error_msg .= '<br><strong>Détail:</strong> ' . htmlspecialchars($db_error_msg) . ' (Code: ' . $db_error_num . ')';
                log_message('error', 'FORMATION_SEANCES: Database error: ' . $db_error_num . ' - ' . $db_error_msg);
            } else {
                $error_msg .= '<br><strong>Détail:</strong> La base de données n\'a pas retourné d\'identifiant pour la nouvelle séance.';
            }
            log_message('error', 'FORMATION_SEANCES: Last query: ' . $this->db->last_query());
            return $this->_show_create_form_with_error($error_msg);
        }

        log_message('debug', 'FORMATION_SEANCES: Seance created with ID: ' . $seance_id);
        $this->session->set_flashdata('success', $this->lang->line('formation_seance_create_success'));
        redirect('formation_seances/detail/' . $seance_id);
    }

    /**
     * Affiche le formulaire de création avec un message d'erreur
     *
     * @param string|null $error Message d'erreur à afficher
     */
    private function _show_create_form_with_error($error) {
        $inscription_id = $this->input->post('inscription_id')
            ? $this->input->post('inscription_id')
            : $this->input->get('inscription_id');
        $inscription = null;
        $is_libre = true;

        if ($inscription_id) {
            $inscription = $this->formation_inscription_model->get_with_details($inscription_id);
            if ($inscription && $inscription['statut'] === 'ouverte') {
                $is_libre = false;
            }
        }

        if ($this->input->post('mode_seance') === 'libre') {
            $is_libre = true;
        } elseif ($this->input->post('mode_seance') === 'inscription') {
            $is_libre = false;
        }

        $programme_id = $inscription ? $inscription['programme_id'] : ($this->input->post('programme_id') ?: $this->input->get('programme_id'));
        $data = $this->_prepare_form_data($inscription, $is_libre, $programme_id);
        $data['action'] = 'create';
        $data['error'] = $error;
        $data['seance'] = array(
            'date_seance' => $this->input->post('date_seance') ?: date('Y-m-d'),
            'nb_atterrissages' => $this->input->post('nb_atterrissages') ?: 1,
            'duree' => $this->input->post('duree') ?: '',
            'meteo' => '[]',
            'commentaires' => $this->input->post('commentaires') ?: '',
            'prochaines_lecons' => $this->input->post('prochaines_lecons') ?: '',
            'inscription_id' => $this->input->post('inscription_id') ?: ($inscription_id ?: ''),
            'pilote_id' => $this->input->post('pilote_id') ?: ($inscription ? $inscription['pilote_id'] : ''),
            'programme_id' => $this->input->post('programme_id') ?: ($inscription ? $inscription['programme_id'] : ''),
            'instructeur_id' => $this->input->post('instructeur_id') ?: '',
            'machine_id' => $this->input->post('machine_id') ?: '',
            'categorie_seance' => '',
            'seance_theorique' => $this->input->post('seance_theorique') ? 1 : 0
        );

        // Handle multiple categories from checkboxes
        $categories = $this->input->post('categories_seance');
        if (!empty($categories) && is_array($categories)) {
            $data['seance']['categorie_seance'] = implode(', ', $categories);
        }

        // Rebuild meteo from POST checkboxes
        $meteo = array();
        foreach ($this->meteo_options as $option) {
            if ($this->input->post('meteo_' . $option)) {
                $meteo[] = $option;
            }
        }
        $data['seance']['meteo'] = json_encode($meteo);

        // Load programme structure for libre mode
        if ($is_libre && !empty($data['seance']['programme_id']) && empty($data['lecons'])) {
            $data['lecons'] = $this->_get_programme_structure($data['seance']['programme_id']);
        }

        $this->load->view('formation_seances/form', $data);
    }

    /**
     * Formulaire d'édition d'une séance
     *
     * @param int $id Seance ID
     */
    public function edit($id) {
        log_message('debug', 'FORMATION_SEANCES: edit() method called for id=' . $id);

        $seance = $this->formation_seance_model->get_full($id);
        if (!$seance) {
            show_404();
        }

        $is_libre = empty($seance['inscription_id']);
        $inscription = null;

        if (!$is_libre) {
            $inscription = $this->formation_inscription_model->get_with_details($seance['inscription_id']);
        }

        $programme_id = !empty($seance['programme_id']) ? $seance['programme_id'] : null;
        $data = $this->_prepare_form_data($inscription, $is_libre, $programme_id);
        $data['action'] = 'edit';
        $data['seance'] = $seance;

        // Load existing evaluations
        $data['existing_evaluations'] = $this->formation_evaluation_model->get_by_seance($id);

        // Repopulate from POST data after validation failure
        if ($_POST) {
            $data['seance']['date_seance'] = $this->input->post('date_seance') ?: $data['seance']['date_seance'];
            $data['seance']['nb_atterrissages'] = $this->input->post('nb_atterrissages') ?: $data['seance']['nb_atterrissages'];
            $data['seance']['duree'] = $this->input->post('duree') ?: $data['seance']['duree'];
            $data['seance']['commentaires'] = $this->input->post('commentaires') ?: $data['seance']['commentaires'];
            $data['seance']['prochaines_lecons'] = $this->input->post('prochaines_lecons') ?: $data['seance']['prochaines_lecons'];
            $data['seance']['instructeur_id'] = $this->input->post('instructeur_id') ?: $data['seance']['instructeur_id'];
            $data['seance']['machine_id'] = $this->input->post('machine_id') ?: $data['seance']['machine_id'];
            $data['seance']['pilote_id'] = $this->input->post('pilote_id') ?: $data['seance']['pilote_id'];
            $data['seance']['programme_id'] = $this->input->post('programme_id') ?: $data['seance']['programme_id'];
            $data['seance']['seance_theorique'] = $this->input->post('seance_theorique') ? 1 : 0;
            // Handle multiple categories from checkboxes
            $categories = $this->input->post('categories_seance');
            if (!empty($categories) && is_array($categories)) {
                $data['seance']['categorie_seance'] = implode(', ', $categories);
            }

            // Rebuild meteo from POST checkboxes
            $meteo = array();
            foreach ($this->meteo_options as $option) {
                if ($this->input->post('meteo_' . $option)) {
                    $meteo[] = $option;
                }
            }
            $data['seance']['meteo'] = json_encode($meteo);
        }

        $this->load->view('formation_seances/form', $data);
    }

    /**
     * Mise à jour d'une séance existante
     *
     * @param int $id Seance ID
     */
    public function update($id) {
        log_message('debug', 'FORMATION_SEANCES: update() method called for id=' . $id);

        $seance = $this->formation_seance_model->get($id);
        if (!$seance) {
            show_404();
        }

        $is_libre = ($this->input->post('mode_seance') === 'libre');
        $seance_theorique = (bool) $this->input->post('seance_theorique');

        // Common validation rules
        $this->form_validation->set_rules('date_seance', $this->lang->line('formation_seance_date'), 'required');
        $this->form_validation->set_rules('instructeur_id', $this->lang->line('formation_seance_instructeur'), 'required');

        if (!$seance_theorique) {
            $this->form_validation->set_rules('machine_id', $this->lang->line('formation_seance_machine'), 'required');
            $this->form_validation->set_rules('duree', $this->lang->line('formation_seance_duree'), 'required');
            $this->form_validation->set_rules('nb_atterrissages', $this->lang->line('formation_seance_nb_atterrissages'), 'required|integer|greater_than[0]');
        }

        if ($is_libre) {
            $this->form_validation->set_rules('pilote_id', $this->lang->line('formation_seance_pilote'), 'required');
            // programme_id is optional for libre sessions (ré-entraînement)
            $this->form_validation->set_rules('programme_id', $this->lang->line('formation_seance_programme'), 'integer');
        } else {
            $this->form_validation->set_rules('inscription_id', $this->lang->line('formation_seance_inscription'), 'required|integer');
        }

        if ($this->form_validation->run() === FALSE) {
            return $this->edit($id);
        }

        // Build seance data
        $seance_data = $this->_build_seance_data($is_libre);

        if ($seance_data === false) {
            return $this->edit($id);
        }

        // Vérification autonomie machine
        $autonomie_error = $this->_check_machine_autonomie($seance_data);
        if ($autonomie_error) {
            $this->session->set_flashdata('error', $autonomie_error);
            return $this->edit($id);
        }

        // Collect evaluations
        $evaluations = $this->_collect_evaluations();

        // Update seance with evaluations
        $success = $this->formation_seance_model->update_with_evaluations($id, $seance_data, $evaluations);

        if (!$success) {
            $db_error_msg = $this->db->_error_message();
            $error_msg = $this->lang->line('formation_seance_update_error');
            if (!empty($db_error_msg)) {
                $error_msg .= '<br><strong>Erreur technique:</strong> ' . htmlspecialchars($db_error_msg);
            }
            $this->session->set_flashdata('error', $error_msg);
            return $this->edit($id);
        }

        $this->session->set_flashdata('success', $this->lang->line('formation_seance_update_success'));
        redirect('formation_seances/detail/' . $id);
    }

    /**
     * Détail d'une séance
     *
     * @param int $id Seance ID
     */
    public function detail($id) {
        log_message('debug', 'FORMATION_SEANCES: detail() method called for id=' . $id);

        $seance = $this->formation_seance_model->get_full($id);
        if (!$seance) {
            show_404();
        }
        if (!$this->formation_access->can_view_pilote($seance['pilote_id'])) {
            show_error($this->lang->line('formation_acces_refuse'), 403);
        }

        // Get evaluations
        $evaluations = $this->formation_evaluation_model->get_by_seance($id);

        // Decode meteo
        $meteo = array();
        if (!empty($seance['meteo'])) {
            $meteo = json_decode($seance['meteo'], true);
            if (!is_array($meteo)) {
                $meteo = array();
            }
        }

        // Check if current user is the student (read-only mode)
        $current_user = $this->dx_auth->get_username();
        $is_student_view = ($current_user === $seance['pilote_id']);

        $data = array(
            'controller' => 'formation_seances',
            'seance' => $seance,
            'evaluations' => $evaluations,
            'meteo' => $meteo,
            'meteo_options' => $this->meteo_options,
            'is_libre' => empty($seance['inscription_id']),
            'is_student_view' => $is_student_view
        );

        $this->load->view('formation_seances/detail', $data);
    }

    /**
     * Suppression d'une séance
     *
     * @param int $id Seance ID
     */
    public function delete($id) {
        log_message('debug', 'FORMATION_SEANCES: delete() method called for id=' . $id);

        $seance = $this->formation_seance_model->get($id);
        if (!$seance) {
            show_404();
        }

        // Delete evaluations first (cascade should handle it, but be explicit)
        $this->formation_evaluation_model->delete_by_seance($id);

        // Delete seance
        $this->formation_seance_model->delete(array('id' => $id));

        if ($this->db->affected_rows() > 0) {
            $this->session->set_flashdata('success', $this->lang->line('formation_seance_delete_success'));
        } else {
            $this->session->set_flashdata('error', $this->lang->line('formation_seance_delete_error'));
        }

        redirect('formation_seances');
    }

    // -------------------------------------------------------------------------
    // AJAX Endpoints
    // -------------------------------------------------------------------------

    /**
     * AJAX: Retourne les inscriptions ouvertes d'un pilote
     */
    public function ajax_inscriptions_pilote() {
        $pilote_id = $this->input->get('pilote_id');
        if (empty($pilote_id)) {
            echo json_encode(array());
            return;
        }

        $inscriptions = $this->formation_inscription_model->get_ouvertes($pilote_id);

        $result = array();
        foreach ($inscriptions as $insc) {
            $result[] = array(
                'id' => $insc['id'],
                'label' => $insc['programme_titre'] .
                    ' (depuis ' . $insc['date_ouverture'] . ')',
                'programme_id' => $insc['programme_id']
            );
        }

        header('Content-Type: application/json');
        echo json_encode($result);
    }

    /**
     * AJAX: Retourne les leçons et sujets d'un programme
     * Optionnel: inscription_id pour inclure les évaluations précédentes
     */
    public function ajax_programme_structure() {
        $programme_id = $this->input->get('programme_id');
        if (empty($programme_id)) {
            echo json_encode(array());
            return;
        }

        $lecons = $this->formation_lecon_model->get_by_programme($programme_id);
        foreach ($lecons as &$lecon) {
            $lecon['sujets'] = $this->formation_sujet_model->get_by_lecon($lecon['id']);
        }

        // Include previous evaluations if inscription_id is provided
        $inscription_id = $this->input->get('inscription_id');
        $previous = array();
        if (!empty($inscription_id)) {
            $previous = $this->formation_evaluation_model->get_dernier_niveau_par_sujet($inscription_id);
        }

        header('Content-Type: application/json');
        echo json_encode(array('lecons' => $lecons, 'previous_evaluations' => $previous));
    }

    /**
     * AJAX: Retourne les machines (multi-place) selon le type d'aéronef du programme
     */
    public function ajax_machines_programme() {
        $programme_id = $this->input->get('programme_id');
        $machines = $this->_get_machines_for_programme($programme_id);

        // Convert to array format for JSON (remove empty key)
        $result = array();
        foreach ($machines as $id => $nom) {
            if ($id) {
                $result[] = array('id' => $id, 'nom' => $nom);
            }
        }

        header('Content-Type: application/json');
        echo json_encode($result);
    }

    // -------------------------------------------------------------------------
    // Private helpers
    // -------------------------------------------------------------------------

    /**
     * Prepare data for the form view
     *
     * @param array|null $inscription Inscription data if in inscription mode
     * @param bool $is_libre Whether this is a free session
     * @param int|null $programme_id Programme ID to determine aircraft type
     * @return array Data for the view
     */
    private function _prepare_form_data($inscription, $is_libre, $programme_id = null) {
        // Determine programme_id from inscription if not explicitly given
        if (!$programme_id && $inscription && !empty($inscription['programme_id'])) {
            $programme_id = $inscription['programme_id'];
        }

        // Load machines based on programme type_aeronef
        $machines = $this->_get_machines_for_programme($programme_id);

        $data = array(
            'controller' => 'formation_seances',
            'is_libre' => $is_libre,
            'inscription' => $inscription,
            'pilotes' => $this->membres_model->get_selector(),
            'instructeurs' => $this->membres_model->get_selector_instructeurs(),
            'programmes' => $this->formation_programme_model->get_selector(),
            'machines' => $machines,
            'categories' => $this->formation_seance_model->get_categories_selector(),
            'meteo_options' => $this->meteo_options,
            'lecons' => array(),
            'existing_evaluations' => array(),
            'previous_evaluations' => array(),
            'lecons_progression' => array() // Progression par leçon
        );

        // Load programme structure if we know the programme
        if ($programme_id) {
            $data['lecons'] = $this->_get_programme_structure($programme_id);
        }

        // Load previous evaluations if we have an inscription
        if ($inscription && !empty($inscription['id'])) {
            $data['previous_evaluations'] = $this->formation_evaluation_model->get_dernier_niveau_par_sujet($inscription['id']);
            
            // Calculer la progression par leçon
            $this->load->library('Formation_progression');
            $progression_data = $this->formation_progression->calculer($inscription['id']);
            if ($progression_data && !empty($progression_data['lecons'])) {
                // Indexer par lecon_id pour un accès rapide
                foreach ($progression_data['lecons'] as $lecon) {
                    $nb_sujets = count($lecon['sujets']);
                    $nb_acquis = 0;
                    foreach ($lecon['sujets'] as $sujet) {
                        if (isset($sujet['dernier_niveau']) && $sujet['dernier_niveau'] === 'Q') {
                            $nb_acquis++;
                        }
                    }
                    $pourcentage = $nb_sujets > 0 ? round(($nb_acquis / $nb_sujets) * 100) : 0;
                    $data['lecons_progression'][$lecon['id']] = array(
                        'nb_sujets' => $nb_sujets,
                        'nb_acquis' => $nb_acquis,
                        'pourcentage' => $pourcentage
                    );
                }
            }
            $data['formation_progression'] = $this->formation_progression;
        }

        return $data;
    }

    /**
     * Get programme structure (lessons with topics)
     *
     * @param int $programme_id Programme ID
     * @return array Lessons with their topics
     */
    private function _get_programme_structure($programme_id) {
        $lecons = $this->formation_lecon_model->get_by_programme($programme_id);
        foreach ($lecons as &$lecon) {
            $lecon['sujets'] = $this->formation_sujet_model->get_by_lecon($lecon['id']);
        }
        return $lecons;
    }

    /**
     * Get multi-seat machines based on programme's type_aeronef
     *
     * @param int|null $programme_id Programme ID
     * @return array Machine selector data
     */
    private function _get_machines_for_programme($programme_id) {
        if ($programme_id) {
            $programme = $this->formation_programme_model->get($programme_id);
            if ($programme && isset($programme['type_aeronef']) && $programme['type_aeronef'] === 'avion') {
                return $this->avions_model->get_selector_multiplace();
            }
            // Programme with planeur type
            return $this->planeurs_model->get_selector_multiplace();
        }
        // No programme: return all multi-seat aircraft from current section (planeurs + avions)
        $planeurs = $this->planeurs_model->get_selector_multiplace();
        $avions = $this->avions_model->get_selector_multiplace();
        // Merge arrays, keeping empty key from first array only
        $result = $planeurs;
        foreach ($avions as $id => $nom) {
            if ($id) {
                $result[$id] = $nom;
            }
        }
        return $result;
    }

    /**
     * Build seance data from POST input
     *
     * @param bool $is_libre Whether this is a free session
     * @return array|false Seance data or false on validation failure
     */
    private function _build_seance_data($is_libre) {
        $seance_theorique = (bool) $this->input->post('seance_theorique');

        // Collect meteo
        $meteo = array();
        foreach ($this->meteo_options as $option) {
            if ($this->input->post('meteo_' . $option)) {
                $meteo[] = $option;
            }
        }

        // Convert duration from HH:MM to TIME format
        $duree = null;
        if (!$seance_theorique) {
            $duree = $this->input->post('duree');
            if ($duree && strpos($duree, ':') !== false && substr_count($duree, ':') == 1) {
                $duree .= ':00';
            }
        }

        // Handle multiple categories from checkboxes
        $categories = $this->input->post('categories_seance');
        $categorie_seance = null;
        if (!empty($categories) && is_array($categories)) {
            $categorie_seance = implode(', ', $categories);
        }

        $machine_id = $seance_theorique ? null : $this->input->post('machine_id');
        $nb_atterrissages = $seance_theorique ? null : (int) $this->input->post('nb_atterrissages');

        $seance_data = array(
            'date_seance' => $this->input->post('date_seance'),
            'instructeur_id' => $this->input->post('instructeur_id'),
            'machine_id' => $machine_id,
            'duree' => $duree,
            'nb_atterrissages' => $nb_atterrissages,
            'meteo' => json_encode($meteo),
            'commentaires' => $this->input->post('commentaires'),
            'prochaines_lecons' => $this->input->post('prochaines_lecons'),
            'categorie_seance' => $categorie_seance,
            'seance_theorique' => $seance_theorique ? 1 : 0
        );

        if ($is_libre) {
            // Free session: pilote_id and programme_id from form
            $seance_data['inscription_id'] = null;
            $seance_data['pilote_id'] = $this->input->post('pilote_id');
            // programme_id is optional for ré-entraînement sessions
            $programme_id = $this->input->post('programme_id');
            $seance_data['programme_id'] = !empty($programme_id) ? (int) $programme_id : null;
        } else {
            // Inscription session: get pilote and programme from inscription
            $inscription_id = (int) $this->input->post('inscription_id');
            $inscription = $this->formation_inscription_model->get_with_details($inscription_id);

            if (!$inscription) {
                $this->session->set_flashdata('error', $this->lang->line('formation_seance_inscription_required'));
                return false;
            }

            if ($inscription['statut'] !== 'ouverte') {
                $this->session->set_flashdata('error', $this->lang->line('formation_seance_inscription_not_open'));
                return false;
            }

            $seance_data['inscription_id'] = $inscription_id;
            $seance_data['pilote_id'] = $inscription['pilote_id'];
            $seance_data['programme_id'] = $inscription['programme_id'];
        }

        return $seance_data;
    }

    /**
     * Vérifie que la durée d'une séance ne dépasse pas l'autonomie de la machine.
     * Ne s'applique qu'aux machines de type avion (machinesa).
     *
     * @param array $seance_data Données de la séance (machine_id, duree en HH:MM:SS)
     * @return string|null Message d'erreur ou null si OK
     */
    private function _check_machine_autonomie($seance_data) {
        if (empty($seance_data['machine_id']) || empty($seance_data['duree'])) {
            return null;
        }

        $machine_id = $seance_data['machine_id'];
        $avion = $this->avions_model->get_by_id('macimmat', $machine_id);
        if (!$avion || !isset($avion['autonomie_en_heures']) || $avion['autonomie_en_heures'] === null || $avion['autonomie_en_heures'] === ''
                || floatval($avion['autonomie_en_heures']) <= 0) {
            // Autonomie non renseignée (ou valeur 0 invalide, hors plage 1.0-8.0) : pas de limite.
            return null;
        }

        $autonomie = floatval($avion['autonomie_en_heures']);

        // Convertit HH:MM:SS en heures décimales
        $parts = explode(':', $seance_data['duree']);
        $duree_heures = intval($parts[0]) + intval($parts[1]) / 60.0;
        if (isset($parts[2])) {
            $duree_heures += intval($parts[2]) / 3600.0;
        }

        if ($duree_heures > $autonomie) {
            return sprintf(
                $this->lang->line('formation_seance_error_autonomie_depassee'),
                $machine_id,
                $autonomie
            );
        }
        return null;
    }

    /**
     * Collect evaluations from POST data
     *
     * Evaluations are posted as:
     *   eval[sujet_id][niveau] = 'A'
     *   eval[sujet_id][commentaire] = '...'
     *
     * @return array Evaluations ready for save_batch
     */
    private function _collect_evaluations() {
        $evals_post = $this->input->post('eval');
        $evaluations = array();

        if (!empty($evals_post) && is_array($evals_post)) {
            foreach ($evals_post as $sujet_id => $eval_data) {
                $niveau = $eval_data['niveau'] ?? '-';
                if ($niveau !== '-') {
                    $evaluations[] = array(
                        'sujet_id' => (int) $sujet_id,
                        'niveau' => $niveau,
                        'commentaire' => $eval_data['commentaire'] ?? null
                    );
                }
            }
        }

        return $evaluations;
    }

    /**
     * Liste des séances libres (ré-entrainement)
     * Redirige vers la vue principale avec le filtre type=libre
     */
    public function libres() {
        $filters = array('type' => 'libre');
        $section_id = $this->formation_seance_model->section_id();
        if ($section_id) {
            $filters['section_id'] = $section_id;
        }
        $seances = $this->formation_seance_model->select_page($filters);

        $data = array(
            'controller' => 'formation_seances',
            'seances' => $seances,
        );

        $this->load->view('formation_seances/libres', $data);
    }

    /**
     * Change d'année et redirige vers la page des séances libres
     *
     * @param string $year Année sélectionnée
     */
    public function new_year($year) {
        $this->session->set_userdata('year', annee_valide($year));
        redirect('formation_seances/libres');
    }
}
