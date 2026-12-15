<?php

use PHPUnit\Framework\TestCase;

/**
 * Réservations et indisponibilités longues : plusieurs jours, plusieurs
 * semaines, jusqu'à trois mois. Elles doivent être enregistrées telles
 * quelles et apparaître sur chaque semaine, chaque mois et chaque jour
 * qu'elles couvrent, y compris quand elles débordent de la période affichée.
 *
 * Les réservations de test sont créées sur une période lointaine (dans deux
 * ans) et supprimées après chaque test, y compris en cas d'échec.
 *
 * @feature Réservations
 */
class ReservationsLongTest extends TestCase
{
    private $CI;
    private $model;
    private $aircraft_id;
    private $pilot_id;
    private $ids = array();

    /** Premier lundi de la période de test, dans deux ans */
    private $origine;

    protected function setUp(): void
    {
        $this->CI = &get_instance();
        $this->CI->load->database();
        $this->CI->load->model('reservations_model');
        $this->model = $this->CI->reservations_model;

        $aircraft = $this->CI->db->select('macimmat')->from('machinesa')->where('actif', 1)
            ->limit(1)->get()->row_array();
        $pilot = $this->CI->db->select('mlogin')->from('membres')->where('actif', 1)
            ->limit(1)->get()->row_array();
        if (empty($aircraft) || empty($pilot)) {
            $this->markTestSkipped('Aucun aéronef ou aucun membre actif');
        }
        $this->aircraft_id = $aircraft['macimmat'];
        $this->pilot_id = $pilot['mlogin'];

        $annee = (int) date('Y') + 2;
        $this->origine = new DateTime("monday next week $annee-01-07");
    }

    protected function tearDown(): void
    {
        foreach ($this->ids as $id) {
            $this->CI->db->delete('reservations', array('id' => $id));
        }
        $this->ids = array();
    }

    /** Date relative à l'origine, au format de la base */
    private function date($jours, $heure = '00:00:00')
    {
        $d = clone $this->origine;
        $d->modify("+$jours days");
        return $d->format('Y-m-d') . ' ' . $heure;
    }

    /** Réservation insérée directement en base (fixture d'affichage) */
    private function inserer($debut, $fin, $status = 'reservation')
    {
        $this->CI->db->insert('reservations', array(
            'aircraft_id' => $this->aircraft_id,
            'pilot_member_id' => $status === 'reservation' ? $this->pilot_id : null,
            'start_datetime' => $debut,
            'end_datetime' => $fin,
            'status' => $status,
            'notes' => 'ReservationsLongTest',
            'section_id' => (int) $this->CI->db->query('SELECT MIN(id) AS id FROM sections WHERE id <> 0')->row()->id,
            'created_by' => 'phpunit',
        ));
        $id = (int) $this->CI->db->insert_id();
        $this->ids[] = $id;
        return $id;
    }

    /** Identifiants des réservations affichées sur une période du calendrier */
    private function affichees($debut, $fin)
    {
        return array_map('intval', array_column($this->model->get_calendar_events($debut, $fin), 'id'));
    }

    /** Période telle que le calendrier la demande (ISO 8601 avec fuseau) */
    private function iso($date)
    {
        return (new DateTime($date))->format('Y-m-d\TH:i:sP');
    }

    /**
     * Scénario: Une indisponibilité de trois mois est enregistrée telle quelle
     *   Étant donné un aéronef
     *   Quand une indisponibilité de trois mois est créée pour lui
     *   Alors elle est enregistrée avec son début et sa fin exacts
     *   Et elle bloque l'aéronef au milieu de la période
     */
    public function testThreeMonthUnavailability_IsStoredAsIs()
    {
        $debut = $this->date(0, '08:00:00');
        $fin = $this->date(92, '18:00:00');
        $id = (int) $this->model->create_reservation(array(
            'aircraft_id' => $this->aircraft_id,
            'start_datetime' => $debut,
            'end_datetime' => $fin,
            'status' => 'unavailable',
            'notes' => 'ReservationsLongTest',
            'created_by' => 'phpunit',
        ));
        $this->assertGreaterThan(0, $id);
        $this->ids[] = $id;

        $enregistree = $this->CI->db->get_where('reservations', array('id' => $id))->row_array();
        $this->assertSame($debut, $enregistree['start_datetime']);
        $this->assertSame($fin, $enregistree['end_datetime']);
        $this->assertFalse($this->model->is_aircraft_available($this->aircraft_id,
            $this->date(45, '10:00:00'), $this->date(45, '11:00:00')));
    }

    /**
     * Scénario: Une réservation de plusieurs semaines apparaît sur chaque semaine qu'elle couvre
     *   Étant donné une réservation de trois semaines
     *   Quand on affiche la semaine où elle commence, une semaine au milieu, puis celle où elle finit
     *   Alors elle apparaît sur chacune de ces semaines
     *   Mais elle n'apparaît pas sur la semaine qui précède ni sur celle qui suit
     */
    public function testMultiWeekReservation_ShownOnEveryWeekItCovers()
    {
        $id = $this->inserer($this->date(3, '09:00:00'), $this->date(18, '17:00:00'));

        foreach (array(0, 7, 14) as $lundi) {
            $this->assertContains($id, $this->affichees($this->iso($this->date($lundi)), $this->iso($this->date($lundi + 7))),
                "semaine du jour $lundi");
        }
        $this->assertNotContains($id, $this->affichees($this->iso($this->date(-7)), $this->iso($this->date(0))));
        $this->assertNotContains($id, $this->affichees($this->iso($this->date(21)), $this->iso($this->date(28))));
    }

    /**
     * Scénario: Une indisponibilité de trois mois apparaît sur chaque mois qu'elle couvre
     *   Étant donné une indisponibilité de trois mois qui commence au milieu d'un mois
     *   Quand on affiche chacun des mois qu'elle touche
     *   Alors elle apparaît sur chacun d'eux, y compris le mois entièrement couvert
     */
    public function testThreeMonthUnavailability_ShownOnEveryMonth()
    {
        $debut = new DateTime($this->date(0));
        $id = $this->inserer($this->date(0, '08:00:00'), $this->date(92, '18:00:00'), 'unavailable');

        $mois = new DateTime($debut->format('Y-m-01'));
        for ($i = 0; $i < 4; $i++) {
            $suivant = (clone $mois)->modify('+1 month');
            $this->assertContains($id, $this->affichees($this->iso($mois->format('Y-m-d')), $this->iso($suivant->format('Y-m-d'))),
                'mois ' . $mois->format('Y-m'));
            $mois = $suivant;
        }
    }

    /**
     * Scénario: Une réservation de plusieurs jours apparaît sur chaque jour qu'elle couvre
     *   Étant donné une réservation du lundi midi au jeudi midi
     *   Quand on affiche le planning du mardi
     *   Alors elle y apparaît
     *   Mais elle n'apparaît pas sur le planning du vendredi
     */
    public function testMultiDayReservation_ShownOnEachDayOfTheTimeline()
    {
        $id = $this->inserer($this->date(0, '12:00:00'), $this->date(3, '12:00:00'));

        $this->assertContains($id, array_map('intval', array_column($this->model->get_timeline_events(substr($this->date(1), 0, 10)), 'id')));
        $this->assertNotContains($id, array_map('intval', array_column($this->model->get_timeline_events(substr($this->date(4), 0, 10)), 'id')));
    }
}
