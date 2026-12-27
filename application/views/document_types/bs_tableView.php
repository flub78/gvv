<!-- VIEW: application/views/document_types/bs_tableView.php -->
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
 * Vue table pour les types de documents
 *
 * @package vues
 */

$this->load->view('bs_header');
$this->load->view('bs_menu');
$this->load->view('bs_banner');

$this->lang->load('document_types');

echo '<div id="body" class="body container-fluid">';

echo heading("document_types_title", 3);
echo form_hidden('controller_url', controller_url($controller), '"id"="controller_url"');

$attrs = array(
    'controller' => $controller,
    'actions' => array('edit', 'delete'),
    'fields' => array('code', 'name', 'section_name', 'scope', 'required', 'has_expiration', 'alert_days_before', 'alarm_enabled', 'active', 'display_order'),
    'mode' => ($has_modification_rights) ? "rw" : "ro",
    'class' => "datatable table table-striped"
);

?>
<?= filtre_carte_debut('document_types', site_url('document_types/page')) ?>
<?= filtre_choix('scope', $this->lang->line('document_types_scope'), $scope_selector, $filter_scope) ?>
<?= filtre_choix('section_id', $this->lang->line('document_types_section'), $section_selector, $filter_section_id) ?>
<?= filtre_carte_fin() ?>
<?php

// Create button above the table
echo '<div class="mb-3">'
    . '<a href="' . site_url('document_types/create') . '" class="btn btn-sm btn-success">'
    . '<i class="fas fa-plus" aria-hidden="true"></i> '
    . $this->lang->line('gvv_button_create')
    . '</a> '
    . '<a href="' . site_url('archived_documents/page') . '" class="btn btn-sm btn-outline-secondary ms-2">'
    . '<i class="fas fa-archive" aria-hidden="true"></i> '
    . $this->lang->line('document_types_manage_documents')
    . '</a>'
    . '</div>';

echo $this->gvvmetadata->table("vue_document_types", $attrs, "");

echo '</div>';
