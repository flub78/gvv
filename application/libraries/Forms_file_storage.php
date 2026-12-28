<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

/**
 * Forms file storage library
 *
 * Reads/writes the on-disk representation of a form's content (HTML pages +
 * global CSS) under uploads/formulaires/{code}/. This directory is the
 * source of truth for form content — see doc/prds/remplissage_formulaires_prd.md
 * (EF2-bis) and doc/design_notes/formulaires_sync_fichiers_design.md.
 */
class Forms_file_storage {

    private $base_dir;

    /**
     * @param array $params base_dir : répertoire des formulaires imposé
     *                      (tests) ; sinon formulaires/ sous les fichiers
     *                      déposés du club (Gvv_storage)
     */
    function __construct($params = array()) {
        if (!empty($params['base_dir'])) {
            $this->base_dir = rtrim($params['base_dir'], '/');
        } else {
            require_once __DIR__ . '/Gvv_storage.php';
            $this->base_dir = Gvv_storage::chemin('uploads', 'formulaires');
        }
    }

    /**
     * Sanitize a form code into a safe directory name (mirrors the
     * sanitization already used by forms_admin::form_backup()).
     */
    public function safe_code($code) {
        $safe = preg_replace('/[^a-zA-Z0-9_-]+/', '-', (string) $code);
        return trim($safe, '-');
    }

    /**
     * Référence, relative aux fichiers déposés, d'un chemin construit par
     * cette bibliothèque (form_dir(), image_path()...), pour l'envoyer par
     * File_response ; null pour un chemin hors du répertoire des formulaires.
     */
    public function reference($path) {
        $prefixe = $this->base_dir . '/';
        if (strpos((string) $path, $prefixe) !== 0) {
            return null;
        }
        return 'formulaires/' . substr($path, strlen($prefixe));
    }

    public function form_dir($code) {
        return $this->base_dir . '/' . $this->safe_code($code);
    }

    private function page_path($code, $page_number) {
        return $this->form_dir($code) . sprintf('/page%02d.html', (int) $page_number);
    }

    private function css_path($code) {
        return $this->form_dir($code) . '/style.css';
    }

    private function meta_path($code) {
        return $this->form_dir($code) . '/meta.json';
    }

    public function images_dir($code) {
        return $this->form_dir($code) . '/images';
    }

    /**
     * Creates a directory (recursively) at exactly mode 0770, bypassing the
     * web server process's umask — otherwise a umask of 022 (typical for
     * www-data) strips the group-write bit and leaves the CLI user unable
     * to touch files the web server created.
     */
    private function make_dir($dir) {
        if (is_dir($dir)) {
            return;
        }
        $old_umask = umask(0);
        mkdir($dir, 0770, true);
        umask($old_umask);
    }

    /** Writes a file then forces group-write, for the same umask reason as make_dir(). */
    private function write_file($path, $content) {
        $nouveau = !is_file($path);
        file_put_contents($path, $content);
        // Un fichier existant a déjà ces droits et peut appartenir à un autre
        if ($nouveau) {
            chmod($path, 0660);
        }
    }

    /** Copies a file then forces group-write, for the same umask reason as make_dir(). */
    private function copy_file($from, $to) {
        copy($from, $to);
        chmod($to, 0660);
    }

    /**
     * Sanitize an uploaded image's original filename into a safe basename
     * (no path separators, restricted charset) — used both for uploads and
     * for extracting an images/ folder from an imported archive.
     */
    public function safe_image_name($name) {
        $name = basename((string) $name);
        $name = preg_replace('/[^a-zA-Z0-9_.-]+/', '-', $name);
        return trim($name, '.-');
    }

    /** Le nom porte-t-il une extension d'image affichable ? */
    private function est_nom_image($name) {
        return (bool) preg_match('/[^.-].*\.(png|jpe?g|gif|webp)$/i',
            $this->safe_image_name($name));
    }

