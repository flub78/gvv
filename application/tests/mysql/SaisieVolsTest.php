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
        $this->section = (int) $this->db->query(
            'SELECT MIN(id) AS id FROM sections WHERE id > 0')->row()->id;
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
        $this->db->query("DELETE FROM comptes WHERE nom LIKE $p");
        $this->db->where('nom', $this->prefixe)->delete('terrains');
        $this->db->where('mnom', $this->prefixe)->delete('membres');
        $this->supprimer_comptes();
    }

    private function creer_compte($pilote, $codec, array $champs = array())
    {
        $this->db->insert('comptes', array_merge(array(
            'nom' => $this->prefixe . $pilote . $codec, 'pilote' => $pilote,
            'codec' => $codec, 'actif' => 1, 'saisie_par' => 'phpunit',
            'club' => $this->section), $champs));
        return (int) $this->db->insert_id();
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
        $this->creer_compte($this->pilote, '467');
        $this->creer_compte($this->pilote, '411',
            array('club' => $autre, 'nom' => $this->prefixe . 'ailleurs'));
        $this->creer_compte($this->pilote, '411',
            array('masked' => 1, 'nom' => $this->prefixe . 'masque'));
        $this->creer_compte(null, '411');
        $this->creer_membre($this->prefixe . 'x');
        $this->creer_compte($this->prefixe . 'x', '411');

        $attendu = $this->db->where('nom', $this->prefixe . $this->pilote
            . '411')->get('comptes')->row();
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
}
