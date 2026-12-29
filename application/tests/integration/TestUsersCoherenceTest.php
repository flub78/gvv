<?php

/**
 * @feature Socle technique
 */

use PHPUnit\Framework\TestCase;

/**
 * Coherence test: verifies that Gaulois test users have the expected
 * user_roles_per_section entries, regardless of which script created them
 * (bin/create_test_users.sh or admin._create_test_gaulois_users()).
 *
 * This test defines the canonical role expectations. If it fails after
 * running either script, the script is out of sync with the specification.
 *
 * Run after creating test users:
 *   bash bin/create_test_users.sh
 *   phpunit application/tests/integration/TestUsersCoherenceTest.php
 *
 * @see bin/create_test_users.sh
 * @see application/controllers/admin.php -> _create_test_gaulois_users()
 * @see doc/plans/2025_authorization_refactoring_plan.md Phase 13.0
 */
class TestUsersCoherenceTest extends TestCase
{
    /** @var CI_Controller */
    private $CI;

    // types_roles IDs (rôles de base, mêmes numéros partout)
    const ROLE_USER            = 1;
    const ROLE_CLUB_ADMIN      = 10;

    /** Sections de test, retrouvées par leur nom comme le fait le script */
    const SECTIONS_DE_TEST = array(
        'planeur' => 'Planeur', 'ulm' => 'ULM', 'avion' => 'Avion',
        'general' => 'Général',
    );

    /**
     * Canonical expected roles for each Gaulois test user.
     * Each entry: [section de test, nom du rôle]
     * This is the single source of truth — both creation scripts must match this.
     */
    private static function expected_roles(): array
    {
        return [
            'asterix' => [
                ['planeur', 'user'],
                ['general', 'user'],
            ],
            'obelix' => [
                ['planeur', 'user'],
                ['planeur', 'planchiste'],
                ['planeur', 'mecano'],
                ['ulm',     'user'],
                ['ulm',     'auto_planchiste'],
                ['ulm',     'mecano'],
                ['general', 'user'],
            ],
            'abraracourcix' => [
                // CA is restricted to Avion section only
                ['planeur', 'user'],
                ['avion',   'user'],
                ['avion',   'ca'],
                ['avion',   'instructeur'],
                ['ulm',     'user'],
                ['general', 'user'],
            ],
            'goudurix' => [
                ['avion',   'user'],
                ['avion',   'tresorier'],
                ['avion',   'auto_planchiste'],
                ['general', 'user'],
                ['general', 'tresorier'],
            ],
        ];
    }

    /**
     * Identifiant de chaque section de test. Dans un club qui a ses propres
     * sections, sans celles des tests (club réel restauré), les comptes de
     * test ont tous leurs rôles dans la section principale du club : les
     * quatre sections de test la désignent.
     */
    private function sections_de_test(): array
    {
        $ids = array();
        foreach (self::SECTIONS_DE_TEST as $cle => $nom) {
            $row = $this->CI->db->get_where('sections', array('nom' => $nom))
                ->row_array();
            if ($row) {
                $ids[$cle] = (int) $row['id'];
            }
        }
        if ($ids) {
            return $ids;
        }
        $principale = GvvTestClub::section_principale($this->CI->db);
        $this->assertNotEmpty($principale, 'Aucune section dans le club');
        return array_fill_keys(array_keys(self::SECTIONS_DE_TEST), $principale);
    }

    /** Identifiant d'un rôle, retrouvé par son nom comme le fait le script */
    private function role_id(string $nom): int
    {
        $row = $this->CI->db->get_where('types_roles', array('nom' => $nom))
            ->row_array();
        $this->assertNotEmpty($row, "Rôle $nom absent du club");
        return (int) $row['id'];
    }

