<?php

use PHPUnit\Framework\TestCase;

require_once APPPATH . 'libraries/Mot_de_passe.php';
require_once APPPATH . 'libraries/Renouvellement_mot_de_passe.php';
require_once __DIR__ . '/ComptesDeTest.php';

/**
 * Pièces jointes : formats acceptés et retour à la page d'origine.
 *
 * @feature Pièces jointes
 */
class DepotFichiersTest extends TestCase
{
    use ComptesDeTest;

    /** Dépose un justificatif pendant la saisie d'une écriture */
    private function deposer($nom, $contenu, $cookie)
    {
        $source = tempnam(sys_get_temp_dir(), 'gvv_test_');
        file_put_contents($source, $contenu);
        $r = GvvTestHttp::post_multipart(
            $this->url('compta/upload_temp_attachment'), array(),
            array('file' => array('path' => $source, 'filename' => $nom,
                'type' => 'application/octet-stream')),
            $cookie, array('headers' =>
                "X-Requested-With: XMLHttpRequest\r\n"));
        unlink($source);
        $reponse = json_decode($r['body'], TRUE);
        $this->assertIsArray($reponse, $r['body']);
        if (!empty($reponse['success'])) {
            $chemin = $reponse['file']['temp_path'];
            unlink($chemin);
            @rmdir(dirname($chemin));
        }
        return $reponse;
    }

    /**
     * Scénario: Une page web ou un script ne peut pas servir de justificatif
     *   Étant donné un trésorier qui saisit une écriture
     *   Quand il joint une page web, un script ou une fausse image
     *   Alors le fichier est refusé et les formats acceptés lui sont indiqués
     *   Mais un document courant est accepté
     */
    public function testOnlyDocumentsAreAccepted()
    {
        $cookie = $this->connecter_role('tresorier');
        foreach (array('page.html', 'script.php', 'dessin.svg', 'faux.png',
                'sans_extension') as $nom) {
            $r = $this->deposer($nom, '<script>1</script>', $cookie);
            $this->assertFalse($r['success'], $nom);
            $this->assertStringContainsString('pdf, jpg', $r['error'], $nom);
        }
        foreach (array('facture.pdf', 'releve.CSV', 'photo.heic') as $nom) {
            $r = $this->deposer($nom, "%PDF-1.4\n", $cookie);
            $this->assertTrue($r['success'], $nom . json_encode($r));
        }
    }

    /**
     * Scénario: Après une action, l'utilisateur n'est jamais envoyé vers un autre site
     *   Étant donné un administrateur arrivé depuis un site extérieur
     *   Quand il valide un rattachement sans choisir de pilote
     *   Alors il revient sur une page de l'application
     */
    public function testReturnPageStaysInsideTheApplication()
    {
        $cookie = $this->connecter_role('club-admin');
        $r = GvvTestHttp::post($this->url('acceptance_admin/link_pilot/0'),
            array('pilot_login' => ''), $cookie, array('headers' =>
                "Referer: https://exemple.invalid/piege\r\n"));
        $this->assertSame(302, $r['status']);
        $this->assertStringStartsWith(GvvTestHttp::site(),
            $r['location']);
    }
}
