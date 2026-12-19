<?php

use PHPUnit\Framework\TestCase;

require_once APPPATH . 'libraries/Retrait_club.php';

/*
 * Retrait d'un club de l'hébergement commun (lot 4 multi-clubs, étape 6) :
 * suppression d'un club retiré et archives de remise. Tous les tests
 * travaillent sur une racine de données temporaire ; la production de
 * l'archive, qui lit une base, est dans RetraitClubMysqlTest.
 *
 * @feature Hébergement multi-clubs
 */
class RetraitClubTest extends TestCase
{
    /** Racine de données temporaire, propre au test */
    private $racine;

    /** @var Retrait_club */
    private $retrait;

    protected function setUp(): void
    {
        $this->racine = sys_get_temp_dir() . '/gvv_retrait_test_' . uniqid('', true);
        mkdir($this->racine . '/plateforme', 0700, true);
        $this->retrait = new Retrait_club($this->racine, 192);
    }

    protected function tearDown(): void
    {
        $this->supprimer($this->racine);
    }

    private function supprimer($chemin)
    {
        if (is_link($chemin) || is_file($chemin)) {
            unlink($chemin);
        } elseif (is_dir($chemin)) {
            chmod($chemin, 0700);
            foreach (scandir($chemin) as $entree) {
                if ($entree !== '.' && $entree !== '..') {
                    $this->supprimer($chemin . '/' . $entree);
                }
            }
            rmdir($chemin);
        }
    }

    /** Déclare un club, avec quelques fichiers */
    private function declarer($club, $statut = 'actif')
    {
        (new Registre_clubs($this->racine))->ecrire($club, array(
            'statut' => $statut,
            'adresse_principale' => "https://$club.example.org/",
            'adresses_secondaires' => array(),
            'base' => array('hostname' => 'localhost', 'username' => "gvv_$club",
                'password' => "secret-$club", 'database' => "gvv_$club"),
            'cle_session' => str_repeat('k', 40),
        ));
        mkdir("{$this->racine}/clubs/$club/uploads/photos", 0770, true);
        file_put_contents("{$this->racine}/clubs/$club/uploads/photos/a.jpg", 'photo');
    }

    /** Archive de remise, telle que préparer() la nomme */
    private function archive($club, $date = '20261213_101500')
    {
        @mkdir($this->racine . '/plateforme/remises', 0770);
        $nom = "{$club}_remise_$date.tar.gz";
        file_put_contents($this->racine . '/plateforme/remises/' . $nom, 'archive');
        return $nom;
    }

    /**
     * Scénario: Un club retiré, dont l'archive a été produite, est supprimé sur confirmation
     *   Étant donné deux clubs, dont l'un désactivé et déjà doté de son archive de remise
     *   Quand l'opérateur confirme la suppression de ce club en saisissant son identifiant
     *   Alors ses fichiers et sa déclaration disparaissent
     *   Et ses adresses ne mènent plus à aucun club, celles de l'autre club restent servies
     *   Et son archive de remise est gardée
     *   Et l'opérateur apprend quelle base et quel utilisateur supprimer sur son serveur
     */
    public function testSupprimer_ClubRetireAvecArchive()
    {
        $this->declarer('alpha');
        $this->declarer('beta', 'desactive');
        $nom = $this->archive('beta');

        $base = $this->retrait->supprimer('beta', 'beta');

        $this->assertSame(array('hostname' => 'localhost', 'database' => 'gvv_beta', 'username' => 'gvv_beta'), $base);
        $this->assertFalse(file_exists($this->racine . "/clubs/beta"));
        $index = Plateforme_clubs::lire_index($this->racine);
        $this->assertArrayNotHasKey('beta.example.org', $index);
        $this->assertSame('alpha', $index['alpha.example.org']);
        $this->assertFileExists($this->racine . '/plateforme/remises/' . $nom);
    }

    /**
     * Scénario: La suppression est refusée sans rien toucher tant que ses conditions manquent
     *   Étant donné un club encore actif, sans archive de remise
     *   Quand l'opérateur demande sa suppression en saisissant un autre identifiant
     *   Alors la suppression est refusée avec toutes ses raisons : club actif, pas d'archive, confirmation erronée
     *   Et le club reste déclaré, servi et intact
     */
    public function testSupprimer_RefuseSansConditions()
    {
        $this->declarer('alpha');
        $erreurs = $this->retrait->erreurs_suppression('alpha', 'beta');
        $this->assertCount(3, $erreurs);
        $this->assertStringContainsString('actif', $erreurs[0]);
        $this->assertStringContainsString('archive', $erreurs[1]);
        $this->assertStringContainsString('saisissez', $erreurs[2]);

        try {
            $this->retrait->supprimer('alpha', 'beta');
            $this->fail('la suppression aurait dû être refusée');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('actif', $e->getMessage());
        }
        $this->assertFileExists($this->racine . '/clubs/alpha/uploads/photos/a.jpg');
        $this->assertSame('alpha', Plateforme_clubs::lire_index($this->racine)['alpha.example.org']);
    }

