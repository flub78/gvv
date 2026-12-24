<?php

use PHPUnit\Framework\TestCase;

require_once APPPATH . 'libraries/Ajout_club.php';

/*
 * Ajout d'un club avec une vraie base (lot 4 multi-clubs, étape 5), sur une
 * racine de données temporaire. La base de test vide est décrite par
 * application/config/club_test.php (modèle : club_test.example.php) ; sans
 * elle, les tests sont ignorés. Chaque test vide la base à la fin, y compris
 * en cas d'échec.
 *
 * @feature Hébergement multi-clubs
 */
class AjoutClubMysqlTest extends TestCase
{
    /** Racine de données temporaire, propre au test */
    private $racine;

    /** Accès à la base de test */
    private $base;

    protected function setUp(): void
    {
        $this->racine = sys_get_temp_dir() . '/gvv_ajout_club_mysql_' . uniqid('', true);
        mkdir($this->racine . '/plateforme', 0700, true);
    }

    /**
     * Base de test vide, ou test ignoré si le poste n'en a pas.
     */
    private function exiger_base_de_test()
    {
        $fichier = Gvv_storage::racine_code() . '/application/config/club_test.php';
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
            $this->fail("La base de test {$base['database']} doit être vide et réservée aux tests : " . $e->getMessage());
        }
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

