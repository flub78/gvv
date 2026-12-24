<?php

use PHPUnit\Framework\TestCase;

require_once APPPATH . 'libraries/DX_Auth.php';

/**
 * Mots de passe sur le site : conversion à la connexion, choix d'un nouveau
 * mot de passe par l'utilisateur ou par un administrateur, réinitialisation,
 * connexion automatique. Le test crée son compte et le supprime.
 *
 * @feature Authentification et autorisations
 */
class MotsDePasseTest extends TestCase
{
    const NOUVEAU = 'violon <sable> & "café" orange';

    private $db;
    private $username;
    private $user_id;
    private $cookies = array();

    protected function setUp(): void
    {
        $this->db = get_instance()->db;
        $this->username = 'zmdp' . substr(uniqid(), -9);
    }

    protected function tearDown(): void
    {
        $this->db->query('DROP TRIGGER IF EXISTS ' . $this->username);
        foreach ($this->cookies as $cookie) {
            GvvTestHttp::get($this->url('auth/logout'), $cookie);
        }
        foreach ($this->db->where('username', $this->username)->get('users')
            ->result() as $u) {
            $this->db->where('user_id', $u->id)->delete('user_autologin');
            $this->db->where('user_id', $u->id)->delete('user_profile');
            $this->db->where('user_id', $u->id)->delete('user_roles_per_section');
            $this->db->where('id', $u->id)->delete('users');
        }
        $this->db->where('mlogin', $this->username)->delete('membres');
    }

    private function url($page)
    {
        return GvvTestHttp::base_url() . $page;
    }

    private function creer_compte($empreinte, array $champs = array())
    {
        $this->db->insert('users', array_merge(array(
            'username' => $this->username, 'password' => $empreinte,
            'email' => $this->username . '@example.org',
            'last_ip' => '127.0.0.1'), $champs));
        $this->user_id = (int) $this->db->insert_id();
    }

    /** Sans rôle dans une section, aucune page n'est accessible */
    private function donner_role_user()
    {
        $this->db->insert('user_roles_per_section', array(
            'user_id' => $this->user_id,
            'types_roles_id' => $this->db->where('nom', 'user')
                ->get('types_roles')->row()->id,
            'section_id' => $this->db->query('SELECT MIN(id) AS id'
                . ' FROM sections WHERE id > 0')->row()->id,
            'granted_at' => date('Y-m-d H:i:s')));
    }

    private function compte()
    {
        return $this->db->where('id', $this->user_id)->get('users')->row();
    }

    private function connecter($mot_de_passe, $username = null, $autres = array())
    {
        $r = GvvTestHttp::post($this->url('auth/login'), array_merge(array(
            'username' => $username ?: $this->username,
            'password' => $mot_de_passe), $autres));
        if ($r['status'] === 302) {
            $this->cookies[] = GvvTestHttp::session_cookie($r['headers']);
        }
        return $r;
    }

    private function assertConnexion($attendue, $mot_de_passe)
    {
        $r = $this->connecter($mot_de_passe);
        $this->assertSame($attendue ? 302 : 200, $r['status'],
            "connexion avec « $mot_de_passe »");
        return $r;
    }

    private function changer($actuel, $nouveau, $confirmation = null)
    {
        return GvvTestHttp::post($this->url('auth/change_password'), array(
            'old_password' => $actuel, 'new_password' => $nouveau,
            'confirm_new_password' => $confirmation ?? $nouveau),
            end($this->cookies))['body'];
    }

    /**
     * Mots de passe valides avant la mise à jour : la saisie, et ce que
     * l'ancienne version de GVV en gardait (relevé sur cette version).
     */
    public function anciens_mots_de_passe()
    {
        return array(
            'accents' => array('été à Noël', 'été à Noël'),
            'chevrons' => array('a<b>c 1234', 'a<b>c 1234'),
            'esperluette' => array('tom&jerry', 'tom&jerry;'),
            'guillemets' => array('l\'eau "vive"', 'l\'eau "vive"'),
            'parenthèses' => array('alert(1)x', 'alert&#40;1&#41;x'),
            'symboles' => array('100% sûr\\+€', '100% sûr\\+€'),
            'espace en trop' => array(' tulipe rouge ', 'tulipe rouge'),
        );
    }

