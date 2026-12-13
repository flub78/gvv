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
 * Contexte de club : ce qui définit le club servi par une requête ou une
 * commande (conception multi-clubs §2, §4).
 *
 * Construit une seule fois, avant CodeIgniter, par Resolveur_club ; immuable
 * ensuite. Seule source de l'identifiant du club, de son adresse principale,
 * de l'accès à sa base, de sa clé de session et de son répertoire de
 * configuration.
 *
 * Types :
 *  - instance : une installation, un club (sans paths.php, ou paths.php avec
 *    un club). Les valeurs propres au club restent dans application/config/ ;
 *    les accesseurs correspondants renvoient null ;
 *  - club : club hébergé sur une installation commune (paths.php sans club) ;
 *  - plateforme : console de l'opérateur et commandes de la plateforme, sur
 *    une installation commune. Ce n'est pas un club : ni base, ni session de
 *    club, ni configuration de club (conception §7).
 *
 * Chargeable avant CodeIgniter.
 */
require_once __DIR__ . '/Gvv_storage.php';

class Contexte_club {

    const INSTANCE = 'instance';
    const CLUB = 'club';
    const PLATEFORME = 'plateforme';

    /**
     * Réglages propres au club, par fichier de configuration : en hébergement
     * commun, jamais lus dans le fichier commun, qui les donnerait à tous les
     * clubs (conception §5, EF15).
     */
    const REGLAGES_PROPRES_AU_CLUB = array(
        'email'   => array('smtp_user', 'smtp_pass'),
        'program' => array('brevo_sms_api_key', 'brevo_sms_sender',
            // Chaque club décide de coupler son agenda à Google et a ses propres
            // secrets de déclenchement des tâches planifiées
            'agenda_google_client_id', 'agenda_google_client_secret', 'agenda_google_sync_secret',
            'reservation_scheduler_secret', 'alarm_scheduler_secret'),
        'google'  => array('client_id', 'client_secret', 'api_key', 'token'),
    );

    /** @var Contexte_club|null contexte installé */
    private static $actuel = null;

    private $type;
    private $club;
    private $data_root;
    private $adresse_principale;
    private $base;
    private $cle_session;
    private $statut;
    private $plateforme;

    /**
     * Contexte d'une instance indépendante.
     *
     * @param array|null $pointeur contenu de paths.php (data_root + club), null en mode historique
     * @return Contexte_club
     */
    public static function pour_instance($pointeur) {
        $c = new self();
        $c->type = self::INSTANCE;
        $c->club = $pointeur === null ? null : $pointeur['club'];
        $c->data_root = $pointeur === null ? null : rtrim($pointeur['data_root'], '/');
        $c->statut = 'actif';
        return $c;
    }

    /**
     * Contexte d'un club hébergé.
     *
     * @param string $data_root racine de données de la plateforme
     * @param string $club identifiant validé
     * @param array $declaration contenu validé de clubs/<club>/club_plateforme.php
     * @return Contexte_club
     */
    public static function pour_club($data_root, $club, array $declaration) {
        $c = new self();
        $c->type = self::CLUB;
        $c->club = $club;
        $c->data_root = rtrim($data_root, '/');
        $c->adresse_principale = $declaration['adresse_principale'];
        $c->base = $declaration['base'];
        $c->cle_session = $declaration['cle_session'];
        $c->statut = $declaration['statut'];
        return $c;
    }

    /**
     * Contexte de la plateforme.
     *
     * @param string $data_root racine de données de la plateforme
     * @param array $plateforme contenu validé de plateforme/plateforme.php
     * @return Contexte_club
     */
    public static function pour_plateforme($data_root, array $plateforme) {
        $c = new self();
        $c->type = self::PLATEFORME;
        $c->data_root = rtrim($data_root, '/');
        $c->adresse_principale = $plateforme['adresse_console'];
        $c->statut = 'actif';
        $c->plateforme = $plateforme;
        return $c;
    }

    private function __construct() {
    }

    /**
     * Installe le contexte de la requête ou de la commande. Une seule fois.
     *
     * @throws LogicException si un autre contexte est déjà installé
     */
    public static function installer(Contexte_club $contexte) {
        if (self::$actuel !== null && self::$actuel !== $contexte) {
            throw new LogicException('Contexte_club: le contexte est déjà installé');
        }
        self::$actuel = $contexte;
    }

    /**
     * Contexte installé. Hors du point d'entrée (tests, scripts de bin/),
     * il est résolu à la première demande, comme une commande.
     *
     * @return Contexte_club
     * @throws RuntimeException si le club ne peut pas être déterminé
     */
    public static function actuel() {
        if (self::$actuel === null) {
            require_once __DIR__ . '/Resolveur_club.php';
            $resultat = Resolveur_club::resoudre_commande(getenv('GVV_TENANT'));
            if ($resultat['statut'] !== Resolveur_club::OK) {
                throw new RuntimeException($resultat['message']);
            }
            self::$actuel = $resultat['contexte'];
        }
        return self::$actuel;
    }

    /**
     * Oublie le contexte installé (tests seulement).
     */
    public static function reinitialiser() {
        self::$actuel = null;
    }

