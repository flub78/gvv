<?php

use PHPUnit\Framework\TestCase;

require_once APPPATH . 'libraries/Mot_de_passe.php';
require_once APPPATH . 'libraries/Renouvellement_mot_de_passe.php';
require_once __DIR__ . '/ComptesDeTest.php';

/**
 * Saisie d'un vol avion ou planeur : formulaires lus et envoyés à GVV par
 * HTTP, comme par un navigateur. Le test crée le pilote, les comptes, les
 * aéronefs, les terrains et le tarif, et les supprime avec les vols saisis.
 *
 * @feature Saisie des vols
 */
class SaisieVolsTest extends TestCase
{
    use ComptesDeTest {
        setUp as private preparer_comptes;
        tearDown as private supprimer_comptes;
    }

    private $section;
    private $cookie;
    private $pilote;
    private $avion;
    private $planeur;
    private $depart;
    private $arrivee;

    protected function setUp(): void
    {
        $this->preparer_comptes();
        $this->section = $this->premiere_section();
        $fin = strtoupper(substr($this->prefixe, -7));
        $this->avion = 'ZA' . $fin;
        $this->planeur = 'ZP' . $fin;
        $this->depart = 'ZD' . $fin;
        $this->arrivee = 'ZR' . $fin;

        foreach (array($this->depart, $this->arrivee) as $oaci) {
            $this->db->insert('terrains',
                array('oaci' => $oaci, 'nom' => $this->prefixe));
        }
        $this->db->insert('produits', array('reference' => $this->prefixe,
            'club' => $this->section, 'description' => $this->prefixe,
            'compte' => $this->creer_compte(null, '706'),
            'nb_personnes_max' => 1, 'is_cotisation' => 0, 'public' => 0));
        $this->db->insert('tarifs', array('date' => '2020-01-01', 'prix' => 0,
            'produit_id' => $this->db->insert_id(), 'nb_tickets' => 0));
        $this->db->insert('machinesa', array('macimmat' => $this->avion,
            'macconstruc' => 'Test', 'macmodele' => 'Test', 'macrem' => 1,
            'maprix' => $this->prefixe, 'maprixdc' => $this->prefixe,
            'maprixproprio' => $this->prefixe, 'club' => $this->section));
        $this->db->insert('machinesp', array('mpimmat' => $this->planeur,
            'mpconstruc' => 'Test', 'mpmodele' => 'Test',
            'mprix' => $this->prefixe, 'mprix_forfait' => $this->prefixe,
            'mprix_moteur' => $this->prefixe, 'club' => $this->section));

        $this->pilote = $this->creer_pilote('p');
        $this->attribuer(end($this->ids), $this->db
            ->where('nom', 'pilote_rem')->get('types_roles')->row()->id);
        $this->cookie = $this->connecter_role('planchiste');
    }

    protected function tearDown(): void
    {
        $p = $this->db->escape($this->prefixe . '%');
        $comptes = "SELECT id FROM comptes WHERE nom LIKE $p";
        // Un remorqué est facturé sur un compte du club : lui rendre son solde
        foreach (array('compte1' => 'debit', 'compte2' => 'credit')
                as $cote => $solde) {
            $this->db->query("UPDATE comptes c JOIN (SELECT $cote AS id,"
                . ' SUM(montant) AS total FROM ecritures'
                . " WHERE compte1 IN ($comptes) OR compte2 IN ($comptes)"
                . " GROUP BY $cote) e ON e.id = c.id"
                . " SET c.$solde = c.$solde - e.total,"
                . ' c.updated_at = c.updated_at');
        }
        $this->db->query("DELETE FROM ecritures WHERE compte1 IN ($comptes)"
            . " OR compte2 IN ($comptes)");
        $this->db->query("DELETE FROM achats WHERE pilote LIKE $p");
        $this->db->where('vamacid', $this->avion)->delete('volsa');
        $this->db->where('vpmacid', $this->planeur)->delete('volsp');
        $this->db->where('macimmat', $this->avion)->delete('machinesa');
        $this->db->where('mpimmat', $this->planeur)->delete('machinesp');
        $this->db->query('DELETE t FROM tarifs t JOIN produits p'
            . " ON p.id = t.produit_id WHERE p.reference LIKE $p");
        $this->db->query("DELETE FROM produits WHERE reference LIKE $p");
        $this->db->where('nom', $this->prefixe)->delete('terrains');
        $this->db->where('mnom', $this->prefixe)->delete('membres');
        $this->supprimer_comptes();
    }

