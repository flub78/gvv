<?php

use PHPUnit\Framework\TestCase;

/**
 * @feature Socle technique
 *
 * Carte de filtre commune aux listes, sur les séances de formation et les
 * tarifs d'un produit. Requêtes HTTP réelles (GvvTestHttp) ; le produit créé
 * est supprimé à la fin de chaque test.
 */
class CarteFiltreTest extends TestCase
{
    const SEANCES = 'formation_seances';

    private $db;
    private $cookie;
    private $produit;
    private $reference;

    protected function setUp(): void
    {
        $this->db = get_instance()->db;
        $this->cookie = GvvTestHttp::login();
        $this->reference = 'FILTRE' . getmypid() . '_' . mt_rand(1000, 9999);
    }

    protected function tearDown(): void
    {
        if ($this->produit) {
            $this->db->delete('tarifs', array('produit_id' => $this->produit));
            $this->db->delete('produits', array('id' => $this->produit));
        }
    }

    private function page($page)
    {
        $r = GvvTestHttp::get(GvvTestHttp::base_url() . $page, $this->cookie);
        $this->assertSame(200, $r['status'], $page);
        return $r['body'];
    }

    private function envoyer($page, array $criteres)
    {
        $r = GvvTestHttp::post(GvvTestHttp::base_url() . $page
            . '/filterValidation', $criteres, $this->cookie);
        $this->assertContains($r['status'], array(302, 303), $page);
    }

    private function filtrer($page, array $criteres)
    {
        $this->envoyer($page, $criteres + array('filtrer' => 1));
    }

    private function reinitialiser($page, array $criteres = array())
    {
        $this->envoyer($page, $criteres + array('ne_pas_filtrer' => 1));
    }

    /** Titre de la carte : son texte, et si elle est dépliée */
    private function carte($html)
    {
        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">' . $html);
        $titre = $dom->getElementById('filtre_titre');
        $this->assertNotNull($titre, 'carte de filtre');
        return array(trim($titre->textContent),
            $titre->getAttribute('aria-expanded') === 'true');
    }

    /** Un produit à deux prix : 10,11 en 2020 puis 20,22 en 2022 */
    private function creer_produit()
    {
        $compte = $this->db->select('id, club')->where('club >', 0)->limit(1)
            ->get('comptes')->row_array();
        $this->assertNotEmpty($compte, 'compte de produits');
        $this->db->insert('produits', array('reference' => $this->reference,
            'description' => $this->reference,
            'compte' => $compte['id'], 'club' => $compte['club']));
        $this->produit = (int) $this->db->insert_id();
        foreach (array('2020-01-01' => 10.11, '2022-01-01' => 20.22) as $d => $p) {
            $this->db->insert('tarifs', array('produit_id' => $this->produit,
                'date' => $d, 'prix' => $p));
        }
        GvvTestHttp::post(GvvTestHttp::base_url()
            . 'user_roles_per_section/set_section',
            array('section' => $compte['club']), $this->cookie);
    }

    /** Prix affichés dans la liste, parmi les deux du produit */
    private function prix_listes()
    {
        $html = $this->page('tarifs/page/' . $this->produit);
        return array_values(array_filter(array('10,11', '20,22'),
            function ($prix) use ($html) {
                return strpos($html, $prix) !== FALSE;
            }));
    }

    /**
     * Scénario: Le titre du filtre indique combien de critères sont actifs
     *   Étant donné une liste de séances non filtrée, dont le filtre est replié
     *   Quand l'instructeur choisit un critère, puis deux
     *   Alors le titre annonce un critère actif, puis deux
     *   Et le filtre est déplié
     */
    public function testNombreDeCriteresDansLeTitre()
    {
        $this->assertSame(array('Filtres', FALSE),
            $this->carte($this->page(self::SEANCES)));

        $this->filtrer(self::SEANCES, array('type' => 'libre', 'nature' => ''));
        $this->assertSame(array('Filtres1 critère actif', TRUE),
            $this->carte($this->page(self::SEANCES)));

        $this->filtrer(self::SEANCES,
            array('type' => 'libre', 'nature' => 'vol'));
        $this->assertSame(array('Filtres2 critères actifs', TRUE),
            $this->carte($this->page(self::SEANCES)));
    }

