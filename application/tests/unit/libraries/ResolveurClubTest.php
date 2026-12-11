<?php

use PHPUnit\Framework\TestCase;

require_once APPPATH . 'libraries/Resolveur_club.php';

/*
 * @feature Hébergement multi-clubs
 */
class ResolveurClubTest extends TestCase
{
    /** Racine de données temporaire, propre au test */
    private $racine;

    protected function setUp(): void
    {
        $this->racine = sys_get_temp_dir() . '/gvv_resolveur_test_' . uniqid('', true);
        mkdir($this->racine, 0700);
        Contexte_club::reinitialiser();
    }

    protected function tearDown(): void
    {
        Contexte_club::reinitialiser();
        Gvv_storage::configurer(false);
        $this->supprimer($this->racine);
    }

    private function supprimer($chemin)
    {
        if (is_link($chemin) || is_file($chemin)) {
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

    /** Déclaration valide d'un club, modifiable par $changements */
    private function declarer($club, array $changements = array())
    {
        $declaration = array_merge(array(
            'statut' => 'actif',
            'adresse_principale' => "https://$club.example.org/",
            'adresses_secondaires' => array("www.$club.example.org"),
            'base' => array(
                'hostname' => 'localhost',
                'username' => "gvv_$club",
                'password' => "secret-$club",
                'database' => "gvv_$club",
            ),
            'cle_session' => str_repeat(substr($club, 0, 1), 40),
        ), $changements);
        $dir = $this->racine . '/clubs/' . $club;
        if (!is_dir($dir)) {
            mkdir($dir, 0700, true);
        }
        file_put_contents($dir . '/club_plateforme.php', '<?php return ' . var_export($declaration, true) . ';');
    }

    /** Deux clubs déclarés et l'index écrit */
    private function plateforme()
    {
        $this->declarer('alpha');
        $this->declarer('bravo');
        $r = Plateforme_clubs::construire_index($this->racine);
        $this->assertSame(array(), $r['erreurs']);
        Plateforme_clubs::ecrire_index($this->racine, $r['index']);
        return array('data_root' => $this->racine);
    }

    /**
     * Scénario: Une installation qui ne sert qu'un club fonctionne comme avant
     *   Étant donné une installation indépendante, avec ou sans répertoire de données
     *   Quand une page est demandée, à n'importe quelle adresse
     *   Alors elle est servie pour le club de l'installation
     *   Et aucune déclaration de plateforme n'est demandée
     */
    public function testInstance_ServesItsOnlyClubWhateverTheAddress()
    {
        $historique = Resolveur_club::resoudre_requete('nimporte.quoi', '/', null);
        $this->assertSame(Resolveur_club::OK, $historique['statut']);
        $this->assertFalse($historique['contexte']->est_heberge());
        $this->assertNull($historique['contexte']->club());

        $avec_racine = Resolveur_club::resoudre_requete('autre.adresse', '/',
            array('data_root' => $this->racine, 'club' => 'monclub'));
        $this->assertSame(Resolveur_club::OK, $avec_racine['statut']);
        $this->assertSame('monclub', $avec_racine['contexte']->club());
        $this->assertNull($avec_racine['contexte']->base());
        $this->assertNull($avec_racine['contexte']->adresse_principale());
    }

    /**
     * Scénario: Une commande sur une installation indépendante refuse de viser un autre club
     *   Étant donné une installation indépendante qui sert un club
     *   Quand une commande est lancée en désignant un autre club
     *   Alors elle est refusée avec un message qui nomme les deux clubs
     *   Mais lancée sans désigner de club, ou en désignant le sien, elle s'exécute
     */
    public function testInstanceCommand_RefusesAnotherClub()
    {
        $paths = array('data_root' => $this->racine, 'club' => 'monclub');
        $this->assertSame(Resolveur_club::OK, Resolveur_club::resoudre_commande(false, $paths)['statut']);
        $this->assertSame(Resolveur_club::OK, Resolveur_club::resoudre_commande('monclub', $paths)['statut']);

        $refus = Resolveur_club::resoudre_commande('autreclub', $paths);
        $this->assertSame(Resolveur_club::REFUS, $refus['statut']);
        $this->assertStringContainsString('monclub', $refus['message']);
        $this->assertStringContainsString('autreclub', $refus['message']);

        $this->assertSame(Resolveur_club::REFUS, Resolveur_club::resoudre_commande('monclub', null)['statut']);
    }

    /**
     * Scénario: Chaque club est reconnu à son adresse principale
     *   Étant donné une installation commune à deux clubs
     *   Quand une page est demandée à l'adresse principale de l'un d'eux
     *   Alors elle est servie pour ce club, avec sa base, son adresse et sa clé de session
     *   Et pas pour l'autre club
     */
    public function testSharedHosting_PrimaryAddressSelectsItsClub()
    {
        $paths = $this->plateforme();
        foreach (array('alpha', 'bravo') as $club) {
            $r = Resolveur_club::resoudre_requete("$club.example.org", '/', $paths);
            $this->assertSame(Resolveur_club::OK, $r['statut']);
            $c = $r['contexte'];
            $this->assertTrue($c->est_heberge());
            $this->assertSame($club, $c->club());
            $this->assertSame("gvv_$club", $c->base()['database']);
            $this->assertSame("https://$club.example.org/", $c->adresse_principale());
            $this->assertSame($this->racine . "/clubs/$club/", $c->repertoire_club());
        }
        $this->assertNotSame(
            Resolveur_club::resoudre_requete('alpha.example.org', '/', $paths)['contexte']->cle_session(),
            Resolveur_club::resoudre_requete('bravo.example.org', '/', $paths)['contexte']->cle_session()
        );
    }

    /**
     * Scénario: L'adresse est reconnue quelle que soit sa casse et avec le port par défaut
     *   Étant donné une installation commune à deux clubs
     *   Quand l'adresse d'un club est saisie en majuscules ou avec le port standard
     *   Alors la page est servie pour ce club
     */
    public function testSharedHosting_AddressIsNormalized()
    {
        $paths = $this->plateforme();
        foreach (array('ALPHA.Example.org', 'alpha.example.org:443', 'alpha.example.org.') as $hote) {
            $r = Resolveur_club::resoudre_requete($hote, '/', $paths);
            $this->assertSame(Resolveur_club::OK, $r['statut'], $hote);
            $this->assertSame('alpha', $r['contexte']->club());
        }
    }

    /**
     * Scénario: Une adresse secondaire renvoie définitivement vers l'adresse principale
     *   Étant donné un club qui a une adresse secondaire
     *   Quand une page est demandée à l'adresse secondaire
     *   Alors le navigateur est renvoyé définitivement vers la même page à l'adresse principale
     *   Et l'adresse de destination ne reprend jamais l'adresse saisie par le visiteur
     */
    public function testSharedHosting_SecondaryAddressRedirectsToPrimary()
    {
        $paths = $this->plateforme();
        $r = Resolveur_club::resoudre_requete('WWW.alpha.example.org', '/index.php/membre/page?x=1', $paths);
        $this->assertSame(Resolveur_club::REDIRECTION, $r['statut']);
        $this->assertSame('https://alpha.example.org/index.php/membre/page?x=1', $r['url']);

        $r = Resolveur_club::resoudre_requete('www.alpha.example.org', '//evil.example.com/x', $paths);
        $this->assertStringStartsWith('https://alpha.example.org/', $r['url']);
        $r = Resolveur_club::resoudre_requete('www.alpha.example.org', 'http://evil.example.com/', $paths);
        $this->assertSame('https://alpha.example.org/', $r['url']);
    }

    /**
     * Scénario: Une adresse qui ne correspond à aucun club ne donne accès à rien
     *   Étant donné une installation commune à deux clubs
     *   Quand une page est demandée à une adresse qu'aucun club ne déclare, ou mal formée
     *   Alors la demande est refusée comme adresse inconnue
     *   Et aucun club n'est choisi par défaut
     */
    public function testSharedHosting_UnknownAddressIsRefused()
    {
        $paths = $this->plateforme();
        foreach (array('inconnu.example.org', '', 'alpha.example.org/../bravo', "alpha.example.org\r\nX: y",
                       'alpha.example.org:8080', '127.0.0.1') as $hote) {
            $r = Resolveur_club::resoudre_requete($hote, '/', $paths);
            $this->assertSame(Resolveur_club::INCONNU, $r['statut'], var_export($hote, true));
            $this->assertArrayNotHasKey('contexte', $r);
        }
    }

    /**
     * Scénario: Un club désactivé est indisponible sur le web, mais reste accessible à l'opérateur
     *   Étant donné un club désactivé par l'opérateur
     *   Quand une page de ce club est demandée
     *   Alors le service est indiqué comme indisponible, sans donnée du club
     *   Mais l'opérateur peut toujours lancer des commandes pour ce club
     */
    public function testSharedHosting_DisabledClub()
    {
        $paths = $this->plateforme();
        $this->declarer('bravo', array('statut' => 'desactive'));
        $r = Resolveur_club::resoudre_requete('bravo.example.org', '/', $paths);
        $this->assertSame(Resolveur_club::DESACTIVE, $r['statut']);
        $this->assertArrayNotHasKey('contexte', $r);

        $c = Resolveur_club::resoudre_commande('bravo', $paths);
        $this->assertSame(Resolveur_club::OK, $c['statut']);
        $this->assertSame('desactive', $c['contexte']->statut());
    }

    /**
     * Scénario: En hébergement commun, une commande doit désigner un club déclaré
     *   Étant donné une installation commune à deux clubs
     *   Quand une commande est lancée sans désigner de club, ou en désignant un club inconnu
     *   Alors elle est refusée avec un message qui explique comment désigner le club
     *   Mais en désignant un club déclaré, elle s'exécute pour ce club seulement
     */
    public function testSharedHostingCommand_RequiresDeclaredClub()
    {
        $paths = $this->plateforme();
        $sans = Resolveur_club::resoudre_commande(false, $paths);
        $this->assertSame(Resolveur_club::REFUS, $sans['statut']);
        $this->assertStringContainsString('GVV_TENANT', $sans['message']);

        foreach (array('charlie', '../alpha', 'Alpha', 'alpha/../bravo') as $tenant) {
            $this->assertSame(Resolveur_club::REFUS, Resolveur_club::resoudre_commande($tenant, $paths)['statut'], $tenant);
        }

        $ok = Resolveur_club::resoudre_commande('bravo', $paths);
        $this->assertSame(Resolveur_club::OK, $ok['statut']);
        $this->assertSame('bravo', $ok['contexte']->club());
        $this->assertSame('https://bravo.example.org/', $ok['contexte']->adresse_principale());
    }

    /**
     * Scénario: Un index des adresses en retard ne sert jamais un autre club
     *   Étant donné une adresse retirée de la déclaration d'un club
     *   Et l'index des adresses qui n'a pas été régénéré
     *   Quand une page est demandée à cette adresse
     *   Alors la demande échoue sur une erreur de configuration
     *   Et la page n'est servie pour aucun club
     */
    public function testSharedHosting_StaleIndexNeverFallsBack()
    {
        $paths = $this->plateforme();
        $this->declarer('alpha', array('adresses_secondaires' => array()));
        $r = Resolveur_club::resoudre_requete('www.alpha.example.org', '/', $paths);
        $this->assertSame(Resolveur_club::ERREUR, $r['statut']);
        $this->assertArrayNotHasKey('contexte', $r);

        unlink(Plateforme_clubs::fichier_index($this->racine));
        $this->assertSame(Resolveur_club::ERREUR,
            Resolveur_club::resoudre_requete('alpha.example.org', '/', $paths)['statut']);
    }

    /**
     * Scénario: L'index des adresses refuse une adresse revendiquée par deux clubs
     *   Étant donné deux clubs qui déclarent la même adresse
     *   Quand l'opérateur régénère l'index des adresses
     *   Alors la régénération est refusée en nommant l'adresse et les deux clubs
     *   Et l'index précédent reste en place
     */
    public function testIndex_RefusesAddressClaimedTwice()
    {
        $this->plateforme();
        $avant = file_get_contents(Plateforme_clubs::fichier_index($this->racine));
        $this->declarer('bravo', array('adresses_secondaires' => array('alpha.example.org')));
        $r = Plateforme_clubs::construire_index($this->racine);
        $this->assertCount(1, $r['erreurs']);
        $this->assertStringContainsString('alpha.example.org', $r['erreurs'][0]);
        $this->assertStringContainsString('bravo', $r['erreurs'][0]);
        $this->assertSame($avant, file_get_contents(Plateforme_clubs::fichier_index($this->racine)));
    }

    /**
     * Scénario: Une déclaration de club incomplète est signalée
     *   Étant donné un club dont la déclaration n'a pas de base, une clé de session trop courte et une adresse incomplète
     *   Quand l'opérateur régénère l'index des adresses
     *   Alors chaque défaut est signalé pour ce club
     */
    public function testIndex_ReportsInvalidDeclaration()
    {
        $this->declarer('alpha', array(
            'base' => array('hostname' => 'localhost'),
            'cle_session' => 'courte',
            'adresse_principale' => 'alpha.example.org',
            'statut' => 'ouvert',
        ));
        $r = Plateforme_clubs::construire_index($this->racine);
        $this->assertCount(1, $r['erreurs']);
        foreach (array('statut', 'adresse_principale', 'base.username', 'base.database', 'cle_session') as $defaut) {
            $this->assertStringContainsString($defaut, $r['erreurs'][0]);
        }
        $this->assertSame(array(), $r['index']);
    }

    /**
     * Scénario: Les fichiers d'un club hébergé sont rangés dans le répertoire de ce club
     *   Étant donné une installation commune à deux clubs
     *   Quand une page du premier club enregistre un fichier
     *   Alors le fichier est rangé avec les fichiers du premier club
     *   Et jamais avec ceux du second
     */
    public function testStorage_UsesClubOfTheContext()
    {
        $paths = $this->plateforme();
        Contexte_club::installer(Resolveur_club::resoudre_requete('alpha.example.org', '/', $paths)['contexte']);
        Gvv_storage::configurer($paths);
        $this->assertSame($this->racine . '/clubs/alpha/uploads', Gvv_storage::racine('uploads'));
        $this->assertSame($this->racine . '/clubs/alpha/uploads/x.pdf', Gvv_storage::chemin('uploads', 'x.pdf'));
        mkdir($this->racine . '/clubs/bravo/uploads', 0700, true);
        file_put_contents($this->racine . '/clubs/bravo/uploads/x.pdf', 'bravo');
        $this->assertNull(Gvv_storage::resoudre('uploads', $this->racine . '/clubs/bravo/uploads/x.pdf'));
        $this->expectException(InvalidArgumentException::class);
        Gvv_storage::resoudre('uploads', '../../bravo/uploads/x.pdf');
    }

    /**
     * Scénario: Le club servi ne change pas en cours de requête
     *   Étant donné une page servie pour un club
     *   Quand une autre partie de l'application tente d'imposer un autre club
     *   Alors elle est refusée
     */
    public function testContext_CannotBeReplaced()
    {
        $paths = $this->plateforme();
        Contexte_club::installer(Resolveur_club::resoudre_requete('alpha.example.org', '/', $paths)['contexte']);
        $this->expectException(LogicException::class);
        Contexte_club::installer(Resolveur_club::resoudre_requete('bravo.example.org', '/', $paths)['contexte']);
    }
}
