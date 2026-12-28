<?php
/**
 * Carte de filtre commune aux pages des rapprochements bancaires
 *
 * Variables : celles de Rapprochements::donnees_filtre(), et
 *   $retour       page à réafficher, voir Rapprochements::filter()
 *   $champs       critères de la page, en plus de la période ; les autres
 *                 sont conservés sans être affichés
 *   $parametres   champs cachés propres à la page
 */
$autres = array_diff(array('filter_type', 'type_selector'), $champs);
$caches = array('retour' => $retour) + $parametres;
foreach ($autres as $critere) {
    $caches[$critere] = $$critere;
}
echo filtre_carte_debut('rapprochements', 'rapprochements/filter',
    array('caches' => $caches, 'sans_effet' => $autres));
echo filtre_date('startDate', $this->lang->line('gvv_filtre_du'), $startDate);
echo filtre_date('endDate', $this->lang->line('gvv_filtre_au'), $endDate);
if (in_array('filter_type', $champs)) {
    echo filtre_choix('filter_type',
        $this->lang->line('gvv_rapprochements_filtre_etat'),
        $this->lang->line('gvv_rapprochements_filtre_etats'), $filter_type);
}
if (in_array('type_selector', $champs)) {
    echo filtre_choix('type_selector',
        $this->lang->line('gvv_rapprochements_filtre_type'),
        $types_operation, $type_selector);
}
echo filtre_carte_fin();
