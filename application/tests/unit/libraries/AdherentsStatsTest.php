<?php
/**
 * Tests unitaires — Adherents_stats
 *
 * Calculs purs des statistiques adhérents, sans base de données.
 *
 * @see doc/plans/statistiques_adherents_plan.md
 *
 * @feature Membres
 */

use PHPUnit\Framework\TestCase;

class AdherentsStatsTest extends TestCase
{
    private $stats;

    protected function setUp(): void
    {
        parent::setUp();
        $CI = &get_instance();
        $CI->load->library('Adherents_stats');
        $this->stats = $CI->adherents_stats;
    }

    private function member($mlogin, $mdaten, $years, $sections = array(), $mnom = null, $msexe = 'M')
    {
        return array(
            'mlogin' => $mlogin,
            'mnom' => $mnom ?: strtoupper($mlogin),
            'mprenom' => 'Test',
            'mdaten' => $mdaten,
            'msexe' => $msexe,
            'inscription_date' => null,
            'years' => $years,
            'sections' => $sections,
        );
    }

    private function sections()
    {
        return array(array('id' => 1, 'nom' => 'Planeur'), array('id' => 2, 'nom' => 'ULM'));
    }

    // --- Âge au 1er janvier ---

    /**
     * Scénario: L'âge d'un adhérent est celui qu'il a au 1er janvier
     *   Étant donné un adhérent né le 15 juin 2002
     *   Quand on calcule son âge pour l'année 2025
     *   Alors il a 22 ans
     */
    public function testAgeAvantAnniversaire()
    {
        $this->assertSame(22, $this->stats->age_au_1er_janvier('2002-06-15', 2025));
    }

    /**
     * Scénario: Un adhérent né un 1er janvier a son nouvel âge ce jour-là
     *   Étant donné un adhérent né le 1er janvier 2000 et un autre né le 2 janvier 2000
     *   Quand on calcule leur âge pour l'année 2025
     *   Alors le premier a 25 ans et le second 24 ans
     */
    public function testAgeNeUn1erJanvierAAnniversaireAtteint()
    {
        $this->assertSame(25, $this->stats->age_au_1er_janvier('2000-01-01', 2025));
        $this->assertSame(24, $this->stats->age_au_1er_janvier('2000-01-02', 2025));
    }

    /**
     * Scénario: Un adhérent né le jour du calcul a zéro an
     *   Étant donné un adhérent né le 1er janvier 2025
     *   Quand on calcule son âge pour l'année 2025
     *   Alors il a zéro an
     */
    public function testAgeZeroPourNaissanceLe1erJanvierDeLAnnee()
    {
        $this->assertSame(0, $this->stats->age_au_1er_janvier('2025-01-01', 2025));
    }

    /**
     * Scénario: Une date de naissance absente ou invalide donne un âge inconnu
     *   Étant donné un adhérent sans date de naissance exploitable
     *   Quand on calcule son âge
     *   Alors son âge est inconnu
     *
     * @dataProvider datesInvalides
     */
    public function testAgeInconnu($mdaten)
    {
        $this->assertNull($this->stats->age_au_1er_janvier($mdaten, 2025));
    }

    public function datesInvalides()
    {
        return array(
            'null' => array(null),
            'vide' => array(''),
            'zero' => array('0000-00-00'),
            'avant 1900' => array('1899-12-31'),
            'apres le 1er janvier' => array('2025-01-02'),
            'date impossible' => array('2001-02-30'),
            'format inattendu' => array('15/06/2002'),
        );
    }

    // --- Classifications ---

