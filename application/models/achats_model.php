<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

/**
 *	Modèle des achats (lignes de factures)
 *
 */

require_once APPPATH . 'libraries/Transaction_metier.php';

$CI = &get_instance();
$CI->load->model('common_model');

class Achats_model extends Common_Model {
    public $table = 'achats';
    protected $primary_key = 'id';

    /**
     *	Retourne le tableau utilisé pour l'affichage par page
     *	@return objet		  La liste
     */
    public function select_page($nb = 1000, $debut = 0) {
        $select = 'achats.id as id, achats.date as date, produits.reference as produit, quantite, '
            . "tarifs.prix as prix_unit, tarifs.prix * quantite as prix, "
            . 'achats.description as description,  pilote, facture';

        $db_res = $this->db
            ->select($select)
            ->from("achats")
            ->join("produits", "achats.produit = produits.reference")
            ->join("tarifs", "tarifs.produit_id = produits.id")
            ->limit($nb, $debut)
            ->order_by('achats.date')
            ->get();
        $result = $this->get_to_array($db_res);

        foreach ($result as $key => $row) {
            $kid = $this->primary_key;
            $image = $this->image($row[$kid], TRUE);
            $result[$key]['image'] = $image;
        }

        $this->gvvmetadata->store_table("vue_achats", $result, $this->db->last_query());
        return $result;
    }

    /**
     *	Retourne le tableau utilisé pour l'affichage par page
     *	@return objet		  La liste
     */
    public function select($nb = 1000, $debut = 0) {
        $select = 'achats.id as id, achats.date as date, produits.reference as produit, quantite, tarifs.prix as prix_unit, tarifs.prix * quantite as prix'
            . ', achats.description as description,  pilote, facture';

        $db_res = $this->db
            ->select($select)
            ->from("achats")
            ->join("produits", "achats.produit = produits.reference")
            ->join("tarifs", "tarifs.produit_id = produits.id")
            ->limit($nb, $debut)
            ->order_by('achats.date')
            ->get();
        $res = $this->get_to_array($db_res);
        return $res;
    }

    /**
     *	Retourne le tableau utilisé pour l'affichage par page
     *	@return objet		  La liste
     */
    public function select_raw($nb = 1000, $debut = 0) {

        $db_res = $this->db->select('*')->from("achats")->get();
        $res = $this->get_to_array($db_res);
        return $res;
    }

    /**
     *	Retourne la liste des achats d'un pilote
     *	@return objet		  La liste
     */
    public function achats_de($pilote) {
        $select = 'achats.id as id, achats.date as date, produits.reference as nom_produit, quantite'
            . ', tarifs.prix as prix_unit, tarifs.prix * quantite as prix'
            . ', achats.description as description,  pilote, facture, produits.compte as compte, produit';
        $db_res = $this->db
            ->select($select)
            ->from("achats")
            ->join("produits", "achats.produit = produits.reference")
            ->join("tarifs", "tarifs.produit_id = produits.id")
            ->where(array("pilote" => $pilote, "facture" => 0))
            ->order_by('date')->get();
        $res = $this->get_to_array($db_res);
        return $res;
    }

    /**
     *	Retourne le tableau tableau utilisé pour l'affichage par page
     *	@return objet		  La liste
     */
    public function factures_en_cours() {
        $select = ' sum(tarifs.prix * quantite) as total' . ', pilote, facture, mnom, mprenom';
        $db_res = $this->db
            ->select($select)
            ->from("achats")
            ->join("produits", "achats.produit = produits.reference")
            ->join("tarifs", "tarifs.produit_id = produits.id")
            ->join("membres", "achats.pilote = membres.mlogin")
            ->where(array("facture" => 0))
            ->group_by('pilote')
            ->order_by("mnom, mprenom")
            ->get();
        $res = $this->get_to_array($db_res);
        return $res;
    }

    /**
     *	Retourne les achats correspondant à une facture
     *  @deprecated
     *	@return objet		  La liste
     */
    public function achats_de_facture($facture) {
        $select = 'achats.id as id, achats.date as date, produits.reference as nom_produit, quantite'
            . ', tarifs.prix as prix_unit, tarifs.prix * quantite as prix'
            . ', achats.description as description,  pilote, facture, produits.compte as compte';

        $db_res = $this->db
            ->select($select)
            ->from("achats")
            ->join("produits", "achats.produit = produits.reference")
            ->join("tarifs", "tarifs.produit_id = produits.id")
            ->where(array("facture" => $facture))
            ->order_by('date')->get();
        $res = $this->get_to_array($db_res);
        return $res;
    }

