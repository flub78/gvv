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

    /**
     * Menus de la barre qui peuvent recevoir des pages : clé => clé de
     * langue du libellé du menu (ou libellé tel quel si la clé n'existe
     * pas). Liste fermée : un menu se désigne par sa clé, jamais par son
     * libellé, qui est traduit ou propre au club.
     */
    const MENUS = array(
        'gestion'         => 'gvv_menu_admin',
        'vols_decouverte' => 'gvv_menu_vols_decouverte',
        'membres'         => 'gvv_menu_membres',
        'planeurs'        => 'gvv_menu_glider',
        'avions'          => 'gvv_menu_airplane',
        'compta'          => 'gvv_menu_accounting',
        'ecritures'       => 'gvv_menu_entries',
        'aide'            => 'Aide',
        'dev'             => 'Dev',
    );

    /**
     * Menus affichés à tous les membres connectés : pour les autres,
     * l'écran des rattachements prévient l'administrateur.
     */
    const MENUS_OUVERTS = array('membres', 'aide');

    /**
     * Tableaux de bord : valeur des raccourcis => clé de langue du titre.
     */
    const TABLEAUX_DE_BORD = array(
        'user'        => 'db_section_personal',
        'flights'     => 'db_section_flights',
        'treasurer'   => 'db_section_treasury',
        'formation'   => 'db_section_training',
        'maintenance' => 'db_section_maintenance',
        'admin_club'  => 'db_section_admin_club',
        'admin_sys'   => 'db_section_admin_sys',
        'dev'         => 'db_section_dev',
    );

    /** Icône et couleur par défaut d'une entrée de menu ou d'une carte */
    const ICONE_DEFAUT = 'fa-file-alt';
    const COULEUR_DEFAUT = 'text-primary';

    /** Couleurs proposées (classes Bootstrap) */
    const COULEURS = array('text-primary', 'text-secondary', 'text-success',
        'text-danger', 'text-warning', 'text-info', 'text-dark');

    /** Entrées de menu visibles, par clé de menu, calculées une fois */
    private $entrees_menu = NULL;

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
        $slug = $page['slug'];
        $html = $this->images_reecrites($page, function ($nom) use ($slug) {
            return $this->url_image($slug, $nom);
        });
        return $this->cases_a_cocher($html, function ($coche) {
            return '<li class="tache"><input type="checkbox" disabled'
                . ($coche ? ' checked' : '') . '> ';
        });
    }

    /**
     * Remplace chaque élément de liste commençant par « [ ] » ou « [x] »
     * par ce que $case en fait.
     *
     * @param callable $case reçoit l'état coché et le rang de la case
     *                       (à partir de 1)
     */
    private function cases_a_cocher($html, callable $case) {
        $n = 0;
        return preg_replace_callback('/<li>\[( |x|X)?\]\s*/',
            function ($m) use ($case, &$n) {
                return $case(isset($m[1]) && strtolower($m[1]) === 'x', ++$n);
            }, $html);
    }

    /**
     * Markdown rendu, chaque image jointe citée par son nom remplacée par
     * ce que $src en fait ; les autres images sont laissées telles quelles.
     */
    private function images_reecrites(array $page, callable $src) {
        $html = markdown((string) $page['markdown']);
        return preg_replace_callback('/(<img\b[^>]*\bsrc=")([^"]*)(")/i',
            function ($m) use ($src) {
                $nom = html_entity_decode($m[2], ENT_QUOTES, 'UTF-8');
                if (!$this->est_nom_image($nom)) {
                    return $m[0];
                }
                return $m[1] . htmlspecialchars($src($nom), ENT_QUOTES,
                    'UTF-8') . $m[3];
            }, $html);
    }

    /**
     * Largeur maximale d'une image dans le PDF, en points (A4 moins les
     * marges)
     */
    const PDF_LARGEUR_MAX = 500;

    /**
     * HTML de la page pour TCPDF : images jointes intégrées au HTML (TCPDF
     * refuse les chemins locaux) et ramenées à la largeur de la page, cases
     * à cocher en champs de formulaire du PDF.
     */
    public function rendu_pdf(array $page) {
        $dir = $this->repertoire_images($page['id']);
        $html = $this->images_reecrites($page, function ($nom) use ($dir) {
            return $dir . '/' . $nom;
        });
        // Une image absente ferait échouer TCPDF : elle est retirée ; une
        // image trop large est réduite
        $html = preg_replace_callback('/<img\b[^>]*>/i', function ($m) use ($dir) {
            if (!preg_match('/\bsrc="([^"]*)"/i', $m[0], $s)) {
                return '';
            }
            $chemin = html_entity_decode($s[1], ENT_QUOTES, 'UTF-8');
            if (strpos($chemin, $dir . '/') !== 0) {
                return ''; // image externe : pas de téléchargement
            }
            $info = is_file($chemin) ? @getimagesize($chemin) : FALSE;
            if (!$info) {
                return '';
            }
            list($l, $h) = $info;
            if ($l > self::PDF_LARGEUR_MAX) {
                $h = (int) round($h * self::PDF_LARGEUR_MAX / $l);
                $l = self::PDF_LARGEUR_MAX;
            }
            return '<img src="@' . base64_encode(file_get_contents($chemin))
                . '" width="' . (int) $l . '" height="' . (int) $h . '">';
        }, $html);
        // Tableaux bordés, comme à l'écran
        $html = str_replace('<table>',
            '<table border="1" cellpadding="3">', $html);
        return $this->cases_a_cocher($html, function ($coche, $n) {
            return '<li><input type="checkbox" name="case_' . $n
                . '" value="1"' . ($coche ? ' checked="checked"' : '') . '> ';
        });
    }

    /**
     * La page en PDF, titre en tête.
     *
     * @return string contenu du PDF
     */
    public function pdf(array $page) {
        require_once APPPATH . 'third_party/tcpdf/tcpdf.php';
        $club = (string) $this->CI->config->item('nom_club');
        $pdf = new TCPDF('P', 'mm', 'A4', TRUE, 'UTF-8', FALSE);
        $pdf->SetCreator($club);
        $pdf->SetAuthor($club);
        $pdf->SetTitle($page['titre']);
        $pdf->setPrintHeader(FALSE);
        $pdf->setPrintFooter(FALSE);
        $pdf->SetMargins(15, 15, 15);
        $pdf->SetAutoPageBreak(TRUE, 15);
        $pdf->AddPage();
        // DejaVu couvre les accents et la plupart des symboles
        $pdf->SetFont('dejavusans', '', 10);
        $pdf->writeHTML('<h1>' . htmlspecialchars($page['titre'], ENT_QUOTES,
            'UTF-8') . '</h1>' . $this->rendu_pdf($page),
            TRUE, FALSE, TRUE, FALSE, '');
        return $pdf->Output('', 'S');
    }

    /** Format et version du page.json des archives */
    const ARCHIVE_FORMAT = 'gvv-page';
    const ARCHIVE_VERSION = 1;

    /**
     * Archive zip à plat de la page : <slug>.md, les images jointes et
     * page.json. Le markdown cite les images par leur nom : décompressée,
     * l'archive s'affiche telle quelle dans un lecteur de markdown.
     *
     * @return string|null chemin d'un fichier temporaire, à supprimer par
     *                     l'appelant ; NULL si l'archive n'a pas pu être créée
     */
    public function archive(array $page) {
        $this->CI->load->helper('gvv_paths');
        $tmp = tempnam(gvv_tmp_path(), 'gvv-page-');
        $zip = new ZipArchive();
        if ($tmp === FALSE
            || $zip->open($tmp, ZipArchive::OVERWRITE) !== TRUE) {
            return NULL;
        }
        $zip->addFromString($page['slug'] . '.md', (string) $page['markdown']);
        $dir = $this->repertoire_images($page['id']);
        foreach ($this->images($page) as $img) {
            $zip->addFile($dir . '/' . $img['nom'], $img['nom']);
        }
        $zip->addFromString('page.json', json_encode(array(
            'format' => self::ARCHIVE_FORMAT,
            'version' => self::ARCHIVE_VERSION,
            'titre' => $page['titre'],
            'slug' => $page['slug'],
        ), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        if (!$zip->close()) {
            @unlink($tmp);
            return NULL;
        }
        return $tmp;
    }

    /** Nombre maximal d'entrées d'une archive importée */
    const IMPORT_MAX_ENTREES = 200;
    /** Taille maximale du markdown d'une archive importée, en octets */
    const IMPORT_MAX_MARKDOWN = 1048576;

    /**
     * Lit et valide une archive de page, sans rien écrire.
     *
     * L'archive n'est jamais décompressée telle quelle : chaque entrée est
     * contrôlée par son nom (à plat, sans répertoire ni « .. ») puis lue
     * en mémoire, sa lecture étant bornée quelle que soit la taille
     * annoncée par l'archive.
     *
     * @param string $chemin fichier zip
     * @return array ['titre', 'slug', 'markdown', 'images' => nom => octets]
     *               ou ['erreur' => clé de langue, 'param' => complément]
     */
    public function lire_archive($chemin) {
        $refus = function ($cle, $param = '') {
            return array('erreur' => $cle, 'param' => $param);
        };
        $zip = new ZipArchive();
        if (!is_file($chemin) || $zip->open($chemin) !== TRUE) {
            return $refus('pages_import_illisible');
        }
        try {
            if ($zip->numFiles > self::IMPORT_MAX_ENTREES) {
                return $refus('pages_import_trop_entrees',
                    self::IMPORT_MAX_ENTREES);
            }
            $max_image = (int) $this->config_max_ko() * 1024;
            $budget = $this->config_import_max_ko() * 1024;
            $description = NULL;
            $markdown = NULL;
            $images = array();
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $nom = (string) $zip->getNameIndex($i);
                if (!$this->est_nom_image($nom)) {
                    // Répertoire, chemin, « .. » ou nom inattendu
                    return $refus('pages_import_entree', $nom);
                }
                if ($nom === 'page.json') {
                    $description = $this->lire_entree($zip, $i, 65536);
                    $budget -= strlen((string) $description);
                    continue;
                }
                if (strtolower(pathinfo($nom, PATHINFO_EXTENSION)) === 'md') {
                    if ($markdown !== NULL) {
                        return $refus('pages_import_plusieurs_md');
                    }
                    $markdown = $this->lire_entree($zip, $i,
                        self::IMPORT_MAX_MARKDOWN);
                    if ($markdown === FALSE) {
                        return $refus('pages_import_md_trop_grand');
                    }
                    $budget -= strlen($markdown);
                    continue;
                }
                // Chaque image est bornée, et leur total aussi : tout le
                // contenu est gardé en mémoire jusqu'à l'écriture
                $octets = $this->lire_entree($zip, $i,
                    max(0, min($max_image, $budget)));
                if ($octets === FALSE) {
                    return $budget < $max_image
                        ? $refus('pages_import_trop_volumineuse',
                            $this->config_import_max_ko() / 1024)
                        : $refus('pages_import_image_trop_grande', $nom);
                }
                $budget -= strlen($octets);
                $info = @getimagesizefromstring($octets);
                $type = $info ? $info[2] : 0;
                $ext = strtolower(pathinfo($nom, PATHINFO_EXTENSION));
                if (!isset(self::TYPES_IMAGE[$type])
                    || !in_array($ext, self::TYPES_IMAGE[$type], TRUE)) {
                    return $refus('pages_import_pas_image', $nom);
                }
                $images[$nom] = $octets;
            }
        } finally {
            $zip->close();
        }

        $json = is_string($description) ? json_decode($description, TRUE)
            : NULL;
        if (!is_array($json) || !isset($json['format'])
            || $json['format'] !== self::ARCHIVE_FORMAT) {
            return $refus('pages_import_format');
        }
        if (!isset($json['version']) || !is_int($json['version'])
            || $json['version'] > self::ARCHIVE_VERSION) {
            return $refus('pages_import_version');
        }
        if ($markdown === NULL) {
            return $refus('pages_import_sans_md');
        }
        if (!mb_check_encoding($markdown, 'UTF-8')) {
            return $refus('pages_import_encodage');
        }
        $titre = isset($json['titre']) && is_string($json['titre'])
            ? trim($json['titre']) : '';
        if ($titre === '' || !mb_check_encoding($titre, 'UTF-8')) {
            return $refus('pages_import_sans_titre');
        }
        return array(
            'titre' => mb_substr($titre, 0, 255),
            'slug' => isset($json['slug']) && is_string($json['slug'])
                ? $json['slug'] : '',
            'markdown' => $markdown,
            'images' => $images,
        );
    }

    /**
     * Contenu d'une entrée, ou FALSE s'il dépasse $max octets.
     */
    private function lire_entree(ZipArchive $zip, $index, $max) {
        $contenu = $zip->getFromIndex($index, $max + 1);
        if ($contenu === FALSE || strlen($contenu) > $max) {
            return FALSE;
        }
        return $contenu;
    }

    /**
     * Crée une page à partir d'une archive exportée : brouillon réservé
     * aux administrateurs du club, sans emplacement. Rien n'est créé si
     * l'archive est refusée ou si l'écriture échoue.
     *
     * @param string $chemin fichier zip
     * @return array ['page' => page créée, 'slug_voulu' => adresse de
     *               l'archive] ou ['erreur' => clé de langue, 'param']
     */
    public function importer($chemin) {
        $contenu = $this->lire_archive($chemin);
        if (isset($contenu['erreur'])) {
            return $contenu;
        }
        $model = $this->CI->pages_model;
        $voulu = Pages_model::normaliser_slug(
            $contenu['slug'] !== '' ? $contenu['slug'] : $contenu['titre']);
        $id = $model->create(array(
            'titre' => $contenu['titre'],
            'slug' => $model->slug_libre($voulu),
            'markdown' => $contenu['markdown'],
            'etat' => 'brouillon',
            'acces' => 'roles',
        ));
        if (!$id) {
            return array('erreur' => 'pages_import_ecriture', 'param' => '');
        }
        $model->definir_roles($id, array('club-admin'));
        $page = $model->get_by_id('id', $id);
        if ($contenu['images']) {
            $dir = $this->repertoire_images($id);
            $ok = is_dir($dir) || @mkdir($dir, 0770, TRUE);
            @chmod($dir, 0770);
            foreach ($contenu['images'] as $nom => $octets) {
                if (!$ok || file_put_contents($dir . '/' . $nom, $octets)
                    !== strlen($octets)) {
                    $ok = FALSE;
                    break;
                }
                @chmod($dir . '/' . $nom, 0660);
            }
            if (!$ok) {
                $this->supprimer_page($page);
                return array('erreur' => 'pages_import_ecriture',
                    'param' => '');
            }
        }
        return array('page' => $page, 'slug_voulu' => $voulu);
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
     * Taille maximale du contenu décompressé d'une archive importée, en Ko
     */
    private function config_import_max_ko() {
        $max = $this->CI->config->item('pages_import_max_ko',
            'pages_statiques');
        return $max ? (int) $max : 51200;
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
     * Menus qui peuvent recevoir une page : clé => libellé.
     */
    public function menus() {
        $this->CI->lang->load('gvv');
        $res = array();
        foreach (self::MENUS as $cle => $libelle) {
            $ligne = $this->CI->lang->line($libelle, FALSE);
            $res[$cle] = $ligne ? $ligne : $libelle;
        }
        return $res;
    }

    /**
     * Le menu n'est-il affiché qu'à une partie des membres ?
     */
    public function menu_reserve($menu) {
        return !in_array($menu, self::MENUS_OUVERTS, TRUE);
    }

    /**
     * Tableaux de bord qui peuvent recevoir une carte : valeur => titre.
     */
    public function tableaux_de_bord() {
        $this->CI->lang->load('tableaux_de_bord');
        $res = array();
        foreach (self::TABLEAUX_DE_BORD as $cle => $libelle) {
            $ligne = $this->CI->lang->line($libelle);
            $res[$cle] = $ligne ? $ligne : $cle;
        }
        return $res;
    }

    /**
     * Les tables des pages existent-elles ? La navigation (menu, tableaux
     * de bord, recherche) s'affiche aussi pour une base pas encore migrée,
     * par exemple celle d'un autre club hébergé.
     */
    private function tables_presentes() {
        return $this->CI->db->table_exists('pages_emplacements');
    }

    /**
     * Utilisateur connecté, NULL pour un visiteur.
     */
    public function utilisateur() {
        $auth = $this->CI->dx_auth;
        return $auth->is_logged_in() ? $auth->get_user_id() : NULL;
    }

    /**
     * La page d'un emplacement (lu avec sa page) est-elle à montrer dans la
     * navigation ? Seules les pages publiées y figurent, même pour
     * l'administrateur, qui retrouve ses brouillons dans la liste des pages.
     */
    private function navigable(array $ligne, $user_id) {
        if ($ligne['etat'] !== 'publiee') {
            return FALSE;
        }
        $page = array('id' => $ligne['page_id'], 'etat' => $ligne['etat'],
            'acces' => $ligne['acces']);
        return $this->peut_voir($page, $user_id);
    }

    /**
     * Entrées d'un menu que l'utilisateur courant peut ouvrir.
     *
     * Toutes les entrées de menu sont lues en une requête, à la première
     * demande : la barre de menu appelle cette méthode pour chaque menu.
     *
     * @return array[] libelle, url, icone, couleur
     */
    public function entrees_menu($menu) {
        if ($this->entrees_menu === NULL) {
            $this->entrees_menu = array();
            if (!$this->tables_presentes()) {
                return array();
            }
            $this->CI->load->model('pages_emplacements_model');
            $user_id = $this->utilisateur();
            foreach ($this->CI->pages_emplacements_model->des_menus() as $l) {
                if (!$this->navigable($l, $user_id)) {
                    continue;
                }
                $this->entrees_menu[$l['menu']][] = array(
                    'libelle' => $l['libelle'],
                    'url' => site_url('pages/' . $l['slug']),
                    'icone' => $l['icone'] ?: self::ICONE_DEFAUT,
                    'couleur' => $l['couleur'] ?: self::COULEUR_DEFAUT,
                );
            }
        }
        return isset($this->entrees_menu[$menu])
            ? $this->entrees_menu[$menu] : array();
    }

    /**
     * Cartes des pages d'un tableau de bord visibles par l'utilisateur
     * courant, au format des raccourcis de tableau de bord.
     *
     * @return array[] comme les lignes de dashboard_shortcuts
     */
    public function cartes($tableau) {
        if (!$this->tables_presentes()) {
            return array();
        }
        $this->CI->load->model('pages_emplacements_model');
        $user_id = $this->utilisateur();
        $res = array();
        $lignes = $this->CI->pages_emplacements_model
            ->du_tableau_de_bord($tableau);
        foreach ($lignes as $l) {
            if (!$this->navigable($l, $user_id)) {
                continue;
            }
            $res[] = array(
                'title_key' => '',
                'title' => $l['libelle'],
                'description_key' => '',
                'description' => $l['titre'] !== $l['libelle']
                    ? $l['titre'] : '',
                'url' => 'pages/' . $l['slug'],
                'icon' => $l['icone'] ?: self::ICONE_DEFAUT,
                'color' => $l['couleur'] ?: self::COULEUR_DEFAUT,
                'section' => (string) $l['rubrique'],
            );
        }
        return $res;
    }

    /**
     * Pages publiées, sans emplacement, que l'utilisateur courant peut
     * lire : la recherche du menu est le seul moyen de les trouver.
     *
     * @return array[] titre, url
     */
    public function pages_sans_emplacement() {
        if (!$this->tables_presentes()) {
            return array();
        }
        $user_id = $this->utilisateur();
        $res = array();
        foreach ($this->CI->pages_model->sans_emplacement() as $p) {
            if ($this->peut_voir($p, $user_id)) {
                $res[] = array('titre' => $p['titre'],
                    'url' => site_url('pages/' . $p['slug']));
            }
        }
        return $res;
    }

    /**
     * Valide et normalise un emplacement saisi par l'administrateur.
     *
     * @param array $saisie type, menu, tableau_de_bord, rubrique, libelle,
     *                      icone, couleur, ordre
     * @return array ['donnees' => ligne à enregistrer] ou
     *               ['erreurs' => clés de langue]
     */
    public function valider_emplacement(array $saisie) {
        $val = function ($cle) use ($saisie) {
            return isset($saisie[$cle]) ? trim((string) $saisie[$cle]) : '';
        };
        $erreurs = array();
        $type = $val('type') === 'tableau_de_bord' ? 'tableau_de_bord' : 'menu';
        $donnees = array(
            'type' => $type,
            'menu' => NULL,
            'tableau_de_bord' => NULL,
            'rubrique' => NULL,
            'libelle' => mb_substr($val('libelle'), 0, 100),
            'icone' => NULL,
            'couleur' => NULL,
            'ordre' => (int) $val('ordre'),
        );
        if ($type === 'menu') {
            if (!isset(self::MENUS[$val('menu')])) {
                $erreurs[] = 'pages_emplacement_menu_requis';
            } else {
                $donnees['menu'] = $val('menu');
            }
        } else {
            if (!isset(self::TABLEAUX_DE_BORD[$val('tableau_de_bord')])) {
                $erreurs[] = 'pages_emplacement_tableau_requis';
            } else {
                $donnees['tableau_de_bord'] = $val('tableau_de_bord');
            }
            $rubrique = mb_substr($val('rubrique'), 0, 100);
            $donnees['rubrique'] = $rubrique !== '' ? $rubrique : NULL;
        }
        if ($donnees['libelle'] === '') {
            $erreurs[] = 'pages_emplacement_libelle_requis';
        }
        $icone = $val('icone');
        if ($icone !== '') {
            // « fas fa-book » ou « fa-book » : on garde la classe fa-*
            $icone = preg_replace('/^fa[srb]?\s+/', '', $icone);
            if (!preg_match('/^fa-[a-z0-9-]{1,46}$/', $icone)) {
                $erreurs[] = 'pages_emplacement_icone_invalide';
            } else {
                $donnees['icone'] = $icone;
            }
        }
        $couleur = $val('couleur');
        if ($couleur !== '') {
            if (!in_array($couleur, self::COULEURS, TRUE)) {
                $erreurs[] = 'pages_emplacement_couleur_invalide';
            } else {
                $donnees['couleur'] = $couleur;
            }
        }
        return $erreurs ? array('erreurs' => $erreurs, 'donnees' => $donnees)
            : array('donnees' => $donnees);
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
