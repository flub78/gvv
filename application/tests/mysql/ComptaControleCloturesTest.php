<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/ComptaSectionDeTest.php';

/**
 * Soldes relevés à la clôture et contrôle des exercices clos, sur une section
 * créée par le test.
 *
 * @feature Comptabilité
 */
class ComptaControleCloturesTest extends TestCase
{
    use ComptaSectionDeTest;

    private function controle()
    {
        $r = get_instance()->controle_clotures->controler($this->section);
        return $r ? $r[0] : null;
    }

    /** code => écart de solde constaté */
    private function ecarts()
    {
        $r = array();
        foreach ($this->controle()['ecarts'] as $e) {
            $r[$e['codec']] = round(
                ($e['credit_apres'] - $e['debit_apres'])
                - ($e['credit_avant'] - $e['debit_avant']), 2);
        }
        ksort($r);
        return $r;
    }

    /**
     * Scénario: Les soldes relevés à la clôture sont ceux de la balance
     *   Étant donné un exercice clos
     *   Quand on consulte les soldes relevés à sa clôture
     *   Alors ce sont ceux de la balance à cette date
     *   Et le contrôle est conforme et ne modifie rien
     */
    public function testRecordedBalancesMatchTheBalance()
    {
        $id = $this->cloturer();
        $releve = $this->modele->photographie($id);
        $this->assertCount(7, $releve);
        foreach ($releve as $compte => $s) {
            $solde = get_instance()->ecritures_model->solde_compte($compte,
                "{$this->annee}-12-31", '<=', TRUE);
            $this->assertEquals(array((float) $solde[0], (float) $solde[1]),
                array((float) $s['debit'], (float) $s['credit']));
        }
        $avant = $this->etat();
        $this->assertSame(array(), $this->ecarts());
        $this->assertEquals($avant, $this->etat());
    }

    public function alterations()
    {
        return array(
            'montant modifié' => array('UPDATE ecritures SET montant = 510'
                . ' WHERE club = %1$d AND montant = 500 AND compte1 = %2$d',
                array('411' => -10.0, '706' => 10.0)),
            'écriture ajoutée' => array('INSERT INTO ecritures'
                . ' (annee_exercise, date_creation, date_op, compte1, compte2,'
                . ' montant, saisie_par, club) VALUES (2000, "2000-01-01",'
                . ' "2000-01-01", %2$d, %3$d, 4, "phpunit", %1$d)',
                array('411' => -4.0, '706' => 4.0)),
            'écriture supprimée' => array('DELETE FROM ecritures'
                . ' WHERE club = %1$d AND montant = 500 AND compte1 = %2$d',
                array('411' => 500.0, '706' => -500.0)),
            'hors de l\'exercice' => array('UPDATE ecritures SET montant = 8'
                . ' WHERE club = %1$d AND montant = 7', array()));
    }

    /**
     * Scénario: Une altération d'un exercice clos est signalée
     *   Étant donné un exercice clos
     *   Quand une de ses écritures est modifiée, ajoutée ou supprimée directement dans la base
     *   Alors le contrôle signale les comptes touchés et l'écart exact
     *   Mais un changement dans l'exercice ouvert n'est pas un écart
     *
     * @dataProvider alterations
     */
    public function testAlterationIsReported($sql, $attendu)
    {
        $this->cloturer();
        $this->db->query(sprintf($sql, $this->section, $this->c['411'],
            $this->c['706']));
        $this->assertSame($attendu, $this->ecarts());
    }

    /**
     * Scénario: Un compte apparu ou disparu est signalé
     *   Étant donné un exercice clos
     *   Quand un nouveau compte y reçoit une écriture
     *   Ou qu'un compte mouvementé disparaît
     *   Alors le contrôle le signale
     *   Mais un nouveau compte sans écriture close n'est pas un écart
     */
    public function testAppearedOrVanishedAccount()
    {
        $this->cloturer();
        $neuf = $this->creer_compte_section($this->section, '467');
        $this->assertSame(array(), $this->ecarts());
        $this->ecrire("{$this->annee}-02-01", $neuf, $this->c['512'], 5);
        $this->assertSame(-5.0, $this->ecarts()['467']);
        $this->db->query('UPDATE ecritures SET compte2 = ' . $this->c['120']
            . ' WHERE compte2 = ' . $this->c['706']);
        $this->db->query('UPDATE ecritures SET compte1 = ' . $this->c['120']
            . ' WHERE compte1 = ' . $this->c['706']);
        $this->db->query('DELETE FROM comptes WHERE id = ' . $this->c['706']);
        $this->assertArrayHasKey('467', $this->ecarts());
        $this->assertContains((int) $this->c['706'], array_column(
            $this->controle()['ecarts'], 'compte_id'));
    }

