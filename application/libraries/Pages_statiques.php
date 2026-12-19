<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

/**
 *    GVV Gestion vol à voile
 *    Copyright (C) 2011  Philippe Boissel & Frédéric Peignot
 *
 *    This program is free software: you can redistribute it and/or modify
 *    it under the terms of the GNU General Public License as published by
 *    the Free Software Foundation, either version 3 of the License, or
 *    (at your option) any later version.
 *
 * Pages statiques : règle d'accès et rendu.
 *
 * Seul point qui décide qui voit une page : lecture, images, exports, menu,
 * tableaux de bord et recherche passent tous par acces()
 * (doc/design_notes/pages_statiques_design.md §3).
 */
class Pages_statiques {

    /** La page peut être affichée */
    const OK = 'ok';
    /** Page inconnue, ou brouillon vu par un autre qu'un administrateur */
    const INTROUVABLE = 'introuvable';
    /** Page non publique demandée par un visiteur : il doit se connecter */
    const CONNEXION = 'connexion';
    /** Utilisateur connecté qui n'a aucun des rôles requis */
    const REFUS = 'refus';

    /** Nom de fichier acceptable pour une image jointe */
    const NOM_IMAGE = '/^[a-z0-9][a-z0-9._-]*$/i';

    /**
     * Types d'image acceptés, reconnus par leur contenu, et les extensions
     * admises pour chacun (la première est celle qu'on donne par défaut).
     * Le SVG est refusé : il peut contenir du script.
     */
    const TYPES_IMAGE = array(
        IMAGETYPE_PNG  => array('png'),
        IMAGETYPE_JPEG => array('jpg', 'jpeg'),
        IMAGETYPE_GIF  => array('gif'),
        IMAGETYPE_WEBP => array('webp'),
    );

    private $CI;

    public function __construct() {
        $this->CI = &get_instance();
        $this->CI->load->model('pages_model');
        $this->CI->load->library('Gvv_Authorization');
        $this->CI->load->helper('markdown');
        $this->CI->config->load('pages_statiques', TRUE);
    }

    /**
     * Décision d'accès d'un utilisateur à une page.
     *
     * @param array|null $page ligne de la table pages, NULL si inconnue
     * @param int|null $user_id utilisateur connecté, NULL pour un visiteur
     * @return string une des constantes OK, INTROUVABLE, CONNEXION, REFUS
     */
    public function acces($page, $user_id) {
        if (empty($page)) {
            return self::INTROUVABLE;
        }
        $auth = $this->CI->gvv_authorization;
        if ($user_id && $auth->has_role($user_id, 'club-admin', NULL)) {
            return self::OK;
        }
        if ($page['etat'] !== 'publiee') {
            return self::INTROUVABLE;
        }
        if ($page['acces'] === 'public') {
            return self::OK;
        }
        if (!$user_id) {
            return self::CONNEXION;
        }
        if ($page['acces'] === 'connectes') {
            return self::OK;
        }
        $roles = $this->CI->pages_model->roles($page['id']);
        // Rôle détenu dans une section quelconque
        return ($roles && $auth->has_any_role($user_id, $roles, NULL))
            ? self::OK : self::REFUS;
    }

    /**
     * La page peut-elle être montrée à cet utilisateur ?
     */
    public function peut_voir($page, $user_id) {
        return $this->acces($page, $user_id) === self::OK;
    }

    /**
     * HTML de la page : markdown rendu en mode sûr (pas de HTML brut ni de
     * script), images jointes citées par leur seul nom redirigées vers
     * l'adresse qui les sert, cases à cocher des listes rendues.
     */
    public function rendu(array $page) {
        $html = markdown((string) $page['markdown']);
        $slug = $page['slug'];
        $html = preg_replace_callback('/(<img\b[^>]*\bsrc=")([^"]*)(")/i',
            function ($m) use ($slug) {
                $src = html_entity_decode($m[2], ENT_QUOTES, 'UTF-8');
                if (!$this->est_nom_image($src)) {
                    return $m[0];
                }
                return $m[1] . htmlspecialchars($this->url_image($slug, $src),
                    ENT_QUOTES, 'UTF-8') . $m[3];
            }, $html);
        return preg_replace_callback('/<li>\[( |x|X)?\]\s*/',
            function ($m) {
                $coche = isset($m[1]) && strtolower($m[1]) === 'x';
                return '<li class="tache"><input type="checkbox" disabled'
                    . ($coche ? ' checked' : '') . '> ';
            }, $html);
    }

    /**
     * Nom simple d'image jointe : ni chemin, ni adresse, ni « .. ».
     */
    public function est_nom_image($nom) {
        return is_string($nom) && strpos($nom, '..') === FALSE
            && (bool) preg_match(self::NOM_IMAGE, $nom);
    }

    public function url_image($slug, $nom) {
        return site_url('pages/image/' . rawurlencode($slug) . '/'
            . rawurlencode($nom));
    }

    /**
     * Référence (type uploads) d'une image jointe, ou NULL si le nom n'est
     * pas un nom simple.
     */
    public function reference_image(array $page, $nom) {
        if (!$this->est_nom_image($nom)) {
            return NULL;
        }
        return 'pages/' . (int) $page['id'] . '/' . $nom;
    }

    /**
     * Répertoire des images d'une page (sous la racine des fichiers du club).
     */
    public function repertoire_images($page_id) {
        $this->CI->load->helper('gvv_paths');
        return rtrim(gvv_upload_path('pages/' . (int) $page_id), '/');
    }

