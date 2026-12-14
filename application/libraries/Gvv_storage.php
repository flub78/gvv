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
 * Stockage centralisé des fichiers de travail du club.
 *
 * Seule classe qui connaît l'arborescence des fichiers écrits par GVV
 * (conception détaillée multi-clubs §1.4). Elle est chargeable avant
 * CodeIgniter : config.php en a besoin pour log_path.
 *
 * Deux modes :
 *  - historique, sans application/config/paths.php : chaque type résout vers
 *    son emplacement actuel sous la racine du code ;
 *  - racine de données, avec paths.php : <data_root>/clubs/<club>/<type>/.
 *    Le club est celui de paths.php (instance) ; en hébergement commun,
 *    paths.php ne donne que data_root et le club vient du contexte
 *    (Contexte_club), jamais de la requête. Dans le contexte plateforme,
 *    seuls les journaux et les fichiers temporaires existent, sous
 *    <data_root>/plateforme/<type>/ : la plateforme n'a aucun fichier de club.
 *
 * Le code applicatif passe par les helpers de gvv_paths_helper.php.
 */
class Gvv_storage {

    /** Format de l'identifiant de club */
    const CLUB_PATTERN = '/^[a-z0-9][a-z0-9-]{0,31}$/';

    /** Droits des répertoires créés : groupe du serveur web, bit setgid */
    const DIR_MODE = 02770;

    /** Types de fichiers (liste fermée) et emplacement en mode historique */
    private static $historique = array(
        'uploads' => 'uploads',
        'backups' => 'backups',
        'storage' => 'application/storage',
        'public'  => 'assets/images',
        'tmp'     => 'tmp',      // racine() : répertoire temporaire du système
        'logs'    => 'application/logs',
        'config'  => 'application/config',
    );

    /** Types de fichiers du contexte plateforme */
    const TYPES_PLATEFORME = array('logs', 'tmp', 'remises');

    /**
     * Types qui n'existent que dans le contexte plateforme : archives de
     * remise des clubs retirés (Retrait_club). Ni emplacement historique, ni
     * place dans le répertoire d'un club.
     */
    const TYPES_PLATEFORME_SEULS = array('remises');

    /** Pointeur lu ou imposé ; false = pas encore lu */
    private static $pointeur = false;

    /**
     * Racine du code GVV (répertoire de index.php).
     *
     * @return string sans / final
     */
    public static function racine_code() {
        return dirname(dirname(__DIR__));
    }

    /**
     * Impose le pointeur (tests) ou revient à la lecture de paths.php (null).
     *
     * @param array|null|false $pointeur tableau data_root + club (sans club :
     *        hébergement commun, club du contexte), null pour le mode
     *        historique, false pour relire paths.php
     */
    public static function configurer($pointeur = false) {
        if (is_array($pointeur)) {
            self::valider_pointeur($pointeur, false);
        }
        self::$pointeur = $pointeur;
    }

    /**
     * Pointeur actif : tableau data_root + club, ou null en mode historique.
     *
     * @return array|null
     */
    public static function pointeur() {
        if (self::$pointeur === false) {
            self::$pointeur = self::lire_paths();
        }
        $pointeur = self::$pointeur;
        if ($pointeur !== null && !isset($pointeur['club'])) {
            require_once __DIR__ . '/Contexte_club.php';
            $contexte = Contexte_club::actuel();
            if ($contexte->est_plateforme()) {
                $pointeur['club'] = null;
                $pointeur['plateforme'] = true;
                return $pointeur;
            }
            $pointeur['club'] = $contexte->club();
            self::valider_pointeur($pointeur);
        }
        return $pointeur;
    }

    /**
     * Contenu validé de paths.php, sans le contexte : data_root, et club en
     * instance ; null sans paths.php.
     *
     * @return array|null
     * @throws RuntimeException|InvalidArgumentException fichier invalide
     */
    public static function lire_paths() {
        $fichier = self::racine_code() . '/application/config/paths.php';
        if (!is_file($fichier)) {
            return null;
        }
        $lu = include $fichier;
        if (!is_array($lu)) {
            throw new RuntimeException("Gvv_storage: $fichier doit renvoyer un tableau");
        }
        self::valider_pointeur($lu, false);
        return $lu;
    }

