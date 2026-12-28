<!-- VIEW: application/views/pompes/bs_tableView.php -->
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
 * Vue liste des utilisations des pompes
 * 
 * @package vues
 */

$this->load->view('bs_header');
$this->load->view('bs_banner');
$this->load->view('bs_menu');

?>
<div id="body" class="body container-fluid">
    <h3>Utilisation de la pompe </h3>
    <?php
    echo render_flash($this->session);

    // Une date seule désigne ce jour ; avec la seconde, une période
    echo filtre_carte_debut('pompes', 'pompes/filterValidation',
        array('caches' => array('pnum' => $pnum)));
    echo filtre_date('filter_date', $this->lang->line('gvv_date'), $filter_date);
    echo filtre_date('date_end', $this->lang->line('gvv_until'), $date_end);
    echo filtre_choix('filter_pilote', $this->lang->line('authorization_user_filter'),
        $pilote_selector, $filter_pilote, TRUE);
    echo filtre_carte_fin();

    $totaux = $totaux['totaux'][0];

    $footer = array();
    $footer[] = array('', '', '', 'Total:', $totaux['total_qte'], $totaux['total_prix'], '', '', '');
    $attrs = array(
        'controller' => $controller,
        'actions' => array('edit', 'delete'),
        'mode' => ($has_modification_rights) ? "rw" : "ro",
        'footer' => $footer,
        'class' => 'table'
    );
    // Create button above the table
    echo '<div class="mb-3">'
        . '<a href="' . site_url('pompes/create') . '" class="btn btn-sm btn-success">'
        . '<i class="fas fa-plus" aria-hidden="true"></i> '
        . $this->lang->line('gvv_button_create')
        . '</a>'
        . '</div>';

    echo '<div class="table-responsive">';
    echo $this->gvvmetadata->table("vue_pompes", $attrs, "");
    echo '</div>';

    echo '</div>';

    ?>