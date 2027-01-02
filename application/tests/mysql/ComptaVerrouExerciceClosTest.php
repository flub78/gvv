<?php

use PHPUnit\Framework\TestCase;

require_once APPPATH . 'libraries/Mot_de_passe.php';
require_once APPPATH . 'libraries/Renouvellement_mot_de_passe.php';
require_once __DIR__ . '/ComptesDeTest.php';
require_once __DIR__ . '/PanneSql.php';
require_once __DIR__ . '/SectionDeTest.php';

/**
 * Aucune opération ne change les soldes d'un exercice clos. Le test crée ses
 * sections, leurs comptes et leurs écritures, et les supprime.
 *
 * @feature Comptabilité
 */
class ComptaVerrouExerciceClosTest extends TestCase
{
    use ComptesDeTest {
        setUp as private preparer_comptes;
        tearDown as private supprimer_comptes;
    }
    use PanneSql;
    use SectionDeTest;

    const GEL = '2025-12-31';

    private $section;
    private $a;
    private $b;
    private $modele;

    protected function setUp(): void
    {
        $this->preparer_comptes();
        $this->db = $this->vraie_base();
        $CI = get_instance();
        foreach (array('sections_model', 'comptes_model', 'clotures_model',
            'ecritures_model', 'plan_comptable_model') as $modele) {
            $CI->load->model($modele);
        }
        $this->modele = $CI->ecritures_model;
        $this->section = $this->creer_section();
        $this->a = $this->creer_compte_section($this->section, '411');
        $this->b = $this->creer_compte_section($this->section, '706');
        $this->geler($this->section, self::GEL);
    }

    protected function tearDown(): void
    {
        get_instance()->config->set_item('ran_mode_enabled', FALSE);
        $this->reparer();
        $this->db = get_instance()->db;
        $this->supprimer_sections();
        $this->supprimer_comptes();
    }

    private function nouvelle($date, array $champs = array())
    {
        return array_merge(array('annee_exercise' => substr($date, 0, 4),
            'date_creation' => date('Y-m-d'), 'date_op' => $date,
            'compte1' => $this->a, 'compte2' => $this->b, 'montant' => 10,
            'description' => $this->prefixe, 'saisie_par' => 'phpunit',
            'gel' => 0, 'club' => $this->section), $champs);
    }

    private function lue($id)
    {
        return $this->db->where('id', $id)->get('ecritures')->row_array();
    }

    /** L'opération est refusée et laisse écritures et cumuls inchangés */
    private function assertClos(callable $operation, $message = '')
    {
        $etat = function () {
            $r = array();
            foreach ($this->sections as $s) {
                $r[] = $this->ecritures_de($s);
                $r[] = $this->db->query('SELECT id, codec, club, debit,'
                    . " credit FROM comptes WHERE club = $s ORDER BY id")
                    ->result_array();
            }
            return $r;
        };
        $avant = $etat();
        try {
            $operation();
            $refuse = false;
        } catch (Exercice_clos $e) {
            $refuse = true;
            $this->assertSame(self::GEL, $e->date_gel);
        }
        $this->assertTrue($refuse, $message);
        $this->assertEquals($avant, $etat(), $message);
    }

    /**
     * Scénario: Une écriture ne peut pas être ajoutée dans un exercice clos
     *   Étant donné un exercice clos jusqu'à une date
     *   Quand on enregistre une écriture la veille ou le jour de cette date
     *   Alors elle est refusée
     *   Mais une écriture du lendemain est acceptée
     */
    public function testCreation()
    {
        foreach (array('2025-12-30', self::GEL, '20251231',
            '2025-12-31 10:00:00') as $date) {
            $this->assertClos(function () use ($date) {
                $this->modele->create_ecriture($this->nouvelle($date));
            }, $date);
        }
        $this->assertNotEmpty($this->modele->create_ecriture(
            $this->nouvelle('2026-01-01')));
    }

    /**
     * Scénario: Une écriture ne sort pas d'un exercice clos et n'y entre pas
     *   Étant donné une écriture close et une écriture de l'exercice ouvert
     *   Quand on change le montant ou la date de la première
     *   Ou qu'on déplace la seconde dans l'exercice clos
     *   Alors la modification est refusée
     *   Mais la seconde peut changer de montant
     */
    public function testModification()
    {
        $close = $this->ecrire(self::GEL, $this->a, $this->b, 10);
        $ouverte = $this->ecrire('2026-01-01', $this->a, $this->b, 10);
        $modifier = function ($id, $champs) {
            return function () use ($id, $champs) {
                $this->modele->update_ecriture(
                    array_merge($this->lue($id), $champs));
            };
        };
        $this->assertClos($modifier($close, array('montant' => 11)));
        $this->assertClos($modifier($close, array('date_op' => '2026-02-01')));
        $this->assertClos($modifier($ouverte, array('date_op' => self::GEL)));
        call_user_func($modifier($ouverte, array('montant' => 11)));
        $this->assertEquals(11, $this->lue($ouverte)['montant']);
    }

