<?php

/**
 * @feature Cotisations et licences
 */

use PHPUnit\Framework\TestCase;

/**
 * MySQL integration tests for licences_model member_status filter.
 *
 * Verifies that per_year() and per_year_detail() use the role 'user'
 * (not membres.actif) to filter active/inactive members.
 */
class LicencesActifRoleTest extends TestCase
{
    /** @var CI_Controller */
    private $CI;

    /** @var Licences_model */
    private $model;

    protected function setUp(): void
    {
        $this->CI =& get_instance();
        $this->CI->load->model('licences_model');
        $this->model = $this->CI->licences_model;

        if (!$this->CI->db->conn_id) {
            $this->markTestSkipped('Database connection not available');
        }
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    private function getActiveLogins(): array
    {
        $rows = $this->CI->db->query("
            SELECT DISTINCT u.username
            FROM users u
            INNER JOIN user_roles_per_section urps ON urps.user_id = u.id
            INNER JOIN types_roles tr ON tr.id = urps.types_roles_id
            WHERE tr.nom = 'user'
        ")->result_array();
        return array_column($rows, 'username');
    }

    private function getInactiveLogins(): array
    {
        $rows = $this->CI->db->query("
            SELECT m.mlogin
            FROM membres m
            INNER JOIN users u ON u.username = m.mlogin
            WHERE m.mlogin NOT IN (
                SELECT u2.username
                FROM users u2
                INNER JOIN user_roles_per_section urps ON urps.user_id = u2.id
                INNER JOIN types_roles tr ON tr.id = urps.types_roles_id
                WHERE tr.nom = 'user'
            )
            LIMIT 20
        ")->result_array();
        return array_column($rows, 'mlogin');
    }

    // -------------------------------------------------------------------------
    // per_year() tests
    // -------------------------------------------------------------------------

    public function testPerYearActiveReturnsArray()
    {
        $result = $this->model->per_year(0, null, null, 'active', null, 'csv');
        $this->assertIsArray($result);
        $this->assertArrayHasKey('data', $result);
        $this->assertArrayHasKey('total', $result);
    }

    // -------------------------------------------------------------------------
    // per_year_detail() tests
    // -------------------------------------------------------------------------

    public function testPerYearDetailActiveReturnsArray()
    {
        $year = (int)date('Y');
        $result = $this->model->per_year_detail($year, 'active');
        $this->assertIsArray($result);
        $this->assertArrayHasKey('members', $result);
        $this->assertArrayHasKey('sections', $result);
    }

    /**
     * Scénario: Le détail des licences limité aux actifs ne montre que des membres actifs
     *   Étant donné des membres actifs et des membres inactifs
     *   Quand on demande le détail des licences de l'année pour les membres actifs
     *   Alors tous les membres présentés ont un accès actif à une section
     */
    public function testPerYearDetailActiveOnlyContainsMembersWithUserRole()
    {
        $year = (int)date('Y');
        $result = $this->model->per_year_detail($year, 'active');
        $activeLogins = $this->getActiveLogins();

        if (empty($activeLogins)) {
            $this->markTestSkipped('No members with user role in database');
        }

        foreach ($result['members'] as $member) {
            $this->assertContains(
                $member['mlogin'],
                $activeLogins,
                "per_year_detail active: member '{$member['mlogin']}' has no user role"
            );
        }
    }

    /**
     * Scénario: Le détail des licences limité aux inactifs ne montre aucun membre actif
     *   Étant donné des membres actifs et des membres inactifs
     *   Quand on demande le détail des licences de l'année pour les membres inactifs
     *   Alors aucun membre présenté n'a d'accès actif à une section
     */
    public function testPerYearDetailInactiveExcludesMembersWithUserRole()
    {
        $year = (int)date('Y');
        $result = $this->model->per_year_detail($year, 'inactive');
        $activeLogins = $this->getActiveLogins();

        foreach ($result['members'] as $member) {
            $this->assertNotContains(
                $member['mlogin'],
                $activeLogins,
                "per_year_detail inactive: member '{$member['mlogin']}' has user role but returned as inactive"
            );
        }
    }

    /**
     * Scénario: Le détail des licences de tous les membres comprend au moins les actifs
     *   Étant donné des membres actifs et des membres inactifs
     *   Quand on demande le détail des licences de l'année pour tous les membres
     *   Alors il y a au moins autant de membres que dans le détail des seuls actifs
     */
    public function testPerYearDetailAllReturnsBothActiveAndInactive()
    {
        $inactiveLogins = $this->getInactiveLogins();

        if (empty($inactiveLogins)) {
            $this->markTestSkipped('No inactive members in database');
        }

        $year = (int)date('Y');
        $all      = $this->model->per_year_detail($year, 'all');
        $active   = $this->model->per_year_detail($year, 'active');

        $this->assertGreaterThanOrEqual(
            count($active['members']),
            count($all['members']),
            "per_year_detail 'all' should return at least as many members as 'active'"
        );
    }

    /**
     * Scénario: Le tableau des cotisations suit le choix des membres
     *   Étant donné un membre qui a accès à une section et un autre qui n'en a pas
     *   Quand on affiche les cotisations des membres actifs
     *   Alors seul le premier est présenté
     *   Quand on affiche celles des membres inactifs
     *   Alors seul le second est présenté
     *   Quand on affiche celles de tous les membres
     *   Alors les deux sont présentés
     */
    public function testPerYearFollowsTheChosenMembers()
    {
        $db = $this->CI->db;
        $nom = 'ZLIC' . uniqid();
        $section = GvvTestClub::premiere_section($db);
        $role = $db->where('nom', 'user')->get('types_roles')->row()->id;
        $users = array();
        try {
            foreach (array('actif', 'inactif') as $etat) {
                $db->insert('membres', array('mlogin' => $nom . $etat,
                    'mnom' => $nom, 'mprenom' => $etat));
                $db->insert('users', array('username' => $nom . $etat,
                    'password' => '!', 'email' => "$nom$etat@example.org",
                    'last_ip' => '127.0.0.1'));
                $users[] = (int) $db->insert_id();
            }
            $db->insert('user_roles_per_section', array(
                'user_id' => $users[0], 'types_roles_id' => $role,
                'section_id' => $section, 'granted_at' => date('Y-m-d H:i:s')));

            foreach (array('active' => array('actif'),
                    'inactive' => array('inactif'),
                    'all' => array('actif', 'inactif')) as $choix => $attendus) {
                $lignes = $this->model->per_year(0, null, null, $choix, null,
                    'csv')['data'];
                $presents = array();
                foreach ($lignes as $ligne) {
                    if (strpos($ligne[0], $nom) === 0) {
                        $presents[] = substr($ligne[0], strlen($nom) + 1);
                    }
                }
                $this->assertSame($attendus, $presents, $choix);
            }
        } finally {
            foreach ($users as $id) {
                $db->where('user_id', $id)->delete('user_roles_per_section');
                $db->where('id', $id)->delete('users');
            }
            $db->where('mnom', $nom)->delete('membres');
        }
    }
}
