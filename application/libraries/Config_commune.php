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
 * Réglages d'un club restés dans les fichiers de configuration communs
 * (conception multi-clubs §5 et §11).
 *
 * En hébergement commun, les fichiers de application/config/ valent pour
 * tous les clubs. Une installation qui ne servait qu'un club y a laissé son
 * identité, son titre et ses secrets : un club ajouté ensuite en hériterait.
 * Ce contrôle les repère en comparant chaque fichier à son modèle
 * (<fichier>.example.php). Il ne renvoie que des noms de fichiers et de
 * réglages, jamais de valeur.
 *
 * Sont propres à un club :
 *  - tout club.php, qui est l'identité du club ;
 *  - le titre de l'application, la phrase de chiffrement des fichiers,
 *    l'adresse mise en copie des emails et la section générale, qui désigne
 *    une section de la base d'un club ;
 *  - les réglages que GVV ne lit que dans le répertoire du club
 *    (Contexte_club::REGLAGES_PROPRES_AU_CLUB) ;
 *  - les réglages secrets de la page Configuration stockés dans un fichier ;
 *  - les clés de chiffrement d'un club (HelloAsso, agenda Google).
 * Les autres différences avec le modèle sont des choix communs à tous les
 * clubs de l'installation : elles ne sont pas signalées.
 *
 * ranger() corrige : les réglages signalés passent dans le répertoire de
 * configuration du club qui les possède, sans remplacer ce qu'il y a déjà,
 * puis chaque fichier commun redevient son modèle suivi des choix communs ;
 * un fichier de clé commun est mis de côté. Chaque fichier commun modifié est
 * d'abord copié en <fichier>.avant-multiclubs (0640), sans écraser une copie
 * précédente.
 *
 * Les fichiers de configuration sont lus par include : la constante BASEPATH
 * doit être définie, comme sous CodeIgniter.
 */
require_once __DIR__ . '/Contexte_club.php';

class Config_commune {

    /** Fichier entièrement propre au club */
    const FICHIER_IDENTITE = 'club';

    /** Réglages propres au club en plus de ceux de Contexte_club */
    const REGLAGES_IDENTITE = array(
        'program' => array('program_title', 'passphrase', 'copie_a', 'section_general'),
    );

    /** Fichier de clé d'un club sans modèle : sa seule présence suffit */
    const FICHIERS_CLES = array('agenda_google');

    /** Suffixe des copies des fichiers communs modifiés par ranger() */
    const SUFFIXE_COPIE = '.avant-multiclubs';

    /** Fichier de clé d'un club avec modèle, et sa clé */
    const CLE_HELLOASSO = array('helloasso_crypto' => 'helloasso_crypto_key');

    /**
     * @param string $repertoire répertoire de configuration commun
     * @return array nom du fichier (club.php…) => réglages concernés, triés ;
     *         une liste vide pour un fichier de clé ; vide si rien à signaler
     */
    public static function reglages_de_club($repertoire) {
        if (!defined('BASEPATH')) {
            throw new LogicException('Config_commune : BASEPATH doit être définie');
        }
        $repertoire = rtrim($repertoire, '/');
        $trouves = array();
        foreach (self::reglages_a_controler($repertoire) as $nom => $cles) {
            $actuel = self::charger("$repertoire/$nom.php");
            if (!$actuel) {
                continue;
            }
            $modele = self::charger("$repertoire/$nom.example.php") ?: array();
            $retenues = array();
            foreach ($actuel as $cle => $valeur) {
                if ($cles !== null && !in_array($cle, $cles, true)) {
                    continue;
                }
                if (self::vide($valeur)) {
                    continue;
                }
                if (!array_key_exists($cle, $modele) || $modele[$cle] !== $valeur) {
                    $retenues[] = $cle;
                }
            }
            if ($retenues) {
                sort($retenues);
                $trouves["$nom.php"] = $retenues;
            }
        }
        foreach (self::FICHIERS_CLES as $nom) {
            if (file_exists("$repertoire/$nom.php")) {
                $trouves["$nom.php"] = array();
            }
        }
        ksort($trouves);
        return $trouves;
    }

    /**
     * Range dans le répertoire du club les réglages signalés et remet les
     * fichiers communs au modèle, suivi des choix communs.
     *
     * @param string $commun répertoire de configuration commun
     * @param string $club répertoire de configuration du club, créé au besoin
     * @param bool $ecrire false : simulation, rien n'est écrit
     * @return array par fichier : vers_club (réglages recopiés), deja_au_club
     *         (gardés tels qu'ils sont au club), communs (choix communs
     *         gardés), cle (fichier de clé mis de côté) ; noms seulement
     */
    public static function ranger($commun, $club, $ecrire) {
        $commun = rtrim($commun, '/');
        $club = rtrim($club, '/');
        $rapport = array();
        foreach (self::reglages_de_club($commun) as $fichier => $cles) {
            if (!$cles) {
                $rapport[$fichier] = array('cle' => true);
                if ($ecrire) {
                    self::mettre_de_cote("$commun/$fichier");
                }
                continue;
            }
            $nom = basename($fichier, '.php');
            $actuel = self::charger("$commun/$fichier");
            $modele = self::charger("$commun/$nom.example.php") ?: array();
            $au_club = self::charger("$club/$fichier") ?: array();
            $r = array('cle' => false, 'vers_club' => array(), 'deja_au_club' => array(), 'communs' => array());
            foreach ($cles as $cle) {
                $r[array_key_exists($cle, $au_club) ? 'deja_au_club' : 'vers_club'][] = $cle;
            }
            $choix = array();
            foreach ($actuel as $cle => $valeur) {
                if (!in_array($cle, $cles, true)
                    && (!array_key_exists($cle, $modele) || $modele[$cle] !== $valeur)) {
                    $choix[$cle] = $valeur;
                }
            }
            $r['communs'] = array_keys($choix);
            $rapport[$fichier] = $r;
            if (!$ecrire) {
                continue;
            }
            if (!is_dir($club) && !@mkdir($club, 02770, true)) {
                throw new RuntimeException("impossible de créer $club");
            }
            if ($r['vers_club']) {
                $valeurs = array();
                foreach ($r['vers_club'] as $cle) {
                    $valeurs[$cle] = $actuel[$cle];
                }
                self::ajouter_au_club("$club/$fichier", $valeurs, in_array($nom, array('club', 'program'), true));
            }
            self::copier_avant("$commun/$fichier");
            $contenu = is_file("$commun/$nom.example.php")
                ? rtrim(file_get_contents("$commun/$nom.example.php")) . "\n"
                : "<?php if (!defined('BASEPATH')) exit('No direct script access allowed');\n";
            if ($choix) {
                $contenu .= "\n// Choix communs à tous les clubs de l'installation\n" . self::lignes($choix);
            }
            self::ecrire("$commun/$fichier", $contenu);
        }
        return $rapport;
    }

