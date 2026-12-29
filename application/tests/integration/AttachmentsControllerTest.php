<?php

/**
 * @feature Pièces jointes
 */

use PHPUnit\Framework\TestCase;

/**
 * Affichage des justificatifs dans les pages. Leur dépôt, leur remplacement et
 * leur suppression sont testés par JustificatifsDepotTest.
 */
class AttachmentsControllerTest extends TestCase
{
    private $CI;
    private $controller;
    private $test_files_dir;
    private $upload_base_dir;
    private $created_files = [];
    private $created_db_ids = [];

    /**
     * Set up test environment before each test
     */
    protected function setUp(): void
    {
        // Note: Do NOT mock gvv_debug() or gvv_info() here as they may be
        // needed by other tests. The integration_bootstrap.php should provide them.

        // Get CodeIgniter instance
        $this->CI = &get_instance();

        // Start database transaction to rollback all changes
        $this->CI->db->trans_start();

        // Add language() method to load if it doesn't exist
        if (!method_exists($this->CI->load, 'language')) {
            $this->CI->load->language = function($file) { return true; };
        }

        // Add lang property if it doesn't exist
        if (!isset($this->CI->lang)) {
            $this->CI->lang = new stdClass();
            $this->CI->lang->load = function($file) { return true; };
        }

        // Load common_model first (required by other models)
        if (!class_exists('Common_Model')) {
            require_once APPPATH . 'models/common_model.php';
        }

        // Load models manually
        if (!class_exists('Attachments_model')) {
            require_once APPPATH . 'models/attachments_model.php';
        }
        if (!class_exists('Sections_model')) {
            require_once APPPATH . 'models/sections_model.php';
        }

        // Create model instances
        $this->CI->attachments_model = new Attachments_model();
        $this->CI->sections_model = new Sections_model();

        // Load helper files
        if (!function_exists('delete_files')) {
            require_once BASEPATH . 'helpers/file_helper.php';
        }

        // Load MY_html_helper for attachment() function
        if (!function_exists('attachment')) {
            require_once BASEPATH . 'helpers/html_helper.php';
            require_once APPPATH . 'helpers/MY_html_helper.php';
        }

        // Set test data directory
        $this->test_files_dir = APPPATH . 'tests/data/attachments';
        // Répertoire des justificatifs du club, dans le code ou dans la racine de données
        $this->upload_base_dir = Gvv_storage::racine('uploads') . '/attachments';

        // Ensure upload directory exists
        if (!is_dir($this->upload_base_dir)) {
            mkdir($this->upload_base_dir, 0777, true);
        }

        // Initialize tracking arrays
        $this->created_files = [];
        $this->created_db_ids = [];
    }

    /**
     * Clean up after each test
     */
    protected function tearDown(): void
    {
        // Delete created files (files are NOT rolled back by database transaction)
        foreach ($this->created_files as $file) {
            if (file_exists($file)) {
                @unlink($file);
            }
        }

        // Rollback database transaction to restore original state
        // This will undo all INSERT/UPDATE/DELETE operations from the test
        $this->CI->db->trans_rollback();

        // Note: No need to manually delete DB records - transaction rollback handles it

        // Clean up empty directories
        $this->cleanupTestDirectories();
    }

    // ========== Affichage ==========

    /**
     * Test: attachment() helper generates image tag for JPEG
     *
     * Scénario: Une photo jointe s'affiche en aperçu
     *   Étant donné une photo jointe à une écriture comptable
     *   Quand on affiche les pièces jointes de l'écriture
     *   Alors un aperçu de la photo est visible
     */
    public function testAttachmentHelperGeneratesImageTagForJpeg()
    {
        $test_file = $this->test_files_dir . '/images/small_invoice_photo_640x480.jpg';

        $upload_result = $this->simulateFileUpload(
            $test_file,
            'view_test.jpg',
            'ecritures',
            '800',
            1
        );

        $this->assertTrue($upload_result['success']);

        // Generate attachment HTML (helper already loaded in setUp)
        $html = attachment(
            $upload_result['db_id'],
            $upload_result['file_path'],
            base_url() . $upload_result['file_path']
        );

        // Should contain <img> tag for images
        $this->assertStringContainsString('<img', $html);
        $this->assertStringContainsString('view_test.jpg', $html);
    }

