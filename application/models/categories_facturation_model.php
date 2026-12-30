<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

$CI = &get_instance();
$CI->load->model('common_model');

/**
 * Catégories de facturation des membres (CU3).
 *
 * Une catégorie qui a un rôle a un sens pour GVV : elle peut être renommée,
 * mais pas supprimée. affecter() est le seul endroit où la catégorie d'un
 * membre change (EF20a).
 */
class Categories_facturation_model extends Common_Model {
    public $table = 'categories_facturation';
    protected $primary_key = 'id';

    /** @return array catégories, avec le nombre de membres qui les portent */
    public function lister() {
        return $this->db->query('SELECT c.*, COUNT(m.mlogin) AS membres
            FROM categories_facturation c
            LEFT JOIN membres m ON m.categorie_facturation = c.id
            GROUP BY c.id ORDER BY c.nom')->result_array();
    }

    /** @return array membres qui ont une catégorie */
    public function membres() {
        return $this->db->select('mlogin, mnom, mprenom,
                categorie_facturation')
            ->where('categorie_facturation IS NOT NULL')
            ->order_by('mnom, mprenom')->get('membres')->result_array();
    }

    /** @return array login => nom de tous les membres */
    public function pilotes() {
        $noms = array();
        foreach ($this->db->select('mlogin, mnom, mprenom')
            ->order_by('mnom, mprenom')->get('membres')->result_array()
            as $m) {
            $noms[$m['mlogin']] = $m['mnom'] . ' ' . $m['mprenom'];
        }
        return $noms;
    }

    public function creer($valeurs) {
        $this->exiger($this->db->insert($this->table, $valeurs + array(
            'created_at' => date('Y-m-d H:i:s'),
            'created_by' => $this->current_username())));
        return (int) $this->db->insert_id();
    }

    public function modifier($id, $valeurs) {
        $this->exiger($this->db->where('id', $id)->update($this->table,
            $valeurs + array('updated_at' => date('Y-m-d H:i:s'),
                'updated_by' => $this->current_username())));
    }

    /** Un échec de la base ne doit pas passer pour une réussite */
    private function exiger($resultat) {
        if (!$resultat) {
            throw new RuntimeException("{$this->table} : "
                . $this->db->_error_message());
        }
    }

    public function supprimer($id) {
        return $this->db->delete($this->table, array('id' => $id));
    }

    public function nom_pris($nom, $sauf_id = 0) {
        return $this->db->where('nom', $nom)->where('id !=', $sauf_id)
            ->count_all_results($this->table) > 0;
    }

    /** @param int|null $id catégorie, NULL pour aucune */
    public function affecter($mlogin, $id) {
        $this->exiger($this->db->where('mlogin', $mlogin)
            ->update('membres', array(
                'categorie_facturation' => $id,
                'updated_at' => date('Y-m-d H:i:s'),
                'updated_by' => $this->current_username())));
        gvv_info("Categorie de facturation de $mlogin : "
            . ($id === NULL ? 'aucune' : $id)
            . ' par ' . $this->current_username());
    }
}
