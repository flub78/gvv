<?php

/**
 * @feature Comptabilité
 */

require_once __DIR__ . '/../integration/TransactionalTestCase.php';

/**
 * MySQL Integration Test for Ecritures_model::solde_compte_gestion()
 *
 * This test uses a real MySQL database connection to test the solde_compte_gestion method.
 * It verifies that the method executes without errors and returns valid results.
 * Uses transactions to restore the database to its initial state after each test.
 *
 * Requirements:
 * - MySQL database connection (configured in integration_bootstrap.php)
 * - InnoDB tables (for transaction support)
 * - Database credentials set in integration_bootstrap.php
 * - Test database with comptes and ecritures tables populated
 *
 * Usage:
 * phpunit --bootstrap application/tests/integration_bootstrap.php --configuration phpunit_mysql.xml application/tests/mysql/EcrituresModelSoldeCompteGestionMySqlTest.php
 */
class EcrituresModelSoldeCompteGestionMySqlTest extends TransactionalTestCase {
    /**
     * @var Ecritures_model
     */
    private $ecritures_model;

    /**
     * IDs of created test records for cleanup
     */
    private $created_ids = [];

    /**
     * Set up test environment with database transaction
     */
    public function setUp(): void {
        parent::setUp(); // Initializes $this->CI and starts transaction

        // Load Ecritures_model
        $this->CI->load->model('ecritures_model');
        $this->ecritures_model = $this->CI->ecritures_model;

        // Verify database connection
        if (!$this->CI->db->conn_id) {
            $this->markTestSkipped('Database connection not available');
        }
    }

    /**
     * Clean up after each test - rollback transaction
     */
    public function tearDown(): void {
        // Reset created IDs array
        $this->created_ids = [];

        parent::tearDown(); // Forces _trans_depth = 0 and rolls back transaction
    }

    /**
     * Test solde_compte_gestion with basic parameters
     * Verifies the method executes without PHP errors and returns a numeric result
     */
    public function testSoldeCompteGestionBasicExecution() {
        // Define test parameters - to be customized by user with actual test data
        $date_op = '2024-12-31';  // Date limite
        $compte = null;           // Pas de compte spécifique
        $codec_min = '';          // Pas de codec minimum
        $codec_max = '';          // Pas de codec maximum
        $section_id = 0;          // Pas de section spécifique

        // Execute the method
        $result = $this->ecritures_model->solde_compte_gestion(
            $date_op,
            $compte,
            $codec_min,
            $codec_max,
            $section_id
        );

        // echo "\nsolde_compte_gestion result: " . var_export($result, true) . "\n";

        // Verify result equals 0.0
        $this->assertEquals(0.0, $result, 'solde_compte_gestion should return 0.0 for basic execution');

        // Verify result is numeric (float or int)
        $this->assertIsNumeric($result, 'solde_compte_gestion should return a numeric value');

        // Verify no PHP errors occurred (test completes successfully)
        $this->assertTrue(true, 'Method executed without PHP errors');
    }

    // -------------------------------------------------------------------
    // Données du test : sections, comptes et écritures de 2099 créés dans
    // la transaction, annulés à la fin. Aucune donnée du club n'est supposée.
    // -------------------------------------------------------------------

    private $s1;
    private $s2;
    private $charge;
    private $recette;
    private $charge_s2;

    /** Section créée par le test, comme le ferait un administrateur */
    private function section($nom) {
        $this->CI->db->insert('sections', array(
            'nom' => $nom . ' ' . uniqid(), 'acronyme' => 'TSG'));
        return (int) $this->CI->db->insert_id();
    }

    private function compte($nom, $codec, $section) {
        $this->CI->db->insert('comptes', array(
            'nom' => $nom, 'codec' => $codec, 'club' => $section, 'actif' => 1,
            'debit' => 0, 'credit' => 0, 'saisie_par' => 'phpunit'));
        return (int) $this->CI->db->insert_id();
    }

    private function ecriture($date, $debit, $credit, $montant, $section) {
        $this->CI->db->insert('ecritures', array(
            'annee_exercise' => (int) substr($date, 0, 4),
            'date_creation' => $date, 'date_op' => $date,
            'compte1' => $debit, 'compte2' => $credit, 'montant' => $montant,
            'description' => 'Test solde compte de gestion',
            'saisie_par' => 'phpunit', 'club' => $section));
    }

    /**
     * Section 1 : une charge (606) de 100 € dont 30 € remboursés, une
     * recette (707) de 200 € dont 50 € rendus, et une charge de 500 €
     * l'année précédente. Section 2 : une charge (606) de 40 €.
     */
    private function creer_donnees() {
        $this->s1 = $this->section('Test solde 1');
        $this->s2 = $this->section('Test solde 2');
        $this->charge = $this->compte('Charge test', '606', $this->s1);
        $this->recette = $this->compte('Recette test', '707', $this->s1);
        $banque = $this->compte('Banque test', '512', $this->s1);
        $this->charge_s2 = $this->compte('Charge test 2', '606', $this->s2);
        $banque_s2 = $this->compte('Banque test 2', '512', $this->s2);

        $this->ecriture('2098-12-15', $this->charge, $banque, 500, $this->s1);
        $this->ecriture('2099-02-01', $this->charge, $banque, 100, $this->s1);
        $this->ecriture('2099-03-01', $banque, $this->charge, 30, $this->s1);
        $this->ecriture('2099-04-01', $banque, $this->recette, 200, $this->s1);
        $this->ecriture('2099-05-01', $this->recette, $banque, 50, $this->s1);
        $this->ecriture('2099-06-01', $this->charge_s2, $banque_s2, 40, $this->s2);
    }

