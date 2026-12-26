<?php

use PHPUnit\Framework\TestCase;

require_once APPPATH . 'libraries/Mot_de_passe.php';
require_once APPPATH . 'libraries/Renouvellement_mot_de_passe.php';
require_once __DIR__ . '/ComptesDeTest.php';

/**
 * Contrôle des carnets de route : pages et exports demandés par HTTP. Le
 * calcul des écarts d'horamètre est testé par CarnetRouteContinuiteTest. Le
 * test crée un avion, son pilote et ses vols, et les supprime.
 *
 * @feature Carnets de route
 */
class CarnetsRouteTest extends TestCase
{
    use ComptesDeTest {
        setUp as private preparer_comptes;
        tearDown as private supprimer_comptes;
    }

    private $avion;

    protected function setUp(): void
    {
        $this->preparer_comptes();
        $section = $this->db->query('SELECT MIN(id) AS id FROM sections'
            . ' WHERE id > 0')->row()->id;
        $this->avion = 'Z' . strtoupper(substr($this->prefixe, -8));
        $this->db->insert('machinesa', array('macimmat' => $this->avion,
            'macconstruc' => 'Test', 'macmodele' => 'Test', 'maprix' => 'Aucun',
            'club' => $section));
        $this->db->insert('membres', array('mlogin' => $this->prefixe . 'p',
            'mnom' => $this->prefixe, 'mprenom' => 'Pilote'));
        // Le deuxième vol suit le premier ; il manque deux heures avant le
        // troisième ; le quatrième est hors de la période demandée
        foreach (array(array('2020-03-01', 10, 11), array('2020-03-02', 11, 12),
            array('2020-03-03', 14, 15), array('2020-05-01', 15, 16)) as $v) {
            $this->db->insert('volsa', array('vadate' => $v[0],
                'vapilid' => $this->prefixe . 'p', 'vamacid' => $this->avion,
                'vacdeb' => $v[1], 'vacfin' => $v[2], 'vaduree' => 1,
                'vadc' => 0, 'vacategorie' => 0, 'vahdeb' => 0, 'vahfin' => 0,
                'vaobs' => '', 'club' => $section));
        }
    }

    protected function tearDown(): void
    {
        $this->db->where('vamacid', $this->avion)->delete('volsa');
        $this->db->where('macimmat', $this->avion)->delete('machinesa');
        $this->db->where('mnom', $this->prefixe)->delete('membres');
        $this->supprimer_comptes();
    }

    private function choisir($cookie)
    {
        return GvvTestHttp::post($this->url('carnets_route/filter'), array(
            'carnet_macid' => $this->avion, 'carnet_date_debut' => '2020-03-01',
            'carnet_date_fin' => '2020-03-31'), $cookie);
    }

    /**
     * Scénario: Les responsables du club contrôlent le carnet de route d'un avion
     *   Étant donné un avion dont trois vols du mois sont enregistrés, avec deux heures d'horamètre manquantes avant le dernier
     *   Quand un membre du conseil ou l'administrateur du club choisit cet avion et ce mois
     *   Alors le contrôle lui est proposé dans le menu
     *   Et il voit les trois vols, et l'écart de deux heures entre les deux derniers
     *   Et le tableur contient les mêmes lignes, et le document imprimable est produit
     */
    public function testBoardAndAdminCheckLogbook()
    {
        foreach (array('ca', 'club-admin') as $role) {
            $c = $this->connecter_role($role);
            $this->assertStringContainsString('carnets_route/page',
                $this->ouvrir('vols_avion/page', $c)['body'], $role);
            $this->choisir($c);
            $r = $this->ouvrir('carnets_route/page', $c);
            $this->assertSame(200, $r['status'], $role);
            foreach (array('01/03/2020', '02/03/2020', '03/03/2020') as $jour) {
                $this->assertStringContainsString($jour, $r['body'], $role);
            }
            $this->assertStringNotContainsString('01/05/2020', $r['body'], $role);

            $csv = $this->ouvrir('carnets_route/csv', $c);
            $lignes = array_slice(explode("\n", trim($csv['body'])), 1);
            $this->assertCount(4, $lignes, $role);
            foreach (array('01/03/2020', '02/03/2020', '[', '03/03/2020')
                    as $n => $debut) {
                $this->assertSame(0, strpos(trim($lignes[$n], '"'), $debut),
                    "$role : {$lignes[$n]}");
            }
            $this->assertRegExp('/\] 2\b/', $lignes[2], $role);
            $this->assertStringContainsString($this->prefixe, $lignes[0], $role);

            $this->assertSame('%PDF', substr($this->ouvrir(
                'carnets_route/pdf', $c)['body'], 0, 4), $role);
        }
    }

    /**
     * Scénario: Les autres membres n'accèdent pas au contrôle des carnets de route
     *   Étant donné un simple membre, un planchiste ou un trésorier
     *   Quand il demande le contrôle d'un carnet de route ou l'un de ses exports
     *   Alors l'accès lui est refusé
     *   Et le contrôle n'est pas proposé dans son menu
     */
    public function testOtherMembersCannotCheckLogbook()
    {
        foreach (array(null, 'planchiste', 'tresorier') as $role) {
            $c = $this->connecter_role($role);
            $qui = $role ?: 'membre';
            $this->assertRefuse($this->choisir($c), $qui);
            foreach (array('page', 'csv', 'xlsx', 'pdf') as $page) {
                $this->assertRefuse(
                    $this->ouvrir("carnets_route/$page", $c), "$qui $page");
            }
            $r = $this->ouvrir('vols_avion/page', $c);
            $this->assertSame(200, $r['status'], $qui);
            $this->assertStringNotContainsString(
                'carnets_route/page', $r['body'], $qui);
        }
    }
}