    /**
     * Create the per-form directory (idempotent) with a deny-all .htaccess:
     * form content is never served as a static file, it always goes through
     * forms_public/forms_admin so widget injection still happens.
     */
    public function ensure_dir($code) {
        $dir = $this->form_dir($code);
        $this->make_dir($dir);
        $htaccess = $dir . '/.htaccess';
        if (!file_exists($htaccess)) {
            $this->write_file($htaccess, "Require all denied\n");
        }
        return $dir;
    }

    /**
     * Wraps a page's content fragment into a minimal standalone HTML5
     * document (doctype, head with a relative <link> to style.css, body).
     * This is what actually gets written to disk — see EF2-bis PRD #3:
     * a stored page must open directly in a plain browser (file://), CSS
     * resolved, without going through the application server.
     */
    private function wrap_page_html($code, $page_number, $content_html) {
        $title = htmlspecialchars($this->safe_code($code) . ' — page ' . (int) $page_number, ENT_QUOTES, 'UTF-8');
        return "<!DOCTYPE html>\n<html lang=\"fr\">\n<head>\n<meta charset=\"utf-8\">\n"
             . "<title>{$title}</title>\n<link rel=\"stylesheet\" href=\"style.css\">\n</head>\n"
             . "<body class=\"forms-public-root\">\n" . (string) $content_html . "\n</body>\n</html>\n";
    }

    /**
     * Reverses wrap_page_html(): extracts the <body> inner content back out,
     * so every caller of read_page() keeps receiving a bare fragment exactly
     * as before — only this class knows the file on disk is a full document.
     */
    private function unwrap_page_html($wrapped_html) {
        if (preg_match('/<body[^>]*>(.*)<\/body>/is', (string) $wrapped_html, $m)) {
            return trim($m[1]);
        }
        return trim((string) $wrapped_html);
    }

    public function write_page($code, $page_number, $content_html) {
        $this->ensure_dir($code);
        $wrapped = $this->wrap_page_html($code, $page_number, (string) $content_html);
        $this->write_file($this->page_path($code, $page_number), $wrapped);
    }

    public function read_page($code, $page_number) {
        $path = $this->page_path($code, $page_number);
        return file_exists($path) ? $this->unwrap_page_html(file_get_contents($path)) : null;
    }

    public function delete_page($code, $page_number) {
        $path = $this->page_path($code, $page_number);
        if (file_exists($path)) {
            unlink($path);
        }
    }

    public function page_exists($code, $page_number) {
        return file_exists($this->page_path($code, $page_number));
    }

    public function write_css($code, $css) {
        $this->ensure_dir($code);
        $this->write_file($this->css_path($code), (string) $css);
    }

    public function read_css($code) {
        $path = $this->css_path($code);
        return file_exists($path) ? file_get_contents($path) : null;
    }

    /**
     * Sorted list of stored page numbers, read directly from the pageNN.html
     * files present on disk (used to enumerate a form's content without
     * depending on the form_pages DB mirror, e.g. after an archive import).
     */
    public function page_numbers($code) {
        $numbers = array();
        foreach (glob($this->form_dir($code) . '/page*.html') as $file) {
            if (preg_match('/page(\d+)\.html$/', basename($file), $m)) {
                $numbers[] = (int) $m[1];
            }
        }
        sort($numbers);
        return $numbers;
    }

