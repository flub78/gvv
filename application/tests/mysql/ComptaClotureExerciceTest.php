<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/ComptaSectionDeTest.php';

/**
 * Clôture, réouverture, dates de gel et historique, sur une section créée par
 * le test.
 *
 * @feature Comptabilité
 */
class ComptaClotureExerciceTest extends TestCase
{
    use ComptaSectionDeTest;

    /**
     * Scénario: Clôturer puis rouvrir un exercice redonne les soldes de départ
     *   Étant donné un exercice terminé avec des charges et des produits
     *   Quand il est clos
     *   Alors les charges et les produits sont à zéro et leur différence est au résultat
     *   Et le résultat précédent est passé aux fonds
     *   Et l'exercice suivant n'est pas touché
     *   Quand il est rouvert
     *   Alors les soldes sont ceux d'avant la clôture
     */
    public function testCloseThenReopen()
    {
        $avant = $this->soldes();
        $ecritures = $this->nombre_ecritures($this->section);
        $id = $this->cloturer();

        $s = $this->soldes();
        $this->assertEquals(0, $s['606']);
        $this->assertEquals(0, $s['706']);
        $this->assertEquals(300, $s['102']);
        $this->assertEquals(500, $s['120']);
        $this->assertEquals(-120, $s['129']);
        $this->assertEquals(-7, $this->soldes($this->annee + 1)['606']);
        $this->assertSame("{$this->annee}-12-31", $this->gel());

        $this->rouvrir($id);
        $this->assertEquals($avant, $this->soldes());
        $this->assertSame($ecritures, $this->nombre_ecritures($this->section));
        $this->assertSame('', $this->gel());
        $this->assertSame(array('reouverture', 'cloture'), array_column(
            $this->modele->historique($this->section), 'action'));
    }

    /**
     * Scénario: Une clôture est refusée tant qu'un préalable manque
     *   Étant donné un exercice à clôturer
     *   Quand il n'est pas terminé, ou déjà clos, ou sans compte de résultat
     *   Ou que le compte de fonds choisi ne convient pas, ou qu'aucune section n'est choisie
     *   Alors la clôture est refusée avec sa raison et rien ne change
     */
    public function testPrerequisites()
    {
        $clore = function ($annee, $fonds, $section = null) {
            return function () use ($annee, $fonds, $section) {
                $this->service->cloturer(
                    $section === null ? $this->section : $section,
                    $annee, $fonds);
            };
        };
        $a = $this->annee;
        $this->assertRefusee('non_termine', $clore($a + 1, $this->c['102']));
        $this->assertRefusee('fonds', $clore($a, $this->c['512']));
        $this->assertRefusee('fonds', $clore($a, 0));
        $this->assertRefusee('section', $clore($a, $this->c['102'], 0));

        $this->db->query('UPDATE comptes SET codec = 110 WHERE id = '
            . $this->c['129']);
        $this->assertRefusee('compte_manquant', $clore($a, $this->c['102']));
        $this->db->query('UPDATE comptes SET codec = 129 WHERE id = '
            . $this->c['129']);

        $this->cloturer();
        $this->assertRefusee('deja_close', $clore($a, $this->c['102']));
    }

    /**
     * Scénario: Un compte masqué est soldé comme les autres
     *   Étant donné un compte de charges masqué dont le solde n'est pas nul
     *   Quand l'exercice est clos
     *   Alors ce compte est à zéro
     */
    public function testHiddenAccountIsClosed()
    {
        $this->db->query('UPDATE comptes SET masked = 1 WHERE id = '
            . $this->c['606']);
        $this->cloturer();
        $this->assertEquals(0, $this->soldes()['606']);
    }

    /**
     * Scénario: Seul le dernier exercice clos se rouvre, avec un motif
     *   Étant donné deux exercices clos
     *   Quand on demande à rouvrir le premier, ou le second sans motif
     *   Ou avec une liste d'écritures qui n'est plus la bonne
     *   Alors la réouverture est refusée et rien ne change
     *   Quand le second est rouvert
     *   Alors la date de gel est celle du premier
     */
    public function testOnlyTheLastYearReopens()
    {
        $premier = $this->cloturer($this->annee - 1);
        $second = $this->cloturer();
        $this->assertRefusee('pas_la_derniere', function () use ($premier) {
            $this->rouvrir($premier);
        });
        $this->assertRefusee('motif', function () use ($second) {
            $this->rouvrir($second, '  ');
        });
        $this->assertRefusee('ecritures_changees',
            function () use ($second) {
                $this->service->rouvrir($this->section, $second, array(),
                    'motif');
            });
        $this->rouvrir($second);
        $this->assertSame(($this->annee - 1) . '-12-31', $this->gel());
    }

