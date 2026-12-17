<?php

use PHPUnit\Framework\TestCase;

/**
 * Integration test for Authorization system with real database access
 *
 * Tests the complete authorization workflow:
 * - User role assignment
 * - Permission checking
 * - Data access rules
 * - Audit logging
 *
 * Requirements:
 * - Full CodeIgniter framework loaded
 * - Database connection configured
 * - InnoDB tables (for transaction support)
 * - Migrations 042 and 043 applied
 *
 * @see /doc/plans/2025_authorization_refactoring_plan.md
 */
class AuthorizationIntegrationTest extends TestCase
{
    /**
     * @var CI_Controller
     */
    private $CI;

    /**
     * @var Gvv_Authorization
     */
    private $auth;

    /**
     * @var Authorization_model
     */
    private $model;

    /**
     * Test user and role IDs for cleanup
     */
    private $test_user_id;
    private $test_admin_id;
    private $test_section_id;
    private $created_permissions = [];
    private $created_rules = [];

    /**
     * Set up test environment with database transaction
     */
    public function setUp(): void
    {
        // Get CodeIgniter instance
        $this->CI =& get_instance();

        // Load authorization library and model
        $this->CI->load->library('Gvv_Authorization');
        $this->CI->load->model('authorization_model');

        $this->auth = $this->CI->gvv_authorization;
        $this->model = $this->CI->authorization_model;  // CodeIgniter models are lowercase

        // Start transaction for test isolation
        $this->CI->db->trans_start();

        // Verify database connection
        if (!$this->CI->db->conn_id) {
            $this->markTestSkipped('Database connection not available');
        }

        // Create test user and section
        $this->_create_test_data();
    }

    /**
     * Clean up after each test - rollback transaction
     */
    public function tearDown(): void
    {
        // Rollback transaction to restore database state
        $this->CI->db->trans_rollback();

        // Clear authorization cache
        $this->auth->clear_cache();
    }

    // ========================================================================
    // TEST DATA SETUP
    // ========================================================================

    /**
     * Create test user and section for testing
     */
    private function _create_test_data()
    {
        // Create test section
        $this->CI->db->insert('sections', array(
            'nom' => 'Test Section ' . time(),
            'acronyme' => 'TST'
        ));
        $this->test_section_id = $this->CI->db->insert_id();

        // Create test admin user (for granted_by foreign key)
        $this->CI->db->insert('users', array(
            'username' => 'test_admin_' . time(),
            'password' => md5('admin123'),
            'email' => 'admin' . time() . '@example.com',
            'role_id' => 10,
            'banned' => 0,
            'last_ip' => '127.0.0.1',
            'last_login' => date('Y-m-d H:i:s'),
            'created' => date('Y-m-d H:i:s')
        ));
        $this->test_admin_id = $this->CI->db->insert_id();

        // Create test user (using MD5 hashing like DX_Auth)
        $this->CI->db->insert('users', array(
            'username' => 'test_user_' . time(),
            'password' => md5('test123'),
            'email' => 'test' . time() . '@example.com',
            'role_id' => 1,
            'banned' => 0,
            'last_ip' => '127.0.0.1',
            'last_login' => date('Y-m-d H:i:s'),
            'created' => date('Y-m-d H:i:s')
        ));
        $this->test_user_id = $this->CI->db->insert_id();
    }

    // ========================================================================
    // ROLE MANAGEMENT TESTS
    // ========================================================================

    /**
     * @feature Authentification et autorisations
     * Scénario: L'administrateur du club l'est aussi dans une section créée après lui
     *   Étant donné un membre nommé administrateur du club depuis l'écran d'une section
     *   Quand le club crée ensuite une nouvelle section
     *   Alors ce membre est administrateur du club dans la nouvelle section
     *   Et la révocation de son rôle depuis l'écran d'une section le lui retire partout
     */
    public function testGlobalRole_AppliesToSectionsCreatedLater()
    {
        $club_admin = $this->CI->db->get_where('types_roles', array('nom' => 'club-admin'))->row();
        $this->assertNotNull($club_admin);

        $this->assertTrue($this->auth->grant_role($this->test_user_id, $club_admin->id,
            $this->test_section_id, $this->test_admin_id));

        $this->CI->db->insert('sections', array('nom' => 'Section créée après ' . time(), 'acronyme' => 'APR'));
        $nouvelle = $this->CI->db->insert_id();
        $this->auth->clear_cache();
        $this->assertTrue($this->auth->has_role($this->test_user_id, 'club-admin', $nouvelle));

        $this->assertTrue($this->auth->revoke_role($this->test_user_id, $club_admin->id,
            $this->test_section_id, $this->test_admin_id));
        $this->auth->clear_cache();
        $this->assertFalse($this->auth->has_role($this->test_user_id, 'club-admin', $nouvelle));
        $this->assertFalse($this->auth->has_role($this->test_user_id, 'club-admin', $this->test_section_id));
    }

