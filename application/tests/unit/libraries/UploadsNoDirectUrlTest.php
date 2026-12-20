<?php

use PHPUnit\Framework\TestCase;

/**
 * Garde-fou du stockage centralisé (plan multi-clubs, §3.7.6).
 *
 * Parcourt le code de application/ (hors tests, migrations, bibliothèques
 * tierces et traductions) et échoue si un chemin de fichier du club y est
 * encore écrit en dur, si un fichier est envoyé au navigateur ailleurs que
 * par File_response, ou si un fichier temporaire est servi.
 *
 * Le contrôle porte sur le texte du code : c'est sa raison d'être, il n'a pas
 * d'équivalent par le comportement.
 *
 * @feature Stockage des fichiers
 */
class UploadsNoDirectUrlTest extends TestCase
{
    /** Répertoires de application/ non contrôlés */
    const EXCLUDED_DIRS = array('tests', 'migrations', 'third_party', 'language', 'logs', 'cache');

    /** Fichiers qui définissent les emplacements, ou outils hors application */
    const EXCLUDED_FILES = array(
        'libraries/Gvv_storage.php',          // définit les emplacements
        'libraries/PersistentCoverage.php',   // outil de couverture de tests
    );

    /** Chemins écrits en dur interdits : motif => explication */
    const PATH_RULES = array(
        '#[\'"]\./uploads#'                                              => "'./uploads' écrit en dur",
        '#FCPATH\b.*[\'"]/?uploads#'                                       => "FCPATH . 'uploads' écrit en dur",
        '#getcwd\(\)\s*\.\s*[\'"]/?(\.\./)?(uploads|backups|tmp|application/(logs|storage))#' => 'getcwd() suivi d\'un répertoire de travail',
        '#[\'"]/tmp(/|[\'"])#'                                            => "'/tmp' écrit en dur",
        '#sys_get_temp_dir\(\)#'                                          => 'sys_get_temp_dir() au lieu de gvv_tmp_path()',
        '#APPPATH\s*\.\s*[\'"]/?(storage|logs)#'                          => "APPPATH . 'storage' ou 'logs' écrit en dur",
        '#application/logs#'                                              => "'application/logs' dans un chemin",
        '#base_url\([^)]*[\'"]/?uploads/|base_url\(\)\s*\.\s*[\'"]/?uploads/#' => 'URL directe vers uploads/',
    );

    /**
     * Fonctions qui envoient un document produit à la volée ou un export :
     * seules autorisées à émettre leur propre en-tête Content-Disposition
     * ou à écrire un contenu de fichier sur la sortie.
     */
    const GENERATED_SENDERS = array(
        'libraries/File_response.php'           => array('send'),
        'libraries/tfpdf.php'                   => array('Output'),
        'controllers/newsletter_admin.php'      => array('test_imap_attachment', '_send_file'),
        'controllers/forms_admin.php'           => array('page_export', 'submission_pdf', 'form_backup'),
        'controllers/email_lists.php'           => array('download_txt', 'download_md'),
        'controllers/carnets_route.php'         => array('csv'),
        'controllers/cartes_membre.php'         => array('layout_export'),
        'controllers/vols_decouverte_looks.php' => array('layout_export'),
        'controllers/paiements_en_ligne.php'    => array('liste_csv'),
        'controllers/programmes.php'            => array('export'),
        'controllers/pages.php'                 => array('telecharger'),
        'controllers/compta.php'                => array('export', 'export_ecritures'),
        'controllers/reports.php'               => array('gen_csv'),
        'helpers/csv_helper.php'                => array('csv_file'),
        'libraries/Database.php'                => array('backup'),
        'libraries/MetaData.php'                => array('csv', 'csv_table'),
    );

