<?php

use PHPUnit\Framework\TestCase;

/**
 * @feature Sauvegarde et migrations
 *
 * Génération du schéma initial d'une installation neuve à partir des
 * migrations (bin/gvv_schema_initial.php), dans la base de travail du poste.
 * La commande est lancée dans un processus à part, comme par un développeur :
 * elle charge les migrations, qui ne peuvent être déclarées qu'une fois par
 * processus. Les fichiers produits sont temporaires ; install/gvv_init.sql
 * n'est jamais modifié.
 */
class SchemaInitialGenerationTest extends TestCase
{
    private $CI;

    /** Fichiers et répertoires temporaires, supprimés même en cas d'échec */
    private $crees = array();

    protected function setUp(): void
    {
        $this->CI = &get_instance();
        $this->CI->load->helper('gvv_paths');
    }

    protected function tearDown(): void
    {
        foreach (array_reverse($this->crees) as $chemin) {
            if (is_dir($chemin)) {
                array_map('unlink', glob($chemin . '/*') ?: array());
                rmdir($chemin);
            } elseif (is_file($chemin)) {
                unlink($chemin);
            }
        }
    }

    private function racine()
    {
        return dirname(__DIR__, 3);
    }

    private function exiger_base_de_travail()
    {
        if (!is_file($this->racine() . '/application/config/schema_db.php')) {
            $this->markTestSkipped('base de travail non préparée (bin/preparer_base_schema.sh)');
        }
        if (!is_executable('/usr/bin/mysqldump') || !is_executable('/usr/bin/mysql')) {
            $this->markTestSkipped('clients MySQL absents');
        }
    }

    private function fichier_temporaire($contenu = null)
    {
        $f = tempnam(sys_get_temp_dir(), 'gvv_schema_test_');
        $this->crees[] = $f;
        if ($contenu !== null) {
            file_put_contents($f, $contenu);
        }
        return $f;
    }

    /** Lance la commande ; renvoie code de retour et sortie */
    private function generer(array $options)
    {
        $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($this->racine() . '/bin/gvv_schema_initial.php');
        foreach ($options as $cle => $valeur) {
            $cmd .= ' ' . escapeshellarg("--$cle=$valeur");
        }
        $env = getenv('GVV_TENANT') ? 'GVV_TENANT=' . escapeshellarg(getenv('GVV_TENANT')) . ' ' : '';
        exec($env . $cmd . ' 2>&1', $sortie, $code);
        return array($code, implode("\n", $sortie));
    }

    /**
     * Scénario: Le schéma initial suit les migrations et ne change plus tant qu'aucune n'est ajoutée
     *   Étant donné le schéma initial en vigueur
     *   Quand le développeur construit le schéma initial à partir des migrations
     *   Alors le schéma produit est au niveau de migration du code
     *   Et il ne contient ni compteur ni mention propre au poste qui l'a produit
     *   Quand il le reconstruit sans avoir ajouté de migration
     *   Alors il obtient exactement le même fichier
     *   Et le schéma initial en vigueur n'a pas été touché
     */
    public function testGeneration_ReachesCodeLevelAndIsStable()
    {
        $this->exiger_base_de_travail();
        $source = $this->racine() . '/install/gvv_init.sql';
        $empreinte = md5_file($source);
        $this->CI->config->load('migration');
        $niveau = (int) $this->CI->config->item('migration_version');
        $premier = $this->fichier_temporaire();
        $second = $this->fichier_temporaire();

        list($code, $sortie) = $this->generer(array('source' => $source, 'destination' => $premier));
        $this->assertSame(0, $code, $sortie);
        $contenu = file_get_contents($premier);
        $this->assertStringContainsString("INSERT INTO `migrations` VALUES ($niveau);", $contenu);
        $this->assertStringNotContainsString('AUTO_INCREMENT=', $contenu);
        $this->assertStringNotContainsString('Server version', $contenu);
        $this->assertStringNotContainsString('/*M!999999', $contenu);

        list($code, $sortie) = $this->generer(array('source' => $premier, 'destination' => $second));
        $this->assertSame(0, $code, $sortie);
        $this->assertSame($contenu, file_get_contents($second), 'deux générations sans nouvelle migration diffèrent');
        $this->assertSame($empreinte, md5_file($source));
    }

