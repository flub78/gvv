<?php

/**
 * @feature Configuration
 */

require_once __DIR__ . '/../integration/TransactionalTestCase.php';

/**
 * MySQL Integration Test for Configuration_model
 *
 * This test uses a real MySQL database connection to test the Configuration_model.
 * It verifies that database operations actually modify the database, and uses
 * transactions to restore the database to its initial state after each test.
 *
 * Requirements:
 * - MySQL database connection (configured in integration_bootstrap.php)
 * - InnoDB tables (for transaction support)
 * - Database credentials set in integration_bootstrap.php
 *
 * Usage:
 * phpunit --bootstrap application/tests/integration_bootstrap.php --configuration phpunit_mysql.xml
 */
class ConfigurationModelMySqlTest extends TransactionalTestCase
{
    /**
     * @var Configuration_model
     */
    private $configuration_model;

    /**
     * IDs of created test records for cleanup
     */
    private $created_ids = [];

    /**
     * Set up test environment with database transaction
     */
    public function setUp(): void
    {
        parent::setUp(); // Initializes $this->CI and starts transaction

        // Create Configuration_model instance
        $this->configuration_model = new Configuration_model();

        // Verify database connection
        if (!$this->CI->db->conn_id) {
            $this->markTestSkipped('Database connection not available');
        }
    }

    /**
     * Clean up after each test - rollback transaction
     */
    public function tearDown(): void
    {
        // Reset created IDs array
        $this->created_ids = [];
        
        parent::tearDown(); // Forces _trans_depth = 0 and rolls back transaction
    }

    /**
     * Test CREATE operation - insert new configuration
     *
     * Scénario: Un paramètre du club peut être créé
     *   Étant donné un nouveau paramètre avec sa valeur et sa description
     *   Quand on l'enregistre
     *   Alors toutes ses informations sont conservées
     */
    public function testCreateConfiguration()
    {
        // Create test configuration
        $test_data = [
            'cle' => 'test_config_' . time(),
            'valeur' => 'test_value_123',
            'description' => 'Test configuration created by PHPUnit',
            'lang' => 'fr',
            'categorie' => 'test',
            'club' => null
        ];

        // Insert configuration using create() method
        $created_id = $this->configuration_model->create($test_data);

        // Verify ID was returned
        $this->assertGreaterThan(0, $created_id, 'Configuration ID should be greater than 0');
        $this->created_ids[] = $created_id;

        // Verify the configuration was actually inserted into the database
        $result = $this->CI->db->query("SELECT * FROM configuration WHERE id = " . intval($created_id));
        $row = $result->row_array();

        $this->assertNotEmpty($row, 'Configuration should exist in database');
        $this->assertEquals($test_data['cle'], $row['cle']);
        $this->assertEquals($test_data['valeur'], $row['valeur']);
        $this->assertEquals($test_data['description'], $row['description']);
        $this->assertEquals($test_data['lang'], $row['lang']);
        $this->assertEquals($test_data['categorie'], $row['categorie']);
    }

    /**
     * Test UPDATE operation - modify existing configuration
     *
     * Scénario: Un paramètre du club peut être modifié
     *   Étant donné un paramètre existant
     *   Quand on change sa valeur, sa description et sa langue
     *   Alors les nouvelles informations sont conservées
     */
    public function testUpdateConfiguration()
    {
        // First, create a configuration
        $initial_data = [
            'cle' => 'test_update_' . time(),
            'valeur' => 'initial_value',
            'description' => 'Initial description',
            'lang' => 'fr',
            'categorie' => 'test',
            'club' => null
        ];

        $created_id = $this->configuration_model->create($initial_data);
        $this->created_ids[] = $created_id;

        // Verify initial insert
        $result_before = $this->CI->db->query("SELECT valeur FROM configuration WHERE id = " . intval($created_id));
        $row_before = $result_before->row_array();
        $this->assertEquals('initial_value', $row_before['valeur']);

        // Update the configuration
        $updated_data = [
            'id' => $created_id,
            'valeur' => 'updated_value',
            'description' => 'Updated description',
            'lang' => 'en',
            'categorie' => 'test_updated',
            'club' => 1
        ];

        $this->configuration_model->update('id', $updated_data, $created_id);

        // Verify the update was actually applied in the database
        $result_after = $this->CI->db->query("SELECT * FROM configuration WHERE id = " . intval($created_id));
        $row_after = $result_after->row_array();

        $this->assertEquals('updated_value', $row_after['valeur']);
        $this->assertEquals('Updated description', $row_after['description']);
        $this->assertEquals('en', $row_after['lang']);
        $this->assertEquals('test_updated', $row_after['categorie']);
        $this->assertEquals(1, $row_after['club']);
    }

