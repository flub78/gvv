<?php

use PHPUnit\Framework\TestCase;

/**
 * Garde-fou de la configuration propre au club (plan multi-clubs, §5.4
 * étape 4).
 *
 * Parcourt le code de application/ (hors tests, migrations, bibliothèques
 * tierces, traductions et fichiers de configuration eux-mêmes) et échoue si
 * un fichier de configuration y est désigné par un chemin écrit en dur, au
 * lieu de passer par le contexte de club (Contexte_club) ou par le
 * chargement de CodeIgniter. Un tel accès lirait ou écrirait, en
 * hébergement commun, la configuration commune à tous les clubs.
 *
 * Le contrôle porte sur le texte du code : c'est sa raison d'être, il n'a pas
 * d'équivalent par le comportement.
 *
 * @feature Hébergement multi-clubs
 */
class MultiClubsConfigAccessTest extends TestCase
{
    /** Répertoires de application/ non contrôlés */
    const EXCLUDED_DIRS = array('tests', 'migrations', 'third_party', 'language', 'logs', 'cache', 'config');

    /** Fichiers qui désignent les fichiers de configuration */
    const EXCLUDED_FILES = array(
        'libraries/Contexte_club.php',     // point unique
        'libraries/Gvv_storage.php',       // lit paths.php, avant tout contexte
        'libraries/Gvv_storage_move.php',  // déplacement d'une instance indépendante
    );

    /**
     * Accès directs admis : fichier => fichiers de configuration désignés.
     * database.php est commun en hébergement commun ; les fonctions système
     * d'admin.php sont absentes des clubs hébergés (EF16).
     */
    const ALLOWED = array(
        'core/MY_Loader.php'     => array('database'),
        'controllers/admin.php'  => array('database'),
    );

    const PATTERNS = array(
        '#APPPATH\s*\.\s*[\'"]/?config/([a-z_]*)#',
        '#[\'"]\.?/?application/config/([a-z_]*)#',
    );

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
            $files[$relative] = file($path);
        }
        ksort($files);
        return $files;
    }

    /**
     * Scénario: Les réglages d'un club hébergé ne sont lus et écrits que chez lui
     *   Étant donné le code de l'application
     *   Quand il lit ou écrit un fichier de réglages, ou une clé de chiffrement
     *   Alors il passe par le répertoire de configuration du club servi
     *   Et jamais directement par la configuration commune à tous les clubs
     */
    public function testConfigurationFilesAreReachedThroughTheClubContext()
    {
        $violations = array();
        foreach ($this->sources() as $file => $lines) {
            foreach ($lines as $i => $line) {
                if (preg_match('#^\s*(\*|//|\#|/\*)#', $line)) {
                    continue;
                }
                foreach (self::PATTERNS as $pattern) {
                    if (!preg_match($pattern, $line, $m)) {
                        continue;
                    }
                    $allowed = isset(self::ALLOWED[$file]) ? self::ALLOWED[$file] : array();
                    if (!in_array($m[1], $allowed, true)) {
                        $violations[] = "$file:" . ($i + 1) . ' : ' . trim($line);
                    }
                }
            }
        }
        $this->assertSame(array(), $violations, implode("\n", $violations));
    }
}
