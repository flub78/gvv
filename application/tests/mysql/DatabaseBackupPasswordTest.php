<?php

use PHPUnit\Framework\TestCase;

/**
 * @feature Sauvegarde et migrations
 *
 * Sauvegarde de la base lancée depuis GVV (bibliothèque Database) : le mot de
 * passe de la base ne doit jamais apparaître sur la ligne de commande de
 * mysqldump, visible de tout utilisateur du serveur, ni dans les journaux.
 */
class DatabaseBackupPasswordTest extends TestCase
{
    private $CI;

    /** Fichiers créés par le test, supprimés même en cas d'échec */
    private $crees = array();

    protected function setUp(): void
    {
        if (!is_executable('/usr/bin/mysqldump')) {
            $this->markTestSkipped('mysqldump absent');
        }
        $this->CI = &get_instance();
        $this->CI->load->helper('gvv_paths');
        $this->CI->load->library('Database');
    }

    protected function tearDown(): void
    {
        foreach ($this->crees as $fichier) {
            if (is_file($fichier)) {
                unlink($fichier);
            }
        }
    }

    /** Fichiers d'options présents dans le répertoire temporaire du club */
    private function fichiers_options()
    {
        return glob(rtrim(gvv_tmp_path(), '/') . '/mysql_*') ?: array();
    }

    /**
     * Scénario: Une sauvegarde lancée depuis GVV ne divulgue pas le mot de passe de la base
     *   Étant donné une base protégée par un mot de passe
     *   Quand un administrateur sauvegarde la base sur le serveur
     *   Alors une sauvegarde de la base est produite
     *   Et le mot de passe n'apparaît pas dans la commande lancée
     *   Et aucun fichier contenant le mot de passe ne reste sur le serveur
     */
    public function testBackup_PasswordNeverOnCommandLine()
    {
        $password = (string) $this->CI->db->password;
        $this->assertNotSame('', $password, 'la base de test doit avoir un mot de passe');
        $avant = $this->fichiers_options();

        $options = $this->CI->database->fichier_options_mysql();
        $this->crees[] = $options;
        $this->assertSame(0600, fileperms($options) & 0777);
        $this->assertStringContainsString($password, file_get_contents($options));
        $commande = $this->CI->database->commande_mysqldump('/usr/bin/mysqldump', $options, 'x.sql');
        $this->assertFalse(strpos($commande, $password) !== false, 'mot de passe dans la commande');
        unlink($options);

        $zip = $this->CI->database->backup_to_server();
        $this->crees[] = $zip;
        $this->assertFileExists($zip);
        $this->assertGreaterThan(1000, filesize($zip));
        $this->assertSame($avant, $this->fichiers_options(), 'fichier d\'options resté sur le serveur');
    }

    /**
     * Scénario: Une sauvegarde qui échoue ne laisse aucun fichier partiel
     *   Étant donné une base de données que l'outil d'export ne peut pas lire
     *   Quand l'administrateur lance une sauvegarde sur le serveur
     *   Alors l'échec lui est signalé
     *   Et aucun fichier n'a été ajouté parmi les sauvegardes du club
     */
    public function testFailedServerBackup_LeavesNoPartialFile()
    {
        $dir = gvv_backup_path();
        $avant = glob($dir . '*') ?: array();
        $base = $this->CI->db->database;
        $this->CI->db->database = 'gvv_base_inexistante_' . uniqid();
        try {
            $this->CI->database->backup_to_server();
            $this->fail('la sauvegarde aurait dû échouer');
        } catch (Exception $e) {
            $this->assertStringContainsString('mysqldump failed', $e->getMessage());
        } finally {
            $this->CI->db->database = $base;
            // Ce test ne laisse rien, même si le code testé est fautif
            $this->crees = array_merge($this->crees,
                array_diff(glob($dir . '*') ?: array(), $avant));
        }
        $this->assertSame($avant, glob($dir . '*') ?: array(),
            'fichier partiel resté parmi les sauvegardes');
    }

    /**
     * Scénario: Les outils de développement transmettent le mot de passe de la base sans le divulguer
     *   Étant donné un outil qui exporte ou recharge la base sur le serveur
     *   Et un mot de passe de base contenant des guillemets et des barres obliques
     *   Quand l'outil prépare la connexion à la base
     *   Alors le client de la base retrouve ce mot de passe exactement
     *   Et il se connecte à la base avec le vrai mot de passe
     */
    public function testExplicitPassword_ReadBackExactlyByMysqlClient()
    {
        if (!is_executable('/usr/bin/mysql')) {
            $this->markTestSkipped('client mysql absent');
        }
        $special = 'a"b\\c\'d e';
        $options = $this->CI->database->fichier_options_mysql($special);
        $this->crees[] = $options;
        $this->assertSame(0600, fileperms($options) & 0777);
        $lu = shell_exec('/usr/bin/mysql --defaults-extra-file=' . escapeshellarg($options) . ' --print-defaults 2>&1');
        $this->assertStringContainsString('--password=' . $special, (string) $lu);
        unlink($options);

        $options = $this->CI->database->fichier_options_mysql((string) $this->CI->db->password);
        $this->crees[] = $options;
        exec('/usr/bin/mysql --defaults-extra-file=' . escapeshellarg($options)
            . ' -h' . escapeshellarg($this->CI->db->hostname)
            . ' -u' . escapeshellarg($this->CI->db->username)
            . ' -e ' . escapeshellarg('SELECT 1') . ' 2>&1', $sortie, $code);
        $this->assertSame(0, $code, implode("\n", $sortie));
    }
}
