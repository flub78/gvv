<?php

use PHPUnit\Framework\TestCase;

/**
 * @feature Comptabilité
 *
 * Migration 201 : exercice des écritures importées d'OpenFlyers.
 *
 * Tout se passe dans une transaction annulée à la fin : ni les écritures du
 * test, ni la correction des écritures existantes ne restent en base.
 */
class ExerciceEcrituresOpenflyersMigrationTest extends TestCase
{
    private $db;
    private $migration;

    protected function setUp(): void
    {
        $this->db = get_instance()->db;
        if (!class_exists('CI_Migration')) {
            require_once BASEPATH . 'libraries/Migration.php';
        }
        require_once APPPATH
            . 'migrations/201_exercice_ecritures_openflyers.php';
        $this->migration = new Migration_Exercice_ecritures_openflyers();
        $this->db->query('START TRANSACTION');
    }

    protected function tearDown(): void
    {
        $this->db->query('ROLLBACK');
    }

    private function ecriture($exercice, $date_op)
    {
        $this->db->insert('ecritures', array(
            'annee_exercise' => $exercice, 'date_op' => $date_op,
            'date_creation' => '2026-01-06', 'compte1' => 1, 'compte2' => 2,
            'montant' => 123.45, 'description' => 'test migration 201',
            'saisie_par' => 'test', 'club' => 1,
        ));
        $id = $this->db->insert_id();
        $this->assertGreaterThan(0, $id);
        return $id;
    }

    private function lire($id)
    {
        return $this->db->where('id', $id)->get('ecritures')->row_array();
    }

    /**
     * Scénario: Une écriture importée retrouve son véritable exercice
     *   Étant donné une opération de décembre 2025 classée par erreur
     *     dans l'exercice 1970
     *   Quand les exercices erronés sont corrigés
     *   Alors l'écriture appartient à l'exercice 2025
     *   Et sa date, son montant et ses comptes sont inchangés
     */
    public function testExercice1970_RemplaceParAnneeOperation()
    {
        $id = $this->ecriture(1970, '2025-12-31');
        $attendu = $this->lire($id);
        $attendu['annee_exercise'] = '2025';

        $this->migration->up();

        $this->assertEquals($attendu, $this->lire($id));
    }

    /**
     * Scénario: Les autres écritures gardent leur exercice
     *   Étant donné une opération de décembre 2025 classée dans
     *     l'exercice 2026
     *   Quand les exercices erronés sont corrigés
     *   Alors cette écriture reste dans l'exercice 2026
     */
    public function testAutreExercice_Inchange()
    {
        $id = $this->ecriture(2026, '2025-12-31');
        $attendu = $this->lire($id);

        $this->migration->up();

        $this->assertEquals($attendu, $this->lire($id));
    }
}