    private function creer_membre($login)
    {
        $this->db->insert('membres', array('mlogin' => $login,
            'mnom' => $this->prefixe, 'mprenom' => 'Pilote'));
    }

    /** Membre de la section, avec son compte de pilote */
    private function creer_pilote($suffixe)
    {
        $login = $this->prefixe . $suffixe;
        $this->creer($suffixe);
        $this->creer_membre($login);
        $this->creer_compte($login, '411');
        return $login;
    }

    /** Champs d'un formulaire de saisie, tels qu'un navigateur les enverrait */
    private function champs($html)
    {
        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?>' . $html);
        $x = new DOMXPath($dom);
        $champs = array();
        foreach ($x->query('//form[contains(@action, "formValidation")]//*'
                . '[self::input or self::select or self::textarea]') as $e) {
            $nom = $e->getAttribute('name');
            $type = $e->getAttribute('type');
            // Le jeton CSRF est celui du client de test (GvvTestHttp)
            if ($nom === '' || $nom === 'gvv_csrf_token' || $type === 'submit' || substr($nom, -1) === ']'
                    || (in_array($type, array('checkbox', 'radio'))
                        && !$e->hasAttribute('checked'))) {
                continue;
            }
            if ($e->nodeName === 'select') {
                $o = $x->query('.//option[@selected]', $e)->item(0)
                    ?: $x->query('.//option', $e)->item(0);
                $champs[$nom] = $o ? $o->getAttribute('value') : '';
            } else {
                $champs[$nom] = $e->nodeName === 'textarea'
                    ? trim($e->textContent) : $e->getAttribute('value');
            }
        }
        $this->assertNotEmpty($champs, 'formulaire de saisie');
        return $champs;
    }

    /** Saisit un vol puis en demande un autre ; le nouveau formulaire */
    private function saisir_puis_continuer($page, array $vol)
    {
        $r = $this->ouvrir("$page/create", $this->cookie);
        $this->assertSame(200, $r['status'], "$page/create");
        $r = GvvTestHttp::post($this->url("$page/formValidation/1"),
            array_merge($this->champs($r['body']), $vol,
                array('button' => 'Créer et faire une autre saisie')),
            $this->cookie);
        if ($r['location']) {
            $r = GvvTestHttp::get($r['location'], $this->cookie,
                array('csrf' => false));
        }
        return $this->champs($r['body']);
    }

    private function assertChamps(array $attendus, array $champs)
    {
        $lus = array();
        foreach ($attendus as $nom => $valeur) {
            $lus[$nom] = isset($champs[$nom]) ? $champs[$nom] : null;
        }
        $this->assertSame($attendus, $lus);
    }

    /**
     * Scénario: Saisir plusieurs vols avion à la suite
     *   Étant donné un planchiste qui saisit un vol avion d'un jour passé
     *   Quand il l'enregistre en demandant une autre saisie
     *   Alors le vol est enregistré
     *   Et le nouveau formulaire reprend la date, le type de vol et les terrains
     *   Mais il ne reprend ni l'avion, ni l'horamètre, ni le pilote, ni le payeur, ni les observations
     */
    public function testNextAirplaneFlightKeepsOnlyCommonData()
    {
        $payeur = $this->creer_pilote('q');
        $compte = $this->db->where('pilote', $payeur)->get('comptes')->row()->id;
        $jour = strtotime('-20 days');
        $champs = $this->saisir_puis_continuer('vols_avion', array(
            'vadate' => date('d/m/Y', $jour), 'vamacid' => $this->avion,
            'vapilid' => $this->pilote, 'vacdeb' => '100', 'vacfin' => '101',
            'vaduree' => '1', 'vacategorie' => '5', 'payeur' => $compte,
            'pourcentage' => '50', 'vaobs' => 'Observation du vol',
            'valieudeco' => $this->depart, 'valieuatt' => $this->arrivee));

        $vol = $this->db->where('vamacid', $this->avion)
            ->get('volsa')->result_array();
        $this->assertCount(1, $vol, 'vol enregistré');
        $this->assertSame($payeur, $vol[0]['payeur']);
        $this->assertChamps(array('vadate' => date('d/m/Y', $jour),
            'vacategorie' => '5', 'valieudeco' => $this->depart,
            'valieuatt' => $this->arrivee, 'vamacid' => '', 'vapilid' => '',
            'vacdeb' => '', 'vacfin' => '', 'payeur' => '',
            'pourcentage' => '0', 'vaobs' => ''), $champs);
    }

