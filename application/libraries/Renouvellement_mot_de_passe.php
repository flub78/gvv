<?php
/**
 * Renouvellement des mots de passe : dit si un utilisateur doit changer le
 * sien et pour quel motif, et gère les demandes de l'administrateur.
 *
 * Le contrôle à chaque requête est fait par DX_Auth. Une seule demande est en
 * attente par utilisateur : une nouvelle remplace la précédente.
 *
 * Conception : doc/design_notes/securite_mots_de_passe_design.md
 */
class Renouvellement_mot_de_passe {

    /** Longueur maximale du motif d'une demande */
    const MOTIF_MAX = 255;

    /** Destinataires d'un même message, en copie cachée */
    const DESTINATAIRES_PAR_ENVOI = 20;

    const EN_ATTENTE = 'completed_at IS NULL AND cancelled_at IS NULL';

    /** Nom complet du membre m, vide si le compte n'en a pas */
    const NOM = " TRIM(CONCAT(COALESCE(m.mprenom, ''), ' ',"
        . " COALESCE(m.mnom, ''))) AS nom,";

    private $db;

    /** @var bool|null mémo de disponible() */
    private $disponible = NULL;

    function __construct() {
        $this->db = get_instance()->db;
    }

    /** La table des demandes existe-t-elle (migration 199) ? */
    function disponible() {
        if ($this->disponible === NULL) {
            $query = $this->db->query("SHOW TABLES LIKE 'password\\_renewals'");
            $this->disponible = $query && $query->num_rows() > 0;
        }
        return $this->disponible;
    }

    /**
     * Ce que DX_Auth contrôle à chaque requête d'un utilisateur connecté.
     *
     * @return object|null password_changed_at, demande (id de la demande en
     *         attente, ou null) et motif ; null si le compte n'existe plus
     */
    function etat($user_id) {
        $sql = $this->disponible()
            ? 'SELECT u.password_changed_at, r.id AS demande, r.reason AS motif'
                . ' FROM users u LEFT JOIN password_renewals r'
                . ' ON r.user_id = u.id AND ' . self::EN_ATTENTE
                . ' WHERE u.id = ? ORDER BY r.id DESC LIMIT 1'
            : 'SELECT password_changed_at, NULL AS demande, NULL AS motif'
                . ' FROM users WHERE id = ?';
        $query = $this->db->query($sql, array((int) $user_id));
        return ($query && $query->num_rows() > 0) ? $query->row() : NULL;
    }

    /**
     * Comptes visés par une sélection : ceux choisis, les titulaires actuels
     * des rôles, dans toute section, et si demandé ceux dont le mot de passe
     * est à l'ancien format. Les comptes exclus sont ignorés.
     *
     * @param int[] $utilisateurs
     * @param int[] $roles identifiants de types_roles
     * @return array[] id, username, email, nom, en_attente ; triés par
     *         identifiant
     */
    function comptes(array $utilisateurs, array $roles, $ancien_format = FALSE) {
        $criteres = array();
        if ($utilisateurs) {
            $criteres[] = 'u.id IN (' . $this->liste($utilisateurs) . ')';
        }
        if ($roles) {
            $criteres[] = 'EXISTS (SELECT 1 FROM user_roles_per_section t'
                . ' WHERE t.user_id = u.id AND t.revoked_at IS NULL'
                . ' AND t.types_roles_id IN (' . $this->liste($roles) . '))';
        }
        if ($ancien_format) {
            $criteres[] = "u.password NOT LIKE '\$2y\$%'";
        }
        return $criteres ? $this->lire('(' . implode(' OR ', $criteres) . ')')
            : array();
    }

    /** Tous les comptes que l'on peut viser */
    function tous_les_comptes() {
        return $this->lire('1 = 1');
    }

    private function lire($critere) {
        return $this->db->query('SELECT u.id, u.username, u.email,'
            . self::NOM
            . ' EXISTS (SELECT 1 FROM password_renewals r'
            . ' WHERE r.user_id = u.id AND ' . self::EN_ATTENTE
            . ') AS en_attente'
            . ' FROM users u LEFT JOIN membres m ON m.mlogin = u.username'
            . ' WHERE u.banned = 0 AND ' . $critere
            . ' ORDER BY u.username')->result_array();
    }

    /** Rôles et nombre de titulaires que l'on peut viser */
    function roles() {
        return $this->db->query('SELECT t.id, t.nom, t.translation_key,'
            . ' COUNT(DISTINCT u.id) AS titulaires FROM types_roles t'
            . ' LEFT JOIN user_roles_per_section r'
            . ' ON r.types_roles_id = t.id AND r.revoked_at IS NULL'
            . ' LEFT JOIN users u ON u.id = r.user_id AND u.banned = 0'
            . ' GROUP BY t.id, t.nom, t.translation_key, t.display_order'
            . ' ORDER BY t.display_order, t.id')->result_array();
    }

    /**
     * Exige un changement de ces utilisateurs.
     *
     * @param int[] $user_ids
     * @return bool FALSE si rien n'a été enregistré
     */
    function demander(array $user_ids, $motif, $auteur) {
        if (!$user_ids) {
            return FALSE;
        }
        $motif = ((string) $motif === '') ? NULL : (string) $motif;
        $lignes = array();
        foreach ($user_ids as $id) {
            $lignes[] = array('user_id' => (int) $id, 'reason' => $motif,
                'created_by' => $auteur, 'updated_by' => $auteur);
        }
        $this->db->trans_start();
        $this->terminer('user_id', $user_ids, $auteur);
        $this->db->insert_batch('password_renewals', $lignes);
        $this->db->trans_complete();
        return $this->db->trans_status() !== FALSE;
    }

