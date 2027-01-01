<?php

use PHPUnit\Framework\TestCase;

require_once APPPATH . 'libraries/Mot_de_passe.php';
require_once APPPATH . 'libraries/Renouvellement_mot_de_passe.php';
require_once APPPATH . 'libraries/Contexte_club.php';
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
     * Le même cookie de session, comme si la dernière activité remontait à
     * ce nombre de secondes : l'application renouvelle alors la session.
     */
    private function vieillir_session($cookie, $secondes)
    {
        list($nom, $valeur) = explode('=', $cookie, 2);
        $donnees = substr(urldecode($valeur), 0, -32);
        $donnees = preg_replace_callback(
            '/(s:13:"last_activity";(?:i:|s:10:"))(\d+)/',
            function ($m) use ($secondes) {
                return $m[1] . ($m[2] - $secondes);
            }, $donnees, 1, $nombre);
        $this->assertSame(1, $nombre, 'date de la session');
        $contexte = Contexte_club::actuel();
        if ($contexte->est_heberge()) {
            $cle = $contexte->cle_session();
        } else {
            $config = array();
            include APPPATH . 'config/config.php';
            $cle = $config['encryption_key'];
        }
        return $nom . '=' . urlencode($donnees . md5($donnees . $cle));
    }

    /**
     * Scénario: Prendre son temps pour saisir une écriture ne perd pas les pièces
     *   Étant donné un trésorier qui a joint une pièce à une écriture en cours
     *   Quand il poursuit sa saisie plus de cinq minutes après
     *   Alors la pièce est toujours jointe à sa saisie
     */
    public function testPendingFileSurvivesSessionRenewal()
    {
        $cookie = $this->connecter_role('tresorier');
        $nom = $this->prefixe . '.csv';
        $source = tempnam(sys_get_temp_dir(), 'gvv_test_');
        file_put_contents($source, "a;b\n");
        $r = GvvTestHttp::post_multipart(
            $this->url('compta/upload_temp_attachment'), array(),
            array('file' => array('path' => $source, 'filename' => $nom,
                'type' => 'text/csv')),
            $cookie, array('headers' =>
                "X-Requested-With: XMLHttpRequest\r\n"));
        unlink($source);
        $reponse = json_decode($r['body'], TRUE);
        $this->assertTrue($reponse['success'], $r['body']);
        try {
            $page = $this->ouvrir('compta/depenses',
                $this->vieillir_session($cookie, 400));
            $nouveau = GvvTestHttp::session_cookie($page['headers']);
            $this->assertNotNull($nouveau, 'session renouvelée');
            $this->cookies[] = $nouveau;
            $this->assertSame(200, $page['status'], (string) $page['location']);
            $this->assertStringContainsString($nom, $page['body']);
        } finally {
            $chemin = $reponse['file']['temp_path'];
            unlink($chemin);
            @rmdir(dirname($chemin));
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
