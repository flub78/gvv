<?php

/**
 * @feature Facturation et tarifs
 */

require_once __DIR__ . '/../integration/TransactionalTestCase.php';

/** Écrans de la facturation quand la base refuse d'enregistrer */
class FacturationEchecBaseTest extends TransactionalTestCase
{
    private $db;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (array('types_vol_model', 'categories_facturation_model',
            'grilles_tarifaires_model') as $model) {
            $this->CI->load->model($model);
        }
        $this->db = $this->CI->db;
    }

    protected function tearDown(): void
    {
        $this->CI->db = $this->db;
        parent::tearDown();
    }

    /** Comme CodeIgniter en exploitation : une écriture refusée rend FALSE */
    private function mettre_en_panne()
    {
        $this->CI->db = new class($this->db) {
            private $db;
            private $conditions = array();

            public function __construct($db)
            {
                $this->db = $db;
            }

            private function refuser()
            {
                $this->conditions = array();
                return FALSE;
            }

            public function insert(...$a) { return $this->refuser(); }

            public function update(...$a) { return $this->refuser(); }

            public function delete(...$a) { return $this->refuser(); }

            /** Gardée : une écriture refusée n'en laisse pas à la suite */
            public function where(...$a)
            {
                $this->conditions[] = $a;
                return $this;
            }

            public function __call($methode, $arguments)
            {
                foreach ($this->conditions as $a) {
                    $this->db->where(...$a);
                }
                $this->conditions = array();
                $r = $this->db->$methode(...$arguments);
                return $r === $this->db ? $this : $r;
            }
        };
    }

    /**
     * Scénario: Un enregistrement refusé par la base n'est pas annoncé réussi
     *   Étant donné un brouillon de grilles, un type de vol et une catégorie
     *   Et une base de données qui refuse d'enregistrer
     *   Quand le trésorier crée, modifie, affecte ou supprime
     *   Alors chaque échec est signalé
     */
    public function testEchecSignale()
    {
        $grilles = $this->CI->grilles_tarifaires_model;
        $types = $this->CI->types_vol_model;
        $categories = $this->CI->categories_facturation_model;
        $config = array('domaine' => 'avion', 'club' => NULL,
            'date_effet' => '2098-01-01', 'commentaire' => '',
            'lignes' => array());
        $id = $grilles->creer_brouillon($config);
        $type = array('nom' => 'zz', 'abrege' => 'zz', 'actif' => 1);
        $categorie = array('nom' => 'zz', 'actif' => 1);

        $this->mettre_en_panne();
        foreach (array(
            'créer un brouillon' => function () use ($grilles, $config) {
                $grilles->creer_brouillon($config);
            },
            'modifier un brouillon' => function () use ($grilles, $id,
                $config) {
                $grilles->modifier_brouillon($id, $config);
            },
            'supprimer un brouillon' => function () use ($grilles, $id) {
                $grilles->supprimer_brouillon($id);
            },
            'retirer une version' => function () use ($grilles, $id) {
                $grilles->archiver($id);
            },
            'créer un type' => function () use ($types, $type) {
                $types->creer('avion', $type);
            },
            'modifier un type' => function () use ($types, $type) {
                $types->modifier(1, $type);
            },
            'supprimer un type' => function () use ($types) {
                $types->supprimer(1);
            },
            'créer une catégorie' => function () use ($categories,
                $categorie) {
                $categories->creer($categorie);
            },
            'modifier une catégorie' => function () use ($categories,
                $categorie) {
                $categories->modifier(1, $categorie);
            },
            'affecter une catégorie' => function () use ($categories) {
                $categories->affecter('zz', NULL);
            }) as $nom => $action) {
            $signale = FALSE;
            try {
                $action();
            } catch (RuntimeException $e) {
                $signale = TRUE;
            }
            $this->assertTrue($signale, $nom);
        }
    }
}
