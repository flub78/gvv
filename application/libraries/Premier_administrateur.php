<?php
require_once __DIR__ . '/Mot_de_passe.php';
require_once __DIR__ . '/Robustesse_mot_de_passe.php';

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
 * Comptes d'une base neuve, communs à l'assistant d'installation et à
 * l'ajout d'un club hébergé (conception multi-clubs §8) :
 *  - les comptes de test du schéma initial, dont les mots de passe sont
 *    publics, sont retirés ;
 *  - le premier administrateur, saisi par l'opérateur, est créé. Aucun
 *    compte n'est attribué à la première personne qui se connecte.
 *
 * Chargeable sans CodeIgniter : connexions mysqli.
 */
class Premier_administrateur {

    /** Rôle administrateur de l'authentification historique (table roles) */
    const ROLE_ADMIN = 2;

    /** Rôle qui donne tous les droits dans une section (types_roles) */
    const ROLE_CLUB_ADMIN = 'club-admin';

    /**
     * Erreurs de la saisie du premier administrateur (liste vide si elle est
     * valide).
     *
     * @param string|null $confirmation seconde saisie du mot de passe, si demandée
     * @return string[]
     */
    public static function erreurs($identifiant, $email, $mot_de_passe, $confirmation = null) {
        $e = array();
        if (!is_string($identifiant) || !preg_match('/^[A-Za-z0-9._-]{1,25}$/', $identifiant)) {
            $e[] = "l'identifiant de l'administrateur est requis : 25 caractères au plus, lettres, chiffres, . _ -";
        }
        if (!is_string($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $e[] = "l'email de l'administrateur est requis et doit être valide";
        }
        $r = Robustesse_mot_de_passe::evaluer((string) $mot_de_passe,
            array('identifiant' => $identifiant, 'email' => $email));
        if (!$r['accepte']) {
            $e[] = "mot de passe de l'administrateur : "
                . Robustesse_mot_de_passe::message($r['motif'],
                    Robustesse_mot_de_passe::textes_francais());
        } elseif ($confirmation !== null && $confirmation !== $mot_de_passe) {
            $e[] = "les deux saisies du mot de passe de l'administrateur diffèrent";
        }
        return $e;
    }

    /**
     * Enregistre le mot de passe d'un compte. Une base antérieure à la
     * migration 198 reçoit l'ancien format : sa colonne tronquerait bcrypt.
     *
     * @param string $sel réglage DX_salt de dx_auth.php
     * @throws RuntimeException erreur SQL
     */
    private static function enregistrer_mot_de_passe(mysqli $cnx, $id, $mot_de_passe, $sel) {
        $migree = self::requete($cnx,
            "SHOW COLUMNS FROM users LIKE 'password\\_is\\_login'")->num_rows > 0;
        $empreinte = $migree ? Mot_de_passe::hacher($mot_de_passe)
            : Mot_de_passe::hacher_ancien($mot_de_passe, $sel);
        self::requete($cnx, "UPDATE users SET password = '" . $cnx->real_escape_string($empreinte) . "'"
            . ($migree ? ', password_is_login = 0, password_changed_at = NOW()' : '')
            . ' WHERE id = ' . (int) $id);
    }

    /**
     * Retire des comptes et ce qui leur est attaché (rôles, profil, fiche de
     * membre).
     *
     * @param string[]|null $identifiants null : tous les comptes de la base
     * @throws RuntimeException erreur SQL
     */
    public static function retirer_comptes(mysqli $cnx, ?array $identifiants = null) {
        $res = self::requete($cnx, 'SELECT id, username FROM users');
        $ids = array();
        $logins = array();
        while ($ligne = $res->fetch_assoc()) {
            if ($identifiants === null || in_array($ligne['username'], $identifiants, true)) {
                $ids[] = (int) $ligne['id'];
                $logins[] = "'" . $cnx->real_escape_string($ligne['username']) . "'";
            }
        }
        if ($identifiants !== null) {
            foreach ($identifiants as $login) {
                $logins[] = "'" . $cnx->real_escape_string($login) . "'";
            }
            $logins = array_unique($logins);
        }
        if (!$logins) {
            return;
        }
        $in_ids = $ids ? implode(',', $ids) : '0';
        $in_logins = implode(',', $logins);
        $cnx->query('SET FOREIGN_KEY_CHECKS=0');
        try {
            self::requete($cnx, "DELETE FROM user_roles_per_section WHERE user_id IN ($in_ids)");
            self::requete($cnx, "DELETE FROM user_profile WHERE user_id IN ($in_ids)");
            self::requete($cnx, "DELETE FROM membres WHERE mlogin IN ($in_logins)");
            self::requete($cnx, "DELETE FROM users WHERE username IN ($in_logins)");
        } finally {
            $cnx->query('SET FOREIGN_KEY_CHECKS=1');
        }
    }

    /**
     * Crée le premier administrateur : administrateur de l'authentification
     * historique, et administrateur du club pour toutes les sections.
     *
     * @param string $sel réglage DX_salt de dx_auth.php
     * @return int identifiant du compte créé
     * @throws RuntimeException saisie invalide ou erreur SQL
     */
    public static function creer(mysqli $cnx, $identifiant, $email, $mot_de_passe, $sel = '') {
        $erreurs = self::erreurs($identifiant, $email, $mot_de_passe);
        if ($erreurs) {
            throw new RuntimeException(implode(' ; ', $erreurs));
        }
        self::retirer_comptes($cnx, array($identifiant));
        $maintenant = date('Y-m-d H:i:s');
        $stmt = $cnx->prepare('INSERT INTO users (role_id, username, password, email, last_ip, last_login, created)'
            . " VALUES (?, ?, '', ?, ?, ?, ?)");
        if (!$stmt) {
            throw new RuntimeException('création de l\'administrateur impossible : ' . $cnx->error);
        }
        $role = self::ROLE_ADMIN;
        $ip = '127.0.0.1';
        $stmt->bind_param('isssss', $role, $identifiant, $email, $ip, $maintenant, $maintenant);
        if (!$stmt->execute()) {
            throw new RuntimeException('création de l\'administrateur impossible : ' . $stmt->error);
        }
        $id = (int) $cnx->insert_id;
        $stmt->close();
        self::enregistrer_mot_de_passe($cnx, $id, $mot_de_passe, $sel);

        $res = self::requete($cnx, "SELECT id FROM types_roles WHERE nom = '" . self::ROLE_CLUB_ADMIN . "'");
        $role_club = $res->fetch_row();
        if ($role_club) {
            // Rôle global : sans section, il vaut aussi pour les sections créées ensuite
            self::requete($cnx, 'INSERT INTO user_roles_per_section (user_id, types_roles_id, section_id, granted_at, notes)'
                . " VALUES ($id, " . (int) $role_club[0] . ", NULL, '$maintenant', 'Premier administrateur')");
        }
        return $id;
    }

    /**
     * Accès de l'opérateur à un club en service, pour y investiguer : crée
     * le compte administrateur s'il n'existe pas ; s'il existe, remplace
     * seulement son mot de passe et le débloque, sans toucher à ses droits ni
     * à sa fiche de membre.
     *
     * @param string|null $email requis pour un compte à créer
     * @param string $sel réglage DX_salt de dx_auth.php
     * @return array cree (bool), admin (bool : le compte est administrateur)
     * @throws RuntimeException saisie invalide ou erreur SQL
     */
    public static function acces_operateur(mysqli $cnx, $identifiant, $email, $mot_de_passe, $sel = '') {
        if (!self::compte_existe($cnx, $identifiant)) {
            self::creer($cnx, $identifiant, $email, $mot_de_passe, $sel);
            return array('cree' => true, 'admin' => true);
        }
        $erreurs = self::erreurs($identifiant, 'operateur@example.org', $mot_de_passe);
        if ($erreurs) {
            throw new RuntimeException(implode(' ; ', $erreurs));
        }
        $compte = "username = '" . $cnx->real_escape_string($identifiant) . "'";
        $id = self::requete($cnx, "SELECT id FROM users WHERE $compte")->fetch_row()[0];
        self::enregistrer_mot_de_passe($cnx, $id, $mot_de_passe, $sel);
        self::requete($cnx, "UPDATE users SET banned = 0, ban_reason = NULL WHERE id = " . (int) $id);
        $res = self::requete($cnx, "SELECT COUNT(*) FROM user_roles_per_section r"
            . " JOIN types_roles t ON t.id = r.types_roles_id JOIN users u ON u.id = r.user_id"
            . " WHERE r.revoked_at IS NULL AND t.nom = '" . self::ROLE_CLUB_ADMIN . "'"
            . " AND u.username = '" . $cnx->real_escape_string($identifiant) . "'");
        $ligne = $res->fetch_row();
        return array('cree' => false, 'admin' => (int) $ligne[0] > 0);
    }

    /**
     * @throws RuntimeException erreur SQL
     */
    public static function compte_existe(mysqli $cnx, $identifiant) {
        $res = self::requete($cnx, "SELECT COUNT(*) FROM users WHERE username = '"
            . $cnx->real_escape_string((string) $identifiant) . "'");
        return (int) $res->fetch_row()[0] > 0;
    }

    /**
     * @throws RuntimeException erreur SQL
     */
    private static function requete(mysqli $cnx, $sql) {
        $res = $cnx->query($sql);
        if ($res === false) {
            throw new RuntimeException('comptes de la base : ' . $cnx->error);
        }
        return $res;
    }
}
