<?php

/**
 * @feature Facturation et tarifs
 */

require_once __DIR__ . '/../integration/TransactionalTestCase.php';

/**
 * Choix de la facturation configurable, et retour à un module de club.
 */
class FacturationConfigurableTest extends TransactionalTestCase
{
    private $club;
    private $date = '2099-01-15';
    private $pilot;
    private $plane;
    private $glider;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (array('vols_avion_model', 'vols_planeur_model',
            'achats_model', 'membres_model', 'planeurs_model',
            'avions_model', 'sections_model', 'tarifs_model',
            'tickets_model', 'comptes_model', 'ecritures_model') as $model) {
            $this->CI->load->model($model);
        }
        if (!isset($this->CI->gvv_model)) {
            $this->CI->gvv_model = $this->CI->tarifs_model;
        }
        $this->CI->config->load('club', FALSE, TRUE);
        $this->CI->lang->load('facturation', 'french');
        $this->club = $this->CI->config->item('club');
        // Le club testé peut avoir des grilles actives (transaction annulée)
        $this->CI->db->where('statut', 'active')
            ->update('facturation_configs', array('statut' => 'archivee'));

        $this->pilot = $this->first('membres', 'mlogin');
        $this->plane = $this->first('machinesa', 'macimmat');
        $this->glider = $this->first('machinesp', 'mpimmat');
    }

    protected function tearDown(): void
    {
        $this->choisir($this->club);
        parent::tearDown();
    }

    private function first($table, $field)
    {
        $row = $this->CI->db->select($field)->from($table)
            ->where('actif', 1)->limit(1)->get()->row_array();
        if (!$row) {
            $this->markTestSkipped("Aucune ligne active dans $table");
        }
        return $row[$field];
    }

    /** Le module chargé est gardé pour la requête : une page n'en a qu'un */
    private function choisir($module)
    {
        $this->CI->config->set_item('club', $module);
        unset($this->CI->facturation_club);
    }

    private function volAvion()
    {
        return array(
            'vadate' => $this->date, 'vapilid' => $this->pilot,
            'vamacid' => $this->plane, 'vacdeb' => '10.00',
            'vacfin' => '11.00', 'vaduree' => '1.00', 'vaobs' => '',
            'vadc' => 0, 'vacategorie' => 0, 'vaatt' => 1, 'facture' => 0,
            'payeur' => '', 'pourcentage' => 0, 'club' => 0,
            'vahdeb' => '10.00', 'vahfin' => '11.00', 'gel' => 0,
            'vainst' => '', 'valieudeco' => '', 'valieuatt' => '',
            'local' => 0, 'nuit' => 0, 'reappro' => 0, 'essence' => 0,
        );
    }

    private function volPlaneur()
    {
        return array(
            'vpdate' => $this->date, 'vppilid' => $this->pilot,
            'vpmacid' => $this->glider, 'vpcdeb' => '10.00',
            'vpcfin' => '11.00', 'vpduree' => 60, 'vpautonome' => 2,
            'vpaltrem' => 0, 'vpcategorie' => 0, 'vpdc' => 0,
            'vpticcolle' => 0, 'facture' => 0, 'payeur' => '',
            'pourcentage' => 0, 'tempmoteur' => 0, 'remorqueur' => '',
            'pilote_remorqueur' => '', 'vplieudeco' => 'LFOI',
        );
    }

    private function assertRefuse($action)
    {
        try {
            $action();
        } catch (Exception $e) {
            $this->assertSame(
                $this->CI->lang->line('facturation_no_configuration'),
                $e->getMessage());
            return;
        }
        $this->fail('Le vol aurait dû être refusé');
    }

    /**
     * Scénario: L'administrateur peut choisir la facturation configurable
     *   Étant donné un administrateur du club
     *   Quand il ouvre le choix du module de facturation
     *   Alors la facturation configurable lui est proposée
     *   Et les modules propres aux clubs le sont toujours
     */
    public function testConfigurableEstProposee()
    {
        require_once APPPATH . 'libraries/Parametres_store.php';
        $store = new Parametres_store();
        $options = $store->options('club');
        $this->assertArrayHasKey('configurable', $options);
        $this->assertArrayHasKey('accabs', $options);
        $this->assertArrayHasKey('cpta', $options);
    }

    /**
     * Scénario: Sans configuration, un nouveau vol est refusé
     *   Étant donné un club qui a choisi la facturation configurable
     *   Et qui n'a pas de configuration active
     *   Quand on saisit un vol avion ou un vol planeur
     *   Alors la saisie est refusée en expliquant pourquoi
     *   Et le vol n'est pas enregistré
     */
    public function testNouveauVolRefuseSansConfiguration()
    {
        $this->choisir('configurable');
        $avions = $this->CI->db->count_all_results('volsa');
        $planeurs = $this->CI->db->count_all_results('volsp');

        $this->assertRefuse(function () {
            $this->CI->vols_avion_model->create($this->volAvion());
        });
        $this->assertRefuse(function () {
            $this->CI->vols_planeur_model->create($this->volPlaneur());
        });

        $this->assertSame($avions, $this->CI->db->count_all_results('volsa'));
        $this->assertSame($planeurs, $this->CI->db->count_all_results('volsp'));
    }

    /**
     * Scénario: Un vol déjà facturé garde sa facturation s'il est refusé
     *   Étant donné un vol avion et un vol planeur déjà facturés
     *   Et un club passé à la facturation configurable sans configuration
     *   Quand on modifie ces vols
     *   Alors la modification est refusée
     *   Et les vols et leur facturation sont inchangés
     */
    public function testModificationRefuseeConserveLaFacturation()
    {
        $produit = $this->CI->db->select('produit')->from('achats')
            ->limit(1)->get()->row_array();
        if (!$produit) {
            $this->markTestSkipped('Aucun achat en base');
        }
        $cas = array(
            array('volsa', 'vaid', 'vaobs', 'vol_avion',
                $this->volAvion(), $this->CI->vols_avion_model),
            array('volsp', 'vpid', 'vpobs', 'vol_planeur',
                $this->volPlaneur(), $this->CI->vols_planeur_model),
        );
        $this->choisir('configurable');
        foreach ($cas as list($table, $cle, $obs, $lien, $vol, $model)) {
            $this->CI->db->insert($table, $vol);
            $id = $this->CI->db->insert_id();
            $this->CI->db->insert('achats', array(
                'date' => $this->date, 'produit' => $produit['produit'],
                'quantite' => 1, 'prix' => 10, 'description' => 'test',
                'pilote' => $this->pilot, 'facture' => 0,
                'saisie_par' => 'test', 'club' => 0, $lien => $id));
            $this->assertSame(1, $this->CI->db->where($lien, $id)
                ->count_all_results('achats'), 'précondition');

            $vol[$cle] = $id;
            $vol[$obs] = 'modifié';
            $this->assertRefuse(function () use ($model, $cle, $vol) {
                $model->update($cle, $vol);
            });

            $this->assertSame(1, $this->CI->db->where($lien, $id)
                ->count_all_results('achats'));
            $row = $this->CI->db->where($cle, $id)->get($table)->row_array();
            $this->assertNotSame('modifié', $row[$obs]);
        }
    }

    /**
     * Scénario: Le retour au module du club rétablit la facturation
     *   Étant donné un club dont la facturation configurable refuse un vol
     *   Quand l'administrateur revient au module du club
     *   Alors le même vol est accepté
     */
    public function testRetourAuModuleDuClub()
    {
        // Vol d'essai : jamais facturé, donc indépendant des tarifs en base
        $vol = array_merge($this->volPlaneur(), array('vpcategorie' => 2));
        $this->choisir('configurable');
        $this->assertRefuse(function () use ($vol) {
            $this->CI->vols_planeur_model->create($vol);
        });

        $this->choisir('accabs');
        $this->assertGreaterThan(0,
            (int) $this->CI->vols_planeur_model->create($vol));
    }
}