    /**
     * Paires [section_id, types_roles_id] attendues pour un compte de test,
     * une seule fois chacune quand plusieurs sections de test sont la même.
     */
    private function expected_pairs(string $username): array
    {
        $sections = $this->sections_de_test();
        $pairs = array();
        foreach (self::expected_roles()[$username] as list($section, $role)) {
            $this->assertArrayHasKey($section, $sections,
                "Section de test $section absente du club");
            $pair = [$sections[$section], $this->role_id($role)];
            if (!in_array($pair, $pairs, true)) {
                $pairs[] = $pair;
            }
        }
        return $pairs;
    }

    public function setUp(): void
    {
        $this->CI =& get_instance();

        if (!$this->CI->db->conn_id) {
            $this->markTestSkipped('Database connection not available');
        }
    }

    // =========================================================================
    // Helper
    // =========================================================================

    /**
     * Returns the set of [section_id, types_roles_id] pairs for a username.
     */
    private function get_actual_roles(string $username): array
    {
        $user = $this->CI->db->where('username', $username)->get('users')->row();
        if (!$user) {
            return [];
        }

        $rows = $this->CI->db
            ->select('section_id, types_roles_id')
            ->where('user_id', $user->id)
            ->get('user_roles_per_section')
            ->result_array();

        $pairs = [];
        foreach ($rows as $row) {
            $pairs[] = [(int)$row['section_id'], (int)$row['types_roles_id']];
        }
        return $pairs;
    }

    /**
     * Sorts a roles array for deterministic comparison.
     */
    private function sort_roles(array $roles): array
    {
        usort($roles, function ($a, $b) {
            return $a[0] !== $b[0] ? $a[0] - $b[0] : $a[1] - $b[1];
        });
        return $roles;
    }

    // =========================================================================
    // Tests: existence
    // =========================================================================

    /**
     * Scénario: Les comptes de test sont présents
     *   Étant donné la liste des comptes de test prévus
     *   Quand on cherche chacun d'eux
     *   Alors il existe
     *
     * @dataProvider gauloisUsernameProvider
     */
    public function testUserExists(string $username): void
    {
        $user = $this->CI->db->where('username', $username)->get('users')->row();
        $this->assertNotNull($user, "Test user '$username' does not exist in users table");
    }

    // =========================================================================
    // Tests: role coherence
    // =========================================================================

    /**
     * Scénario: Chaque compte de test a exactement les rôles prévus
     *   Étant donné un compte de test et les rôles qui lui sont destinés
     *   Quand on consulte ses rôles dans chaque section
     *   Alors ils sont conformes, sans rôle manquant ni supplémentaire
     *
     * @dataProvider gauloisUsernameProvider
     */
    public function testUserHasExpectedRoles(string $username): void
    {
        $expected = self::expected_roles();
        if (!isset($expected[$username])) {
            // panoramix roles are dynamic (all sections) — verified by testPanoramixIsClubAdminInAllSections()
            $this->markTestSkipped("'$username' uses dynamic role verification (see testPanoramixIsClubAdminInAllSections)");
        }

        $actual   = $this->sort_roles($this->get_actual_roles($username));
        $expected = $this->sort_roles($this->expected_pairs($username));

        $this->assertEquals(
            $expected,
            $actual,
            "user_roles_per_section mismatch for '$username'.\n" .
            "This means bin/create_test_users.sh and admin._create_test_gaulois_users() are out of sync.\n" .
            "Expected (canonical): " . json_encode($expected) . "\n" .
            "Actual (in DB):       " . json_encode($actual)
        );
    }