    /**
     * Vrai si les fichiers sont dans une racine de données hors du code.
     */
    public static function mode_racine_de_donnees() {
        return self::pointeur() !== null;
    }

    /**
     * Liste des types de fichiers.
     *
     * @return string[]
     */
    public static function types() {
        return array_keys(self::$historique);
    }

    /**
     * Emplacement historique d'un type, relatif à la racine du code (mode
     * sans paths.php ; pour « tmp », celui qui sert au transit des
     * restaurations). Sert au déplacement des fichiers et à son annulation.
     *
     * @param string $type
     * @return string sans / final
     */
    public static function historique($type) {
        self::valider_type($type);
        self::refuser_hors_plateforme($type);
        return $type === 'tmp' ? self::$historique['uploads'] . '/restore' : self::$historique[$type];
    }

    /**
     * Racine d'un type, sans / final. Ne crée rien.
     *
     * @param string $type
     * @return string
     */
    public static function racine($type) {
        self::valider_type($type);
        $pointeur = self::pointeur();
        if (($pointeur === null || empty($pointeur['plateforme'])) && in_array($type, self::TYPES_PLATEFORME_SEULS, true)) {
            self::refuser_hors_plateforme($type);
        }
        if ($pointeur === null) {
            if ($type === 'tmp') {
                // Les fichiers temporaires restent là où ils étaient avant le
                // stockage centralisé : le répertoire temporaire du système,
                // hors de l'arborescence servie par le web.
                $tmp = sys_get_temp_dir();
                return rtrim(realpath($tmp) ?: $tmp, '/');
            }
            return self::racine_code() . '/' . self::$historique[$type];
        }
        if (!empty($pointeur['plateforme'])) {
            if (!in_array($type, self::TYPES_PLATEFORME, true)) {
                throw new LogicException("Gvv_storage: pas de fichiers « $type » dans le contexte plateforme");
            }
            return rtrim($pointeur['data_root'], '/') . '/plateforme/' . $type;
        }
        return rtrim($pointeur['data_root'], '/') . '/clubs/' . $pointeur['club'] . '/' . $type;
    }

    /**
     * Chemin absolu d'un fichier ou d'un répertoire d'un type.
     *
     * La racine du type est créée si elle manque. Un relatif terminé par /
     * désigne un répertoire, créé lui aussi s'il manque.
     *
     * @param string $type
     * @param string $relatif chemin relatif à la racine du type
     * @return string
     */
    public static function chemin($type, $relatif = '') {
        $relatif = (string) $relatif;
        self::valider_relatif($relatif);
        $racine = self::racine($type);
        self::creer_repertoire($racine);
        $chemin = $racine . '/' . $relatif;
        if ($relatif !== '' && substr($relatif, -1) === '/') {
            self::creer_repertoire(rtrim($chemin, '/'));
        }
        return $chemin;
    }

