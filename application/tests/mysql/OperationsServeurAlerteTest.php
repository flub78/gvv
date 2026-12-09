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

    /**
     * Scénario: Une opération mal décrite n'empêche pas l'affichage des pages
     *   Étant donné une opération serveur dont la vérification provoque une erreur
     *   Quand les opérations à signaler sont recherchées pour l'affichage d'une page
     *   Alors aucune opération n'est signalée
     *   Et la page peut s'afficher normalement
     */
    public function testAffichage_OperationEnErreurNeBloquePasLaPage()
    {
        $repertoire = sys_get_temp_dir() . '/gvv_operations_erreur_' . uniqid('', true);
        mkdir($repertoire, 0700);
        file_put_contents("$repertoire/001_essai_erreur.php", '<?php class Operation_essai_erreur extends Operation_serveur {
            public function nature() { return self::SECURITE; }
            public function portee() { return self::INSTANCE; }
            public function niveau_migration() { return 0; }
            public function commande(array $c) { return "true"; }
            public function annulation(array $c) { return "true"; }
            public function faite(array $c) { return strlen(array()); }
        }');
        try {
            $registre = new Operations_serveur(array('repertoire' => $repertoire, 'contexte' => array()));
            $this->assertSame(array(), $registre->a_faire_sur_ce_serveur());
        } finally {
            unlink("$repertoire/001_essai_erreur.php");
            rmdir($repertoire);
        }
    }
}
