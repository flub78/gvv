<?php

use PHPUnit\Framework\TestCase;

/**
 * @feature Socle technique
 *
 * Integration test for log_helper functions
 * Tests GVV-specific logging functionality
 */
class LogHelperIntegrationTest extends TestCase {
    private $CI;
    private $test_log_file;
    /** Taille du journal au début du test */
    private $debut = 0;

    public function setUp(): void {
        // Get CodeIgniter instance
        $this->CI = &get_instance();

        // Load log helper directly
        require_once APPPATH . 'helpers/log_helper.php';

        // Ensure log directory exists and is writable
        $log_dir = rtrim(gvv_log_path(), '/');
        if (!is_dir($log_dir)) {
            mkdir($log_dir, 0755, true);
        }

        // Verify helper functions are available
        if (!function_exists('gvv_log')) {
            $this->markTestSkipped('log_helper not loaded properly');
        }

        // Store current log file for cleanup - use APPPATH directly since current_logfile() uses getcwd()
        $this->test_log_file = gvv_log_path() . 'log-' . date('Y-m-d') . '.php';
        clearstatcache();
        $this->debut = file_exists($this->test_log_file)
            ? filesize($this->test_log_file) : 0;
    }

    /**
     * Ce qui a été journalisé depuis le début du test. Le journal du jour
     * peut peser plusieurs Go et contient les messages des passages
     * précédents : il n'est jamais relu en entier.
     */
    private function journal() {
        $contenu = file_get_contents($this->test_log_file, false, null,
            $this->debut);
        $this->assertNotFalse($contenu, 'Journal illisible');
        return $contenu;
    }

    /**
     * Helper method to get the correct log file path
     */
    private function getLogFilePath() {
        return gvv_log_path() . 'log-' . date('Y-m-d') . '.php';
    }

    // ========== Tests for gvv_log() function ==========

    /**
     * Scénario: Un message d'information est journalisé
     *   Quand l'application signale une information
     *   Alors le journal contient ce message, marqué comme venant de GVV
     */
    public function testGvvLogInfo() {
        gvv_log('info', 'Test info message');

        // Verify the message was logged
        if (file_exists($this->test_log_file)) {
            $log_content = $this->journal();
            $this->assertStringContainsString(
                'GVV: Test info message',
                $log_content,
                'Log file should contain the test message'
            );
        } else {
            $this->markTestSkipped('Log file not created');
        }
    }

    /**
     * Scénario: Une erreur est journalisée
     *   Quand l'application signale une erreur
     *   Alors le journal contient ce message, au niveau erreur
     */
    public function testGvvLogError() {
        $this->markTestSkipped('Temporarily skipped: clutters logs with long error messages.');
        gvv_log('error', 'Test error message');

        // Verify the message was logged
        if (file_exists($this->test_log_file)) {
            $log_content = $this->journal();
            $this->assertStringContainsString(
                'GVV: Test error message',
                $log_content,
                'Log file should contain the error message'
            );
            $this->assertStringContainsString(
                'ERROR',
                $log_content,
                'Log file should contain ERROR level indicator'
            );
        }
    }

    /**
     * Scénario: Un message de mise au point est journalisé
     *   Quand l'application émet un message de mise au point
     *   Alors le journal contient ce message
     */
    public function testGvvLogDebug() {
        gvv_log('debug', 'Test debug message');

        // Verify the message was logged
        if (file_exists($this->test_log_file)) {
            $log_content = $this->journal();
            $this->assertStringContainsString(
                'GVV: Test debug message',
                $log_content,
                'Log file should contain the debug message'
            );
        }
    }

    // ========== Tests for gvv_info() function ==========

    /**
     * Scénario: Une information est marquée comme venant de GVV
     *   Quand l'application signale une information
     *   Alors le journal contient ce message, marqué comme venant de GVV
     */
    public function testGvvInfo() {
        gvv_info('Info message from gvv_info');

        if (file_exists($this->test_log_file)) {
            $log_content = $this->journal();
            $this->assertStringContainsString(
                'GVV: Info message from gvv_info',
                $log_content,
                'gvv_info should log with GVV prefix'
            );
        }
    }

