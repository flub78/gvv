<?php

use PHPUnit\Framework\TestCase;

require_once APPPATH . 'libraries/Config_commune.php';

/*
 * Réglages propres à un club restés dans les fichiers de configuration
 * communs d'un hébergement commun. Chaque test travaille sur un répertoire
 * de configuration temporaire, avec les modèles et le registre des
 * paramètres du code.
 *
 * @feature Hébergement multi-clubs
 */
class ConfigCommuneTest extends TestCase
{
    /** Répertoire de configuration temporaire, propre au test */
    private $config;

    protected function setUp(): void
    {
        $this->config = sys_get_temp_dir() . '/gvv_config_commune_test_' . uniqid('', true);
        mkdir($this->config, 0700, true);
        $source = Gvv_storage::racine_code() . '/application/config/';
        foreach (array('club', 'program', 'email', 'google', 'helloasso_crypto', 'newsletter') as $nom) {
            copy("$source$nom.example.php", "{$this->config}/$nom.example.php");
            copy("$source$nom.example.php", "{$this->config}/$nom.php");
        }
        copy($source . 'parametres_registry.php', $this->config . '/parametres_registry.php');
    }

    protected function tearDown(): void
    {
        $this->supprimer($this->config);
    }

    private function supprimer($chemin)
    {
        if (is_file($chemin) || is_link($chemin)) {
            unlink($chemin);
        } elseif (is_dir($chemin)) {
            foreach (scandir($chemin) as $entree) {
                if ($entree !== '.' && $entree !== '..') {
                    $this->supprimer("$chemin/$entree");
                }
            }
            rmdir($chemin);
        }
    }

    private function lire($fichier)
    {
        $config = array();
        include $fichier;
        return $config;
    }

    /** Fichiers et contenus d'un répertoire, pour vérifier qu'il n'a pas changé */
    private function etat_repertoire($repertoire)
    {
        $etat = array();
        foreach (glob("$repertoire/*") ?: array() as $f) {
            $etat[basename($f)] = is_file($f) ? md5_file($f) : 'repertoire';
        }
        return $etat;
    }

    /** Ajoute des valeurs à la fin d'un fichier commun */
    private function personnaliser($nom, array $valeurs)
    {
        $php = '';
        foreach ($valeurs as $cle => $valeur) {
            $php .= "\n\$config['$cle'] = " . var_export($valeur, true) . ';';
        }
        file_put_contents("{$this->config}/$nom.php", $php . "\n", FILE_APPEND);
    }

    /**
     * Scénario: Des fichiers communs aux valeurs du modèle ne signalent rien
     *   Étant donné une installation dont les fichiers communs sont ceux livrés avec GVV
     *   Quand l'opérateur contrôle les fichiers communs
     *   Alors aucun réglage propre à un club n'est signalé
     */
    public function testModelFilesReportNothing()
    {
        $this->assertSame(array(), Config_commune::reglages_de_club($this->config));
    }

    /**
     * Scénario: L'identité d'un club restée dans les fichiers communs est signalée
     *   Étant donné une installation qui ne servait qu'un club
     *   Et dont les fichiers communs ont gardé le nom, l'adresse, le titre, la phrase de chiffrement de ce club
     *     et l'adresse qu'il met en copie de ses emails
     *   Quand l'opérateur contrôle les fichiers communs
     *   Alors chacun de ces réglages est signalé, avec le fichier qui le contient
     */
    public function testClubIdentityIsReported()
    {
        $this->personnaliser('club', array('nom_club' => 'Aéroclub du test', 'adresse_club' => '1 rue du Test'));
        $this->personnaliser('program', array('program_title' => 'Aéroclub du test',
            'passphrase' => 'phrase du club', 'copie_a' => 'bureau@club.example.org'));

        $trouves = Config_commune::reglages_de_club($this->config);

        $this->assertSame(array('adresse_club', 'nom_club'), $trouves['club.php']);
        $this->assertSame(array('copie_a', 'passphrase', 'program_title'), $trouves['program.php']);
    }

