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
 * Base d'un nouveau club (conception multi-clubs §8). GVV ne crée ni ne
 * supprime les bases : l'opérateur les crée avec les outils de son serveur
 * (panneau d'hébergement, ou MySQL / MariaDB à la main) et indique leurs
 * accès à l'ajout du club. Avant tout usage, la base fournie est vérifiée :
 *  - l'accès est complet et la connexion fonctionne ;
 *  - son utilisateur ne voit aucune autre base : une base partagée avec un
 *    autre club, ou un compte trop puissant, romprait l'isolation ;
 *  - elle est vide : le chargement du schéma initial n'écrase rien.
 *
 * Les accès sont un tableau hostname, username, password, database : la
 * forme de la clé « base » d'une déclaration de club.
 *
 * Chargeable avant CodeIgniter : connexion mysqli directe, aucune base de
 * club n'existant dans le contexte plateforme.
 */
class Base_club {

    /** Clés d'un accès à une base */
    const CLES = array('hostname', 'username', 'password', 'database');

    /**
     * Vérifie qu'une base fournie peut recevoir un nouveau club.
     *
     * @throws RuntimeException base refusée, avec la raison
     */
    public static function verifier_nouvelle(array $base) {
        $erreurs = self::erreurs_acces($base);
        if ($erreurs) {
            throw new RuntimeException(implode(' ; ', $erreurs));
        }
        $cnx = self::connecter($base);
        try {
            $bases_visibles = self::colonne($cnx, 'SHOW DATABASES');
            $tables = self::colonne($cnx, 'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = '
                . "'" . $cnx->real_escape_string($base['database']) . "'");
        } finally {
            $cnx->close();
        }
        $erreurs = self::erreurs_base($base, $bases_visibles, count($tables));
        if ($erreurs) {
            throw new RuntimeException(implode(' ; ', $erreurs));
        }
    }

    /**
     * Erreurs d'un accès à une base, avant toute connexion.
     *
     * @return string[]
     */
    public static function erreurs_acces(array $base) {
        $e = array();
        foreach (self::CLES as $cle) {
            if (!isset($base[$cle]) || !is_string($base[$cle]) || ($base[$cle] === '' && $cle !== 'password')) {
                $e[] = "accès à la base incomplet : $cle manquant";
            }
        }
        return $e;
    }

    /**
     * Erreurs d'une base, d'après ce que son utilisateur en voit.
     *
     * @param string[] $bases_visibles bases que l'utilisateur voit
     * @param int $tables nombre de tables et vues de la base
     * @return string[]
     */
    public static function erreurs_base(array $base, array $bases_visibles, $tables) {
        $e = array();
        $autres = array_values(array_diff($bases_visibles, array($base['database'], 'information_schema')));
        if ($autres) {
            $e[] = "l'utilisateur {$base['username']} voit d'autres bases que {$base['database']} ("
                . implode(', ', $autres) . ") : il ne doit avoir de droits que sur la base du club";
        }
        if (!in_array($base['database'], $bases_visibles, true)) {
            $e[] = "l'utilisateur {$base['username']} n'a pas accès à la base {$base['database']}";
        } elseif ($tables > 0) {
            $e[] = "la base {$base['database']} n'est pas vide ($tables tables) : le club doit recevoir une base créée pour lui";
        }
        return $e;
    }

    /**
     * @throws RuntimeException connexion impossible (message sans secret)
     */
    private static function connecter(array $base) {
        mysqli_report(MYSQLI_REPORT_OFF);
        $cnx = mysqli_init();
        if (!@$cnx->real_connect($base['hostname'], $base['username'], $base['password'])) {
            throw new RuntimeException("connexion impossible au serveur {$base['hostname']} avec l'utilisateur "
                . "{$base['username']} : " . mysqli_connect_error());
        }
        $cnx->set_charset('utf8mb4');
        return $cnx;
    }

    /**
     * Connexion à la base d'un club en service, d'après sa déclaration.
     *
     * @throws RuntimeException accès incomplet ou connexion impossible
     *         (message sans secret)
     */
    public static function connecter_club(array $base) {
        $erreurs = self::erreurs_acces($base);
        if ($erreurs) {
            throw new RuntimeException(implode(' ; ', $erreurs));
        }
        $cnx = self::connecter($base);
        if (!$cnx->select_db($base['database'])) {
            $erreur = $cnx->error;
            $cnx->close();
            throw new RuntimeException("base {$base['database']} inaccessible : $erreur");
        }
        return $cnx;
    }

    /**
     * Niveau de migration de la base d'un club en service.
     *
     * @return int 0 si la table des migrations est vide
     * @throws RuntimeException base inaccessible ou illisible
     */
    public static function niveau_migration(array $base) {
        $cnx = self::connecter_club($base);
        try {
            $res = $cnx->query('SELECT MAX(version) FROM migrations');
            if ($res === false) {
                throw new RuntimeException("niveau de la base illisible : {$cnx->error}");
            }
            $ligne = $res->fetch_row();
            return $ligne ? (int) $ligne[0] : 0;
        } finally {
            $cnx->close();
        }
    }

    /**
     * Première colonne du résultat d'une requête.
     *
     * @throws RuntimeException erreur SQL
     */
    private static function colonne($cnx, $sql) {
        $res = $cnx->query($sql);
        if ($res === false) {
            throw new RuntimeException("lecture de la base impossible : {$cnx->error}");
        }
        $valeurs = array();
        while ($ligne = $res->fetch_row()) {
            $valeurs[] = $ligne[0];
        }
        $res->free();
        return $valeurs;
    }
}
