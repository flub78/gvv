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

    /** Valeurs de la configuration globale modifiées par le test */
    private $sauvegarde = array();

    const CLES = array('base_url', 'encryption_key', 'cookie_domain', 'sess_use_database');

    protected function setUp(): void
    {
        $config =& get_config();
        foreach (self::CLES as $cle) {
            $this->sauvegarde[$cle] = array_key_exists($cle, $config) ? array($config[$cle]) : null;
        }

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

        Contexte_club::reinitialiser();
        $resolution = Resolveur_club::resoudre_requete('alpha.example.org', '/', array('data_root' => $this->racine));
        Contexte_club::installer($resolution['contexte']);
    }

    protected function tearDown(): void
    {
        $config =& get_config();
        foreach ($this->sauvegarde as $cle => $valeur) {
            if ($valeur === null) {
                unset($config[$cle]);
            } else {
                $config[$cle] = $valeur[0];
            }
        }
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
     * Scénario: La configuration d'un club hébergé passe avant la configuration commune
     *   Étant donné un club hébergé qui a sa propre configuration du club
     *   Et un réglage que le club n'a pas personnalisé
     *   Quand une page de ce club est servie
     *   Alors la configuration propre au club est utilisée
     *   Et le réglage non personnalisé garde la valeur commune
     *   Et la configuration de l'autre club n'est jamais lue
     */
    public function testHostedClub_ReadsItsOwnConfigurationFirst()
    {
        file_put_contents($this->racine . '/clubs/alpha/config/club.php',
            "<?php \$config['nom_club'] = 'Club Alpha';");
        file_put_contents($this->racine . '/clubs/bravo/config/club.php',
            "<?php \$config['nom_club'] = 'Club Bravo'; \$config['seulement_bravo'] = 1;");

        $config = new MY_Config();
        $config->load('club');
        $this->assertSame('Club Alpha', $config->item('nom_club'));
        $this->assertFalse($config->item('seulement_bravo'));

        $config->load('facturation');
        $this->assertContains(APPPATH . 'config/facturation.php', $config->is_loaded);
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
        $this->assertNotContains($this->racine . '/clubs/alpha/', $config->_config_paths);
    }
}
