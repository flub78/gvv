<?php

use PHPUnit\Framework\TestCase;

require_once APPPATH . 'libraries/Mot_de_passe.php';
require_once APPPATH . 'libraries/Renouvellement_mot_de_passe.php';

/**
 * Changement de mot de passe exigé par un administrateur : choix des
 * utilisateurs, obligation pendant la navigation, fin de l'obligation. Le
 * test crée ses comptes et son rôle, et les supprime.
 *
 * @feature Authentification et autorisations
 */
class RenouvellementMotDePasseTest extends TestCase
{
    const ACTUEL = 'tulipe marteau canal';
    const NOUVEAU = 'violon sable cafetière orange';

    private $db;
    private $prefixe;
    private $role_id;
    private $ids = array();
    private $cookies = array();

    /** @var Renouvellement_mot_de_passe */
    private $renouvellement;

    protected function setUp(): void
    {
        $this->db = get_instance()->db;
        $this->prefixe = 'zren' . substr(uniqid(), -9);
        $this->renouvellement = new Renouvellement_mot_de_passe();
        $this->db->insert('types_roles', array('nom' => $this->prefixe));
        $this->role_id = (int) $this->db->insert_id();
    }

    protected function tearDown(): void
    {
        foreach ($this->cookies as $cookie) {
            GvvTestHttp::get($this->url('auth/logout'), $cookie);
        }
        foreach ($this->ids as $id) {
            $this->db->where('user_id', $id)->delete('user_autologin');
            $this->db->where('user_id', $id)->delete('user_profile');
            $this->db->where('user_id', $id)->delete('user_roles_per_section');
            $this->db->where('id', $id)->delete('users');
        }
        $this->db->where('id', $this->role_id)->delete('types_roles');
    }

    private function url($page)
    {
        return GvvTestHttp::base_url() . $page;
    }

    /** Compte avec accès à une section, et si demandé titulaire du rôle */
    private function creer($suffixe, $titulaire = false, array $champs = array())
    {
        $username = $this->prefixe . $suffixe;
        $this->db->insert('users', array_merge(array(
            'username' => $username,
            'password' => Mot_de_passe::hacher(self::ACTUEL),
            'email' => $username . '@example.org',
            'last_ip' => '127.0.0.1'), $champs));
        $id = $this->ids[] = (int) $this->db->insert_id();
        $this->attribuer($id, $this->db->where('nom', 'user')
            ->get('types_roles')->row()->id);
        if ($titulaire) {
            $this->attribuer($id, $this->role_id);
        }
        return $id;
    }

    private function attribuer($id, $role_id, $revoque = null)
    {
        $this->db->insert('user_roles_per_section', array(
            'user_id' => $id, 'types_roles_id' => $role_id,
            'section_id' => $this->db->query('SELECT MIN(id) AS id'
                . ' FROM sections WHERE id > 0')->row()->id,
            'granted_at' => date('Y-m-d H:i:s'), 'revoked_at' => $revoque));
    }

    private function connecter($username, $mot_de_passe = self::ACTUEL, array $autres = array())
    {
        $r = GvvTestHttp::post($this->url('auth/login'), array_merge(array(
            'username' => $username, 'password' => $mot_de_passe), $autres));
        $this->assertSame(302, $r['status'], "connexion de $username");
        return $this->cookies[] = GvvTestHttp::session_cookie($r['headers']);
    }

    private function changer($cookie, $nouveau = self::NOUVEAU)
    {
        return GvvTestHttp::post($this->url('auth/change_password'), array(
            'old_password' => self::ACTUEL, 'new_password' => $nouveau,
            'confirm_new_password' => $nouveau), $cookie)['body'];
    }

    /** Comptes cochés au récapitulatif */
    private function coches(...$ids)
    {
        return array('nombre' => count($ids), 'comptes' => $ids);
    }

    private function demande($id)
    {
        return $this->db->where('user_id', $id)->order_by('id', 'desc')
            ->get('password_renewals')->row();
    }

    /** Ouvre une page comme un navigateur, et non comme un script */
    private function ouvrir($page, $cookie)
    {
        return GvvTestHttp::get($this->url($page), $cookie,
            array('csrf' => false));
    }

