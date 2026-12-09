<?php

use PHPUnit\Framework\TestCase;

/**
 * @feature Sauvegarde et migrations
 *
 * Restauration des fichiers en ligne de commande (bin/restore_media.sh), dans
 * un répertoire temporaire désigné au script : aucun fichier de l'instance
 * n'est touché.
 */
class RestoreMediaScriptTest extends TestCase
{
    private $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/gvv_restore_media_test_' . uniqid();
        mkdir($this->dir . '/source/photos', 0777, true);
        mkdir($this->dir . '/club/restore', 0777, true);
        mkdir($this->dir . '/club/ancien', 0777, true);
        file_put_contents($this->dir . '/source/photos/asterix.jpg', 'photo');
        file_put_contents($this->dir . '/club/ancien/document.pdf', 'ancien');
        file_put_contents($this->dir . '/club/restore/en_cours.sql', 'transit');
        exec('tar -czf ' . escapeshellarg($this->dir . '/medias.tar.gz') . ' -C ' . escapeshellarg($this->dir . '/source') . ' .');
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    /**
     * Scénario: L'exploitant restaure les fichiers du club depuis une sauvegarde
     *   Étant donné une sauvegarde des fichiers du club
     *   Et un répertoire des fichiers déposés qui contient d'autres fichiers
     *   Quand l'exploitant restaure la sauvegarde en ligne de commande dans ce répertoire
     *   Alors les fichiers de la sauvegarde y sont restaurés
     *   Et les fichiers qui n'étaient pas dans la sauvegarde sont retirés
     *   Mais une restauration en cours n'est pas interrompue
     */
    public function testRestauration_RemplaceLesFichiersDuClub()
    {
        exec('UPLOADS_DIR=' . escapeshellarg($this->dir . '/club') . ' '
            . escapeshellarg(realpath(APPPATH . '../bin/restore_media.sh')) . ' '
            . escapeshellarg($this->dir . '/medias.tar.gz') . ' 2>&1', $sortie, $code);

        $this->assertSame(0, $code, implode("\n", $sortie));
        $this->assertSame('photo', file_get_contents($this->dir . '/club/photos/asterix.jpg'));
        $this->assertDirectoryNotExists($this->dir . '/club/ancien');
        $this->assertFileExists($this->dir . '/club/restore/en_cours.sql');
    }
}
