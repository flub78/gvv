<?php

/**
 * GVV Gestion vol à voile
 * Copyright (C) 2011  Philippe Boissel & Frédéric Peignot
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <http://www.gnu.org/licenses/>.
 *
 * Integration tests for date_validite feature in vols_decouverte
 *
 * @feature Vols de découverte
 */

use PHPUnit\Framework\TestCase;

class VolsDecouverteDateValiditeTest extends TestCase
{
    protected $CI;
    protected $model;
    protected $test_ids = [];

    public function setUp(): void
    {
        $this->CI =& get_instance();
        $this->CI->load->model('vols_decouverte_model');
        $this->model = $this->CI->vols_decouverte_model;

        // Reset session to default section 1 to avoid pollution from other tests
        $this->CI->session->set_userdata('section', 1);
        
        // Initialize session for testing with proper date range
        $current_year = date('Y');
        $this->CI->session->set_userdata('vd_year', $current_year);

        // Clean up any test data
        $this->cleanupTestData();
    }

    public function tearDown(): void
    {
        $this->cleanupTestData();
        
        // Clean up session state to avoid polluting other tests
        $this->CI->session->unset_userdata(['vd_year', 'filtre_vols_decouverte']);
    }

    private function cleanupTestData()
    {
        if (!empty($this->test_ids)) {
            foreach ($this->test_ids as $id) {
                $this->CI->db->delete('vols_decouverte', array('id' => $id));
            }
            $this->test_ids = [];
        }
    }