    /**
     * @feature Comptabilité
     * Scénario: Solde d'un compte de gestion depuis le début de l'exercice
     *   Étant donné un compte de charges débité de 100 € puis crédité de 30 €
     *   Et un compte de recettes crédité de 200 € puis débité de 50 €
     *   Et une charge de 500 € passée l'année précédente
     *   Quand on demande le solde de chaque compte en fin d'année
     *   Alors la charge vaut 70 € et la recette 150 €
     *   Et seules les écritures de l'année jusqu'à la date demandée comptent
     *   Mais le solde demandé pour une autre section que celle des écritures est nul
     */
    public function testSoldeCompteGestionWithCompte() {
        $this->creer_donnees();
        $m = $this->ecritures_model;

        $this->assertEqualsWithDelta(70.0,
            $m->solde_compte_gestion('2099-12-31', $this->charge, '', '', $this->s1),
            0.0001, 'Charge : débits moins crédits de l\'année');
        $this->assertEqualsWithDelta(100.0,
            $m->solde_compte_gestion('2099-02-15', $this->charge, '', '', $this->s1),
            0.0001, 'Seules les écritures jusqu\'à la date comptent');
        $this->assertEqualsWithDelta(150.0,
            $m->solde_compte_gestion('2099-12-31', $this->recette, '', '', $this->s1),
            0.0001, 'Recette : crédits moins débits de l\'année');
        $this->assertEqualsWithDelta(0.0,
            $m->solde_compte_gestion('2099-12-31', $this->charge, '', '', $this->s2),
            0.0001, 'Autre section que celle des écritures');
    }

    /**
     * @feature Comptabilité
     * Scénario: Solde d'un groupe de comptes de gestion par plage de codes
     *   Étant donné des charges et des recettes passées dans une section
     *   Quand on demande le solde des comptes de charges de la plage 606
     *   Alors on obtient le solde des seules charges de cette plage
     *   Et le solde des comptes de recettes de la plage 707 est celui des recettes
     */
    public function testSoldeCompteGestionWithCodecRange() {
        $this->creer_donnees();
        $m = $this->ecritures_model;

        $this->assertEqualsWithDelta(70.0,
            $m->solde_compte_gestion('2099-12-31', '', '606', '606', $this->s1),
            0.0001, 'Plage des charges');
        $this->assertEqualsWithDelta(150.0,
            $m->solde_compte_gestion('2099-12-31', '', '707', '707', $this->s1),
            0.0001, 'Plage des recettes');
    }

    /**
     * @feature Comptabilité
     * Scénario: Solde d'une plage de comptes pour une section ou pour toutes
     *   Étant donné une charge de 70 € dans une section et de 40 € dans une autre
     *   Quand on demande le solde des charges de la première section
     *   Alors il vaut 70 €
     *   Et pour toutes les sections il vaut 110 €
     */
    public function testSoldeCompteGestionWithSection() {
        $this->creer_donnees();
        $m = $this->ecritures_model;

        $this->assertEqualsWithDelta(70.0,
            $m->solde_compte_gestion('2099-12-31', '', '606', '606', $this->s1),
            0.0001, 'Une section');
        $this->assertEqualsWithDelta(110.0,
            $m->solde_compte_gestion('2099-12-31', '', '606', '606'),
            0.0001, 'Toutes les sections');
    }

    /**
     * Test solde_compte_gestion with invalid date format
     * Verifies error handling for malformed dates
     *
     * Scénario: Une date illisible donne un solde nul
     *   Étant donné une date dans un format inconnu
     *   Quand on demande le solde de gestion à cette date
     *   Alors le solde est nul, sans erreur
     */
    public function testSoldeCompteGestionWithInvalidDate() {
        $invalid_date = 'invalid-date';

        // Execute the method - should handle error gracefully
        $result = $this->ecritures_model->solde_compte_gestion(
            $invalid_date,
            '',
            '',
            '',
            0
        );

        // Method should return 0 for invalid date (as per implementation)
        $this->assertEquals(0, $result, 'Invalid date should return 0');
    }

    /**
     * Test solde_compte_gestion with empty database (no matching ecritures)
     * Verifies behavior when no data matches the criteria
     *
     * Scénario: Sans écriture correspondante, le solde de gestion est nul
     *   Étant donné une date pour laquelle aucun compte n'est désigné
     *   Quand on demande le solde de gestion
     *   Alors il est nul
     */
    public function testSoldeCompteGestionWithNoMatchingData() {
        // Use a future date where no ecritures should exist
        $future_date = '2099-12-31';

        // Execute the method
        $result = $this->ecritures_model->solde_compte_gestion(
            $future_date,
            '',
            '',
            '',
            0
        );

        // Should return 0 when no matching ecritures found
        $this->assertEquals(0, $result, 'No matching data should return 0');
    }

}