    /**
     * Fichiers PHP contrôlés, chemin relatif à application/ => lignes.
     * Une configuration non versionnée (X.php à côté de X.example.php) est
     * propre à l'instance : seul son modèle versionné est contrôlé.
     */
    private function sources()
    {
        $root = rtrim(APPPATH, '/') . '/';
        $files = array();
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            $path = $file->getPathname();
            if (substr($path, -4) !== '.php' || !is_readable($path)) {
                continue;
            }
            $relative = substr($path, strlen($root));
            if (in_array(strtok($relative, '/'), self::EXCLUDED_DIRS, true)
                || in_array($relative, self::EXCLUDED_FILES, true)) {
                continue;
            }
            if (strpos($relative, 'config/') === 0 && substr($relative, -12) !== '.example.php'
                && file_exists($root . substr($relative, 0, -4) . '.example.php')) {
                continue;
            }
            $files[$relative] = file($path);
        }
        ksort($files);
        return $files;
    }

    private static function is_comment($line)
    {
        return (bool) preg_match('#^\s*(\*|//|\#|/\*|\|)#', $line);
    }

    /**
     * La ligne envoie un contenu au navigateur comme fichier : en-tête
     * Content-Disposition, ou lecture d'un fichier vers la sortie.
     */
    private static function sends_file($line)
    {
        return (stripos($line, 'Content-Disposition') !== false && preg_match('#header\s*\(#i', $line))
            || preg_match('#\b(readfile|fpassthru|force_download)\s*\(#', $line);
    }

    /**
     * Nom de la fonction qui contient la ligne $index.
     */
    private static function enclosing_function(array $lines, $index)
    {
        for ($i = $index; $i >= 0; $i--) {
            if (preg_match('#^\s*(?:(?:public|private|protected|static)\s+)*function\s+&?(\w+)#', $lines[$i], $m)) {
                return $m[1];
            }
        }
        return '';
    }

    /**
     * Scénario: Aucun emplacement de fichier du club n'est écrit en dur
     *   Étant donné le code de l'application
     *   Quand on y cherche les emplacements des fichiers déposés, des sauvegardes,
     *     des journaux, du stockage interne et des fichiers temporaires
     *   Alors chacun est obtenu du stockage centralisé
     *   Et aucune page n'adresse directement un fichier déposé
     */
    public function testNoHardCodedClubFilePath()
    {
        $violations = array();
        foreach ($this->sources() as $file => $lines) {
            foreach ($lines as $i => $line) {
                if (self::is_comment($line)) {
                    continue;
                }
                foreach (self::PATH_RULES as $pattern => $reason) {
                    if (preg_match($pattern, $line)) {
                        $violations[] = "$file:" . ($i + 1) . " $reason : " . trim($line);
                    }
                }
            }
        }
        $this->assertSame(array(), $violations, implode("\n", $violations));
    }

    /**
     * Scénario: Un fichier du club n'est envoyé au navigateur que par le service commun
     *   Étant donné le code de l'application
     *   Quand un fichier est envoyé au navigateur pour être affiché ou téléchargé
     *   Alors il passe par le service qui contrôle son type et sa présentation
     *   Sauf pour un document produit à la volée ou un export
     */
    public function testFilesAreSentOnlyThroughFileResponse()
    {
        $violations = array();
        foreach ($this->sources() as $file => $lines) {
            foreach ($lines as $i => $line) {
                if (self::is_comment($line) || !self::sends_file($line)) {
                    continue;
                }
                $function = self::enclosing_function($lines, $i);
                $allowed = isset(self::GENERATED_SENDERS[$file]) ? self::GENERATED_SENDERS[$file] : array();
                if (!in_array($function, $allowed, true)) {
                    $violations[] = "$file:" . ($i + 1) . " ($function) : " . trim($line);
                }
            }
        }
        $this->assertSame(array(), $violations, implode("\n", $violations));
    }

    /**
     * Scénario: Les fichiers temporaires ne sont jamais servis
     *   Étant donné les fichiers de travail que l'application crée temporairement
     *   Quand on cherche une page qui les envoie au navigateur
     *   Alors il n'y en a aucune, où que ces fichiers soient rangés
     */
    public function testTemporaryFilesAreNeverServed()
    {
        $violations = array();
        foreach ($this->sources() as $file => $lines) {
            foreach ($lines as $i => $line) {
                if (!self::is_comment($line) && preg_match('#->send\(\s*[\'"]tmp[\'"]#', $line)) {
                    $violations[] = "$file:" . ($i + 1) . ' : ' . trim($line);
                }
            }
        }
        $this->assertSame(array(), $violations, implode("\n", $violations));
    }
}
