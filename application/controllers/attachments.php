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
 * @filesource attachments.php
 * @package controllers
 * Controleur des attachments / CRUD
 *
 * Attachments
 */

/**
 * Include parent library
 */
include('./application/libraries/Gvv_Controller.php');
require_once APPPATH . 'libraries/Droits_justificatifs.php';

/**
 * Controleur de gestion des attachments
 */
class Attachments extends Gvv_Controller {
    use Droits_justificatifs;

    protected $controller = 'attachments';
    protected $back_dashboard = 'welcome/section/treasurer';
    protected $model = 'attachments_model';
    // Custom access control: bureau = read-only, tresorier = read-write
    protected $view_level = 'bureau';        // Minimum role for viewing
    protected $modification_level = 'tresorier';  // Role required for modifications

    protected $rules = array();

    // Actions qui modifient des données : POST exigé (voir MY_Controller)
    protected $post_only_methods = array('delete', 'rotate_cw', 'rotate_ccw');

    /** Fichier à supprimer une fois son remplaçant enregistré */
    private $ancien_fichier = null;

    /**
     * Constructor
     */
    function __construct() {
        parent::__construct();
        $this->lang->load('attachments');
        $this->lang->load('compta');
        $this->load->model('ecritures_model');
        $this->load->model('sections_model');
    }

    /**
     * Refuse d'agir sur un justificatif d'une autre section (page d'accès
     * refusé).
     */
    private function _exiger_droit_justificatif($attachment) {
        if ($attachment && !$this->_peut_modifier_justificatif($attachment)) {
            $this->dx_auth->deny_access();
        }
    }

    /**
     * Refuse un formulaire portant sur une autre section : celle du
     * justificatif enregistré ou celle de l'écriture envoyée.
     *
     * @return array|null justificatif enregistré, NULL à la création
     */
    private function _exiger_droit_formulaire($action) {
        $enregistre = null;
        $cible = array('referenced_table' => '', 'referenced_id' => '',
            'club' => (int) $this->gvv_model->section_id());
        if ($action != CREATION) {
            $enregistre = $this->gvv_model->get_by_id('id',
                $this->submitted_record_id());
            if (!$enregistre) {
                $this->dx_auth->deny_access();
            }
            $this->_exiger_droit_justificatif($enregistre);
            $cible = $enregistre;
        }
        foreach (array('referenced_table', 'referenced_id') as $champ) {
            if ($this->input->post($champ) !== FALSE) {
                $cible[$champ] = $this->input->post($champ);
            }
        }
        $this->_exiger_droit_justificatif($cible);
        return $enregistre;
    }

    /**
     * Affiche le formulaire de création
     */
    function create() {
        // Check authorization - only tresorier can create attachments
        if (!has_role('tresorier')) {
            redirect('welcome/deny');
            return;
        }

        $this->_exiger_droit_justificatif(array(
            'referenced_table' => $this->input->get('table'),
            'referenced_id' => $this->input->get('id'),
            'club' => (int) $this->gvv_model->section_id()));

        $table = $this->gvv_model->table();
        $this->data = $this->gvvmetadata->defaults_list($table);

        $this->form_static_element(CREATION);

        return load_last_view($this->form_view, $this->data, $this->unit_test);
    }

    /**
     * Affiche le formulaire d'édition
     */
    function edit($id = "", $load_view = TRUE, $action = MODIFICATION) {
        // Check authorization - only tresorier can edit attachments
        if (!has_role('tresorier')) {
            redirect('welcome/deny');
            return;
        }

        $this->_exiger_droit_justificatif(
            $this->gvv_model->get_by_id('id', $id));

        return parent::edit($id, $load_view, $action);
    }