    /**
     * Scénario: La suppression dépend de la section de l'écriture
     *   Étant donné une section close et une autre qui ne l'est pas
     *   Et l'utilisateur travaille dans la section qui n'est pas close
     *   Quand il supprime une écriture close de la première
     *   Alors la suppression est refusée
     *   Mais une écriture de la même date dans la seconde est supprimée
     */
    public function testDeletionUsesTheSectionOfTheEntry()
    {
        $autre = $this->creer_section('b');
        $c = $this->creer_compte_section($autre, '411');
        $d = $this->creer_compte_section($autre, '706');
        $close = $this->ecrire(self::GEL, $this->a, $this->b, 10);
        $libre = $this->ecrire(self::GEL, $c, $d, 10);

        $this->assertClos(function () use ($close) {
            $this->modele->delete_ecriture($close);
        });
        $this->assertClos(function () use ($close) {
            $this->modele->delete(array('id' => $close));
        });
        $this->assertTrue($this->modele->delete_ecriture($libre));
        $this->assertEmpty($this->lue($libre));
    }

    /**
     * Scénario: Une écriture sans section ne contourne pas la clôture
     *   Étant donné deux comptes d'une section dont l'exercice est clos
     *   Quand on enregistre dans cet exercice une écriture entre ces comptes, sans préciser la section
     *   Alors elle est refusée
     */
    public function testSectionOfTheAccountsCounts()
    {
        $donnees = $this->nouvelle(self::GEL);
        unset($donnees['club']);
        $this->assertClos(function () use ($donnees) {
            $this->modele->create_ecriture($donnees);
        });
    }

    /**
     * Scénario: Une suppression groupée est faite en entier ou pas du tout
     *   Étant donné une écriture close et deux écritures de l'exercice ouvert
     *   Quand on supprime les trois ensemble
     *   Alors aucune n'est supprimée et l'écriture refusée est désignée
     *   Mais les deux écritures ouvertes peuvent être supprimées ensemble
     */
    public function testGroupedDeletion()
    {
        $close = $this->ecrire(self::GEL, $this->a, $this->b, 10);
        $o1 = $this->ecrire('2026-01-01', $this->a, $this->b, 10);
        $o2 = $this->ecrire('2026-01-02', $this->a, $this->b, 10);
        try {
            $this->modele->supprimer_ecritures(array($o1, $close, $o2));
            $this->fail('suppression acceptée');
        } catch (Ecritures_refusees $e) {
            $this->assertSame(array($close), array_keys($e->refus));
        }
        $this->assertSame(3, $this->nombre_ecritures($this->section));

        $this->modele->supprimer_ecritures(array($o1, $o2));
        $this->assertSame(1, $this->nombre_ecritures($this->section));
    }

    /**
     * Scénario: Le pointage reste possible dans un exercice clos
     *   Étant donné une écriture close
     *   Quand le trésorier la pointe
     *   Alors elle est pointée
     *   Et rien d'autre ne change
     */
    public function testCheckingAnEntryIsStillPossible()
    {
        $id = $this->ecrire(self::GEL, $this->a, $this->b, 10);
        $avant = $this->lue($id);
        $this->modele->switch_line($id, 1);
        $this->assertEquals(array_merge($avant, array('gel' => 1)),
            $this->lue($id));
    }

    /**
     * Scénario: Le code et la section d'un compte ayant des écritures closes sont figés
     *   Étant donné un compte qui a une écriture close
     *   Quand on change son code comptable ou sa section
     *   Alors le changement est refusé
     *   Mais son nom peut changer
     *   Et un compte sans écriture close peut changer de code
     */
    public function testAccountCodeIsFrozen()
    {
        $this->ecrire(self::GEL, $this->a, $this->b, 10);
        $comptes = get_instance()->comptes_model;
        $avant = $this->db->where('id', $this->a)->get('comptes')->row_array();
        foreach (array(array('codec' => '467'), array('club' => 0))
            as $champs) {
            try {
                $comptes->update('id', $champs + array('id' => $this->a));
                $this->fail(key($champs) . ' modifié');
            } catch (Exception $e) {
                $this->assertNotInstanceOf(
                    PHPUnit\Framework\AssertionFailedError::class, $e);
            }
        }
        $comptes->update('id', array('id' => $this->a, 'codec' => '411',
            'nom' => $this->prefixe . 'x'));
        $apres = $this->db->where('id', $this->a)->get('comptes')->row_array();
        $this->assertSame($avant['codec'], $apres['codec']);
        $this->assertSame($avant['club'], $apres['club']);
        $this->assertSame($this->prefixe . 'x', $apres['nom']);

        $neuf = $this->creer_compte_section($this->section, '411');
        $comptes->update('id', array('id' => $neuf, 'codec' => '467'));
        $this->assertSame('467', $this->db->where('id', $neuf)
            ->get('comptes')->row()->codec);
    }