    /**
     * Scénario: Le filtre des séances est conservé jusqu'à sa réinitialisation
     *   Étant donné un instructeur qui a filtré les séances à partir d'une date
     *   Quand il consulte une autre page puis revient à la liste
     *   Alors la date choisie est toujours là
     *   Quand il réinitialise le filtre
     *   Alors la date est vide et le filtre est replié
     */
    public function testFiltreConservePuisReinitialise()
    {
        $criteres = array('date_debut' => '2024-06-01');
        $this->filtrer(self::SEANCES, $criteres);
        $this->page('welcome');
        $this->assertStringContainsString('value="2024-06-01"',
            $this->page(self::SEANCES));

        $this->reinitialiser(self::SEANCES, $criteres);
        $html = $this->page(self::SEANCES);
        $this->assertStringNotContainsString('2024-06-01', $html);
        $this->assertSame(array('Filtres', FALSE), $this->carte($html));
    }

    /** Libellé du choix affiché par un critère */
    private function choix_affiche($html, $id)
    {
        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">' . $html);
        foreach ($dom->getElementById($id)->getElementsByTagName('option')
            as $option) {
            if ($option->hasAttribute('selected')) {
                return trim($option->textContent);
            }
        }
        return NULL;
    }

    /**
     * Scénario: Le titre du filtre suit la langue du site
     *   Étant donné des textes en français, en anglais et en néerlandais
     *   Quand un ou plusieurs critères sont actifs
     *   Alors chaque langue a son titre, son décompte et ses boutons
     */
    public function testTextesDansToutesLesLangues()
    {
        $textes = array();
        foreach (array('french', 'english', 'dutch') as $langue) {
            $lang = array();
            include APPPATH . "language/$langue/gvv_lang.php";
            include APPPATH . "language/$langue/tarifs_lang.php";
            foreach (array('titre', 'appliquer', 'reinitialiser', 'un_actif',
                'du', 'au') as $cle) {
                $this->assertNotEmpty($lang["gvv_filtre_$cle"], $langue);
            }
            $textes[] = sprintf($lang['gvv_filtre_actifs'], 3);
            $this->assertStringContainsString('01/06/2024', sprintf(
                $lang['gvv_tarifs_title_list_au'], '01/06/2024'), $langue);
        }
        $this->assertSame(array('3 critères actifs', '3 active criteria',
            '3 actieve criteria'), $textes);
    }

    /**
     * Scénario: Un critère actif reste visible après un changement de section
     *   Étant donné un membre qui n'a de compte que dans une section
     *   Et une liste de séances filtrée sur ce membre dans cette section
     *   Quand l'instructeur passe dans une autre section
     *   Alors le titre annonce toujours un critère actif
     *   Et le nom de ce membre est toujours affiché dans le filtre
     */
    public function testCritereVisibleApresChangementDeSection()
    {
        $membre = $this->db->query("SELECT m.mlogin, m.mnom, m.mprenom,"
            . " MIN(c.club) AS section FROM membres m"
            . " JOIN comptes c ON c.pilote = m.mlogin AND c.codec = '411'"
            . " WHERE c.club > 0 AND m.mnom <> '' AND m.mprenom <> ''"
            . " GROUP BY m.mlogin HAVING COUNT(DISTINCT c.club) = 1"
            . " LIMIT 1")->row_array();
        $autre = $membre ? $this->db->select('id')
            ->where('id !=', $membre['section'])->limit(1)
            ->get('sections')->row_array() : NULL;
        if (!$autre) {
            $this->markTestSkipped("Pas de membre d'une seule section");
        }
        $nom = trim($membre['mnom'] . ' ' . $membre['mprenom']);

        foreach (array($membre['section'], $autre['id']) as $i => $section) {
            GvvTestHttp::post(GvvTestHttp::base_url()
                . 'user_roles_per_section/set_section',
                array('section' => $section), $this->cookie);
            if ($i == 0) {
                $this->filtrer(self::SEANCES,
                    array('pilote_id' => $membre['mlogin']));
            }
            $html = $this->page(self::SEANCES);
            $this->assertSame($nom, $this->choix_affiche($html,
                'filter_pilote'));
            $this->assertSame(array('Filtres1 critère actif', TRUE),
                $this->carte($html));
        }
    }

