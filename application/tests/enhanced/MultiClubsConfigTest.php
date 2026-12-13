<?php

use PHPUnit\Framework\TestCase;

require_once APPPATH . 'config/constants.php';
require_once APPPATH . 'libraries/Resolveur_club.php';
require_once BASEPATH . 'core/Config.php';
require_once BASEPATH . 'core/Loader.php';
require_once APPPATH . 'core/MY_Config.php';
require_once APPPATH . 'core/MY_Loader.php';

/*
 * @feature Hébergement multi-clubs
 */
class MultiClubsConfigTest extends TestCase
{
    /** Racine de données temporaire, propre au test */
    private $racine;

    /** Configuration globale avant le test, restaurée à l'identique après */
    private $sauvegarde = array();

    protected function setUp(): void
    {
        $config =& get_config();
        $this->sauvegarde = $config;

        $this->racine = sys_get_temp_dir() . '/gvv_multiclubs_config_' . uniqid('', true);
        foreach (array('alpha', 'bravo') as $club) {
            mkdir($this->racine . "/clubs/$club/config", 0700, true);
            file_put_contents($this->racine . "/clubs/$club/club_plateforme.php", '<?php return '
                . var_export(array(
                    'statut' => 'actif',
                    'adresse_principale' => "https://$club.example.org/",
                    'base' => array('hostname' => 'db.example.org', 'username' => "u_$club",
                                    'password' => "p_$club", 'database' => "gvv_$club"),
                    'cle_session' => str_repeat($club, 10),
                ), true) . ';');
        }
        $r = Plateforme_clubs::construire_index($this->racine);
        Plateforme_clubs::ecrire_index($this->racine, $r['index']);

        // Le journal fixe son répertoire une fois pour tout le processus, à sa
        // création : il doit exister avant le passage au club de test, sinon
        // il écrirait dans clubs/alpha/logs de la vraie racine des données.
        load_class('Log');

        Contexte_club::reinitialiser();
        $resolution = Resolveur_club::resoudre_requete('alpha.example.org', '/', array('data_root' => $this->racine));
        Contexte_club::installer($resolution['contexte']);
    }

    protected function tearDown(): void
    {
        $config =& get_config();
        $config = $this->sauvegarde;
        Contexte_club::reinitialiser();
        $this->supprimer($this->racine);
    }

    private function supprimer($chemin)
    {
        if (is_file($chemin) || is_link($chemin)) {
            unlink($chemin);
        } elseif (is_dir($chemin)) {
            foreach (scandir($chemin) as $entree) {
                if ($entree !== '.' && $entree !== '..') {
                    $this->supprimer($chemin . '/' . $entree);
                }
            }
            rmdir($chemin);
        }
    }

    /**
     * Scénario: Un club hébergé produit ses liens et ses sessions avec ses propres réglages
     *   Étant donné une installation commune à deux clubs
     *   Quand une page du premier club est servie
     *   Alors ses liens partent de l'adresse principale du premier club
     *   Et ses sessions sont protégées par la clé du premier club
     *   Et ses cookies ne valent que pour son adresse exacte
     */
    public function testHostedClub_UsesItsAddressAndSessionKey()
    {
        $config = new MY_Config();
        $this->assertSame('https://alpha.example.org/', $config->item('base_url'));
        $this->assertSame(str_repeat('alpha', 10), $config->item('encryption_key'));
        $this->assertSame('', $config->item('cookie_domain'));
        $this->assertTrue($config->item('sess_use_database'));
    }

    /**
     * Scénario: Les réglages personnalisés par un club hébergé remplacent les réglages communs
     *   Étant donné un club hébergé qui a personnalisé un réglage de facturation
     *   Et un autre club qui a personnalisé d'autres réglages
     *   Quand une page du premier club est servie
     *   Alors le réglage personnalisé du premier club est utilisé
     *   Et ses réglages non personnalisés gardent la valeur commune
     *   Et les réglages de l'autre club ne sont jamais lus
     */
    public function testHostedClub_OwnSettingsOverrideSharedOnes()
    {
        file_put_contents($this->racine . '/clubs/alpha/config/facturation.php',
            "<?php \$config['gestion_pompes'] = 'alpha';");
        file_put_contents($this->racine . '/clubs/bravo/config/facturation.php',
            "<?php \$config['partage'] = 'bravo'; \$config['seulement_bravo'] = 1;");

        $commun = array();
        $config = array();
        include APPPATH . 'config/facturation.php';
        $commun = $config;

        $config = new MY_Config();
        $config->load('facturation');
        $this->assertSame('alpha', $config->item('gestion_pompes'));
        $this->assertSame($commun['partage'], $config->item('partage'));
        $this->assertSame($commun['payeur_non_pilote'], $config->item('payeur_non_pilote'));
        $this->assertFalse($config->item('seulement_bravo'));
    }

