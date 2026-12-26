<?php

/**
 * Comptes et rôle propres à un test (mots de passe, droits par rôle),
 * supprimés à la fin, et navigation avec ces comptes.
 */
trait ComptesDeTest
{
    private static $ACTUEL = 'tulipe marteau canal';
    private static $NOUVEAU = 'violon sable cafetière orange';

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
        $this->db->where('nom', $this->prefixe)->delete('comptes');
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
            'password' => Mot_de_passe::hacher(self::$ACTUEL),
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

    /** Attribue un rôle, par défaut dans la première section */
    private function attribuer($id, $role_id, $revoque = null, $section = null)
    {
        $this->db->insert('user_roles_per_section', array(
            'user_id' => $id, 'types_roles_id' => $role_id,
            'section_id' => $section ?: $this->premiere_section(),
            'granted_at' => date('Y-m-d H:i:s'), 'revoked_at' => $revoque));
    }

    /** Première section du club, celle des comptes créés par défaut */
    private function premiere_section()
    {
        return (int) $this->db->query('SELECT MIN(id) AS id FROM sections'
            . ' WHERE id > 0')->row()->id;
    }

    /**
     * Compte comptable de la première section, nommé d'après le préfixe du
     * test et supprimé à la fin ; ses écritures sont à supprimer par le test.
     */
    private function creer_compte($pilote, $codec, array $champs = array())
    {
        $this->db->insert('comptes', array_merge(array(
            'nom' => $this->prefixe, 'pilote' => $pilote, 'codec' => $codec,
            'actif' => 1, 'saisie_par' => 'phpunit',
            'club' => $this->premiere_section()), $champs));
        return (int) $this->db->insert_id();
    }

    private function connecter($username, $mot_de_passe = null, array $autres = array())
    {
        $r = GvvTestHttp::post($this->url('auth/login'), array_merge(array(
            'username' => $username, 'password' => $mot_de_passe ?: self::$ACTUEL), $autres));
        $this->assertSame(302, $r['status'], "connexion de $username");
        return $this->cookies[] = GvvTestHttp::session_cookie($r['headers']);
    }

    private function changer($cookie, $nouveau = null)
    {
        $nouveau = $nouveau ?: self::$NOUVEAU;
        return GvvTestHttp::post($this->url('auth/change_password'), array(
            'old_password' => self::$ACTUEL, 'new_password' => $nouveau,
            'confirm_new_password' => $nouveau), $cookie)['body'];
    }

    /** Connecte un nouveau compte ayant ce rôle (aucun : simple membre) */
    private function connecter_role($role = null, $section = null)
    {
        $premiere = $this->premiere_section();
        $section = $section ?: $premiere;
        $suffixe = 'u' . count($this->ids);
        $id = $this->creer($suffixe);
        foreach (array('user', $role) as $nom) {
            if ($nom === null
                    || ($nom === 'user' && $section === $premiere)) {
                continue;
            }
            $ligne = $this->db->where('nom', $nom)->get('types_roles')->row();
            $this->assertNotNull($ligne, "rôle $nom");
            $this->attribuer($id, $ligne->id, null, $section);
        }
        return $this->connecter($this->prefixe . $suffixe, null,
            array('section' => $section));
    }

    /** La page d'accès refusé est présentée */
    private function assertRefuse($reponse, $message)
    {
        $this->assertSame(302, $reponse['status'], $message);
        $this->assertStringContainsString('auth/deny',
            (string) $reponse['location'], $message);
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
}

/** Joue une migration sur une table d'un autre nom */
class BaseRenommeePourTest
{
    private $db;
    private $table;
    private $copie;

    public function __construct($db, $table, $copie)
    {
        $this->db = $db;
        $this->table = $table;
        $this->copie = $copie;
    }

    public function query($sql)
    {
        return $this->db->query(
            str_replace($this->table, $this->copie, $sql));
    }

    public function _error_message()
    {
        return $this->db->_error_message();
    }

    public function escape($valeur)
    {
        return $this->db->escape($valeur);
    }

    public function escape_str($valeur)
    {
        return $this->db->escape_str($valeur);
    }
}
