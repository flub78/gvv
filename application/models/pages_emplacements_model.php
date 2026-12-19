<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

$CI = &get_instance();
$CI->load->model('common_model');
$CI->load->model('pages_model');

/**
 * Pages statiques : entrées de menu et cartes de tableau de bord.
 *
 * Les lignes sont rendues sans filtrage : le contrôle d'accès est fait par
 * la bibliothèque Pages_statiques, qui joint la page à chaque emplacement.
 */
class Pages_emplacements_model extends Common_Model {
    public $table = 'pages_emplacements';
    protected $primary_key = 'id';

    public function __construct() {
        parent::__construct();
        $this->load->model('pages_model');
    }

    /** Requête en utf8mb4 : libellés et titres peuvent contenir des emoji */
    private function lire(callable $f) {
        return $this->pages_model->en_utf8mb4($f);
    }

    public function create($data) {
        return $this->lire(function () use ($data) {
            return parent::create($data);
        });
    }

    public function update($keyid, $data, $keyvalue = '') {
        return $this->lire(function () use ($keyid, $data, $keyvalue) {
            return parent::update($keyid, $data, $keyvalue);
        });
    }

    /**
     * Emplacements d'une page, dans l'ordre d'affichage.
     */
    public function de_la_page($page_id) {
        return $this->lire(function () use ($page_id) {
            return $this->db->where('page_id', (int) $page_id)
                ->order_by('type')->order_by('ordre')
                ->get($this->table)->result_array();
        });
    }

    /**
     * Entrées placées dans un menu, avec leur page.
     */
    public function du_menu($menu) {
        return $this->lire(function () use ($menu) {
            return $this->avec_page()
                ->where('pages_emplacements.type', 'menu')
                ->where('pages_emplacements.menu', (string) $menu)
                ->order_by('pages_emplacements.ordre')
                ->order_by('pages_emplacements.libelle')
                ->get()->result_array();
        });
    }

    /**
     * Cartes placées sur un tableau de bord, avec leur page.
     */
    public function du_tableau_de_bord($tableau) {
        return $this->lire(function () use ($tableau) {
            return $this->avec_page()
                ->where('pages_emplacements.type', 'tableau_de_bord')
                ->where('pages_emplacements.tableau_de_bord', (string) $tableau)
                ->order_by('pages_emplacements.rubrique')
                ->order_by('pages_emplacements.ordre')
                ->get()->result_array();
        });
    }

    private function avec_page() {
        return $this->db
            ->select('pages_emplacements.*, pages.slug, pages.titre,'
                . ' pages.etat, pages.acces')
            ->from($this->table)
            ->join('pages', 'pages.id = pages_emplacements.page_id');
    }
}
