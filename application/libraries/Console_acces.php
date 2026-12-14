<?php
/**
 *    GVV Gestion vol à voile
 *    Copyright (C) 2011  Philippe Boissel & Frédéric Peignot
 *
 *    This program is free software: you can redistribute it and/or modify
 *    it under the terms of the GNU General Public License as published by
 *    the Free Software Foundation, either version 3 of the License, or
 *    (at your option) any later version.
 *
 *    This program is distributed in the hope that it will be useful,
 *    but WITHOUT ANY WARRANTY; without even the implied warranty of
 *    MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *    GNU General Public License for more details.
 *
 *    You should have received a copy of the GNU General Public License
 *    along with this program.  If not, see <http://www.gnu.org/licenses/>.
 *
 * Accès à la console de la plateforme (conception multi-clubs §7, EF18) :
 * mot de passe de l'opérateur, blocage après des échecs répétés, session
 * propre à la console, jeton des formulaires et journal. Tout est rangé dans
 * <data_root>/plateforme/, hors de toute base et de toute sauvegarde de club :
 * ni un administrateur de club ni une restauration ne peut y toucher.
 *
 * Utilisable hors de CodeIgniter (tests) : la racine de données et l'horloge
 * sont données au constructeur.
 */
class Console_acces {

    /** Cookie de session de la console, distinct de ceux des clubs */
    const NOM_COOKIE = 'gvv_console';

    /** Session fermée après 30 minutes sans activité */
    const INACTIVITE = 1800;

    /** Session fermée 8 heures après la connexion, même active */
    const DUREE_MAX = 28800;

    /** Échecs tolérés avant le premier blocage */
    const SEUIL_ECHECS = 5;

    /** Premier blocage, doublé à chaque nouvel échec, jusqu'à DELAI_MAX */
    const DELAI_INITIAL = 60;
    const DELAI_MAX = 3600;

    /** Échecs oubliés après un jour sans nouvel échec */
    const OUBLI_ECHECS = 86400;

    /** Longueur minimale du mot de passe de l'opérateur */
    const MOT_DE_PASSE_MIN = 12;

    private $data_root;
    private $horloge;

    /**
     * @param string $data_root racine de données de la plateforme
     * @param callable|null $horloge renvoie l'heure (secondes), time() par défaut
     */
    public function __construct($data_root, $horloge = null) {
        $this->data_root = rtrim($data_root, '/');
        $this->horloge = $horloge ?: 'time';
    }

    private function maintenant() {
        return (int) call_user_func($this->horloge);
    }

    private function repertoire($nom) {
        $dir = $this->data_root . '/plateforme/' . $nom;
        if (!is_dir($dir)) {
            if (!@mkdir($dir, 02770, true) && !is_dir($dir)) {
                throw new RuntimeException("Console_acces: impossible de créer $dir");
            }
            @chmod($dir, 02770);
        }
        return $dir;
    }

    // ------------------------------------------------------------------
    // Mot de passe

    /**
     * Erreur d'un nouveau mot de passe, ou null s'il convient.
     */
    public static function erreur_mot_de_passe($mot_de_passe) {
        if (!is_string($mot_de_passe) || mb_strlen($mot_de_passe, 'UTF-8') < self::MOT_DE_PASSE_MIN) {
            return 'le mot de passe doit compter au moins ' . self::MOT_DE_PASSE_MIN . ' caractères';
        }
        return null;
    }

    /**
     * Vrai si le mot de passe correspond à l'empreinte. Une empreinte vide
     * (mot de passe non défini) n'accepte rien.
     */
    public static function mot_de_passe_correct($mot_de_passe, $empreinte) {
        if (!is_string($mot_de_passe) || !is_string($empreinte) || $empreinte === '') {
            return false;
        }
        return password_verify($mot_de_passe, $empreinte);
    }

    // ------------------------------------------------------------------
    // Blocage après des échecs répétés, compté par adresse IP

    private function fichier_echecs($ip) {
        return $this->repertoire('securite') . '/' . hash('sha256', (string) $ip) . '.json';
    }