    private function assertRamene($attendu, $cookie, $page = 'reservations')
    {
        $r = $this->ouvrir($page, $cookie);
        $methode = $attendu ? 'assertStringContainsString'
            : 'assertStringNotContainsString';
        $this->$methode('auth/change_password', (string) $r['location'], $page);
        return $r;
    }

    /**
     * Scénario: Une demande faite à un rôle vise ses titulaires du moment
     *   Étant donné un titulaire d'un rôle, un ancien titulaire, un titulaire exclu et un membre sans ce rôle
     *   Quand l'administrateur choisit ce rôle
     *   Alors seul le titulaire actuel est concerné
     *   Et choisir en plus ce titulaire ne le compte pas deux fois
     */
    public function testRoleTargetsItsCurrentHolders()
    {
        $titulaire = $this->creer('a', true);
        $this->attribuer($this->creer('b'), $this->role_id, '2020-01-01');
        $this->creer('c', true, array('banned' => 1));
        $autre = $this->creer('d');
        $viser = function (array $utilisateurs, array $roles) {
            return array_map('intval', array_column($this->renouvellement
                ->comptes($utilisateurs, $roles), 'id'));
        };
        $this->assertSame(array($titulaire), $viser(array(), array($this->role_id)));
        $this->assertSame(array($titulaire, $autre),
            $viser(array($titulaire, $autre), array($this->role_id)));
        $this->assertSame(array(), $viser(array(), array()));
    }

    /**
     * Scénario: Les comptes à l'ancien format se choisissent d'un coup
     *   Étant donné un compte à l'ancien format et un compte à jour
     *   Quand l'administrateur choisit les comptes à l'ancien format
     *   Alors le premier est concerné, pas le second
     */
    public function testFormerFormatAccountsCanBeSelected()
    {
        $ancien = $this->creer('a', false, array(
            'password' => Mot_de_passe::hacher_ancien(self::ACTUEL)));
        $a_jour = $this->creer('b');
        $ids = array_map('intval', array_column(
            $this->renouvellement->comptes(array(), array(), true), 'id'));
        $this->assertContains($ancien, $ids);
        $this->assertNotContains($a_jour, $ids);
    }

    /**
     * Scénario: L'administrateur exige un changement, puis l'annule
     *   Étant donné un administrateur et un titulaire d'un rôle
     *   Quand il choisit ce rôle et indique un motif
     *   Alors un récapitulatif lui montre le compte concerné et rien n'est encore demandé
     *   Quand il confirme
     *   Alors la demande est enregistrée à son nom, avec son motif
     *   Quand il fait une nouvelle demande au même utilisateur
     *   Alors elle remplace la première
     *   Quand il l'annule
     *   Alors plus rien n'est demandé à l'utilisateur, et la trace de la demande reste
     */
    public function testAdministratorRequestsThenCancels()
    {
        $id = $this->creer('a', true);
        $admin = $this->connecter('testadmin', 'password');
        $page = 'renouvellement_mots_de_passe/';
        $saisie = array('roles' => array($this->role_id),
            'motif' => 'Sécurité & prudence');

        $r = GvvTestHttp::post($this->url($page . 'verifier'), array(), $admin);
        $this->assertStringContainsString('Choisissez au moins un', $r['body']);
        $r = GvvTestHttp::post($this->url($page . 'verifier'), $saisie, $admin);
        $this->assertStringContainsString($this->prefixe . 'a', $r['body']);
        $this->assertStringContainsString('Sécurité &amp; prudence', $r['body']);
        $this->assertEmpty($this->demande($id), 'rien avant la confirmation');

        GvvTestHttp::post($this->url($page . 'demander'),
            $saisie + $this->coches($id), $admin);
        $premiere = $this->demande($id);
        $this->assertSame('testadmin', $premiere->created_by);
        $this->assertSame('Sécurité & prudence', $premiere->reason);

        GvvTestHttp::post($this->url($page . 'demander'),
            array('utilisateurs' => array($id)) + $this->coches($id), $admin);
        $seconde = $this->demande($id);
        $this->assertNotSame($premiere->id, $seconde->id);
        $attente = array_column($this->renouvellement->en_attente(), 'id');
        $this->assertContains($seconde->id, $attente);
        $this->assertNotContains($premiere->id, $attente);

        $membre = $this->connecter($this->prefixe . 'a');
        $this->assertRamene(true, $membre);
        GvvTestHttp::post($this->url($page . 'annuler'),
            array('demandes' => array($seconde->id)), $admin);
        $this->assertSame('testadmin', $this->demande($id)->cancelled_by);
        $this->assertRamene(false, $membre);
    }

