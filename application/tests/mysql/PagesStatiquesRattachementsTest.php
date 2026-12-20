<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/PagesStatiquesAccesTest.php';

/**
 * Utilisateur connecté fictif, pour la navigation qui s'adresse à
 * l'utilisateur courant.
 */
class PagesStatiquesSessionFictive
{
    public $user_id = NULL;

    public function is_logged_in()
    {
        return $this->user_id !== NULL;
    }

    public function get_user_id()
    {
        return $this->user_id;
    }
}

/**
 * @feature Pages statiques
 *
 * Rattachements des pages : validation de l'emplacement saisi par
 * l'administrateur, entrées de menu, cartes de tableau de bord et pages
 * trouvées par la recherche, selon la règle d'accès. Les pages sont créées
 * et supprimées par chaque test ; utilisateurs et rôles sont fictifs.
 */
class PagesStatiquesRattachementsTest extends TestCase
{
    const ADMIN = 1001;
    const INSTRUCTEUR = 1002;
    const MEMBRE = 1003;

    private $CI;
    private $auth_reelle;
    private $dx_reel;
    private $session;
    private $autorisation;
    private $ids = array();

    protected function setUp(): void
    {
        $this->CI = &get_instance();
        $this->CI->load->model('pages_model');
        $this->CI->load->model('pages_emplacements_model');
        $this->CI->load->library('pages_statiques');
        $this->auth_reelle = isset($this->CI->gvv_authorization)
            ? $this->CI->gvv_authorization : NULL;
        $this->dx_reel = isset($this->CI->dx_auth) ? $this->CI->dx_auth : NULL;
        $this->autorisation = new PagesStatiquesAutorisationFictive(array(
            self::ADMIN       => array('user', 'club-admin'),
            self::INSTRUCTEUR => array('user', 'instructeur'),
            self::MEMBRE      => array('user'),
        ));
        $this->CI->gvv_authorization = $this->autorisation;
        $this->session = new PagesStatiquesSessionFictive();
        $this->CI->dx_auth = $this->session;
    }

    protected function tearDown(): void
    {
        $this->CI->gvv_authorization = $this->auth_reelle;
        $this->CI->dx_auth = $this->dx_reel;
        foreach ($this->ids as $id) {
            // Rôles et emplacements suivent la page
            $this->CI->db->where('id', $id)->delete('pages');
        }
    }

    /**
     * Bibliothèque neuve : les entrées de menu sont calculées une fois par
     * requête, donc une fois par utilisateur.
     */
    private function lib($user_id)
    {
        $this->session->user_id = $user_id;
        $lib = new Pages_statiques();
        // Le constructeur recharge l'autorisation réelle
        $this->CI->gvv_authorization = $this->autorisation;
        return $lib;
    }

    private function page($etat, $acces, array $roles = array())
    {
        $slug = 'test-rattach-' . uniqid();
        $id = $this->CI->pages_model->create(array(
            'slug' => $slug, 'titre' => 'Page ' . $slug, 'markdown' => '',
            'etat' => $etat, 'acces' => $acces,
        ));
        $this->ids[] = $id;
        if ($roles) {
            $this->CI->pages_model->definir_roles($id, $roles);
        }
        return $this->CI->pages_model->get_by_slug($slug);
    }

    private function placer(array $page, array $emplacement)
    {
        $this->CI->pages_emplacements_model->create($emplacement + array(
            'page_id' => $page['id'], 'libelle' => 'Lien ' . $page['slug'],
            'ordre' => 0,
        ));
    }

    private function libelles(array $entrees, $cle)
    {
        return array_column($entrees, $cle);
    }

    /**
     * Scénario: Un emplacement incomplet est refusé
     *   Étant donné un administrateur qui place une page
     *   Quand il ne choisit ni menu connu ni libellé
     *   Alors l'emplacement est refusé en nommant chaque oubli
     *   Et une carte de tableau de bord sans tableau de bord connu est refusée aussi
     */
    public function testValider_EmplacementIncomplet_Refuse()
    {
        $lib = $this->lib(self::ADMIN);

        $res = $lib->valider_emplacement(array('type' => 'menu',
            'menu' => 'inconnu', 'libelle' => '  '));
        $this->assertSame(array('pages_emplacement_menu_requis',
            'pages_emplacement_libelle_requis'), $res['erreurs']);

        $res = $lib->valider_emplacement(array('type' => 'tableau_de_bord',
            'tableau_de_bord' => 'ailleurs', 'libelle' => 'Carte'));
        $this->assertSame(array('pages_emplacement_tableau_requis'),
            $res['erreurs']);
    }

    /**
     * Scénario: L'icône et la couleur d'un emplacement sont contrôlées
     *   Étant donné un administrateur qui place une page dans un menu
     *   Quand il indique l'icône avec son préfixe de style
     *   Alors l'icône est retenue sans ce préfixe
     *   Mais une icône qui n'est pas un nom d'icône est refusée
     *   Et une couleur hors de la liste proposée est refusée
     */
    public function testValider_IconeEtCouleur()
    {
        $lib = $this->lib(self::ADMIN);
        $base = array('type' => 'menu', 'menu' => 'aide',
            'libelle' => 'Aide-mémoire');

        $res = $lib->valider_emplacement($base + array('icone' => 'fas fa-book',
            'couleur' => 'text-success'));
        $this->assertArrayNotHasKey('erreurs', $res);
        $this->assertSame('fa-book', $res['donnees']['icone']);
        $this->assertSame('text-success', $res['donnees']['couleur']);

        $res = $lib->valider_emplacement($base + array(
            'icone' => 'fa-book" onclick="alert(1)', 'couleur' => 'bg-danger'));
        $this->assertSame(array('pages_emplacement_icone_invalide',
            'pages_emplacement_couleur_invalide'), $res['erreurs']);
    }

