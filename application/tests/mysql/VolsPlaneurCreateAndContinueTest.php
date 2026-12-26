<?php

require_once __DIR__ . '/../integration/TransactionalTestCase.php';

/**
 * Dernier vol planeur du club, dont la saisie suivante reprend les données
 * communes. La saisie elle-même est testée par SaisieVolsTest.
 */
class VolsPlaneurCreateAndContinueTest extends TransactionalTestCase
{
    private $pilot_login;
    private $machine_immat;

    public function setUp(): void
    {
        parent::setUp();

        $this->CI->load->model('vols_planeur_model');

        // Annulés avec la transaction : aucune donnée du club n'est supposée
        $this->pilot_login = 'tpc_' . getmypid();
        $this->machine_immat = 'ZT' . getmypid();
        $this->CI->db->insert('membres', array('mlogin' => $this->pilot_login,
            'mnom' => 'Dernier', 'mprenom' => 'Vol'));
        $this->CI->db->insert('machinesp', array(
            'mpimmat' => $this->machine_immat, 'mpconstruc' => 'Test',
            'mpmodele' => 'Test'));
    }

    private function insertVol(array $overrides = []): int
    {
        $defaults = [
            'vpdate'      => '2099-01-15',
            'vppilid'     => $this->pilot_login,
            'vpmacid'     => $this->machine_immat,
            'vpcdeb'      => '10.00',
            'vpcfin'      => '11.00',
            'vpduree'     => 60,
            'vpautonome'  => 3,
            'vpaltrem'    => 500,
            'vpcategorie' => 0,
            'vpdc'        => 0,
            'vpticcolle'  => 0,
            'facture'     => 0,
            'payeur'      => '',
            'pourcentage' => 0,
            'vplieudeco'  => 'LFOI',
            'vplieuatt'   => 'LFOI',
        ];
        $data = array_merge($defaults, $overrides);
        $this->CI->db->insert('volsp', $data);
        $id = (int) $this->CI->db->insert_id();
        $this->assertGreaterThan(0, $id, "L'insertion du vol test doit réussir");
        return $id;
    }

    /**
     * @feature Saisie des vols
     * Scénario: Le dernier vol planeur est retrouvé avec ses deux terrains
     *   Étant donné deux vols planeur, dont le plus récent s'est posé sur un autre terrain que celui du départ
     *   Quand on cherche le dernier vol du club
     *   Alors le plus récent est retrouvé, avec son terrain de départ, son terrain d'arrivée et son type de vol
     */
    public function testLatestFlightReturnsRealLandingSiteAndCategory()
    {
        // Vol plus ancien : ne doit pas être repris.
        $this->insertVol([
            'vpdate'      => '2099-01-10',
            'vpcategorie' => 5,
            'vplieudeco'  => 'EBSG',
            'vplieuatt'   => 'EBSG',
        ]);

        // Vol le plus récent de l'année : décollage et atterrissage différents,
        // catégorie distincte du vol précédent.
        $this->insertVol([
            'vpdate'      => '2099-01-20',
            'vpcategorie' => 3,
            'vplieudeco'  => 'EBSG',
            'vplieuatt'   => 'EBSH',
        ]);

        $latest = $this->CI->vols_planeur_model->latest_flight(['year(vpdate)' => 2099]);

        $this->assertCount(1, $latest);
        $this->assertSame('EBSG', $latest[0]['vplieudeco']);
        $this->assertSame('EBSH', $latest[0]['vplieuatt'], 'vplieuatt doit être le vrai lieu d\'atterrissage du dernier vol, pas une copie de vplieudeco');
        $this->assertEquals(3, $latest[0]['vpcategorie'], 'vpcategorie (type de vol) doit être remonté par latest_flight()');
    }

    /**
     * @feature Saisie des vols
     * Scénario: Le dernier vol planeur d'une année n'est pas celui d'une autre
     *   Étant donné un vol planeur une année et un autre l'année suivante
     *   Quand on cherche le dernier vol de la première année
     *   Alors c'est le vol de cette année-là qui est retrouvé
     *   Et aucun vol n'est retrouvé pour une année sans vol
     */
    public function testLatestFlightIsLimitedToTheRequestedYear()
    {
        $attendu = $this->insertVol(['vpdate' => '2097-06-01']);
        $this->insertVol(['vpdate' => '2098-06-01']);
        $dernier = function ($annee) {
            return array_column($this->CI->vols_planeur_model->latest_flight(
                ['year(vpdate)' => $annee]), 'vpid');
        };
        $this->assertEquals([$attendu], $dernier(2097));
        $this->assertSame([], $dernier(2096));
    }
}