    /**
     *	Calcul the total des achats d'un pilote
     *  @deprecated
     *	@return objet		  La liste
     */
    public function montant_de($pilote) {
        $selection = $this->achats_de($pilote);
        $montant = 0.0;
        foreach ($selection as $row) {
            $montant += $row['prix'];
        }
        return $montant;
    }

    /**
     *	Retourne le nombre d'achat qu'a fait un pilote sur un produit
     *	@return objet		  La liste
     */
    public function a_achete($pilote, $produit, $annee) {
        $select = array(
            'pilote' => $pilote,
            'produit' => $produit,
            "YEAR(date)" => $annee
        );
        return $this->count($select);
    }

    /**
     * Retourne la quantité totale de produit acheté dans l'année
     * @param unknown $pilote
     * @param unknown $produit
     * @param unknown $annee
     */
    public function somme_achats($pilote, $produit, $annee) {

        $where = array(
            'pilote' => $pilote,
            'produit' => $produit,
            "YEAR(date)" => $annee
        );

        $row = $this->db->select('quantite')
            ->from('achats')
            ->where($where)
            ->select_sum('quantite')
            ->get()->row();

        // var_dump($row); exit;
        return isset($row->quantite) ? $row->quantite : 0;
    }

    /**
     * Achats collectés au lieu d'être enregistrés, NULL hors simulation.
     * Commun à toutes les instances du modèle : aucune ne doit écrire.
     */
    private static $simulation = NULL;

    /** Mouvements de tickets de la dernière simulation */
    private static $tickets_simules = array();

    /**
     * Exécute une facturation sans rien écrire : les achats demandés
     * pendant l'action sont collectés avec leur prix, et renvoyés.
     *
     * @param callable $action facturation à simuler
     * @return array achats qui auraient été créés
     */
    public function simuler($action) {
        self::$simulation = array();
        self::$tickets_simules = array();
        try {
            $action();
            return self::$simulation;
        } finally {
            self::$simulation = NULL;
        }
    }

    public function en_simulation() {
        return self::$simulation !== NULL;
    }

    /** Retient un mouvement de ticket au lieu de l'enregistrer */
    public function simuler_ticket($data) {
        self::$tickets_simules[] = $data;
    }

    /** @return array mouvements de tickets de la dernière simulation */
    public function tickets_simules() {
        return self::$tickets_simules;
    }

    /**
     *	Ajoute un achat
     *
     * @param hash des valeurs
     */
    public function create($data) {
        $data['saisie_par'] = $this->dx_auth->get_username();
        $this->inject_audit_fields($data, TRUE);

        if (empty($data['vol_planeur'])) unset($data['vol_planeur']);
        if (empty($data['vol_avion'])) unset($data['vol_avion']);
        if (empty($data['mvt_pompe'])) unset($data['mvt_pompe']);

        // enregistre le prix unitaire du produit au moment de l'achat
        gvv_debug("achat create: " . var_export($data, true));
        $produit = $data['produit'];
        $this->load->model('achats_model');

        $product_info = $this->tarifs_model->get_tarif($produit, $data['date']);
        if (count($product_info) == 0) {
            // Il n'y a pas de référence produit
            throw new Exception("Le produit \"$produit\", référencé par la facturation, n'existe pas dans les tarifs au " . $data['date']);
        }
        $data['prix'] = $product_info['prix'];

        // Use product description if data description is not set
        if (!isset($data['description']) || $data['description'] === '') {
            $data['description'] = $product_info['description'];
        }

        if ($this->en_simulation()) {
            self::$simulation[] = $data;
            return count(self::$simulation);
        }

        $this->check_billing_modifiable(array(), $data['date']);

        if (isset($data['format'])) {
            $is_time = TRUE;
            unset($data['format']);
        } else {
            $is_time = FALSE;
        }

        // If these fields aren't set in $data, set them explicitly to NULL
        $fields_allowing_null = array('vol_planeur', 'vol_avion', 'mvt_pompe', 'num_cheque', 'description', 'machine');

        foreach ($fields_allowing_null as $field) {
            if (!isset($data[$field]) || $data[$field] === '' || $data[$field] === 0) {
                $data[$field] = NULL;
            }
        }

        // L'achat et son écriture sont enregistrés ensemble, ou pas du tout
        try {
            return Transaction_metier::executer($this->db,
                function () use ($data, $is_time) {
                    if (!$this->db->insert($this->table, $data)) {
                        gvv_error("sql: " . $this->db->last_query());
                        gvv_error("Erreur lors de l'ajout de l'achat: "
                            . $this->db->_error_message());
                        return FALSE;
                    }
                    $data['id'] = $this->db->insert_id();
                    $data['is_time'] = $is_time;
                    $this->load->model('achats_model');
                    $this->achats_model->gen_ecriture($data);
                    return $data['id'];
                });
        } catch (Transaction_annulee $e) {
            gvv_error("Achat annulé: " . $e->getMessage());
            return FALSE;
        }
    }