    /**
     * Test DELETE operation - remove configuration
     *
     * Scénario: Un paramètre du club peut être supprimé
     *   Étant donné un paramètre existant
     *   Quand on le supprime
     *   Alors il n'existe plus
     */
    public function testDeleteConfiguration()
    {
        // Create a configuration to delete
        $test_data = [
            'cle' => 'test_delete_' . time(),
            'valeur' => 'value_to_delete',
            'description' => 'This will be deleted',
            'lang' => 'fr',
            'categorie' => 'test',
            'club' => null
        ];

        $created_id = $this->configuration_model->create($test_data);
        $this->created_ids[] = $created_id;

        // Verify it exists
        $result_before = $this->CI->db->query("SELECT COUNT(*) as count FROM configuration WHERE id = " . intval($created_id));
        $row_before = $result_before->row_array();
        $this->assertEquals(1, $row_before['count'], 'Configuration should exist before deletion');

        // Delete the configuration
        $this->configuration_model->delete(['id' => $created_id]);

        // Verify it was actually deleted from the database
        $result_after = $this->CI->db->query("SELECT COUNT(*) as count FROM configuration WHERE id = " . intval($created_id));
        $row_after = $result_after->row_array();
        $this->assertEquals(0, $row_after['count'], 'Configuration should not exist after deletion');
    }

    /**
     * Test get_param() method with real database
     *
     * Scénario: La valeur d'un paramètre se retrouve par son nom
     *   Étant donné un paramètre ayant une valeur
     *   Quand on demande sa valeur
     *   Alors elle est donnée
     *   Et un paramètre inconnu n'a pas de valeur
     */
    public function testGetParamMethod()
    {
        // Create a configuration with a unique key
        $unique_key = 'test_param_' . time();
        $test_data = [
            'cle' => $unique_key,
            'valeur' => 'param_value_123',
            'description' => 'Test parameter',
            'lang' => 'fr',
            'categorie' => 'test',
            'club' => null
        ];

        $created_id = $this->configuration_model->create($test_data);
        $this->created_ids[] = $created_id;

        // Test get_param with the created key
        $result = $this->configuration_model->get_param($unique_key, 'fr');
        $this->assertEquals('param_value_123', $result, 'get_param should return the correct value');

        // Test get_param with non-existent key
        $non_existent = $this->configuration_model->get_param('non_existent_key_' . time());
        $this->assertNull($non_existent, 'get_param should return null for non-existent key');
    }

    /**
     * Test image() method with real database
     *
     * Scénario: Un paramètre est désigné par son nom et sa description
     *   Étant donné un paramètre avec une description
     *   Quand on l'affiche
     *   Alors son nom et sa description sont présentés
     *   Et un paramètre inconnu est signalé comme tel
     */
    public function testImageMethod()
    {
        // Create a configuration to test image method
        $test_data = [
            'cle' => 'test_image_key',
            'valeur' => 'test_image_value',
            'description' => 'Test Image Description',
            'lang' => 'fr',
            'categorie' => 'test',
            'club' => null
        ];

        $created_id = $this->configuration_model->create($test_data);
        $this->created_ids[] = $created_id;

        // Test image method with valid ID
        $image_result = $this->configuration_model->image($created_id);
        $this->assertEquals('test_image_key Test Image Description', $image_result);

        // Test image method with empty key
        $empty_result = $this->configuration_model->image('');
        $this->assertEquals('', $empty_result);

        // Test image method with non-existent ID
        $non_existent_result = $this->configuration_model->image(999999);
        $this->assertStringContainsString('configuration inconnue', $non_existent_result);
    }

