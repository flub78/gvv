<?php

use PHPUnit\Framework\TestCase;

require_once APPPATH . 'libraries/Ajout_club.php';
require_once APPPATH . 'libraries/Reinitialisation_club.php';

/*
 * Réinitialisation de la base d'un club (lot 4 multi-clubs, étape 6 bis),
 * sur une racine de données temporaire. Les tests qui touchent une base
 * utilisent la base de test vide décrite par application/config/club_test.php
 * (modèle : club_test.example.php) ; sans elle, ils sont ignorés. Chaque test
 * vide la base à la fin, y compris en cas d'échec.
 *
 * @feature Hébergement multi-clubs
 */
class ReinitialisationClubMysqlTest extends TestCase
{
    /** Racine de données temporaire, propre au test */
    private $racine;

    /** Accès à la base de test */
    private $base;

    protected function setUp(): void
    {
        $this->racine = sys_get_temp_dir() . '/gvv_reinit_club_mysql_'
            . uniqid('', true);
        mkdir($this->racine . '/plateforme', 0700, true);
    }

    protected function tearDown(): void
    {
        if ($this->base) {
            $cnx = $this->connecter();
            Schema_initial::vider($cnx);
            $cnx->close();
        }
        if ($this->racine) {
            $this->supprimer($this->racine);
        }
    }

    /** Base de test vide, ou test ignoré si le poste n'en a pas */
    private function exiger_base_de_test()
    {
        $fichier = Gvv_storage::racine_code()
            . '/application/config/club_test.php';
        if (!is_file($fichier)) {
            $this->markTestSkipped('Pas de base de test pour l\'ajout d\'un club : '
                . 'créer application/config/club_test.php d\'après club_test.example.php');
        }
        $config = include $fichier;
        $this->base = $config['base'];
        try {
            Base_club::verifier_nouvelle($this->base);
        } catch (RuntimeException $e) {
            $base = $this->base;
            $this->base = null;
            $this->fail("La base de test {$base['database']} doit être vide et"
                . ' réservée aux tests : ' . $e->getMessage());
        }
    }

