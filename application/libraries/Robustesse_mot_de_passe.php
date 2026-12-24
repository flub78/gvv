<?php
require_once __DIR__ . '/Mot_de_passe.php';

/**
 * Règles d'acceptation d'un nouveau mot de passe : seul endroit qui les
 * connaît, pour tous les écrans et tous les auteurs du changement.
 *
 * Contrôles fixes (longueur, identifiant), puis estimation du nombre d'essais
 * nécessaires pour le deviner, par zxcvbn complété d'un lexique français et de
 * ce qu'un proche connaît de la personne. Rien ne sort du serveur.
 *
 * Sans dépendance à CodeIgniter : l'installeur et la console de la plateforme
 * utilisent aussi cette classe.
 */
class Robustesse_mot_de_passe {

    const CARACTERES_MIN = 10;

    /**
     * Essais nécessaires pour le deviner, en puissance de 10. Un peu plus que
     * le niveau 3 de zxcvbn (8), pour refuser un mot suivi d'une année et de
     * symboles.
     */
    const ESSAIS_MIN = 8.5;

    /** Niveau d'un mot de passe à partir duquel il est accepté, sur 4 */
    const NIVEAU_MIN = 3;

    /** @var string[]|null lexique commun à toutes les évaluations */
    private static $lexique = null;

    /**
     * Évalue un nouveau mot de passe.
     *
     * @param string $mot_de_passe saisie telle quelle
     * @param array $personne identifiant, nom, prenom, email, club ; tout est
     *        facultatif
     * @return array accepte (bool), niveau (0 à 4, au moins NIVEAU_MIN si
     *         accepté), motif (code du refus, clé mdp_refus_<motif> des
     *         textes, ou null)
     */
    public static function evaluer($mot_de_passe, array $personne = array()) {
        $motif = self::refus_fixe($mot_de_passe, $personne);
        if ($motif !== null) {
            return self::resultat(0, $motif);
        }
        self::charger_moteur();
        $contexte = self::contexte($personne);
        $moteur = new ZxcvbnPhp\Zxcvbn();
        $r = $moteur->passwordStrength($mot_de_passe,
            array_values(array_unique(
                array_merge($contexte, self::lexique()))));
        if (log10($r['guesses']) < self::ESSAIS_MIN) {
            $niveau = min((int) $r['score'], self::NIVEAU_MIN - 1);
            return self::resultat($niveau,
                self::cause($r['sequence'], $contexte));
        }
        return self::resultat((int) $r['score'], null);
    }

    /**
     * Texte d'un refus, avec le conseil pour y remédier.
     *
     * @param array $textes contenu du fichier de langue mot_de_passe
     */
    public static function message($motif, array $textes) {
        $message = sprintf($textes['mdp_refus_' . $motif],
            self::CARACTERES_MIN);
        $fixes = array('trop_long', 'caractere', 'identifiant', 'actuel');
        return in_array($motif, $fixes, true)
            ? $message : $message . ' ' . $textes['mdp_conseil'];
    }

    /** Textes en français, pour les programmes sans CodeIgniter */
    public static function textes_francais() {
        $lang = array();
        include dirname(__DIR__) . '/language/french/mot_de_passe_lang.php';
        return $lang;
    }

    private static function resultat($niveau, $motif) {
        return array('accepte' => $motif === null, 'niveau' => $niveau,
            'motif' => $motif);
    }

    /** Refus qui ne dépendent pas de la robustesse */
    private static function refus_fixe($mot_de_passe, array $personne) {
        if (!is_string($mot_de_passe)
            || !mb_check_encoding($mot_de_passe, 'UTF-8')
            || strpos($mot_de_passe, "\0") !== false) {
            return 'caractere';
        }
        $identifiant = isset($personne['identifiant'])
            ? trim((string) $personne['identifiant']) : '';
        if ($identifiant !== ''
            && self::minuscules(trim($mot_de_passe))
                === self::minuscules($identifiant)) {
            return 'identifiant';
        }
        if (mb_strlen($mot_de_passe, 'UTF-8') < self::CARACTERES_MIN) {
            return 'trop_court';
        }
        if (strlen($mot_de_passe) > Mot_de_passe::OCTETS_MAX) {
            return 'trop_long';
        }
        return null;
    }

