<?php if (!defined('BASEPATH')) exit('No direct script access allowed');

/**
 * Attachments Configuration
 */

// === Temporary Upload Settings ===
// Chemins relatifs au répertoire des fichiers déposés (gvv_upload_path())
$config['temp_upload_path'] = 'attachments/temp/';
$config['temp_file_lifetime'] = 86400; // 24 hours
$config['max_pending_files_per_session'] = 20;
$config['max_temp_storage_mb'] = 500;

// === Upload Settings ===
$config['upload_max_size'] = 20480; // 20MB in KB
// Formats acceptés pour les pièces jointes : ni page web, ni script
$config['allowed_file_types'] = 'pdf|jpg|jpeg|png|gif|webp|heic|doc|docx'
    . '|xls|xlsx|odt|ods|csv|txt|numbers|pages|zip|eml|msg';

// === Compression Settings ===
// PRD Section 5.2 AC2.2: Three-track compression strategy
// - Compressible Images (JPEG, PNG, GIF, WebP): Resize + recompress in original format
// - PDFs: Ghostscript /ebook (150 DPI) + keep as PDF
// - Other files: Not implemented yet (will use gzip in future phase)
$config['compression'] = [
    'enabled' => TRUE,
    'min_size' => 102400, // 100KB - don't compress smaller files (PRD AC2.3)
    'min_ratio' => 0.10, // Only keep compressed if >10% savings (PRD AC2.3)

    // Image compression (PRD AC2.2 & CA1.7: Resize + recompress in original format)
    'image_max_width' => 1600,  // PRD AC2.6 & AC2.7: 300 DPI at A4, optimize smartphone photos
    'image_max_height' => 1200,
    'image_quality' => 85, // Quality (0-100) for JPEG/WebP, converted to 0-9 for PNG

    // PDF compression (PRD AC2.2: Ghostscript /ebook for 150 DPI)
    'ghostscript_path' => 'gs',  // Path to Ghostscript binary
    'pdf_quality' => 'ebook',    // /ebook = 150 DPI (other options: /screen=72dpi, /printer=300dpi, /prepress=300dpi)

    // Gzip compression - NOT IMPLEMENTED YET
    // 'gzip_level' => 9,

    // Safety
    'preserve_original_until_verified' => TRUE,
];

// === Batch Compression Settings ===
$config['batch_compression_chunk_size'] = 100;
$config['batch_compression_temp_backup'] = 'attachments/_batch_backup/';
$config['batch_compression_log_detail'] = 'full'; // 'full' or 'summary'

/* End of file attachments.php */
/* Location: ./application/config/attachments.php */
