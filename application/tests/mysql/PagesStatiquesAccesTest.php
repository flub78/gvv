<?php

use PHPUnit\Framework\TestCase;

/**
 * Rôles détenus par des utilisateurs fictifs, toutes sections confondues.
 * Comme le système d'autorisation, l'administrateur du club a tous les rôles.
 */
class PagesStatiquesAutorisationFictive
{
    private $roles;

    public function __construct(array $roles)
    {
        $this->roles = $roles;
    }

    public function has_role($user_id, $role, $section_id = NULL)
    {
        $r = isset($this->roles[$user_id]) ? $this->roles[$user_id] : array();
        return in_array($role, $r, TRUE) || in_array('club-admin', $r, TRUE);
    }

    public function has_any_role($user_id, $roles, $section_id = NULL)
    {
        foreach ($roles as $role) {
            if ($this->has_role($user_id, $role, $section_id)) {
                return TRUE;
            }
        }
        return FALSE;
    }
}

/**
 * @feature Pages statiques
 *
 * Règle d'accès à une page statique et rendu de son contenu. Les pages sont
 * créées et supprimées par chaque test ; les rôles des utilisateurs sont
 * fictifs.
 */
class PagesStatiquesAccesTest extends TestCase
{
    const ADMIN = 1001;
    const INSTRUCTEUR = 1002;
    const MEMBRE = 1003;

    private $CI;
    private $lib;
    private $auth_reelle;
    private $ids = array();

    protected function setUp(): void
    {
        $this->CI = &get_instance();
        $this->CI->load->model('pages_model');
        $this->CI->load->library('pages_statiques');
        $this->lib = $this->CI->pages_statiques;
        $this->auth_reelle = isset($this->CI->gvv_authorization)
            ? $this->CI->gvv_authorization : NULL;
        $this->CI->gvv_authorization = new PagesStatiquesAutorisationFictive(array(
            self::ADMIN       => array('user', 'club-admin'),
            self::INSTRUCTEUR => array('user', 'instructeur'),
            self::MEMBRE      => array('user'),
        ));
    }

    protected function tearDown(): void
    {
        $this->CI->gvv_authorization = $this->auth_reelle;
        foreach ($this->ids as $id) {
            $this->CI->db->where('id', $id)->delete('pages');
        }
    }

    private function page($etat, $acces, array $roles = array(), $markdown = '')
    {
        $slug = 'test-acces-' . uniqid();
        $id = $this->CI->pages_model->create(array(
            'slug' => $slug, 'titre' => 'Page de test', 'markdown' => $markdown,
            'etat' => $etat, 'acces' => $acces,
        ));
        $this->ids[] = $id;
        if ($roles) {
            $this->CI->pages_model->definir_roles($id, $roles);
        }
        return $this->CI->pages_model->get_by_slug($slug);
    }

    /**
     * Scénario: Une page publique est lisible par tous
     *   Étant donné une page publiée et publique
     *   Quand un visiteur non connecté ou un membre l'ouvre
     *   Alors la page s'affiche
     */
    public function testAcces_PagePublique_OuverteATous()
    {
        $page = $this->page('publiee', 'public');

        $this->assertSame(Pages_statiques::OK, $this->lib->acces($page, NULL));
        $this->assertSame(Pages_statiques::OK, $this->lib->acces($page, self::MEMBRE));
    }

    /**
     * Scénario: Une page réservée aux membres demande la connexion
     *   Étant donné une page publiée réservée aux membres connectés
     *   Quand un visiteur non connecté l'ouvre
     *   Alors il est invité à se connecter
     *   Mais tout membre connecté la voit
     */
    public function testAcces_PageMembresConnectes()
    {
        $page = $this->page('publiee', 'connectes');

        $this->assertSame(Pages_statiques::CONNEXION, $this->lib->acces($page, NULL));
        $this->assertSame(Pages_statiques::OK, $this->lib->acces($page, self::MEMBRE));
    }

