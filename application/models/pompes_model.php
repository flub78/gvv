<?php
if (!defined('BASEPATH'))
    exit ('No direct script access allowed');

/**
 *	Pompes model
 *
 *  C'est un CRUD de base.
 */

require_once APPPATH . 'libraries/Transaction_metier.php';

$CI = & get_instance();
$CI->load->model('common_model');

class Pompes_model extends Common_Model {
    public $table = 'pompes';
    protected $primary_key = 'pid';
    protected $CI;

    /**
     *
     * Constructor
     */
    function __construct() {
        parent :: __construct();
        $this->CI = & get_instance();
        //$this->load->model("ecritures_model");
        //$this->load->model("membres_model");
    }

    /**
     *	Retourne le tableau tableau utilisé pour l'affichage par page
     *	@return objet		  La liste
     */
    public function select_page($selection = array ()) {
    	$select='pid, pnum, pdatemvt, ppilid, pmacid, ptype, pqte, ppu, pprix, pdesc, mlogin';
    	$select .= ', concat(mprenom," ", mnom) as utilisateur' ;
        $result = $this->db->select($select, FALSE)->from('pompes, membres')->where($selection)->where('ppilid = mlogin')
        //  ->limit($nb, $debut)
    ->order_by('pdatemvt, utilisateur')->get()->result_array();

  
        // print_r($result);
        $this->gvvmetadata->store_table("vue_pompes", $result, $this->db->last_query());
        return $result;
    }

 

    /**
     *	Retourne les totaux pour l'affichage de la liste
     *	@return objet
     */
    public function select_totaux($selection = array ()) //, $group_by = 'codec')
    {
        $result = array ();
        $this->db->trans_start();

        $result['totaux'] = $this->db->select('SUM(pqte) as total_qte,SUM(pprix) as total_prix ')->from($this->table)->where($selection)->get()->result_array();
        $this->db->trans_complete();
        return $result;
    }

 
 
    /**
     * Ajoute un mouvement à la pompe
     */
    public function create($data) {
    	$this->load->model('tarifs_model');
        if ($data['ptype']=='D' && $data['pqte']>0) $data['pqte']*=-1;		// les quantités débités sont négatives
        $data['pmacid']=strtoupper($data['pmacid']);
        
        // récupération du prix à la date du mouvement.
         $product_info = $this->tarifs_model->get_tarif($data['ppu'], $data['pdatemvt']);
	        $data['pprix'] = $product_info['prix']*$data['pqte']*-1;

        $this->inject_audit_fields($data, TRUE);
        return Transaction_metier::executer($this->db,
            function () use ($data) {
                if (!$this->db->insert($this->table, $data)) {
                    return FALSE;
                }
                $data['pid'] = $this->db->insert_id();
                // on ne facture pas les remplissages ou les ajustements
                if ($data['ptype']=='D') $this->facture($data);
                return $data['pid'];
            });
    }
    
        /*
     * Facture le mouvement pompe
     *
     *  @param $vol
     */
    public function facture($mvtpompe) {
        // Active la facturation
        // ### à faire facture générique
        
        $this->load->library("Facturation", '', 'facturation_generique');
        $club = $this->config->item('club');
        if ($club) {
            $facturation_module = "Facturation_" . $club;
            $this->load->library($facturation_module, '', "facturation_club");
            $data['logs'] = $this->facturation_club->facture_pompes($mvtpompe);
        } /*
        else {
            $data['logs'] = $this->facturation_generique->facture_pompe($mvtpompe);
        }
        */
    }
    
    
    /**
     *	Mise à jour mvt pompe
     *
     *	@param integer $id	$id de l'élément
     *	@param string  $data donnée à remplacer
     *	@return bool		Le résultat de la requête
     */
    public function update($keyid, $data, $keyvalue = '') {
    	$this->load->model('tarifs_model');
        // Refus avant toute modification si la facturation touche une période clôturée
        $this->load->model('achats_model');
        $this->achats_model->check_billing_modifiable(array('mvt_pompe' => $data[$keyid]),
            $data['ptype'] == 'D' ? $data['pdatemvt'] : null);

        if ($data['ptype']=='D' && $data['pqte']>0) $data['pqte']*=-1;		// les quantités débités sont négatives

        // récupération du prix à la date du mouvement.
        $product_info = $this->tarifs_model->get_tarif($data['ppu'], $data['pdatemvt']);
        $data['pprix'] = $product_info['prix']*$data['pqte']*-1;
        

        // MAJ du vol
        $this->inject_audit_fields($data, FALSE);
        return Transaction_metier::executer($this->db,
            function () use ($keyid, $data) {
                // detruit les lignes d'achat correspondante
                $this->delete_facture($data[$keyid]);

                $this->db->where($keyid, $data[$keyid]);
                $result = $this->db->update($this->table, $data);

                // Nouvelle facturation, sauf remplissages et ajustements
                if ($data['ptype']=='D') $this->facture($data);
                return $result;
            });
    }    
     
    function delete($where = array ()) {
        gvv_info('delete requested, table=' . $this->table . ', by=' . get_instance()->dx_auth->get_username() . ', where=' . json_encode($where));

        // detruit les lignes d'achat correspondante

        Transaction_metier::executer($this->db, function () use ($where) {
            $selection = $this->select_all($where);
            foreach ($selection as $row) {
                $this->delete_facture($row['pid']);
            }
            // Detruit le mvt dans la table pompe
            $this->db->delete($this->table, $where);
        });
    }     
     
     
     
   /*
     * Supprime les elements de mvt pompe
     * 
     * @param $id identifiant du vol
     */
    public function delete_facture($id) {
        $this->load->model('achats_model');
        $achats = $this->achats_model->delete(array (
            'mvt_pompe' => $id
        ));
    }
   

}

/* End of file planeurs_model.php */
/* Location: ./application/models/planeurs_model.php */