    /**
     * Scénario: La mise à jour ne fait perdre aucun mot de passe
     *   Étant donné un membre dont le mot de passe, avec accents, espaces ou symboles, date d'avant la mise à jour
     *   Quand il se connecte
     *   Alors il est connecté, et son mot de passe passe au nouveau format
     *   Et la date de son dernier changement reste inconnue
     *   Et il se connecte ensuite avec la même saisie
     *   Mais un autre mot de passe reste refusé
     *
     * @dataProvider anciens_mots_de_passe
     */
    public function testFormerPasswordIsConvertedAtLogin($saisie, $garde)
    {
        $this->creer_compte(Mot_de_passe::hacher_ancien($garde));

        $this->assertConnexion(false, 'autre chose');
        $this->assertTrue(Mot_de_passe::est_ancien_format(
            $this->compte()->password), 'un échec ne convertit rien');

        $this->assertConnexion(true, $saisie);
        $compte = $this->compte();
        $this->assertFalse(Mot_de_passe::est_ancien_format($compte->password));
        $this->assertNull($compte->password_changed_at);

        $this->assertConnexion(true, $saisie);
        $this->assertConnexion(false, 'autre chose');
        $this->assertSame($compte->password, $this->compte()->password,
            'converti une seule fois');
    }

    /**
     * Scénario: L'échec de connexion ne dit pas si le compte existe
     *   Étant donné un compte existant et un identifiant inconnu
     *   Quand quelqu'un essaie de se connecter avec un mot de passe faux
     *   Alors le message est le même dans les deux cas
     */
    public function testLoginFailureDoesNotRevealTheAccount()
    {
        $this->creer_compte(Mot_de_passe::hacher(self::NOUVEAU));
        foreach (array($this->username, 'inconnu_' . $this->username) as $u) {
            $r = $this->connecter('mauvais', $u);
            $this->assertSame(200, $r['status']);
            $this->assertStringContainsString(
                'Identifiant ou mot de passe incorrect', $r['body']);
        }
    }

    /**
     * Scénario: La durée d'un échec de connexion ne dit pas si le compte existe
     *   Étant donné un compte, un compte resté à l'ancien format et un identifiant inconnu
     *   Quand quelqu'un essaie de se connecter avec un mot de passe faux
     *   Alors la réponse prend un temps comparable dans les trois cas
     */
    public function testLoginFailureTakesTheSameTime()
    {
        $bcrypt = Mot_de_passe::hacher(self::NOUVEAU);
        $ancien = Mot_de_passe::hacher_ancien(self::NOUVEAU);
        $this->creer_compte($bcrypt);
        $cas = array('compte' => array($this->username, $bcrypt),
            'inconnu' => array('inconnu_' . $this->username, $bcrypt),
            'ancien format' => array($this->username, $ancien));
        // Cas mesurés à tour de rôle, en gardant la plus courte durée de
        // chacun : un pic de charge du poste n'en pénalise pas un seul
        $durees = array_fill_keys(array_keys($cas), INF);
        for ($i = 0; $i < 6; $i++) {
            foreach ($cas as $nom => list($username, $empreinte)) {
                $this->db->where('id', $this->user_id)
                    ->update('users', array('password' => $empreinte));
                $dernier = (int) $this->db->select_max('id')
                    ->get('login_attempts')->row()->id;
                $debut = microtime(true);
                $r = $this->connecter('mauvais', $username);
                $durees[$nom] = min($durees[$nom], microtime(true) - $debut);
                // Trop d'échecs feraient demander un code, sans vérification
                $this->db->where('id >', $dernier)->delete('login_attempts');
                $this->assertStringContainsString(
                    'Identifiant ou mot de passe incorrect', $r['body']);
            }
        }

        $this->assertGreaterThan(0.5, min($durees) / max($durees),
            json_encode($durees));
    }