    /**
     * Scénario: Les classes d'âge réglementaires changent à 25 et 60 ans
     *   Étant donné des adhérents de 24, 25, 59 et 60 ans
     *   Quand on les répartit par classe réglementaire
     *   Alors ils sont respectivement dans les moins de 25 ans, les 25-59 ans pour deux d'entre eux, et les 60 ans et plus
     *   Et un adhérent d'âge inconnu est classé à part
     */
    public function testClassesReglementairesAuxFrontieres()
    {
        $this->assertSame('under_25', $this->stats->classe_reglementaire(24));
        $this->assertSame('25_to_59', $this->stats->classe_reglementaire(25));
        $this->assertSame('25_to_59', $this->stats->classe_reglementaire(59));
        $this->assertSame('60_and_over', $this->stats->classe_reglementaire(60));
        $this->assertSame('unknown', $this->stats->classe_reglementaire(null));
    }

    /**
     * Scénario: Les tranches de dix ans regroupent les moins de 20 ans et les plus de 80 ans
     *   Étant donné des adhérents de tous âges
     *   Quand on les répartit par tranche de dix ans
     *   Alors les moins de 20 ans forment une seule tranche, ainsi que les 80 ans et plus
     *   Et un adhérent d'âge inconnu est classé à part
     */
    public function testTranches10AnsAuxFrontieres()
    {
        $this->assertSame('lt_20', $this->stats->tranche_10_ans(0));
        $this->assertSame('lt_20', $this->stats->tranche_10_ans(19));
        $this->assertSame('20_29', $this->stats->tranche_10_ans(20));
        $this->assertSame('70_79', $this->stats->tranche_10_ans(79));
        $this->assertSame('80_plus', $this->stats->tranche_10_ans(80));
        $this->assertSame('80_plus', $this->stats->tranche_10_ans(102));
        $this->assertSame('unknown', $this->stats->tranche_10_ans(null));
    }

    /**
     * Scénario: Les tranches d'âge sont présentées de la plus jeune à la plus âgée
     *   Étant donné les statistiques d'adhérents
     *   Quand on présente les tranches d'âge
     *   Alors elles vont de la plus jeune à la plus âgée
     *   Et les âges inconnus viennent en dernier
     */
    public function testClesDansLOrdreAvecInconnuEnDernier()
    {
        $this->assertSame(
            array('lt_20', '20_29', '30_39', '40_49', '50_59', '60_69', '70_79', '80_plus', 'unknown'),
            $this->stats->cles_tranches_10_ans()
        );
        $this->assertSame(
            array('under_25', '25_to_59', '60_and_over', 'unknown'),
            $this->stats->cles_classes_reglementaires()
        );
    }

    // --- Adhérents de l'année ---

    /**
     * Scénario: Un adhérent de l'année est un membre ayant cotisé cette année
     *   Étant donné un membre ayant cotisé en 2025 et un autre seulement en 2024
     *   Quand on demande les adhérents de 2025
     *   Alors seul le premier est compté
     */
    public function testAdherentsDeLAnneeFiltreSurLesCotisations()
    {
        $members = array(
            'a' => $this->member('a', '1980-05-05', array(2024, 2025)),
            'b' => $this->member('b', '1980-05-05', array(2024)),
        );
        $this->assertSame(array('a'), array_keys($this->stats->adherents_de_l_annee($members, 2025)));
    }

    // --- Répartition ---

