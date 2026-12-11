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
 * Console de l'opérateur et commandes de la plateforme (conception
 * multi-clubs §7). Ne s'exécute que dans le contexte plateforme (MY_Router) :
 * à l'adresse de la console, ou par « php index.php plateforme … » sur une
 * installation commune, sans GVV_TENANT. N'hérite d'aucun contrôleur de club.
 */
class Plateforme extends CI_Controller {

    public function __construct() {
        parent::__construct();
        $this->lang->load('plateforme');
    }

    /**
     * Page d'accueil de la console ; en ligne de commande, liste des commandes.
     */
    public function index() {
        if ($this->input->is_cli_request()) {
            echo $this->lang->line('plateforme_cli_titre') . "\n\n"
                . $this->lang->line('plateforme_cli_aucune_commande') . "\n";
            return;
        }
        $this->load->view('plateforme/bs_page', array(
            'titre' => $this->lang->line('plateforme_titre'),
            'texte' => $this->lang->line('plateforme_accueil'),
        ));
    }
}

/* End of file plateforme.php */
/* Location: ./application/controllers/plateforme.php */
