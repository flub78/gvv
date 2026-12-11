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
 * Fichiers de la plateforme en hébergement commun (conception multi-clubs §3) :
 *  - <data_root>/clubs/<club>/club_plateforme.php : déclaration du club
 *    (adresses, statut, accès à la base, clé de session), écrite par
 *    l'opérateur, jamais par le club ;
 *  - <data_root>/plateforme/adresses.php : index adresse → club, régénéré à
 *    partir des déclarations, lu par include à chaque requête ;
 *  - <data_root>/plateforme/plateforme.php : réglages de la plateforme
 *    (adresse de la console, empreinte du mot de passe de l'opérateur,
 *    provisionneur), lus quand une adresse n'est celle d'aucun club et par
 *    les commandes de la plateforme.
 *
 * Chargeable avant CodeIgniter. Voir club_plateforme.example.php.
 */
require_once __DIR__ . '/Gvv_storage.php';

class Plateforme_clubs {

    const STATUTS = array('actif', 'desactive');

    /** Longueur minimale de la clé de session d'un club */
    const CLE_SESSION_MIN = 32;

    /**
     * Identifiants interdits aux clubs : « plateforme » désigne la console et
     * ses commandes (php index.php plateforme …).
     */
    const CLUBS_RESERVES = array('plateforme');

    /** Provisionneurs connus (conception §8) */
    const PROVISIONNEURS = array('mysql', 'manuel');

    /**
     * Vrai si un identifiant peut désigner un club : format de Gvv_storage,
     * hors des identifiants réservés.
     */
    public static function identifiant_valide($club) {
        return is_string($club) && preg_match(Gvv_storage::CLUB_PATTERN, $club)
            && !in_array($club, self::CLUBS_RESERVES, true);
    }

    /**
     * Forme normalisée d'une adresse (nom d'hôte, port s'il n'est pas le port
     * par défaut), ou null si elle n'a pas la forme d'un nom d'hôte.
     *
     * @param mixed $hote valeur de l'en-tête Host ou d'une déclaration
     * @return string|null
     */
    public static function normaliser_hote($hote) {
        if (!is_string($hote)) {
            return null;
        }
        $hote = strtolower(trim($hote));
        if (!preg_match('/^([a-z0-9](?:[a-z0-9-]{0,62})(?:\.[a-z0-9](?:[a-z0-9-]{0,62}))*)\.?(?::([0-9]{1,5}))?$/', $hote, $m)) {
            return null;
        }
        $nom = $m[1];
        $port = isset($m[2]) ? $m[2] : '';
        if ($port === '' || $port === '80' || $port === '443') {
            return $nom;
        }
        return $nom . ':' . $port;
    }

    /**
     * Fichier de déclaration d'un club.
     */
    public static function fichier_declaration($data_root, $club) {
        return rtrim($data_root, '/') . '/clubs/' . $club . '/club_plateforme.php';
    }

    /**
     * Fichier de l'index des adresses.
     */
    public static function fichier_index($data_root) {
        return rtrim($data_root, '/') . '/plateforme/adresses.php';
    }

    /**
     * Vrai si un club est déclaré sur la plateforme.
     */
    public static function club_declare($data_root, $club) {
        return self::identifiant_valide($club)
            && is_file(self::fichier_declaration($data_root, $club));
    }

    /**
     * Lit et valide la déclaration d'un club.
     *
     * @return array statut, adresse_principale, adresses (normalisées, principale
     *         comprise), base, cle_session
     * @throws RuntimeException déclaration absente ou invalide
     */
    public static function lire_declaration($data_root, $club) {
        if (!self::identifiant_valide($club)) {
            throw new RuntimeException('identifiant de club invalide ou réservé');
        }
        $fichier = self::fichier_declaration($data_root, $club);
        if (!is_file($fichier)) {
            throw new RuntimeException("club $club non déclaré ($fichier absent)");
        }
        $d = include $fichier;
        if (!is_array($d)) {
            throw new RuntimeException("$fichier doit renvoyer un tableau");
        }
        try {
            return self::normaliser_declaration($d);
        } catch (RuntimeException $e) {
            throw new RuntimeException("$fichier : " . $e->getMessage());
        }
    }