    /**
     * Scénario: Seuls les comptes restés cochés au récapitulatif sont visés
     *   Étant donné trois titulaires d'un rôle, choisis par ce rôle
     *   Quand l'administrateur confirme sans aucun compte coché
     *   Alors un message lui demande d'en cocher un et rien n'est demandé
     *   Quand il en coche deux, dont un est exclu du club entre-temps
     *   Alors il en est averti, l'autre reste coché et rien n'est demandé
     *   Quand il confirme de nouveau
     *   Alors seul l'autre doit changer son mot de passe
     */
    public function testOnlyTickedAccountsAreTargeted()
    {
        $garde = $this->creer('a', true);
        $decoche = $this->creer('b', true);
        $exclu = $this->creer('c', true);
        $admin = $this->connecter('testadmin', 'password');
        $page = $this->url('renouvellement_mots_de_passe/demander');
        $saisie = array('roles' => array($this->role_id));

        $r = GvvTestHttp::post($page, $saisie, $admin);
        $this->assertStringContainsString('Cochez au moins un compte', $r['body']);
        $this->assertStringContainsString($this->prefixe . 'b', $r['body']);
        $this->assertEmpty($this->demande($garde));

        $this->db->where('id', $exclu)->update('users', array('banned' => 1));
        $r = GvvTestHttp::post($page,
            $saisie + $this->coches($garde, $exclu), $admin);
        $this->assertStringContainsString('cochés : 2, retrouvés : 1', $r['body']);
        $this->assertRegExp('/value="' . $garde . '" checked/', $r['body']);
        $this->assertNotRegExp('/value="' . $decoche . '" checked/', $r['body']);
        $this->assertEmpty($this->demande($garde));

        GvvTestHttp::post($page, $saisie + $this->coches($garde), $admin);
        $this->assertNotEmpty($this->demande($garde));
        $this->assertEmpty($this->demande($decoche));
        $this->assertEmpty($this->demande($exclu));
    }

    /**
     * Scénario: Une sélection trop longue pour le serveur n'est pas réduite en silence
     *   Étant donné un administrateur qui coche plus de comptes que le serveur ne peut en recevoir
     *   Quand il confirme
     *   Alors un message lui indique l'écart et rien n'est demandé
     */
    public function testTruncatedSelectionIsRefused()
    {
        $id = $this->creer('a');
        $inconnus = range(2000000001, 2000000000 + (int) ini_get('max_input_vars'));
        $r = GvvTestHttp::post(
            $this->url('renouvellement_mots_de_passe/demander'),
            array('utilisateurs' => array($id))
                + $this->coches($id, ...$inconnus),
            $this->connecter('testadmin', 'password'));
        $this->assertStringContainsString('retrouvés : 1', $r['body']);
        $this->assertEmpty($this->demande($id));
    }

    /**
     * Scénario: Seuls les comptes cochés sont prévenus par e-mail
     *   Étant donné deux membres sans adresse e-mail valide, choisis ensemble
     *   Quand l'administrateur décoche l'un d'eux et demande de prévenir par e-mail
     *   Alors le bilan des envois ne mentionne que l'autre
     */
    public function testOnlyTickedAccountsAreNotified()
    {
        // Adresses invalides : aucun message ne part pendant le test
        $a = $this->creer('a', true, array('email' => 'sans-adresse'));
        $this->creer('b', true, array('email' => 'sans-adresse'));
        $admin = $this->connecter('testadmin', 'password');
        GvvTestHttp::post($this->url('renouvellement_mots_de_passe/demander'),
            array('roles' => array($this->role_id), 'prevenir' => 1)
                + $this->coches($a), $admin);
        $this->assertStringContainsString(
            'Non prévenus par e-mail (1) : ' . $this->prefixe . 'a.',
            $this->ouvrir('renouvellement_mots_de_passe', $admin)['body']);
    }

