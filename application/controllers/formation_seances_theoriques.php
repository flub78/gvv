<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

/**
 * Formation Seances Theoriques Controller
 *
 * Gère la saisie et la consultation des séances de formation théoriques
 * (cours sol, briefings, etc.) avec plusieurs participants.
 *
 * Routes :
 *   index   – liste des séances théoriques
 *   create  – formulaire de création
 *   store   – traitement de la création
 *   edit/id – formulaire d'édition
 *   update/id – traitement de la modification
 *   delete/id – suppression
 *   detail/id – vue détaillée
 *   ajax_search_membres – recherche AJAX de membres (JSON)
 *
 * @package controllers
 */
class Formation_seances_theoriques extends MY_Controller {

    public function __construct() {
        parent::__construct();

        $this->load->model('formation_seance_model');
        $this->load->model('formation_seance_participants_model');
        $this->load->model('formation_type_seance_model');
        $this->load->model('formation_programme_model');
        $this->load->model('membres_model');
        $this->load->library('form_validation');
        $this->lang->load('formation');
        $this->lang->load('gvv');

        if (!$this->config->item('gestion_formations')) {
            show_404();
        }

        if (!$this->dx_auth->is_logged_in()) {
            redirect('auth/login');
        }

        // Le détail, la liste des pièces jointes et leurs fichiers sont accessibles aux participants,
        // le reste est réservé aux instructeurs / responsables
        $this->load->library('formation_access');
        $method = $this->router->fetch_method();
        if (!in_array($method, array('detail', 'ajax_get_attachments', 'attachment_file'))) {
            $this->formation_access->require_view_formations_or_403();
        }

        // Bouton retour → tableau de bord Formation
        $this->lang->load('tableaux_de_bord');
        $this->load->vars([
            'nav_back_url'   => $this->session->userdata('nav_from_url')   ?: 'welcome/section/formation',
            'nav_back_label' => $this->session->userdata('nav_from_label') ?: $this->lang->line('db_section_training'),
        ]);
    }

    // -----------------------------------------------------------------------
    // Liste
    // -----------------------------------------------------------------------

    public function index() {
        $criteres = filtre_recevoir('formation_seances_theoriques', array(
            'instructeur_id' => 'texte',
            'participant_id' => 'texte',
            'programme_id' => 'texte',
            'date_debut' => 'date',
            'date_fin' => 'date'));
        $filters = array('nature' => 'theorique') + $criteres;

        $seances = $this->formation_seance_model->select_page($filters, 200);

        // Detect "Toutes" mode (same pattern as welcome.php and _prepare_form_data)
        $current_section_id = $this->membres_model->section_id();
        $q = $current_section_id
            ? $this->db->where('id', (int)$current_section_id)->get('sections')
            : null;
        $is_all_sections = !$q || $q->num_rows() === 0;

        // Les choix dépendent de la section active, pas les critères gardés
        $membre = array($this->membres_model, 'image');
        $programme = function($id) {
            $programme = $this->formation_programme_model->get($id);
            return $programme ? $programme['titre'] : '';
        };

        $data = array(
            'controller'   => 'formation_seances_theoriques',
            'seances'      => $seances,
            'filters'      => $filters,
            'instructeurs' => filtre_garder_choix(
                $is_all_sections ? $this->_get_all_instructeurs() : $this->membres_model->get_selector_instructeurs(),
                'formation_seances_theoriques', 'instructeur_id', $membre),
            'membres'      => filtre_garder_choix(
                $is_all_sections ? $this->_get_all_members() : $this->membres_model->get_selector(),
                'formation_seances_theoriques', 'participant_id', $membre),
            'programmes'   => filtre_garder_choix(
                $this->formation_programme_model->get_selector(),
                'formation_seances_theoriques', 'programme_id', $programme),
        );

        $this->load->view('formation_seances_theoriques/index', $data);
    }

    // -----------------------------------------------------------------------
    // Création
    // -----------------------------------------------------------------------