    /**
     * Test that date_validite column exists and accepts NULL
     */
    public function testDateValiditeColumnExists()
    {
        // Query the information_schema to check column exists
        $query = $this->CI->db->query("
            SELECT COLUMN_NAME, DATA_TYPE, IS_NULLABLE
            FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_NAME = 'vols_decouverte'
            AND COLUMN_NAME = 'date_validite'
        ");

        $this->assertEquals(1, $query->num_rows(), 'Column date_validite should exist');

        $column = $query->row();
        $this->assertEquals('date_validite', $column->COLUMN_NAME);
        $this->assertEquals('date', $column->DATA_TYPE);
        $this->assertEquals('YES', $column->IS_NULLABLE, 'date_validite should accept NULL');
    }

    /**
     * Test that when date_validite is NULL, the system uses date_vente + 1 year
     *
     * Scénario: Un bon sans date de validité est valable un an
     *   Étant donné un vol de découverte vendu sans date de validité
     *   Quand on consulte la liste des vols de découverte
     *   Alors il est valable un an après la vente
     */
    public function testValidityCalculationWithNullDateValidite()
    {
        $current_year = date('Y');

        // Create a test discovery flight without date_validite
        $test_data = [
            'date_vente' => $current_year . '-06-15',
            'date_validite' => null,
            'club' => 1,
            'product' => 'TEST_PRODUCT',
            'saisie_par' => 'test_user',
            'cancelled' => 0
        ];

        $this->CI->db->insert('vols_decouverte', $test_data);
        $this->assertTrue($this->CI->db->affected_rows() > 0, 'Insert should succeed');

        $insert_id = $this->CI->db->insert_id();
        $this->test_ids[] = $insert_id;

        // Retrieve via select_page which calculates validite
        $results = $this->model->select_page();

        // Find our test record
        $test_record = null;
        foreach ($results as $record) {
            if (isset($record['id']) && $record['id'] == $insert_id) {
                $test_record = $record;
                break;
            }
        }

        $this->assertNotNull($test_record, 'Test record should be found');
        $this->assertEquals(($current_year + 1) . '-06-15', $test_record['validite'], 'Validite should be date_vente + 1 year');
    }

    /**
     * Test that when date_validite is set, the system uses it instead of calculating
     *
     * Scénario: La date de validité choisie l'emporte sur la durée d'un an
     *   Étant donné un vol de découverte vendu avec une date de validité
     *   Quand on consulte la liste des vols de découverte
     *   Alors c'est cette date de validité qui est indiquée
     */
    public function testValidityUsesDateValiditeWhenSet()
    {
        $current_year = date('Y');
        // Create a test discovery flight with explicit date_validite
        $test_data = [
            'date_vente' => $current_year . '-06-15',
            'date_validite' => ($current_year + 1) . '-12-31', // Different from date_vente + 1 year
            'club' => 1,
            'product' => 'TEST_PRODUCT',
            'saisie_par' => 'test_user',
            'cancelled' => 0
        ];

        $this->CI->db->insert('vols_decouverte', $test_data);
        $this->assertTrue($this->CI->db->affected_rows() > 0, 'Insert should succeed');

        $insert_id = $this->CI->db->insert_id();
        $this->test_ids[] = $insert_id;

        // Retrieve via select_page
        $results = $this->model->select_page();

        // Find our test record
        $test_record = null;
        foreach ($results as $record) {
            if ($record['id'] == $insert_id) {
                $test_record = $record;
                break;
            }
        }

        $this->assertNotNull($test_record, 'Test record should be found');
        $this->assertEquals(($current_year + 1) . '-12-31', $test_record['validite'], 'Validite should use date_validite');
    }

    /**
     * Test that filter 'todo' includes flights with date_validite >= today
     *
     * Scénario: Un bon encore valable figure parmi les vols à faire
     *   Étant donné un vol de découverte valable jusqu'à demain
     *   Quand on filtre la liste sur les vols à faire
     *   Alors il est présent
     */
    public function testFilterTodoWithDateValidite()
    {
        $today = date('Y-m-d');
        $tomorrow = date('Y-m-d', strtotime('+1 day'));
        $current_year = date('Y');

        // Create a test flight that should appear in 'todo' filter
        $test_data = [
            'date_vente' => $current_year . '-01-01', // Current year
            'date_validite' => $tomorrow, // Still valid
            'club' => 1,
            'product' => 'TEST_PRODUCT',
            'saisie_par' => 'test_user',
            'cancelled' => 0,
            'date_vol' => null // Not done yet
        ];

        $this->CI->db->insert('vols_decouverte', $test_data);
        $this->assertTrue($this->CI->db->affected_rows() > 0, 'Insert should succeed');

        $insert_id = $this->CI->db->insert_id();
        $this->test_ids[] = $insert_id;

        // Set filter to 'todo'
        filtre_enregistrer('vols_decouverte',
            array('filter_type' => 'todo'));
        $this->CI->session->set_userdata('vd_year', date('Y'));

        // Retrieve filtered results
        $results = $this->model->select_page();

        // Find our test record
        $found = false;
        foreach ($results as $record) {
            if ($record['id'] == $insert_id) {
                $found = true;
                break;
            }
        }

        $this->assertTrue($found, 'Flight with future date_validite should appear in todo filter');

        // Clear session
        filtre_effacer('vols_decouverte');
    }

    /**
     * Test that filter 'expired' includes flights with date_validite < today
     *
     * Scénario: Un bon périmé figure parmi les bons expirés
     *   Étant donné un vol de découverte valable jusqu'à hier
     *   Quand on filtre la liste sur les bons expirés
     *   Alors il est présent
     */
    public function testFilterExpiredWithDateValidite()
    {
        $yesterday = date('Y-m-d', strtotime('-1 day'));
        $current_year = date('Y');

        // Create a test flight that should appear in 'expired' filter
        $test_data = [
            'date_vente' => $current_year . '-01-01',
            'date_validite' => $yesterday, // Expired
            'club' => 1,
            'product' => 'TEST_PRODUCT',
            'saisie_par' => 'test_user',
            'cancelled' => 0,
            'date_vol' => null // Not done yet
        ];

        $this->CI->db->insert('vols_decouverte', $test_data);
        $this->assertTrue($this->CI->db->affected_rows() > 0, 'Insert should succeed');

        $insert_id = $this->CI->db->insert_id();
        $this->test_ids[] = $insert_id;

        // Set filter to 'expired'
        filtre_enregistrer('vols_decouverte',
            array('filter_type' => 'expired'));
        $this->CI->session->set_userdata('vd_year', date('Y'));

        // Retrieve filtered results
        $results = $this->model->select_page();

        // Find our test record
        $found = false;
        foreach ($results as $record) {
            if ($record['id'] == $insert_id) {
                $found = true;
                break;
            }
        }

        $this->assertTrue($found, 'Flight with past date_validite should appear in expired filter');

        // Clear session
        filtre_effacer('vols_decouverte');
    }

    /**
     * Test that existing flights without date_validite still work correctly
     *
     * Scénario: Les bons vendus avant l'ajout de la validité restent utilisables
     *   Étant donné un vol de découverte vendu il y a six mois sans date de validité
     *   Quand on consulte la liste des vols de découverte
     *   Alors il est présent et valable un an après la vente
     */
    public function testBackwardCompatibilityWithNullDateValidite()
    {
        // This test ensures that flights created before the migration still work
        $current_year = date('Y');
        $old_date = $current_year . '-' . date('m-d', strtotime('-6 months'));

        $test_data = [
            'date_vente' => $old_date,
            'date_validite' => null, // As it would be for old records
            'club' => 1,
            'product' => 'TEST_PRODUCT',
            'saisie_par' => 'test_user',
            'cancelled' => 0
        ];

        $this->CI->db->insert('vols_decouverte', $test_data);
        $this->assertTrue($this->CI->db->affected_rows() > 0, 'Insert should succeed');

        $insert_id = $this->CI->db->insert_id();
        $this->test_ids[] = $insert_id;

        // Retrieve via select_page
        $results = $this->model->select_page();

        // Find our test record
        $test_record = null;
        foreach ($results as $record) {
            if ($record['id'] == $insert_id) {
                $test_record = $record;
                break;
            }
        }

        $this->assertNotNull($test_record, 'Old record should still be retrievable');

        // Validite should be calculated as date_vente + 1 year
        $expected_validite = date('Y-m-d', strtotime($old_date . ' +1 year'));
        $this->assertEquals($expected_validite, $test_record['validite'], 'Old records should calculate validite correctly');
    }

}
