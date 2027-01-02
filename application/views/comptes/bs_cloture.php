<!-- VIEW: application/views/comptes/bs_cloture.php -->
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
 * Formulaire de resultat
 *
 * @packages vues
 */

$this->load->library('DataTable');
$this->load->view('bs_header');
$this->load->view('bs_menu');
$this->load->view('bs_banner');
echo '<div id="body" class="body container-fluid">';

$title = $this->lang->line("gvv_comptes_title_cloture");
if ($section) {
    $title .= " section " . $section['nom'];
}
$title .= " $year";
echo heading($title, 2, "");

echo form_open(controller_url($controller) . "/cloture/" . VALIDATION, array (
    'name' => 'saisie'
));

// hidden controller url for java script access
echo form_hidden('controller_url', controller_url($controller), '"id"="controller_url"');

echo br();

echo render_flash($this->session);

if ($refus) {
    echo '<div class="alert alert-warning" id="cloture-impossible"><strong>'
        . texte_html($this->lang->line('gvv_cloture_impossible')) . '</strong>';
    foreach ($refus as $motif) {
        echo '<br>' . texte_html($motif->getMessage());
        if ($motif->raison === 'ecarts') {
            echo ' ' . anchor(controller_url('dbchecks/clotures'),
                texte_html($this->lang->line('gvv_controle_titre')));
        }
    }
    echo '</div>';
}
echo $this->lang->line("comptes_cloture_date_fin") . " = $date_fin" . br(); 
echo $this->lang->line("comptes_cloture_date_gel") . " = $date_gel" . br();
 
echo br();
echo heading($this->lang->line("comptes_cloture_title_result"), 4, "");
echo dropdown_field('capital', $capital, $capital_selector, "id='selector' ");
echo br(2);

echo heading($this->lang->line("comptes_cloture_title_previous"), 4, "");
$attrs = array(
		'align' => array('left', 'left', 'right', 'right'),
        'class' => ' table table-striped',
        'fields' => isset($a_integrer[0]) ? $a_integrer[0] : array(),
        'thead_class' => 'table-dark',
        'header_th_class' => 'text-light'
		);

echo br();
echo table_from_array(lignes_texte(array_slice($a_integrer, 1)), $attrs);

echo br();
echo heading($this->lang->line("comptes_cloture_title_charges_a_integrer"), 4, "");
$attrs['fields'] = isset($charges[0]) ? $charges[0] : array();
echo table_from_array(lignes_texte(array_slice($charges, 1)), $attrs);

echo br();
echo heading($this->lang->line("comptes_cloture_title_produits_a_integrer"), 4, "");
$attrs['fields'] = isset($produits[0]) ? $produits[0] : array();
echo table_from_array(lignes_texte(array_slice($produits, 1)), $attrs);

echo br();
// Après un refus corrigible (compte de fonds), la clôture reste possible
$bloquants = array_filter($refus, function ($motif) {
    return $motif->raison !== 'fonds';
});
if (!$bloquants) {
    $question = sprintf($this->lang->line('gvv_cloture_question'), $year);
    echo form_hidden('annee', $year);
    echo '<button type="submit" id="btn-cloturer" class="btn btn-danger"'
        . ' onclick="return confirm(' . js_str($question) . ');">'
        . texte_html(sprintf($this->lang->line('gvv_cloture_confirmer'),
            $year)) . '</button>';
}
echo form_close();

$bar = array(
    array('label' => "CSV", 'url' => "comptes/cloture_csv", 'role' => 'super-tresorier'),
    array('label' => "Pdf",   'url' => "comptes/cloture_pdf", 'role' => 'super-tresorier'),
);
echo button_bar4($bar);
echo '<p class="mt-3">' . anchor(controller_url('comptes/historique_clotures'),
    texte_html($this->lang->line('gvv_cloture_historique'))) . '</p>';

echo '</div>';
?>
<script type="text/javascript" src="<?php echo js_url('balance'); ?>"></script>