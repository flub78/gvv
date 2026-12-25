<?php
/**
 * Renouvellement des mots de passe : dit si un utilisateur doit changer le
 * sien et pour quel motif, et gère les demandes et les règles périodiques de
 * l'administrateur.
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

    /** Bornes d'une périodicité, en mois */
    const PERIODE_MIN = 1;
    const PERIODE_MAX = 60;

    const EN_ATTENTE = 'completed_at IS NULL AND cancelled_at IS NULL';

    /** Nom complet du membre m, vide si le compte n'en a pas */
    const NOM = " TRIM(CONCAT(COALESCE(m.mprenom, ''), ' ',"
        . " COALESCE(m.mnom, ''))) AS nom,";

    private $db;

    /** @var string[]|null mémo de tables() */
    private $tables = NULL;

    function __construct() {
        $this->db = get_instance()->db;
    }

    /** Demandes et règles sont-elles en base (migrations 199 et 200) ? */
    function disponible() {
        return count($this->tables()) === 2;
    }

    /** @return string[] tables présentes ; une base restaurée peut être ancienne */
    private function tables() {
        if ($this->tables === NULL) {
            $query = $this->db->query("SHOW TABLES LIKE 'password\\_r%'");
            $this->tables = $query ? array_intersect(
                array('password_renewals', 'password_rules'),
                array_map('current', $query->result_array())) : array();
        }
        return $this->tables;
    }

    /**
     * Ce que DX_Auth contrôle à chaque requête d'un utilisateur connecté.
     *
     * @return object|null voir suivi() ; null si le compte n'existe plus
     */
    function etat($user_id) {
        $query = $this->db->query($this->sql_etat()
            . ' WHERE u.id = ? ORDER BY demande DESC LIMIT 1',
            array((int) $user_id));
        return ($query && $query->num_rows() > 0) ? $query->row() : NULL;
    }

    /**
     * Ce qui est exigé de chaque compte.
     *
     * @return object[] par identifiant de compte :
     *         password_changed_at, age (mois) ;
     *         demande, motif, demande_le, demande_par (demande en attente) ;
     *         periode (mois, la plus courte), motif_periode, periode_role
     *         (nom du rôle visé), echeance (null si la date du mot de passe
     *         est inconnue), echu
     */
    function suivi() {
        $suivi = array();
        foreach ($this->db->query($this->sql_etat())->result() as $etat) {
            $suivi[$etat->id] = $etat;
        }
        return $suivi;
    }

    private function sql_etat() {
        $colonnes = 'u.id, u.password_changed_at,'
            . ' TIMESTAMPDIFF(MONTH, u.password_changed_at, NOW()) AS age';
        $jointures = '';
        if (in_array('password_renewals', $this->tables())) {
            $colonnes .= ', r.id AS demande, r.reason AS motif,'
                . ' r.created_at AS demande_le, r.created_by AS demande_par';
            $jointures .= ' LEFT JOIN password_renewals r'
                . ' ON r.user_id = u.id AND ' . self::EN_ATTENTE;
        } else {
            $colonnes .= ', NULL AS demande, NULL AS motif,'
                . ' NULL AS demande_le, NULL AS demande_par';
        }
        if (in_array('password_rules', $this->tables())) {
            $colonnes .= ', p.months AS periode, p.reason AS motif_periode,'
                . ' pt.nom AS periode_role,'
                . ' u.password_changed_at + INTERVAL p.months MONTH AS echeance,'
                . ' (p.id IS NOT NULL AND (u.password_changed_at IS NULL'
                . ' OR u.password_changed_at + INTERVAL p.months MONTH <= NOW()))'
                . ' AS echu';
            $jointures .= ' LEFT JOIN password_rules p ON p.id = ('
                . 'SELECT q.id FROM password_rules q WHERE q.ended_at IS NULL'
                . ' AND (q.user_id = u.id OR q.types_roles_id IN ('
                . 'SELECT t.types_roles_id FROM user_roles_per_section t'
                . ' WHERE t.user_id = u.id AND t.revoked_at IS NULL))'
                . ' ORDER BY q.months, q.id LIMIT 1)'
                . ' LEFT JOIN types_roles pt ON pt.id = p.types_roles_id';
        } else {
            $colonnes .= ', NULL AS periode, NULL AS motif_periode,'
                . ' NULL AS periode_role, NULL AS echeance, 0 AS echu';
        }
        return "SELECT $colonnes FROM users u$jointures";
    }

    /**
     * Comptes visés par une sélection : ceux choisis, les titulaires actuels
     * des rôles, dans toute section, et si demandé ceux dont le mot de passe
     * est à l'ancien format. Les comptes exclus sont ignorés.
     *
     * @param int[] $utilisateurs
     * @param int[] $roles identifiants de types_roles
     * @param int $mois périodicité envisagée, pour calculer l'échéance
     * @return array[] id, username, email, nom, en_attente, echeance (null si
     *         la date du mot de passe est inconnue), echu ; triés par
     *         identifiant
     */
    function comptes(array $utilisateurs, array $roles, $ancien_format = FALSE, $mois = 0) {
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
        return $criteres ? $this->lire('(' . implode(' OR ', $criteres) . ')', $mois)
            : array();
    }

    /** Tous les comptes que l'on peut viser */
    function tous_les_comptes() {
        return $this->lire('1 = 1');
    }

    private function lire($critere, $mois = 0) {
        $echeance = 'u.password_changed_at + INTERVAL ' . (int) $mois . ' MONTH';
        return $this->db->query('SELECT u.id, u.username, u.email,'
            . self::NOM
            . ' EXISTS (SELECT 1 FROM password_renewals r'
            . ' WHERE r.user_id = u.id AND ' . self::EN_ATTENTE
            . ") AS en_attente, $echeance AS echeance,"
            . " COALESCE($echeance <= NOW(), 1) AS echu"
            . ' FROM users u LEFT JOIN membres m ON m.mlogin = u.username'
            . ' WHERE u.banned = 0 AND ' . $critere
            . ' ORDER BY u.username')->result_array();
    }

    /** @param array $role nom et translation_key, voir roles() */
    static function nom_role(array $role) {
        return ($role['translation_key']
            ? get_instance()->lang->line($role['translation_key']) : '')
            ?: $role['nom'];
    }

    /** @param array $regle voir regles() */
    static function nom_cible(array $regle) {
        $lang = get_instance()->lang;
        if ($regle['user_id']) {
            return $lang->line('rmdp_utilisateur') . ' : ' . $regle['username']
                . ($regle['nom'] !== '' ? ' (' . $regle['nom'] . ')' : '');
        }
        return $lang->line('rmdp_role') . ' : ' . self::nom_role(array(
            'nom' => $regle['role'],
            'translation_key' => $regle['translation_key']));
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

    /**
     * Impose une périodicité à chaque utilisateur et à chaque rôle. Celle
     * qu'il avait déjà est terminée et remplacée.
     *
     * @param int[] $utilisateurs
     * @param int[] $roles
     * @param int $modifiee règle que celles-ci remplacent, même si elle visait
     *        une autre cible ; 0 si aucune
     * @return bool FALSE si rien n'a été enregistré
     */
    function imposer(array $utilisateurs, array $roles, $mois, $motif, $auteur, $modifiee = 0) {
        $motif = ((string) $motif === '') ? NULL : (string) $motif;
        $lignes = array();
        foreach (array('user_id' => $utilisateurs, 'types_roles_id' => $roles) as $colonne => $ids) {
            foreach ($ids as $id) {
                $lignes[] = array(
                    'user_id' => $colonne === 'user_id' ? (int) $id : NULL,
                    'types_roles_id' => $colonne === 'user_id' ? NULL : (int) $id,
                    'months' => (int) $mois, 'reason' => $motif,
                    'created_by' => $auteur, 'updated_by' => $auteur);
            }
        }
        if (!$lignes) {
            return FALSE;
        }
        $this->db->trans_start();
        $this->terminer_regles('id', $modifiee ? array($modifiee) : array(), $auteur);
        $this->terminer_regles('user_id', $utilisateurs, $auteur);
        $this->terminer_regles('types_roles_id', $roles, $auteur);
        $this->db->insert_batch('password_rules', $lignes);
        $this->db->trans_complete();
        return $this->db->trans_status() !== FALSE;
    }

    /**
     * Règles périodiques en vigueur.
     *
     * @return array[] id, user_id, types_roles_id, months, reason,
     *         created_at, created_by, username, banned, nom du membre, role et
     *         translation_key du rôle
     */
    function regles() {
        return $this->db->query('SELECT p.id, p.user_id, p.types_roles_id,'
            . ' p.months, p.reason, p.created_at, p.created_by, u.username,'
            . ' u.banned,' . self::NOM . ' t.nom AS role, t.translation_key'
            . ' FROM password_rules p LEFT JOIN users u ON u.id = p.user_id'
            . ' LEFT JOIN membres m ON m.mlogin = u.username'
            . ' LEFT JOIN types_roles t ON t.id = p.types_roles_id'
            . ' WHERE p.ended_at IS NULL'
            . ' ORDER BY p.types_roles_id IS NULL, t.display_order,'
            . ' u.username')->result_array();
    }

    /**
     * Arrête des règles périodiques encore en vigueur.
     *
     * @param int[] $ids
     * @return int nombre de règles arrêtées
     */
    function arreter(array $ids, $auteur) {
        return $this->terminer_regles('id', $ids, $auteur);
    }

    /** @return int[] comptes qui ont ce rôle dans une section au moins */
    function titulaires($role_id) {
        return array_map('intval', array_column($this->db->query(
            'SELECT DISTINCT user_id FROM user_roles_per_section'
            . ' WHERE revoked_at IS NULL AND types_roles_id = ?',
            array((int) $role_id))->result_array(), 'user_id'));
    }

    /** L'utilisateur a choisi un nouveau mot de passe : plus rien n'est dû */
    function satisfaire($user_id) {
        if (!in_array('password_renewals', $this->tables())) {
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
     * @param int $mois périodicité imposée, 0 pour une demande unique
     * @return array envoyes (nombre) et echecs (identifiants)
     */
    function prevenir(array $comptes, $motif, array $textes, $mois = 0) {
        list($expediteur, $club) = $this->expediteur();
        $sujet = sprintf($textes['rmdp_mail_sujet'], $club);
        $corps = ($mois ? sprintf($textes['rmdp_mail_regle'], $club, $mois)
            : sprintf($textes['rmdp_mail_corps'], $club))
            . ((string) $motif === '' ? ''
                : sprintf($textes['rmdp_mail_motif'], $motif))
            . $textes[$mois ? 'rmdp_mail_regle_fin' : 'rmdp_mail_fin'];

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

    private function terminer_regles($colonne, array $ids, $auteur) {
        if (!$ids) {
            return 0;
        }
        $this->db->query('UPDATE password_rules SET ended_at = NOW(),'
            . ' ended_by = ?, updated_by = ? WHERE ' . $colonne
            . ' IN (' . $this->liste($ids) . ') AND ended_at IS NULL',
            array($auteur, $auteur));
        return max(0, $this->db->affected_rows());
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
