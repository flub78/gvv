<?php

/**
 * @feature Réservations
 */

use PHPUnit\Framework\TestCase;

/**
 * Integration tests for Reservation_reminder_model
 *
 * Validates CRUD on reservation_reminder_log and the idempotency guarantee.
 * All tests run inside a transaction that is rolled back in tearDown.
 *
 * Relies on reservation id=51 (section_id=3, status='vld', future date) existing in the DB.
 * Member login '9992' (LACOFFRETTE) is used for preference tests.
 */
class ReservationReminderModelTest extends TestCase
{
    /** @var object CI instance */
    private $CI;
    /** @var Reservation_reminder_model */
    private $model;

    private $test_reservation_id = 51;
    private $test_member_login;  // membre créé par le test

    protected function setUp(): void
    {
        $this->CI = &get_instance();

        if (!class_exists('Common_Model')) {
            require_once APPPATH . 'models/common_model.php';
        }
        if (!class_exists('Reservation_reminder_model')) {
            require_once APPPATH . 'models/reservation_reminder_model.php';
        }

        $this->CI->db->trans_start();
        $this->model = new Reservation_reminder_model();

        // Membre créé par le test (annulé avec la transaction) : aucun
        // membre du club testé n'est supposé exister
        $this->test_member_login = 'trr_' . getmypid();
        $this->CI->db->insert('membres', array(
            'mlogin' => $this->test_member_login, 'mnom' => 'Rappel',
            'mprenom' => 'Membre', 'msexe' => 'M', 'actif' => 1,
            'ext' => 0, 'm25ans' => 0,
        ));
    }

    protected function tearDown(): void
    {
        $this->CI->db->trans_rollback();
    }

    // -------------------------------------------------------------------------
    // log_attempt / already_sent
    // -------------------------------------------------------------------------

    public function testLogAttemptInsertsRecord()
    {
        $key = 'test_key_' . uniqid();

        $id = $this->model->log_attempt(array(
            'idempotency_key' => $key,
            'reservation_id'  => $this->test_reservation_id,
            'trigger_source'  => 'cron',
            'action_type'     => 'scheduled_reminder',
            'status'          => 'success',
            'channel'         => 'email',
            'provider'        => 'smtp',
            'message_body'    => 'Test body',
        ));

        $this->assertNotFalse($id, 'log_attempt doit retourner un id après insertion');
        $this->assertGreaterThan(0, $id);
    }

    /**
     * Scénario: Un rappel jamais envoyé est reconnu comme tel
     *   Étant donné un rappel qui n'a pas encore été envoyé
     *   Quand on vérifie s'il l'a été
     *   Alors la réponse est non
     */
    public function testAlreadySentReturnsFalseForUnknownKey()
    {
        $this->assertFalse(
            $this->model->already_sent('nonexistent_key_' . uniqid()),
            'already_sent doit retourner FALSE pour une clé inconnue'
        );
    }

    /**
     * Scénario: Un rappel envoyé est mémorisé
     *   Étant donné un rappel envoyé avec succès
     *   Quand on vérifie s'il l'a été
     *   Alors la réponse est oui
     */
    public function testAlreadySentReturnsTrueAfterSuccessInsert()
    {
        $key = 'test_sent_' . uniqid();

        $this->model->log_attempt(array(
            'idempotency_key' => $key,
            'reservation_id'  => $this->test_reservation_id,
            'trigger_source'  => 'event_create',
            'action_type'     => 'event_notification',
            'status'          => 'success',
            'channel'         => 'email',
        ));

        $this->assertTrue(
            $this->model->already_sent($key),
            'already_sent doit retourner TRUE après un envoi success'
        );
    }

    /**
     * Scénario: Un rappel non parti ne compte pas comme envoyé
     *   Étant donné un rappel qui a été ignoré
     *   Quand on vérifie s'il a été envoyé
     *   Alors la réponse est non
     */
    public function testAlreadySentIgnoresSkippedStatus()
    {
        $key = 'test_skipped_' . uniqid();

        $this->model->log_attempt(array(
            'idempotency_key' => $key,
            'reservation_id'  => $this->test_reservation_id,
            'trigger_source'  => 'cron',
            'action_type'     => 'scheduled_reminder',
            'status'          => 'skipped',
        ));

        // skipped ne compte pas comme "déjà envoyé"
        $this->assertFalse(
            $this->model->already_sent($key),
            'already_sent doit retourner FALSE pour un statut skipped'
        );
    }

    /**
     * Scénario: Un même rappel n'est consigné qu'une fois
     *   Étant donné un rappel déjà consigné
     *   Quand on tente de le consigner à nouveau
     *   Alors il n'est pas ajouté une seconde fois
     */
    public function testUniqueConstraintOnIdempotencyKey()
    {
        $key = 'test_unique_' . uniqid();

        $data = array(
            'idempotency_key' => $key,
            'reservation_id'  => $this->test_reservation_id,
            'trigger_source'  => 'cron',
            'action_type'     => 'scheduled_reminder',
            'status'          => 'success',
        );

        $id1 = $this->model->log_attempt($data);
        $id2 = $this->model->log_attempt($data); // INSERT IGNORE → doit retourner false (0 rows)

        $this->assertNotFalse($id1, 'Premier insert doit réussir');
        $this->assertFalse($id2, 'Second insert avec même clé doit retourner false (INSERT IGNORE)');

        // Vérifier qu'une seule ligne existe
        $rows = $this->CI->db
            ->from('reservation_reminder_log')
            ->where('idempotency_key', $key)
            ->get()
            ->result_array();
        $this->assertCount(1, $rows, 'Une seule entrée doit exister pour la même clé');
    }