    /**
     * Scénario: Le mode rétrospectif ne lève le verrou que pour ses saisies de 2024
     *   Étant donné le mode de saisie rétrospective activé
     *   Et des exercices 2024 et 2025 clos
     *   Quand on saisit une écriture rétrospective de 2024
     *   Alors elle est acceptée
     *   Mais une saisie ordinaire de 2024 ou de 2025 est refusée
     */
    public function testRetrospectiveModeIsLimited()
    {
        $config = get_instance()->config;
        $retro = function () {
            return $this->modele->saisir_ecriture_retrospective(
                $this->nouvelle('2024-06-01'));
        };
        $config->set_item('ran_mode_enabled', FALSE);
        $this->assertFalse($retro(), 'mode désactivé');
        $this->assertSame(0, $this->nombre_ecritures($this->section));

        $config->set_item('ran_mode_enabled', TRUE);
        $this->assertNotEmpty($retro()['id_principale']);
        foreach (array('2024-06-01', '2025-06-01') as $date) {
            $this->assertClos(function () use ($date) {
                $this->modele->create_ecriture($this->nouvelle($date));
            }, $date);
        }
        $this->assertFalse($this->modele->saisir_ecriture_retrospective(
            $this->nouvelle('2025-06-01')));
    }

    /**
     * Scénario: Une fusion de comptes reste possible dans un exercice clos
     *   Étant donné deux comptes de même code dans la même section
     *   Et des écritures closes sur le premier
     *   Quand le premier est fusionné dans le second
     *   Alors ses écritures passent sur le second
     *   Mais une fusion entre deux codes différents est refusée
     */
    public function testAccountsOfTheSameCodeCanBeMerged()
    {
        $cible = $this->creer_compte_section($this->section, '411');
        $id = $this->ecrire(self::GEL, $this->a, $this->b, 10);
        $this->assertSame(1, $this->modele->deplacer_compte($this->a, $cible));
        $this->assertEquals($cible, $this->lue($id)['compte1']);

        $this->expectException(InvalidArgumentException::class);
        $this->modele->deplacer_compte($cible, $this->b);
    }

    // Écrans

    private function poster($page, array $champs, $cookie)
    {
        return GvvTestHttp::post($this->url($page), $champs, $cookie);
    }

    private function texte($html)
    {
        return html_entity_decode($html, ENT_QUOTES);
    }

    /**
     * Scénario: Le trésorier est informé du refus de sa saisie
     *   Étant donné un exercice clos
     *   Quand le trésorier y saisit une écriture
     *   Alors la date de gel lui est indiquée
     *   Et l'écriture n'est pas enregistrée
     *   Mais une écriture du lendemain est enregistrée
     */
    public function testRefusalIsShownWhenCreating()
    {
        $cookie = $this->connecter_role('tresorier', $this->section);
        $saisir = function ($date) use ($cookie) {
            return $this->poster('compta/formValidation/1', array(
                'id' => 0, 'date_op' => $date, 'categorie' => 0,
                'date_creation' => date('d/m/Y'), 'compte1' => $this->a,
                'compte2' => $this->b, 'montant' => '10',
                'description' => $this->prefixe, 'num_cheque' => '',
                'annee_exercise' => 2025, 'saisie_par' => 'phpunit',
                'button' => 'Créer'), $cookie);
        };
        $r = $saisir('31/12/2025');
        $this->assertSame(200, $r['status']);
        $this->assertStringContainsString('31/12/2025', $r['body']);
        $this->assertStringContainsString('gale au 31/12/2025',
            $this->texte($r['body']));
        $this->assertSame(0, $this->nombre_ecritures($this->section));

        $saisir('01/01/2026');
        $this->assertSame(1, $this->nombre_ecritures($this->section));
    }