    /**
     * Scénario: Seul un administrateur du club peut exiger un changement
     *   Étant donné un membre connecté et un visiteur
     *   Quand ils ouvrent l'écran de renouvellement ou envoient une demande
     *   Alors l'accès leur est refusé et rien n'est demandé
     */
    public function testMembersCannotRequest()
    {
        $id = $this->creer('a');
        foreach (array($this->connecter($this->prefixe . 'a'), null) as $cookie) {
            $r = GvvTestHttp::get($this->url('renouvellement_mots_de_passe'), $cookie);
            $this->assertStringNotContainsString('form_renouvellement', $r['body']);
            GvvTestHttp::post($this->url('renouvellement_mots_de_passe/demander'),
                array('utilisateurs' => array($id)) + $this->coches($id), $cookie);
            $this->assertEmpty($this->demande($id));
        }
    }

    /**
     * Scénario: Un membre visé ne peut que changer son mot de passe
     *   Étant donné un membre déjà connecté, à qui un changement est demandé
     *   Quand il ouvre une page
     *   Alors il est ramené au changement de mot de passe, avec le motif de l'administrateur
     *   Et une mise à jour en arrière-plan reçoit une erreur explicite
     *   Quand il choisit un nouveau mot de passe
     *   Alors la page demandée au départ lui est proposée et il navigue de nouveau librement
     */
    public function testTargetedMemberMustChangePassword()
    {
        $id = $this->creer('a');
        $cookie = $this->connecter($this->prefixe . 'a');
        $this->assertRamene(false, $cookie);
        $this->renouvellement->demander(array($id), 'Motif <b>important</b>', 'testadmin');

        foreach (array('reservations?essai=1', 'presences', 'welcome', 'membre/edit') as $page) {
            $this->assertRamene(true, $cookie, $page);
        }
        $r = GvvTestHttp::get($this->url('auth/change_password'), $cookie);
        $this->assertSame(200, $r['status']);
        $this->assertStringContainsString('Motif &lt;b&gt;important&lt;/b&gt;', $r['body']);
        $r = GvvTestHttp::get($this->url('reservations'), $cookie,
            array('headers' => "X-Requested-With: XMLHttpRequest\r\n"));
        $this->assertSame(403, $r['status']);
        $this->assertStringContainsString('mdp_changement_exige', $r['body']);

        $this->assertStringContainsString('différent du mot de passe actuel',
            $this->changer($cookie, self::ACTUEL));
        $this->assertRamene(true, $cookie);

        $r = $this->changer($cookie);
        $this->assertStringContainsString('a été changé', $r);
        $this->assertStringContainsString('reservations?essai=1', $r);
        $this->assertRamene(false, $cookie);
        $this->assertNotNull($this->demande($id)->completed_at);
    }

    /**
     * Scénario: Changer son mot de passe ferme les autres sessions
     *   Étant donné un membre connecté sur deux appareils, dont un où il a demandé à rester connecté
     *   Quand il change son mot de passe sur le premier
     *   Alors il y reste connecté
     *   Mais il est déconnecté du second, avec une explication, et n'y est plus reconnu automatiquement
     */
    public function testOtherSessionsAreClosed()
    {
        $id = $this->creer('a');
        $premier = $this->connecter($this->prefixe . 'a');
        $second = $this->connecter($this->prefixe . 'a', self::ACTUEL, array('remember' => 1));
        $this->assertSame(1, $this->db->where('user_id', $id)
            ->count_all_results('user_autologin'));

        $this->changer($premier);
        $this->assertStringNotContainsString('auth/login',
            (string) $this->assertRamene(false, $premier)['location']);
        $r = $this->ouvrir('reservations', $second);
        $this->assertStringContainsString('auth/login?error=password_changed',
            (string) $r['location']);
        $this->assertStringContainsString('cette session est fermée',
            GvvTestHttp::get($r['location'])['body']);
        $this->assertSame(0, $this->db->where('user_id', $id)
            ->count_all_results('user_autologin'));
    }

