<?php

use PHPUnit\Framework\TestCase;

require_once APPPATH . 'libraries/Mot_de_passe.php';
require_once APPPATH . 'libraries/Renouvellement_mot_de_passe.php';
require_once __DIR__ . '/ComptesDeTest.php';

/**
 * Gestion des rôles, de leurs titulaires et de leurs droits, sur la base
 * réelle. Le rôle et les comptes sont créés par le test et supprimés à la
 * fin. L'attribution des rôles, les permissions et le journal sont vérifiés
 * par AuthorizationIntegrationTest.
 *
 * @feature Authentification et autorisations
 */
class AuthorizationModelMySqlTest extends TestCase
{
    use ComptesDeTest {
        setUp as private preparer_comptes;
    }

    /** @var Authorization_model */
    private $model;

    protected function setUp(): void
    {
        $this->preparer_comptes();
        $CI = get_instance();
        $CI->load->model('authorization_model');
        $this->model = $CI->authorization_model;
    }

    /** Identifiants des titulaires du rôle du test */
    private function titulaires($section = null, $actifs = true)
    {
        $ids = array_map('intval', array_column($this->model
            ->get_users_with_role($this->role_id, $section, $actifs),
            'user_id'));
        sort($ids);
        return $ids;
    }

    /**
     * Scénario: Un rôle créé par le club est modifiable
     *   Étant donné un rôle créé par le club
     *   Quand l'administrateur change son nom, sa description et sa portée
     *   Alors le rôle porte les nouvelles valeurs
     *   Et il est classé avec les rôles de sa nouvelle portée
     */
    public function testUpdateRole_ChangesCustomRole()
    {
        $this->assertTrue($this->model->update_role($this->role_id,
            $this->prefixe . '_bis', 'Nouvelle description', 'global'));

        $role = $this->model->get_role($this->role_id);
        $this->assertSame($this->prefixe . '_bis', $role['nom']);
        $this->assertSame('Nouvelle description', $role['description']);
        $this->assertContains($this->role_id, array_map('intval',
            array_column($this->model->get_all_roles('global'), 'id')));
        $this->assertNotContains($this->role_id, array_map('intval',
            array_column($this->model->get_all_roles('section'), 'id')));
    }

    /**
     * Scénario: Un rôle prédéfini garde son nom et sa portée
     *   Étant donné un rôle prédéfini de l'application
     *   Quand on tente de changer son nom et sa portée
     *   Alors il reste inchangé
     *   Mais sa description peut être adaptée
     */
    public function testUpdateRole_LeavesSystemRoleUnchanged()
    {
        $this->db->where('id', $this->role_id)
            ->update('types_roles', array('is_system_role' => 1));
        $avant = $this->model->get_role($this->role_id);

        $this->model->update_role($this->role_id, 'autre', 'autre', 'global');
        $this->assertSame($avant, $this->model->get_role($this->role_id));

        $this->model->update_role_description($this->role_id, 'Adaptée');
        $this->assertSame(array_merge($avant, array(
            'description' => 'Adaptée')),
            $this->model->get_role($this->role_id));
    }

    /**
     * Scénario: Supprimer un rôle retire les droits qui en dépendent
     *   Étant donné un rôle créé par le club, avec des droits et un titulaire
     *   Quand le rôle est supprimé
     *   Alors ses droits disparaissent et plus personne ne le détient
     *   Mais son ancien titulaire garde son compte et ses autres rôles
     */
    public function testDeleteRole_RemovesRightsButKeepsHolder()
    {
        $id = $this->creer('a', true);
        $this->db->insert('role_permissions', array(
            'types_roles_id' => $this->role_id, 'controller' => 'essai',
            'section_id' => $this->premiere_section(),
            'created' => date('Y-m-d H:i:s')));
        $this->model->add_data_access_rule($this->role_id, 'essai', 'own');
        $this->assertCount(2, $this->model->get_user_roles($id));

        $this->assertTrue($this->model->delete_role($this->role_id));

        $this->assertEmpty($this->model->get_role($this->role_id));
        $this->assertSame(array(), $this->titulaires(null, false));
        $this->assertSame(array(),
            $this->model->get_role_permissions($this->role_id));
        $this->assertSame(array(),
            $this->model->get_data_access_rules($this->role_id, 'essai'));
        $this->assertSame(array('user'), array_column(
            $this->model->get_user_roles($id), 'role_name'));
    }

    /**
     * Scénario: La liste des titulaires d'un rôle suit les sections et les retraits
     *   Étant donné un rôle détenu par un membre dans une section
     *   Et par un autre membre dans une autre section
     *   Et retiré à un troisième
     *   Quand on demande qui détient ce rôle
     *   Alors les deux premiers sont cités, chacun dans sa section
     *   Et le troisième n'apparaît que si l'on demande aussi les anciens titulaires
     */
    public function testGetUsersWithRole_FiltersSectionAndRevoked()
    {
        $sections = array_map('intval', array_column($this->db->query(
            'SELECT id FROM sections WHERE id > 0 ORDER BY id LIMIT 2')
            ->result_array(), 'id'));
        $this->assertCount(2, $sections, 'il faut deux sections');
        $a = $this->creer('a', true);
        $b = $this->creer('b');
        $this->attribuer($b, $this->role_id, null, $sections[1]);
        $c = $this->creer('c');
        $this->attribuer($c, $this->role_id, date('Y-m-d H:i:s'));

        $this->assertSame(array($a, $b), $this->titulaires());
        $this->assertSame(array($a), $this->titulaires($sections[0]));
        $this->assertSame(array($b), $this->titulaires($sections[1]));
        $this->assertSame(array($a, $b, $c), $this->titulaires(null, false));
    }

    /**
     * Scénario: Une même règle d'accès n'est pas donnée deux fois à un rôle
     *   Étant donné un rôle qui a déjà une règle d'accès à des données
     *   Quand on la lui donne de nouveau
     *   Alors la demande est refusée
     *   Et le rôle ne la porte qu'une fois
     */
    public function testAddDataAccessRule_RefusesDuplicate()
    {
        $regle = array($this->role_id, 'essai', 'own');
        $this->assertTrue($this->model->add_data_access_rule(...$regle));

        $this->assertFalse($this->model->add_data_access_rule(...$regle));

        $this->assertCount(1,
            $this->model->get_data_access_rules($this->role_id, 'essai'));
    }

    /**
     * Scénario: Une règle d'accès générale vaut pour toutes les données
     *   Étant donné un rôle avec une règle propre à un type de données
     *   Et une règle valable pour toutes les données
     *   Quand on cherche les règles d'un autre type de données
     *   Alors seule la règle générale s'applique
     *   Et plus aucune ne s'applique une fois la règle générale retirée
     */
    public function testDataAccessRules_WildcardAndRemoval()
    {
        $this->model->add_data_access_rule($this->role_id, 'essai', 'own');
        $this->model->add_data_access_rule($this->role_id, '*', 'all');
        $this->assertCount(2,
            $this->model->get_data_access_rules($this->role_id, 'essai'));

        $regles = $this->model->get_data_access_rules($this->role_id, 'autre');
        $this->assertSame(array('*'), array_column($regles, 'table_name'));

        $this->model->remove_data_access_rule($regles[0]['id']);
        $this->assertSame(array(),
            $this->model->get_data_access_rules($this->role_id, 'autre'));
        $this->assertCount(1,
            $this->model->get_data_access_rules($this->role_id, 'essai'));
    }
}
