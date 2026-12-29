<?php

/**
 * @feature Facturation et tarifs
 */

require_once __DIR__ . '/../integration/TransactionalTestCase.php';

/** Catégories de facturation affectées aux membres par le trésorier */
class CategoriesFacturationTest extends TransactionalTestCase
{
    private $categories;
    private $membres;

    protected function setUp(): void
    {
        parent::setUp();
        $this->CI->load->model('categories_facturation_model');
        $this->CI->load->model('membres_model');
        $this->categories = $this->CI->categories_facturation_model;
        $this->membres = $this->CI->membres_model;
        $this->assertNotFalse($this->CI->db->insert('membres', array(
            'mlogin' => 'zzcatfact', 'mnom' => 'Zz', 'mprenom' => 'Cat',
            'memail' => 'zzcatfact@test.invalid', 'msexe' => 'M',
            'actif' => 1, 'ext' => 0, 'mdaten' => '1960-05-01')));
    }

    private function jeunes()
    {
        return (int) $this->CI->db->where('role', 'moins_25_ans')
            ->get('categories_facturation')->row_array()['id'];
    }

    /**
     * Scénario: Le tarif jeune suit la catégorie donnée par le trésorier
     *   Étant donné un membre né en 1960
     *   Quand le trésorier lui donne la catégorie « moins de 25 ans »
     *   Alors les clubs qui facturent selon la catégorie lui appliquent le
     *     tarif jeune
     *   Mais ceux qui facturent selon l'âge ne le font pas
     *   Quand le trésorier retire la catégorie
     *   Alors le tarif jeune ne lui est plus appliqué
     */
    public function testTarifJeuneSelonLaCategorie()
    {
        $this->assertEquals(0, $this->membres->age('zzcatfact'));
        $this->categories->affecter('zzcatfact', $this->jeunes());
        $this->assertEquals(1, $this->membres->age('zzcatfact'));
        $this->assertEquals(0,
            $this->membres->moins_25ans('zzcatfact', '2026-06-01'));
        $this->categories->affecter('zzcatfact', NULL);
        $this->assertEquals(0, $this->membres->age('zzcatfact'));
    }

    /**
     * Scénario: L'âge ne donne pas la catégorie
     *   Étant donné un membre de 16 ans sans catégorie
     *   Quand un club facture selon la catégorie
     *   Alors le tarif jeune ne lui est pas appliqué
     *   Mais il l'est dans un club qui facture selon l'âge
     */
    public function testAgeNeDonnePasLaCategorie()
    {
        $this->CI->db->where('mlogin', 'zzcatfact')
            ->update('membres', array('mdaten' => '2010-05-01'));
        $this->assertEquals(0, $this->membres->age('zzcatfact'));
        $this->assertEquals(1,
            $this->membres->moins_25ans('zzcatfact', '2026-06-01'));
    }

    /**
     * Scénario: Une autre catégorie ne donne pas le tarif jeune, même si la
     *     catégorie « moins de 25 ans » change de nom
     *   Étant donné la catégorie « moins de 25 ans » renommée en « Jeunes »
     *   Et une catégorie créée par le trésorier
     *   Quand un membre reçoit l'une puis l'autre
     *   Alors seule la catégorie renommée lui donne le tarif jeune
     */
    public function testRenommageEtAutreCategorie()
    {
        $this->categories->modifier($this->jeunes(),
            array('nom' => 'zz Jeunes'));
        $autre = $this->categories->creer(
            array('nom' => 'zz militaire', 'actif' => 1));
        $this->categories->affecter('zzcatfact', $this->jeunes());
        $this->assertEquals(1, $this->membres->age('zzcatfact'));
        $this->categories->affecter('zzcatfact', $autre);
        $this->assertEquals(0, $this->membres->age('zzcatfact'));
        $portees = array_column($this->categories->membres(),
            'categorie_facturation', 'mlogin');
        $this->assertEquals($autre, $portees['zzcatfact']);
    }
}