    /**
     * Scénario: Une ancienne clôture peut être rouverte
     *   Étant donné une clôture antérieure dont les écritures ne sont reconnaissables que par leur libellé
     *   Et dont une écriture a été pointée
     *   Quand elle est rouverte
     *   Alors ces écritures, et elles seules, sont supprimées
     */
    public function testOldClosingIsRecognised()
    {
        $a = $this->annee;
        $avant = $this->ecritures_de($this->section);
        $this->ecrire("$a-12-31", $this->c['706'], $this->c['120'], 500,
            array('num_cheque' => "Clôture exercice $a", 'gel' => 1));
        $this->ecrire("$a-12-31", $this->c['129'], $this->c['606'], 120,
            array('num_cheque' => "Clôture exercice $a"));
        $this->rouvrir($this->geler($this->section, "$a-12-31"));
        $this->assertEquals($avant, $this->ecritures_de($this->section));
    }

    public function pannes_cloture()
    {
        return array('nouvelle clôture' => array('clotures', 'INSERT',
                'NEW.section = %d'),
            'première écriture' => array('ecritures', 'INSERT',
                'NEW.club = %d'),
            'dernière écriture' => array('ecritures', 'INSERT',
                "NEW.club = %d AND NEW.montant = 500"),
            'cumuls' => array('comptes', 'UPDATE', 'NEW.club = %d'),
            'date de gel' => array('clotures', 'UPDATE',
                'NEW.section = %d'),
            'photographie' => array('clotures_soldes', 'INSERT',
                'NEW.cloture_id IN (SELECT id FROM clotures'
                . ' WHERE section = %d)'),
            'historique' => array('clotures_historique', 'INSERT',
                'NEW.section = %d'));
    }

    /**
     * Scénario: Une panne pendant la clôture ne laisse rien à moitié fait
     *   Étant donné un exercice à clôturer
     *   Quand une panne survient à une étape de la clôture
     *   Alors la comptabilité est dans son état initial
     *   Et, la panne réparée, la clôture aboutit
     *
     * @dataProvider pannes_cloture
     */
    public function testFailureDuringClosing($table, $moment, $condition)
    {
        $avant = $this->etat();
        $this->provoquer_panne($table, $moment,
            sprintf($condition, $this->section));
        try {
            $this->cloturer();
            $this->fail('clôture faite');
        } catch (Transaction_annulee $e) {
            $this->assertEquals($avant, $this->etat());
        }
        $this->supprimer_pannes();
        $this->assertGreaterThan(0, $this->cloturer());
    }

    public function pannes_reouverture()
    {
        return array('retrait' => array('clotures', 'UPDATE',
                'NEW.section = %d'),
            'suppression' => array('ecritures', 'DELETE',
                'OLD.club = %d AND OLD.montant = 500'),
            'cumuls' => array('comptes', 'UPDATE', 'NEW.club = %d'),
            'historique' => array('clotures_historique', 'INSERT',
                'NEW.section = %d'));
    }

    /**
     * Scénario: Une panne pendant la réouverture ne laisse rien à moitié fait
     *   Étant donné un exercice clos
     *   Quand une panne survient à une étape de sa réouverture
     *   Alors il reste clos, avec toutes ses écritures
     *
     * @dataProvider pannes_reouverture
     */
    public function testFailureDuringReopening($table, $moment, $condition)
    {
        $id = $this->cloturer();
        $avant = $this->etat();
        $this->provoquer_panne($table, $moment,
            sprintf($condition, $this->section));
        try {
            $this->rouvrir($id);
            $this->fail('réouverture faite');
        } catch (RuntimeException $e) {
            $this->assertEquals($avant, $this->etat());
        }
    }

