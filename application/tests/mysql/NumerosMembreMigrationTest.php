<?php

/**
 * @feature Membres
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/PanneSql.php';

/**
 * Migration 209 : numéros de membre manquants ou à zéro.
 *
 * Une table temporaire du même nom masque la table des membres pour cette
 * seule connexion : la vraie table n'est ni lue ni modifiée.
 */
class NumerosMembreMigrationTest extends TestCase
{
    use PanneSql;

    private $db;

    protected function setUp(): void
    {
        $this->db = get_instance()->db;
        if (!class_exists('CI_Migration')) {
            require_once BASEPATH . 'libraries/Migration.php';
        }
        require_once APPPATH . 'migrations/209_numeros_membre.php';

        $this->masquer_membres();
    }

    private function masquer_membres($colonnes = '')
    {
        $cree = $this->db->query("CREATE TEMPORARY TABLE membres (
            mlogin varchar(25) NOT NULL PRIMARY KEY,
            mnumero int(10) unsigned DEFAULT NULL $colonnes)");
        $vide = $this->db->query('SELECT COUNT(*) AS n FROM membres')->row();
        if (!$cree || (int) $vide->n !== 0) {
            $this->fail('La table temporaire ne masque pas celle des membres');
        }
    }

    protected function tearDown(): void
    {
        // Ferme la vraie connexion, et sa table temporaire, si elle a servi
        $this->reparer();
        // TEMPORARY : ne peut pas supprimer la vraie table
        get_instance()->db->query('DROP TEMPORARY TABLE IF EXISTS membres');
    }

    private function membres($numeros)
    {
        foreach ($numeros as $login => $numero) {
            $this->db->query("INSERT INTO membres VALUES ('$login', "
                . ($numero === NULL ? 'NULL' : $numero) . ')');
        }
    }

    private function numeros()
    {
        $lignes = $this->db->query('SELECT mlogin, mnumero FROM membres
            ORDER BY mlogin')->result_array();
        return array_map(function ($n) {
            return $n === NULL ? NULL : (int) $n;
        }, array_column($lignes, 'mnumero', 'mlogin'));
    }

    /**
     * Scénario: Les numéros manquants sont attribués sans toucher aux autres
     *   Étant donné des membres ayant déjà un numéro
     *   Et des membres sans numéro ou dont le numéro vaut zéro
     *   Quand l'application est mise à jour
     *   Alors les numéros déjà attribués sont inchangés
     *   Et les autres membres reçoivent les numéros qui suivent le plus grand
     */
    public function testMissingNumbersFollowTheHighestOne()
    {
        $this->membres(array('a' => 0, 'b' => 7, 'c' => NULL, 'd' => 2,
            'e' => 0));

        (new Migration_Numeros_membre())->up();

        $this->assertSame(array('a' => 8, 'b' => 7, 'c' => 9, 'd' => 2,
            'e' => 10), $this->numeros());
    }

    /**
     * Scénario: Après la mise à jour, un nouveau membre reçoit un numéro
     *   Étant donné un club dont des membres n'avaient pas de numéro
     *   Quand l'application est mise à jour puis qu'un membre est ajouté
     *   Alors il reçoit le numéro suivant
     *   Et un numéro déjà attribué ne peut pas être donné à un autre membre
     */
    public function testNewMembersAreNumberedAndNumbersStayUnique()
    {
        $this->membres(array('a' => 0, 'b' => 0, 'c' => 5));

        (new Migration_Numeros_membre())->up();
        $this->db->query("INSERT INTO membres (mlogin) VALUES ('d')");
        // Le type de l'exception dépend du réglage laissé par d'autres tests
        $refus = '';
        try {
            $this->db->query("INSERT INTO membres VALUES ('e', 5)");
        } catch (Exception $e) {
            $refus = $e->getMessage();
        }

        $this->assertStringContainsString("Duplicate entry '5'", $refus);
        $this->assertSame(array('a' => 6, 'b' => 7, 'c' => 5, 'd' => 8),
            $this->numeros());
    }

    /**
     * Scénario: Une numérotation déjà complète n'est pas modifiée
     *   Étant donné un club dont tous les membres ont un numéro différent
     *   Quand l'application est mise à jour, même deux fois
     *   Alors tous les numéros sont inchangés
     */
    public function testCompleteNumberingIsLeftUntouched()
    {
        $avant = array('a' => 3, 'b' => 1);
        $this->membres($avant);

        (new Migration_Numeros_membre())->up();
        (new Migration_Numeros_membre())->up();

        $this->assertSame($avant, $this->numeros());
    }

    /**
     * Scénario: Un numéro partagé par deux membres arrête la mise à jour
     *   Étant donné deux membres portant le même numéro
     *   Quand l'application est mise à jour
     *   Alors la mise à jour s'arrête en nommant ces membres
     *   Et aucun numéro n'est modifié
     */
    public function testSharedNumberStopsWithoutChangingAnything()
    {
        $avant = array('a' => 4, 'b' => 4, 'c' => NULL);
        $this->membres($avant);

        $message = '';
        try {
            (new Migration_Numeros_membre())->up();
        } catch (RuntimeException $e) {
            $message = $e->getMessage();
        }

        $this->assertStringContainsString('4 (a, b)', $message);
        $this->assertSame($avant, $this->numeros());
    }

    /**
     * Scénario: Une mise à jour qui échoue le signale
     *   Étant donné une base où la numérotation automatique est impossible
     *   Quand l'application est mise à jour
     *   Alors la mise à jour s'arrête avec la raison de l'échec
     */
    public function testDatabaseErrorStopsWithItsReason()
    {
        // La base simulée lève ses propres exceptions : il faut le vrai pilote
        $this->db = $this->vraie_base();
        // Une seule colonne automatique est permise par table
        $this->masquer_membres(', autre int NOT NULL AUTO_INCREMENT UNIQUE');
        $this->db->query("INSERT INTO membres (mlogin) VALUES ('a')");

        $message = '';
        try {
            (new Migration_Numeros_membre())->up();
        } catch (RuntimeException $e) {
            $message = $e->getMessage();
        }

        $this->assertStringContainsString('Migration 209', $message);
        $this->assertStringContainsString('auto column', $message);
    }

    /**
     * Scénario: Revenir à la version précédente garde les numéros attribués
     *   Étant donné un membre ayant reçu un numéro à la mise à jour
     *   Quand on revient à la version précédente de l'application
     *   Alors il garde son numéro
     */
    public function testGoingBackKeepsTheNumbers()
    {
        $this->membres(array('a' => 0, 'b' => 3));

        (new Migration_Numeros_membre())->up();
        $this->assertTrue((new Migration_Numeros_membre())->down());

        $this->assertSame(array('a' => 4, 'b' => 3), $this->numeros());
    }
}