    /**
     *	Edite un element existant
     *
     *	@param integer $id	$id de l'élément
     *	@param string  $data donnée à remplacer
     *	@return bool		Le résultat de la requête
     */
    public function update($keyid, $data, $keyvalue = '') {
        $this->inject_audit_fields($data, FALSE);

        if (empty($data['vol_planeur'])) unset($data['vol_planeur']);
        if (empty($data['vol_avion'])) unset($data['vol_avion']);
        if (empty($data['mvt_pompe'])) unset($data['mvt_pompe']);

        $this->check_billing_modifiable(array('id' => $data[$keyid]), $data['date']);

        // L'achat et son écriture changent ensemble, ou pas du tout
        return Transaction_metier::executer($this->db,
            function () use ($keyid, $data) {
                return $this->remplacer($keyid, $data);
            });
    }

    /** Suite de update(), dans sa transaction */
    private function remplacer($keyid, $data) {
        // détruit la ligne d'écriture correspondante
        $this->load->model('ecritures_model');
        if (!$this->ecritures_model->delete_all(array('achat' => $data[$keyid]))) {
            throw new Exception($this->lang->line('gvv_compta_error_billing_not_deleted'));
        }

        // enregistre le prix unitaire du produit au moment de l'achat
        $produit = $data['produit'];
        $product_info = $this->tarifs_model->get_tarif($produit, $data['date']);
        if (count($product_info) == 0) {
            // Il n'y a pas de référence produit
            throw new Exception("Le produit \"$produit\", référencé par la facturation, n'existe pas dans les tarifs au " . $data['date']);
        }
        $data['prix'] = $product_info['prix'];

        // Use product description if data description is not set
        if (!isset($data['description']) || $data['description'] === '') {
            $data['description'] = $product_info['description'];
        }

        $keyvalue = $data[$keyid];
        $this->db->where($keyid, $keyvalue);
        $result = $this->db->update($this->table, $data);

        if (isset($data['format'])) {
            $is_time = TRUE;
            unset($data['format']);
        } else {
            $is_time = FALSE;
        }

        $this->gen_ecriture($data);
        return $result;
    }

    /**
     * Refuse (exception) toute opération de facturation qui toucherait une
     * période clôturée : écriture liée aux achats sélectionnés gelée ou
     * antérieure ou égale à la date de gel de sa section, ou nouvelle date de
     * facturation antérieure ou égale à la date de gel de la section active
     * (celle des écritures générées par gen_ecriture()).
     *
     * À appeler avant toute modification, pour ne rien laisser à moitié fait.
     *
     * @param array $where sélection des achats existants, array() pour une création
     * @param string|null $new_date date de la nouvelle facturation, null pour une suppression
     * @throws Exception
     */
    public function check_billing_modifiable($where = array(), $new_date = null) {
        $this->load->model('clotures_model');
        $this->lang->load('compta');

        if (!empty($where)) {
            $this->db->select('ecritures.date_op, ecritures.gel, ecritures.club')
                ->from('ecritures')
                ->join('achats', 'achats.id = ecritures.achat');
            foreach ($where as $key => $value) {
                $this->db->where('achats.' . $key, $value);
            }
            foreach ($this->db->get()->result_array() as $line) {
                if ($line['gel']) {
                    throw new Exception($this->lang->line('gvv_compta_error_billing_frozen'));
                }
                $freeze_date = $this->clotures_model->section_freeze_date($line['club']);
                if (Clotures_model::date_is_closed($line['date_op'], $freeze_date)) {
                    throw new Exception(sprintf($this->lang->line('gvv_compta_error_billing_closed'),
                        date_db2ht($freeze_date)));
                }
            }
        }

        if ($new_date) {
            $freeze_date = $this->clotures_model->section_freeze_date();
            if (Clotures_model::date_is_closed($new_date, $freeze_date)) {
                throw new Exception(sprintf($this->lang->line('gvv_compta_error_billing_new_date_closed'),
                    date_db2ht(Clotures_model::db_date($new_date)), date_db2ht($freeze_date)));
            }
        }
    }

