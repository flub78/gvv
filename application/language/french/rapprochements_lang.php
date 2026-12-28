<?php
/*
 * GVV French translation
*/

# OpenFLyers
# $this->lang->line("")

$lang['gvv_rapprochements_title'] = "Rapprochement bancaire";
$lang['gvv_rapprochements_ecritures_gvv'] = "Écritures GVV";

$lang['gvv_rapprochements_explain'] = "Importer un fichier CSV de relevé de compte bancaire pour le rapprocher avec les opérations comptables. Les relevés de compte sont fournis par les banques au format CSV. Il faut d'abord exporter le relevé depuis le site de la banque, puis l'importer ici. Le format du fichier CSV dépend de la banque. Seule la Société Générale est supportée pour l'instant.";

$lang['gvv_rapproche'] = "Rapprocher";
$lang['gvv_delete_rapproche'] = "Supprimer les rapprochements";

$lang['gvv_rapprochements_list_title'] = "Rapprochements existants";
$lang['gvv_rapprochements_select_all'] = "Tout sélectionner";
$lang['gvv_rapprochements_deselect_all'] = "Tout désélectionner";
$lang['gvv_rapprochements_delete_selected'] = "Supprimer la sélection";
$lang['gvv_rapprochements_confirm_delete'] = "Supprimer les rapprochements sélectionnés ?";
$lang['rapprochements_confirm_delete_ecriture'] = "Êtes-vous sûr de vouloir supprimer le rapprochement de l'écriture";
$lang['rapprochements_confirm_delete_item'] = "Êtes-vous sûr de vouloir supprimer ce rapprochement ?";
$lang['gvv_rapprochements_col_date'] = "Date";
$lang['gvv_rapprochements_col_description'] = "Description";
$lang['gvv_rapprochements_col_montant'] = "Montant";
$lang['gvv_rapprochements_col_operation'] = "Opération bancaire";
$lang['gvv_rapprochements_no_results'] = "Aucun rapprochement trouvé pour cette période.";
$lang['gvv_rapprochements_drop_file'] = "Glissez-déposez votre relevé bancaire ici";
$lang['gvv_rapprochements_or_click'] = "ou cliquez pour sélectionner un fichier";

$lang['gvv_of_select'] = "Choisissez le relevé à rapprocher.";
$lang['gvv_rapprochements_title_operations'] = "Opérations";

$lang['gvv_rapprochements_filtre_etat'] = "Rapprochement";
$lang['gvv_rapprochements_filtre_type'] = "Type d'opération";
$lang['gvv_rapprochements_filtre_etats'] = array(
    'filter_matched' => "Rapprochées",
    'filter_unmatched' => "Non rapprochées",
    'filter_unmatched_1' => "Non rapprochées, suggestion unique",
    'filter_unmatched_choices' => "Non rapprochées, plusieurs choix",
    'filter_unmatched_multi' => "Non rapprochées, combinaisons suggérées",
    'filter_unmatched_0' => "Non rapprochées, sans suggestion"
);
