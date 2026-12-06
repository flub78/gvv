<?php

use PHPUnit\Framework\TestCase;

require_once APPPATH . 'libraries/Gvv_storage.php';
if (!defined('BASEPATH')) {
    define('BASEPATH', true);
}
require_once APPPATH . 'helpers/gvv_paths_helper.php';
require_once APPPATH . 'libraries/Restore_workdir.php';

/**
 * Répertoire de travail d'une restauration et validation des archives de
 * fichiers (doc/design_notes/format_sauvegarde.md §4, règles 1 à 3).
 *
 * Le test travaille dans un répertoire temporaire qui lui est propre,
 * supprimé en tearDown.
 *
 * @feature Sauvegarde et migrations
 */
class RestoreWorkdirTest extends TestCase
{
    private $root;

    protected function setUp(): void
    {
        $this->root = gvv_tmp_path('restore_workdir_test_' . uniqid('', true));
        mkdir($this->root);
        mkdir($this->root . '/source');
        mkdir($this->root . '/workdir');
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->root));
    }

    /** Archive tar.gz construite depuis le répertoire source, avec les options tar données */
    private function archive($name, $tar_args)
    {
        $archive = $this->root . '/' . $name;
        exec('cd ' . escapeshellarg($this->root . '/source') . ' && tar -czf ' . escapeshellarg($archive)
            . ' ' . $tar_args . ' 2>/dev/null', $output, $code);
        $this->assertSame(0, $code, "création de $name");
        return $archive;
    }

    /**
     * Scénario: Les fichiers en transit d'une restauration suivent l'emplacement des fichiers du club
     *   Étant donné une instance dont les fichiers sont à leur emplacement historique
     *   Alors les fichiers en transit d'une restauration sont dans le répertoire des fichiers déposés
     *   Mais quand les fichiers du club sont sortis de la racine web
     *   Alors ils sont dans le répertoire temporaire du club, hors des fichiers déposés
     */
    public function testChemin_SuitLEmplacementDesFichiers()
    {
        Gvv_storage::configurer(null);
        try {
            $this->assertSame(Gvv_storage::racine('uploads') . '/restore/', Restore_workdir::chemin());

            Gvv_storage::configurer(array('data_root' => $this->root . '/donnees', 'club' => 'aeroclub'));
            $chemin = Restore_workdir::chemin();
            $this->assertSame($this->root . '/donnees/clubs/aeroclub/tmp/restore/', $chemin);
            $this->assertDirectoryExists($chemin);
        } finally {
            Gvv_storage::configurer(false);
        }
    }

    /**
     * Scénario: Une archive de fichiers ordinaire est acceptée
     *   Étant donné une sauvegarde des fichiers du club contenant des répertoires et des documents
     *   Quand elle est vérifiée avant restauration
     *   Alors elle est acceptée
     */
    public function testValiderTar_AcceptsOrdinaryArchive()
    {
        mkdir($this->root . '/source/documents');
        file_put_contents($this->root . '/source/documents/a.pdf', 'pdf');
        file_put_contents($this->root . '/source/logo.png', 'png');
        $this->assertNull(Restore_workdir::valider_tar($this->archive('ok.tar.gz', '.'), true));
    }

    /**
     * Scénario: Une archive qui écrirait hors du répertoire des fichiers est refusée
     *   Étant donné une sauvegarde contenant une entrée qui remonte au-dessus de son répertoire
     *   Quand elle est vérifiée avant restauration
     *   Alors elle est refusée avec la raison
     *   Et une archive contenant un lien est refusée aussi
     *   Et une archive illisible est refusée aussi
     */
    public function testValiderTar_RefusesEscapingLinkAndUnreadableArchives()
    {
        file_put_contents($this->root . '/outside.txt', 'x');
        $escaping = $this->archive('escape.tar.gz', '--absolute-names ../outside.txt');
        $this->assertStringContainsString('chemin refusé', (string) Restore_workdir::valider_tar($escaping, true));

        symlink('/etc/passwd', $this->root . '/source/lien');
        $link = $this->archive('link.tar.gz', 'lien');
        $this->assertStringContainsString('lien', (string) Restore_workdir::valider_tar($link, true));

        file_put_contents($this->root . '/broken.tar.gz', 'pas une archive');
        $this->assertStringContainsString('illisible', (string) Restore_workdir::valider_tar($this->root . '/broken.tar.gz', true));
    }

    /**
     * Scénario: Le répertoire de travail ne garde rien d'une restauration
     *   Étant donné un répertoire de travail contenant une archive et des fichiers extraits
     *     dans des sous-répertoires
     *   Quand une nouvelle restauration commence, puis quand elle se termine
     *   Alors le répertoire de travail est vide à chaque fois
     *   Mais le répertoire lui-même est conservé
     *   Et sa protection contre l'accès par le web est conservée
     */
    public function testOuvrirEtVider_EmptyTheWorkdirCompletely()
    {
        $dir = $this->root . '/workdir';
        mkdir($dir . '/extrait/profond', 0777, true);
        file_put_contents($dir . '/archive.zip', 'zip');
        file_put_contents($dir . '/extrait/profond/dump.sql', 'sql');
        file_put_contents($dir . '/.htaccess', 'Require all denied');
        file_put_contents($dir . '/extrait/.htaccess', 'extrait');

        $workdir = new Restore_workdir(array('dir' => $dir));
        $this->assertSame($dir . '/', $workdir->ouvrir());
        $this->assertSame(array('.htaccess'), array_values(array_diff(scandir($dir), array('.', '..'))));

        mkdir($dir . '/config');
        file_put_contents($dir . '/config/cles.php', 'secret');
        $workdir->vider();
        $this->assertDirectoryExists($dir);
        $this->assertSame(array('.htaccess'), array_values(array_diff(scandir($dir), array('.', '..'))));
        $this->assertSame('Require all denied', file_get_contents($dir . '/.htaccess'));
    }
}