    private function connecter()
    {
        $b = $this->base;
        return new mysqli($b['hostname'], $b['username'], $b['password'],
            $b['database']);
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

    private function schema()
    {
        return Gvv_storage::racine_code() . '/install/gvv_init.sql';
    }

    private function niveau_code()
    {
        $config = array();
        include Gvv_storage::racine_code() . '/application/config/migration.php';
        return (int) $config['migration_version'];
    }

    private function reinitialisation($niveau = null)
    {
        return new Reinitialisation_club($this->racine, $this->schema(),
            $niveau !== null ? $niveau : $this->niveau_code());
    }

    private function administrateur($identifiant = 'admin.neuf')
    {
        return array('identifiant' => $identifiant,
            'email' => $identifiant . '@exemple.org',
            'mot_de_passe' => 'un-long-mot-de-passe');
    }

    /** Club déclaré sur la racine temporaire, sans base (contrôles seuls) */
    private function declarer_sans_base($club)
    {
        (new Registre_clubs($this->racine))->ecrire($club, array(
            'statut' => 'actif',
            'adresse_principale' => "https://$club.example.org/",
            'adresses_secondaires' => array(),
            'base' => array('hostname' => 'localhost', 'database' => 'gvv_' . $club,
                'username' => $club . '_user', 'password' => 'secret'),
            'cle_session' => bin2hex(random_bytes(32)),
        ));
    }

    /** Club ajouté sur la base de test, avec son premier administrateur */
    private function ajouter_club($club)
    {
        (new Ajout_club($this->racine, $this->schema(), $this->niveau_code()))
            ->ajouter($club, array(
                'adresse_principale' => "https://$club.example.org/",
                'adresses_secondaires' => array(),
                'sigle' => 'ACR',
                'nom' => 'Aéroclub de recette',
                'base' => $this->base,
                'administrateur' => $this->administrateur('admin.ancien'),
            ));
    }

    private function valeurs($sql)
    {
        $cnx = $this->connecter();
        $res = $cnx->query($sql);
        $valeurs = array();
        while ($ligne = $res->fetch_row()) {
            $valeurs[] = $ligne[0];
        }
        $cnx->close();
        return $valeurs;
    }

    /**
     * Scénario: Une réinitialisation mal confirmée est refusée
     *   Étant donné un club déclaré
     *   Quand l'opérateur demande sa réinitialisation en saisissant un autre identifiant
     *   Alors la réinitialisation est refusée, en rappelant l'identifiant attendu
     */
    public function testConfirmationIncorrecteRefusee()
    {
        $this->declarer_sans_base('recette');

        $erreurs = $this->reinitialisation()->erreurs('recette', 'autre',
            $this->administrateur());

        $this->assertCount(1, $erreurs);
        $this->assertStringContainsString('recette', $erreurs[0]);
    }

    /**
     * Scénario: On ne réinitialise pas un club inconnu
     *   Étant donné aucun club déclaré sous cet identifiant
     *   Quand l'opérateur demande sa réinitialisation
     *   Alors elle est refusée parce que le club n'est pas déclaré
     */
    public function testClubInconnuRefuse()
    {
        $erreurs = $this->reinitialisation()->erreurs('fantome', 'fantome',
            $this->administrateur());

        $this->assertCount(1, $erreurs);
        $this->assertStringContainsString('non déclaré', $erreurs[0]);
    }

    /**
     * Scénario: Les erreurs de saisie sont annoncées ensemble
     *   Étant donné un club déclaré
     *   Et un schéma initial en retard sur le code
     *   Quand l'opérateur confirme sans donner d'administrateur valable
     *   Alors l'administrateur manquant et le schéma en retard sont signalés ensemble
     */
    public function testErreursDeSaisieAnnoncees()
    {
        $this->declarer_sans_base('recette');

        $erreurs = $this->reinitialisation($this->niveau_code() + 1)
            ->erreurs('recette', 'recette', array());

        $this->assertGreaterThanOrEqual(2, count($erreurs));
        $this->assertStringContainsString('schéma initial',
            implode(' ', $erreurs));
    }

    /**
     * Scénario: Un club réinitialisé repart d'une base neuve avec son nouvel administrateur
     *   Étant donné un club en service avec son administrateur et un membre
     *   Quand l'opérateur réinitialise sa base avec un nouvel administrateur
     *   Alors le nouvel administrateur est le seul compte du club
     *   Et la base est au niveau du code
     *   Et la déclaration du club n'a pas changé
     */
    public function testClubReinitialiseRepartDUneBaseNeuve()
    {
        $this->exiger_base_de_test();
        $this->ajouter_club('recette');
        $cnx = $this->connecter();
        $cnx->query("INSERT INTO users (role_id, username, password, email,"
            . " last_ip) VALUES (1, 'membre.ancien', 'x',"
            . " 'membre@exemple.org', '127.0.0.1')");
        $cnx->close();
        $registre = new Registre_clubs($this->racine);
        $avant = $registre->lire('recette');

        $base = $this->reinitialisation()->reinitialiser('recette', 'recette',
            $this->administrateur());

        $this->assertSame($this->base['database'], $base['database']);
        $this->assertSame(array('admin.neuf'),
            $this->valeurs('SELECT username FROM users'));
        $this->assertSame(array((string) $this->niveau_code()),
            $this->valeurs('SELECT MAX(version) FROM migrations'));
        $this->assertSame($avant, $registre->lire('recette'));
    }

    /**
     * Scénario: Une réinitialisation refusée ne touche pas à la base
     *   Étant donné un club en service avec son administrateur
     *   Quand l'opérateur demande sa réinitialisation avec une confirmation erronée
     *   Alors elle est refusée
     *   Et l'administrateur du club est toujours là
     */
    public function testReinitialisationRefuseeNeToucheARien()
    {
        $this->exiger_base_de_test();
        $this->ajouter_club('recette');

        try {
            $this->reinitialisation()->reinitialiser('recette', 'erreur',
                $this->administrateur());
            $this->fail('la réinitialisation aurait dû être refusée');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('confirmation', $e->getMessage());
        }

        $this->assertSame(array('admin.ancien'),
            $this->valeurs('SELECT username FROM users'));
    }
}
