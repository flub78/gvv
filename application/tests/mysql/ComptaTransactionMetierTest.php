<?php

use PHPUnit\Framework\TestCase;

require_once APPPATH . 'libraries/Transaction_metier.php';
require_once __DIR__ . '/PanneSql.php';
require_once __DIR__ . '/SectionDeTest.php';

/**
 * Opérations comptables en plusieurs étapes, interrompues par une panne.
 * Utilise le vrai pilote de CodeIgniter : la base simulée des autres tests
 * masquerait une annulation incomplète. Le test crée sa section, ses comptes
 * et ses écritures, et les supprime : une saisie rétrospective change aussi
 * les soldes relevés à la clôture de la section.
 *
 * @feature Comptabilité
 */
class ComptaTransactionMetierTest extends TestCase
{
    use PanneSql;
    use SectionDeTest;

    private $nom;
    private $prefixe;
    private $section;
    private $comptes = array();
    private $db;
    private $fonds;
    private $session;

    protected function setUp(): void
    {
        $CI = get_instance();
        foreach (array('comptes_model', 'ecritures_model', 'achats_model',
            'paiements_en_ligne_model') as $modele) {
            $CI->load->model($modele);
        }
        $this->nom = 'zpanne' . substr(uniqid(), -9);
        $this->prefixe = $this->nom;
        $this->db = $this->vraie_base();
        $this->section = $this->creer_section();
        foreach (array('a', 'b', 'c') as $c) {
            $this->db->insert('comptes', array('nom' => $this->nom,
                'codec' => '467', 'actif' => 1, 'saisie_par' => 'phpunit',
                'club' => $this->section));
            $this->comptes[$c] = (int) $this->db->insert_id();
        }
        $this->fonds = $this->creer_compte_section($this->section, '102');
    }

    protected function tearDown(): void
    {
        get_instance()->config->set_item('ran_mode_enabled', FALSE);
        $this->db->_trans_depth = 0;
        $this->db->trans_rollback();
        $this->reparer();
        $this->db = get_instance()->db;
        // Le test de l'achat déplace un compte dans la section active
        $ids = implode(',', $this->comptes);
        $this->db->query("DELETE FROM ecritures WHERE compte1 IN ($ids)"
            . " OR compte2 IN ($ids)");
        $this->db->query("DELETE FROM comptes WHERE id IN ($ids)");
        $this->supprimer_sections();
    }

    private function ecriture($debit, $credit, array $champs = array())
    {
        return array_merge(array('annee_exercise' => date('Y'),
            'date_creation' => date('Y-m-d'), 'date_op' => date('Y-m-d'),
            'compte1' => $this->comptes[$debit],
            'compte2' => $this->comptes[$credit], 'montant' => 10,
            'description' => $this->nom, 'saisie_par' => 'phpunit',
            'gel' => 0, 'club' => $this->section), $champs);
    }

    private function passer($debit, $credit)
    {
        return get_instance()->ecritures_model->create_ecriture(
            $this->ecriture($debit, $credit));
    }

    /** Écritures du test, lues par une autre connexion : les validées */
    private function enregistrees()
    {
        $ids = implode(',', $this->comptes);
        return (int) $this->base_simulee->query('SELECT COUNT(*) AS n'
            . " FROM ecritures WHERE compte1 IN ($ids) OR compte2 IN ($ids)")
            ->row()->n;
    }

    /** Cumuls débit et crédit des comptes du test */
    private function cumuls()
    {
        return $this->base_simulee->query('SELECT id, debit, credit FROM'
            . ' comptes WHERE id IN (' . implode(',', $this->comptes)
            . ') ORDER BY id')->result_array();
    }

    /**
     * Scénario: Les écritures d'une opération réussie sont enregistrées
     *   Étant donné une opération qui passe deux écritures
     *   Quand elle se termine sans erreur
     *   Alors les deux écritures sont enregistrées
     *   Mais aucune ne l'est avant la fin de l'opération
     */
    public function testNothingIsSavedBeforeTheEnd()
    {
        $pendant = null;
        $r = Transaction_metier::executer($this->db,
            function () use (&$pendant) {
                $this->passer('a', 'b');
                $this->passer('b', 'c');
                $pendant = $this->enregistrees();
                return 'fait';
            });
        $this->assertSame('fait', $r);
        $this->assertSame(0, $pendant);
        $this->assertSame(2, $this->enregistrees());
    }

