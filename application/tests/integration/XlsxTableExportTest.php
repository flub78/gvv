<?php

/**
 * @feature Exports
 */

use PHPUnit\Framework\TestCase;

/**
 * PHPUnit tests for GVVMetadata::xlsx_table() and the "xlsx" mode of
 * array_field().
 *
 * See doc/design_notes/exports_feuille_de_calcul_design.md — unlike the
 * existing csv/pdf export, xlsx mode must keep values typed (float, int)
 * instead of pre-formatted display strings, so the operator can compute on
 * the exported data directly in the spreadsheet.
 */
class XlsxTableExportTest extends TestCase
{
    private $gvvmetadata;

    public function setUp(): void
    {
        $CI = get_instance();
        $CI->load->helper('form');
        $CI->load->helper('download');

        if (!class_exists('GVVMetadata')) {
            require_once APPPATH . 'libraries/MetaData.php';
            require_once APPPATH . 'libraries/Gvvmetadata.php';
        }

        $this->gvvmetadata = new GVVMetadata();
    }

    private function callArrayField($table, $field, $value, &$row, $mode)
    {
        $method = new ReflectionMethod('GVVMetadata', 'array_field');
        $method->setAccessible(true);
        return $method->invokeArgs($this->gvvmetadata, array($table, $field, $value, &$row, $mode));
    }

    /**
     * A 'currency' field must come back as a real float in xlsx mode (not the
     * "12,50" formatted string csv mode produces), while csv mode is
     * unaffected.
     *
     * Scénario: Les montants restent des nombres dans un export pour tableur
     *   Étant donné une liste de comptes avec un montant
     *   Quand on l'exporte au format Excel puis au format texte
     *   Alors le montant est un nombre dans le premier
     *   Et il est un texte mis en forme dans le second
     */
    public function testCurrencyFieldIsTypedFloatInXlsxMode()
    {
        $row = ['debit' => '1234.5'];

        $xlsx_value = $this->callArrayField('vue_comptes', 'debit', '1234.5', $row, 'xlsx');
        $this->assertIsFloat($xlsx_value, "xlsx mode should return a float for a currency field");
        $this->assertEqualsWithDelta(1234.5, $xlsx_value, 0.001);

        $csv_value = $this->callArrayField('vue_comptes', 'debit', '1234.5', $row, 'csv');
        $this->assertIsString($csv_value, "csv mode should still return a formatted string (unchanged behaviour)");
    }

    /**
     * A 'boolean' field must come back as an int 0/1 in xlsx mode (the
     * underlying xlsx writer has no boolean cell type and silently drops
     * unrecognised PHP types).
     *
     * Scénario: Les réponses oui ou non sont exportées en chiffres
     *   Étant donné des vols pour lesquels une case est cochée ou non
     *   Quand on les exporte au format Excel
     *   Alors la case vaut 1 si elle est cochée et 0 sinon
     */
    public function testBooleanFieldIsTypedIntInXlsxMode()
    {
        $row = [];
        $this->assertSame(1, $this->callArrayField('volsp', 'vpdc', 1, $row, 'xlsx'));
        $this->assertSame(0, $this->callArrayField('volsp', 'vpdc', 0, $row, 'xlsx'));
    }

    /**
     * Empty/null values must come back as an empty string in xlsx mode
     * (rather than "0.0" or similar) so cells stay genuinely blank.
     *
     * Scénario: Une valeur absente laisse la case vide dans l'export
     *   Étant donné un compte sans montant
     *   Quand on l'exporte au format Excel
     *   Alors la case est vide
     */
    public function testEmptyValueIsEmptyStringInXlsxMode()
    {
        $row = ['debit' => ''];
        $this->assertSame('', $this->callArrayField('vue_comptes', 'debit', '', $row, 'xlsx'));
    }

