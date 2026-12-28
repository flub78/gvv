<?php

use PHPUnit\Framework\TestCase;

/**
 * @feature Socle technique
 *
 * Pages qui utilisent la carte de filtre commune et gardent leurs critères
 * en mémoire. Requêtes HTTP réelles (GvvTestHttp) ; les enregistrements créés
 * sont supprimés à la fin de chaque test.
 */
class CarteFiltrePagesTest extends TestCase
{
    private $db;
    private $cookie;
    private $prefixe;
    /** Enregistrements créés, seuls supprimés à la fin : (table, id[, clé]) */
    private $crees = array();

    protected function setUp(): void
    {
        $this->db = get_instance()->db;
        $this->cookie = GvvTestHttp::login();
        $this->prefixe = 'FILTRE' . getmypid() . '_' . mt_rand(1000, 9999);
    }

    protected function tearDown(): void
    {
        foreach ($this->crees as $cree) {
            $this->db->where(isset($cree[2]) ? $cree[2] : 'id', $cree[1])
                ->delete($cree[0]);
        }
    }

    private function page($page)
    {
        $r = GvvTestHttp::get(GvvTestHttp::base_url() . $page, $this->cookie);
        $this->assertSame(200, $r['status'], $page);
        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">' . $r['body']);
        return $dom;
    }

    /** Envoie le formulaire de la carte, à l'adresse que donne la page */
    private function envoyer($page, array $criteres)
    {
        $carte = $this->page($page)->getElementById('filtre');
        $this->assertNotNull($carte, "carte de filtre : $page");
        $adresse = $carte->getElementsByTagName('form')->item(0)
            ->getAttribute('action');
        // Le formulaire envoie aussi ses champs cachés
        foreach ($carte->getElementsByTagName('input') as $champ) {
            if ($champ->getAttribute('type') === 'hidden') {
                $criteres += array($champ->getAttribute('name')
                    => $champ->getAttribute('value'));
            }
        }
        $r = GvvTestHttp::post($adresse, $criteres, $this->cookie);
        $this->assertContains($r['status'], array(302, 303), $page);
        return $r;
    }

    private function filtrer($page, array $criteres)
    {
        return $this->envoyer($page, $criteres + array('filtrer' => 1));
    }

    private function titre(DOMDocument $dom)
    {
        return trim($dom->getElementById('filtre_titre')->textContent);
    }

    /** Valeur d'un champ de la carte : saisie, choisie ou cochée */
    private function valeur(DOMDocument $dom, $nom)
    {
        $champ = $dom->getElementById($nom);
        $this->assertNotNull($champ, $nom);
        if ($champ->getAttribute('type') === 'checkbox') {
            return $champ->hasAttribute('checked') ? '1' : '';
        }
        if ($champ->nodeName === 'input') {
            return $champ->getAttribute('value');
        }
        foreach ($champ->getElementsByTagName('option') as $option) {
            if ($option->hasAttribute('selected')) {
                return $option->getAttribute('value');
            }
        }
        return '';
    }

    /** Retient l'enregistrement qui vient d'être créé et donne son id */
    private function noter($table)
    {
        $id = (int) $this->db->insert_id();
        $this->crees[] = array($table, $id);
        return $id;
    }

    private function creer_acceptation($titre, $active)
    {
        $this->db->insert('acceptance_items', array(
            'title' => $this->prefixe . $titre, 'category' => 'document',
            'target_type' => 'external', 'active' => $active,
            'created_by' => 'testadmin', 'created_at' => date('Y-m-d H:i:s')));
        return $this->noter('acceptance_items');
    }

    private function creer_formulaire($nom)
    {
        $this->db->insert('forms', array('code' => $this->prefixe . $nom,
            'title' => $this->prefixe . $nom, 'status' => 'draft',
            'public_slug' => strtolower($this->prefixe . $nom)));
        return $this->noter('forms');
    }

    /** Compte de charges de la première section, rendue active */
    private function creer_compte()
    {
        $section = $this->db->select('id')->where('id !=', 0)->limit(1)
            ->get('sections')->row_array();
        $this->db->insert('comptes', array('nom' => $this->prefixe,
            'codec' => '606', 'actif' => 1, 'club' => $section['id'],
            'saisie_par' => 'testadmin'));
        $this->changer_section($section['id']);
        return $this->noter('comptes');
    }

    /** Remplace {acceptation}, {compte}… par un enregistrement créé */
    private function adresse($page)
    {
        if (strpos($page, '{compte}') !== FALSE) {
            return str_replace('{compte}', $this->creer_compte(), $page);
        }
        if (strpos($page, '{acceptation}') !== FALSE) {
            return str_replace('{acceptation}',
                $this->creer_acceptation('', 1), $page);
        }
        return strpos($page, '{formulaire}') === FALSE ? $page
            : str_replace('{formulaire}', $this->creer_formulaire(''), $page);
    }

    public static function pages()
    {
        return array(
            'séances théoriques' => array('formation_seances_theoriques',
                'date_debut', '2024-06-01'),
            'autorisations de solo' => array('formation_autorisations_solo',
                'eleve_id', 'abraracourcix'),
            'journal des autorisations' => array('authorization/audit_log',
                'action_type', 'revoke_role'),
            'paiements en ligne' => array('paiements_en_ligne/liste',
                'statut', 'failed'),
            'types de documents' => array('document_types/page',
                'scope', 'club'),
            'acceptations' => array('acceptance_admin/page',
                'filter_category', 'briefing'),
            'suivi d\'une acceptation' => array(
                'acceptance_admin/tracking/{acceptation}',
                'filter_status', 'refused'),
            'réponses à un formulaire' => array(
                'forms_admin/submissions/{formulaire}',
                'date_from', '2024-06-01'),
            'utilisateurs' => array('backend/users', 'etat', 'jamais'),
            'documents archivés' => array('archived_documents/page',
                'filter_expired', '1'),
            'carnets de route' => array('carnets_route/page',
                'carnet_date_debut', '2024-06-01'),
            'avions' => array('avion/page', 'filter_proprio', '2'),
            'planeurs' => array('planeur/page', 'filter_proprio', '2'),
            'membres' => array('membre/page', 'filter_25', '1'),
            'tickets' => array('tickets/page', 'filter_date', '2024-06-01'),
            'pompe' => array('pompes/page/1', 'date_end', '2024-06-01'),
            'vols de découverte' => array('vols_decouverte/page',
                'filter_type', 'done'),
            'cotisations' => array('licences/per_year', 'cotisation', 'unpaid'),
            'vols avion' => array('vols_avion/page', 'filter_dc', '1'),
            'vols planeur' => array('vols_planeur/page', 'filter_lanc', '3'),
            'grand journal' => array('compta/page', 'query', '1'),
            'relevé d\'un compte' => array('compta/journal_compte/{compte}',
                'filter_debit', '1'),
            'comptes' => array('comptes/page', 'filter_solde', '1'),
            'balance' => array('comptes/balance', 'filter_masked', '2'),
            'rapprochements existants' => array(
                'rapprochements/select_releve', 'startDate', '2024-06-01'),
        );
    }

