<?php

use PHPUnit\Framework\TestCase;

require_once APPPATH . 'libraries/Mot_de_passe.php';
require_once APPPATH . 'libraries/Renouvellement_mot_de_passe.php';
require_once __DIR__ . '/ComptesDeTest.php';

/**
 * Ajout d'un aérodrome pendant la saisie d'un vol : demandes envoyées à GVV
 * par HTTP, avec un compte par rôle. La fenêtre d'ajout elle-même est testée
 * par Playwright. Le test supprime les aérodromes qu'il a créés.
 *
 * @feature Terrains
 */
class TerrainsAjoutRapideTest extends TestCase
{
    use ComptesDeTest {
        setUp as private preparer_comptes;
        tearDown as private supprimer_comptes;
    }

    protected function tearDown(): void
    {
        $this->db->query('DELETE FROM terrains WHERE ' . $this->du_test());
        $this->supprimer_comptes();
    }

    private function code($n)
    {
        return 'Z' . strtoupper(substr($this->prefixe, -7)) . $n;
    }

    private function ajouter(array $champs, $cookie)
    {
        return GvvTestHttp::post($this->url('terrains/ajax_create'),
            array_merge(array('oaci' => $this->code('A'),
                'nom' => $this->prefixe, 'freq1' => '', 'freq2' => '',
                'comment' => ''), $champs), $cookie);
    }

    private function terrains()
    {
        return $this->db->query('SELECT * FROM terrains WHERE '
            . $this->du_test() . ' ORDER BY oaci')->result_array();
    }

    /** Aérodromes du test, y compris enregistrés à tort sans nom ou sans code */
    private function du_test()
    {
        return '(nom LIKE ' . $this->db->escape($this->prefixe . '%')
            . ' OR oaci LIKE ' . $this->db->escape($this->code('%')) . ')';
    }

    /**
     * Scénario: Un planchiste ajoute l'aérodrome qui manque à la saisie de son vol
     *   Étant donné un planchiste, un trésorier, un membre du bureau ou un membre du conseil
     *   Quand il ajoute un aérodrome pendant la saisie d'un vol
     *   Alors l'aérodrome est enregistré, avec son code en majuscules et sa fréquence
     */
    public function testFlightRecordersCanAddAirfield()
    {
        foreach (array('planchiste', 'tresorier', 'bureau', 'ca') as $n => $role) {
            $code = $this->code($n);
            $r = $this->ajouter(array('oaci' => strtolower($code),
                'freq1' => '122,5'), $this->connecter_role($role));
            $this->assertSame(200, $r['status'], $role);
            $reponse = json_decode($r['body'], true);
            $this->assertTrue($reponse['success'], $role);
            $this->assertSame($code, $reponse['oaci'], $role);
            $this->assertStringContainsString($this->prefixe,
                $reponse['label'], $role);
            $t = $this->terrains();
            $this->assertCount($n + 1, $t, $role);
            $this->assertSame($code, $t[$n]['oaci'], $role);
            $this->assertEquals(122.5, $t[$n]['freq1'], $role);
        }
    }

    /**
     * Scénario: Un simple membre n'ajoute pas d'aérodrome
     *   Étant donné un membre sans responsabilité dans le club
     *   Quand il demande l'ajout d'un aérodrome
     *   Alors l'accès lui est refusé
     *   Et aucun aérodrome n'est enregistré
     */
    public function testOrdinaryMemberCannotAddAirfield()
    {
        $this->assertRefuse(
            $this->ajouter(array(), $this->connecter_role()), 'membre');
        $this->assertSame(array(), $this->terrains());
    }

    /**
     * Scénario: Un planchiste ne gère pas la liste des aérodromes
     *   Étant donné un aérodrome du club
     *   Quand un planchiste ouvre la liste des aérodromes, ou veut en modifier ou en supprimer un
     *   Alors l'accès lui est refusé et l'aérodrome est inchangé
     *   Mais un membre du conseil accède à la liste
     */
    public function testFlightRecorderCannotManageAirfields()
    {
        $code = $this->code('A');
        $this->db->insert('terrains',
            array('oaci' => $code, 'nom' => $this->prefixe));
        $avant = $this->terrains();
        $c = $this->connecter_role('planchiste');
        foreach (array('page', 'create', "edit/$code") as $page) {
            $this->assertRefuse($this->ouvrir("terrains/$page", $c), $page);
        }
        $this->assertRefuse(GvvTestHttp::post($this->url(
            'terrains/formValidation/2'), array('original_oaci' => $code,
                'oaci' => $code, 'nom' => $this->prefixe . 'b',
                'button' => 'Valider'), $c), 'modification');
        $this->assertRefuse(GvvTestHttp::post(
            $this->url("terrains/delete/$code"), array(), $c), 'suppression');
        $this->assertSame($avant, $this->terrains());

        $this->assertSame(200, $this->ouvrir('terrains/page',
            $this->connecter_role('ca'))['status']);
    }

    /**
     * Scénario: Un aérodrome mal renseigné est refusé avec une explication
     *   Étant donné un planchiste et un aérodrome déjà connu
     *   Quand il ajoute un aérodrome sans code, avec un code trop long ou déjà pris, sans nom, ou avec une fréquence qui n'est pas un nombre
     *   Alors l'ajout est refusé, et le message désigne l'information à corriger
     *   Et aucun aérodrome n'est enregistré
     */
    public function testInvalidAirfieldIsRefusedWithReason()
    {
        $c = $this->connecter_role('planchiste');
        $this->db->insert('terrains', array('oaci' => $this->code('B'),
            'nom' => $this->prefixe));
        $avant = $this->terrains();
        foreach (array(
            array('oaci', ''), array('oaci', $this->code('TROPLONG')),
            array('oaci', strtolower($this->code('B'))), array('nom', ' '),
            array('freq1', 'abc'), array('freq2', '12x')) as $cas) {
            list($champ, $valeur) = $cas;
            $r = $this->ajouter(array($champ => $valeur), $c);
            $this->assertSame(422, $r['status'], "$champ « $valeur »");
            $reponse = json_decode($r['body'], true);
            $this->assertFalse($reponse['success'], "$champ « $valeur »");
            $this->assertSame(array($champ),
                array_keys($reponse['errors']), "$champ « $valeur »");
            $this->assertNotEmpty($reponse['errors'][$champ]);
        }
        $this->assertSame($avant, $this->terrains());
    }
}