    public function type() {
        return $this->type;
    }

    /** Vrai pour un club hébergé sur une installation commune */
    public function est_heberge() {
        return $this->type === self::CLUB;
    }

    /** Vrai pour la console et les commandes de la plateforme */
    public function est_plateforme() {
        return $this->type === self::PLATEFORME;
    }

    /**
     * Réglages de la plateforme (adresse_console, mot_de_passe), null hors
     * du contexte plateforme.
     */
    public function plateforme() {
        return $this->plateforme;
    }

    /** Identifiant du club, null en instance historique et pour la plateforme */
    public function club() {
        return $this->club;
    }

    /** Racine de données, null en instance historique */
    public function data_root() {
        return $this->data_root;
    }

    /** Adresse principale (base_url, avec / final) : celle du club, ou de la console ; null en instance */
    public function adresse_principale() {
        return $this->adresse_principale;
    }

    /** Accès à la base (hostname, username, password, database), null en instance */
    public function base() {
        return $this->base;
    }

    /** Clé de session du club, null en instance */
    public function cle_session() {
        return $this->cle_session;
    }

    /** actif ou desactive */
    public function statut() {
        return $this->statut;
    }

    /**
     * Répertoire du club qui contient config/ : il passe avant application/
     * pour les fichiers de configuration propres au club. Null en instance.
     *
     * @return string|null avec / final
     */
    public function repertoire_club() {
        if (!$this->est_heberge()) {
            return null;
        }
        return $this->data_root . '/clubs/' . $this->club . '/';
    }

    /**
     * Fichiers à lire, dans l'ordre, pour un fichier de configuration : le
     * fichier commun s'il existe, puis, en hébergement commun, celui du club,
     * qui en complète et en remplace les valeurs clé par clé.
     *
     * @param string $nom nom du fichier, sans .php
     * @return string[] fichiers existants
     */
    public function fichiers_configuration($nom) {
        $fichiers = array();
        foreach (array(self::fichier_configuration_commun($nom), $this->fichier_du_club($nom)) as $f) {
            if ($f !== null && is_file($f)) {
                $fichiers[] = $f;
            }
        }
        return $fichiers;
    }

    /**
     * Fichier de configuration où écrire : en hébergement commun, celui du
     * club (son répertoire est créé s'il manque) ; en instance, le fichier de
     * application/config/.
     *
     * @param string $nom nom du fichier, sans .php
     * @return string
     */
    public function fichier_configuration_a_ecrire($nom) {
        if (!$this->est_heberge()) {
            return self::fichier_configuration_commun($nom);
        }
        return Gvv_storage::chemin('config', self::valider_nom($nom) . '.php');
    }

    /**
     * Réglages d'un fichier de configuration que le fichier commun ne donne
     * pas au club : ceux de REGLAGES_PROPRES_AU_CLUB en hébergement commun,
     * aucun en instance.
     *
     * @return string[]
     */
    public function reglages_propres_au_club($nom) {
        if (!$this->est_heberge() || !isset(self::REGLAGES_PROPRES_AU_CLUB[$nom])) {
            return array();
        }
        return self::REGLAGES_PROPRES_AU_CLUB[$nom];
    }

    /**
     * Fichier d'une clé propre au club (Secret_box, clé HelloAsso) : en
     * hébergement commun, toujours celui du club, jamais le fichier commun,
     * qui donnerait la même clé à tous les clubs.
     *
     * @param string $nom nom du fichier, sans .php
     * @return string
     */
    public function fichier_cle($nom) {
        return $this->fichier_configuration_a_ecrire($nom);
    }

    /**
     * Réglages à ignorer dans un fichier de configuration lu : en hébergement
     * commun, les réglages propres au club quand ce fichier est le fichier
     * commun, qui les donnerait à tous les clubs ; aucun sinon. Seule règle
     * appliquée par chaque lecteur de configuration (conception §5, EF15).
     *
     * @param string $nom nom du fichier, sans .php
     * @param string $fichier chemin du fichier lu
     * @return string[]
     */
    public function reglages_ignores($nom, $fichier) {
        $cles = $this->reglages_propres_au_club($nom);
        if (!$cles) {
            return array();
        }
        $commun = realpath(self::fichier_configuration_commun($nom));
        return ($commun !== false && realpath($fichier) === $commun) ? $cles : array();
    }

    private function fichier_du_club($nom) {
        if (!$this->est_heberge()) {
            return null;
        }
        return $this->repertoire_club() . 'config/' . self::valider_nom($nom) . '.php';
    }

    /**
     * Fichier commun à tous les clubs : application/config/<nom>.php.
     *
     * @param string $nom nom du fichier, sans .php
     * @return string
     */
    public static function fichier_configuration_commun($nom) {
        return Gvv_storage::racine_code() . '/application/config/' . self::valider_nom($nom) . '.php';
    }

    private static function valider_nom($nom) {
        if (!is_string($nom) || !preg_match('/^[a-z0-9_]+$/', $nom)) {
            throw new InvalidArgumentException('Contexte_club: nom de fichier de configuration invalide');
        }
        return $nom;
    }
}
