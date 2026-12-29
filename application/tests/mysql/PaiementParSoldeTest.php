<?php

use PHPUnit\Framework\TestCase;

require_once APPPATH . 'libraries/Mot_de_passe.php';
require_once APPPATH . 'libraries/Renouvellement_mot_de_passe.php';
require_once __DIR__ . '/ComptesDeTest.php';

/**
 * Payer le bar ou sa cotisation avec le solde de son compte : demandes HTTP
 * réelles d'un pilote. Le test crée sa section, le pilote et ses comptes, et
 * les supprime avec les écritures.
 *
 * @feature Paiements en ligne
 */
class PaiementParSoldeTest extends TestCase
{
    use ComptesDeTest {
        setUp as private preparer_comptes;
        tearDown as private supprimer_comptes;
    }

    private $section;
    private $pilote;
    private $compte_pilote;
    private $recette;
    private $cookie;

    protected function setUp(): void
    {
        $this->preparer_comptes();
        $this->db->insert('sections', array('nom' => $this->prefixe,
            'has_bar' => 1));
        $this->section = (int) $this->db->insert_id();
        $this->pilote = $this->prefixe . 'u0';
        $club = array('club' => $this->section);
        $this->compte_pilote = $this->creer_compte($this->pilote, '411', $club);
        $this->recette = $this->creer_compte(null, '706', $club);
        $this->regler_section(array('bar_account_id' => $this->recette));
        $this->db->insert('membres', array('mlogin' => $this->pilote,
            'mnom' => $this->prefixe, 'mprenom' => 'Pilote'));
        // Le pilote dispose de 50 €
        $this->db->insert('ecritures', array('annee_exercise' => date('Y'),
            'date_creation' => date('Y-m-d'), 'date_op' => date('Y-m-d'),
            'compte1' => $this->creer_compte(null, '512', $club),
            'compte2' => $this->compte_pilote, 'montant' => 50,
            'description' => $this->prefixe, 'gel' => 0,
            'num_cheque' => 'HelloAsso:' . $this->prefixe,
            'saisie_par' => 'phpunit', 'club' => $this->section));
        $this->cookie = $this->connecter_role(null, $this->section);
    }

    protected function tearDown(): void
    {
        $this->db->where('club', $this->section)->delete('ecritures');
        $this->db->where('pilote', $this->pilote)->delete('licences');
        $this->db->query('DELETE t FROM tarifs t JOIN produits p'
            . " ON p.id = t.produit_id WHERE p.club = {$this->section}");
        $this->db->where('club', $this->section)->delete('produits');
        $this->db->where('mlogin', $this->pilote)->delete('membres');
        $this->supprimer_comptes();
        $this->db->where('id', $this->section)->delete('sections');
    }

    private function regler_section(array $champs)
    {
        $this->db->where('id', $this->section)->update('sections', $champs);
    }

    /** Montants débités du compte du pilote */
    private function debits()
    {
        return array_map('floatval', array_column($this->db
            ->where('compte1', $this->compte_pilote)->order_by('id')
            ->get('ecritures')->result_array(), 'montant'));
    }

    private function payer_bar($montant, $description)
    {
        return GvvTestHttp::post(
            $this->url('paiements_en_ligne/bar_debit_solde'),
            array('montant' => $montant, 'description' => $description,
                'button' => 'valider'), $this->cookie);
    }

    /**
     * Scénario: Un pilote paie le bar avec le solde de son compte
     *   Étant donné un pilote qui dispose de 50 €
     *   Quand il paie 12 € de consommations, puis tout ce qui lui reste
     *   Alors les deux montants sont débités de son compte
     */
    public function testBarIsPaidFromTheBalance()
    {
        $this->payer_bar(12, 'Deux cafés');
        $this->payer_bar(38, 'Repas du club');
        $this->assertSame(array(12.0, 38.0), $this->debits());
    }

    public static function paiements_refuses()
    {
        return array(
            'solde insuffisant' => array(51, 'Repas', 'Solde insuffisant'),
            'montant nul' => array(0, 'Repas', 'Le montant doit être'),
            'montant négatif' => array(-5, 'Repas', 'Le montant doit être'),
            'sans description' => array(10, ' ', 'descriptif'),
        );
    }

