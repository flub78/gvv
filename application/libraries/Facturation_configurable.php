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
 *    Facturation configurable, sans règle propre à un club
 */
if (! defined('BASEPATH'))
    exit('No direct script access allowed');

/**
 * Facturation pilotée par une configuration, et non par du code de club.
 *
 * Elle est choisie par le réglage « Module de facturation », comme les
 * modules historiques : on passe de l'une aux autres dans les deux sens.
 *
 * Aucune configuration ne peut encore être définie : la facturation est
 * donc toujours refusée, plutôt que d'enregistrer des vols non facturés.
 *
 * Voir doc/design_notes/configuration_facturation_design.md
 */
class Facturation_configurable extends Facturation {

    public function verifie_facturable() {
        throw new Exception(
            $this->CI->lang->line('facturation_no_configuration'));
    }

    public function facture_vol_planeur($vol) {
        $this->verifie_facturable();
    }

    public function facture_vol_avion($vol) {
        $this->verifie_facturable();
    }
}