    /**
     * Scénario: Une migration en échec laisse le schéma initial intact
     *   Étant donné un schéma initial existant
     *   Et une nouvelle migration qui échoue sur une base neuve
     *   Quand le développeur construit le schéma initial
     *   Alors la construction échoue en nommant la migration et l'erreur de la base
     *   Et le schéma initial existant n'est pas modifié
     */
    public function testFailingMigration_LeavesSchemaUntouched()
    {
        $this->exiger_base_de_travail();
        $migrations = sys_get_temp_dir() . '/gvv_schema_migrations_' . uniqid('', true);
        mkdir($migrations, 0700);
        $this->crees[] = $migrations;
        file_put_contents($migrations . '/001_echec_schema_test.php', '<?php
class Migration_Echec_schema_test extends CI_Migration {
    public function up() { $this->db->query("SELECT * FROM table_absente_du_schema"); }
    public function down() {}
}
');
        $source = $this->fichier_temporaire("CREATE TABLE `migrations` (`version` int(3) NOT NULL);\nINSERT INTO `migrations` VALUES (0);\n");
        $destination = $this->fichier_temporaire("contenu précédent\n");

        list($code, $sortie) = $this->generer(array(
            'source' => $source, 'destination' => $destination,
            'migrations' => $migrations, 'niveau' => '1',
        ));

        $this->assertSame(1, $code, $sortie);
        $this->assertStringContainsString('001_echec_schema_test.php', $sortie);
        $this->assertStringContainsString('table_absente_du_schema', $sortie);
        $this->assertSame("contenu précédent\n", file_get_contents($destination));
        $this->assertSame(array(), glob($destination . '.tmp*'));
    }

    /**
     * Scénario: La base du club ne peut pas servir de base de travail
     *   Étant donné des paramètres de base de travail qui désignent la base du club
     *   Quand le développeur construit le schéma initial
     *   Alors la construction est refusée, car elle viderait la base
     *   Et la base du club est intacte
     */
    public function testClubDatabase_IsRefusedAsWorkDatabase()
    {
        $base_club = $this->CI->db->database;
        $tables = $this->CI->db->query('SHOW TABLES')->num_rows();
        $parametres = $this->fichier_temporaire('<?php return ' . var_export(array(
            'hostname' => 'localhost', 'username' => 'inutilise', 'password' => 'inutilise',
            'database' => $base_club,
        ), true) . ';');
        $destination = $this->fichier_temporaire("contenu précédent\n");

        list($code, $sortie) = $this->generer(array(
            'parametres' => $parametres, 'destination' => $destination,
        ));

        $this->assertSame(1, $code, $sortie);
        $this->assertStringContainsString('base du club', $sortie);
        $this->assertSame("contenu précédent\n", file_get_contents($destination));
        $this->assertSame($tables, $this->CI->db->query('SHOW TABLES')->num_rows());
    }

    /**
     * Scénario: Une base de travail dont le compte voit d'autres bases n'est jamais vidée
     *   Étant donné des paramètres de base de travail dont le compte a aussi accès aux bases des clubs
     *   Quand le développeur construit le schéma initial
     *   Alors la construction est refusée avant de toucher à la moindre base
     *   Et le message dit d'utiliser un compte réservé à la base de travail
     */
    public function testWorkAccountSeeingOtherDatabases_IsRefused()
    {
        if (!is_executable('/usr/bin/mysql')) {
            $this->markTestSkipped('client mysql absent');
        }
        $db = $this->CI->db;
        $tables = $db->query('SHOW TABLES')->num_rows();
        // Compte du club, qui voit sa base : désigné ici comme compte de la base de travail
        $parametres = $this->fichier_temporaire('<?php return ' . var_export(array(
            'hostname' => $db->hostname, 'username' => $db->username, 'password' => $db->password,
            'database' => 'information_schema',
        ), true) . ';');
        chmod($parametres, 0600);
        $destination = $this->fichier_temporaire("contenu précédent\n");

        list($code, $sortie) = $this->generer(array(
            'parametres' => $parametres, 'destination' => $destination,
        ));

        $this->assertSame(1, $code, $sortie);
        $this->assertStringContainsString("voit d'autres bases", $sortie);
        $this->assertStringContainsString($db->database, $sortie);
        $this->assertSame("contenu précédent\n", file_get_contents($destination));
        $this->assertSame($tables, $db->query('SHOW TABLES')->num_rows());
    }

    /**
     * Scénario: Une migration qui crée un objet que l'installation ne sait pas charger est signalée
     *   Étant donné une nouvelle migration qui crée un déclencheur dans la base
     *   Quand le développeur construit le schéma initial
     *   Alors la construction échoue en nommant le déclencheur
     *   Au lieu de produire un schéma initial qui en serait privé
     *   Et le schéma initial existant n'est pas modifié
     */
    public function testMigrationCreatingTrigger_IsReported()
    {
        $this->exiger_base_de_travail();
        $migrations = sys_get_temp_dir() . '/gvv_schema_migrations_' . uniqid('', true);
        mkdir($migrations, 0700);
        $this->crees[] = $migrations;
        file_put_contents($migrations . '/001_declencheur_schema_test.php', '<?php
class Migration_Declencheur_schema_test extends CI_Migration {
    public function up() {
        $this->db->query("CREATE TABLE essai_declencheur (id INT NOT NULL, maj INT NULL)");
        $this->db->query("CREATE TRIGGER trg_essai_schema BEFORE INSERT ON essai_declencheur FOR EACH ROW SET NEW.maj = 1");
    }
    public function down() {}
}
');
        $source = $this->fichier_temporaire("CREATE TABLE `migrations` (`version` int(3) NOT NULL);\nINSERT INTO `migrations` VALUES (0);\n");
        $destination = $this->fichier_temporaire("contenu précédent\n");

        list($code, $sortie) = $this->generer(array(
            'source' => $source, 'destination' => $destination,
            'migrations' => $migrations, 'niveau' => '1',
        ));

        $this->assertSame(1, $code, $sortie);
        $this->assertStringContainsString('déclencheur trg_essai_schema', $sortie);
        $this->assertSame("contenu précédent\n", file_get_contents($destination));
    }

    /**
     * Scénario: Le mot de passe de la base de travail ne passe pas sur la ligne de commande
     *   Étant donné une base de travail protégée par un mot de passe
     *   Quand la construction du schéma lance les outils de la base de données
     *   Alors le mot de passe n'apparaît dans aucune de leurs commandes
     */
    public function testWorkDatabasePassword_NeverOnCommandLine()
    {
        $this->CI->load->library('Generateur_schema');
        $p = array('hostname' => 'localhost', 'username' => 'gvv_schema',
                   'password' => 'mot_de_passe_temoin', 'database' => 'gvv_schema');
        foreach (array('mysql', 'mysqldump') as $client) {
            $commande = Generateur_schema::commande_client($client, '/tmp/options', $p, escapeshellarg($p['database']));
            $this->assertStringNotContainsString('mot_de_passe_temoin', $commande);
            $this->assertStringContainsString('--defaults-extra-file=', $commande);
        }
    }
}
