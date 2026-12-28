<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

$CI = &get_instance();
$CI->load->model('common_model');

/**
 * Reservations Model
 *
 * Handles aircraft reservations for the booking calendar.
 * Queries and manages reservation data for FullCalendar display.
 *
 * @author Frédéric Peignot
 */
class Reservations_model extends Common_Model {

    /** Jours sans vol au-delà desquels un instructeur est exigé, par défaut */
    const RECENT_FLIGHT_DAYS = 120;
    public $table = 'reservations';
    protected $primary_key = 'id';

    /** Component notified for member reminders (see reminder()) */
    private $reminder = null;

    /** Google Calendar synchronisation queue (see agenda_queue()) */
    private $agenda_queue = null;

    function __construct() {
        parent::__construct();
    }

    /**
     * Get events for FullCalendar display
     *
     * Returns reservations formatted for FullCalendar v6 as JSON-compatible array.
     * Returns every reservation that overlaps the range, even when it starts
     * before or ends after it; filters by section if user has section restriction.
     *
     * @param string $start_date Range start: YYYY-MM-DD or ISO 8601 (as sent by FullCalendar)
     * @param string $end_date Range end (exclusive when ISO 8601): YYYY-MM-DD or ISO 8601
     * @return array Array of events formatted for FullCalendar
     */
    public function get_calendar_events($start_date = null, $end_date = null) {
        $this->db->select(
            'r.id, r.aircraft_id, r.pilot_member_id, r.start_datetime, r.end_datetime, ' .
            'r.pilot_member_id, r.instructor_member_id, r.purpose, r.status, ' .
            'r.notes, m.macmodele, m.macimmat, ma.mprenom, ma.mnom, ' .
            'mi.mprenom as instructor_prenom, mi.mnom as instructor_nom'
        )
            ->from('reservations r')
            ->join('machinesa m', 'r.aircraft_id = m.macimmat', 'left')
            ->join('membres ma', 'r.pilot_member_id = ma.mlogin', 'left')
            ->join('membres mi', 'r.instructor_member_id = mi.mlogin', 'left')
            ->order_by('r.start_datetime', 'asc');

        // Every reservation that overlaps the displayed range, including the
        // long ones (several days, weeks or months) that start before it or
        // end after it.
        $range_start = $this->_calendar_bound($start_date, '00:00:00');
        $range_end = $this->_calendar_bound($end_date, '23:59:59');
        if ($range_end) {
            $this->db->where('r.start_datetime <', $range_end);
        }
        if ($range_start) {
            $this->db->where('r.end_datetime >', $range_start);
        }

        // Filter by section if user has section restriction
        if ($this->section) {
            $this->db->where('r.section_id', $this->section_id);
        }

        $reservations = $this->db->get()->result_array();

        // Format for FullCalendar
        $events = array();
        foreach ($reservations as $reservation) {
            $pilot_name = trim($reservation['mprenom'] . ' ' . $reservation['mnom']);
            $instructor_name = '';
            if (!empty($reservation['instructor_member_id'])) {
                $instructor_name = trim($reservation['instructor_prenom'] . ' ' . $reservation['instructor_nom']);
            }

            // Use unified title format: "HH:MM-HH:MM IMMAT Pilot + Instructor"
            // For maintenance/unavailable, show status instead of pilot
            $title = $this->format_reservation_title(
                $reservation['start_datetime'],
                $reservation['end_datetime'],
                $reservation['macimmat'],
                $pilot_name,
                $instructor_name,
                $reservation['status'],
                $reservation['notes'] ?: ''
            );

            $event = array(
                'id' => $reservation['id'],
                'title' => $title,
                'start' => str_replace(' ', 'T', $reservation['start_datetime']),
                'end' => str_replace(' ', 'T', $reservation['end_datetime']),
                'backgroundColor' => $this->get_status_color($reservation['status']),
                'borderColor' => $this->get_status_color($reservation['status']),
                'extendedProps' => array(
                    'aircraft' => $reservation['aircraft_id'],
                    'aircraft_id' => $reservation['aircraft_id'],
                    'aircraft_model' => $reservation['macmodele'],
                    'pilot' => $pilot_name,
                    'pilot_member_id' => $reservation['pilot_member_id'],
                    'instructor' => $reservation['instructor_member_id'] ?: '',
                    'instructor_member_id' => $reservation['instructor_member_id'],
                    'instructor_name' => $instructor_name,
                    'purpose' => $reservation['purpose'] ?: '',
                    'status' => $reservation['status'],
                    'notes' => $reservation['notes'] ?: ''
                )
            );

            $events[] = $event;
        }

        gvv_debug("sql: " . $this->db->last_query());
        return $events;
    }

