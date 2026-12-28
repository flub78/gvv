<!-- VIEW: application/views/vols_decouverte/bs_tableView.php -->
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
 * Vue table pour les vols de découverte avec filtres
 * 
 * @package vues
 */

$this->load->view('bs_header');
$this->load->view('bs_menu');
$this->load->view('bs_banner');

$this->lang->load('vols_decouverte');
$this->lang->load('briefing_passager');

echo '<div id="body" class="body container-fluid">';

echo heading("gvv_vols_decouverte_title", 3);
echo form_hidden('controller_url', controller_url($controller), '"id"="controller_url"');

// Display flash message if exists
if ($this->session->flashdata('message')) {
    echo $this->session->flashdata('message');
}

// Display filter error if exists
if (isset($filter_error)) {
    echo '<div class="alert alert-danger">' . $filter_error . '</div>';
}

// Statistiques par section
if (!empty($vd_stats_per_section)) {
    $total_sold = array_sum(array_column($vd_stats_per_section, 'sold_this_year'));
    $total_done = array_sum(array_column($vd_stats_per_section, 'done_this_year'));
    $total_todo = array_sum(array_column($vd_stats_per_section, 'todo_valid'));
    $multi      = count($vd_stats_per_section) > 1;
    $year       = isset($year) ? $year : date('Y');

    echo '<div class="card mb-3 border-primary">';
    echo '<div class="card-header bg-primary text-white py-2">Vols de découverte vendus à effectuer</div>';
    echo '<div class="card-body py-2">';
    echo '<table class="table table-sm table-borderless mb-0">';
    echo '<thead><tr>'
        . '<th></th>'
        . '<th class="text-center">Vendus en ' . (int)$year . '</th>'
        . '<th class="text-center">Effectués en ' . (int)$year . '</th>'
        . '<th class="text-center">À effectuer (valides)</th>'
        . '</tr></thead><tbody>';
    foreach ($vd_stats_per_section as $row) {
        if ((int)$row['sold_this_year'] === 0 && (int)$row['done_this_year'] === 0 && (int)$row['todo_valid'] === 0) {
            continue;
        }
        echo '<tr>'
            . '<td class="fw-semibold">' . htmlspecialchars($row['nom']) . '</td>'
            . '<td class="text-center"><span class="badge bg-primary">' . (int)$row['sold_this_year'] . '</span></td>'
            . '<td class="text-center"><span class="badge bg-success">'  . (int)$row['done_this_year'] . '</span></td>'
            . '<td class="text-center"><span class="badge bg-warning text-dark">' . (int)$row['todo_valid'] . '</span></td>'
            . '</tr>';
    }
    if ($multi) {
        echo '<tr class="border-top fw-semibold">'
            . '<td>Total</td>'
            . '<td class="text-center"><span class="badge bg-primary">'          . $total_sold . '</span></td>'
            . '<td class="text-center"><span class="badge bg-success">'           . $total_done . '</span></td>'
            . '<td class="text-center"><span class="badge bg-warning text-dark">' . $total_todo . '</span></td>'
            . '</tr>';
    }
    echo '</tbody></table>';
    echo '</div>';
    echo '</div>';
}

// Year selector
echo '<div class="mb-3">';
if (isset($year_selector) && isset($year) && isset($controller)) {
    echo year_selector($controller, $year, $year_selector);
}
echo '</div>';

?>

<?php
// Create button above the filter
if ($has_modification_rights) {
    $btn_bar = '<div class="d-flex gap-2 mb-3">';
    $btn_bar .= '<a href="' . site_url('vols_decouverte/create') . '" class="btn btn-sm btn-success">'
        . '<i class="fas fa-plus" aria-hidden="true"></i> '
        . $this->lang->line('gvv_button_create')
        . '</a>';

    $btn_bar .= '</div>';
    echo $btn_bar;
}
?>

<!-- Filtre -->
<?php
$types = array();
foreach (array('done', 'todo', 'cancelled', 'expired') as $type) {
    $types[$type] = $this->lang->line('gvv_vols_decouverte_filter_' . $type);
}
echo filtre_carte_debut('vols_decouverte', 'vols_decouverte/filter');
echo filtre_date('startDate', $this->lang->line('gvv_vd_filter_vendu_du'), $startDate);
echo filtre_date('endDate', $this->lang->line('gvv_filtre_au'), $endDate);
echo filtre_choix('filter_type', $this->lang->line('gvv_vd_filter_etat'), $types, $filter_type);
echo filtre_carte_fin();

$is_pilot_only = !$has_modification_rights && (isset($has_pilot_rights) && $has_pilot_rights);
$show_briefing = has_briefing_admin_role();
if ($has_modification_rights) {
    $table_actions = array('edit', 'delete', 'print_vd', 'email_vd', 'action');
    if ($show_briefing) $table_actions[] = 'briefing_vd';
} elseif ($is_pilot_only) {
    $table_actions = array('print_vd', 'email_vd', 'action');
    if ($show_briefing) $table_actions[] = 'briefing_vd';
} else {
    $table_actions = array();
}
$attrs = array(
    'controller' => $controller,
    'actions' => $table_actions,
    'fields' => array('id', 'validite', 'product', 'beneficiaire', 'urgence', 'date_vol',  'pilote', 'airplane_immat', 'cancelled', 'paiement', 'participation'),
    'mode' => ($has_modification_rights || $is_pilot_only) ? "rw" : "ro",
    'class' => "datatable table table-striped"
);

echo $this->gvvmetadata->table("vue_vols_decouverte", $attrs, "");


if ($has_modification_rights) {
    $bar = array(
        array('label' => "CSV", 'url' => "$controller/export/csv"),
        array('label' => "Xlsx", 'url' => "$controller/export/xlsx"),
        array('label' => "Pdf",   'url' => "$controller/export/pdf", 'target' => '_blank'),
    );
    echo button_bar4($bar);
}

echo '</div>';

?>

<script>
function new_year() {
    var year = document.getElementById('year_selector').value;
    var url = document.querySelector('input[name="controller_url"]').value + '/page/' + year;
    window.location.href = url;
}
</script>