    private function connecter()
    {
        $b = $this->base;
        return new mysqli($b['hostname'], $b['username'], $b['password'], $b['database']);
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

    /** Ajout d'un club sur la racine temporaire, avec le schéma donné */
    private function ajout($schema = null)
    {
        return new Ajout_club($this->racine,
            $schema !== null ? $schema : Gvv_storage::racine_code() . '/install/gvv_init.sql', $this->niveau_code());
    }

    /** Niveau de migration attendu par le code */
    private function niveau_code()
    {
        $config = array();
        include Gvv_storage::racine_code() . '/application/config/migration.php';
        return (int) $config['migration_version'];
    }

    private function saisie(?array $base = null)
    {
        return array(
            'adresse_principale' => 'https://nouveau.example.org/',
            'adresses_secondaires' => array(),
            'sigle' => 'ACN',
            'nom' => 'Aéroclub du nouveau',
            'base' => $base !== null ? $base : $this->base,
            'administrateur' => array('identifiant' => 'admin.nouveau', 'email' => 'admin@nouveau.example.org',
                'mot_de_passe' => 'un-long-mot-de-passe'),
        );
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
     * Scénario: Un nouveau club est prêt, avec son seul administrateur
     *   Étant donné une base vide créée par l'opérateur pour un nouveau club
     *   Quand l'opérateur ajoute le club avec son identité et son premier administrateur
     *   Alors le club est déclaré, actif, à son adresse
     *   Et sa base est au niveau de la version installée
     *   Et le premier administrateur est le seul compte du club, avec tous les droits
     *   Et aucun compte de test n'existe dans sa base
     *   Et le club a son nom et ses propres clés de chiffrement
     */
    public function testAddedClubIsReadyWithOnlyItsAdministrator()
    {
        $this->exiger_base_de_test();
        $this->ajout()->ajouter('nouveau', $this->saisie());

        $declaration = Plateforme_clubs::lire_declaration($this->racine, 'nouveau');
        $this->assertSame('actif', $declaration['statut']);
        $this->assertSame('nouveau', Plateforme_clubs::lire_index($this->racine)['nouveau.example.org']);

        $this->assertSame(array((string) $this->niveau_code()),
            $this->valeurs('SELECT MAX(version) FROM migrations'));
        $this->assertSame(array('admin.nouveau'), $this->valeurs('SELECT username FROM users'));
        $this->assertSame(array('2'), $this->valeurs('SELECT role_id FROM users'));
        // Administrateur pour toutes les sections, y compris celles créées ensuite
        $this->assertSame(array(''), $this->valeurs("SELECT IFNULL(r.section_id, '') FROM user_roles_per_section r JOIN types_roles t"
            . " ON t.id = r.types_roles_id WHERE t.nom = 'club-admin'"));
        $this->assertSame(array(), $this->valeurs("SELECT mlogin FROM membres"));

        $config = $this->racine . '/clubs/nouveau/config/';
        $this->assertStringContainsString('Aéroclub du nouveau', file_get_contents($config . 'club.php'));
        $this->assertRegExp('/helloasso_crypto_key\'\] = \'[0-9a-f]{64}\'/',
            file_get_contents($config . 'helloasso_crypto.php'));
        $this->assertStringContainsString('agenda_google_cle', file_get_contents($config . 'agenda_google.php'));
    }

    /**
     * Scénario: Un nouveau club a son propre titre et ses propres secrets
     *   Étant donné une base vide créée par l'opérateur pour un nouveau club
     *   Quand l'opérateur ajoute le club avec son nom
     *   Alors le titre de l'application du club est son nom
     *   Et le club a sa propre phrase de chiffrement des fichiers, différente de celle du modèle
     *   Et il a ses propres secrets de déclenchement des tâches planifiées
     */
    public function testAddedClubHasItsOwnTitleAndSecrets()
    {
        $this->exiger_base_de_test();
        $this->ajout()->ajouter('nouveau', $this->saisie());

        $lire = function ($fichier) {
            $config = array();
            include $fichier;
            return $config;
        };
        $club = $lire($this->racine . '/clubs/nouveau/config/program.php');
        $modele = $lire(Gvv_storage::racine_code() . '/application/config/program.example.php');

        $this->assertSame('Aéroclub du nouveau', $club['program_title']);
        foreach (array('passphrase', 'reservation_scheduler_secret', 'alarm_scheduler_secret') as $secret) {
            $this->assertRegExp('/^[0-9a-f]{48}$/', $club[$secret], $secret);
            $this->assertNotSame($modele[$secret], $club[$secret], $secret);
        }
    }

    /**
     * Scénario: Un ajout interrompu ne laisse rien derrière lui
     *   Étant donné une base vide créée par l'opérateur pour un nouveau club
     *   Et un schéma initial qui échoue en cours de chargement
     *   Quand l'opérateur ajoute le club
     *   Alors l'ajout est refusé en citant l'erreur
     *   Et le club n'est pas déclaré
     *   Et son répertoire n'existe pas
     *   Et la base fournie est de nouveau vide, prête pour un nouvel essai
     */
    public function testInterruptedAdditionLeavesNothingBehind()
    {
        $this->exiger_base_de_test();
        $niveau = $this->niveau_code();
        $schema = $this->racine . '/casse.sql';
        file_put_contents($schema, "CREATE TABLE migrations (version INT);\n"
            . "INSERT INTO `migrations` VALUES ($niveau);\nCETTE LIGNE N'EST PAS DU SQL;\n");
        try {
            $this->ajout($schema)->ajouter('nouveau', $this->saisie());
            $this->fail('un schéma qui échoue aurait dû arrêter l\'ajout');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('chargement du schéma initial', $e->getMessage());
        }
        $this->assertFalse(Plateforme_clubs::club_declare($this->racine, 'nouveau'));
        $this->assertFalse(is_dir($this->racine . '/clubs/nouveau'));
        Base_club::verifier_nouvelle($this->base);
    }

    /**
     * Scénario: La base d'un club en service n'est jamais réutilisée
     *   Étant donné un club en service, dont la base contient ses données
     *   Quand l'opérateur ajoute un nouveau club en indiquant cette base
     *   Alors l'ajout est refusé parce que la base n'est pas vide
     *   Et rien n'est créé sur la plateforme
     */
    public function testDatabaseOfRunningClubIsNeverReused()
    {
        $db = get_instance()->db;
        $saisie = $this->saisie(array('hostname' => 'localhost', 'username' => 'x', 'password' => 'x', 'database' => 'x'));
        $saisie['base'] = array('hostname' => $db->hostname, 'username' => $db->username,
            'password' => $db->password, 'database' => $db->database);
        try {
            $this->ajout()->ajouter('nouveau', $saisie);
            $this->fail('la base d\'un club en service aurait dû être refusée');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString("n'est pas vide", $e->getMessage());
        }
        $this->assertFalse(is_dir($this->racine . '/clubs/nouveau'));
    }

    /**
     * Scénario: L'opérateur obtient un accès administrateur à un club en service
     *   Étant donné un club en service dont l'opérateur ne connaît aucun mot de passe
     *   Quand l'opérateur demande un accès sous un identifiant qui n'existe pas dans le club
     *   Alors un compte administrateur du club est créé sous cet identifiant
     *   Et son mot de passe est celui saisi par l'opérateur
     */
    public function testOperatorGetsAdministratorAccessToARunningClub()
    {
        $this->exiger_base_de_test();
        $this->ajout()->ajouter('nouveau', $this->saisie());
        $cnx = $this->connecter();
        try {
            $r = Premier_administrateur::acces_operateur($cnx, 'operateur', 'op@example.org', 'un-autre-mot-de-passe');
        } finally {
            $cnx->close();
        }

        $this->assertSame(array('cree' => true, 'admin' => true), $r);
        $this->assertSame(array('2'), $this->valeurs("SELECT role_id FROM users WHERE username = 'operateur'"));
        $empreinte = $this->valeurs("SELECT password FROM users WHERE username = 'operateur'")[0];
        $this->assertTrue($this->mot_de_passe_reconnu('un-autre-mot-de-passe', $empreinte));
    }

    /**
     * Scénario: L'accès de l'opérateur sous un compte existant ne change que son mot de passe
     *   Étant donné un club en service dont un membre a un compte bloqué, sans droit d'administration
     *   Quand l'opérateur demande un accès sous l'identifiant de ce membre
     *   Alors le mot de passe du compte est remplacé par celui saisi et le compte est débloqué
     *   Mais le compte garde ses droits et sa fiche de membre
     *   Et l'opérateur est averti que ce compte n'est pas administrateur
     */
    public function testOperatorAccessToAnExistingAccountOnlyReplacesItsPassword()
    {
        $this->exiger_base_de_test();
        $this->ajout()->ajouter('nouveau', $this->saisie());
        $cnx = $this->connecter();
        try {
            $this->assertTrue($cnx->query(
                "INSERT INTO users (role_id, username, password, email,"
                . " banned, last_ip, created) VALUES (1, 'membre.club', 'x',"
                . " 'membre@example.org', 1, '127.0.0.1', NOW())"),
                'Compte du membre non créé : ' . $cnx->error);
            $droits_avant = $this->valeurs("SELECT COUNT(*) FROM user_roles_per_section r JOIN users u"
                . " ON u.id = r.user_id WHERE u.username = 'membre.club'");
            $r = Premier_administrateur::acces_operateur($cnx, 'membre.club', null, 'un-autre-mot-de-passe');
        } finally {
            $cnx->close();
        }

        $this->assertSame(array('cree' => false, 'admin' => false), $r);
        $this->assertSame(array('1'), $this->valeurs("SELECT role_id FROM users WHERE username = 'membre.club'"));
        $this->assertSame(array('0'), $this->valeurs("SELECT banned FROM users WHERE username = 'membre.club'"));
        $this->assertSame($droits_avant, $this->valeurs("SELECT COUNT(*) FROM user_roles_per_section r JOIN users u"
            . " ON u.id = r.user_id WHERE u.username = 'membre.club'"));
        $empreinte = $this->valeurs("SELECT password FROM users WHERE username = 'membre.club'")[0];
        $this->assertTrue($this->mot_de_passe_reconnu('un-autre-mot-de-passe', $empreinte));
    }

    /**
     * Scénario: L'opérateur accède à un club dont la base n'est pas encore à jour
     *   Étant donné un club dont la base date d'avant le nouveau format des mots de passe
     *   Quand l'opérateur demande un accès à ce club
     *   Alors le mot de passe saisi est enregistré en entier, à l'ancien format
     *   Et il est reconnu
     */
    public function testOperatorAccessToANotYetMigratedClub()
    {
        $this->exiger_base_de_test();
        $this->ajout()->ajouter('nouveau', $this->saisie());
        $cnx = $this->connecter();
        try {
            Premier_administrateur::retirer_comptes($cnx);
            $this->assertTrue($cnx->query('ALTER TABLE users DROP password_is_login,'
                . ' DROP password_changed_at, MODIFY password VARCHAR(34) NOT NULL'), $cnx->error);
            Premier_administrateur::acces_operateur($cnx, 'operateur', 'op@example.org', 'un-autre-mot-de-passe');
        } finally {
            $cnx->close();
        }

        $empreinte = $this->valeurs("SELECT password FROM users WHERE username = 'operateur'")[0];
        $this->assertTrue(Mot_de_passe::est_ancien_format($empreinte));
        $this->assertTrue($this->mot_de_passe_reconnu('un-autre-mot-de-passe', $empreinte));
    }

    /** Vérification d'un mot de passe comme à la connexion, sel vide */
    private function mot_de_passe_reconnu($mot_de_passe, $empreinte)
    {
        return Mot_de_passe::verifier($mot_de_passe, $mot_de_passe, $empreinte);
    }
}
