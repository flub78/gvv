<?php

use PHPUnit\Framework\TestCase;

/**
 * @feature Saisie des vols
 *
 * Contrôle « déjà en vol » à la saisie d'un vol planeur. Requêtes HTTP
 * réelles (GvvTestHttp) ; la durée saisie est toujours invalide, le
 * formulaire est donc réaffiché sans qu'aucun vol soit enregistré. Le
 * pilote, le planeur et le vol de référence sont créés puis supprimés.
 */
class VolsPlaneurDejaEnVolTest extends TestCase
{
    const PILOTE_EN_VOL = 'Le pilote est déjà en vol';
    const PLANEUR_EN_VOL = 'Le planeur est déjà en vol';

    private $db;
    private $pilote;
    private $planeur;

    protected function setUp(): void
    {
        $this->db = get_instance()->db;
        $this->pilote = 'zenvol_' . getmypid();
        $this->planeur = 'ZV' . getmypid();
        $this->db->insert('membres', array('mlogin' => $this->pilote,
            'mnom' => 'Envol', 'mprenom' => 'Test', 'categorie' => 0,
            'ext' => 0));
        $this->db->insert('machinesp', array('mpimmat' => $this->planeur,
            'mpconstruc' => 'Test', 'mpmodele' => 'Test', 'mpprive' => 0));
        $this->db->insert('volsp', array('vpdate' => '2099-01-15',
            'vppilid' => $this->pilote, 'vpmacid' => $this->planeur,
            'vpcdeb' => '10.00', 'vpcfin' => '11.00', 'vpduree' => 60,
            'vpcategorie' => 0, 'vpdc' => 0, 'vpticcolle' => 0));
    }

    protected function tearDown(): void
    {
        $this->db->delete('volsp', array('vppilid' => $this->pilote));
        $this->db->delete('machinesp', array('mpimmat' => $this->planeur));
        $this->db->delete('membres', array('mlogin' => $this->pilote));
    }

    /** Envoie un vol à la durée invalide ; renvoie le formulaire réaffiché */
    private function saisir(array $champs)
    {
        $r = GvvTestHttp::post(
            GvvTestHttp::base_url() . 'vols_planeur/formValidation/1',
            $champs + array('vpdate' => '15/01/2099',
                'vppilid' => $this->pilote, 'vpmacid' => $this->planeur,
                'vpcdeb' => '10:30', 'vpcfin' => '10:45',
                'vpduree' => 'invalide', 'button' => 'Créer'),
            GvvTestHttp::login());
        $this->assertSame(200, $r['status']);
        $this->assertStringContainsString('</html>', $r['body']);
        $this->assertSame(1, $this->db->where('vppilid', $this->pilote)
            ->count_all_results('volsp'), 'Aucun vol ne doit être ajouté');
        return html_entity_decode($r['body'], ENT_QUOTES, 'UTF-8');
    }

    /**
     * Scénario: Un pilote et un planeur ne volent pas deux fois en même temps
     *   Étant donné un vol de 10 h à 11 h
     *   Quand on saisit pour le même pilote et le même planeur un vol à 10 h 30
     *   Alors la saisie signale que le pilote et le planeur sont déjà en vol
     */
    public function testVolSimultaneSignale()
    {
        $html = $this->saisir(array());
        $this->assertStringContainsString(self::PILOTE_EN_VOL, $html);
        $this->assertStringContainsString(self::PLANEUR_EN_VOL, $html);
    }

    /**
     * Scénario: Un vol à une autre heure n'est pas en conflit
     *   Étant donné un vol de 10 h à 11 h
     *   Quand on saisit pour le même pilote et le même planeur un vol à 14 h
     *   Alors la saisie ne signale aucun vol en cours
     */
    public function testVolAUneAutreHeure()
    {
        $html = $this->saisir(array('vpcdeb' => '14:00', 'vpcfin' => '14:30'));
        $this->assertStringNotContainsString(self::PILOTE_EN_VOL, $html);
        $this->assertStringNotContainsString(self::PLANEUR_EN_VOL, $html);
    }

    public static function champs_du_vol()
    {
        return array(
            'heure de décollage' => array('vpcdeb'),
            'heure d\'atterrissage' => array('vpcfin'),
            'date' => array('vpdate'),
            'numéro du vol' => array('vpid'),
        );
    }

    /**
     * Scénario: Des guillemets dans la saisie d'un vol
     *   Étant donné un membre qui saisit un vol planeur
     *   Quand l'un des champs contient des guillemets
     *   Alors le formulaire est réaffiché avec ses erreurs de saisie
     *
     * @dataProvider champs_du_vol
     */
    public function testGuillemetsDansLaSaisie($champ)
    {
        $this->saisir(array($champ => '1"0\'1'));
    }
}