    // -------------------------------------------------------------------------
    // get_pending_reservations
    // -------------------------------------------------------------------------

    /**
     * Scénario: Une réservation de vol à venir donne lieu à un rappel
     *   Étant donné une réservation de vol dans deux heures
     *   Quand on recherche les rappels à envoyer
     *   Alors cette réservation est présente
     */
    public function testGetPendingReservationsReturnsActiveFutureReservations()
    {
        // Insérer une réservation de vol dans la section du test (section_id=1)
        $future = date('Y-m-d H:i:s', strtotime('+2 hours'));
        $this->CI->db->insert('reservations', array(
            'aircraft_id'     => 'F-GSRP',
            'start_datetime'  => $future,
            'end_datetime'    => date('Y-m-d H:i:s', strtotime('+3 hours')),
            'pilot_member_id' => $this->test_member_login,
            'status'          => 'vol_local',
            'section_id'      => 1,
            'created_by'      => 'test',
        ));
        $flight_id = $this->CI->db->insert_id();

        $rows = $this->model->get_pending_reservations(9999);

        $this->assertIsArray($rows);
        $ids = array_column($rows, 'id');
        $this->assertContains(
            (string) $flight_id,
            $ids,
            'La réservation de vol insérée doit apparaître dans les rappels en attente'
        );

        foreach ($rows as $row) {
            $this->assertArrayHasKey('id', $row);
            $this->assertArrayHasKey('start_datetime', $row);
            $this->assertNotContains($row['status'], array('maintenance', 'unavailable'));
        }
    }

    /**
     * Scénario: Une immobilisation pour maintenance ne donne pas lieu à un rappel
     *   Étant donné un appareil réservé pour maintenance dans deux heures
     *   Quand on recherche les rappels à envoyer
     *   Alors cette réservation n'est pas présente
     */
    public function testGetPendingReservationsExcludesNonFlightStatus()
    {
        // Les statuts maintenance et unavailable ne doivent pas déclencher de rappels
        $future = date('Y-m-d H:i:s', strtotime('+2 hours'));
        $this->CI->db->insert('reservations', array(
            'aircraft_id'    => 'F-GSRP',
            'start_datetime' => $future,
            'end_datetime'   => date('Y-m-d H:i:s', strtotime('+3 hours')),
            'status'         => 'maintenance',
            'section_id'     => 1,
            'created_by'     => 'test',
        ));
        $maintenance_id = $this->CI->db->insert_id();

        $rows = $this->model->get_pending_reservations(9999);
        $ids  = array_column($rows, 'id');

        $this->assertNotContains(
            (string) $maintenance_id,
            $ids,
            'Les réservations maintenance ne doivent pas déclencher de rappels'
        );
    }

    // -------------------------------------------------------------------------
    // get_log_for_reservation
    // -------------------------------------------------------------------------

    /**
     * Scénario: L'historique des rappels est propre à chaque réservation
     *   Étant donné une réservation ayant fait l'objet d'un rappel
     *   Quand on consulte son historique
     *   Alors tous les rappels présentés la concernent
     */
    public function testGetLogForReservationReturnsEntriesForThatReservation()
    {
        $key = 'test_log_res_' . uniqid();
        $this->model->log_attempt(array(
            'idempotency_key' => $key,
            'reservation_id'  => $this->test_reservation_id,
            'trigger_source'  => 'cron',
            'action_type'     => 'scheduled_reminder',
            'status'          => 'success',
        ));

        $logs = $this->model->get_log_for_reservation($this->test_reservation_id);
        $this->assertIsArray($logs);
        $this->assertGreaterThan(0, count($logs));

        foreach ($logs as $entry) {
            $this->assertEquals($this->test_reservation_id, $entry['reservation_id']);
        }
    }

    // -------------------------------------------------------------------------
    // Member preferences
    // -------------------------------------------------------------------------

    /**
     * Scénario: Par défaut, les rappels arrivent par courriel 24 heures avant
     *   Étant donné un membre qui n'a rien choisi
     *   Quand on consulte ses préférences de rappel
     *   Alors elles prévoient un courriel 24 heures avant le vol
     */
    public function testGetMemberPreferencesReturnsDefaults()
    {
        $prefs = $this->model->get_member_preferences('nonexistent_login_xyz');
        $this->assertEquals('email', $prefs['reminder_channel']);
        $this->assertEquals(24,      $prefs['reminder_period_hours']);
    }

    /**
     * Scénario: Un membre peut choisir ses rappels
     *   Étant donné un membre du club
     *   Quand il choisit le courriel et le SMS, 12 heures avant le vol
     *   Alors ses préférences sont conservées
     */
    public function testSaveAndReloadMemberPreferences()
    {
        $ok = $this->model->save_member_preferences($this->test_member_login, 'email+sms', 12);
        $this->assertTrue($ok, 'save_member_preferences doit retourner TRUE');

        $prefs = $this->model->get_member_preferences($this->test_member_login);
        $this->assertEquals('email+sms', $prefs['reminder_channel']);
        $this->assertEquals(12,          $prefs['reminder_period_hours']);
    }

    /**
     * Scénario: Un moyen de rappel inconnu est refusé
     *   Étant donné un membre du club
     *   Quand il demande un moyen de rappel qui n'est pas proposé
     *   Alors sa demande est refusée
     */
    public function testSavePreferencesRejectsInvalidChannel()
    {
        $ok = $this->model->save_member_preferences($this->test_member_login, 'telegram', 24);
        $this->assertFalse($ok, 'Un canal invalide doit être rejeté');
    }
}
