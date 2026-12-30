<?php

/**
 * @feature Facturation et tarifs
 */

require_once __DIR__ . '/../integration/TransactionalTestCase.php';

/** Types de vol gérés par le trésorier */
class TypesVolTest extends TransactionalTestCase
{
    private $model;

    protected function setUp(): void
    {
        parent::setUp();
        $this->CI->load->model('types_vol_model');
        $this->CI->load->model('grilles_tarifaires_model');
        $this->model = $this->CI->types_vol_model;
    }

    private function creer($nom, $domaine = 'avion')
    {
        $id = $this->model->creer($domaine, array('nom' => $nom,
            'abrege' => 'ZZ', 'actif' => 1));
        return $this->model->lire($id);
    }

    /**
     * Scénario: Un nouveau type ne prend jamais l'identité d'un ancien
     *   Étant donné les types de vol du club et les vols enregistrés
     *   Quand le trésorier crée deux types
     *   Alors aucun vol passé ne porte déjà l'un de ces types
     *   Et ils ne sont pas confondus avec un type propre à GVV
     */
    public function testNouveauType()
    {
        foreach (array('avion', 'planeur') as $domaine) {
            $un = $this->creer('zz un', $domaine);
            $deux = $this->creer('zz deux', $domaine);
            $this->assertNotSame($un['numero'], $deux['numero']);
            foreach (array($un, $deux) as $type) {
                $this->assertSame(array('vols' => 0,
                    'versions' => array()),
                    $this->model->utilisations($type));
                $this->assertFalse($this->model->est_systeme($type));
            }
        }
    }

    /**
     * Scénario: Un type retiré de la saisie reste lisible
     *   Étant donné un type de vol proposé à la saisie
     *   Quand le trésorier ne le propose plus
     *   Alors il disparaît des nouveaux vols
     *   Et son nom reste connu pour les vols passés et pour les grilles
     */
    public function testTypeRetire()
    {
        $type = $this->creer('zz retiré');
        $numero = $type['numero'];
        $this->assertArrayHasKey($numero, $this->model->actifs('avion'));
        $this->model->modifier($type['id'], array('actif' => 0));
        $this->assertArrayNotHasKey($numero, $this->model->actifs('avion'));
        $this->assertSame('zz retiré',
            $this->model->noms('avion')[$numero]);
        $connus = $this->CI->grilles_tarifaires_model->connus('avion', NULL);
        $this->assertSame('zz retiré', $connus['types_vol'][$numero]);
    }

    /**
     * Scénario: GVV sait où un type est utilisé
     *   Étant donné un type cité dans un brouillon de grilles et porté par
     *     un vol
     *   Quand le trésorier veut le supprimer
     *   Alors le vol et la version des grilles sont signalés
     */
    public function testTypeUtilise()
    {
        $type = $this->creer('zz utilisé');
        $id = $this->CI->grilles_tarifaires_model->creer_brouillon(array(
            'domaine' => 'avion', 'club' => NULL,
            'date_effet' => '2098-01-01', 'commentaire' => '',
            'lignes' => array(array('composante' => 'exceptions',
                'criteres' => array('type_vol' =>
                    array($type['numero']))))));
        $version = $this->CI->grilles_tarifaires_model
            ->charger($id)['version'];
        $this->assertNotFalse($this->CI->db->insert('volsa', array(
            'vadate' => '2098-01-01', 'vapilid' => 'zz', 'vamacid' => 'zz',
            'vacdeb' => 1, 'vacfin' => 2, 'vaduree' => 1, 'vaobs' => '',
            'vadc' => 0, 'vacategorie' => $type['numero'], 'vaatt' => 1,
            'vahdeb' => 9, 'vahfin' => 10)));
        $this->assertSame(array('vols' => 1, 'versions' => array($version)),
            $this->model->utilisations($type));
    }

    /**
     * Scénario: Tous les vols ont un type connu
     *   Étant donné les vols enregistrés avant que les types soient gérés
     *     dans GVV
     *   Quand on cherche leur type
     *   Alors chacun en a un
     */
    public function testTousLesVolsOntUnType()
    {
        foreach (Types_vol_model::VOLS as $domaine => $vols) {
            $orphelins = $this->CI->db->query("SELECT COUNT(*) AS n
                FROM {$vols[0]} v LEFT JOIN types_vol t
                    ON t.domaine = ? AND t.numero = v.{$vols[1]}
                WHERE t.id IS NULL", array($domaine))->row_array();
            $this->assertSame('0', (string) $orphelins['n'], $domaine);
        }
    }
}
