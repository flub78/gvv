<?php

/**
 * @feature Sections
 */

use PHPUnit\Framework\TestCase;

require_once APPPATH . 'models/membres_model.php';
require_once APPPATH . 'models/comptes_model.php';
require_once APPPATH . 'tests/unit/models/ComptesModelSectionTest.php';

/**
 * Test pour les méthodes section_pilots() et section_client_accounts()
 * qui retournent les pilotes et comptes de la section active
 */
class SectionPilotsAccountsTest extends TestCase
{
    /**
     * Test de la méthode section_pilots avec section active
     *
     * Scénario: Les pilotes proposés sont ceux de la section active
     *   Étant donné une section active
     *   Quand on propose le choix d'un pilote
     *   Alors seuls ses membres actifs ayant un compte pilote utilisable sont proposés
     *   Et il est possible de ne choisir personne
     */
    public function test_section_pilots_returns_pilots_from_active_section()
    {
        // Arrange - Simuler la base de données et les résultats
        $rows = [
            ['mlogin' => 'pilot1'],
            ['mlogin' => 'pilot2'],
        ];

        $db = new FakeDb($rows);
        $sections = new StubSectionsModel(['id' => 2, 'nom' => 'Section 2']);
        $membres = new StubMembresModelForTest();

        $model = new TestableMembresModel($db, $sections, $membres);

        // Act - Appeler section_pilots() avec section active (0)
        $result = $model->section_pilots(0, true);

        // Assert - Vérifier que la requête filtre sur la section active
        $this->assertContains(['comptes.codec', '411'], $db->wheres, 'Should filter on 411 accounts');
        $this->assertContains(['comptes.club', 2], $db->wheres, 'Should filter on active section ID');
        $this->assertContains(['comptes.actif', 1], $db->wheres, 'Should filter on active accounts');
        $this->assertContains(['comptes.masked', 0], $db->wheres, 'Should exclude masked accounts');
        $this->assertContains(['tr_actif.nom', 'user'], $db->wheres, 'Should filter on user role');
        $this->assertContains(['urps_actif.section_id', 2], $db->wheres, 'Should filter by active section');

        // Vérifier que le sélecteur contient une entrée vide
        $this->assertArrayHasKey('', $result, 'Selector should have empty option');

        // Vérifier les jointures: comptes + users u_actif + urps_actif + tr_actif
        $this->assertCount(4, $db->joins, 'Should have four joins');
        $this->assertEquals('comptes', $db->joins[0][0], 'First join should be with comptes table');
    }

    /**
     * Test de la méthode section_pilots avec section spécifique
     *
     * Scénario: Les pilotes d'une autre section peuvent être demandés
     *   Étant donné une section active et une autre section
     *   Quand on propose les pilotes de l'autre section
     *   Alors la recherche porte sur cette autre section
     */
    public function test_section_pilots_returns_pilots_from_specific_section()
    {
        // Arrange
        $rows = [
            ['mlogin' => 'pilot3'],
        ];

        $db = new FakeDb($rows);
        $sections = new StubSectionsModel(['id' => 2, 'nom' => 'Section 2']);
        $membres = new StubMembresModelForTest();

        $model = new TestableMembresModel($db, $sections, $membres);

        // Act - Appeler section_pilots() avec section spécifique (5)
        $result = $model->section_pilots(5, true);

        // Assert - Vérifier que la requête filtre sur la section spécifiée
        $this->assertContains(['comptes.club', 5], $db->wheres, 'Should filter on specified section ID');
    }

    /**
     * Test que section_pilots n'utilise pas le join comptes quand require_compte_411 = false
     *
     * Scénario: Les pilotes sans compte peuvent être proposés
     *   Étant donné une section ayant un pilote sans compte et un autre au compte masqué
     *   Quand on propose les pilotes sans exiger de compte
     *   Alors les deux sont proposés
     */
    public function test_section_pilots_skips_compte_join_when_require_compte_411_false()
    {
        // Arrange
        $rows = [
            ['mlogin' => 'pilot_sans_compte'],
            ['mlogin' => 'pilot_avec_compte_masked'],
        ];

        $db = new FakeDb($rows);
        $sections = new StubSectionsModel(['id' => 2, 'nom' => 'Section 2']);
        $membres = new StubMembresModelForTest();

        $model = new TestableMembresModel($db, $sections, $membres);

        // Act - Appeler section_pilots() avec require_compte_411 = false
        $result = $model->section_pilots(2, true, false);

        // Assert - aucun filtre sur comptes ne doit être présent
        $compteFilters = array_filter($db->wheres, function($where) {
            return isset($where[0]) && strpos($where[0], 'comptes.') === 0;
        });
        $this->assertEmpty($compteFilters, 'Should not have any comptes filters when require_compte_411=false');

        // Aucun join sur comptes
        $compteJoins = array_filter($db->joins, function($join) {
            return $join[0] === 'comptes';
        });
        $this->assertEmpty($compteJoins, 'Should not join comptes when require_compte_411=false');

        // Les deux pilotes doivent être dans le résultat
        $this->assertArrayHasKey('pilot_sans_compte', $result);
        $this->assertArrayHasKey('pilot_avec_compte_masked', $result);
    }