    /** Les autres listes n'ont jamais eu de critères dans leur adresse */
    public static function pages_ouvertes_par_lien()
    {
        return array_diff_key(self::pages(), array_flip(array(
            'carnets de route', 'avions', 'planeurs', 'membres', 'tickets',
            'pompe', 'vols de découverte', 'vols avion', 'vols planeur',
            'grand journal', 'relevé d\'un compte', 'comptes', 'balance',
            'rapprochements existants')));
    }

    /**
     * Scénario: Le filtre d'une liste est conservé jusqu'à sa réinitialisation
     *   Étant donné une liste dont le filtre a été réinitialisé
     *   Quand l'utilisateur choisit un critère, puis quitte la liste et y revient
     *   Alors le critère est toujours choisi et le titre du filtre l'annonce
     *   Quand il réinitialise le filtre
     *   Alors le critère n'est plus choisi et rien n'est annoncé
     *
     * @dataProvider pages
     */
    public function testFiltreConservePuisReinitialise($page, $critere, $valeur)
    {
        $page = $this->adresse($page);
        $this->envoyer($page, array('ne_pas_filtrer' => 1));

        $this->filtrer($page, array($critere => $valeur));
        $this->page('welcome');
        $dom = $this->page($page);
        $this->assertSame($valeur, $this->valeur($dom, $critere));
        $this->assertSame('Filtres1 critère actif', $this->titre($dom));

        $this->envoyer($page, array($critere => $valeur, 'ne_pas_filtrer' => 1));
        $dom = $this->page($page);
        $this->assertNotSame($valeur, $this->valeur($dom, $critere));
        $this->assertSame('Filtres', $this->titre($dom));
    }

    /**
     * Scénario: Un lien contenant des critères filtre la liste
     *   Étant donné un favori vers une liste, avec un critère
     *   Quand l'utilisateur l'ouvre
     *   Alors le critère est choisi et le titre du filtre l'annonce
     *
     * @dataProvider pages_ouvertes_par_lien
     */
    public function testCriteresDansUnLien($page, $critere, $valeur)
    {
        $dom = $this->page($this->adresse($page) . "?$critere=$valeur");
        $this->assertSame($valeur, $this->valeur($dom, $critere));
        $this->assertSame('Filtres1 critère actif', $this->titre($dom));
    }

    public static function choix_libres()
    {
        return array(
            'séances théoriques' => array('formation_seances_theoriques',
                array('instructeur_id', 'participant_id', 'programme_id')),
            'autorisations de solo' => array('formation_autorisations_solo',
                array('eleve_id', 'instructeur_id')),
            'journal des autorisations' => array('authorization/audit_log',
                array('user_id')),
            'types de documents' => array('document_types/page',
                array('section_id')),
            'acceptations' => array('acceptance_admin/page',
                array('filter_archived_document_id')),
            'utilisateurs' => array('backend/users', array('role')),
            'documents archivés' => array('archived_documents/page',
                array('document_type_id', 'section_id', 'pilot_login',
                    'machine_immat')),
        );
    }

    /**
     * Scénario: Un lien malveillant n'introduit rien dans la page
     *   Étant donné un lien dont un critère contient des guillemets et une balise
     *   Quand l'utilisateur l'ouvre
     *   Alors la liste s'affiche et la balise n'est pas interprétée
     *
     * @dataProvider choix_libres
     */
    public function testLienMalveillant($page, array $criteres)
    {
        foreach ($criteres as $critere) {
            $dom = $this->page("$page?$critere="
                . rawurlencode('x"\'><i id="intrus">'));
            $this->assertNull($dom->getElementById('intrus'), $critere);
            $this->assertNotNull($dom->getElementById('filtre'), $critere);
        }
    }

    /**
     * Scénario: La période habituelle des paiements n'est pas un critère
     *   Étant donné un trésorier sur les paiements du mois en cours
     *   Quand il choisit un statut sans changer la période proposée
     *   Alors un seul critère est annoncé
     *   Quand il choisit aussi une autre date de début
     *   Alors deux critères sont annoncés
     */
    public function testPeriodeHabituelleDesPaiements()
    {
        $page = 'paiements_en_ligne/liste';
        $dom = $this->page($page);
        $criteres = array('statut' => 'completed',
            'date_from' => $this->valeur($dom, 'date_from'),
            'date_to' => $this->valeur($dom, 'date_to'));
        $this->assertSame(date('Y-m-01'), $criteres['date_from']);

        $this->filtrer($page, $criteres);
        $this->assertSame('Filtres1 critère actif',
            $this->titre($this->page($page)));

        $this->filtrer($page, array('date_from' => '2024-01-01') + $criteres);
        $this->assertSame('Filtres2 critères actifs',
            $this->titre($this->page($page)));
    }

    /**
     * Scénario: Ne lister que les demandes d'acceptation inactives
     *   Étant donné une demande active et une demande inactive
     *   Quand l'administrateur ne demande que les inactives
     *   Alors seule la demande inactive est affichée
     *   Quand il ne demande que les actives
     *   Alors seule la demande active est affichée
     */
    public function testAcceptationsInactives()
    {
        $this->creer_acceptation('_OUVERTE', 1);
        $this->creer_acceptation('_FERMEE', 0);

        foreach (array('no' => array(FALSE, TRUE),
            'yes' => array(TRUE, FALSE)) as $choix => $attendu) {
            $this->filtrer('acceptance_admin/page',
                array('filter_active' => $choix));
            $texte = $this->page('acceptance_admin/page')->textContent;
            $this->assertSame($attendu, array(
                strpos($texte, $this->prefixe . '_OUVERTE') !== FALSE,
                strpos($texte, $this->prefixe . '_FERMEE') !== FALSE), $choix);
        }
    }

    /**
     * Scénario: Cesser de limiter les acceptations à un document
     *   Étant donné les acceptations limitées à un document archivé
     *   Quand l'administrateur filtre aussi par catégorie
     *   Alors la limite à ce document est conservée
     *   Quand il suit le lien qui la retire
     *   Alors plus aucun critère n'est annoncé
     */
    public function testAcceptationsDUnDocument()
    {
        $page = 'acceptance_admin/page';
        $dom = $this->page($page . '?filter_archived_document_id=999999999');
        $caches = array();
        foreach ($dom->getElementById('filtre')
            ->getElementsByTagName('input') as $champ) {
            $caches[$champ->getAttribute('name')] = $champ->getAttribute('value');
        }
        $this->filtrer($page, array(
            'filter_archived_document_id' => $caches['filter_archived_document_id'],
            'filter_category' => 'briefing'));
        $dom = $this->page($page);
        $this->assertSame('Filtres2 critères actifs', $this->titre($dom));

        $lien = NULL;
        foreach ($dom->getElementsByTagName('a') as $a) {
            if (substr($a->getAttribute('href'), -28) === 'filter_archived_document_id=') {
                $lien = $a->getAttribute('href');
            }
        }
        $this->assertNotNull($lien, 'lien qui retire la limite');
        GvvTestHttp::get($lien, $this->cookie);
        $this->assertSame('Filtres', $this->titre($this->page($page)));
    }