    /**
     * Bound of a calendar range as a local datetime (Y-m-d H:i:s).
     *
     * FullCalendar sends ISO 8601 with a time zone (2026-12-01T00:00:00+01:00);
     * a bare date (Y-m-d) gets the given time.
     *
     * @return string|null NULL when the bound is missing or unreadable
     */
    private function _calendar_bound($value, $time_for_bare_date) {
        if (empty($value)) {
            return null;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return $value . ' ' . $time_for_bare_date;
        }
        $timestamp = strtotime($value);
        return $timestamp === false ? null : date('Y-m-d H:i:s', $timestamp);
    }

    /**
     * Get a single reservation by ID
     *
     * @param int $reservation_id The reservation ID
     * @return array Reservation data or empty array if not found
     */
    public function get_reservation($reservation_id) {
        $this->db->select(
            'r.*, m.macmodele, m.macmodele as aircraft_model, ' .
            'pilot.mprenom as pilot_prenom, pilot.mnom as pilot_nom, ' .
            'instr.mprenom as instructor_prenom, instr.mnom as instructor_nom'
        )
            ->from('reservations r')
            ->join('machinesa m', 'r.aircraft_id = m.macimmat', 'left')
            ->join('membres pilot', 'r.pilot_member_id = pilot.mlogin', 'left')
            ->join('membres instr', 'r.instructor_member_id = instr.mlogin', 'left')
            ->where('r.id', $reservation_id);

        if ($this->section) {
            $this->db->where('r.section_id', $this->section_id);
        }

        $result = $this->db->get()->row_array();
        gvv_debug("sql: " . $this->db->last_query());
        return $result ?: array();
    }

    /**
     * Check if aircraft is available for a time slot
     *
     * Returns true if the aircraft is not reserved during the requested period.
     *
     * @param string $aircraft_id Aircraft registration
     * @param string $start_datetime Start datetime (YYYY-MM-DD HH:MM:SS)
     * @param string $end_datetime End datetime (YYYY-MM-DD HH:MM:SS)
     * @param int $exclude_reservation_id Optional: reservation ID to exclude from conflict check
     * @return bool True if available, false if conflict
     */
    public function is_aircraft_available($aircraft_id, $start_datetime, $end_datetime, $exclude_reservation_id = null) {
        $this->db->select('COUNT(*) as conflict_count')
            ->from('reservations')
            ->where('aircraft_id', $aircraft_id)
            ->where('(start_datetime < ' . $this->db->escape($end_datetime)
                . ' AND end_datetime > ' . $this->db->escape($start_datetime) . ')');

        if ($exclude_reservation_id) {
            $this->db->where('id !=', $exclude_reservation_id);
        }

        $result = $this->db->get()->row_array();
        gvv_debug("sql: " . $this->db->last_query());
        return ($result['conflict_count'] == 0);
    }

    /**
     * Check if pilot is available for a time slot
     *
     * Returns true if the pilot does not have another reservation during the requested period.
     *
     * @param string $pilot_member_id Pilot member ID
     * @param string $start_datetime Start datetime (YYYY-MM-DD HH:MM:SS)
     * @param string $end_datetime End datetime (YYYY-MM-DD HH:MM:SS)
     * @param int $exclude_reservation_id Optional: reservation ID to exclude from conflict check
     * @return bool True if available, false if conflict
     */
    public function is_pilot_available($pilot_member_id, $start_datetime, $end_datetime, $exclude_reservation_id = null) {
        // If no pilot specified (maintenance/unavailable reservations), no conflict possible
        if (empty($pilot_member_id)) {
            return true;
        }

        $this->db->select('COUNT(*) as conflict_count')
            ->from('reservations')
            ->where('pilot_member_id', $pilot_member_id)
            ->where('(start_datetime < ' . $this->db->escape($end_datetime)
                . ' AND end_datetime > ' . $this->db->escape($start_datetime) . ')');

        if ($exclude_reservation_id) {
            $this->db->where('id !=', $exclude_reservation_id);
        }

        $result = $this->db->get()->row_array();
        gvv_debug("sql: " . $this->db->last_query());
        return ($result['conflict_count'] == 0);
    }

