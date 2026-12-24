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
 * Bannière du club : réglages d'affichage et fabrication des vignettes.
 *
 * Les réglages viennent de l'onglet Apparence de la page Configuration
 * (program.php du club). Les vignettes sont rangées avec les fichiers déposés
 * et servies par le contrôleur banniere, sans connexion.
 *
 * @see doc/design_notes/configuration_unifiee_design.md (Bannière du club)
 */
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

class Banniere_club {

    /** Nombre d'images proposées dans la configuration */
    const NB_IMAGES = 4;

    const STYLES = array('horizon', 'plaque', 'sobre');

    /** Côté d'une vignette, en pixels (affichée en 68 px, écrans 2x) */
    const COTE_VIGNETTE = 160;

    /** Jamais plus, même si la mémoire du serveur le permet */
    const PIXELS_MAX = 50000000;

    /** Octets par point pendant le décodage (4 pour l'image, plus une marge) */
    const OCTETS_PAR_POINT = 5;

    /** Mémoire laissée au reste de la requête, en octets */
    const MEMOIRE_RESERVEE = 16777216;

    /** Luminosité moyenne (0 à 255) à partir de laquelle un logo est clair */
    const LOGO_CLAIR = 215;

    /** Nombre de caractères au-delà duquel le titre est écrit plus petit */
    const TITRE_LONG = 32;

    protected $CI;

    public function __construct() {
        $this->CI = &get_instance();
        $this->CI->config->load('program');
    }

    /**
     * Tout ce que la vue affiche. Une image dont le fichier manque est
     * ignorée : la bannière ne montre jamais d'image cassée.
     *
     * @return array titre, long, couleur, couleur_titre, style, reflet,
     *               images (left et right : listes d'URL)
     */
    public function donnees() {
        $config = $this->CI->config;
        $titre = (string) $config->item('nom_club');
        $style = (string) $config->item('banner_style');
        $images = array('left' => array(), 'right' => array());
        for ($n = 1; $n <= self::NB_IMAGES; $n++) {
            if ($this->fichier($n) === NULL) {
                continue;
            }
            $cote = (string) $config->item('banner_image_' . $n . '_side');
            if (!isset($images[$cote])) {
                $cote = $n <= self::NB_IMAGES / 2 ? 'left' : 'right';
            }
            // Le nom du fichier change à chaque dépôt : le navigateur ne
            // garde pas l'ancienne image
            $version = substr(md5($this->reference($n)), 0, 8);
            $images[$cote][] = site_url("banniere/image/$n") . "?v=$version";
        }
        return array(
            'titre'         => $titre,
            'long'          => mb_strlen($titre) > self::TITRE_LONG,
            'couleur'       => $this->couleur(),
            'couleur_titre' => $this->couleur_titre(),
            'style'         => in_array($style, self::STYLES, TRUE) ? $style : self::STYLES[0],
            // Actif tant que le club n'a rien choisi ; item() ne distingue pas
            // un réglage absent d'un réglage désactivé
            'reflet'        => !empty($config->config['banner_shine'] ?? TRUE),
            'images'        => $images,
        );
    }

    /**
     * Couleur du club (CSS) : bannière, pied de page et teinte des écrans
     * étroits.
     */
    public function couleur() {
        return $this->texte('banner_color', 'green');
    }

    /**
     * Couleur du texte (CSS) écrit sur la couleur du club.
     */
    public function couleur_titre() {
        return $this->texte('banner_title_color', '#ffffff');
    }

    /**
     * Référence du fichier de l'image n, chaîne vide si elle n'est pas définie.
     */
    public function reference($n) {
        $n = (int) $n;
        if ($n < 1 || $n > self::NB_IMAGES) {
            return '';
        }
        return (string) $this->CI->config->item('banner_image_' . $n);
    }

    /**
     * Chemin du fichier de l'image n, ou NULL s'il n'y en a pas.
     */
    public function fichier($n) {
        $path = gvv_file_path('uploads', $this->reference($n));
        return ($path !== NULL && is_file($path)) ? $path : NULL;
    }

    private function texte($cle, $defaut) {
        $valeur = trim((string) $this->CI->config->item($cle));
        return $valeur === '' ? $defaut : $valeur;
    }

    /**
     * Fabrique une vignette carrée, destinée à être affichée dans un rond.
     *
     * Une photo est recadrée au centre. Une image à fond transparent (logo)
     * est montrée en entier, aussi grande que le rond le permet, sur fond blanc
     * ou sur fond sombre si elle est claire.
     *
     * @param string $source      image PNG, JPEG ou GIF
     * @param string $destination fichier JPEG à écrire
     * @return bool FALSE si l'image est illisible ou trop grande
     */
    public static function vignette($source, $destination) {
        $info = @getimagesize($source);
        if (!$info || $info[0] < 1 || $info[1] < 1) {
            return FALSE;
        }
        $limite = self::augmenter_memoire();
        try {
            // Le serveur peut refuser d'augmenter la mémoire : on compte sur
            // la limite réellement en vigueur.
            $points_max = self::points_max(
                ini_parse_quantity(ini_get('memory_limit')), memory_get_usage());
            if ($info[0] * $info[1] > $points_max) {
                return FALSE;
            }
            $image = self::ouvrir($source, $info[2]);
            if (!$image) {
                return FALSE;
            }
            $logo = self::logo($image);
            $cote = self::COTE_VIGNETTE;
            $vignette = imagecreatetruecolor($cote, $cote);
            imagefill($vignette, 0, 0,
                $logo !== NULL && $logo['clair'] ? 0x343A40 : 0xFFFFFF);
            list($l, $h) = array(imagesx($image), imagesy($image));
            if ($logo === NULL) {
                $carre = min($l, $h);
                imagecopyresampled($vignette, $image, 0, 0,
                    intdiv($l - $carre, 2), intdiv($h - $carre, 2),
                    $cote, $cote, $carre, $carre);
            } else {
                // Le point visible le plus éloigné du centre touche presque le bord
                $echelle = 0.94 * ($cote / 2) / $logo['rayon'];
                $nl = max(1, (int) round($l * $echelle));
                $nh = max(1, (int) round($h * $echelle));
                imagecopyresampled($vignette, $image,
                    (int) round(($cote - $nl) / 2), (int) round(($cote - $nh) / 2),
                    0, 0, $nl, $nh, $l, $h);
            }
            if ($info[2] === IMAGETYPE_JPEG) {
                $vignette = self::redresser($vignette, $source);
            }
            return @imagejpeg($vignette, $destination, 90);
        } finally {
            if ($limite !== NULL) {
                unset($image);
                @ini_set('memory_limit', $limite);
            }
        }
    }