    /**
     * Une ligne lisible : « club.php (nom_club, sigle_club), agenda_google.php ».
     */
    public static function resume(array $trouves) {
        $parties = array();
        foreach ($trouves as $fichier => $cles) {
            $parties[] = $cles ? $fichier . ' (' . implode(', ', $cles) . ')' : $fichier;
        }
        return implode(', ', $parties);
    }

    private static function lignes(array $valeurs) {
        $php = '';
        foreach ($valeurs as $cle => $valeur) {
            $php .= '$config[' . var_export($cle, true) . '] = ' . var_export($valeur, true) . ";\n";
        }
        return $php;
    }

    /**
     * Ajoute des réglages au fichier du club, créé au besoin : 0660 pour
     * club.php et program.php, que la page Configuration du club modifie.
     */
    private static function ajouter_au_club($fichier, array $valeurs, $modifiable) {
        $existe = is_file($fichier);
        $php = ($existe ? "\n" : "<?php if (!defined('BASEPATH')) exit('No direct script access allowed');\n")
            . '// Repris des fichiers communs le ' . date('Y-m-d') . "\n" . self::lignes($valeurs);
        if (@file_put_contents($fichier, $php, FILE_APPEND | LOCK_EX) === false) {
            throw new RuntimeException("impossible d'écrire $fichier");
        }
        if (!$existe) {
            @chmod($fichier, $modifiable ? 0660 : 0640);
        }
    }

    /** Nom libre pour la copie d'un fichier commun */
    private static function nom_copie($fichier) {
        $copie = $fichier . self::SUFFIXE_COPIE;
        return file_exists($copie) ? $copie . '.' . date('YmdHis') : $copie;
    }

    /** Copie d'un fichier commun avant sa modification */
    private static function copier_avant($fichier) {
        $copie = self::nom_copie($fichier);
        if (!@copy($fichier, $copie)) {
            throw new RuntimeException("impossible de copier $fichier");
        }
        @chmod($copie, 0640);
    }

    private static function mettre_de_cote($fichier) {
        if (!@rename($fichier, self::nom_copie($fichier))) {
            throw new RuntimeException("impossible de mettre de côté $fichier");
        }
    }

    private static function ecrire($fichier, $contenu) {
        if (@file_put_contents($fichier, $contenu, LOCK_EX) === false) {
            throw new RuntimeException("impossible d'écrire $fichier");
        }
    }

    /**
     * Réglages à contrôler par fichier ; null pour tous ceux du fichier.
     */
    private static function reglages_a_controler($repertoire) {
        $a = array(self::FICHIER_IDENTITE => null);
        $ajouter = function ($nom, array $cles) use (&$a) {
            if (!array_key_exists($nom, $a) || $a[$nom] !== null) {
                $a[$nom] = array_values(array_unique(array_merge(
                    isset($a[$nom]) ? $a[$nom] : array(), $cles)));
            }
        };
        foreach (self::REGLAGES_IDENTITE as $nom => $cles) {
            $ajouter($nom, $cles);
        }
        foreach (Contexte_club::REGLAGES_PROPRES_AU_CLUB as $nom => $cles) {
            $ajouter($nom, $cles);
        }
        foreach (self::reglages_secrets($repertoire) as $nom => $cles) {
            $ajouter($nom, $cles);
        }
        foreach (self::CLE_HELLOASSO as $nom => $cle) {
            $ajouter($nom, array($cle));
        }
        return $a;
    }

    /**
     * Réglages secrets de la page Configuration rangés dans un fichier.
     */
    private static function reglages_secrets($repertoire) {
        $registre = self::charger("$repertoire/parametres_registry.php");
        $secrets = array();
        if (!$registre || !isset($registre['parametres_registry'])) {
            return $secrets;
        }
        foreach ($registre['parametres_registry'] as $cle => $d) {
            $store = isset($d['store']) ? $d['store'] : '';
            if (!empty($d['secret']) && strpos($store, 'file:') === 0) {
                $secrets[substr($store, 5)][] = $cle;
            }
        }
        return $secrets;
    }

    /**
     * $config d'un fichier de configuration ; null s'il est absent,
     * illisible ou en erreur.
     */
    private static function charger($fichier) {
        if (!is_file($fichier) || !is_readable($fichier)) {
            return null;
        }
        try {
            $lire = function () use ($fichier) {
                $config = array();
                include $fichier;
                return $config;
            };
            $config = $lire();
        } catch (Throwable $e) {
            return null;
        }
        return is_array($config) ? $config : null;
    }

    private static function vide($valeur) {
        return $valeur === '' || $valeur === null || $valeur === array();
    }
}
