<?php

/**
 * @feature Saisie des vols
 */

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 3) . '/helpers/vols_avion_categories_helper.php';

/**
 * Tests unitaires pour compute_vols_avion_categories()
 *
 * Vérifie que chaque rôle donne accès exactement aux catégories définies :
 *
 *   Standard (0)          : auto_planchiste, instructeur, club_admin
 *   Vol de découverte (1) : instructeur, club_admin, pilote_vd
 *   Vol d'essai (2)       : club_admin, mecano uniquement
 *   Remorquage (3)        : pilote_rem (+ machine remorqueur côté JS)
 *   Vol propriétaire (4)  : instructeur, club_admin, propriétaire de la machine
 *   Vol porte ouverte (5) : instructeur, club_admin, pilote_vd
 *   Vol BIA (6)           : instructeur, club_admin, pilote_vd
 *   Convoyage (7)         : instructeur, club_admin, pilote_rem
 *   Standardisation (9)   : instructeur, club_admin
 *   Vol solo supervisé (10): auto_planchiste, instructeur, club_admin, pilote_vd, pilote_rem
 *   Vol DC (11)           : auto_planchiste, instructeur, club_admin, pilote_vd, pilote_rem
 */
class VolsAvionCategoriesTest extends TestCase
{
    private static $all = array(
        0 => 'Standard',
        1 => "Vol de découverte",
        2 => "Vol d'essai",
        3 => 'Remorquage',
        4 => 'Vol propriétaire',
        5 => 'Vol porte ouverte',
        6 => 'Vol BIA',
        7 => 'Convoyage',
        9 => 'Vol de standardisation',
        10 => 'Vol solo supervisé',
        11 => 'Vol DC',
    );

    private function roles($overrides = array())
    {
        return array_merge(array(
            'admin'           => false,
            'club_admin'      => false,
            'mecano'          => false,
            'planchiste'      => false,
            'instructeur'     => false,
            'pilote_vd'       => false,
            'pilote_rem'      => false,
            'auto_planchiste' => false,
            'owns_machine'    => false,
        ), $overrides);
    }

    private function compute($roles)
    {
        return compute_vols_avion_categories(self::$all, $roles);
    }

    // ------------------------------------------------------------------
    // Aucun rôle
    // ------------------------------------------------------------------

    /**
     * Scénario: Sans rôle, aucun type de vol n'est proposé
     *   Étant donné un utilisateur sans aucun rôle
     *   Quand il saisit un vol avion
     *   Alors aucun type de vol ne lui est proposé
     */
    public function test_no_roles_gets_empty_list()
    {
        $result = $this->compute($this->roles());
        $this->assertEmpty($result, 'Aucun rôle => aucune catégorie accessible');
    }

    // ------------------------------------------------------------------
    // auto_planchiste seul
    // ------------------------------------------------------------------

    /**
     * Scénario: Un pilote saisit ses vols standard, solo supervisé et en double commande
     *   Étant donné un pilote autorisé à saisir ses propres vols
     *   Quand il saisit un vol avion
     *   Alors seuls ces trois types de vol lui sont proposés
     */
    public function test_auto_planchiste_only_standard()
    {
        $result = $this->compute($this->roles(['auto_planchiste' => true]));
        $this->assertSame([0, 10, 11], array_keys($result));
    }

    // ------------------------------------------------------------------
    // instructeur
    // ------------------------------------------------------------------

    /**
     * Scénario: Un instructeur ne saisit ni vol d'essai ni remorquage
     *   Étant donné un instructeur
     *   Quand il saisit un vol avion
     *   Alors les vols de découverte, porte ouverte, BIA, convoyage et standardisation lui sont proposés
     *   Et le vol d'essai et le remorquage ne le sont pas
     */
    public function test_instructeur_categories()
    {
        $result = $this->compute($this->roles(['instructeur' => true]));
        $this->assertArrayHasKey(0, $result, 'Standard');
        $this->assertArrayHasKey(1, $result, 'Vol de découverte');
        $this->assertArrayNotHasKey(2, $result, "Vol d'essai interdit");
        $this->assertArrayNotHasKey(3, $result, 'Remorquage interdit');
        $this->assertArrayHasKey(4, $result, 'Vol propriétaire');
        $this->assertArrayHasKey(5, $result, 'Vol porte ouverte');
        $this->assertArrayHasKey(6, $result, 'Vol BIA');
        $this->assertArrayHasKey(7, $result, 'Convoyage');
        $this->assertArrayHasKey(9, $result, 'Vol de standardisation');
        $this->assertArrayHasKey(10, $result, 'Vol solo supervisé');
        $this->assertArrayHasKey(11, $result, 'Vol DC');
    }

    // ------------------------------------------------------------------
    // admin (ca, bureau) et club_admin
    // ------------------------------------------------------------------

    /**
     * Scénario: Un administrateur ne saisit pas de vol d'essai
     *   Étant donné un administrateur
     *   Quand il saisit un vol avion
     *   Alors tous les types de vol lui sont proposés sauf le vol d'essai
     */
    public function test_admin_gets_all_categories_except_essai()
    {
        $result = $this->compute($this->roles(['admin' => true]));
        $expected = array_values(array_diff(array_keys(self::$all), [2]));
        $this->assertSame($expected, array_keys($result));
    }

