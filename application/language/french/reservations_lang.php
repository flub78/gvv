<?php
/*
 * GVV French translation - Reservations
 */

// Timeline labels
$lang['reservations_timeline_desc'] = "Réservations";

// Form labels
$lang['reservations_form_aircraft'] = "Avion";
$lang['reservations_form_pilot'] = "Pilote";
$lang['reservations_form_instructor'] = "Instructeur";
$lang['reservations_form_instructor_optional'] = "(optionnel)";
$lang['reservations_form_start_time'] = "Heure de début";
$lang['reservations_form_end_time'] = "Heure de fin";
$lang['reservations_form_purpose'] = "Objet";
$lang['reservations_form_notes'] = "Notes";
$lang['reservations_form_status'] = "Type de réservation";

// Select options
$lang['reservations_select_aircraft'] = "-- Sélectionner un avion --";
$lang['reservations_select_pilot'] = "-- Sélectionner un pilote --";
$lang['reservations_select_instructor_none'] = "-- Aucun --";

// Status options
$lang['reservations_status_maintenance'] = "Maintenance";
$lang['reservations_status_unavailable'] = "Indisponible";
$lang['reservations_status_vol_local'] = "Vol local";
$lang['reservations_status_navigation'] = "Navigation";
$lang['reservations_status_vld'] = "VLD";
$lang['reservations_status_convoyage'] = "Convoyage";

// Modal titles
$lang['reservations_modal_new'] = "Nouvelle Réservation";
$lang['reservations_modal_edit'] = "Modifier Réservation";

// Buttons
$lang['reservations_btn_create'] = "Créer Réservation";
$lang['reservations_btn_save'] = "Enregistrer";
$lang['reservations_btn_cancel'] = "Annuler";
$lang['reservations_btn_delete'] = "Supprimer";

// Validation messages
$lang['reservations_error_no_aircraft'] = "Veuillez sélectionner un avion";
$lang['reservations_error_no_pilot'] = "Veuillez sélectionner un pilote";
$lang['reservations_error_unknown'] = "Erreur inconnue";
$lang['reservations_error_saving'] = "Erreur lors de la sauvegarde";
$lang['reservations_error_deleting'] = "Erreur lors de la suppression";
$lang['reservations_error_prefix'] = "Erreur";
$lang['reservations_error_invalid_datetime'] = "Date ou heure invalide";
$lang['reservations_error_end_before_start'] = "L'heure de fin doit être postérieure à l'heure de début";
$lang['reservations_drag_beyond_day'] = "Cette réservation dépasse la journée affichée : cliquez dessus pour modifier ses dates dans le formulaire.";
$lang['reservations_error_not_authorized'] = "Vous n'êtes pas autorisé à modifier cette réservation";
$lang['reservations_error_past_reservation'] = "Les réservations passées ne peuvent pas être modifiées ou supprimées";
$lang['reservations_error_no_cotisation'] = "Vous n'avez pas de cotisation valide pour cette année";
$lang['reservations_warning_no_cotisation'] = "Attention : %s n'a pas de cotisation pour %d. La réservation est enregistrée.";
$lang['reservations_no_recent_flight'] = "%s n'a pas volé depuis plus de %d jours dans cette section (dernier vol le %s).";
$lang['reservations_never_flown'] = "%s n'a aucun vol enregistré dans cette section.";
$lang['reservations_instructor_required'] = "Indiquez un instructeur dans la réservation.";
$lang['reservations_instructor_override'] = "Un instructeur est normalement exigé ; en tant qu'administrateur du club, vous pouvez enregistrer sans.";
$lang['reservations_instructor_overridden'] = "La réservation est enregistrée sans instructeur.";
$lang['reservations_error_insufficient_balance'] = "Solde insuffisant (%s). Solde minimum requis (2/3 du coût, plafonné à 2 h de vol par jour réservé) : %s";
$lang['reservations_error_pilot_is_instructor'] = "Le pilote et l'instructeur ne peuvent pas être la même personne";
$lang['reservations_error_server'] = "Erreur serveur inattendue";
$lang['reservations_confirm_delete'] = "Êtes-vous sûr de vouloir supprimer cette réservation ?";

// Success messages
$lang['reservations_success_saved'] = "Réservation enregistrée avec succès";
$lang['reservations_success_deleted'] = "Réservation supprimée avec succès";

// Conflict messages
$lang['reservations_conflict_aircraft_conflict'] = "Cet avion est déjà réservé pour ce créneau horaire";
$lang['reservations_conflict_pilot_conflict'] = "Ce pilote a déjà une réservation pour ce créneau horaire";
$lang['reservations_conflict_instructor_conflict'] = "Cet instructeur a déjà une réservation pour ce créneau horaire";

$lang['previous'] = "Précédent";
$lang['next'] = "Suivant";
$lang['month'] = "Mois";
$lang['week'] = "Semaine";
$lang['list'] = "Liste";
$lang['today'] = "Aujourd'hui";


/* End of file reservations_lang.php */
/* Location: ./application/language/french/reservations_lang.php */
