<?php

use PHPUnit\Framework\TestCase;

require_once APPPATH . 'libraries/Mot_de_passe.php';
require_once APPPATH . 'libraries/Renouvellement_mot_de_passe.php';
require_once APPPATH . 'libraries/Comptes_inactifs.php';
require_once __DIR__ . '/ComptesMotDePasse.php';

/**
 * Renouvellement périodique des mots de passe, comptes inactifs et suivi dans
 * la liste des utilisateurs. Le test crée ses comptes et son rôle, les
 * supprime, et rétablit le délai d'inactivité du club.
 *
 * @feature Authentification et autorisations
 */
class ReglesMotDePasseTest extends TestCase
{
    use ComptesMotDePasse {
        setUp as creerRole;
        tearDown as supprimerComptes;
    }

    const PAGE = 'renouvellement_mots_de_passe/';

    /** @var array[] réglage du club avant le test */
    private $reglage;

    protected function setUp(): void
    {
        $this->creerRole();
        $this->reglage = $this->db->where('cle', Comptes_inactifs::CLE)
            ->get('configuration')->result_array();
    }

    protected function tearDown(): void
    {
        $this->db->where('cle', Comptes_inactifs::CLE)->delete('configuration');
        foreach ($this->reglage as $ligne) {
            $this->db->insert('configuration', $ligne);
        }
        $this->supprimerComptes();
    }

    private function il_y_a($mois)
    {
        return $this->db->query('SELECT NOW() - INTERVAL ' . (int) $mois
            . ' MONTH AS d')->row()->d;
    }

    /** Compte dont le mot de passe a cet âge en mois */
    private function creer_age($suffixe, $mois, $titulaire = false)
    {
        return $this->creer($suffixe, $titulaire,
            array('password_changed_at' => $this->il_y_a($mois)));
    }

    private function doit_changer($id)
    {
        return (bool) $this->renouvellement->etat($id)->echu;
    }

    private function regles_de($colonne, $id)
    {
        return $this->db->where($colonne, $id)->order_by('id')
            ->get('password_rules')->result();
    }

    private function poster($page, array $champs, $cookie)
    {
        return GvvTestHttp::post($this->url(self::PAGE . $page), $champs, $cookie);
    }

    /**
     * Scénario: Un mot de passe trop ancien doit être changé
     *   Étant donné une périodicité de 12 mois imposée à trois membres
     *   Et des mots de passe de 11 mois, de 13 mois et de date inconnue
     *   Quand chacun ouvre une page
     *   Alors le premier navigue librement
     *   Et les deux autres sont ramenés au changement de mot de passe, qui explique la règle et l'âge du mot de passe
     *   Quand le deuxième change son mot de passe
     *   Alors il navigue de nouveau librement
     */
    public function testOldPasswordMustBeChanged()
    {
        $ids = array($this->creer_age('a', 11), $this->creer_age('b', 13),
            $this->creer('c'));
        $this->renouvellement->imposer($ids, array(), 12, 'Rôle <sensible>', 'testadmin');

        $this->assertRamene(false, $this->connecter($this->prefixe . 'a'));
        $b = $this->connecter($this->prefixe . 'b');
        $this->assertRamene(true, $b);
        $page = $this->ouvrir('auth/change_password', $b)['body'];
        $this->assertStringContainsString('tous les 12 mois', $page);
        $this->assertStringContainsString('(13 mois)', $page);
        $this->assertStringContainsString('Rôle &lt;sensible&gt;', $page);
        $c = $this->connecter($this->prefixe . 'c');
        $this->assertRamene(true, $c);
        $this->assertStringContainsString("n'est pas connue",
            $this->ouvrir('auth/change_password', $c)['body']);

        $this->assertStringContainsString('a été changé', $this->changer($b));
        $this->assertRamene(false, $b);
    }