    public function create() {
        // Pre-fill from GET parameters (e.g. when called from formation_inscriptions/detail)
        $seance = array(
            'date_seance'  => $this->input->get('date_seance') ?: date('Y-m-d'),
            'programme_id' => $this->input->get('programme_id') ?: '',
        );

        $participants_data = array();
        $participant_id = $this->input->get('participant_id');
        if ($participant_id) {
            $membre = $this->membres_model->get_by_id('mlogin', $participant_id);
            if ($membre) {
                $participants_data[] = array(
                    'pilote_id' => $participant_id,
                    'mnom'      => $membre['mnom'],
                    'mprenom'   => $membre['mprenom'],
                );
            }
        }

        $data = $this->_prepare_form_data($seance, 'create');
        $data['participants_data'] = $participants_data;
        $this->load->view('formation_seances_theoriques/form', $data);
    }

    public function store() {
        $this->form_validation->set_rules('date_seance',     'Date',         'required');
        $this->form_validation->set_rules('type_seance_id',  'Type de séance','required|integer');

        if ($this->form_validation->run() === FALSE) {
            $data = $this->_prepare_form_data(
                $this->_collect_post(),
                'create',
                validation_errors()
            );
            $this->load->view('formation_seances_theoriques/form', $data);
            return;
        }

        // Vérification : le type doit être de nature théorique
        $type = $this->formation_type_seance_model->get_by_id('id', $this->input->post('type_seance_id'));
        if (empty($type) || $type['nature'] !== 'theorique') {
            $data = $this->_prepare_form_data(
                $this->_collect_post(),
                'create',
                $this->lang->line('formation_seance_type_invalide')
            );
            $this->load->view('formation_seances_theoriques/form', $data);
            return;
        }

        // Vérification : au moins un participant
        $participants = $this->input->post('participants') ?: array();
        if (empty($participants)) {
            $data = $this->_prepare_form_data(
                $this->_collect_post(),
                'create',
                $this->lang->line('formation_seance_participants_requis')
            );
            $this->load->view('formation_seances_theoriques/form', $data);
            return;
        }

        $seance_data = $this->_collect_seance_data();
        $seance_id = $this->formation_seance_model->create_theorique($seance_data, $participants);

        if ($seance_id) {
            $this->session->set_flashdata('success', $this->lang->line('formation_seance_theorique_create_success'));
            redirect('formation_seances_theoriques/detail/' . $seance_id);
        } else {
            $error_msg = $this->lang->line('formation_seance_theorique_create_error');
            $db_error = $this->db->_error_message();
            if (!empty($db_error)) {
                $error_msg .= '<br><strong>Détail :</strong> ' . htmlspecialchars($db_error);
            }
            $data = $this->_prepare_form_data(
                $this->_collect_post(),
                'create',
                $error_msg
            );
            $this->load->view('formation_seances_theoriques/form', $data);
        }
    }

    // -----------------------------------------------------------------------
    // Édition
    // -----------------------------------------------------------------------

    public function edit($id) {
        $seance = $this->formation_seance_model->get((int)$id);
        if (empty($seance)) {
            show_404();
        }

        $participants = $this->formation_seance_model->get_participants((int)$id);
        $seance['participants'] = array_column($participants, 'pilote_id');

        $data = $this->_prepare_form_data($seance, 'edit');
        $data['participants_data'] = $participants;
        $this->load->view('formation_seances_theoriques/form', $data);
    }

