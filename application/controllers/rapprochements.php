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
 * Rapprochements bancaires
 */
class Rapprochements extends MY_Controller {

    protected $shared_reconciliator = null; // Reconciliator partagé pour éviter de reparser

    // Actions qui modifient des données : POST exigé (voir MY_Controller)
    protected $post_only_methods = array('delete_selected_rapprochements',
        'import_releve', 'rapprochez', 'delete_rapprochement', 'delete_all',
        'rapprocher_unique', 'supprimer_rapprochement_unique',
        'rapprocher_multiple', 'supprimer_rapprochement_ecriture',
        'set_gel_ecriture');

    function __construct() {
        parent::__construct();
        // Check if user is logged in or not
        $this->dx_auth->check_login();
        $this->_exiger_tresorier();

        $this->load->helper('validation');
        $this->load->helper('url');
        // Store current URL to reload it after the certificate is granted
        $this->session->set_userdata('return_url', current_url());

        $this->lang->load('welcome');
        $this->load->model('comptes_model');
        $this->load->model('ecritures_model');
        $this->load->model('sections_model');
        $this->lang->load('rapprochements');
        $this->lang->load('compta');
        $this->load->model('associations_ecriture_model');
        $this->load->model('associations_releve_model');

        $this->load->library('rapprochements/Reconciliator');

        // Bouton retour → tableau de bord Trésorerie
        $this->lang->load('tableaux_de_bord');
        $this->load->vars([
            'nav_back_url'   => $this->session->userdata('nav_from_url')   ?: 'welcome/section/treasurer',
            'nav_back_label' => $this->session->userdata('nav_from_label') ?: $this->lang->line('db_section_treasury'),
        ]);
    }

    /**
     * Réserve les rapprochements au trésorier de la section active ; l'export
     * est aussi ouvert au conseil.
     */
    private function _exiger_tresorier() {
        $export = strtolower($this->router->fetch_method()) === 'export_ecritures';
        if (!$this->user_has_role('tresorier')
                && !($export && $this->user_has_role('ca'))) {
            $this->_deny_access();
        }
    }

    /**
     * Motif de refus d'agir sur une écriture ou ses rapprochements, NULL si
     * l'utilisateur est trésorier de la section de l'écriture.
     *
     * @param mixed $id identifiant reçu du navigateur
     * @return string|null
     */
    private function _refus_ecriture($id) {
        $ecriture = (is_int($id) || is_string($id)) && ctype_digit((string) $id)
            ? $this->ecritures_model->get_by_id('id', (int) $id) : NULL;
        if (!$ecriture) {
            return $this->lang->line('gvv_compta_entry_not_found');
        }
        if (!$this->dx_auth->is_admin() && !$this->gvv_authorization
                ->allow_roles('tresorier', (int) $ecriture['club'])) {
            return $this->lang->line('gvv_compta_other_section_cannot_modify');
        }
        return NULL;
    }

    /**
     * Même contrôle pour toutes les écritures rapprochées d'une opération du
     * relevé. Un rapprochement dont l'écriture n'existe plus est accepté.
     */
    private function _refus_operation($string_releve) {
        if (!is_string($string_releve)) {
            return NULL; // refusé par le modèle
        }
        $rapprochements = $this->db->select('id_ecriture_gvv')
            ->where('string_releve', $string_releve)
            ->where('id_ecriture_gvv IS NOT NULL', NULL, FALSE)
            ->get('associations_ecriture')->result_array();
        foreach ($rapprochements as $rapprochement) {
            $refus = $this->_refus_ecriture($rapprochement['id_ecriture_gvv']);
            if ($refus) {
                return $refus;
            }
        }
        return NULL;
    }

    /**
     * Display bank statement file selection page
     * 
     * Loads the initial page for bank reconciliation where users can select
     * a bank account and upload a bank statement file. Initializes filter
     * parameters from session data and prepares dropdown selectors.
     * 
     * @return void Loads the bank statement selection view
     */
    function select_releve() {
        $data = array();

        $bank_selector = $this->comptes_model->selector_with_null([
            "codec >=" => "5",
            'codec <' => "6"
        ], TRUE);
        $this->gvvmetadata->set_selector('bank_selector', $bank_selector);
        $data['bank_selector'] = $bank_selector;
        $data['bank_account'] = ''; // Default value for the dropdown

        $data += $this->donnees_filtre();

        // Rapprochements existants
        $errors = $this->session->userdata('errors');
        if ($errors) {
            $data['error'] = implode('<br>', $errors);
            $this->session->unset_userdata('errors');
        }

        $section = $this->sections_model->section();
        $section_id = $section ? $section['id'] : null;
        $data['rapprochements'] = $this->associations_ecriture_model->select_rapprochements(
            $data['startDate'], $data['endDate'], 9999, 0, $section_id);

        load_last_view('rapprochements/select_releve', $data);
    }

    /**
     * Revient au choix du relevé, avec un message d'erreur
     */
    private function retour_au_choix($erreur) {
        $this->session->set_userdata('errors', [$erreur]);
        redirect('rapprochements/select_releve');
    }