    /**
     * Scénario: Une périodicité imposée à un rôle suit ses titulaires
     *   Étant donné une périodicité imposée à un rôle et un membre au mot de passe ancien
     *   Quand le membre reçoit ce rôle dans une seule section
     *   Alors il doit changer son mot de passe
     *   Quand le rôle lui est retiré
     *   Alors plus rien ne lui est demandé
     */
    public function testRuleFollowsRoleHolders()
    {
        $id = $this->creer_age('a', 13);
        $this->renouvellement->imposer(array(), array($this->role_id), 12, '', 'testadmin');
        $this->assertFalse($this->doit_changer($id));
        $this->attribuer($id, $this->role_id);
        $this->assertTrue($this->doit_changer($id));
        $this->db->where('user_id', $id)->where('types_roles_id', $this->role_id)
            ->update('user_roles_per_section', array('revoked_at' => date('Y-m-d H:i:s')));
        $this->assertFalse($this->doit_changer($id));
    }

    /**
     * Scénario: La périodicité la plus courte s'applique
     *   Étant donné un membre au mot de passe de 7 mois
     *   Quand son rôle impose 12 mois et lui-même 6 mois
     *   Alors il doit changer son mot de passe
     *   Quand la règle de 6 mois est arrêtée
     *   Alors plus rien ne lui est demandé
     */
    public function testShortestRuleApplies()
    {
        $id = $this->creer_age('a', 7, true);
        $this->renouvellement->imposer(array(), array($this->role_id), 12, '', 'testadmin');
        $this->assertFalse($this->doit_changer($id));
        $this->renouvellement->imposer(array($id), array(), 6, '', 'testadmin');
        $this->assertSame('6', (string) $this->renouvellement->etat($id)->periode);
        $this->assertTrue($this->doit_changer($id));
        $this->renouvellement->arreter(
            array($this->regles_de('user_id', $id)[0]->id), 'testadmin');
        $this->assertFalse($this->doit_changer($id));
        $this->assertSame('12', (string) $this->renouvellement->etat($id)->periode);
    }

    /**
     * Scénario: L'administrateur crée, modifie puis arrête une périodicité
     *   Étant donné un administrateur et un rôle dont le titulaire a un mot de passe ancien
     *   Quand il choisit une durée hors limites ou les comptes à l'ancien format
     *   Alors un message explique le refus
     *   Quand il choisit 12 mois pour ce rôle
     *   Alors un récapitulatif annonce un compte à changer, et rien n'est encore enregistré
     *   Quand il confirme, puis modifie la durée
     *   Alors la nouvelle règle remplace la première, dont la trace reste
     *   Quand il l'arrête
     *   Alors aucune règle n'est en vigueur pour ce rôle
     */
    public function testAdministratorManagesRules()
    {
        $this->creer_age('a', 13, true);
        $admin = $this->connecter('testadmin', 'password');
        $saisie = array('type' => 'periodique', 'mois' => '12',
            'roles' => array($this->role_id), 'motif' => 'Accès sensible');

        foreach (array('0', '61', 'abc') as $mois) {
            $r = $this->poster('verifier', array('mois' => $mois) + $saisie, $admin);
            $this->assertStringContainsString('compris entre 1 et 60', $r['body']);
        }
        $r = $this->poster('verifier', $saisie + array('ancien_format' => 1), $admin);
        $this->assertStringContainsString('que pour un renouvellement unique', $r['body']);
        $r = $this->poster('verifier', array('roles' => array()) + $saisie, $admin);
        $this->assertStringContainsString('au moins un utilisateur ou un rôle', $r['body']);

        $r = $this->poster('verifier', $saisie, $admin);
        $this->assertStringContainsString("aujourd'hui : 1, dont 1 à changer", $r['body']);
        $r = $this->poster('imposer', $saisie + array('nombre' => 2), $admin);
        $this->assertStringContainsString('a été enregistré. Vérifiez-la', $r['body']);
        $this->assertSame(array(), $this->regles_de('types_roles_id', $this->role_id));

        $this->poster('imposer', $saisie + array('nombre' => 1), $admin);
        $premiere = $this->regles_de('types_roles_id', $this->role_id)[0];
        $this->assertSame('testadmin', $premiere->created_by);
        $this->assertSame('Accès sensible', $premiere->reason);
        $r = $this->ouvrir(self::PAGE . 'index?regle=' . $premiere->id, $admin);
        $this->assertRegExp('/id="type_periodique"[^>]* checked/', $r['body']);
        $this->assertStringContainsString('value="Accès sensible"', $r['body']);

        $this->poster('imposer', array('mois' => '24', 'nombre' => 1) + $saisie, $admin);
        $regles = $this->regles_de('types_roles_id', $this->role_id);
        $this->assertCount(2, $regles);
        $this->assertSame('testadmin', $regles[0]->ended_by);
        $this->assertNull($regles[1]->ended_at);
        $this->assertSame('24', (string) $regles[1]->months);

        $this->poster('arreter', array('regles' => array($regles[1]->id)), $admin);
        $this->assertNotNull(
            $this->regles_de('types_roles_id', $this->role_id)[1]->ended_at);
    }