    /**
     * Scénario: Une opération interrompue ne laisse aucune écriture
     *   Étant donné une opération qui passe une écriture
     *   Quand elle s'arrête ensuite sur une erreur
     *   Alors l'écriture déjà passée n'est pas conservée
     *   Et les comptes sont inchangés
     *   Et l'opération suivante fonctionne normalement
     */
    public function testInterruptedOperationLeavesNothing()
    {
        $avant = $this->cumuls();
        try {
            Transaction_metier::executer($this->db, function () {
                $this->passer('a', 'b');
                throw new DomainException('arrêt');
            });
            $this->fail('erreur attendue');
        } catch (DomainException $e) {
            $this->assertSame('arrêt', $e->getMessage());
        }
        $this->assertSame(0, $this->enregistrees());
        $this->assertEquals($avant, $this->cumuls());

        Transaction_metier::executer($this->db, function () {
            $this->passer('a', 'b');
        });
        $this->assertSame(1, $this->enregistrees());
    }

    /**
     * Scénario: Une écriture refusée par la base annule toute l'opération
     *   Étant donné une opération qui passe deux écritures
     *   Quand la base refuse la seconde
     *   Alors la première n'est pas conservée
     *   Et les comptes sont inchangés
     */
    public function testRefusedEntryCancelsTheWholeOperation()
    {
        $this->provoquer_panne('ecritures', 'INSERT',
            'NEW.compte2 = ' . $this->comptes['c']);
        $avant = $this->cumuls();
        $annulee = false;
        try {
            Transaction_metier::executer($this->db, function () {
                $this->passer('a', 'b');
                $this->passer('b', 'c');
            });
        } catch (Transaction_annulee $e) {
            $annulee = true;
        }
        $this->assertTrue($annulee);
        $this->assertSame(0, $this->enregistrees());
        $this->assertEquals($avant, $this->cumuls());
    }

    /**
     * Scénario: Une erreur ignorée dans une étape annule quand même le tout
     *   Étant donné une opération qui passe une écriture
     *   Et une étape en erreur, que l'opération choisit d'ignorer
     *   Quand l'opération se termine
     *   Alors rien n'est enregistré
     */
    public function testIgnoredStepFailureStillCancelsEverything()
    {
        $annulee = false;
        try {
            Transaction_metier::executer($this->db, function () {
                $this->passer('a', 'b');
                try {
                    Transaction_metier::executer($this->db, function () {
                        $this->passer('b', 'c');
                        throw new DomainException('étape');
                    });
                } catch (DomainException $e) {
                    // ignorée
                }
            });
        } catch (Transaction_annulee $e) {
            $annulee = true;
        }
        $this->assertTrue($annulee);
        $this->assertSame(0, $this->enregistrees());
    }

    /**
     * Scénario: Une ancienne erreur n'empêche pas une opération d'aboutir
     *   Étant donné une demande à la base qui a échoué auparavant
     *   Quand une opération sans rapport passe une écriture
     *   Alors l'écriture est enregistrée
     */
    public function testEarlierErrorDoesNotAffectTheOperation()
    {
        $this->db->query('SELECT * FROM table_absente_phpunit');
        Transaction_metier::executer($this->db, function () {
            $this->passer('a', 'b');
        });
        $this->assertSame(1, $this->enregistrees());
    }

    /** Initialise le compte a ; renvoie une écriture de 2024 sur ce compte */
    private function preparer_retrospective()
    {
        $initiale = $this->ecriture('a', 'b', array('annee_exercise' => 2025,
            'date_op' => '2025-01-01', 'compte1' => $this->fonds,
            'compte2' => $this->comptes['a']));
        $this->db->insert('ecritures', $initiale);
        get_instance()->session->set_userdata('user', 'phpunit');
        get_instance()->config->set_item('ran_mode_enabled', TRUE);
        return $this->ecriture('b', 'a', array('annee_exercise' => 2024,
            'date_op' => '2024-06-15'));
    }

    /**
     * Scénario: Une saisie rétrospective garde le solde de départ
     *   Étant donné un compte dont le solde de départ a été initialisé
     *   Quand une écriture rétrospective de 2024 est saisie sur ce compte
     *   Alors elle est enregistrée avec une écriture de compensation
     *   Et le solde du compte au début de 2025 est inchangé
     */
    public function testRetrospectiveEntryKeepsOpeningBalance()
    {
        $saisie = $this->preparer_retrospective();
        $modele = get_instance()->ecritures_model;
        $solde = $modele->solde_compte($this->comptes['a'], '2025-01-01');

        $r = $modele->saisir_ecriture_retrospective($saisie);

        $this->assertNotEmpty($r['id_principale']);
        $this->assertCount(1, $r['compensations']);
        $this->assertSame(3, $this->enregistrees());
        $this->assertEquals($solde,
            $modele->solde_compte($this->comptes['a'], '2025-01-01'));
    }

