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
    private $section_active;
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
        $this->section_active = (int) $section->id;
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

    private function modifier($role_id, $action, $section = 0)
    {
        $r = GvvTestHttp::post(GvvTestHttp::base_url() . 'authorization/edit_user_roles', array(
            'user_id' => $this->user_id, 'types_roles_id' => $role_id,
            'section_id' => $section, 'action' => $action), $this->cookie,
            array('headers' => "X-Requested-With: XMLHttpRequest\r\n"));
        $json = json_decode($r['body'], true);
        $this->assertTrue($json['success'] ?? null, $action . ' : ' . substr($r['body'], 0, 300));
        return $json['message'];
    }

    /**
     * Scénario: Les titulaires d'un rôle valable pour tout le club sont visibles depuis une section
     *   Étant donné un administrateur du club qui travaille dans une section
     *   Quand il donne à une personne un rôle qui vaut pour tout le club
     *   Alors cette personne figure parmi les titulaires de ce rôle
     *   Et il peut encore y ajouter quelqu'un
     *   Quand il lui retire ce rôle
     *   Alors un message en français confirme le retrait
     *   Et elle n'y figure plus
     */
    public function testGlobalRoleMembersAreListedWhateverTheSection()
    {
        $role = $this->role_id('backup_db');
        $this->assertFalse($this->est_listee($this->page($role)));

        $this->modifier($role, 'grant');
        $body = $this->page($role);
        $this->assertTrue($this->est_listee($body));
        $this->assertStringContainsString('id="btnAddMember"', $body);

        $this->assertSame('Rôle retiré', $this->modifier($role, 'revoke'));
        $this->assertFalse($this->est_listee($this->page($role)));
    }

    /**
     * Scénario: Les titulaires d'un rôle de section restent ceux de la section
     *   Étant donné une personne qui a un rôle dans une autre section
     *   Quand l'administrateur du club consulte les titulaires de ce rôle dans la sienne
     *   Alors cette personne n'y figure pas
     *   Quand elle reçoit aussi ce rôle dans la section de l'administrateur
     *   Alors elle y figure
     */
    public function testSectionRoleMembersStayFilteredBySection()
    {
        $role = $this->role_id('planchiste');
        $this->attribuer($role, $this->section_id);
        $this->assertFalse($this->est_listee($this->page($role)));

        $this->attribuer($role, $this->section_active);
        $this->assertTrue($this->est_listee($this->page($role)));
    }

    private function attribuer($role_id, $section_id, $revoked_at = null)
    {
        $attribution = array('user_id' => $this->user_id,
            'types_roles_id' => $role_id, 'granted_at' => date('Y-m-d H:i:s'));
        if ($section_id) {
            $attribution['section_id'] = $section_id;
        }
        if ($revoked_at) {
            $attribution['revoked_at'] = $revoked_at;
        }
        $this->db->insert('user_roles_per_section', $attribution);
    }

    private function lignes_attributions()
    {
        $page = GvvTestHttp::get(GvvTestHttp::base_url() . 'user_roles_per_section/page', $this->cookie);
        $this->assertSame(200, $page['status']);
        $this->assertStringNotContainsString('A PHP Error was encountered', $page['body']);
        preg_match_all('#<tr[^>]*>(?:(?!</tr>).)*' . $this->username . '(?:(?!</tr>).)*</tr>#s',
            $page['body'], $lignes);
        return $lignes[0];
    }

    /**
     * Scénario: La liste des attributions montre les rôles en vigueur, y compris ceux de tout le club
     *   Étant donné une personne à qui un rôle de section a été retiré
     *   Quand l'administrateur du club consulte les attributions depuis une section
     *   Alors cette personne n'y figure pas
     *   Quand elle reçoit un rôle qui vaut pour tout le club
     *   Alors elle y figure une seule fois, avec la mention « Global »
     */
    public function testAssignmentsListShowsGlobalRolesAndHidesRevokedOnes()
    {
        $this->attribuer($this->role_id('planchiste'), $this->section_active, date('Y-m-d H:i:s'));
        $this->assertCount(0, $this->lignes_attributions());

        $this->attribuer($this->role_id('backup_db'), null);
        $lignes = $this->lignes_attributions();
        $this->assertCount(1, $lignes);
        $this->assertStringContainsString('Global', $lignes[0]);
    }

    /**
     * Scénario: L'administrateur voit les rôles d'une personne dans chaque section
     *   Étant donné une personne sans aucun rôle
     *   Quand l'administrateur lui donne un rôle dans une section et un autre pour tout le club
     *   Alors la liste des utilisateurs présente ces deux rôles, et la section du premier
     *   Quand il retire le rôle de section
     *   Alors seul le rôle valable pour tout le club est encore présenté
     */
    public function testUserListShowsRolesOfEachSection()
    {
        $this->assertSame(array(), $this->roles_affiches());

        $this->modifier($this->role_id('planchiste'), 'grant',
            $this->section_id);
        $this->modifier($this->role_id('backup_db'), 'grant');
        $this->assertSame(array('backup_db' => null,
            'planchiste' => $this->username), $this->roles_affiches());

        $this->modifier($this->role_id('planchiste'), 'revoke',
            $this->section_id);
        $this->assertSame(array('backup_db' => null),
            $this->roles_affiches());
    }

    /**
     * Scénario: L'administrateur ne règle les droits que par les rôles
     *   Étant donné un administrateur du club
     *   Quand il consulte la gestion des autorisations et la liste des rôles
     *   Alors rien ne lui propose de définir des règles d'accès aux données
     *   Et l'ancienne adresse de cet écran ne mène plus à rien
     */
    public function testDataAccessRulesScreenIsGone()
    {
        foreach (array('authorization', 'authorization/roles') as $adresse) {
            $page = GvvTestHttp::get(
                GvvTestHttp::base_url() . $adresse, $this->cookie);
            $this->assertSame(200, $page['status']);
            $this->assertStringNotContainsString(
                'A PHP Error was encountered', $page['body']);
            $this->assertStringContainsString(
                'authorization/' . ($adresse === 'authorization'
                    ? 'user_roles' : 'role_members/'), $page['body']);
            $this->assertStringNotContainsString(
                "Règles d'accès aux données",
                html_entity_decode($page['body'], ENT_QUOTES));
        }
        $page = GvvTestHttp::get(GvvTestHttp::base_url()
            . 'authorization/data_access_rules', $this->cookie);
        $this->assertSame(404, $page['status']);
    }

    /** Rôles de la personne sur la page des utilisateurs : nom => section */
    private function roles_affiches()
    {
        $page = GvvTestHttp::get(
            GvvTestHttp::base_url() . 'authorization/user_roles', $this->cookie);
        $this->assertSame(200, $page['status']);
        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?>' . $page['body']);
        $x = new DOMXPath($dom);
        $bouton = $x->query("//button[@data-user-id='{$this->user_id}']");
        $this->assertSame(1, $bouton->length, 'personne présentée');
        $roles = array_column(json_decode(
            $bouton->item(0)->getAttribute('data-user-roles'), true),
            'section_name', 'role_name');
        ksort($roles);
        // Chaque rôle a son étiquette sur la ligne de la personne
        $this->assertSame(count($roles), $x->query(
            "ancestor::tr//span[@data-role-id]", $bouton->item(0))->length);
        return $roles;
    }
}
