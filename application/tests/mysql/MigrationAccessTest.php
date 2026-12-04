<?php

use PHPUnit\Framework\TestCase;

/**
 * @feature Sauvegarde et migrations
 *
 * Accès à la mise à jour de la base, par HTTP sur gvv.net. La demande de
 * migration envoyée par le membre vise le niveau actuel de la base : même si
 * le contrôle d'accès manquait, elle ne changerait rien.
 */
class MigrationAccessTest extends TestCase
{
    private $cookies = array();

    protected function tearDown(): void
    {
        foreach ($this->cookies as $cookie) {
            GvvTestHttp::get(GvvTestHttp::base_url() . 'auth/logout', $cookie);
        }
        $this->cookies = array();
    }

    private function login($user)
    {
        $cookie = GvvTestHttp::login($user, 'password');
        $this->assertNotEmpty($cookie, "connexion de $user");
        $this->cookies[] = $cookie;
        return $cookie;
    }

    private function niveau_base()
    {
        $CI = &get_instance();
        return (int) $CI->db->select('version')->get('migrations')->row()->version;
    }

    /**
     * Scénario: Un membre sans responsabilité d'administration ne peut pas mettre à jour la base
     *   Étant donné un membre connecté qui n'administre pas le club
     *   Quand il ouvre la page de mise à jour de la base
     *   Ou qu'il demande une mise à jour de la base
     *   Ou qu'il demande la configuration technique du serveur
     *   Alors l'accès lui est refusé
     *   Et la base reste à son niveau
     */
    public function testMembre_AccesRefuse()
    {
        $niveau = $this->niveau_base();
        $cookie = $this->login('asterix');

        foreach (array('migration', 'migration/info') as $route) {
            $response = GvvTestHttp::get(GvvTestHttp::base_url() . $route, $cookie);
            $this->assertSame(302, $response['status'], $route);
            $this->assertStringContainsString('auth/deny', $response['location'], $route);
            $this->assertStringNotContainsString('migration/to_level', $response['body'], $route);
        }

        $response = GvvTestHttp::post(GvvTestHttp::base_url() . 'migration/to_level', array(
            'target_level'  => $niveau,
            'program_level' => $niveau,
            'base_level'    => $niveau,
        ), $cookie);
        $this->assertSame(302, $response['status']);
        $this->assertStringContainsString('auth/deny', $response['location']);
        $this->assertSame($niveau, $this->niveau_base());
    }

    /**
     * Scénario: L'administrateur du club accède à la mise à jour de la base
     *   Étant donné un administrateur du club connecté
     *   Quand il ouvre la page de mise à jour de la base
     *   Alors il voit le niveau de la base et peut choisir le niveau à atteindre
     */
    public function testAdministrateur_AccesAutorise()
    {
        $cookie = $this->login('testadmin');

        $response = GvvTestHttp::get(GvvTestHttp::base_url() . 'migration', $cookie);

        $this->assertSame(200, $response['status']);
        $this->assertStringContainsString('migration/to_level', $response['body']);
    }
}