    /**
     * Scénario: Une date de gel se change avec un motif, sans toucher aux clôtures
     *   Étant donné une section sans date de gel
     *   Quand l'administrateur ajoute une date de gel, la déplace, puis la supprime
     *   Alors chaque opération demande un motif et figure dans l'historique
     *   Mais une date antérieure à celle en vigueur est refusée
     *   Et la date de gel d'une clôture ne se change que par la réouverture
     */
    public function testFreezeDates()
    {
        $a = $this->annee;
        $s = $this->section;
        $ajouter = function ($date, $motif = 'inventaire') use ($s) {
            return $this->service->ajouter_gel($s, $date, 'gel', $motif);
        };
        $this->assertRefusee('motif', function () use ($ajouter) {
            $ajouter('01/03/2020', '');
        });
        $this->assertRefusee('date', function () use ($ajouter) {
            $ajouter('31/02/2020');
        });
        $id = $ajouter("31/03/$a");
        $this->assertSame("$a-03-31", $this->gel());
        $this->assertRefusee('date_anterieure', function () use ($ajouter, $a) {
            $ajouter("01/02/$a");
        });
        $id = $this->service->changer_gel($s, $id, "28/02/$a", 'gel', 'recul');
        $this->assertSame("$a-02-28", $this->gel());
        $this->assertNotEmpty($this->modele->photographie($id));
        $this->service->supprimer_gel($s, $id, 'fini');
        $this->assertSame('', $this->gel());
        $this->assertSame(array('fini', 'recul', 'inventaire'), array_column(
            $this->modele->historique($s), 'motif'));

        $cloture = $this->cloturer();
        $this->assertRefusee('avec_ecritures',
            function () use ($s, $cloture) {
                $this->service->supprimer_gel($s, $cloture, 'motif');
            });
        $this->assertRefusee('avec_ecritures',
            function () use ($s, $cloture, $a) {
                $this->service->changer_gel($s, $cloture, "30/11/$a", '', 'm');
            });
    }

    /**
     * Scénario: La clôture montre ce qui a changé depuis la précédente
     *   Étant donné un exercice clos puis rouvert
     *   Et une dépense de 30 ajoutée à cet exercice
     *   Quand il est clos de nouveau
     *   Alors les comptes changés sont indiqués, avec l'ancien et le nouveau solde
     */
    public function testChangesSincePreviousClosing()
    {
        $this->rouvrir($this->cloturer());
        $this->ecrire("{$this->annee}-07-01", $this->c['606'],
            $this->c['512'], 30);
        $id = $this->cloturer();
        $r = array();
        foreach ($this->modele->changements_depuis_reouverture(
            $this->modele->get_by_id('id', $id)) as $e) {
            $r[$e['codec']] = array($e['credit_avant'] - $e['debit_avant'],
                $e['credit_apres'] - $e['debit_apres']);
        }
        $this->assertEquals(array(-120, -150), $r['129']);
        $this->assertEquals(array(-180, -150), $r['512']);
        $this->assertArrayNotHasKey('706', $r);
    }

    // Écrans

    /** Trésorier qui a aussi le rôle de super-trésorier */
    private function super_tresorier()
    {
        $cookie = $this->connecter_role('tresorier', $this->section);
        $this->attribuer(end($this->ids), $this->db->where('nom',
            'super-tresorier')->get('types_roles')->row()->id, null,
            $this->section);
        return $cookie;
    }

    /** Deux requêtes envoyées en même temps ; renvoie les deux statuts */
    private function ensemble(array $demandes, $pendant = null)
    {
        $multi = curl_multi_init();
        $envois = array();
        foreach ($demandes as $d) {
            list($page, $champs, $cookie) = $d;
            $c = curl_init($this->url($page));
            curl_setopt_array($c, array(CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => http_build_query($champs),
                CURLOPT_HTTPHEADER => array_filter(explode("\r\n",
                    gvv_test_csrf_headers($cookie)))));
            curl_multi_add_handle($multi, $c);
            $envois[] = $c;
        }
        $debut = microtime(true);
        do {
            curl_multi_exec($multi, $actifs);
            if ($pendant && microtime(true) - $debut > 1) {
                $pendant();
                $pendant = null;
            }
            usleep(20000);
        } while ($actifs);
        return array_map('curl_multi_getcontent', $envois);
    }