    /**
     * Génération des éléments à passer au formulaire en cas de création,
     * modification ou réaffichage après erreur.
     *
     * @param string $action
     *            creation, modification
     */
    function form_static_element($action) {
        parent::form_static_element($action);

        if (CREATION == $action) {
            $referenced_table = $this->input->get('table');
            $id = $this->input->get('id');

            $this->data['user_id'] = $this->dx_auth->get_username();
            $this->data['referenced_table'] = $referenced_table;
            $this->data['referenced_id'] = $id;
        }

        if (
            isset($this->data['referenced_table'])
            && ($this->data['referenced_table'] != "")
            && isset($this->data['referenced_id'])
        ) {
            $referenced_model = $this->data['referenced_table'] . '_model';
            $this->load->model($referenced_model);

            $id = $this->data['referenced_id'];
            $image = $this->$referenced_model->image($id);
            $this->data['image'] = $this->data['referenced_table'] . ': ' . $image;

            // Get club field from current session (active section)
            // This ensures attachments are stored in the currently active section's directory
            $club_id = $this->session->userdata('section');
            $this->data['club'] = $club_id ? $club_id : 0;
        }
    }

    /**
     * Validation du formulaire
     */
    public function formValidation($action, $return_on_success = false) {
        // Check authorization - only tresorier can modify attachments
        if (!has_role('tresorier')) {
            redirect('welcome/deny');
            return;
        }

        $enregistre = $this->_exiger_droit_formulaire($action);

        $year = date('Y');

        // Get section name from club field
        $club_id = $this->input->post('club');
        $section_name = $this->sections_model->image($club_id);

        // If club_id is empty or section name is not found, use 'Unknown'
        if (empty($section_name)) {
            $section_name = 'Unknown';
        }

        // Sanitize section name for use as directory name (remove spaces and special chars)
        $section_name = $this->sanitize_filename($section_name);

        $dirname = gvv_upload_path('attachments/' . $year . '/' . $section_name . '/');
        if (!file_exists($dirname)) {
            // Create directory with full permissions
            $old_umask = umask(0);
            $created = @mkdir($dirname, 0777, true);
            umask($old_umask);

            if (!$created) {
                // Try to provide more information about the failure
                $parent = dirname($dirname);
                $error_msg = "Impossible de créer le répertoire: $dirname";
                if (!file_exists($parent)) {
                    $error_msg .= " (le parent $parent n'existe pas)";
                } elseif (!is_writable($parent)) {
                    $error_msg .= " (le parent $parent n'est pas accessible en écriture)";
                }
                $this->data['message'] = '<div class="text-danger">' . $error_msg . '</div>';
                $this->form_static_element($action);
                load_last_view($this->form_view, $this->data);
                return;
            }
        } elseif (!is_writable($dirname)) {
            $this->data['message'] = '<div class="text-danger">Le répertoire ' . $dirname . ' n\'est pas accessible en écriture</div>';
            $this->form_static_element($action);
            load_last_view($this->form_view, $this->data);
            return;
        }

        // I am not sure that we need the capacity to specify a filename ...
        // The description is likely enough

        $storage_file = rand(100000, 999999) . '_' . $this->sanitize_filename(
            isset($_FILES['userfile']['name']) ? $_FILES['userfile']['name'] : '');

        $config['upload_path'] = $dirname;
        $config['allowed_types'] = $this->types_pieces_jointes();
        $config['ignore_mime'] = TRUE;
        $config['max_size']    = '20000';            // in kilobytes
        $config['file_name'] = $storage_file;
        // $config['encrypt_name']  = true;

        $this->load->library('upload', $config);

        // the purpose of attachment is to upload a file, so it's a fatal error if the file is not uploaded
        if (! $this->upload->do_upload("userfile")) {
            // erreur
            $this->data['message'] = '<div class="text-danger">' . $this->upload->display_errors() .
                '<br><small>Chemin: ' . htmlspecialchars($dirname) . '</small></div>';

            // La saisie est réaffichée, avec l'élément auquel le fichier se rattache
            foreach (array('referenced_table', 'referenced_id', 'user_id', 'description') as $champ) {
                $this->data[$champ] = html_escape((string) $this->input->post($champ));
            }
            $this->data['file'] = '';
            $this->form_static_element($action);
            load_last_view($this->form_view, $this->data);
        } else {
            // upload success
            $upload_data = $this->upload->data();
            $file_path = $upload_data['full_path'];

            // Attempt compression (Phase 2 - Images only)
            $this->load->library('file_compressor');
            $compression_result = $this->file_compressor->compress($file_path);

            if ($compression_result['success']) {
                // Compression succeeded
                $compressed_path = $compression_result['compressed_path'];
                $file_path = $compressed_path;
                $_POST['file'] = gvv_file_ref('uploads', $compressed_path);

                // Original file is already replaced by compressed version (in-place compression)
                log_message('info', "File compressed successfully: " . basename($compressed_path));
            } else {
                // Compression skipped or failed - use original file
                $_POST['file'] = gvv_file_ref('uploads', $file_path);
                log_message('info', "Compression skipped: " . $compression_result['error']);
            }

            // Generate PDF thumbnail if applicable
            $final_file_path = $file_path;
            $mime = mime_content_type($final_file_path);
            if ($mime === 'application/pdf') {
                $this->load->library('pdf_thumbnail');
                $thumb_result = $this->pdf_thumbnail->generate($final_file_path);
                if ($thumb_result['success']) {
                    log_message('info', "PDF thumbnail generated: " . $thumb_result['thumbnail_path']);
                } else {
                    log_message('debug', "PDF thumbnail not generated: " . $thumb_result['error']);
                }
            }

            $this->ancien_fichier = $enregistre ? $enregistre['file'] : null;
            parent::formValidation($action);
        }
    }