    /**
     * Scénario: Seul un mot de passe choisi par le membre satisfait la demande
     *   Étant donné deux membres à qui un changement est demandé
     *   Quand l'administrateur attribue un mot de passe au premier
     *   Alors le changement reste demandé au premier
     *   Quand le second réinitialise le sien avec le lien reçu
     *   Alors plus rien n'est demandé au second
     */
    public function testOnlyAPasswordChosenByTheMemberCounts()
    {
        $cle = bin2hex(random_bytes(16));
        $a = $this->creer('a');
        $b = $this->creer('b', false, array('newpass_key' => $cle,
            'newpass_time' => date('Y-m-d H:i:s', time() + 600)));
        $this->renouvellement->demander(array($a, $b), '', 'testadmin');

        $r = GvvTestHttp::post(
            $this->url('backend/formValidation/' . MODIFICATION), array(
                'id' => (string) $a, 'username' => $this->prefixe . 'a',
                'password' => self::NOUVEAU, 'passconf' => self::NOUVEAU,
                'email' => 'a@example.org'),
            $this->connecter('testadmin', 'password'));
        $this->assertSame(302, $r['status']);
        $this->assertRamene(true,
            $this->connecter($this->prefixe . 'a', self::NOUVEAU));

        GvvTestHttp::post($this->url('auth/reset_password/'
            . $this->prefixe . 'b/' . $cle), array(
                'new_password' => self::NOUVEAU,
                'confirm_new_password' => self::NOUVEAU,
                'submit_new_password' => 'Valider'));
        $this->assertNotNull($this->demande($b)->completed_at);
        $this->assertRamene(false,
            $this->connecter($this->prefixe . 'b', self::NOUVEAU));
    }

    /**
     * Scénario: Une base restaurée sans les demandes reste utilisable
     *   Étant donné une base qui n'a pas encore reçu cette fonction
     *   Quand GVV lit ce qui est exigé d'un utilisateur
     *   Alors rien n'est exigé et aucune erreur n'est signalée
     */
    public function testDatabaseWithoutRequests()
    {
        $id = $this->creer('a');
        $this->renouvellement->demander(array($id), '', 'testadmin');
        $disponible = new ReflectionProperty('Renouvellement_mot_de_passe', 'disponible');
        $disponible->setAccessible(true);
        $disponible->setValue($this->renouvellement, false);
        $this->assertNull($this->renouvellement->etat($id)->demande);
        $this->renouvellement->satisfaire($id);
        $this->assertNull($this->demande($id)->completed_at);
    }

    /**
     * Scénario: Les utilisateurs concernés sont prévenus par e-mail
     *   Étant donné une demande faite à trente utilisateurs, dont un sans adresse, un dont l'adresse est refusée et un dont l'adresse bloque l'envoi
     *   Quand l'administrateur choisit de les prévenir
     *   Alors les autres reçoivent chacun un seul message, avec le motif et sans aucun lien
     *   Et les trois utilisateurs non prévenus sont indiqués
     */
    public function testUsersAreNotifiedWithoutLink()
    {
        $envois = new EnvoisPourTest();
        $comptes = array(array('username' => 'sans', 'email' => ''));
        for ($i = 1; $i < 30; $i++) {
            $comptes[] = array('username' => "u$i", 'email' => "u$i@example.org");
        }
        $envois->refusee = 'u5@example.org';
        $envois->bloquee = 'u25@example.org';
        $lang = array();
        include APPPATH . 'language/french/renouvellement_mdp_lang.php';

        $r = $envois->prevenir($comptes, 'Prudence', $lang);

        $this->assertSame(27, $r['envoyes']);
        $this->assertSame(array('sans', 'u5', 'u25'), $r['echecs']);
        $this->assertCount(27, $envois->recus);
        $this->assertCount(27, array_unique($envois->recus));
        $this->assertStringContainsString('Motif : Prudence', $envois->corps);
        $this->assertStringContainsString('Club de test', $envois->corps);
        $this->assertNotRegExp('~https?:|www\.|index\.php~', $envois->corps);
    }