    /**
     * Scénario: Une inscription ne révèle pas le nom d'un membre
     *   Étant donné un membre sans compte
     *   Quand un visiteur s'inscrit avec son identifiant et un mot de passe tiré de son nom
     *   Alors aucun motif de refus ne lui apprend ce nom
     *   Mais un administrateur qui crée ce compte est averti que le mot de passe en est tiré
     */
    public function testRegistrationDoesNotRevealTheMemberName()
    {
        // L'inscription est fermée sur le site de test : appel direct
        $this->db->insert('membres', array('mlogin' => $this->username,
            'mnom' => 'Kerguelen', 'mprenom' => 'Zoé',
            'memail' => $this->username . '@example.org'));
        $auth = (new ReflectionClass('InscriptionPourTest'))
            ->newInstanceWithoutConstructor();
        $gvv = get_instance();
        $auth->ci = new stdClass();
        foreach (array('db', 'config', 'input') as $lib) {
            $auth->ci->$lib = $gvv->$lib;
        }
        $auth->ci->load = $auth->ci->users = $auth->ci->user_temp
            = new RienPourTest();
        $auth->ci->dx_auth_event = $auth->ci->load;
        $auth->ci->lang = new RienPourTest();
        $auth->ci->lang->language = Robustesse_mot_de_passe::textes_francais();

        $inscrire = function ($admin) use ($auth) {
            $auth->admin = $admin;
            $auth->_auth_error = null;
            $auth->register($this->username, 'kerguelen99x', 'a@example.org');
            return (string) $auth->get_auth_error();
        };
        $this->assertSame('', $inscrire(false));
        $this->assertStringContainsString('contient un nom', $inscrire(true));
    }

    /**
     * Scénario: Un mot de passe qui n'a pas pu être enregistré est signalé
     *   Étant donné une panne qui empêche d'enregistrer un mot de passe
     *   Quand le membre change le sien, ou qu'un administrateur lui en attribue un
     *   Alors un message dit que le mot de passe n'a pas été enregistré
     *   Et l'ancien mot de passe reste valable
     */
    public function testFailureToSaveIsReported()
    {
        $actuel = 'tulipe marteau canal';
        $this->creer_compte(Mot_de_passe::hacher($actuel));
        $this->assertConnexion(true, $actuel);
        $membre = end($this->cookies);
        $this->connecter('password', 'testadmin');
        $admin = end($this->cookies);

        // Panne limitée à ce compte, retirée par tearDown()
        $this->assertTrue((bool) $this->db->query(
            "CREATE TRIGGER {$this->username} BEFORE UPDATE ON users"
            . " FOR EACH ROW IF NEW.username = '{$this->username}'"
            . " AND NEW.password <> OLD.password THEN SIGNAL SQLSTATE '45000'"
            . " SET MESSAGE_TEXT = 'panne simulee'; END IF"));

        $this->cookies[] = $membre;
        $page = $this->changer($actuel, self::NOUVEAU);
        $this->assertStringContainsString("pas pu être enregistré", $page);
        $this->assertStringNotContainsString('a été changé', $page);

        $r = GvvTestHttp::post(
            $this->url('backend/formValidation/' . MODIFICATION),
            array('id' => (string) $this->user_id,
                'username' => $this->username, 'password' => self::NOUVEAU,
                'passconf' => self::NOUVEAU,
                'email' => $this->username . '@example.org'), $admin);
        $this->assertSame(200, $r['status']);
        $this->assertStringContainsString("pas pu être enregistré", $r['body']);

        $this->assertConnexion(true, $actuel);
    }