    /**
     * Scénario: Une page réservée à un rôle n'est montrée qu'à ce rôle
     *   Étant donné une page publiée réservée aux instructeurs
     *   Quand un instructeur l'ouvre, il la voit
     *   Et un membre sans ce rôle se la voit refuser
     *   Et un visiteur non connecté est invité à se connecter
     *   Et l'administrateur du club la voit aussi
     */
    public function testAcces_PageReserveeAUnRole()
    {
        $page = $this->page('publiee', 'roles', array('instructeur'));

        $this->assertSame(Pages_statiques::OK, $this->lib->acces($page, self::INSTRUCTEUR));
        $this->assertSame(Pages_statiques::REFUS, $this->lib->acces($page, self::MEMBRE));
        $this->assertSame(Pages_statiques::CONNEXION, $this->lib->acces($page, NULL));
        $this->assertSame(Pages_statiques::OK, $this->lib->acces($page, self::ADMIN));
    }

    /**
     * Scénario: Un brouillon n'est vu que de l'administrateur du club
     *   Étant donné une page publique encore en brouillon
     *   Quand un visiteur ou un membre l'ouvre
     *   Alors la page est introuvable pour lui
     *   Mais l'administrateur du club la voit
     */
    public function testAcces_Brouillon_SeulementAdministrateur()
    {
        $page = $this->page('brouillon', 'public');

        $this->assertSame(Pages_statiques::INTROUVABLE, $this->lib->acces($page, NULL));
        $this->assertSame(Pages_statiques::INTROUVABLE, $this->lib->acces($page, self::MEMBRE));
        $this->assertSame(Pages_statiques::OK, $this->lib->acces($page, self::ADMIN));
    }

    /**
     * Scénario: Une page inconnue est introuvable
     *   Quand quelqu'un ouvre l'adresse d'une page qui n'existe pas
     *   Alors la page est introuvable, même pour l'administrateur
     */
    public function testAcces_PageInconnue()
    {
        $this->assertSame(Pages_statiques::INTROUVABLE, $this->lib->acces(NULL, self::ADMIN));
    }

    /**
     * Scénario: Les images jointes s'affichent dans la page
     *   Étant donné une page qui cite une image jointe par son nom
     *   Et une image d'un autre site
     *   Quand la page est affichée
     *   Alors l'image jointe est servie par la page
     *   Et l'image de l'autre site est laissée telle quelle
     */
    public function testRendu_ImagesJointesRedirigees()
    {
        $page = $this->page('publiee', 'public', array(),
            "![Plan](plan-piste.png)\n\n![Logo](https://exemple.org/logo.png)\n");

        $html = $this->lib->rendu($page);

        $this->assertStringContainsString(
            'pages/image/' . $page['slug'] . '/plan-piste.png', $html);
        $this->assertStringContainsString('https://exemple.org/logo.png', $html);
    }

    /**
     * Scénario: Le contenu d'une page ne peut pas exécuter de script
     *   Étant donné une page dont le texte contient du HTML avec un script
     *   Et une image dont l'adresse remonte dans les répertoires
     *   Quand la page est affichée
     *   Alors le script apparaît comme du texte, sans être exécuté
     *   Et l'image n'est pas servie comme une image jointe
     */
    public function testRendu_NeutraliseLeHtmlEtLesChemins()
    {
        $page = $this->page('publiee', 'public', array(),
            "<script>alert(1)</script>\n\n![x](../../etc/passwd)\n");

        $html = $this->lib->rendu($page);

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('pages/image/', $html);
    }

    /**
     * Scénario: Les listes de tâches s'affichent avec des cases à cocher
     *   Étant donné une page avec une liste de pièces à fournir, l'une cochée
     *   Quand la page est affichée
     *   Alors chaque élément porte une case, cochée ou non
     */
    public function testRendu_CasesACocher()
    {
        $page = $this->page('publiee', 'public', array(),
            "- [ ] Certificat médical\n- [x] Photo\n");

        $html = $this->lib->rendu($page);

        $this->assertSame(2, substr_count($html, 'type="checkbox"'));
        $this->assertSame(1, substr_count($html, 'checked'));
    }
}