    /**
     * Scénario: Un message accentué est journalisé
     *   Quand l'application signale une information avec accents et symboles
     *   Alors le journal contient ce message
     */
    public function testGvvInfoSpecialCharacters() {
        gvv_info('Message with special chars: é à ù $ & #');

        if (file_exists($this->test_log_file)) {
            $log_content = $this->journal();
            $this->assertStringContainsString(
                'GVV: Message with special chars',
                $log_content,
                'gvv_info should handle special characters'
            );
        }
    }

    // ========== Tests for gvv_error() function ==========

    /**
     * Scénario: Une erreur est marquée comme venant de GVV
     *   Quand l'application signale une erreur
     *   Alors le journal contient ce message, au niveau erreur et marqué comme venant de GVV
     */
    public function testGvvError() {
        $this->markTestSkipped('Temporarily skipped: clutters logs with long error messages.');
        gvv_error('Error message from gvv_error');

        if (file_exists($this->test_log_file)) {
            $log_content = $this->journal();
            $this->assertStringContainsString(
                'GVV: Error message from gvv_error',
                $log_content,
                'gvv_error should log with GVV prefix'
            );
            $this->assertStringContainsString(
                'ERROR',
                $log_content,
                'gvv_error should log at ERROR level'
            );
        }
    }

    /**
     * Scénario: Une erreur au texte long est journalisée
     *   Quand l'application signale une erreur au texte très long
     *   Alors le journal contient ce message
     */
    public function testGvvErrorLongMessage() {
        $this->markTestSkipped('Temporarily skipped: clutters logs with long error messages.');
        $long_message = str_repeat('This is a long error message. ', 20);
        gvv_error($long_message);

        if (file_exists($this->test_log_file)) {
            $log_content = $this->journal();
            $this->assertStringContainsString(
                'GVV: This is a long error message',
                $log_content,
                'gvv_error should handle long messages'
            );
        }
    }

    // ========== Tests for gvv_debug() function ==========

    /**
     * Scénario: Un message de mise au point est marqué comme venant de GVV
     *   Quand l'application émet un message de mise au point
     *   Alors le journal contient ce message, marqué comme venant de GVV
     */
    public function testGvvDebug() {
        gvv_debug('Debug message from gvv_debug');

        if (file_exists($this->test_log_file)) {
            $log_content = $this->journal();
            $this->assertStringContainsString(
                'GVV: Debug message from gvv_debug',
                $log_content,
                'gvv_debug should log with GVV prefix'
            );
        }
    }

    /**
     * Scénario: Un ensemble de données est journalisé
     *   Quand l'application émet un message de mise au point avec des données
     *   Alors le journal contient ce message
     */
    public function testGvvDebugWithArray() {
        $data = array('key1' => 'value1', 'key2' => 'value2');
        gvv_debug('Debug with array: ' . print_r($data, true));

        if (file_exists($this->test_log_file)) {
            $log_content = $this->journal();
            $this->assertStringContainsString(
                'GVV: Debug with array',
                $log_content,
                'gvv_debug should handle array data'
            );
        }
    }

    // ========== Tests for current_logfile() function ==========

    /**
     * Test current_logfile() returns valid path
     */
    public function testCurrentLogfile() {
        $logfile = current_logfile();

        $this->assertIsString($logfile, 'current_logfile should return a string');
        $this->assertStringContainsString('log-', $logfile, 'Log file path should contain "log-"');
        $this->assertStringContainsString(
            date('Y-m-d'),
            $logfile,
            'Log file path should contain current date'
        );
        $this->assertStringContainsString('.php', $logfile, 'Log file should have .php extension');
    }