    /**
     * Scénario: Un adhérent de plusieurs sections compte une fois dans le total du club
     *   Étant donné des adhérents d'une section, de deux sections ou d'aucune
     *   Quand on les répartit par tranche d'âge
     *   Alors chacun est compté dans chacune de ses sections
     *   Et il n'est compté qu'une fois dans le total du club
     *   Et les totaux sont égaux à la somme des tranches
     */
    public function testRepartitionTotauxCoherents()
    {
        $adherents = array(
            $this->member('a', '2010-03-03', array(2025), array(1)),        // 14 ans
            $this->member('b', '1980-03-03', array(2025), array(1, 2)),     // 44 ans, deux sections
            $this->member('c', null, array(2025), array(2)),                // inconnu
            $this->member('d', '1940-03-03', array(2025), array()),         // 84 ans, sans compte 411
            $this->member('e', '1990-03-03', array(2025), array(99)),       // section inexistante
        );
        $r = $this->stats->repartition_par_tranche_10_ans($adherents, $this->sections(), 2025);

        $this->assertSame(1, $r['counts']['lt_20']['section_1']);
        $this->assertSame(1, $r['counts']['40_49']['section_1']);
        $this->assertSame(1, $r['counts']['40_49']['section_2']);
        $this->assertSame(1, $r['counts']['40_49']['club_total']);
        $this->assertSame(1, $r['counts']['unknown']['section_2']);
        $this->assertSame(1, $r['counts']['80_plus']['club_total']);
        $this->assertSame(0, $r['counts']['60_69']['club_total']);

        $this->assertSame(array('section_1' => 2, 'section_2' => 2, 'club_total' => 5), $r['total']);

        // Somme des lignes (âge inconnu inclus) = total de chaque colonne
        foreach ($r['total'] as $column => $total) {
            $sum = 0;
            foreach ($r['counts'] as $row) {
                $sum += $row[$column];
            }
            $this->assertSame($total, $sum, "colonne $column");
        }
    }

    /**
     * Scénario: Sans adhérent, toutes les classes d'âge sont présentées à zéro
     *   Étant donné une année sans adhérent
     *   Quand on présente la répartition réglementaire
     *   Alors toutes les classes figurent avec un total nul
     */
    public function testRepartitionReglementaireToutesLesClesPresentes()
    {
        $r = $this->stats->repartition_par_classe_reglementaire(array(), $this->sections(), 2025);
        $this->assertSame(array('under_25', '25_to_59', '60_and_over', 'unknown'), array_keys($r['counts']));
        $this->assertSame(array('section_1' => 0, 'section_2' => 0, 'club_total' => 0), $r['total']);
    }

    // --- Âge inconnu ---

    /**
     * Scénario: Les adhérents d'âge inconnu sont listés par nom
     *   Étant donné deux adhérents sans date de naissance et un dont l'âge est connu
     *   Quand on demande la liste des âges inconnus
     *   Alors seuls les deux premiers y figurent, par ordre alphabétique
     */
    public function testAdherentsAgeInconnuTriesParNom()
    {
        $adherents = array(
            $this->member('z', null, array(2025), array(), 'ZORRO'),
            $this->member('k', '1980-01-01', array(2025), array(), 'CONNU'),
            $this->member('a', '0000-00-00', array(2025), array(), 'ALPHA'),
        );
        $list = $this->stats->adherents_age_inconnu($adherents, 2025);
        $this->assertSame(array('a', 'z'), array_column($list, 'mlogin'));
    }

    // --- Pourcentage ---

    /**
     * Scénario: Les pourcentages sont arrondis et valent zéro sans effectif
     *   Étant donné un adhérent sur trois, puis aucun adhérent sur zéro
     *   Quand on calcule les pourcentages
     *   Alors ils valent 33 % et 0 %
     */
    public function testPourcentage()
    {
        $this->assertSame(33, $this->stats->pourcentage(1, 3));
        $this->assertSame(100, $this->stats->pourcentage(4, 4));
        $this->assertSame(0, $this->stats->pourcentage(0, 0));
    }

    // --- Sexe ---

    /**
     * Scénario: Un sexe absent ou non reconnu est classé inconnu
     *   Étant donné des adhérents de sexe masculin, féminin, absent ou non reconnu
     *   Quand on les classe par sexe
     *   Alors les deux derniers sont classés inconnus
     */
    public function testSexe()
    {
        $this->assertSame('sex_M', $this->stats->sexe('M'));
        $this->assertSame('sex_F', $this->stats->sexe('F'));
        $this->assertSame('sex_unknown', $this->stats->sexe(''));
        $this->assertSame('sex_unknown', $this->stats->sexe(null));
        $this->assertSame('sex_unknown', $this->stats->sexe('X'));
    }