    /**
     * @feature Authentification et autorisations
     * Scénario: Le compte de test administrateur l'est dans toutes les sections
     *   Étant donné les comptes de test créés dans un club
     *   Quand on examine les droits de l'administrateur de test
     *   Alors il est membre de chaque section
     *   Et il est administrateur du club dans chacune d'elles, y compris une section créée après lui
     */
    public function testPanoramixIsClubAdminInAllSections(): void
    {
        $user = $this->CI->db->where('username', 'panoramix')->get('users')->row();
        if (!$user) {
            $this->markTestSkipped('panoramix not found in database');
        }

        $sections = $this->CI->db->select('id')->get('sections')->result_array();
        $this->assertNotEmpty($sections, 'No sections found in database');

        $this->CI->load->library('Gvv_Authorization');
        $this->CI->gvv_authorization->clear_cache();
        foreach ($sections as $section) {
            $section_id = (int)$section['id'];

            $user_role = $this->CI->db
                ->where('user_id', $user->id)
                ->where('section_id', $section_id)
                ->where('types_roles_id', self::ROLE_USER)
                ->get('user_roles_per_section')
                ->row();
            $this->assertNotNull(
                $user_role,
                "panoramix missing ROLE_USER in section $section_id"
            );
            $this->assertTrue(
                $this->CI->gvv_authorization->has_role((int) $user->id, 'club-admin', $section_id),
                "panoramix is not club-admin in section $section_id"
            );
        }

        // Rôle global : enregistré sans section, il vaut pour les sections à venir
        $global = $this->CI->db
            ->where('user_id', $user->id)
            ->where('section_id IS NULL')
            ->where('types_roles_id', self::ROLE_CLUB_ADMIN)
            ->where('revoked_at IS NULL')
            ->get('user_roles_per_section')
            ->row();
        $this->assertNotNull($global, 'panoramix club-admin role must not be tied to a section');
    }

    /**
     * Scénario: L'administrateur de test n'a pas de compte de pilote
     *   Étant donné le compte de test qui administre le club
     *   Quand on cherche ses comptes de pilote
     *   Alors il n'en a aucun
     */
    public function testPanoramixHasNoComptes(): void
    {
        $count = $this->CI->db
            ->where('pilote', 'panoramix')
            ->where('codec', 411)
            ->count_all_results('comptes');
        $this->assertEquals(0, $count, 'panoramix should have no 411 accounts');
    }

    /**
     * Verify abraracourcix does NOT have CA role in non-Avion sections.
     * This is the critical regression test for the divergence that existed
     * between bin/create_test_users.sh (CA all sections) and admin.php (CA Avion only).
     *
     * Scénario: Le membre du conseil de test ne l'est que dans la section avion
     *   Étant donné le compte de test membre du conseil d'administration
     *   Quand on consulte ses rôles dans les autres sections
     *   Alors il n'y est pas membre du conseil
     */
    public function testAbraracourcixCaRoleIsAvionOnly(): void
    {
        $user = $this->CI->db->where('username', 'abraracourcix')->get('users')->row();
        if (!$user) {
            $this->markTestSkipped('abraracourcix not found in database');
        }

        $sections = $this->sections_de_test();
        $avion = $sections['avion'];
        $ca = $this->role_id('ca');
        $non_avion_sections = array_diff(array_unique(array_values($sections)),
            array($avion));
        foreach ($non_avion_sections as $section_id) {
            $ca_role = $this->CI->db
                ->where('user_id', $user->id)
                ->where('section_id', $section_id)
                ->where('types_roles_id', $ca)
                ->get('user_roles_per_section')
                ->row();
            $this->assertNull(
                $ca_role,
                "abraracourcix must NOT have CA role in section $section_id " .
                "(CA is restricted to Avion section only)"
            );
        }

        // And confirm CA IS present in Avion section
        $ca_avion = $this->CI->db
            ->where('user_id', $user->id)
            ->where('section_id', $avion)
            ->where('types_roles_id', $ca)
            ->get('user_roles_per_section')
            ->row();
        $this->assertNotNull(
            $ca_avion,
            'abraracourcix must have CA role in Avion section'
        );
    }

    // =========================================================================
    // Data providers
    // =========================================================================

    public function gauloisUsernameProvider(): array
    {
        return [
            'asterix'        => ['asterix'],
            'obelix'         => ['obelix'],
            'abraracourcix'  => ['abraracourcix'],
            'goudurix'       => ['goudurix'],
            'panoramix'      => ['panoramix'],
        ];
    }
}
