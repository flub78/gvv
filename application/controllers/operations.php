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
 * Opérations serveur en ligne de commande (conception multi-clubs §14, EF41) :
 *
 *   php index.php operations
 *
 * Liste les opérations à faire avec leur commande. Code de retour 1 s'il en
 * reste une de sécurité, pour que la mise à jour et le déploiement la
 * signalent ; 0 sinon.
 */
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

class Operations extends CI_Controller {

    public function index() {
        if (php_sapi_name() !== 'cli') {
            show_error('This action is only accessible via CLI.', 403);
            return;
        }
        $this->lang->load('operations');
        $this->load->library('operations_serveur');

        $a_faire = $this->operations_serveur->a_faire($this->operations_serveur->niveau_base());
        if (empty($a_faire)) {
            echo $this->lang->line('operations_aucune') . "\n";
            exit(0);
        }

        $contexte = $this->operations_serveur->contexte();
        echo $this->lang->line('operations_cli_entete') . "\n";
        foreach ($a_faire as $operation) {
            $nom = $operation->nom();
            echo "\n" . sprintf('%03d', $operation->numero()) . ' [' . $this->lang->line('operations_' . $operation->nature()) . '] '
                . $this->lang->line('operations_' . $nom . '_titre') . "\n";
            echo '  ' . wordwrap($this->lang->line('operations_' . $nom . '_explication'), 76, "\n  ") . "\n";
            echo '  ' . $this->lang->line('operations_commande') . ' : ' . $operation->commande($contexte) . "\n";
            echo '  ' . $this->lang->line('operations_annulation') . ' : ' . $operation->annulation($contexte) . "\n";
            if ($operation->documentation()) {
                echo '  ' . $this->lang->line('operations_documentation') . ' : ' . $operation->documentation() . "\n";
            }
        }
        exit(Operations_serveur::contient_securite($a_faire) ? 1 : 0);
    }
}
