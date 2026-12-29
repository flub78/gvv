<?php

/**
 * @feature Relances
 */

use PHPUnit\Framework\TestCase;

/**
 * Integration tests for the Relances feature (Phase 1).
 *
 * Tests :
 *  - relances_model::get_debiteurs() returns only debtors (total < 0), sorted descending
 *  - Configuration keys relances.seuil_alarme and relances.seuil_critique exist after migration
 *
 * La page elle-même est vérifiée par RelancesPageTest (suite mysql).
 */
class RelancesTest extends TestCase
{
    /** @var CI_Controller */
    private $CI;

    public function setUp(): void
    {
        $this->CI =& get_instance();
        $this->CI->load->model('relances_model');
        $this->CI->load->model('configuration_model');
    }

    // ------------------------------------------------------------------
    // Model tests
    // ------------------------------------------------------------------

    public function testGetDebiteursCategoryStructure()
    {
        $result = $this->CI->relances_model->get_debiteurs();

        $this->assertArrayHasKey('sections', $result, 'Result must contain sections key');
        $this->assertArrayHasKey('rows', $result, 'Result must contain rows key');
        $this->assertIsArray($result['sections']);
        $this->assertIsArray($result['rows']);
    }

    /**
     * Scénario: Seuls les membres débiteurs sont à relancer
     *   Étant donné des comptes de membres créditeurs et débiteurs
     *   Quand on demande la liste des membres à relancer
     *   Alors tous ont un solde total négatif
     */
    public function testGetDebiteursOnlyNegativeBalances()
    {
        $result = $this->CI->relances_model->get_debiteurs();
        foreach ($result['rows'] as $row) {
            $this->assertLessThan(
                0,
                $row['total'],
                'get_debiteurs() must only return rows with total < 0 (debtors)'
            );
        }
    }

    /**
     * Scénario: Les plus gros débiteurs sont présentés en premier
     *   Étant donné plusieurs membres débiteurs
     *   Quand on demande la liste des membres à relancer
     *   Alors ils sont classés de la plus grosse dette à la plus petite
     */
    public function testGetDebiteursSortedDescending()
    {
        $result = $this->CI->relances_model->get_debiteurs();
        $rows   = $result['rows'];
        // Sorted ASC by total (most negative = most indebted first).
        // Each subsequent row has a total >= the previous (less negative).
        for ($i = 1; $i < count($rows); $i++) {
            $this->assertGreaterThanOrEqual(
                $rows[$i - 1]['total'],
                $rows[$i]['total'],
                'Rows must be sorted ASC by total (most indebted first — most negative value first)'
            );
        }
    }

    /**
     * Scénario: Chaque débiteur est présenté avec les informations utiles à la relance
     *   Étant donné au moins un membre débiteur
     *   Quand on demande la liste des membres à relancer
     *   Alors chacun a son nom, son adresse électronique et son solde total
     *   Et ses dettes de plus de six mois et de plus d'un an, et son solde par section
     */
    public function testGetDebiteursRowHasExpectedKeys()
    {
        $result = $this->CI->relances_model->get_debiteurs();
        if (empty($result['rows'])) {
            $this->markTestSkipped('No debtor in test database.');
        }
        $row = $result['rows'][0];
        foreach (['mlogin', 'mnom', 'mprenom', 'memail', 'total', 'total_6m', 'total_1an', 'par_section'] as $key) {
            $this->assertArrayHasKey($key, $row, "Row must contain key '$key'");
        }
    }

    /**
     * Scénario: Le solde d'un débiteur est détaillé pour toutes les sections
     *   Étant donné au moins un membre débiteur
     *   Quand on demande la liste des membres à relancer
     *   Alors un solde est donné pour chaque section présentée
     */
    public function testGetDebiteursSectionsMatchRows()
    {
        $result   = $this->CI->relances_model->get_debiteurs();
        $sections = $result['sections'];
        if (empty($result['rows'])) {
            $this->markTestSkipped('No debtor in test database.');
        }
        $row = $result['rows'][0];
        foreach ($sections as $s) {
            $this->assertArrayHasKey(
                $s['id'],
                $row['par_section'],
                "par_section must contain entry for section id={$s['id']}"
            );
        }
    }

    // ------------------------------------------------------------------
    // Configuration tests
    // ------------------------------------------------------------------

    /**
     * Scénario: Les seuils de relance ont des valeurs par défaut
     *   Étant donné une installation dont les seuils n'ont pas été modifiés
     *   Quand on consulte les seuils de relance
     *   Alors le seuil d'alarme est de 300 € et le seuil critique de 500 €
     */
    public function testConfigKeysExist()
    {
        $alarme   = $this->CI->configuration_model->get_param('relances.seuil_alarme');
        $critique = $this->CI->configuration_model->get_param('relances.seuil_critique');

        $this->assertNotNull($alarme,   'relances.seuil_alarme must exist in configuration');
        $this->assertNotNull($critique, 'relances.seuil_critique must exist in configuration');

        $this->assertEquals(300, (int)$alarme,   'Default alarme threshold should be 300');
        $this->assertEquals(500, (int)$critique, 'Default critique threshold should be 500');
    }
}
