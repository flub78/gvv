<?php

use PHPUnit\Framework\TestCase;

if (!defined('BASEPATH')) {
    define('BASEPATH', true);
}
require_once APPPATH . 'libraries/Operations_serveur.php';

/**
 * @feature Opérations serveur
 *
 * Signalement des opérations serveur sur gvv.net, par HTTP. L'état attendu
 * est constaté sur le serveur par le registre : le test reste valable avant
 * et après le déplacement des fichiers.
 */
class OperationsServeurAlerteTest extends TestCase
{
    private $cookies = array();

    protected function tearDown(): void
    {
        foreach ($this->cookies as $cookie) {
            GvvTestHttp::get(GvvTestHttp::base_url() . 'auth/logout', $cookie);
        }
        $this->cookies = array();
    }

    private function page($user, $route)
    {
        $cookie = GvvTestHttp::login($user, 'password');
        $this->assertNotEmpty($cookie, "connexion de $user");
        $this->cookies[] = $cookie;
        $response = GvvTestHttp::get(GvvTestHttp::base_url() . $route, $cookie);
        $this->assertSame(200, $response['status'], "$user $route");
        return $response['body'];
    }

    private function a_faire()
    {
        $registre = new Operations_serveur();
        return $registre->a_faire($registre->niveau_base());
    }

    /**
     * Scénario: L'administrateur est averti des opérations serveur à faire
     *   Étant donné une instance à laquelle il reste des opérations serveur à faire
     *   Quand un administrateur ouvre son tableau de bord
     *   Alors une alerte liste ces opérations avec la commande à lancer
     *   Et elle peut être refermée
     *   Mais un membre sans responsabilité d'administration ne la voit pas
     */
    public function testAlerte_VisibleDesAdministrateursSeulement()
    {
        $a_faire = $this->a_faire();
        $admin = $this->page('testadmin', 'welcome');

        if (empty($a_faire)) {
            $this->assertStringNotContainsString('operationsServeurAlert', $admin);
        } else {
            $this->assertStringContainsString('id="operationsServeurAlert"', $admin);
            $this->assertStringContainsString('btn-close', $admin);
            foreach ($a_faire as $operation) {
                $this->assertStringContainsString('data-operation="' . $operation->nom() . '"', $admin);
            }
            $this->assertStringContainsString('gvv_storage_move.php', $admin);
        }

        $membre = $this->page('asterix', 'welcome');
        $this->assertStringNotContainsString('operationsServeurAlert', $membre);
    }

    /**
     * Scénario: L'administrateur du serveur liste les opérations à faire en ligne de commande
     *   Étant donné une instance de GVV sur un serveur
     *   Quand l'administrateur du serveur demande les opérations serveur à faire en ligne de commande
     *   Alors chaque opération à faire est listée avec la commande qui la lance et celle qui l'annule
     *   Et la commande signale un échec tant qu'une opération de sécurité reste à faire
     */
    public function testLigneDeCommande_ListeEtCodeDeRetour()
    {
        $a_faire = $this->a_faire();
        $racine = realpath(APPPATH . '..');
        exec('cd ' . escapeshellarg($racine) . ' && ' . escapeshellarg(PHP_BINARY) . ' index.php operations 2>&1', $sortie, $code);
        $texte = implode("\n", $sortie);

        if (empty($a_faire)) {
            $this->assertSame(0, $code, $texte);
            $this->assertStringContainsString('Aucune opération serveur à faire', $texte);
            return;
        }
        foreach ($a_faire as $operation) {
            $this->assertStringContainsString(sprintf('%03d', $operation->numero()), $texte);
        }
        $this->assertStringContainsString('gvv_storage_move.php', $texte);
        $this->assertStringContainsString('--rollback', $texte);
        $this->assertSame(Operations_serveur::contient_securite($a_faire) ? 1 : 0, $code, $texte);
    }
}
