<?php

use PHPUnit\Framework\TestCase;

/**
 * @feature Socle technique
 *
 * Filtres des listes : chaque page garde ses propres critères et annonce un
 * filtre actif seulement quand elle en applique un. Requêtes HTTP réelles
 * (GvvTestHttp), sans écriture en base ; chaque test a sa propre session.
 */
class FiltresListesTest extends TestCase
{
    const ACTIF = 'Filtre actif';

    private $cookie;

    protected function setUp(): void
    {
        $this->cookie = GvvTestHttp::login();
    }

    private function page($page)
    {
        $r = GvvTestHttp::get(GvvTestHttp::base_url() . $page, $this->cookie);
        $this->assertSame(200, $r['status'], $page);
        return $r['body'];
    }

    /** Envoie le formulaire de filtre d'une page avec l'un de ses boutons */
    private function envoyer($action, array $criteres, $bouton, $libelle)
    {
        $r = GvvTestHttp::post(GvvTestHttp::base_url() . $action,
            $criteres + array($bouton => $libelle), $this->cookie);
        $this->assertContains($r['status'], array(200, 302, 303), $action);
    }

    private function filtrer($action, array $criteres, $libelle = 'Filtrer')
    {
        $this->envoyer($action, $criteres, 'filtrer', $libelle);
    }

    private function ne_pas_filtrer($action, array $criteres)
    {
        $this->envoyer($action, $criteres, 'ne_pas_filtrer', 'Ne pas filtrer');
    }

    /** Valeur affichée dans un champ du formulaire de filtre */
    private function champ($html, $nom)
    {
        $this->assertSame(1, preg_match(
            '/<input[^>]*name="' . $nom . '"[^>]*>/', $html, $m), $nom);
        return preg_match('/value="([^"]*)"/', $m[0], $v) ? $v[1] : '';
    }

    /** Choix coché parmi les boutons radio d'un critère */
    private function choix($html, $nom)
    {
        preg_match_all('/<input[^>]*name="' . $nom . '"[^>]*>/', $html, $m);
        foreach ($m[0] as $radio) {
            if (strpos($radio, 'checked') !== FALSE
                && preg_match('/value="([^"]*)"/', $radio, $v)) {
                return $v[1];
            }
        }
        return NULL;
    }

    private static function dates()
    {
        return array('filter_date' => '01/06/2024', 'date_end' => '30/06/2024');
    }

    public static function pages_avec_dates()
    {
        return array(
            'vols planeur' => array('vols_planeur/filterValidation', 'vols_planeur/page'),
            'vols avion' => array('vols_avion/filterValidation/page', 'vols_avion/page'),
            'tickets' => array('tickets/filterValidation/page', 'tickets/page'),
            'pompes' => array('pompes/filterValidation', 'pompes/page/0'),
            'journal' => array('compta/JournalFilterValidation', 'compta/page'),
        );
    }

    /**
     * Scénario: Aucun filtre annoncé tant qu'on n'a rien filtré
     *   Étant donné un utilisateur qui vient de se connecter
     *   Quand il ouvre une liste qui montre tout par défaut
     *   Alors la page n'annonce pas de filtre actif
     *
     * @dataProvider pages_avec_dates
     */
    public function testPasDeFiltreApresConnexion($action, $page)
    {
        $this->assertStringNotContainsString(self::ACTIF, $this->page($page));
    }

    /**
     * Scénario: Filtrer par dates puis cesser de filtrer
     *   Étant donné une liste que l'on peut filtrer par dates
     *   Quand l'utilisateur filtre sur un mois
     *   Alors les dates choisies restent affichées et le filtre est annoncé
     *   Quand il choisit de ne plus filtrer
     *   Alors les dates sont vides et aucun filtre n'est annoncé
     *
     * @dataProvider pages_avec_dates
     */
    public function testFiltrerPuisNePasFiltrer($action, $page)
    {
        $this->filtrer($action, self::dates() + array('pnum' => 0));
        $html = $this->page($page);
        $this->assertStringContainsString(self::ACTIF, $html);
        $this->assertSame('01/06/2024', $this->champ($html, 'filter_date'));
        $this->assertSame('30/06/2024', $this->champ($html, 'date_end'));

        $this->ne_pas_filtrer($action, self::dates() + array('pnum' => 0));
        $html = $this->page($page);
        $this->assertStringNotContainsString(self::ACTIF, $html);
        $this->assertSame('', $this->champ($html, 'filter_date'));
        $this->assertSame('', $this->champ($html, 'date_end'));
    }