    public function update($id) {
        $this->form_validation->set_rules('date_seance',    'Date',          'required');
        $this->form_validation->set_rules('type_seance_id', 'Type de séance','required|integer');

        if ($this->form_validation->run() === FALSE) {
            $seance = $this->input->post();
            $seance['id'] = (int)$id;
            $participants_data = array();
            foreach (($this->input->post('participants') ?: array()) as $pid) {
                $participants_data[] = array('pilote_id' => $pid);
            }
            $data = $this->_prepare_form_data($seance, 'edit', validation_errors());
            $data['participants_data'] = $participants_data;
            $this->load->view('formation_seances_theoriques/form', $data);
            return;
        }

        $participants = $this->input->post('participants') ?: array();
        if (empty($participants)) {
            $seance = $this->input->post();
            $seance['id'] = (int)$id;
            $data = $this->_prepare_form_data($seance, 'edit', $this->lang->line('formation_seance_participants_requis'));
            $data['participants_data'] = array();
            $this->load->view('formation_seances_theoriques/form', $data);
            return;
        }

        $seance_data = $this->_collect_seance_data();
        $ok = $this->formation_seance_model->update_theorique((int)$id, $seance_data, $participants);

        if ($ok) {
            $this->session->set_flashdata('success', $this->lang->line('formation_seance_theorique_update_success'));
            redirect('formation_seances_theoriques/detail/' . $id);
        } else {
            $error_msg = $this->lang->line('formation_seance_theorique_update_error');
            $db_error = $this->db->_error_message();
            if (!empty($db_error)) {
                $error_msg .= '<br><strong>Détail :</strong> ' . htmlspecialchars($db_error);
            }
            $seance = array_merge($seance_data, array('id' => (int)$id));
            $data = $this->_prepare_form_data($seance, 'edit', $error_msg);
            $data['participants_data'] = array();
            $this->load->view('formation_seances_theoriques/form', $data);
        }
    }

    // -----------------------------------------------------------------------
    // Suppression
    // -----------------------------------------------------------------------

    public function delete($id) {
        $seance = $this->formation_seance_model->get((int)$id);
        if (empty($seance)) {
            show_404();
        }

        // Les participants sont supprimés par CASCADE
        $this->formation_seance_model->delete(array('id' => (int)$id));
        $this->session->set_flashdata('success', $this->lang->line('formation_seance_theorique_delete_success'));
        redirect('formation_seances_theoriques');
    }

    // -----------------------------------------------------------------------
    // Détail
    // -----------------------------------------------------------------------

    public function detail($id) {
        $seance = $this->formation_seance_model->get_full((int)$id);
        if (empty($seance)) {
            show_404();
        }

        $participants = $this->formation_seance_model->get_participants((int)$id);
        $this->_check_can_view_seance($participants);
        $type = array();
        if (!empty($seance['type_seance_id'])) {
            $type = $this->formation_type_seance_model->get_by_id('id', $seance['type_seance_id']);
        }

        $this->load->model('attachments_model');
        $raw_attachments = $this->db
            ->where('referenced_table', 'formation_seances')
            ->where('referenced_id', (int)$id)
            ->order_by('id', 'desc')
            ->get('attachments')
            ->result_array();

        foreach ($raw_attachments as &$att) {
            $att['file_url'] = $this->_formation_attachment_url($att['id']);
        }

        $this->load->library('formation_access');

        $data = array(
            'controller'   => 'formation_seances_theoriques',
            'seance'       => $seance,
            'participants' => $participants,
            'type'         => $type,
            'attachments'  => $raw_attachments,
            'can_edit'     => $this->formation_access->can_manage_seances(),
        );

        $this->load->view('formation_seances_theoriques/detail', $data);
    }

    // -----------------------------------------------------------------------
    // AJAX
    // -----------------------------------------------------------------------