    /**
     * xlsx_table() builds its workbook via xlsx_workbook(), which must
     * produce a valid xlsx (zip) binary: PK signature, non-trivial size.
     * Tested through xlsx_workbook() directly (no downloadAs()/headers), see
     * xlsx_table()'s own doc comment for why the two are split.
     *
     * Scénario: Un export pour tableur produit un fichier complet
     *   Étant donné une liste de comptes avec des débits et des crédits
     *   Quand on l'exporte au format Excel
     *   Alors un fichier Excel est obtenu et n'est pas vide
     */
    public function testXlsxTableProducesValidWorkbook()
    {
        $data = [
            ['debit' => '100.00', 'credit' => '0.00'],
            ['debit' => '0.00', 'credit' => '50.25'],
        ];

        list($xlsx, $filename) = $this->gvvmetadata->xlsx_workbook('vue_comptes', $data, [
            'title' => 'Test export xlsx',
            'fields' => ['debit', 'credit'],
        ]);
        $content = (string) $xlsx;

        $this->assertStringStartsWith('PK', $content, "xlsx_workbook() output should be a valid zip/xlsx binary (PK signature)");
        $this->assertGreaterThan(1000, strlen($content), "generated xlsx should not be empty/truncated");
        $this->assertStringEndsWith('.xlsx', $filename, "filename should have an .xlsx extension");
    }

    /**
     * Read one entry of an in-memory zip (xlsx) by walking its local file
     * headers — the zip extension is not available on every PHP build used
     * by the project (e.g. the 7.4 environment).
     */
    private function readZipEntry($zip, $name)
    {
        $offset = 0;
        while (($pos = strpos($zip, "PK\x03\x04", $offset)) !== false) {
            $h = unpack('vversion/vflags/vmethod/vtime/vdate/Vcrc/Vcsize/Vsize/vnamelen/vextralen', substr($zip, $pos + 4, 26));
            $entry = substr($zip, $pos + 30, $h['namelen']);
            $data_start = $pos + 30 + $h['namelen'] + $h['extralen'];
            if ($entry === $name) {
                $data = substr($zip, $data_start, $h['csize']);
                return $h['method'] == 8 ? gzinflate($data) : $data;
            }
            $offset = $data_start + $h['csize'];
        }
        $this->fail("zip entry $name not found");
    }

    /**
     * Regression: a title containing a date (jj/mm/aaaa) was used as sheet
     * name, but '/' (like \ ? * [ ] :) is forbidden there — Excel reports the
     * file as corrupted.
     *
     * Scénario: Un titre contenant une date ne rend pas le fichier illisible
     *   Étant donné une balance dont le titre contient une date et des symboles interdits dans un tableur
     *   Quand on l'exporte au format Excel
     *   Alors le nom de la feuille et celui du fichier ne contiennent plus ces symboles
     */
    public function testSheetNameDropsForbiddenCharacters()
    {
        $data = [['debit' => '100.00', 'credit' => '0.00']];
        list($xlsx, $filename) = $this->gvvmetadata->xlsx_workbook('vue_comptes', $data, [
            'title' => 'Balance=30/09/2026 [test]: a?b*',
            'fields' => ['debit', 'credit'],
        ]);

        $workbook = $this->readZipEntry((string) $xlsx, 'xl/workbook.xml');
        $this->assertRegExp('/<sheet name="([^"]*)"/', $workbook);
        preg_match('/<sheet name="([^"]*)"/', $workbook, $m);
        $this->assertNotRegExp('#[\\\\/?*\[\]:]#', $m[1], "sheet name must not contain forbidden characters");
        $this->assertStringNotContainsString('/', $filename, "filename must not contain a path separator");
    }

    /**
     * xlsx_file() (csv_helper, xlsx counterpart of csv_file()): title row,
     * bold and frozen header row, amounts kept as numbers.
     *
     * Scénario: Un export pour tableur garde les titres visibles et les montants calculables
     *   Étant donné une liste de relances avec un sous-titre, des titres de colonnes et un montant
     *   Quand on l'exporte au format Excel
     *   Alors les titres de colonnes restent visibles quand on fait défiler
     *   Et le montant est un nombre
     */
    public function testXlsxFileKeepsNumbersAndFreezesHeader()
    {
        get_instance()->load->helper('csv');
        $data = [
            ['Sous-titre'],
            [],
            ['Nom', 'Solde'],
            ['Dupont Jean', -12.5],
        ];

        $xlsx = xlsx_file('Relances test', $data, 2, false);
        $sheet = $this->readZipEntry((string) $xlsx, 'xl/worksheets/sheet1.xml');

        // title row + 2 rows before the header: header on row 4, frozen below
        $this->assertRegExp('/<pane [^>]*topLeftCell="A5"[^>]*state="frozen"/', $sheet);
        // the amount is an unstyled numeric cell, not a string
        $this->assertRegExp('/<c r="B5"><v>-12\.5<\/v><\/c>/', $sheet);
    }
}