    /**
     * Scénario: Un réglage modifié par un club hébergé est enregistré chez lui seulement
     *   Étant donné une installation commune à deux clubs
     *   Quand le premier club enregistre un réglage
     *   Alors le réglage est rangé dans la configuration du premier club
     */
    public function testHostedClub_WritesItsOwnConfiguration()
    {
        Gvv_storage::configurer(array('data_root' => $this->racine));
        try {
            $contexte = Contexte_club::actuel();
            $this->assertSame($this->racine . '/clubs/alpha/config/program.php',
                $contexte->fichier_configuration_a_ecrire('program'));
            $this->assertDirectoryExists($this->racine . '/clubs/alpha/config');
        } finally {
            Gvv_storage::configurer(false);
        }
    }

    /**
     * Scénario: Une clé de chiffrement d'un club hébergé n'est jamais la clé commune
     *   Étant donné une installation commune qui a une clé de chiffrement commune
     *   Et un club hébergé qui n'a pas encore sa propre clé
     *   Quand une page de ce club a besoin de la clé
     *   Alors elle cherche la clé du club seulement
     *   Et n'utilise jamais la clé commune
     */
    public function testHostedClub_NeverUsesTheSharedKey()
    {
        Gvv_storage::configurer(array('data_root' => $this->racine));
        try {
            $contexte = Contexte_club::actuel();
            foreach (array('helloasso_crypto', 'agenda_google') as $cle) {
                $this->assertSame($this->racine . "/clubs/alpha/config/$cle.php", $contexte->fichier_cle($cle));
            }
        } finally {
            Gvv_storage::configurer(false);
        }
    }

    /**
     * Scénario: Un club hébergé ne peut pas changer ce qui le définit sur la plateforme
     *   Étant donné un club hébergé dont la configuration tente de changer son adresse, sa clé de session et le nom du site
     *   Quand une page de ce club est servie
     *   Alors ses liens et les emails de compte gardent l'adresse principale du club
     *   Et ses sessions gardent la clé du club
     */
    public function testHostedClub_CannotOverridePlatformValues()
    {
        file_put_contents($this->racine . '/clubs/alpha/config/dx_auth.php',
            "<?php \$config['DX_website_name'] = 'https://pirate.example.com';"
            . " \$config['base_url'] = 'https://pirate.example.com/';"
            . " \$config['encryption_key'] = 'cle-du-pirate';");

        $config = new MY_Config();
        $config->load('dx_auth');
        $this->assertSame('https://alpha.example.org', $config->item('DX_website_name'));
        $this->assertSame('https://alpha.example.org/', $config->item('base_url'));
        $this->assertSame(str_repeat('alpha', 10), $config->item('encryption_key'));
    }

    /**
     * Scénario: Un club hébergé n'accède qu'à sa propre base
     *   Étant donné une installation commune à deux clubs
     *   Quand une page du premier club ouvre la base de données
     *   Alors elle utilise le serveur, le compte et la base du premier club
     *   Et garde les réglages communs de connexion
     */
    public function testHostedClub_ConnectsToItsOwnDatabase()
    {
        $p = MY_Loader::parametres_base_club(Contexte_club::actuel());
        $this->assertSame('db.example.org', $p['hostname']);
        $this->assertSame('u_alpha', $p['username']);
        $this->assertSame('p_alpha', $p['password']);
        $this->assertSame('gvv_alpha', $p['database']);
        $this->assertArrayHasKey('dbdriver', $p);
        $this->assertArrayHasKey('char_set', $p);
    }

    /**
     * Scénario: Les outils qui agissent hors de la base du club sont absents d'un club hébergé
     *   Étant donné un club hébergé
     *   Quand une page de ce club est servie
     *   Alors les outils qui écrivent dans les fichiers de l'installation ne sont proposés à personne
     */
    public function testHostedClub_HasNoInstallationTools()
    {
        require_once APPPATH . 'helpers/views_helper.php';
        $this->assertFalse(outils_installation_accessibles());
    }

