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
 * Opération 001 : sortir les fichiers de la racine web (conception détaillée
 * multi-clubs §1.6, phase 4 ; PRD EF38).
 *
 * Faite quand paths.php désigne une racine de données hors du code et de la
 * racine web, et que les anciens répertoires uploads/ et backups/ du code ne
 * contiennent plus que leurs fichiers de protection (.htaccess, suivis par
 * git et conservés).
 */
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

class Operation_stockage_hors_racine_web extends Operation_serveur {

    /** Fichiers laissés dans les anciens répertoires : protection, suivis par git */
    const FICHIERS_DE_PROTECTION = array('.htaccess');

    /** Anciens répertoires du code qui ne doivent plus contenir de données */
    const ANCIENS_REPERTOIRES = array('uploads', 'backups');

    public function nature() {
        return self::SECURITE;
    }

    public function portee() {
        return self::INSTANCE;
    }

    /** Références en base canoniques (migrations 187 et 188) */
    public function niveau_migration() {
        return 188;
    }

    public function commande(array $contexte) {
        list($racine, $club) = $this->valeurs($contexte);
        return 'php ' . escapeshellarg($contexte['racine_code'] . '/bin/gvv_storage_move.php')
            . ' --root=' . escapeshellarg($racine) . ' --club=' . escapeshellarg($club);
    }

    public function annulation(array $contexte) {
        return $this->commande($contexte) . ' --rollback';
    }

    public function faite(array $contexte) {
        if (empty($contexte['pointeur'])) {
            return false;
        }
        $racine = realpath($contexte['pointeur']['data_root']);
        if ($racine === false
            || self::sous($racine, $contexte['racine_code'])
            || self::sous($racine, isset($contexte['racine_web']) ? $contexte['racine_web'] : null)) {
            return false;
        }
        foreach (self::ANCIENS_REPERTOIRES as $repertoire) {
            if (self::contient_des_donnees($contexte['racine_code'] . '/' . $repertoire)) {
                return false;
            }
        }
        return true;
    }

    public function documentation() {
        return 'doc/design_notes/multitenant_detailed_design.md';
    }

    /**
     * Racine et club de la commande : ceux de paths.php, sinon les valeurs proposées.
     */
    private function valeurs(array $contexte) {
        if (!empty($contexte['pointeur'])) {
            return array($contexte['pointeur']['data_root'], $contexte['pointeur']['club']);
        }
        return array(Operations_serveur::RACINE_PROPOSEE, $contexte['club']);
    }

    /**
     * Vrai si le répertoire contient un fichier autre qu'un fichier de
     * protection, à n'importe quelle profondeur. S'arrête au premier trouvé.
     */
    private static function contient_des_donnees($repertoire) {
        if (!is_dir($repertoire) || is_link($repertoire)) {
            return is_link($repertoire) || is_file($repertoire);
        }
        foreach (scandir($repertoire) as $entree) {
            if ($entree === '.' || $entree === '..') {
                continue;
            }
            $chemin = $repertoire . '/' . $entree;
            if (is_dir($chemin) && !is_link($chemin)) {
                if (self::contient_des_donnees($chemin)) {
                    return true;
                }
            } elseif (!in_array($entree, self::FICHIERS_DE_PROTECTION, true)) {
                return true;
            }
        }
        return false;
    }
}