    /**
     * Scénario: Les adhérents sont répartis par sexe et par section
     *   Étant donné une femme, un homme et une personne de sexe inconnu dans deux sections
     *   Quand on demande la répartition par sexe
     *   Alors chacun est compté dans ses sections et une fois pour le club
     */
    public function testRepartitionParSexe()
    {
        $adherents = array(
            $this->member('a', '1980-01-01', array(2025), array(1), null, 'F'),
            $this->member('b', '1980-01-01', array(2025), array(1, 2), null, 'M'),
            $this->member('c', '1980-01-01', array(2025), array(2), null, ''),
        );
        $r = $this->stats->repartition_par_sexe($adherents, $this->sections());
        $this->assertSame(array('sex_M', 'sex_F', 'sex_unknown'), array_keys($r['counts']));
        $this->assertSame(1, $r['counts']['sex_F']['section_1']);
        $this->assertSame(1, $r['counts']['sex_M']['section_2']);
        $this->assertSame(1, $r['counts']['sex_unknown']['club_total']);
        $this->assertSame(array('section_1' => 2, 'section_2' => 2, 'club_total' => 3), $r['total']);
    }

    /**
     * Scénario: La pyramide des âges croise l'âge et le sexe
     *   Étant donné deux hommes et une femme de 60 à 69 ans, et une femme d'âge inconnu
     *   Quand on demande la pyramide des âges
     *   Alors la tranche des 60-69 ans compte deux hommes et une femme
     *   Et la femme d'âge inconnu est comptée à part
     */
    public function testPyramideDesAges()
    {
        $adherents = array(
            $this->member('a', '1960-05-05', array(2025), array(), null, 'F'),   // 64 ans
            $this->member('b', '1962-05-05', array(2025), array(), null, 'M'),   // 62 ans
            $this->member('c', '1958-05-05', array(2025), array(), null, 'M'),   // 66 ans
            $this->member('d', null, array(2025), array(), null, 'F'),
        );
        $p = $this->stats->pyramide_des_ages($adherents, 2025);
        $this->assertSame($this->stats->cles_tranches_10_ans(), array_keys($p));
        $this->assertSame(array('sex_M' => 2, 'sex_F' => 1, 'sex_unknown' => 0), $p['60_69']);
        $this->assertSame(1, $p['unknown']['sex_F']);
        $this->assertSame(0, $p['20_29']['sex_M']);
    }

    // --- Moyenne et médiane ---

    /**
     * Scénario: L'âge moyen est donné à une décimale près
     *   Étant donné des adhérents de 10, 30 et 30 ans
     *   Quand on calcule l'âge moyen
     *   Alors il vaut 23,3 ans
     *   Et sans adhérent, il n'y a pas d'âge moyen
     */
    public function testMoyenne()
    {
        $this->assertSame(20.0, $this->stats->moyenne(array(10, 30)));
        $this->assertSame(23.3, $this->stats->moyenne(array(10, 30, 30)));
        $this->assertNull($this->stats->moyenne(array()));
    }

    /**
     * Scénario: L'âge médian partage les adhérents en deux moitiés
     *   Étant donné des adhérents d'âges différents
     *   Quand on calcule l'âge médian
     *   Alors c'est l'âge du milieu, ou la moyenne des deux âges du milieu
     *   Et sans adhérent, il n'y a pas d'âge médian
     */
    public function testMediane()
    {
        $this->assertSame(30.0, $this->stats->mediane(array(70, 10, 30)));
        $this->assertSame(25.0, $this->stats->mediane(array(40, 10, 20, 30)));
        $this->assertSame(42.5, $this->stats->mediane(array(42, 43)));
        $this->assertSame(17.0, $this->stats->mediane(array(17)));
        $this->assertNull($this->stats->mediane(array()));
    }

    // --- Indicateurs ---