    /**
     * Scénario: Deux demandes de clôture ne font qu'une clôture
     *   Étant donné un super-trésorier qui a ouvert la page de clôture
     *   Quand il l'envoie deux fois en même temps
     *   Alors l'exercice est clos une seule fois
     */
    public function testDoubleSubmission()
    {
        $envoi = array('comptes/cloture/' . VALIDATION, array('annee' => $this->annee,
            'capital' => $this->c['102']));
        $this->ensemble(array(
            array_merge($envoi, array($this->super_tresorier())),
            array_merge($envoi, array($this->super_tresorier()))));
        $this->assertCount(1, $this->modele->en_vigueur($this->section));
        $this->assertSame(4 + 3, $this->nombre_ecritures($this->section));
    }

    /**
     * Scénario: Une écriture saisie pendant une clôture ne s'y glisse pas
     *   Étant donné une clôture en cours
     *   Quand un trésorier enregistre une écriture dans cet exercice
     *   Alors sa saisie attend la fin de la clôture, puis est refusée
     */
    public function testEntryDuringClosing()
    {
        $cookie = $this->connecter_role('tresorier', $this->section);
        $base = gvv_test_app_db_config();
        $autre = new mysqli($base['hostname'], $base['username'],
            $base['password'], $base['database']);
        $autre->begin_transaction();
        $autre->query("SELECT id FROM sections WHERE id = {$this->section}"
            . ' FOR UPDATE');
        $avant = $this->nombre_ecritures($this->section);
        $jour = "{$this->annee}-08-01";
        $reponses = $this->ensemble(array(array('compta/formValidation/1',
            array('id' => 0, 'date_op' => "01/08/{$this->annee}",
                'date_creation' => date('d/m/Y'), 'compte1' => $this->c['606'],
                'compte2' => $this->c['512'], 'montant' => '10',
                'description' => $this->prefixe, 'num_cheque' => '',
                'annee_exercise' => $this->annee, 'saisie_par' => 'phpunit',
                'categorie' => 0,
                'button' => 'Créer'), $cookie)),
            function () use ($autre) {
                $autre->query('INSERT INTO clotures (section, date,'
                    . " description) VALUES ({$this->section},"
                    . " '{$this->annee}-12-31', '{$this->prefixe}')");
                $autre->commit();
            });
        $autre->close();
        $this->assertStringContainsString(
            "date de gel : 31/12/{$this->annee}", $this->texte($reponses[0]));
        $this->assertSame($avant, $this->nombre_ecritures($this->section));
    }

    /**
     * Scénario: Le super-trésorier clôture, l'administrateur rouvre
     *   Étant donné un exercice terminé
     *   Quand un trésorier demande la clôture ou la réouverture
     *   Alors elle lui est refusée
     *   Quand le super-trésorier ouvre la page de clôture
     *   Alors l'exercice terminé lui est proposé
     *   Et, après confirmation, il est clos et figure dans l'historique
     *   Quand l'administrateur le rouvre sans motif
     *   Alors le motif lui est demandé
     *   Mais avec un motif il est rouvert
     */
    public function testScreens()
    {
        $a = $this->annee;
        $cloture = array('annee' => $a, 'capital' => $this->c['102']);
        $tresorier = $this->connecter_role('tresorier', $this->section);
        $this->poster('comptes/cloture/' . VALIDATION, $cloture, $tresorier);
        $this->assertSame('', $this->gel());

        $super = $this->super_tresorier();
        $page = $this->texte($this->ouvrir('comptes/cloture', $super)['body']);
        $this->assertStringContainsString("Clôturer l'exercice $a", $page);
        $this->assertStringNotContainsString('Clôture impossible', $page);
        $r = $this->poster('comptes/cloture/' . VALIDATION, $cloture, $super);
        $this->assertSame(302, $r['status']);
        $this->assertSame("$a-12-31", $this->gel());
        $this->assertStringContainsString('Clôture impossible', $this->texte(
            $this->poster('comptes/cloture/' . VALIDATION, $cloture, $super)['body']));
        $page = $this->texte($this->ouvrir('comptes/historique_clotures',
            $tresorier)['body']);
        $this->assertStringContainsString($this->prefixe, $page);
        $this->assertStringContainsString("31/12/$a", $page);

        $id = $this->modele->derniere($this->section)['id'];
        $this->assertSame(200, $this->ouvrir("comptes/photographie_cloture/$id",
            $tresorier)['status']);
        $ids = implode(',', array_column($this->service->ecritures(
            $this->modele->get_by_id('id', $id)), 'id'));
        $envoi = array('cloture_id' => $id, 'ecritures' => $ids,
            'motif' => 'oubli');
        $this->poster('comptes/decloture', $envoi, $super);
        $this->assertSame("$a-12-31", $this->gel());

        $admin = $this->connecter_role('club-admin', $this->section);
        $this->assertStringContainsString($this->prefixe, $this->texte(
            $this->ouvrir('comptes/decloture', $admin)['body']));
        $r = $this->poster('comptes/decloture',
            array('motif' => '') + $envoi, $admin);
        $this->assertStringContainsString('Indiquez le motif', $r['body']);
        $this->assertSame(302, $this->poster('comptes/decloture', $envoi,
            $admin)['status']);
        $this->assertSame('', $this->gel());
        $this->assertStringContainsString('oubli', $this->ouvrir(
            'comptes/historique_clotures', $tresorier)['body']);
    }

