<!-- VIEW: application/views/comptes/resultatCategorie.php -->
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
 * Résultats par catégorie
 * 
 * @packages vues
 */

$this->load->library('DataTable');
$this->load->view('bs_header');
$this->load->view('bs_menu');
$this->load->view('bs_banner');
$this->load->library('ButtonView');
echo '<div id="body" class="body container-fluid">';

echo heading("Dépenses $annee_exercise par catégories", 2, "");
echo br();

$tab = nbs(6);
$table = array();
$table[0] = array("Catégorie",  "Code", "Compte", "Montant", "Total", "");

$current = "";
$full_total = 0;
$subtable = array();
foreach ($results as $row) {
    $annee_exercise = $row['annee_exercise'];
    $categorie = isset($row['categorie']) ? $row['categorie'] : '';
    $nom_compte1 = $row['nom_compte1'];
    $compte1 = $row['compte1'];
    $code1 = $row['code1'];
    $total = $row['total'];
    // echo "$annee_exercise $categorie $nom_compte1 $total" . br();
    if ($current != $categorie) {
        // nouvelle catégorie
        $table = array_merge($table, $subtable);
        $current = $categorie;
        $full_total = $total;
        $subtable = array(array(texte_html($categorie), '', '', '', euro($full_total), ''));
    } else {
        $full_total += $total;
    }
    
    $button = new ButtonView(array(
				'label' => 'Voir',
				'action' => 'balance',
				'controller' => 'comptes',
			    'param' => $code1));
    $subtable[] = array('', $code1, texte_html($nom_compte1),  euro($total), '',$button->image());
    $subtable[0][4] = euro($full_total);
    
}
$table = array_merge($table, $subtable);

$table = new DataTable(array(
	'title' => "",
	'values' => $table,
	'controller' => $controller,
	'class' => "sql_table fixed_datatable",
	'create' => '',
	'count' => '',
	'first' => '',
	'align' => array('left', 'right', 'left',  'right')
));

$table->display();

echo button_bar4(array(
    array('label' => "CSV", 'url' => "$controller/csv_resultat_categories"),
    array('label' => "Pdf", 'url' => "rapports/pdf_resultats_par_categories"),
));

echo '</div>';
?>