    /**
     * Scénario: Les indicateurs résument chaque section et le club
     *   Étant donné des adhérents de plusieurs sections, dont un d'âge inconnu
     *   Quand on demande les indicateurs
     *   Alors chaque section a son effectif, son âge moyen, son âge médian et son nombre d'âges inconnus
     *   Et le club a les siens, tous adhérents confondus
     */
    public function testIndicateurs()
    {
        $adherents = array(
            $this->member('a', '2005-03-03', array(2025), array(1)),     // 19 ans
            $this->member('b', '1965-03-03', array(2025), array(1, 2)),  // 59 ans
            $this->member('c', null, array(2025), array(2)),
            $this->member('d', '1975-03-03', array(2025), array()),      // 49 ans
        );
        $i = $this->stats->indicateurs($adherents, $this->sections(), 2025);

        $this->assertSame(array('effectif' => 2, 'age_moyen' => 39.0, 'age_median' => 39.0, 'age_inconnu' => 0), $i['section_1']);
        $this->assertSame(array('effectif' => 2, 'age_moyen' => 59.0, 'age_median' => 59.0, 'age_inconnu' => 1), $i['section_2']);
        $this->assertSame(array('effectif' => 4, 'age_moyen' => 42.3, 'age_median' => 49.0, 'age_inconnu' => 1), $i['club_total']);
    }

    /**
     * Scénario: Une section dont aucun âge n'est connu n'a pas d'âge moyen
     *   Étant donné une section dont le seul adhérent n'a pas de date de naissance
     *   Quand on demande les indicateurs
     *   Alors l'effectif est donné sans âge moyen ni médian
     */
    public function testIndicateursSansAgeConnu()
    {
        $i = $this->stats->indicateurs(array($this->member('a', null, array(2025), array(1))), $this->sections(), 2025);
        $this->assertNull($i['section_1']['age_moyen']);
        $this->assertNull($i['section_1']['age_median']);
        $this->assertSame(1, $i['section_1']['age_inconnu']);
        $this->assertSame(0, $i['section_2']['effectif']);
    }

    // --- Évolution ---

    /**
     * Scénario: L'évolution couvre toutes les années, même sans cotisation
     *   Étant donné des cotisations en 2020, 2023 et 2026
     *   Quand on demande l'évolution jusqu'en 2025
     *   Alors toutes les années de 2020 à 2025 sont présentées
     *   Et les années sans cotisation sont vides et l'année 2026 est ignorée
     */
    public function testEvolutionAnneesConsecutivesAvecTrous()
    {
        $members = array(
            'a' => $this->member('a', '2000-06-01', array(2020, 2023, 2026)),
            'b' => $this->member('b', '1950-06-01', array(2023)),
            'c' => $this->member('c', null, array(2026)),
        );
        $e = $this->stats->evolution($members, 2025);

        // De la première année ayant des cotisations à l'année demandée, sans trou ni année future
        $this->assertSame(range(2020, 2025), array_keys($e));
        $this->assertSame(1, $e[2020]['effectif']);
        $this->assertSame(19.0, $e[2020]['age_moyen']);
        $this->assertSame(2, $e[2023]['effectif']);
        $this->assertSame(1, $e[2023]['under_25']);
        $this->assertSame(1, $e[2023]['60_and_over']);
        $this->assertSame(0, $e[2023]['unknown']);
        $this->assertSame(47.0, $e[2023]['age_moyen']);

        // Années sans aucune cotisation : toutes les valeurs à null
        foreach (array(2021, 2022, 2024, 2025) as $y) {
            $this->assertNull($e[$y]['effectif'], "effectif $y");
            $this->assertNull($e[$y]['age_moyen'], "age_moyen $y");
            $this->assertNull($e[$y]['under_25'], "under_25 $y");
        }
    }