    /**
     * Delete rapprochements selected from the select_releve page
     */
    public function delete_selected_rapprochements() {
        $ids = $this->input->post('rapprochement_ids');
        $errors = [];
        if (!empty($ids) && is_array($ids)) {
            foreach ($ids as $id) {
                $id = (int)$id;
                $rapprochement = $this->associations_ecriture_model
                    ->get_by_id('id', $id);
                if (!$rapprochement) {
                    continue;
                }
                $ecriture_id = $rapprochement['id_ecriture_gvv'];
                $refus = $ecriture_id ? $this->_refus_ecriture($ecriture_id) : NULL;
                if ($refus) {
                    $errors[] = "$ecriture_id : $refus";
                    continue;
                }
                $this->associations_ecriture_model->delete(['id' => $id]);
            }
        }
        if ($errors) {
            $this->session->set_userdata('errors', $errors);
        }
        redirect('rapprochements/select_releve');
    }

    /**
     * Charge ou retourne le reconciliator en cache
     */
    private function get_reconciliator() {
        if ($this->shared_reconciliator !== null) {
            return $this->shared_reconciliator;
        }

        $filename = $this->session->userdata('file_releve');
        if (!$filename) {
            throw new Exception('Aucun fichier relevé en session');
        }

        $this->load->library('rapprochements/ReleveParser');
        $parser = new ReleveParser();
        $parser_result = $parser->parse($filename);

        // gvv_dump($parser_result);

        $this->shared_reconciliator = new Reconciliator($parser_result);
        
        $this->shared_reconciliator->set_filename($filename);

        // $this->shared_reconciliator->dump();

        return $this->shared_reconciliator;
    }