    /**
     * Scénario: Filtrer les réponses d'un formulaire ne change pas les autres
     *   Étant donné deux formulaires
     *   Quand l'administrateur filtre les réponses du premier sur une période
     *   Alors les réponses du second ne sont pas filtrées
     */
    public function testReponsesPropresAChaqueFormulaire()
    {
        $a = 'forms_admin/submissions/' . $this->creer_formulaire('A');
        $b = 'forms_admin/submissions/' . $this->creer_formulaire('B');
        $this->filtrer($a, array('date_from' => '2024-06-01'));
        $this->assertSame('Filtres1 critère actif', $this->titre($this->page($a)));
        $this->assertSame('Filtres', $this->titre($this->page($b)));
    }

    /**
     * Scénario: Le lien vers les documents expirés ne montre qu'eux
     *   Étant donné un administrateur qui a choisi une portée de documents
     *   Quand il suit le lien vers les documents expirés
     *   Alors les documents expirés sont demandés
     *   Et la portée choisie est conservée
     */
    public function testLienVersLesDocumentsExpires()
    {
        $page = 'archived_documents/page';
        $this->filtrer($page, array('scope' => 'club'));
        $dom = $this->page($page . '?filter=expired');
        $this->assertSame('1', $this->valeur($dom, 'filter_expired'));
        $this->assertSame('club', $this->valeur($dom, 'scope'));
        $this->assertSame('Filtres2 critères actifs', $this->titre($dom));
    }

    private function changer_section($id)
    {
        GvvTestHttp::post(GvvTestHttp::base_url()
            . 'user_roles_per_section/set_section',
            array('section' => $id), $this->cookie);
    }

    /**
     * Scénario: Le retour d'une validation ne modifie pas le filtre
     *   Étant donné un administrateur qui n'a rien choisi dans le filtre
     *   Quand il revient aux documents après en avoir validé un
     *   Alors les documents à valider sont demandés et le filtre l'annonce
     *   Quand il change de section et rouvre la liste
     *   Alors les documents à valider ne sont plus demandés
     *   Et la liste suit la nouvelle section
     */
    public function testRetourDUneValidation()
    {
        $page = 'archived_documents/page';
        $sections = $this->db->select('id')->from('sections')
            ->where('id !=', 0)->limit(2)->get()->result_array();
        $this->assertCount(2, $sections);

        $this->changer_section($sections[0]['id']);
        $dom = $this->page($page . '?filter=pending');
        $this->assertSame('1', $this->valeur($dom, 'filter_pending'));
        $this->assertSame((string) $sections[0]['id'],
            $this->valeur($dom, 'section_id'));
        $this->assertSame('Filtres2 critères actifs', $this->titre($dom));

        $this->changer_section($sections[1]['id']);
        $dom = $this->page($page);
        $this->assertSame('', $this->valeur($dom, 'filter_pending'));
        $this->assertSame((string) $sections[1]['id'],
            $this->valeur($dom, 'section_id'));
        $this->assertSame('Filtres1 critère actif', $this->titre($dom));
    }

    public static function choix_fermes()
    {
        return array(
            'utilisateurs' => array('backend/users', 'role'),
            'journal des autorisations' => array('authorization/audit_log',
                'user_id'),
            'types de documents' => array('document_types/page', 'section_id'),
            'documents archivés' => array('archived_documents/page',
                'section_id'),
        );
    }

    /**
     * Scénario: Un lien périmé n'annonce pas de critère
     *   Étant donné un lien dont le critère désigne un choix disparu
     *   Quand l'utilisateur l'ouvre
     *   Alors la liste n'est pas filtrée et aucun critère n'est annoncé
     *
     * @dataProvider choix_fermes
     */
    public function testLienPerime($page, $critere)
    {
        $dom = $this->page("$page?$critere=99999999");
        $this->assertSame('', $this->valeur($dom, $critere));
        $this->assertSame('Filtres', $this->titre($dom));
    }

    /**
     * @feature Vols de découverte
     * Scénario: Filtrer les vols de découverte garde l'année choisie
     *   Étant donné un gestionnaire qui consulte les vols de découverte
     *     d'une année passée
     *   Quand il ne demande que les vols effectués
     *   Alors l'année consultée n'a pas changé
     */
    public function testAnneeDesVolsDeDecouverteConservee()
    {
        $annee = (string) (date('Y') - 1);
        $vendus = "Vendus en $annee";
        $texte = $this->page("vols_decouverte/page/$annee")->textContent;
        if (strpos($texte, 'Vendus en') === FALSE) {
            $this->markTestSkipped('Statistiques des ventes non affichées');
        }
        $this->assertStringContainsString($vendus, $texte);

        $this->filtrer('vols_decouverte/page', array('filter_type' => 'done'));
        $this->assertStringContainsString($vendus,
            $this->page('vols_decouverte/page')->textContent);
    }

    public static function periodes()
    {
        return array(
            'vols de découverte' => array('vols_decouverte/page',
                'startDate', 'endDate', array('filter_type' => 'todo')),
            'tickets' => array('tickets/page', 'filter_date', 'date_end',
                array('filter_pilote' => 'asterix')),
            'pompe' => array('pompes/page/1', 'filter_date', 'date_end',
                array('filter_pilote' => 'asterix')),
            'vols avion' => array('vols_avion/page', 'filter_date',
                'date_end', array('filter_dc' => '1')),
            'vols planeur' => array('vols_planeur/page', 'filter_date',
                'date_end', array('filter_dc' => '1')),
            'grand journal' => array('compta/page', 'filter_date',
                'date_end', array('query' => '2')),
        );
    }

    /**
     * Scénario: Une période à l'envers est refusée avec une explication
     *   Étant donné une liste que l'on peut filtrer sur une période
     *   Quand l'utilisateur demande une période dont la fin précède le début
     *   Alors un message lui explique l'erreur et la période est vide
     *   Et l'autre critère demandé en même temps est appliqué
     *
     * @dataProvider periodes
     */
    public function testPeriodeALEnvers($page, $debut, $fin, array $autre)
    {
        $this->filtrer($page, array($debut => '2024-06-30',
            $fin => '2024-06-01') + $autre);
        $dom = $this->page($page);
        $this->assertStringContainsString('doit être antérieure',
            $dom->textContent);
        $this->assertSame('', $this->valeur($dom, $debut));
        $this->assertSame('', $this->valeur($dom, $fin));
        $this->assertSame('Filtres1 critère actif', $this->titre($dom));
    }