    /**
     * @feature Authentification et autorisations
     * Scénario: Le club garde toujours un administrateur
     *   Étant donné un club qui n'a plus qu'un administrateur
     *   Quand on vérifie si son rôle peut lui être retiré
     *   Alors il est reconnu comme le dernier administrateur du club
     *   Mais ses autres rôles peuvent lui être retirés
     *   Quand un second administrateur est nommé
     *   Alors le premier n'est plus le dernier administrateur
     *   Quand le compte du second est bloqué
     *   Alors le premier est de nouveau le dernier administrateur
     */
    public function testLastClubAdmin_IsDetected()
    {
        $roles = array();
        foreach (array('club-admin', 'backup_db') as $nom) {
            $roles[$nom] = $this->CI->db->get_where('types_roles', array('nom' => $nom))->row()->id;
        }
        // Annulé par le rollback de tearDown
        $this->CI->db->query("UPDATE user_roles_per_section SET revoked_at = '2000-01-01'
            WHERE revoked_at IS NULL AND types_roles_id = " . (int) $roles['club-admin']);

        $this->auth->grant_role($this->test_user_id, $roles['club-admin'], NULL, $this->test_admin_id);
        $this->assertTrue($this->auth->est_dernier_administrateur($this->test_user_id, $roles['club-admin']));
        $this->assertFalse($this->auth->est_dernier_administrateur($this->test_user_id, $roles['backup_db']));

        $this->auth->grant_role($this->test_admin_id, $roles['club-admin'], NULL, $this->test_user_id);
        $this->assertFalse($this->auth->est_dernier_administrateur($this->test_user_id, $roles['club-admin']));

        $this->CI->db->query('UPDATE users SET banned = 1 WHERE id = ' . (int) $this->test_admin_id);
        $this->assertTrue($this->auth->est_dernier_administrateur($this->test_user_id, $roles['club-admin']));
    }

    /**
     * @feature Authentification et autorisations
     * Scénario: Un administrateur nommé section par section le devient pour tout le club
     *   Étant donné un membre nommé administrateur du club dans une seule section, avant la mise à jour
     *   Quand le club passe la mise à jour des rôles globaux
     *   Alors ce membre est administrateur du club dans toutes les sections, y compris une section créée ensuite
     *   Et l'historique de sa nomination dans la section est conservé
     *   Mais un retour à la version précédente lui rend exactement ses droits d'avant
     */
    public function testMigration192_GlobalRoleRecordedForAllSections()
    {
        $club_admin = $this->CI->db->get_where('types_roles', array('nom' => 'club-admin'))->row();
        $this->CI->db->insert('user_roles_per_section', array('user_id' => $this->test_user_id,
            'types_roles_id' => $club_admin->id, 'section_id' => $this->test_section_id,
            'granted_at' => date('Y-m-d H:i:s')));
        $ligne = $this->CI->db->insert_id();

        if (!class_exists('CI_Migration')) {
            require_once BASEPATH . 'libraries/Migration.php';
        }
        require_once APPPATH . 'migrations/192_roles_globaux_sans_section.php';
        $migration = new Migration_Roles_globaux_sans_section();
        $migration->up();

        $this->CI->db->insert('sections', array('nom' => 'Section créée après ' . time(), 'acronyme' => 'APR'));
        $nouvelle = $this->CI->db->insert_id();
        $this->auth->clear_cache();
        $this->assertTrue($this->auth->has_role($this->test_user_id, 'club-admin', $nouvelle));
        $this->assertNotNull($this->CI->db->get_where('user_roles_per_section', array('id' => $ligne))->row(),
            'la nomination dans la section reste dans l\'historique');

        $migration->down();
        $this->auth->clear_cache();
        $this->assertFalse($this->auth->has_role($this->test_user_id, 'club-admin', $nouvelle));
        $avant = $this->CI->db->get_where('user_roles_per_section', array('id' => $ligne))->row_array();
        $this->assertNull($avant['revoked_at']);
        $this->assertNull($avant['notes']);
    }

    /**
     * Test granting and revoking roles
     */
    public function testGrantAndRevokeRole()
    {
        // Grant a role to user
        $result = $this->auth->grant_role(
            $this->test_user_id,
            5, // planchiste role
            $this->test_section_id,
            $this->test_admin_id
        );

        $this->assertTrue($result, 'Role should be granted successfully');

        // Verify role was granted
        $roles = $this->auth->get_user_roles($this->test_user_id, $this->test_section_id);
        $this->assertCount(1, $roles);
        $this->assertEquals(5, $roles[0]['types_roles_id']);

        // Try to grant same role again (should return 'EXISTS')
        $duplicate_result = $this->auth->grant_role(
            $this->test_user_id,
            5,
            $this->test_section_id,
            1
        );

        $this->assertEquals('EXISTS', $duplicate_result, 'Duplicate role should return EXISTS');

        // Revoke the role
        $revoke_result = $this->auth->revoke_role(
            $this->test_user_id,
            5,
            $this->test_section_id,
            1
        );

        $this->assertTrue($revoke_result, 'Role should be revoked successfully');

        // Verify role was revoked
        $roles_after = $this->auth->get_user_roles($this->test_user_id, $this->test_section_id);
        $this->assertCount(0, $roles_after);
    }

    /**
     * @feature Authentification et autorisations
     * Scénario: Un membre ne peut être dans une section que s'il y est membre actif
     *   Étant donné un membre qui est planchiste dans une section, sans y être membre
     *   Quand on cherche les sections où il peut être connecté
     *   Alors cette section n'en fait pas partie
     *   Quand il devient membre de cette section
     *   Alors elle en fait partie
     *   Quand son rôle de membre lui est retiré
     *   Alors elle n'en fait plus partie
     */
    public function testSectionsWithUserRole()
    {
        $user_role = Gvv_Authorization::ROLE_USER_ID;
        $this->auth->grant_role($this->test_user_id, 5, $this->test_section_id, $this->test_admin_id);
        $this->assertNotContains((int) $this->test_section_id,
            $this->auth->sections_with_user_role($this->test_user_id));

        $this->auth->grant_role($this->test_user_id, $user_role, $this->test_section_id, $this->test_admin_id);
        $this->assertContains((int) $this->test_section_id,
            $this->auth->sections_with_user_role($this->test_user_id));

        $this->auth->revoke_role($this->test_user_id, $user_role, $this->test_section_id, $this->test_admin_id);
        $this->assertNotContains((int) $this->test_section_id,
            $this->auth->sections_with_user_role($this->test_user_id));
    }

    /**
     * Test getting user roles with global vs section scope
     */
    public function testGetUserRolesWithScope()
    {
        // Grant section-scoped role
        $this->auth->grant_role($this->test_user_id, 5, $this->test_section_id, $this->test_admin_id);

        // Create a second test section for testing cross-section role
        $this->CI->db->insert('sections', array(
            'nom' => 'Second Test Section ' . time(),
            'acronyme' => 'ST2'
        ));
        $second_section_id = $this->CI->db->insert_id();

        // Grant role in a different section (to test section filtering)
        $this->auth->grant_role($this->test_user_id, 10, $second_section_id, $this->test_admin_id);

        // Get roles for specific section (should only get section 1 roles)
        $section_roles = $this->model->get_user_roles(
            $this->test_user_id,
            $this->test_section_id,
            FALSE  // exclude global (section filtering)
        );

        $this->assertCount(1, $section_roles, 'Should have exactly 1 role for the first section');
        $this->assertEquals(5, $section_roles[0]['types_roles_id']);

        // Get all roles for user (both sections)
        $all_roles = $this->model->get_user_roles(
            $this->test_user_id,
            NULL,  // No section filter
            FALSE
        );

        $this->assertGreaterThanOrEqual(2, count($all_roles), 'Should have roles from multiple sections');
    }

    /**
     * Test has_role and has_any_role methods
     */
    public function testHasRoleMethods()
    {
        // Grant planchiste role
        $this->auth->grant_role($this->test_user_id, 5, $this->test_section_id, $this->test_admin_id);

        // Test has_role
        $this->assertTrue(
            $this->auth->has_role($this->test_user_id, 'planchiste', $this->test_section_id)
        );

        $this->assertFalse(
            $this->auth->has_role($this->test_user_id, 'club-admin', $this->test_section_id)
        );

        // Test has_any_role
        $this->assertTrue(
            $this->auth->has_any_role(
                $this->test_user_id,
                array('planchiste', 'ca', 'club-admin'),
                $this->test_section_id
            )
        );

        $this->assertFalse(
            $this->auth->has_any_role(
                $this->test_user_id,
                array('ca', 'club-admin'),
                $this->test_section_id
            )
        );
    }

    // ========================================================================
    // PERMISSION MANAGEMENT TESTS
    // ========================================================================

    /**
     * Test adding and removing permissions
     */
    public function testAddAndRemovePermissions()
    {
        // Add permission for planchiste role
        $result = $this->model->add_permission(
            5,  // planchiste
            'vols_planeur',
            'page',
            $this->test_section_id,
            'view'
        );

        $this->assertTrue($result);
        $this->created_permissions[] = $this->CI->db->insert_id();

        // Verify permission was added
        $permissions = $this->model->get_role_permissions(5, $this->test_section_id);
        $this->assertGreaterThan(0, count($permissions));

        // Try to add duplicate (should fail)
        $duplicate = $this->model->add_permission(
            5,
            'vols_planeur',
            'page',
            $this->test_section_id,
            'view'
        );

        $this->assertFalse($duplicate);

        // Remove permission
        $permission_id = $this->created_permissions[0];
        $remove_result = $this->model->remove_permission($permission_id);
        $this->assertTrue($remove_result);
    }

    /**
     * Test wildcard permissions (NULL action = all actions)
     */
    public function testWildcardPermissions()
    {
        // Add wildcard permission (all actions)
        $this->model->add_permission(
            5,
            'vols_planeur',
            NULL,  // NULL = all actions
            $this->test_section_id,
            'view'
        );

        // Grant role to user
        $this->auth->grant_role($this->test_user_id, 5, $this->test_section_id, $this->test_admin_id);

        // Check access to specific action (should be granted via wildcard)
        $has_access = $this->auth->can_access(
            $this->test_user_id,
            'vols_planeur',
            'edit',
            $this->test_section_id
        );

        $this->assertTrue($has_access, 'Wildcard permission should grant access to all actions');
    }

    // ========================================================================
    // DATA ACCESS RULES TESTS
    // ========================================================================

    /**
     * Test data access rules with different scopes
     */
    public function testDataAccessRulesWithScopes()
    {
        // Try to add "own" scope rule for user role (may already exist in database)
        $result = $this->model->add_data_access_rule(
            1,  // user role
            'volsp',
            'own',
            'pilote',  // field to check ownership
            'club',    // section field
            'Users can only view their own flights'
        );

        // Rule may already exist from migration or previous tests - that's ok
        // Just verify we can retrieve it
        $own_rules = $this->model->get_data_access_rules(1, 'volsp');
        $this->assertGreaterThan(0, count($own_rules), 'Should have at least one rule for user role');

        // Add "section" scope rule for planchiste role (use unique combination)
        $result2 = $this->model->add_data_access_rule(
            5,  // planchiste role
            'volsp',
            'section',
            NULL,
            'club',
            'Planchistes can view all flights in their section'
        );

        // This rule is less likely to exist, but if it does, verify retrieval
        $section_rules = $this->model->get_data_access_rules(5, 'volsp');
        $this->assertGreaterThan(0, count($section_rules), 'Should have at least one rule for planchiste role');
    }

    /**
     * Test can_access_data method with row-level security
     */
    public function testCanAccessDataWithRowLevelSecurity()
    {
        // Create data access rule
        $this->model->add_data_access_rule(
            1,  // user role
            'membres',
            'own',
            'user_id',
            'club',
            'Users can only view their own member record'
        );

        // Grant user role
        $this->auth->grant_role($this->test_user_id, 1, $this->test_section_id, $this->test_admin_id);

        // Test with own data (should have access)
        $own_data = array(
            'user_id' => $this->test_user_id,
            'club' => $this->test_section_id
        );

        $has_access_own = $this->auth->can_access_data(
            $this->test_user_id,
            'membres',
            $own_data,
            $this->test_section_id
        );

        $this->assertTrue($has_access_own, 'User should have access to own data');

        // Test with other user's data (should NOT have access)
        $other_data = array(
            'user_id' => 999,
            'club' => $this->test_section_id
        );

        $has_access_other = $this->auth->can_access_data(
            $this->test_user_id,
            'membres',
            $other_data,
            $this->test_section_id
        );

        $this->assertFalse($has_access_other, 'User should NOT have access to other user data');
    }

    // ========================================================================
    // AUDIT LOGGING TESTS
    // ========================================================================

    /**
     * Test that audit log records role grants
     */
    public function testAuditLogRecordsRoleGrants()
    {
        // Count existing audit logs for grant_role action only (more specific)
        $before_count = count($this->model->get_audit_log(array('action_type' => 'grant_role'), 1000));

        // Grant a role
        $this->auth->grant_role($this->test_user_id, 5, $this->test_section_id, $this->test_admin_id);

        // Check audit log for grant_role actions
        $after_count = count($this->model->get_audit_log(array('action_type' => 'grant_role'), 1000));

        $this->assertGreaterThan($before_count, $after_count, 'Audit log should record role grant');

        // Get the latest audit entry for our freshly-created test user. Filtering
        // by target_user_id isolates the assertion from any concurrent audit
        // activity on the shared database (e.g. access_denied rows written by
        // another session between the grant above and this query).
        $latest = $this->model->get_audit_log(
            array('action_type' => 'grant_role', 'target_user_id' => $this->test_user_id),
            1,
            0
        );
        $this->assertCount(1, $latest);
        $this->assertEquals('grant_role', $latest[0]['action_type']);
        $this->assertEquals($this->test_user_id, $latest[0]['target_user_id']);
    }

    /**
     * Test audit log filtering
     */
    public function testAuditLogFiltering()
    {
        // Grant and revoke roles to create audit entries
        $this->auth->grant_role($this->test_user_id, 5, $this->test_section_id, $this->test_admin_id);
        $this->auth->revoke_role($this->test_user_id, 5, $this->test_section_id, $this->test_admin_id);

        // Filter by action type
        $grant_logs = $this->model->get_audit_log(array('action_type' => 'grant_role'));
        $revoke_logs = $this->model->get_audit_log(array('action_type' => 'revoke_role'));

        $this->assertGreaterThan(0, count($grant_logs));
        $this->assertGreaterThan(0, count($revoke_logs));

        // Verify all filtered logs match the action type
        foreach ($grant_logs as $log) {
            $this->assertEquals('grant_role', $log['action_type']);
        }
    }

    // ========================================================================
    // CACHING TESTS
    // ========================================================================

    /**
     * Test permission caching
     */
    public function testPermissionCaching()
    {
        // Grant role and add permission
        $this->auth->grant_role($this->test_user_id, 5, $this->test_section_id, $this->test_admin_id);
        $this->model->add_permission(5, 'test', 'action', $this->test_section_id, 'view');

        // First call (should cache)
        $roles1 = $this->auth->get_user_roles($this->test_user_id, $this->test_section_id);

        // Second call (should use cache - same object returned)
        $roles2 = $this->auth->get_user_roles($this->test_user_id, $this->test_section_id);

        $this->assertEquals($roles1, $roles2);

        // Clear cache
        $this->auth->clear_cache($this->test_user_id);

        // Third call (should re-query)
        $roles3 = $this->auth->get_user_roles($this->test_user_id, $this->test_section_id);

        $this->assertEquals($roles1, $roles3);
    }

    // ========================================================================
    // INTEGRATION WORKFLOW TESTS
    // ========================================================================

    /**
     * Test complete authorization workflow
     */
    public function testCompleteAuthorizationWorkflow()
    {
        // 1. Grant role to user
        $this->auth->grant_role($this->test_user_id, 5, $this->test_section_id, $this->test_admin_id);

        // 2. Add permission to role
        $this->model->add_permission(5, 'vols_planeur', 'page', $this->test_section_id, 'view');

        // 3. Add data access rule
        $this->model->add_data_access_rule(5, 'volsp', 'section', NULL, 'club', 'Section access');

        // 4. Check access (should be granted)
        $has_uri_access = $this->auth->can_access(
            $this->test_user_id,
            'vols_planeur',
            'page',
            $this->test_section_id
        );

        $this->assertTrue($has_uri_access);

        // 5. Check data access
        $flight_data = array('club' => $this->test_section_id);
        $has_data_access = $this->auth->can_access_data(
            $this->test_user_id,
            'volsp',
            $flight_data,
            $this->test_section_id
        );

        $this->assertTrue($has_data_access);

        // 6. Verify audit log has entries
        $audit = $this->model->get_audit_log(array(), 10);
        $this->assertGreaterThan(0, count($audit));
    }
}