    /**
     * Check if instructor is available for a time slot
     *
     * Returns true if the instructor does not have another reservation during the requested period.
     *
     * @param string $instructor_member_id Instructor member ID
     * @param string $start_datetime Start datetime (YYYY-MM-DD HH:MM:SS)
     * @param string $end_datetime End datetime (YYYY-MM-DD HH:MM:SS)
     * @param int $exclude_reservation_id Optional: reservation ID to exclude from conflict check
     * @return bool True if available, false if conflict
     */
    public function is_instructor_available($instructor_member_id, $start_datetime, $end_datetime, $exclude_reservation_id = null) {
        // If no instructor specified, return true (no conflict)
        if (empty($instructor_member_id)) {
            return true;
        }

        $this->db->select('COUNT(*) as conflict_count')
            ->from('reservations')
            ->where('instructor_member_id', $instructor_member_id)
            ->where('(start_datetime < ' . $this->db->escape($end_datetime)
                . ' AND end_datetime > ' . $this->db->escape($start_datetime) . ')');

        if ($exclude_reservation_id) {
            $this->db->where('id !=', $exclude_reservation_id);
        }

        $result = $this->db->get()->row_array();
        gvv_debug("sql: " . $this->db->last_query());
        return ($result['conflict_count'] == 0);
    }

    /**
     * Check for all possible reservation conflicts
     *
     * Validates that:
     * - Aircraft is not already reserved
     * - Pilot does not have another reservation
     * - Instructor (if specified) does not have another reservation
     *
     * @param string $aircraft_id Aircraft registration
     * @param string $pilot_member_id Pilot member ID
     * @param string $instructor_member_id Instructor member ID (can be null)
     * @param string $start_datetime Start datetime (YYYY-MM-DD HH:MM:SS)
     * @param string $end_datetime End datetime (YYYY-MM-DD HH:MM:SS)
     * @param int $exclude_reservation_id Optional: reservation ID to exclude from conflict check
     * @return array Array with 'valid' (bool) and 'conflicts' (array of conflict messages)
     */
    public function check_reservation_conflicts($aircraft_id, $pilot_member_id, $instructor_member_id, $start_datetime, $end_datetime, $exclude_reservation_id = null) {
        $conflicts = array();

        // Check aircraft availability
        if (!$this->is_aircraft_available($aircraft_id, $start_datetime, $end_datetime, $exclude_reservation_id)) {
            $conflicts[] = 'aircraft_conflict';
        }

        // Check pilot availability
        if (!$this->is_pilot_available($pilot_member_id, $start_datetime, $end_datetime, $exclude_reservation_id)) {
            $conflicts[] = 'pilot_conflict';
        }

        // Check instructor availability (if specified)
        if (!empty($instructor_member_id) && !$this->is_instructor_available($instructor_member_id, $start_datetime, $end_datetime, $exclude_reservation_id)) {
            $conflicts[] = 'instructor_conflict';
        }

        return array(
            'valid' => (count($conflicts) == 0),
            'conflicts' => $conflicts
        );
    }