    /**
     * Scénario: Un membre choisit un nouveau mot de passe
     *   Étant donné un membre connecté
     *   Quand il choisit son identifiant, un mot courant suivi d'une année, son mot de passe actuel, ou se trompe dans la confirmation
     *   Alors le changement est refusé avec son motif, et l'ancien mot de passe reste valable
     *   Quand il choisit une phrase avec des accents et des symboles
     *   Alors elle est enregistrée telle quelle, avec la date du changement
     *   Et l'ancien mot de passe ne permet plus de se connecter
     */
    public function testMemberChangesPassword()
    {
        $actuel = 'tulipe marteau canal';
        $this->creer_compte(Mot_de_passe::hacher_ancien($actuel));
        $this->assertConnexion(true, $actuel);
        $avant = $this->compte()->password;

        $refus = array(
            'différent de l&#039;identifiant' => strtoupper($this->username),
            'au moins 10 caractères' => 'court',
            'trop facile à deviner' => 'Vacances2026!',
            'différent du mot de passe actuel' => $actuel,
        );
        foreach ($refus as $motif => $saisie) {
            $this->assertStringContainsString($motif,
                $this->changer($actuel, $saisie), $saisie);
        }
        $this->assertStringContainsString('Confirmation du mot de passe incorrecte',
            $this->changer($actuel, self::NOUVEAU, self::NOUVEAU . ' '));
        $this->assertStringContainsString('incorrect',
            $this->changer('faux', self::NOUVEAU));
        $this->assertSame($avant, $this->compte()->password);

        $this->assertStringContainsString('Votre mot de passe a été changé',
            $this->changer($actuel, self::NOUVEAU));
        $compte = $this->compte();
        $this->assertTrue(password_verify(self::NOUVEAU, $compte->password),
            'enregistré tel que saisi');
        $this->assertNotNull($compte->password_changed_at);
        $this->assertConnexion(false, $actuel);
        $this->assertConnexion(true, self::NOUVEAU);
    }

    /**
     * Scénario: Un membre dont le mot de passe est son identifiant doit le changer
     *   Étant donné un membre dont le mot de passe provisoire est son identifiant
     *   Quand il se connecte et ouvre une page
     *   Alors il est ramené au changement de mot de passe
     *   Quand il en a choisi un autre
     *   Alors il n'y est plus ramené
     */
    public function testInitialPasswordMustBeChanged()
    {
        $this->creer_compte(Mot_de_passe::hacher_ancien($this->username));
        $this->donner_role_user();
        $this->assertConnexion(true, $this->username);
        $this->assertSame('1', (string) $this->compte()->password_is_login);

        $page = GvvTestHttp::get($this->url('membre/edit'), end($this->cookies));
        $this->assertStringContainsString('auth/change_password',
            (string) $page['location']);

        $this->changer($this->username, self::NOUVEAU);
        $this->assertSame('0', (string) $this->compte()->password_is_login);
        $page = GvvTestHttp::get($this->url('membre/edit'), end($this->cookies));
        $this->assertStringNotContainsString('auth/change_password',
            (string) $page['location']);
    }

    /**
     * Scénario: L'administrateur suit les mêmes règles que les membres
     *   Étant donné un administrateur qui gère les comptes
     *   Quand il crée ou modifie un compte avec l'identifiant ou un mot de passe trop simple
     *   Alors c'est refusé avec le même motif, et rien n'est enregistré
     *   Quand il attribue une phrase de passe
     *   Alors l'utilisateur se connecte avec elle
     *   Et modifier le compte sans saisir de mot de passe ne le change pas
     */
    public function testAdministratorFollowsTheSameRules()
    {
        $this->connecter('password', 'testadmin');
        $admin = end($this->cookies);
        $envoyer = function ($action, $mdp, $email) use ($admin) {
            return GvvTestHttp::post(
                $this->url('backend/formValidation/' . $action),
                array('id' => (string) $this->user_id,
                    'username' => $this->username, 'password' => $mdp,
                    'passconf' => $mdp, 'email' => $email), $admin);
        };
        $email = $this->username . '@example.org';
        foreach (array('', $this->username, 'Vacances2026!') as $refuse) {
            $r = $envoyer(CREATION, $refuse, $email);
            $this->assertSame(200, $r['status']);
            $this->assertSame(0, $this->db->where('username', $this->username)
                ->count_all_results('users'), "« $refuse »");
        }
        $this->assertStringContainsString('trop facile à deviner', $r['body']);

        $this->assertSame(302, $envoyer(CREATION, self::NOUVEAU, $email)['status']);
        $this->user_id = (int) $this->db->where('username', $this->username)
            ->get('users')->row()->id;
        $this->assertConnexion(true, self::NOUVEAU);

        $r = $envoyer(MODIFICATION, $this->username, 'autre@example.org');
        $this->assertStringContainsString('différent de l&#039;identifiant', $r['body']);
        $this->assertStringContainsString('value="' . $this->user_id . '"',
            $r['body'], 'le formulaire réaffiché porte encore sur ce compte');
        $this->assertSame($email, $this->compte()->email);

        $envoyer(MODIFICATION, '', 'autre@example.org');
        $this->assertSame('autre@example.org', $this->compte()->email);
        $this->assertConnexion(true, self::NOUVEAU);

        $envoyer(MODIFICATION, 'tulipe marteau canal', $email);
        $this->assertConnexion(true, 'tulipe marteau canal');
    }

