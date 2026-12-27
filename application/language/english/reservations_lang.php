<?php
/*
 * GVV English translation - Reservations
 */

// Timeline labels
$lang['reservations_timeline_desc'] = "Aircraft availability per day";

// Form labels
$lang['reservations_form_aircraft'] = "Aircraft";
$lang['reservations_form_pilot'] = "Pilot";
$lang['reservations_form_instructor'] = "Instructor";
$lang['reservations_form_instructor_optional'] = "(optional)";
$lang['reservations_form_start_time'] = "Start Time";
$lang['reservations_form_end_time'] = "End Time";
$lang['reservations_form_purpose'] = "Purpose";
$lang['reservations_form_notes'] = "Notes";
$lang['reservations_form_status'] = "Reservation type";

// Select options
$lang['reservations_select_aircraft'] = "-- Select Aircraft --";
$lang['reservations_select_pilot'] = "-- Select Pilot --";
$lang['reservations_select_instructor_none'] = "-- None --";

// Status options
$lang['reservations_status_maintenance'] = "Maintenance";
$lang['reservations_status_unavailable'] = "Unavailable";
$lang['reservations_status_vol_local'] = "Local flight";
$lang['reservations_status_navigation'] = "Navigation";
$lang['reservations_status_vld'] = "Long-distance flight";
$lang['reservations_status_convoyage'] = "Ferry flight";

// Modal titles
$lang['reservations_modal_new'] = "New Reservation";
$lang['reservations_modal_edit'] = "Edit Reservation";

// Buttons
$lang['reservations_btn_create'] = "Create Reservation";
$lang['reservations_btn_save'] = "Save";
$lang['reservations_btn_cancel'] = "Cancel";
$lang['reservations_btn_delete'] = "Delete";

// Validation messages
$lang['reservations_error_no_aircraft'] = "Please select an aircraft";
$lang['reservations_error_no_pilot'] = "Please select a pilot";
$lang['reservations_error_unknown'] = "Unknown error";
$lang['reservations_error_saving'] = "Error while saving";
$lang['reservations_error_deleting'] = "Error while deleting";
$lang['reservations_error_prefix'] = "Error";
$lang['reservations_error_invalid_datetime'] = "Invalid date or time";
$lang['reservations_error_end_before_start'] = "End time must be after start time";
$lang['reservations_drag_beyond_day'] = "This reservation extends beyond the displayed day: click on it to change its dates in the form.";
$lang['reservations_error_not_authorized'] = "You are not authorized to modify this reservation";
$lang['reservations_error_past_reservation'] = "Past reservations cannot be modified or deleted";
$lang['reservations_error_no_cotisation'] = "You do not have a valid membership subscription for this year";
$lang['reservations_warning_no_cotisation'] = "Warning: %s has no membership fee for %d. The booking is saved.";
$lang['reservations_no_recent_flight'] = "%s has not flown for more than %d days in this section (last flight on %s).";
$lang['reservations_never_flown'] = "%s has no recorded flight in this section.";
$lang['reservations_instructor_required'] = "Please select an instructor for the booking.";
$lang['reservations_instructor_override'] = "An instructor is normally required; as club administrator, you can save without one.";
$lang['reservations_instructor_overridden'] = "The booking is saved without an instructor.";
$lang['reservations_error_insufficient_balance'] = "Insufficient balance (%s). Minimum required balance (2/3 of cost, capped at 2 flight hours per reserved day): %s";
$lang['reservations_error_pilot_is_instructor'] = "The pilot and instructor cannot be the same person";
$lang['reservations_error_server'] = "Unexpected server error";
$lang['reservations_confirm_delete'] = "Are you sure you want to delete this reservation?";

// Success messages
$lang['reservations_success_saved'] = "Reservation saved successfully";
$lang['reservations_success_deleted'] = "Reservation deleted successfully";

// Conflict messages
$lang['reservations_conflict_aircraft_conflict'] = "This aircraft is already reserved for this time slot";
$lang['reservations_conflict_pilot_conflict'] = "This pilot already has a reservation for this time slot";
$lang['reservations_conflict_instructor_conflict'] = "This instructor already has a reservation for this time slot";

$lang['previous'] = "Previous";
$lang['next'] = "Next";
$lang['month'] = "Month";
$lang['week'] = "Week";
$lang['list'] = "List";
$lang['today'] = "Today";


/* End of file reservations_lang.php */
/* Location: ./application/language/english/reservations_lang.php */
