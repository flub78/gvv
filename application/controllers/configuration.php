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
 * @filesource avion.php
 * @package controllers
 * 
 * Contrôleur de gestion des paramètres de configuration
 */
include('./application/libraries/Gvv_Controller.php');
class Configuration extends Gvv_Controller {

    // Tout le travail est fait par le parent
    protected $controller = 'configuration';
    protected $model = 'configuration_model';
    protected $modification_level = 'club-admin';
    protected $back_dashboard = 'welcome/section/admin_club';
    protected $rules = array();

    /**
     * Constructor
     */
    function __construct() {
        parent::__construct();

        $this->require_roles(['club-admin']);
    }

    /**
     * La liste des clés est présentée dans l'onglet Système de la page
     * Configuration (EX-TRA-02). La création, la modification et la suppression
     * d'une clé restent ici. Retour vers l'onglet Système s'il est accessible à
     * l'utilisateur, sinon vers la page Configuration : jamais vers un refus.
     */
    function page($premier = 0, $message = '', $selection = array()) {
        $this->load->library('Parametres_store');
        $tabs = $this->parametres_store->visible_tabs();
        redirect(isset($tabs['systeme']) ? 'parametres/index/systeme' : 'parametres');
    }

    /**
     * Génération des éléments statiques à passer au formulaire en cas de création,
     * modification ou ré-affichage après erreur.
     * Sont statiques les parties qui ne changent pas d'un élément sur l'autre.
     *
     * @param $action CREATION
     *            | MODIFICATION | VISUALISATION
     * @see constants.php
     */
    protected function form_static_element($action) {
        $this->data['action'] = $action;
        $this->data['fields'] = $this->fields;
        $this->data['controller'] = $this->controller;
        if ($action == "visualisation") {
            $this->data['readonly'] = "readonly";
        }

        $this->data['saisie_par'] = $this->dx_auth->get_username();

        $this->load->model('sections_model');
        $section_selector = $this->sections_model->selector_with_null();
        $this->gvvmetadata->set_selector('section_selector', $section_selector);
    }

    /**
     * Transforme les données brutes en base en données compatibles avec le format de base de données
     * Default implementation returns the data attribute
     *
     * @param $action CREATION
     *            | MODIFICATION | VISUALISATION
     */
    function form2database($action = '') {
        $processed_data = array();
        // Méthode basée sur les méta-données
        $table = $this->gvv_model->table();
        $fields_list = $this->gvvmetadata->fields_list($table);
        foreach ($fields_list as $field) {
            // Skip file field here - we'll handle it specially below
            if ($field !== 'file') {
                $processed_data[$field] = $this->gvvmetadata->post2database($table, $field, $this->input->post($field));
            }
        }

        // Handle file upload for configuration parameters
        if (isset($_FILES['userfile']) && $_FILES['userfile']['name'] && $_FILES['userfile']['error'] === UPLOAD_ERR_OK) {
            $upload_result = $this->handle_file_upload($processed_data['cle']);
            if ($upload_result['success']) {
                // Delete old file if it exists when updating (any extension)
                if ($action == MODIFICATION && isset($this->data['file']) ) {
                    // Ancien fichier, sauf s'il vient d'être remplacé sous le même nom
                    $old_file = gvv_file_path('uploads', (string) $this->data['file']);
                    $new_file = gvv_file_path('uploads', $upload_result['filename']);
                    if ($old_file !== null && $old_file !== $new_file) {
                        unlink($old_file);
                        log_message('info', "Configuration: Deleted old file {$old_file}");
                    }
                    
                    // Also try to clean up any other files with the same base name but different extensions
                    $this->cleanup_old_files_by_key($processed_data['cle'], $upload_result['filename']);
                }
                
                // IMPORTANT: Always update the file field with the new filename (including new extension)
                $processed_data['file'] = $upload_result['filename'];
                log_message('info', "Configuration: File uploaded successfully - {$upload_result['filename']}");
                log_message('info', "Configuration: Database will be updated with file path: {$upload_result['filename']}");
            } else {
                // Set error message for display
                $this->session->set_flashdata('upload_error', $upload_result['error']);
                log_message('error', "Configuration: File upload failed - {$upload_result['error']}");
            }
        } else {
            // No file upload, preserve existing file value if updating
            if ($action == MODIFICATION && isset($this->data['file']) && $this->data['file']) {
                $processed_data['file'] = $this->data['file'];
                log_message('debug', "Configuration: No file upload, preserving existing file: {$this->data['file']}");
            } else {
                // For creation without file, process the file field normally (likely empty)
                $processed_data['file'] = $this->gvvmetadata->post2database($table, 'file', $this->input->post('file'));
            }
        }

        // Clean up empty file field
        if (!isset($processed_data['file']) || !$processed_data['file']) {
            unset($processed_data['file']);
        }

        // Debug logging for file field
        if (isset($processed_data['file'])) {
            log_message('info', "Configuration form2database: Final processed_data[file] = {$processed_data['file']}");
        } else {
            log_message('info', "Configuration form2database: No file field in processed_data");
        }
        
        // Debug all processed data
        log_message('debug', "Configuration form2database: All processed_data = " . json_encode($processed_data));

        // On ne force pas la section, elle est saisie par l'utilisateur
        if (!$processed_data['club']) {
            unset($processed_data['club']);
        }

        if (!$processed_data['lang']) {
            unset($processed_data['lang']);
        }

        return $processed_data;
    }