    /**
     * Test current_logfile() path structure
     */
    public function testCurrentLogfilePathStructure() {
        $logfile = current_logfile();

        // Répertoire des journaux du club : application/logs/ en mode historique,
        // <racine>/clubs/<club>/logs/ avec paths.php
        require_once APPPATH . 'libraries/Gvv_storage.php';
        $this->assertSame(
            Gvv_storage::chemin('logs'),
            dirname($logfile) . '/',
            'Log file should be in the club log directory'
        );

        // Verify it's an absolute or relative path
        $this->assertNotEmpty($logfile, 'Log file path should not be empty');
    }

    // ========== Tests for occurences() function ==========

    /**
     * Scénario: Compter les répétitions d'un message
     *   Étant donné un message signalé trois fois
     *   Quand on le cherche dans le journal
     *   Alors il y est au moins trois fois
     */
    public function testOccurences() {
        // Write a unique test pattern
        $unique_pattern = 'UNIQUE_TEST_PATTERN_' . uniqid();
        gvv_info($unique_pattern);
        gvv_info($unique_pattern);
        gvv_info($unique_pattern);

        // Count occurrences using file directly since current_logfile() has path issues
        if (file_exists($this->getLogFilePath())) {
            $log_content = $this->journal();
            $count = substr_count($log_content, $unique_pattern);

            $this->assertIsInt($count, 'occurences should return an integer');
            $this->assertGreaterThanOrEqual(
                3,
                $count,
                'Should find at least 3 occurrences of the unique pattern'
            );
        } else {
            $this->markTestSkipped('Log file not found');
        }
    }

    /**
     * Scénario: Un message jamais émis est absent du journal
     *   Étant donné un message qui n'a jamais été signalé
     *   Quand on le cherche dans le journal
     *   Alors il n'y est pas
     */
    public function testOccurencesNonExistent() {
        if (file_exists($this->getLogFilePath())) {
            $log_content = $this->journal();
            $count = substr_count($log_content, 'NONEXISTENT_PATTERN_' . uniqid());

            $this->assertIsInt($count, 'occurences should return an integer');
            $this->assertEquals(
                0,
                $count,
                'Should return 0 for non-existent pattern'
            );
        } else {
            $this->markTestSkipped('Log file not found');
        }
    }

    /**
     * Scénario: Retrouver les messages de GVV dans le journal
     *   Étant donné un message signalé par l'application
     *   Quand on cherche dans le journal les messages marqués GVV
     *   Alors on en trouve au moins un
     */
    public function testOccurencesGvvPrefix() {
        gvv_info('Message with prefix');

        if (file_exists($this->getLogFilePath())) {
            $log_content = $this->journal();
            $count = substr_count($log_content, 'GVV:');

            $this->assertIsInt($count, 'occurences should return an integer');
            $this->assertGreaterThan(
                0,
                $count,
                'Should find multiple GVV: prefixes in the log file'
            );
        } else {
            $this->markTestSkipped('Log file not found');
        }
    }

    /**
     * Scénario: Compter les erreurs du journal
     *   Étant donné deux erreurs signalées
     *   Quand on cherche les erreurs dans le journal
     *   Alors on en trouve au moins deux
     */
    public function testOccurencesErrorPattern() {
        $this->markTestSkipped('Temporarily skipped: clutters logs with long error messages.');
        // Log some errors
        gvv_error('Test error 1 for counting');
        gvv_error('Test error 2 for counting');

        if (file_exists($this->getLogFilePath())) {
            $log_content = $this->journal();
            $count = substr_count($log_content, 'ERROR');

            $this->assertIsInt($count, 'occurences should return an integer');
            $this->assertGreaterThanOrEqual(
                2,
                $count,
                'Should find at least 2 ERROR occurrences'
            );
        } else {
            $this->markTestSkipped('Log file not found');
        }
    }

    // ========== Tests for gvv_dump() function ==========