    /**
     * Modifie sous verrou l'état des échecs d'une adresse.
     *
     * @param callable|null $modifier reçoit et renvoie l'état ; null : lecture
     * @return array echecs, dernier_echec, bloque_jusqu_a
     */
    private function etat_echecs($ip, $modifier = null) {
        $vide = array('echecs' => 0, 'dernier_echec' => 0, 'bloque_jusqu_a' => 0);
        $fichier = $this->fichier_echecs($ip);
        if ($modifier === null && !is_file($fichier)) {
            return $vide;
        }
        $nouveau = !is_file($fichier);
        $f = @fopen($fichier, 'c+');
        if ($f === false) {
            throw new RuntimeException("Console_acces: impossible d'ouvrir $fichier");
        }
        if ($nouveau) {
            // Modifiable par le groupe, comme son répertoire : les
            // administrateurs du serveur peuvent le corriger sans en devenir
            // propriétaires, ce qui le rendrait inaccessible au serveur web.
            @chmod($fichier, 0660);
        }
        try {
            flock($f, $modifier === null ? LOCK_SH : LOCK_EX);
            $lu = json_decode(stream_get_contents($f), true);
            $etat = is_array($lu) ? array_merge($vide, array_intersect_key($lu, $vide)) : $vide;
            if ($etat['dernier_echec'] && $this->maintenant() - $etat['dernier_echec'] > self::OUBLI_ECHECS) {
                $etat = $vide;
            }
            if ($modifier !== null) {
                $etat = $modifier($etat);
                ftruncate($f, 0);
                rewind($f);
                fwrite($f, json_encode($etat));
                fflush($f);
            }
            flock($f, LOCK_UN);
        } finally {
            fclose($f);
        }
        return $etat;
    }

    /**
     * Secondes pendant lesquelles les connexions depuis cette adresse sont
     * encore refusées, 0 si elles sont permises.
     */
    public function blocage($ip) {
        $etat = $this->etat_echecs($ip);
        return max(0, $etat['bloque_jusqu_a'] - $this->maintenant());
    }

    /**
     * Compte un échec de connexion.
     *
     * @return int durée du blocage qui en résulte, 0 sous le seuil
     */
    public function noter_echec($ip) {
        $maintenant = $this->maintenant();
        $etat = $this->etat_echecs($ip, function ($etat) use ($maintenant) {
            $etat['echecs']++;
            $etat['dernier_echec'] = $maintenant;
            if ($etat['echecs'] >= self::SEUIL_ECHECS) {
                $rang = min($etat['echecs'] - self::SEUIL_ECHECS, 10);
                $etat['bloque_jusqu_a'] = $maintenant + min(self::DELAI_INITIAL * (1 << $rang), self::DELAI_MAX);
            }
            return $etat;
        });
        return max(0, $etat['bloque_jusqu_a'] - $maintenant);
    }

    /**
     * Oublie les échecs d'une adresse (après une connexion réussie).
     */
    public function oublier_echecs($ip) {
        $fichier = $this->fichier_echecs($ip);
        if (is_file($fichier)) {
            @unlink($fichier);
        }
    }

    /**
     * Efface les échecs de toutes les adresses, et donc tout blocage en cours :
     * l'opérateur qui redéfinit le mot de passe en ligne de commande retrouve
     * l'accès à la console depuis son adresse.
     *
     * @return int nombre d'adresses qui avaient des échecs
     */
    public function oublier_tous_echecs() {
        $fichiers = glob($this->repertoire('securite') . '/*.json') ?: array();
        foreach ($fichiers as $fichier) {
            @unlink($fichier);
        }
        return count($fichiers);
    }

    // ------------------------------------------------------------------
    // Journal des connexions et des actions

    private function fichier_journal() {
        return $this->repertoire('logs') . '/console.log';
    }