    /**
     * Scénario: Une saisie rétrospective interrompue ne laisse rien
     *   Étant donné un compte dont le solde de départ a été initialisé
     *   Quand une écriture rétrospective de 2024 est saisie sur ce compte
     *   Et que son écriture de compensation ne peut pas être enregistrée
     *   Alors l'écriture rétrospective n'est pas enregistrée non plus
     *   Et les soldes sont inchangés
     */
    public function testInterruptedRetrospectiveEntryLeavesNothing()
    {
        $saisie = $this->preparer_retrospective();
        $this->provoquer_panne('ecritures', 'INSERT', "NEW.num_cheque LIKE"
            . " 'Ecriture: %' AND " . $this->comptes['a']
            . ' IN (NEW.compte1, NEW.compte2)');
        $avant = $this->cumuls();

        $r = get_instance()->ecritures_model
            ->saisir_ecriture_retrospective($saisie);

        $this->assertFalse($r);
        $this->assertSame(1, $this->enregistrees(),
            "seule l'écriture initiale reste");
        $this->assertEquals($avant, $this->cumuls());
    }

    /**
     * Scénario: Un achat dont l'écriture échoue n'est pas enregistré
     *   Étant donné un membre et un produit vendu par le club
     *   Quand le membre achète ce produit
     *   Et que l'écriture de l'achat ne peut pas être enregistrée
     *   Alors l'achat n'est pas enregistré non plus
     *   Et un achat déjà enregistré ne peut être modifié sans son écriture
     */
    public function testPurchaseWithoutItsEntryIsNotSaved()
    {
        $CI = get_instance();
        $CI->load->model('tarifs_model');
        if (!isset($CI->gvv_model)) {
            $CI->gvv_model = $CI->tarifs_model;
        }
        $club = $CI->achats_model->section_id() ?: $this->section;
        $base = $this->base_simulee;
        $base->query("UPDATE comptes SET codec = '411', club = " . (int) $club
            . ", pilote = '{$this->nom}' WHERE id = {$this->comptes['a']}");
        $base->insert('produits', array('reference' => $this->nom,
            'description' => $this->nom, 'club' => $club,
            'compte' => $this->comptes['b']));
        $produit = (int) $base->insert_id();
        $base->insert('tarifs', array('produit_id' => $produit,
            'date' => '2020-01-01', 'prix' => 10));
        $achat = array('date' => date('Y-m-d'), 'produit' => $this->nom,
            'quantite' => 1, 'pilote' => $this->nom, 'club' => $club);
        $achats = function () use ($base) {
            return (int) $base->query('SELECT COUNT(*) AS n FROM achats'
                . " WHERE produit = '{$this->nom}'")->row()->n;
        };
        try {
            $this->assertNotEmpty($CI->achats_model->create($achat));
            $this->assertSame(1, $achats());
            $this->assertSame(1, $this->enregistrees());

            $this->provoquer_panne('ecritures', 'INSERT',
                'NEW.compte1 = ' . $this->comptes['a']);
            $this->assertFalse($CI->achats_model->create($achat));
            $this->assertSame(1, $achats());
            $this->assertSame(1, $this->enregistrees());

            $lire = function () use ($base) {
                return $base->query('SELECT a.id, a.quantite, e.id AS ecriture,'
                    . ' e.montant FROM achats a JOIN ecritures e'
                    . " ON e.achat = a.id WHERE a.produit = '{$this->nom}'")
                    ->result_array();
            };
            $avant = $lire();
            try {
                $CI->achats_model->update('id', array_merge($achat, array(
                    'id' => $avant[0]['id'], 'quantite' => 3,
                    'saisie_par' => 'phpunit')));
                $this->fail('achat modifié');
            } catch (Transaction_annulee $e) {
                $this->assertEquals($avant, $lire());
            }
        } finally {
            $base->query('DELETE FROM ecritures WHERE compte1 = '
                . $this->comptes['a']);
            $base->query("DELETE FROM achats WHERE produit = '{$this->nom}'");
            $base->query("DELETE FROM tarifs WHERE produit_id = $produit");
            $base->query("DELETE FROM produits WHERE id = $produit");
        }
    }
}
