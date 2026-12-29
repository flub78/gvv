<?php

/**
 * @feature Socle technique
 */

use PHPUnit\Framework\TestCase;

/**
 * Test class for CSV helper functions
 *
 * Tests the csv_file function that generates CSV files from arrays
 */
class CsvHelperTest extends TestCase
{
    protected $CI;

    protected function setUp(): void
    {
        parent::setUp();

        // Create a mock CI instance
        $this->CI = new stdClass();
        $this->CI->load = new stdClass();

        // Mock the helper loading methods
        $this->CI->load->helper = function($helper) {
            // Do nothing - helpers are already loaded
        };

        // Store the mock instance
        $this->setMockCIInstance($this->CI);
    }

    /**
     * Helper to set mock CI instance for get_instance()
     */
    private function setMockCIInstance($instance)
    {
        // Load the helper file which will use get_instance()
        require_once APPPATH . 'helpers/csv_helper.php';
    }

    /**
     * Test CSV generation with basic data (no download)
     *
     * Scénario: Un export contient son titre et ses données
     *   Étant donné un tableau de personnes et un titre
     *   Quand on l'exporte pour un tableur
     *   Alors le titre et toutes les valeurs sont présents
     */
    public function testCsvFileBasicData()
    {
        $data = [
            ['name' => 'John', 'age' => 30],
            ['name' => 'Jane', 'age' => 25]
        ];

        $result = csv_file('test', $data, false, false);

        // Check title is included
        $this->assertStringContainsString('test;', $result);

        // Check data is present
        $this->assertStringContainsString('John;', $result);
        $this->assertStringContainsString('Jane;', $result);
        $this->assertStringContainsString('30;', $result);
        $this->assertStringContainsString('25;', $result);
    }

    /**
     * Test CSV generation with header row
     *
     * Scénario: Un export peut commencer par le nom des colonnes
     *   Étant donné un tableau de personnes
     *   Quand on l'exporte en demandant le nom des colonnes
     *   Alors les noms des colonnes et les données sont présents
     */
    public function testCsvFileWithHeader()
    {
        $data = [
            ['name' => 'John', 'age' => 30],
            ['name' => 'Jane', 'age' => 25]
        ];

        $result = csv_file('test', $data, false, true);

        // Check header is included
        $this->assertStringContainsString('name;', $result);
        $this->assertStringContainsString('age;', $result);

        // Check data is present
        $this->assertStringContainsString('John;', $result);
        $this->assertStringContainsString('Jane;', $result);
    }

    /**
     * Test CSV generation with numeric values
     *
     * Scénario: Les prix exportés utilisent la virgule décimale
     *   Étant donné un tableau de prix et de quantités
     *   Quand on l'exporte pour un tableur
     *   Alors les prix utilisent la virgule décimale
     *   Et les quantités entières sont inchangées
     */
    public function testCsvFileNumericValues()
    {
        $data = [
            ['price' => 10.50, 'quantity' => 3],
            ['price' => 25.75, 'quantity' => 2]
        ];

        $result = csv_file('prices', $data, false, false);

        // Check that decimal points are converted to commas (trailing zeros are not preserved)
        $this->assertStringContainsString('10,5;', $result);
        $this->assertStringContainsString('25,75;', $result);

        // Check integer values
        $this->assertStringContainsString('3;', $result);
        $this->assertStringContainsString('2;', $result);
    }

    /**
     * Test CSV generation with empty data
     *
     * Scénario: Exporter un tableau vide ne donne que le titre
     *   Étant donné un tableau sans données et un titre
     *   Quand on l'exporte pour un tableur
     *   Alors le titre est présent
     */
    public function testCsvFileEmptyData()
    {
        $data = [];

        $result = csv_file('empty', $data, false, false);

        // Should only contain the title
        $this->assertStringContainsString('empty;', $result);
    }

    /**
     * Test CSV generation without title
     *
     * Scénario: Un export peut se passer de titre
     *   Étant donné un tableau de personnes sans titre
     *   Quand on l'exporte pour un tableur
     *   Alors toutes les valeurs sont présentes
     */
    public function testCsvFileNoTitle()
    {
        $data = [
            ['name' => 'John', 'age' => 30]
        ];

        $result = csv_file('', $data, false, false);

        // Should contain data
        $this->assertStringContainsString('John;', $result);
        $this->assertStringContainsString('30;', $result);
    }

    /**
     * Test CSV generation with mixed data types
     *
     * Scénario: Un export accepte des textes, des nombres et des décimales
     *   Étant donné un tableau qui mélange des noms, des nombres et des prix
     *   Quand on l'exporte pour un tableur
     *   Alors chaque valeur est présente sous sa forme habituelle
     */
    public function testCsvFileMixedDataTypes()
    {
        $data = [
            ['name' => 'Test', 'value' => 123, 'price' => 45.67, 'active' => true],
            ['name' => 'Test2', 'value' => 456, 'price' => 78.90, 'active' => false]
        ];

        $result = csv_file('mixed', $data, false, false);

        // Check string values
        $this->assertStringContainsString('Test;', $result);
        $this->assertStringContainsString('Test2;', $result);

        // Check numeric values
        $this->assertStringContainsString('123;', $result);
        $this->assertStringContainsString('456;', $result);

        // Check decimal values (with comma, trailing zeros not preserved)
        $this->assertStringContainsString('45,67;', $result);
        $this->assertStringContainsString('78,9;', $result);
    }