    /**
     * Ajoute une entrée au journal.
     *
     * @param string $ip adresse de l'opérateur, « cli » en ligne de commande
     * @param string $action connexion, deconnexion, mot_de_passe…
     * @param string $resultat reussie, echec, bloquee…
     * @param string $club club concerné, '' si aucun
     */
    public function journaliser($ip, $action, $resultat, $club = '') {
        $ligne = json_encode(array(
            'date' => date('c', $this->maintenant()),
            'ip' => (string) $ip,
            'action' => (string) $action,
            'club' => (string) $club,
            'resultat' => (string) $resultat,
        ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
        if (@file_put_contents($this->fichier_journal(), $ligne, FILE_APPEND | LOCK_EX) === false) {
            throw new RuntimeException('Console_acces: journal impossible à écrire');
        }
    }

    /**
     * Dernières entrées du journal, la plus récente en premier.
     *
     * @return array[]
     */
    public function journal($nombre = 100) {
        $fichier = $this->fichier_journal();
        if (!is_file($fichier)) {
            return array();
        }
        $lignes = file($fichier, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: array();
        $entrees = array();
        foreach (array_reverse(array_slice($lignes, -$nombre)) as $ligne) {
            $e = json_decode($ligne, true);
            if (is_array($e)) {
                $entrees[] = $e;
            }
        }
        return $entrees;
    }

    // ------------------------------------------------------------------
    // Session de la console (sessions PHP natives, hors des bases)

    /**
     * Démarre la session de la console : fichiers dans plateforme/sessions/,
     * cookie sans Domain, HttpOnly, SameSite=Strict, Secure en HTTPS.
     */
    public function demarrer_session($https) {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        ini_set('session.gc_maxlifetime', (string) self::DUREE_MAX);
        ini_set('session.gc_probability', '1');
        ini_set('session.gc_divisor', '100');
        session_save_path($this->repertoire('sessions'));
        session_name(self::NOM_COOKIE);
        session_set_cookie_params(array(
            'lifetime' => 0,
            'path' => '/',
            'domain' => '',
            'secure' => (bool) $https,
            'httponly' => true,
            'samesite' => 'Strict',
        ));
        session_start();
    }

    /**
     * Vrai si les données de session sont celles d'un opérateur dont la
     * session a expiré, ou ne sont pas celles d'un opérateur.
     */
    public function session_expiree(array $donnees) {
        if (empty($donnees['operateur']) || empty($donnees['connecte_a']) || empty($donnees['derniere_activite'])) {
            return true;
        }
        $maintenant = $this->maintenant();
        return $maintenant - $donnees['derniere_activite'] > self::INACTIVITE
            || $maintenant - $donnees['connecte_a'] > self::DUREE_MAX;
    }

    /**
     * Vrai si l'opérateur est connecté ; prolonge alors la session. Une
     * session expirée est fermée.
     */
    public function operateur_connecte() {
        if ($this->session_expiree($_SESSION)) {
            if (!empty($_SESSION['operateur'])) {
                // Session expirée : plus rien de l'opérateur, nouvel identifiant
                $_SESSION = array();
                session_regenerate_id(true);
            }
            return false;
        }
        $_SESSION['derniere_activite'] = $this->maintenant();
        return true;
    }

    /**
     * Ouvre la session de l'opérateur après un mot de passe correct :
     * nouvel identifiant de session, nouveau jeton.
     */
    public function ouvrir_session_operateur() {
        session_regenerate_id(true);
        $_SESSION = array(
            'operateur' => true,
            'connecte_a' => $this->maintenant(),
            'derniere_activite' => $this->maintenant(),
            'jeton' => bin2hex(random_bytes(32)),
        );
    }

    /**
     * Ferme la session : données, fichier et cookie.
     */
    public function fermer_session() {
        $_SESSION = array();
        if (session_status() === PHP_SESSION_ACTIVE) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', array(
                'expires' => 1, 'path' => $p['path'], 'domain' => $p['domain'],
                'secure' => $p['secure'], 'httponly' => true, 'samesite' => 'Strict',
            ));
            session_destroy();
        }
    }

    /**
     * Jeton des formulaires de la console, lié à la session.
     */
    public function jeton() {
        if (empty($_SESSION['jeton']) || !is_string($_SESSION['jeton'])) {
            $_SESSION['jeton'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['jeton'];
    }

    /**
     * Vrai si le jeton soumis est celui de la session.
     */
    public function jeton_valide($soumis) {
        return is_string($soumis) && !empty($_SESSION['jeton']) && is_string($_SESSION['jeton'])
            && hash_equals($_SESSION['jeton'], $soumis);
    }
}