    /**
     * Scénario: Changer la cible d'une règle ne laisse pas l'ancienne en vigueur
     *   Étant donné une périodicité imposée à un rôle
     *   Quand l'administrateur la modifie pour viser un utilisateur à la place
     *   Alors le récapitulatif annonce que la règle du rôle sera remplacée
     *   Et après confirmation, seule la règle de l'utilisateur est en vigueur
     */
    public function testChangedTargetReplacesRule()
    {
        $id = $this->creer_age('a', 1);
        $this->renouvellement->imposer(array(), array($this->role_id), 12, '', 'testadmin');
        $regle = $this->regles_de('types_roles_id', $this->role_id)[0]->id;
        $admin = $this->connecter('testadmin', 'password');

        $page = $this->ouvrir(self::PAGE . "index?regle=$regle", $admin)['body'];
        $this->assertStringContainsString('name="regle" value="' . $regle . '"', $page);
        $saisie = array('type' => 'periodique', 'mois' => '12',
            'regle' => $regle, 'utilisateurs' => array($id));
        $page = $this->poster('verifier', $saisie, $admin)['body'];
        $this->assertStringContainsString('Cette règle sera arrêtée et remplacée : Rôle : '
            . $this->prefixe, $page);
        $this->assertStringContainsString('name="regle" value="' . $regle . '"', $page);

        $this->poster('imposer', $saisie + array('nombre' => 1), $admin);
        $this->assertNotNull(
            $this->regles_de('types_roles_id', $this->role_id)[0]->ended_at);
        $this->assertNull($this->regles_de('user_id', $id)[0]->ended_at);
    }

    /**
     * Scénario: La règle d'un compte exclu peut seulement être arrêtée
     *   Étant donné une périodicité imposée à un utilisateur, exclu depuis
     *   Quand l'administrateur consulte les règles en vigueur
     *   Alors le compte est signalé comme exclu et sa règle ne peut pas être modifiée
     *   Quand il l'arrête
     *   Alors elle n'est plus en vigueur
     */
    public function testBannedAccountRuleCanOnlyBeStopped()
    {
        $id = $this->creer('a', false, array('banned' => 1));
        $this->renouvellement->imposer(array($id), array(), 12, '', 'testadmin');
        $regle = $this->regles_de('user_id', $id)[0]->id;
        $admin = $this->connecter('testadmin', 'password');
        $page = $this->ouvrir(self::PAGE . 'index', $admin)['body'];
        $this->assertRegExp('~' . $this->prefixe . 'a <span[^>]*>compte exclu~', $page);
        $this->assertStringNotContainsString("?regle=$regle\"", $page);
        $this->poster('arreter', array('regles' => array($regle)), $admin);
        $this->assertNotNull($this->regles_de('user_id', $id)[0]->ended_at);
    }