    /**
     * Scénario: Un paiement de bar incorrect est refusé
     *   Étant donné un pilote qui dispose de 50 €
     *   Quand il veut payer plus que son solde, un montant nul ou négatif, ou sans décrire ses consommations
     *   Alors rien n'est débité de son compte
     *   Et le motif du refus lui est affiché
     *
     * @dataProvider paiements_refuses
     */
    public function testWrongBarPaymentIsRefused($montant, $description, $motif)
    {
        $r = $this->payer_bar($montant, $description);
        $this->assertSame(array(), $this->debits());
        $this->assertStringContainsString($motif, $r['body']);
    }

    /**
     * Scénario: Le paiement du bar n'est proposé que si la section a un bar
     *   Étant donné un pilote d'une section
     *   Quand la section a un bar et un compte pour ses recettes
     *   Alors son tableau de bord lui propose de le payer
     *   Mais il ne le propose pas sans bar, ou sans compte pour ses recettes
     *   Et un paiement demandé malgré tout ne débite rien
     */
    public function testBarIsOfferedOnlyWhereThereIsOne()
    {
        foreach (array(
            array(array('has_bar' => 1, 'bar_account_id' => $this->recette), true),
            array(array('has_bar' => 0, 'bar_account_id' => $this->recette), false),
            array(array('has_bar' => 1, 'bar_account_id' => null), false),
        ) as list($reglage, $propose)) {
            $this->regler_section($reglage);
            $page = $this->ouvrir('welcome/section/user', $this->cookie);
            $this->assertSame(200, $page['status']);
            $this->assertSame($propose, strpos($page['body'],
                "compta/aller_section/{$this->section}/bar") !== false,
                json_encode($reglage));
            if (!$propose) {
                $this->assertSame(302, $this->payer_bar(5, 'Café')['status']);
            }
        }
        $this->assertSame(array(), $this->debits());
    }

    /**
     * Scénario: Une cotisation plus chère que le solde n'est pas payée
     *   Étant donné un pilote qui dispose de 50 €
     *   Quand il veut payer une cotisation de 60 €
     *   Alors rien n'est débité et sa cotisation n'est pas enregistrée
     *   Et un message lui demande d'approvisionner son compte
     *   Mais une cotisation de 50 € est débitée et enregistrée
     */
    public function testMembershipFeeNeedsEnoughBalance()
    {
        $licences = function () {
            return $this->db->where('pilote', $this->pilote)
                ->count_all_results('licences');
        };
        foreach (array(60, 50) as $prix) {
            $this->db->insert('produits', array(
                'reference' => $this->prefixe . $prix,
                'club' => $this->section, 'description' => 'Cotisation',
                'compte' => $this->recette, 'is_cotisation' => 1,
                'nb_personnes_max' => 1, 'public' => 1));
            $this->db->insert('tarifs', array('date' => '2020-01-01',
                'prix' => $prix, 'nb_tickets' => 0,
                'produit_id' => $this->db->insert_id()));
            $tarif = $this->db->insert_id();
            $r = GvvTestHttp::post($this->url('paiements_en_ligne/cotisation'),
                array('produit_id' => $tarif, 'button' => 'payer'),
                $this->cookie);
            $this->assertSame(302, $r['status']);
            if ($prix === 60) {
                $page = $this->ouvrir('paiements_en_ligne/cotisation',
                    $this->cookie);
                $this->assertStringContainsString('solde est insuffisant',
                    html_entity_decode($page['body'], ENT_QUOTES));
                $this->assertSame(array(), $this->debits());
                $this->assertSame(0, $licences());
            }
        }
        $this->assertSame(array(50.0), $this->debits());
        $this->assertSame(1, $licences());
    }

    /**
     * Scénario: Un paiement en ligne est reconnaissable sur le relevé du pilote
     *   Étant donné un compte approvisionné en ligne puis débité au bar
     *   Quand le pilote consulte son relevé
     *   Alors seul l'approvisionnement porte la marque de HelloAsso
     */
    public function testOnlinePaymentIsMarkedInTheStatement()
    {
        $this->payer_bar(12, 'Deux cafés');
        $r = GvvTestHttp::get($this->url('compta/datatable_journal_compte/'
            . $this->compte_pilote . "/{$this->section}?all=1"), $this->cookie,
            array('headers' => "X-Requested-With: XMLHttpRequest\r\n"));
        $lignes = json_decode($r['body'], true)['aaData'];
        $this->assertCount(2, $lignes, $r['body']);
        $marques = array_map(function ($ligne) {
            return strpos(implode(' ', $ligne), '>HelloAsso<') !== false;
        }, $lignes);
        sort($marques);
        $this->assertSame(array(false, true), $marques);
    }
}
