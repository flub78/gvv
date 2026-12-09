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
 * Répertoire de travail d'une restauration et validation des archives de
 * fichiers (doc/design_notes/format_sauvegarde.md §4).
 *
 * - Règle 3 : ouvrir() vide le répertoire et programme son vidage à la fin
 *   de la requête, quelle qu'en soit l'issue (succès, erreur affichée,
 *   show_error() qui termine le script) : archive copiée, archive
 *   déchiffrée, fichiers et sous-répertoires extraits ne restent pas.
 * - Règles 1 et 2 : valider_tar() lit le contenu d'une archive de fichiers
 *   sans rien écrire, pour qu'elle soit refusée avant que les fichiers en
 *   place ne soient supprimés.
 *
 * Le répertoire est tmp/restore/ du club quand ses fichiers sont dans une
 * racine de données (paths.php), uploads/restore/ sinon (plan multi-clubs
 * §4.4, étape 3). Les imports de relevés bancaires et d'OpenFlyers y
 * déposent aussi leur fichier.
 */
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

class Restore_workdir {

    /** Nom du répertoire de travail sous la racine de son type */
    const NOM = 'restore';

    /** Fichiers de protection du répertoire (accès web refusé), jamais supprimés */
    const CONSERVES = array('.htaccess');

    private $dir = null;

    /** Répertoire imposé (tests) ; sinon celui des restaurations */
    private $dir_impose = null;

    /**
     * @param array $params dir : répertoire de travail imposé (tests)
     */
    public function __construct($params = array()) {
        if (!empty($params['dir'])) {
            $this->dir_impose = rtrim($params['dir'], '/') . '/';
        }
    }

    /**
     * Répertoire de travail des restaurations et des imports, créé s'il manque.
     *
     * @return string chemin absolu, terminé par « / »
     */
    public static function chemin() {
        return Gvv_storage::mode_racine_de_donnees()
            ? gvv_tmp_path(self::NOM . '/')
            : gvv_upload_path(self::NOM . '/');
    }

    /**
     * Prépare un répertoire de travail vide.
     *
     * @return string chemin absolu, terminé par « / »
     */
    public function ouvrir() {
        $this->dir = $this->dir_impose !== null ? $this->dir_impose : self::chemin();
        $this->vider();
        register_shutdown_function(array($this, 'vider'));
        return $this->dir;
    }

    /**
     * Supprime tout le contenu du répertoire de travail (le répertoire
     * lui-même et sa protection .htaccess sont conservés).
     */
    public function vider() {
        if ($this->dir === null || !is_dir($this->dir)) {
            return;
        }
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $entry) {
            if ($entry->getPath() === rtrim($this->dir, '/')
                && in_array($entry->getFilename(), self::CONSERVES, true)) {
                continue;
            }
            if ($entry->isDir() && !$entry->isLink()) {
                @rmdir($entry->getPathname());
            } else {
                @unlink($entry->getPathname());
            }
        }
    }

    /**
     * Vérifie qu'une archive tar de fichiers est lisible et que toutes ses
     * entrées restent dans le répertoire d'extraction, sans rien extraire.
     *
     * @param string $archive chemin de l'archive
     * @param bool   $gzip    archive compressée (.tar.gz, .tgz)
     * @return string|null message d'erreur, ou null si l'archive est valide
     */
    public static function valider_tar($archive, $gzip) {
        $option = $gzip ? '-tvzf' : '-tvf';
        $output = array();
        $code = 0;
        // Sortie d'erreur écartée : tar y signale par exemple les « ../ » qu'il
        // retirerait, ce qui décalerait les lignes des deux listes
        exec('tar ' . $option . ' ' . escapeshellarg($archive) . ' 2>/dev/null', $output, $code);
        if ($code !== 0) {
            return 'archive illisible';
        }
        $noms = array();
        exec('tar ' . ($gzip ? '-tzf' : '-tf') . ' ' . escapeshellarg($archive) . ' 2>/dev/null', $noms, $code);
        if ($code !== 0 || count($noms) !== count($output)) {
            return 'archive illisible';
        }
        foreach ($noms as $i => $nom) {
            $type = substr(ltrim($output[$i]), 0, 1);
            if ($type === 'l' || $type === 'h') {
                return 'lien dans l\'archive : ' . $nom;
            }
            if ($nom === '' || $nom[0] === '/' || preg_match('#^[A-Za-z]:#', $nom)
                || preg_match('#(^|/)\.\.(/|$)#', $nom)) {
                return 'chemin refusé dans l\'archive : ' . $nom;
            }
        }
        return null;
    }
}