    /**
     * Handle file upload for configuration parameters
     * Files are stored in uploads/configuration/ with basename = configuration.cle value
     * Files are compressed using the same system as attachments
     *
     * @param string $cle Configuration key to use as basename
     * @return array ['success' => bool, 'filename' => string, 'error' => string]
     */
    private function handle_file_upload($cle) {
        if (!isset($_FILES['userfile']) || $_FILES['userfile']['error'] !== UPLOAD_ERR_OK) {
            return ['success' => false, 'error' => 'No file uploaded or upload error'];
        }

        $config['upload_path'] = gvv_upload_path('configuration/');
        $config['allowed_types'] = 'png|jpeg|jpg|gif|webp|pdf|doc|docx|xls|xlsx|txt|csv|zip';
        $config['max_size'] = 10240; // 10MB
        $config['encrypt_name'] = FALSE; // Use predictable names
        $config['overwrite'] = TRUE; // Overwrite existing files instead of creating versions

        $this->load->library('upload', $config);

        // Generate filename based on configuration key and new file extension
        $file_info = pathinfo($_FILES['userfile']['name']);
        $extension = strtolower($file_info['extension']);
        $generated_filename = $cle . '.' . $extension;

        log_message('info', "Configuration upload: cle={$cle}, original={$_FILES['userfile']['name']}, desired={$generated_filename}");

        // Set the file name we want
        $config['file_name'] = $generated_filename;
        $this->upload->initialize($config);

        if (!$this->upload->do_upload('userfile')) {
            return [
                'success' => false,
                'error' => 'Upload failed: ' . $this->upload->display_errors()
            ];
        }

        $upload_data = $this->upload->data();
        $uploaded_file = $upload_data['full_path'];
        $actual_filename = $upload_data['file_name'];
        
        log_message('info', "Configuration upload result: uploaded_file={$uploaded_file}, actual_filename={$actual_filename}");
        
        // Ensure we have the correct filename (handle any CI upload library quirks)
        if ($actual_filename !== $generated_filename) {
            // Upload library created a different name, rename it to our desired name
            $desired_path = gvv_upload_path('configuration/') . $generated_filename;
            if (file_exists($uploaded_file) && rename($uploaded_file, $desired_path)) {
                $uploaded_file = $desired_path;
                $actual_filename = $generated_filename;
                log_message('info', "Configuration: Renamed uploaded file to desired name: {$generated_filename}");
            } else {
                log_message('warning', "Configuration: Could not rename uploaded file from {$actual_filename} to {$generated_filename}");
            }
        }

        // NOW clean up old files with different extensions (after successful upload)
        $this->cleanup_old_files_by_key($cle, $actual_filename);

        // Apply compression using the same system as attachments
        if (class_exists('File_compressor')) {
            $this->load->library('File_compressor');
            $compression_result = $this->File_compressor->compress($uploaded_file);

            if ($compression_result['success']) {
                // Log compression success
                log_message('info', "Configuration file compression: file={$generated_filename}, " .
                          "original={$compression_result['stats']['original_size']}B, " .
                          "compressed={$compression_result['stats']['compressed_size']}B, " .
                          "ratio=" . round($compression_result['stats']['compression_ratio'] * 100, 1) . "%, " .
                          "method={$compression_result['stats']['method']}");
            } else {
                // Log compression skip/failure
                log_message('debug', "Configuration file compression skipped: {$compression_result['error']}");
            }
        } else {
            log_message('debug', "Configuration file compression: File_compressor not available");
        }

        return [
            'success' => true,
            // Référence canonique du fichier effectivement déposé ou renommé
            'filename' => gvv_file_ref('uploads', $uploaded_file),
            'error' => ''
        ];
    }

