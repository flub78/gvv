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
    /** Enregistrements créés, seuls supprimés à la fin : (table, id) */
    private $crees = array();

    protected function setUp(): void
    {
        $this->db = get_instance()->db;
        $this->cookie = GvvTestHttp::login();
        $this->prefixe = 'FILTRE' . getmypid() . '_' . mt_rand(1000, 9999);
    }

    protected function tearDown(): void
    {
        foreach ($this->crees as list($table, $id)) {
            $this->db->where('id', $id)->delete($table);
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

    /** Remplace {acceptation} et {formulaire} par un enregistrement créé */
    private function adresse($page)
    {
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
        );
    }

    /** Les autres listes n'ont jamais eu de critères dans leur adresse */
    public static function pages_ouvertes_par_lien()
    {
        return array_diff_key(self::pages(), array_flip(array(
            'carnets de route', 'avions', 'planeurs', 'membres', 'tickets',
            'pompe', 'vols de découverte')));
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

    /**
     * @feature Vols de découverte
     * Scénario: Une période à l'envers est refusée avec une explication
     *   Étant donné un gestionnaire sur la liste des vols de découverte
     *   Quand il demande une période dont la fin précède le début
     *   Alors un message lui explique l'erreur et la période est vide
     *   Et l'état demandé en même temps est appliqué
     */
    public function testPeriodeALEnvers()
    {
        $page = 'vols_decouverte/page';
        $this->filtrer($page, array('startDate' => '2024-06-30',
            'endDate' => '2024-06-01', 'filter_type' => 'todo'));
        $dom = $this->page($page);
        $this->assertStringContainsString('doit être antérieure',
            $dom->textContent);
        $this->assertSame('', $this->valeur($dom, 'startDate'));
        $this->assertSame('', $this->valeur($dom, 'endDate'));
        $this->assertSame('Filtres1 critère actif', $this->titre($dom));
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
}
