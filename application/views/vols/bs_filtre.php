<?php
/**
 * Carte de filtre commune aux listes des vols avion et des vols planeur
 *
 * Variables : celles de la liste, et
 *   $critere_propre   champ du critère propre à la liste
 */
// Une date seule désigne ce jour ; avec la seconde, une période
echo filtre_carte_debut($controller, $controller . '/filterValidation');
echo filtre_date('filter_date', $this->lang->line('gvv_date'), $filter_date);
echo filtre_date('date_end', $this->lang->line('gvv_until'), $date_end);
echo filtre_choix('filter_pilote', $this->lang->line('gvv_pilot'),
    $pilote_selector, $filter_pilote, TRUE);
echo filtre_choix('filter_machine', $this->lang->line('gvv_machine'),
    $machine_selector, $filter_machine, TRUE);
echo filtre_choix('filter_aero', $this->lang->line('gvv_site'),
    $aero_selector, $filter_aero, TRUE);
echo filtre_choix('filter_dc', $this->lang->line('gvv_dual'),
    array('1' => $this->lang->line('authorization_yes')), $filter_dc);
echo filtre_choix('filter_25', $this->lang->line('gvv_age'),
    filtre_sans_zero($this->lang->line('gvv_age_select')), $filter_25);
echo filtre_choix('filter_vi', $this->lang->line('gvv_categories'),
    $categories, $filter_vi);
echo $critere_propre;
echo filtre_carte_fin(array('filter_date', 'date_end'));
