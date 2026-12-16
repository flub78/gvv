<?php

use PHPUnit\Framework\TestCase;

require_once APPPATH . 'libraries/Ajout_club.php';

/*
 * Ajout d'un club à l'hébergement commun (lot 4 multi-clubs, étape 5) :
 * contrôles faits avant toute écriture, sur une racine de données
 * temporaire. L'ajout complet, avec une vraie base, est vérifié par
 * application/tests/mysql/AjoutClubMysqlTest.php.
 *
 * @feature Hébergement multi-clubs
 */
class AjoutClubTest extends TestCase
{
    /** Racine de données temporaire, propre au test */
    private $racine;

    protected function setUp(): void
    {
        $this->racine = sys_get_temp_dir() . '/gvv_ajout_club_test_' . uniqid('', true);
        mkdir($this->racine . '/plateforme', 0700, true);
        (new Registre_clubs($this->racine))->ecrire('existant', array(
            'statut' => 'actif',
            'adresse_principale' => 'https://existant.example.org/',
            'adresses_secondaires' => array(),
            'base' => array('hostname' => 'localhost', 'username' => 'u', 'password' => 'p', 'database' => 'd'),
            'cle_session' => str_repeat('k', 40),
        ));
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

    /** Niveau de migration attendu par le code */
    private function niveau_code()
    {
        $config = array();
        include Gvv_storage::racine_code() . '/application/config/migration.php';
        return (int) $config['migration_version'];
    }

    private function ajout($schema = null)
    {
        return new Ajout_club($this->racine,
            $schema !== null ? $schema : Gvv_storage::racine_code() . '/install/gvv_init.sql', $this->niveau_code());
    }

    private function saisie(array $changements = array())
    {
        return array_merge(array(
            'adresse_principale' => 'https://nouveau.example.org/',
            'adresses_secondaires' => array('www.nouveau.example.org'),
            'sigle' => 'ACN',
            'nom' => 'Aéroclub du nouveau',
            'base' => array('hostname' => 'localhost', 'username' => 'nouveau', 'password' => 'secret', 'database' => 'nouveau'),
            'administrateur' => array('identifiant' => 'admin.nouveau', 'email' => 'admin@nouveau.example.org',
                'mot_de_passe' => 'un-long-mot-de-passe'),
        ), $changements);
    }

    /** Fichiers de la racine, pour vérifier qu'un refus n'a rien écrit */
    private function fichiers()
    {
        $liste = array();
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->racine, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST);
        foreach ($it as $f) {
            $liste[] = substr($f->getPathname(), strlen($this->racine));
        }
        sort($liste);
        return $liste;
    }

    /**
     * Scénario: Une saisie complète est acceptée avant de toucher à la base
     *   Étant donné une plateforme qui héberge déjà un club
     *   Quand l'opérateur saisit un nouveau club avec ses adresses, son identité, l'accès à sa base et son premier administrateur
     *   Alors la saisie ne soulève aucune objection
     */
    public function testCompleteInputHasNoError()
    {
        $this->assertSame(array(), $this->ajout()->erreurs('nouveau', $this->saisie()));
    }

    /**
     * Scénario: Un club ne peut pas prendre l'adresse d'un autre
     *   Étant donné une plateforme qui héberge déjà un club
     *   Quand l'opérateur ajoute un nouveau club à l'adresse de ce club
     *   Alors l'ajout est refusé en citant le club qui a déjà cette adresse
     *   Et rien n'est écrit sur la plateforme
     */
    public function testAddressOfAnotherClubIsRefused()
    {
        $avant = $this->fichiers();
        try {
            $this->ajout()->ajouter('nouveau', $this->saisie(array('adresse_principale' => 'https://existant.example.org/')));
            $this->fail('une adresse déjà prise aurait dû être refusée');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('existant', $e->getMessage());
        }
        $this->assertSame($avant, $this->fichiers());
    }

    /**
     * Scénario: Un club déjà déclaré, ou en cours de création, n'est pas ajouté à nouveau
     *   Étant donné une plateforme qui héberge déjà un club
     *   Quand l'opérateur ajoute un club sous le même identifiant
     *   Alors l'ajout est refusé parce que le club est déjà déclaré
     *   Quand il ajoute un club dont le répertoire existe sans déclaration
     *   Alors l'ajout est refusé en signalant ce répertoire
     */
    public function testExistingClubOrDirectoryIsRefused()
    {
        $this->assertStringContainsString('déjà déclaré',
            implode(' ; ', $this->ajout()->erreurs('existant', $this->saisie())));
        mkdir($this->racine . '/clubs/orphelin', 0700, true);
        $this->assertStringContainsString('existe déjà',
            implode(' ; ', $this->ajout()->erreurs('orphelin', $this->saisie())));
    }