    /**
     * Scénario: L'administrateur visé par sa propre demande en voit le résultat
     *   Étant donné un administrateur du club
     *   Quand il exige un changement de lui-même
     *   Alors il est ramené au changement de mot de passe
     *   Et la confirmation de sa demande y est affichée
     */
    public function testAdministratorTargetingOneselfSeesTheResult()
    {
        $id = $this->creer('a');
        $this->attribuer($id, $this->db->where('nom', 'club-admin')
            ->get('types_roles')->row()->id);
        $cookie = $this->connecter($this->prefixe . 'a');
        $r = GvvTestHttp::post(
            $this->url('renouvellement_mots_de_passe/demander'),
            array('utilisateurs' => array($id)) + $this->coches($id), $cookie);
        $this->assertStringContainsString('renouvellement_mots_de_passe',
            (string) $r['location']);
        $this->assertRamene(true, $cookie, 'renouvellement_mots_de_passe');
        $this->assertStringContainsString('exigé de 1 utilisateur',
            $this->ouvrir('auth/change_password', $cookie)['body']);
    }

    /**
     * Scénario: Une page demandée pendant une demande annulée est oubliée
     *   Étant donné un membre ramené au changement de mot de passe alors qu'il ouvrait une page
     *   Et dont la demande est ensuite annulée
     *   Quand il change plus tard son mot de passe de lui-même
     *   Alors cette ancienne page ne lui est pas proposée
     */
    public function testPageOfACancelledRequestIsForgotten()
    {
        $id = $this->creer('a');
        $cookie = $this->connecter($this->prefixe . 'a');
        $this->renouvellement->demander(array($id), '', 'testadmin');
        $this->assertRamene(true, $cookie, 'reservations?essai=1');
        $this->renouvellement->annuler(
            array($this->demande($id)->id), 'testadmin');
        $r = $this->changer($cookie);
        $this->assertStringContainsString('a été changé', $r);
        $this->assertStringNotContainsString('essai=1', $r);
    }

    /**
     * Scénario: L'adresse de la page proposée ne peut pas modifier l'écran
     *   Étant donné un membre qui doit changer son mot de passe
     *   Et qui a ouvert une adresse contenant du code
     *   Quand il change son mot de passe
     *   Alors ce code est traité comme du texte
     */
    public function testRequestedPageIsEscaped()
    {
        $id = $this->creer('a');
        $cookie = $this->connecter($this->prefixe . 'a');
        $this->renouvellement->demander(array($id), '', 'testadmin');
        $this->ouvrir('reservations?a="><i>essai', $cookie);
        $r = $this->changer($cookie);
        $this->assertStringNotContainsString('"><i>essai', $r);
        $this->assertStringContainsString('&gt;essai', $r);
    }

