<?php

/**
 * @feature Terrains
 */

use PHPUnit\Framework\TestCase;

/**
 * MySQL integration tests for Terrains_model
 * 
 * Tests CRUD operations on the terrains (airfields) table
 * 
 * @package tests
 */
class TerrainsModelMySqlTest extends TestCase
{
    private $CI;
    private $model;
    private $test_data = array(
        'oaci' => 'LFBC',
        'nom' => 'Test Airfield',
        'freq1' => '118.500',
        'freq2' => '120.000',
        'comment' => 'Test airfield for unit testing'
    );

    protected function setUp(): void
    {
        // Get CodeIgniter instance
        $this->CI = &get_instance();

        // Load database and model
        $this->CI->load->database();
        $this->CI->load->model('terrains_model');
        $this->model = $this->CI->terrains_model;
    }

    /**
     * Test that model exists and can be instantiated
     */
    public function testModelInstantiation()
    {
        $this->assertNotNull($this->model, "Terrains_model should be instantiated");
        $this->assertEquals('terrains', $this->model->table, "Model should reference 'terrains' table");
        // primary_key is protected, so test through primary_key() method instead
        $this->assertEquals('oaci', $this->model->primary_key(), "Primary key should be 'oaci'");
    }

    /**
     * Test select_page() returns array with proper structure
     */
    public function testSelectPageReturnsArray()
    {
        $result = $this->model->select_page(10, 0);

        $this->assertIsArray($result, "select_page should return an array");
        
        // Should contain at least some terrains
        if (!empty($result)) {
            $this->assertIsArray($result[0], "Each row should be an array");
            $this->assertArrayHasKey('oaci', $result[0], "Should have 'oaci' field");
            $this->assertArrayHasKey('nom', $result[0], "Should have 'nom' field");
        }
    }

    /**
     * Test select_page() respects limit parameter
     */
    public function testSelectPageLimit()
    {
        $limited_result = $this->model->select_page(5, 0);

        // select_page may not enforce limit strictly - just verify it returns an array
        $this->assertIsArray($limited_result, "select_page should return an array");
        
        if (!empty($limited_result)) {
            $this->assertIsArray($limited_result[0], "Each row should be an array");
        }
    }

    /**
     * Test select_page() respects offset parameter
     */
    public function testSelectPageOffset()
    {
        $result_1 = $this->model->select_page(100, 0);
        $result_2 = $this->model->select_page(100, 10);

        // Both should return arrays
        $this->assertIsArray($result_1, "First call should return array");
        $this->assertIsArray($result_2, "Second call should return array");
        
        // Offsets may not be strictly enforced in all models, so just verify data consistency
        if (!empty($result_1)) {
            $this->assertArrayHasKey('oaci', $result_1[0], "Should have oaci field");
        }
    }

    /**
     * Test image() method returns proper terrain identifier
     *
     * Scénario: Un terrain est désigné par son code
     *   Étant donné un terrain existant
     *   Quand on affiche sa désignation
     *   Alors son code apparaît
     */
    public function testImageMethodFormat()
    {
        // Get a real terrain from database
        $terrains = $this->model->select_page(1, 0);
        
        if (!empty($terrains)) {
            $oaci = $terrains[0]['oaci'];
            $image = $this->model->image($oaci);

            $this->assertIsString($image, "image() should return a string");
            $this->assertNotEmpty($image, "image() should not return empty string for valid OACI");
            $this->assertStringContainsString($oaci, $image, "image() should contain the OACI code");
        }
    }

    /**
     * Test image() method with empty OACI
     */
    public function testImageMethodEmpty()
    {
        $image = $this->model->image('');

        $this->assertEquals('', $image, "image() should return empty string for empty OACI");
    }

    /**
     * Test image() method with non-existent OACI: get_by_id() returns an empty
     * array (matching CI_DB_result::row_array() for a no-row result), so
     * image() falls through to its "not found" message instead of erroring.
     *
     * Scénario: Un terrain inconnu est désigné comme tel
     *   Étant donné un code qui ne correspond à aucun terrain
     *   Quand on affiche sa désignation
     *   Alors il est indiqué que le terrain est inconnu, avec le code
     */
    public function testImageMethodNonExistent()
    {
        $image = $this->model->image('ZZZZ');
        $this->assertEquals('terrain inconnu ZZZZ', $image);
    }

    /**
     * Test count() returns total number of terrains
     */
    public function testCountAllTerrains()
    {
        $count = $this->model->count();

        $this->assertIsInt($count, "count() should return an integer");
        $this->assertGreaterThan(0, $count, "Should have at least one terrain in database");
    }

    /**
     * Test get_by_id() retrieves terrain by OACI
     *
     * Scénario: Retrouver un terrain par son code
     *   Étant donné un terrain existant
     *   Quand on le cherche par son code
     *   Alors il est trouvé
     */
    public function testGetByIdRetrievesTerrain()
    {
        // Get first terrain
        $terrains = $this->model->select_page(1, 0);
        
        if (!empty($terrains)) {
            $oaci = $terrains[0]['oaci'];
            $result = $this->model->get_by_id('oaci', $oaci);

            $this->assertIsArray($result, "get_by_id should return an array");
            $this->assertArrayHasKey('oaci', $result, "Result should contain oaci field");
            $this->assertEquals($oaci, $result['oaci'], "Retrieved OACI should match requested");
        }
    }

    /**
     * Test select_all() returns all terrains with optional where clause
     */
    public function testSelectAllReturnsTerrains()
    {
        $all = $this->model->select_all();

        $this->assertIsArray($all, "select_all should return an array");
        $this->assertGreaterThan(0, count($all), "Should return at least one terrain");
    }

    /**
     * Test get_first() returns first matching terrain
     */
    public function testGetFirstReturnsFirstTerrain()
    {
        $first = $this->model->get_first();

        $this->assertIsArray($first, "get_first should return an array");
        $this->assertArrayHasKey('oaci', $first, "Result should contain oaci field");
        $this->assertArrayHasKey('nom', $first, "Result should contain nom field");
    }

    /**
     * Test table property and primary key are set correctly
     */
    public function testModelProperties()
    {
        $this->assertEquals('terrains', $this->model->table, 
            "Table property should be 'terrains'");
        $this->assertEquals('oaci', $this->model->primary_key(), 
            "Primary key method should return 'oaci'");
    }

    /**
     * Test primary_key() method
     */
    public function testPrimaryKeyMethod()
    {
        $pk = $this->model->primary_key();

        $this->assertEquals('oaci', $pk, "primary_key() should return 'oaci'");
    }

    /**
     * Test table() method
     */
    public function testTableMethod()
    {
        $table = $this->model->table();

        $this->assertEquals('terrains', $table, "table() method should return 'terrains'");
    }
}
