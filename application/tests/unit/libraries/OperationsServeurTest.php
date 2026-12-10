<?php

use PHPUnit\Framework\TestCase;

if (!defined('BASEPATH')) {
    define('BASEPATH', true);
}
require_once APPPATH . 'libraries/Operations_serveur.php';

/**
 * @feature Opérations serveur
 *
 * Registre des opérations serveur et opération 001 (sortir les fichiers de la
 * racine web), sur des arborescences temporaires : aucun fichier de
 * l'instance n'est lu ni modifié.
 */
class OperationsServeurTest extends TestCase
{
    /** Arborescence temporaire : code/ et donnees/ */
    private $racine;

    protected function setUp(): void
    {
        $this->racine = sys_get_temp_dir() . '/gvv_operations_test_' . uniqid('', true);
        mkdir($this->racine . '/code/uploads/documents', 0700, true);
        mkdir($this->racine . '/code/backups', 0700, true);
        mkdir($this->racine . '/code/bin', 0700, true);
        file_put_contents($this->racine . '/code/uploads/.htaccess', 'Require all denied');
        file_put_contents($this->racine . '/code/uploads/documents/.htaccess', 'Require all denied');
        file_put_contents($this->racine . '/code/backups/.htaccess', 'Require all denied');
        $this->racine = realpath($this->racine);
    }

