<?php

use PHPUnit\Framework\TestCase;

/**
 * Calcul de la progression d'un élève. Le test crée l'élève, le programme,
 * la formation et ses séances, et les supprime.
 *
 * @feature Formation
 */
class FormationProgressionCalculTest extends TestCase
{
    private $db;
    private $progression;
    private $code;
    private $programme;
    private $inscription;
    private $sujets = array();

    protected function setUp(): void
    {
        $CI = &get_instance();
        $this->db = $CI->db;
        $CI->load->library('Formation_progression');
        $this->progression = $CI->formation_progression;
        $this->code = 'zprog' . substr(uniqid(), -9);

        $this->db->insert('membres', array('mlogin' => $this->code,
            'mnom' => $this->code, 'mprenom' => 'Eleve'));
        $this->programme = $this->creer('formation_programmes', array(
            'code' => $this->code, 'titre' => 'Programme',
            'contenu_markdown' => 'Programme', 'date_creation' => date('Y-m-d H:i:s')));
        // Deux leçons de deux sujets
        foreach (array(1, 2) as $n) {
            $lecon = $this->creer('formation_lecons', array(
                'programme_id' => $this->programme, 'numero' => $n,
                'titre' => "Leçon $n", 'ordre' => $n));
            foreach (array(1, 2) as $m) {
                $this->sujets[] = $this->creer('formation_sujets', array(
                    'lecon_id' => $lecon, 'numero' => "$n.$m",
                    'titre' => "Sujet $n.$m", 'ordre' => $m));
            }
        }
        $this->inscription = $this->creer('formation_inscriptions', array(
            'pilote_id' => $this->code, 'programme_id' => $this->programme,
            'version_programme' => 1, 'date_ouverture' => '2024-01-01'));
    }

    protected function tearDown(): void
    {
        $this->db->where('pilote_id', $this->code)->delete('formation_seances');
        $this->db->where('pilote_id', $this->code)
            ->delete('formation_inscriptions');
        $this->db->where('code', $this->code)->delete('formation_programmes');
        $this->db->where('mlogin', $this->code)->delete('membres');
    }

    private function creer($table, array $champs)
    {
        $this->db->insert($table, $champs);
        return (int) $this->db->insert_id();
    }

    /** Séance et niveaux atteints : rang du sujet => niveau */
    private function seance($date, $duree, $atterrissages, array $niveaux)
    {
        $id = $this->creer('formation_seances', array(
            'inscription_id' => $this->inscription, 'pilote_id' => $this->code,
            'programme_id' => $this->programme, 'date_seance' => $date,
            'duree' => $duree, 'nb_atterrissages' => $atterrissages));
        foreach ($niveaux as $rang => $niveau) {
            $this->creer('formation_evaluations', array('seance_id' => $id,
                'sujet_id' => $this->sujets[$rang], 'niveau' => $niveau));
        }
    }

    /**
     * Scénario: La progression d'un élève résume ses séances
     *   Étant donné un programme de quatre sujets
     *   Et un élève qui a suivi deux séances, l'une d'une heure et demie et l'autre de trois quarts d'heure
     *   Quand son instructeur consulte sa progression
     *   Alors les heures et les atterrissages des deux séances sont additionnés
     *   Et chaque sujet a le niveau de la séance la plus récente, même si elle a été saisie en premier
     *   Et la part des sujets acquis est de 50 %
     */
    public function testProgressSummarizesTheSessions()
    {
        $this->seance('2024-03-10', '00:45:00', 3, array(0 => 'Q', 1 => 'Q'));
        $this->seance('2024-02-01', '01:30:00', 2, array(0 => 'A', 2 => 'R'));

        $p = $this->progression->calculer($this->inscription);
        $s = $p['stats'];
        $this->assertSame(2, $s['nb_seances']);
        $this->assertSame('02:15', $s['heures_totales']);
        $this->assertSame(5, $s['atterrissages_totaux']);
        $this->assertSame('2024-02-01', $s['date_premiere_seance']);
        $this->assertSame('2024-03-10', $s['date_derniere_seance']);
        $this->assertSame(array(4, 2, 1, 0, 1), array($s['nb_sujets_total'],
            $s['nb_sujets_acquis'], $s['nb_sujets_a_revoir'],
            $s['nb_sujets_abordes'], $s['nb_sujets_non_abordes']));
        $this->assertEquals(50, $s['pourcentage_acquis']);

        $sujet = $p['lecons'][0]['sujets'][0];
        $this->assertSame('Q', $sujet['dernier_niveau']);
        $this->assertSame('2024-03-10', $sujet['date_derniere_eval']);
        $this->assertSame(2, $sujet['nb_seances']);
    }

    /**
     * Scénario: Un élève qui n'a pas encore volé n'a rien acquis
     *   Étant donné un élève inscrit à un programme de quatre sujets, sans aucune séance
     *   Quand son instructeur consulte sa progression
     *   Alors elle est de 0 %, sans heure de vol
     *   Et aucun des sujets n'a été abordé
     */
    public function testProgressWithoutSession()
    {
        $s = $this->progression->calculer($this->inscription)['stats'];
        $this->assertSame(0, $s['nb_seances']);
        $this->assertSame('00:00', $s['heures_totales']);
        $this->assertEquals(0, $s['pourcentage_acquis']);
        $this->assertSame(4, $s['nb_sujets_non_abordes']);
    }

    /**
     * Scénario: La progression se calcule à une date passée
     *   Étant donné un sujet acquis en février, puis à revoir en mars
     *   Quand on demande la progression à la fin de février
     *   Alors le sujet compte comme acquis
     *   Mais il ne compte plus à la fin de mars
     */
    public function testProgressAtAPastDate()
    {
        $this->seance('2024-02-01', '01:00:00', 1, array(0 => 'Q'));
        $this->seance('2024-03-10', '01:00:00', 1, array(0 => 'R'));
        foreach (array('2024-01-31' => 0, '2024-02-28' => 25,
                '2024-03-31' => 0) as $date => $attendu) {
            $this->assertEquals($attendu, $this->progression
                ->calculer_pourcentage_a_date($this->inscription, $date)
                ['pourcentage'], $date);
        }
    }
}