    /**
     * Create a new reservation
     *
     * Single write point (with update/delete below): every change of the
     * reservations table goes through this model, which then notifies
     * the interested components (see notify_change()).
     *
     * @param array $data Reservation data
     * @return int Inserted reservation ID or 0 on failure
     */
    public function create_reservation($data) {
        // Ensure required fields
        if (!isset($data['aircraft_id']) || !isset($data['start_datetime']) || !isset($data['end_datetime'])) {
            gvv_error("Reservations_model::create_reservation - Missing required fields");
            return 0;
        }

        // Pilot is required for all flight types; optional only for maintenance and unavailable
        $all_statuses = self::get_statuses();
        $default_status = array_keys($all_statuses)[0];
        $status = isset($data['status']) ? $data['status'] : $default_status;
        $pilot_required = array_keys(array_filter($all_statuses, function($s) { return $s['requires_pilot']; }));
        if (in_array($status, $pilot_required) && (empty($data['pilot_member_id']) || !isset($data['pilot_member_id']))) {
            gvv_error("Reservations_model::create_reservation - pilot_member_id required for reservations");
            return 0;
        }

        // Set defaults
        if (!isset($data['section_id'])) {
            $data['section_id'] = $this->section_id;
        }
        if (!isset($data['status'])) {
            $data['status'] = $default_status;
        }

        $CI = &get_instance();
        if (!isset($data['created_by'])) {
            $data['created_by'] = $CI->dx_auth->get_username();
        }

        $new_id = (int) $this->create($data);
        if ($new_id > 0) {
            $this->notify_change($new_id, 'create', $data['created_by']);
        }
        return $new_id;
    }

    /**
     * Update an existing reservation
     *
     * @param int $reservation_id Reservation ID
     * @param array $data Updated data
     * @return bool True when the reservation exists and the update succeeded
     *              (an update that changes nothing is a success)
     */
    public function update_reservation($reservation_id, $data) {
        $reservation_id = (int) $reservation_id;
        if ($reservation_id <= 0) {
            return false;
        }
        $author = $this->current_username();
        $data['updated_by'] = $author;

        $result = $this->update($this->primary_key, $data, $reservation_id);
        if (!$result) {
            return false;
        }
        if ($this->db->affected_rows() <= 0 && !$this->reservation_exists($reservation_id)) {
            return false;
        }

        $this->notify_change($reservation_id, 'update', $author);
        return true;
    }

    /**
     * Delete a reservation
     *
     * The cancel notification is sent before the deletion because the
     * notified components need to read the reservation.
     *
     * @param int $reservation_id Reservation ID to delete
     * @return bool True on success, false on failure
     */
    public function delete_reservation($reservation_id) {
        $reservation_id = (int) $reservation_id;
        if (!$this->reservation_exists($reservation_id)) {
            return false;
        }

        $this->notify_change($reservation_id, 'cancel', $this->current_username());

        $where = array($this->primary_key => $reservation_id);
        $this->delete($where);
        return ($this->db->affected_rows() > 0);
    }

    /**
     * Replace a member login by another one as pilot and as instructor
     * (member merge and login rename). Runs inside the caller's transaction:
     * the caller must call notify_reassigned() with the returned ids once its
     * transaction has been committed.
     *
     * @param string $old_login
     * @param string $new_login
     * @return array ids of the reservations that changed
     */
    public function reassign_member($old_login, $new_login) {
        $login = $this->db->escape($old_login);
        $rows = $this->db->select('id')
            ->from($this->table)
            ->where("(pilot_member_id = $login OR instructor_member_id = $login)", NULL, FALSE)
            ->get();
        $ids = array();
        if ($rows !== FALSE) {
            foreach ($rows->result_array() as $row) {
                $ids[] = (int) $row['id'];
            }
        }
        if (empty($ids)) {
            return array();
        }

        foreach (array('pilot_member_id', 'instructor_member_id') as $column) {
            $this->db->where($column, $old_login)
                ->update($this->table, array($column => $new_login));
        }
        return $ids;
    }

    /**
     * Notify a change of pilot or instructor made by reassign_member().
     *
     * Member reminders are not sent: the people of the reservation are the
     * same, only their identifier changed.
     *
     * @param array  $reservation_ids
     * @param string $author login of the user who did the merge or rename
     */
    public function notify_reassigned($reservation_ids, $author) {
        foreach ($reservation_ids as $id) {
            $this->notify_change((int) $id, 'update', $author, false);
        }
    }

