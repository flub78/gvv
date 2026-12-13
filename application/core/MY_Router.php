<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');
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
 * Contrôleurs accessibles selon le contexte (conception multi-clubs §7) :
 * le contrôleur de la plateforme dans le contexte plateforme et lui seul,
 * jamais dans un club ni dans une instance.
 */
require_once dirname(__DIR__) . '/libraries/Contexte_club.php';

class MY_Router extends CI_Router {

    /** Contrôleur de la console et des commandes de la plateforme */
    const CONTROLEUR_PLATEFORME = 'plateforme';

    function _set_default_controller() {
        if (Contexte_club::actuel()->est_plateforme()) {
            $this->default_controller = self::CONTROLEUR_PLATEFORME;
        }
        parent::_set_default_controller();
    }

    function _validate_request($segments) {
        if (count($segments) > 0) {
            $plateforme = Contexte_club::actuel()->est_plateforme();
            $vers_plateforme = strtolower($segments[0]) === self::CONTROLEUR_PLATEFORME;
            if ($plateforme !== $vers_plateforme) {
                show_404(implode('/', $segments));
            }
        }
        return parent::_validate_request($segments);
    }
}

/* End of file MY_Router.php */
/* Location: ./application/core/MY_Router.php */
