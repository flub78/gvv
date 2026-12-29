<?php

/**
 * @feature Carnets de route
 */

use PHPUnit\Framework\TestCase;

/**
 * Tests unitaires de la logique de continuité horamètre des carnets de route.
 *
 * Teste build_continuity_rows() et compute_continuity_summary() en isolation,
 * sans base de données ni stack CodeIgniter.
 */
class CarnetRouteContinuiteTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        require_once __DIR__ . '/../../../helpers/carnets_route_helper.php';
    }

    // ── Helpers ────────────────────────────────────────────────────────────────

    private function flight($vacdeb, $vacfin, $date = '2026-01-01', $pilote = 'Dupont Jean') {
        return [
            'vaid'       => rand(1, 9999),
            'vadate'     => $date,
            'vapilid'    => 'jdupont',
            'pilote'     => $pilote,
            'vamacid'    => 'F-GSRP',
            'vacdeb'     => $vacdeb,
            'vacfin'     => $vacfin,
            'vaduree'    => round($vacfin - $vacdeb, 2),
            'valieudeco' => 'LFOI',
            'valieuatt'  => 'LFOI',
            'vaobs'      => '',
        ];
    }

    private function rowTypes($rows) {
        return array_column($rows, 'type');
    }

    private function flightStatuses($rows) {
        return array_map(function ($r) {
            return $r['type'] === 'flight' ? $r['data']['status'] : null;
        }, array_filter($rows, fn($r) => $r['type'] === 'flight'));
    }

    // ── Cas de base ────────────────────────────────────────────────────────────

    /**
     * Scénario: Un carnet de route sans vol est vide
     *   Étant donné un avion sans aucun vol sur la période
     *   Quand on contrôle son carnet de route
     *   Alors aucune ligne n'est présentée
     */
    public function testEmptyInputReturnsEmptyArray() {
        $this->assertSame([], build_continuity_rows([]));
    }

    /**
     * Scénario: Un vol dont l'horamètre est renseigné est correct
     *   Étant donné un seul vol avec ses horamètres de début et de fin
     *   Quand on contrôle le carnet de route
     *   Alors le vol est signalé correct
     */
    public function testSingleFlightWithValidHorametreIsOk() {
        $rows = build_continuity_rows([$this->flight(100.00, 101.50)]);

        $this->assertCount(1, $rows);
        $this->assertEquals('flight', $rows[0]['type']);
        $this->assertEquals('ok', $rows[0]['data']['status']);
    }

    /**
     * Scénario: Un vol sans horamètre est signalé
     *   Étant donné un seul vol dont l'horamètre n'est pas renseigné
     *   Quand on contrôle le carnet de route
     *   Alors l'horamètre du vol est signalé manquant
     */
    public function testSingleFlightWithMissingHorametreIsMissing() {
        $rows = build_continuity_rows([$this->flight(0.0, 0.0)]);

        $this->assertCount(1, $rows);
        $this->assertEquals('flight', $rows[0]['type']);
        $this->assertEquals('missing', $rows[0]['data']['status']);
    }

    // ── Continuité exacte ──────────────────────────────────────────────────────

    /**
     * Scénario: Deux vols qui s'enchaînent exactement sont corrects
     *   Étant donné un vol qui débute à l'horamètre où le précédent s'est terminé
     *   Quand on contrôle le carnet de route
     *   Alors les deux vols sont signalés corrects
     */
    public function testTwoFlightsInExactContinuityAreBothOk() {
        $flights = [
            $this->flight(100.00, 101.50),
            $this->flight(101.50, 102.75),
        ];
        $rows = build_continuity_rows($flights);

        $this->assertCount(2, $rows);
        $this->assertEquals(['flight', 'flight'], $this->rowTypes($rows));
        $this->assertEquals('ok', $rows[0]['data']['status']);
        $this->assertEquals('ok', $rows[1]['data']['status']);
    }

    /**
     * Scénario: Un écart d'arrondi entre deux vols est toléré
     *   Étant donné deux vols séparés d'un millième d'heure
     *   Quand on contrôle le carnet de route
     *   Alors les deux vols sont signalés corrects
     */
    public function testContinuityWithFloatingPointTolerance() {
        // delta = 0.001 < 0.005 → doit être traité comme continuité exacte
        $flights = [
            $this->flight(100.00, 101.500),
            $this->flight(101.501, 102.75),
        ];
        $rows = build_continuity_rows($flights);

        $this->assertCount(2, $rows);
        $this->assertEquals('ok', $rows[0]['data']['status']);
        $this->assertEquals('ok', $rows[1]['data']['status']);
    }

    // ── Écart (gap) ────────────────────────────────────────────────────────────

    /**
     * Scénario: Un trou entre deux vols est mis en évidence
     *   Étant donné un vol qui débute une demi-heure après l'horamètre de fin du précédent
     *   Quand on contrôle le carnet de route
     *   Alors une ligne signale le trou entre les deux vols
     */
    public function testTwoFlightsWithGapProducesIntermediateGapRow() {
        $flights = [
            $this->flight(100.00, 101.50),
            $this->flight(102.00, 103.25),
        ];
        $rows = build_continuity_rows($flights);

        $this->assertCount(3, $rows);
        $this->assertEquals(['flight', 'gap', 'flight'], $this->rowTypes($rows));
    }

    /**
     * Scénario: Les vols qui entourent un trou sont signalés en erreur
     *   Étant donné un trou d'horamètre entre deux vols
     *   Quand on contrôle le carnet de route
     *   Alors les deux vols sont signalés en erreur
     */
    public function testGapFlightsAreMarkedError() {
        $flights = [
            $this->flight(100.00, 101.50),
            $this->flight(102.00, 103.25),
        ];
        $rows = build_continuity_rows($flights);

        $this->assertEquals('error', $rows[0]['data']['status']);
        $this->assertEquals('error', $rows[2]['data']['status']);
    }

    /**
     * Scénario: La durée manquante entre deux vols est indiquée
     *   Étant donné un trou d'une demi-heure d'horamètre entre deux vols
     *   Quand on contrôle le carnet de route
     *   Alors la durée indiquée pour ce trou est d'une demi-heure
     */
    public function testGapDurationIsCorrect() {
        $flights = [
            $this->flight(100.00, 101.50),
            $this->flight(102.00, 103.25),
        ];
        $rows = build_continuity_rows($flights);

        $this->assertEqualsWithDelta(0.50, $rows[1]['duration'], 0.005);
    }

    // ── Recouvrement (overlap) ─────────────────────────────────────────────────

    /**
     * Scénario: Un chevauchement entre deux vols est mis en évidence
     *   Étant donné un vol qui débute avant l'horamètre de fin du précédent
     *   Quand on contrôle le carnet de route
     *   Alors une ligne signale le chevauchement entre les deux vols
     */
    public function testTwoFlightsWithOverlapProducesIntermediateOverlapRow() {
        $flights = [
            $this->flight(100.00, 102.00),
            $this->flight(101.50, 103.25),
        ];
        $rows = build_continuity_rows($flights);

        $this->assertCount(3, $rows);
        $this->assertEquals(['flight', 'overlap', 'flight'], $this->rowTypes($rows));
    }

    /**
     * Scénario: Les vols qui se chevauchent sont signalés en erreur
     *   Étant donné deux vols dont les horamètres se chevauchent
     *   Quand on contrôle le carnet de route
     *   Alors les deux vols sont signalés en erreur
     */
    public function testOverlapFlightsAreMarkedError() {
        $flights = [
            $this->flight(100.00, 102.00),
            $this->flight(101.50, 103.25),
        ];
        $rows = build_continuity_rows($flights);

        $this->assertEquals('error', $rows[0]['data']['status']);
        $this->assertEquals('error', $rows[2]['data']['status']);
    }

    /**
     * Scénario: La durée du chevauchement est indiquée
     *   Étant donné deux vols dont les horamètres se chevauchent d'une demi-heure
     *   Quand on contrôle le carnet de route
     *   Alors la durée indiquée pour ce chevauchement est d'une demi-heure
     */
    public function testOverlapDurationIsCorrect() {
        $flights = [
            $this->flight(100.00, 102.00),
            $this->flight(101.50, 103.25),
        ];
        $rows = build_continuity_rows($flights);

        $this->assertEqualsWithDelta(0.50, $rows[1]['duration'], 0.005);
    }

    // ── Horamètre manquant ─────────────────────────────────────────────────────

    /**
     * Scénario: Un vol sans horamètre au milieu des autres est signalé
     *   Étant donné trois vols dont le deuxième n'a pas d'horamètre
     *   Quand on contrôle le carnet de route
     *   Alors l'horamètre du deuxième vol est signalé manquant
     */
    public function testFlightWithMissingHorametreInSequenceInsertsMissingRow() {
        $flights = [
            $this->flight(100.00, 101.50),
            $this->flight(0.0,    0.0),    // manquant
            $this->flight(102.00, 103.25),
        ];
        $rows = build_continuity_rows($flights);

        // flight ok, missing row, flight missing, missing row, flight error
        $types = $this->rowTypes($rows);
        $this->assertContains('missing', $types);

        // Le vol avec horamètre 0 doit avoir le statut 'missing'
        $middleFlight = array_values(array_filter($rows, fn($r) => $r['type'] === 'flight'))[1];
        $this->assertEquals('missing', $middleFlight['data']['status']);
    }

    // ── Séquence longue avec anomalies entremêlées ─────────────────────────────

    /**
     * Scénario: Un carnet peut présenter plusieurs anomalies à la fois
     *   Étant donné cinq vols comportant un trou et un chevauchement
     *   Quand on contrôle le carnet de route
     *   Alors le trou et le chevauchement sont signalés
     *   Et les cinq vols sont présentés
     */
    public function testMixedSequenceProducesCorrectRowTypes() {
        $flights = [
            $this->flight(100.00, 101.50, '2026-01-01'), // ok → suivant en continuité
            $this->flight(101.50, 102.75, '2026-01-02'), // ok → gap avec suivant
            $this->flight(104.00, 105.00, '2026-01-03'), // ok → overlap avec suivant
            $this->flight(104.50, 106.00, '2026-01-04'), // ok → continuité avec suivant
            $this->flight(106.00, 107.00, '2026-01-05'), // ok
        ];
        $rows = build_continuity_rows($flights);

        $types = $this->rowTypes($rows);
        $this->assertContains('gap',     $types);
        $this->assertContains('overlap', $types);

        // Compter les vols
        $flightCount = count(array_filter($rows, fn($r) => $r['type'] === 'flight'));
        $this->assertEquals(5, $flightCount);
    }

    // ── Résumé ─────────────────────────────────────────────────────────────────

    /**
     * Scénario: Un carnet sans anomalie l'indique dans son bilan
     *   Étant donné des vols qui s'enchaînent exactement
     *   Quand on consulte le bilan du contrôle
     *   Alors il ne compte aucun trou, aucun chevauchement et aucun horamètre manquant
     */
    public function testSummaryOnCleanSequenceIsAllZero() {
        $flights = [
            $this->flight(100.00, 101.50),
            $this->flight(101.50, 102.75),
        ];
        $rows    = build_continuity_rows($flights);
        $summary = compute_continuity_summary($rows);

        $this->assertEquals(0, $summary['gap']);
        $this->assertEquals(0, $summary['overlap']);
        $this->assertEquals(0, $summary['missing']);
    }

    /**
     * Scénario: Le bilan compte chaque type d'anomalie
     *   Étant donné des vols comportant un trou et un chevauchement
     *   Quand on consulte le bilan du contrôle
     *   Alors il compte un trou et un chevauchement
     */
    public function testSummaryCountsEachAnomalyType() {
        $flights = [
            $this->flight(100.00, 101.50), // gap → suivant
            $this->flight(103.00, 104.00), // overlap → suivant
            $this->flight(103.50, 105.00), // ok → suivant
            $this->flight(105.00, 106.00),
        ];
        $rows    = build_continuity_rows($flights);
        $summary = compute_continuity_summary($rows);

        $this->assertEquals(1, $summary['gap']);
        $this->assertEquals(1, $summary['overlap']);
        $this->assertEquals(0, $summary['missing']);
    }

    /**
     * Scénario: Le bilan compte les horamètres manquants
     *   Étant donné trois vols dont le deuxième n'a pas d'horamètre
     *   Quand on consulte le bilan du contrôle
     *   Alors il compte une rupture avant et une rupture après ce vol
     *   Et il ne compte ni trou ni chevauchement
     */
    public function testSummaryCountsMissingHorametre() {
        $flights = [
            $this->flight(100.00, 101.50),
            $this->flight(0.0, 0.0),
            $this->flight(102.00, 103.00),
        ];
        $rows    = build_continuity_rows($flights);
        $summary = compute_continuity_summary($rows);

        $this->assertEquals(0, $summary['gap']);
        $this->assertEquals(0, $summary['overlap']);
        $this->assertEquals(2, $summary['missing']); // une ligne manquant de chaque côté du vol à 0
    }
}
