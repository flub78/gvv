<?php

use PHPUnit\Framework\TestCase;

/**
 * Délai de vol récent exigé pour réserver sans instructeur
 *
 * @feature Réservations
 */
class ReservationsRecentFlightTest extends TestCase
{
    const PILOT = 'zzvolrecent';
    const PARAM = 'reservation_vol_recent_jours';
    const SECTION = 3;

    private $CI;
    private $model;
    private $config_backup;

    protected function setUp(): void
    {
        $this->CI = &get_instance();
        $this->CI->load->database();
        $this->CI->load->model('reservations_model');
        $this->model = $this->CI->reservations_model;
        $this->config_backup = $this->CI->config->item(self::PARAM);
        $this->deleteFlights();
    }

    protected function tearDown(): void
    {
        $this->CI->config->set_item(self::PARAM, $this->config_backup);
        $this->deleteFlights();
    }

    private function deleteFlights()
    {
        $this->CI->db->where('vapilid', self::PILOT)->or_where('vainst', self::PILOT)->delete('volsa');
    }

    private function fly($days_ago, $instructor = false)
    {
        $this->CI->db->insert('volsa', array(
            'vadate' => date('Y-m-d', strtotime("-$days_ago days")),
            'vapilid' => $instructor ? 'zzeleve' : self::PILOT,
            'vainst' => $instructor ? self::PILOT : null,
            'vamacid' => 'F-ZZRF', 'vacdeb' => 1, 'vacfin' => 2, 'vaduree' => 1,
            'vadc' => 0, 'vacategorie' => 0, 'vahdeb' => 10, 'vahfin' => 11,
            'club' => self::SECTION,
        ));
    }

    /**
     * Scénario: Le délai choisi par le club est appliqué
     *   Étant donné un pilote qui a volé il y a 100 jours
     *   Quand le club exige un vol dans les 90 derniers jours
     *   Alors ce pilote est considéré comme n'ayant pas volé récemment
     *   Mais il l'est de nouveau si le délai passe à 110 jours
     */
    public function testDelayIsConfigurable()
    {
        $this->fly(100);
        $this->CI->config->set_item(self::PARAM, 90);
        $this->assertSame(
            array('days' => 90, 'last' => date('Y-m-d', strtotime('-100 days'))),
            $this->model->recent_flight_lapse(self::PILOT, self::SECTION));

        $this->CI->config->set_item(self::PARAM, 110);
        $this->assertNull($this->model->recent_flight_lapse(self::PILOT, self::SECTION));
    }

    /**
     * Scénario: Un délai à zéro désactive le contrôle
     *   Étant donné un pilote qui n'a jamais volé dans la section
     *   Quand le club fixe le délai à zéro
     *   Alors aucun vol récent ne lui est demandé
     */
    public function testZeroDisablesTheCheck()
    {
        $this->CI->config->set_item(self::PARAM, 0);
        $this->assertNull($this->model->recent_flight_lapse(self::PILOT, self::SECTION));
    }

    /**
     * Scénario: Sans réglage du club, le délai est de 120 jours
     *   Étant donné un club qui n'a pas réglé le délai
     *   Quand un pilote n'a jamais volé dans la section
     *   Alors un vol dans les 120 derniers jours lui est demandé
     *   Et un vol comme instructeur il y a 120 jours suffit
     */
    public function testDefaultDelay()
    {
        $this->CI->config->set_item(self::PARAM, FALSE);
        $this->assertSame(array('days' => 120, 'last' => null),
            $this->model->recent_flight_lapse(self::PILOT, self::SECTION));

        $this->fly(120, true);
        $this->assertNull($this->model->recent_flight_lapse(self::PILOT, self::SECTION));
    }
}
