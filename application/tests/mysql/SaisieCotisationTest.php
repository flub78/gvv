<?php

use PHPUnit\Framework\TestCase;

require_once APPPATH . 'libraries/Mot_de_passe.php';
require_once APPPATH . 'libraries/Renouvellement_mot_de_passe.php';
require_once __DIR__ . '/ComptesDeTest.php';
require_once __DIR__ . '/PanneSql.php';

/**
 * Enregistrement d'une cotisation par le trésorier : formulaire envoyé à GVV
 * par HTTP. Le test crée le membre et les comptes, et supprime le tout.
 *
 * @feature Cotisations et licences
 */
class SaisieCotisationTest extends TestCase
{
    use ComptesDeTest {
        setUp as private preparer_comptes;
        tearDown as private supprimer_comptes;
    }
    use PanneSql;

    private $membre;
    private $comptes;
    private $cookie;

    protected function setUp(): void
    {
        $this->preparer_comptes();
        $this->membre = $this->prefixe . 'm';
        $this->db->insert('membres', array('mlogin' => $this->membre,
            'mnom' => $this->prefixe, 'mprenom' => 'Membre'));
        $this->comptes = array(
            'banque' => $this->creer_compte(null, '512'),
            'pilote' => $this->creer_compte($this->membre, '411'),
            'recette' => $this->creer_compte(null, '706'));
        $this->cookie = $this->connecter_role('tresorier');
    }

    protected function tearDown(): void
    {
        $this->reparer();
        $this->db->where_in('compte1', array_values($this->comptes))
            ->delete('ecritures');
        $this->db->where('pilote', $this->membre)->delete('licences');
        $this->db->where('mlogin', $this->membre)->delete('membres');
        $this->supprimer_comptes();
    }

    private function enregistrer(array $champs = array())
    {
        return GvvTestHttp::post(
            $this->url('compta/formValidation_saisie_cotisation'),
            array_merge(array('pilote' => $this->membre,
                'date_op' => '15/03/' . date('Y'),
                'annee_cotisation' => date('Y'),
                'compte_banque' => $this->comptes['banque'],
                'compte_pilote' => $this->comptes['pilote'],
                'compte_recette' => $this->comptes['recette'],
                'montant' => '150.50', 'description' => '',
                'num_cheque' => ''), $champs), $this->cookie);
    }

    private function ecritures()
    {
        return $this->db->where_in('compte1', array_values($this->comptes))
            ->order_by('id')->get('ecritures')->result_array();
    }

    private function licences()
    {
        return $this->db->where('pilote', $this->membre)
            ->get('licences')->result_array();
    }

    /**
     * Scénario: Le trésorier enregistre la cotisation d'un membre
     *   Étant donné un membre sans cotisation pour l'année
     *   Quand le trésorier enregistre sa cotisation, payée le 15 mars
     *   Alors le paiement est porté de la banque au compte du membre
     *   Et la cotisation est portée du compte du membre aux recettes
     *   Et les deux opérations sont datées du 15 mars, pour le même montant
     *   Et le membre a sa cotisation pour l'année
     */
    public function testMembershipFeeIsRecorded()
    {
        $r = $this->enregistrer();
        $this->assertSame(302, $r['status']);

        $c = $this->comptes;
        $lues = array_map(function ($e) {
            return array((int) $e['compte1'], (int) $e['compte2'],
                (float) $e['montant'], $e['date_op']);
        }, $this->ecritures());
        $jour = date('Y') . '-03-15';
        $this->assertSame(array(
            array($c['banque'], $c['pilote'], 150.5, $jour),
            array($c['pilote'], $c['recette'], 150.5, $jour)), $lues);

        $licences = $this->licences();
        $this->assertCount(1, $licences);
        $this->assertSame(date('Y'), (string) $licences[0]['year']);
        $this->assertSame($jour, $licences[0]['date']);
    }

    public static function saisies_incorrectes()
    {
        return array(
            'sans membre' => array('pilote', ''),
            'sans date' => array('date_op', ''),
            'sans année' => array('annee_cotisation', ''),
            'sans banque' => array('compte_banque', ''),
            'sans compte du membre' => array('compte_pilote', ''),
            'sans compte de recette' => array('compte_recette', ''),
            'sans montant' => array('montant', ''),
            'montant nul' => array('montant', '0'),
            'montant négatif' => array('montant', '-20'),
            'montant illisible' => array('montant', 'cent'),
        );
    }

    /**
     * Scénario: Une cotisation mal remplie n'est pas enregistrée
     *   Étant donné un membre sans cotisation pour l'année
     *   Quand le trésorier oublie une information ou saisit un montant incorrect
     *   Alors rien n'est enregistré
     *   Et l'erreur lui est indiquée
     *
     * @dataProvider saisies_incorrectes
     */
    public function testIncompleteFormIsRefused($champ, $valeur)
    {
        $r = $this->enregistrer(array($champ => $valeur));
        $this->assertSame(200, $r['status']);
        $this->assertStringContainsString('class="error"', $r['body']);
        $this->assertSame(array(), $this->ecritures());
        $this->assertSame(array(), $this->licences());
    }

    /**
     * Scénario: Un membre ne paie pas deux fois la même année
     *   Étant donné un membre dont la cotisation de l'année est enregistrée
     *   Quand le trésorier l'enregistre à nouveau
     *   Alors elle est refusée et le motif est affiché
     *   Mais la cotisation de l'année suivante est acceptée
     */
    public function testSecondFeeForTheSameYearIsRefused()
    {
        $this->enregistrer();
        $r = $this->enregistrer();
        $this->assertStringContainsString('déjà une cotisation',
            html_entity_decode($r['body'], ENT_QUOTES));
        $this->assertCount(2, $this->ecritures());
        $this->assertCount(1, $this->licences());

        $this->enregistrer(array('annee_cotisation' => date('Y') + 1));
        $this->assertCount(4, $this->ecritures());
        $this->assertCount(2, $this->licences());
    }

    /**
     * Scénario: Une cotisation interrompue par une panne ne laisse rien
     *   Étant donné un membre sans cotisation pour l'année
     *   Quand le trésorier enregistre sa cotisation
     *   Et qu'une panne empêche d'enregistrer la dernière étape
     *   Alors l'échec est annoncé au trésorier
     *   Et aucune écriture n'est conservée
     *   Et les comptes du membre, de la banque et des recettes sont inchangés
     */
    public function testInterruptedMembershipFeeLeavesNothing()
    {
        $this->provoquer_panne('licences', 'INSERT',
            "NEW.pilote = '{$this->membre}'");
        $comptes = GvvTestLignes::relever($this->db, 'comptes',
            "nom = '{$this->prefixe}'");

        $r = $this->enregistrer();

        $this->assertSame(200, $r['status']);
        $this->assertSame(array(), $this->licences());
        $this->assertSame(array(), $this->ecritures());
        $this->assertEquals($comptes, GvvTestLignes::relever($this->db,
            'comptes', "nom = '{$this->prefixe}'"));
        $this->assertStringContainsString($this->texte_francais(
            'compta', 'gvv_compta_error_cotisation'),
            html_entity_decode($r['body'], ENT_QUOTES));
    }
}