    /**
     * Demandes en attente, la plus récente d'abord.
     *
     * @return array[] id, username, nom, reason, created_at, created_by
     */
    function en_attente() {
        return $this->db->query('SELECT r.id, u.username,'
            . self::NOM
            . ' r.reason, r.created_at, r.created_by'
            . ' FROM password_renewals r JOIN users u ON u.id = r.user_id'
            . ' LEFT JOIN membres m ON m.mlogin = u.username'
            . ' WHERE ' . self::EN_ATTENTE
            . ' ORDER BY r.created_at DESC, u.username')->result_array();
    }

    /**
     * Annule des demandes encore en attente.
     *
     * @param int[] $ids
     * @return int nombre de demandes annulées
     */
    function annuler(array $ids, $auteur) {
        return $ids ? $this->terminer('id', $ids, $auteur) : 0;
    }

    /** L'utilisateur a choisi un nouveau mot de passe : plus rien n'est dû */
    function satisfaire($user_id) {
        if (!$this->disponible()) {
            return;
        }
        $this->db->query('UPDATE password_renewals r JOIN users u'
            . ' ON u.id = r.user_id SET r.completed_at = NOW(),'
            . ' r.updated_by = u.username WHERE r.user_id = ? AND '
            . self::EN_ATTENTE, array((int) $user_id));
    }

    /**
     * Prévient les utilisateurs par e-mail, sans lien. Un message groupé qui
     * n'est pas parti est repris pour chaque adresse non refusée : une seule
     * mauvaise adresse ne prive pas les autres du message.
     *
     * @param array[] $comptes voir comptes()
     * @param array $textes contenu du fichier de langue renouvellement_mdp
     * @return array envoyes (nombre) et echecs (identifiants)
     */
    function prevenir(array $comptes, $motif, array $textes) {
        list($expediteur, $club) = $this->expediteur();
        $sujet = sprintf($textes['rmdp_mail_sujet'], $club);
        $corps = sprintf($textes['rmdp_mail_corps'], $club)
            . ((string) $motif === '' ? ''
                : sprintf($textes['rmdp_mail_motif'], $motif))
            . $textes['rmdp_mail_fin'];

        $valides = $echecs = array();
        foreach ($comptes as $c) {
            if (filter_var($c['email'], FILTER_VALIDATE_EMAIL)) {
                $valides[$c['username']] = $c['email'];
            } else {
                $echecs[] = $c['username'];
            }
        }
        // L'envoi à tout un club peut durer
        set_time_limit(0);
        foreach (array_chunk($valides, self::DESTINATAIRES_PAR_ENVOI, TRUE) as $groupe) {
            list($parti, $refuses) = $this->envoyer($expediteur, $club,
                array_values($groupe), $sujet, $corps);
            foreach ($groupe as $username => $adresse) {
                $prevenu = $parti && !in_array($adresse, $refuses, TRUE);
                if (!$parti && count($groupe) > 1 && !in_array($adresse, $refuses, TRUE)) {
                    list($seul, $refus) = $this->envoyer($expediteur, $club,
                        array($adresse), $sujet, $corps);
                    $prevenu = $seul && !$refus;
                }
                if (!$prevenu) {
                    $echecs[] = $username;
                }
            }
        }
        return array('envoyes' => count($comptes) - count($echecs), 'echecs' => $echecs);
    }

    /** @return array adresse et nom (remplacé dans les tests) */
    protected function expediteur() {
        get_instance()->load->helper('email');
        return default_email_sender();
    }

    /**
     * Envoi effectif, destinataires en copie cachée (remplacé dans les tests)
     *
     * @return array message remis au serveur (bool), adresses refusées
     */
    protected function envoyer($expediteur, $club, array $adresses, $sujet, $corps) {
        $ci = get_instance();
        $ci->load->library('email');
        $destinataires = test_intercept_email(implode(', ', $adresses), $sujet);
        $ci->email->clear();
        $ci->email->set_mailtype('text');
        $ci->email->from($expediteur, $club);
        $ci->email->to($expediteur);
        $ci->email->bcc($destinataires);
        $ci->email->subject($sujet);
        $ci->email->message($corps);
        try {
            $parti = (bool) @$ci->email->send();
            $refuses = $ci->email->destinataires_refuses();
        } catch (TypeError $e) {
            // Serveur injoignable : CI écrit sur une connexion absente
            $parti = FALSE;
            $refuses = $adresses;
        }
        // $destinataires : adresse seule, ou adresse de test qui les remplace
        $refuses = in_array($destinataires, $refuses, TRUE) ? $adresses
            : array_values(array_intersect($adresses, $refuses));
        if (!$parti || $refuses) {
            gvv_error('Renouvellement des mots de passe, e-mail non envoyé : '
                . implode(', ', $refuses ?: $adresses));
        }
        return array($parti, $refuses);
    }

    private function terminer($colonne, array $ids, $auteur) {
        $this->db->query('UPDATE password_renewals SET cancelled_at = NOW(),'
            . ' cancelled_by = ?, updated_by = ? WHERE ' . $colonne
            . ' IN (' . $this->liste($ids) . ') AND ' . self::EN_ATTENTE,
            array($auteur, $auteur));
        return max(0, $this->db->affected_rows());
    }

    private function liste(array $ids) {
        return implode(',', array_map('intval', $ids));
    }
}