    /**
     * Scénario: L'évolution peut se limiter aux dernières années
     *   Étant donné des cotisations depuis l'année 2000
     *   Quand on demande l'évolution des dix dernières années jusqu'en 2025
     *   Alors seules les années de 2016 à 2025 sont présentées
     */
    public function testEvolutionLimiteeAuxDernieresAnneesCiviles()
    {
        $members = array('a' => $this->member('a', '1980-01-01', array(2000, 2010, 2025)));
        $e = $this->stats->evolution($members, 2025, 10);
        $this->assertSame(range(2016, 2025), array_keys($e));
        $this->assertNull($e[2016]['effectif']);
        $this->assertSame(1, $e[2025]['effectif']);
    }

    /**
     * Scénario: Sans cotisation, il n'y a pas d'évolution à présenter
     *   Étant donné un club sans aucune cotisation
     *   Quand on demande l'évolution
     *   Alors elle est vide
     */
    public function testEvolutionSansCotisation()
    {
        $this->assertSame(array(), $this->stats->evolution(array(), 2025));
    }

    /**
     * Scénario: Une date d'inscription suit les mêmes règles qu'une date de naissance
     *   Étant donné une date de naissance ou d'inscription dans un format inattendu
     *   Quand on calcule l'âge ou l'ancienneté
     *   Alors le résultat est inconnu
     *   Et avec une date correcte, l'ancienneté est calculée
     */
    public function testDateInvalideOuDatetimeRejetee()
    {
        $this->assertNull($this->stats->age_au_1er_janvier('2000-01-01 00:00:00', 2025));
        $member = $this->member('a', '1980-01-01', array());
        $member['inscription_date'] = '2011-03-01 00:00:00';
        $this->assertNull($this->stats->anciennete($member, 2025), 'même règle de validité pour la date d\'inscription');
        $member['inscription_date'] = '2011-03-01';
        $this->assertSame(13, $this->stats->anciennete($member, 2025));
    }

    /**
     * Scénario: Les statistiques ont une colonne par section puis une pour le club
     *   Étant donné un club de deux sections
     *   Quand on présente les statistiques
     *   Alors il y a une colonne par section suivie du total du club
     */
    public function testColonnes()
    {
        $this->assertSame(array('section_1', 'section_2', 'club_total'), $this->stats->colonnes($this->sections()));
    }

    // --- Fidélisation ---

    /**
     * Scénario: Un adhérent est nouveau, fidèle, de retour ou parti
     *   Étant donné des membres ayant cotisé à différentes années
     *   Quand on les classe pour l'année 2025
     *   Alors celui qui cotise pour la première fois est nouveau
     *   Et celui qui avait cotisé l'année précédente renouvelle
     *   Et celui qui avait cotisé plus tôt est de retour
     *   Et celui qui n'a pas renouvelé est parti
     */
    public function testCategorieFidelisation()
    {
        $this->assertSame('nouveau', $this->stats->categorie_fidelisation(array(2025), 2025));
        $this->assertSame('renouvellement', $this->stats->categorie_fidelisation(array(2024, 2025), 2025));
        $this->assertSame('retour', $this->stats->categorie_fidelisation(array(2020, 2025), 2025));
        $this->assertSame('depart', $this->stats->categorie_fidelisation(array(2023, 2024), 2025));
        $this->assertNull($this->stats->categorie_fidelisation(array(2020), 2025));
        $this->assertNull($this->stats->categorie_fidelisation(array(2026), 2025));
        // Une cotisation postérieure ne change pas la catégorie
        $this->assertSame('nouveau', $this->stats->categorie_fidelisation(array(2025, 2026), 2025));
    }