    /**
     * Forme canonique d'une référence enregistrée en base : relative à la
     * racine du type. Accepte de façon permanente les formes historiques
     * (./uploads/…, uploads/…, chemin absolu), que réintroduit la
     * restauration d'une sauvegarde ancienne. Aucun accès disque.
     *
     * @param string $type
     * @param string $reference
     * @return string
     * @throws InvalidArgumentException référence invalide
     */
    public static function canonique($type, $reference) {
        self::valider_type($type);
        $reference = (string) $reference;
        if ($reference === '' || strpos($reference, "\0") !== false) {
            throw new InvalidArgumentException('Gvv_storage: référence vide ou invalide');
        }
        if (in_array($type, self::TYPES_PLATEFORME_SEULS, true)) {
            // Aucune forme historique : la référence est relative à la racine du type
            self::valider_relatif($reference);
            return $reference;
        }
        $historique = self::$historique[$type] . '/';

        if ($reference[0] === '/') {
            // Chemin absolu : sous la racine courante du type, ou sous
            // l'emplacement historique d'une autre installation.
            foreach (array(self::racine($type), self::racine_code() . '/' . self::$historique[$type]) as $racine) {
                if (strpos($reference, $racine . '/') === 0) {
                    $relatif = substr($reference, strlen($racine) + 1);
                    self::valider_relatif($relatif);
                    return $relatif;
                }
            }
            // Dernière occurrence : la racine d'une autre installation peut
            // elle-même contenir « /uploads/ », alors que GVV ne crée aucun
            // sous-répertoire de ce nom dans ses types de fichiers.
            $pos = strrpos($reference, '/' . $historique);
            if ($pos === false) {
                throw new InvalidArgumentException("Gvv_storage: chemin absolu hors du type $type");
            }
            $relatif = substr($reference, $pos + strlen($historique) + 1);
        } elseif (strpos($reference, './' . $historique) === 0) {
            $relatif = substr($reference, strlen($historique) + 2);
        } elseif (strpos($reference, $historique) === 0) {
            $relatif = substr($reference, strlen($historique));
        } else {
            $relatif = $reference;
        }
        self::valider_relatif($relatif);
        return $relatif;
    }

    /**
     * Chemin absolu vérifié d'une référence enregistrée en base.
     *
     * @param string $type
     * @param string $reference forme canonique ou historique
     * @return string|null chemin réel, ou null si le fichier n'existe pas ou
     *         si son chemin réel sort de la racine du type (lien symbolique)
     * @throws InvalidArgumentException référence invalide
     */
    public static function resoudre($type, $reference) {
        $relatif = self::canonique($type, $reference);
        $racine = realpath(self::racine($type));
        if ($racine === false) {
            return null;
        }
        $reel = realpath($racine . '/' . $relatif);
        if ($reel === false || strpos($reel, $racine . '/') !== 0) {
            return null;
        }
        return $reel;
    }

    private static function valider_type($type) {
        if (!is_string($type) || (!isset(self::$historique[$type]) && !in_array($type, self::TYPES_PLATEFORME_SEULS, true))) {
            throw new InvalidArgumentException('Gvv_storage: type de fichier inconnu');
        }
    }

    private static function refuser_hors_plateforme($type) {
        if (in_array($type, self::TYPES_PLATEFORME_SEULS, true)) {
            throw new LogicException("Gvv_storage: les fichiers « $type » n'existent que dans le contexte plateforme");
        }
    }

    private static function valider_relatif($relatif) {
        if (strpos($relatif, "\0") !== false
            || ($relatif !== '' && $relatif[0] === '/')
            || preg_match('#(^|/)\.\.(/|$)#', $relatif)) {
            throw new InvalidArgumentException('Gvv_storage: chemin relatif refusé');
        }
    }

    private static function valider_pointeur(array $pointeur, $club_requis = true) {
        if (empty($pointeur['data_root']) || !is_string($pointeur['data_root'])
            || $pointeur['data_root'][0] !== '/') {
            throw new InvalidArgumentException('Gvv_storage: data_root doit être un chemin absolu');
        }
        if (!$club_requis && !array_key_exists('club', $pointeur)) {
            return;
        }
        if (!isset($pointeur['club'])) {
            throw new InvalidArgumentException('Gvv_storage: identifiant de club manquant dans paths.php');
        }
        if (!is_string($pointeur['club']) || !preg_match(self::CLUB_PATTERN, $pointeur['club'])) {
            throw new InvalidArgumentException('Gvv_storage: identifiant de club invalide');
        }
    }

    private static function creer_repertoire($repertoire) {
        if (is_dir($repertoire)) {
            return;
        }
        // mkdir() ignore le bit setgid : chaque niveau créé reçoit ses droits par chmod()
        self::creer_repertoire(dirname($repertoire));
        if (!@mkdir($repertoire) && !is_dir($repertoire)) {
            throw new RuntimeException("Gvv_storage: impossible de créer $repertoire");
        }
        @chmod($repertoire, self::DIR_MODE);
    }
}
