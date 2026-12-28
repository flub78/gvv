<?php

use PHPUnit\Framework\TestCase;

require_once APPPATH . 'libraries/Mot_de_passe.php';
require_once APPPATH . 'libraries/Renouvellement_mot_de_passe.php';
require_once __DIR__ . '/ComptesDeTest.php';

/**
 * Dates reçues pour une présence. Le test crée son membre et ses présences,
 * et les supprime.
 *
 * @feature Calendrier et présences
 */
class PresencesDatesTest extends TestCase
{
    use ComptesDeTest {
        setUp as private preparer_comptes;
        tearDown as private retirer_comptes;
    }

    private $membre;

    protected function setUp(): void
    {
        $this->preparer_comptes();
        $this->membre = $this->prefixe . 'a';
        $this->creer('a');
        $this->db->insert('membres', array('mlogin' => $this->membre,
            'mnom' => 'Essai', 'mprenom' => 'Presences', 'actif' => 1));
    }

    protected function tearDown(): void
    {
        $this->db->where('mlogin', $this->membre)->delete('calendar');
        $this->db->where('mlogin', $this->membre)->delete('membres');
        $this->retirer_comptes();
    }

    private function envoyer($cookie, $debut, $fin, $id = null)
    {
        $page = $id ? 'presences/update_presence' : 'presences/create_presence';
        $r = GvvTestHttp::post($this->url($page), array(
            'id' => $id, 'mlogin' => $this->membre, 'role' => '',
            'commentaire' => '', 'color' => '',
            'start_date' => $debut, 'end_date' => $fin), $cookie);
        $reponse = json_decode($r['body'], true);
        $this->assertIsArray($reponse, $r['body']);
        return $reponse;
    }

    private function presences()
    {
        return $this->db->where('mlogin', $this->membre)
            ->get('calendar')->result_array();
    }

    /**
     * Scénario: Une présence dont les dates sont illisibles est refusée
     *   Étant donné un membre connecté qui a déjà annoncé une présence
     *   Quand il envoie une présence dont une date n'en est pas une, ou contient autre chose qu'une date
     *   Alors elle est refusée avec une explication, à la création comme à la modification
     *   Et la présence existante n'a pas changé
     */
    public function testUnreadableDatesAreRefused()
    {
        $cookie = $this->connecter($this->membre);
        $this->assertTrue(
            $this->envoyer($cookie, '2031-03-04', '2031-03-05')['success']);
        $avant = $this->presences();
        $this->assertCount(1, $avant);

        foreach (array('demain" OR "1"="1', 'xx', '2031-02-31',
            "2031-03-04\n", '2031-03-04 " OR 1=1 -- ') as $date) {
            foreach (array(null, $avant[0]['id']) as $id) {
                foreach (array(array($date, '2031-03-05'),
                    array('2031-03-04', $date), array($date, $date))
                        as list($debut, $fin)) {
                    $r = $this->envoyer($cookie, $debut, $fin, $id);
                    $this->assertFalse($r['success'], json_encode($date));
                    $this->assertNotEmpty($r['error']);
                }
            }
        }
        $this->assertEquals($avant, $this->presences());
    }
}
