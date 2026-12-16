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
 * Un fichier à contrôler qui ne peut pas être lu est signalé comme tel : il
 * n'est pas considéré comme propre.
 *
 * ranger() corrige : les réglages signalés passent dans le répertoire de
 * configuration du club qui les possède, sans remplacer ce qu'il y a déjà.
 * Dans chaque fichier commun, seules leurs affectations changent
 * (Config_file_writer) : elles prennent la valeur du modèle, ou disparaissent
 * si le modèle n'en a pas ; commentaires, expressions et autres réglages
 * restent tels quels. Un fichier de clé commun est mis de côté. Chaque
 * fichier commun modifié est d'abord copié, hors de la racine web, dans le
 * répertoire de copies donné.
 *
 * Les fichiers de configuration sont lus par include, comme le fait
 * CodeIgniter : la constante BASEPATH doit être définie, et un fichier de
 * configuration ne doit déclarer ni fonction ni classe.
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

    /** Fichier de clé d'un club avec modèle, et sa clé */
    const CLE_HELLOASSO = array('helloasso_crypto' => 'helloasso_crypto_key');

    /**
     * @param string $repertoire répertoire de configuration commun
     * @return array nom du fichier (club.php…) => réglages concernés, triés ;
     *         une liste vide pour un fichier de clé ; false pour un fichier
     *         illisible ; vide si rien à signaler
     */
    public static function reglages_de_club($repertoire) {
        if (!defined('BASEPATH')) {
            throw new LogicException('Config_commune : BASEPATH doit être définie');
        }
        $repertoire = rtrim($repertoire, '/');
        $trouves = array();
        foreach (self::reglages_a_controler($repertoire) as $nom => $cles) {
            $actuel = self::charger("$repertoire/$nom.php");
            if ($actuel === false) {
                $trouves["$nom.php"] = false;
                continue;
            }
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
     * Range dans le répertoire du club les réglages signalés et retire leurs
     * affectations des fichiers communs.
     *
     * @param string $commun répertoire de configuration commun
     * @param string $club répertoire de configuration du club, créé au besoin
     * @param string $copies répertoire des copies, hors de la racine web,
     *        créé au besoin
     * @param bool $ecrire false : simulation, rien n'est écrit
     * @return array par fichier : cle (fichier de clé mis de côté), vers_club
     *         (réglages recopiés), deja_au_club (gardés tels qu'ils sont au
     *         club) ; noms seulement
     * @throws RuntimeException fichier illisible (rien n'est écrit), échec
     *         d'écriture, ou réglage resté dans un fichier commun
     */
    public static function ranger($commun, $club, $copies, $ecrire) {
        $commun = rtrim($commun, '/');
        $club = rtrim($club, '/');
        $trouves = self::reglages_de_club($commun);
        $illisibles = array_keys(array_filter($trouves, function ($cles) { return $cles === false; }));
        if ($illisibles) {
            throw new RuntimeException('fichiers communs illisibles par cet utilisateur : ' . implode(', ', $illisibles)
                . ' ; relancez la commande sous un utilisateur qui peut les lire, rien n\'a été écrit');
        }
        $rapport = array();
        foreach ($trouves as $fichier => $cles) {
            if (!$cles) {
                $rapport[$fichier] = array('cle' => true, 'vers_club' => array(), 'deja_au_club' => array());
                continue;
            }
            $au_club = self::charger("$club/$fichier") ?: array();
            $r = array('cle' => false, 'vers_club' => array(), 'deja_au_club' => array());
            foreach ($cles as $cle) {
                $r[array_key_exists($cle, $au_club) ? 'deja_au_club' : 'vers_club'][] = $cle;
            }
            $rapport[$fichier] = $r;
        }
        if (!$ecrire || !$rapport) {
            return $rapport;
        }

        require_once __DIR__ . '/Config_file_writer.php';
        $writer = new Config_file_writer();
        $horodatage = date('Ymd-His');
        self::creer_repertoire($copies);
        foreach ($rapport as $fichier => $r) {
            $copie = rtrim($copies, '/') . "/$fichier.$horodatage";
            if ($r['cle']) {
                if (!@rename("$commun/$fichier", $copie)) {
                    throw new RuntimeException("impossible de mettre de côté $commun/$fichier");
                }
                continue;
            }
            if (!@copy("$commun/$fichier", $copie)) {
                throw new RuntimeException("impossible de copier $commun/$fichier dans $copies");
            }
            @chmod($copie, 0640);
            $nom = basename($fichier, '.php');
            $actuel = self::charger("$commun/$fichier");
            $modele = self::charger("$commun/$nom.example.php") ?: array();
            if ($r['vers_club']) {
                self::creer_repertoire($club);
                $nouveau = !is_file("$club/$fichier");
                self::verifier($writer->create("$club/$fichier"), $writer, "$club/$fichier");
                if ($nouveau) {
                    // club.php et program.php sont modifiés par la page Configuration du club
                    @chmod("$club/$fichier", in_array($nom, array('club', 'program'), true) ? 0660 : 0640);
                }
                foreach ($r['vers_club'] as $cle) {
                    self::verifier($writer->write("$club/$fichier", $cle, $actuel[$cle]), $writer, "$club/$fichier");
                }
            }
            foreach (array_merge($r['vers_club'], $r['deja_au_club']) as $cle) {
                self::verifier($writer->remove("$commun/$fichier", $cle), $writer, "$commun/$fichier");
                if (array_key_exists($cle, $modele)) {
                    self::verifier($writer->write("$commun/$fichier", $cle, $modele[$cle]), $writer, "$commun/$fichier");
                }
            }
            $restes = self::reglages_de_club($commun);
            if (!empty($restes[$fichier])) {
                throw new RuntimeException("$commun/$fichier garde " . implode(', ', $restes[$fichier])
                    . ', écrits sous une forme que GVV ne sait pas modifier : à retirer à la main (copie : '
                    . $copie . ')');
            }
        }
        return $rapport;
    }

    /**
     * Clubs déclarés, autres que le club désigné, qui n'ont pas leur propre
     * valeur des réglages que ranger() retirerait des fichiers communs : ils
     * en héritent aujourd'hui et les perdraient. Les fichiers de clés et les
     * réglages que GVV ne lit jamais dans les fichiers communs
     * (Contexte_club::REGLAGES_PROPRES_AU_CLUB) ne s'héritent pas.
     *
     * @param string $racine racine des données
     * @param string $cible club qui reçoit les réglages
     * @param array $rapport résultat de ranger()
     * @return array club => « fichier (réglages) » qu'il perdrait
     */
    public static function heritiers($racine, $cible, array $rapport) {
        $heritiers = array();
        foreach (glob(rtrim($racine, '/') . '/clubs/*/club_plateforme.php') ?: array() as $declaration) {
            $autre = basename(dirname($declaration));
            if ($autre === $cible) {
                continue;
            }
            $pertes = array();
            foreach ($rapport as $fichier => $r) {
                $nom = basename($fichier, '.php');
                $propres = isset(Contexte_club::REGLAGES_PROPRES_AU_CLUB[$nom])
                    ? Contexte_club::REGLAGES_PROPRES_AU_CLUB[$nom] : array();
                $siens = self::charger(dirname($declaration) . "/config/$fichier") ?: array();
                $perdus = array();
                foreach (array_merge($r['vers_club'], $r['deja_au_club']) as $cle) {
                    if (!in_array($cle, $propres, true) && !array_key_exists($cle, $siens)) {
                        $perdus[] = $cle;
                    }
                }
                if ($perdus) {
                    $pertes[] = "$fichier (" . implode(', ', $perdus) . ')';
                }
            }
            if ($pertes) {
                $heritiers[$autre] = implode(', ', $pertes);
            }
        }
        ksort($heritiers);
        return $heritiers;
    }

    /**
     * Une ligne lisible : « club.php (nom_club, sigle_club), agenda_google.php ».
     */
    public static function resume(array $trouves) {
        $parties = array();
        foreach ($trouves as $fichier => $cles) {
            if ($cles === false) {
                $parties[] = "$fichier (illisible)";
            } else {
                $parties[] = $cles ? $fichier . ' (' . implode(', ', $cles) . ')' : $fichier;
            }
        }
        return implode(', ', $parties);
    }

    private static function verifier($ok, Config_file_writer $writer, $fichier) {
        if (!$ok) {
            throw new RuntimeException("écriture refusée dans $fichier : {$writer->error}");
        }
    }

    private static function creer_repertoire($repertoire) {
        if (!is_dir($repertoire) && !@mkdir($repertoire, 02770, true)) {
            throw new RuntimeException("impossible de créer $repertoire");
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
     * $config d'un fichier de configuration ; null s'il est absent, false
     * s'il est illisible ou en erreur.
     */
    private static function charger($fichier) {
        if (!file_exists($fichier)) {
            return null;
        }
        if (!is_file($fichier) || !is_readable($fichier)) {
            return false;
        }
        try {
            $lire = function () use ($fichier) {
                $config = array();
                include $fichier;
                return $config;
            };
            $config = $lire();
        } catch (Throwable $e) {
            return false;
        }
        return is_array($config) ? $config : false;
    }

    private static function vide($valeur) {
        return $valeur === '' || $valeur === null || $valeur === array();
    }
}