    /** Partie la plus longue du mot de passe qui explique sa faiblesse */
    private static function cause(array $sequence, array $contexte) {
        $longue = null;
        foreach ($sequence as $partie) {
            if ($partie->pattern !== 'bruteforce' && ($longue === null
                || mb_strlen($partie->token) > mb_strlen($longue->token))) {
                $longue = $partie;
            }
        }
        if ($longue === null) {
            return 'previsible';
        }
        switch ($longue->pattern) {
            case 'dictionary':
                if (in_array((string) $longue->matchedWord, $contexte, true)) {
                    return 'personnel';
                }
                return ($longue->dictionaryName === 'passwords')
                    ? 'courant' : 'mot';
            case 'spatial':
            case 'sequence':
                return 'suite';
            case 'repeat':
                return 'repetition';
            case 'date':
            case 'year':
                return 'date';
        }
        return 'previsible';
    }

    /**
     * Ce qu'un proche connaît de la personne, du plus au moins évident :
     * identifiant, nom, prénom, leurs combinaisons, e-mail, nom du club.
     */
    private static function contexte(array $personne) {
        $lire = function ($cle) use ($personne) {
            return isset($personne[$cle])
                ? self::minuscules(trim((string) $personne[$cle])) : '';
        };
        $mots = array($lire('identifiant'));
        $nom = $lire('nom');
        $prenom = $lire('prenom');
        foreach (array(array($nom, $prenom), array(self::sans_accents($nom),
            self::sans_accents($prenom))) as list($n, $p)) {
            array_push($mots, $n, $p);
            if ($n !== '' && $p !== '') {
                $initiale = mb_substr($p, 0, 1);
                foreach (array('', '.', '-', '_', ' ') as $s) {
                    array_push($mots, $p . $s . $n, $n . $s . $p,
                        $initiale . $s . $n);
                }
            }
            $mots = array_merge($mots, self::decouper($n), self::decouper($p));
        }
        $email = $lire('email');
        $local = explode('@', $email)[0];
        $mots = array_merge($mots, array($email, $local),
            self::decouper($local));
        $club = $lire('club');
        $mots = array_merge($mots, array($club), self::decouper($club),
            self::decouper(self::sans_accents($club)));
        // Moins de trois lettres : trop court pour signifier quelque chose
        return array_values(array_unique(array_filter($mots, function ($m) {
            return mb_strlen($m) >= 3;
        })));
    }

    private static function decouper($texte) {
        return preg_split('/[^\p{L}\p{N}]+/u', $texte, -1,
            PREG_SPLIT_NO_EMPTY) ?: array();
    }

    private static function minuscules($texte) {
        return mb_strtolower($texte, 'UTF-8');
    }

    private static function sans_accents($texte) {
        return strtr($texte, array('à' => 'a', 'â' => 'a', 'ä' => 'a',
            'á' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'î' => 'i', 'ï' => 'i', 'í' => 'i', 'ô' => 'o', 'ö' => 'o',
            'ó' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ú' => 'u',
            'ç' => 'c', 'ñ' => 'n', 'ÿ' => 'y', 'œ' => 'oe', 'æ' => 'ae'));
    }

    private static function lexique() {
        if (self::$lexique === null) {
            self::$lexique = array();
            $dossier = dirname(__DIR__) . '/third_party/lexique_fr/';
            foreach (array('aviation', 'prenoms', 'mots') as $liste) {
                self::$lexique = array_merge(self::$lexique,
                    file($dossier . $liste . '.txt',
                        FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
            }
        }
        return self::$lexique;
    }

    private static function charger_moteur() {
        static $charge = false;
        if ($charge) {
            return;
        }
        $charge = true;
        spl_autoload_register(function ($classe) {
            if (strncmp($classe, 'ZxcvbnPhp\\', 10) === 0) {
                $fichier = dirname(__DIR__) . '/third_party/zxcvbn/src/'
                    . str_replace('\\', '/', substr($classe, 10)) . '.php';
                if (is_file($fichier)) {
                    require $fichier;
                }
            }
        });
    }
}