    /**
     * Scénario: Un administrateur du club saisit tous les types de vol
     *   Étant donné un administrateur du club
     *   Quand il saisit un vol avion
     *   Alors tous les types de vol lui sont proposés
     */
    public function test_club_admin_gets_all_categories()
    {
        $result = $this->compute($this->roles(['admin' => true, 'club_admin' => true]));
        $this->assertSame(array_keys(self::$all), array_keys($result));
    }

    // ------------------------------------------------------------------
    // mecano
    // ------------------------------------------------------------------

    /**
     * Scénario: Un mécanicien ne saisit que des vols d'essai
     *   Étant donné un mécanicien sans autre rôle
     *   Quand il saisit un vol avion
     *   Alors seul le vol d'essai lui est proposé
     */
    public function test_mecano_only_essai()
    {
        $result = $this->compute($this->roles(['mecano' => true]));
        $this->assertSame([2], array_keys($result));
    }

    /**
     * Scénario: Un planchiste mécanicien saisit tous les types de vol
     *   Étant donné un utilisateur à la fois planchiste et mécanicien
     *   Quand il saisit un vol avion
     *   Alors tous les types de vol lui sont proposés
     */
    public function test_planchiste_mecano_gets_all_categories()
    {
        $result = $this->compute($this->roles(['planchiste' => true, 'mecano' => true]));
        $this->assertSame(array_keys(self::$all), array_keys($result));
    }

    // ------------------------------------------------------------------
    // planchiste
    // ------------------------------------------------------------------

    /**
     * Scénario: Un planchiste ne saisit pas de vol d'essai
     *   Étant donné un planchiste
     *   Quand il saisit un vol avion
     *   Alors tous les types de vol lui sont proposés sauf le vol d'essai
     */
    public function test_planchiste_gets_all_categories_except_essai()
    {
        $result = $this->compute($this->roles(['planchiste' => true]));
        $expected = array_values(array_diff(array_keys(self::$all), [2]));
        $this->assertSame($expected, array_keys($result));
    }

    // ------------------------------------------------------------------
    // pilote_rem
    // ------------------------------------------------------------------

    /**
     * Scénario: Un pilote remorqueur saisit des remorquages et des convoyages
     *   Étant donné un pilote remorqueur
     *   Quand il saisit un vol avion
     *   Alors le remorquage et le convoyage lui sont proposés en plus des vols ordinaires
     *   Et les vols de découverte et d'essai ne le sont pas
     */
    public function test_pilote_rem_categories()
    {
        $result = $this->compute($this->roles(['pilote_rem' => true]));
        $this->assertArrayHasKey(0, $result, 'Standard');
        $this->assertArrayHasKey(3, $result, 'Remorquage');
        $this->assertArrayHasKey(7, $result, 'Convoyage');
        $this->assertArrayHasKey(10, $result, 'Vol solo supervisé');
        $this->assertArrayHasKey(11, $result, 'Vol DC');
        $this->assertArrayNotHasKey(1, $result, 'VD interdit');
        $this->assertArrayNotHasKey(2, $result, 'Essai interdit');
        $this->assertArrayNotHasKey(4, $result, 'Propriétaire interdit');
        $this->assertArrayNotHasKey(5, $result, 'PO interdit');
        $this->assertArrayNotHasKey(6, $result, 'BIA interdit');
        $this->assertArrayNotHasKey(9, $result, 'Standardisation interdite');
    }

    // ------------------------------------------------------------------
    // pilote_vd
    // ------------------------------------------------------------------

    /**
     * Scénario: Un pilote de vols de découverte saisit des vols de découverte
     *   Étant donné un pilote habilité aux vols de découverte
     *   Quand il saisit un vol avion
     *   Alors les vols de découverte, porte ouverte et BIA lui sont proposés en plus des vols ordinaires
     *   Et le remorquage et le vol d'essai ne le sont pas
     */
    public function test_pilote_vd_categories()
    {
        $result = $this->compute($this->roles(['pilote_vd' => true]));
        $this->assertArrayHasKey(0, $result, 'Standard');
        $this->assertArrayHasKey(1, $result, 'Vol de découverte');
        $this->assertArrayNotHasKey(2, $result, 'Essai interdit');
        $this->assertArrayNotHasKey(3, $result, 'Remorquage interdit');
        $this->assertArrayNotHasKey(4, $result, 'Propriétaire interdit');
        $this->assertArrayHasKey(5, $result, 'Vol porte ouverte');
        $this->assertArrayHasKey(6, $result, 'Vol BIA');
        $this->assertArrayNotHasKey(7, $result, 'Convoyage interdit');
        $this->assertArrayNotHasKey(9, $result, 'Standardisation interdite');
        $this->assertArrayHasKey(10, $result, 'Vol solo supervisé');
        $this->assertArrayHasKey(11, $result, 'Vol DC');
    }