    /**
     * Import a bank statement CSV file via file upload
     * 
     * Handles the file upload process for bank statement files, validates the upload,
     * and redirects to the import processing page. Cleans up previous temporary files
     * to maintain disk space.
     * 
     * @return void Redirects to appropriate view based on upload success/failure
     * @throws Exception If file upload fails or directory permissions are inadequate
     */
    public function import_releve() {

        // Répertoire de travail des restaurations, non servi par le web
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
            // Le relevé n'a pas été reçu : retour au choix, avec l'explication
            $this->retour_au_choix($this->upload->display_errors('', ''));
        } else {
            // on a chargé le fichier
            $data = $this->upload->data();

            filtre_effacer('rapprochements');

            $filename = $config['upload_path'] . $data['file_name'];
            $this->session->set_userdata('file_releve', $filename);

            $this->import_releve_from_file();
        }
    }

    /**
     * Retrieves GVV bank transaction lines within a specified date range.
     *
     * @param string $startDate The start date (inclusive) for filtering transactions, in 'YYYY-MM-DD' format.
     * @param string $endDate The end date (inclusive) for filtering transactions, in 'YYYY-MM-DD' format.
     * @param string $gvv_bank The identifier or name of the GVV bank account to filter transactions.
     *
     * @return array Returns an array of transaction lines. Each line is typically represented as an associative array
     *              containing details such as date, amount, description, and other relevant fields for the transaction.
     */
    protected function get_gvv_lines($startDate, $endDate, $gvv_bank) {
        $gvv_lines = $this->ecritures_model->select_ecritures_rapprochements($startDate, $endDate, $gvv_bank);

        foreach ($gvv_lines as &$gvv_line) {
            $id = $gvv_line['id'];
            $rapproched = $this->associations_ecriture_model->get_rapproches($id);
            $gvv_line['rapproched'] = $rapproched;
        }

        return $gvv_lines;
    }

    /**
     * Écritures GVV de la période, selon leur rapprochement. Les écritures non
     * rapprochées ne se distinguent pas par leurs suggestions : celles-ci
     * n'existent que pour les opérations du relevé.
     */
    private function get_filtered_gvv_lines($gvv_bank) {
        $filtre = filtre_lire('rapprochements', $this->criteres(),
            $this->annee_en_cours());
        $lignes = $this->get_gvv_lines($filtre['startDate'],
            $filtre['endDate'], $gvv_bank);
        if (!$filtre['filter_type']) {
            return $lignes;
        }
        $rapprochees = $filtre['filter_type'] == 'filter_matched';
        return array_values(array_filter($lignes,
            function ($ligne) use ($rapprochees) {
                return (bool) $ligne['rapproched'] === $rapprochees;
            }));
    }

    /** Critères du filtre, voir filtre_trier() */
    private function criteres() {
        return array(
            'startDate' => 'date',
            'endDate' => 'date',
            'filter_type' => filtre_proposes(
                $this->lang->line('gvv_rapprochements_filtre_etats')),
            'type_selector' => filtre_proposes(
                $this->reconciliator->recognized_types())
        );
    }

    /** Période appliquée aux écritures tant que l'utilisateur n'en choisit pas */
    private function annee_en_cours() {
        return array('startDate' => date('Y') . '-01-01',
            'endDate' => date('Y') . '-12-31');
    }

    /** Données de la carte de filtre (rapprochements/bs_filtre.php) */
    private function donnees_filtre() {
        return filtre_lire('rapprochements', $this->criteres(),
            $this->annee_en_cours()) + array(
            'filter_active' => filtre_actif('rapprochements'),
            'types_operation' => $this->reconciliator->recognized_types());
    }

    /**
     * Import and process bank statement from uploaded file using Reconciliator
     * 
     * Main entry point for bank reconciliation. Processes the uploaded bank statement file,
     * applies filters, generates HTML tables for display, and loads the reconciliation interface.
     * Handles both bank statement operations and GVV accounting entries for comparison.
     * 
     * @return void Loads the reconciliation view or error view on exception
     * @throws Exception If file processing fails or reconciliator encounters errors
     */
    public function import_releve_from_file() {

        try {
            // Réinitialiser le reconciliator en cache quand on recharge la page principale
            $this->shared_reconciliator = null;
            $reconciliator = $this->get_reconciliator();

            $data['section'] = $this->sections_model->section();
            $data['header'] = $reconciliator->header();
            $data['count_selected'] = $reconciliator->filtered_operations_count();
            $data['html_tables'] = $reconciliator->to_HTML();

            $data += $this->donnees_filtre();
            $data['maxDays'] = $this->session->userdata('rapprochement_delta') ?? 5;
            if (!$data['maxDays']) {
                $data['maxDays'] = 5; // Default delta value
            }
            $data['smartMode'] = $this->session->userdata('rapprochement_smart_mode') ?? false;

            $data['releve_tab_visible'] = true;
            $data['status'] = "";
            $data['errors'] = $this->session->userdata('errors');
            $this->session->unset_userdata('errors');

            // data for the GVV tab
            // récupérer le gvv_bank depuis le reconciliator
            $gvv_bank = $reconciliator->gvv_bank_account();

            $filtered_lines = $this->get_filtered_gvv_lines($gvv_bank);
            $data['gvv_lines'] = $this->to_ecritures_table($filtered_lines);

            load_last_view('rapprochements/tableRapprochements', $data);
        } catch (Exception $e) {
            gvv_error("Erreur: " . $e->getMessage() . "\n");
            $this->retour_au_choix($e->getMessage());
        }
    }

    /**
     * Process bank reconciliation between statement operations and GVV accounting entries
     * 
     * Handles both single and multiple reconciliations, validates user selections,
     * prevents duplicate assignments, and creates associations between bank statement
     * operations and GVV accounting entries. Supports manual mode for direct reconciliation.
     * 
     * @return void Redirects to import page with success/error status
     * @throws Exception If validation fails or database operations encounter errors
     */
    public function rapprochez() {
        // Rapproche les écritures sélectionnées

        $post = $this->input->post();

        // Input validation for POST data
        if (empty($post) || !is_array($post)) {
            $this->session->set_userdata('errors', ['Aucune donnée reçue pour le rapprochement']);
            redirect('rapprochements/import_releve_from_file');
            return;
        }

        $counts = [];
        $operations = [];

        // Déterminer si c'est un rapprochement manuel
        $is_manual = $this->input->post('manual_mode') === '1';

        if (isset($post['button']) && $post['button'] == 'Supprimer les rapprochements') {
            // On supprime les rapprochements
            $this->delete_rapprochement();
            return;
        }

        // Process valid selections
        foreach ($post as $key => $value) {
            if (strpos($key, 'cb_') === 0) {
                $line = str_replace('cb_', '', $key);

                if (isset($post['string_releve_' . $line])) {
                    $string_releve = $post['string_releve_' . $line];

                    // Validate string_releve input
                    if (empty($string_releve) || !is_string($string_releve)) {
                        gvv_error("Invalid string_releve for line $line");
                        continue; // Skip this operation
                    }

                    // Check string length for security
                    if (strlen($string_releve) > 512) {
                        gvv_error("String releve too long for line $line: " . strlen($string_releve) . " characters");
                        continue; // Skip this operation
                    }

                    $operations[$line] = ['string_releve' => $string_releve];
                } else {
                    gvv_dump('string_releve_' . $line . "not defined");
                }

                // Check for single ecriture selection
                if (isset($post['op_' . $line]) && $post['op_' . $line] !== '') {
                    // echo "op_$line => " . $post['op_' . $line] . "<br>";
                    $op = $post['op_' . $line];
                    // Count occurrences of this operation ID
                    if (!isset($counts[$op])) {
                        $counts[$op] = 0;
                    }
                    $counts[$op]++;
                    $operations[$line]['ecriture'] = $post['op_' . $line];
                } else {
                    // Check for multiple ecritures selection (rapprochement multiple)
                    $multiple_ecritures = [];
                    foreach ($post as $multi_key => $multi_value) {
                        // Look for pattern cbmulti_LINE_ECRITURE_ID
                        if (strpos($multi_key, 'cbmulti_' . $line . '_') === 0) {
                            $ecriture_id = str_replace('cbmulti_' . $line . '_', '', $multi_key);
                            if ($multi_value == '1') {
                                $multiple_ecritures[] = $ecriture_id;
                                // Count occurrences of this operation ID
                                if (!isset($counts[$ecriture_id])) {
                                    $counts[$ecriture_id] = 0;
                                }
                                $counts[$ecriture_id]++;
                            }
                        }
                    }

                    if (!empty($multiple_ecritures)) {
                        $operations[$line]['multiple_ecritures'] = $multiple_ecritures;
                    } else {
                        // En mode manuel, $line est directement l'ID de l'écriture
                        if ($is_manual && is_numeric($line)) {
                            $operations[$line]['ecriture'] = $line;
                            if (!isset($counts[$line])) {
                                $counts[$line] = 0;
                            }
                            $counts[$line]++;
                        } else {
                            gvv_dump('op_' . $line . " not defined and no multiple ecritures found");
                        }
                    }
                }
            }
        }

        $errors = [];

        foreach ($counts as $key => $value) {
            if ($value > 1) {
                $image = $this->ecritures_model->image($key);
                $errors[] = "L'écriture $image a été sélectionnée $value fois";
            }
            $refus = $this->_refus_ecriture($key);
            if ($refus) {
                $errors[] = htmlspecialchars($key) . " : $refus";
            }
        }
        if ($errors) {
            $this->session->set_userdata('errors', $errors);
            redirect('rapprochements/import_releve_from_file');
            return;
        }

        // process valid operations
        foreach ($operations as $key => $ope) {
            if (isset($ope['ecriture'])) {
                // Single reconciliation
                $this->associations_ecriture_model->check_and_create([
                    'string_releve' => $ope['string_releve'],
                    'id_ecriture_gvv' => $ope['ecriture']
                ]);
            } elseif (isset($ope['multiple_ecritures'])) {
                // Multiple reconciliations
                foreach ($ope['multiple_ecritures'] as $ecriture_id) {
                    $this->associations_ecriture_model->check_and_create([
                        'string_releve' => $ope['string_releve'],
                        'id_ecriture_gvv' => $ecriture_id
                    ]);
                }
            }
        }

        redirect('rapprochements/import_releve_from_file');
    }

    /**
     * Delete selected reconciliation associations
     * 
     * Processes POST data to identify and delete reconciliation associations
     * between bank statement operations and GVV accounting entries based on
     * string_releve identifiers from selected checkboxes.
     * 
     * @return void Redirects to import page after processing deletions
     */
    function delete_rapprochement() {
        // Supprime les rapprochements sélectionnés
        $post = $this->input->post() ?: [];
        $errors = [];

        // Process valid selections
        foreach ($post as $key => $value) {
            if (strpos($key, 'cbdel_') === 0) {
                $line = str_replace('cbdel_', '', $key);
                if (isset($post['string_releve_' . $line])) {

                    $operation = $post['string_releve_' . $line];
                    $refus = $this->_refus_operation($operation);
                    if ($refus) {
                        $errors[] = $refus;
                        continue;
                    }
                    $this->associations_ecriture_model->delete_by_string_releve($operation);
                } else {
                    gvv_dump('string_releve_' . $line . "not defined");
                }
            }
        }
        if ($errors) {
            $this->session->set_userdata('errors', array_unique($errors));
        }
        redirect('rapprochements/import_releve_from_file');
    }

    /**
     * Enregistre ou efface les critères du filtre, puis revient à la page qui
     * l'a envoyé : relevé, rapprochement manuel d'une opération, ou choix du
     * relevé avec la liste des rapprochements existants
     */
    public function filter() {
        filtre_saisir('rapprochements', $this->criteres(),
            $this->annee_en_cours());
        filtre_ordonner_periode('rapprochements', 'startDate', 'endDate');

        $retour = $this->input->post('retour');
        if ($retour === 'manuel') {
            redirect('rapprochements/rapprochement_manuel?'
                . http_build_query(array(
                    'line' => (int) $this->input->post('line'),
                    'gvv_bank_account' =>
                        (int) $this->input->post('gvv_bank_account'))));
        }
        redirect($retour === 'select_releve' ? 'rapprochements/select_releve'
            : 'rapprochements/import_releve_from_file');
    }

    /**
     * Update maximum days window for bank reconciliation matching (AJAX)
     * 
     * Updates the session variable for the maximum number of days used in
     * automatic reconciliation matching algorithms. Returns JSON response.
     * 
     * @return void Outputs JSON response with success status
     */
    public function max_days_change() {
        // Change le nombre de jours maximum pour le rapprochement
        $delta = $this->input->get('maxDays');
        $this->session->set_userdata('rapprochement_delta', $delta);

        $json = json_encode(['success' => true]);
        gvv_debug("max_days_change($delta)" . $json);
        $this->output
            ->set_content_type('application/json')
            ->set_output($json);
    }

    /**
     * Toggle smart reconciliation mode (AJAX)
     * 
     * Updates the session variable for intelligent reconciliation mode which
     * enables advanced matching algorithms for automatic reconciliation.
     * Returns JSON response with operation status.
     * 
     * @return void Outputs JSON response with success status
     */
    public function smart_mode_change() {
        // Change le mode de rapprochement intelligent
        $smartMode = $this->input->get('smartMode') === 'true';
        $this->session->set_userdata('rapprochement_smart_mode', $smartMode);

        $json = json_encode(['success' => true]);
        $this->output
            ->set_content_type('application/json')
            ->set_output($json);
    }

    /** Supprime les rapprochements d'une écriture ; renvoie le compte rendu */
    private function _supprimer_rapprochements($id) {
        $status = '';
        $rapproched = $this->associations_ecriture_model->get_rapproches($id);
        foreach ($rapproched as $r) {
            $status .= "rapprochement " . $r['id'] . " supprimé<br>";
        }
        $this->associations_ecriture_model->delete_rapprochements($id);
        return $status;
    }

    /**
     * Delete all selected reconciliations or accounting entries
     * 
     * Bulk operation to delete either reconciliation associations or both
     * reconciliations and the underlying accounting entries based on user selection.
     * Processes checkboxes with 'cbdel_' prefix to identify target entries.
     * 
     * @return void Redirects to import page with status message
     */
    function delete_all() {

        $posts = $this->input->post() ?: [];

        if (!isset($posts['button']) || $posts['button'] == 'Supprimez les rapprochements sélectionnés') {
            $rappro = true;
        } else {
            $rappro = false;
        }

        $status = "";
        $errors = [];
        $ids = [];
        foreach (array_keys($posts) as $key) {
            // Les cases cochées commencent par cbdel_
            if (strpos($key, 'cbdel_') === 0) {
                $ids[] = str_replace("cbdel_", "", $key);
            }
        }

        if ($rappro) {
            foreach ($ids as $id) {
                $refus = $this->_refus_ecriture($id);
                if ($refus) {
                    $errors[] = htmlspecialchars($id) . " : $refus";
                    continue;
                }
                $status .= $this->_supprimer_rapprochements($id);
            }
        } elseif ($ids) {
            // Toutes les écritures sélectionnées, ou aucune
            try {
                Transaction_metier::executer($this->db,
                    function () use ($ids, &$status) {
                        $images = [];
                        foreach ($ids as $id) {
                            $images[] = $this->ecritures_model->image($id);
                        }
                        $this->ecritures_model->supprimer_ecritures($ids,
                            function ($ecriture) {
                                return $this->_refus_ecriture($ecriture['id']);
                            });
                        foreach ($images as $image) {
                            $status .= "$image supprimée<br>";
                        }
                    });
            } catch (Ecritures_refusees $e) {
                $errors = array_merge(
                    [$this->lang->line('gvv_compta_refus_aucune')],
                    array_map(function ($motif) {
                        return htmlspecialchars($motif, ENT_NOQUOTES);
                    }, array_values($e->refus)));
            } catch (Transaction_annulee $e) {
                $errors[] = $this->ecritures_model
                    ->message_refus('database_delete_error');
            }
        }

        $this->session->set_userdata('status', $status);
        if (!empty($errors)) {
            $this->session->set_userdata('errors', $errors);
        }
        redirect('rapprochements/import_releve_from_file');
    }

    /**
     * Converts GVV accounting entries to HTML table format for display
     *
     * Transforms an array of GVV accounting lines into a formatted array suitable
     * for HTML table display. Adds checkboxes, status badges, and formatted data
     * columns. Reconciled entries show green badges, unreconciled show red badges.
     *
     * @param array $gvv_lines Array of GVV accounting entries to convert
     * @return array Formatted array with HTML elements suitable for table display
     */
    function to_ecritures_table($gvv_lines) {
        // gvv_dump($gvv_lines);
        $res = [];
        foreach ($gvv_lines as $line) {
            $elt = [];

            if ($line['rapproched']) {
                // Badge vert cliquable pour supprimer le rapprochement
                $badge = '<span class="bg-success badge text-white rounded-pill ms-1 cursor-pointer supprimer-rapprochement-badge" 
                            data-ecriture-id="' . $line['id'] . '" 
                            title="Cliquez pour supprimer le rapprochement">' . $line['id'] . '</span>';
                $element = '<input type="checkbox" name="cbdel_' . $line['id'] . '" value="1"">' . $badge;
            } else {
                $element = '<input type="checkbox" name="cbdel_' . $line['id'] . '" value="1"">'
                    . '<span class="bg-danger badge text-white rounded-pill ms-1">' . $line['id'] . '</span>';
            }
            $element .= anchor_ecriture_edit($line['id'], ' class="ms-1"');
            $element .= anchor_ecriture_delete($line['id'], ' class="ms-1"');
            $elt[] = $element;


            $sort_date = str_replace('-', '', substr($line['date_op'], 0, 10));
            $elt[] = '<span class="d-none">' . $sort_date . '</span>' . date_db2ht($line['date_op']);
            $elt[] = euro($line['montant']);
            $elt[] = texte_html($line['description']);
            $elt[] = $line['num_cheque'];
            $elt[] = anchor_compte($line['compte1']);
            $elt[] = anchor_compte($line['compte2']);

            $gel = isset($line['gel']) ? (int)$line['gel'] : 0;
            if ($gel) {
                $elt[] = '<span class="gel-ecriture-badge" data-ecriture-id="' . $line['id'] . '" data-gel="1"'
                    . ' title="Cliquez pour dégeler" style="cursor:pointer">❄️</span>';
            } else {
                $elt[] = '<span class="gel-ecriture-badge" data-ecriture-id="' . $line['id'] . '" data-gel="0"'
                    . ' title="Cliquez pour geler" style="cursor:pointer">🔓</span>';
            }
            $res[] = $elt;
        }
        return $res;
    }

    /**
     * Export GVV accounting entries in CSV or PDF format
     *
     * Exports the current selection of GVV accounting entries respecting active filters.
     * Supports both CSV (Excel-compatible) and PDF output formats. Ouvert au
     * trésorier et au conseil (voir _exiger_tresorier).
     *
     * @param string $mode Export format: 'csv' or 'pdf' (default: 'csv')
     * @return void Outputs file for download
     */
    public function export_ecritures($mode = 'csv') {
        // Get reconciliator to retrieve GVV bank account
        $reconciliator = $this->get_reconciliator();
        $gvv_bank = $reconciliator->gvv_bank_account();

        // Get filtered GVV lines (respects current filters)
        $filtered_lines = $this->get_filtered_gvv_lines($gvv_bank);

        // Replace account IDs with account names for export
        foreach ($filtered_lines as &$line) {
            $line['compte1'] = isset($line['compte1_nom']) ? $line['compte1_nom'] : $line['compte1'];
            $line['compte2'] = isset($line['compte2_nom']) ? $line['compte2_nom'] : $line['compte2'];
        }
        unset($line);

        // Fields to export (matching display columns, excluding checkboxes/actions)
        $fields = array('id', 'date_op', 'montant', 'description', 'num_cheque', 'compte1', 'compte2');
        $title = $this->lang->line('gvv_rapprochements_title') . ' - ' . $this->lang->line('gvv_rapprochements_ecritures_gvv');

        if ($mode === 'csv') {
            return $this->gvvmetadata->csv_table('ecritures', $filtered_lines, array(
                'title' => $title,
                'fields' => $fields,
            ));
        }

        // PDF export
        $this->load->library('Pdf');
        $pdf = new Pdf();
        $pdf->AddPage('L'); // Landscape orientation

        // Column widths (total ~270mm for landscape A4)
        $width = array(15, 25, 25, 100, 30, 37, 38);

        $this->gvvmetadata->pdf_table('ecritures', $filtered_lines, $pdf, array(
            'title' => $title,
            'fields' => $fields,
            'width' => $width,
        ));

        $pdf->Output('I', pdf_filename($title));
    }

    /**
     * Reconcile a single bank operation with a GVV accounting entry (AJAX)
     *
     * Creates a reconciliation association between a bank statement operation
     * and a GVV accounting entry. Validates inputs and returns JSON response
     * with operation status. Only accessible via AJAX requests.
     *
     * @return void Outputs JSON response with success/error status and message
     */
    public function rapprocher_unique() {
        // Vérifier que c'est une requête AJAX
        if (!$this->input->is_ajax_request()) {
            show_404();
            return;
        }

        $response = array('success' => false, 'message' => '');

        try {
            $string_releve = $this->input->post('string_releve');
            $ecriture_id = $this->input->post('ecriture_id');

            // Enhanced input validation
            if (empty($string_releve) || empty($ecriture_id)) {
                $response['message'] = 'Paramètres manquants';
            } elseif (!is_string($string_releve) || strlen($string_releve) > 512) {
                $response['message'] = 'Paramètre string_releve invalide';
            } elseif (!is_numeric($ecriture_id) || $ecriture_id <= 0) {
                $response['message'] = 'Paramètre ecriture_id invalide';
            } elseif ($refus = $this->_refus_ecriture($ecriture_id)) {
                $response['message'] = $refus;
            } else {
                // Créer l'association
                $result = $this->associations_ecriture_model->check_and_create([
                    'string_releve' => $string_releve,
                    'id_ecriture_gvv' => $ecriture_id
                ]);

                if ($result) {
                    $response['success'] = true;
                    $response['message'] = 'Rapprochement effectué avec succès';
                } else {
                    $response['message'] = 'Erreur lors du rapprochement';
                }
            }
        } catch (Exception $e) {
            $error_msg = 'Erreur lors du rapprochement unique: ' . $e->getMessage();
            gvv_error($error_msg);
            $response['message'] = 'Erreur: ' . $e->getMessage();
        }

        $this->output
            ->set_content_type('application/json')
            ->set_output(json_encode($response));
    }

    /**
     * Delete a single reconciliation association (AJAX)
     * 
     * Removes the reconciliation association for a specific bank statement operation
     * identified by its string_releve. Validates input and returns JSON response
     * with operation status. Only accessible via AJAX requests.
     * 
     * @return void Outputs JSON response with success/error status and message
     */
    public function supprimer_rapprochement_unique() {
        // Vérifier que c'est une requête AJAX
        if (!$this->input->is_ajax_request()) {
            show_404();
            return;
        }

        $response = array('success' => false, 'message' => '');

        try {
            $string_releve = $this->input->post('string_releve');

            // Enhanced input validation
            if (empty($string_releve)) {
                $response['message'] = 'Paramètre manquant';
            } elseif (!is_string($string_releve) || strlen($string_releve) > 512) {
                $response['message'] = 'Paramètre string_releve invalide';
            } elseif ($refus = $this->_refus_operation($string_releve)) {
                $response['message'] = $refus;
            } else {
                // Supprimer l'association
                $result = $this->associations_ecriture_model->delete_by_string_releve($string_releve);

                if ($result !== false) {
                    $response['success'] = true;
                    $response['message'] = 'Rapprochement supprimé avec succès';
                } else {
                    $response['message'] = 'Erreur lors de la suppression du rapprochement';
                }
            }
        } catch (Exception $e) {
            $error_msg = 'Erreur lors de la suppression du rapprochement: ' . $e->getMessage();
            gvv_error($error_msg);
            $response['message'] = 'Erreur: ' . $e->getMessage();
        }

        $this->output
            ->set_content_type('application/json')
            ->set_output(json_encode($response));
    }

    /**
     * Reconcile multiple GVV entries with a single bank statement operation (AJAX)
     * 
     * Creates multiple reconciliation associations between one bank statement operation
     * and several GVV accounting entries. Validates inputs, processes each reconciliation,
     * and returns detailed JSON response with success/error counts and messages.
     * Only accessible via AJAX requests.
     * 
     * @return void Outputs JSON response with detailed operation results
     */
    public function rapprocher_multiple() {
        // Vérifier que c'est une requête AJAX
        if (!$this->input->is_ajax_request()) {
            show_404();
            return;
        }

        $response = array('success' => false, 'message' => '');

        try {
            $string_releve = $this->input->post('string_releve');
            $ecriture_ids = $this->input->post('ecriture_ids');

            // Enhanced input validation
            if (empty($string_releve) || empty($ecriture_ids)) {
                $response['message'] = 'Paramètres manquants';
            } elseif (!is_string($string_releve) || strlen($string_releve) > 512) {
                $response['message'] = 'Paramètre string_releve invalide';
            } else {
                // Décoder les IDs des écritures
                $ecriture_ids_array = json_decode($ecriture_ids, true);

                if (!is_array($ecriture_ids_array) || empty($ecriture_ids_array)) {
                    $response['message'] = 'Format des IDs d\'écritures invalide';
                } else {
                    // Additional validation: check all ecriture IDs are numeric
                    $validation_failed = false;
                    foreach ($ecriture_ids_array as $ecriture_id) {
                        if (!is_numeric($ecriture_id) || $ecriture_id <= 0) {
                            $response['message'] = 'ID d\'écriture invalide: ' . $ecriture_id;
                            $validation_failed = true;
                            break;
                        }
                        $refus = $this->_refus_ecriture($ecriture_id);
                        if ($refus) {
                            $response['message'] = "$ecriture_id : $refus";
                            $validation_failed = true;
                            break;
                        }
                    }

                    if (!$validation_failed) {
                        $success_count = 0;
                        $errors = array();

                        // Créer un rapprochement pour chaque écriture
                        foreach ($ecriture_ids_array as $ecriture_id) {
                            try {
                                $result = $this->associations_ecriture_model->check_and_create([
                                    'string_releve' => $string_releve,
                                    'id_ecriture_gvv' => $ecriture_id
                                ]);

                                if ($result) {
                                    $success_count++;
                                } else {
                                    $errors[] = "Erreur lors du rapprochement de l'écriture $ecriture_id";
                                }
                            } catch (Exception $e) {
                                $errors[] = "Exception pour l'écriture $ecriture_id: " . $e->getMessage();
                            }
                        }

                        if ($success_count > 0 && empty($errors)) {
                            $response['success'] = true;
                            $response['message'] = "Rapprochement multiple effectué avec succès ($success_count écritures)";
                        } elseif ($success_count > 0 && !empty($errors)) {
                            $response['success'] = true;
                            $response['message'] = "Rapprochement partiel: $success_count succès, " . count($errors) . " erreurs";
                            $response['errors'] = $errors;
                        } else {
                            $response['message'] = 'Aucun rapprochement n\'a pu être effectué';
                            $response['errors'] = $errors;
                        }
                    }
                }
            }
        } catch (Exception $e) {
            $error_msg = 'Erreur lors du rapprochement multiple: ' . $e->getMessage();
            gvv_error($error_msg);
            $response['message'] = 'Erreur: ' . $e->getMessage();
        }

        $this->output
            ->set_content_type('application/json')
            ->set_output(json_encode($response));
    }

    /**
     * Delete reconciliation associations for a specific GVV accounting entry (AJAX)
     * 
     * Removes all reconciliation associations for a specific GVV accounting entry
     * identified by its ecriture_id. Called from the GVV entries tab to clean up
     * reconciliations. Only accessible via AJAX requests.
     * 
     * @return void Outputs JSON response with success/error status and message
     */
    public function supprimer_rapprochement_ecriture() {
        // Vérifier que c'est une requête AJAX
        if (!$this->input->is_ajax_request()) {
            show_404();
            return;
        }

        $response = array('success' => false, 'message' => '');

        try {
            $ecriture_id = $this->input->post('ecriture_id');

            if (empty($ecriture_id)) {
                $response['message'] = 'ID d\'écriture manquant';
            } elseif ($refus = $this->_refus_ecriture($ecriture_id)) {
                $response['message'] = $refus;
            } else {
                // Supprimer tous les rapprochements de cette écriture
                $result = $this->associations_ecriture_model->delete_rapprochements($ecriture_id);

                if ($result !== false) {
                    $response['success'] = true;
                    $response['message'] = 'Rapprochement supprimé avec succès';
                } else {
                    $response['message'] = 'Erreur lors de la suppression du rapprochement';
                }
            }
        } catch (Exception $e) {
            $error_msg = 'Erreur lors de la suppression de rapprochement d\'écriture: ' . $e->getMessage();
            gvv_error($error_msg);
            $response['message'] = 'Erreur: ' . $e->getMessage();
        }

        $this->output
            ->set_content_type('application/json')
            ->set_output(json_encode($response));
    }

    /**
     * Gèle ou dégèle une écriture (AJAX)
     *
     * @return void JSON response
     */
    public function set_gel_ecriture() {
        if (!$this->input->is_ajax_request()) {
            show_404();
            return;
        }

        $response = array('success' => false, 'message' => '');

        $ecriture_id = $this->input->post('ecriture_id');
        $new_gel     = $this->input->post('gel');

        if (empty($ecriture_id) || !is_numeric($ecriture_id) || $ecriture_id <= 0) {
            $response['message'] = 'ID écriture invalide';
        } elseif (!in_array((string)$new_gel, ['0', '1'])) {
            $response['message'] = 'Valeur gel invalide';
        } elseif ($refus = $this->_refus_ecriture($ecriture_id)) {
            $response['message'] = $refus;
        } else {
            $this->ecritures_model->switch_line((int)$ecriture_id, (int)$new_gel);
            $response['success'] = true;
            $response['message'] = $new_gel ? 'Écriture gelée' : 'Écriture dégelée';
        }

        $this->output
            ->set_content_type('application/json')
            ->set_output(json_encode($response));
    }

    public function rapprochement_manuel() {
        $line = $this->input->get('line');
        $gvv_bank_account = $this->input->get('gvv_bank_account');

        if (!$line) {
            show_error('Paramètre line manquant', 400);
            return;
        }

        try {
            // Utiliser le reconciliator en cache au lieu de reparser le fichier
            $reconciliator = $this->get_reconciliator();

            // Trouver la StatementOperation spécifique par numéro de ligne (plus efficace)
            $statement_operation = $reconciliator->get_operation_by_line($line);

            if (!$statement_operation) {
                show_error('Opération non trouvée dans le relevé (ligne: ' . $line . ')', 404);
                return;
            }

            // Extraire les informations depuis l'objet StatementOperation
            $string_releve = $statement_operation->str_releve();
            $amount = $statement_operation->amount();
            $date = $statement_operation->local_date();
            $nature = $statement_operation->nature();

            // Préparer les données pour la vue
            $data['statement_operation'] = $statement_operation;
            $data['header'] = $reconciliator->header();
            $data['section'] = $this->sections_model->section();
            $data['string_releve'] = $string_releve;
            $data['line'] = $line;
            $data['amount'] = $amount;
            $data['date'] = $date;
            $data['nature'] = $nature;
            $data['gvv_bank_account'] = $gvv_bank_account;
            
            $data += $this->donnees_filtre();

            // Récupérer les paramètres de session pour la cohérence
            $data['maxDays'] = $this->session->userdata('rapprochement_delta') ?? 5;
            $data['smartMode'] = $this->session->userdata('rapprochement_smart_mode') ?? false;

            // Récupérer toutes les écritures disponibles pour la sélection manuelle
            $gvv_bank = $reconciliator->gvv_bank_account();

            $filtered_lines = $this->get_filtered_gvv_lines($gvv_bank);
            $data['gvv_lines'] = $this->to_ecritures_table($filtered_lines);

            // $gvv_lines = $this->ecritures_model->select_ecritures_rapprochements($startDate, $endDate, $gvv_bank);

            // // Enrichir avec les informations de rapprochement
            // foreach ($gvv_lines as &$gvv_line) {
            //     $id = $gvv_line['id'];
            //     $rapproched = $this->associations_ecriture_model->get_rapproches($id);
            //     $gvv_line['rapproched'] = $rapproched;
            // }

            // $data['gvv_lines'] = $gvv_lines;
            $data['status'] = "";
            $data['errors'] = $this->session->userdata('errors');
            $this->session->unset_userdata('errors');

            // Charger la vue de rapprochement manuel
            $this->load->view('rapprochements/bs_rapprochement_manuel', $data);
        } catch (Exception $e) {
            $msg = "Erreur: " . $e->getMessage();
            gvv_error($msg);
            show_error($msg, 500);
        }
    }
}
/* End of file rapprochements.php */
/* Location: ./application/controllers/rapprochements.php */