    /**
     * Scénario: Une adresse refusée par le serveur d'envoi est signalée
     *   Étant donné trois utilisateurs, dont un que le serveur d'envoi refuse
     *   Quand l'administrateur les prévient par e-mail
     *   Alors les deux autres reçoivent le message, une seule fois
     *   Et l'utilisateur refusé est indiqué comme non prévenu
     *   Quand le serveur d'envoi est arrêté
     *   Alors tous sont indiqués comme non prévenus, sans erreur
     */
    public function testAddressRefusedByMailServerIsReported()
    {
        require_once BASEPATH . 'libraries/Email.php';
        require_once APPPATH . 'libraries/MY_Email.php';
        $ci = get_instance();
        $avant = isset($ci->email) ? $ci->email : null;
        // Sans l'adresse de test, qui remplacerait les destinataires : le
        // serveur du test n'envoie rien
        $adresse_test = $ci->config->item('test_email');
        $ci->config->set_item('test_email', '');
        $journal = tempnam(sys_get_temp_dir(), 'zren');
        $serveur = proc_open(array(PHP_BINARY,
            __DIR__ . '/../fixtures/serveur_smtp.php', $journal, 'u2@example.org'),
            array(1 => array('pipe', 'w')), $tuyaux);
        try {
            $ci->email = new MY_Email(array('protocol' => 'smtp',
                'smtp_host' => '127.0.0.1', 'smtp_timeout' => 5,
                'smtp_port' => (int) fgets($tuyaux[1]),
                'crlf' => "\r\n", 'newline' => "\r\n"));
            $envois = new EnvoisReelsPourTest();
            $comptes = array();
            foreach (array('u1', 'u2', 'u3') as $u) {
                $comptes[] = array('username' => $u, 'email' => "$u@example.org");
            }
            $lang = array();
            include APPPATH . 'language/french/renouvellement_mdp_lang.php';

            $r = $envois->prevenir($comptes, '', $lang);
            $this->assertSame(array('u2'), $r['echecs']);
            $this->assertSame(2, $r['envoyes']);
            $this->assertSame(array('club@example.org', 'u1@example.org',
                'u3@example.org'), file($journal, FILE_IGNORE_NEW_LINES));

            proc_terminate($serveur);
            proc_close($serveur);
            $serveur = null;
            $r = $envois->prevenir($comptes, '', $lang);
            $this->assertSame(array('u1', 'u2', 'u3'), $r['echecs']);
        } finally {
            if ($serveur) {
                proc_terminate($serveur);
                proc_close($serveur);
            }
            unlink($journal);
            $ci->config->set_item('test_email', $adresse_test);
            if ($avant) {
                $ci->email = $avant;
            } else {
                unset($ci->email);
            }
        }
    }

    /**
     * Scénario: La mise à jour de la base peut être annulée puis refaite
     *   Étant donné une base avant cette fonction
     *   Quand la mise à jour est appliquée, annulée, puis appliquée de nouveau
     *   Alors les demandes peuvent être enregistrées, ne le peuvent plus, puis le peuvent de nouveau
     */
    public function testDatabaseUpdateIsReversible()
    {
        require_once BASEPATH . 'libraries/Migration.php';
        require_once APPPATH . 'migrations/199_renouvellement_mots_de_passe.php';
        $migration = new Migration_Renouvellement_mots_de_passe();
        // Copie sous un autre nom : les vraies demandes ne sont pas touchées
        $table = $this->prefixe . '_renewals';
        $migration->db = new BaseRenommeePourTest($this->db, $table);
        $existe = function () use ($table) {
            return $this->db->query("SHOW TABLES LIKE '$table'")->num_rows() === 1;
        };
        try {
            foreach (array('up', 'down', 'up') as $sens) {
                $this->assertTrue($migration->$sens());
                $this->assertSame($sens === 'up', $existe(), $sens);
            }
        } finally {
            $this->db->query("DROP TABLE IF EXISTS `$table`");
        }
        $this->assertTrue($this->renouvellement->disponible());
    }
}

/** Joue une migration sur une table d'un autre nom */
class BaseRenommeePourTest
{
    private $db;
    private $table;

    public function __construct($db, $table)
    {
        $this->db = $db;
        $this->table = $table;
    }

    public function query($sql)
    {
        return $this->db->query(
            str_replace('password_renewals', $this->table, $sql));
    }

    public function _error_message()
    {
        return $this->db->_error_message();
    }
}

/** Envoie réellement, au serveur du test */
class EnvoisReelsPourTest extends Renouvellement_mot_de_passe
{
    protected function expediteur()
    {
        get_instance()->load->helper('email');
        return array('club@example.org', 'Club de test');
    }
}

/** Garde les messages au lieu de les envoyer */
class EnvoisPourTest extends Renouvellement_mot_de_passe
{
    public $refusee;
    public $bloquee;
    public $recus = array();
    public $corps;

    protected function expediteur()
    {
        return array('club@example.org', 'Club de test');
    }

    protected function envoyer($expediteur, $club, array $adresses, $sujet, $corps)
    {
        // Message groupé non parti, sans adresse mise en cause
        if (in_array($this->bloquee, $adresses, true)) {
            return array(false, array());
        }
        $refuses = array_intersect($adresses, array($this->refusee));
        $this->recus = array_merge($this->recus,
            array_diff($adresses, $refuses));
        $this->corps = $corps;
        return array(true, $refuses);
    }
}