    /**
     * Scénario: Un membre réinitialise son mot de passe avec le lien reçu
     *   Étant donné un membre qui a reçu un lien de réinitialisation
     *   Quand il choisit un mot de passe trop simple
     *   Alors il est refusé et le lien reste utilisable
     *   Quand il choisit une phrase de passe
     *   Alors il se connecte avec elle
     *   Et le lien ne peut plus servir
     */
    public function testResetByLink()
    {
        $cle = bin2hex(random_bytes(16));
        $this->creer_compte(Mot_de_passe::hacher_ancien('oublié'), array(
            'newpass_key' => $cle,
            'newpass_time' => date('Y-m-d H:i:s', time() + 600)));
        $url = $this->url("auth/reset_password/{$this->username}/");
        $choisir = function ($cle, $mdp) use ($url) {
            return GvvTestHttp::post($url . $cle, array('new_password' => $mdp,
                'confirm_new_password' => $mdp,
                'submit_new_password' => 'Valider'))['body'];
        };

        $this->assertStringContainsString('différent de l&#039;identifiant',
            $choisir($cle, $this->username));
        $this->assertStringContainsString('Échec de la réinitialisation',
            $choisir(str_repeat('0', 32), self::NOUVEAU));
        $this->assertStringContainsString('réinitialisé avec succès',
            $choisir($cle, self::NOUVEAU));
        $this->assertConnexion(true, self::NOUVEAU);
        $this->assertStringContainsString('Échec de la réinitialisation',
            $choisir($cle, 'tulipe marteau canal'));
    }

    /**
     * Scénario: Une connexion mémorisée est rétablie, une donnée altérée est ignorée
     *   Étant donné un membre qui a demandé à rester connecté
     *   Quand il revient sans session ouverte
     *   Alors il est reconnu
     *   Mais une donnée altérée, inventée ou d'avant la mise à jour ne connecte personne et ne provoque pas d'erreur
     */
    public function testRememberedLogin()
    {
        $this->creer_compte(Mot_de_passe::hacher(self::NOUVEAU));
        $r = $this->connecter(self::NOUVEAU, null, array('remember' => 1));
        $valeur = $r['cookies']['autologin'];
        $this->assertStringStartsWith($this->user_id . '.', $valeur);

        $ouvrir = function ($cookie) {
            return GvvTestHttp::get($this->url('auth/change_password'),
                'autologin=' . $cookie);
        };
        $r = $ouvrir($valeur);
        $this->assertSame(200, $r['status'], 'reconnu');
        $this->cookies[] = GvvTestHttp::session_cookie($r['headers']);

        $refuses = array(
            substr($valeur, 0, -1) . (substr($valeur, -1) === '0' ? '1' : '0'),
            ($this->user_id - 1) . strstr($valeur, '.'),
            urlencode(serialize(array('key_id' => str_repeat('0', 16),
                'user_id' => $this->user_id))),
            urlencode('O:8:"stdClass":0:{}'), 'nimporte',
        );
        foreach ($refuses as $cookie) {
            $r = $ouvrir($cookie);
            $this->assertStringContainsString('auth/login',
                (string) $r['location'], $cookie);
            $this->assertStringNotContainsString('PHP Error', $r['body']);
        }
    }