    /**
     * Scénario: Le filtre s'applique quelle que soit la langue du site
     *   Étant donné un site dont les boutons sont en français, en anglais
     *     ou en néerlandais
     *   Quand l'utilisateur utilise le bouton de filtre
     *   Alors le filtre est appliqué
     *
     * @dataProvider pages_avec_dates
     */
    public function testFiltrerDansToutesLesLangues($action, $page)
    {
        foreach (array('french', 'english', 'dutch') as $langue) {
            $lang = array();
            include APPPATH . "language/$langue/gvv_lang.php";

            $this->ne_pas_filtrer($action, array('pnum' => 0));
            $this->filtrer($action, self::dates() + array('pnum' => 0),
                $lang['gvv_str_select']);
            $this->assertSame('01/06/2024',
                $this->champ($this->page($page), 'filter_date'), $langue);
        }
    }

    /**
     * Scénario: Filtrer une liste ne change pas les autres
     *   Étant donné un utilisateur qui filtre une liste sur un mois
     *   Quand il ouvre une autre liste
     *   Alors celle-ci n'est pas filtrée
     *
     * @dataProvider pages_avec_dates
     */
    public function testFiltrePropreAChaquePage($action, $page)
    {
        $this->filtrer($action, self::dates() + array('pnum' => 0));

        foreach (self::pages_avec_dates() as $nom => $autre) {
            if ($autre[1] == $page) {
                continue;
            }
            $html = $this->page($autre[1]);
            $this->assertSame('', $this->champ($html, 'filter_date'), $nom);
            $this->assertStringNotContainsString(self::ACTIF, $html, $nom);
        }
    }

    public static function pages_des_actifs()
    {
        return array(
            'membres' => array('membre', 'filter_membre_actif'),
            'avions' => array('avion', 'filter_machine_actif'),
            'planeurs' => array('planeur', 'filter_machine_actif'),
        );
    }

    /**
     * Scénario: Les membres et machines actifs sont listés par défaut
     *   Étant donné un administrateur qui vient de se connecter
     *   Quand il ouvre la liste des membres, des avions ou des planeurs
     *   Alors seuls les éléments actifs sont demandés et le filtre est annoncé
     *   Et cela reste vrai après avoir cessé de filtrer une autre liste
     *   Quand il choisit de ne plus filtrer cette liste
     *   Alors tous les éléments sont demandés
     *
     * @dataProvider pages_des_actifs
     */
    public function testActifsParDefaut($liste, $critere)
    {
        $html = $this->page("$liste/page");
        $this->assertSame('2', $this->choix($html, $critere));
        $this->assertStringContainsString(self::ACTIF, $html);

        $this->ne_pas_filtrer('tickets/filterValidation/page', array());
        $this->assertSame('2', $this->choix($this->page("$liste/page"), $critere));

        $this->ne_pas_filtrer("$liste/filterValidation", array($critere => 2));
        $html = $this->page("$liste/page");
        $this->assertNotSame('2', $this->choix($html, $critere));
        $this->assertStringNotContainsString(self::ACTIF, $html);
    }

    /**
     * Scénario: Cocher toutes les sections revient à ne pas filtrer
     *   Étant donné un administrateur sur la liste des membres
     *   Quand il filtre en gardant tous les membres de toutes les sections
     *   Alors aucun filtre n'est annoncé et toutes les sections restent cochées
     */
    public function testToutesLesSections()
    {
        $sections = function ($html) {
            preg_match_all('/name="filter_sections\[\]"[^>]*value="(\d+)"([^>]*)/',
                $html, $m);
            return array_combine($m[1], array_map(function ($attributs) {
                return strpos($attributs, 'checked') !== FALSE;
            }, $m[2]));
        };
        $toutes = $sections($this->page('membre/page'));
        $this->assertNotEmpty($toutes);

        $this->filtrer('membre/filterValidation', array(
            'filter_membre_actif' => 0,
            'filter_sections' => array_keys($toutes)));

        $html = $this->page('membre/page');
        $this->assertStringNotContainsString(self::ACTIF, $html);
        $this->assertNotContains(FALSE, $sections($html));
    }

    /**
     * Scénario: Cesser de filtrer les tarifs d'un produit
     *   Étant donné les tarifs d'un produit, filtrés à une date
     *   Quand l'utilisateur choisit de ne plus filtrer
     *   Alors la date est vide et aucun filtre n'est annoncé
     */
    public function testNePasFiltrerLesTarifs()
    {
        $produit = get_instance()->db->select('id')->limit(1)
            ->get('produits')->row_array();
        if (!$produit) {
            $this->markTestSkipped('Aucun produit dans la base');
        }
        $page = 'tarifs/page/' . $produit['id'];
        $criteres = array('produit_id' => $produit['id'],
            'filter_tarif_date' => '01/06/2024', 'filter_tarif_public' => 0);

        $this->filtrer('tarifs/filterValidation', $criteres);
        $html = $this->page($page);
        $this->assertStringContainsString(self::ACTIF, $html);
        $this->assertSame('01/06/2024', $this->champ($html, 'filter_tarif_date'));

        $this->ne_pas_filtrer('tarifs/filterValidation', $criteres);
        $html = $this->page($page);
        $this->assertStringNotContainsString(self::ACTIF, $html);
        $this->assertSame('', $this->champ($html, 'filter_tarif_date'));
    }
}
