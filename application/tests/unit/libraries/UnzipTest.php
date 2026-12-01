<?php

use PHPUnit\Framework\TestCase;

/**
 * @feature Sauvegarde et migrations
 *
 * Tests de l'extraction des archives de sauvegarde (bibliothèque Unzip).
 * Chaque test crée ses archives et ses répertoires dans un dossier temporaire
 * propre, supprimé en fin de test même en cas d'échec.
 */
class UnzipTest extends TestCase
{
    private $root;
    private $target;

    protected function setUp(): void
    {
        if (!class_exists('ZipArchive')) {
            $this->markTestSkipped('Extension zip absente');
        }
        require_once APPPATH . 'libraries/Unzip.php';
        $this->root = sys_get_temp_dir() . '/gvv_unzip_test_' . uniqid();
        $this->target = $this->root . '/target';
        mkdir($this->target, 0777, true);
    }

    protected function tearDown(): void
    {
        $this->remove_tree($this->root);
    }

    private function remove_tree($path)
    {
        if (!$path || !file_exists($path) && !is_link($path)) {
            return;
        }
        if (is_dir($path) && !is_link($path)) {
            foreach (scandir($path) as $entry) {
                if ($entry !== '.' && $entry !== '..') {
                    $this->remove_tree($path . '/' . $entry);
                }
            }
            rmdir($path);
        } else {
            unlink($path);
        }
    }

    /**
     * Crée une archive zip contenant les entrées données (nom => contenu).
     */
    private function make_zip(array $entries)
    {
        $zip_path = $this->root . '/archive_' . uniqid() . '.zip';
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($zip_path, ZipArchive::CREATE) === true);
        foreach ($entries as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();
        return $zip_path;
    }

    /**
     * Scénario: Une sauvegarde normale est entièrement restaurée
     *   Étant donné une sauvegarde contenant le contenu de la base et des fichiers rangés dans des sous-dossiers
     *   Quand l'administrateur la restaure
     *   Alors le contenu de la base et les fichiers sont disponibles pour la restauration
     */
    public function testExtract_RegularArchive_ExtractsAllEntries()
    {
        $zip = $this->make_zip(array(
            'gvv_backup.sql' => 'SELECT 1;',
            'config/club.php' => '<?php // club',
        ));

        $unzip = new Unzip();
        $result = $unzip->extract($zip, $this->target);

        $this->assertIsArray($result);
        $this->assertSame('SELECT 1;', file_get_contents($this->target . '/gvv_backup.sql'));
        $this->assertFileExists($this->target . '/config/club.php');
    }

    /**
     * Scénario: Une sauvegarde piégée ne peut pas écrire hors de la zone de restauration
     *   Étant donné une sauvegarde fabriquée dont un fichier vise un dossier parent
     *   Quand un administrateur la restaure
     *   Alors la sauvegarde est refusée avec un message d'erreur
     *   Et aucun fichier n'est écrit, ni hors de la zone de restauration ni dedans
     */
    public function testExtract_ParentTraversalEntry_RefusesWholeArchive()
    {
        $zip = $this->make_zip(array(
            'gvv_backup.sql' => 'SELECT 1;',
            '../evil.php' => '<?php echo "pwned";',
        ));

        $unzip = new Unzip();
        $result = $unzip->extract($zip, $this->target);

        $this->assertFalse($result);
        $this->assertFileNotExists($this->root . '/evil.php');
        $this->assertFileNotExists($this->target . '/gvv_backup.sql');
        $this->assertStringContainsString('../evil.php', $unzip->error_string('', ''));
    }

    /**
     * Scénario: Les chemins piégés sous toutes leurs formes sont refusés
     *   Étant donné une sauvegarde fabriquée dont un fichier vise un emplacement hors de la zone de restauration
     *   Quand un administrateur la restaure
     *   Alors la sauvegarde est refusée
     *
     * @dataProvider unsafeNamesProvider
     */
    public function testExtract_UnsafeEntryName_IsRefused($name)
    {
        $zip = $this->make_zip(array('gvv_backup.sql' => 'SELECT 1;', $name => 'x'));

        $unzip = new Unzip();

        $this->assertFalse($unzip->extract($zip, $this->target));
        $this->assertFileNotExists($this->target . '/gvv_backup.sql');
    }

    public function unsafeNamesProvider()
    {
        return array(
            'parent in subfolder' => array('config/../../evil.php'),
            'backslash parent'    => array('..\\evil.php'),
            'absolute path'       => array('/tmp/gvv_unzip_evil.php'),
            'drive letter'        => array('C:/evil.php'),
        );
    }

    /**
     * Scénario: Un lien vers l'extérieur présent dans la zone de restauration n'est pas suivi
     *   Étant donné une zone de restauration contenant un lien vers un dossier extérieur
     *   Et une sauvegarde dont un fichier passe par ce lien
     *   Quand un administrateur la restaure
     *   Alors la sauvegarde est refusée
     *   Et rien n'est écrit dans le dossier extérieur
     */
    public function testExtract_EntryThroughExistingSymlink_IsRefused()
    {
        $outside = $this->root . '/outside';
        mkdir($outside);
        symlink($outside, $this->target . '/link');
        $zip = $this->make_zip(array('link/evil.php' => 'x'));

        $unzip = new Unzip();

        $this->assertFalse($unzip->extract($zip, $this->target));
        $this->assertFileNotExists($outside . '/evil.php');
    }
}