    /**
     * Test: attachment() helper generates link for PDF
     *
     * Scénario: Un document PDF joint s'ouvre par un lien
     *   Étant donné un document PDF joint à une écriture comptable
     *   Quand on affiche les pièces jointes de l'écriture
     *   Alors un lien permet d'ouvrir le document dans une nouvelle page
     */
    public function testAttachmentHelperGeneratesLinkForPdf()
    {
        $test_file = $this->test_files_dir . '/documents/small_invoice_90kb.pdf';

        $upload_result = $this->simulateFileUpload(
            $test_file,
            'document.pdf',
            'ecritures',
            '900',
            1
        );

        $this->assertTrue($upload_result['success']);

        // Generate attachment HTML (helper already loaded in setUp)
        $html = attachment(
            $upload_result['db_id'],
            $upload_result['file_path'],
            base_url() . $upload_result['file_path']
        );

        // Should contain <a> link with PDF icon
        $this->assertStringContainsString('<a href=', $html);
        $this->assertStringContainsString('target="_blank"', $html);
        $this->assertStringContainsString('fa-file-pdf', $html);
    }

    // ========== HELPER METHODS ==========

    /**
     * Simulate file upload by copying test file to upload directory
     * and creating database record
     *
     * @param string $source_file Path to test file
     * @param string $original_name Original filename
     * @param string $referenced_table Table name (e.g., 'ecritures')
     * @param string $referenced_id ID of referenced record
     * @param int $club_id Section/club ID
     * @return array ['success' => bool, 'file_path' => string, 'db_id' => int, 'error' => string]
     */
    private function simulateFileUpload($source_file, $original_name, $referenced_table, $referenced_id, $club_id)
    {
        // Get section name
        $section_name = $this->CI->sections_model->image($club_id);
        if (empty($section_name)) {
            $section_name = 'Unknown';
        }
        $section_name = str_replace(' ', '_', $section_name);

        return $this->simulateFileUploadWithCustomSection(
            $source_file,
            $original_name,
            $referenced_table,
            $referenced_id,
            $section_name,
            $club_id
        );
    }

    /**
     * Simulate file upload with custom section name
     */
    private function simulateFileUploadWithCustomSection($source_file, $original_name, $referenced_table, $referenced_id, $section_name, $club_id = 1)
    {
        $year = date('Y');

        // Create upload directory
        $upload_dir = $this->upload_base_dir . '/' . $year . '/' . $section_name . '/';
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0777, true);
            chmod($upload_dir, 0777);
        }

        // Generate storage filename (mimic controller logic)
        $sanitized_name = str_replace(' ', '_', $original_name);
        $storage_filename = rand(100000, 999999) . '_' . $sanitized_name;
        $destination_path = $upload_dir . $storage_filename;

        // Copy test file to upload location
        if (!copy($source_file, $destination_path)) {
            return ['success' => false, 'error' => 'Failed to copy file'];
        }

        // Track created file for cleanup
        $this->created_files[] = $destination_path;

        // Create database record
        $data = [
            'referenced_table' => $referenced_table,
            'referenced_id' => $referenced_id,
            'user_id' => 'test_user',
            'filename' => $original_name,
            'description' => 'Test attachment',
            'file' => $destination_path,
            'club' => $club_id
        ];

        $this->CI->db->insert('attachments', $data);
        $db_id = $this->CI->db->insert_id();

        // Track created DB record for cleanup
        $this->created_db_ids[] = $db_id;

        return [
            'success' => true,
            'file_path' => $destination_path,
            'db_id' => $db_id
        ];
    }

    /**
     * Clean up test directories
     */
    private function cleanupTestDirectories()
    {
        // Clean up test directories created during tests
        $year = date('Y');
        $test_section_pattern = $this->upload_base_dir . '/' . $year . '/TestSection_*';

        foreach (glob($test_section_pattern) as $dir) {
            if (is_dir($dir)) {
                // Delete all files in directory
                $files = glob($dir . '/*');
                foreach ($files as $file) {
                    if (is_file($file)) {
                        @unlink($file);
                    }
                }
                // Remove directory
                @rmdir($dir);
            }
        }
    }
}
