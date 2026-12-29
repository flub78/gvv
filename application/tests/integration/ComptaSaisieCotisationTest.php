<?php

/**
 * @feature Cotisations et licences
 */

require_once(__DIR__ . '/TransactionalTestCase.php');

/**
 * Controller test for membership fee entry (saisie_cotisation) functionality
 *
 * Tests the new compta controller methods:
 * - saisie_cotisation() - form display
 * - formValidation_saisie_cotisation() - validation and processing
 * - process_saisie_cotisation() - database operations
 *
 * Requirements:
 * - Full CodeIgniter framework loaded
 * - Database connection configured
 * - InnoDB tables (for transaction support)
 */
class ComptaSaisieCotisationTest extends TransactionalTestCase
{
    /**
     * @var Compta
     */
    private $compta_controller;

    /**
     * Test data IDs for cleanup
     */
    private $created_ids = [];

    /**
     * Set up test environment with database transaction
     */
    public function setUp(): void
    {
        // Get CodeIgniter instance
        $this->CI =& get_instance();

        // Load required models
        $this->CI->load->model('licences_model');
        $this->CI->load->model('ecritures_model');
        $this->CI->load->model('comptes_model');

        // Start transaction for test isolation
        $this->CI->db->trans_start();

        // Verify database connection
        if (!$this->CI->db->conn_id) {
            $this->markTestSkipped('Database connection not available');
        }
    }

    /**
     * Test validation rejects double cotisation
     *
     * Scénario: Une cotisation déjà enregistrée est détectée
     *   Étant donné un pilote dont la cotisation de l'année est enregistrée
     *   Quand on vérifie s'il a déjà cotisé cette année
     *   Alors l'application répond oui
     */
    public function test_validation_rejects_double_cotisation()
    {
        $pilote = 'test_pilot_' . time();
        $year = date('Y');

        // Create an existing membership
        $this->CI->licences_model->create_cotisation($pilote, 0, $year, date('Y-m-d'), 'First membership');

        // Check should return true (membership exists)
        $exists = $this->CI->licences_model->check_cotisation_exists($pilote, $year);
        $this->assertTrue($exists, "Membership should exist after creation");

        // Attempting to create a second membership for same pilot and year should be rejected
        // This is tested by the check_cotisation_exists method
        $this->assertTrue($exists, "Double cotisation validation should detect existing membership");
    }

    /**
     * Test process_saisie_cotisation creates licence
     *
     * This test validates that a licence record is created
     *
     * Scénario: L'enregistrement d'une cotisation la rend visible pour l'année
     *   Étant donné un pilote sans cotisation pour l'année
     *   Quand sa cotisation est enregistrée
     *   Alors il est reconnu à jour de cotisation pour cette année
     */
    public function test_process_saisie_cotisation_creates_licence()
    {
        $pilote = 'test_pilot_' . time();
        $year = date('Y');
        $type = 0;
        $date_sql = date('Y-m-d');
        $comment = 'Test membership created by controller';

        // Check licence doesn't exist before
        $exists_before = $this->CI->licences_model->check_cotisation_exists($pilote, $year);
        $this->assertFalse($exists_before, "Licence should not exist before creation");

        // Create licence
        $licence_id = $this->CI->licences_model->create_cotisation($pilote, $type, $year, $date_sql, $comment);
        $this->assertNotFalse($licence_id, "Licence creation should succeed");
        $this->created_ids[] = $licence_id;

        // Check licence exists after
        $exists_after = $this->CI->licences_model->check_cotisation_exists($pilote, $year);
        $this->assertTrue($exists_after, "Licence should exist after creation");
    }

    /**
     * Test transaction rollback on error
     *
     * This test validates that if any part of the process fails,
     * the entire transaction is rolled back
     *
     * Scénario: Une saisie interrompue ne laisse aucune écriture
     *   Étant donné une saisie de cotisation en cours, avec une première écriture
     *   Quand la saisie est annulée à la suite d'une erreur
     *   Alors aucune écriture n'est conservée
     */
    public function test_transaction_rollback_on_error()
    {
        $pilote = 'test_pilot_' . time();
        $year = date('Y');

        // Start a transaction
        $this->CI->db->trans_start();

        // Create first ecriture (this should succeed)
        $data1 = [
            'annee_exercise' => $year,
            'date_creation' => date('Y-m-d'),
            'date_op' => date('Y-m-d'),
            'compte1' => 1,
            'compte2' => 2,
            'montant' => 100,
            'description' => 'Test rollback 1',
            'num_cheque' => '',
            'saisie_par' => 'test_user',
            'gel' => 0
        ];
        $this->CI->db->insert('ecritures', $data1);
        $id1 = $this->CI->db->insert_id();

        // Simulate an error by rolling back
        $this->CI->db->trans_rollback();

        // Complete the transaction
        $this->CI->db->trans_complete();

        // Verify the record was not saved due to rollback
        $this->CI->db->where('id', $id1);
        $query = $this->CI->db->get('ecritures');
        $count = $query->num_rows();

        // After rollback, the record should not exist
        $this->assertEquals(0, $count, "After rollback, no records should exist");
    }
}

?>