    /**
     * Scénario: Une carte de tableau de bord garde seulement ce qui la concerne
     *   Étant donné un administrateur qui place une page sur le tableau de bord Formation
     *   Quand il laisse la rubrique vide et qu'un menu reste sélectionné dans le formulaire
     *   Alors la carte est enregistrée sans menu et sans rubrique
     */
    public function testValider_CarteSansRubrique()
    {
        $res = $this->lib(self::ADMIN)->valider_emplacement(array(
            'type' => 'tableau_de_bord', 'menu' => 'membres',
            'tableau_de_bord' => 'formation', 'rubrique' => ' ',
            'libelle' => 'Consignes', 'ordre' => '3'));

        $this->assertArrayNotHasKey('erreurs', $res);
        $this->assertNull($res['donnees']['menu']);
        $this->assertNull($res['donnees']['rubrique']);
        $this->assertSame('formation', $res['donnees']['tableau_de_bord']);
        $this->assertSame(3, $res['donnees']['ordre']);
    }

    /**
     * Scénario: Une entrée de menu n'est montrée qu'à ceux qui peuvent lire la page
     *   Étant donné une page réservée aux instructeurs, placée dans le menu Membres
     *   Quand un instructeur affiche la barre de menu
     *   Alors l'entrée y figure et mène à la page
     *   Mais un membre sans ce rôle ne la voit pas
     *   Et un autre menu ne la montre pas
     */
    public function testEntreesMenu_SelonLeRole()
    {
        $page = $this->page('publiee', 'roles', array('instructeur'));
        $this->placer($page, array('type' => 'menu', 'menu' => 'membres'));
        $libelle = 'Lien ' . $page['slug'];

        $instructeur = $this->lib(self::INSTRUCTEUR);
        $entrees = $instructeur->entrees_menu('membres');
        $this->assertContains($libelle, $this->libelles($entrees, 'libelle'));
        $entree = $entrees[array_search($libelle,
            $this->libelles($entrees, 'libelle'))];
        $this->assertStringEndsWith('pages/' . $page['slug'], $entree['url']);
        $this->assertNotContains($libelle, $this->libelles(
            $instructeur->entrees_menu('aide'), 'libelle'));

        $this->assertNotContains($libelle, $this->libelles(
            $this->lib(self::MEMBRE)->entrees_menu('membres'), 'libelle'));
    }

    /**
     * Scénario: Une carte de tableau de bord suit la règle d'accès de sa page
     *   Étant donné une page réservée aux instructeurs, placée sur le tableau de bord Formation dans la rubrique « Consignes »
     *   Quand un instructeur ouvre ce tableau de bord
     *   Alors la carte y figure, rangée dans la rubrique « Consignes », et mène à la page
     *   Mais un membre sans ce rôle ne la voit pas
     */
    public function testCartes_SelonLeRole()
    {
        $page = $this->page('publiee', 'roles', array('instructeur'));
        $this->placer($page, array('type' => 'tableau_de_bord',
            'tableau_de_bord' => 'formation', 'rubrique' => 'Consignes'));
        $libelle = 'Lien ' . $page['slug'];

        $cartes = $this->lib(self::INSTRUCTEUR)->cartes('formation');
        $i = array_search($libelle, $this->libelles($cartes, 'title'));
        $this->assertNotFalse($i);
        $this->assertSame('Consignes', $cartes[$i]['section']);
        $this->assertSame('pages/' . $page['slug'], $cartes[$i]['url']);

        $this->assertNotContains($libelle, $this->libelles(
            $this->lib(self::MEMBRE)->cartes('formation'), 'title'));
    }

    /**
     * Scénario: Un brouillon placé n'apparaît dans aucune navigation
     *   Étant donné une page publique encore en brouillon, placée dans un menu et sur un tableau de bord
     *   Quand l'administrateur du club affiche le menu et ce tableau de bord
     *   Alors ni l'entrée ni la carte n'y figurent tant que la page n'est pas publiée
     */
    public function testBrouillonPlace_Invisible()
    {
        $page = $this->page('brouillon', 'public');
        $this->placer($page, array('type' => 'menu', 'menu' => 'aide'));
        $this->placer($page, array('type' => 'tableau_de_bord',
            'tableau_de_bord' => 'user'));
        $libelle = 'Lien ' . $page['slug'];

        $admin = $this->lib(self::ADMIN);
        $this->assertNotContains($libelle, $this->libelles(
            $admin->entrees_menu('aide'), 'libelle'));
        $this->assertNotContains($libelle, $this->libelles(
            $admin->cartes('user'), 'title'));
    }

    /**
     * Scénario: La recherche propose les pages placées nulle part
     *   Étant donné une page publiée ouverte aux membres et placée nulle part
     *   Et une autre page publiée, placée dans un menu
     *   Et une page réservée aux instructeurs, placée nulle part
     *   Et un brouillon placé nulle part
     *   Quand un membre cherche une page
     *   Alors seule la première lui est proposée par la recherche
     */
    public function testPagesSansEmplacement()
    {
        $libre = $this->page('publiee', 'connectes');
        $placee = $this->page('publiee', 'connectes');
        $this->placer($placee, array('type' => 'menu', 'menu' => 'aide'));
        $reservee = $this->page('publiee', 'roles', array('instructeur'));
        $brouillon = $this->page('brouillon', 'connectes');

        $titres = $this->libelles(
            $this->lib(self::MEMBRE)->pages_sans_emplacement(), 'titre');

        $this->assertContains($libre['titre'], $titres);
        $this->assertNotContains($placee['titre'], $titres);
        $this->assertNotContains($reservee['titre'], $titres);
        $this->assertNotContains($brouillon['titre'], $titres);
    }
}
