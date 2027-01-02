<?php

use PHPUnit\Framework\TestCase;

require_once APPPATH . 'libraries/Mot_de_passe.php';
require_once APPPATH . 'libraries/Renouvellement_mot_de_passe.php';
require_once __DIR__ . '/ComptesDeTest.php';
require_once __DIR__ . '/PanneSql.php';

/**
 * Modification d'une écriture par le trésorier : formulaire envoyé à GVV par
 * HTTP. Le test crée les comptes et l'écriture, et supprime le tout.
 *
 * @feature Comptabilité
 */
class ComptaModificationInterrompueTest extends TestCase
{
    use ComptesDeTest {
        setUp as private preparer_comptes;
        tearDown as private supprimer_comptes;
    }
    use PanneSql;

    private $comptes;
    private $ecriture;
    private $cookie;

    protected function setUp(): void
    {
        $this->preparer_comptes();
        $this->comptes = array($this->creer_compte(null, '467',
            array('debit' => 12.34)), $this->creer_compte(null, '467',
            array('credit' => 12.34)));
        $this->db->insert('ecritures', array(
            'annee_exercise' => date('Y'), 'date_creation' => date('Y-m-d'),
            'date_op' => date('Y-m-d'), 'compte1' => $this->comptes[0],
            'compte2' => $this->comptes[1], 'montant' => 12.34,
            'description' => $this->prefixe, 'gel' => 0,
            'saisie_par' => 'phpunit', 'club' => $this->premiere_section()));
        $this->ecriture = (int) $this->db->insert_id();
        $this->cookie = $this->connecter_role('tresorier');
    }

    protected function tearDown(): void
    {
        $this->reparer();
        $this->db->where('description', $this->prefixe)->delete('ecritures');
        $this->supprimer_comptes();
    }

    private function lue()
    {
        return $this->db->where('id', $this->ecriture)
            ->get('ecritures')->row_array();
    }

    private function cumuls()
    {
        return $this->db->query('SELECT id, debit, credit FROM comptes'
            . ' WHERE id IN (' . implode(',', $this->comptes)
            . ') ORDER BY id')->result_array();
    }

    private function changer_montant()
    {
        return GvvTestHttp::post($this->url('compta/formValidation/2'),
            array_merge($this->lue(), array('montant' => '99.99',
                'original_id' => $this->ecriture, 'date_op' => date('d/m/Y'),
                'date_creation' => date('d/m/Y'), 'button' => 'Valider')),
            $this->cookie);
    }

    /**
     * Scénario: Le trésorier corrige le montant d'une écriture
     *   Étant donné une écriture de 12,34 euros
     *   Quand le trésorier porte son montant à 99,99 euros
     *   Alors l'écriture et les comptes reflètent le nouveau montant
     */
    public function testAmountIsChanged()
    {
        $this->assertSame(302, $this->changer_montant()['status']);
        $this->assertEquals(99.99, $this->lue()['montant']);
        $c = $this->cumuls();
        $this->assertEquals(99.99, $c[0]['debit']);
        $this->assertEquals(99.99, $c[1]['credit']);
    }

    /**
     * Scénario: Une modification interrompue par une panne ne change rien
     *   Étant donné une écriture de 12,34 euros
     *   Quand le trésorier change son montant
     *   Et qu'une panne empêche l'enregistrement
     *   Alors l'échec lui est annoncé
     *   Et l'écriture et les comptes sont inchangés
     */
    public function testInterruptedChangeLeavesEverythingAsBefore()
    {
        $this->provoquer_panne('ecritures', 'UPDATE',
            'OLD.id = ' . $this->ecriture);
        $ecriture = $this->lue();
        $cumuls = $this->cumuls();

        $r = $this->changer_montant();

        $this->assertSame(200, $r['status']);
        $this->assertStringContainsString($this->texte_francais(
            'compta', 'gvv_compta_error_update_cancelled'),
            html_entity_decode($r['body'], ENT_QUOTES));
        $this->assertEquals($ecriture, $this->lue());
        $this->assertEquals($cumuls, $this->cumuls());
    }
}