    /**
     * Scénario: Un club hébergé ne reçoit pas le couplage à l'agenda Google d'un autre club
     *   Étant donné une installation commune dont les réglages communs couplent peut-être un agenda Google
     *   Et un club hébergé qui n'a pas couplé son agenda
     *   Quand ce club lit sa configuration
     *   Alors il ne dispose d'aucun identifiant Google ni d'aucun secret de tâche planifiée
     *   Quand le club règle son propre couplage
     *   Alors ce sont ses identifiants qui servent
     */
    public function testHostedClub_HasOnlyItsOwnGoogleAndSchedulerSecrets()
    {
        $config = new MY_Config();
        $config->load('google', FALSE, TRUE);
        foreach (array('client_id', 'client_secret', 'api_key', 'token') as $cle) {
            $this->assertEmpty($config->item($cle), $cle);
        }
        $config->load('program', FALSE, TRUE);
        foreach (array('agenda_google_client_id', 'agenda_google_client_secret', 'agenda_google_sync_secret',
                'reservation_scheduler_secret', 'alarm_scheduler_secret') as $cle) {
            $this->assertEmpty($config->item($cle), $cle);
        }

        file_put_contents($this->racine . '/clubs/alpha/config/google.php',
            "<?php \$config['client_id'] = 'id_alpha';");
        $config = new MY_Config();
        $config->load('google', FALSE, TRUE);
        $this->assertSame('id_alpha', $config->item('client_id'));
    }

    /**
     * Scénario: Un club hébergé n'envoie qu'avec ses propres comptes d'envoi
     *   Étant donné une installation commune dont les réglages communs contiennent peut-être un compte d'envoi
     *   Et un club hébergé qui n'a pas réglé sa messagerie
     *   Quand ce club prépare l'envoi d'un e-mail ou d'un SMS
     *   Alors il ne dispose d'aucun identifiant d'envoi
     *   Quand le club règle son propre compte d'envoi
     *   Alors ce sont ses identifiants qui servent
     *   Et les réglages communs sans identifiant lui restent acquis
     */
    public function testHostedClub_SendsOnlyWithItsOwnAccounts()
    {
        $contexte = Contexte_club::actuel();
        $commun = array();
        if (is_file(APPPATH . 'config/email.php')) {
            $config = array();
            include APPPATH . 'config/email.php';
            $commun = $config;
        }

        $email = (array) MY_Loader::configuration_bibliotheque($contexte, 'email');
        $this->assertArrayNotHasKey('smtp_user', $email);
        $this->assertArrayNotHasKey('smtp_pass', $email);
        $mon_config = new MY_Config();
        $mon_config->load('email', FALSE, TRUE);
        $this->assertEmpty($mon_config->item('smtp_pass'));
        $mon_config->load('program', FALSE, TRUE);
        $this->assertEmpty($mon_config->item('brevo_sms_api_key'));

        file_put_contents($this->racine . '/clubs/alpha/config/email.php',
            "<?php \$config['smtp_user'] = 'compte_alpha'; \$config['smtp_pass'] = 'secret_alpha';");
        $email = MY_Loader::configuration_bibliotheque($contexte, 'email');
        $this->assertSame('compte_alpha', $email['smtp_user']);
        $this->assertSame('secret_alpha', $email['smtp_pass']);
        if (isset($commun['smtp_host'])) {
            $this->assertSame($commun['smtp_host'], $email['smtp_host']);
        }
        $mon_config = new MY_Config();
        $mon_config->load('email', FALSE, TRUE);
        $this->assertSame('secret_alpha', $mon_config->item('smtp_pass'));
    }

    /**
     * Scénario: Une installation indépendante garde ses comptes d'envoi
     *   Étant donné une installation qui ne sert qu'un club
     *   Quand elle envoie un e-mail
     *   Alors elle utilise le compte d'envoi de sa configuration
     */
    public function testInstance_KeepsItsSendingAccounts()
    {
        $this->assertSame(array(), Contexte_club::pour_instance(null)->reglages_propres_au_club('email'));
        $this->assertSame(array('smtp_user', 'smtp_pass'), Contexte_club::actuel()->reglages_propres_au_club('email'));
    }

    /**
     * Scénario: Une installation indépendante garde sa configuration
     *   Étant donné une installation qui ne sert qu'un club
     *   Quand une page est servie
     *   Alors son adresse et sa clé de session restent celles de sa configuration
     */
    public function testInstance_KeepsItsConfiguration()
    {
        Contexte_club::reinitialiser();
        Contexte_club::installer(Contexte_club::pour_instance(null));
        $avant = get_config();
        $config = new MY_Config();
        $this->assertSame($avant['base_url'], $config->item('base_url'));
        $this->assertSame($avant['encryption_key'], $config->item('encryption_key'));
        $this->assertSame(array(realpath(APPPATH . 'config/facturation.php')),
            array_map('realpath', Contexte_club::actuel()->fichiers_configuration('facturation')));
        $this->assertSame(realpath(APPPATH . 'config/program.php'),
            realpath(Contexte_club::actuel()->fichier_configuration_a_ecrire('program')));
    }
}
