<?php
/**
 * Comptes inactifs : au-delà du délai choisi par l'administrateur, le mot de
 * passe d'un compte ne donne plus accès à GVV. Le compte n'est pas modifié :
 * son titulaire retrouve l'accès en choisissant un nouveau mot de passe.
 *
 * Évalué par DX_Auth à la connexion.
 *
 * Conception : doc/design_notes/securite_mots_de_passe_design.md
 */
class Comptes_inactifs {

    /** Paramètre de la table configuration, vide ou absent : règle inactive */
    const CLE = 'password_inactivity_months';

    /** Un délai plus court serait sans doute une erreur de saisie */
    const MOIS_MIN = 3;
    const MOIS_MAX = 120;
    const MOIS_PROPOSE = 24;

    const JAMAIS = "'0000-00-00 00:00:00'";

    /** Dernière activité connue du compte u */
    const ACTIVITE = 'GREATEST(u.last_login, u.created,'
        . ' COALESCE(u.password_changed_at, ' . self::JAMAIS . '))';

    private $db;

    function __construct() {
        $this->db = get_instance()->db;
    }

    static function delai_valide($mois) {
        return ctype_digit((string) $mois)
            && $mois >= self::MOIS_MIN && $mois <= self::MOIS_MAX;
    }

    /** @return int|null délai en mois, null si la règle n'est pas active */
    function delai() {
        $query = $this->db->query('SELECT valeur FROM configuration'
            . ' WHERE cle = ? ORDER BY id LIMIT 1', array(self::CLE));
        $mois = ($query && $query->num_rows() > 0) ? $query->row()->valeur : '';
        return self::delai_valide($mois) ? (int) $mois : NULL;
    }

    /**
     * Active la règle, change son délai, ou l'arrête.
     *
     * @param int|null $mois null pour l'arrêter ; la ligne reste, avec
     *        l'auteur et la date de l'arrêt
     */
    function definir($mois, $auteur) {
        $valeur = ($mois === NULL) ? '' : (string) (int) $mois;
        $maintenant = date('Y-m-d H:i:s');
        $existe = $this->db->query('SELECT id FROM configuration WHERE cle = ?',
            array(self::CLE))->num_rows() > 0;
        return (bool) ($existe
            ? $this->db->query('UPDATE configuration SET valeur = ?,'
                . ' updated_at = ?, updated_by = ? WHERE cle = ?',
                array($valeur, $maintenant, $auteur, self::CLE))
            : $this->db->query('INSERT INTO configuration (cle, valeur,'
                . ' categorie, description, created_at, created_by,'
                . ' updated_at, updated_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                array(self::CLE, $valeur, 'securite',
                    'Mois sans connexion avant invalidation du mot de passe',
                    $maintenant, $auteur, $maintenant, $auteur)));
    }

    /** Le mot de passe de ce compte est-il invalidé par la règle ? */
    function est_inactif($user_id) {
        $mois = $this->delai();
        if ($mois === NULL) {
            return FALSE;
        }
        return $this->db->query('SELECT 1 FROM users u WHERE u.id = ? AND '
            . $this->critere($mois), array((int) $user_id))->num_rows() > 0;
    }

    /**
     * Comptes inactifs depuis ce délai, sauf les comptes exclus.
     *
     * @return array[] id, username, nom, activite, jamais (jamais connecté),
     *         email (compte) et memail (fiche de membre), les plus anciens
     *         d'abord
     */
    function comptes($mois) {
        return $this->db->query('SELECT u.id, u.username,'
            . " TRIM(CONCAT(COALESCE(m.mprenom, ''), ' ',"
            . " COALESCE(m.mnom, ''))) AS nom, " . self::ACTIVITE
            . ' AS activite, u.last_login = ' . self::JAMAIS . ' AS jamais,'
            . ' u.email, m.memail'
            . ' FROM users u LEFT JOIN membres m ON m.mlogin = u.username'
            . ' WHERE u.banned = 0 AND ' . $this->critere($mois)
            . ' ORDER BY activite, u.username')->result_array();
    }

    /** Un compte sans aucune date connue n'est pas considéré inactif */
    private function critere($mois) {
        return self::ACTIVITE . ' > ' . self::JAMAIS . ' AND ' . self::ACTIVITE
            . ' < NOW() - INTERVAL ' . (int) $mois . ' MONTH';
    }
}