    /**
     * Scénario: L'administrateur rend l'accès à un compte inactif
     *   Étant donné un délai d'inactivité de 24 mois et un compte sans connexion depuis 25 mois
     *   Quand l'administrateur lui attribue un nouveau mot de passe
     *   Alors le titulaire se connecte avec ce mot de passe
     */
    public function testAdministratorRestoresInactiveAccount()
    {
        (new Comptes_inactifs())->definir(24, 'test');
        $id = $this->creer('a', false, array('created' => $this->il_y_a(30),
            'last_login' => $this->il_y_a(25)));
        $this->assertTrue((new Comptes_inactifs())->est_inactif($id));

        $r = GvvTestHttp::post(
            $this->url('backend/formValidation/' . MODIFICATION), array(
                'id' => (string) $id, 'username' => $this->prefixe . 'a',
                'password' => self::$NOUVEAU, 'passconf' => self::$NOUVEAU,
                'email' => 'a@example.org'),
            $this->connecter('testadmin', 'password'));
        $this->assertSame(302, $r['status']);
        $this->assertRamene(false,
            $this->connecter($this->prefixe . 'a', self::$NOUVEAU));
    }

    /**
     * Scénario: Seul un administrateur du club gère ces règles
     *   Étant donné un membre connecté
     *   Quand il envoie une périodicité ou un délai d'inactivité
     *   Alors rien n'est enregistré
     */
    public function testMembersCannotManageRules()
    {
        $id = $this->creer('a');
        $cookie = $this->connecter($this->prefixe . 'a');
        $this->poster('imposer', array('type' => 'periodique', 'mois' => 1,
            'utilisateurs' => array($id), 'nombre' => 1), $cookie);
        $this->assertSame(array(), $this->regles_de('user_id', $id));
        $this->poster('definir_inactivite', array('mois_inactivite' => 119), $cookie);
        $this->assertNotSame(119, (new Comptes_inactifs())->delai());
    }

    /**
     * Scénario: Le message d'une règle périodique annonce la durée, sans lien
     *   Étant donné une périodicité de 12 mois
     *   Quand l'administrateur prévient un utilisateur
     *   Alors le message donne la durée et le motif, et ne contient aucun lien
     */
    public function testRuleNotification()
    {
        $envois = new class extends Renouvellement_mot_de_passe {
            public $corps;
            protected function expediteur()
            {
                return array('club@example.org', 'Club de test');
            }
            protected function envoyer($expediteur, $club, array $adresses, $sujet, $corps)
            {
                $this->corps = $corps;
                return array(true, array());
            }
        };
        $lang = array();
        include APPPATH . 'language/french/renouvellement_mdp_lang.php';
        $envois->prevenir(array(array('username' => 'u',
            'email' => 'u@example.org')), 'Prudence', $lang, 12);
        $this->assertStringContainsString('tous les 12 mois', $envois->corps);
        $this->assertStringContainsString('Motif : Prudence', $envois->corps);
        $this->assertNotRegExp('~https?:|www\.|index\.php~', $envois->corps);
    }

    /**
     * Scénario: L'administrateur active puis arrête l'invalidation des comptes inactifs
     *   Étant donné un compte sans connexion depuis 25 mois et sans adresse e-mail valide
     *   Quand l'administrateur saisit un délai trop court
     *   Alors un message explique le refus
     *   Quand il choisit 24 mois
     *   Alors le compte est affiché et son absence d'adresse signalée, et la règle n'est pas encore active
     *   Quand il confirme, puis arrête la règle
     *   Alors elle devient active, puis ne l'est plus
     */
    public function testAdministratorSetsInactivityDelay()
    {
        $inactifs = new Comptes_inactifs();
        $inactifs->definir(null, 'test');
        $this->creer('a', false, array('email' => 'sans-adresse',
            'created' => $this->il_y_a(25)));
        $admin = $this->connecter('testadmin', 'password');

        $this->poster('definir_inactivite', array('mois_inactivite' => 2), $admin);
        $this->assertStringContainsString('compris entre 3 et 120',
            $this->ouvrir(self::PAGE . 'index', $admin)['body']);
        $this->assertNull($inactifs->delai());

        $r = $this->poster('inactifs', array('mois_inactivite' => 24), $admin);
        $this->assertStringContainsString($this->prefixe . 'a', $r['body']);
        $this->assertStringContainsString('id="sans_email"', $r['body']);
        $this->assertNull($inactifs->delai());

        $this->poster('definir_inactivite', array('mois_inactivite' => 24), $admin);
        $this->assertSame(24, $inactifs->delai());
        $this->assertSame('testadmin', $this->db->where('cle', Comptes_inactifs::CLE)
            ->get('configuration')->row()->updated_by);
        $this->poster('definir_inactivite',
            array('mois_inactivite' => 24, 'arreter' => 1), $admin);
        $this->assertNull($inactifs->delai());
    }

