<?php

use PHPUnit\Framework\TestCase;

/**
 * @feature Sauvegarde et migrations
 *
 * Sauvegarde planifiée de la base (tools/autobackup.py), écrite dans un
 * répertoire temporaire désigné au script : les sauvegardes de l'instance ne
 * sont pas touchées.
 */
class AutobackupScriptTest extends TestCase
{
    private $dir;

    protected function setUp(): void
    {
        exec('python3 -c "import MySQLdb" 2>/dev/null', $sortie, $retour);
        if ($retour !== 0) {
            $this->markTestSkipped('module Python MySQLdb absent');
        }
        $this->dir = sys_get_temp_dir() . '/gvv_autobackup_test_' . uniqid();
        mkdir($this->dir, 0700);
    }

    protected function tearDown(): void
    {
        if ($this->dir) {
            exec('rm -rf ' . escapeshellarg($this->dir));
        }
    }

    /** Fichiers d'options temporaires du script présents dans le répertoire temporaire */
    private function fichiers_options()
    {
        return glob(sys_get_temp_dir() . '/gvv_mysqldump_*') ?: array();
    }

    /**
     * Scénario: La sauvegarde planifiée ne divulgue pas le mot de passe de la base
     *   Étant donné une instance dont la base est protégée par un mot de passe
     *   Quand la sauvegarde planifiée de la base s'exécute
     *   Alors une sauvegarde complète de la base est produite
     *   Et le mot de passe n'apparaît ni dans la commande lancée ni dans le compte rendu de la sauvegarde
     *   Et aucun fichier contenant le mot de passe ne reste sur le serveur
     */
    public function testSauvegarde_SansDivulgationDuMotDePasse()
    {
        // Paramètres de connexion de l'instance (fichier non suivi par git)
        $active_group = 'default';
        include APPPATH . 'config/database.php';
        $db = (object) $db[$active_group];
        $options_avant = $this->fichiers_options();

        $env = 'BACKUP_DIR=' . escapeshellarg($this->dir)
            . ' DB_NAME=' . escapeshellarg($db->database)
            . ' DB_USER=' . escapeshellarg($db->username)
            . ' DB_HOST=' . escapeshellarg($db->hostname);
        // Le mot de passe passe par l'environnement du test, pas par cette ligne de commande
        putenv('DB_PASSWORD=' . $db->password);
        try {
            exec("$env python3 " . escapeshellarg(FCPATH . 'tools/autobackup.py') . ' 2>&1', $sortie, $retour);
        } finally {
            putenv('DB_PASSWORD');
        }
        $compte_rendu = implode("\n", $sortie);

        $this->assertSame(0, $retour, 'la sauvegarde a échoué');
        $archives = glob($this->dir . '/*.zip');
        $this->assertCount(1, $archives, 'une archive de sauvegarde');
        exec('unzip -p ' . escapeshellarg($archives[0]), $dump);
        $this->assertGreaterThan(0, count(preg_grep('/^CREATE TABLE `migrations`/', $dump)), 'sauvegarde complète');

        $this->assertNotSame('', (string) $db->password, 'la base de test a un mot de passe');
        // Assertions qui ne recopient pas le compte rendu : un échec ne doit pas afficher le mot de passe
        $this->assertFalse(strpos($compte_rendu, $db->password) !== false, 'le mot de passe apparaît dans le compte rendu');
        $this->assertFalse(strpos($compte_rendu, '--password') !== false, 'le mot de passe est passé en argument');
        $this->assertSame($options_avant, $this->fichiers_options());
    }
}
