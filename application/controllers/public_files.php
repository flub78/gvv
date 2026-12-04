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
 * Images publiques propres au club, accessibles sans authentification :
 *   GET public_files/<chemin>   image du type de fichiers « public »
 *
 * Photos du carrousel de la page publique des vols de découverte, graphiques
 * des statistiques. Seules les images sont servies, et seulement celles du
 * type « public » : aucun autre fichier du club n'est atteignable ici.
 *
 * @see doc/plans/multitenant_plan.md §3.6 étape 6
 */
class Public_files extends MY_Controller {

    /** Extensions servies */
    const IMAGE_EXTENSIONS = array('jpg', 'jpeg', 'png', 'gif', 'webp', 'avif');

    /**
     * @param string ...$segments chemin relatif à la racine du type « public »
     */
    public function image(...$segments) {
        $relatif = implode('/', array_map('rawurldecode', $segments));
        $extension = strtolower(pathinfo($relatif, PATHINFO_EXTENSION));
        $this->load->library('file_response');
        if (!in_array($extension, self::IMAGE_EXTENSIONS, true)
            || !$this->file_response->send('public', $relatif)) {
            show_404();
            return;
        }
        exit;
    }
}