    /**
     * Scénario: Les secrets d'un club restés dans les fichiers communs sont signalés sans leur valeur
     *   Étant donné des fichiers communs qui contiennent le compte d'envoi d'emails d'un club, sa clé de SMS,
     *     ses identifiants Google, sa clé de paiement en ligne et la clé de son agenda
     *   Quand l'opérateur contrôle les fichiers communs
     *   Alors chacun de ces secrets est signalé
     *   Et aucune de leurs valeurs n'apparaît
     */
    public function testClubSecretsAreReportedWithoutTheirValue()
    {
        $this->personnaliser('email', array('smtp_user' => 'compte-club', 'smtp_pass' => 'valeur-secrete-1'));
        $this->personnaliser('program', array('brevo_sms_api_key' => 'valeur-secrete-2'));
        $this->personnaliser('google', array('client_secret' => 'valeur-secrete-3'));
        $this->personnaliser('helloasso_crypto', array('helloasso_crypto_key' => 'valeur-secrete-4'));
        file_put_contents($this->config . '/agenda_google.php', "<?php\n\$config['agenda_google_cle'] = 'x';\n");

        $trouves = Config_commune::reglages_de_club($this->config);

        $this->assertSame(array('smtp_pass', 'smtp_user'), $trouves['email.php']);
        $this->assertSame(array('brevo_sms_api_key'), $trouves['program.php']);
        $this->assertSame(array('client_secret'), $trouves['google.php']);
        $this->assertSame(array('helloasso_crypto_key'), $trouves['helloasso_crypto.php']);
        $this->assertSame(array(), $trouves['agenda_google.php']);
        $resume = Config_commune::resume($trouves);
        $this->assertStringContainsString('agenda_google.php', $resume);
        $this->assertStringNotContainsString('valeur-secrete', json_encode($trouves) . $resume);
    }

    /**
     * Scénario: Un choix commun à tous les clubs n'est pas signalé
     *   Étant donné une installation où l'opérateur a activé la gestion des formations et changé la couleur du bandeau pour tous les clubs
     *   Et laissé vide l'adresse du club
     *   Quand l'opérateur contrôle les fichiers communs
     *   Alors aucun de ces réglages n'est signalé
     */
    public function testSharedChoicesAreNotReported()
    {
        $this->personnaliser('program', array('gestion_formations' => true, 'banner_color' => '#123456'));
        $this->personnaliser('club', array('adresse_club' => ''));

        $this->assertSame(array(), Config_commune::reglages_de_club($this->config));
    }

    /**
     * Scénario: L'opérateur range dans un club les réglages restés dans les fichiers communs
     *   Étant donné des fichiers communs qui gardent le nom, le titre, le compte d'envoi d'emails et la clé d'agenda d'un club
     *   Et, dans les mêmes fichiers, un commentaire et un choix commun à tous les clubs calculé à partir de l'environnement
     *   Et un club qui a déjà son propre compte d'envoi d'emails
     *   Quand l'opérateur range ces réglages dans ce club
     *   Alors le club reçoit son nom et son titre
     *   Mais il garde son propre compte d'envoi d'emails
     *   Et les fichiers communs reprennent les valeurs du modèle pour ces réglages
     *   Et le commentaire et le choix commun restent écrits tels quels
     *   Et la clé d'agenda n'est plus dans les fichiers communs
     *   Et une copie des fichiers communs d'origine est gardée hors des fichiers de configuration, lisible du seul serveur
     *   Et plus rien n'est signalé
     *   Et aucune valeur n'apparaît dans le compte rendu
     */
    public function testRangerMovesClubSettingsAndKeepsTheRestAsWritten()
    {
        $this->personnaliser('club', array('nom_club' => 'Aéroclub du test'));
        $this->personnaliser('program', array('program_title' => 'Aéroclub du test'));
        file_put_contents($this->config . '/program.php',
            "// Remarque de l'opérateur\n\$config['gestion_formations'] = getenv('GVV_TEST_ABSENTE') === false;\n",
            FILE_APPEND);
        $this->personnaliser('email', array('smtp_user' => 'compte-commun', 'smtp_pass' => 'valeur-secrete-commune'));
        file_put_contents($this->config . '/agenda_google.php', "<?php\n\$config['agenda_google_cle'] = 'x';\n");
        $club = $this->config . '/club_test/config';
        $copies = $this->config . '/copies';
        mkdir($club, 0700, true);
        file_put_contents("$club/email.php", "<?php\n\$config['smtp_user'] = 'compte-du-club';\n"
            . "\$config['smtp_pass'] = 'secret-du-club';\n");

        $rapport = Config_commune::ranger($this->config, $club, $copies, true);

        $this->assertSame(array('nom_club'), $rapport['club.php']['vers_club']);
        $this->assertSame(array('smtp_pass', 'smtp_user'), $rapport['email.php']['deja_au_club']);
        $this->assertTrue($rapport['agenda_google.php']['cle']);
        $this->assertStringNotContainsString('valeur-secrete', json_encode($rapport));

        $this->assertSame('Aéroclub du test', $this->lire("$club/club.php")['nom_club']);
        $this->assertSame('Aéroclub du test', $this->lire("$club/program.php")['program_title']);
        $this->assertSame('compte-du-club', $this->lire("$club/email.php")['smtp_user']);

        $modele = $this->lire($this->config . '/program.example.php');
        $this->assertSame($modele['program_title'], $this->lire($this->config . '/program.php')['program_title']);
        $programme = file_get_contents($this->config . '/program.php');
        $this->assertStringContainsString("// Remarque de l'opérateur", $programme);
        $this->assertStringContainsString("getenv('GVV_TEST_ABSENTE')", $programme);
        $this->assertEquals($this->lire($this->config . '/email.example.php'), $this->lire($this->config . '/email.php'));
        $this->assertFileNotExists($this->config . '/agenda_google.php');

        $copie = glob("$copies/club.php.*");
        $this->assertCount(1, $copie);
        $this->assertSame('Aéroclub du test', $this->lire($copie[0])['nom_club']);
        $this->assertSame(0640, fileperms($copie[0]) & 0777);
        $this->assertCount(1, glob("$copies/agenda_google.php.*"));
        $this->assertSame(array(), glob($this->config . '/*.avant-multiclubs*'));

        $this->assertSame(array(), Config_commune::reglages_de_club($this->config));
        $this->assertSame(array(), Config_commune::ranger($this->config, $club, $copies, true));
    }

