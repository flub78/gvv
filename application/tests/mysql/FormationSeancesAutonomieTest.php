<?php

use PHPUnit\Framework\TestCase;

require_once APPPATH . 'libraries/Mot_de_passe.php';
require_once APPPATH . 'libraries/Renouvellement_mot_de_passe.php';
require_once __DIR__ . '/ComptesDeTest.php';

/**
 * Durée d'une séance de formation et autonomie de l'avion : la séance est
 * envoyée à GVV par HTTP, comme par un navigateur. Le test crée l'instructeur,
 * l'élève et l'avion, et les supprime avec les séances.
 *
 * @feature Formation
 */
class FormationSeancesAutonomieTest extends TestCase
{
    use ComptesDeTest {
        setUp as private preparer_comptes;
        tearDown as private supprimer_comptes;
    }

    private $avion;
    private $cookie;

    protected function setUp(): void
    {
        $this->preparer_comptes();
        $this->avion = 'ZA' . strtoupper(substr($this->prefixe, -7));
        $this->db->insert('machinesa', array('macimmat' => $this->avion,
            'macconstruc' => 'Test', 'macmodele' => 'Test',
            'maprix' => 'Test', 'maprixdc' => 'Test', 'maprixproprio' => 'Test',
            'club' => $this->premiere_section()));
        // Le premier compte créé est celui de l'instructeur
        $this->cookie = $this->connecter_role('instructeur');
        foreach (array('u0', 'eleve') as $suffixe) {
            $this->db->insert('membres', array(
                'mlogin' => $this->prefixe . $suffixe,
                'mnom' => $this->prefixe, 'mprenom' => $suffixe));
        }
    }

    protected function tearDown(): void
    {
        $this->db->where('machine_id', $this->avion)
            ->delete('formation_seances');
        $this->db->where('macimmat', $this->avion)->delete('machinesa');
        $this->db->where('mnom', $this->prefixe)->delete('membres');
        $this->supprimer_comptes();
    }

    /** Envoie une séance libre, ou la modification d'une séance */
    private function envoyer($page, $duree)
    {
        return GvvTestHttp::post($this->url("formation_seances/$page"), array(
            'mode_seance' => 'libre', 'date_seance' => date('Y-m-d'),
            'instructeur_id' => $this->prefixe . 'u0',
            'pilote_id' => $this->prefixe . 'eleve',
            'machine_id' => $this->avion, 'duree' => $duree,
            'nb_atterrissages' => 1), $this->cookie);
    }

    private function seances()
    {
        return $this->db->where('machine_id', $this->avion)
            ->get('formation_seances')->result_array();
    }

    /** Autonomie en heures (NULL : non renseignée), durée, acceptée ou non */
    public static function durees()
    {
        return array(
            'autonomie inconnue' => array(null, '06:00', true),
            'moins que l\'autonomie' => array(3, '02:30', true),
            'autant que l\'autonomie' => array(3, '03:00', true),
            'une minute de trop' => array(3, '03:01', false),
            'bien trop longue' => array(2, '05:00', false),
        );
    }

    /**
     * Scénario: Une séance ne dépasse pas l'autonomie de l'avion
     *   Étant donné un avion dont l'autonomie est connue ou non
     *   Quand un instructeur enregistre une séance avec cet avion
     *   Alors la séance est enregistrée si sa durée ne dépasse pas l'autonomie
     *   Mais une séance plus longue est refusée et le motif est affiché
     *
     * @dataProvider durees
     */
    public function testSessionFitsTheAircraftEndurance($autonomie, $duree, $acceptee)
    {
        $this->db->where('macimmat', $this->avion)
            ->update('machinesa', array('autonomie_en_heures' => $autonomie));
        $r = $this->envoyer('store', $duree);

        $seances = $this->seances();
        $this->assertCount($acceptee ? 1 : 0, $seances);
        if ($acceptee) {
            $this->assertSame("$duree:00", $seances[0]['duree']);
        } else {
            $this->assertStringContainsString($this->avion, $r['body']);
            $this->assertStringContainsString('autonomie', $r['body']);
        }
    }

    /**
     * Scénario: Une séance n'est pas prolongée au-delà de l'autonomie
     *   Étant donné une séance de deux heures avec un avion de trois heures d'autonomie
     *   Quand l'instructeur porte sa durée à quatre heures
     *   Alors la modification est refusée et la séance garde sa durée
     */
    public function testSessionCannotBeExtendedBeyondEndurance()
    {
        $this->db->where('macimmat', $this->avion)
            ->update('machinesa', array('autonomie_en_heures' => 3));
        $this->envoyer('store', '02:00');
        $id = $this->seances()[0]['id'];

        $this->envoyer("update/$id", '04:00');
        $this->assertSame('02:00:00', $this->seances()[0]['duree']);
        // La même modification, plus courte, est acceptée
        $this->envoyer("update/$id", '02:45');
        $this->assertSame('02:45:00', $this->seances()[0]['duree']);
    }
}