    /**
     * Scénario: Saisir plusieurs vols planeur à la suite
     *   Étant donné un planchiste qui consultait les vols d'une année passée
     *   Et qui saisit un vol planeur remorqué du jour
     *   Quand il l'enregistre en demandant une autre saisie
     *   Alors le vol est enregistré
     *   Et le nouveau formulaire reprend la date, le lancement, le remorqueur et son pilote, le type de vol et les terrains
     *   Et l'altitude de remorquage revient à sa valeur habituelle
     *   Mais il ne reprend ni le pilote, ni le payeur, ni les observations
     */
    public function testNextGliderFlightKeepsOnlyCommonData()
    {
        $payeur = $this->creer_pilote('q');
        $compte = $this->db->where('pilote', $payeur)->get('comptes')->row()->id;
        $habituelle = $this->champs($this->ouvrir('vols_planeur/create',
            $this->cookie)['body'])['vpaltrem'];
        $jour = date('d/m/Y');
        $this->ouvrir('vols_planeur/new_year/2020', $this->cookie);
        // Dernier vol de la journée, donc dernier vol connu du club
        $champs = $this->saisir_puis_continuer('vols_planeur', array(
            'vpdate' => $jour, 'vpmacid' => $this->planeur,
            'vppilid' => $this->pilote, 'vpcdeb' => '23:50',
            'vpcfin' => '23:55', 'vpduree' => '0:05', 'vpautonome' => '3',
            'vpaltrem' => '400', 'remorqueur' => $this->avion,
            'pilote_remorqueur' => $this->pilote, 'vpcategorie' => '2',
            'payeur' => $compte, 'pourcentage' => '50',
            'vpobs' => 'Observation du vol',
            'vplieudeco' => $this->depart, 'vplieuatt' => $this->arrivee));

        $vol = $this->db->where('vpmacid', $this->planeur)
            ->get('volsp')->result_array();
        $this->assertCount(1, $vol, 'vol enregistré');
        $this->assertSame($payeur, $vol[0]['payeur']);
        $this->assertChamps(array('vpdate' => $jour, 'vpautonome' => '3',
            'remorqueur' => $this->avion, 'pilote_remorqueur' => $this->pilote,
            'vpcategorie' => '2', 'vplieudeco' => $this->depart,
            'vplieuatt' => $this->arrivee, 'vpaltrem' => $habituelle,
            'vppilid' => '', 'payeur' => '', 'pourcentage' => '0',
            'vpobs' => ''), $champs);
        $this->assertNotSame('400', $habituelle);
    }

    /**
     * Scénario: Seul un membre ayant un compte de pilote dans la section peut payer un vol
     *   Étant donné un membre de la section qui y a un compte de pilote
     *   Et des comptes d'une autre nature, d'une autre section, masqués, sans titulaire ou d'une personne sans accès à la section
     *   Quand un planchiste saisit un vol avion ou planeur
     *   Alors le compte du membre lui est proposé comme payeur, sous son nom
     *   Mais aucun des autres comptes ne l'est
     *   Et aucun payeur n'est choisi d'avance
     */
    public function testOnlySectionPilotAccountsCanPay()
    {
        $autre = $this->db->query('SELECT MIN(id) AS id FROM sections'
            . ' WHERE id > ' . $this->section)->row()->id;
        $this->assertNotEmpty($autre, 'il faut deux sections');
        $attendu = $this->db->where('pilote', $this->pilote)
            ->get('comptes')->row();
        $this->creer_compte($this->pilote, '467');
        $this->creer_compte($this->pilote, '411',
            array('club' => $autre));
        $this->creer_compte($this->pilote, '411',
            array('masked' => 1));
        $this->creer_compte(null, '411');
        $this->creer_membre($this->prefixe . 'x');
        $this->creer_compte($this->prefixe . 'x', '411');
        // Membre d'une autre section seulement
        $this->creer_membre($this->prefixe . 'y');
        $this->db->where('user_id', $this->creer('y'))
            ->update('user_roles_per_section', array('section_id' => $autre));
        $this->creer_compte($this->prefixe . 'y', '411');

        foreach (array('vols_avion', 'vols_planeur') as $page) {
            $r = $this->ouvrir("$page/create", $this->cookie);
            $dom = new DOMDocument();
            @$dom->loadHTML('<?xml encoding="utf-8"?>' . $r['body']);
            $proposes = array();
            foreach ((new DOMXPath($dom))->query(
                    '//select[@name="payeur"]//option') as $o) {
                if (strpos($o->textContent, $this->prefixe) !== false) {
                    $proposes[$o->getAttribute('value')] = trim($o->textContent);
                }
            }
            $this->assertSame(array($attendu->id => "(411) {$attendu->nom}"),
                $proposes, $page);
            $this->assertSame('', $this->champs($r['body'])['payeur'], $page);
        }
    }