    /**
     * Le nouveau fichier est enregistré : supprime l'ancien et sa vignette.
     */
    function post_update($data = array()) {
        parent::post_update($data);
        $ancien = $this->ancien_fichier
            ? gvv_file_path('uploads', $this->ancien_fichier) : null;
        if ($ancien) {
            $this->load->library('pdf_thumbnail');
            $this->pdf_thumbnail->delete_thumbnail($ancien);
            unlink($ancien);
        }
    }

    /**
     * Supprime un élément
     */
    function delete($id) {
        // Check authorization - only tresorier can delete attachments
        if (!has_role('tresorier')) {
            redirect('welcome/deny');
            return;
        }

        $elt = $this->gvv_model->get_by_id('id', $id);
        $this->_exiger_droit_justificatif($elt);
        $file = $elt ? gvv_file_path('uploads', $elt['file']) : null;

        if ($file) {
            // Delete thumbnail if it exists
            $this->load->library('pdf_thumbnail');
            $this->pdf_thumbnail->delete_thumbnail($file);
            // Delete file
            unlink($file);
        }

        parent::delete($id);
    }

    /**
     * Fichier d'un justificatif, affiché s'il s'agit d'un PDF ou d'une image,
     * téléchargé sinon. Réservé à ceux qui voient la liste des justificatifs
     * (bureau).
     *
     * @param int $id identifiant du justificatif
     */
    function file($id = 0) {
        if (!has_role('bureau')) {
            show_404();
            return;
        }
        $attachment = $this->gvv_model->get_by_id('id', (int) $id);
        $this->load->library('file_response');
        if (!$attachment || !$this->file_response->send('uploads', (string) $attachment['file'])) {
            show_404();
            return;
        }
        exit;
    }

    /**
     * Vignette d'un justificatif PDF, générée à la demande. Réservée à ceux qui
     * voient la liste des justificatifs (bureau).
     *
     * @param int $id identifiant du justificatif
     */
    function thumbnail($id = 0) {
        if (!has_role('bureau')) {
            show_404();
            return;
        }
        $attachment = $this->gvv_model->get_by_id('id', (int) $id);
        $file = $attachment ? gvv_file_path('uploads', $attachment['file']) : null;
        $this->load->library(array('pdf_thumbnail', 'file_response'));
        $thumb = $file ? $this->pdf_thumbnail->ensure($file) : null;
        if (!$thumb || !$this->file_response->send('uploads', $thumb, array('mime' => 'image/jpeg'))) {
            show_404();
            return;
        }
        exit;
    }