    /**
     * Génère l'écriture correspondante à un achat
     * @param unknown_type $data
     */
    function gen_ecriture($data = array()) {

        // Cherche le prix unitaire et le compte du produit
        $tarif = $this->tarifs_model->get_tarif($data['produit'], $data['date']);

        // Crée l'écriture correspondante
        // Array ( [id] => 0 [date] => 2011-07-18 [produit] => 15 [quantite] => 1 [prix] =>
        // [description] => [pilote] => mcdr [facture] => [saisie_par] => 0 [club] => )

        $this->load->model('ecritures_model');
        $this->load->model('comptes_model');

        $compte_pilote = $this->comptes_model->compte_pilote_id($data['pilote']);

        if (array_key_exists('is_time', $data)) {
            $quantite = ($data['is_time']) ? minute_to_time($data['quantite'] * 60) : $data['quantite'];
        } else {
            $quantite = $data['quantite'];
        }

        $ecriture = array(
            'id' => 0,
            'annee_exercise' => date("Y"),
            'date_creation' => date("Y-m-d", time()),
            'date_op' => $data['date'],
            'compte1' => $compte_pilote,
            'compte2' => $tarif['compte'],
            'montant' => $tarif['prix'] * $data['quantite'],
            'description' => $data['description'],
            'num_cheque' => $tarif['reference'],
            'saisie_par' => $data['saisie_par'],
            'achat' => $data['id'],
            'quantite' => $quantite,
            'prix' => $tarif['prix']
        );

        if ($this->section) {
            $ecriture['club'] = $this->section['id'];
        }

        $this->ecritures_model->create_ecriture($ecriture);
    }

    /**
     * delete
     * @param unknown_type $data
     */
    function delete($where = array()) {
        $username = $this->dx_auth->get_username();
        gvv_info("delete requested, table=" . $this->table . ", by=" . $username . ", where=" . json_encode($where));

        $this->check_billing_modifiable($where);

        Transaction_metier::executer($this->db, function () use ($where) {
            // détruit les lignes d'écriture correspondante
            $selection = $this->select_all($where);
            $this->load->model('ecritures_model');
            $this->load->model('tickets_model');

            foreach ($selection as $row) {
                if (!$this->ecritures_model->delete_all(array('achat' => $row['id']))) {
                    throw new Exception($this->lang->line('gvv_compta_error_billing_not_deleted'));
                }
                $this->tickets_model->delete_all(array(
                    'achat' => $row['id']
                ));
            }

            // detruit la ligne d'achat
            $this->db->delete($this->table, $where);
        });
    }

    /**
     * Liste les ventes de l'année
     * @param unknown_type $year
     */
    function list_per_year($year) {

        $select = 'achats.id as id, club, achats.date as date, achats.produit as produit, sum(quantite) as quantite, '
            . "achats.prix as prix_unit, sum(achats.prix * quantite) as prix ";

        $this->db->select($select)
            ->from("achats")
            ->where("YEAR(achats.date) = " . (int) $year);

        if ($this->section) {
            $this->db->where('club', $this->section_id);
        }

        $db_res = $this->db->order_by('achats.produit')
            ->group_by('achats.produit, prix_unit')
            ->get();

        $res = $this->get_to_array($db_res);
        foreach ($res as $key => $row) {
            $section = $this->sections_model->get_by_id('id', $row['club']);
            if ($section) {
                $res[$key]['section_name'] = $section['nom'];
            } else {
                $res[$key]['section_name'] = "section " . $row['club'];
            }
        }

        $this->gvvmetadata->store_table("vue_achats_per_year", $res, $this->db->last_query());
        return $res;
    }
}

/* End of file */