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

    /** Un compte ayant des écritures dans l'année en cours */
    private function compte_mouvemente()
    {
        $ligne = get_instance()->db
            ->query('SELECT compte1 FROM ecritures'
                . ' WHERE YEAR(date_op) = YEAR(CURDATE())'
                . ' GROUP BY compte1 HAVING MIN(date_op) < MAX(date_op)'
                . ' LIMIT 1')->row_array();
        if (!$ligne) {
            $this->markTestSkipped("Pas d'écritures à filtrer cette année");
        }
        return $ligne['compte1'];
    }

    /** Nombre d'écritures annoncé par le chargement d'un tableau */
    private function nombre_de_lignes($page)
    {
        $json = json_decode($this->page($page), TRUE);
        $this->assertIsArray($json, "Réponse illisible : $page");
        $this->assertArrayHasKey('iTotalDisplayRecords', $json, $page);
        return (int) $json['iTotalDisplayRecords'];
    }

    /**
     * Scénario: Un choix propre au journal n'annonce pas de filtre sur un relevé
     *   Étant donné un trésorier qui ne montre que les dépenses du journal
     *   Quand il ouvre le relevé d'un compte
     *   Alors le relevé n'annonce pas de filtre actif
     *   Et le journal l'annonce toujours
     */
    public function testChoixDuJournalSansEffetSurLeReleve()
    {
        $releve = 'compta/journal_compte/' . $this->compte_mouvemente();

        GvvTestHttp::get(GvvTestHttp::base_url() . 'compta/query/1',
            $this->cookie);

        $this->assertStringNotContainsString(self::ACTIF, $this->page($releve));
        $this->assertStringContainsString(self::ACTIF,
            $this->page('compta/page'));
    }

    /**
     * Scénario: Un choix propre au relevé n'annonce pas de filtre sur le journal
     *   Étant donné un trésorier qui ne montre que les débits d'un compte
     *   Quand il ouvre le grand journal
     *   Alors le journal n'annonce pas de filtre actif
     *   Et le relevé du compte l'annonce toujours
     */
    public function testChoixDuReleveSansEffetSurLeJournal()
    {
        $compte = $this->compte_mouvemente();

        $this->filtrer("compta/filterValidation/$compte",
            array('filter_debit' => 1));

        $this->assertStringNotContainsString(self::ACTIF,
            $this->page('compta/page'));
        $this->assertStringContainsString(self::ACTIF,
            $this->page("compta/journal_compte/$compte"));
    }

    /**
     * Scénario: Filtrer les écritures avec une date de fin seule
     *   Étant donné des écritures réparties sur l'année en cours
     *   Quand le trésorier ne donne qu'une date de fin
     *   Alors il voit les écritures du début de l'année jusqu'à cette date
     *   Et il en voit moins que sans filtre
     *   Et cela vaut pour le grand journal comme pour le relevé d'un compte
     */
    public function testDateDeFinSeule()
    {
        $compte = $this->compte_mouvemente();
        $debut = get_instance()->db
            ->query('SELECT MIN(date_op) AS d FROM ecritures'
                . ' WHERE YEAR(date_op) = YEAR(CURDATE())'
                . ' AND (compte1 = ? OR compte2 = ?)',
                array($compte, $compte))->row()->d;
        $fin = date('d/m/Y', strtotime($debut));
        $tableaux = array(
            'compta/ajax_page?iDisplayStart=0&iDisplayLength=10&sEcho=1',
            "compta/datatable_journal_compte/$compte?all=1",
        );
        $filtre = 'compta/JournalFilterValidation';

        foreach ($tableaux as $tableau) {
            $this->ne_pas_filtrer($filtre, array());
            $tout = $this->nombre_de_lignes($tableau);

            $this->filtrer($filtre, array(
                'filter_date' => date('01/01/Y'), 'date_end' => $fin));
            $attendu = $this->nombre_de_lignes($tableau);

            $this->filtrer($filtre, array(
                'filter_date' => '', 'date_end' => $fin));
            $this->assertSame($attendu, $this->nombre_de_lignes($tableau));
            $this->assertGreaterThan(0, $attendu);
            $this->assertLessThan($tout, $attendu);
        }
    }

    public static function criteres_libres()
    {
        return array(
            'date de début' => array('filter_date', array()),
            'date de fin' => array('date_end', array()),
            'premier code' => array('filter_code1', array()),
            'fin du premier code' => array('code1_end', array('filter_code1' => 6)),
            'second code' => array('filter_code2', array()),
            'fin du second code' => array('code2_end', array('filter_code2' => 7)),
            'montant minimum' => array('montant_min', array()),
            'montant maximum' => array('montant_max', array()),
        );
    }

    /**
     * Scénario: Une saisie contenant des guillemets reste une simple valeur
     *   Étant donné un trésorier sur le grand journal ou le relevé d'un compte
     *   Quand il saisit des guillemets ou une apostrophe dans un critère
     *   Alors les écritures se chargent sans erreur
     *
     * @dataProvider criteres_libres
     */
    public function testGuillemetsDansUnCritere($critere, array $autres)
    {
        $compte = $this->compte_mouvemente();

        $this->filtrer('compta/JournalFilterValidation',
            array($critere => '6"0\'1') + $autres);

        $this->nombre_de_lignes(
            'compta/ajax_page?iDisplayStart=0&iDisplayLength=10&sEcho=1');
        $this->nombre_de_lignes("compta/datatable_journal_compte/$compte?all=1");
        $this->assertStringContainsString('</html>',
            $this->page("compta/journal_compte/$compte"));
    }

    public static function criteres_libres_des_listes()
    {
        $pages = array(
            'vols avion' => array('vols_avion/filterValidation/page',
                array('vols_avion/page'),
                array('filter_date', 'date_end', 'filter_pilote',
                    'filter_machine', 'filter_aero', 'filter_dc', 'filter_vi',
                    'filter_prive')),
            'vols planeur' => array('vols_planeur/filterValidation',
                array('vols_planeur/page', 'vols_planeur/ajax_page'),
                array('filter_date', 'date_end', 'filter_pilote',
                    'filter_machine', 'filter_aero', 'filter_dc', 'filter_vi',
                    'filter_prive', 'filter_lanc')),
            'tickets' => array('tickets/filterValidation/page',
                array('tickets/page'),
                array('filter_date', 'date_end', 'filter_pilote')),
            'pompes' => array('pompes/filterValidation',
                array('pompes/page/0'),
                array('filter_date', 'date_end', 'filter_pilote')),
            'membres' => array('membre/filterValidation',
                array('membre/page'),
                array('filter_membre_actif', 'filter_categorie')),
            'avions' => array('avion/filterValidation',
                array('avion/page'),
                array('filter_machine_actif', 'filter_proprio')),
            'planeurs' => array('planeur/filterValidation',
                array('planeur/page'),
                array('filter_machine_actif', 'filter_proprio')),
        );
        $cas = array();
        foreach ($pages as $nom => list($action, $adresses, $criteres)) {
            foreach ($criteres as $critere) {
                $cas["$nom, $critere"] = array($action, $adresses, $critere);
            }
        }
        return $cas;
    }

    /**
     * Scénario: Des guillemets dans un critère n'empêchent pas la liste
     *   Étant donné une liste de vols, de tickets, de membres ou de machines
     *   Quand un critère de son filtre contient des guillemets
     *   Alors la liste s'affiche sans erreur
     *
     * @dataProvider criteres_libres_des_listes
     */
    public function testGuillemetsDansUnFiltreDeListe($action, array $adresses,
        $critere)
    {
        $this->filtrer($action, array($critere => 'x"0\'1', 'pnum' => 0));

        foreach ($adresses as $adresse) {
            $html = $this->page($adresse);
            if (strpos($adresse, 'ajax_page') !== FALSE) {
                $this->assertIsArray(json_decode($html, TRUE), $adresse);
            } else {
                $this->assertStringContainsString('</html>', $html, $adresse);
            }
        }
    }
}