    /** Envoie la saisie d'un vol avion ; la réponse du serveur */
    private function saisir_vol_avion($debut, $fin, $duree)
    {
        $page = $this->ouvrir('vols_avion/create', $this->cookie);
        return GvvTestHttp::post($this->url('vols_avion/formValidation/1'),
            array_merge($this->champs($page['body']), array(
                'vadate' => date('d/m/Y', strtotime('-20 days')),
                'vamacid' => $this->avion, 'vapilid' => $this->pilote,
                'vacdeb' => $debut, 'vacfin' => $fin, 'vaduree' => $duree,
                'vacategorie' => '5', 'valieudeco' => $this->depart,
                'valieuatt' => $this->arrivee, 'button' => 'Créer')),
            $this->cookie);
    }

    private function vols_avion()
    {
        return $this->db->where('vamacid', $this->avion)
            ->get('volsa')->result_array();
    }

    private function regler_avion(array $champs)
    {
        $this->db->where('macimmat', $this->avion)
            ->update('machinesa', $champs);
    }

    /** Mode d'affichage, début et fin saisis, début, fin et durée en heures */
    public static function horametres()
    {
        return array(
            'centièmes' => array(0, '100.25', '101.75', 100.25, 101.75, 1.5),
            'heures et minutes' => array(1, '100.30', '102.15', 100.5, 102.25, 1.75),
            'minutes, 59' => array(1, '100.00', '100.59', 100, 100.98, 0.98),
            'dixièmes' => array(2, '100.5', '101.2', 100.5, 101.2, 0.7),
        );
    }

    /**
     * Scénario: La durée d'un vol se déduit de l'horamètre de l'avion
     *   Étant donné un avion dont l'horamètre affiche des centièmes, des dixièmes ou des minutes
     *   Quand un planchiste saisit un vol en recopiant l'horamètre
     *   Alors le vol est enregistré avec sa durée réelle
     *
     * @dataProvider horametres
     */
    public function testFlightTimeComesFromTheHourMeter($mode, $debut, $fin,
        $debut_attendu, $fin_attendue, $duree)
    {
        $this->regler_avion(array('horametre_mode' => $mode));
        $this->saisir_vol_avion($debut, $fin, (string) $duree);

        $vols = $this->vols_avion();
        $this->assertCount(1, $vols, 'vol enregistré');
        $this->assertEqualsWithDelta($debut_attendu, $vols[0]['vacdeb'], 0.006);
        $this->assertEqualsWithDelta($fin_attendue, $vols[0]['vacfin'], 0.006);
        $this->assertEqualsWithDelta($duree, $vols[0]['vaduree'], 0.006);
    }

    /** Autonomie de l'avion (NULL : non renseignée), durée, motif de refus */
    public static function durees()
    {
        return array(
            'sans autonomie connue' => array(null, 7.5, null),
            'huit heures' => array(null, 8, null),
            'plus de huit heures' => array(null, 8.5, '8 heures'),
            'moins que l\'autonomie' => array(3, 2.5, null),
            'autant que l\'autonomie' => array(3, 3, null),
            'plus que l\'autonomie' => array(3, 3.25, 'autonomie'),
        );
    }

    /**
     * Scénario: Un vol avion trop long est refusé
     *   Étant donné un avion dont l'autonomie est connue ou non
     *   Quand un planchiste saisit un vol
     *   Alors le vol est enregistré s'il ne dépasse ni huit heures ni l'autonomie de l'avion
     *   Mais un vol plus long est refusé et le motif est affiché
     *
     * @dataProvider durees
     */
    public function testTooLongAFlightIsRefused($autonomie, $duree, $motif)
    {
        $this->regler_avion(array('autonomie_en_heures' => $autonomie));
        $r = $this->saisir_vol_avion('100', (string) (100 + $duree),
            (string) $duree);

        $this->assertCount($motif ? 0 : 1, $this->vols_avion());
        if ($motif) {
            $this->assertStringContainsString($motif, $r['body']);
        }
    }