    /**
     * Scénario: Le trésorier est informé du refus d'une suppression
     *   Étant donné une écriture close et une écriture ouverte
     *   Quand le trésorier supprime l'écriture close
     *   Alors la section et la date de gel lui sont indiquées
     *   Et il peut l'annuler par une écriture inverse
     *   Et l'écriture est conservée
     *   Mais il peut supprimer l'écriture ouverte
     */
    public function testRefusalIsShownWhenDeleting()
    {
        $close = $this->ecrire(self::GEL, $this->a, $this->b, 10);
        $ouverte = $this->ecrire(date('Y-m-d'), $this->a, $this->b, 10);
        $cookie = $this->connecter_role('tresorier', $this->section);
        $r = $this->poster("compta/delete/$close", array(), $cookie);
        $this->assertSame(302, $r['status']);
        $page = $this->texte($this->ouvrir("compta/annuler/$close",
            $cookie)['body']);
        $this->assertStringContainsString("compta/annuler/$close",
            $r['location']);
        $this->assertStringContainsString("la section {$this->prefixe} (date"
            . ' de gel : 31/12/2025)', $page);
        $this->assertStringContainsString("Passer l'écriture inverse", $page);
        $this->assertNotEmpty($this->lue($close));

        $this->poster("compta/delete/$ouverte", array(), $cookie);
        $this->assertEmpty($this->lue($ouverte));
    }

    private function importer(array $dates, $cookie)
    {
        $entrees = array();
        foreach ($dates as $date) {
            $entrees[] = array('annee_exercise' => substr($date, 0, 4),
                'date_op' => $date, 'montant' => 10,
                'description' => $this->prefixe,
                'compte1_id' => $this->a, 'compte1_codec' => '411',
                'compte1_nom' => $this->prefixe . '411',
                'compte2_id' => $this->b, 'compte2_codec' => '706',
                'compte2_nom' => $this->prefixe . '706');
        }
        return $this->poster('compta/import_ecritures', array(
            'import_source' => 'text', 'json_text' => json_encode(
                array('version' => '2.0', 'entries' => $entrees))), $cookie);
    }

    /**
     * Scénario: L'import signale les écritures closes avant d'enregistrer
     *   Étant donné un fichier avec une écriture close et une écriture ouverte
     *   Quand le trésorier demande à l'importer
     *   Alors la première est signalée et ne peut pas être sélectionnée
     *   Et, si elle est envoyée malgré tout, rien n'est importé
     *   Mais la seconde peut être importée seule
     */
    public function testImport()
    {
        $cookie = $this->connecter_role('super-tresorier', $this->section);
        $dates = array(self::GEL, '2026-01-01');
        $r = $this->importer($dates, $cookie);
        $this->assertStringContainsString('date de gel : 31/12/2025',
            $this->texte($r['body']));
        $this->assertSame(1, preg_match_all(
            '/name="selected_indices\[\]"\s+value="(\d+)"/', $r['body'], $m));
        $this->assertSame(array('1'), $m[1]);

        $this->poster('compta/confirm_import',
            array('selected_indices' => array(0, 1)), $cookie);
        $this->assertSame(0, $this->nombre_ecritures($this->section));

        $this->poster('compta/confirm_import',
            array('selected_indices' => array(1)), $cookie);
        $this->assertSame(array('2026-01-01'), array_column(
            $this->ecritures_de($this->section), 'date_op'));
    }

    /**
     * Scénario: Le formulaire d'un compte explique pourquoi son code est figé
     *   Étant donné un compte qui a une écriture close
     *   Quand le trésorier ouvre sa fiche
     *   Alors la raison du blocage est affichée
     *   Et il peut changer son nom
     */
    public function testAccountFormExplainsTheLock()
    {
        $this->ecrire(self::GEL, $this->a, $this->b, 10);
        $cookie = $this->connecter_role('tresorier', $this->section);
        $motif = 'dans un exercice clos';
        $r = $this->ouvrir("comptes/edit/{$this->b}", $cookie);
        $this->assertStringContainsString($motif, $r['body']);
        $neuf = $this->creer_compte_section($this->section, '706');
        $this->assertStringNotContainsString($motif,
            $this->ouvrir("comptes/edit/$neuf", $cookie)['body']);

        $envoi = function ($codec) use ($cookie) {
            return $this->poster('comptes/formValidation/2', array(
                'id' => $this->b, 'original_id' => $this->b, 'actif' => 1,
                'nom' => $this->prefixe . 'n', 'codec' => $codec,
                'desc' => '', 'debit' => 0, 'credit' => 0, 'pilote' => '',
                'masked' => 0, 'saisie_par' => 'phpunit',
                'button' => 'Valider'), $cookie);
        };
        $r = $envoi('707');
        $this->assertStringContainsString($motif, $r['body']);
        $r = $envoi('706');
        $this->assertSame(302, $r['status'], strip_tags($r['body']));
        $compte = $this->db->where('id', $this->b)->get('comptes')->row();
        $this->assertSame($this->prefixe . 'n', $compte->nom);
        $this->assertSame('706', $compte->codec);
    }
}
