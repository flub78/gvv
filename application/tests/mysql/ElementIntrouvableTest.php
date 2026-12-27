<?php

use PHPUnit\Framework\TestCase;

/**
 * @feature Socle technique
 *
 * Demander un élément absent donne une réponse claire, et non un formulaire
 * vide. Requêtes HTTP réelles (GvvTestHttp), en lecture seule.
 */
class ElementIntrouvableTest extends TestCase
{
    /** Numéro qu'aucun élément n'atteint */
    const ABSENT = 999999999;

    private static $cookie;

    public static function setUpBeforeClass(): void
    {
        self::$cookie = GvvTestHttp::login();
    }

    private function url($page)
    {
        return GvvTestHttp::base_url() . $page;
    }

    public static function pages()
    {
        return array(
            'écriture' => array('compta/edit/'),
            'compte' => array('comptes/edit/'),
            'événement' => array('event/edit/'),
            'vol planeur' => array('vols_planeur/edit/'),
            'vol avion' => array('vols_avion/edit/'),
        );
    }

    /**
     * Scénario: Modifier un élément qui n'existe pas
     *   Étant donné un administrateur connecté
     *   Quand il demande à modifier un élément qui n'existe pas
     *   Alors il est informé que cet élément est introuvable
     *   Et aucun formulaire ne lui est présenté
     *
     * @dataProvider pages
     */
    public function testModifierUnElementAbsent($page)
    {
        $r = GvvTestHttp::get($this->url($page . self::ABSENT), self::$cookie);

        $this->assertSame(404, $r['status']);
        $this->assertStringContainsString('introuvable', $r['body']);
        $this->assertStringNotContainsString('name="saisie"', $r['body']);
    }

    /**
     * Scénario: Modifier la fiche d'un membre inconnu
     *   Étant donné un administrateur connecté
     *   Quand il demande la fiche d'un membre qui n'existe pas
     *   Alors le message cite l'identifiant demandé et le dit inconnu
     */
    public function testMembreInconnu()
    {
        $r = GvvTestHttp::get($this->url('membre/edit/zzinconnu'), self::$cookie);

        $this->assertStringContainsString('zzinconnu Pilote inconnu', $r['body']);
    }

    /**
     * Scénario: Saisir un vol avant d'avoir choisi la machine
     *   Étant donné un administrateur qui saisit un vol
     *   Quand aucune machine n'est encore choisie
     *   Alors le formulaire reçoit des caractéristiques vides exploitables
     */
    public function testAucuneMachineChoisie()
    {
        foreach (array('vols_planeur', 'vols_avion') as $vols) {
            $r = GvvTestHttp::post($this->url("$vols/ajax_machine_info"),
                array('machine' => ''), self::$cookie);
            $infos = json_decode($r['body'], true);
            $this->assertIsArray($infos, "$vols : " . $r['body']);
            $this->assertSame('', $infos['machine']);
        }
    }

    /**
     * Scénario: Ouvrir la liste des comptes utilisateurs par son ancienne adresse
     *   Étant donné un administrateur connecté
     *   Quand il demande la liste des comptes utilisateurs à cette adresse
     *   Alors il est conduit à la liste, sans erreur
     */
    public function testListeDesComptesUtilisateurs()
    {
        $r = GvvTestHttp::get($this->url('backend/page'), self::$cookie,
            array('follow' => TRUE));

        $this->assertSame(200, $r['status']);
        $this->assertStringContainsString('testadmin', $r['body']);
    }

    /**
     * Scénario: Ouvrir la planche automatique sans choisir le jour
     *   Étant donné un administrateur connecté
     *   Quand il ouvre la planche automatique sans choisir de terrain
     *   Alors il est conduit au choix du jour et du terrain
     */
    public function testPlancheAutomatiqueSansChoix()
    {
        $r = GvvTestHttp::get($this->url('vols_planeur/plancheauto'), self::$cookie);

        $this->assertStringContainsString('plancheauto_select', (string) $r['location']);
    }
}