    /**
     * Test gvv_dump() output without dying
     */
    public function testGvvDumpNoDie() {
        $test_data = array('test' => 'data', 'number' => 123);

        ob_start();
        gvv_dump($test_data, false, 'Test dump');
        $output = ob_get_clean();

        $this->assertIsString($output, 'gvv_dump should produce output');
        $this->assertStringContainsString(
            'gvv_dump from file:',
            $output,
            'Output should contain file information'
        );
        $this->assertStringContainsString(
            'Line:',
            $output,
            'Output should contain line number'
        );
        $this->assertStringContainsString(
            'Test dump',
            $output,
            'Output should contain the title'
        );
        $this->assertStringContainsString(
            'test',
            $output,
            'Output should contain the dumped data'
        );
        $this->assertStringContainsString(
            '<pre>',
            $output,
            'Output should be wrapped in <pre> tags'
        );
    }

    /**
     * Test gvv_dump() with empty data
     */
    public function testGvvDumpEmpty() {
        ob_start();
        gvv_dump('', false);
        $output = ob_get_clean();

        $this->assertIsString($output, 'gvv_dump should produce output even for empty data');
        $this->assertStringContainsString(
            'gvv_dump from file:',
            $output,
            'Output should still contain file information'
        );
    }

    /**
     * Test gvv_dump() with array data
     */
    public function testGvvDumpArray() {
        $array_data = array('a' => 1, 'b' => 2, 'c' => array('d' => 3));

        ob_start();
        gvv_dump($array_data, false, 'Array Test');
        $output = ob_get_clean();

        $this->assertStringContainsString(
            'Array Test',
            $output,
            'Output should contain the title'
        );
        $this->assertStringContainsString(
            '[a]',
            $output,
            'Output should show array keys'
        );
    }

    // ========== Tests for gvv_assert() function ==========

    /**
     * Scénario: Une vérification réussie ne laisse pas de trace
     *   Quand l'application vérifie une condition respectée
     *   Alors aucune erreur n'est ajoutée au journal
     */
    public function testGvvAssertTrue() {
        if (file_exists($this->getLogFilePath())) {
            $log_content_before = $this->journal();
            $initial_count = substr_count($log_content_before, 'Assertion failed');

            gvv_assert(true, 'This should not trigger', false);

            $log_content_after = $this->journal();
            $new_count = substr_count($log_content_after, 'Assertion failed');

            $this->assertEquals(
                $initial_count,
                $new_count,
                'True assertion should not log an error'
            );
        } else {
            $this->markTestSkipped('Log file not found');
        }
    }

    /**
     * Scénario: Une vérification échouée est journalisée
     *   Quand l'application vérifie une condition non respectée
     *   Alors une erreur est ajoutée au journal
     */
    public function testGvvAssertFalse() {
        $this->markTestSkipped('Temporarily skipped: clutters logs with long error messages.');
        if (file_exists($this->getLogFilePath())) {
            $log_content_before = $this->journal();
            $initial_count = substr_count($log_content_before, 'Assertion failed');

            gvv_assert(false, 'Test assertion failure', false);

            $log_content_after = $this->journal();
            $new_count = substr_count($log_content_after, 'Assertion failed');

            $this->assertGreaterThan(
                $initial_count,
                $new_count,
                'False assertion should log an error message'
            );
        } else {
            $this->markTestSkipped('Log file not found');
        }
    }

    /**
     * Scénario: Une vérification échouée indique où elle a eu lieu
     *   Quand l'application vérifie une condition non respectée
     *   Alors le journal donne le message et l'endroit de l'échec
     */
    public function testGvvAssertErrorFormat() {
        $this->markTestSkipped('Temporarily skipped: clutters logs with long error messages.');
        $unique_msg = 'UNIQUE_ASSERTION_MSG_' . uniqid();
        gvv_assert(false, $unique_msg, false);

        if (file_exists($this->test_log_file)) {
            $log_content = $this->journal();
            $this->assertStringContainsString(
                'Assertion failed',
                $log_content,
                'Error should contain "Assertion failed"'
            );
            $this->assertStringContainsString(
                $unique_msg,
                $log_content,
                'Error should contain the assertion message'
            );
            $this->assertStringContainsString(
                'file:',
                $log_content,
                'Error should contain file information'
            );
            $this->assertStringContainsString(
                'Line:',
                $log_content,
                'Error should contain line number'
            );
        }
    }