    /**
     * Scénario: Un écart bloque la clôture suivante jusqu'à son acceptation
     *   Étant donné un exercice clos dont une écriture a été altérée
     *   Quand le super-trésorier veut clôturer l'exercice suivant
     *   Alors la clôture est refusée
     *   Quand un trésorier, ou l'administrateur sans motif, accepte l'écart
     *   Alors l'écart demeure
     *   Quand l'administrateur l'accepte avec un motif
     *   Alors le contrôle est conforme et la clôture est possible
     *   Et l'ancienne valeur reste consultable dans l'historique
     */
    public function testDifferenceBlocksUntilAccepted()
    {
        $this->cloturer($this->annee - 1);
        $this->db->query('UPDATE ecritures SET montant = 310 WHERE montant ='
            . " 300 AND num_cheque IS NULL AND club = {$this->section}");
        $this->assertSame(array('120' => 10.0, '512' => -10.0),
            $this->ecarts());
        $this->assertRefusee('ecarts', function () {
            $this->cloturer();
        });

        $c = $this->controle();
        $envoi = array('cloture_id' => $c['id'],
            'empreinte' => $c['empreinte'], 'motif' => 'vu en réunion');
        $this->poster('dbchecks/accepter_ecarts', $envoi,
            $this->connecter_role('tresorier', $this->section));
        $admin = $this->connecter_role('club-admin', $this->section);
        $this->poster('dbchecks/accepter_ecarts',
            array('motif' => ' ') + $envoi, $admin);
        $this->poster('dbchecks/accepter_ecarts',
            array('empreinte' => 'x') + $envoi, $admin);
        $this->assertCount(2, $this->ecarts());
        $this->assertStringContainsString('2 écart(s)', $this->ouvrir(
            'dbchecks/clotures', $admin)['body']);

        $this->poster('dbchecks/accepter_ecarts', $envoi, $admin);
        $this->assertSame(array(), $this->ecarts());
        $ligne = $this->modele->historique($this->section)[0];
        $this->assertSame('ecart_accepte', $ligne['action']);
        $this->assertSame('vu en réunion', $ligne['motif']);
        $this->assertContains('300.00', array_column(
            $this->modele->ecarts($ligne['id']), 'debit_avant'));
        $this->assertGreaterThan(0, $this->cloturer());
    }

    /**
     * Scénario: Après une fusion de comptes, le contrôle reste conforme
     *   Étant donné un exercice clos et deux comptes d'un même membre
     *   Quand le premier est fusionné dans le second
     *   Alors le contrôle est conforme
     *   Et la fusion figure dans l'historique
     *   Mais une altération antérieure reste signalée
     */
    public function testMergeKeepsTheCheckCompliant()
    {
        $cible = $this->creer_compte_section($this->section, '411');
        $this->cloturer();
        $fusionner = function ($de, $vers) {
            get_instance()->ecritures_model->deplacer_compte($de, $vers);
        };
        $fusionner($this->c['411'], $cible);
        $this->assertSame(array(), $this->ecarts());
        $this->assertSame('fusion',
            $this->modele->historique($this->section)[0]['action']);

        $this->db->query('UPDATE ecritures SET montant = 501 WHERE compte1 ='
            . " $cible AND montant = 500");
        $fusionner($cible, $this->c['411']);
        $this->assertSame(array('411' => -1.0, '706' => 1.0),
            $this->ecarts());
    }

    /**
     * Scénario: Une fusion de membres interrompue ne change rien
     *   Étant donné deux fiches d'un même membre, chacune avec son compte
     *   Et une écriture close sur le premier compte
     *   Quand une panne survient à la fin de la fusion
     *   Alors les deux fiches, leurs comptes et les écritures sont inchangés
     *   Et, la panne réparée, la fusion aboutit
     */
    public function testInterruptedMemberMerge()
    {
        $CI = get_instance();
        $CI->load->model('membres_fusion_model');
        $a = $this->prefixe . 'a';
        $b = $this->prefixe . 'b';
        try {
            foreach (array($a, $b) as $login) {
                $this->db->insert('membres', array('mlogin' => $login,
                    'mnom' => $this->prefixe, 'mprenom' => 'Doublon'));
            }
            $this->db->query("UPDATE comptes SET pilote = '$a' WHERE id = "
                . $this->c['411']);
            $cible = $this->creer_compte_section($this->section, '411',
                array('pilote' => $b));
            $this->cloturer();
            $avant = $this->etat();

            $this->provoquer_panne('membres', 'DELETE',
                "OLD.mlogin = '$a'");
            $this->assertFalse($CI->membres_fusion_model
                ->fusionner($a, $b)['success']);
            $this->assertEquals($avant, $this->etat());

            $this->supprimer_pannes();
            $this->assertTrue($CI->membres_fusion_model
                ->fusionner($a, $b)['success']);
            $this->assertSame(array(), $this->ecarts());
            $this->assertEquals(-500, $this->modele->soldes($this->section,
                "{$this->annee}-12-31")[$cible]['credit'] - 500);
        } finally {
            $this->supprimer_pannes();
            $this->db->query(
                "DELETE FROM membres WHERE mlogin IN ('$a', '$b')");
        }
    }

    /**
     * Scénario: Une saisie rétrospective garde le contrôle conforme
     *   Étant donné le mode de saisie rétrospective activé et l'exercice 2024 clos
     *   Quand une écriture de 2024 est saisie dans ce mode
     *   Alors le contrôle reste conforme
     *   Et la saisie figure dans l'historique avec les comptes changés
     */
    public function testRetrospectiveEntryKeepsTheCheckCompliant()
    {
        $this->service->ajouter_gel($this->section, '2025-01-31', '', 'gel');
        get_instance()->config->set_item('ran_mode_enabled', TRUE);
        $r = get_instance()->ecritures_model->saisir_ecriture_retrospective(
            array('annee_exercise' => 2024, 'date_creation' => date('Y-m-d'),
                'date_op' => '2024-06-01', 'compte1' => $this->c['411'],
                'compte2' => $this->c['706'], 'montant' => 40,
                'description' => $this->prefixe, 'saisie_par' => 'phpunit',
                'gel' => 0, 'club' => $this->section));
        $this->assertNotEmpty($r['id_principale']);
        $this->assertSame(array(), $this->ecarts());
        $ligne = $this->modele->historique($this->section)[0];
        $this->assertSame('saisie_ran', $ligne['action']);
        $this->assertEquals(2, $ligne['ecarts']);
    }
}
