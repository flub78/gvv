<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/ComptaSectionDeTest.php';

/**
 * Correction d'une écriture d'un exercice clos par une écriture inverse, sur
 * une section créée par le test.
 *
 * @feature Comptabilité
 */
class ComptaEcritureInverseTest extends TestCase
{
    use ComptaSectionDeTest;

    /** Recette de 500 de l'exercice clos */
    private function close()
    {
        $this->cloturer();
        return $this->recette();
    }

    private function recette()
    {
        return (int) $this->db->query('SELECT id FROM ecritures WHERE'
            . " compte1 = {$this->c['411']} AND montant = 500")->row()->id;
    }

    private function annuler($id, $date = null)
    {
        return get_instance()->ecritures_model->annuler($id,
            $date ?: date('Y-m-d'), $this->prefixe);
    }

    /** L'annulation est refusée avec ce motif et ne change rien */
    private function assertRefus($motif, $id, $date = null)
    {
        $avant = $this->etat();
        try {
            $this->annuler($id, $date);
            $this->fail('annulation acceptée');
        } catch (InvalidArgumentException $e) {
            $this->assertSame('gvv_compta_inverse_refus_' . $motif,
                $e->getMessage());
        } catch (Exercice_clos $e) {
            $this->assertSame($motif, $e->date_gel);
        }
        $this->assertEquals($avant, $this->etat());
    }

    /**
     * Scénario: L'écriture inverse annule l'effet sans toucher à l'exercice clos
     *   Étant donné une recette de 500 dans un exercice clos
     *   Quand elle est annulée par une écriture inverse
     *   Alors les soldes de l'exercice clos sont inchangés
     *   Et la créance est nulle aujourd'hui
     *   Et le contrôle des exercices clos est conforme
     */
    public function testReversal()
    {
        $id = $this->close();
        $avant = $this->soldes();
        $this->annuler($id);
        $this->assertEquals($avant, $this->soldes());
        $apres = $this->soldes($this->annee + 1);
        $this->assertEquals(0, $apres['411']);
        $this->assertEquals(-500, $apres['706']);
        $this->assertSame(array(), get_instance()->controle_clotures
            ->non_conformes($this->section));
    }

    /**
     * Scénario: Une écriture ne s'annule qu'une fois
     *   Étant donné une écriture close déjà annulée
     *   Quand on demande à l'annuler de nouveau
     *   Alors c'est refusé
     *   Mais si l'écriture inverse est supprimée, l'annulation est de nouveau possible
     */
    public function testOnlyOnce()
    {
        $id = $this->close();
        $inverse = $this->annuler($id);
        $this->assertRefus('deja', $id);
        $this->assertTrue(get_instance()->ecritures_model
            ->delete_ecriture($inverse));
        $this->assertGreaterThan(0, $this->annuler($id));
    }

    /**
     * Scénario: Certaines écritures ne s'annulent pas ainsi
     *   Étant donné un exercice clos
     *   Quand on demande à annuler une écriture de clôture, récente ou ancienne
     *   Ou une écriture de l'exercice ouvert
     *   Ou à dater l'écriture inverse dans l'exercice clos
     *   Alors c'est refusé et rien ne change
     */
    public function testRefusals()
    {
        $ouverte = $this->recette();
        $this->assertRefus('ouverte', $ouverte);
        $id = $this->close();
        $a = $this->annee;
        $cloture = $this->service->ecritures(
            $this->modele->derniere($this->section));
        $this->assertRefus('cloture', $cloture[0]['id']);
        $this->assertRefus('cloture', $this->ecrire("$a-12-31",
            $this->c['102'], $this->c['120'], 1,
            array('num_cheque' => "Clôture exercice $a")));
        $this->assertRefus("$a-12-31", $id, "$a-12-31");
    }

    /**
     * Scénario: Supprimer l'achat d'origine ne supprime pas l'écriture inverse
     *   Étant donné un achat d'un exercice clos, annulé par une écriture inverse
     *   Et cet exercice rouvert
     *   Quand l'achat est supprimé
     *   Alors son écriture l'est aussi
     *   Mais l'écriture inverse est conservée
     */
    public function testReversalIsNotLinkedToThePurchase()
    {
        $id = $this->recette();
        $this->db->query("UPDATE ecritures SET achat = 999999999 WHERE id = $id");
        $cloture = $this->cloturer();
        $inverse = $this->annuler($id);
        $this->rouvrir($cloture);
        get_instance()->ecritures_model->delete_all(
            array('achat' => 999999999));
        $ids = array_column($this->ecritures_de($this->section), 'id');
        $this->assertNotContains((string) $id, $ids);
        $this->assertContains((string) $inverse, $ids);
    }

