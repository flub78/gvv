<?php

require_once __DIR__ . '/../integration/TransactionalTestCase.php';

/**
 * Dernier vol avion d'une année, dont dépend le graphique des statistiques.
 */
class VolsAvionDernierVolTest extends TransactionalTestCase
{
    private function voler($jour)
    {
        // Annulé avec la transaction
        $this->CI->db->insert('volsa', array('vadate' => $jour,
            'vapilid' => 'tda', 'vamacid' => 'ZTDA', 'vacdeb' => 1,
            'vacfin' => 2, 'vaduree' => 1, 'vadc' => 0, 'vacategorie' => 0,
            'vahdeb' => 0, 'vahfin' => 0,
            'club' => (int) $this->CI->vols_avion_model->section_id()));
        return (int) $this->CI->db->insert_id();
    }

    /**
     * @feature Saisie des vols
     * Scénario: Le dernier vol avion d'une année n'est pas celui d'une autre
     *   Étant donné un vol avion une année et un autre l'année suivante
     *   Quand on cherche le dernier vol de la première année
     *   Alors c'est le vol de cette année-là qui est retrouvé
     *   Et aucun vol n'est retrouvé pour une année sans vol
     *   Et sans préciser d'année, le plus récent est retrouvé
     */
    public function testLatestFlightIsLimitedToTheRequestedYear()
    {
        $this->CI->load->model('vols_avion_model');
        $attendu = $this->voler('2097-06-01');
        $suivant = $this->voler('2098-06-01');
        $dernier = function ($conditions) {
            return array_column($this->CI->vols_avion_model
                ->latest_flight($conditions), 'vaid');
        };
        $this->assertEquals(array($attendu),
            $dernier(array('year(vadate)' => 2097)));
        $this->assertSame(array(), $dernier(array('year(vadate)' => 2096)));
        $this->assertEquals(array($suivant), $dernier(array()));
    }
}
