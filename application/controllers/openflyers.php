<?php
if (! defined('BASEPATH'))
    exit('No direct script access allowed');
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
 */
class OpenFlyers extends MY_Controller {

    function __construct() {
        parent::__construct();

        // Feature flag: keep code available but disable runtime access by default.
        if (!$this->config->item('openflyers_enabled')) {
            show_404();
            return;
        }

        // Check if user is logged in or not
        $this->dx_auth->check_login();

        $this->load->helper('validation');
        // Store current URL to reload it after the certificate is granted
        $this->session->set_userdata('return_url', current_url());

        $this->lang->load('welcome');
        $this->load->model('comptes_model');
        $this->load->model('ecritures_model');
        $this->load->model('sections_model');
        $this->load->library('openflyers/SoldesParser');

        // Bouton retour → tableau de bord Trésorerie
        $this->lang->load('tableaux_de_bord');
        $this->load->vars([
            'nav_back_url'   => $this->session->userdata('nav_from_url')   ?: 'welcome/section/treasurer',
            'nav_back_label' => $this->session->userdata('nav_from_label') ?: $this->lang->line('db_section_treasury'),
        ]);
    }

    /**
     * Page de selection du fichier journal OpenFLyers
     */
    function select_operations() {
        $data = array();
        load_last_view('openflyers/select_operations', $data);
    }

    /**
     * Page de selection des soldes de compte clients OpenFLyers
     */
    function select_soldes($compare = false) {
        $data = array();
        $data['compare'] = $compare;
        load_last_view('openflyers/select_soldes', $data);
    }

    /**
     * Selection des dates d'annulation d'import opérations
     */
    function select_annulation() {
        $data = array();
        load_last_view('openflyers/select_annulation', $data);
    }

    /**
     * Import a CSV journal 
     */
    public function import_operations() {
        // Répertoire de travail des restaurations : le fichier importé y reste
        // jusqu'à l'import suivant (son chemin est gardé en session)
        $this->load->library('restore_workdir');
        $upload_path = Restore_workdir::chemin();

        // delete all files in the restore work directory
        // these files are temporary, there is no need to keep them
        // I only keep the last one for debugging
        $files = glob($upload_path . '*'); // get all file names
        foreach ($files as $file) { // iterate files
            if (is_file($file))
                if (!unlink($file)) {
                    gvv_error("Failed to delete file: $file");
                }
        }

        // upload archive
        $config['upload_path'] = $upload_path;
        $config['allowed_types'] = '*';
        $config['max_size'] = '1500'; // in kilobytes (KB)
        $config['overwrite'] = TRUE;

        $this->load->library('upload', $config);


        if (! $this->upload->do_upload()) {
            // On a pas réussi à recharger le fichier
            // On affiche le message d'erreur
            $error = array(
                'error' => $this->upload->display_errors()
            );
            load_last_view('openflyers/select_operations', $error);
        } else {

            // on a chargé le fichier
            $data = $this->upload->data();

            $filename = $config['upload_path'] . $data['file_name'];
            $this->session->set_userdata('file_operations', $filename);
            $this->import_operations_from_file($filename);
        }
    }