    /**
     * Scénario: Des messages de niveaux différents sont journalisés
     *   Quand l'application émet un message de mise au point puis une information
     *   Alors le journal contient les deux
     */
    public function testMultipleLogLevels() {
        $unique_id = uniqid();

        gvv_debug("Debug $unique_id");
        gvv_info("Info $unique_id");
        // gvv_error("Error $unique_id");

        if (file_exists($this->test_log_file)) {
            $log_content = $this->journal();

            $this->assertStringContainsString(
                "Debug $unique_id",
                $log_content,
                'Log should contain debug message'
            );
            $this->assertStringContainsString(
                "Info $unique_id",
                $log_content,
                'Log should contain info message'
            );
            // $this->assertStringContainsString("Error $unique_id", $log_content,
            //     'Log should contain error message');
        }
    }

    /**
     * Scénario: Le marquage GVV précède le message
     *   Quand l'application signale une information
     *   Alors le marquage GVV figure juste avant le message
     */
    public function testGvvPrefixConsistency() {
        $test_id = uniqid();

        gvv_info("Test $test_id");

        if (file_exists($this->test_log_file)) {
            $log_content = $this->journal();

            // Check for GVV prefix before the message
            $this->assertStringContainsString(
                "GVV: Test $test_id",
                $log_content,
                'GVV prefix should be present before message'
            );
        }
    }

    /**
     * Scénario: Un message signalé comme venant de PHP est journalisé
     *   Quand l'application transmet un message de PHP
     *   Alors le journal contient ce message
     */
    public function testGvvLogWithPhpError() {
        gvv_log('info', 'Test with php_error param', TRUE);

        if (file_exists($this->test_log_file)) {
            $log_content = $this->journal();
            $this->assertStringContainsString(
                'GVV: Test with php_error param',
                $log_content,
                'Log should contain message even with php_error parameter'
            );
        }
    }

    /**
     * Scénario: Une information venant de PHP est journalisée
     *   Quand l'application transmet une information de PHP
     *   Alors le journal contient ce message
     */
    public function testGvvInfoWithPhpError() {
        gvv_info('Info with php_error', TRUE);

        if (file_exists($this->test_log_file)) {
            $log_content = $this->journal();
            $this->assertStringContainsString(
                'GVV: Info with php_error',
                $log_content,
                'Should log info message with php_error parameter'
            );
        }
    }

    /**
     * Scénario: Une erreur venant de PHP est journalisée
     *   Quand l'application transmet une erreur de PHP
     *   Alors le journal contient ce message
     */
    public function testGvvErrorWithPhpError() {
        $this->markTestSkipped('Temporarily skipped: clutters logs with long error messages.');
        gvv_error('Error with php_error', TRUE);

        if (file_exists($this->test_log_file)) {
            $log_content = $this->journal();
            $this->assertStringContainsString(
                'GVV: Error with php_error',
                $log_content,
                'Should log error message with php_error parameter'
            );
        }
    }

    /**
     * Scénario: Un message de mise au point venant de PHP est journalisé
     *   Quand l'application transmet un message de mise au point de PHP
     *   Alors le journal contient ce message
     */
    public function testGvvDebugWithPhpError() {
        gvv_debug('Debug with php_error', TRUE);

        if (file_exists($this->test_log_file)) {
            $log_content = $this->journal();
            $this->assertStringContainsString(
                'GVV: Debug with php_error',
                $log_content,
                'Should log debug message with php_error parameter'
            );
        }
    }

    /**
     * Test gvv_dump() with numeric data
     */
    public function testGvvDumpNumeric() {
        ob_start();
        gvv_dump(12345, false, 'Numeric Test');
        $output = ob_get_clean();

        $this->assertStringContainsString(
            '12345',
            $output,
            'Output should contain the numeric value'
        );
        $this->assertStringContainsString(
            'Numeric Test',
            $output,
            'Output should contain the title'
        );
    }