    /**
     * Test transaction rollback - verify database is restored
     */
    public function testTransactionRollback()
    {
        // Get initial count of configurations
        $result_before = $this->CI->db->query("SELECT COUNT(*) as count FROM configuration");
        $row_before = $result_before->row_array();
        $initial_count = $row_before['count'];

        // Create a test configuration
        $test_data = [
            'cle' => 'test_rollback_' . time(),
            'valeur' => 'this_will_be_rolled_back',
            'description' => 'Test rollback',
            'lang' => 'fr',
            'categorie' => 'test',
            'club' => null
        ];

        $created_id = $this->configuration_model->create($test_data);
        $this->created_ids[] = $created_id;

        // Verify it was created
        $result_after = $this->CI->db->query("SELECT COUNT(*) as count FROM configuration");
        $row_after = $result_after->row_array();
        $count_after_insert = $row_after['count'];

        $this->assertEquals($initial_count + 1, $count_after_insert, 'Count should increase by 1 after insert');

        // The tearDown() method will rollback the transaction
        // In the next test, the count should be back to the initial value
    }

    /**
     * Test multiple operations in one transaction
     *
     * Scénario: Des paramètres peuvent être créés, modifiés et supprimés à la suite
     *   Étant donné trois paramètres créés
     *   Quand on en modifie un et on en supprime un autre
     *   Alors la modification est conservée
     *   Et le paramètre supprimé n'existe plus
     */
    public function testMultipleOperationsInTransaction()
    {
        // Create multiple configurations
        $configs = [];
        for ($i = 1; $i <= 3; $i++) {
            $config_data = [
                'cle' => 'test_multi_' . time() . '_' . $i,
                'valeur' => 'value_' . $i,
                'description' => 'Multi-operation test ' . $i,
                'lang' => 'fr',
                'categorie' => 'test',
                'club' => null
            ];

            $id = $this->configuration_model->create($config_data);
            $this->assertGreaterThan(0, $id, 'Configuration should be created');
            $this->created_ids[] = $id;
            $configs[] = ['id' => $id, 'data' => $config_data];
        }

        // Verify all were created
        $this->assertCount(3, $configs);

        // Update the second one using get_by_id to verify it exists first
        $retrieved = $this->configuration_model->get_by_id('id', $configs[1]['id']);
        $this->assertNotEmpty($retrieved, 'Configuration should exist before update');

        $update_data = [
            'id' => $configs[1]['id'],
            'valeur' => 'updated_value_2',
            'description' => 'Updated description',
            'lang' => 'en',
            'categorie' => 'test_updated',
            'club' => 1
        ];

        $this->configuration_model->update('id', $update_data, $configs[1]['id']);

        // Verify the update
        $updated_retrieved = $this->configuration_model->get_by_id('id', $configs[1]['id']);
        $this->assertEquals('updated_value_2', $updated_retrieved['valeur']);

        // Delete the third one
        $this->configuration_model->delete(['id' => $configs[2]['id']]);

        // Verify deletion
        $deleted_check = $this->configuration_model->get_by_id('id', $configs[2]['id']);
        $this->assertEmpty($deleted_check, 'Configuration should be deleted');
    }

    /**
     * Test select_page method with real database
     *
     * Scénario: La liste des paramètres présente tous les paramètres créés
     *   Étant donné cinq nouveaux paramètres
     *   Quand on affiche la liste
     *   Alors les cinq y figurent
     */
    public function testSelectPageMethod()
    {
        // Create test configurations
        $test_configs = [];
        for ($i = 1; $i <= 5; $i++) {
            $config_data = [
                'cle' => 'test_select_page_' . time() . '_' . $i,
                'valeur' => 'page_value_' . $i,
                'description' => 'Select page test ' . $i,
                'lang' => 'fr',
                'categorie' => 'test_page',
                'club' => null
            ];

            $id = $this->configuration_model->create($config_data);
            $this->created_ids[] = $id;
            $test_configs[] = $id;
        }

        // Test select_page method
        $page_result = $this->configuration_model->select_page(100, 0);

        $this->assertIsArray($page_result);
        $this->assertGreaterThanOrEqual(5, count($page_result), 'Should return at least our 5 test configurations');

        // Verify our test configurations are in the results
        $found_count = 0;
        foreach ($page_result as $config) {
            if (in_array($config['id'], $test_configs)) {
                $found_count++;
                $this->assertEquals('test_page', $config['categorie']);
                $this->assertArrayHasKey('cle', $config);
                $this->assertArrayHasKey('valeur', $config);
            }
        }

        $this->assertEquals(5, $found_count, 'All 5 test configurations should be in results');
    }