    /**
     * Import a CSV journal from a file
     */
    public function import_operations_from_file($filename = null, $status = "") {

        $this->load->library('openflyers/GrandLivreParser');

        if (!$filename) {
            $filename = $this->session->userdata('file_operations');
        }

        if (!$status) {
            $status = $this->session->userdata('status');
            $this->session->unset_userdata('status');
        }

        $filter_active = filtre_actif('openflyers');
        $startDate = filtre_critere('openflyers', 'startDate');
        $endDate = filtre_critere('openflyers', 'endDate');
        $filter_type = filtre_critere('openflyers', 'filter_type');
        if (!$filter_type) {
            $filter_type = "display_all"; // Default filter type
        }
        $current_client = filtre_critere('openflyers', 'current_client');
        if (!$current_client) {
            $current_client = "all"; // Default to "all" if not set
        }

        try {

            $parser = new GrandLivreParser();
            $grand_journal = $parser->parseGrandLivre($filename);
            // gvv_dump($grand_journal['flux_of']);

            $data['titre'] = $grand_journal['header']['titre'];
            $data['date_edition'] = $grand_journal['header']['date_edition'];

            $comptes_table = $parser->OperationsTable($grand_journal);
            // gvv_dump($comptes_table);
            $comptes_html = $parser->toHTML($comptes_table);
            $data['comptes_html'] = $comptes_html;
            $data['section'] = $this->sections_model->section();
            $data['status'] = $status;

            $data['filter_active'] = $filter_active;
            $data['startDate'] = $startDate;
            $data['endDate'] = $endDate;
            $data['filter_type'] = $filter_type;
            $data['current_client'] = $current_client;

            // data for the GVV tab
            $client = ($current_client != "all") ? $current_client : 0;
            $gvv_lines = $this->ecritures_model->select_ecritures_openflyers($data['startDate'], $data['endDate'], $client);

            $cnt = 0;
            $filtered_lines = [];
            foreach ($gvv_lines as &$line) {
                if (preg_match('/OpenFlyers : (\d+)/', $line['num_cheque'], $matches)) {
                    $of_id = $matches[1];
                    $line['of_synchronized'] = (in_array($of_id, $grand_journal['flux_of'])) ? $of_id : false;
                } else {
                    $line['of_synchronized'] = false; // No OpenFlyers ID found
                }
                $cnt++;
                if ($filter_active) {
                    // Apply filter based on type
                    if ($filter_type == 'filter_matched' && $line['of_synchronized']) {
                        $filtered_lines[] = $line;
                    } elseif ($filter_type == 'filter_unmatched' && !$line['of_synchronized']) {
                        $filtered_lines[] = $line;
                    } elseif ($filter_type == 'display_all') {
                        $filtered_lines[] = $line;
                    }
                } else {
                    // No filter, add all lines
                    $filtered_lines[] = $line;
                }
            }

            $data['gvv_lines'] = $this->to_ecritures_table($filtered_lines);

            load_last_view('openflyers/tableOperations', $data);
        } catch (Exception $e) {
            gvv_error($e->getMessage());
            $data['error'] = $e->getMessage();
            load_last_view('openflyers/select_operations', $data);
        }
    }

    /**
     * Import les soldes en CSV
     */
    public function import_soldes($compare = false) {
        // Répertoire de travail des restaurations : le fichier importé y reste
        // jusqu'à l'import suivant (son chemin est gardé en session)
        $this->load->library('restore_workdir');
        $upload_path = Restore_workdir::chemin();

        $compare_date = $this->input->post('import_date');
        if (!$compare_date) {
            $error = array(
                'error' => 'Date non définie'
            );
            load_last_view('openflyers/select_soldes', $error);
            return;
        }

        // delete all files in the restore work directory
        // these files are temporary, there is no need to keep them
        // I only keep the last one for debugging
        $files = glob($upload_path . '*'); // get all file names
        foreach ($files as $file) { // iterate files
            if (is_file($file))
                unlink($file); // delete file
        }

        // upload archive
        $config['upload_path'] = $upload_path;
        $config['allowed_types'] = '*';
        $config['max_size'] = '1500'; // in kilobytes (KB)
        $config['overwrite'] = TRUE;

        $this->load->library('upload', $config);

        if (! $this->upload->do_upload()) {
            // On a pas réussi à charger le fichier
            $error = array(
                'error' => $this->upload->display_errors(),
                'import_date' => $compare_date
            );
            load_last_view('openflyers/select_soldes', $error);
        } else {
            // on a chargé le fichier
            $data = $this->upload->data();
            $filename = $config['upload_path'] . $data['file_name'];
            $this->session->set_userdata('file_soldes', $filename);
            $this->import_soldes_from_file($filename, $compare_date);
        }
    }