    /**
     * Scénario: La fidélisation explique l'évolution de l'effectif
     *   Étant donné un nouveau, un retour, un renouvellement et un départ
     *   Quand on demande la fidélisation par section et pour le club
     *   Alors l'effectif de l'année est la somme des nouveaux, des retours et des renouvellements
     *   Et celui de l'année précédente est la somme des renouvellements et des départs
     */
    public function testFidelisationParSectionEtClub()
    {
        $members = array(
            'n' => $this->member('n', '1980-01-01', array(2025), array(1), 'NOUVEAU'),
            'r' => $this->member('r', '1980-01-01', array(2020, 2025), array(1, 2), 'RETOUR'),
            'u' => $this->member('u', '1980-01-01', array(2024, 2025), array(2), 'RENOUV'),
            'd' => $this->member('d', '1980-01-01', array(2024), array(1), 'DEPART'),
            'x' => $this->member('x', '1980-01-01', array(2019), array(1), 'ANCIEN'),
        );
        $f = $this->stats->fidelisation($members, $this->sections(), 2025);

        $this->assertSame(array('section_1' => 1, 'section_2' => 0, 'club_total' => 1), $f['counts']['nouveau']);
        $this->assertSame(array('section_1' => 1, 'section_2' => 1, 'club_total' => 1), $f['counts']['retour']);
        $this->assertSame(array('section_1' => 0, 'section_2' => 1, 'club_total' => 1), $f['counts']['renouvellement']);
        $this->assertSame(array('section_1' => 1, 'section_2' => 0, 'club_total' => 1), $f['counts']['depart']);
        $this->assertSame(array('d'), array_column($f['members']['depart']['club_total'], 'mlogin'));

        // Effectif N = nouveaux + retours + renouvellements ; effectif N-1 = renouvellements + départs
        $adherents_n = $this->stats->adherents_de_l_annee($members, 2025);
        $adherents_n1 = $this->stats->adherents_de_l_annee($members, 2024);
        $total_n = $this->stats->repartition_par_classe_reglementaire($adherents_n, $this->sections(), 2025)['total'];
        $total_n1 = $this->stats->repartition_par_classe_reglementaire($adherents_n1, $this->sections(), 2024)['total'];
        foreach ($total_n as $column => $n) {
            $this->assertSame($n, $f['counts']['nouveau'][$column] + $f['counts']['retour'][$column] + $f['counts']['renouvellement'][$column], "N $column");
            $this->assertSame($total_n1[$column], $f['counts']['renouvellement'][$column] + $f['counts']['depart'][$column], "N-1 $column");
        }
    }

    /**
     * Scénario: Les membres de chaque catégorie de fidélisation sont listés par nom
     *   Étant donné deux nouveaux adhérents
     *   Quand on demande la liste des nouveaux
     *   Alors ils sont présentés par ordre alphabétique
     */
    public function testFidelisationListesTrieesParNom()
    {
        $members = array(
            'b' => $this->member('b', '1980-01-01', array(2025), array(), 'ZED'),
            'a' => $this->member('a', '1980-01-01', array(2025), array(), 'ALPHA'),
        );
        $f = $this->stats->fidelisation($members, $this->sections(), 2025);
        $this->assertSame(array('a', 'b'), array_column($f['members']['nouveau']['club_total'], 'mlogin'));
    }

    /**
     * Scénario: Le taux de rétention mesure les nouveaux restés un an après
     *   Étant donné trois nouveaux adhérents en 2024 dont un seul a renouvelé
     *   Quand on demande le taux de rétention pour 2025
     *   Alors il est de 33 %
     *   Et une section sans nouveau n'a pas de taux
     */
    public function testRetentionDesNouveaux()
    {
        $members = array(
            'a' => $this->member('a', '1980-01-01', array(2024, 2025), array(1)),
            'b' => $this->member('b', '1980-01-01', array(2024), array(1)),
            'c' => $this->member('c', '1980-01-01', array(2024), array(1)),
            'd' => $this->member('d', '1980-01-01', array(2020, 2024, 2025), array(1)),  // retour en 2024, pas nouveau
        );
        $f = $this->stats->fidelisation($members, $this->sections(), 2025);
        $this->assertSame(array('nouveaux_n1' => 3, 'toujours_adherents' => 1, 'taux' => 33), $f['retention']['section_1']);
        $this->assertSame(array('nouveaux_n1' => 0, 'toujours_adherents' => 0, 'taux' => null), $f['retention']['section_2']);
    }