    public static function pages_des_comptes()
    {
        return array(
            'tous les comptes' => array('comptes/page'),
            'une classe de comptes' => array('comptes/page/411'),
            'plusieurs classes, détaillées' => array('comptes/page/4/5/1'),
            'balance' => array('comptes/balance'),
            'balance d\'une classe' => array('comptes/balance/512'),
        );
    }

    /**
     * @feature Comptabilité
     * Scénario: Filtrer des comptes ramène à la page d'où l'on vient
     *   Étant donné un trésorier sur la liste des comptes ou sur la balance,
     *     pour toutes les classes de comptes ou une partie
     *   Quand il filtre les soldes, puis réinitialise le filtre
     *   Alors il revient chaque fois à la même page, pour les mêmes classes
     *
     * @dataProvider pages_des_comptes
     */
    public function testRetourALaMemePageDesComptes($page)
    {
        foreach (array('filtrer', 'ne_pas_filtrer') as $bouton) {
            $r = $this->envoyer($page,
                array('filter_solde' => '2', $bouton => 1));
            $this->assertStringEndsWith($page, $this->destination($r), $bouton);
        }
    }

    /**
     * @feature Comptabilité
     * Scénario: Les comptes masqués n'apparaissent que sur demande
     *   Étant donné un compte masqué et un compte qui ne l'est pas
     *   Quand le trésorier ouvre la liste des comptes
     *   Alors seul le compte non masqué est affiché
     *   Quand il demande tous les comptes
     *   Alors les deux sont affichés et son choix reste visible
     *   Quand il ne demande que les comptes masqués
     *   Alors seul le compte masqué est affiché
     */
    public function testComptesMasques()
    {
        $visible = $this->creer_compte();
        $masque = $this->creer_compte();
        $this->db->where('id', $masque)->update('comptes',
            array('masked' => 1));
        $affiches = function () use ($visible, $masque) {
            $html = $this->page('comptes/detail')->saveHTML();
            return array(
                strpos($html, "journal_compte/$visible\"") !== FALSE,
                strpos($html, "journal_compte/$masque\"") !== FALSE);
        };
        $this->assertSame(array(TRUE, FALSE), $affiches());

        $this->filtrer('comptes/page', array('filter_masked' => 'all'));
        $this->assertSame(array(TRUE, TRUE), $affiches());
        $dom = $this->page('comptes/page');
        $this->assertSame('all', $this->valeur($dom, 'filter_masked'));
        $this->assertStringContainsString('show', $dom
            ->getElementById('filtre_criteres')->getAttribute('class'));

        $this->filtrer('comptes/page', array('filter_masked' => '2'));
        $this->assertSame(array(FALSE, TRUE), $affiches());
    }

    /**
     * @feature Comptabilité
     * Scénario: Le journal et les relevés ne perdent pas leurs choix propres
     *   Étant donné un trésorier qui ne montre que les dépenses du journal
     *   Quand il filtre par montant le relevé d'un compte
     *   Alors le journal ne montre toujours que les dépenses, de ce montant
     */
    public function testChoixDuJournalConserve()
    {
        $releve = $this->adresse('compta/journal_compte/{compte}');
        $this->filtrer('compta/page', array('query' => '1'));
        $this->filtrer($releve, array('montant_min' => '10'));
        $this->assertSame('Filtres1 critère actif',
            $this->titre($this->page($releve)));

        $dom = $this->page('compta/page');
        $this->assertSame('1', $this->valeur($dom, 'query'));
        $this->assertSame('10', $this->valeur($dom, 'montant_min'));
        $this->assertSame('Filtres2 critères actifs', $this->titre($dom));
    }

    /**
     * @feature Saisie des vols
     * Scénario: Filtrer les vols avion par type donne les vols de ce type
     *   Étant donné un vol de chacun des types possibles
     *   Quand l'utilisateur choisit un type dans le filtre
     *   Alors seul le vol de ce type est dans la liste
     */
    public function testVolsAvionParType()
    {
        $machine = $this->db->select('macimmat')->limit(1)->get('machinesa')
            ->row_array();
        if (!$machine) {
            $this->markTestSkipped('Aucun avion dans la base');
        }
        $section = $this->db->select('id')->where('id !=', 0)->limit(1)
            ->get('sections')->row_array();
        $this->changer_section($section['id']);
        get_instance()->config->load('program');
        $types = get_instance()->config->item('categories_vol_avion');
        $this->assertNotEmpty($types);
        foreach (array_keys($types) as $type) {
            $this->db->insert('volsa', array('vadate' => date('Y-m-d'),
                'vapilid' => 'asterix', 'vamacid' => $machine['macimmat'],
                'vahdeb' => 9, 'vahfin' => 10, 'vacdeb' => 0, 'vacfin' => 1,
                'vaduree' => 1, 'vaatt' => 1,
                'vaobs' => $this->prefixe . "T{$type}T", 'vadc' => 0,
                'vacategorie' => $type, 'club' => $section['id'],
                'saisie_par' => 'testadmin'));
            $this->crees[] = array('volsa', (int) $this->db->insert_id(), 'vaid');
        }

        $liste = $this->page('vols_avion/page')->getElementById('filter_vi');
        $choix = array();
        foreach ($liste->getElementsByTagName('option') as $option) {
            $choix[$option->textContent] = $option->getAttribute('value');
        }
        foreach ($types as $type => $nom) {
            $this->filtrer('vols_avion/page', array(
                'filter_vi' => $choix[$nom], 'filter_pilote' => 'asterix'));
            preg_match_all('/' . $this->prefixe . 'T(\d+)T/',
                $this->exporter('vols_avion/csv'), $m);
            $this->assertSame(array((string) $type), $m[1], $nom);
        }
    }

    /**
     * @feature Vols de découverte
     * Scénario: Une date saisie l'emporte sur l'année consultée
     *   Étant donné un vol de découverte vendu cette année
     *   Et un gestionnaire qui consulte une année passée
     *   Quand il demande les vols vendus à partir du début de cette année
     *   Alors le vol est dans la liste
     */
    public function testDateHorsDeLAnneeConsultee()
    {
        $section = $this->db->select('id')->where('id !=', 0)->limit(1)
            ->get('sections')->row_array();
        $this->changer_section($section['id']);
        $this->db->insert('vols_decouverte', array(
            'date_vente' => date('Y-m-d'), 'club' => $section['id'],
            'product' => 'TEST', 'beneficiaire' => $this->prefixe,
            'saisie_par' => 'testadmin'));
        $this->noter('vols_decouverte');

        $dom = $this->page('vols_decouverte/page/' . (date('Y') - 1));
        $this->assertStringNotContainsString($this->prefixe, $dom->textContent);
        $this->filtrer('vols_decouverte/page',
            array('startDate' => date('Y-01-01')));
        $this->assertStringContainsString($this->prefixe,
            $this->page('vols_decouverte/page')->textContent);
    }