    /**
     * Imports account balances from a file and processes them
     *
     * @param string $filename Path to the file containing account balance data
     * @param string $compare_date Optional date for comparing account balances (database format)
     * @throws Exception If there are parsing or processing errors during import
     */
    public function import_soldes_from_file($filename, $compare_date = "") {

        try {
            $parser = new SoldesParser();
            $soldes = $parser->parse($filename);
        } catch (Exception $e) {
            gvv_error($e->getMessage());
            $data['error'] = $e->getMessage();
            load_last_view('openflyers/select_soldes', $data);
            return;
        }

        $soldes_html = $parser->arrayWithControls($soldes, $compare_date);
        $data['soldes'] = $soldes_html;
        $data['error'] = '';

        $data['import_date'] = $compare_date;
        load_last_view('openflyers/tableSoldes', $data);
    }

    /**
     * Génère une écriture d'initialisation de solde pilote
     */
    public function solde_init($compte_gvv, $solde, $date = "") {

        gvv_debug("solde_init($compte_gvv, $solde, $date)");

        // Get club info from compte_gvv
        $compte = $this->comptes_model->get_by_id('id', $compte_gvv);
        if (!$compte) {
            throw new Exception("Compte GVV $compte_gvv non trouvé");
        }

        // Find fonds associatif account for this section
        $fonds_associatif = $this->comptes_model->get_by_section_and_codec($compte['club'], '102');
        if (!$fonds_associatif) {
            throw new Exception("Compte de fonds associatif non trouvé pour la section " . $compte->id_section);
        }

        Transaction_metier::executer($this->db, function () use (
            $compte, $compte_gvv, $fonds_associatif, $solde, $date) {
        // On détruit les initialisations pour ce compte
        $this->ecritures_model->delete_all(["club" => $compte['club'], 'compte1' =>  $compte_gvv, 'compte2' => $fonds_associatif['id']]);
        $this->ecritures_model->delete_all(["club" => $compte['club'], 'compte1' =>  $fonds_associatif['id'], 'compte2' => $compte_gvv]);

        // Generate accounting entries
        $data = array(
            'annee_exercise' => date('Y', strtotime($date)),
            'date_op' => $date,
            'date_creation' => date("Y-m-d"),
            'club' => $compte['club'],
            'compte2' => $compte_gvv,
            'compte1' => $fonds_associatif['id'],
            'montant' => $solde,
            'description' => 'Initialisation du solde',
            'saisie_par' => $this->dx_auth->get_username()
        );
        if ($solde < 0) {
            // On inverse 
            $data['compte1'] = $compte_gvv;
            $data['compte2'] = $fonds_associatif['id'];
            $data['montant'] = -$solde;
        }

        $ecriture = $this->ecritures_model->create($data);
        if (!$ecriture) {
            throw new Exception("Erreur pendant le passage d'écriture de solde:");
        }
        });
    }

    /**
     * Inserts a movement with the given parameters
     *
     * @param array $params Associative array of movement parameters
     * @throws Exception If there is an error during the insertion of the movement 
     */
    public function insert_movement(array $params) {

        // Quel est la section courante?
        $section = $this->sections_model->section();

        // Il faut une section active pour importer les écritures
        if (!$section) return false;

        $compte1 = $this->comptes_model->get_by_id('id', $params['compte1']);
        $compte2 = $this->comptes_model->get_by_id('id', $params['compte2']);

        $section_id = $section['id'];
        $compte1_section = $compte1 ? $compte1['club'] : 0;
        $compte2_section = $compte2 ? $compte2['club'] : 0;

        if (($compte1_section != $section_id) || ($compte2_section != $section_id)) {
            // Aucune des deux écritures n'appartient à la section courante
            // On ne fait rien
            gvv_assert(false, "Incoherence de section pour l'écriture importée : "
                . "section courante=$section_id, "
                . "section compte1=$compte1($compte1_section), "
                . "section compte2=$compte2($compte2_section)", false);
            return false;
        }
        $montant = 0;
        $num_cheque = "OpenFlyers : " . $params['description'];
        $data = array(
            'annee_exercise' => date('Y', $params['date']),
            'date_op' => $params['date'],
            'date_creation' => date("Y-m-d"),
            'club' => $section['id'],
            'compte1' => $params['compte1'],
            'compte2' => $params['compte2'],
            'montant' => $montant,
            'description' => $params['intitule'],
            'num_cheque' => $num_cheque,
            'saisie_par' => $this->dx_auth->get_username()
        );

        if ($params['debit'] != "0.00") {
            $data['montant'] = $params['debit'];
        } else {
            $data['montant'] = $params['credit'];
            $data['compte1'] = $params['compte2'];
            $data['compte2'] = $params['compte1'];
        }

        $ecriture = Transaction_metier::executer($this->db,
            function () use ($data) {
                // Si elle existe détruit l'écriture avec le même numéro de flux OpenFlyers
                $this->ecritures_model->delete_all(["club" => $data['club'], 'num_cheque' =>  $data['num_cheque']]);

                // Insert l'écriture
                return $this->ecritures_model->create($data);
            });

        if (!$ecriture) {
            throw new Exception("Erreur pendant le passage d'écriture de solde:");
        } else {
            return true;
        }
    }