    private static function ouvrir($source, $type) {
        switch ($type) {
            case IMAGETYPE_JPEG: $image = @imagecreatefromjpeg($source); break;
            case IMAGETYPE_PNG:  $image = @imagecreatefrompng($source);  break;
            case IMAGETYPE_GIF:  $image = @imagecreatefromgif($source);  break;
            default: return FALSE;
        }
        if ($image && !imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }
        return $image;
    }

    /**
     * Mesures d'un logo à fond transparent.
     *
     * @return array|null rayon (distance du centre au point visible le plus
     *         éloigné, en pixels de l'image) et clair (il serait invisible sur
     *         fond blanc), ou NULL si l'image n'a pas de fond transparent
     */
    private static function logo($image) {
        list($l, $h) = array(imagesx($image), imagesy($image));
        // Mesure sur une copie réduite : quelques dizaines de milliers de points
        $reduction = min(1, self::COTE_VIGNETTE / max($l, $h));
        $pl = max(1, (int) round($l * $reduction));
        $ph = max(1, (int) round($h * $reduction));
        $petite = imagecreatetruecolor($pl, $ph);
        imagealphablending($petite, FALSE);
        imagecopyresampled($petite, $image, 0, 0, 0, 0, $pl, $ph, $l, $h);

        $transparents = 0;
        $rayon2 = 0;
        $luminosite = 0;
        for ($y = 0; $y < $ph; $y++) {
            for ($x = 0; $x < $pl; $x++) {
                $c = imagecolorat($petite, $x, $y);
                if ((($c >> 24) & 0x7F) > 100) {
                    $transparents++;
                    continue;
                }
                $luminosite += 0.299 * (($c >> 16) & 0xFF)
                    + 0.587 * (($c >> 8) & 0xFF) + 0.114 * ($c & 0xFF);
                $dx = abs($x + 0.5 - $pl / 2) + 0.5;
                $dy = abs($y + 0.5 - $ph / 2) + 0.5;
                $rayon2 = max($rayon2, $dx * $dx + $dy * $dy);
            }
        }
        if ($transparents < 0.01 * $pl * $ph || $rayon2 == 0) {
            return NULL;
        }
        return array(
            'rayon' => sqrt($rayon2) / $reduction,
            'clair' => $luminosite / ($pl * $ph - $transparents) > self::LOGO_CLAIR,
        );
    }

    /**
     * Photo de téléphone : l'orientation est notée à part, dans le fichier.
     * Applique au point de vue $vignette l'orientation EXIF du JPEG $source.
     * Aussi utilisé pour les photos des cartes de membre.
     *
     * @param resource|GdImage $vignette image décodée de $source
     * @param string           $source   chemin du fichier JPEG
     * @return resource|GdImage image redressée
     */
    public static function redresser($vignette, $source) {
        if (!function_exists('exif_read_data')) {
            return $vignette;
        }
        $exif = @exif_read_data($source);
        $orientation = isset($exif['Orientation']) ? (int) $exif['Orientation'] : 1;
        if (in_array($orientation, array(2, 4, 5, 7), TRUE)) {
            imageflip($vignette, $orientation === 4 ? IMG_FLIP_VERTICAL : IMG_FLIP_HORIZONTAL);
        }
        $angles = array(3 => 180, 5 => 90, 6 => -90, 7 => -90, 8 => 90);
        return isset($angles[$orientation])
            ? imagerotate($vignette, $angles[$orientation], 0) : $vignette;
    }

    /**
     * Nombre de points d'une image que la mémoire permet de décoder.
     *
     * @param int $limite  mémoire autorisée en octets, 0 ou moins : illimitée
     * @param int $utilise mémoire déjà utilisée, en octets
     * @return int
     */
    public static function points_max($limite, $utilise) {
        if ($limite <= 0) {
            return self::PIXELS_MAX;
        }
        $libre = $limite - $utilise - self::MEMOIRE_RESERVEE;
        return max(0, min(self::PIXELS_MAX, intdiv($libre, self::OCTETS_PAR_POINT)));
    }

    /**
     * Une photo de 50 millions de points occupe 200 Mo une fois décodée.
     *
     * @return string|null limite à rétablir, NULL si rien n'a changé
     */
    private static function augmenter_memoire() {
        $limite = ini_get('memory_limit');
        $octets = ini_parse_quantity($limite);
        $voulu = 384 * 1024 * 1024;
        if ($octets <= 0 || $octets >= $voulu) {
            return NULL;
        }
        return @ini_set('memory_limit', (string) $voulu) === FALSE ? NULL : $limite;
    }
}
