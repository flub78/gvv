<?php

use PHPUnit\Framework\TestCase;

require_once APPPATH . 'libraries/Mot_de_passe.php';
require_once APPPATH . 'libraries/Renouvellement_mot_de_passe.php';
require_once __DIR__ . '/ComptesDeTest.php';

/**
 * Vie d'une session : ouverture, fin quand le compte est fermé, connexion
 * automatique. Le test crée ses comptes et les supprime.
 *
 * @feature Authentification et autorisations
 */
class SessionsOuvertesTest extends TestCase
{
    use ComptesDeTest;

    /** Le cookie d'une réponse, tel qu'un navigateur le renverrait */
    private function cookie_de($reponse, $nom)
    {
        $valeur = null;
        foreach ($reponse['headers'] as $entete) {
            if (preg_match('/^Set-Cookie:\s*' . $nom . '=([^;]*)/i',
                    $entete, $m)) {
                $valeur = $nom . '=' . $m[1];
            }
        }
        return $valeur;
    }

    private function assertSessionFermee($cookie)
    {
        $r = $this->ouvrir('reservations', $cookie);
        $this->assertStringContainsString('auth/login?error=account_closed',
            (string) $r['location']);
        $this->assertStringContainsString('session est fermée',
            GvvTestHttp::get($r['location'])['body']);
        // Et elle le reste
        $r = $this->ouvrir('reservations', $cookie);
        $this->assertStringContainsString('auth/login',
            (string) $r['location']);
    }

    /**
     * Scénario: Exclure un compte ferme ses sessions ouvertes
     *   Étant donné un membre connecté qui a demandé à rester connecté
     *   Quand son compte est exclu
     *   Alors la page suivante lui annonce que sa session est fermée
     *   Et un script de la page ouverte est refusé lui aussi
     *   Et il n'est plus reconnu automatiquement
     */
    public function testBannedAccountSessionIsClosed()
    {
        $id = $this->creer('a');
        $cookie = $this->connecter($this->prefixe . 'a', null,
            array('remember' => 1));
        $script = $this->connecter($this->prefixe . 'a');
        $this->assertSame(200, $this->ouvrir('reservations', $cookie)['status']);

        $this->db->where('id', $id)->update('users', array('banned' => 1));

        $r = GvvTestHttp::get($this->url('reservations'), $script,
            array('headers' => "X-Requested-With: XMLHttpRequest\r\n"));
        $this->assertSame(401, $r['status']);
        $this->assertStringContainsString('mdp_compte_ferme', $r['body']);
        $this->assertSessionFermee($cookie);
    }

    /**
     * Scénario: Supprimer un compte ferme ses sessions ouvertes
     *   Étant donné un membre connecté
     *   Quand son compte est supprimé
     *   Alors la page suivante lui annonce que sa session est fermée
     */
    public function testDeletedAccountSessionIsClosed()
    {
        $id = $this->creer('a');
        $cookie = $this->connecter($this->prefixe . 'a');
        $this->assertSame(200, $this->ouvrir('reservations', $cookie)['status']);

        $this->db->where('user_id', $id)->delete('user_roles_per_section');
        $this->db->where('id', $id)->delete('users');

        $this->assertSessionFermee($cookie);
    }

    /**
     * Scénario: La session d'avant la connexion ne donne pas accès au compte
     *   Étant donné un visiteur dont la session a pu être préparée par un tiers
     *   Quand il se connecte
     *   Alors il a accès à GVV avec sa nouvelle session
     *   Mais la session préparée n'y donne pas accès
     */
    public function testLoginChangesTheSessionIdentifier()
    {
        $this->creer('a');
        $avant = $this->cookie_de(
            $this->ouvrir('auth/login', null), 'ci_session');
        $this->assertNotNull($avant);

        $r = GvvTestHttp::post($this->url('auth/login'), array(
            'username' => $this->prefixe . 'a',
            'password' => self::$ACTUEL), $avant);
        $this->assertSame(302, $r['status']);
        $apres = $this->cookies[] = $this->cookie_de($r, 'ci_session');

        $this->assertSame(200, $this->ouvrir('reservations', $apres)['status']);
        $r = $this->ouvrir('reservations', $avant);
        $this->assertStringContainsString('auth/login', (string) $r['location']);
    }

    /**
     * Scénario: Rester connecté ne vaut que si l'on revient régulièrement
     *   Étant donné un membre qui a demandé à rester connecté
     *   Quand il revient un mois plus tard
     *   Alors il est reconnu, et le délai repart de ce jour
     *   Mais s'il ne revient qu'au bout de trois mois, il doit se reconnecter
     */
    public function testAutomaticLoginExpires()
    {
        $id = $this->creer('a');
        $r = GvvTestHttp::post($this->url('auth/login'), array(
            'username' => $this->prefixe . 'a',
            'password' => self::$ACTUEL, 'remember' => 1));
        $this->cookies[] = $this->cookie_de($r, 'ci_session');
        $auto = $this->cookie_de($r, 'autologin');
        $this->assertNotNull($auto);
        $vieillir = function ($jours) use ($id) {
            $this->db->query('UPDATE user_autologin SET last_login ='
                . ' NOW() - INTERVAL ' . (int) $jours . ' DAY'
                . ' WHERE user_id = ' . (int) $id);
        };

        $vieillir(30);
        $r = $this->ouvrir('reservations', $auto);
        $this->assertSame(200, $r['status']);
        $this->cookies[] = $this->cookie_de($r, 'ci_session');
        $this->assertSame('0', (string) $this->db->query('SELECT'
            . ' TIMESTAMPDIFF(DAY, last_login, NOW()) AS age'
            . ' FROM user_autologin WHERE user_id = ' . (int) $id)->row()->age);

        $vieillir(90);
        $r = $this->ouvrir('reservations', $auto);
        $this->assertStringContainsString('auth/login', (string) $r['location']);
    }
}