    /**
     * Test que section_pilots filtre sur le compte 411 par défaut
     *
     * Scénario: Par défaut, un pilote doit avoir un compte utilisable
     *   Étant donné une section du club
     *   Quand on propose ses pilotes sans autre précision
     *   Alors seuls ceux ayant un compte actif et non masqué sont recherchés
     */
    public function test_section_pilots_filters_on_compte_411_by_default()
    {
        // Arrange
        $rows = [['mlogin' => 'pilot1']];

        $db = new FakeDb($rows);
        $sections = new StubSectionsModel(['id' => 2, 'nom' => 'Section 2']);
        $membres = new StubMembresModelForTest();

        $model = new TestableMembresModel($db, $sections, $membres);

        // Act - Appeler section_pilots() sans préciser require_compte_411 (défaut = true)
        $result = $model->section_pilots(2, true);

        // Assert - le join et les filtres comptes doivent être présents
        $this->assertContains(['comptes.codec', '411'], $db->wheres, 'Should filter on 411 accounts by default');
        $this->assertContains(['comptes.actif', 1], $db->wheres, 'Should filter on comptes.actif by default');
        $this->assertContains(['comptes.masked', 0], $db->wheres, 'Should filter on comptes.masked by default');
    }

    /**
     * Test de la méthode section_pilots sans filtre sur membres actifs
     *
     * Scénario: Les membres inactifs peuvent être inclus dans le choix
     *   Étant donné une section ayant des membres actifs et inactifs
     *   Quand on propose tous ses pilotes
     *   Alors le choix n'est pas limité aux membres actifs
     */
    public function test_section_pilots_returns_all_members_when_only_actif_false()
    {
        // Arrange
        $rows = [
            ['mlogin' => 'pilot1'],
            ['mlogin' => 'pilot_inactive'],
        ];

        $db = new FakeDb($rows);
        $sections = new StubSectionsModel(['id' => 2, 'nom' => 'Section 2']);
        $membres = new StubMembresModelForTest();

        $model = new TestableMembresModel($db, $sections, $membres);

        // Act - Appeler section_pilots() avec only_actif = false
        $result = $model->section_pilots(2, false);

        // Assert - Vérifier qu'il n'y a pas de filtre sur membres.actif
        $activeMemberFilter = array_filter($db->wheres, function($where) {
            return $where[0] === 'membres.actif';
        });
        $this->assertEmpty($activeMemberFilter, 'Should not filter on membres.actif when only_actif=false');
    }

    /**
     * Test de la méthode section_client_accounts avec section active
     *
     * Scénario: Les comptes de pilotes proposés sont ceux de la section active
     *   Étant donné une section active ayant deux comptes de pilotes
     *   Quand on propose le choix d'un compte
     *   Alors les deux comptes sont présentés avec leur numéro et leur nom
     *   Et il est possible de n'en choisir aucun
     */
    public function test_section_client_accounts_returns_accounts_from_active_section()
    {
        // Arrange
        $rows = [
            ['id' => 1, 'codec' => '411', 'nom' => 'Compte A', 'pilote' => 'pilot1'],
            ['id' => 2, 'codec' => '411', 'nom' => 'Compte B', 'pilote' => 'pilot2'],
        ];

        $db = new FakeDb($rows);
        $membres = new StubMembresModel([]);
        $sections = new StubSectionsModel(['id' => 3, 'nom' => 'Section 3']);

        $model = new TestableComptesModel($db, $membres, $sections);

        // Act - Appeler section_client_accounts() avec section active (0)
        $result = $model->section_client_accounts(0, true);

        // Assert - Vérifier que la requête filtre sur la section active
        $this->assertContains(['comptes.club', 3], $db->wheres, 'Should filter on active section ID');
        $this->assertContains(['comptes.actif', 1], $db->wheres, 'Should filter on active accounts');
        $this->assertContains(['comptes.masked', 0], $db->wheres, 'Should exclude masked accounts');

        // Vérifier que le sélecteur contient une entrée vide
        $this->assertArrayHasKey('', $result, 'Selector should have empty option');
        $this->assertEquals('-- Sélectionner --', $result[''], 'Empty option should have correct label');

        // Vérifier que les comptes sont dans le sélecteur
        $this->assertArrayHasKey(1, $result, 'Should contain account with id 1');
        $this->assertArrayHasKey(2, $result, 'Should contain account with id 2');

        // Vérifier le format des valeurs
        $this->assertEquals('(411) Compte A', $result[1], 'Account should have format (codec) nom');
    }