    /**
     * Un test pour les invocations CLI
     * current status:
     * /usr/bin/php7.4 index.php hello joe                      OK
     * /usr/bin/php7.4 index.php bye joe                        OK
     * /usr/bin/php7.4 index.php attachments message frederic   KO
     * http://gvv.net/index.php/attachments/message/frederic    OK
     */
    /**
     * Rotation horaire d'un attachement (PDF ou image)
     */
    function rotate_cw($id) {
        $this->_do_rotate($id, 'cw');
    }

    /**
     * Rotation anti-horaire d'un attachement (PDF ou image)
     */
    function rotate_ccw($id) {
        $this->_do_rotate($id, 'ccw');
    }

    /**
     * Effectue la rotation d'un fichier attachement.
     * Retourne du JSON si requête AJAX, sinon redirige vers le referrer.
     */
    private function _do_rotate($id, $direction) {
        $is_ajax = $this->input->is_ajax_request();

        if (!has_role('tresorier')) {
            if ($is_ajax) {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'error' => 'Accès refusé']);
            } else {
                redirect('welcome/deny');
            }
            return;
        }

        $elt = $this->gvv_model->get_by_id('id', $id);
        if (!$elt || empty($elt['file'])) {
            $msg = 'Attachement non trouvé';
            if ($is_ajax) {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'error' => $msg]);
            } else {
                $this->session->set_flashdata('message', '<div class="alert alert-danger">' . $msg . '</div>');
                redirect('attachments/page');
            }
            return;
        }

        if (!$this->_peut_modifier_justificatif($elt)) {
            if (!$is_ajax) {
                $this->dx_auth->deny_access();
            }
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'error' => $this->lang
                ->line('gvv_compta_other_section_cannot_modify')]);
            return;
        }

        $real = gvv_file_path('uploads', $elt['file']);
        if ($real === null) {
            $msg = 'Chemin de fichier invalide';
            if ($is_ajax) {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'error' => $msg]);
            } else {
                $this->session->set_flashdata('message', '<div class="alert alert-danger">' . $msg . '</div>');
                redirect('attachments/page');
            }
            return;
        }

        if (!file_exists($real)) {
            $msg = 'Fichier non trouvé sur le disque';
            if ($is_ajax) {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'error' => $msg]);
            } else {
                $this->session->set_flashdata('message', '<div class="alert alert-danger">' . $msg . '</div>');
                redirect('attachments/page');
            }
            return;
        }

        $mime = @mime_content_type($real);
        $tmp_base = gvv_tmp_path('gvv_rotate_' . uniqid('', true));

        if ($mime === 'application/pdf') {
            $qpdf = trim(@shell_exec('which qpdf 2>/dev/null'));
            if (!$qpdf || !file_exists($qpdf)) {
                $msg = 'Utilitaire qpdf manquant sur le serveur';
                if ($is_ajax) {
                    header('Content-Type: application/json');
                    echo json_encode(['success' => false, 'error' => $msg]);
                } else {
                    $this->session->set_flashdata('message', '<div class="alert alert-danger">' . $msg . '</div>');
                    $this->_redirect_back();
                }
                return;
            }
            $angle = ($direction === 'cw') ? '+90' : '-90';
            $tmp_file = $tmp_base . '.pdf';
            $cmd = escapeshellcmd($qpdf) . ' --rotate=' . $angle . ':1-z '
                 . escapeshellarg($real) . ' ' . escapeshellarg($tmp_file) . ' 2>&1';
            exec($cmd, $output, $return_code);
            if ($return_code !== 0 || !file_exists($tmp_file)) {
                @unlink($tmp_file);
                $msg = 'Erreur rotation PDF: ' . htmlspecialchars(implode(' ', $output));
                if ($is_ajax) {
                    header('Content-Type: application/json');
                    echo json_encode(['success' => false, 'error' => $msg]);
                } else {
                    $this->session->set_flashdata('message', '<div class="alert alert-danger">' . $msg . '</div>');
                    $this->_redirect_back();
                }
                return;
            }
            rename($tmp_file, $real);
            $this->load->library('pdf_thumbnail');
            $this->pdf_thumbnail->delete_thumbnail($real);
            $this->pdf_thumbnail->generate($real, true);

        } elseif (strpos($mime, 'image/') === 0) {
            $convert = trim(@shell_exec('which convert 2>/dev/null'));
            if (!$convert || !file_exists($convert)) {
                $msg = 'Utilitaire convert manquant sur le serveur';
                if ($is_ajax) {
                    header('Content-Type: application/json');
                    echo json_encode(['success' => false, 'error' => $msg]);
                } else {
                    $this->session->set_flashdata('message', '<div class="alert alert-danger">' . $msg . '</div>');
                    $this->_redirect_back();
                }
                return;
            }
            $degrees = ($direction === 'cw') ? '90' : '-90';
            $ext = strtolower(pathinfo($real, PATHINFO_EXTENSION));
            $tmp_file = $tmp_base . '.' . $ext;
            $cmd = escapeshellcmd($convert) . ' -rotate ' . escapeshellarg($degrees) . ' '
                 . escapeshellarg($real) . ' ' . escapeshellarg($tmp_file) . ' 2>&1';
            exec($cmd, $output, $return_code);
            if ($return_code !== 0 || !file_exists($tmp_file)) {
                @unlink($tmp_file);
                $msg = 'Erreur rotation image: ' . htmlspecialchars(implode(' ', $output));
                if ($is_ajax) {
                    header('Content-Type: application/json');
                    echo json_encode(['success' => false, 'error' => $msg]);
                } else {
                    $this->session->set_flashdata('message', '<div class="alert alert-danger">' . $msg . '</div>');
                    $this->_redirect_back();
                }
                return;
            }
            rename($tmp_file, $real);

        } else {
            $msg = 'Type de fichier non supporté pour la rotation';
            if ($is_ajax) {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'error' => $msg]);
            } else {
                $this->session->set_flashdata('message', '<div class="alert alert-warning">' . $msg . '</div>');
                $this->_redirect_back();
            }
            return;
        }

        if ($is_ajax) {
            header('Content-Type: application/json');
            echo json_encode(['success' => true]);
        } else {
            $this->session->set_flashdata('message', '<div class="alert alert-success">Fichier pivoté avec succès</div>');
            $this->_redirect_back();
        }
    }

    /**
     * Redirige vers la page précédente (HTTP_REFERER) ou la liste des attachements.
     */
    private function _redirect_back() {
        $referer = (string) $this->input->server('HTTP_REFERER');
        if ($this->validate_return_url($referer)) {
            redirect($referer);
        } else {
            redirect('attachments/page');
        }
    }

    public function message($to = 'World') {
        if ($this->input->is_cli_request()) {
            $msg = "CLI request";
        } else {
            $msg = "HTTP request";
        }
        gvv_debug("Hello {$msg} {$to}!" . PHP_EOL);
        echo "Hello {$msg} {$to}! " . PHP_EOL;
    }

    /**
     * Page with year selector like other views
     */
    function page($premier = 0, $message = '', $selection = array()) {
        // Check minimum authorization - bureau can view, tresorier can modify
        if (!has_role('bureau')) {
            redirect('welcome/deny');
            return;
        }

        // Provide year and selector to the view
        $this->data['controller'] = $this->controller;
        $this->data['year'] = $this->session->userdata('year') ?: date('Y');
        $this->data['year_selector'] = $this->gvv_model->get_available_years();
        
        // Set role-based permissions for the view
        $this->data['can_modify'] = has_role('tresorier');
        $this->data['can_view'] = has_role('bureau'); // Always true if we reach here

        return parent::page($premier, $message, $selection);
    }
}
