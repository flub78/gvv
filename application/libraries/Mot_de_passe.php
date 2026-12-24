<?php
/**
 * Empreintes des mots de passe : seul endroit qui en connaît les formats.
 *
 * Format en vigueur : bcrypt, appliqué au mot de passe tel qu'il est saisi.
 * Ancien format : MD5-crypt d'un traitement maison, appliqué à la saisie
 * filtrée par CodeIgniter ; encore reconnu, puis remplacé à la connexion.
 *
 * Sans dépendance à CodeIgniter : l'installeur et la console de la plateforme
 * utilisent aussi cette classe.
 *
 * Conception : doc/design_notes/securite_mots_de_passe_design.md
 */
class Mot_de_passe {

    /** Coût de bcrypt quand la configuration n'en donne pas */
    const COUT_DEFAUT = 12;

    /** bcrypt ignore ce qui dépasse : au-delà, la saisie est refusée */
    const OCTETS_MAX = 72;

    /**
     * Empreinte bcrypt d'un mot de passe.
     *
     * @throws InvalidArgumentException saisie que bcrypt ne prendrait pas
     *         en entier
     */
    public static function hacher($mot_de_passe, $cout = null) {
        if (!self::hachable($mot_de_passe)) {
            throw new InvalidArgumentException(
                'mot de passe trop long ou contenant un caractère nul');
        }
        return password_hash($mot_de_passe, PASSWORD_BCRYPT,
            array('cost' => self::cout($cout)));
    }

    /** bcrypt prend-il cette saisie en entier ? */
    public static function hachable($mot_de_passe) {
        return is_string($mot_de_passe) && $mot_de_passe !== ''
            && strlen($mot_de_passe) <= self::OCTETS_MAX
            && strpos($mot_de_passe, "\0") === false;
    }

    /**
     * Empreinte à l'ancien format, pour une base dont la colonne est encore
     * trop courte pour bcrypt.
     *
     * @param string $sel réglage DX_salt de dx_auth.php
     */
    public static function hacher_ancien($mot_de_passe, $sel = '') {
        $alphabet = './0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ'
            . 'abcdefghijklmnopqrstuvwxyz';
        $salt = '$1$';
        for ($i = 0; $i < 8; $i++) {
            $salt .= $alphabet[random_int(0, 63)];
        }
        return crypt(self::ancien_traitement($mot_de_passe, $sel), $salt . '$');
    }

    /** L'empreinte n'est-elle pas encore au format bcrypt ? */
    public static function est_ancien_format($empreinte) {
        return strncmp((string) $empreinte, '$2y$', 4) !== 0;
    }

    /** L'empreinte est-elle à remplacer (ancien format ou autre coût) ? */
    public static function a_remplacer($empreinte, $cout = null) {
        return password_needs_rehash((string) $empreinte, PASSWORD_BCRYPT,
            array('cost' => self::cout($cout)));
    }

    /**
     * Vérifie un mot de passe, quel que soit le format de l'empreinte.
     *
     * @param string $brut saisie telle quelle
     * @param string $filtre saisie filtrée par CodeIgniter
     * @param string $sel réglage DX_salt de dx_auth.php
     */
    public static function verifier($brut, $filtre, $empreinte, $sel = '') {
        return self::reconnaitre($brut, $filtre, $empreinte, $sel) !== null;
    }

    /**
     * Comme verifier(), mais rend le mot de passe reconnu, à hacher si
     * l'empreinte est à remplacer ; null s'il est faux.
     *
     * Les espaces autour de la saisie étaient retirés avant bcrypt. Ils sont
     * donc retirés à la conversion, et une saisie qui en a en trop reste
     * acceptée.
     */
    public static function reconnaitre($brut, $filtre, $empreinte, $sel = '') {
        $brut = (string) $brut;
        $empreinte = (string) $empreinte;
        $epure = trim($brut);
        if (self::est_ancien_format($empreinte)) {
            $calcul = crypt(self::ancien_traitement($filtre, $sel), $empreinte);
            return ($empreinte !== '' && hash_equals($empreinte, $calcul))
                ? $epure : null;
        }
        foreach (array_unique(array($brut, $epure)) as $saisie) {
            if (self::hachable($saisie)
                && password_verify($saisie, $empreinte)) {
                return $saisie;
            }
        }
        return null;
    }

    /**
     * Prend le temps d'une vérification bcrypt, sans rien vérifier : la durée
     * d'un échec de connexion ne doit pas dire si le compte existe.
     */
    public static function simuler_verification($brut, $cout = null) {
        self::reconnaitre($brut, '', sprintf('$2y$%02d$%s', self::cout($cout),
            str_repeat('.', 53)));
    }

    /**
     * Champ de formulaire tel que l'utilisateur l'a saisi. CodeIgniter
     * filtre $_POST avant tout contrôleur (global_xss_filtering) : la valeur
     * est relue dans le corps de la requête.
     *
     * @return string|null null si le champ manque
     */
    public static function saisie_brute($champ) {
        static $champs = null;
        if ($champs === null) {
            $champs = array();
            parse_str((string) file_get_contents('php://input'), $champs);
        }
        return (isset($champs[$champ]) && is_string($champs[$champ]))
            ? $champs[$champ] : null;
    }

    /** Coût valide pour bcrypt */
    private static function cout($cout) {
        $cout = (int) $cout;
        return ($cout >= 10 && $cout <= 31) ? $cout : self::COUT_DEFAUT;
    }

    private static function ancien_traitement($mot_de_passe, $sel) {
        $resultat = (string) $sel;
        foreach (str_split((string) $mot_de_passe) as $caractere) {
            $resultat .= md5($caractere);
        }
        return md5($resultat);
    }
}
