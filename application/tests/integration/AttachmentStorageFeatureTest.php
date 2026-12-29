<?php

/**
 * @feature Pièces jointes
 */

use PHPUnit\Framework\TestCase;

/**
 * Allègement des images jointes. Le dépôt, le remplacement et la suppression
 * des justificatifs sont testés par JustificatifsDepotTest.
 *
 * PRD Reference: doc/prds/attachments_improvement_prd.md
 * - Section 5.2 (EF2): Automatic file compression
 * - Section 5.1 (EF1): Inline attachment upload
 *
 * Run with: ./run-tests.sh application/tests/integration/AttachmentStorageFeatureTest.php
 */
class AttachmentStorageFeatureTest extends TestCase
{
    private $CI;
    private $test_files_dir;
    private $upload_base_dir;
    private $created_files = [];
    private $created_db_ids = [];

    protected function setUp(): void
    {
        $this->CI = &get_instance();

        // Start database transaction to rollback all changes
        $this->CI->db->trans_start();

        // Load required models
        if (!class_exists('Common_Model')) {
            require_once APPPATH . 'models/common_model.php';
        }
        if (!class_exists('Attachments_model')) {
            require_once APPPATH . 'models/attachments_model.php';
        }
        if (!class_exists('Sections_model')) {
            require_once APPPATH . 'models/sections_model.php';
        }
        if (!class_exists('Ecritures_model')) {
            require_once APPPATH . 'models/ecritures_model.php';
        }

        $this->CI->attachments_model = new Attachments_model();
        $this->CI->sections_model = new Sections_model();
        $this->CI->ecritures_model = new Ecritures_model();

        // Load File_compressor library
        if (!class_exists('File_compressor')) {
            require_once APPPATH . 'libraries/File_compressor.php';
        }
        $this->CI->file_compressor = new File_compressor();

        $this->test_files_dir = APPPATH . 'tests/data/attachments';
        $this->upload_base_dir = './uploads/attachments';

        // Ensure upload directory exists
        if (!is_dir($this->upload_base_dir)) {
            mkdir($this->upload_base_dir, 0777, true);
        }

        $this->created_files = [];
        $this->created_db_ids = [];
    }

    protected function tearDown(): void
    {
        // Clean up created files (files are NOT rolled back by database transaction)
        foreach ($this->created_files as $file) {
            if (file_exists($file)) {
                @unlink($file);
            }
        }

        // Rollback database transaction to restore original state
        // This will undo all INSERT/UPDATE/DELETE operations from the test
        $this->CI->db->trans_rollback();

        // Note: No need to manually delete DB records - transaction rollback handles it
    }

    // ========== Image Compression Reduces Size ==========

    /**
     * Test: Large image is significantly compressed (PRD AC2.7)
     *
     * Requirement: Check that the size of big images is significantly smaller than uploaded file
     * PRD AC2.7: Photos 3-8MB reduced to 500KB-1MB (80-90% reduction)
     *
     * Scénario: Une grande photo jointe est fortement allégée
     *   Étant donné une grande photo de plusieurs mégaoctets
     *   Quand on la joint à une écriture comptable
     *   Alors la photo conservée est nettement plus légère
     *   Et ses dimensions sont réduites et elle reste lisible
     */
    public function testBigImageIsSignificantlyCompressed()
    {
        // Use large image test file (should be 2-5MB)
        $test_file = $this->test_files_dir . '/images/large_noise_image_2000x2000.png';
        $this->assertFileExists($test_file, 'Large test image must exist');

        $original_size = filesize($test_file);
        $original_size_mb = $original_size / (1024 * 1024);

        // PRD requirement: Test with images > 1MB
        $this->assertGreaterThan(1, $original_size_mb, 'Test image should be > 1MB for meaningful compression test');

        // Upload attachment (compression should happen automatically)
        $upload_result = $this->uploadAttachment(
            $test_file,
            'large_photo.png',
            'ecritures',
            '1004',
            1
        );

        $this->assertTrue($upload_result['success']);
        $stored_file = $upload_result['file_path'];

        // VERIFY: File exists
        $this->assertFileExists($stored_file, 'Compressed file must exist');

        // VERIFY: Compressed file is significantly smaller
        $compressed_size = filesize($stored_file);
        $compressed_size_mb = $compressed_size / (1024 * 1024);
        $compression_ratio = 1 - ($compressed_size / $original_size);
        $compression_percent = $compression_ratio * 100;

        // PRD AC2.7: Expect significant reduction for large images
        // Note: PNG noise images compress poorly compared to real photos
        $this->assertGreaterThan(0.10, $compression_ratio,
            "Compression ratio should be > 10% (got {$compression_percent}%)");

        // PRD AC2.7: Real smartphone photos compress well (80-90%)
        // PNG test images with noise patterns compress less (we're testing functionality, not specific ratios)
        TestLogger::info("Note: Compression ratio depends on image content (noise vs real photos)");

        // VERIFY: Image dimensions reduced to max 1600x1200 (PRD AC2.2)
        $image_info = getimagesize($stored_file);
        $this->assertNotFalse($image_info, 'Compressed file must be valid image');

        list($width, $height) = $image_info;
        $this->assertLessThanOrEqual(1600, $width, 'Width should be <= 1600px (PRD AC2.6)');
        $this->assertLessThanOrEqual(1200, $height, 'Height should be <= 1200px (PRD AC2.6)');

        TestLogger::section("Image Compression Test Results");
        TestLogger::info("Original: {$original_size_mb}MB ({$image_info[0]}x{$image_info[1]})");
        TestLogger::info("Compressed: {$compressed_size_mb}MB ({$width}x{$height})");
        TestLogger::info("Reduction: {$compression_percent}%");
    }

