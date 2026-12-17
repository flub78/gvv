<?php

use PHPUnit\Framework\TestCase;

/**
 * @feature Authentification et autorisations
 *
 * Page des membres d'un rôle, par HTTP. Le test crée son propre compte, sa
 * section et ses attributions, et supprime le tout en tearDown.
 */
class RoleMembersPageTest extends TestCase
{
    private $db;
    private $user_id;
    private $username;
    private $section_id;
    private $cookie;

    protected function setUp(): void
    {
        $this->db = get_instance()->db;
        $this->username = 'test_role_' . uniqid();
        $this->db->insert('users', array('username' => $this->username,
            'password' => 'x', 'email' => $this->username . '@example.com',
            'last_ip' => '127.0.0.1'));
        $this->user_id = (int) $this->db->insert_id();
        $this->db->insert('sections', array('nom' => $this->username, 'description' => 'test'));
        $this->section_id = (int) $this->db->insert_id();

        $section = $this->db->query('SELECT MIN(id) AS id FROM sections'
            . ' WHERE id > 0 AND id <> ' . $this->section_id)->row();
        $login = GvvTestHttp::post(GvvTestHttp::base_url() . 'auth/login', array(
            'username' => 'testadmin', 'password' => 'password', 'section' => $section->id));
        $this->cookie = GvvTestHttp::session_cookie($login['headers']);
        $this->assertNotEmpty($this->cookie, 'connexion de testadmin');
    }

    protected function tearDown(): void
    {
        if ($this->cookie) {
            GvvTestHttp::get(GvvTestHttp::base_url() . 'auth/logout', $this->cookie);
        }
        if ($this->user_id) {
            $this->db->where('target_user_id', $this->user_id)->delete('authorization_audit_log');
            $this->db->where('user_id', $this->user_id)->delete('user_roles_per_section');
            $this->db->where('id', $this->user_id)->delete('users');
        }
        if ($this->section_id) {
            $this->db->where('id', $this->section_id)->delete('sections');
        }
    }

    private function role_id($nom)
    {
        return (int) $this->db->where('nom', $nom)->get('types_roles')->row()->id;
    }

    private function page($role_id)
    {
        $page = GvvTestHttp::get(GvvTestHttp::base_url() . 'authorization/role_members/' . $role_id, $this->cookie);
        $this->assertSame(200, $page['status']);
        $this->assertStringContainsString('membersTable', $page['body']);
        $this->assertStringNotContainsString('A PHP Error was encountered', $page['body']);
        return $page['body'];
    }

    private function est_listee($body)
    {
        return strpos($body, 'data-user-id="' . $this->user_id . '"') !== false;
    }

    private function modifier($role_id, $action)
    {
        $r = GvvTestHttp::post(GvvTestHttp::base_url() . 'authorization/edit_user_roles', array(
            'user_id' => $this->user_id, 'types_roles_id' => $role_id,
            'section_id' => 0, 'action' => $action), $this->cookie,
            array('headers' => "X-Requested-With: XMLHttpRequest\r\n"));
        $json = json_decode($r['body'], true);
        $this->assertTrue($json['success'] ?? null, $action . ' : ' . substr($r['body'], 0, 300));
    }

    /**
     * Scénario: Les titulaires d'un rôle valable pour tout le club sont visibles depuis une section
     *   Étant donné un administrateur du club qui travaille dans une section
     *   Quand il donne à une personne un rôle qui vaut pour tout le club
     *   Alors cette personne figure parmi les titulaires de ce rôle
     *   Et il peut encore y ajouter quelqu'un
     *   Quand il lui retire ce rôle
     *   Alors elle n'y figure plus
     */
    public function testGlobalRoleMembersAreListedWhateverTheSection()
    {
        $role = $this->role_id('backup_db');
        $this->assertFalse($this->est_listee($this->page($role)));

        $this->modifier($role, 'grant');
        $body = $this->page($role);
        $this->assertTrue($this->est_listee($body));
        $this->assertStringContainsString('id="btnAddMember"', $body);

        $this->modifier($role, 'revoke');
        $this->assertFalse($this->est_listee($this->page($role)));
    }

    /**
     * Scénario: Les titulaires d'un rôle de section restent ceux de la section
     *   Étant donné une personne qui a un rôle dans une autre section
     *   Quand l'administrateur du club consulte les titulaires de ce rôle dans la sienne
     *   Alors cette personne n'y figure pas
     */
    public function testSectionRoleMembersStayFilteredBySection()
    {
        $role = $this->role_id('planchiste');
        $this->db->insert('user_roles_per_section', array('user_id' => $this->user_id,
            'types_roles_id' => $role, 'section_id' => $this->section_id,
            'granted_at' => date('Y-m-d H:i:s')));
        $this->assertFalse($this->est_listee($this->page($role)));
    }
}