    /**
     * Scénario: Corriger puis supprimer un vol planeur
     *   Étant donné un vol planeur enregistré
     *   Quand un planchiste corrige son heure de fin et ses observations
     *   Alors la correction est enregistrée
     *   Quand il supprime le vol
     *   Alors le vol n'existe plus
     */
    public function testGliderFlightIsCorrectedThenDeleted()
    {
        $this->saisir_puis_continuer('vols_planeur', array(
            'vpdate' => date('d/m/Y'), 'vpmacid' => $this->planeur,
            'vppilid' => $this->pilote, 'vpcdeb' => '23:40',
            'vpcfin' => '23:45', 'vpduree' => '0:05', 'vpautonome' => '1',
            'vpcategorie' => '0', 'vpobs' => 'Avant',
            'vplieudeco' => $this->depart, 'vplieuatt' => $this->depart));
        $vols = $this->db->where('vpmacid', $this->planeur)
            ->get('volsp')->result_array();
        $this->assertCount(1, $vols, 'vol enregistré');
        $id = $vols[0]['vpid'];

        $page = $this->ouvrir("vols_planeur/edit/$id", $this->cookie);
        $champs = $this->champs($page['body']);
        $this->assertSame('Avant', $champs['vpobs']);
        GvvTestHttp::post($this->url('vols_planeur/formValidation/2'),
            array_merge($champs, array('vpcfin' => '23:55',
                'vpduree' => '0:15', 'vpobs' => 'Après',
                'button' => 'Valider')), $this->cookie);
        $vol = $this->db->where('vpid', $id)->get('volsp')->row_array();
        $this->assertSame('Après', $vol['vpobs']);
        $this->assertEquals(15, $vol['vpduree']);

        GvvTestHttp::post($this->url("vols_planeur/delete/$id"), array(),
            $this->cookie);
        $this->assertSame(0, $this->db->where('vpid', $id)
            ->count_all_results('volsp'));
    }

    /** Mode de lancement et altitude du remorqué */
    public static function lancements()
    {
        return array('treuil' => array('1', null), 'autonome' => array('2', null),
            'remorqué' => array('3', '700'), 'extérieur' => array('4', null));
    }

    /**
     * Scénario: Saisir un vol planeur selon son lancement
     *   Étant donné un planeur lancé au treuil, remorqué, autonome ou à l'extérieur
     *   Quand un planchiste saisit son vol
     *   Alors le vol est enregistré avec ce lancement
     *   Et un vol remorqué garde l'avion, son pilote et l'altitude
     *
     * @dataProvider lancements
     */
    public function testGliderFlightKeepsItsLaunch($mode, $altitude)
    {
        $vol = array('vpdate' => date('d/m/Y'), 'vpmacid' => $this->planeur,
            'vppilid' => $this->pilote, 'vpcdeb' => '23:40',
            'vpcfin' => '23:45', 'vpduree' => '0:05', 'vpautonome' => $mode,
            'vpcategorie' => '0', 'vplieudeco' => $this->depart,
            'vplieuatt' => $this->depart);
        if ($altitude) {
            $vol += array('vpaltrem' => $altitude,
                'remorqueur' => $this->avion,
                'pilote_remorqueur' => $this->pilote);
        }
        $this->saisir_puis_continuer('vols_planeur', $vol);

        $vols = $this->db->where('vpmacid', $this->planeur)
            ->get('volsp')->result_array();
        $this->assertCount(1, $vols, 'vol enregistré');
        $this->assertSame($mode, (string) $vols[0]['vpautonome']);
        if ($altitude) {
            $this->assertEquals($altitude, $vols[0]['vpaltrem']);
            $this->assertSame($this->avion, $vols[0]['remorqueur']);
            $this->assertSame($this->pilote, $vols[0]['pilote_remorqueur']);
        }
    }

    /**
     * Scénario: La durée contrôlée est celle de l'horamètre
     *   Étant donné un avion de trois heures d'autonomie
     *   Quand un vol de dix heures à l'horamètre est envoyé avec une durée nulle ou d'une heure
     *   Alors il est refusé et rien n'est enregistré
     *   Et un vol trop long pour l'autonomie seule est refusé aussi
     *   Mais un vol de deux heures à l'horamètre est enregistré pour deux heures
     */
    public function testLimitsApplyToTheHourMeter()
    {
        $this->regler_avion(array('autonomie_en_heures' => 3));
        foreach (array(array('110', '0', '8 heures'),
                array('110', '1', '8 heures'),
                array('104', '1', 'autonomie')) as list($fin, $duree, $motif)) {
            $r = $this->saisir_vol_avion('100', $fin, $duree);
            $this->assertStringContainsString($motif, $r['body']);
            $this->assertSame(array(), $this->vols_avion(), "$fin / $duree");
        }
        $this->saisir_vol_avion('100', '102', '9');
        $this->assertEquals(2, $this->vols_avion()[0]['vaduree']);
    }
}