    /**
     * Scan les parametres post et génère les écritures d'initialisation de solde
     */
    public function create_soldes() {

        $compare_soldes = $this->input->post('compare_soldes');
        $import_date = $this->input->post("import_date");

        $file_soldes = $this->session->userdata('file_soldes');

        try {
            $parser = new SoldesParser();
            $soldes = $parser->parse($file_soldes);

            // Quelque soit le mode il faut une date
            if (!$import_date) {
                // On recharge la page
                $soldes_html = $parser->arrayWithControls($soldes);
                $data["error"] = "Date non définie";
                $data['soldes'] = $soldes_html;
                load_last_view('openflyers/tableSoldes', $data);
                return;
            }

            // On a une date, on peut continuer
            if ($compare_soldes) {
                // On compare les soldes
                $data['import_date'] = $import_date;
                $data['soldes'] = $parser->arrayWithControls($soldes, $import_date);
                load_last_view('openflyers/tableSoldes', $data);
                return;
            }

            // On n'est pas en mode comparaison
            // On initialise les soldes
            $date = date_ht2db($import_date);
            Transaction_metier::executer($this->db, function () use ($date) {
                $posts = $this->input->post();
                foreach ($posts as $key => $value) {
                    // echo "$key => $value<br>";
                    if (strpos($key, 'cb_') === 0) {
                        // Key starts with "cb_"
                        $line = str_replace("cb_", "", $key);
                    
                        // Validate line parameter
                        if (!ctype_digit($line)) {
                            gvv_error("Invalid line parameter in create_soldes: $line");
                            continue;
                        }

                        $import_key = "import_" . $line;
                    
                        // Check if import data exists
                        if (!isset($posts[$import_key])) {
                            gvv_error("Missing import data for solde line: $line");
                            continue;
                        }

                        // Validate and decode parameters securely
                        $params = $this->validate_import_params($posts[$import_key], 'soldes');
                        if ($params === false) {
                            gvv_error("Invalid parameters for solde line: $line");
                            continue;
                        }

                        // echo "id_of=$id_of, nom_of=$nom_of, profil=$profil, type=$type, solde=$solde" . "<br>";
                        $this->solde_init($params['compte_gvv'], $params['solde'], $date);
                    }
                }
            });

            $this->import_soldes_from_file($file_soldes, $import_date);
        } catch (Exercice_clos $e) {
            $data['error'] = texte_html($e->getMessage());
            $data['import_date'] = $import_date;
            $data['soldes'] = $parser->arrayWithControls($soldes);
            load_last_view('openflyers/tableSoldes', $data);
        } catch (Exception $e) {
            gvv_error("Erreur: " . $e->getMessage() . "\n");
        }
    }

