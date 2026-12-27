<!-- VIEW: application/views/tarifs/bs_tableView.php -->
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
 * Vue (table) pour les tarifs (historique de prix) d'un produit
 *
 * @package vues
 */
$this->load->view('bs_header');
$this->load->view('bs_menu');
$this->load->view('bs_banner');
$this->lang->load('tarifs');
?>
<div id="body" class="body container-fluid">
    <h3><?= $this->lang->line("gvv_tarifs_title_list") ?> — <?= html_escape($produit['description'] ?: $produit['reference']) ?></h3>

    <input type="hidden" name="controller_url" id="controller_url" value="<?= controller_url($controller) ?>" />

    <?= filtre_carte_debut($controller,
        controller_url($controller) . '/filterValidation',
        array('caches' => array('produit_id' => $produit_id))) ?>
        <div class="col-auto">
            <label for="filter_tarif_date" class="form-label form-label-sm"><?= $this->lang->line("gvv_tarifs_label_todate") ?></label>
            <input type="date" class="form-control form-control-sm" id="filter_tarif_date" name="filter_tarif_date"
                   value="<?= html_escape($filter_tarif_date) ?>">
        </div>
    <?= filtre_carte_fin() ?>

    <?php
    $tarifs = $filter_tarif_date
        ? sprintf($this->lang->line("gvv_tarifs_title_list_au"), date_db2ht($filter_tarif_date))
        : $this->lang->line("gvv_tarifs_title_list");

    $attrs = array(
        'controller' => $controller,
        'actions' => array('edit', 'delete'),
        'title' => $tarifs,
        'fields' => array('date', 'prix'),
        'first' => $premier,
        'mode' => ($has_modification_rights && $section) ? "rw" : "ro",
        'class' => "datatable table table-striped"
    );

    // Create button above the table
    if ($has_modification_rights) {
        echo '<div class="mb-3">'
            . '<a href="' . site_url('tarifs/create?produit_id=' . $produit_id) . '" class="btn btn-sm btn-success">'
            . '<i class="fas fa-plus" aria-hidden="true"></i> '
            . $this->lang->line('gvv_button_create')
            . '</a>'
            . '</div>';
    }
    echo $this->gvvmetadata->table("vue_tarifs", $attrs, "");

    echo '</div>';