    /**
     * Scénario: Toutes les erreurs de saisie sont signalées ensemble
     *   Étant donné une plateforme
     *   Quand l'opérateur ajoute un club sans sigle, avec un administrateur sans email valide et un mot de passe trop court
     *   Alors l'ajout est refusé en citant chacune de ces erreurs
     */
    public function testAllInputErrorsAreReportedTogether()
    {
        $erreurs = implode(' ; ', $this->ajout()->erreurs('nouveau', $this->saisie(array(
            'sigle' => '',
            'administrateur' => array('identifiant' => 'admin', 'email' => 'pas-un-email', 'mot_de_passe' => 'court'),
        ))));
        $this->assertStringContainsString('sigle', $erreurs);
        $this->assertStringContainsString('email', $erreurs);
        $this->assertStringContainsString('mot de passe', $erreurs);
    }

    /**
     * Scénario: Un club ne démarre pas sur un schéma initial en retard sur le code
     *   Étant donné un schéma initial qui n'est pas au niveau attendu par la version installée
     *   Quand l'opérateur ajoute un club
     *   Alors l'ajout est refusé en demandant de régénérer le schéma initial
     */
    public function testOutdatedInitialSchemaIsRefused()
    {
        $schema = $this->racine . '/ancien.sql';
        file_put_contents($schema, "INSERT INTO `migrations` VALUES (1);\n");
        $erreurs = implode(' ; ', $this->ajout($schema)->erreurs('nouveau', $this->saisie()));
        $this->assertStringContainsString('gvv_schema_initial.php', $erreurs);
    }

    /**
     * Scénario: Un club n'est pas ajouté tant que les fichiers communs gardent les réglages d'un autre club
     *   Étant donné une installation dont les fichiers communs contiennent encore le nom et le compte d'envoi d'emails d'un club
     *   Quand l'opérateur s'apprête à ajouter un nouveau club
     *   Alors l'ajout est refusé avant toute saisie, en citant les fichiers et les réglages à ranger
     *   Et rien n'est écrit sur la plateforme
     *   Quand ces réglages sont rangés et les fichiers communs remis au modèle
     *   Alors l'ajout n'est plus refusé pour cette raison
     */
    public function testClubSettingsLeftInSharedFilesBlockTheAddition()
    {
        $config = $this->racine . '/config_commune';
        mkdir($config);
        $source = Gvv_storage::racine_code() . '/application/config/';
        foreach (array('club', 'email') as $nom) {
            copy("$source$nom.example.php", "$config/$nom.example.php");
            copy("$source$nom.example.php", "$config/$nom.php");
        }
        $commun = "$config/club.php";
        file_put_contents($commun, "\n\$config['nom_club'] = 'Aéroclub d\\'origine';\n", FILE_APPEND);
        file_put_contents("$config/email.php", "\n\$config['smtp_pass'] = 'secret-origine';\n", FILE_APPEND);
        $ajout = new Ajout_club($this->racine, Gvv_storage::racine_code() . '/install/gvv_init.sql',
            $this->niveau_code(), '', $config);
        $avant = $this->fichiers();

        $prealables = implode(' ; ', $ajout->erreurs_config_commune());
        $this->assertStringContainsString('club.php (nom_club)', $prealables);
        $this->assertStringContainsString('email.php (smtp_pass)', $prealables);
        $this->assertStringNotContainsString('secret-origine', $prealables);
        try {
            $ajout->ajouter('nouveau', $this->saisie());
            $this->fail('des réglages de club dans les fichiers communs auraient dû être refusés');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('club.php (nom_club)', $e->getMessage());
        }
        $this->assertSame($avant, $this->fichiers());

        copy("$config/club.example.php", $commun);
        copy("$config/email.example.php", "$config/email.php");
        $this->assertSame(array(), $ajout->erreurs_config_commune());
        $this->assertSame(array(), $ajout->erreurs('nouveau', $this->saisie()));
    }
}
