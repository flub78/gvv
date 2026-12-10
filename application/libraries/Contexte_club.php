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
 *  - club : club hébergé sur une installation commune (paths.php sans club).
 *
 * Chargeable avant CodeIgniter.
 */
class Contexte_club {

    const INSTANCE = 'instance';
    const CLUB = 'club';

    /** @var Contexte_club|null contexte installé */
    private static $actuel = null;

    private $type;
    private $club;
    private $data_root;
    private $adresse_principale;
    private $base;
    private $cle_session;
    private $statut;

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

    /** Identifiant du club, null en instance historique */
    public function club() {
        return $this->club;
    }

    /** Racine de données, null en instance historique */
    public function data_root() {
        return $this->data_root;
    }

    /** Adresse principale (base_url, avec / final), null en instance */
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
}