    /**
     * Recherche de membres pour le sélecteur multi-participants.
     * GET ?q=<terme>
     * Retourne JSON [{id, label}, ...]
     * 
     * Quand la section "Toutes" (id=0) est active, retourne les membres de toutes les sections.
     * Sinon, retourne seulement les membres de la section active.
     */
    public function ajax_search_membres() {
        $q = trim($this->input->get('q'));
        $result = array();

        if (strlen($q) >= 2) {
            $section_id = $this->membres_model->section_id();
            $like = $this->db->escape_like_str($q);

            $this->db
                ->select('membres.mlogin, membres.mnom, membres.mprenom')
                ->from('membres')
                ->join('comptes', 'comptes.pilote = membres.mlogin', 'inner')
                ->where('comptes.codec', '411')
                ->where('comptes.actif', 1)
                ->where('comptes.masked', 0)
                ->where('membres.actif', 1)
                ->group_start()
                    ->like('membres.mnom',    $q, 'both')
                    ->or_like('membres.mprenom', $q, 'both')
                ->group_end();
            
            // Only filter by section if not cross-section (id != 0)
            if ($section_id != 0) {
                $this->db->where('comptes.club', $section_id);
            }
            
            $rows = $this->db
                ->order_by('membres.mnom, membres.mprenom')
                ->limit(20)
                ->get()->result_array();

            foreach ($rows as $row) {
                $result[] = array(
                    'id'    => $row['mlogin'],
                    'label' => $row['mnom'] . ' ' . $row['mprenom'],
                );
            }
        }

        header('Content-Type: application/json');
        echo json_encode($result);
    }

    // -----------------------------------------------------------------------
    // AJAX — Pièces jointes
    // -----------------------------------------------------------------------

    /**
     * POST : upload d'un fichier attaché à une séance théorique.
     * Retourne JSON {success, attachment_id, description, file_name, file_url}.
     */
    public function ajax_upload_attachment($seance_id) {
        header('Content-Type: application/json');

        $this->load->library('formation_access');
        if (!$this->formation_access->can_manage_seances()) {
            echo json_encode(['success' => false, 'error' => 'Accès non autorisé']);
            return;
        }

        $seance = $this->formation_seance_model->get((int)$seance_id);
        if (empty($seance)) {
            echo json_encode(['success' => false, 'error' => 'Séance introuvable']);
            return;
        }

        if (empty($_FILES['file']['name'])) {
            echo json_encode(['success' => false, 'error' => 'Fichier requis']);
            return;
        }

        $year    = date('Y');
        $dirname = gvv_upload_path('formation/' . $year . '/');
        if (!file_exists($dirname)) {
            mkdir($dirname, 0777, true);
            chmod($dirname, 0777);
        }

        $storage_file        = rand(100000, 999999) . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $_FILES['file']['name']);
        $config['upload_path']   = $dirname;
        $config['allowed_types'] = '*';
        $config['max_size']      = '20000';
        $config['file_name']     = $storage_file;

        $this->load->library('upload', $config);
        if (!$this->upload->do_upload('file')) {
            echo json_encode(['success' => false, 'error' => $this->upload->display_errors('', '')]);
            return;
        }

        $upload_data = $this->upload->data();
        $file_path   = $upload_data['full_path'];

        $this->load->library('file_compressor');
        $compression = $this->file_compressor->compress($file_path);
        if ($compression['success']) {
            $file_path = $compression['compressed_path'];
        }

        $description = $this->input->post('description') ?: '';
        $insert_data = [
            'referenced_table' => 'formation_seances',
            'referenced_id'    => (int)$seance_id,
            'user_id'          => $this->dx_auth->get_username(),
            'description'      => $description,
            'file'             => gvv_file_ref('uploads', $file_path),
            'club'             => $this->membres_model->section_id(),
        ];

        $this->load->model('attachments_model');
        $this->db->insert('attachments', $insert_data);
        $attachment_id = $this->db->insert_id();

        if (!$attachment_id) {
            if (file_exists($file_path)) {
                unlink($file_path);
            }
            echo json_encode(['success' => false, 'error' => 'Erreur insertion base de données']);
            return;
        }