    /**
     * meta.json carries the form's content-related configuration (title,
     * description, css scope, submission options, page titles) — everything
     * except code/status/public_slug/section, which stay admin-only (see
     * EF2-quater). Written on every mutation, not only at export, so the
     * directory stays self-describing — see doc/design_notes/formulaires_sync_fichiers_design.md.
     */
    public function write_meta($code, array $meta) {
        $this->ensure_dir($code);
        $this->write_file($this->meta_path($code), json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }

    public function read_meta($code) {
        $path = $this->meta_path($code);
        if (!file_exists($path)) {
            return null;
        }
        $decoded = json_decode(file_get_contents($path), true);
        return is_array($decoded) ? $decoded : null;
    }

    /**
     * Wholesale-replaces a form's pages, style.css and meta.json from an
     * extracted archive directory that already uses the on-disk layout
     * (pageNN.html already wrapped, style.css, meta.json) — the archive is a
     * direct mirror of storage, so this is a plain file swap, not a parse/
     * rebuild. Images are handled separately by the caller (via write_image(),
     * which sanitizes uploaded filenames). Deliberately never looks at a
     * `.commun/` entry the archive might contain (form_backup() bundles one
     * for offline viewing, see "Ressources locales et partagées" in the
     * design notes): shared resources belong to every form on the
     * installation, a single form's import must never overwrite them.
     */
    public function replace_all_from_dir($code, $src_dir) {
        $this->ensure_dir($code);
        $dir = $this->form_dir($code);

        foreach (glob($dir . '/page*.html') as $file) {
            unlink($file);
        }
        if (file_exists($this->css_path($code))) {
            unlink($this->css_path($code));
        }
        if (file_exists($this->meta_path($code))) {
            unlink($this->meta_path($code));
        }

        foreach (glob($src_dir . '/page*.html') as $file) {
            $this->copy_file($file, $dir . '/' . basename($file));
        }
        if (file_exists($src_dir . '/style.css')) {
            $this->copy_file($src_dir . '/style.css', $this->css_path($code));
        }
        if (file_exists($src_dir . '/meta.json')) {
            $this->copy_file($src_dir . '/meta.json', $this->meta_path($code));
        }
    }

    /**
     * CSS and images shared across several forms, referenced from a form's
     * own style.css/pages via a relative path (`.commun/style.css`,
     * `.commun/images/{file}`) that Forms_renderer rewrites at render time —
     * see "Ressources locales et partagées" in the design notes. Stored
     * under a reserved directory name (.commun) that is never derived
     * from — and cannot collide with — a form's `code` (dot is outside the
     * alpha_dash alphabet validated for codes), so it is deliberately kept
     * out of form_dir()/safe_code().
     */
    public function shared_dir() {
        return $this->base_dir . '/.commun';
    }

    /**
     * Same deny-all protection as ensure_dir() for a per-form directory —
     * .commun/ is just as web-writable and must never be served as a static
     * file, only through forms_public/shared_css and forms_public/shared_image.
     */
    private function ensure_shared_dir() {
        $dir = $this->shared_dir();
        $this->make_dir($dir);
        $htaccess = $dir . '/.htaccess';
        if (!file_exists($htaccess)) {
            $this->write_file($htaccess, "Require all denied\n");
        }
        return $dir;
    }

    private function shared_css_path() {
        return $this->shared_dir() . '/style.css';
    }

    public function read_shared_css() {
        $path = $this->shared_css_path();
        return file_exists($path) ? file_get_contents($path) : null;
    }

    public function write_shared_css($css) {
        $this->ensure_shared_dir();
        $this->write_file($this->shared_css_path(), (string) $css);
    }

    public function shared_images_dir() {
        return $this->shared_dir() . '/images';
    }

    public function shared_image_path($filename) {
        return $this->shared_images_dir() . '/' . $this->safe_image_name($filename);
    }

    public function read_shared_image($filename) {
        $path = $this->shared_image_path($filename);
        return file_exists($path) ? file_get_contents($path) : null;
    }

    public function write_shared_image($filename, $content) {
        if (!$this->est_nom_image($filename)) {
            return false;
        }
        $this->ensure_shared_dir();
        $this->make_dir($this->shared_images_dir());
        $safe_name = $this->safe_image_name($filename);
        $this->write_file($this->shared_images_dir() . '/' . $safe_name, $content);
        return $safe_name;
    }

    /** Sorted list of shared image filenames — mirrors list_images(). */
    public function list_shared_images() {
        $dir = $this->shared_images_dir();
        if (!is_dir($dir)) {
            return array();
        }
        $names = array();
        foreach (glob($dir . '/*') as $file) {
            if (is_file($file)) {
                $names[] = basename($file);
            }
        }
        sort($names);
        return $names;
    }

    /**
     * Stores an uploaded image under images/, sanitizing its filename.
     * Returns the stored (sanitized) filename, or false when the name is not
     * that of an image.
     */
    public function write_image($code, $filename, $content) {
        if (!$this->est_nom_image($filename)) {
            return false;
        }
        $dir = $this->images_dir($code);
        $this->make_dir($dir);
        $safe_name = $this->safe_image_name($filename);
        $this->write_file($dir . '/' . $safe_name, $content);
        return $safe_name;
    }

    public function image_path($code, $filename) {
        return $this->images_dir($code) . '/' . $this->safe_image_name($filename);
    }

    public function read_image($code, $filename) {
        $path = $this->image_path($code, $filename);
        return file_exists($path) ? file_get_contents($path) : null;
    }

    /** Sorted list of stored image filenames for a form. */
    public function list_images($code) {
        $dir = $this->images_dir($code);
        if (!is_dir($dir)) {
            return array();
        }
        $names = array();
        foreach (glob($dir . '/*') as $file) {
            if (is_file($file)) {
                $names[] = basename($file);
            }
        }
        sort($names);
        return $names;
    }

    public function delete_image($code, $filename) {
        $path = $this->image_path($code, $filename);
        if (file_exists($path)) {
            unlink($path);
        }
    }

    /**
     * Blank, printable PDF template for a form (EF18) — downloadable from the
     * public page as an alternative to filling the form online, then
     * returned via the upload-response mechanism (EF12). Single fixed
     * filename at the root of the form's directory (not under images/): no
     * versioning, a new upload simply overwrites the only possible file, so
     * there is never an old file left to orphan. Storing it at the root
     * (rather than a dedicated subfolder) means rename_form_dir(),
     * copy_form_dir(), delete_form_dir() and forms_admin::form_backup()
     * already carry it along for free — they already operate on every
     * top-level file of the form's directory.
     */
    public function pdf_template_path($code) {
        return $this->form_dir($code) . '/template.pdf';
    }

    public function write_pdf_template($code, $content) {
        $this->ensure_dir($code);
        $this->write_file($this->pdf_template_path($code), $content);
    }

    public function read_pdf_template($code) {
        $path = $this->pdf_template_path($code);
        return file_exists($path) ? file_get_contents($path) : null;
    }

    public function has_pdf_template($code) {
        return file_exists($this->pdf_template_path($code));
    }

    public function delete_pdf_template($code) {
        $path = $this->pdf_template_path($code);
        if (file_exists($path)) {
            unlink($path);
        }
    }

    /**
     * Association stamp (Lot 17 / EF19) — one PNG per scope: global.png, or
     * section_{id}.png overriding it for one section. Stored under a reserved
     * directory (.tampons, outside the alpha_dash alphabet of form codes, so
     * it can never collide with a form) and deliberately NOT under .commun/:
     * .commun/images/ is publicly served by forms_public/shared_image, and the
     * stamp must never be reachable from a public URL. No route serves
     * .tampons/ at all — admin views and the PDF inline it as a data: URI.
     *
     * @param int|null $section_id  null = global scope
     */
    public function stamp_dir() {
        return $this->base_dir . '/.tampons';
    }

    public function stamp_path($section_id = null) {
        $name = ((int) $section_id > 0) ? 'section_' . (int) $section_id . '.png' : 'global.png';
        return $this->stamp_dir() . '/' . $name;
    }

    public function write_stamp($section_id, $content) {
        $dir = $this->stamp_dir();
        $this->make_dir($dir);
        $htaccess = $dir . '/.htaccess';
        if (!file_exists($htaccess)) {
            $this->write_file($htaccess, "Require all denied\n");
        }
        $this->write_file($this->stamp_path($section_id), $content);
    }

    public function has_stamp($section_id = null) {
        return file_exists($this->stamp_path($section_id));
    }

    public function delete_stamp($section_id = null) {
        $path = $this->stamp_path($section_id);
        if (file_exists($path)) {
            unlink($path);
        }
    }

    /**
     * Stamp to apply for a form attached to $section_id: the section's own
     * stamp, else the global one, else null.
     */
    public function resolve_stamp_path($section_id = null) {
        if ((int) $section_id > 0 && $this->has_stamp($section_id)) {
            return $this->stamp_path($section_id);
        }
        return $this->has_stamp(null) ? $this->stamp_path(null) : null;
    }

    /** Resolved stamp as a data: URI ready for an <img src>, or null. */
    public function stamp_data_uri($section_id = null) {
        $path = $this->resolve_stamp_path($section_id);
        if ($path === null || !is_readable($path)) {
            return null;
        }
        return 'data:image/png;base64,' . base64_encode(file_get_contents($path));
    }

    /**
     * True if PNG content carries transparency: colour type 4/6 (alpha
     * channel) in the IHDR chunk, or a tRNS chunk (palette/key transparency).
     */
    public function png_has_transparency($content) {
        $content = (string) $content;
        if (strlen($content) < 26 || substr($content, 0, 8) !== "\x89PNG\r\n\x1a\n") {
            return false;
        }
        $color_type = ord($content[25]);
        if ($color_type === 4 || $color_type === 6) {
            return true;
        }
        $idat = strpos($content, 'IDAT');
        $trns = strpos($content, 'tRNS');
        return $trns !== false && ($idat === false || $trns < $idat);
    }

    /**
     * True if this form already has any content on disk (used by the
     * one-time base->file migration to skip already-migrated forms).
     */
    public function has_content($code) {
        $dir = $this->form_dir($code);
        if (!is_dir($dir)) {
            return false;
        }
        $html_files = glob($dir . '/page*.html');
        return !empty($html_files) || file_exists($this->css_path($code));
    }

    /**
     * Follows a form code rename (forms_admin::update() allows changing
     * `code`) so the directory keeps matching. No-op if there is nothing to
     * rename, or if the target already exists (avoids clobbering).
     */
    public function rename_form_dir($old_code, $new_code) {
        $old_dir = $this->form_dir($old_code);
        $new_dir = $this->form_dir($new_code);
        if ($old_dir === $new_dir || !is_dir($old_dir) || is_dir($new_dir)) {
            return;
        }
        rename($old_dir, $new_dir);
    }

    /**
     * Recursively copies a form's directory to another code (used by
     * forms_admin::duplicate()).
     */
    public function copy_form_dir($from_code, $to_code) {
        $from_dir = $this->form_dir($from_code);
        if (!is_dir($from_dir)) {
            return;
        }
        $this->ensure_dir($to_code);
        $to_dir = $this->form_dir($to_code);
        foreach (glob($from_dir . '/*') as $file) {
            $basename = basename($file);
            if ($basename === '.htaccess' || !is_file($file)) {
                continue;
            }
            $this->copy_file($file, $to_dir . '/' . $basename);
        }

        $from_images = $this->images_dir($from_code);
        if (is_dir($from_images)) {
            $to_images = $this->images_dir($to_code);
            $this->make_dir($to_images);
            foreach (glob($from_images . '/*') as $file) {
                if (is_file($file)) {
                    $this->copy_file($file, $to_images . '/' . basename($file));
                }
            }
        }
    }

    public function delete_form_dir($code) {
        $dir = $this->form_dir($code);
        if (!is_dir($dir)) {
            return;
        }
        $images_dir = $this->images_dir($code);
        if (is_dir($images_dir)) {
            foreach (glob($images_dir . '/*') as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
            rmdir($images_dir);
        }
        foreach (glob($dir . '/*') as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        // glob('/*') doesn't match dotfiles — remove .htaccess explicitly or rmdir() fails.
        $htaccess = $dir . '/.htaccess';
        if (file_exists($htaccess)) {
            unlink($htaccess);
        }
        rmdir($dir);
    }
}
