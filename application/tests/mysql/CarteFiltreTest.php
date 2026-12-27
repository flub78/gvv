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

    /**
     * Scénario: Un critère envoyé sous une forme inattendue est ignoré
     *   Étant donné un instructeur sur la liste des séances
     *   Quand un critère reçoit plusieurs valeurs ou des guillemets
     *   Alors la liste s'affiche sans erreur
     */
    public function testCritereInattendu()
    {
        foreach (array(array('x', 'y'), 'x"0\'1') as $valeur) {
            $this->filtrer(self::SEANCES,
                array('pilote_id' => $valeur, 'date_debut' => $valeur));
            $this->assertStringContainsString('</html>',
                $this->page(self::SEANCES));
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

        $this->filtrer('tarifs', $id + array('filter_tarif_date' => '01/06/2021'));
        $this->assertSame(array('10,11'), $this->prix_listes());

        $this->filtrer('tarifs', $id + array('filter_tarif_date' => '01/06/2023'));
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
     * Scénario: Une saisie malformée ne bloque pas la liste des tarifs
     *   Étant donné un produit et ses tarifs
     *   Quand la date demandée contient des guillemets ou des balises
     *   Alors la page s'affiche et la saisie n'est pas interprétée
     */
    public function testDateMalformee()
    {
        $this->creer_produit();
        $this->filtrer('tarifs', array('produit_id' => $this->produit,
            'filter_tarif_date' => 'x"\'<b>y'));
        $html = $this->page('tarifs/page/' . $this->produit);
        $this->assertStringContainsString('</html>', $html);
        $this->assertStringNotContainsString('<b>y', $html);
    }
}