    /**
     * Validates and decodes base64-encoded JSON parameters safely
     * 
     * @param string $encoded_data Base64-encoded JSON data
     * @param string $expected_type Type of data expected ('operations' or 'soldes')
     * @return array|false Validated parameters or false on validation failure
     */
    private function validate_import_params($encoded_data, $expected_type = 'operations') {
        // Validate base64 input
        if (empty($encoded_data) || !is_string($encoded_data)) {
            gvv_error("Invalid encoded data: empty or not string");
            return false;
        }

        // Validate base64 encoding
        if (!preg_match('/^[A-Za-z0-9+\/]*={0,2}$/', $encoded_data)) {
            gvv_error("Invalid base64 encoding format");
            return false;
        }

        // Decode base64
        $decoded_json = base64_decode($encoded_data, true);
        if ($decoded_json === false) {
            gvv_error("Failed to decode base64 data");
            return false;
        }

        // Validate JSON
        $params = json_decode($decoded_json, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            gvv_error("Invalid JSON data: " . json_last_error_msg());
            return false;
        }

        if (!is_array($params)) {
            gvv_error("Decoded data is not an array");
            return false;
        }

        // Validate parameters based on expected type
        if ($expected_type === 'operations') {
            return $this->validate_operation_params($params);
        } elseif ($expected_type === 'soldes') {
            return $this->validate_solde_params($params);
        }

        gvv_error("Unknown expected type: $expected_type");
        return false;
    }