    /**
     * Images jointes à une page, par nom.
     *
     * @return array[] nom, taille (octets), url
     */
    public function images(array $page) {
        $dir = $this->repertoire_images($page['id']);
        $res = array();
        if (!is_dir($dir)) {
            return $res;
        }
        foreach (scandir($dir) as $nom) {
            $chemin = $dir . '/' . $nom;
            if (!is_file($chemin) || !$this->est_nom_image($nom)) {
                continue;
            }
            $res[] = array(
                'nom' => $nom,
                'taille' => filesize($chemin),
                'url' => $this->url_image($page['slug'], $nom),
            );
        }
        return $res;
    }

    /**
     * Nom sous lequel une image téléversée est rangée : nom d'origine
     * normalisé (minuscules, sans accent ni espace) et extension conforme au
     * type réel du fichier.
     */
    public function nom_image($nom_origine, $type) {
        $info = pathinfo((string) $nom_origine);
        $base = Pages_model::normaliser_slug(
            isset($info['filename']) ? $info['filename'] : '');
        if ($base === '') {
            $base = 'image';
        }
        $ext = strtolower(isset($info['extension']) ? $info['extension'] : '');
        $admises = self::TYPES_IMAGE[$type];
        if (!in_array($ext, $admises, TRUE)) {
            $ext = $admises[0];
        }
        return $base . '.' . $ext;
    }

    /**
     * Ajoute une image téléversée à une page.
     *
     * Le type est reconnu par le contenu du fichier, pas par son nom. Une
     * image du même nom n'est pas remplacée : l'administrateur la supprime
     * d'abord, ce qui évite d'écraser par mégarde une image citée.
     *
     * @param array $page page
     * @param string $chemin fichier téléversé (temporaire)
     * @param string $nom_origine nom donné par le navigateur
     * @return array ['nom' => nom rangé] ou ['erreur' => clé de langue,
     *               'param' => complément du message]
     */
    public function ajouter_image(array $page, $chemin, $nom_origine) {
        if (!is_file($chemin) || filesize($chemin) === 0) {
            return array('erreur' => 'pages_image_absente', 'param' => '');
        }
        $max_ko = (int) $this->config_max_ko();
        if (filesize($chemin) > $max_ko * 1024) {
            return array('erreur' => 'pages_image_trop_grande',
                'param' => $max_ko);
        }
        $info = @getimagesize($chemin);
        $type = $info ? $info[2] : 0;
        if (!isset(self::TYPES_IMAGE[$type])) {
            return array('erreur' => 'pages_image_type', 'param' => '');
        }
        $nom = $this->nom_image($nom_origine, $type);
        $dir = $this->repertoire_images($page['id']);
        if (file_exists($dir . '/' . $nom)) {
            return array('erreur' => 'pages_image_existe', 'param' => $nom);
        }
        if (!is_dir($dir)) {
            if (!@mkdir($dir, 0770, TRUE)) {
                return array('erreur' => 'pages_image_ecriture', 'param' => '');
            }
            // Le répertoire reste modifiable par le groupe (sauvegardes,
            // maintenance) quel que soit l'umask du serveur
            @chmod($dir, 0770);
        }
        $cible = $dir . '/' . $nom;
        $ok = is_uploaded_file($chemin)
            ? move_uploaded_file($chemin, $cible) : copy($chemin, $cible);
        if (!$ok) {
            return array('erreur' => 'pages_image_ecriture', 'param' => '');
        }
        @chmod($cible, 0660);
        return array('nom' => $nom);
    }

    private function config_max_ko() {
        $max = $this->CI->config->item('pages_image_max_ko', 'pages_statiques');
        return $max ? $max : 5120;
    }

    /**
     * Supprime une image jointe.
     *
     * @return bool FALSE si le nom n'est pas celui d'une image de la page
     */
    public function supprimer_image(array $page, $nom) {
        if (!$this->est_nom_image($nom)) {
            return FALSE;
        }
        $chemin = $this->repertoire_images($page['id']) . '/' . $nom;
        return is_file($chemin) && unlink($chemin);
    }

    /**
     * Supprime une page, ses rôles, ses emplacements et ses images.
     */
    public function supprimer_page(array $page) {
        $dir = $this->repertoire_images($page['id']);
        if (is_dir($dir)) {
            foreach (scandir($dir) as $nom) {
                if (is_file($dir . '/' . $nom)) {
                    unlink($dir . '/' . $nom);
                }
            }
            @rmdir($dir);
        }
        // Rôles et emplacements suivent par clé étrangère (ON DELETE CASCADE)
        $this->CI->db->where('id', $page['id'])->delete('pages');
        return $this->CI->db->affected_rows() > 0;
    }

    /**
     * Rôles qu'on peut exiger pour lire une page : nom => libellé.
     */
    public function roles_disponibles() {
        $rows = $this->CI->db->order_by('display_order')
            ->get('types_roles')->result_array();
        $res = array();
        foreach ($rows as $r) {
            $res[$r['nom']] = $this->libelle_role($r);
        }
        return $res;
    }

    private function libelle_role(array $r) {
        $cle = $r['translation_key'];
        return ($cle && $this->CI->lang->line($cle))
            ? $this->CI->lang->line($cle)
            : ($r['description'] ?: $r['nom']);
    }

    /**
     * Libellés des rôles qui ont accès à une page, pour le message de refus.
     *
     * @return string[]
     */
    public function libelles_roles(array $page) {
        $noms = $this->CI->pages_model->roles($page['id']);
        if (!$noms) {
            return array();
        }
        $rows = $this->CI->db->where_in('nom', $noms)
            ->order_by('display_order')->get('types_roles')->result_array();
        $res = array();
        foreach ($rows as $r) {
            $res[] = $this->libelle_role($r);
        }
        return $res;
    }
}