    /**
     * Valide une déclaration et en donne la forme normalisée.
     *
     * @return array statut, adresse_principale, adresses (normalisées, principale
     *         comprise), base, cle_session
     * @throws RuntimeException déclaration invalide
     */
    public static function normaliser_declaration(array $d) {
        $erreurs = self::erreurs_declaration($d);
        if ($erreurs) {
            throw new RuntimeException(implode(' ; ', $erreurs));
        }
        $principale = self::hote_de_l_adresse($d['adresse_principale']);
        $adresses = array($principale);
        foreach (isset($d['adresses_secondaires']) ? $d['adresses_secondaires'] : array() as $a) {
            $n = self::normaliser_hote($a);
            if (!in_array($n, $adresses, true)) {
                $adresses[] = $n;
            }
        }
        return array(
            'statut' => $d['statut'],
            'adresse_principale' => $d['adresse_principale'],
            'adresses' => $adresses,
            'base' => array(
                'hostname' => $d['base']['hostname'],
                'username' => $d['base']['username'],
                'password' => $d['base']['password'],
                'database' => $d['base']['database'],
            ),
            'cle_session' => $d['cle_session'],
        );
    }

    /**
     * Nom d'hôte normalisé de l'adresse principale (URL complète).
     *
     * @return string|null
     */
    public static function hote_de_l_adresse($url) {
        $p = is_string($url) ? parse_url($url) : false;
        if (!$p || empty($p['host'])) {
            return null;
        }
        return self::normaliser_hote($p['host'] . (isset($p['port']) ? ':' . $p['port'] : ''));
    }

    /**
     * Erreurs d'une déclaration de club (liste vide si elle est valide).
     *
     * @return string[]
     */
    public static function erreurs_declaration(array $d) {
        $e = array();
        if (!isset($d['statut']) || !in_array($d['statut'], self::STATUTS, true)) {
            $e[] = 'statut doit valoir ' . implode(' ou ', self::STATUTS);
        }
        if (!self::adresse_complete_valide(isset($d['adresse_principale']) ? $d['adresse_principale'] : null)) {
            $e[] = 'adresse_principale doit être une adresse http(s) complète terminée par /';
        }
        if (isset($d['adresses_secondaires'])) {
            if (!is_array($d['adresses_secondaires'])) {
                $e[] = 'adresses_secondaires doit être une liste de noms d\'hôte';
            } else {
                foreach ($d['adresses_secondaires'] as $a) {
                    if (self::normaliser_hote($a) === null) {
                        $e[] = 'adresse secondaire invalide : ' . (is_string($a) ? $a : gettype($a));
                    }
                }
            }
        }
        if (!isset($d['base']) || !is_array($d['base'])) {
            $e[] = 'base doit donner hostname, username, password et database';
        } else {
            foreach (array('hostname', 'username', 'password', 'database') as $cle) {
                if (!isset($d['base'][$cle]) || !is_string($d['base'][$cle])
                    || ($cle !== 'password' && $d['base'][$cle] === '')) {
                    $e[] = "base.$cle manquant";
                }
            }
        }
        if (!isset($d['cle_session']) || !is_string($d['cle_session'])
            || strlen($d['cle_session']) < self::CLE_SESSION_MIN) {
            $e[] = 'cle_session doit compter au moins ' . self::CLE_SESSION_MIN . ' caractères';
        }
        return $e;
    }

    /**
     * Fichier des réglages de la plateforme.
     */
    public static function fichier_plateforme($data_root) {
        return rtrim($data_root, '/') . '/plateforme/plateforme.php';
    }