    /**
     * Scénario: Un membre exclu n'est plus reconnu automatiquement
     *   Étant donné un membre qui a demandé à rester connecté
     *   Quand il est exclu, puis revient sans session ouverte
     *   Alors il n'est pas reconnu et doit s'identifier
     *   Et sa tentative ne compte pas comme une connexion
     *   Quand son exclusion est levée
     *   Alors il est de nouveau reconnu
     */
    public function testBannedMemberIsNotRemembered()
    {
        $this->creer_compte(Mot_de_passe::hacher(self::NOUVEAU));
        $r = $this->connecter(self::NOUVEAU, null, array('remember' => 1));
        $cookie = 'autologin=' . $r['cookies']['autologin'];
        $url = $this->url('auth/change_password');
        $ancienne = '2020-01-01 00:00:00';

        $this->db->where('id', $this->user_id)
            ->update('users', array('banned' => 1, 'last_login' => $ancienne));
        $r = GvvTestHttp::get($url, $cookie);
        $this->assertStringContainsString('auth/login',
            (string) $r['location'], 'exclu');
        $this->assertSame($ancienne, $this->compte()->last_login);

        $this->db->where('id', $this->user_id)
            ->update('users', array('banned' => 0));
        $r = GvvTestHttp::get($url, $cookie);
        $this->assertSame(200, $r['status'], 'exclusion levée');
        $this->cookies[] = GvvTestHttp::session_cookie($r['headers']);
    }

    /**
     * Scénario: L'aide à la saisie ne révèle rien sur les membres
     *   Étant donné un membre dont le nom est peu courant
     *   Quand il saisit un mot de passe tiré de son nom, connecté à son compte
     *   Alors l'aide lui indique qu'il est trop facile à deviner
     *   Mais une personne non connectée n'obtient aucune réponse
     */
    public function testStrengthHintDoesNotLeakIdentity()
    {
        $this->creer_compte(Mot_de_passe::hacher(self::NOUVEAU));
        $this->db->insert('membres', array('mlogin' => $this->username,
            'mnom' => 'Kerouzec', 'mprenom' => 'Maelwenn'));
        $evaluer = function ($mdp, $cookie, $autres = array()) {
            return GvvTestHttp::post($this->url('auth/robustesse'),
                array('mot_de_passe' => $mdp) + $autres, $cookie);
        };
        $this->assertConnexion(true, self::NOUVEAU);
        $cookie = end($this->cookies);

        $r = json_decode($evaluer('kerouzec.maelwenn', $cookie)['body'], true);
        $this->assertFalse($r['accepte']);
        $this->assertStringContainsString('contient un nom', $r['message']);
        $r = json_decode($evaluer(self::NOUVEAU, $cookie)['body'], true);
        $this->assertTrue($r['accepte']);
        $this->assertSame('', $r['message']);

        $autres = array('username' => $this->username);
        $this->assertSame(403,
            $evaluer('kerouzec.maelwenn', null, $autres)['status']);
        $autres['key'] = str_repeat('0', 32);
        $this->assertSame(403,
            $evaluer('kerouzec.maelwenn', null, $autres)['status']);
    }
}

/** Inscription faite par un visiteur ou par un administrateur */
#[AllowDynamicProperties]
class InscriptionPourTest extends DX_Auth
{
    public $admin = false;

    function is_admin()
    {
        return $this->admin;
    }
}

/** Modèles et chargeur sans effet : aucun compte n'est créé */
class RienPourTest
{
    public $language = array();

    public function __call($nom, $arguments)
    {
        return false;
    }
}