    /**
     * Clean up old files for a configuration key with any extension
     * This prevents accumulation of files when extensions change (jpg -> png)
     *
     * @param string $cle Configuration key
     * @param string $keep_filename Filename to keep (don't delete this one)
     */
    private function cleanup_old_files_by_key($cle, $keep_filename) {
        $config_dir = gvv_upload_path('configuration/');
        $pattern = $config_dir . $cle . '.*';
        
        // Find all files matching the configuration key pattern
        $matching_files = glob($pattern);
        
        foreach ($matching_files as $file) {
            $basename = basename($file);
            // Don't delete the file we're currently keeping
            if ($basename !== $keep_filename && $basename !== basename($keep_filename)) {
                if (file_exists($file) && unlink($file)) {
                    log_message('info', "Configuration: Cleaned up old file {$file}");
                } else {
                    log_message('warning', "Configuration: Could not delete old file {$file}");
                }
            }
        }
    }

    /**
     * Fichier associé à un paramètre de configuration (administrateur du club,
     * comme tout ce contrôleur).
     *
     * @param int $id identifiant du paramètre
     */
    function file($id = 0) {
        $row = $this->gvv_model->get_by_id('id', (int) $id);
        $value = $row ? (string) $row['file'] : '';
        $file = $value !== '' ? gvv_file_path('uploads', $value) : null;
        if ($file === null && $value !== '') {
            $file = gvv_file_path('uploads', 'configuration/' . basename($value));
        }
        $this->load->library('file_response');
        if ($file === null || !$this->file_response->send('uploads', $file)) {
            show_404();
            return;
        }
        exit;
    }

    /**
     * Supprime une clé et son fichier associé, puis revient à la liste (onglet
     * Système). parent::delete() n'est pas appelé : sa redirection terminait la
     * requête avant l'effacement du fichier, et menait à la dernière page mémorisée.
     */
    public function delete($id = null) {
        if ($id === null) {
            $id = $this->uri->segment(3);
        }
        if (!$this->ensure_modification_rights(MODIFICATION)) {
            return;
        }

        $record = $this->gvv_model->get_by_id('id', $id);

        $this->pre_delete($id);
        $this->gvv_model->delete(array($this->kid => $id));

        $record_file = $record ? gvv_file_path('uploads', (string) $record['file']) : null;
        if ($record_file !== null) {
            unlink($record_file);
            log_message('info', "Configuration file deleted: {$record['file']}");
        }

        $this->page();
    }
    /**
     * Override pre_update to add debugging for file field updates
     */
    function pre_update($id, &$data = array()) {
        if (isset($data['file'])) {
            log_message('info', "Configuration pre_update: file field = {$data['file']}");
        } else {
            log_message('info', "Configuration pre_update: NO file field in processed_data");
        }
        log_message('debug', "Configuration pre_update: All data = " . json_encode($data));
        
        parent::pre_update($id, $data);
    }

    /**
     * Test configuration model
     *
     * This function will test the configuration model by performing the following steps:
     * - Count the number of configuration
     * - Create one with club defined in french
     * - Create one with section not define in french (same key)
     * - Create one with section defined in english (same key)
     * check that there are three more in database
     * check it is possible to retrieve the first, second and third data
     * check that fetching an unknown key returns null
     * test file upload functionality
     * delete the test data 
     * check that we are back to the initial number of configuration
     * 
     */
}