    /**
     * Test de la méthode section_client_accounts avec section spécifique
     *
     * Scénario: Les comptes d'une autre section peuvent être demandés
     *   Étant donné une section active et une autre section
     *   Quand on propose les comptes de l'autre section
     *   Alors la recherche porte sur cette autre section
     */
    public function test_section_client_accounts_returns_accounts_from_specific_section()
    {
        // Arrange
        $rows = [
            ['id' => 5, 'codec' => '411', 'nom' => 'Compte C', 'pilote' => 'pilot5'],
        ];

        $db = new FakeDb($rows);
        $membres = new StubMembresModel([]);
        $sections = new StubSectionsModel(['id' => 3, 'nom' => 'Section 3']);

        $model = new TestableComptesModel($db, $membres, $sections);

        // Act - Appeler section_client_accounts() avec section spécifique (7)
        $result = $model->section_client_accounts(7, true);

        // Assert - Vérifier que la requête filtre sur la section spécifiée
        $this->assertContains(['comptes.club', 7], $db->wheres, 'Should filter on specified section ID');
    }

    /**
     * Test de la méthode section_client_accounts sans filtre sur membres actifs
     *
     * Scénario: Les comptes des membres inactifs peuvent être inclus
     *   Étant donné une section ayant des membres actifs et inactifs
     *   Quand on propose tous ses comptes de pilotes
     *   Alors le choix n'est pas limité aux membres actifs
     */
    public function test_section_client_accounts_includes_inactive_members_when_only_actif_false()
    {
        // Arrange
        $rows = [
            ['id' => 1, 'codec' => '411', 'nom' => 'Compte A', 'pilote' => 'pilot1'],
            ['id' => 2, 'codec' => '411', 'nom' => 'Compte B', 'pilote' => 'pilot_inactive'],
        ];

        $db = new FakeDb($rows);
        $membres = new StubMembresModel([]);
        $sections = new StubSectionsModel(['id' => 3, 'nom' => 'Section 3']);

        $model = new TestableComptesModel($db, $membres, $sections);

        // Act - Appeler section_client_accounts() avec only_actif = false
        $result = $model->section_client_accounts(3, false);

        // Assert - Vérifier qu'il n'y a pas de jointure avec membres
        $this->assertEmpty($db->joins, 'Should not join with membres when only_actif=false');
    }

    /**
     * Test de la méthode section_client_accounts filtre avec membres actifs via rôles
     *
     * Scénario: Le choix d'un compte peut se limiter aux membres actifs
     *   Étant donné une section du club
     *   Quand on propose les comptes de ses membres actifs
     *   Alors seuls ceux des membres ayant accès à la section sont recherchés
     */
    public function test_section_client_accounts_joins_with_roles_when_only_actif_true()
    {
        // Arrange
        $rows = [
            ['id' => 1, 'codec' => '411', 'nom' => 'Compte A', 'pilote' => 'pilot1'],
        ];

        $db = new FakeDb($rows);
        $membres = new StubMembresModel([]);
        $sections = new StubSectionsModel(['id' => 3, 'nom' => 'Section 3']);

        $model = new TestableComptesModel($db, $membres, $sections);

        // Act - Appeler section_client_accounts() avec only_actif = true
        $result = $model->section_client_accounts(3, true);

        // Assert - Vérifier les jointures sur les rôles (users, user_roles_per_section, types_roles)
        $this->assertCount(3, $db->joins, 'Should have 3 joins for role-based actif filter');
        $this->assertEquals('users u_ca', $db->joins[0][0], 'First join should be with users');
        $this->assertEquals('user_roles_per_section urps_ca', $db->joins[1][0], 'Second join should be with user_roles_per_section');
        $this->assertEquals('types_roles tr_ca', $db->joins[2][0], 'Third join should be with types_roles');
        $this->assertContains(['tr_ca.nom', 'user'], $db->wheres, 'Should filter on user role');
        $this->assertContains(['urps_ca.section_id', 3], $db->wheres, 'Should filter on section_id');
    }
}

// Classes spécifiques pour les tests de Membres_model
// Les autres classes (FakeDbResult, FakeDb, etc.) sont réutilisées de ComptesModelSectionTest.php

class StubMembresModelForTest
{
    public function image($mlogin, $short = false)
    {
        // Simuler le comportement de image()
        return "Pilote $mlogin";
    }
}

class TestableMembresModel extends Membres_model
{
    private $stub_membres;

    public function __construct($db, $sections_model, $stub_membres)
    {
        // Avoid parent constructor to bypass CI loader wiring for unit tests
        $this->db = $db;
        $this->sections_model = $sections_model;
        $this->stub_membres = $stub_membres;
        $this->table = 'membres';
        $this->primary_key = 'mlogin';
    }

    public function section_id()
    {
        return $this->sections_model->section_id();
    }

    public function image($key, $short = false)
    {
        return $this->stub_membres->image($key, $short);
    }
}