    /**
     * Scénario: Le trésorier corrige une erreur d'un exercice clos
     *   Étant donné une recette erronée dans un exercice clos
     *   Quand le trésorier d'une autre section demande à l'annuler
     *   Alors c'est refusé
     *   Quand le trésorier de la section ouvre sa fiche
     *   Alors l'annulation par une écriture inverse lui est proposée
     *   Et il est averti que le résultat de l'exercice en cours change
     *   Quand il confirme
     *   Alors chaque écriture donne accès à l'autre
     *   Et l'écriture correcte lui est proposée, préremplie
     *   Et modifier l'écriture inverse garde ce lien
     */
    public function testScreens()
    {
        $id = $this->close();
        $envoi = array('confirmer' => 1, 'date_op' => date('d/m/Y'),
            'description' => $this->prefixe . 'inv');
        $autre = $this->creer_section('b');
        $this->poster("compta/annuler/$id", $envoi,
            $this->connecter_role('tresorier', $autre));
        $modele = get_instance()->ecritures_model;
        $this->assertNull($modele->inverse_de($id));

        $cookie = $this->connecter_role('tresorier', $this->section);
        $this->assertStringContainsString("compta/annuler/$id",
            $this->ouvrir("compta/edit/$id", $cookie)['body']);
        $page = $this->texte(
            $this->ouvrir("compta/annuler/$id", $cookie)['body']);
        $this->assertStringContainsString("Annulation de l'écriture $id",
            $page);
        $this->assertStringContainsString("modifie le résultat de l'exercice"
            . ' en cours', $page);
        $this->assertStringContainsString('Date invalide', $this->poster(
            "compta/annuler/$id", array('date_op' => '31/02/2027') + $envoi,
            $cookie)['body']);
        $this->assertSame(302, $this->poster("compta/annuler/$id", $envoi,
            $cookie)['status']);
        $inverse = $modele->inverse_de($id);

        $this->assertStringContainsString("compta/edit/{$inverse['id']}",
            $this->ouvrir("compta/edit/$id", $cookie)['body']);
        $this->assertStringContainsString("compta/edit/$id",
            $this->ouvrir("compta/edit/{$inverse['id']}", $cookie)['body']);
        $this->assertStringContainsString("compta/corriger/$id",
            $this->ouvrir("compta/annuler/$id", $cookie)['body']);
        $correction = $this->ouvrir("compta/corriger/$id", $cookie)['body'];
        $this->assertRegExp('/<option value="' . $this->c['411']
            . '" selected/', $correction);
        $this->assertStringContainsString('value="500', $correction);

        $this->poster('compta/formValidation/2', array(
            'id' => $inverse['id'], 'date_op' => date('d/m/Y'),
            'date_creation' => date('d/m/Y'), 'categorie' => 0,
            'compte1' => $inverse['compte1'],
            'compte2' => $inverse['compte2'], 'montant' => '500',
            'description' => $this->prefixe . 'modif', 'num_cheque' => '',
            'annee_exercise' => date('Y'), 'saisie_par' => 'phpunit',
            'button' => 'Valider'), $cookie);
        $this->assertSame($this->prefixe . 'modif',
            $modele->inverse_de($id)['description']);
    }

    /**
     * Scénario: L'écriture correcte ne se saisit que dans la section d'origine
     *   Étant donné un trésorier de deux sections
     *   Et une écriture close de la première
     *   Quand il veut saisir l'écriture correcte alors que la seconde est active
     *   Alors GVV lui demande de choisir d'abord la première
     */
    public function testCorrectionRequiresTheOriginalSection()
    {
        $id = $this->close();
        $cookie = $this->connecter_role('tresorier',
            $this->creer_section('b'));
        $this->attribuer(end($this->ids), $this->db->where('nom',
            'tresorier')->get('types_roles')->row()->id, null,
            $this->section);
        $r = $this->ouvrir("compta/corriger/$id", $cookie);
        $this->assertSame(302, $r['status']);
        $this->assertStringContainsString(
            "Choisissez d'abord la section {$this->prefixe}", $this->texte(
                $this->ouvrir("compta/annuler/$id", $cookie)['body']));
    }

    /**
     * Scénario: Le journal ne propose pas d'annuler une écriture de clôture
     *   Étant donné un exercice clos
     *   Quand le trésorier consulte le journal d'un compte de recettes
     *   Alors l'annulation est proposée pour la recette
     *   Mais pas pour l'écriture de clôture
     */
    public function testJournalOffersNoReversalOfClosingEntries()
    {
        $id = $this->close();
        $compte = $this->c['706'];
        $cloture = $this->db->query('SELECT id FROM ecritures WHERE'
            . " cloture_id IS NOT NULL AND compte1 = $compte")->row()->id;
        $cookie = $this->connecter_role('tresorier', $this->section);
        $this->ouvrir("compta/new_year/{$this->annee}/$compte", $cookie);
        $journal = stripslashes($this->ouvrir(
            "compta/datatable_journal_compte/$compte"
            . '?sEcho=1&iDisplayStart=0&iDisplayLength=100',
            $cookie)['body']);
        $this->assertStringContainsString("compta/edit/$cloture", $journal);
        $this->assertStringContainsString("compta/annuler/$id", $journal);
        $this->assertStringNotContainsString("compta/annuler/$cloture",
            $journal);
    }
}