    /**
     * Test that lines end with newline characters
     *
     * Scénario: Chaque ligne du tableau occupe une ligne de l'export
     *   Étant donné un tableau de deux personnes et un titre
     *   Quand on l'exporte pour un tableur
     *   Alors le titre et chaque personne sont sur des lignes différentes
     */
    public function testCsvFileLineEndings()
    {
        $data = [
            ['name' => 'John'],
            ['name' => 'Jane']
        ];

        $result = csv_file('test', $data, false, false);

        // Check that lines end with \n
        $lines = explode("\n", $result);
        $this->assertGreaterThan(2, count($lines)); // Title + data rows
    }

    /**
     * Parse CSV text with a real RFC 4180 reader (';' separator)
     */
    private function parseCsv($text)
    {
        $records = array();
        $fh = fopen('php://memory', 'r+');
        fwrite($fh, $text);
        rewind($fh);
        while (($record = fgetcsv($fh, 0, ';', '"', '')) !== false) {
            $records[] = $record;
        }
        fclose($fh);
        return $records;
    }

    /**
     * csv_escape_cell() quotes only values containing ; " or a line break
     *
     * Scénario: Seules les valeurs ambiguës sont mises entre guillemets
     *   Étant donné des valeurs simples et d'autres qui contiennent un point-virgule, un guillemet ou un retour à la ligne
     *   Quand on les exporte pour un tableur
     *   Alors seules les secondes sont mises entre guillemets
     */
    public function testCsvEscapeCell()
    {
        $this->assertSame('plain value', csv_escape_cell('plain value'));
        $this->assertSame('12,50', csv_escape_cell('12,50'));
        $this->assertSame('', csv_escape_cell(null));
        $this->assertSame('"a;b"', csv_escape_cell('a;b'));
        $this->assertSame('"say ""hi"""', csv_escape_cell('say "hi"'));
        $this->assertSame("\"line1\nline2\"", csv_escape_cell("line1\nline2"));
    }

    /**
     * Plain values keep the historical "a; b; c; " layout byte for byte
     *
     * Scénario: La présentation habituelle des exports est conservée
     *   Étant donné une ligne avec un numéro, une date et un montant
     *   Quand on l'exporte pour un tableur
     *   Alors elle garde exactement la présentation connue des utilisateurs
     */
    public function testCsvSpacedLineKeepsHistoricalLayout()
    {
        $this->assertSame("12; 01/01/2026; 198,56; \n", csv_spaced_line(array(12, '01/01/2026', '198,56')));
    }

    /**
     * Regression: a multi-line value (bank transfer motive) must not split
     * the record; the space following the separator stays inside the quotes
     * so that the quote opens the field.
     *
     * Scénario: Un texte sur plusieurs lignes ne coupe pas une ligne de l'export
     *   Étant donné une opération bancaire dont le motif occupe plusieurs lignes
     *   Quand on l'exporte et on relit le fichier
     *   Alors l'opération occupe une seule ligne du tableau
     *   Et son motif est complet
     */
    public function testCsvSpacedLineMultiLineValueParsesAsOneRecord()
    {
        $description = "DATE: 04/01/2026\nMOTIF: cotisation; \"junior\"";
        $records = $this->parseCsv(csv_spaced_line(array('38007', $description, '100,00')));

        $this->assertCount(1, $records, 'The multi-line value must not split the record');
        $this->assertSame('38007', $records[0][0]);
        $this->assertSame(' ' . $description, $records[0][1]);
        $this->assertSame(' 100,00', $records[0][2]);
    }

    /**
     * A special character in the first cell is quoted without a leading space
     *
     * Scénario: Une valeur ambiguë en première colonne reste lisible
     *   Étant donné une ligne dont la première valeur contient un point-virgule
     *   Quand on l'exporte pour un tableur
     *   Alors cette valeur est mise entre guillemets, sans espace devant
     */
    public function testCsvSpacedLineFirstCellHasNoLeadingSpace()
    {
        $this->assertSame("\"a;b\"; c; \n", csv_spaced_line(array('a;b', 'c')));
    }

    /**
     * Regression: csv_file() quotes multi-line / semicolon values
     *
     * Scénario: Un libellé sur plusieurs lignes est relu en entier
     *   Étant donné un tableau dont un libellé contient un retour à la ligne et un point-virgule
     *   Quand on l'exporte et on relit le fichier
     *   Alors le libellé et le montant sont intacts
     */
    public function testCsvFileQuotesSpecialValues()
    {
        $data = [
            ['Libellé', 'Montant'],
            ["Virement\nMOTIF: licence; junior", 12.5],
        ];

        $records = $this->parseCsv(csv_file('Titre', $data, false));

        // title, header, one data row (+ empty trailing field from the final ';')
        $this->assertCount(3, $records);
        $this->assertSame("Virement\nMOTIF: licence; junior", $records[2][0]);
        $this->assertSame('12,5', $records[2][1]);
    }
}
