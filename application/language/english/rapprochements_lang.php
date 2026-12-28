<?php
/*
 * GVV English translation
*/

# Bank reconciliation
# $this->lang->line("")

$lang['gvv_rapprochements_title'] = "Bank reconciliation";
$lang['gvv_rapprochements_ecritures_gvv'] = "GVV Entries";

$lang['gvv_rapprochements_explain'] = "Import a CSV file of bank statement to reconcile it with accounting operations. Bank statements are provided by banks in CSV format. You must first export the statement from the bank's website, then import it here. The CSV file format depends on the bank. Only Société Générale is supported for now.";

$lang['gvv_rapproche'] = "Reconcile";
$lang['gvv_delete_rapproche'] = "Delete reconciliations";

$lang['gvv_rapprochements_list_title'] = "Existing reconciliations";
$lang['gvv_rapprochements_select_all'] = "Select all";
$lang['gvv_rapprochements_deselect_all'] = "Deselect all";
$lang['gvv_rapprochements_delete_selected'] = "Delete selected";
$lang['gvv_rapprochements_confirm_delete'] = "Delete selected reconciliations?";
$lang['rapprochements_confirm_delete_ecriture'] = "Are you sure you want to delete the reconciliation for entry";
$lang['rapprochements_confirm_delete_item'] = "Are you sure you want to delete this reconciliation?";
$lang['gvv_rapprochements_col_date'] = "Date";
$lang['gvv_rapprochements_col_description'] = "Description";
$lang['gvv_rapprochements_col_montant'] = "Amount";
$lang['gvv_rapprochements_col_operation'] = "Bank operation";
$lang['gvv_rapprochements_no_results'] = "No reconciliation found for this period.";
$lang['gvv_rapprochements_drop_file'] = "Drag and drop your bank statement here";
$lang['gvv_rapprochements_or_click'] = "or click to select a file";

$lang['gvv_of_select'] = "Choose the statement to reconcile.";
$lang['gvv_rapprochements_title_operations'] = "Operations";

$lang['gvv_rapprochements_filtre_etat'] = "Reconciliation";
$lang['gvv_rapprochements_filtre_type'] = "Type of operation";
$lang['gvv_rapprochements_filtre_etats'] = array(
    'filter_matched' => "Reconciled",
    'filter_unmatched' => "Not reconciled",
    'filter_unmatched_1' => "Not reconciled, single suggestion",
    'filter_unmatched_choices' => "Not reconciled, several choices",
    'filter_unmatched_multi' => "Not reconciled, suggested combinations",
    'filter_unmatched_0' => "Not reconciled, no suggestion"
);
