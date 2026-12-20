<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

$CI = &get_instance();
$CI->load->model('common_model');

/**
 * Pages statiques : accès aux tables pages et pages_roles.
 *
 * Aucune règle métier ici (accès, rendu, fichiers) : elles sont dans la
 * bibliothèque Pages_statiques (doc/design_notes/pages_statiques_design.md).
 */
class Pages_model extends Common_Model {
    public $table = 'pages';
    protected $primary_key = 'id';

    /**
     * Mots que le slug ne peut pas prendre : ce sont les actions de
     * l'adresse pages/<action>/… (config/routes.php).
     */
    const RESERVES = array('index', 'voir', 'image', 'markdown', 'pdf',
        'archive', 'procedure');

    /**
     * Exécute $f avec une connexion utf8mb4 : le markdown et le titre
     * peuvent contenir des caractères sur 4 octets (emoji) que la
     * connexion utf8 de GVV refuse à l'écriture et altère à la lecture.
     * La connexion est rendue dans son état d'origine. Utilisée aussi par
     * pages_emplacements_model.
     */
    public function en_utf8mb4(callable $f) {
        $avant = $this->db->query('SELECT @@character_set_client AS cs')
            ->row()->cs;
        $this->db->query('SET NAMES utf8mb4');
        try {
            return $f();
        } finally {
            $this->db->query('SET NAMES ' . $avant);
        }
    }

    /**
     * Page par son slug, ou NULL.
     */
    public function get_by_slug($slug) {
        return $this->en_utf8mb4(function () use ($slug) {
            $row = $this->db->where('slug', (string) $slug)
                ->get($this->table)->row_array();
            return $row ?: NULL;
        });
    }

    /**
     * Page reprise d'une procédure, ou NULL.
     */
    public function get_by_procedure($procedure_id) {
        return $this->en_utf8mb4(function () use ($procedure_id) {
            $row = $this->db->where('procedure_id', (int) $procedure_id)
                ->get($this->table)->row_array();
            return $row ?: NULL;
        });
    }

    public function get_by_id($keyid, $keyvalue) {
        return $this->en_utf8mb4(function () use ($keyid, $keyvalue) {
            return parent::get_by_id($keyid, $keyvalue);
        });
    }

    public function create($data) {
        return $this->en_utf8mb4(function () use ($data) {
            return parent::create($data);
        });
    }

    public function update($keyid, $data, $keyvalue = '') {
        return $this->en_utf8mb4(function () use ($keyid, $data, $keyvalue) {
            return parent::update($keyid, $data, $keyvalue);
        });
    }

    /**
     * Liste pour l'administration, triée par titre, avec le nombre de
     * rattachements de chaque page.
     */
    public function select_page($per_page = 0, $premier = 0, $selection = array()) {
        $this->db->select('pages.id, pages.slug, pages.titre, pages.etat,'
            . ' pages.acces, pages.updated_at, pages.updated_by,'
            . ' COUNT(pages_emplacements.id) AS nb_emplacements', FALSE)
            ->from($this->table)
            ->join('pages_emplacements',
                'pages_emplacements.page_id = pages.id', 'left')
            ->group_by('pages.id')
            ->order_by('pages.titre', 'ASC');
        if (!empty($selection)) {
            $this->db->where($selection);
        }
        if ($per_page > 0) {
            $this->db->limit($per_page, $premier);
        }
        return $this->en_utf8mb4(function () {
            return $this->db->get()->result_array();
        });
    }

    /**
     * Pages publiées qui n'ont aucun emplacement (ni menu, ni tableau de
     * bord), triées par titre.
     */
    public function sans_emplacement() {
        return $this->en_utf8mb4(function () {
            return $this->db->select('pages.*')
                ->from($this->table)
                ->join('pages_emplacements',
                    'pages_emplacements.page_id = pages.id', 'left')
                ->where('pages.etat', 'publiee')
                ->where('pages_emplacements.id IS NULL', NULL, FALSE)
                ->order_by('pages.titre')
                ->get()->result_array();
        });
    }

    /**
     * Slug normalisé (minuscules, lettres et chiffres séparés par des
     * tirets, accents retirés) et libre ; un suffixe -2, -3… est ajouté si
     * besoin.
     *
     * @param string $texte titre ou slug proposé
     * @param int $sauf_id page à ignorer (celle qu'on modifie)
     */
    public function slug_libre($texte, $sauf_id = 0) {
        $base = self::normaliser_slug($texte);
        if ($base === '') {
            $base = 'page';
        } elseif (in_array($base, self::RESERVES, TRUE)) {
            $base .= '-page';
        }
        $slug = $base;
        $suffixe = 2;
        while ($this->slug_pris($slug, $sauf_id)) {
            $slug = $base . '-' . $suffixe++;
        }
        return $slug;
    }

    /**
     * Forme normalisée d'un slug, sans garantie d'unicité.
     */
    public static function normaliser_slug($texte) {
        $texte = (string) $texte;
        $ascii = function_exists('iconv')
            ? @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $texte) : $texte;
        if ($ascii === FALSE) {
            $ascii = $texte;
        }
        $slug = strtolower(preg_replace('/[^A-Za-z0-9]+/', '-', $ascii));
        return substr(trim($slug, '-'), 0, 100);
    }

    private function slug_pris($slug, $sauf_id) {
        $this->db->from($this->table)->where('slug', $slug);
        if ($sauf_id) {
            $this->db->where('id !=', (int) $sauf_id);
        }
        return $this->db->count_all_results() > 0;
    }

    /**
     * Noms des rôles qui ont accès à la page.
     *
     * @return string[]
     */
    public function roles($page_id) {
        $rows = $this->db->select('role')->where('page_id', (int) $page_id)
            ->order_by('role')->get('pages_roles')->result_array();
        return array_column($rows, 'role');
    }

    /**
     * Remplace les rôles qui ont accès à la page.
     *
     * @param string[] $roles noms de types_roles
     */
    public function definir_roles($page_id, array $roles) {
        $page_id = (int) $page_id;
        $now = date('Y-m-d H:i:s');
        $qui = $this->current_username();
        $this->db->trans_start();
        $this->db->where('page_id', $page_id)->delete('pages_roles');
        foreach (array_unique(array_filter($roles, 'strlen')) as $role) {
            $this->db->insert('pages_roles', array(
                'page_id'    => $page_id,
                'role'       => $role,
                'created_at' => $now,
                'updated_at' => $now,
                'created_by' => $qui,
                'updated_by' => $qui,
            ));
        }
        $this->db->trans_complete();
        return $this->db->trans_status();
    }
}
