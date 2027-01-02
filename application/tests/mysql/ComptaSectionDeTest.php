<?php

require_once APPPATH . 'libraries/Mot_de_passe.php';
require_once APPPATH . 'libraries/Renouvellement_mot_de_passe.php';
require_once APPPATH . 'libraries/Cloture_exercice.php';
require_once APPPATH . 'libraries/Controle_clotures.php';
require_once __DIR__ . '/ComptesDeTest.php';
require_once __DIR__ . '/PanneSql.php';
require_once __DIR__ . '/SectionDeTest.php';

/**
 * Comptabilité d'une section créée par le test : plan comptable réduit,
 * deux exercices d'écritures, et accès par le vrai pilote de la base.
 */
trait ComptaSectionDeTest
{
    use ComptesDeTest {
        setUp as private preparer_comptes;
        tearDown as private supprimer_comptes;
    }
    use PanneSql;
    use SectionDeTest;

    /** Dernier exercice terminé */
    protected $annee;
    protected $section;
    /** code comptable => compte */
    protected $c = array();
    /** @var Cloture_exercice */
    protected $service;
    protected $modele;

    protected function setUp(): void
    {
        $this->preparer_comptes();
        $this->db = $this->vraie_base();
        $CI = get_instance();
        foreach (array('sections_model', 'comptes_model', 'ecritures_model',
            'clotures_model') as $modele) {
            $CI->load->model($modele);
        }
        $CI->controle_clotures = new Controle_clotures();
        $this->service = new Cloture_exercice();
        $this->modele = $CI->clotures_model;
        $this->annee = (int) date('Y') - 1;

        $this->section = $this->creer_section();
        foreach (array('102', '120', '129', '411', '512', '606', '706')
            as $code) {
            $this->c[$code] = $this->creer_compte_section(
                $this->section, $code);
        }
        // Exercice précédent : 300 de résultat déjà au compte 120
        $a = $this->annee;
        $this->ecrire(($a - 1) . '-06-01', $this->c['512'],
            $this->c['120'], 300);
        $this->ecrire("$a-05-01", $this->c['411'], $this->c['706'], 500);
        $this->ecrire("$a-12-31", $this->c['606'], $this->c['512'], 120);
        $this->ecrire(($a + 1) . '-01-01', $this->c['606'],
            $this->c['512'], 7);
    }

    protected function tearDown(): void
    {
        get_instance()->config->set_item('ran_mode_enabled', FALSE);
        $this->reparer();
        $this->db = get_instance()->db;
        $this->supprimer_sections();
        $this->supprimer_comptes();
    }

    /** code => solde créditeur à la fin d'un exercice */
    protected function soldes($annee = null)
    {
        $r = array();
        foreach ($this->modele->soldes($this->section,
            ($annee ?: $this->annee) . '-12-31') as $s) {
            $r[$s['codec']] = round($s['credit'] - $s['debit'], 2);
        }
        return $r;
    }

    /** Tout ce qu'une opération annulée doit laisser intact */
    protected function etat()
    {
        $s = (int) $this->section;
        return array($this->ecritures_de($s),
            $this->db->query('SELECT id, debit, credit FROM comptes'
                . " WHERE club = $s ORDER BY id")->result_array(),
            $this->db->query('SELECT id, date, statut FROM clotures'
                . " WHERE section = $s ORDER BY id")->result_array(),
            $this->db->query('SELECT p.* FROM clotures_soldes p JOIN clotures g'
                . " ON g.id = p.cloture_id WHERE g.section = $s ORDER BY p.id")
                ->result_array(),
            $this->db->query('SELECT id, action FROM clotures_historique'
                . " WHERE section = $s ORDER BY id")->result_array());
    }

    protected function cloturer($annee = null)
    {
        return $this->service->cloturer($this->section,
            $annee ?: $this->annee, $this->c['102']);
    }

    protected function rouvrir($id, $motif = 'erreur de saisie')
    {
        $cloture = $this->modele->get_by_id('id', $id);
        $this->service->rouvrir($this->section, $id, array_column(
            $this->service->ecritures($cloture), 'id'), $motif);
    }

    protected function gel()
    {
        return $this->modele->section_freeze_date($this->section);
    }

    /** L'opération est refusée pour cette raison et ne change rien */
    protected function assertRefusee($raison, callable $operation)
    {
        $avant = $this->etat();
        try {
            $operation();
            $obtenu = 'acceptée';
        } catch (Cloture_refusee $e) {
            $obtenu = $e->raison;
        }
        $this->assertSame($raison, $obtenu);
        $this->assertEquals($avant, $this->etat());
    }

    protected function poster($page, array $champs, $cookie)
    {
        return GvvTestHttp::post($this->url($page), $champs, $cookie);
    }

    protected function texte($html)
    {
        return html_entity_decode($html, ENT_QUOTES);
    }
}