    /**
     * Scénario: Une valeur impossible à saisir n'est pas retenue
     *   Étant donné un instructeur sur la liste des séances
     *   Quand un critère reçoit plusieurs valeurs, une date inexistante ou un
     *     type de séance inconnu
     *   Alors la liste n'est pas filtrée et aucun critère n'est annoncé
     */
    public function testValeurImpossibleEcartee()
    {
        foreach (array(
            array('pilote_id' => array('x', 'y')),
            array('date_debut' => '2024-02-31'),
            array('date_fin' => 'x"0\'1'),
            array('type' => 'inconnu'),
        ) as $criteres) {
            $this->filtrer(self::SEANCES, $criteres);
            $this->assertSame(array('Filtres', FALSE),
                $this->carte($this->page(self::SEANCES)), key($criteres));
        }
    }

    /**
     * Scénario: Des guillemets dans un critère n'empêchent pas la liste
     *   Étant donné un instructeur sur la liste des séances
     *   Quand un critère contient des guillemets
     *   Alors la liste s'affiche sans erreur
     */
    public function testGuillemetsDansUnCritere()
    {
        foreach (array('pilote_id', 'instructeur_id', 'programme_id',
            'categorie_seance') as $critere) {
            $this->filtrer(self::SEANCES, array($critere => 'x"0\'1'));
            $this->assertStringContainsString('</html>',
                $this->page(self::SEANCES), $critere);
        }
    }

    /**
     * Scénario: Voir le tarif d'un produit applicable à une date
     *   Étant donné un produit qui a changé de prix en 2022
     *   Quand le trésorier demande les tarifs au 1er juin 2021
     *   Alors seul l'ancien prix est affiché
     *   Quand il les demande au 1er juin 2023
     *   Alors seul le nouveau prix est affiché
     *   Quand il réinitialise le filtre
     *   Alors les deux prix sont affichés
     */
    public function testTarifApplicableAUneDate()
    {
        $this->creer_produit();
        $id = array('produit_id' => $this->produit);

        $this->filtrer('tarifs', $id + array('filter_tarif_date' => '2021-06-01'));
        $this->assertSame(array('10,11'), $this->prix_listes());

        $this->filtrer('tarifs', $id + array('filter_tarif_date' => '2023-06-01'));
        $this->assertSame(array('20,22'), $this->prix_listes());

        $this->reinitialiser('tarifs', $id);
        $this->assertSame(array('10,11', '20,22'), $this->prix_listes());
    }

    /**
     * Scénario: Sans date choisie, tout l'historique des prix est affiché
     *   Étant donné un produit qui a changé de prix
     *   Quand le trésorier filtre sans choisir de date
     *   Alors les deux prix sont affichés et aucun critère n'est annoncé
     */
    public function testHistoriqueCompletSansDate()
    {
        $this->creer_produit();

        $this->filtrer('tarifs', array('produit_id' => $this->produit,
            'filter_tarif_date' => ''));
        $this->assertSame(array('10,11', '20,22'), $this->prix_listes());
        $this->assertSame(array('Filtres', FALSE),
            $this->carte($this->page('tarifs/page/' . $this->produit)));
    }

    /**
     * Scénario: Une date malformée ne vide pas la liste des tarifs
     *   Étant donné un produit qui a changé de prix
     *   Quand la date demandée n'est pas une date
     *   Alors les deux prix sont affichés et aucun critère n'est annoncé
     */
    public function testDateMalformee()
    {
        $this->creer_produit();
        foreach (array('abc', 'x"\'<b>y') as $date) {
            $this->filtrer('tarifs', array('produit_id' => $this->produit,
                'filter_tarif_date' => $date));
            $this->assertSame(array('10,11', '20,22'), $this->prix_listes());
            $this->assertSame(array('Filtres', FALSE),
                $this->carte($this->page('tarifs/page/' . $this->produit)));
        }
    }
}