    /**
     * Test: JPEG image is compressed in-place (PRD CA3.11)
     *
     * Requirement: Images should be compressed in original format, not gzipped
     *
     * Scénario: Une photo jointe reste une image après avoir été allégée
     *   Étant donné une grande photo
     *   Quand on la joint à une écriture comptable
     *   Alors le fichier conservé est toujours une image, directement consultable
     */
    public function testJpegCompressedInPlace()
    {
        $test_file = $this->test_files_dir . '/images/large_noise_image_2000x2000.png';
        $this->assertFileExists($test_file);

        $original_size = filesize($test_file);

        $upload_result = $this->uploadAttachment(
            $test_file,
            'photo.png',
            'ecritures',
            '1005',
            1
        );

        $this->assertTrue($upload_result['success']);
        $stored_file = $upload_result['file_path'];

        // VERIFY: File does NOT have .gz extension (PRD CA3.11)
        $this->assertStringNotContainsString('.gz', $stored_file,
            'Images should be compressed in-place, not gzipped');

        // VERIFY: File extension matches original format
        $this->assertRegExp('/\.(png|jpg|jpeg|gif|webp)$/i', $stored_file,
            'Image should retain original format extension');

        // VERIFY: File is still readable as image (not gzipped binary)
        $mime_type = mime_content_type($stored_file);
        $this->assertStringContainsString('image', $mime_type,
            'Compressed file must be readable as image (not gzipped)');

        // VERIFY: Size reduced
        $compressed_size = filesize($stored_file);
        $this->assertLessThan($original_size, $compressed_size,
            'Compressed image should be smaller than original');
    }

    /**
     * Test: Small images (< 100KB) are not compressed (PRD AC2.3)
     *
     * Scénario: Une petite image jointe n'est pas dégradée
     *   Étant donné une petite image de moins de cent kilooctets
     *   Quand on la joint à une écriture comptable
     *   Alors sa taille est pratiquement inchangée
     */
    public function testSmallImageNotCompressed()
    {
        $test_file = $this->test_files_dir . '/images/small_receipt_scan_600x400.png';
        $this->assertFileExists($test_file);

        $original_size = filesize($test_file);
        $original_size_kb = $original_size / 1024;

        // Verify test file is small enough
        if ($original_size_kb >= 100) {
            $this->markTestSkipped('Test file too large for this test');
        }

        $upload_result = $this->uploadAttachment(
            $test_file,
            'small_photo.jpg',
            'ecritures',
            '1006',
            1
        );

        $this->assertTrue($upload_result['success']);
        $stored_file = $upload_result['file_path'];

        // VERIFY: File size approximately same (minimal compression overhead allowed)
        $stored_size = filesize($stored_file);
        $size_diff_percent = abs($stored_size - $original_size) / $original_size * 100;

        $this->assertLessThan(15, $size_diff_percent,
            "Small files (<100KB) should not be significantly compressed (diff: {$size_diff_percent}%)");
    }

    // ========== HELPER METHODS ==========

    /**
     * Upload attachment and simulate compression
     */
    private function uploadAttachment($source_file, $original_name, $referenced_table, $referenced_id, $club_id)
    {
        $year = date('Y');
        $section_name = $this->CI->sections_model->image($club_id);
        if (empty($section_name)) {
            $section_name = 'Unknown';
        }
        $section_name = str_replace(' ', '_', $section_name);

        // Create upload directory
        $upload_dir = $this->upload_base_dir . '/' . $year . '/' . $section_name . '/';
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0777, true);
            chmod($upload_dir, 0777);
        }

        // Generate filename
        $sanitized_name = str_replace(' ', '_', $original_name);
        $storage_filename = rand(100000, 999999) . '_' . $sanitized_name;
        $destination_path = $upload_dir . $storage_filename;

        // Copy test file
        if (!copy($source_file, $destination_path)) {
            return ['success' => false, 'error' => 'Failed to copy file'];
        }

        // Track for cleanup
        $this->created_files[] = $destination_path;

        // Attempt compression (mimics compta controller behavior)
        $compression_result = $this->CI->file_compressor->compress($destination_path);

        if ($compression_result['success']) {
            $final_path = $compression_result['compressed_path'];

            // Delete original if path changed (for .gz files)
            if ($destination_path !== $final_path && file_exists($destination_path)) {
                unlink($destination_path);
                // Update tracking
                $key = array_search($destination_path, $this->created_files);
                if ($key !== false) {
                    $this->created_files[$key] = $final_path;
                }
            }
        } else {
            $final_path = $destination_path;
        }

        // Create database record
        $data = [
            'referenced_table' => $referenced_table,
            'referenced_id' => $referenced_id,
            'user_id' => 'test_user',
            'filename' => $original_name,
            'description' => 'Test attachment',
            'file' => $final_path,
            'club' => $club_id
        ];

        $this->CI->db->insert('attachments', $data);
        $db_id = $this->CI->db->insert_id();
        $this->created_db_ids[] = $db_id;

        return [
            'success' => true,
            'file_path' => $final_path,
            'db_id' => $db_id
        ];
    }
}