    protected function tearDown(): void
    {
        if (class_exists('Contexte_club', false)) {
            Contexte_club::reinitialiser();
        }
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

    /** Contexte d'une instance dont le code est dans l'arborescence temporaire */
    private function contexte($data_root = null, $racine_web = null)
    {
        return array(
            'racine_code' => $this->racine . '/code',
            'racine_web'  => $racine_web,
            'pointeur'    => $data_root === null ? null : array('data_root' => $data_root, 'club' => 'aeroclub'),
            'club'        => 'aeroclub',
        );
    }

    private function stockage()
    {
        foreach ((new Operations_serveur())->toutes() as $operation) {
            if ($operation->nom() === 'stockage_hors_racine_web') {
                return $operation;
            }
        }
        $this->fail("L'opération stockage_hors_racine_web est absente du registre");
    }

    /**
     * Scénario: Une instance qui n'a pas encore sorti ses fichiers de la racine web se le voit proposer
     *   Étant donné une instance dont les fichiers sont encore dans le répertoire servi par le web
     *   Quand l'administrateur consulte les opérations serveur
     *   Alors le déplacement des fichiers hors de la racine web lui est proposé
     *   Et il est signalé comme une opération de sécurité
     *   Et la commande à lancer et celle qui l'annule lui sont données
     */
    public function testStockage_ProposeTantQueLesFichiersSontDansLaRacineWeb()
    {
        file_put_contents($this->racine . '/code/uploads/documents/facture.pdf', 'pdf');
        $registre = new Operations_serveur(array('contexte' => $this->contexte()));

        $a_faire = $registre->a_faire(188);

        $this->assertCount(1, $a_faire);
        $this->assertSame('stockage_hors_racine_web', $a_faire[0]->nom());
        $this->assertTrue(Operations_serveur::contient_securite($a_faire));
        $commande = $a_faire[0]->commande($this->contexte());
        $this->assertStringContainsString("--root='/var/lib/gvv'", $commande);
        $this->assertStringContainsString("--club='aeroclub'", $commande);
        $this->assertSame($commande . ' --rollback', $a_faire[0]->annulation($this->contexte()));
    }

    /**
     * Scénario: Les fichiers déplacés hors de la racine web, l'opération est reconnue comme faite
     *   Étant donné une instance dont les fichiers sont dans un répertoire de données hors du web
     *   Et dont les anciens répertoires ne contiennent plus que leurs protections
     *   Quand l'administrateur consulte les opérations serveur
     *   Alors le déplacement n'est plus proposé
     *   Et la commande de déplacement donnée auparavant reprend les valeurs choisies
     */
    public function testStockage_FaiteApresLeDeplacement()
    {
        mkdir($this->racine . '/donnees', 0700);
        $contexte = $this->contexte($this->racine . '/donnees');

        $this->assertTrue($this->stockage()->faite($contexte));
        $this->assertSame(array(), (new Operations_serveur(array('contexte' => $contexte)))->a_faire(188));
        $this->assertStringContainsString("--root='" . $this->racine . "/donnees'", $this->stockage()->commande($contexte));
    }

    /**
     * Scénario: Un déplacement incomplet ou vers un mauvais endroit n'est pas reconnu comme fait
     *   Étant donné une instance qui déclare un répertoire de données
     *   Quand ce répertoire n'existe pas
     *   Ou qu'il est à l'intérieur du code ou du répertoire servi par le web
     *   Ou qu'un fichier du club est resté dans un ancien répertoire
     *   Alors le déplacement reste proposé
     */
    public function testStockage_NonFaiteSiLeDeplacementEstIncomplet()
    {
        $operation = $this->stockage();
        mkdir($this->racine . '/donnees', 0700);
        mkdir($this->racine . '/code/donnees', 0700);

        $this->assertFalse($operation->faite($this->contexte($this->racine . '/absente')), 'répertoire absent');
        $this->assertFalse($operation->faite($this->contexte($this->racine . '/code/donnees')), 'sous le code');
        $this->assertFalse($operation->faite($this->contexte($this->racine . '/donnees', $this->racine)), 'sous la racine web');

        file_put_contents($this->racine . '/code/backups/sauvegarde.zip', 'zip');
        $this->assertFalse($operation->faite($this->contexte($this->racine . '/donnees')), 'fichier resté dans backups/');
    }

    /**
     * Scénario: L'annulation du déplacement fait de nouveau proposer l'opération
     *   Étant donné une instance dont les fichiers ont été sortis de la racine web
     *   Quand l'opération est annulée et les fichiers remis à leur place d'origine
     *   Alors le déplacement est de nouveau proposé
     */
    public function testStockage_ProposeDeNouveauApresAnnulation()
    {
        mkdir($this->racine . '/donnees', 0700);
        $this->assertTrue($this->stockage()->faite($this->contexte($this->racine . '/donnees')));

        file_put_contents($this->racine . '/code/uploads/documents/facture.pdf', 'pdf');
        $this->assertFalse($this->stockage()->faite($this->contexte()));
    }

    /**
     * Scénario: Une opération n'est proposée qu'à une base assez récente
     *   Étant donné une opération qui suppose une base mise à jour
     *   Quand la base n'a pas encore atteint ce niveau de mise à jour
     *   Alors l'opération n'est pas proposée
     *   Mais elle l'est dès que la base l'atteint
     */
    public function testRegistre_RespecteLeNiveauDeLaBase()
    {
        $registre = new Operations_serveur(array('contexte' => $this->contexte()));

        $this->assertSame(array(), $registre->a_faire(187));
        $this->assertCount(1, $registre->a_faire(188));
    }

    /**
     * Scénario: Les opérations sont présentées dans l'ordre de leur numéro
     *   Étant donné plusieurs opérations décrites par le registre
     *   Quand elles sont listées
     *   Alors elles apparaissent dans l'ordre de leur numéro
     *   Et une description invalide est signalée comme une erreur
     */
    public function testRegistre_OrdreEtDescriptionInvalide()
    {
        $repertoire = $this->racine . '/operations';
        mkdir($repertoire, 0700);
        file_put_contents("$repertoire/010_essai_dix.php", $this->description('essai_dix'));
        file_put_contents("$repertoire/002_essai_deux.php", $this->description('essai_deux'));

        $noms = array_map(function ($operation) {
            return $operation->numero() . ':' . $operation->nom();
        }, (new Operations_serveur(array('repertoire' => $repertoire)))->toutes());
        $this->assertSame(array('2:essai_deux', '10:essai_dix'), $noms);

        file_put_contents("$repertoire/011_sans_classe.php", '<?php');
        $this->expectException(RuntimeException::class);
        (new Operations_serveur(array('repertoire' => $repertoire)))->toutes();
    }

    private function description($nom)
    {
        return '<?php class Operation_' . $nom . ' extends Operation_serveur {
            public function nature() { return self::MAINTENANCE; }
            public function portee() { return self::INSTANCE; }
            public function niveau_migration() { return 0; }
            public function commande(array $c) { return "true"; }
            public function annulation(array $c) { return "true"; }
            public function faite(array $c) { return false; }
        }';
    }
    /**
     * Scénario: Les opérations serveur ne sont pas signalées aux administrateurs d'un club hébergé
     *   Étant donné une opération serveur qui reste à faire
     *   Quand l'administrateur d'une installation indépendante ouvre GVV
     *   Alors l'opération lui est signalée
     *   Mais l'administrateur d'un club hébergé sur une installation commune n'en voit aucune
     */
    public function testSignalement_AbsentPourUnClubHeberge()
    {
        require_once APPPATH . 'libraries/Resolveur_club.php';
        $registre = new Operations_serveur(array('contexte' => $this->contexte()));

        Contexte_club::reinitialiser();
        Contexte_club::installer(Contexte_club::pour_instance(null));
        $this->assertNotEmpty($registre->a_signaler(188));

        $data_root = $this->racine . '/plateforme';
        mkdir($data_root . '/clubs/alpha', 0700, true);
        file_put_contents($data_root . '/clubs/alpha/club_plateforme.php', '<?php return ' . var_export(array(
            'statut' => 'actif',
            'adresse_principale' => 'https://alpha.example.org/',
            'base' => array('hostname' => 'localhost', 'username' => 'u', 'password' => 'p', 'database' => 'd'),
            'cle_session' => str_repeat('k', 40),
        ), true) . ';');
        $resolution = Resolveur_club::resoudre_commande('alpha', array('data_root' => $data_root));
        Contexte_club::reinitialiser();
        Contexte_club::installer($resolution['contexte']);
        $this->assertSame(array(), $registre->a_signaler(188));
        $this->assertSame(array(), $registre->a_faire_sur_ce_serveur());
        $this->assertNotEmpty($registre->a_faire(188), 'la commande de l\'opérateur les voit toujours');
    }
}