    /**
     * Lit et valide les réglages de la plateforme.
     *
     * @return array|null adresse_console, mot_de_passe (empreinte, '' si non
     *         défini), provisionneur (tableau, vide si non défini) ; null si
     *         le fichier est absent : pas de console sur cette installation
     * @throws RuntimeException fichier invalide
     */
    public static function lire_plateforme($data_root) {
        $fichier = self::fichier_plateforme($data_root);
        if (!is_file($fichier)) {
            return null;
        }
        $p = include $fichier;
        if (!is_array($p)) {
            throw new RuntimeException("$fichier doit renvoyer un tableau");
        }
        $erreurs = self::erreurs_plateforme($p);
        if ($erreurs) {
            throw new RuntimeException("$fichier : " . implode(' ; ', $erreurs));
        }
        return array(
            'adresse_console' => $p['adresse_console'],
            'mot_de_passe' => isset($p['mot_de_passe']) ? $p['mot_de_passe'] : '',
            'provisionneur' => isset($p['provisionneur']) ? $p['provisionneur'] : array(),
        );
    }

    /**
     * Modifie des réglages de la plateforme : le fichier est relu, les
     * changements appliqués, le résultat validé puis écrit de façon atomique.
     * Les commentaires du fichier ne sont pas conservés.
     *
     * @param array $changements clé => nouvelle valeur
     * @throws RuntimeException fichier absent, résultat invalide, écriture impossible
     */
    public static function modifier_plateforme($data_root, array $changements) {
        $fichier = self::fichier_plateforme($data_root);
        if (!is_file($fichier)) {
            throw new RuntimeException("$fichier absent : créez-le d'après application/config/plateforme.example.php");
        }
        $p = include $fichier;
        if (!is_array($p)) {
            throw new RuntimeException("$fichier doit renvoyer un tableau");
        }
        $p = array_merge($p, $changements);
        $erreurs = self::erreurs_plateforme($p);
        if ($erreurs) {
            throw new RuntimeException("$fichier : " . implode(' ; ', $erreurs));
        }
        self::ecrire_atomique($fichier, "<?php\n// Réglages de la plateforme, réécrits par GVV : modèle commenté dans\n"
            . "// application/config/plateforme.example.php.\n"
            . 'return ' . var_export($p, true) . ";\n");
    }