    /**
     * @feature Configuration
     * Scénario: Un fichier déposé depuis la page de configuration est retrouvé
     *   Étant donné un paramètre de configuration auquel un fichier a été joint
     *   Quand l'application cherche ce fichier, par exemple le fond des bons de vol de découverte
     *   Alors elle le trouve, que sa référence soit enregistrée dans la forme actuelle ou ancienne
     *   Mais un fichier absent du serveur n'est pas proposé
     */
    public function testGetFile_ResolvesCurrentAndHistoricReferences()
    {
        $marker = 'test_get_file_' . uniqid();
        $file = gvv_upload_path('configuration/') . $marker . '.png';
        file_put_contents($file, 'png');
        try {
            $forms = array(
                'actuelle'   => 'configuration/' . $marker . '.png',
                'ancienne'   => './uploads/configuration/' . $marker . '.png',
                'manquante'  => 'configuration/' . $marker . '_absent.png',
            );
            foreach ($forms as $suffix => $reference) {
                $this->CI->db->insert('configuration', array('cle' => $marker . '.' . $suffix, 'valeur' => '', 'file' => $reference));
            }
            $this->assertSame(realpath($file), $this->configuration_model->get_file($marker . '.actuelle'));
            $this->assertSame(realpath($file), $this->configuration_model->get_file($marker . '.ancienne'));
            $this->assertNull($this->configuration_model->get_file($marker . '.manquante'));
        } finally {
            unlink($file);
        }
    }

    /** Valeurs enregistrées, et valeur attendue dans la section en français */
    public static function priorites()
    {
        return array(
            'tout' => array('generale langue section section+langue', 'section+langue'),
            'sans section et langue' => array('generale langue section', 'section'),
            'générale et section' => array('generale section', 'section'),
            'générale et langue' => array('generale langue', 'langue'),
            'section et langue séparées' => array('langue section', 'section'),
            'autre section' => array('generale autre_section', 'generale'),
            'autre langue' => array('generale autre_langue', 'generale'),
            'seulement ailleurs' => array('autre_section autre_langue', null),
        );
    }

    /**
     * Scénario: Le réglage le plus précis s'applique
     *   Étant donné un réglage qui a plusieurs valeurs : générale, propre à une section ou à une langue
     *   Quand on l'utilise dans une section, en français
     *   Alors la valeur propre à la section l'emporte, d'abord celle en français
     *   Puis la valeur en français, et à défaut la valeur générale
     *   Mais la valeur d'une autre section ou d'une autre langue n'est pas utilisée
     *
     * @dataProvider priorites
     */
    public function testMostSpecificValueApplies($valeurs, $attendue)
    {
        $section = 990001;
        $portees = array('generale' => array(null, null),
            'langue' => array('fr', null), 'section' => array(null, $section),
            'section+langue' => array('fr', $section),
            'autre_section' => array(null, $section + 1),
            'autre_langue' => array('en', null));
        $cle = 'test_priorite_' . uniqid();
        // Dans les deux ordres d'enregistrement
        foreach (array(0, 1) as $inverse) {
            $noms = explode(' ', $valeurs);
            foreach ($inverse ? array_reverse($noms) : $noms as $nom) {
                list($lang, $club) = $portees[$nom];
                $this->CI->db->insert('configuration', array(
                    'cle' => $cle . $inverse, 'valeur' => $nom,
                    'lang' => $lang, 'club' => $club));
            }
            $modele = new class extends Configuration_model {
                public function section()
                {
                    return array('id' => 990001);
                }
            };
            $this->assertSame($attendue,
                $modele->get_param($cle . $inverse, 'fr'));
        }
    }
}
