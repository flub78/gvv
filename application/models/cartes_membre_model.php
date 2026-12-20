<?php
if (!defined('BASEPATH')) exit('No direct script access allowed');

/**
 * Modèle — Cartes membre
 *
 * Fournit les données nécessaires à la génération des cartes de membre :
 * données membres, années de cotisation, sélection du lot, président.
 */
class Cartes_membre_model extends CI_Model {

    function __construct() {
        parent::__construct();
    }

    /**
     * Retourne les données d'un membre pour la carte.
     *
     * @param string $mlogin
     * @return array|null
     */
    public function get_membre($mlogin) {
        // Sous-requête pour récupérer les activités (noms des sections avec rôle 'user')
        // Filtre les sections avec show_on_member_card = 1, triées alphabétiquement
        $activites_subquery = '(SELECT GROUP_CONCAT(s.nom ORDER BY s.nom SEPARATOR \', \')
            FROM users u
            JOIN user_roles_per_section urps ON u.id = urps.user_id
            JOIN types_roles tr ON tr.id = urps.types_roles_id
            JOIN sections s ON urps.section_id = s.id
            WHERE u.username = membres.mlogin
              AND tr.nom = \'user\'
              AND s.show_on_member_card = 1)';

        $row = $this->db
            ->select('mlogin, mnom, mprenom, mnumero, photo, actif')
            ->select($activites_subquery . ' as activites', FALSE)
            ->from('membres')
            ->where('mlogin', $mlogin)
            ->get()->row_array();
        return $row ?: null;
    }

    /**
     * Retourne les années pour lesquelles un membre a une cotisation (type 0),
     * triées décroissantes (la plus récente en premier).
     *
     * @param string $mlogin
     * @return int[]
     */
    public function get_years_with_cotisation($mlogin) {
        // Une année par ligne, même si le membre a cotisé deux fois la même
        // année (doublon de saisie)
        $rows = $this->db
            ->distinct()
            ->select('year')
            ->from('licences')
            ->where('pilote', $mlogin)
            ->where('type', 0)
            ->order_by('year', 'DESC')
            ->get()->result_array();
        return array_column($rows, 'year');
    }

    /**
     * Retourne les membres actifs ayant une cotisation pour l'année donnée,
     * triés par nom puis prénom.
     *
     * @param int $year
     * @return array
     */
    public function get_membres_actifs_annee($year) {
        return $this->db
            ->select('m.mlogin, m.mnom, m.mprenom, m.mnumero, m.photo')
            ->from('membres m')
            ->join('licences l', 'l.pilote = m.mlogin AND l.type = 0 AND l.year = ' . (int)$year, 'inner')
            ->join('users u', 'u.username = m.mlogin', 'inner')
            ->join('user_roles_per_section urps', 'urps.user_id = u.id', 'inner')
            ->join('types_roles tr', 'tr.id = urps.types_roles_id', 'inner')
            ->where('tr.nom', 'user')
            ->group_by('m.mlogin')
            ->order_by('m.mnom')
            ->order_by('m.mprenom')
            ->get()->result_array();
    }

    /**
     * Retourne les membres actifs ayant une cotisation pour l'année donnée ou l'année précédente.
     *
     * @param int $year
     * @return array
     */
    public function get_membres_actifs_deux_annees($year) {
        $y  = (int)$year;
        $y1 = $y - 1;
        return $this->db
            ->select('m.mlogin, m.mnom, m.mprenom, m.mnumero, m.photo')
            ->from('membres m')
            ->join('licences l', "l.pilote = m.mlogin AND l.type = 0 AND (l.year = $y OR l.year = $y1)", 'inner')
            ->join('users u', 'u.username = m.mlogin', 'inner')
            ->join('user_roles_per_section urps', 'urps.user_id = u.id', 'inner')
            ->join('types_roles tr', 'tr.id = urps.types_roles_id', 'inner')
            ->where('tr.nom', 'user')
            ->group_by('m.mlogin')
            ->order_by('m.mnom')
            ->order_by('m.mprenom')
            ->get()->result_array();
    }

    /**
     * Retourne les données d'un membre même sans cotisation (usage admin).
     *
     * @param string $mlogin
     * @return array|null
     */
    public function get_membre_admin($mlogin) {
        return $this->get_membre($mlogin);
    }

    /**
     * Retourne le chemin absolu vers la photo d'un membre, ou null si absente.
     *
     * @param string|null $photo  Valeur du champ photo en base
     * @return string|null
     */
    public function get_photo_path($photo) {
        $this->load->model('membres_model');
        return Membres_model::photo_path($photo);
    }

    /**
     * Enregistre (ou met à jour) le chemin du fond de carte dans la configuration.
     *
     * @param int    $annee
     * @param string $face    'recto' ou 'verso'
     * @param string $valeur  Référence du fichier déposé (gvv_file_ref)
     */
    public function save_fond_path($annee, $face, $valeur) {
        $cle = 'carte_' . $face . '_' . (int)$annee;
        $exists = $this->db
            ->select('cle')
            ->from('configuration')
            ->where('cle', $cle)
            ->count_all_results() > 0;
        if ($exists) {
            $this->db->where('cle', $cle)->update('configuration', array('valeur' => $valeur));
        } else {
            $this->db->insert('configuration', array('cle' => $cle, 'valeur' => $valeur));
        }
    }

    /**
     * Retourne le chemin du fond de carte (recto ou verso) pour une année.
     * Stocké dans la table configuration sous la clé carte_{face}_{annee}.
     *
     * @param int    $annee
     * @param string $face  'recto' ou 'verso'
     * @return string|null  Chemin absolu ou null si non configuré
     */
    public function get_fond_path($annee, $face) {
        $cle = 'carte_' . $face . '_' . (int)$annee;
        $row = $this->db
            ->select('valeur')
            ->from('configuration')
            ->where('cle', $cle)
            ->get()->row_array();
        if (!$row || empty($row['valeur'])) {
            return null;
        }
        return gvv_file_path('uploads', $row['valeur']);
    }

    /**
     * Retourne la liste de tous les membres actifs (pour sélection manuelle en lot).
     *
     * @return array
     */
    public function get_all_membres_actifs() {
        return $this->db
            ->select('m.mlogin, m.mnom, m.mprenom, m.mnumero')
            ->from('membres m')
            ->join('users u', 'u.username = m.mlogin', 'inner')
            ->join('user_roles_per_section urps', 'urps.user_id = u.id', 'inner')
            ->join('types_roles tr', 'tr.id = urps.types_roles_id', 'inner')
            ->where('tr.nom', 'user')
            ->group_by('m.mlogin')
            ->order_by('m.mnom')
            ->order_by('m.mprenom')
            ->get()->result_array();
    }

    /**
     * Configuration de mise en page par défaut — reproduit le layout statique du Lot 1.
     * Utilisée quand aucune configuration n'a été sauvegardée pour une saison.
     *
     * @return array
     */
    private function _default_layout() {
        return array(
            'version' => 1,
            'recto' => array(
                'variable_fields' => array(
                    array('id' => 'nom_club',      'enabled' => true,  'x' => 3.0,  'y' => 3.0,  'font' => 'helvetica', 'bold' => true,  'size' => 7, 'color' => array(0,0,0), 'align' => 'L', 'width' => 56.0),
                    array('id' => 'saison',        'enabled' => true,  'x' => 62.6, 'y' => 3.0,  'font' => 'helvetica', 'bold' => false, 'size' => 7, 'color' => array(0,0,0), 'align' => 'R', 'width' => 20.0),
                    array('id' => 'nom_prenom',    'enabled' => true,  'x' => 3.0,  'y' => 28.0, 'font' => 'helvetica', 'bold' => true,  'size' => 9, 'color' => array(0,0,0), 'align' => 'L', 'width' => 58.0),
                    array('id' => 'numero_membre', 'enabled' => true,  'x' => 3.0,  'y' => 36.0, 'font' => 'helvetica', 'bold' => false, 'size' => 7, 'color' => array(0,0,0), 'align' => 'L', 'width' => 58.0),
                    array('id' => 'activites',     'enabled' => false, 'x' => 3.0,  'y' => 42.0, 'font' => 'helvetica', 'bold' => false, 'size' => 6, 'color' => array(0,0,0), 'align' => 'L', 'width' => 58.0),
                    array('id' => 'numero_carte',  'enabled' => false, 'x' => 3.0,  'y' => 48.0, 'font' => 'helvetica', 'bold' => false, 'size' => 7, 'color' => array(0,0,0), 'align' => 'L', 'width' => 58.0),
                ),
                'static_fields' => array(),
                'photo' => array('enabled' => true, 'x' => 62.0, 'y' => 14.0, 'w' => 20.0, 'h' => 25.0),
            ),
            'verso' => array(
                'variable_fields' => array(
                    array('id' => 'nom_club',      'enabled' => false, 'x' => 3.0,  'y' => 3.0,  'font' => 'helvetica', 'bold' => true,  'size' => 7, 'color' => array(0,0,0), 'align' => 'L', 'width' => 56.0),
                    array('id' => 'saison',        'enabled' => false, 'x' => 62.6, 'y' => 3.0,  'font' => 'helvetica', 'bold' => false, 'size' => 7, 'color' => array(0,0,0), 'align' => 'R', 'width' => 20.0),
                    array('id' => 'nom_prenom',    'enabled' => false, 'x' => 3.0,  'y' => 28.0, 'font' => 'helvetica', 'bold' => true,  'size' => 9, 'color' => array(0,0,0), 'align' => 'L', 'width' => 58.0),
                    array('id' => 'numero_membre', 'enabled' => false, 'x' => 3.0,  'y' => 36.0, 'font' => 'helvetica', 'bold' => false, 'size' => 7, 'color' => array(0,0,0), 'align' => 'L', 'width' => 58.0),
                    array('id' => 'activites',     'enabled' => false, 'x' => 3.0,  'y' => 42.0, 'font' => 'helvetica', 'bold' => false, 'size' => 6, 'color' => array(0,0,0), 'align' => 'L', 'width' => 58.0),
                    array('id' => 'numero_carte',  'enabled' => false, 'x' => 3.0,  'y' => 48.0, 'font' => 'helvetica', 'bold' => false, 'size' => 7, 'color' => array(0,0,0), 'align' => 'L', 'width' => 58.0),
                ),
                'static_fields' => array(
                    array('text' => 'Le Président',   'x' => 3.0, 'y' => 32.0, 'font' => 'helvetica', 'bold' => false, 'size' => 6, 'color' => array(0,0,0), 'align' => 'L', 'width' => 40.0),
                    array('text' => '',               'x' => 3.0, 'y' => 36.0, 'font' => 'helvetica', 'bold' => true,  'size' => 7, 'color' => array(0,0,0), 'align' => 'L', 'width' => 50.0),
                ),
                'photo' => null,
            ),
        );
    }

    /**
     * Retourne la configuration de mise en page pour une année.
     * Lit le fichier JSON du répertoire configuration/ des fichiers déposés, ou retourne le layout par défaut.
     *
     * @param int $annee
     * @return array
     */
    public function get_layout($annee) {
        $cle = 'carte_layout_' . (int)$annee;
        $row = $this->db
            ->select('valeur')
            ->from('configuration')
            ->where('cle', $cle)
            ->get()->row_array();

        if ($row && !empty($row['valeur'])) {
            $path = gvv_file_path('uploads', $row['valeur']);
            if ($path !== null) {
                $decoded = json_decode(file_get_contents($path), true);
                if (is_array($decoded)) {
                    return $this->_normalize_layout($decoded);
                }
            }
        }
        return $this->_default_layout();
    }

    /**
     * Retire les champs variables obsolètes des layouts sauvegardés.
     * Appelé au chargement pour assurer la compatibilité ascendante.
     */
    private function _normalize_layout(array $layout) {
        $obsolete = array('nom_president');
        foreach (array('recto', 'verso') as $face) {
            if (!isset($layout[$face]['variable_fields'])) continue;
            $layout[$face]['variable_fields'] = array_values(array_filter(
                $layout[$face]['variable_fields'],
                function($f) use ($obsolete) {
                    return !in_array($f['id'], $obsolete, true);
                }
            ));
        }
        return $layout;
    }

    /**
     * Sauvegarde la configuration de mise en page pour une année.
     * Écrit un fichier JSON dans le répertoire configuration/ des fichiers déposés et le référence dans la table configuration.
     *
     * @param int   $annee
     * @param array $layout
     * @return bool false si le fichier n'a pas pu être écrit (rien n'est
     *              alors enregistré en base)
     */
    public function save_layout($annee, $layout) {
        $upload_dir = gvv_upload_path('configuration/');
        $filename = 'carte_layout_' . (int)$annee . '.json';
        $json = json_encode($layout, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        if (@file_put_contents($upload_dir . $filename, $json) === false) {
            return false;
        }

        $cle      = 'carte_layout_' . (int)$annee;
        $relative = gvv_file_ref('uploads', $upload_dir . $filename);
        $exists   = $this->db->where('cle', $cle)->count_all_results('configuration') > 0;
        if ($exists) {
            $this->db->where('cle', $cle)->update('configuration', array('valeur' => $relative));
        } else {
            $this->db->insert('configuration', array('cle' => $cle, 'valeur' => $relative));
        }
        return true;
    }

    /**
     * Indique si une année a déjà une configuration enregistrée
     * (mise en page ou fond recto/verso).
     *
     * @param int $annee
     * @return bool
     */
    public function has_config($annee) {
        $cles = array();
        foreach (array('layout', 'recto', 'verso') as $type) {
            $cles[] = 'carte_' . $type . '_' . (int)$annee;
        }
        return $this->db->where_in('cle', $cles)
            ->count_all_results('configuration') > 0;
    }

    /**
     * Configuration complète d'une année, prête à être exportée en JSON :
     * la mise en page (clés recto/verso) et, sous la clé 'fonds', les images
     * de fond présentes, encodées en base64.
     *
     * @param int $annee
     * @return array
     */
    public function export_config($annee) {
        $config = $this->get_layout($annee);
        $fonds  = array();
        foreach (array('recto', 'verso') as $face) {
            $path = $this->get_fond_path($annee, $face);
            if ($path === null || !is_file($path)) {
                continue;
            }
            $fonds[$face] = array(
                'data' => base64_encode(file_get_contents($path)),
            );
        }
        if ($fonds) {
            $config['fonds'] = $fonds;
        }
        return $config;
    }

    /**
     * Importe une configuration (produite par export_config, ou ancienne
     * mise en page seule) pour une année. Tout est vérifié avant d'écrire :
     * en cas d'erreur, rien n'est modifié.
     *
     * @param int   $annee
     * @param mixed $config       JSON décodé
     * @param bool  $avec_layout  false : n'enregistre que les fonds
     * @return array ['ok' => bool, 'error' => string, 'layout' => bool,
     *                'fonds' => string[]]
     */
    public function import_config($annee, $config, $avec_layout = true) {
        $echec = array('ok' => false, 'layout' => false, 'fonds' => array());
        $layout = is_array($config) ? $this->_sanitize_layout($config) : null;
        if ($layout === null) {
            return $echec + array('error' => 'structure');
        }

        $images = array();
        $fonds  = isset($config['fonds']) && is_array($config['fonds'])
            ? $config['fonds'] : array();
        foreach (array('recto', 'verso') as $face) {
            if (empty($fonds[$face]['data'])) {
                continue;
            }
            $contenu = base64_decode((string)$fonds[$face]['data'], true);
            if ($contenu === false || strlen($contenu) > 4 * 1024 * 1024) {
                return $echec + array('error' => 'image');
            }
            $info = @getimagesizefromstring($contenu);
            $types = array(IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg');
            if (!$info || !isset($types[$info[2]])) {
                return $echec + array('error' => 'image');
            }
            $images[$face] = array('contenu' => $contenu,
                                   'ext' => $types[$info[2]]);
        }

        // Fonds d'abord : un échec d'écriture laisse la mise en page intacte
        foreach ($images as $face => $image) {
            if (!$this->_save_fond_contenu($annee, $face, $image['contenu'],
                                           $image['ext'])) {
                return $echec + array('error' => 'ecriture');
            }
        }
        if ($avec_layout && !$this->save_layout($annee, $layout)) {
            return $echec + array('error' => 'ecriture');
        }
        return array('ok' => true, 'error' => '', 'layout' => $avec_layout,
                     'fonds' => array_keys($images));
    }

    /**
     * Mise en page reconstruite à partir d'un JSON importé, avec les mêmes
     * règles que le formulaire : nombres convertis, police, alignement et
     * champs variables pris dans des listes connues, couleur [r, g, b] bornée.
     *
     * @param array $config
     * @return array|null null si une face est inexploitable
     */
    private function _sanitize_layout(array $config) {
        $ids_connus = array('nom_club', 'saison', 'nom_prenom',
                            'numero_membre', 'activites', 'numero_carte');
        $layout = array('version' => 1);
        foreach (array('recto', 'verso') as $face) {
            $f = $config[$face] ?? null;
            if (!is_array($f)) {
                return null;
            }
            $variables = $f['variable_fields'] ?? array();
            $statiques = $f['static_fields'] ?? array();
            $photo     = $f['photo'] ?? null;
            if (!is_array($variables) || !is_array($statiques)
                || ($photo !== null && !is_array($photo))) {
                return null;
            }

            $layout[$face] = array('variable_fields' => array(),
                                   'static_fields' => array(),
                                   'photo' => null);
            foreach ($variables as $champ) {
                if (!is_array($champ)) {
                    return null;
                }
                $id = $champ['id'] ?? null;
                if (!is_string($id) || !in_array($id, $ids_connus, true)) {
                    continue; // champ obsolète ou inconnu
                }
                $layout[$face]['variable_fields'][] = array('id' => $id,
                    'enabled' => !empty($champ['enabled']))
                    + $this->_sanitize_texte($champ);
            }
            foreach ($statiques as $champ) {
                if (!is_array($champ) || !is_scalar($champ['text'] ?? '')) {
                    return null;
                }
                $layout[$face]['static_fields'][] = array(
                    'text' => (string)($champ['text'] ?? ''))
                    + $this->_sanitize_texte($champ);
            }
            if ($photo !== null) {
                $layout[$face]['photo'] = array(
                    'enabled' => !empty($photo['enabled']),
                    'x' => $this->_nombre($photo['x'] ?? 62),
                    'y' => $this->_nombre($photo['y'] ?? 14),
                    'w' => $this->_nombre($photo['w'] ?? 20),
                    'h' => $this->_nombre($photo['h'] ?? 25),
                );
            }
        }
        return $layout;
    }

    /** Position et style d'un champ texte, normalisés */
    private function _sanitize_texte(array $champ) {
        $couleur = $champ['color'] ?? null;
        $rgb = array(0, 0, 0);
        if (is_array($couleur) && count($couleur) === 3) {
            $rgb = array();
            foreach (array_values($couleur) as $c) {
                $rgb[] = max(0, min(255, (int)$this->_nombre($c)));
            }
        }
        $font  = $champ['font'] ?? '';
        $align = $champ['align'] ?? '';
        return array(
            'x'     => $this->_nombre($champ['x'] ?? 0),
            'y'     => $this->_nombre($champ['y'] ?? 0),
            'font'  => in_array($font, array('helvetica', 'times', 'courier'),
                                true) ? $font : 'helvetica',
            'bold'  => !empty($champ['bold']),
            'size'  => max(4, min(24, (int)$this->_nombre($champ['size'] ?? 7))),
            'color' => $rgb,
            'align' => in_array($align, array('L', 'C', 'R'), true)
                ? $align : 'L',
            'width' => $this->_nombre($champ['width'] ?? 60),
        );
    }

    /** Nombre lu dans le JSON ; toute autre valeur vaut 0 */
    private function _nombre($valeur) {
        return is_numeric($valeur) ? (float)$valeur : 0.0;
    }

    /**
     * Recopie la configuration (mise en page et fonds) d'une année sur une
     * autre. Seuls les éléments enregistrés pour l'année source sont copiés :
     * sans mise en page personnalisée, celle de l'année cible est conservée.
     *
     * @param int $source
     * @param int $cible
     * @return array voir import_config()
     */
    public function copy_config($source, $cible) {
        if (!$this->has_config($source)) {
            return array('ok' => false, 'error' => 'vide', 'layout' => false,
                         'fonds' => array());
        }
        $layout_enregistre = $this->db
            ->where('cle', 'carte_layout_' . (int)$source)
            ->count_all_results('configuration') > 0;
        return $this->import_config($cible, $this->export_config($source),
                                    $layout_enregistre);
    }

    /**
     * Écrit une image de fond et la référence dans la configuration. Retire
     * l'ancien fichier de cette année et de cette face s'il portait une
     * autre extension.
     *
     * @return bool false si le fichier n'a pas pu être écrit
     */
    private function _save_fond_contenu($annee, $face, $contenu, $ext) {
        $upload_dir = gvv_upload_path('configuration/');
        $chemin = $upload_dir . 'carte_' . $face . '_' . (int)$annee . '.' . $ext;

        $ancien = $this->get_fond_path($annee, $face);
        if (@file_put_contents($chemin, $contenu) === false) {
            return false;
        }
        if ($ancien !== null && $ancien !== $chemin && is_file($ancien)) {
            @unlink($ancien);
        }
        $this->save_fond_path($annee, $face, gvv_file_ref('uploads', $chemin));
        return true;
    }

    /**
     * Retourne la liste de tous les membres (actifs et inactifs) pour ajout manuel.
     *
     * @return array
     */
    public function get_all_membres() {
        return $this->db
            ->select('mlogin, mnom, mprenom, mnumero, actif')
            ->from('membres')
            ->order_by('mnom')
            ->order_by('mprenom')
            ->get()->result_array();
    }
}