        echo json_encode([
            'success'       => true,
            'attachment_id' => $attachment_id,
            'description'   => $description,
            'file_name'     => basename($file_path),
            'file_url'      => $this->_formation_attachment_url($attachment_id),
        ]);
    }

    /**
     * GET : retourne le HTML de la liste des pièces jointes d'une séance.
     */
    public function ajax_get_attachments($seance_id) {
        $this->_check_can_view_seance($this->formation_seance_model->get_participants((int)$seance_id));

        $this->load->model('attachments_model');

        $attachments = $this->db
            ->where('referenced_table', 'formation_seances')
            ->where('referenced_id', (int)$seance_id)
            ->order_by('id', 'desc')
            ->get('attachments')
            ->result_array();

        foreach ($attachments as &$att) {
            $att['file_url'] = $this->_formation_attachment_url($att['id']);
        }

        $this->load->library('formation_access');
        $can_edit = $this->formation_access->can_manage_seances();

        $data = [
            'attachments' => $attachments,
            'seance_id'   => (int)$seance_id,
            'can_edit'    => $can_edit,
        ];

        echo $this->load->view('formation_seances_theoriques/attachments_section', $data, true);
    }

    /**
     * POST : met à jour la description d'une pièce jointe.
     * Retourne JSON {success}.
     */
    public function ajax_update_attachment($attachment_id) {
        header('Content-Type: application/json');

        $this->load->library('formation_access');
        if (!$this->formation_access->can_manage_seances()) {
            echo json_encode(['success' => false, 'error' => 'Accès non autorisé']);
            return;
        }

        $attachment = $this->db->where('id', (int)$attachment_id)
            ->where('referenced_table', 'formation_seances')
            ->get('attachments')->row_array();

        if (!$attachment) {
            echo json_encode(['success' => false, 'error' => 'Pièce jointe introuvable']);
            return;
        }

        $description = $this->input->post('description') ?: '';
        $this->db->where('id', (int)$attachment_id)
                 ->update('attachments', ['description' => $description]);

        echo json_encode(['success' => true, 'description' => $description]);
    }

    /**
     * POST : supprime une pièce jointe (fichier + enregistrement).
     * Retourne JSON {success}.
     */
    public function ajax_delete_attachment($attachment_id) {
        header('Content-Type: application/json');

        $this->load->library('formation_access');
        if (!$this->formation_access->can_manage_seances()) {
            echo json_encode(['success' => false, 'error' => 'Accès non autorisé']);
            return;
        }

        $attachment = $this->db->where('id', (int)$attachment_id)
            ->where('referenced_table', 'formation_seances')
            ->get('attachments')->row_array();

        if (!$attachment) {
            echo json_encode(['success' => false, 'error' => 'Pièce jointe introuvable']);
            return;
        }

        $file = gvv_file_path('uploads', $attachment['file']);
        if ($file) {
            unlink($file);
        }

        $this->db->where('id', (int)$attachment_id)->delete('attachments');

        echo json_encode(['success' => true]);
    }

    // -----------------------------------------------------------------------
    // Helpers privés
    // -----------------------------------------------------------------------

    /**
     * Get all members club-wide as potential instructors.
     * Used when "Toutes" section is active: any active member can be selected as instructor.
     * Returns an array suitable for form select: [login => 'nom prenom']
     */
    /**
     * 403 sauf si l'utilisateur voit toutes les formations ou participe à la séance.
     *
     * @param array $participants Participants de la séance (pilote_id)
     */
    private function _check_can_view_seance($participants) {
        if ($this->formation_access->can_view_formations()) {
            return;
        }
        $username = $this->dx_auth->get_username();
        foreach ($participants as $p) {
            if ($p['pilote_id'] === $username) {
                return;
            }
        }
        show_error($this->lang->line('formation_acces_refuse'), 403);
    }

    private function _get_all_instructeurs() {
        return $this->_get_all_members();
    }

    /**
     * Get all members from all sections (club-wide).
     * Used when "Toutes" section is active.
     * Returns an array suitable for form select: [login => 'nom prenom']
     */
    private function _get_all_members() {
        $result = array();
        
        // Raw SQL query to get members without section filtering
        $sql = "
            SELECT DISTINCT m.mlogin, m.mnom, m.mprenom
            FROM membres m
            INNER JOIN comptes c ON c.pilote = m.mlogin
            WHERE c.codec = '411'
            AND c.actif = 1
            AND c.masked = 0
            AND m.actif = 1
            ORDER BY m.mnom, m.mprenom
        ";
        
        $query = $this->db->query($sql);
        $rows = $query->result_array();
        
        foreach ($rows as $row) {
            $result[$row['mlogin']] = $row['mnom'] . ' ' . $row['mprenom'];
        }
        return $result;
    }

    /**
     * Prepare form data for creation/edit forms.
     * Handles cross-section member selection when "Toutes" section is active.
     */
    private function _prepare_form_data($seance, $action, $error = '') {
        // "Toutes" mode: session section_id does not correspond to a real section row.
        // Detect this by checking against the sections table (same pattern as welcome.php).
        $current_section_id = $this->membres_model->section_id();
        $q = $current_section_id
            ? $this->db->where('id', (int)$current_section_id)->get('sections')
            : null;
        $is_all_sections = !$q || $q->num_rows() === 0;

        if ($is_all_sections) {
            // Cross-section: get all members for instructors and participants (no section filter)
            $instructeurs = $this->_get_all_instructeurs();
            $membres = $this->_get_all_members();
        } else {
            // Single section: use normal filtered selectors, passing section_id explicitly
            $instructeurs = $this->membres_model->get_selector_instructeurs($current_section_id);
            $membres = $this->membres_model->get_selector($current_section_id);
        }
        
        return array(
            'controller'       => 'formation_seances_theoriques',
            'action'           => $action,
            'seance'           => $seance,
            'error'            => $error,
            'types_seance'     => $this->formation_type_seance_model->get_selector('theorique'),
            'programmes'       => $this->formation_programme_model->get_selector(),
            'instructeurs'     => $instructeurs,
            'membres'          => $membres,
            'participants_data' => array(),
        );
    }

    private function _formation_attachment_url($attachment_id) {
        return site_url('formation_seances_theoriques/attachment_file/' . (int) $attachment_id);
    }

    /**
     * GET : fichier d'une pièce jointe de séance, pour ceux qui voient la
     * séance (instructeurs, responsables, participants).
     */
    public function attachment_file($attachment_id) {
        $attachment = $this->db->where('id', (int) $attachment_id)
            ->where('referenced_table', 'formation_seances')
            ->get('attachments')->row_array();
        if (!$attachment) {
            show_404();
            return;
        }
        $this->_check_can_view_seance(
            $this->formation_seance_model->get_participants((int) $attachment['referenced_id']));
        $this->load->library('file_response');
        if (!$this->file_response->send('uploads', $attachment['file'])) {
            show_404();
            return;
        }
        exit;
    }

    private function _collect_post() {
        return array(
            'date_seance'    => $this->input->post('date_seance'),
            'type_seance_id' => $this->input->post('type_seance_id'),
            'instructeur_id' => $this->input->post('instructeur_id'),
            'programme_id'   => $this->input->post('programme_id') ?: null,
            'lieu'           => $this->input->post('lieu') ?: null,
            'duree'          => $this->input->post('duree') ?: null,
            'commentaires'   => $this->input->post('commentaires') ?: null,
            'participants'   => $this->input->post('participants') ?: array(),
        );
    }

    private function _collect_seance_data() {
        $programme_id   = $this->input->post('programme_id');
        $duree          = $this->input->post('duree');
        $instructeur_id = $this->input->post('instructeur_id');

        return array(
            'date_seance'    => $this->input->post('date_seance'),
            'type_seance_id' => (int)$this->input->post('type_seance_id'),
            'instructeur_id' => !empty($instructeur_id) ? $instructeur_id : null,
            'programme_id'   => !empty($programme_id)  ? (int)$programme_id  : null,
            'lieu'           => $this->input->post('lieu') ?: null,
            'duree'          => !empty($duree)           ? $duree              : null,
            'commentaires'   => $this->input->post('commentaires') ?: null,
            // Champs vol laissés NULL
            'pilote_id'        => null,
            'machine_id'       => null,
            'nb_atterrissages' => null,
        );
    }
}