    /**
     * Scénario: Un club dont des fichiers ne peuvent pas être supprimés n'est pas touché
     *   Étant donné un club retiré, avec son archive, dont un répertoire n'est pas modifiable par le serveur
     *   Quand l'opérateur confirme sa suppression
     *   Alors elle est refusée en nommant ce répertoire
     *   Et le club reste déclaré, avec tous ses fichiers
     */
    public function testSupprimer_RefuseSiDesFichiersNePeuventPasEtreSupprimes()
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('root peut tout supprimer');
        }
        $this->declarer('beta', 'desactive');
        $this->archive('beta');
        $bloque = $this->racine . '/clubs/beta/uploads/photos';
        chmod($bloque, 0500);

        $erreurs = $this->retrait->erreurs_suppression('beta', 'beta');

        chmod($bloque, 0700);
        $this->assertCount(1, $erreurs);
        $this->assertStringContainsString($bloque, $erreurs[0]);
        $this->assertTrue(Plateforme_clubs::club_declare($this->racine, 'beta'));
        $this->assertFileExists($bloque . '/a.jpg');
    }

    /**
     * Scénario: Une archive produite avant une réactivation du club ne suffit pas pour le supprimer
     *   Étant donné un club dont le retrait a été préparé, puis qui a été réactivé et a resservi
     *   Et qui est à nouveau désactivé, sans nouvelle archive de remise
     *   Quand l'opérateur confirme sa suppression
     *   Alors la suppression est refusée, en lui demandant de préparer à nouveau le retrait
     *   Et les fichiers du club sont toujours là
     *   Mais une fois une nouvelle archive produite, la suppression est acceptée
     */
    public function testSupprimer_RefuseUneArchiveAnterieureALaReactivation()
    {
        $this->declarer('beta', 'desactive');
        $ancienne = $this->archive('beta', '20261201_080000');
        touch($this->racine . '/plateforme/remises/' . $ancienne, time() - 3600);
        $registre = new Registre_clubs($this->racine);
        $registre->activer('beta');
        $registre->desactiver('beta');

        $erreurs = $this->retrait->erreurs_suppression('beta', 'beta');
        $this->assertCount(1, $erreurs);
        $this->assertStringContainsString('préparez à nouveau', $erreurs[0]);
        try {
            $this->retrait->supprimer('beta', 'beta');
            $this->fail('suppression acceptée avec une archive périmée');
        } catch (RuntimeException $e) {
            $this->assertFileExists($this->racine . '/clubs/beta/uploads/photos/a.jpg');
        }

        $this->archive('beta', '20261218_090000');
        $this->retrait->supprimer('beta', 'beta');
        $this->assertFalse(file_exists($this->racine . '/clubs/beta'));
    }

    /**
     * Scénario: Les archives de remise se listent, se désignent par leur nom et se suppriment
     *   Étant donné deux archives de remise d'un club et une d'un autre
     *   Quand l'opérateur consulte les archives
     *   Alors il les voit toutes, la plus récente en premier, et peut n'afficher que celles d'un club
     *   Et un nom qui ne désigne pas une archive de remise est refusé
     *   Quand il supprime l'une d'elles
     *   Alors elle n'est plus listée
     */
    public function testArchives_ListeDesignationSuppression()
    {
        $ancienne = $this->archive('beta', '20261201_080000');
        $recente = $this->archive('beta', '20261213_090000');
        $this->archive('gamma', '20261205_120000');
        file_put_contents($this->racine . '/plateforme/remises/notes.txt', 'autre');

        $this->assertSame(array($recente, 'gamma_remise_20261205_120000.tar.gz', $ancienne),
            array_column($this->retrait->archives(), 'archive'));
        $this->assertSame(array($recente, $ancienne), array_column($this->retrait->archives('beta'), 'archive'));

        foreach (array('../plateforme.php', 'notes.txt', 'beta_remise_x.tar.gz') as $nom) {
            try {
                $this->retrait->chemin_archive($nom);
                $this->fail("$nom aurait dû être refusé");
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('invalide', $e->getMessage());
            }
        }

        $this->retrait->supprimer_archive($ancienne);
        $this->assertSame(array($recente), array_column($this->retrait->archives('beta'), 'archive'));
    }

    /**
     * Scénario: Une taille d'archive se lit en unités usuelles
     *   Étant donné des archives de tailles diverses
     *   Quand leur taille est affichée
     *   Alors elle l'est en octets, kilo-octets, méga-octets ou giga-octets
     */
    public function testTailleLisible()
    {
        $this->assertSame('512 o', Retrait_club::taille_lisible(512));
        $this->assertSame('1,5 Ko', Retrait_club::taille_lisible(1536));
        $this->assertSame('3,7 Go', Retrait_club::taille_lisible((int) (3.7 * 1024 * 1024 * 1024)));
    }
}