    /**
     * Remplace un fichier PHP de la plateforme de façon atomique (droits
     * 0640 : il peut contenir des secrets) et vide son OPcache.
     *
     * @throws RuntimeException écriture impossible
     */
    public static function ecrire_atomique($fichier, $contenu) {
        $tmp = $fichier . '.tmp' . getmypid();
        if (@file_put_contents($tmp, $contenu) === false || !@chmod($tmp, 0640) || !@rename($tmp, $fichier)) {
            @unlink($tmp);
            throw new RuntimeException("impossible d'écrire $fichier");
        }
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($fichier, true);
        }
    }

    /**
     * Erreurs des réglages de la plateforme (liste vide s'ils sont valides).
     *
     * @return string[]
     */
    public static function erreurs_plateforme(array $p) {
        $e = array();
        if (!self::adresse_complete_valide(isset($p['adresse_console']) ? $p['adresse_console'] : null)) {
            $e[] = 'adresse_console doit être une adresse http(s) complète terminée par /';
        }
        if (isset($p['mot_de_passe']) && (!is_string($p['mot_de_passe'])
            || ($p['mot_de_passe'] !== '' && password_get_info($p['mot_de_passe'])['algo'] === null))) {
            $e[] = 'mot_de_passe doit être une empreinte produite par php index.php plateforme mot_de_passe';
        }
        if (isset($p['provisionneur'])) {
            if (!is_array($p['provisionneur'])) {
                $e[] = 'provisionneur doit être un tableau';
            } elseif ($p['provisionneur'] && (!isset($p['provisionneur']['type'])
                || !in_array($p['provisionneur']['type'], self::PROVISIONNEURS, true))) {
                $e[] = 'provisionneur.type doit valoir ' . implode(' ou ', self::PROVISIONNEURS);
            }
        }
        return $e;
    }

    /**
     * Vrai pour une adresse http(s) complète, sans requête ni identifiants,
     * terminée par /.
     */
    private static function adresse_complete_valide($url) {
        $p = is_string($url) ? parse_url($url) : false;
        return $p && isset($p['scheme']) && in_array($p['scheme'], array('http', 'https'), true)
            && self::hote_de_l_adresse($url) !== null
            && !isset($p['query']) && !isset($p['fragment']) && !isset($p['user'])
            && substr($url, -1) === '/';
    }

    /**
     * Lit l'index des adresses.
     *
     * @return array adresse normalisée => identifiant du club
     * @throws RuntimeException index absent ou invalide
     */
    public static function lire_index($data_root) {
        $fichier = self::fichier_index($data_root);
        if (!is_file($fichier)) {
            throw new RuntimeException("index des adresses absent ($fichier)");
        }
        $index = include $fichier;
        if (!is_array($index)) {
            throw new RuntimeException("$fichier doit renvoyer un tableau");
        }
        return $index;
    }

    /**
     * Construit l'index à partir des clubs déclarés.
     *
     * @param array $surcharges club => déclaration qui remplace celle du
     *        fichier, ou s'y ajoute : index tel qu'il serait après l'écriture
     * @return array index (adresse => club) et erreurs (liste) ; l'index ne
     *         doit pas être écrit s'il y a des erreurs
     */
    public static function construire_index($data_root, array $surcharges = array()) {
        $index = array();
        $erreurs = array();
        $console = null;
        try {
            $plateforme = self::lire_plateforme($data_root);
            $console = $plateforme === null ? null : self::hote_de_l_adresse($plateforme['adresse_console']);
        } catch (RuntimeException $ex) {
            $erreurs[] = 'plateforme : ' . $ex->getMessage();
        }
        $clubs = array_map(function ($fichier) {
            return basename(dirname($fichier));
        }, glob(rtrim($data_root, '/') . '/clubs/*/club_plateforme.php') ?: array());
        $clubs = array_unique(array_merge($clubs, array_keys($surcharges)));
        sort($clubs);
        foreach ($clubs as $club) {
            try {
                $d = isset($surcharges[$club])
                    ? self::normaliser_declaration($surcharges[$club])
                    : self::lire_declaration($data_root, $club);
            } catch (RuntimeException $ex) {
                $erreurs[] = "$club : " . $ex->getMessage();
                continue;
            }
            foreach ($d['adresses'] as $adresse) {
                if ($adresse === $console) {
                    $erreurs[] = "l'adresse $adresse est celle de la console : le club $club ne peut pas la prendre";
                    continue;
                }
                if (isset($index[$adresse]) && $index[$adresse] !== $club) {
                    $erreurs[] = "l'adresse $adresse est revendiquée par {$index[$adresse]} et par $club";
                    continue;
                }
                $index[$adresse] = $club;
            }
        }
        ksort($index);
        return array('index' => $index, 'erreurs' => $erreurs);
    }

    /**
     * Écrit l'index de façon atomique et vide l'OPcache du fichier.
     *
     * @throws RuntimeException écriture impossible
     */
    public static function ecrire_index($data_root, array $index) {
        $fichier = self::fichier_index($data_root);
        $dir = dirname($fichier);
        if (!is_dir($dir) && !@mkdir($dir, 02770, true) && !is_dir($dir)) {
            throw new RuntimeException("impossible de créer $dir");
        }
        self::ecrire_atomique($fichier, "<?php\n// Index des adresses des clubs. Fichier généré : ne pas modifier.\n"
            . "// Régénéré par les commandes php index.php plateforme club …, ou par\n"
            . "// bin/gvv_index_adresses.php après avoir changé un club_plateforme.php à la main.\n"
            . 'return ' . var_export($index, true) . ";\n");
    }
}