    /**
     * @feature Comptabilité
     * Scénario: Une saisie malveillante n'introduit rien dans les tickets
     *   Étant donné un administrateur sur la liste des tickets
     *   Quand le pilote demandé contient des guillemets et une balise
     *   Alors la liste s'affiche et la balise n'est pas interprétée
     */
    public function testSaisieMalveillanteDesTickets()
    {
        $this->filtrer('tickets/page',
            array('filter_pilote' => 'x"\'><i id="intrus">'));
        $dom = $this->page('tickets/page');
        $this->assertNotNull($dom->getElementById('filtre'));
        $this->assertNull($dom->getElementById('intrus'));
    }

    /**
     * @feature Membres
     * Scénario: L'export des membres suit le choix des sections
     *   Étant donné un administrateur qui exporte la liste des membres
     *   Quand il ne garde qu'une section où un membre n'a pas de compte
     *   Alors ce membre, inscrit ailleurs, n'est plus dans l'export
     *   Quand il réinitialise le filtre
     *   Alors l'export est de nouveau complet
     */
    public function testExportDesMembresParSection()
    {
        $export = function () {
            return substr_count(GvvTestHttp::get(GvvTestHttp::base_url()
                . 'membre/export/csv', $this->cookie)['body'], "\n");
        };
        $this->envoyer('membre/page', array('ne_pas_filtrer' => 1));
        $complet = $export();
        $sections = array();
        foreach ($this->page('membre/page')->getElementsByTagName('input') as $c) {
            if ($c->getAttribute('name') === 'filter_sections[]') {
                $sections[] = $c->getAttribute('value');
            }
        }
        $reduits = array();
        foreach ($sections as $section) {
            $this->filtrer('membre/page',
                array('filter_sections' => array($section)));
            $reduits[] = $export();
        }
        $this->assertLessThan($complet, min($reduits));
        $this->assertGreaterThan(1, min($reduits));

        $this->envoyer('membre/page', array('ne_pas_filtrer' => 1));
        $this->assertSame($complet, $export());
    }

    private function exporter($adresse)
    {
        $r = GvvTestHttp::get(GvvTestHttp::base_url() . $adresse,
            $this->cookie);
        $this->assertSame(200, $r['status'], $adresse);
        return $r['body'];
    }

    /** Nombre de lignes de données de la table d'une page */
    private function lignes(DOMDocument $dom, $classe)
    {
        $xpath = new DOMXPath($dom);
        return $xpath->query("//table[contains(@class, '$classe')]"
            . "//tr[td][not(ancestor::tfoot)]")
            ->length;
    }