    /**
     * Single notification point, called after each write of a reservation
     * (before it for a cancellation). A notification failure is logged and
     * never cancels the write.
     *
     * @param int    $reservation_id
     * @param string $event_type   'create' | 'update' | 'cancel'
     * @param string $author       login of the user who made the change
     * @param bool   $remind       FALSE to skip the member reminders
     */
    protected function notify_change($reservation_id, $event_type, $author, $remind = true) {
        if ($remind) {
            try {
                $this->reminder()->handle_event($reservation_id, $event_type, $author);
            } catch (Throwable $e) {
                gvv_error("Reservations_model: reminder $event_type event failed for reservation $reservation_id: " . $e->getMessage());
            }
        }

        // Google Calendar: the reservation is queued for reconciliation (SYNC-ERR-01:
        // a failure is logged and never cancels the write).
        try {
            $queue = $this->agenda_queue();
            if ($queue && !$queue->enqueue($reservation_id, $author)) {
                gvv_error("Reservations_model: reservation $reservation_id not queued for Google Calendar");
            }
        } catch (Throwable $e) {
            gvv_error("Reservations_model: reservation $reservation_id not queued for Google Calendar: " . $e->getMessage());
        }
    }

    /**
     * Google Calendar synchronisation queue. Can be replaced (tests).
     */
    public function set_agenda_queue($queue) {
        $this->agenda_queue = $queue;
    }

    /**
     * Queue to notify, or NULL when the club has not enabled the synchronisation.
     */
    private function agenda_queue() {
        if ($this->agenda_queue !== null) {
            return $this->agenda_queue;
        }
        $CI = &get_instance();
        $CI->load->config('program', FALSE, TRUE);
        if ($CI->config->item('agenda_google_sync') != TRUE) {
            return null;
        }
        $CI->load->model('agenda_google_file_model');
        return $CI->agenda_google_file_model;
    }

    /**
     * Component notified for member reminders. Can be replaced (tests).
     */
    public function set_reminder($reminder) {
        $this->reminder = $reminder;
    }

    private function reminder() {
        if ($this->reminder === null) {
            $CI = &get_instance();
            $CI->load->library('Reservation_reminder');
            $this->reminder = $CI->reservation_reminder;
        }
        return $this->reminder;
    }

    private function reservation_exists($reservation_id) {
        return $this->db->where($this->primary_key, $reservation_id)
            ->count_all_results($this->table) > 0;
    }

    /**
     * Single source of truth for all reservation statuses and their properties.
     * Adding or removing a status only requires changing this method.
     */
    public static function get_statuses() {
        return array(
            'vol_local'   => array('requires_pilot' => true,  'admin_only' => false, 'color' => '#20C997'),
            'navigation'  => array('requires_pilot' => true,  'admin_only' => false, 'color' => '#0D6EFD'),
            'vld'         => array('requires_pilot' => true,  'admin_only' => false, 'color' => '#6F42C1'),
            'convoyage'   => array('requires_pilot' => true,  'admin_only' => false, 'color' => '#FFC107'),
            'maintenance' => array('requires_pilot' => false, 'admin_only' => true,  'color' => '#FD7E14'),
            'unavailable' => array('requires_pilot' => false, 'admin_only' => true,  'color' => '#DC3545'),
        );
    }

    private function get_status_color($status) {
        $statuses = self::get_statuses();
        return isset($statuses[$status]) ? $statuses[$status]['color'] : '#20C997';
    }

    /**
     * Dernier vol avion ou ULM (pilote ou instructeur) dans une section
     *
     * @param int         $section_id
     * @param array       $logins membres recherchés
     * @param string|null $since  ignore les vols antérieurs (Y-m-d)
     * @return array login => Y-m-d, sans les membres qui n'ont pas volé
     */
    public function last_flights($section_id, $logins, $since = null) {
        if (empty($logins)) {
            return array();
        }
        $where = 'club = ' . (int) $section_id;
        if ($since !== null) {
            $where .= ' AND vadate >= ' . $this->db->escape($since);
        }
        $in = implode(',', array_map(array($this->db, 'escape'), $logins));
        $rows = $this->db->query(
            "SELECT login, MAX(d) AS last FROM (
                SELECT vapilid AS login, vadate AS d FROM volsa WHERE $where
                UNION ALL
                SELECT vainst, vadate FROM volsa WHERE $where
                   AND vainst IS NOT NULL AND vainst <> ''
             ) v WHERE login IN ($in) GROUP BY login")->result_array();
        return array_column($rows, 'last', 'login');
    }

