<!-- VIEW: application/views/checks/bs_sections.php -->
<?php
// ----------------------------------------------------------------------------------------
//    GVV Gestion vol à voile
//    Copyright (C) 2011  Philippe Boissel & Frédéric Peignot
//
//    This program is free software: you can redistribute it and/or modify
//    it under the terms of the GNU General Public License as published by
//    the Free Software Foundation, either version 3 of the License, or
//    (at your option) any later version.
//
//    This program is distributed in the hope that it will be useful,
//    but WITHOUT ANY WARRANTY; without even the implied warranty of
//    MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
//    GNU General Public License for more details.
//
//    You should have received a copy of the GNU General Public License
//    along with this program.  If not, see <http://www.gnu.org/licenses/>.
// ----------------------------------------------------------------------------------------
$this->load->view('bs_header');
$this->load->view('bs_banner');
$this->load->view('bs_menu');

echo '<div id="body" class="body container-fluid">';
echo '<h3 class="text-center">Database checks</h3>';
echo render_flash($this->session);


echo p("Cette page effectue des vérifications sur la cohérence de la base de données. Elle vérifie qu'il n'y a pas d'écritures entre sections différentes.");


echo '<h4 class="text-center">Ecritures entre sections différentes</h4>';
echo form_open_multipart('dbchecks/delete_ecritures/sections');

echo table_from_array(lignes_texte($sections, array(0)), array(
    'fields' => array('', 'Compte', 'Date', 'Montant', 'Description', 'Référence', 'Club', 'Compte1', 'Codec1', 'Club1', 'Compte2', 'Codec2', 'Club2'),
    'align' => array('left', 'left', 'left', 'left', 'left', 'left', 'left'),
    'class' => 'datatable table'
));

echo br();

?>
<div class="actions mb-3">
    <button type="button" class="btn btn-primary" onclick="selectAll()">Sélectionnez tout</button>
    <button type="button" class="btn btn-primary" onclick="deselectAll()">Dé-sélectionnez tout</button>
</div>
<?php


echo form_input(array(
    'type' => 'submit',
    'name' => 'button',
    'value' => "Supprimer le selection",
    'class' => 'btn btn-danger mb-4'
));
echo form_close('</div>');
echo '</div">';

?>