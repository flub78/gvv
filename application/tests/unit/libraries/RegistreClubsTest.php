<?php

use PHPUnit\Framework\TestCase;

require_once APPPATH . 'libraries/Registre_clubs.php';

/*
 * Registre des clubs de l'hébergement commun (lot 4 multi-clubs, étape 3) :
 * écriture des déclarations et index des adresses tenu à jour dans la même
 * opération. Tous les tests travaillent sur une racine de données temporaire.
 *
 * @feature Hébergement multi-clubs
 */
class RegistreClubsTest extends TestCase
{
    /** Racine de données temporaire, propre au test */
    private $racine;

    /** @var Registre_clubs */
    private $registre;

    protected function setUp(): void
    {
        $this->racine = sys_get_temp_dir() . '/gvv_registre_test_' . uniqid('', true);
        mkdir($this->racine . '/plateforme', 0700, true);
        $this->registre = new Registre_clubs($this->racine);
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
            foreach (scandir($chemin) as $entree) {
                if ($entree !== '.' && $entree !== '..') {
                    $this->supprimer($chemin . '/' . $entree);
                }
            }
            rmdir($chemin);
        }
    }

    private function declaration($club, array $changements = array())
    {
        return array_merge(array(
            'statut' => 'actif',
            'adresse_principale' => "https://$club.example.org/",
            'adresses_secondaires' => array(),
            'base' => array('hostname' => 'localhost', 'username' => "gvv_$club",
                'password' => "secret-$club", 'database' => "gvv_$club"),
            'cle_session' => str_repeat('k', 40),
        ), $changements);
    }

    private function index()
    {
        return Plateforme_clubs::lire_index($this->racine);
    }

    /** Contenu des déclarations et de l'index, pour vérifier que rien n'a changé */
    private function etat()
    {
        $etat = array();
        foreach (glob($this->racine . '/{clubs/*/club_plateforme.php,plateforme/adresses.php}', GLOB_BRACE) as $f) {
            $etat[$f] = file_get_contents($f);
        }
        ksort($etat);
        return $etat;
    }

    /**
     * Scénario: Un club déclaré par le registre devient joignable à ses adresses
     *   Étant donné une plateforme sans club
     *   Quand l'opérateur déclare un club avec une adresse principale et une adresse secondaire
     *   Alors la déclaration du club se relit telle qu'elle a été écrite
     *   Et ses deux adresses mènent à ce club
     *   Et le club figure dans la liste des clubs, actif, sans erreur
     *   Et le fichier qui contient l'accès à sa base n'est pas lisible par tous
     */
    public function testEcrire_DeclareLeClubEtRegenereLIndex()
    {
        $this->registre->ecrire('alpha', $this->declaration('alpha',
            array('adresses_secondaires' => array('WWW.Alpha.example.org'))));

        $d = $this->registre->lire('alpha');
        $this->assertSame('https://alpha.example.org/', $d['adresse_principale']);
        $this->assertSame('gvv_alpha', $d['base']['database']);
        $this->assertSame(array('alpha.example.org' => 'alpha', 'www.alpha.example.org' => 'alpha'), $this->index());

        $clubs = $this->registre->clubs();
        $this->assertCount(1, $clubs);
        $this->assertSame('alpha', $clubs[0]['club']);
        $this->assertSame('actif', $clubs[0]['statut']);
        $this->assertNull($clubs[0]['erreur']);

        $droits = fileperms(Plateforme_clubs::fichier_declaration($this->racine, 'alpha')) & 0777;
        $this->assertSame(0, $droits & 0007);
    }

    /**
     * Scénario: Une adresse déjà prise par un autre club est refusée
     *   Étant donné deux clubs déclarés
     *   Quand l'opérateur donne au second l'adresse du premier
     *   Alors la modification est refusée en nommant l'adresse en conflit
     *   Et aucune déclaration ni l'index des adresses ne change
     */
    public function testChangerAdresses_AdresseDejaPriseRefusee()
    {
        $this->registre->ecrire('alpha', $this->declaration('alpha'));
        $this->registre->ecrire('beta', $this->declaration('beta'));
        $avant = $this->etat();

        try {
            $this->registre->changer_adresses('beta', 'https://beta.example.org/', array('alpha.example.org'));
            $this->fail('adresse déjà prise acceptée');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('alpha.example.org', $e->getMessage());
        }
        $this->assertSame($avant, $this->etat());
    }

    /**
     * Scénario: Un identifiant invalide ou réservé ne peut pas désigner un club
     *   Étant donné une plateforme sans club
     *   Quand l'opérateur déclare un club sous l'identifiant réservé à la console
     *   Ou sous un identifiant qui n'a pas la forme d'un identifiant de club
     *   Alors la déclaration est refusée
     *   Et aucun fichier n'est créé
     */
    public function testEcrire_IdentifiantInvalideOuReserveRefuse()
    {
        foreach (array('plateforme', '../evasion', 'Majuscules') as $club) {
            try {
                $this->registre->ecrire($club, $this->declaration('x'));
                $this->fail("identifiant $club accepté");
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('identifiant', $e->getMessage());
            }
        }
        $this->assertSame(array(), $this->etat());
        $this->assertFalse(is_dir($this->racine . '/clubs'));
    }

    /**
     * Scénario: Une déclaration incomplète est refusée sans rien écrire
     *   Étant donné un club déclaré
     *   Quand l'opérateur réécrit sa déclaration avec une clé de session trop courte
     *   Alors la déclaration est refusée en expliquant pourquoi
     *   Et la déclaration précédente et l'index restent en place
     */
    public function testEcrire_DeclarationInvalideRefusee()
    {
        $this->registre->ecrire('alpha', $this->declaration('alpha'));
        $avant = $this->etat();

        try {
            $this->registre->ecrire('alpha', $this->declaration('alpha', array('cle_session' => 'courte')));
            $this->fail('déclaration invalide acceptée');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('cle_session', $e->getMessage());
        }
        $this->assertSame($avant, $this->etat());
    }

    /**
     * Scénario: Un club désactivé garde ses adresses et peut être réactivé
     *   Étant donné un club actif
     *   Quand l'opérateur le désactive
     *   Alors le club est désactivé
     *   Et ses adresses lui restent attribuées, pour afficher la page d'indisponibilité
     *   Et le désactiver une seconde fois ne change rien
     *   Quand l'opérateur le réactive
     *   Alors le club est de nouveau actif avec le même accès à sa base
     */
    public function testDesactiverActiver_StatutChangeAdressesGardees()
    {
        $this->registre->ecrire('alpha', $this->declaration('alpha'));
        $index = $this->index();

        $this->assertTrue($this->registre->desactiver('alpha'));
        $this->assertSame('desactive', $this->registre->lire('alpha')['statut']);
        $this->assertSame($index, $this->index());
        $this->assertFalse($this->registre->desactiver('alpha'));

        $this->assertTrue($this->registre->activer('alpha'));
        $d = $this->registre->lire('alpha');
        $this->assertSame('actif', $d['statut']);
        $this->assertSame('secret-alpha', $d['base']['password']);
        $this->assertFalse($this->registre->activer('alpha'));
    }

    /**
     * Scénario: Un changement d'adresses libère les anciennes
     *   Étant donné un club joignable à une adresse principale et une adresse secondaire
     *   Quand l'opérateur lui donne un nouveau nom d'hôte principal, sans adresse secondaire
     *   Alors le club est joignable à sa nouvelle adresse, avec le même protocole qu'avant
     *   Et ses anciennes adresses ne mènent plus à aucun club
     *   Et un autre club peut alors prendre l'une d'elles
     */
    public function testChangerAdresses_AnciennesAdressesLiberees()
    {
        $this->registre->ecrire('alpha', $this->declaration('alpha',
            array('adresses_secondaires' => array('www.alpha.example.org'))));

        $this->registre->changer_adresses('alpha', 'gestion.alpha.example.org');

        $this->assertSame('https://gestion.alpha.example.org/', $this->registre->lire('alpha')['adresse_principale']);
        $this->assertSame(array('gestion.alpha.example.org' => 'alpha'), $this->index());

        $this->registre->ecrire('beta', $this->declaration('beta',
            array('adresse_principale' => 'https://www.alpha.example.org/')));
        $this->assertSame('beta', $this->index()['www.alpha.example.org']);
    }

    /**
     * Scénario: Une déclaration illisible apparaît dans la liste et bloque l'index
     *   Étant donné un club déclaré par le registre
     *   Et un second club dont la déclaration, écrite à la main, est incomplète
     *   Quand l'opérateur consulte la liste des clubs
     *   Alors le second club y figure avec la raison de l'erreur
     *   Et toute modification est refusée tant que la déclaration n'est pas corrigée
     *   Et l'index des adresses reste celui d'avant
     */
    public function testClubs_DeclarationIllisibleSignaleeEtIndexProtege()
    {
        $this->registre->ecrire('alpha', $this->declaration('alpha'));
        mkdir($this->racine . '/clubs/beta', 0700, true);
        file_put_contents(Plateforme_clubs::fichier_declaration($this->racine, 'beta'),
            '<?php return array("statut" => "actif");');
        $avant = $this->etat();

        $clubs = $this->registre->clubs();
        $this->assertSame(array('alpha', 'beta'), array_column($clubs, 'club'));
        $this->assertNull($clubs[0]['erreur']);
        $this->assertStringContainsString('adresse_principale', $clubs[1]['erreur']);

        try {
            $this->registre->desactiver('alpha');
            $this->fail('index écrit malgré une déclaration illisible');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('beta', $e->getMessage());
        }
        $this->assertSame($avant, $this->etat());
    }

    /**
     * Scénario: Un club inconnu ne peut pas être modifié
     *   Étant donné une plateforme sans ce club
     *   Quand l'opérateur désactive un club qui n'est pas déclaré
     *   Alors l'opération est refusée en disant que le club n'est pas déclaré
     */
    public function testDesactiver_ClubInconnuRefuse()
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('non déclaré');
        $this->registre->desactiver('inconnu');
    }
}
