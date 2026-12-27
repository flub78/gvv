<?php
/*
 * GVV Dutch translation - Reservations
 */

// Timeline labels
$lang['reservations_timeline_desc'] = "Beschikbaarheid van vliegtuigen per dag";

// Form labels
$lang['reservations_form_aircraft'] = "Vliegtuig";
$lang['reservations_form_pilot'] = "Piloot";
$lang['reservations_form_instructor'] = "Instructeur";
$lang['reservations_form_instructor_optional'] = "(optioneel)";
$lang['reservations_form_start_time'] = "Starttijd";
$lang['reservations_form_end_time'] = "Eindtijd";
$lang['reservations_form_purpose'] = "Doel";
$lang['reservations_form_notes'] = "Notities";
$lang['reservations_form_status'] = "Type reservering";

// Select options
$lang['reservations_select_aircraft'] = "-- Selecteer vliegtuig --";
$lang['reservations_select_pilot'] = "-- Selecteer piloot --";
$lang['reservations_select_instructor_none'] = "-- Geen --";

// Status options
$lang['reservations_status_maintenance'] = "Onderhoud";
$lang['reservations_status_unavailable'] = "Niet beschikbaar";
$lang['reservations_status_vol_local'] = "Lokale vlucht";
$lang['reservations_status_navigation'] = "Navigatie";
$lang['reservations_status_vld'] = "Langeafstandsvlucht";
$lang['reservations_status_convoyage'] = "Overbrengingsvlucht";

// Modal titles
$lang['reservations_modal_new'] = "Nieuwe Reservering";
$lang['reservations_modal_edit'] = "Reservering Bewerken";

// Buttons
$lang['reservations_btn_create'] = "Reservering Aanmaken";
$lang['reservations_btn_save'] = "Opslaan";
$lang['reservations_btn_cancel'] = "Annuleren";
$lang['reservations_btn_delete'] = "Verwijderen";

// Validation messages
$lang['reservations_error_no_aircraft'] = "Selecteer een vliegtuig";
$lang['reservations_error_no_pilot'] = "Selecteer een piloot";
$lang['reservations_error_unknown'] = "Onbekende fout";
$lang['reservations_error_saving'] = "Fout bij opslaan";
$lang['reservations_error_deleting'] = "Fout bij verwijderen";
$lang['reservations_error_prefix'] = "Fout";
$lang['reservations_error_invalid_datetime'] = "Ongeldige datum of tijd";
$lang['reservations_error_end_before_start'] = "Eindtijd moet na begintijd liggen";
$lang['reservations_drag_beyond_day'] = "Deze reservering loopt door buiten de getoonde dag: klik erop om de data in het formulier te wijzigen.";
$lang['reservations_error_not_authorized'] = "U bent niet bevoegd om deze reservering te wijzigen";
$lang['reservations_error_past_reservation'] = "Verouderde reserveringen kunnen niet worden gewijzigd of verwijderd";
$lang['reservations_error_no_cotisation'] = "U heeft geen geldige lidmaatschapsbijdrage voor dit jaar";
$lang['reservations_warning_no_cotisation'] = "Let op: %s heeft geen contributie voor %d. De reservering is opgeslagen.";
$lang['reservations_no_recent_flight'] = "%s heeft meer dan %d dagen niet gevlogen in deze sectie (laatste vlucht op %s).";
$lang['reservations_never_flown'] = "%s heeft geen geregistreerde vlucht in deze sectie.";
$lang['reservations_instructor_required'] = "Kies een instructeur voor de reservering.";
$lang['reservations_instructor_override'] = "Een instructeur is normaal verplicht; als clubbeheerder kunt u zonder instructeur opslaan.";
$lang['reservations_instructor_overridden'] = "De reservering is zonder instructeur opgeslagen.";
$lang['reservations_error_insufficient_balance'] = "Onvoldoende saldo (%s). Minimaal vereist saldo (2/3 van de kosten, max. 2 vlieguren per gereserveerde dag): %s";
$lang['reservations_error_pilot_is_instructor'] = "De piloot en instructeur kunnen niet dezelfde persoon zijn";
$lang['reservations_error_server'] = "Onverwachte serverfout";
$lang['reservations_confirm_delete'] = "Weet u zeker dat u deze reservering wilt verwijderen?";

// Success messages
$lang['reservations_success_saved'] = "Reservering succesvol opgeslagen";
$lang['reservations_success_deleted'] = "Reservering succesvol verwijderd";

// Conflict messages
$lang['reservations_conflict_aircraft_conflict'] = "Dit vliegtuig is al gereserveerd voor dit tijdvak";
$lang['reservations_conflict_pilot_conflict'] = "Deze piloot heeft al een reservering voor dit tijdvak";
$lang['reservations_conflict_instructor_conflict'] = "Deze instructeur heeft al een reservering voor dit tijdvak";

$lang['previous'] = "Vorige";
$lang['next'] = "Volgende";
$lang['month'] = "Maand";
$lang['week'] = "Week";
$lang['list'] = "Lijst";
$lang['today'] = "Vandaag";


/* End of file reservations_lang.php */
/* Location: ./application/language/dutch/reservations_lang.php */