    // ------------------------------------------------------------------
    // Propriétaire de machine (sans rôle élevé)
    // ------------------------------------------------------------------

    /**
     * Scénario: Le propriétaire d'un avion saisit des vols de propriétaire
     *   Étant donné un pilote propriétaire d'un avion
     *   Quand il saisit un vol avion
     *   Alors le vol propriétaire lui est proposé en plus des vols ordinaires
     *   Et les autres types de vol ne le sont pas
     */
    public function test_proprietaire_machine_categories()
    {
        $result = $this->compute($this->roles(['auto_planchiste' => true, 'owns_machine' => true]));
        $this->assertArrayHasKey(0, $result, 'Standard');
        $this->assertArrayHasKey(4, $result, 'Vol propriétaire');
        $this->assertArrayHasKey(10, $result, 'Vol solo supervisé');
        $this->assertArrayHasKey(11, $result, 'Vol DC');
        $this->assertArrayNotHasKey(1, $result, 'VD interdit');
        $this->assertArrayNotHasKey(2, $result, 'Essai interdit');
        $this->assertArrayNotHasKey(3, $result, 'Remorquage interdit');
        $this->assertArrayNotHasKey(5, $result, 'PO interdit');
        $this->assertArrayNotHasKey(6, $result, 'BIA interdit');
        $this->assertArrayNotHasKey(7, $result, 'Convoyage interdit');
    }

    /**
     * Scénario: Un propriétaire sans rôle de pilote ne saisit pas de vol standard
     *   Étant donné un propriétaire d'avion sans aucun rôle de pilote
     *   Quand il saisit un vol avion
     *   Alors le vol propriétaire lui est proposé
     *   Et le vol standard ne l'est pas
     */
    public function test_owns_machine_without_auto_planchiste_no_standard()
    {
        // Un propriétaire sans aucun rôle pilote n'a pas Standard
        $result = $this->compute($this->roles(['owns_machine' => true]));
        $this->assertArrayHasKey(4, $result, 'Vol propriétaire');
        $this->assertArrayNotHasKey(0, $result, 'Standard sans rôle pilote');
    }

    // ------------------------------------------------------------------
    // Cumul de rôles
    // ------------------------------------------------------------------

    /**
     * Scénario: Les types de vol de plusieurs rôles se cumulent
     *   Étant donné un pilote à la fois remorqueur et habilité aux vols de découverte
     *   Quand il saisit un vol avion
     *   Alors les types de vol des deux rôles lui sont proposés
     *   Et les vols d'essai et de propriétaire ne le sont pas
     */
    public function test_pilote_vd_and_pilote_rem()
    {
        $result = $this->compute($this->roles(['pilote_vd' => true, 'pilote_rem' => true]));
        $this->assertArrayHasKey(0, $result);
        $this->assertArrayHasKey(1, $result);
        $this->assertArrayHasKey(3, $result);
        $this->assertArrayHasKey(5, $result);
        $this->assertArrayHasKey(6, $result);
        $this->assertArrayHasKey(7, $result);
        $this->assertArrayHasKey(10, $result);
        $this->assertArrayHasKey(11, $result);
        $this->assertArrayNotHasKey(2, $result);
        $this->assertArrayNotHasKey(4, $result);
    }

    /**
     * Scénario: Les types de vol sont toujours proposés dans le même ordre
     *   Étant donné un instructeur
     *   Quand il saisit un vol avion
     *   Alors les types de vol suivent l'ordre défini par le club
     */
    public function test_result_keys_are_sorted()
    {
        $result = $this->compute($this->roles(['instructeur' => true]));
        $keys = array_keys($result);
        $sorted = $keys;
        sort($sorted);
        $this->assertSame($sorted, $keys, 'Les clés doivent être triées');
    }

    /**
     * Scénario: Un type ajouté par le club suit les règles du vol ordinaire
     *   Étant donné un type de vol créé par le trésorier
     *   Quand un élève et un mécanicien saisissent un vol
     *   Alors le type est proposé à l'élève, et pas au mécanicien
     */
    public function testTypeAjouteParLeClub()
    {
        $types = self::$all + array(12 => 'Rallye');
        $this->assertArrayHasKey(12, compute_vols_avion_categories($types,
            array('auto_planchiste' => true)));
        $this->assertArrayNotHasKey(12, compute_vols_avion_categories(
            $types, array('mecano' => true)));
    }

    /**
     * Scénario: Un type retiré de la saisie n'est proposé à personne
     *   Étant donné un type de vol que le trésorier ne propose plus
     *   Quand un instructeur ou un administrateur saisit un vol
     *   Alors ce type n'est pas proposé
     */
    public function testTypeRetireDeLaSaisie()
    {
        $types = self::$all;
        unset($types[1], $types[4]);
        foreach (array('instructeur', 'admin', 'pilote_vd', 'owns_machine')
            as $role) {
            $proposes = compute_vols_avion_categories($types,
                array($role => true));
            $this->assertArrayNotHasKey(1, $proposes, $role);
            $this->assertArrayNotHasKey(4, $proposes, $role);
        }
    }
}