    /**
     * Absence de vol récent d'un pilote dans une section, selon le paramètre
     * reservation_vol_recent_jours (0 : pas de contrôle)
     *
     * @param string $login
     * @param int    $section_id
     * @return array|null null si le pilote a volé récemment ou sans contrôle,
     *         sinon 'days' (délai) et 'last' (dernier vol, null si aucun)
     */
    public function recent_flight_lapse($login, $section_id) {
        $days = $this->config->item('reservation_vol_recent_jours');
        $days = ($days === FALSE || $days === '') ? self::RECENT_FLIGHT_DAYS : (int) $days;
        if ($days <= 0) {
            return null;
        }
        $flights = $this->last_flights($section_id, array($login));
        $last = $flights ? reset($flights) : null;
        if ($last !== null && $last >= date('Y-m-d', strtotime("-$days days"))) {
            return null;
        }
        return array('days' => $days, 'last' => $last);
    }

    /**
     * Get list of aircraft for selection/filtering
     *
     * @return array Array of aircraft [aircraft_id => aircraft_model]
     */
    public function get_aircraft_list() {
        $this->db->select('macimmat, macmodele')
            ->from('machinesa')
            ->where('actif', 1)
            ->order_by('macimmat', 'asc');

        if ($this->section) {
            $this->db->where('club', $this->section_id);
        }

        $result = $this->db->get()->result_array();
        gvv_debug("sql: " . $this->db->last_query());

        $aircraft = array();
        foreach ($result as $row) {
            $aircraft[$row['macimmat']] = $row['macmodele'] . ' (' . $row['macimmat'] . ')';
        }
        return $aircraft;
    }

    /**
     * Get all reservations for a specific day organized by aircraft
     *
     * Returns reservations formatted for Timeline view with aircraft information.
     *
     * @param string $date Date in YYYY-MM-DD format
     * @return array Array of reservations with aircraft details
     */
    public function get_day_reservations($date) {
        $start_datetime = $date . ' 00:00:00';
        $end_datetime = $date . ' 23:59:59';

        $this->db->select(
            'r.id, r.aircraft_id, r.start_datetime, r.end_datetime, ' .
            'r.pilot_member_id, r.instructor_member_id, r.purpose, r.status, ' .
            'r.notes, r.section_id, ' .
            'm.macmodele, m.macimmat, ma.mprenom, ma.mnom, ' .
            'mi.mprenom as instructor_prenom, mi.mnom as instructor_nom'
        )
            ->from('reservations r')
            ->join('machinesa m', 'r.aircraft_id = m.macimmat', 'left')
            ->join('membres ma', 'r.pilot_member_id = ma.mlogin', 'left')
            ->join('membres mi', 'r.instructor_member_id = mi.mlogin', 'left')
            ->where('r.status !=', 'cancelled')
            ->where('r.start_datetime < ' . $this->db->escape($end_datetime)
                . ' AND r.end_datetime > ' . $this->db->escape($start_datetime), null, false)
            ->order_by('r.aircraft_id, r.start_datetime', 'asc');

        // Filter by section if user has section restriction
        if ($this->section) {
            $this->db->where('r.section_id', $this->section_id);
        }

        $reservations = $this->db->get()->result_array();
        gvv_debug("sql: " . $this->db->last_query());

        // Format with computed fields
        $formatted = array();
        foreach ($reservations as $res) {
            $pilot_name = trim($res['mprenom'] . ' ' . $res['mnom']);
            $instructor_name = '';
            if (!empty($res['instructor_member_id'])) {
                $instructor_name = trim($res['instructor_prenom'] . ' ' . $res['instructor_nom']);
            }

            $formatted[] = array(
                'id' => $res['id'],
                'aircraft_id' => $res['aircraft_id'],
                'aircraft_immat' => $res['macimmat'],
                'aircraft_model' => $res['macmodele'],
                'start_datetime' => $res['start_datetime'],
                'end_datetime' => $res['end_datetime'],
                'pilot_member_id' => $res['pilot_member_id'],
                'pilot_name' => $pilot_name,
                'instructor_member_id' => $res['instructor_member_id'],
                'instructor_name' => $instructor_name,
                'purpose' => $res['purpose'],
                'status' => $res['status'],
                'notes' => $res['notes'],
                'section_id' => $res['section_id']
            );
        }

        return $formatted;
    }