    /**
     * Scénario: Une simulation du rangement ne change rien
     *   Étant donné des fichiers communs qui gardent le titre d'un club
     *   Quand l'opérateur simule le rangement de ces réglages dans un club
     *   Alors il voit le réglage qui serait rangé
     *   Et ni les fichiers communs ni le club ne changent, et aucune copie n'est faite
     */
    public function testRangerDryRunWritesNothing()
    {
        $this->personnaliser('program', array('program_title' => 'Aéroclub du test'));
        $club = $this->config . '/club_test/config';
        $avant = $this->etat_repertoire($this->config);

        $rapport = Config_commune::ranger($this->config, $club, $this->config . '/copies', false);

        $this->assertSame(array('program_title'), $rapport['program.php']['vers_club']);
        $this->assertSame($avant, $this->etat_repertoire($this->config));
        $this->assertDirectoryNotExists($club);
    }

    /**
     * Scénario: Un fichier commun illisible n'est pas tenu pour propre
     *   Étant donné un fichier commun que l'utilisateur qui contrôle ne peut pas lire
     *   Quand l'opérateur contrôle les fichiers communs
     *   Alors ce fichier est signalé comme illisible
     *   Quand il range les réglages dans un club
     *   Alors le rangement est refusé en nommant ce fichier, et rien n'est écrit
     */
    public function testUnreadableSharedFileIsReported()
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('root lit tous les fichiers');
        }
        $this->personnaliser('program', array('program_title' => 'Aéroclub du test'));
        $avant = $this->etat_repertoire($this->config);
        chmod($this->config . '/email.php', 0);

        $trouves = Config_commune::reglages_de_club($this->config);
        $this->assertFalse($trouves['email.php']);
        $this->assertStringContainsString('email.php (illisible)', Config_commune::resume($trouves));

        try {
            Config_commune::ranger($this->config, $this->config . '/club_test/config', $this->config . '/copies', true);
            $this->fail('un fichier illisible aurait dû arrêter le rangement');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('email.php', $e->getMessage());
        } finally {
            chmod($this->config . '/email.php', 0600);
        }
        $this->assertSame($avant, $this->etat_repertoire($this->config));
    }

    /**
     * Scénario: L'opérateur voit les clubs qui perdraient des réglages hérités
     *   Étant donné une plateforme avec deux clubs déclarés en plus de celui qui reçoit les réglages
     *   Et des fichiers communs qui gardent le nom d'un club et son compte d'envoi d'emails
     *   Et l'un des deux autres clubs qui a son propre nom
     *   Quand l'opérateur prépare le rangement de ces réglages
     *   Alors l'autre club est annoncé comme perdant le nom dont il hérite
     *   Mais pas le compte d'envoi d'emails, qu'aucun club n'hérite des fichiers communs
     *   Et le club qui a son propre nom n'est pas cité
     */
    public function testHeirsOfMovedSettingsAreNamed()
    {
        $racine = $this->config . '/racine';
        foreach (array('cible', 'heritier', 'autonome') as $c) {
            mkdir("$racine/clubs/$c/config", 0700, true);
            file_put_contents("$racine/clubs/$c/club_plateforme.php", "<?php return array();\n");
        }
        file_put_contents("$racine/clubs/autonome/config/club.php", "<?php\n\$config['nom_club'] = 'Le sien';\n");
        $this->personnaliser('club', array('nom_club' => 'Aéroclub du test'));
        $this->personnaliser('email', array('smtp_pass' => 'secret'));

        $rapport = Config_commune::ranger($this->config, "$racine/clubs/cible/config", $this->config . '/copies', false);

        $this->assertSame(array('heritier' => 'club.php (nom_club)'),
            Config_commune::heritiers($racine, 'cible', $rapport));
    }
}