    // --- Ancienneté ---

    /**
     * Scénario: L'ancienneté part de la plus ancienne date connue
     *   Étant donné un membre ayant une date d'inscription et des cotisations
     *   Quand on calcule son ancienneté
     *   Alors elle est comptée depuis l'inscription ou la première cotisation, la plus ancienne des deux
     */
    public function testAncienneteSurLaPlusAncienneDate()
    {
        $m = $this->member('a', '1980-01-01', array(2020, 2025));
        $m['inscription_date'] = '2015-06-01';
        $this->assertSame(9, $this->stats->anciennete($m, 2025));

        $m['inscription_date'] = '2022-06-01';
        $this->assertSame(5, $this->stats->anciennete($m, 2025));
    }

    /**
     * Scénario: L'ancienneté d'un membre sans aucune date est inconnue
     *   Étant donné un membre sans date d'inscription ni cotisation
     *   Quand on calcule son ancienneté
     *   Alors elle est inconnue
     *   Et elle est nulle s'il s'est inscrit dans l'année
     */
    public function testAncienneteCasLimites()
    {
        $m = $this->member('a', '1980-01-01', array(2025));
        $this->assertSame(0, $this->stats->anciennete($m, 2025));

        $m['inscription_date'] = '0000-00-00';
        $this->assertSame(0, $this->stats->anciennete($m, 2025));

        $m['years'] = array();
        $this->assertNull($this->stats->anciennete($m, 2025));

        $m['inscription_date'] = '2025-09-01';
        $this->assertSame(0, $this->stats->anciennete($m, 2025));
    }

    /**
     * Scénario: L'ancienneté est répartie en quatre tranches
     *   Étant donné des membres de 0 à 10 ans d'ancienneté
     *   Quand on les répartit
     *   Alors les tranches changent à 2, 5 et 10 ans
     *   Et une ancienneté inconnue est classée à part
     */
    public function testTranchesAnciennete()
    {
        $this->assertSame('anc_lt_2', $this->stats->tranche_anciennete(0));
        $this->assertSame('anc_lt_2', $this->stats->tranche_anciennete(1));
        $this->assertSame('anc_2_5', $this->stats->tranche_anciennete(2));
        $this->assertSame('anc_2_5', $this->stats->tranche_anciennete(4));
        $this->assertSame('anc_5_10', $this->stats->tranche_anciennete(5));
        $this->assertSame('anc_5_10', $this->stats->tranche_anciennete(9));
        $this->assertSame('anc_10_plus', $this->stats->tranche_anciennete(10));
        $this->assertSame('anc_unknown', $this->stats->tranche_anciennete(null));
    }

    /**
     * Scénario: Les adhérents sont répartis par ancienneté et par section
     *   Étant donné un membre de plus de dix ans dans une section et un nouveau dans une autre
     *   Quand on demande la répartition par ancienneté
     *   Alors chacun est compté dans sa tranche et dans sa section
     */
    public function testRepartitionParAnciennete()
    {
        $old = $this->member('a', '1980-01-01', array(2010, 2025), array(1));
        $new = $this->member('b', '1980-01-01', array(2025), array(2));
        $r = $this->stats->repartition_par_anciennete(array($old, $new), $this->sections(), 2025);
        $this->assertSame($this->stats->cles_anciennete(), array_keys($r['counts']));
        $this->assertSame(1, $r['counts']['anc_10_plus']['section_1']);
        $this->assertSame(1, $r['counts']['anc_lt_2']['section_2']);
        $this->assertSame(2, $r['total']['club_total']);
    }
}