    /**
     * Scénario: Le mot de passe d'un compte inactif ne donne plus accès
     *   Étant donné un délai d'inactivité de 24 mois
     *   Et des comptes connectés il y a 23 et 25 mois, à l'ancien et au nouveau format, et un compte jamais utilisé créé il y a 25 mois
     *   Quand leurs titulaires se connectent avec le bon mot de passe
     *   Alors seuls ceux connectés il y a 23 mois entrent
     *   Et les autres reçoivent le même message que pour un mot de passe faux, qui propose « Mot de passe oublié »
     *   Quand l'un d'eux choisit un nouveau mot de passe avec le lien reçu
     *   Alors il entre de nouveau, avec ses droits
     */
    public function testInactiveAccountIsRefused()
    {
        (new Comptes_inactifs())->definir(24, 'test');
        $cree = array('created' => '2015-01-01 00:00:00');
        $ancien = array('password' => Mot_de_passe::hacher_ancien(self::$ACTUEL));
        $cle = bin2hex(random_bytes(16));
        $this->creer('a', false, $cree + array('last_login' => $this->il_y_a(23)));
        $this->creer('b', false, $cree + $ancien + array('last_login' => $this->il_y_a(23)));
        $this->creer('c', false, $cree + array('last_login' => $this->il_y_a(25),
            'newpass_key' => $cle, 'newpass_time' => date('Y-m-d H:i:s', time() + 600)));
        $this->creer('d', false, $cree + $ancien + array('last_login' => $this->il_y_a(25)));
        $this->creer('e', false, array('created' => $this->il_y_a(25)));

        try {
            $messages = array();
            foreach (array('c' => self::$ACTUEL, 'd' => self::$ACTUEL,
                'e' => self::$ACTUEL, 'a' => 'mot de passe faux') as $u => $mdp) {
                $r = GvvTestHttp::post($this->url('auth/login'), array(
                    'username' => $this->prefixe . $u, 'password' => $mdp));
                $this->assertSame(200, $r['status'], $u);
                $this->assertRegExp('~<p class="error">(.*?)</p>~', $r['body']);
                preg_match('~<p class="error">(.*?)</p>~', $r['body'], $m);
                $messages[] = $m[1];
            }
            $this->assertCount(1, array_unique($messages));
            $this->assertStringContainsString('« Mot de passe oublié »', $messages[0]);
        } finally {
            // Une connexion réussie efface les échecs de cette adresse
            $this->assertRamene(false, $this->connecter($this->prefixe . 'a'));
        }
        $this->assertRamene(false, $this->connecter($this->prefixe . 'b'));

        GvvTestHttp::post($this->url('auth/reset_password/' . $this->prefixe . "c/$cle"),
            array('new_password' => self::$NOUVEAU,
                'confirm_new_password' => self::$NOUVEAU,
                'submit_new_password' => 'Valider'));
        $r = $this->assertRamene(false,
            $this->connecter($this->prefixe . 'c', self::$NOUVEAU));
        $this->assertSame(200, $r['status']);
    }