    /**
     * Format reservation title for display
     *
     * @param string $start_datetime Start datetime (YYYY-MM-DD HH:MM:SS)
     * @param string $end_datetime End datetime (YYYY-MM-DD HH:MM:SS)
     * @param string $aircraft_immat Aircraft registration
     * @param string $pilot_name Pilot name
     * @param string $instructor_name Instructor name (optional)
     * @return string Formatted title: "HH:MM-HH:MM IMMAT Pilot + Instructor"
     */
    private function format_reservation_title($start_datetime, $end_datetime, $aircraft_immat, $pilot_name, $instructor_name = '', $status = '', $notes = '') {
        // Extract time from datetime
        $start_time = substr($start_datetime, 11, 5); // HH:MM
        $end_time = substr($end_datetime, 11, 5); // HH:MM

        // For maintenance and unavailable, show status instead of pilot
        if ($status === 'maintenance') {
            $title = $start_time . '-' . $end_time . ' ' . $aircraft_immat . ' Maintenance';
            if (!empty($notes)) $title .= ' - ' . $notes;
            return $title;
        } else if ($status === 'unavailable') {
            $title = $start_time . '-' . $end_time . ' ' . $aircraft_immat . ' Indisponible';
            if (!empty($notes)) $title .= ' - ' . $notes;
            return $title;
        }

        // For specific flight types, prefix the type name
        $type_labels = array(
            'vol_local'  => 'Vol local',
            'navigation' => 'Navigation',
            'vld'        => 'VLD',
            'convoyage'  => 'Convoyage',
        );
        $type_prefix = isset($type_labels[$status]) ? $type_labels[$status] . ' ' : '';

        // Build title: "HH:MM-HH:MM IMMAT [Type] Pilot"
        $title = $start_time . '-' . $end_time . ' ' . $aircraft_immat . ' ' . $type_prefix . $pilot_name;

        // Add instructor if present
        if (!empty($instructor_name)) {
            $title .= ' + ' . $instructor_name;
        }

        // Add notes if present
        if (!empty($notes)) {
            $title .= ' - ' . $notes;
        }

        return $title;
    }

    /**
     * Get timeline events for JSON API
     *
     * Returns events formatted for Timeline visualization.
     *
     * @param string $date Date in YYYY-MM-DD format
     * @return array Array of event objects with status colors
     */
    public function get_timeline_events($date) {
        $reservations = $this->get_day_reservations($date);
        $events = array();

        foreach ($reservations as $res) {
            $title = $this->format_reservation_title(
                $res['start_datetime'],
                $res['end_datetime'],
                $res['aircraft_immat'],
                $res['pilot_name'],
                $res['instructor_name'],
                $res['status'],
                $res['notes'] ?: ''
            );

            $event = array(
                'id' => $res['id'],
                'resourceId' => $res['aircraft_id'],
                'title' => $title,
                'start' => str_replace(' ', 'T', $res['start_datetime']),
                'end' => str_replace(' ', 'T', $res['end_datetime']),
                'status' => $res['status'],
                'extendedProps' => array(
                    'aircraft_id' => $res['aircraft_id'],
                    'aircraft_model' => $res['aircraft_model'],
                    'pilot_member_id' => $res['pilot_member_id'],
                    'pilot_name' => $res['pilot_name'],
                    'instructor_member_id' => $res['instructor_member_id'],
                    'instructor_name' => $res['instructor_name'],
                    'purpose' => $res['purpose'],
                    'status' => $res['status'],
                    'notes' => $res['notes']
                )
            );

            $events[] = $event;
        }

        return $events;
    }
}

/* End of file reservations_model.php */
/* Location: ./application/models/reservations_model.php */