    /**
     * Validates operation parameters structure and content
     * 
     * @param array $params Parameters to validate
     * @return array|false Validated parameters or false on validation failure
     */
    private function validate_operation_params($params) {
        // Required fields for operations
        $required_fields = ['date', 'intitule', 'description', 'debit', 'credit', 'compte1', 'compte2'];
        
        // Check required fields exist
        foreach ($required_fields as $field) {
            if (!array_key_exists($field, $params)) {
                gvv_error("Missing required field: $field");
                return false;
            }
        }

        // Validate date format (YYYY-MM-DD)
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $params['date'])) {
            gvv_error("Invalid date format: " . $params['date']);
            return false;
        }

        // Validate date is valid
        $date_parts = explode('-', $params['date']);
        if (!checkdate($date_parts[1], $date_parts[2], $date_parts[0])) {
            gvv_error("Invalid date: " . $params['date']);
            return false;
        }

        // Validate string fields (limited length for security)
        $string_fields = ['intitule', 'description'];
        foreach ($string_fields as $field) {
            if (!is_string($params[$field]) || strlen($params[$field]) > 500) {
                gvv_error("Invalid $field: must be string with max 500 characters");
                return false;
            }
        }

        // Validate numeric fields (debit/credit)
        if (!is_numeric($params['debit']) || !is_numeric($params['credit'])) {
            gvv_error("Invalid debit or credit: must be numeric");
            return false;
        }

        // Validate that either debit or credit is zero (accounting rule)
        if (floatval($params['debit']) != 0.0 && floatval($params['credit']) != 0.0) {
            gvv_error("Invalid accounting entry: both debit and credit are non-zero");
            return false;
        }

        // Validate account IDs are integers
        if (!filter_var($params['compte1'], FILTER_VALIDATE_INT) || !filter_var($params['compte2'], FILTER_VALIDATE_INT)) {
            gvv_error("Invalid account IDs: must be integers");
            return false;
        }

        // Sanitize string fields
        $params['intitule'] = trim(strip_tags($params['intitule']));
        $params['description'] = trim(strip_tags($params['description']));

        return $params;
    }

    /**
     * Validates solde parameters structure and content
     * 
     * @param array $params Parameters to validate
     * @return array|false Validated parameters or false on validation failure
     */
    private function validate_solde_params($params) {
        // Required fields for soldes
        $required_fields = ['solde', 'compte_gvv'];
        
        // Check required fields exist
        foreach ($required_fields as $field) {
            if (!array_key_exists($field, $params)) {
                gvv_error("Missing required field: $field");
                return false;
            }
        }

        // Validate solde is numeric
        if (!is_numeric($params['solde'])) {
            gvv_error("Invalid solde: must be numeric");
            return false;
        }

        // Validate compte_gvv is integer
        if (!filter_var($params['compte_gvv'], FILTER_VALIDATE_INT)) {
            gvv_error("Invalid compte_gvv: must be integer");
            return false;
        }

        return $params;
    }

    /**
     * Scan les paramètres post et génère les écritures d'import d'écritures
     * 
     * Les écritures qui n'existent pas sont crée
     * Les écritures qui existent sont remplacées
     * 
     * Si toutes les écritures 411 pour une section sont fournies entre deux dates,
     * on peut les supprimer pour garantir la synchronisation.
     */
    function create_operations() {
        $posts = $this->input->post();

        $status = "";
        foreach ($posts as $key => $value) {
            // echo "$key => $value<br>";
            if (strpos($key, 'cb_') === 0) {
                // Key starts with "cb_" ce sont les checkboxes actives
                $line = str_replace("cb_", "", $key);
                
                // Validate line parameter
                if (!ctype_digit($line)) {
                    gvv_error("Invalid line parameter: $line");
                    continue;
                }
                
                $import_key = "import_" . $line;
                
                // Check if import data exists
                if (!isset($posts[$import_key])) {
                    gvv_error("Missing import data for line: $line");
                    continue;
                }

                // Validate and decode parameters securely
                $params = $this->validate_import_params($posts[$import_key], 'operations');
                if ($params === false) {
                    $status .= '<div class="text-danger">Erreur de validation - Ligne ' . $line . ': paramètres invalides</div>';
                    continue;
                }

                $date = date_db2ht($params['date']);
                $intitule = $params['intitule'];
                $description = $params['description'];
                if ($params['debit'] == "0.00") {
                    $montant = euro($params['credit']);
                } else {
                    $montant = euro($params['debit']);
                }
                $msg = "$date : $intitule ,OpenFleyrs=$description, montant=$montant";

                try {
                    $importe = $this->insert_movement($params);
                } catch (Exercice_clos $e) {
                    $importe = false;
                    $msg .= ' : ' . texte_html($e->getMessage());
                }
                if ($importe) {
                    $status .= '<div class="text-success">Import OK - ' . $msg . '</div>';
                } else {
                    $status .= '<div class="text-danger">Erreur - ' . $msg . '</div>';
                }
            }
        }

        $this->session->set_userdata('status', $status);
        redirect('openflyers/import_operations_from_file');
    }

    public function cancel_operations() {
        $start_date = $this->input->post('start_date');
        $end_date = $this->input->post('end_date');
        $all = $this->input->post('cb_all');
        $error = "";

        $section = $this->sections_model->section();
        if (!$section) {
            // J'avais envisagé de ne pas faire ce test et supporter la suppression
            // sur plusieurs sections. C'était une erreur, cela peut amener à des
            // suppressions d'écritures non voulues dans des sections qui n'utilisent pas OF.
            $error = "Une section doit être active pour supprimer ses opérations. ";
        }
        if (!$start_date) {
            $error .= "<br>Date de début manquante ou incorrecte.";
        }
        if (!$end_date) {
            $error .= "<br>Date de fin manquante ou incorrecte.";
        }

        if ($error) {
            $error = array(
                'error' => $error
            );
            load_last_view('openflyers/select_annulation', $error);
            return;
        }

        $this->display_operations_to_delete($start_date, $end_date, $all, $section['id']);
    }

    /**
     * Displays a table of operations that can be deleted within a specified date range
     * 
     * @param string $start_date The beginning date of the operations to be deleted
     * @param string $end_date The end date of the operations to be deleted
     * @param bool $all Flag to indicate if all operations should be considered
     * @param int $section_id The ID of the section for which operations will be displayed
     */
    public function display_operations_to_delete($start_date, $end_date, $all, $section_id) {
        // echo "display_operations_to_delete($start_date, $end_date, $all, $section_id)";

        $ecritures = $this->ecritures_model->select_ecritures_to_delete($start_date, $end_date, $section_id, $all);

        $table = [];

        foreach ($ecritures as $elt) {

            $checkbox = '<input type="checkbox"'
                . ' name="cb_' . $elt['id'] . '"'
                . ' >';
            $date = date_db2ht($elt['date_op']);

            $anchor1 = anchor_compte($elt['compte1']);
            $anchor2 = anchor_compte($elt['compte2']);

            $lst = [$checkbox, $elt['id'], $date, $elt['codec1'], $anchor1, $elt['codec2'], $anchor2, $elt['description'], $elt['num_cheque'], euro($elt['montant'])];
            $table[] = $lst;
        }

        $data['to_delete'] = $table;
        $data['section'] = $this->sections_model->section();

        load_last_view('openflyers/operationsToDelete', $data);
    }

    /**
     * Supprime les écritures cochées, ou aucune si une seule est refusée.
     *
     * @param string $prefixe début du nom des cases à cocher
     * @return string compte rendu, en HTML
     */
    private function supprimer_selection($prefixe) {
        $ids = array();
        $status = "";
        foreach (array_keys($this->input->post() ?: array()) as $key) {
            if (strpos($key, $prefixe) === 0) {
                $id = substr($key, strlen($prefixe));
                $ids[] = $id;
                $status .= texte_html($this->ecritures_model->image($id))
                    . ' supprimée<br>';
            }
        }
        try {
            $this->ecritures_model->supprimer_ecritures($ids);
            return $status;
        } catch (Ecritures_refusees $e) {
            $this->lang->load('compta');
            return '<div class="text-danger">'
                . $this->lang->line('gvv_compta_refus_aucune') . '<br>'
                . implode('<br>', array_map('texte_html', $e->refus))
                . '</div>';
        } catch (Transaction_annulee $e) {
            return '<div class="text-danger">' . $this->ecritures_model
                ->message_refus('database_delete_error') . '</div>';
        }
    }

    /**
     * Scan les paramètres post et supprime les écritures d'import d'écritures
     * 
     */
    function delete_operations() {
        $status = $this->supprimer_selection('cb_');

        $data['section'] = $this->sections_model->section();
        $data['status'] = $status;

        load_last_view('openflyers/operationsToDelete', $data);
    }

    function delete_all_ecritures() {

        $status = $this->supprimer_selection('cbdel_');

        $this->session->set_userdata('status', $status);
        redirect('openflyers/import_operations_from_file');
    }

    /**
     * Filtrage des opérations
     *       [startDate] => 
     *       [endDate] => 
     *       [filter_type] => filter_matched
     *       [current_client] => 1276
     *       [filtrer] => libellé du bouton
     */
    public function filter() {
        // Redirection vers la page de sélection du relevé
        $post = $this->input->post();
        // gvv_dump($post);
        if (filtre_demande()) {
            // On filtre les opérations
            filtre_enregistrer('openflyers', array(
                'startDate' => $post['startDate'] ?? '',
                'endDate' => $post['endDate'] ?? '',
                'filter_type' => $post['filter_type'] ?? '',
                'current_client' => $post['current_client'] ?? ''
            ));
        } else {
            filtre_effacer('openflyers');
        }

        redirect('openflyers/import_operations_from_file');
    }

    /**
     * Converts GVV lines to a table format for display
     *
     * @param array $gvv_lines Array of GVV lines to convert
     * @return array Formatted array suitable for table display
     */
    function to_ecritures_table($gvv_lines) {
        // gvv_dump($gvv_lines, false);
        $res = [];
        foreach ($gvv_lines as $line) {
            $elt = [];
            $status = '<input type="checkbox" name="cbdel_' . $line['id'] . '" value="1" >';

            $elt[] = $status;
            $elt[] = date_db2ht($line['date_op']);
            $elt[] = euro($line['montant']);
            $elt[] = texte_html($line['description']);
            if ($line['of_synchronized']) {
                $elt[] = '<span class="bg-success badge text-white rounded-pill">' . $line['num_cheque'] . '</span>';
            } else {
                if (!$line['num_cheque']) {
                    $line['num_cheque'] = "OpenFlyers : " . $line['id'];
                }
                $elt[] = '<span class="bg-danger badge text-white rounded-pill">'
                    . $line['num_cheque'] . '</span>';
            }
            $elt[] = anchor_compte($line['compte1']);
            $elt[] = anchor_compte($line['compte2']);
            $res[] = $elt;
        }
        return $res;
    }
}

/* End of file welcome.php */
/* Location: ./application/controllers/welcome.php */