<?php

use PHPUnit\Framework\TestCase;

require_once APPPATH . 'libraries/Resolveur_club.php';

/*
 * Contexte plateforme : console de l'opérateur et commandes de la plateforme
 * (lot 4 multi-clubs, étape 1).
 *
 * @feature Hébergement multi-clubs
 */
class ContextePlateformeTest extends TestCase
{
    /** Racine de données temporaire, propre au test */
    private $racine;

    protected function setUp(): void
    {
        $this->racine = sys_get_temp_dir() . '/gvv_plateforme_test_' . uniqid('', true);
        mkdir($this->racine . '/plateforme', 0700, true);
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

    private function declarer($club, array $changements = array())
    {
        $declaration = array_merge(array(
            'statut' => 'actif',
            'adresse_principale' => "https://$club.example.org/",
            'base' => array('hostname' => 'localhost', 'username' => "gvv_$club",
                'password' => "secret-$club", 'database' => "gvv_$club"),
            'cle_session' => str_repeat('k', 40),
        ), $changements);
        mkdir($this->racine . '/clubs/' . $club, 0700, true);
        file_put_contents($this->racine . "/clubs/$club/club_plateforme.php",
            '<?php return ' . var_export($declaration, true) . ';');
    }

    private function reglages(array $reglages)
    {
        file_put_contents(Plateforme_clubs::fichier_plateforme($this->racine),
            '<?php return ' . var_export($reglages, true) . ';');
    }

    /** Un club, la console déclarée, l'index écrit */
    private function installation()
    {
        $this->declarer('alpha');
        $this->reglages(array('adresse_console' => 'https://console.example.org/'));
        $r = Plateforme_clubs::construire_index($this->racine);
        $this->assertSame(array(), $r['erreurs']);
        Plateforme_clubs::ecrire_index($this->racine, $r['index']);
        return array('data_root' => $this->racine);
    }

    /**
     * Scénario: L'adresse de la console ouvre la plateforme, pas un club
     *   Étant donné une installation commune à plusieurs clubs dont la console a une adresse déclarée
     *   Quand une page est demandée à l'adresse de la console
     *   Alors elle est servie par la plateforme
     *   Et sans aucune base, aucun club ni aucune clé de club
     */
    public function testConsoleAddress_OpensPlatformWithoutClub()
    {
        $paths = $this->installation();

        $r = Resolveur_club::resoudre_requete('Console.example.org', '/', $paths);

        $this->assertSame(Resolveur_club::OK, $r['statut']);
        $c = $r['contexte'];
        $this->assertTrue($c->est_plateforme());
        $this->assertFalse($c->est_heberge());
        $this->assertNull($c->club());
        $this->assertNull($c->base());
        $this->assertNull($c->cle_session());
        $this->assertNull($c->repertoire_club());
        $this->assertSame('https://console.example.org/', $c->adresse_principale());
        $this->assertSame('alpha', Resolveur_club::resoudre_requete('alpha.example.org', '/', $paths)['contexte']->club());
    }

    /**
     * Scénario: Sans console déclarée, son adresse reste inconnue
     *   Étant donné une installation commune dont la console n'est pas configurée
     *   Quand une page est demandée à l'adresse prévue pour la console
     *   Alors la demande est refusée comme une adresse inconnue
     *   Et une console configurée ne rend pas les autres adresses inconnues accessibles
     */
    public function testConsoleNotConfigured_AddressIsUnknown()
    {
        $paths = $this->installation();
        $this->assertSame(Resolveur_club::INCONNU,
            Resolveur_club::resoudre_requete('autre.example.org', '/', $paths)['statut']);

        unlink(Plateforme_clubs::fichier_plateforme($this->racine));

        $this->assertSame(Resolveur_club::INCONNU,
            Resolveur_club::resoudre_requete('console.example.org', '/', $paths)['statut']);
    }

    /**
     * Scénario: Des réglages de plateforme incomplets sont signalés et n'ouvrent rien
     *   Étant donné des réglages de plateforme sans adresse de console valide,
     *     ou avec un mot de passe écrit en clair
     *   Quand une page est demandée à une adresse qui n'est celle d'aucun club
     *   Alors le service répond qu'il est mal configuré
     *   Et la plateforme n'est pas ouverte
     */
    public function testInvalidPlatformSettings_AreReported()
    {
        $paths = $this->installation();
        foreach (array(
            array('adresse_console' => 'console.example.org'),
            array('adresse_console' => 'https://console.example.org/', 'mot_de_passe' => 'en-clair'),
        ) as $reglages) {
            $this->reglages($reglages);
            $r = Resolveur_club::resoudre_requete('console.example.org', '/', $paths);
            $this->assertSame(Resolveur_club::ERREUR, $r['statut'], var_export($reglages, true));
            $this->assertArrayNotHasKey('contexte', $r);
        }
        $this->reglages(array('adresse_console' => 'https://console.example.org/',
            'mot_de_passe' => password_hash('x', PASSWORD_DEFAULT)));
        $this->assertTrue(Resolveur_club::resoudre_requete('console.example.org', '/', $paths)['contexte']->est_plateforme());
    }

    /**
     * Scénario: Les commandes de la plateforme s'exécutent hors de tout club
     *   Étant donné une installation commune dont la plateforme est configurée
     *   Quand l'opérateur lance une commande de la plateforme sans désigner de club
     *   Alors elle s'exécute pour la plateforme
     *   Mais si un club est désigné, elle est refusée avec un message qui l'explique
     */
    public function testPlatformCommand_RunsOutsideAnyClub()
    {
        $paths = $this->installation();
        foreach (array('plateforme', 'plateforme/index', 'Plateforme') as $commande) {
            $r = Resolveur_club::resoudre_commande(false, $paths, $commande);
            $this->assertSame(Resolveur_club::OK, $r['statut'], $commande);
            $this->assertTrue($r['contexte']->est_plateforme());
        }

        $refus = Resolveur_club::resoudre_commande('alpha', $paths, 'plateforme');
        $this->assertSame(Resolveur_club::REFUS, $refus['statut']);
        $this->assertStringContainsString('GVV_TENANT', $refus['message']);

        $this->assertSame('alpha', Resolveur_club::resoudre_commande('alpha', $paths, 'welcome')['contexte']->club());
    }

    /**
     * Scénario: Une installation sans plateforme refuse les commandes de la plateforme
     *   Étant donné une installation indépendante, ou commune mais dont la plateforme n'est pas configurée
     *   Quand une commande de la plateforme est lancée
     *   Alors elle est refusée avec un message qui dit quoi faire
     */
    public function testPlatformCommand_RefusedWithoutPlatform()
    {
        $this->assertSame(Resolveur_club::REFUS, Resolveur_club::resoudre_commande(false, null, 'plateforme')['statut']);
        $this->assertSame(Resolveur_club::REFUS, Resolveur_club::resoudre_commande(false,
            array('data_root' => $this->racine, 'club' => 'monclub'), 'plateforme')['statut']);

        $r = Resolveur_club::resoudre_commande(false, array('data_root' => $this->racine), 'plateforme');

        $this->assertSame(Resolveur_club::REFUS, $r['statut']);
        $this->assertStringContainsString('plateforme.example.php', $r['message']);
    }

    /**
     * Scénario: Aucun club ne peut prendre le nom ou l'adresse de la plateforme
     *   Étant donné une installation commune dont la console a une adresse
     *   Quand un club est déclaré sous le nom de la plateforme, ou à l'adresse de la console
     *   Alors l'index des adresses n'est pas construit et l'erreur nomme le club en cause
     *   Et une commande ne peut pas désigner un club sous le nom de la plateforme
     */
    public function testClubCannotTakePlatformNameOrAddress()
    {
        $paths = $this->installation();
        $this->declarer('plateforme');
        $this->declarer('bravo', array('adresse_principale' => 'https://console.example.org/'));

        $r = Plateforme_clubs::construire_index($this->racine);

        $erreurs = implode("\n", $r['erreurs']);
        $this->assertStringContainsString('plateforme : identifiant de club invalide ou réservé', $erreurs);
        $this->assertStringContainsString('le club bravo ne peut pas la prendre', $erreurs);
        $this->assertSame(Resolveur_club::REFUS, Resolveur_club::resoudre_commande('plateforme', $paths)['statut']);
    }

    /**
     * Scénario: La plateforme n'écrit que ses journaux, ses fichiers temporaires et ses archives de remise, hors des clubs
     *   Étant donné la console de la plateforme
     *   Quand elle écrit un journal, un fichier temporaire ou l'archive de remise d'un club retiré
     *   Alors il est rangé dans le répertoire de la plateforme, dans aucun club
     *   Et elle ne peut atteindre aucun autre type de fichiers, comme les pièces jointes des clubs
     */
    public function testPlatformStorage_OnlyLogsTemporaryFilesAndHandoverArchives()
    {
        $paths = $this->installation();
        Gvv_storage::configurer($paths);
        Contexte_club::installer(Resolveur_club::resoudre_requete('console.example.org', '/', $paths)['contexte']);

        $this->assertSame($this->racine . '/plateforme/logs/', Gvv_storage::chemin('logs'));
        $this->assertSame($this->racine . '/plateforme/tmp/x', Gvv_storage::chemin('tmp', 'x'));
        $archive = Gvv_storage::chemin('remises', 'alpha_remise_20261213_101500.tar.gz');
        $this->assertSame($this->racine . '/plateforme/remises/alpha_remise_20261213_101500.tar.gz', $archive);
        file_put_contents($archive, 'archive');
        $this->assertSame(realpath($archive), Gvv_storage::resoudre('remises', 'alpha_remise_20261213_101500.tar.gz'));
        $this->assertNull(gvv_file_path('remises', '../plateforme.php'));
        foreach (array('uploads', 'backups', 'config', 'public', 'storage') as $type) {
            try {
                Gvv_storage::racine($type);
                $this->fail("type $type atteint depuis la plateforme");
            } catch (LogicException $e) {
                $this->assertStringContainsString($type, $e->getMessage());
            }
        }
    }

    /**
     * Scénario: Un club n'atteint pas les archives de remise des clubs retirés
     *   Étant donné un club hébergé et la plateforme qui garde les archives de remise des clubs retirés
     *   Quand le club demande un fichier de ces archives
     *   Alors la demande est refusée
     *   Et les types de fichiers d'un club ne comprennent pas ces archives
     */
    public function testClubStorage_NoHandoverArchives()
    {
        $paths = $this->installation();
        Gvv_storage::configurer($paths);
        Contexte_club::installer(Resolveur_club::resoudre_requete('alpha.example.org', '/', $paths)['contexte']);

        try {
            Gvv_storage::racine('remises');
            $this->fail('archives de remise atteintes depuis un club');
        } catch (LogicException $e) {
            $this->assertStringContainsString('remises', $e->getMessage());
        }
        $this->assertNotContains('remises', Gvv_storage::types());
    }
}
