<?php

use PHPUnit\Framework\TestCase;

require_once APPPATH . 'libraries/Mot_de_passe.php';
require_once APPPATH . 'libraries/Renouvellement_mot_de_passe.php';
require_once __DIR__ . '/ComptesDeTest.php';

/**
 * Page des relances : requêtes HTTP réelles, avec un membre débiteur et un
 * membre créditeur créés par le test et supprimés à la fin.
 *
 * @feature Relances
 */
class RelancesPageTest extends TestCase
{
    use ComptesDeTest {
        setUp as private preparer_comptes;
        tearDown as private supprimer_comptes;
    }

    /** Au-delà de tout seuil critique qu'un club peut avoir réglé */
    const DETTE = 9876543.21;

    protected function setUp(): void
    {
        $this->preparer_comptes();
        $comptes = array();
        foreach (array('deb' => 'Debiteur', 'cre' => 'Crediteur')
                as $suffixe => $prenom) {
            $login = $this->prefixe . $suffixe;
            $this->db->insert('membres', array('mlogin' => $login,
                'mnom' => $this->prefixe, 'mprenom' => $prenom));
            $comptes[] = $this->creer_compte($login, '411');
        }
        $this->db->insert('ecritures', array(
            'annee_exercise' => date('Y'), 'date_creation' => date('Y-m-d'),
            'date_op' => date('Y-m-d'), 'compte1' => $comptes[0],
            'compte2' => $comptes[1], 'montant' => self::DETTE,
            'description' => $this->prefixe, 'gel' => 0,
            'saisie_par' => 'phpunit', 'club' => $this->premiere_section()));
    }

    protected function tearDown(): void
    {
        $this->db->where('description', $this->prefixe)->delete('ecritures');
        $this->db->where('mnom', $this->prefixe)->delete('membres');
        $this->supprimer_comptes();
    }

    /**
     * Scénario: Le trésorier voit les membres débiteurs
     *   Étant donné un membre qui doit au club plus que le seuil critique
     *   Et un membre dont le compte est créditeur
     *   Quand le trésorier ouvre la page des relances
     *   Alors le membre débiteur y figure, signalé comme critique, avec sa dette
     *   Mais le membre créditeur n'y figure pas
     */
    public function testTresorier_SeesOnlyDebtorsWithCriticalHighlight()
    {
        $r = $this->ouvrir('relances', $this->connecter_role('tresorier'));

        $this->assertSame(200, $r['status']);
        $this->assertSame(1, preg_match('#<tr class="([^"]*)">\s*'
            . '<td class="nom-membre">' . $this->prefixe . ' Debiteur</td>'
            . '(.*?)</tr>#s', $r['body'], $ligne), 'débiteur absent');
        $this->assertSame('table-danger', $ligne[1]);
        $texte = preg_replace('/[^\d,\-]/', '',
            html_entity_decode(strip_tags($ligne[2])));
        $this->assertStringContainsString('-9876543,21', $texte);
        $this->assertStringNotContainsString(
            $this->prefixe . ' Crediteur', $r['body']);
    }

    /**
     * Scénario: Un simple membre n'accède pas aux relances
     *   Étant donné un membre sans responsabilité dans le club
     *   Quand il ouvre la page des relances
     *   Alors l'accès lui est refusé
     *   Et il ne voit pas les dettes des autres membres
     */
    public function testSimpleMember_IsDenied()
    {
        $r = $this->ouvrir('relances', $this->connecter_role());

        $this->assertRefuse($r, 'relances');
        $this->assertStringNotContainsString($this->prefixe . ' Debiteur',
            $r['body']);
    }
}
