<!-- VIEW: application/views/tickets/bs_tableView.php -->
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
 * @package vues
 * 
 * Vue table des tickets (c'est la liste des achats / consomation par pilote).
 */

$this->load->view('bs_header');
$this->load->view('bs_menu');
$this->load->view('bs_banner');
$this->lang->load('tickets');
?>
<div id="body" class="body container-fluid">
    <h3><?= $this->lang->line("gvv_tickets_title_list") ?></h3>
    <input type="hidden" name="controller_url" id="controller_url" value="<?= controller_url($controller) ?>" />

    <?php
    echo render_flash($this->session);

    // Une date seule désigne ce jour ; avec la seconde, une période
    echo filtre_carte_debut('tickets', 'tickets/filterValidation',
        array('sans_effet' => $is_ca ? array() : array('filter_pilote')));
    echo filtre_date('filter_date', $this->lang->line('gvv_date'), $filter_date);
    echo filtre_date('date_end', $this->lang->line('gvv_until'), $date_end);
    if ($is_ca) {
        echo filtre_choix('filter_pilote', $this->lang->line('gvv_pilot'),
            $pilote_selector, $filter_pilote, TRUE);
    }
    echo filtre_carte_fin();

    if ($nom)
        echo $this->lang->line("gvv_tickets_label_account") . " =" . nbs() . texte_html($nom) . br();

    if (isset($solde_pilote))
        echo $this->lang->line("gvv_tickets_label_balance") . " =" . nbs() . texte_html($solde_pilote) . nbs() . "remorqués" . br(2);

    // Elements table
    $attrs = array(
        'controller' => $controller,
        'actions' => array('edit', 'delete'),
        'fields' => array('date', 'pilote', 'quantite', 'nom', 'description', 'vol'),
        'mode' => ($has_modification_rights) ? "rw" : "ro",
        'class' => "datatable table table-striped"
    );

    // Create button above the table (only for users with modification rights)
    if ($has_modification_rights) {
        echo '<div class="mb-3">'
            . '<a href="' . site_url('tickets/create') . '" class="btn btn-sm btn-success">'
            . '<i class="fas fa-plus" aria-hidden="true"></i> '
            . $this->lang->line('gvv_button_create')
            . '</a>'
            . '</div>';
    }

    echo $this->gvvmetadata->table("vue_tickets", $attrs, "");

    $bar = array(
        array('label' => "CSV", 'url' => "$controller/export/csv", 'role' => 'ca'),
        array('label' => "Xlsx", 'url' => "$controller/export/xlsx", 'role' => 'ca'),
        array('label' => "Pdf", 'url' => "$controller/export/pdf", 'role' => 'ca'),
    );
    echo filtre_exports(filtre_actif('tickets'), button_bar4($bar));

    if ($has_modification_rights) {
        echo br();
        echo p($this->lang->line("gvv_tickets_warning"));
    }
    echo '</div>';
