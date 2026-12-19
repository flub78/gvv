<?php

use PHPUnit\Framework\TestCase;

/**
 * @feature Pages statiques
 *
 * Adresse (slug) et rôles d'une page statique. Chaque test crée ses pages et
 * les supprime.
 */
class PagesModelTest extends TestCase
{
    private $CI;
    private $model;
    private $ids = array();

    protected function setUp(): void
    {
        $this->CI = &get_instance();
        $this->CI->load->model('pages_model');
        $this->model = $this->CI->pages_model;
    }

    protected function tearDown(): void
    {
        foreach ($this->ids as $id) {
            $this->CI->db->where('id', $id)->delete('pages');
        }
    }

    private function creer($slug, $titre = 'Page de test')
    {
        $id = $this->model->create(array(
            'slug' => $slug, 'titre' => $titre, 'markdown' => '',
        ));
        $this->assertNotEmpty($id);
        $this->ids[] = $id;
        return $id;
    }

    /**
     * Scénario: L'adresse d'une page se déduit de son titre
     *   Étant donné un titre avec des accents, des majuscules et de la ponctuation
     *   Quand l'adresse de la page est proposée
     *   Alors elle ne contient que des minuscules sans accent, des chiffres et des tirets
     */
    public function testSlugLibre_NormaliseLeTitre()
    {
        $base = 'Aide-mémoire : Inscription à l\'Aéroclub 2027 ! ' . uniqid();

        $slug = $this->model->slug_libre($base);

        $this->assertRegExp(
            '/^aide-memoire-inscription-a-l-aeroclub-2027-[a-z0-9]+$/', $slug);
    }

    /**
     * Scénario: Deux pages n'ont jamais la même adresse
     *   Étant donné une page existante
     *   Quand une autre page reçoit le même titre
     *   Alors son adresse est suffixée pour rester unique
     *   Mais une page qui garde sa propre adresse la conserve
     */
    public function testSlugLibre_SuffixeUneAdressePrise()
    {
        $slug = 'test-slug-' . uniqid();
        $id = $this->creer($slug);

        $this->assertSame($slug . '-2', $this->model->slug_libre($slug));
        $this->assertSame($slug, $this->model->slug_libre($slug, $id));
    }

    /**
     * Scénario: Le texte d'une page garde ses emoji
     *   Étant donné une page dont le titre et le texte contiennent des emoji
     *   Quand elle est enregistrée puis relue
     *   Alors son titre et son texte sont intacts
     */
    public function testCreate_ConserveLesEmoji()
    {
        $slug = 'test-emoji-' . uniqid();
        $id = $this->model->create(array(
            'slug' => $slug, 'titre' => 'Consignes ✈️🛩', 'markdown' => "## 🔍 Étape\n",
        ));
        $this->ids[] = $id;

        $page = $this->model->get_by_slug($slug);

        $this->assertSame('Consignes ✈️🛩', $page['titre']);
        $this->assertSame("## 🔍 Étape\n", $page['markdown']);
    }

    /**
     * Scénario: L'administrateur choisit les rôles qui ont accès à une page
     *   Étant donné une page réservée
     *   Quand l'administrateur lui donne des rôles, avec un doublon
     *   Puis en change la liste
     *   Alors seuls les derniers rôles choisis ont accès, chacun une fois
     */
    public function testDefinirRoles_RemplaceLaListe()
    {
        $id = $this->creer('test-roles-' . uniqid());

        $this->model->definir_roles($id, array('ca', 'instructeur', 'ca'));
        $this->assertSame(array('ca', 'instructeur'), $this->model->roles($id));

        $this->model->definir_roles($id, array('tresorier'));
        $this->assertSame(array('tresorier'), $this->model->roles($id));
    }
}
