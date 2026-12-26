<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/ComptesDeTest.php';

/**
 * Migrations 105 et 108 : numéro de membre.
 *
 * Elles sont jouées sur une copie de la structure de la table des membres,
 * peuplée de membres fictifs. La vraie table n'est jamais modifiée : même
 * interrompu, le test ne touche pas aux numéros des membres du club.
 *
 * @feature Cartes de membre
 */
class CartesMembreMigrationTest extends TestCase
{
    // Nom fixe : la copie laissée par un test interrompu est supprimée au
    // lancement suivant
    const COPIE = 'zren_test_numeros';

    private $db;
    private $ajout;
    private $numerotation;
    private $vraie_table;

    protected function setUp(): void
    {
        $CI =& get_instance();
        $this->db = $CI->db;
        $this->vraie_table = $this->vraie_table();

        $this->db->query('DROP TABLE IF EXISTS ' . self::COPIE);
        $this->db->query('CREATE TABLE ' . self::COPIE . ' LIKE membres');
        $this->ajout = $this->migration('105_mnumero_membre.php',
            'Migration_Mnumero_membre');
        $this->numerotation = $this->migration('108_mnumero_autoincrement.php',
            'Migration_Mnumero_autoincrement');

        // Retour à l'état d'avant les numéros de membre
        $this->numerotation->down();
        $this->ajout->down();
        foreach (array('zoe', 'alice', 'marc') as $login) {
            $this->inscrire($login);
        }
    }

    protected function tearDown(): void
    {
        $this->db->query('DROP TABLE IF EXISTS ' . self::COPIE);
        $this->assertSame($this->vraie_table, $this->vraie_table(),
            'la table des membres du club ne doit pas changer');
    }

    /** Migration jouée sur la copie */
    private function migration($fichier, $classe)
    {
        if (!class_exists('CI_Migration')) {
            require_once BASEPATH . 'libraries/Migration.php';
        }
        if (!class_exists($classe)) {
            require_once APPPATH . 'migrations/' . $fichier;
        }
        $migration = new $classe();
        $migration->db = new BaseRenommeePourTest($this->db, 'membres',
            self::COPIE);
        return $migration;
    }

    /** Structure et numéros de la vraie table */
    private function vraie_table()
    {
        return array(
            $this->db->query('SHOW CREATE TABLE membres')->row_array(),
            $this->db->query('SELECT mlogin, mnumero FROM membres'
                . ' ORDER BY mlogin')->result_array());
    }

    private function inscrire($login)
    {
        $this->db->insert(self::COPIE, array('mlogin' => $login,
            'mnom' => 'Fictif', 'mprenom' => $login));
    }

    /** Définition de la colonne du numéro, null si elle n'existe pas */
    private function colonne()
    {
        return $this->db->query('SHOW COLUMNS FROM ' . self::COPIE
            . " LIKE 'mnumero'")->row_array() ?: null;
    }

    /** Numéro de chaque membre fictif */
    private function numeros()
    {
        $lignes = $this->db->query('SELECT mlogin, mnumero FROM '
            . self::COPIE . ' ORDER BY mlogin')->result_array();
        return array_map(function ($n) {
            return $n === null ? null : (int) $n;
        }, array_column($lignes, 'mnumero', 'mlogin'));
    }

    /**
     * Scénario: Le numéro de membre est ajouté sans rien changer aux fiches
     *   Étant donné un club dont les membres n'ont pas de numéro
     *   Quand GVV est mis à jour pour gérer les numéros de membre
     *   Alors tous les membres sont conservés
     *   Et leur numéro est vide en attendant d'être attribué
     */
    public function testNumberIsAddedEmptyToExistingMembers()
    {
        $this->assertNull($this->colonne());

        $this->ajout->up();

        $this->assertSame('YES', $this->colonne()['Null']);
        $this->assertStringStartsWith('int', $this->colonne()['Type']);
        $this->assertSame(
            array('alice' => null, 'marc' => null, 'zoe' => null),
            $this->numeros());
    }

    /**
     * Scénario: Chaque membre reçoit un numéro différent
     *   Étant donné un membre qui a déjà un numéro et deux qui n'en ont pas
     *   Quand GVV est mis à jour pour attribuer les numéros
     *   Alors le premier garde son numéro
     *   Et les autres reçoivent les numéros suivants, par ordre d'identifiant
     *   Et un nouveau membre reçoit ensuite le numéro suivant
     */
    public function testEveryMemberGetsItsOwnNumber()
    {
        $this->ajout->up();
        $this->db->where('mlogin', 'marc')
            ->update(self::COPIE, array('mnumero' => 40));

        $this->numerotation->up();
        $this->assertSame(array('alice' => 41, 'marc' => 40, 'zoe' => 42),
            $this->numeros());

        $this->inscrire('bruno');
        $this->assertSame(43, $this->numeros()['bruno']);
    }

    /**
     * Scénario: Le retour à la version précédente retire les numéros
     *   Étant donné un club dont les membres ont un numéro
     *   Quand GVV revient à la version sans attribution automatique
     *   Alors les membres gardent leur numéro
     *   Quand GVV revient à la version sans numéro de membre
     *   Alors les numéros disparaissent
     *   Mais les membres sont conservés
     */
    public function testGoingBackRemovesNumbersButKeepsMembers()
    {
        $this->ajout->up();
        $this->numerotation->up();
        $attribues = $this->numeros();

        $this->numerotation->down();
        $this->assertSame($attribues, $this->numeros());
        $this->assertSame('YES', $this->colonne()['Null']);

        $this->ajout->down();
        $this->assertNull($this->colonne());
        $this->assertSame(3, (int) $this->db->query('SELECT COUNT(*) AS n FROM '
            . self::COPIE)->row()->n);
    }
}
