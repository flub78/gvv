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

    private $CI;

    public function __construct() {
        $this->CI = &get_instance();
        $this->CI->load->model('pages_model');
        $this->CI->load->library('Gvv_Authorization');
        $this->CI->load->helper('markdown');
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
            $cle = $r['translation_key'];
            $res[] = ($cle && $this->CI->lang->line($cle))
                ? $this->CI->lang->line($cle)
                : ($r['description'] ?: $r['nom']);
        }
        return $res;
    }
}