    /**
     * Scénario: Rester connecté ne contourne pas l'inactivité
     *   Étant donné un membre qui a demandé à rester connecté
     *   Quand il revient après 25 mois, avec un délai d'inactivité de 24 mois
     *   Alors il n'est plus reconnu automatiquement
     *   Quand la règle est arrêtée
     *   Alors il l'est de nouveau
     */
    public function testInactiveAccountIsNotRecognised()
    {
        $id = $this->creer('a', false, array('created' => '2015-01-01 00:00:00'));
        $r = GvvTestHttp::post($this->url('auth/login'), array('remember' => 1,
            'username' => $this->prefixe . 'a', 'password' => self::$ACTUEL));
        $this->assertSame(302, $r['status']);
        $this->cookies[] = GvvTestHttp::session_cookie($r['headers']);
        $this->assertSame(1, preg_match('/^Set-Cookie: (autologin=' . $id
            . '\.[^;]+)/mi', implode("\n", (array) $r['headers']), $m), 'cookie');
        $this->db->where('id', $id)->update('users',
            array('last_login' => $this->il_y_a(25)));

        (new Comptes_inactifs())->definir(24, 'test');
        $this->assertStringContainsString('auth/login',
            (string) $this->ouvrir('reservations', $m[1])['location']);
        (new Comptes_inactifs())->definir(null, 'test');
        $this->assertStringNotContainsString('auth/login',
            (string) $this->ouvrir('reservations', $m[1])['location']);
    }

    /**
     * Scénario: La liste des utilisateurs montre le suivi et se filtre
     *   Étant donné trois titulaires d'un rôle : l'un à l'ancien format et jamais connecté, un autre à qui un changement est demandé, un dernier dont l'échéance est à venir
     *   Quand l'administrateur filtre la liste par ce rôle
     *   Alors les trois comptes sont affichés, avec l'origine de la demande et la prochaine échéance
     *   Quand il ajoute un filtre d'état
     *   Alors seuls les comptes dans cet état restent
     */
    public function testUserListShowsAndFilters()
    {
        $this->creer('a', true, array('created' => $this->il_y_a(25),
            'password' => Mot_de_passe::hacher_ancien(self::$ACTUEL)));
        $b = $this->creer('b', true, array('last_login' => $this->il_y_a(1)));
        $c = $this->creer_age('c', 11, true);
        $this->db->where('id', $c)->update('users',
            array('last_login' => $this->il_y_a(1)));
        $this->renouvellement->demander(array($b), '', 'testadmin');
        $this->renouvellement->imposer(array($c), array(), 12, '', 'testadmin');
        $admin = $this->connecter('testadmin', 'password');

        foreach (array('' => 'abc', 'ancien' => 'a', 'exige' => 'b',
            'inactif' => 'a', 'jamais' => 'a') as $etat => $attendus) {
            $page = $this->ouvrir("backend/users?role={$this->role_id}&etat=$etat",
                $admin)['body'];
            preg_match_all('~<td>' . $this->prefixe . '([a-c])</td>~', $page, $m);
            sort($m[1]);
            $this->assertSame($attendus, implode($m[1]), "état « $etat »");
            if ($etat === '') {
                $this->assertStringContainsString(
                    'Demandé par testadmin le ' . date('Y-m-d'), $page);
                $this->assertStringContainsString(date('Y-m-d', strtotime(
                    $this->renouvellement->etat($c)->echeance))
                    . ' <small>(Tous les 12 mois)', $page);
            }
        }
    }

    /**
     * Scénario: La mise à jour de la base peut être annulée puis refaite
     *   Étant donné une base avant les règles périodiques
     *   Quand la mise à jour est appliquée, annulée, puis appliquée de nouveau
     *   Alors les règles peuvent être enregistrées, ne le peuvent plus, puis le peuvent de nouveau
     */
    public function testDatabaseUpdateIsReversible()
    {
        require_once BASEPATH . 'libraries/Migration.php';
        require_once APPPATH . 'migrations/200_regles_mots_de_passe.php';
        $migration = new Migration_Regles_mots_de_passe();
        // Copie sous un autre nom : les vraies règles ne sont pas touchées
        $table = $this->prefixe . '_rules';
        $migration->db = new BaseRenommeePourTest($this->db, 'password_rules', $table);
        try {
            foreach (array('up', 'down', 'up') as $sens) {
                $this->assertTrue($migration->$sens());
                $this->assertSame($sens === 'up' ? 1 : 0, $this->db
                    ->query("SHOW TABLES LIKE '$table'")->num_rows(), $sens);
            }
        } finally {
            $this->db->query("DROP TABLE IF EXISTS `$table`");
        }
    }
}