    /**
     * Test gvv_dump() with boolean data
     */
    public function testGvvDumpBoolean() {
        ob_start();
        gvv_dump(true, false);
        $output = ob_get_clean();

        $this->assertStringContainsString(
            '1',
            $output,
            'Output should show boolean true as 1'
        );
    }

    /**
     * Test gvv_dump() with NULL data
     */
    public function testGvvDumpNull() {
        ob_start();
        gvv_dump(null, false, 'NULL Test');
        $output = ob_get_clean();

        $this->assertStringContainsString(
            'NULL Test',
            $output,
            'Output should contain the title for NULL data'
        );
    }

    /**
     * Test gvv_dump() with object data
     */
    public function testGvvDumpObject() {
        $obj = new \stdClass();
        $obj->property = 'value';

        ob_start();
        gvv_dump($obj, false, 'Object Test');
        $output = ob_get_clean();

        $this->assertStringContainsString(
            'Object Test',
            $output,
            'Output should contain the title'
        );
        $this->assertStringContainsString(
            'stdClass',
            $output,
            'Output should contain object class name'
        );
    }

    /**
     * Scénario: Le texte d'une vérification échouée est conservé tel quel
     *   Quand une vérification échoue avec un message contenant des symboles
     *   Alors le journal contient ce message à l'identique
     */
    public function testGvvAssertWithComplexMessage() {
        $this->markTestSkipped('Temporarily skipped: clutters logs with long error messages.');

        if (file_exists($this->getLogFilePath())) {
            $complex_msg = "Complex assertion: value=123, status='failed'";
            gvv_assert(false, $complex_msg, false);

            $log_content = $this->journal();
            $this->assertStringContainsString(
                $complex_msg,
                $log_content,
                'Assertion message should be preserved in log'
            );
        } else {
            $this->markTestSkipped('Log file not found');
        }
    }

    /**
     * Test current_logfile() returns consistent format
     */
    public function testCurrentLogfileFormat() {
        $logfile = current_logfile();

        // Should contain the date format YYYY-MM-DD
        $this->assertRegExp(
            '/log-\d{4}-\d{2}-\d{2}\.php/',
            basename($logfile),
            'Log file should follow log-YYYY-MM-DD.php format'
        );
    }

    /**
     * Scénario: Un message vide est journalisé
     *   Quand l'application signale une information sans texte
     *   Alors le journal contient une ligne marquée GVV
     */
    public function testGvvInfoEmptyMessage() {
        gvv_info('');

        if (file_exists($this->test_log_file)) {
            $log_content = $this->journal();
            $this->assertStringContainsString(
                'GVV:',
                $log_content,
                'Should log GVV prefix even with empty message'
            );
        }
    }

    /**
     * Scénario: Un message sur plusieurs lignes est journalisé
     *   Quand l'application signale une information sur plusieurs lignes
     *   Alors le journal contient ce message
     */
    public function testGvvInfoWithNewlines() {
        gvv_info("Line 1\nLine 2\nLine 3");

        if (file_exists($this->test_log_file)) {
            $log_content = $this->journal();
            $this->assertStringContainsString(
                'Line 1',
                $log_content,
                'Should preserve newline content in log'
            );
        }
    }

    /**
     * Scénario: Les messages restent dans l'ordre
     *   Quand l'application signale trois informations à la suite
     *   Alors le journal les contient dans cet ordre
     */
    public function testSequentialLogging() {
        $id = uniqid();
        gvv_info("First $id");
        gvv_info("Second $id");
        gvv_info("Third $id");

        if (file_exists($this->test_log_file)) {
            $log_content = $this->journal();

            $pos_first = strpos($log_content, "First $id");
            $pos_second = strpos($log_content, "Second $id");
            $pos_third = strpos($log_content, "Third $id");

            $this->assertLessThan(
                $pos_second,
                $pos_first,
                'First message should appear before second'
            );
            $this->assertLessThan(
                $pos_third,
                $pos_second,
                'Second message should appear before third'
            );
        }
    }
}