    /**
     * Scénario: L'administrateur gère les dates de gel à l'écran
     *   Étant donné une section sans date de gel
     *   Quand l'administrateur en ajoute une, la modifie puis la supprime
     *   Alors la section suit chacun de ces changements
     *   Et le motif lui est demandé avant la suppression
     *   Mais un trésorier n'y a pas accès
     */
    public function testFreezeDateScreens()
    {
        $a = $this->annee;
        $champs = array('enregistrer' => 1, 'date' => "31/01/$a",
            'description' => $this->prefixe, 'motif' => 'inventaire');
        $this->poster('dates_gel/create', $champs,
            $this->connecter_role('tresorier', $this->section));
        $this->assertSame('', $this->gel());

        $admin = $this->connecter_role('club-admin', $this->section);
        $this->assertSame(200,
            $this->ouvrir('dates_gel/create', $admin)['status']);
        $this->assertSame(302,
            $this->poster('dates_gel/create', $champs, $admin)['status']);
        $this->assertSame("$a-01-31", $this->gel());
        $this->assertStringContainsString("31/01/$a",
            $this->ouvrir('dates_gel/page', $admin)['body']);

        $id = $this->modele->derniere($this->section)['id'];
        $this->poster("dates_gel/edit/$id",
            array('date' => "28/02/$a") + $champs, $admin);
        $this->assertSame("$a-02-28", $this->gel());
        $id = $this->modele->derniere($this->section)['id'];
        $page = $this->ouvrir("dates_gel/delete/$id", $admin);
        $this->assertSame(200, $page['status']);
        $this->assertStringContainsString('name="motif"', $page['body']);
        $this->assertSame("$a-02-28", $this->gel());
        $this->poster("dates_gel/delete/$id", $champs, $admin);
        $this->assertSame('', $this->gel());
    }

    /**
     * Scénario: On ne clôture pas un exercice avant le précédent
     *   Étant donné une section dont l'avant-dernier exercice est encore ouvert
     *   Quand on demande à clôturer le dernier exercice terminé
     *   Alors c'est refusé et rien ne change
     *   Et l'exercice encore ouvert est proposé à sa place
     *   Mais une fois celui-ci clos, le suivant peut l'être
     */
    public function testYearsAreClosedInOrder()
    {
        $a = $this->annee;
        $this->geler($this->section, ($a - 2) . '-12-31');
        $this->assertRefusee('precedent_ouvert', function () {
            $this->cloturer();
        });
        $page = $this->texte($this->ouvrir('comptes/cloture',
            $this->super_tresorier())['body']);
        $this->assertStringContainsString("Clôturer l'exercice " . ($a - 1),
            $page);
        $this->cloturer($a - 1);
        $this->cloturer();
        $this->assertSame("$a-12-31", $this->gel());
    }

    /**
     * Scénario: La réouverture ne supprime que les écritures de la clôture
     *   Étant donné une écriture saisie à la main avec la référence d'une clôture
     *   Et l'exercice clos ensuite
     *   Quand l'exercice est rouvert
     *   Alors l'écriture saisie à la main est conservée
     */
    public function testReopeningKeepsManualEntryWithClosingReference()
    {
        $a = $this->annee;
        $id = $this->ecrire("$a-12-31", $this->c['512'], $this->c['411'], 9,
            array('num_cheque' => "Clôture exercice $a"));
        $this->rouvrir($this->cloturer());
        $this->assertContains((string) $id, array_map('strval',
            array_column($this->ecritures_de($this->section), 'id')));
    }
}
