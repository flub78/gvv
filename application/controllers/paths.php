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
 * Emplacements des fichiers du club, pour les scripts de production
 * (conception multi-clubs détaillée §1.6 phase 5) :
 *
 *   php index.php paths <type>
 *
 * Affiche le chemin absolu de la racine du type (uploads, backups, storage,
 * public, tmp, logs, config), sans « / » final : celui de la racine de
 * données quand application/config/paths.php existe, l'emplacement
 * historique sinon. Code de retour 1 pour un type inconnu.
 */
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

class Paths extends CI_Controller {

    /** Le premier argument est le type, pas une méthode */
    public function _remap($type, $params = array()) {
        if (php_sapi_name() !== 'cli') {
            show_error('This action is only accessible via CLI.', 403);
            return;
        }
        if (!in_array($type, Gvv_storage::types(), true)) {
            fwrite(STDERR, 'Usage : php index.php paths <type>, type parmi : '
                . implode(', ', Gvv_storage::types()) . "\n");
            exit(1);
        }
        echo Gvv_storage::racine($type), "\n";
        exit(0);
    }
}
