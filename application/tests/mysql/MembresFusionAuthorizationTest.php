<?php

use PHPUnit\Framework\TestCase;

require_once APPPATH . 'libraries/Mot_de_passe.php';
require_once APPPATH . 'libraries/Renouvellement_mot_de_passe.php';
require_once __DIR__ . '/ComptesDeTest.php';

/**
 * Accès à la fusion de membres en doublon : pages et demandes par HTTP. La
 * fusion elle-même est testée par MembresFusionTest. Le test crée ses
 * membres et les supprime.
 *
 * @feature Membres
 */
class MembresFusionAuthorizationTest extends TestCase
{
    use ComptesDeTest {
        setUp as private preparer_comptes;
        tearDown as private supprimer_comptes;
    }

    protected function tearDown(): void
    {
        $this->db->where('mnom', $this->prefixe)->delete('membres');
        $this->supprimer_comptes();
    }

    private function membres()
    {
        return $this->db->where('mnom', $this->prefixe)->order_by('mlogin')
            ->get('membres')->result_array();
    }

    /**
     * Scénario: La fusion de membres est réservée à la personne chargée de corriger les données du club
     *   Étant donné deux fiches de membre en doublon
     *   Quand un simple membre, un trésorier ou un membre du conseil ouvre la fusion, ou la demande directement
     *   Alors l'accès lui est refusé et les deux fiches sont inchangées
     *   Mais la personne chargée de corriger les données du club peut fusionner les deux fiches
     */
    public function testOnlyDataCorrectorMergesMembers()
    {
        foreach (array('a', 'b') as $s) {
            $this->db->insert('membres', array('mnom' => $this->prefixe,
                'mlogin' => $this->prefixe . $s, 'mprenom' => 'Doublon'));
        }
        $avant = $this->membres();
        $demande = array('source' => $this->prefixe . 'a',
            'destination' => $this->prefixe . 'b');
        foreach (array(null, 'tresorier', 'ca') as $role) {
            $c = $this->connecter_role($role);
            $qui = $role ?: 'membre';
            $this->assertSame(403,
                $this->ouvrir('membres_fusion', $c)['status'], $qui);
            foreach (array('preview', 'executer') as $action) {
                $this->assertSame(403, GvvTestHttp::post($this->url(
                    "membres_fusion/$action"), $demande, $c)['status'],
                    "$qui $action");
            }
            $this->assertSame($avant, $this->membres(), $qui);
        }

        $c = $this->connecter('testadmin', 'password');
        $r = $this->ouvrir('membres_fusion', $c);
        $this->assertSame(200, $r['status']);
        $this->assertStringContainsString($this->prefixe . 'a', $r['body']);
        GvvTestHttp::post($this->url('membres_fusion/executer'), $demande, $c);
        $this->assertSame(array($this->prefixe . 'b'),
            array_column($this->membres(), 'mlogin'));
    }
}