    /** Textes d'un PDF, dont les pages sont compressées */
    private function textes($pdf)
    {
        $this->assertStringStartsWith('%PDF', $pdf);
        preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $flux);
        $textes = '';
        foreach ($flux[1] as $f) {
            $textes .= (string) @gzuncompress($f);
        }
        // Les textes y sont en UTF-16
        return str_replace("\0", '', $textes);
    }

    /** Cellules d'un classeur, ligne par ligne ; les dates en jj/mm/aaaa */
    private function cellules($xlsx)
    {
        $classeur = tempnam(sys_get_temp_dir(), 'filtre');
        file_put_contents($classeur, $xlsx);
        $zip = new ZipArchive();
        $ouvert = $zip->open($classeur);
        $textes = simplexml_load_string(
            (string) $zip->getFromName('xl/sharedStrings.xml'));
        $feuille = simplexml_load_string(
            (string) $zip->getFromName('xl/worksheets/sheet1.xml'));
        $zip->close();
        unlink($classeur);
        $this->assertTrue($ouvert);
        $lignes = array();
        foreach ($feuille->sheetData->row as $row) {
            $ligne = array();
            foreach ($row->c as $c) {
                $v = (string) $c->v;
                if ((string) $c['t'] === 's') {
                    $v = strip_tags($textes->si[(int) $v]->asXML());
                } elseif (is_numeric($v) && $v > 40000) {
                    // Jours depuis le 30/12/1899
                    $v = gmdate('d/m/Y', (int) (($v - 25569) * 86400));
                }
                $ligne[] = $v;
            }
            $lignes[] = $ligne;
        }
        return $lignes;
    }

    public static function periodes_de_releve()
    {
        $an = date('Y');
        return array(
            'début et fin' => array("$an-02-03", "$an-02-10",
                "03/02/$an", "10/02/$an"),
            'un seul jour' => array("$an-02-03", '',
                "03/02/$an", "03/02/$an"),
            'depuis le début de l\'année' => array('', "$an-02-10",
                "01/01/$an", "10/02/$an"),
        );
    }

    /**
     * @feature Comptabilité
     * Scénario: Le relevé de compte exporté indique la période choisie
     *   Étant donné un trésorier qui affiche le relevé d'un compte
     *   Quand il choisit une période, même sans en donner le début ou la fin
     *   Alors chaque format d'export indique en tête le début et la fin de
     *   cette période
     *
     * @dataProvider periodes_de_releve
     */
    public function testPeriodeDuReleveExporte($debut, $fin, $du, $au)
    {
        $compte = $this->creer_compte();
        $base = GvvTestHttp::base_url();
        GvvTestHttp::post($base . "compta/filterValidation/$compte",
            array('filter_date' => $debut, 'date_end' => $fin,
                'filtrer' => 1), $this->cookie);

        $textes = array();
        foreach (array('CSV', 'Xlsx', 'Pdf') as $format) {
            $r = GvvTestHttp::post($base . "compta/export/$compte",
                array('button' => $format), $this->cookie);
            $this->assertSame(200, $r['status'], $format);
            $textes[$format] = $r['body'];
        }
        $textes['Pdf'] = $this->textes($textes['Pdf']);
        $textes['Xlsx'] = implode("\n", array_map(function ($ligne) {
            return implode(' ', $ligne);
        }, $this->cellules($textes['Xlsx'])));
        foreach ($textes as $format => $texte) {
            $this->assertRegExp("~$du\D{1,20}Jusqu\D{1,20}$au~", $texte,
                $format);
        }
    }

    public static function criteres_des_membres()
    {
        return array(
            'actifs' => array(array('filter_membre_actif' => '2')),
            'inactifs' => array(array('filter_membre_actif' => '1')),
            'moins de 25 ans' => array(array('filter_25' => '1')),
            'validés' => array(array('filter_validation' => '2')),
            'inactifs de plus de 25 ans' => array(array(
                'filter_membre_actif' => '1', 'filter_25' => '2')),
        );
    }

    /**
     * @feature Membres
     * Scénario: L'export des membres ne contient que les membres filtrés
     *   Étant donné un administrateur sur la liste des membres
     *   Quand il la filtre, sur un ou plusieurs critères
     *   Alors l'export contient autant de membres que la liste affichée
     *
     * @dataProvider criteres_des_membres
     */
    public function testExportDesMembresFiltres($criteres)
    {
        $this->filtrer('membre/page', $criteres);
        $affiches = $this->lignes($this->page('membre/page'), 'datatable_style');
        // Une ligne d'en-tête
        $this->assertSame($affiches,
            substr_count($this->exporter('membre/export/csv'), "\n") - 1);
    }

    /**
     * @feature Membres
     * Scénario: Tous les formats d'export suivent le filtre des membres
     *   Étant donné un membre actif et un membre inactif
     *   Quand l'administrateur ne garde que les membres inactifs
     *   Alors chaque export contient le membre inactif
     *   Et aucun ne contient le membre actif
     */
    public function testFormatsDExportDesMembres()
    {
        // Lettres seules : retrouvées telles quelles dans chaque format
        $suffixe = strtr((string) mt_rand(1000, 9999), '0123456789',
            'ABCDEFGHIJ');
        $noms = array('INACTIF' . $suffixe, 'PRESENT' . $suffixe);
        foreach ($noms as $actif => $nom) {
            $this->db->insert('membres', array('mlogin' => strtolower($nom),
                'mnom' => $nom, 'mprenom' => 'Test', 'actif' => $actif));
            $this->crees[] = array('membres', strtolower($nom), 'mlogin');
        }
        $this->filtrer('membre/page', array('filter_membre_actif' => '1'));

        $csv = $this->exporter('membre/export/csv');
        $pdf = $this->textes($this->exporter('membre/export/pdf'));
        $classeur = tempnam(sys_get_temp_dir(), 'filtre');
        file_put_contents($classeur, $this->exporter('membre/export/xlsx'));
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($classeur));
        $xlsx = $zip->getFromName('xl/sharedStrings.xml')
            . $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        unlink($classeur);

        foreach (compact('csv', 'pdf', 'xlsx') as $format => $contenu) {
            $this->assertTrue(strpos($contenu, $noms[0]) !== FALSE,
                "$format : inactif");
            $this->assertTrue(strpos($contenu, $noms[1]) === FALSE,
                "$format : actif");
        }
    }

    /**
     * @feature Comptabilité
     * Scénario: L'export de la balance suit le filtre des soldes
     *   Étant donné un trésorier sur la balance des comptes
     *   Quand il ne garde que les comptes débiteurs, créditeurs ou soldés
     *   Alors l'export contient autant de comptes que la liste affichée
     *   Et la même chose vaut quand il ne demande que les comptes masqués
     */
    public function testExportDeLaBalanceFiltree()
    {
        $page = 'comptes/detail';
        $affiches = array();
        foreach (array(array(), array('filter_solde' => '1'),
            array('filter_solde' => '3'), array('filter_solde' => '4'),
            array('filter_masked' => '2')) as $criteres) {
            GvvTestHttp::post(GvvTestHttp::base_url()
                . 'comptes/filterValidation',
                $criteres + array('filtrer' => 1), $this->cookie);
            $n = $this->lignes($this->page($page), 'searchable_nosort');
            // L'export a un titre et un en-tête, la page une ligne de solde
            $this->assertSame($n - 1, substr_count(
                $this->exporter('comptes/balance_csv'), "\n") - 2,
                json_encode($criteres));
            $affiches[] = $n;
        }
        $this->assertLessThan($affiches[0], $affiches[1]);
        $this->assertGreaterThan(0, $affiches[1]);
    }

    /**
     * @feature Paiements en ligne
     * Scénario: L'export des paiements suit le type choisi
     *   Étant donné un paiement générique et un paiement d'un autre type
     *   Quand le trésorier ne garde que les paiements génériques
     *   Alors l'export contient le premier et pas le second
     */
    public function testExportDesPaiementsParType()
    {
        $section = $this->db->select('id')->where('id !=', 0)->limit(1)
            ->get('sections')->row_array();
        $payeur = $this->db->select('id')->where('username', 'testadmin')
            ->get('users')->row_array();
        foreach (array('paiement_generique', 'autre') as $type) {
            $this->db->insert('paiements_en_ligne', array(
                'user_id' => $payeur['id'], 'montant' => 1, 'plateforme' => 'helloasso',
                'club' => $section['id'], 'statut' => 'pending',
                'transaction_id' => $this->prefixe . $type,
                'date_demande' => date('Y-m-d H:i:s'),
                'metadata' => json_encode(array('type' => $type)),
                'created_by' => 'testadmin'));
            $this->noter('paiements_en_ligne');
        }
        $page = 'paiements_en_ligne/liste';
        $exporter = function () use ($page) {
            foreach ($this->page($page)->getElementsByTagName('a') as $lien) {
                if (strpos($lien->getAttribute('href'), 'liste_csv')) {
                    return GvvTestHttp::get($lien->getAttribute('href'),
                        $this->cookie)['body'];
                }
            }
            $this->fail("lien d'export");
        };
        $csv = $exporter();
        $this->assertStringContainsString($this->prefixe . 'autre', $csv);

        $this->filtrer($page, array('type' => 'paiement_generique'));
        $csv = $exporter();
        $this->assertStringContainsString(
            $this->prefixe . 'paiement_generique', $csv);
        $this->assertStringNotContainsString($this->prefixe . 'autre', $csv);
    }

    public static function listes_exportables()
    {
        $dates = array('filter_date' => '2020-01-01');
        return array(
            'avions' => array('avion', array('filter_machine_actif' => '2')),
            'planeurs' => array('planeur', array('filter_machine_actif' => '2')),
            'membres' => array('membre', array('filter_25' => '2')),
            'tickets' => array('tickets', $dates),
            'vols de découverte' => array('vols_decouverte',
                array('startDate' => '2020-01-01'), 'filter'),
            'vols avion' => array('vols_avion', array('filter_dc' => '1'),
                'filterValidation/1'),
            'vols planeur' => array('vols_planeur', array('filter_dc' => '1')),
            'comptes' => array('comptes', array('filter_solde' => '1')),
            'journal' => array('compta', array('montant_min' => '1'),
                'JournalFilterValidation'),
            'cotisations' => array('licences', array('cotisation' => 'paid'),
                'per_year', 'per_year'),
        );
    }

    /**
     * @feature Exports
     * Scénario: Exporter une liste filtrée demande une confirmation
     *   Étant donné une liste qui peut être exportée
     *   Quand un filtre est actif
     *   Alors tous ses exports avertissent que seules les données filtrées
     *   seront exportées
     *   Quand le filtre est réinitialisé
     *   Alors les exports ne demandent plus rien
     *
     * @dataProvider listes_exportables
     */
    public function testAvertissementDExport($controleur, $criteres,
        $envoi = 'filterValidation', $page = 'page')
    {
        $compter = function () use ($controleur, $page) {
            $xpath = new DOMXPath($this->page("$controleur/$page"));
            $boutons = "//*[self::a or self::input][normalize-space(.)='%1\$s'"
                . " or @value='%1\$s']";
            $n = array();
            foreach (array('CSV', 'Xlsx', 'Pdf') as $format) {
                $n[] = $xpath->query(sprintf($boutons, $format))->length;
                $n[] = $xpath->query("//*[@data-export-filtre]"
                    . sprintf($boutons, $format))->length;
            }
            return $n;
        };
        $adresse = GvvTestHttp::base_url() . "$controleur/$envoi";
        GvvTestHttp::post($adresse, $criteres + array('filtrer' => 1),
            $this->cookie);
        $this->assertSame(array(1, 1, 1, 1, 1, 1), $compter());
        GvvTestHttp::post($adresse, array('ne_pas_filtrer' => 1),
            $this->cookie);
        $this->assertSame(array(1, 0, 1, 0, 1, 0), $compter());
    }

    /**
     * Scénario: Filtrer une pompe ramène à cette pompe
     *   Étant donné un club qui a deux pompes
     *   Quand l'utilisateur filtre les mouvements de la seconde
     *   Alors il revient à la liste de la seconde pompe
     */
    public function testRetourALaMemePompe()
    {
        $r = $this->filtrer('pompes/page/1', array('filter_date' => '2024-06-01'));
        $this->assertStringEndsWith('pompes/page/1', $this->destination($r));
    }

    /** Adresse où une réponse redirige */
    private function destination($r)
    {
        $this->assertSame(1, preg_match('/^Location:\s*(\S+)/mi',
            is_array($r['headers']) ? implode("\n", $r['headers'])
                : $r['headers'], $m), 'redirection');
        return $m[1];
    }

    /**
     * @feature Comptabilité
     * Scénario: Un pilote ne voit que ses propres tickets
     *   Étant donné un pilote sans responsabilité dans le club
     *   Et un autre pilote qui a acheté des tickets
     *   Quand le premier tente de filtrer la liste sur l'autre pilote
     *   Alors les tickets de l'autre pilote ne lui sont pas montrés
     */
    public function testTicketsDUnAutrePilote()
    {
        $type = $this->db->select('id')->limit(1)->get('type_ticket')
            ->row_array();
        $section = $this->db->select('id')->where('id !=', 0)->limit(1)
            ->get('sections')->row_array();
        if (!$type) {
            $this->markTestSkipped('Aucun type de ticket');
        }
        $this->db->insert('tickets', array('date' => date('Y-m-d'),
            'pilote' => 'panoramix', 'quantite' => 1, 'type' => $type['id'],
            'club' => $section['id'],
            'description' => $this->prefixe, 'saisie_par' => 'testadmin'));
        $this->noter('tickets');

        $lignes = function ($cookie) {
            return GvvTestHttp::get(GvvTestHttp::base_url() . 'tickets/page',
                $cookie)['body'];
        };
        $envoi = array('filter_pilote' => 'panoramix', 'filtrer' => 1);
        $adresse = GvvTestHttp::base_url() . 'tickets/filterValidation';

        // Le CA, lui, le voit : le ticket est bien dans la liste
        $this->changer_section($section['id']);
        GvvTestHttp::post($adresse, $envoi, $this->cookie);
        $this->assertStringContainsString($this->prefixe, $lignes($this->cookie));

        $pilote = GvvTestHttp::login('asterix');
        GvvTestHttp::post(GvvTestHttp::base_url()
            . 'user_roles_per_section/set_section',
            array('section' => $section['id']), $pilote);
        GvvTestHttp::post($adresse, $envoi, $pilote);
        $html = $lignes($pilote);
        $this->assertStringContainsString('id="filtre"', $html);
        $this->assertStringNotContainsString($this->prefixe, $html);
    }

    /**
     * @feature Cotisations et licences
     * Scénario: Ne lister que les membres à jour, ou pas, de cotisation
     *   Étant donné tous les membres du club pour une année
     *   Quand l'administrateur ne demande que les cotisations payées
     *   Alors toutes les cotisations affichées sont payées
     *   Quand il ne demande que les cotisations non payées
     *   Alors aucune cotisation affichée n'est payée
     *   Et les deux listes réunies donnent tous les membres
     */
    public function testCotisationsPayeesOuNon()
    {
        $page = 'licences/per_year';
        $compte = function ($choix) use ($page) {
            $this->filtrer($page, array('cotisation' => $choix));
            $n = array(0, 0);
            foreach ($this->page($page)->getElementsByTagName('input') as $c) {
                if ($c->getAttribute('class') === 'detail-checkbox'
                    && $c->getAttribute('data-type') === '0') {
                    $n[$c->hasAttribute('checked') ? 1 : 0]++;
                }
            }
            return $n;
        };
        list($non, $oui) = $compte('');
        $this->assertGreaterThan(0, $non + $oui);
        $this->assertSame(array(0, $oui), $compte('paid'));
        $this->assertSame(array($non, 0), $compte('unpaid'));
    }

    /**
     * @feature Cotisations et licences
     * Scénario: Les années récentes ne sont pas un critère
     *   Étant donné la vue des cotisations sur les années proposées
     *   Quand l'administrateur filtre sans les changer
     *   Alors aucun critère n'est annoncé
     *   Quand il saisit les années à l'envers
     *   Alors les années affichées vont quand même de la première à la dernière
     */
    public function testAnneesDesCotisations()
    {
        $page = 'licences/per_year';
        $dom = $this->page($page);
        $annees = array('annee_min' => $this->valeur($dom, 'annee_min'),
            'annee_max' => $this->valeur($dom, 'annee_max'));
        $this->assertLessThan($annees['annee_max'], $annees['annee_min']);
        $this->filtrer($page, $annees);
        $this->assertSame('Filtres', $this->titre($this->page($page)));

        $colonnes = function ($dom) {
            return $dom->getElementById('total-row')
                ->getElementsByTagName('th')->length;
        };
        $attendu = $colonnes($this->page($page));
        $this->filtrer($page, array('annee_min' => $annees['annee_max'],
            'annee_max' => $annees['annee_min']));
        $this->assertSame($attendu, $colonnes($this->page($page)));
    }

    /**
     * @feature Alarmes et notifications
     * Scénario: Les alarmes suivent la section active jusqu'à un autre choix
     *   Étant donné un membre dont une section est active
     *   Quand il ouvre ses alarmes
     *   Alors cette section est choisie et le filtre l'annonce
     *   Quand il réinitialise le filtre
     *   Alors toutes les sections sont demandées, même s'il quitte la page
     *   Quand il choisit une section
     *   Alors elle reste choisie quand il revient
     */
    public function testSectionDesAlarmes()
    {
        $this->cookie = GvvTestHttp::login('asterix');
        $page = 'mes_alarmes';
        $section = $this->valeur($this->page($page), 'section');
        $this->assertNotSame('', $section);
        $this->assertSame('Filtres1 critère actif',
            $this->titre($this->page($page)));

        $this->envoyer($page, array('ne_pas_filtrer' => 1));
        $this->page('welcome');
        $dom = $this->page($page);
        $this->assertSame('', $this->valeur($dom, 'section'));
        $this->assertSame('Filtres', $this->titre($dom));

        $this->filtrer($page, array('section' => $section));
        $this->page('welcome');
        $this->assertSame($section,
            $this->valeur($this->page($page), 'section'));
    }

    /**
     * @feature Alarmes et notifications
     * Scénario: Filtrer les alarmes d'un membre garde ce membre affiché
     *   Étant donné un administrateur qui consulte les alarmes d'un membre
     *   Quand il filtre ces alarmes
     *   Alors les alarmes du même membre sont toujours affichées
     */
    public function testAlarmesDUnAutreMembre()
    {
        $this->cookie = GvvTestHttp::login('panoramix');
        $r = $this->filtrer('mes_alarmes?membre=asterix', array());
        $this->assertStringContainsString('mes_alarmes?membre=asterix',
            $this->destination($r));
    }

    public static function listes_des_vols()
    {
        return array('vols avion' => array('vols_avion/page'),
            'vols planeur' => array('vols_planeur/page'));
    }

    /**
     * @feature Saisie des vols
     * Scénario: Un simple membre peut filtrer les vols qu'il voit
     *   Étant donné un membre sans responsabilité, sur la liste des vols
     *   Quand il choisit un critère et filtre la liste
     *   Alors la liste est réaffichée avec son critère
     *   Quand il réinitialise le filtre
     *   Alors aucun critère n'est annoncé
     *
     * @dataProvider listes_des_vols
     */
    public function testMembreFiltreLesVols($page)
    {
        $this->cookie = GvvTestHttp::login('asterix');
        $r = $this->filtrer($page, array('filter_dc' => '1'));
        $this->assertStringEndsWith($page, $this->destination($r));
        $dom = $this->page($page);
        $this->assertSame('1', $this->valeur($dom, 'filter_dc'));
        $this->assertSame('Filtres1 critère actif', $this->titre($dom));

        $this->envoyer($page, array('ne_pas_filtrer' => 1));
        $this->assertSame('Filtres', $this->titre($this->page($page)));
    }

    /**
     * @feature Saisie des vols
     * Scénario: Le lieu reste choisi quand on filtre aussi sur un pilote
     *   Étant donné un utilisateur sur la liste des vols planeur
     *   Quand il choisit un pilote et un lieu
     *   Alors les deux choix restent visibles dans le filtre
     */
    public function testPiloteEtLieuDesVolsPlaneur()
    {
        $terrain = $this->db->select('oaci')->limit(1)->get('terrains')
            ->row_array();
        if (!$terrain) {
            $this->markTestSkipped('Aucun terrain dans la base');
        }
        $this->filtrer('vols_planeur/page', array(
            'filter_pilote' => 'asterix', 'filter_aero' => $terrain['oaci']));
        $dom = $this->page('vols_planeur/page');
        $this->assertSame('asterix', $this->valeur($dom, 'filter_pilote'));
        $this->assertSame($terrain['oaci'],
            $this->valeur($dom, 'filter_aero'));
        $this->assertSame('Filtres2 critères actifs', $this->titre($dom));
    }

    /**
     * @feature Saisie des vols
     * Scénario: Un membre consulte les vols d'un autre pilote
     *   Étant donné un membre sans responsabilité
     *   Quand il ouvre un lien vers les vols planeur d'un autre pilote
     *   Alors la liste est filtrée sur ce pilote
     */
    public function testVolsPlaneurDUnAutrePilote()
    {
        $this->cookie = GvvTestHttp::login('asterix');
        $r = GvvTestHttp::get(GvvTestHttp::base_url()
            . 'vols_planeur/vols_du_pilote/panoramix', $this->cookie);
        $this->assertStringEndsWith('vols_planeur/page',
            $this->destination($r));
        $this->assertSame('panoramix', $this->valeur(
            $this->page('vols_planeur/page'), 'filter_pilote'));
    }

    /**
     * @feature Comptabilité
     * Scénario: Filtrer son compte d'une autre section y ramène
     *   Étant donné un membre qui a un compte dans deux sections
     *   Et qui consulte celui de la section où il ne travaille pas
     *   Quand il filtre ce relevé
     *   Alors le relevé du même compte est affiché, avec son critère
     */
    public function testFiltreDuCompteDUneAutreSection()
    {
        $this->cookie = GvvTestHttp::login('asterix');
        $sections = $this->db->query('SELECT DISTINCT section_id AS id'
            . ' FROM user_roles_per_section r JOIN users u ON u.id = r.user_id'
            . " WHERE u.username = 'asterix' AND r.revoked_at IS NULL"
            . ' AND section_id > 0 ORDER BY section_id LIMIT 2')
            ->result_array();
        if (count($sections) < 2) {
            $this->markTestSkipped('Le membre de test a une seule section');
        }
        foreach ($sections as $section) {
            $compte = array('codec' => '411', 'pilote' => 'asterix',
                'club' => $section['id']);
            if (!$this->db->where($compte)->get('comptes')->row_array()) {
                $this->db->insert('comptes', $compte + array(
                    'nom' => $this->prefixe, 'actif' => 1,
                    'saisie_par' => 'testadmin'));
                $this->noter('comptes');
            }
        }
        $this->changer_section($sections[0]['id']);

        $page = 'compta/mon_compte/' . $sections[1]['id'];
        $r = $this->filtrer($page, array('montant_min' => '10'));
        $this->assertStringEndsWith($page, $this->destination($r));
        $this->assertSame('10',
            $this->valeur($this->page($page), 'montant_min'));
    }

    /**
     * @feature Comptabilité
     * Scénario: Sans relevé bancaire, on revient au choix du relevé
     *   Étant donné un trésorier qui a limité les rapprochements à une période
     *   Quand il ouvre le rapprochement sans avoir envoyé de relevé
     *   Alors il revient au choix du relevé avec un message d'erreur
     *   Et sa période est toujours affichée
     */
    public function testReleveNonRecu()
    {
        $page = 'rapprochements/select_releve';
        $this->filtrer($page, array('startDate' => '2024-06-01'));
        $url = GvvTestHttp::base_url() . 'rapprochements/';
        $r = GvvTestHttp::get($url . 'import_releve_from_file', $this->cookie);
        $this->assertStringEndsWith($page, $this->destination($r));

        $dom = $this->page($page);
        $this->assertStringContainsString('Aucun fichier relevé',
            $dom->textContent);
        $this->assertSame('2024-06-01', $this->valeur($dom, 'startDate'));
        $this->assertStringNotContainsString('Aucun fichier relevé',
            $this->page($page)->textContent);
    }
}
