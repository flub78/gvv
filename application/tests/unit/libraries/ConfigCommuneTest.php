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
        foreach (glob($this->config . '/*') as $fichier) {
            unlink($fichier);
        }
        rmdir($this->config);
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
}
