<?php
if (! defined('BASEPATH'))
    exit('No direct script access allowed');

require_once APPPATH . 'libraries/Transaction_metier.php';
require_once APPPATH . 'libraries/Exercice_clos.php';

$CI = &get_instance();
$CI->load->model('common_model');
$CI->load->model('sections_model');

/**
 * Ecritures model
 *
 * C'est un CRUD de base, la seule chose que fait cette classe
 * est de définir le nom de la table. Tous les méthodes sont
 * implémentés dans Common_Model
 */
class Ecritures_model extends Common_Model {
    public $table = 'ecritures';
    protected $primary_key = 'id';
    /** Saisie en mode RAN en cours */
    private $retrospective = false;

    public function __construct() {
        parent::__construct();
        $this->load->model('clotures_model');
        $this->load->model('associations_ecriture_model');
    }

    /**
     * Génère le filtre des écritures à prendre en compte
     *
     * @param $when =
     *            before | after
     * @param $individual TRUE
     *            pour compte individuel, FALSE pour groupe de comptes
     */
    function filtrage($when = '', $individual = FALSE) {
        $selection = "";
        $year = $this->session->userdata('year');
        $selection = "YEAR(date_op) = \"$year\"";
        if (filtre_actif('compta')) {

            $filter_date = filtre_critere('compta', 'filter_date');
            $date_end = filtre_critere('compta', 'date_end');
            $montant_min = $this->db->escape_str(filtre_critere('compta', 'montant_min'));
            $montant_max = $this->db->escape_str(filtre_critere('compta', 'montant_max'));
            $filter_checked = filtre_critere('compta', 'filter_checked');

            if ($filter_date || $date_end) {
                $debut = $this->db->escape_str($filter_date);
                $fin = $this->db->escape_str($date_end);

                if ($when == 'before') {
                    if ($filter_date) {
                        $selection = "date_op < \"$debut\"";
                    }
                } else if ($when == 'after') {
                    $selection = "date_op > \"" . ($date_end ? $fin : $debut) . "\"";
                } else if (!$filter_date) {
                    // Sans date de début, on part du début de l'année affichée
                    $selection .= " and date_op <= \"$fin\"";
                } else if ($date_end) {
                    $selection = "date_op >= \"$debut\" and date_op <= \"$fin\"";
                } else {
                    // Une date de début seule désigne ce seul jour
                    $selection = "date_op = \"$debut\"";
                }
            }

            if ($filter_checked) {
                // echo "filter_checked = $filter_checked" . br();
                if (is_array($selection))
                    $selection = "";
                if ($selection)
                    $selection .= " and ";
                if ($filter_checked == 1) {
                    $selection .= "gel = \"1\"";
                } else if ($filter_checked == 2) {
                    $selection .= "gel = \"0\"";
                }
            }

            if ($montant_min) {
                if ($selection) {
                    $selection .= " and montant >= \"" . $montant_min . "\"";
                } else {
                    $selection = "montant >= \"" . $montant_min . "\"";
                }
            }

            if ($montant_max) {
                if ($selection) {
                    $selection .= " and montant <= \"" . $montant_max . "\"";
                } else {
                    $selection = "montant <= \"" . $montant_max . "\"";
                }
            }
            // echo $selection . br();

            if ($individual)
                return ($selection == "") ? array() : $selection;

            // Type d'écritures : classes du compte débité (1) ou crédité (2)
            $types = array(
                1 => array('compte1', 600, 700),
                2 => array('compte2', 700, 800),
                3 => array('compte2', 411, 411),
                4 => array('compte1', 200, 300)
            );
            $query = filtre_critere('compta', 'query');
            if (isset($types[$query])) {
                list($compte, $premier, $dernier) = $types[$query];
                $selection .= ($selection ? ' and ' : '')
                    . "$compte.codec >= \"$premier\""
                    . " and $compte.codec <= \"$dernier\"";
            }
        }

        // var_dump($selection);
        return ($selection == "") ? array() : $selection;
    }

    /**
     * Selectionne les comptes en débit et crédit, ou débit, ou crédit
     *
     * @param unknown_type $compte
     */
    private function _filtrage_compte($compte) {
        if (filtre_actif('compta')) {
            $filter_debit = filtre_critere('compta', 'filter_debit');
            if ($filter_debit) {
                if ($filter_debit == 1) {
                    return " and (ecritures.compte1 = \"$compte\" ) ";
                } else if ($filter_debit == 2) {
                    return " and (ecritures.compte2 = \"$compte\" ) ";
                }
            }
        }
        return " and (ecritures.compte1 = \"$compte\" or ecritures.compte2 = \"$compte\") ";
    }

    /**
     * Retourne le tableau tableau utilisé pour l'affichage par page
     *
     * @return objet La liste
     */
    public function select_page($nb = 1000, $debut = 0) {
        $select = $this->select_columns('id, annee_exercise, date_creation, date_op, compte1, compte2, montant, description, num_cheque', $nb, $debut);

        $this->gvvmetadata->store_table($this->table, $select);
        return $select;
    }

    /**
     * Retourne le tableau tableau utilisé pour l'affichage par page
     *
     * @return objet La liste
     */
    public function select_journal($compte, $nb = 1000000, $debut = 0, $selection = array(), $section_id = null) {
        $where = "ecritures.compte1 = compte1.id and ecritures.compte2 = compte2.id";

        if ($compte != '') {
            $where .= $this->_filtrage_compte($compte); // " and (ecritures.compte1 = \"$compte\" or ecritures.compte2 = \"$compte\") ";
            $individual = TRUE;
        } else {
            $individual = FALSE;
        }

        $year = $this->session->userdata('year');

        $filtrage = $this->filtrage('', $individual);

        $select = "ecritures.id, ecritures.annee_exercise, date_op, ";
        $select .= "montant, ecritures.description, num_cheque, quantite, achat, prix, gel, ecritures.cloture_id, ecritures.club as club";
        $select .= ", ecritures.compte1, compte1.nom as nom_compte1, compte1.codec as code1";
        $select .= ", ecritures.compte2, compte2.nom as nom_compte2, compte2.codec as code2";

        $from = 'ecritures, comptes as compte1, comptes as compte2';
        $order_by = 'date_op, ecritures.id';


        $this->db
            ->select($select)
            ->from($from)
            ->where($where, NULL)
            ->where($selection, NULL)
            ->where($filtrage);

        if ($section_id !== null) {
            $this->db->where('ecritures.club', $section_id);
        } else if ($this->sections_model->section()) {
            $this->db->where('ecritures.club', $this->sections_model->section_id());
        }

        $db_res = $this->db->limit($nb, $debut)
            ->order_by($order_by)
            ->get();
        $result = $this->get_to_array($db_res);

        // gvv_debug("sql: select_journal: " . $this->db->last_query());

        $solde = "";
        $current_solde = "";
        $date_change_line = 0;
        if ($compte != '') {
            // compte oriented view
            $cnt = 0;
            foreach ($result as $line => $row) {
                $cnt++;
                if ($cnt == 1) {
                    // première ligne de résultat, on initialise le solde
                    $solde = $this->solde_compte($compte, $row['date_op'], '<', false, $section_id);
                    $solde += $this->solde_jour($compte, $row['date_op'], $row['id']);
                }
                if ($row['compte1'] == $compte) {
                    $result[$line]['autre_code'] = $row['code2'];
                    $result[$line]['autre_compte'] = $row['compte2'];
                    $result[$line]['autre_nom_compte'] = $row['nom_compte2'];
                    $result[$line]['debit'] = $row['montant'];
                    $result[$line]['credit'] = '';
                    $solde -= $row['montant'];
                    $result[$line]['solde'] = $solde;
                } else {
                    $result[$line]['autre_code'] = $row['code1'];
                    $result[$line]['autre_compte'] = $row['compte1'];
                    $result[$line]['autre_nom_compte'] = $row['nom_compte1'];
                    $result[$line]['debit'] = '';
                    $result[$line]['credit'] = $row['montant'];
                    $solde += $row['montant'];
                    $result[$line]['solde'] = $solde;
                }
                if ($row['prix'] < 0)
                    $result[$line]['prix'] = '';
            }
        }

        foreach ($result as $line => $row) {
            foreach ($row as $key => $field) {
                // echo $key . " => " . $field . br();
            }
            $achat = $result[$line]['achat'];
            $result[$line]['image'] = "la ligne du " . date_db2ht($result[$line]['date_op']) . " " . $result[$line]['nom_compte1'] . "-" . $result[$line]['nom_compte2'] . " " . $result[$line]['montant'] . " " . $result[$line]['description'];

            // La gestion de la section n'est pas très élégante. Il aurait mieux value faire une jointure
            // Mais la requête SQL est déjà assez compliquée pour ne pas en rajouter.
            $result[$line]['section'] = $this->sections_model->image($result[$line]['club']);
        }

        $this->gvvmetadata->store_table("vue_journal", $result);

        return $result;
    }

    /**
     * Retourne le nombre d'écritures sur un compte sur une année
     *
     * @return integer Le nombre de lignes satisfaisant la condition
     */
    // warning_count
    public function count_account($compte = '', $section_id = null) {
        $where = "ecritures.compte1 = compte1.id and ecritures.compte2 = compte2.id";
        if ($compte != '') {
            $where .= $this->_filtrage_compte($compte); // " and (ecritures.compte1 = \"$compte\" or ecritures.compte2 = \"$compte\") ";
            $individual = TRUE;
        } else {
            $individual = FALSE;
        }
        $filtrage = $this->filtrage('', $individual);

        $select = "ecritures.id, ecritures.annee_exercise, date_op, ";
        $select .= "montant, ecritures.description, num_cheque, quantite, achat, prix, gel";
        $select .= ", ecritures.compte1, compte1.nom as nom_compte1, compte1.codec as code1";
        $select .= ", ecritures.compte2, compte2.nom as nom_compte2, compte2.codec as code2";

        $from = 'ecritures, comptes as compte1, comptes as compte2';
        $order_by = 'date_op, ecritures.id';

        $year = $this->session->userdata('year');

        gvv_debug("sql count: select " . $select);
        gvv_debug("sql count: from " . $from);
        gvv_debug("sql count: where " . $where);

        $query = $this->db
            ->from($from)
            ->where($where)
            ->where($filtrage);
        // ->where("YEAR(date_op) = \"$year\"");

        if ($section_id !== null) {
            $query = $this->db->where('ecritures.club', $section_id);
        } else if ($this->sections_model->section()) {
            $query = $this->db->where('ecritures.club', $this->sections_model->section_id());
        }

        if ($query) {
            gvv_debug("sql count: " . $this->db->last_query());
            $count = $query->count_all_results();
            gvv_debug("sql count: count = " . $count);

            return $count;
        } else {
            gvv_debug("sql count: error");
            return 0;
        }
    }

    /**
     * Retourne le nombre d'écritures sur un compte
     *
     * @return integer Le nombre de lignes satisfaisant la condition
     */
    public function count_all($compte = '') {
        $where = "ecritures.compte1 = compte1.id and ecritures.compte2 = compte2.id";
        $where .= " and (ecritures.compte1 = \"$compte\" or ecritures.compte2 = \"$compte\") ";

        $select = "ecritures.id, ecritures.annee_exercise, date_op, ";
        $select .= "montant, ecritures.description, num_cheque, quantite, achat, prix, gel";
        $select .= ", ecritures.compte1, compte1.nom as nom_compte1, compte1.codec as code1";
        $select .= ", ecritures.compte2, compte2.nom as nom_compte2, compte2.codec as code2";

        $from = 'ecritures, comptes as compte1, comptes as compte2';
        $order_by = 'date_op, ecritures.id';

        gvv_debug("sql count: select " . $select);
        gvv_debug("sql count: from " . $from);
        gvv_debug("sql count: where " . $where);

        $query = $this->db->from($from)->where($where);
        if ($query) {
            gvv_debug("sql count_all: " . $this->db->last_query());
            $count = $query->count_all_results();
            gvv_debug("sql count_all: count = " . $count);

            return $count;
        } else {
            gvv_debug("sql count_all: error");
            return 0;
        }
    }

    /**
     * Retourne le montant total des débits ou credits de la selection
     *
     * @param unknown_type $debt_selection
     * @param unknown_type $when
     */
    public function select_amount($debt_selection, $when) {
        $filtrage = $this->filtrage($when, TRUE);

        $amount = $this->db->select_sum('montant')->from($this->table)->where($debt_selection)->where($filtrage)->get()->row()->montant;

        gvv_debug("sql: " . $this->db->last_query());

        return (isset($amount)) ? $amount : 0;
    }

    /**
     * Retourne le solde d'un compte avant une date ou jusqu'à une date donnée.
     *
     * @param unknown_type $compte
     *            identifiant du compte
     * @param $date du
     *            solde (localisée), si non spécifié, retourne le dernier solde du compte
     * @param $operation ">="
     *            | "<"
     * @param boolean $all
     *            si vrai retourne un tableau ['debit', 'credit'] si faux retourne le solde (scalaire)
     */
    public function solde_compte($compte, $date = '', $operation = "<=", $all = FALSE, $section_id = null) {
        if ($date == '') {
            $date = date("d/m/Y");
        }
        $where = "date_op $operation \"" . $this->db->escape_str(date_ht2db($date)) . "\"";

        $this->db->select_sum('montant')->from($this->table)->where($where)->where(array('compte1' => $compte));
        if ($section_id !== null) {
            $this->db->where('club', $section_id);
        }
        $debit = $this->db->get()->row()->montant;

        gvv_debug("sql: " . $this->db->last_query());

        $this->db->select_sum('montant')->from($this->table)->where($where)->where(array('compte2' => $compte));
        if ($section_id !== null) {
            $this->db->where('club', $section_id);
        }
        $credit = $this->db->get()->row()->montant;

        gvv_debug("sql: " . $this->db->last_query());
        $solde = $credit - $debit;
        gvv_debug("solde_compte compte=$compte, date=$date, operation=$operation, debit=$debit, credit=$credit, solde=$solde");
        if ($all) {
            $res = array(
                $debit,
                $credit
            );
            return $res;
        } else {
            return $solde;
        }
    }

    /**
     * Retourne le solde d'un compte general avant une date ou jusqu'à une date donnée.
     *
     * @param unknown_type $compte
     *            identifiant du compte
     * @param $date du
     *            solde, si non spécifié, retourne le dernier solde du compte
     * @param $operation ">="
     *            | "<"
     * @param boolean $all
     *            si vrai retourne un tableau ['debit', 'credit'] si faux retourne le solde (scalaire)
     */
    public function solde_compte_general($codec, $date = '', $operation = "<=", $all = FALSE, $section_id = 0) {
        if ($date == '') {
            $date = date("d/m/Y");
        }
        $where = "date_op $operation \"" . $this->db->escape_str(date_ht2db($date)) . "\"";

        $this->db->select('sum(montant) as montant, codec, ecritures.club')
            ->from('ecritures, comptes')
            ->where($where)
            ->where('ecritures.compte1 = comptes.id')
            ->where(array(
                'codec' => $codec
            ));

        if ($section_id) {
            $this->db->where('ecritures.club', $section_id);
        } else {
            if ($this->sections_model->section()) {
                $this->db->where('ecritures.club', $this->sections_model->section_id());
            }
        }

        $debit = $this->db->get()->row()->montant;

        gvv_debug("sql: " . $this->db->last_query());

        $this->db->select('sum(montant) as montant, codec, ecritures.club')
            ->from('ecritures, comptes')
            ->where($where)->where('ecritures.compte2 = comptes.id')
            ->where(array(
                'codec' => $codec
            ));


        if ($section_id) {
            $this->db->where('ecritures.club', $section_id);
        } else {
            if ($this->sections_model->section()) {
                $this->db->where('ecritures.club', $this->sections_model->section_id());
            }
        }

        $credit = $this->db->get()->row()->montant;

        gvv_debug("sql: " . $this->db->last_query());
        $solde = $credit - $debit;
        gvv_debug("solde_compte_general codec=$codec, date=$date, operation=$operation, debit=$debit, credit=$credit, solde=$solde");
        if ($all) {
            $res = array(
                $debit,
                $credit
            );
            return $res;
        } else {
            return $solde;
        }
    }

    /**
     * Retourne le solde des opérations d'un compte à une date donnée avant une ligne donnée
     *
     * @param unknown_type $compte
     *            identifiant du compte
     * @param $date du
     *            solde, si non spécifié, retourne le dernier solde du compte
     * @param $id de
     *            la ligne dont on veux les soldes précédants
     */
    public function solde_jour($compte, $date = '', $id = 0) {
        $operation = "=";

        if ($date == '') {
            $date = date("d/m/Y");
        }
        $date_db = date_ht2db($date); // date_ht2db est transparent si le format est déjà db
        $where = "date_op $operation \"" . $date_db . "\" and id < \"$id\"";

        $debit = $this->db->select_sum('montant')->from($this->table)->where($where)->where(array(
            'compte1' => $compte
        ))->get()->row()->montant;

        gvv_debug("sql: " . $this->db->last_query());

        $credit = $this->db->select_sum('montant')->from($this->table)->where($where)->where(array(
            'compte2' => $compte
        ))->get()->row()->montant;

        gvv_debug("sql: " . $this->db->last_query());
        $solde = $credit - $debit;  // $debut and $credit could be null...

        gvv_debug("solde_jour compte=$compte, date=$date, id=$id, solde=$solde");
        // echo "solde compte=$compte, date=$date, operation=$operation, debit=$debit, credit=$credit, solde=$solde" . br();
        return $solde;
    }

    /**
     * Creation d'une ecriture comptable.
     * Enregistre l'écriture et modifie les soldes
     * des comptes référencés.
     *
     * @param unknown_type $data
     *            Array ( [id] => 0
     *            [annee_exercise] => 2011
     *            [date_creation] => 2011-03-20
     *            [date_op] => 2011-03-20
     *            [compte1] => 6
     *            [compte2] => 7
     *            [montant] => 100
     *            [description] => heure de vol en fauconet
     *            [num_cheque] => xxx
     *            [saisie_par] => fpeignot )
     */
    public function create_ecriture($data) {
        try {
            return Transaction_metier::executer($this->db,
                function () use ($data) {
                    $this->comptes_model->maj_comptes($data['compte1'],
                        $data['compte2'], $data['montant']);
                    return $this->create($data);
                });
        } catch (Transaction_annulee $e) {
            gvv_error('Écriture non enregistrée : ' . $e->getMessage());
            return FALSE;
        }
    }

    // -----------------------------------------------------------------
    // Verrou des exercices clos. Toute création, modification ou
    // suppression passe par verifier_ouvertes().
    // -----------------------------------------------------------------

    /**
     * Enregistre une écriture sans toucher aux cumuls des comptes.
     *
     * @throws Exercice_clos
     */
    public function create($data) {
        return Transaction_metier::executer($this->db,
            function () use ($data) {
                $this->verifier_ouvertes(array($data));
                return parent::create($data);
            });
    }

    /**
     * Modifie une écriture sans toucher aux cumuls des comptes.
     *
     * @throws Exercice_clos si son ancienne ou sa nouvelle version est close
     */
    public function update($keyid, $data, $keyvalue = '') {
        if ($keyvalue == '') {
            $keyvalue = $data[$keyid];
        }
        return Transaction_metier::executer($this->db,
            function () use ($keyid, $data, $keyvalue) {
                $lignes = $this->db->where($keyid, $keyvalue)
                    ->get($this->table)->result_array();
                foreach ($lignes as $ligne) {
                    $this->verifier_ouvertes(array($ligne), $ligne['id']);
                    $this->verifier_ouvertes(
                        array(array_merge($ligne, $data)));
                }
                return parent::update($keyid, $data, $keyvalue);
            });
    }

    /**
     * Supprime des écritures sans toucher aux cumuls des comptes.
     *
     * @throws Exercice_clos
     */
    function delete($where = array()) {
        Transaction_metier::executer($this->db, function () use ($where) {
            $lignes = $this->db->where($where)->get($this->table)
                ->result_array();
            foreach ($lignes as $ligne) {
                $this->verifier_ouvertes(array($ligne), $ligne['id']);
            }
            parent::delete($where);
        });
    }

    /**
     * Refuse les écritures closes : celles dont la date est dans la période
     * close de leur section ou de la section d'un de leurs comptes, dont
     * elles changeraient le solde.
     *
     * @param array $ecritures date_op, club, compte1, compte2
     * @param int|null $id écriture existante, pour le message
     * @throws Exercice_clos
     */
    private function verifier_ouvertes(array $ecritures, $id = null) {
        foreach ($ecritures as $ecriture) {
            $ecriture += array('club' => 0, 'date_op' => '');
            $date = $this->date_enregistree($ecriture['date_op']);
            if ($this->saisie_retrospective($date)) {
                continue;
            }
            $gels = $this->clotures_model->dates_gel_garanties(
                $this->sections_touchees($ecriture));
            foreach ($gels as $section => $gel) {
                if ($date <= $gel) {
                    throw $this->refus_exercice_clos($date, $gel, $section,
                        $id);
                }
            }
        }
    }

    /** Date telle que la base l'enregistrerait, AAAA-MM-JJ */
    private function date_enregistree($date) {
        $date = trim((string) $date);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return $date;
        }
        $lue = $this->db->query('SELECT CAST('
            . $this->db->escape($date) . ' AS DATE) AS d')->row()->d;
        return $lue ?: '0000-00-00';
    }

    /** Sections dont cette écriture change des soldes */
    private function sections_touchees(array $ecriture) {
        $comptes = array((int) $ecriture['compte1'],
            (int) $ecriture['compte2']);
        $clubs = $this->db->query('SELECT DISTINCT club FROM comptes'
            . ' WHERE id IN (' . implode(',', $comptes) . ')')
            ->result_array();
        return array_merge(array((int) $ecriture['club']),
            array_column($clubs, 'club'));
    }

    private function refus_exercice_clos($date, $gel, $section, $id) {
        $this->lang->load('compta');
        $nom = $this->db->select('nom')->where('id', (int) $section)
            ->get('sections')->row_array();
        $message = sprintf($this->lang->line($id
                ? 'gvv_compta_refus_ecriture_close'
                : 'gvv_compta_refus_date_close'),
            date_db2ht($date), $nom ? $nom['nom'] : $section,
            date_db2ht($gel));
        return new Exercice_clos($message, $gel, (int) $section, $id);
    }

    /**
     * Motif du refus opposé à toute modification d'une écriture close, ou à
     * la création d'une écriture.
     *
     * @return string '' si elle est ouverte, sinon le motif traduit
     */
    public function motif_cloture(array $ecriture, $existante = true) {
        try {
            $this->verifier_ouvertes(array($ecriture),
                $existante ? $ecriture['id'] : null);
        } catch (Exercice_clos $e) {
            return $e->getMessage();
        }
        return '';
    }

    /**
     * Vrai si un compte a des écritures closes.
     */
    public function compte_a_ecritures_closes($compte_id) {
        $compte_id = (int) $compte_id;
        // Gel de la section de l'écriture ou de celle du compte
        return $this->db->query('SELECT e.id FROM ecritures e'
            . " JOIN comptes c ON c.id = $compte_id"
            . " WHERE (e.compte1 = $compte_id OR e.compte2 = $compte_id)"
            . ' AND e.date_op <= (SELECT MAX(g.date) FROM clotures g'
            . " WHERE g.statut = 'en_vigueur'"
            . ' AND g.section IN (e.club, c.club)) LIMIT 1')
            ->num_rows() > 0;
    }

    // Écriture inverse

    /** L'écriture inverse de celle-ci, NULL si elle n'est pas annulée */
    public function inverse_de($id) {
        return $this->db->where('annule_id', (int) $id)->get($this->table)
            ->row_array() ?: null;
    }

    /** @return array écritures annulées parmi celles-ci => écriture inverse */
    public function annulees(array $ids) {
        if (!$ids) {
            return array();
        }
        return array_column($this->db->select('id, annule_id')
            ->where_in('annule_id', $ids)->get($this->table)->result_array(),
            'id', 'annule_id');
    }

    /** Écriture de clôture ; une ancienne n'a que son libellé */
    public static function est_de_cloture(array $ecriture) {
        return $ecriture['cloture_id'] || strpos(
            (string) $ecriture['num_cheque'], 'Clôture exercice') === 0;
    }

    /**
     * Ce qui empêche d'annuler une écriture par une écriture inverse.
     *
     * @return string '' si c'est possible, sinon le motif traduit
     */
    public function refus_inverse(array $ecriture) {
        $raison = '';
        if (!$this->motif_cloture($ecriture)) {
            $raison = 'ouverte';
        } elseif (self::est_de_cloture($ecriture)) {
            $raison = 'cloture';
        } elseif ($this->inverse_de($ecriture['id'])) {
            $raison = 'deja';
        }
        $this->lang->load('compta');
        return $raison
            ? $this->lang->line('gvv_compta_inverse_refus_' . $raison) : '';
    }

    /**
     * Annule une écriture close par l'écriture inverse, dans la période
     * ouverte. Elle n'est pas rattachée à l'achat d'origine : sinon, modifier
     * ou supprimer cet achat la supprimerait.
     *
     * @param string $date AAAA-MM-JJ
     * @return int identifiant de l'écriture inverse
     * @throws InvalidArgumentException annulation impossible, motif traduit
     * @throws Exercice_clos la date est dans la période close
     */
    public function annuler($id, $date, $description) {
        return Transaction_metier::executer($this->db,
            function () use ($id, $date, $description) {
                // Une seconde demande attend la fin de celle-ci
                $origine = $this->db->query('SELECT * FROM ecritures'
                    . ' WHERE id = ' . (int) $id . ' FOR UPDATE')->row_array();
                $refus = $origine ? $this->refus_inverse($origine)
                    : $this->message_refus('entry_not_found');
                if ($refus) {
                    throw new InvalidArgumentException($refus);
                }
                return $this->create(array(
                    'annee_exercise' => substr($date, 0, 4),
                    'date_creation' => date('Y-m-d'), 'date_op' => $date,
                    'compte1' => $origine['compte2'],
                    'compte2' => $origine['compte1'],
                    'montant' => $origine['montant'],
                    'description' => mb_substr($description, 0, 255),
                    'num_cheque' => mb_substr(
                        (string) $origine['num_cheque'], 0, 50),
                    'saisie_par' => substr($this->current_username(), 0, 25),
                    'gel' => 0, 'club' => $origine['club'],
                    'categorie' => $origine['categorie'],
                    'annule_id' => $origine['id']));
            });
    }

    // Opérations sans effet sur les soldes, possibles sur une écriture close

    /** Remplace le libellé et le numéro de pièce, pour l'anonymisation. */
    public function anonymiser($id, $description, $num_cheque) {
        return $this->db->where('id', $id)->update($this->table, array(
            'description' => $description, 'num_cheque' => $num_cheque));
    }

    /**
     * Fusion de membres : déplace toutes les écritures d'un compte vers un
     * autre de même code et de même section. Les totaux par code et par
     * section ne changent pas.
     *
     * @return int nombre d'écritures déplacées
     */
    public function deplacer_compte($source, $destination) {
        return Transaction_metier::executer($this->db,
            function () use ($source, $destination) {
                $s = $this->db->where('id', $source)->get('comptes')
                    ->row_array();
                $d = $this->db->where('id', $destination)->get('comptes')
                    ->row_array();
                if (!$s || !$d || $s['id'] == $d['id']
                        || $s['codec'] !== $d['codec']
                        || $s['club'] != $d['club']) {
                    throw new InvalidArgumentException(
                        "Comptes $source et $destination : fusion impossible");
                }
                $this->clotures_model->dates_gel_garanties(
                    array($s['club']));
                $this->clotures_model->adapter_fusion($source, $destination);
                $nombre = 0;
                foreach (array('compte1', 'compte2') as $champ) {
                    $nombre += $this->db->where($champ, $source)
                        ->count_all_results($this->table);
                    $this->db->where($champ, $source)
                        ->update($this->table, array($champ => $destination));
                }
                return $nombre;
            });
    }

    /**
     * Règle de la date de gel pour la modification d'une écriture : ni la date
     * actuelle (extraction d'une écriture clôturée) ni la nouvelle date
     * (insertion dans une période clôturée) ne peuvent être antérieures ou
     * égales à la date de gel (cf. Clotures_model::date_is_closed()).
     *
     * @param string $freeze_date date de gel AAAA-MM-JJ, '' si aucune clôture
     * @return string '' si la modification est autorisée, sinon le motif :
     *         'previous_before_freeze_date', 'new_before_freeze_date' ou 'invalid_date_format'
     */
    public static function freeze_date_update_violation($freeze_date, $previous_date_op, $new_date_op) {
        if ($freeze_date === '' || $freeze_date === null) {
            return '';
        }
        foreach ([$freeze_date, $previous_date_op, $new_date_op] as $date) {
            if (Clotures_model::db_date($date) === null) {
                return 'invalid_date_format';
            }
        }
        if (Clotures_model::date_is_closed($previous_date_op, $freeze_date)) {
            return 'previous_before_freeze_date';
        }
        if (Clotures_model::date_is_closed($new_date_op, $freeze_date)) {
            return 'new_before_freeze_date';
        }
        return '';
    }

    /**
     * Vérifie qu'une écriture existante peut être modifiée : elle ne doit pas
     * être gelée, et freeze_date_update_violation() s'applique avec la date de
     * gel de sa propre section.
     *
     * @param string|null $freeze_date reçoit la date de gel appliquée (AAAA-MM-JJ, '' si aucune)
     * @return string '' si autorisée, sinon le motif ('entry_not_found', 'entry_frozen'
     *         ou un motif de freeze_date_update_violation())
     */
    public function update_freeze_date_violation($id, $new_date_op, &$freeze_date = null) {
        $freeze_date = '';
        $previous = $this->get_by_id('id', $id);
        if (!$previous || !isset($previous['id'])) {
            return 'entry_not_found';
        }
        $freeze_date = $this->clotures_model->section_freeze_date($previous['club']);
        if (!empty($previous['gel'])) {
            return 'entry_frozen';
        }
        return self::freeze_date_update_violation($freeze_date, $previous['date_op'], $new_date_op);
    }

    /**
     * Modifie une écriture et les cumuls des comptes concernés, en entier ou
     * pas du tout.
     *
     * @param array $data écriture complète, avec son id
     * @throws Exception rien n'est modifié
     */
    public function update_ecriture($data) {
        Transaction_metier::executer($this->db, function () use ($data) {
            $ancienne = $this->get_by_id('id', $data['id']);
            $this->comptes_model->maj_comptes($ancienne['compte1'],
                $ancienne['compte2'], -$ancienne['montant']);
            $this->comptes_model->maj_comptes($data['compte1'],
                $data['compte2'], $data['montant']);
            $this->update('id', $data);
        });
    }

    /**
     * Supprime une écriture, avec ses justificatifs et ses rapprochements, et
     * corrige les cumuls des comptes.
     *
     * @param string|null $error_reason reçoit le motif d'un refus
     * @return bool
     * @throws Exercice_clos
     */
    public function delete_ecriture($id, &$error_reason = null) {
        $error_reason = null;
        try {
            return Transaction_metier::executer($this->db,
                function () use ($id, &$error_reason) {
                    $ligne = $this->get_by_id('id', $id);
                    $error_reason = $this->refus_suppression($ligne);
                    if ($error_reason) {
                        $this->session->set_flashdata('popup',
                            $this->message_refus($error_reason));
                        return false;
                    }
                    $this->load->model('comptes_model');
                    $this->comptes_model->maj_comptes($ligne['compte1'],
                        $ligne['compte2'], -$ligne['montant']);
                    $this->delete_attachments_for_ecriture($id);
                    $this->db->delete($this->table, array('id' => $id));
                    $this->associations_ecriture_model
                        ->delete_rapprochements($id);
                    return true;
                });
        } catch (Transaction_annulee $e) {
            $error_reason = 'database_delete_error';
            $this->session->set_flashdata('popup',
                $this->message_refus($error_reason));
            return false;
        }
    }

    /**
     * @param array $ligne écriture, vide si elle n'existe pas
     * @return string|null motif, null si la suppression est possible
     * @throws Exercice_clos
     */
    private function refus_suppression($ligne) {
        if (empty($ligne['id'])) {
            return 'entry_not_found';
        }
        if ($this->db->where('ecriture_id', $ligne['id'])
                ->count_all_results('paiements_en_ligne') > 0) {
            return 'linked_to_online_payment';
        }
        $this->verifier_ouvertes(array($ligne), $ligne['id']);
        return $ligne['gel'] ? 'entry_frozen' : null;
    }

    /** Motif de delete_ecriture(), traduit */
    public function message_refus($raison) {
        $this->lang->load('compta');
        return $this->lang->line('gvv_compta_refus_' . $raison)
            ?: $this->lang->line('gvv_compta_refus_unknown');
    }

    /**
     * Supprime plusieurs écritures, ou aucune si une seule est refusée.
     *
     * @param array $ids
     * @param callable|null $controle reçoit une écriture, renvoie le motif
     *     d'un refus propre à l'appelant
     * @throws Ecritures_refusees avec le motif de chaque refus
     */
    public function supprimer_ecritures(array $ids, $controle = null) {
        Transaction_metier::executer($this->db,
            function () use ($ids, $controle) {
                $refus = array();
                foreach ($ids as $id) {
                    $ligne = $this->get_by_id('id', $id);
                    $motif = ($ligne && $controle) ? $controle($ligne) : null;
                    try {
                        if (!$motif
                                && ($r = $this->refus_suppression($ligne))) {
                            $motif = $this->message_refus($r);
                        }
                    } catch (Exercice_clos $e) {
                        $motif = $e->getMessage();
                    }
                    if ($motif) {
                        $refus[$id] = ($ligne ? $this->image($id) : $id)
                            . ' : ' . $motif;
                    }
                }
                if ($refus) {
                    throw new Ecritures_refusees($refus);
                }
                foreach ($ids as $id) {
                    $this->delete_ecriture($id);
                }
            });
    }

    /**
     * Detruit toute les écritures correspondant à la selection
     *
     * @param unknown_type $where
     */
    public function delete_all($where = array()) {
        $db_res = $this->db
            ->select("id")
            ->from('ecritures')
            ->where($where)
            ->get();
        $result = $this->get_to_array($db_res);

        // Retourne FALSE si au moins une écriture n'a pas pu être supprimée
        return Transaction_metier::executer($this->db,
            function () use ($result) {
                $all_deleted = TRUE;
                foreach ($result as $row) {
                    if (!$this->ecritures_model->delete_ecriture($row['id'])) {
                        $all_deleted = FALSE;
                    }
                }
                return $all_deleted;
            });
    }

    /**
     * Utilisé lors des migration de données
     *
     * @deprecated
     *
     */
    public function select_attache() {
        $where = array();
        $db_res = $this->db
            ->select("ecritures.id as id, annee_exercise, date_creation, date_op, compte1, compte2, montant, ecritures.description as description" . ", num_cheque, achat" . ", ecritures.quantite, ecritures.prix")
            ->from("ecritures")
            ->like('num_cheque', 'Facture n')
            ->where($where)
            ->get();
        return $this->get_to_array($db_res);
    }

    /**
     * Utilisé lors des migration de données
     *
     * @deprecated
     *
     */
    public function select_raw() {
        $where = array();
        $db_res = $this->db->select("*")->from("ecritures")->get();
        return $this->get_to_array($db_res);
    }

    /**
     * Selection des écritures par catégories
     *
     * SELECT ecritures.annee_exercise, 
     * ecritures.compte1, compte1.nom as nom_compte1, compte1.codec as code1,
     * sum(montant) as total
     * FROM ecritures,comptes as compte1, comptes as compte2
     * WHERE  ecritures.compte1=compte1.id
     * and ecritures.compte2=compte2.id
     * and compte1.codec >= "6" and compte1.codec < "7"
     * group by compte1
     */
    public function select_categorie() {
        $selection = array();
        $where = "ecritures.compte1 = compte1.id and ecritures.compte2 = compte2.id";
        $where .= " and compte1.codec >= \"6\" and compte1.codec < \"7\"";

        $select = "ecritures.annee_exercise,  ";
        $select .= "ecritures.compte1 as compte1, compte1.nom as nom_compte1, compte1.codec as code1, ";
        $select .= "sum(montant) as total, ";
        $select .= "compte2.nom as nom_compte2, compte2.codec as code2";

        $db_res = $this->db->select($select)
            ->from("ecritures, comptes as compte1, comptes as compte2")
            ->where($where)
            ->where($selection)
            ->group_by('compte1')
            ->get();
        return $this->get_to_array($db_res);
    }

    /**
     * Selects accounting entries to be deleted based on specific criteria
     *
     * @param string $start_date The start date for filtering entries
     * @param string $end_date The end date for filtering entries
     * @param int $section_id The ID of the section/club
     * @param bool $all Flag to determine whether to include all entries or filter specific entries
     * @return array Filtered accounting entries
     */
    function select_ecritures_to_delete($start_date, $end_date, $section_id, $all) {
        $this->db->select("ecritures.id, date_op, montant, description, num_cheque, ecritures.club, compte1.id as compte1, compte1.codec as codec1, compte1.nom as nom1, compte2.codec as codec2, compte2.nom as nom2, compte2.id as compte2")
            ->from("ecritures")
            ->join("comptes as compte1", "compte1.id = ecritures.compte1", "left")
            ->join("comptes as compte2", "compte2.id = ecritures.compte2", "left")
            ->where("(compte1.codec = '411' OR compte2.codec = '411')");

        if ($section_id) {
            $this->db->where("ecritures.club", $section_id);
        }

        $this->db->where("ecritures.date_op BETWEEN " . $this->db->escape((string) $start_date) . " AND " . $this->db->escape((string) $end_date));

        if (!$all) {
            $this->db->where("ecritures.num_cheque LIKE 'OpenFlyers : %'");
        }

        $db_res = $this->db->get();
        // echo $this->db->last_query();

        return $this->get_to_array($db_res);
    }

    /**
     * Pointe les écritures
     *
     * @param unknown_type $id
     * @param unknown_type $new_state
     */
    function switch_line($id, $new_state) {
        $this->db->set('gel', $new_state);
        $this->db->where('id', $id);
        $this->db->update($this->table);
    }

    /**
     * Dépenses d'un exercise
     *
     * Normalement les dépenses ne sont qu'au débit des comptes 600, mais il faut aussi prendre en compte
     * les crédits (avoir, annulation de dépenses)
     *
     * On pourrait calculer les dépenses en comparant les soldes en début et en fin d'exercise, mais seuls
     * les soldes courrants sont gardés dans les tables de comptes. Le calcul du solde à une date données
     * entrainnerait un select sur les écritures, il est donc plus simple de faire le select des dépenses
     * en selectionnant les lignes d'écritures.
     *
     * @param $year année
     *            de l'exercise
     * @param $group_by "compte1"
     *            ou "compte2", Il suffit de ne pas grouper pour avoir le total
     */
    function select_depenses($year, $group_by = "", $date = "") {
        if ($date) {
            $when = "date_op <= \"$date\" and YEAR(date_op) = \"$year\"";
        } else {
            $when = "YEAR(date_op) = \"$year\"";
        }

        // Selectionne les dépenses (écritures dans les comptes 600)
        $this->db
            ->select("compte1.codec as code, compte1 as compte, compte1.nom as nom, sum(montant) as montant, date_op, ecritures.club")
            ->from("ecritures, comptes as compte1, comptes as compte2")
            ->where("ecritures.compte1 = compte1.id and ecritures.compte2 = compte2.id")
            ->where($when)
            ->where('compte1.codec >= "6" and compte1.codec < "7"')
            ->where('compte2.codec != "120" and compte2.codec !=  "129"');

        if ($this->sections_model->section()) {
            $this->db->where('ecritures.club', $this->sections_model->section_id());
        }
        $db_res = $this->db->group_by($group_by)->order_by('code')->get();
        $depenses = $this->get_to_array($db_res);

        // création d'un index
        $index = array();
        foreach ($depenses as $idx => $row) {
            $index[$row['compte']] = $idx;
        }

        // on prend aussi en compte les opérations de crédit sur les comptes de dépenses (annulations)
        if ($group_by == "compte1")
            $group_by = "compte2";

        $this->db
            ->select("compte2.codec as code, compte2 as compte, compte2.nom as nom, sum(montant) as montant, date_op, ecritures.club")
            ->from("ecritures, comptes as compte1, comptes as compte2")
            ->where("ecritures.compte1 = compte1.id and ecritures.compte2 = compte2.id")
            ->where($when)
            ->where('compte2.codec >= "6" and compte2.codec < "7"')
            ->where('compte1.codec != "120" and compte1.codec !=  "129"');
        if ($this->sections_model->section()) {
            $this->db->where('ecritures.club', $this->sections_model->section_id());
        }
        $db_res = $this->db->group_by($group_by)
            ->order_by('code')
            ->get();
        $no_depenses = $this->get_to_array($db_res);

        // pour toutes les opérations de crédit sur les comptes de dépenses
        foreach ($no_depenses as $idx => $row) {
            $compte = $row['compte'];
            $montant = $row['montant'];
            if (array_key_exists($compte, $index)) {
                // S'il y avait des débits
                // correction du montant
                $idx = $index[$compte];
                $depenses[$idx]['montant'] -= $montant;
            } else {
                if ($group_by == "") {
                    // total
                    $depenses[0]['montant'] -= $montant;
                } else {
                    // C'est un compte de dépense qui n'a pas de dépense
                    // création de la ligne
                    $row['montant'] = -$montant;
                    $depenses[] = $row;
                }
            }
        }
        return $depenses;
    }

    /**
     * Recettes d'un exercise
     *
     * Normalement les recettes ne sont qu'au crédit des comptes 700 mais il faut aussi prendre en compte
     * les opérations inverses (annulation de recettes).
     *
     * @param $year année
     *            de l'exercise
     * @param $group_by "compte1"
     *            ou "compte2", Il suffit de ne pas grouper pour avoir le total
     */
    function select_recettes($year, $group_by = "", $date = "") {
        if ($date) {
            $when = "date_op <= \"$date\"  and YEAR(date_op) = \"$year\"";
        } else {
            $when = "YEAR(date_op) = \"$year\"";
        }

        // selection des recettes
        $this->db
            ->select("compte2.codec as code, compte2 as compte, compte2.nom as nom, sum(montant) as montant, ecritures.club")
            ->from("ecritures, comptes as compte1, comptes as compte2")
            ->where("ecritures.compte1 = compte1.id and ecritures.compte2 = compte2.id")
            ->where($when)
            ->where('compte2.codec >= "7" and compte2.codec < "8"')
            ->where('compte1.codec != "120" and compte1.codec !=  "129"');
        if ($this->sections_model->section()) {
            $this->db->where('ecritures.club', $this->sections_model->section_id());
        }
        $db_res = $this->db->group_by($group_by)
            ->order_by('code')
            ->get();
        $recettes = $this->get_to_array($db_res);

        // création d'un index des compte existants
        $index = array();
        foreach ($recettes as $idx => $row) {
            $index[$row['compte']] = $idx;
        }

        // corrige des opérations de débit sur les recettes
        if ($group_by == "compte2")
            $group_by = "compte1";

        $this->db
            ->select("compte1.codec as code, compte1 as compte, compte1.nom as nom, sum(montant) as montant, ecritures.club")
            ->from("ecritures, comptes as compte1, comptes as compte2")
            ->where("ecritures.compte1 = compte1.id and ecritures.compte2 = compte2.id")
            ->where($when)
            ->where('compte1.codec >= "7" and compte1.codec < "8"')
            ->where('compte2.codec != "120" and compte2.codec !=  "129"');
        if ($this->sections_model->section()) {
            $this->db->where('ecritures.club', $this->sections_model->section_id());
        }
        $db_res = $this->db->group_by($group_by)->order_by('code')
            ->get();
        $no_recettes = $this->get_to_array($db_res);

        foreach ($no_recettes as $idx => $row) {
            $compte = $row['compte'];
            $montant = $row['montant'];
            if (array_key_exists($compte, $index)) {
                $idx = $index[$compte];
                $recettes[$idx]['montant'] -= $montant;
            } else {
                if ($group_by == "") {
                    // total
                    $recettes[0]['montant'] -= $montant;
                } else {
                    // C'est un compte de dépense qui n'a pas de dépense
                    $row['montant'] = -$montant;
                    $recettes[] = $row;
                }
            }
        }

        return $recettes;
    }

    /**
     * Cherche le solde des comptes
     * Il suffit de ne pas grouper pour avoir le total
     * 
     * retourne un tableau associatif, clé=n° de compte, valeur = tableau associatif code,compte,nomndebit,credit,solde
     * 
     * 
select_solde(2014-12-31, 2, 28, 1)

C:\Users\frede\Dropbox\xampp\htdocs\gvv2\application\models\ecritures_model.php:909:
array (size=2)
  247 => 
    array (size=6)
      'code' => string '215' (length=3)
      'compte' => string '247' (length=3)
      'nom' => string 'planeur PEGASE F CHDB' (length=21)
      'debit' => string '87612.00' (length=8)
      'credit' => float 0
      'solde' => float -87612
  255 => 
    array (size=6)
      'code' => string '215' (length=3)
      'compte' => string '255' (length=3)
      'nom' => string 'planeur monoplace DG 200' (length=24)
      'credit' => string '0.00' (length=4)
      'debit' => float 0
      'solde' => float 0
     */
    function select_solde($date_op, $codec_min, $codec_max, $group = TRUE, $section_id = 0) {

        // if ($codec_min == 1) echo "select_solde($date_op, $codec_min, $codec_max, $group)" . br();
        $group_by = ($group) ? "" : "compte1";
        $this->db
            ->select("compte1.codec as code, compte1 as compte, compte1.nom as nom, sum(montant) as debit")
            ->from("ecritures, comptes as compte1, comptes as compte2")
            ->where("ecritures.compte1 = compte1.id and ecritures.compte2 = compte2.id")
            ->where("date_op <= " . $this->db->escape((string) $date_op))
            ->where("compte1.codec >= " . $this->db->escape((string) $codec_min) . " and compte1.codec < " . $this->db->escape((string) $codec_max));


        if ($section_id) {
            $this->db->where('ecritures.club', $section_id);
        } else {
            if ($this->sections_model->section()) {
                $this->db->where('ecritures.club', $this->sections_model->section_id());
            }
        }

        $db_res = $this->db->group_by($group_by)
            ->order_by('code')
            ->get();
        $debit = $this->get_to_array($db_res);

        $group_by = ($group) ? "" : "compte2";
        $this->db
            ->select("compte2.codec as code, compte2 as compte, compte2.nom as nom, sum(montant) as credit")
            ->from("ecritures, comptes as compte1, comptes as compte2")
            ->where("ecritures.compte1 = compte1.id and ecritures.compte2 = compte2.id")
            ->where("date_op <= " . $this->db->escape((string) $date_op))
            ->where("compte2.codec >= " . $this->db->escape((string) $codec_min) . " and compte2.codec < " . $this->db->escape((string) $codec_max));

        if ($section_id) {
            $this->db->where('ecritures.club', $section_id);
        } else {
            if ($this->sections_model->section()) {
                $this->db->where('ecritures.club', $this->sections_model->section_id());
            }
        }

        $db_res = $this->db->group_by($group_by)
            ->order_by('code')
            ->get();
        $credit = $this->get_to_array($db_res);

        if (false && $codec_min == 1) {
            echo "debit" . br();
            var_dump($debit);
            echo "credit" . br();
            var_dump($credit);
        }

        $res = array();
        foreach ($debit as $key => $row) {
            if (isset($row['compte'])) {
                $row['credit'] = 0.0;
                $res[$row['compte']] = $row;
            }
        }
        foreach ($credit as $key => $row) {
            if (isset($row['compte'])) {
                if (isset($res[$row['compte']])) {
                    $res[$row['compte']]['credit'] = $row['credit'];
                } else {
                    $row['debit'] = 0.0;
                    $res[$row['compte']] = $row;
                }
            }
        }
        foreach ($res as $key => $row) {
            $res[$key]['solde'] = 0.0;
            if (isset($row['credit']))
                $res[$key]['solde'] += $row['credit'];
            if (isset($row['debit']))
                $res[$key]['solde'] -= $row['debit'];
        }
        // if ($codec_min == 1) var_dump($res);
        return $res;
    }

    /**
     * Détermine le solde d'un compte donnée à une date données
     */
    function select_emploi_compte($date_op, $compte) {
        $db_res = $this->db
            ->select("compte1.codec as code, compte1 as compte, compte1.nom as nom, sum(montant) as credit")
            ->from("ecritures, comptes as compte1, comptes as compte2")
            ->where("ecritures.compte1 = compte1.id and ecritures.compte2 = compte2.id")
            ->where("date_op <= " . $this->db->escape((string) $date_op))
            ->where("compte1.id = " . $this->db->escape((string) $compte))
            ->group_by("compte1")
            ->get();
        $credit = $this->get_to_array($db_res);

        if (count($credit)) {
            $res = $credit[0]['credit'];
        } else {
            $res = 0;
        }

        return $res;
    }

    /**
     * Détermine le solde d'un compte donnée à une date données
     */
    function select_ressource_compte($date_op, $compte) {
        $db_res = $this->db
            ->select("compte2.codec as code, compte2 as compte, compte2.nom as nom, sum(montant) as debit")
            ->from("ecritures, comptes as compte1, comptes as compte2")
            ->where("ecritures.compte1 = compte1.id and ecritures.compte2 = compte2.id")
            ->where("date_op <= " . $this->db->escape((string) $date_op))
            ->where("compte2.id = " . $this->db->escape((string) $compte))
            ->group_by("compte2")
            ->get();
        $debit = $this->get_to_array($db_res);
        if (count($debit)) {
            $res = $debit[0]['debit'];
        } else {
            $res = 0;
        }

        return $res;
    }

    /**
     * Expression SQL de la date de gel de la section de l'écriture
     * (NULL si la section n'a pas de clôture).
     */
    private function freeze_date_sql() {
        return "(SELECT MAX(clotures.date) FROM clotures WHERE clotures.section = ecritures.club AND clotures.statut = 'en_vigueur')";
    }

    /**
     * Selectionne les lignes d'un achat gelée
     *
     * @param
     *            $achat
     */
    function select_frozen_lines($achat) {
        $db_res = $this->db
            ->select("achat, gel, date_op")
            ->from("ecritures")
            ->where("(gel != 0 or date_op <= " . $this->freeze_date_sql() . ")")
            ->where("achat = " . $this->db->escape((string) $achat))
            ->get();
        $res = $this->get_to_array($db_res);

        gvv_debug("frozen_lines achat=$achat: " . var_export($res, true));
        return $res;
    }

    /**
     * Selectionne les lignes d'un achat gelée
     *
     * @param
     *            $vol
     * @param $field nom
     *            du champ 'vol_planeur', 'vol_avion'
     */
    function select_flight_frozen_lines($vol, $field) {
        $db_res = $this->db
            ->select("achat, gel, $field, date_op")
            ->from("ecritures, achats")
            ->where("(gel != 0 or date_op <= " . $this->freeze_date_sql() . ")")
            ->where("achats.id = ecritures.achat")
            ->where("$field = " . $this->db->escape((string) $vol))
            ->get();
        $res = $this->get_to_array($db_res);
        gvv_debug("flight_frozen_lines vol=$vol: " . var_export($res, true));
        return $res;
    }

    /**
     * return true when there is at least one row in the ecritures
     * table with $account_id as $compte1 or $compte2 ant the other 
     * compte in the row being a compte with codec=102
     */
    function is_account_initialized($account_id) {
        $db_res = $this->db
            ->select("ecritures.id")
            ->from("ecritures")
            ->join("comptes as c1", "c1.id = ecritures.compte1", "left")
            ->join("comptes as c2", "c2.id = ecritures.compte2", "left")
            ->where("(compte1 = " . $this->db->escape((string) $account_id) . " AND c2.codec = '102') OR (compte2 = " . $this->db->escape((string) $account_id) . " AND c1.codec = '102')")
            ->limit(1)
            ->get();

        return $db_res->num_rows() > 0;
    }

    /**
     * Retourne un hash des montants par comptes
     * $list: list of array (size=5)
     * 'code' => string '654' (length=3)
     * 'compte' => string '144' (length=3)
     * 'nom' => string 'Redistributions Bourses et Subventions' (length=38)
     * 'montant' => string '1500.00' (length=7)
     * 'date_op' => string '2012-02-11' (length=10)
     * return:
     * ['cpt1' => 10, 'cpt2' => 100, 'cpt3' => 200, ...]
     */
    function montants($list) {
        $result = array();
        foreach ($list as $row) {
            $result[$row['compte']] = $row['montant'];
        }
        return $result;
    }

    /**
     * Retourne les données pour l'affichage du résultat
     *
     * return = (
     * 'controller' => 'comptes',
     * 'years' => [2012, 2013],
     * 'comptes_depenses' => [('code' => 6xx, 'nom' => 'xx', 'compte' => 'xxx'), ...],
     * 'comptes_recettes' => [('code' => 7xx, 'nom' => 'xx', 'compte' => 'xxx'), ...],
     * 'montants' => (
     * '2012' => ['recettes' => ['cpt1' => 10, 'cpt2' => 100, 'cpt3' => 200, ...],
     * 'depenses' => ['cpt1' => 10, 'cpt2' => 100, 'cpt3' => 200, ...],
     * 'total_recettes' => xxx,
     * 'total_depenses' => yyy],
     * '2013' => ['recettes' => ['cpt1' => 10, 'cpt2' => 100, 'cpt3' => 200, ...],
     * 'depenses' => ['cpt1' => 10, 'cpt2' => 100, 'cpt3' => 200, ...],
     * 'total_recettes' => xxx,
     * 'total_depenses' => yyy],
     * )
     * )
     */
    function select_resultat($year = "") {
        $result = array();
        $result['controller'] = "comptes";
        if ($year == "") {
            $year = $this->session->userdata('year');
        }
        $result['years'] = array(
            $year - 1,
            $year
        );

        // listes des comptes de dépenses et de recettes
        $this->load->model('comptes_model');
        // warning_list_of
        $result['comptes_depenses'] = $this->comptes_model->list_of_account('codec >= "6" and codec < "7"', 'codec');
        $result['comptes_recettes'] = $this->comptes_model->list_of_account('codec >= "7" and codec < "8"', 'codec');

        // gestion de la date d'affichage
        $balance_date = $this->session->userdata('balance_date');
        if ($balance_date) {
            $result['balance_date'] = $balance_date;
        } else {
            $result['balance_date'] = date('d/m/Y');
        }
        $date_op = date_ht2db($balance_date);

        $charges = $this->ecritures_model->select_depenses($year, "", $date_op);
        $total_charges = $charges[0]['montant'];
        $charges = $this->ecritures_model->select_depenses($year, "compte1", $date_op);

        $produits = $this->ecritures_model->select_recettes($year, "", $date_op);
        $total_produits = $produits[0]['montant'];
        $produits = $this->ecritures_model->select_recettes($year, "compte2", $date_op);

        $result['montants'][$year]['total_depenses'] = $total_charges;
        $result['montants'][$year]['total_recettes'] = $total_produits;
        $result['montants'][$year]['recettes'] = $this->montants($produits);
        $result['montants'][$year]['depenses'] = $this->montants($charges);

        // année précédante
        $year--;
        $date_op = "$year-12-31";

        $charges = $this->ecritures_model->select_depenses($year, "", $date_op);
        $total_charges = $charges[0]['montant'];
        $charges = $this->ecritures_model->select_depenses($year, "compte1", $date_op);

        $produits = $this->ecritures_model->select_recettes($year, "", $date_op);
        $total_produits = $produits[0]['montant'];
        $produits = $this->ecritures_model->select_recettes($year, "compte2", $date_op);

        $result['montants'][$year]['total_depenses'] = $total_charges;
        $result['montants'][$year]['total_recettes'] = $total_produits;
        $result['montants'][$year]['recettes'] = $this->montants($produits);
        $result['montants'][$year]['depenses'] = $this->montants($charges);

        return ($result);
    }

    /**
     * Retourne les données pour l'affichage du résultat avant et après dépréciations.
     *
     * Même structure que select_resultat() avec en plus :
     *   'comptes_depenses_hd' / 'comptes_recettes_hd' : comptes hors 68x/78x
     *   'montants_hd'   : montants N et N-1 hors 68x/78x
     *   'comptes_68'    : comptes de dotation aux dépréciations (68x)
     *   'comptes_78'    : comptes de reprises sur dépréciations (78x)
     *   'montants_dep'  : montants N et N-1 pour 68x et 78x
     */
    function select_resultat_avec_depreciation($year = "") {
        if ($year == "") {
            $year = $this->session->userdata('year');
        }
        $result = $this->select_resultat($year);
        $years = array($year - 1, $year);

        $this->load->model('comptes_model');

        // Comptes hors dépréciations (6xx hors 68x, 7xx hors 78x)
        // Les plages 69x et 79x n'existent pas dans le plan comptable français
        // standard et sont donc exclues par construction des filtres ci-dessous.
        $result['comptes_depenses_hd'] = $this->comptes_model->list_of_account(
            'codec >= "6" and codec < "68"', 'codec'
        );
        $result['comptes_recettes_hd'] = $this->comptes_model->list_of_account(
            'codec >= "7" and codec < "78"', 'codec'
        );

        // Comptes de dépréciations uniquement
        $result['comptes_68'] = $this->comptes_model->list_of_account(
            'codec >= "68" and codec < "69"', 'codec'
        );
        $result['comptes_78'] = $this->comptes_model->list_of_account(
            'codec >= "78" and codec < "79"', 'codec'
        );

        // Montants dépréciations (68x/78x), puis montants hors dépréciations
        // dérivés par soustraction — évite des requêtes SQL supplémentaires.
        $balance_date = $this->session->userdata('balance_date');
        $result['montants_hd']  = array();
        $result['montants_dep'] = array();

        foreach ($years as $y) {
            $date_op = ($y == $year)
                ? date_ht2db($balance_date)
                : "$y-12-31";

            // -- Dépréciations seules (68x et 78x) : 4 requêtes --
            $dep68_total  = $this->_select_codec_range($y, $date_op, '"68"', '"69"', '', 'depenses');
            $dep68_detail = $this->_select_codec_range($y, $date_op, '"68"', '"69"', 'compte1', 'depenses');
            $rec78_total  = $this->_select_codec_range($y, $date_op, '"78"', '"79"', '', 'recettes');
            $rec78_detail = $this->_select_codec_range($y, $date_op, '"78"', '"79"', 'compte2', 'recettes');

            $montants_68 = $this->montants($dep68_detail);
            $montants_78 = $this->montants($rec78_detail);

            $result['montants_dep'][$y] = array(
                'total_68'   => $dep68_total,
                'total_78'   => $rec78_total,
                'comptes_68' => $montants_68,
                'comptes_78' => $montants_78,
            );

            // -- Hors dépréciations : dérivé des données déjà présentes --
            $result['montants_hd'][$y] = array(
                'total_depenses' => $result['montants'][$y]['total_depenses'] - $dep68_total,
                'total_recettes' => $result['montants'][$y]['total_recettes'] - $rec78_total,
                'depenses'       => array_diff_key($result['montants'][$y]['depenses'], $montants_68),
                'recettes'       => array_diff_key($result['montants'][$y]['recettes'], $montants_78),
            );
        }

        return $result;
    }

    /**
     * Somme des charges ou produits pour une plage de codec donnée.
     *
     * @param int    $year       Année comptable
     * @param string $date_op    Date limite (format DB) ou '' pour toute l'année
     * @param string $codec_min  Borne inférieure incluse (ex: '"68"')
     * @param string $codec_max  Borne supérieure exclue  (ex: '"69"')
     * @param string $group_by   Alias SQL pour le GROUP BY ('compte1'|'compte2'|'')
     * @param string $side       'depenses' (compte1 = principal) ou 'recettes' (compte2 = principal)
     * @return float|array  Total si $group_by == '', tableau de lignes sinon
     */
    private function _select_codec_range($year, $date_op, $codec_min, $codec_max, $group_by, $side) {
        $main  = ($side == 'depenses') ? 'compte1' : 'compte2';
        $annul = ($side == 'depenses') ? 'compte2' : 'compte1';

        if ($date_op) {
            $when = "date_op <= \"$date_op\" and YEAR(date_op) = \"$year\"";
        } else {
            $when = "YEAR(date_op) = \"$year\"";
        }

        $this->db
            ->select("$main.codec as code, $main as compte, $main.nom as nom, sum(montant) as montant, ecritures.club")
            ->from("ecritures, comptes as compte1, comptes as compte2")
            ->where("ecritures.compte1 = compte1.id and ecritures.compte2 = compte2.id")
            ->where($when)
            ->where("$main.codec >= $codec_min and $main.codec < $codec_max")
            ->where("$annul.codec != \"120\" and $annul.codec != \"129\"");
        if ($this->sections_model->section()) {
            $this->db->where('ecritures.club', $this->sections_model->section_id());
        }
        $rows = $this->get_to_array($this->db->group_by($group_by)->order_by('code')->get());

        $index = array();
        foreach ($rows as $idx => $row) {
            $index[$row['compte']] = $idx;
        }

        // Annulations (écritures en sens inverse sur les comptes de la même plage)
        $gb2 = ($group_by == $main) ? $annul : $group_by;
        $this->db
            ->select("$annul.codec as code, $annul as compte, $annul.nom as nom, sum(montant) as montant, ecritures.club")
            ->from("ecritures, comptes as compte1, comptes as compte2")
            ->where("ecritures.compte1 = compte1.id and ecritures.compte2 = compte2.id")
            ->where($when)
            ->where("$annul.codec >= $codec_min and $annul.codec < $codec_max")
            ->where("$main.codec != \"120\" and $main.codec != \"129\"");
        if ($this->sections_model->section()) {
            $this->db->where('ecritures.club', $this->sections_model->section_id());
        }
        $annulations = $this->get_to_array($this->db->group_by($gb2)->order_by('code')->get());

        foreach ($annulations as $row) {
            $compte = $row['compte'];
            $montant = $row['montant'];
            if (array_key_exists($compte, $index)) {
                $rows[$index[$compte]]['montant'] -= $montant;
            } else {
                if ($group_by == "") {
                    if (!empty($rows)) $rows[0]['montant'] -= $montant;
                } else {
                    $row['montant'] = -$montant;
                    $rows[] = $row;
                }
            }
        }

        if ($group_by == "") {
            return empty($rows) ? 0 : (float) $rows[0]['montant'];
        }
        return $rows;
    }

    /**
     * Formate les information de resultat dans un tableau
     */
    function resultat_table($resultat, $links, $tab, $decimal_sep = '', $target = 'html') {
        $CI = &get_instance();
        $CI->lang->load('comptes');
        $CI->lang->load('sections'); // Charger les traductions des sections

        $tbl = array();
        $year = $resultat['years'][1];
        $previous_year = $resultat['years'][0];
        $tbl[0] = array(
            $this->lang->line("gvv_vue_comptes_short_field_codec"),
            $this->lang->line("comptes_label_expenses"),
            $this->lang->line("gvv_sections_element"), // Traduction pour Section
            $year,
            $previous_year,
            $tab,
            $this->lang->line("gvv_vue_comptes_short_field_codec"),
            $this->lang->line("comptes_label_earnings"),
            $this->lang->line("gvv_sections_element"), // Traduction pour Section
            $year,
            $previous_year
        );
        $line = 1;
        $offset = 7; // Décalé de 6 à 7 car on a ajouté une colonne
        $charges = $resultat['comptes_depenses'];
        $produits = $resultat['comptes_recettes'];
        for ($i = 0; $i < max(count($charges), count($produits)); $i++) {
            // Dépenses
            if (isset($charges[$i]['nom'])) {
                $code = $charges[$i]['codec'];
                $nom = $charges[$i]['nom'];
                $compte = $charges[$i]['id'];
                $section_name = isset($charges[$i]['section_name']) ? $charges[$i]['section_name'] : '';

                $tbl[$line][0] = ($links) ? anchor(controller_url("comptes/balance/$code"), texte_html($code)) : $code;
                $tbl[$line][1] = ($links) ? anchor(controller_url("compta/journal_compte/$compte"), texte_html($nom)) : $nom;
                $tbl[$line][2] = $section_name; // Nouvelle colonne Section

                $montant = isset($resultat['montants'][$year]['depenses'][$compte]) ? $resultat['montants'][$year]['depenses'][$compte] : '';
                $tbl[$line][3] = euro($montant, $decimal_sep, $target);

                $montant = isset($resultat['montants'][$previous_year]['depenses'][$compte]) ? $resultat['montants'][$previous_year]['depenses'][$compte] : '';
                $tbl[$line][4] = euro($montant, $decimal_sep, $target);
            } else {
                $tbl[$line][0] = '';
                $tbl[$line][1] = '';
                $tbl[$line][2] = '';
                $tbl[$line][3] = '';
                $tbl[$line][4] = '';
            }

            $tbl[$line][5] = $tab;

            // Recettes
            if (isset($produits[$i]['nom'])) {
                $code = $produits[$i]['codec'];
                $nom = $produits[$i]['nom'];
                $compte = $produits[$i]['id'];
                $section_name = isset($produits[$i]['section_name']) ? $produits[$i]['section_name'] : '';

                $tbl[$line][$offset + 0] = ($links) ? anchor(controller_url("comptes/balance/$code"), texte_html($code)) : $code;
                $tbl[$line][$offset + 1] = ($links) ? anchor(controller_url("compta/journal_compte/$compte"), texte_html($nom)) : $nom;
                $tbl[$line][$offset + 2] = $section_name; // Nouvelle colonne Section

                $montant = isset($resultat['montants'][$year]['recettes'][$compte]) ? $resultat['montants'][$year]['recettes'][$compte] : '';
                $tbl[$line][$offset + 3] = euro($montant, $decimal_sep, $target);

                $montant = isset($resultat['montants'][$previous_year]['recettes'][$compte]) ? $resultat['montants'][$previous_year]['recettes'][$compte] : '';
                $tbl[$line][$offset + 4] = euro($montant, $decimal_sep, $target);
            } else {
                $tbl[$line][$offset + 0] = '';
                $tbl[$line][$offset + 1] = '';
                $tbl[$line][$offset + 2] = '';
                $tbl[$line][$offset + 3] = '';
                $tbl[$line][$offset + 4] = '';
            }

            $line++;
        }

        $tbl[] = array(
            $tab,
            $tab,
            $tab,
            $tab,
            $tab,
            $tab,
            $tab,
            $tab,
            $tab,
            $tab,
            $tab  // Deux colonnes supplémentaires pour les sections
        );

        // Totaux
        $solde_charges_prec = $resultat['montants'][$previous_year]['total_depenses'];
        $solde_charges = $resultat['montants'][$year]['total_depenses'];
        $solde_produits_prec = $resultat['montants'][$previous_year]['total_recettes'];
        $solde_produits = $resultat['montants'][$year]['total_recettes'];
        $tbl[] = array(
            $tab,
            $this->lang->line("comptes_label_total_expenses"),
            $tab, // Colonne Section vide pour les totaux
            euro($solde_charges, $decimal_sep, $target),
            euro($solde_charges_prec, $decimal_sep, $target),
            $tab,
            $tab,
            $this->lang->line("comptes_label_total_incomes"),
            $tab, // Colonne Section vide pour les totaux
            euro($solde_produits, $decimal_sep, $target),
            euro($solde_produits_prec, $decimal_sep, $target)
        );

        // Pertes et benefices
        if ($solde_produits > $solde_charges) {
            $benefice = euro($solde_produits - $solde_charges, $decimal_sep, $target);
            $perte = '';
        } else {
            $perte = euro($solde_charges - $solde_produits, $decimal_sep, $target);
            $benefice = '';
        }

        if ($solde_produits_prec > $solde_charges_prec) {
            $benefice_prec = euro($solde_produits_prec - $solde_charges_prec, $decimal_sep, $target);
            $perte_prec = '';
        } else {
            $perte_prec = euro($solde_charges_prec - $solde_produits_prec, $decimal_sep, $target);
            $benefice_prec = '';
        }
        $tbl[] = array(
            $tab,
            $this->lang->line("comptes_label_total_benefices"),
            $tab, // Colonne Section vide
            $benefice,
            $benefice_prec,
            $tab,
            $tab,
            $this->lang->line("comptes_label_total_pertes"),
            $tab, // Colonne Section vide
            $perte,
            $perte_prec
        );

        // Totaux
        $total = euro(max($solde_charges, $solde_produits), $decimal_sep, $target);
        $total_prec = euro(max($solde_charges_prec, $solde_produits_prec), $decimal_sep, $target);
        // $tbl[] = array(
        //     $tab,
        //     $this->lang->line("comptes_label_total"),
        //     $total,
        //     $total_prec,
        //     $tab,
        //     $tab,
        //     $this->lang->line("comptes_label_total"),
        //     $total,
        //     $total_prec
        // );

        return $tbl;
    }

    /**
     * Formate le tableau résultat avant et après dépréciations.
     *
     * Structure produite (11 colonnes, même que resultat_table) :
     *   Lignes comptes hors 68x/78x
     *   Ligne vide
     *   Total charges hors dép. | Total produits hors dép.
     *   Titre "Résultat avant dépréciations"
     *   Perte/Bénéfice avant dépréciations
     *   Ligne vide
     *   Lignes comptes 68x | 78x
     *   Total dotations | Total reprises
     *   Ligne vide
     *   Titre "Résultat après dépréciations"
     *   Perte/Bénéfice final (identique à comptes/resultat)
     */
    function resultat_avec_depreciation_table($resultat, $links, $tab, $decimal_sep = '', $target = 'html') {
        $CI = &get_instance();
        $CI->lang->load('comptes');
        $CI->lang->load('sections');

        $year          = $resultat['years'][1];
        $previous_year = $resultat['years'][0];

        $empty_row = array_fill(0, 11, $tab);

        // ── En-tête ──────────────────────────────────────────────────────────
        $tbl = array();
        $tbl[] = array(
            $this->lang->line("gvv_vue_comptes_short_field_codec"),
            $this->lang->line("comptes_label_expenses"),
            $this->lang->line("gvv_sections_element"),
            $year,
            $previous_year,
            $tab,
            $this->lang->line("gvv_vue_comptes_short_field_codec"),
            $this->lang->line("comptes_label_earnings"),
            $this->lang->line("gvv_sections_element"),
            $year,
            $previous_year,
        );

        // ── Lignes comptes hors dépréciations ────────────────────────────────
        // Même pattern de tableau creux que resultat_table() : clé [6] absente,
        // clés [7..11] pour le côté produits. array_values() dans le DataTable
        // reindexe à [0..10] = 11 colonnes alignées avec l'en-tête.
        $charges_hd = $resultat['comptes_depenses_hd'];
        $produits_hd = $resultat['comptes_recettes_hd'];
        for ($i = 0; $i < max(count($charges_hd), count($produits_hd)); $i++) {
            if (isset($charges_hd[$i]['nom'])) {
                $code    = $charges_hd[$i]['codec'];
                $nom     = $charges_hd[$i]['nom'];
                $compte  = $charges_hd[$i]['id'];
                $section = isset($charges_hd[$i]['section_name']) ? $charges_hd[$i]['section_name'] : '';
                $tbl_0 = ($links) ? anchor(controller_url("comptes/balance/$code"), texte_html($code)) : $code;
                $tbl_1 = ($links) ? anchor(controller_url("compta/journal_compte/$compte"), texte_html($nom)) : $nom;
                $tbl_2 = $section;
                $tbl_3 = euro(
                    isset($resultat['montants_hd'][$year]['depenses'][$compte]) ? $resultat['montants_hd'][$year]['depenses'][$compte] : '',
                    $decimal_sep, $target
                );
                $tbl_4 = euro(
                    isset($resultat['montants_hd'][$previous_year]['depenses'][$compte]) ? $resultat['montants_hd'][$previous_year]['depenses'][$compte] : '',
                    $decimal_sep, $target
                );
            } else {
                $tbl_0 = ''; $tbl_1 = ''; $tbl_2 = ''; $tbl_3 = ''; $tbl_4 = '';
            }

            if (isset($produits_hd[$i]['nom'])) {
                $code    = $produits_hd[$i]['codec'];
                $nom     = $produits_hd[$i]['nom'];
                $compte  = $produits_hd[$i]['id'];
                $section = isset($produits_hd[$i]['section_name']) ? $produits_hd[$i]['section_name'] : '';
                $tbl_7  = ($links) ? anchor(controller_url("comptes/balance/$code"), texte_html($code)) : $code;
                $tbl_8  = ($links) ? anchor(controller_url("compta/journal_compte/$compte"), texte_html($nom)) : $nom;
                $tbl_9  = $section;
                $tbl_10 = euro(
                    isset($resultat['montants_hd'][$year]['recettes'][$compte]) ? $resultat['montants_hd'][$year]['recettes'][$compte] : '',
                    $decimal_sep, $target
                );
                $tbl_11 = euro(
                    isset($resultat['montants_hd'][$previous_year]['recettes'][$compte]) ? $resultat['montants_hd'][$previous_year]['recettes'][$compte] : '',
                    $decimal_sep, $target
                );
            } else {
                $tbl_7 = ''; $tbl_8 = ''; $tbl_9 = ''; $tbl_10 = ''; $tbl_11 = '';
            }

            // Tableau creux : clé [6] absente → 11 éléments après array_values()
            $tbl[] = array(
                0 => $tbl_0, 1 => $tbl_1, 2 => $tbl_2, 3 => $tbl_3, 4 => $tbl_4,
                5 => $tab,
                7 => $tbl_7, 8 => $tbl_8, 9 => $tbl_9, 10 => $tbl_10, 11 => $tbl_11,
            );
        }

        // ── Totaux hors dépréciations ────────────────────────────────────────
        $tbl[] = $empty_row;

        $tc_hd      = $resultat['montants_hd'][$year]['total_depenses'];
        $tc_hd_prec = $resultat['montants_hd'][$previous_year]['total_depenses'];
        $tp_hd      = $resultat['montants_hd'][$year]['total_recettes'];
        $tp_hd_prec = $resultat['montants_hd'][$previous_year]['total_recettes'];
        $tbl[] = array(
            $tab,
            $this->lang->line("comptes_label_total_charges_hd"),
            $tab,
            euro($tc_hd,      $decimal_sep, $target),
            euro($tc_hd_prec, $decimal_sep, $target),
            $tab,
            $tab,
            $this->lang->line("comptes_label_total_produits_hd"),
            $tab,
            euro($tp_hd,      $decimal_sep, $target),
            euro($tp_hd_prec, $decimal_sep, $target),
        );

        // ── Résultat avant dépréciations ─────────────────────────────────────
        $titre_avant = $this->lang->line("comptes_label_resultat_avant_dep");
        $titre_avant_fmt = ($target == 'html') ? "<strong>$titre_avant</strong>" : $titre_avant;
        $tbl[] = array($tab, $titre_avant_fmt, $tab, $tab, $tab, $tab, $tab, $tab, $tab, $tab, $tab);

        $res_hd      = $tp_hd      - $tc_hd;
        $res_hd_prec = $tp_hd_prec - $tc_hd_prec;

        if ($res_hd >= 0) {
            $benef_avant = euro($res_hd, $decimal_sep, $target);
            $perte_avant = '';
        } else {
            $benef_avant = '';
            $perte_avant = euro(-$res_hd, $decimal_sep, $target);
        }
        if ($res_hd_prec >= 0) {
            $benef_avant_prec = euro($res_hd_prec, $decimal_sep, $target);
            $perte_avant_prec = '';
        } else {
            $benef_avant_prec = '';
            $perte_avant_prec = euro(-$res_hd_prec, $decimal_sep, $target);
        }
        $tbl[] = array(
            $tab,
            $this->lang->line("comptes_label_avant_dep_benefices"),
            $tab,
            $benef_avant,
            $benef_avant_prec,
            $tab,
            $tab,
            $this->lang->line("comptes_label_avant_dep_pertes"),
            $tab,
            $perte_avant,
            $perte_avant_prec,
        );

        // ── Lignes comptes 68x / 78x ─────────────────────────────────────────
        $tbl[] = $empty_row;

        $comptes_68 = $resultat['comptes_68'];
        $comptes_78 = $resultat['comptes_78'];
        for ($i = 0; $i < max(count($comptes_68), count($comptes_78)); $i++) {
            if (isset($comptes_68[$i]['nom'])) {
                $code    = $comptes_68[$i]['codec'];
                $nom     = $comptes_68[$i]['nom'];
                $compte  = $comptes_68[$i]['id'];
                $section = isset($comptes_68[$i]['section_name']) ? $comptes_68[$i]['section_name'] : '';
                $tbl_0 = ($links) ? anchor(controller_url("comptes/balance/$code"), texte_html($code)) : $code;
                $tbl_1 = ($links) ? anchor(controller_url("compta/journal_compte/$compte"), texte_html($nom)) : $nom;
                $tbl_2 = $section;
                $tbl_3 = euro(
                    isset($resultat['montants_dep'][$year]['comptes_68'][$compte]) ? $resultat['montants_dep'][$year]['comptes_68'][$compte] : '',
                    $decimal_sep, $target
                );
                $tbl_4 = euro(
                    isset($resultat['montants_dep'][$previous_year]['comptes_68'][$compte]) ? $resultat['montants_dep'][$previous_year]['comptes_68'][$compte] : '',
                    $decimal_sep, $target
                );
            } else {
                $tbl_0 = ''; $tbl_1 = ''; $tbl_2 = ''; $tbl_3 = ''; $tbl_4 = '';
            }

            if (isset($comptes_78[$i]['nom'])) {
                $code    = $comptes_78[$i]['codec'];
                $nom     = $comptes_78[$i]['nom'];
                $compte  = $comptes_78[$i]['id'];
                $section = isset($comptes_78[$i]['section_name']) ? $comptes_78[$i]['section_name'] : '';
                $tbl_7  = ($links) ? anchor(controller_url("comptes/balance/$code"), texte_html($code)) : $code;
                $tbl_8  = ($links) ? anchor(controller_url("compta/journal_compte/$compte"), texte_html($nom)) : $nom;
                $tbl_9  = $section;
                $tbl_10 = euro(
                    isset($resultat['montants_dep'][$year]['comptes_78'][$compte]) ? $resultat['montants_dep'][$year]['comptes_78'][$compte] : '',
                    $decimal_sep, $target
                );
                $tbl_11 = euro(
                    isset($resultat['montants_dep'][$previous_year]['comptes_78'][$compte]) ? $resultat['montants_dep'][$previous_year]['comptes_78'][$compte] : '',
                    $decimal_sep, $target
                );
            } else {
                $tbl_7 = ''; $tbl_8 = ''; $tbl_9 = ''; $tbl_10 = ''; $tbl_11 = '';
            }

            // Tableau creux : clé [6] absente → 11 éléments après array_values()
            $tbl[] = array(
                0 => $tbl_0, 1 => $tbl_1, 2 => $tbl_2, 3 => $tbl_3, 4 => $tbl_4,
                5 => $tab,
                7 => $tbl_7, 8 => $tbl_8, 9 => $tbl_9, 10 => $tbl_10, 11 => $tbl_11,
            );
        }

        // ── Totaux dépréciations ─────────────────────────────────────────────
        $tot68      = $resultat['montants_dep'][$year]['total_68'];
        $tot68_prec = $resultat['montants_dep'][$previous_year]['total_68'];
        $tot78      = $resultat['montants_dep'][$year]['total_78'];
        $tot78_prec = $resultat['montants_dep'][$previous_year]['total_78'];
        $tbl[] = array(
            $tab,
            $this->lang->line("comptes_label_total_dep_charges"),
            $tab,
            euro($tot68,      $decimal_sep, $target),
            euro($tot68_prec, $decimal_sep, $target),
            $tab,
            $tab,
            $this->lang->line("comptes_label_total_dep_produits"),
            $tab,
            euro($tot78,      $decimal_sep, $target),
            euro($tot78_prec, $decimal_sep, $target),
        );

        // ── Résultat après dépréciations (= résultat complet) ────────────────
        $tbl[] = $empty_row;

        $titre_apres = $this->lang->line("comptes_label_resultat_apres_dep");
        $titre_apres_fmt = ($target == 'html') ? "<strong>$titre_apres</strong>" : $titre_apres;
        $tbl[] = array($tab, $titre_apres_fmt, $tab, $tab, $tab, $tab, $tab, $tab, $tab, $tab, $tab);

        $tc      = $resultat['montants'][$year]['total_depenses'];
        $tc_prec = $resultat['montants'][$previous_year]['total_depenses'];
        $tp      = $resultat['montants'][$year]['total_recettes'];
        $tp_prec = $resultat['montants'][$previous_year]['total_recettes'];

        if ($tp > $tc) {
            $benef_apres = euro($tp - $tc, $decimal_sep, $target);
            $perte_apres = '';
        } else {
            $benef_apres = '';
            $perte_apres = euro($tc - $tp, $decimal_sep, $target);
        }
        if ($tp_prec > $tc_prec) {
            $benef_apres_prec = euro($tp_prec - $tc_prec, $decimal_sep, $target);
            $perte_apres_prec = '';
        } else {
            $benef_apres_prec = '';
            $perte_apres_prec = euro($tc_prec - $tp_prec, $decimal_sep, $target);
        }
        $tbl[] = array(
            $tab,
            $this->lang->line("comptes_label_apres_dep_benefices"),
            $tab,
            $benef_apres,
            $benef_apres_prec,
            $tab,
            $tab,
            $this->lang->line("comptes_label_apres_dep_pertes"),
            $tab,
            $perte_apres,
            $perte_apres_prec,
        );

        return $tbl;
    }

    /**
     * retourne les dernières références
     *
     * @param unknown_type $term
     */
    function latest($field, $term) {
        $where = array(
            'achat' => 0
        );

        $this->db
            ->select($field . ", date_op")
            ->from("ecritures")
            ->where($where)
            ->like($field, $term);

        if ($this->sections_model->section()) {
            $this->db->where('ecritures.club', $this->sections_model->section_id());
        }

        $db_res = $this->db->group_by($field)
            ->order_by("date_op desc")
            ->limit(20)
            ->get();

        $select = $this->get_to_array($db_res);

        $res = array();
        foreach ($select as $row) {
            $res[] = $row[$field];
        }
        return $res;
    }

    function json_resultat($year) {
        $depenses = array();
        $recettes = array();
        $cumul_depenses = array();
        $cumul_recettes = array();
        $cumul_recettes[1] = 0;
        $cumul_depenses[1] = 0;
        for ($month = 1; $month <= 12; $month++) {
            $date_op = "$year-$month-01"; // first day of the month
            $date_op = date("Y-m-t", strtotime($date_op)); // last day of the month
            $current_date = date("Y-m-d");

            $datetime_op = new DateTime($date_op);
            $datetime_current = new DateTime($current_date);

            if ($datetime_current < $datetime_op) {
                break;
            }
            $charges = $this->ecritures_model->select_depenses($year, "", $date_op);
            $cumul_depenses[$month] = $charges[0]['montant'];

            $produits = $this->ecritures_model->select_recettes($year, "", $date_op);
            $cumul_recettes[$month] = $produits[0]['montant'];
        }

        $recettes[1] = $cumul_recettes[1];
        $depenses[1] = $cumul_depenses[1];

        for ($month = 2; $month <= 12; $month++) {
            if (isset($cumul_recettes[$month]) && isset($cumul_recettes[$month - 1])) {
                $recettes[$month] = $cumul_recettes[$month] - $cumul_recettes[$month - 1];
            } else {
                $recettes[$month] = 0;
            }
            if (isset($cumul_depenses[$month]) && isset($cumul_depenses[$month - 1])) {
                $depenses[$month] = $cumul_depenses[$month] - $cumul_depenses[$month - 1];
            } else {
                $depenses[$month] = 0;
            }
        }

        $json = "[[";
        $json .= join(", ", $cumul_depenses);
        $json .= "], [";
        $json .= join(", ", $cumul_recettes);
        $json .= "], [";
        $json .= join(", ", $depenses);
        $json .= "], [";
        $json .= join(", ", $recettes);
        $json .= "]]";
        // $json = "[[1, 3, 5], [4, 4]]";
        return $json;
    }

    /**
     * Retourne une chaine de caractère qui identifie un compte de façon unique.
     */
    public function image($key) {
        $vals = $this->get_by_id('id', $key);

        $date = date_db2ht($vals['date_op']);
        return $vals['id'] . ': ' . $date . " " . $vals['montant'] . "€ " . $vals['description'];
    }

    function charges_par_sections($year) {
        echo "charges_par_sections $year";
        exit;
    }

    /**
     * Retourne un tableau associatif qui peut-être utilisé dans un menu drop-down
     *
     * @param $where selection
     * @param $order ordre
     *            de tri
     */
    public function ecriture_selector($start_date, $end_date, $montant = 0, $compte1 = null, $compte2 = null, $reference_date = null, $delta = 5) {

        $this->db
            ->select("ecritures.id, ecritures.description, ecritures.date_op, ecritures.montant, ecritures.compte1, ecritures.compte2, ecritures.num_cheque")
            ->from("ecritures");

        if ($this->sections_model->section()) {
            $this->db->where('ecritures.club', $this->sections_model->section_id());
        }

        if ($montant) {
            $this->db->where("montant", $montant);
        }

        if ($compte1) {
            $this->db->where("compte1", $compte1);
        }
        if ($compte2) {
            $this->db->where("compte2", $compte2);
        }

        if ($start_date == "") {
            $start_date = date('Y-01-01'); // premier jour de l'année courante
        }

        $this->db->where("date_op >= " . $this->db->escape((string) $start_date));

        if ($end_date == "") {
            $end_date = date('Y-12-31'); // dernier jour de l'année courante
        }
        $this->db->where("date_op <= " . $this->db->escape((string) $end_date));

        if ($reference_date) {
            $this->db->where("ABS(DATEDIFF(date_op, \"$reference_date\")) <= $delta");
        }

        $this->db->where("ecritures.id NOT IN (SELECT id_ecriture_gvv FROM associations_ecriture WHERE id_ecriture_gvv IS NOT NULL)");

        $db_res = $this->db->order_by("date_op desc")->get();

        $last_query = $this->db->last_query();
        gvv_debug("sql ecriture_selector: " . $last_query);
        if ($db_res->num_rows() == 0) {
            return [];
        } else {
            $res = $db_res->result_array();
        }
        $hash = array();
        foreach ($res as $key => $row) {
            $hash[$row['id']] = $this->image($row['id']);

            $num_cheque = $row['num_cheque'];
            $hash[$row['id']] = date_db2ht($row['date_op'])
                . " " . euro($row['montant'])
                . " " . $row['description']
                . " " . $num_cheque;
        }
        // gvv_dump($hash, false);
        return $hash;
    }

    /**
     * Retourne un tableau associatif qui peut-être utilisé dans un menu drop-down
     *
     * @param $where selection
     * @param $order ordre
     *            de tri
     */
    public function ecriture_selector_lower_than($montant = 0, $compte1 = null, $compte2 = null, $reference_date = null, $delta = 5) {

        $this->db
            ->select("ecritures.id, ecritures.description, ecritures.date_op, ecritures.montant, ecritures.compte1, ecritures.compte2, ecritures.num_cheque")
            ->from("ecritures")
            ->where("ecritures.id NOT IN (SELECT id_ecriture_gvv FROM associations_ecriture)");

        if ($reference_date) {
            $this->db->where("ABS(DATEDIFF(date_op, \"$reference_date\")) <= $delta");
        }

        if ($montant) {
            $this->db->where("montant <=", $montant);
        }
        if ($compte1) {
            $this->db->where("compte1", $compte1);
        }
        if ($compte2) {
            $this->db->where("compte2", $compte2);
        }
        if ($this->sections_model->section()) {
            $this->db->where('ecritures.club', $this->sections_model->section_id());
        }
        $db_res = $this->db->order_by("date_op desc")->get();

        gvv_debug("sql ecriture_selector: " . $this->db->last_query());
        if ($db_res->num_rows() == 0) {
            return [];
        } else {
            $res = $db_res->result_array();
        }
        $hash = array();
        foreach ($res as $key => $row) {
            $hash[$row['id']] = $this->image($row['id']);

            $num_cheque = $row['num_cheque'];
            $image = date_db2ht($row['date_op'])
                . " " . euro($row['montant'])
                . " " . $row['description']
                . " " . $num_cheque;
            $hash[$row['id']] = ['montant' => $row['montant'], 'image' => $image];
        }
        // gvv_dump($hash, false);
        return $hash;
    }

    /**
     * Retourne les écritures OpenFlyers
     *
     * @param $start_date date de début
     * @param $end_date date de fin
     * @param $compte à filtrer (0 pour tous)
     * @return array Liste des écritures OpenFlyers
     */
    function select_ecritures_openflyers($start_date = "", $end_date = "", $compte = 0) {
        $this->db->select("ecritures.id, date_op, montant, ecritures.description, ecritures.compte1, ecritures.compte2, num_cheque, gel")
            ->select("compte1.nom as compte1_nom, compte1.codec as compte1_codec, compte1.club as compte1_club")
            ->select("compte2.nom as compte2_nom, compte2.codec as compte2_codec, compte2.club as compte2_club")
            ->from("ecritures")
            ->join("comptes as compte1", "compte1.id = ecritures.compte1", "left")
            ->join("comptes as compte2", "compte2.id = ecritures.compte2", "left")
            ->where("(compte1.codec = '411' OR compte2.codec = '411')");

        if ($start_date) {
            $this->db->where("date_op >= " . $this->db->escape((string) $start_date));
        }
        if ($end_date) {
            $this->db->where("date_op <= " . $this->db->escape((string) $end_date));
        }

        if ($compte != 0) {
            $this->db->where("(ecritures.compte1 = $compte OR ecritures.compte2 = $compte)");
        }

        if ($this->sections_model->section()) {
            $this->db->where('compte1.club', $this->sections_model->section_id());
            $this->db->where('compte2.club', $this->sections_model->section_id());
        }

        $db_res = $this->db->order_by('date_op')->get();

        gvv_debug("sql: rapprochements ecritures: " . $this->db->last_query());

        return $this->get_to_array($db_res);
    }

    /**
     * Delete all attachments associated with an ecriture and their files
     *
     * This method is called before deleting an ecriture to ensure all associated
     * attachments and their physical files are properly cleaned up, recovering storage space.
     *
     * @param int $ecriture_id The ID of the ecriture being deleted
     */
    private function delete_attachments_for_ecriture($ecriture_id) {
        // Get all attachments for this ecriture
        $attachments = $this->db
            ->select('id, file')
            ->from('attachments')
            ->where('referenced_table', 'ecritures')
            ->where('referenced_id', $ecriture_id)
            ->get()
            ->result_array();

        if (empty($attachments)) {
            gvv_debug("No attachments found for ecriture $ecriture_id");
            return;
        }

        $deleted_files = 0;
        $deleted_records = 0;
        $total_size = 0;

        // Delete each attachment file and database record
        foreach ($attachments as $attachment) {
            $file_path = gvv_file_path('uploads', $attachment['file']);
            $attachment_id = $attachment['id'];

            // Fichier supprimé seulement si la suppression est enregistrée
            if ($file_path) {
                $total_size += filesize($file_path);
                $deleted_files++;
                Transaction_metier::apres_validation(
                    function () use ($file_path) {
                        if (!@unlink($file_path)) {
                            gvv_error("Failed to delete attachment file: $file_path");
                        }
                    });
            } else {
                gvv_debug("Attachment file not found or empty path: " . $attachment['file']);
            }

            // Delete database record
            if ($this->db->delete('attachments', ['id' => $attachment_id])) {
                $deleted_records++;
            } else {
                gvv_error("Failed to delete attachment record: $attachment_id");
            }
        }

        // Log summary
        if ($deleted_files > 0 || $deleted_records > 0) {
            $total_size_mb = round($total_size / (1024 * 1024), 2);
            gvv_info("Deleted $deleted_files file(s) and $deleted_records attachment record(s) for ecriture $ecriture_id, recovered {$total_size_mb}MB storage");
        }
    }

    /**
     * Retourne les écritures OpenFlyers
     *
     * @param $start_date date de début
     * @param $end_date date de fin
     * @param $compte à filtrer (0 pour tous)
     * @return array Liste des écritures OpenFlyers
     */
    function select_ecritures_rapprochements($start_date = "", $end_date = "", $compte = 0) {
        $this->db->select("ecritures.id, date_op, montant, ecritures.description, ecritures.compte1, ecritures.compte2, num_cheque, gel")
            ->select("compte1.nom as compte1_nom, compte1.codec as compte1_codec, compte1.club as compte1_club")
            ->select("compte2.nom as compte2_nom, compte2.codec as compte2_codec, compte2.club as compte2_club")
            ->from("ecritures")
            ->join("comptes as compte1", "compte1.id = ecritures.compte1", "left")
            ->join("comptes as compte2", "compte2.id = ecritures.compte2", "left");

        if ($start_date) {
            $this->db->where("date_op >= " . $this->db->escape((string) $start_date));
        }
        if ($end_date) {
            $this->db->where("date_op <= " . $this->db->escape((string) $end_date));
        }

        if ($compte != 0) {
            $this->db->where("(ecritures.compte1 = $compte OR ecritures.compte2 = $compte)");
        }

        if ($this->sections_model->section()) {
            $this->db->where('compte1.club', $this->sections_model->section_id());
            $this->db->where('compte2.club', $this->sections_model->section_id());
        }

        $db_res = $this->db->order_by('date_op')->get();

        gvv_debug("sql: rapprochements ecritures: " . $this->db->last_query());

        return $this->get_to_array($db_res);
    }

    /**
     * Get data for DataTables server-side processing
     * 
     * @param array $params Parameters: compte, start, length, search, order_column, order_direction
     * @return array Array with 'data' and 'filtered_count' keys
     */
    function get_datatable_data($params) {
        $compte = $params['compte'];
        $start = intval($params['start']);
        $length = intval($params['length']);
        $search = $params['search'];
        $order_column = $params['order_column'];
        $order_direction = strtoupper($params['order_direction']);

        // Validate order direction
        if (!in_array($order_direction, ['ASC', 'DESC'])) {
            $order_direction = 'DESC';
        }

        // Determine which section to use: explicit section_id parameter takes priority over session
        $section_id = null;
        if (isset($params['section_id']) && $params['section_id'] !== null) {
            // Explicit section provided (e.g., when viewing account from different section)
            $section_id = $params['section_id'];
        } else {
            // Fall back to session section
            $has_section = $this->sections_model->section();
            $section_id = $has_section ? $this->sections_model->section_id() : null;
        }

        // Use the same query structure as select_journal but with modifications for DataTables
        $where = "ecritures.compte1 = compte1.id and ecritures.compte2 = compte2.id";
        
        if ($compte != '') {
            $where .= $this->_filtrage_compte($compte);
            $individual = TRUE;
        } else {
            $individual = FALSE;
        }

        $filtrage = $this->filtrage('', $individual);

        $select = "ecritures.id, ecritures.annee_exercise, date_op, ";
        $select .= "montant, ecritures.description, num_cheque, quantite, achat, prix, gel, ecritures.cloture_id, ecritures.club as club";
        $select .= ", ecritures.compte1, compte1.nom as nom_compte1, compte1.codec as code1";
        $select .= ", ecritures.compte2, compte2.nom as nom_compte2, compte2.codec as code2";

        $from = 'ecritures, comptes as compte1, comptes as compte2';

        // Build base query
        $this->db->select($select)->from($from)->where($where, NULL)->where($filtrage);

        if ($section_id) {
            $this->db->where('ecritures.club', $section_id);
        }

        // Apply search filter
        if (!empty($search)) {
            // Use older CI syntax for grouped WHERE conditions
            $search_where = "(compte1.nom LIKE '%" . $this->db->escape_like_str($search) . "%' OR " .
                           "compte2.nom LIKE '%" . $this->db->escape_like_str($search) . "%' OR " .
                           "ecritures.description LIKE '%" . $this->db->escape_like_str($search) . "%' OR " .
                           "ecritures.num_cheque LIKE '%" . $this->db->escape_like_str($search) . "%')";
            $this->db->where($search_where, NULL, FALSE);
        }

        // Get total count without pagination
        $count_query = clone $this->db;
        $filtered_count = $count_query->count_all_results();

        // Apply ordering
        $order_by = 'date_op, ecritures.id'; // Default ordering like in select_journal
        if ($order_column == 'date_op') {
            $order_by = "date_op $order_direction, ecritures.id $order_direction";
        } else if ($order_column == 'description') {
            $order_by = "ecritures.description $order_direction";
        } else if ($order_column == 'autre_compte') {
            // For autre_compte, we need complex ordering since it depends on which account we're viewing
            $order_by = "IF(ecritures.compte1 = $compte, compte2.nom, compte1.nom) $order_direction";
        }

        $this->db->order_by($order_by);

        // Apply pagination
        if ($length > 0) {
            $this->db->limit($length, $start);
        }

        $db_res = $this->db->get();
        $result = $this->get_to_array($db_res);

        // Process the results the same way as select_journal does
        $solde = "";
        if ($compte != '') {
            $cnt = 0;
            foreach ($result as $line => $row) {
                $cnt++;
                if ($cnt == 1) {
                    // première ligne de résultat, on initialise le solde
                    // Utiliser la même méthode que select_journal: solde_compte avant la date + solde du jour avant l'id
                    // NOTE IMPORTANTE: contrairement au calcul chrono précédent qui appliquait filtrage et section,
                    // solde_compte calcule le solde TOTAL du compte (sans filtres de période/section)
                    // car c'est le vrai solde comptable. Les filtres ne servent qu'à afficher un sous-ensemble d'écritures.
                    $solde = $this->solde_compte($compte, $row['date_op'], '<', false, $section_id);
                    $solde += $this->solde_jour($compte, $row['date_op'], $row['id']);
                }

                if ($row['compte1'] == $compte) {
                    $result[$line]['autre_code'] = $row['code2'];
                    $result[$line]['autre_compte'] = $row['compte2'];
                    $result[$line]['autre_nom_compte'] = $row['nom_compte2'];
                    $result[$line]['debit'] = $row['montant'];
                    $result[$line]['credit'] = '';
                    $solde -= $row['montant'];
                    $result[$line]['solde'] = $solde;
                } else {
                    $result[$line]['autre_code'] = $row['code1'];
                    $result[$line]['autre_compte'] = $row['compte1'];
                    $result[$line]['autre_nom_compte'] = $row['nom_compte1'];
                    $result[$line]['debit'] = '';
                    $result[$line]['credit'] = $row['montant'];
                    $solde += $row['montant'];
                    $result[$line]['solde'] = $solde;
                }
                
                if ($row['prix'] < 0) {
                    $result[$line]['prix'] = '';
                }
            }
        }

        return [
            'data' => $result,
            'filtered_count' => $filtered_count
        ];
    }

    // ========================================================================
    // MODE RAN (Retrospective Adjustment Nullification)
    // Fonctions pour la ventilation rétrospective avec compensation automatique
    // ========================================================================

    /**
     * Identifier les comptes nécessitant une compensation
     *
     * Retourne les comptes qui ont une écriture d'initialisation avec le compte 102
     * et leur impact (débit - crédit) dans l'écriture en cours
     *
     * CONTRAINTE: Les écritures impliquant au moins un compte 102 ne sont pas compensées.
     * Dans ce cas, le mode RAN sert uniquement à désactiver le contrôle de la date de gel.
     *
     * @param int $compte1 ID du premier compte (débit)
     * @param int $compte2 ID du deuxième compte (crédit)
     * @param float $montant Montant de l'écriture
     * @param int $section_id ID de la section
     * @return array Tableau associatif [compte_id => montant_impact]
     */
    public function identifier_comptes_a_compenser($compte1, $compte2, $montant, $section_id) {
        $comptes = array();

        // Vérifier si l'un des comptes est un compte 102
        $info_compte1 = $this->comptes_model->get_by_id('id', $compte1);
        $info_compte2 = $this->comptes_model->get_by_id('id', $compte2);
        $is_compte1_102 = isset($info_compte1['codec']) && $info_compte1['codec'] == '102';
        $is_compte2_102 = isset($info_compte2['codec']) && $info_compte2['codec'] == '102';

        // Si au moins un des comptes est 102, pas de compensation
        if ($is_compte1_102 || $is_compte2_102) {
            gvv_info("RAN: Écriture impliquant le compte 102 détectée - pas de compensation automatique");
            return $comptes;  // Retourne un tableau vide
        }

        // Vérifier compte1 (débit) - impact négatif sur le solde
        if ($this->is_account_initialized($compte1)) {
            $comptes[$compte1] = -$montant;  // Débit = diminution du solde
        }

        // Vérifier compte2 (crédit) - impact positif sur le solde
        if ($this->is_account_initialized($compte2)) {
            $comptes[$compte2] = $montant;   // Crédit = augmentation du solde
        }

        gvv_debug("RAN: Comptes à compenser - compte1=$compte1 (impact=-$montant), compte2=$compte2 (impact=+$montant)");
        gvv_debug("RAN: Comptes identifiés: " . var_export($comptes, true));

        return $comptes;
    }

    /**
     * Passer une écriture de compensation pour annuler l'impact sur un compte
     *
     * Si l'impact est négatif (compte débité), on crédite le compte et débite 102
     * Si l'impact est positif (compte crédité), on débite le compte et crédite 102
     *
     * @param string $date Date de l'écriture (format DB: YYYY-MM-DD)
     * @param int $compte_id ID du compte à compenser
     * @param float $impact Montant de l'impact (négatif=débit, positif=crédit)
     * @param int $section_id ID de la section
     * @param int $id_ecriture_ref ID de l'écriture principale (pour traçabilité)
     * @return int ID de l'écriture de compensation créée
     */
    public function passer_ecriture_compensation($date, $compte_id, $impact, $section_id, $id_ecriture_ref) {
        // Trouver le compte 102 correspondant à la section
        $compte_102 = $this->db
            ->select('id')
            ->from('comptes')
            ->where('codec', '102')
            ->where('club', $section_id)
            ->get()
            ->row();

        if (!$compte_102) {
            throw new Exception("RAN: Compte 102 non trouvé pour la section $section_id");
        }

        $compte_102_id = $compte_102->id;

        // Récupérer l'écriture initiale pour construire un libellé explicite
        $ecriture_initiale = $this->get_by_id('id', $id_ecriture_ref);
        $info_compte_init1 = $this->comptes_model->get_by_id('id', $ecriture_initiale['compte1']);
        $info_compte_init2 = $this->comptes_model->get_by_id('id', $ecriture_initiale['compte2']);
        $nom_compte_init1 = isset($info_compte_init1['nom']) ? $info_compte_init1['nom'] : "Compte " . $ecriture_initiale['compte1'];
        $nom_compte_init2 = isset($info_compte_init2['nom']) ? $info_compte_init2['nom'] : "Compte " . $ecriture_initiale['compte2'];

        // Déterminer la direction de la compensation
        if ($impact < 0) {
            // Le compte a été débité, on le crédite pour compenser
            // Débit 102, Crédit compte
            $compte1 = $compte_102_id;
            $compte2 = $compte_id;
            $montant = abs($impact);
        } else {
            // Le compte a été crédité, on le débite pour compenser
            // Débit compte, Crédit 102
            $compte1 = $compte_id;
            $compte2 = $compte_102_id;
            $montant = abs($impact);
        }

        // Préparer les données de l'écriture de compensation
        $data = array(
            'annee_exercise' => date('Y', strtotime($date)),
            'date_creation' => date('Y-m-d'),
            'date_op' => $date,
            'compte1' => $compte1,
            'compte2' => $compte2,
            'montant' => $montant,
            'description' => "Ajustement rétrospectif $nom_compte_init1 $nom_compte_init2",
            'num_cheque' => "Ecriture: $id_ecriture_ref",  // Référence à l'écriture principale
            'saisie_par' => $this->session->userdata('user'),
            'gel' => 0,
            'club' => $section_id
        );

        gvv_debug("RAN: Création écriture compensation - compte1=$compte1, compte2=$compte2, montant=$montant");

        // Créer l'écriture de compensation
        $id_compensation = $this->create_ecriture($data);

        gvv_info("RAN: Écriture de compensation $id_compensation créée pour l'écriture $id_ecriture_ref");

        return $id_compensation;
    }

    /**
     * Récupérer les soldes de tous les comptes au 01/01/2025 pour une section
     *
     * @param int $section_id ID de la section
     * @return array Tableau associatif [compte_id => solde]
     */
    public function get_soldes_au_01_01_2025($section_id) {
        $date = '2025-01-01';

        // Obtenir la liste de tous les comptes de la section
        $comptes = $this->db
            ->select('id')
            ->from('comptes')
            ->where('club', $section_id)
            ->get()
            ->result_array();

        $soldes = array();
        foreach ($comptes as $compte) {
            $compte_id = $compte['id'];
            $solde = $this->solde_compte($compte_id, $date, '<=');
            $soldes[$compte_id] = $solde;
        }

        gvv_debug("RAN: Soldes au $date pour section $section_id: " . count($soldes) . " comptes");

        return $soldes;
    }

    /**
     * Récupérer la liste des IDs des comptes initialisés avec le compte 102
     * pour une section donnée (en excluant le compte 102 lui-même)
     *
     * @param int $section_id ID de la section
     * @return array Liste des IDs de comptes
     */
    public function get_comptes_initialises($section_id) {
        // Récupérer tous les comptes de la section qui ont une écriture avec le compte 102
        $section_id = (int)$section_id;  // Sécurité: conversion en entier
        $query = "SELECT DISTINCT c.id
                  FROM comptes c
                  JOIN ecritures e ON (e.compte1 = c.id OR e.compte2 = c.id)
                  JOIN comptes c102 ON (
                      (e.compte1 = c102.id AND c102.codec = '102') OR
                      (e.compte2 = c102.id AND c102.codec = '102')
                  )
                  WHERE c.club = $section_id
                  AND c.codec != '102'";

        $result = $this->db->query($query);
        $comptes = array();
        foreach ($result->result_array() as $row) {
            $comptes[] = $row['id'];
        }

        gvv_debug("RAN: Comptes initialisés avec 102 pour section $section_id: " . count($comptes) . " comptes");

        return $comptes;
    }

    /**
     * Vérifier si deux tableaux de soldes sont identiques (à 0.01€ près)
     *
     * Seuls les comptes spécifiés dans $comptes_a_verifier sont vérifiés.
     * Cela permet de vérifier uniquement les comptes initialisés avec le compte 102,
     * car ce sont les seuls qui doivent rester stables au 01/01/2025.
     *
     * @param array $soldes_avant Soldes avant l'opération
     * @param array $soldes_apres Soldes après l'opération
     * @param array $comptes_a_verifier Liste des IDs de comptes à vérifier
     * @return bool|string True si identiques, message d'erreur détaillé sinon
     */
    public function soldes_identiques($soldes_avant, $soldes_apres, $comptes_a_verifier) {
        gvv_debug("RAN: Vérification de " . count($comptes_a_verifier) . " comptes initialisés");

        foreach ($comptes_a_verifier as $compte_id) {
            $avant = isset($soldes_avant[$compte_id]) ? $soldes_avant[$compte_id] : 0;
            $apres = isset($soldes_apres[$compte_id]) ? $soldes_apres[$compte_id] : 0;

            if (abs($apres - $avant) > 0.01) {
                // Récupérer les informations du compte pour un message d'erreur détaillé
                $compte = $this->comptes_model->get_by_id('id', $compte_id);
                $compte_nom = isset($compte['nom']) ? $compte['nom'] : "Compte inconnu";
                $compte_code = isset($compte['codec']) ? $compte['codec'] : "?";

                $difference = $apres - $avant;
                $message = "Mode RAN: Solde modifié pour le compte $compte_code - $compte_nom (ID: $compte_id)\n" .
                          "Solde avant: " . number_format($avant, 2, ',', ' ') . " €\n" .
                          "Solde après: " . number_format($apres, 2, ',', ' ') . " €\n" .
                          "Différence: " . number_format($difference, 2, ',', ' ') . " €";

                gvv_error("RAN: $message");
                return $message;
            }
        }

        return true;
    }

    /**
     * Saisir une écriture rétrospective avec compensation automatique (Mode RAN)
     *
     * Transaction atomique qui :
     * 1. Enregistre l'écriture principale en 2024
     * 2. Identifie les comptes ayant une initialisation avec 102
     * 3. Crée automatiquement les écritures de compensation
     * 4. Vérifie que les soldes au 01/01/2025 restent inchangés
     *
     * @param array $data Données de l'écriture (format standard create_ecriture)
     * @return array ['id_principale' => int, 'compensations' => array of ids] ou FALSE en cas d'erreur
     */
    public function saisir_ecriture_retrospective($data) {
        $date = $data['date_op'];
        $compte1 = $data['compte1'];
        $compte2 = $data['compte2'];
        $montant = $data['montant'];
        $section_id = $data['club'];

        // Validation : uniquement 2024
        if ($date < '2024-01-01' || $date >= '2025-01-01') {
            gvv_error("RAN: Date invalide ($date). Mode RAN uniquement pour l'année 2024");
            $this->session->set_userdata('ran_error', "Mode RAN: uniquement année 2024");
            return FALSE;
        }

        // $retrospective lève le verrou, uniquement pendant cette opération
        $this->retrospective = (bool) $this->config->item('ran_mode_enabled');
        try {
            return Transaction_metier::executer($this->db, function () use (
                $data, $date, $compte1, $compte2, $montant, $section_id) {
                // ÉTAPE 1 : Récupérer les soldes actuels au 01/01/2025
                $soldes_avant = $this->get_soldes_au_01_01_2025($section_id);
                gvv_debug("RAN: Soldes avant: " . count($soldes_avant) . " comptes");

                // ÉTAPE 2 : Passer l'écriture 2024 normalement
                $id_ecriture = $this->create_ecriture($data);
                if (!$id_ecriture) {
                    throw new Exception("RAN: Échec de la création de l'écriture principale");
                }
                gvv_info("RAN: Écriture principale créée (ID: $id_ecriture)");

                // ÉTAPE 3 : Identifier les comptes concernés (ayant une initialisation avec 102)
                $comptes_a_compenser = $this->identifier_comptes_a_compenser($compte1, $compte2, $montant, $section_id);
                gvv_debug("RAN: " . count($comptes_a_compenser) . " comptes à compenser");

                // ÉTAPE 4 : Pour chaque compte, passer les écritures de compensation
                $compensations = array();
                foreach ($comptes_a_compenser as $compte_id => $impact) {
                    $id_compensation = $this->passer_ecriture_compensation(
                        $date,
                        $compte_id,
                        $impact,
                        $section_id,
                        $id_ecriture
                    );
                    $compensations[] = $id_compensation;
                }

                // ÉTAPE 5 : Vérifier la cohérence des soldes finaux
                // IMPORTANT : Si aucune compensation n'a été générée (écriture avec compte 102),
                // il est normal que les soldes changent, donc on ne vérifie pas
                if (count($compensations) > 0) {
                    $soldes_apres = $this->get_soldes_au_01_01_2025($section_id);
                    gvv_debug("RAN: Soldes après: " . count($soldes_apres) . " comptes");

                    // Récupérer la liste des comptes initialisés avec 102 (ce sont les seuls à vérifier)
                    $comptes_a_verifier = $this->get_comptes_initialises($section_id);

                    $verification = $this->soldes_identiques($soldes_avant, $soldes_apres, $comptes_a_verifier);
                    if ($verification !== true) {
                        // $verification contient le message d'erreur détaillé
                        throw new Exception("ERREUR CRITIQUE: Soldes 01/01/2025 modifiés après compensation !\n\n" . $verification);
                    }

                    gvv_info("RAN: Vérification réussie - Soldes 01/01/2025 inchangés");
                } else {
                    gvv_info("RAN: Pas de compensation (écriture avec compte 102) - vérification des soldes ignorée");
                }

                $this->clotures_model->adapter_saisie_ran(
                    array_merge(array($id_ecriture), $compensations));

                gvv_info("RAN: Transaction complétée avec succès - Écriture $id_ecriture avec " . count($compensations) . " compensations");

                return array(
                    'id_principale' => $id_ecriture,
                    'compensations' => $compensations
                );
            });

        } catch (Exception $e) {
            gvv_error("RAN: Erreur - " . $e->getMessage());
            // Stocker l'erreur dans une variable de session temporaire (pas flashdata)
            // pour qu'elle soit accessible immédiatement dans le contrôleur
            $this->session->set_userdata('ran_error', "Mode RAN: " . $e->getMessage());
            return FALSE;
        } finally {
            $this->retrospective = false;
        }
    }

    /**
     * Vrai pendant une saisie en mode RAN, pour une écriture de 2024 : seule
     * exception au verrou des exercices clos.
     */
    private function saisie_retrospective($date) {
        return $this->retrospective && substr($date, 0, 5) === '2024-';
    }

    /**
     * Calcule le solde d'un compte ou d'un groupe de comptes de gestion
     * 
     * Dépenses (6xx): SUM(débits sur compte1) - SUM(crédits sur compte2)
     * Recettes (7xx): SUM(crédits sur compte2) - SUM(débits sur compte1)
     * 
     * @param string $date_op Date limite (format AAAA-MM-JJ)
     * @param int $compte ID du compte spécifique (optionnel)
     * @param string $codec_min Codec minimum (optionnel)
     * @param string $codec_max Codec maximum (optionnel)
     * @param int $section_id ID de la section (optionnel)
     * @return float Le solde calculé
     */
    public function solde_compte_gestion($date_op, $compte = "", $codec_min = "", $codec_max = "", $section_id = 0) {
        // Déterminer l'année de référence depuis $date_op
        $date_parts = explode('-', $date_op);
        if (count($date_parts) !== 3) {
            gvv_error("solde_compte_gestion: format de date invalide: $date_op");
            return 0;
        }
        $year = $date_parts[0];
        $date_debut = "$year-01-01";

        // Une écriture au moins dans la période, sinon le solde est nul
        $this->db->select('ecritures.compte1, ecritures.compte2,'
                . ' compte1.codec as codec1, compte2.codec as codec2')
            ->from('ecritures')
            ->join('comptes as compte1', 'ecritures.compte1 = compte1.id', 'left')
            ->join('comptes as compte2', 'ecritures.compte2 = compte2.id', 'left')
            ->where('ecritures.date_op >=', $date_debut)
            ->where('ecritures.date_op <=', $date_op)
            ->where('compte1.codec !=', '120')
            ->where('compte1.codec !=', '129')
            ->where('compte2.codec !=', '120')
            ->where('compte2.codec !=', '129');

        // Appliquer les filtres si fournis
        if (!empty($compte)) {
            $this->db->where('(ecritures.compte1 = ' . intval($compte) . ' OR ecritures.compte2 = ' . intval($compte) . ')');
        }
        if (!empty($codec_min) && !empty($codec_max)) {
            $this->db->where('((compte1.codec >= "' . $this->db->escape_str($codec_min) . '" AND compte1.codec <= "' . $this->db->escape_str($codec_max) . '") OR (compte2.codec >= "' . $this->db->escape_str($codec_min) . '" AND compte2.codec <= "' . $this->db->escape_str($codec_max) . '"))');
        }
        if ($section_id > 0) {
            $this->db->where('ecritures.club', $section_id);
        }

        $result = $this->db->limit(1)->get();
        if ($result->num_rows() === 0) {
            return 0;
        }

        // Charge ou recette : d'après le compte ou la plage demandés. Le
        // premier compte de l'écriture peut être sa contrepartie (banque au
        // débit d'un avoir), et l'ordre des lignes n'est pas fixé.
        $first_row = $result->row();
        if (!empty($compte)) {
            // Le compte demandé est l'un des deux comptes de l'écriture
            $codec_ref = ((int) $first_row->compte1 === intval($compte))
                ? $first_row->codec1 : $first_row->codec2;
        } elseif (!empty($codec_min) && !empty($codec_max)) {
            $codec_ref = $codec_min;
        } else {
            // Ni compte ni plage : seul le premier compte de l'écriture
            // renseigne, sans garantie (aucun appelant ne passe par ici)
            $codec_ref = $first_row->codec1 ?: $first_row->codec2;
        }
        $is_charge = (intval(substr($codec_ref, 0, 1)) === 6);

        // Réinitialiser la requête pour le calcul du solde
        if ($is_charge) {
            // Dépenses: débits sur compte1 - crédits sur compte2
            if (!empty($compte)) {
                // When filtering by specific compte, sum only when that compte is on the respective side
                $compte_int = intval($compte);
                $this->db->select("SUM(CASE WHEN ecritures.compte1 = $compte_int THEN ecritures.montant ELSE 0 END) as debits,
								   SUM(CASE WHEN ecritures.compte2 = $compte_int THEN ecritures.montant ELSE 0 END) as credits");
            } elseif (!empty($codec_min) && !empty($codec_max)) {
                // When filtering by codec range, sum only when the codec is on the respective side
                $codec_min_escaped = $this->db->escape_str($codec_min);
                $codec_max_escaped = $this->db->escape_str($codec_max);
                $this->db->select("SUM(CASE WHEN compte1.codec >= \"$codec_min_escaped\" AND compte1.codec <= \"$codec_max_escaped\" THEN ecritures.montant ELSE 0 END) as debits,
								   SUM(CASE WHEN compte2.codec >= \"$codec_min_escaped\" AND compte2.codec <= \"$codec_max_escaped\" THEN ecritures.montant ELSE 0 END) as credits");
            } else {
                // No specific filter, sum all
                $this->db->select('SUM(CASE WHEN ecritures.compte1 IS NOT NULL THEN ecritures.montant ELSE 0 END) as debits,
								   SUM(CASE WHEN ecritures.compte2 IS NOT NULL THEN ecritures.montant ELSE 0 END) as credits');
            }
            $this->db->from('ecritures')
				->join('comptes as compte1', 'ecritures.compte1 = compte1.id', 'left')
				->join('comptes as compte2', 'ecritures.compte2 = compte2.id', 'left')
				->where('ecritures.date_op >=', $date_debut)
				->where('ecritures.date_op <=', $date_op)
				->where('compte1.codec !=', '120')
				->where('compte1.codec !=', '129')
				->where('compte2.codec !=', '120')
				->where('compte2.codec !=', '129');
        } else {
            // Recettes: crédits sur compte2 - débits sur compte1
            if (!empty($compte)) {
                // When filtering by specific compte, sum only when that compte is on the respective side
                $compte_int = intval($compte);
                $this->db->select("SUM(CASE WHEN ecritures.compte1 = $compte_int THEN ecritures.montant ELSE 0 END) as debits,
								   SUM(CASE WHEN ecritures.compte2 = $compte_int THEN ecritures.montant ELSE 0 END) as credits");
            } elseif (!empty($codec_min) && !empty($codec_max)) {
                // When filtering by codec range, sum only when the codec is on the respective side
                $codec_min_escaped = $this->db->escape_str($codec_min);
                $codec_max_escaped = $this->db->escape_str($codec_max);
                $this->db->select("SUM(CASE WHEN compte1.codec >= \"$codec_min_escaped\" AND compte1.codec <= \"$codec_max_escaped\" THEN ecritures.montant ELSE 0 END) as debits,
								   SUM(CASE WHEN compte2.codec >= \"$codec_min_escaped\" AND compte2.codec <= \"$codec_max_escaped\" THEN ecritures.montant ELSE 0 END) as credits");
            } else {
                // No specific filter, sum all
                $this->db->select('SUM(CASE WHEN ecritures.compte1 IS NOT NULL THEN ecritures.montant ELSE 0 END) as debits,
								   SUM(CASE WHEN ecritures.compte2 IS NOT NULL THEN ecritures.montant ELSE 0 END) as credits');
            }
            $this->db->from('ecritures')
				->join('comptes as compte1', 'ecritures.compte1 = compte1.id', 'left')
				->join('comptes as compte2', 'ecritures.compte2 = compte2.id', 'left')
				->where('ecritures.date_op >=', $date_debut)
				->where('ecritures.date_op <=', $date_op)
				->where('compte1.codec !=', '120')
				->where('compte1.codec !=', '129')
				->where('compte2.codec !=', '120')
				->where('compte2.codec !=', '129');
        }

        // Appliquer les filtres si fournis
        if (!empty($compte)) {
            $this->db->where('(ecritures.compte1 = ' . intval($compte) . ' OR ecritures.compte2 = ' . intval($compte) . ')');
        }
        if (!empty($codec_min) && !empty($codec_max)) {
            $this->db->where('((compte1.codec >= "' . $this->db->escape_str($codec_min) . '" AND compte1.codec <= "' . $this->db->escape_str($codec_max) . '") OR (compte2.codec >= "' . $this->db->escape_str($codec_min) . '" AND compte2.codec <= "' . $this->db->escape_str($codec_max) . '"))');
        }
        if ($section_id > 0) {
            $this->db->where('ecritures.club', $section_id);
        }

        $result = $this->db->get()->row();

        $debits = floatval($result->debits ?: 0);
        $credits = floatval($result->credits ?: 0);

        if ($is_charge) {
            return $debits - $credits;
        } else {
            return $credits - $debits;
        }
    }

    /**
     * Retourne un sélecteur d'écritures pour une année donnée (pour big_select).
     * Clé = id ecriture, valeur = libellé affiché.
     */
    public function selector_for_transfer($year) {
        $select  = "ecritures.id, ecritures.date_op, ecritures.montant, ecritures.description, ecritures.num_cheque";
        $select .= ", c1.codec as code1, c1.nom as nom1, c2.codec as code2, c2.nom as nom2";

        $res = $this->db
            ->select($select)
            ->from('ecritures')
            ->join('comptes as c1', 'c1.id = ecritures.compte1')
            ->join('comptes as c2', 'c2.id = ecritures.compte2')
            ->where('YEAR(ecritures.date_op)', (int)$year)
            ->order_by('ecritures.date_op ASC, ecritures.id ASC')
            ->get()->result_array();

        $hash = [];
        foreach ($res as $row) {
            $label = date_db2ht($row['date_op'])
                . ' - ' . $row['code1'] . ' ' . $row['nom1']
                . ' → ' . $row['code2'] . ' ' . $row['nom2']
                . ' - ' . euro($row['montant'], ',', 'csv')
                . ($row['description'] ? ' - ' . $row['description'] : '')
                . ($row['num_cheque']  ? ' [' . $row['num_cheque'] . ']' : '');
            $hash[$row['id']] = $label;
        }
        return $hash;
    }

    /**
     * Retourne les données complètes d'une liste d'écritures (avec codecs et noms des comptes).
     * Utilisé pour la génération du fichier d'export.
     */
    public function get_by_ids_for_export(array $ids) {
        if (empty($ids)) {
            return [];
        }
        $safe_ids = array_map('intval', $ids);

        $select  = "ecritures.id, ecritures.annee_exercise, ecritures.date_op, ecritures.montant";
        $select .= ", ecritures.description, ecritures.num_cheque, ecritures.type";
        $select .= ", ecritures.quantite, ecritures.prix, ecritures.categorie, ecritures.saisie_par";
        $select .= ", ecritures.compte1 as compte1_id, c1.codec as compte1_codec, c1.nom as compte1_nom, s1.nom as compte1_section";
        $select .= ", ecritures.compte2 as compte2_id, c2.codec as compte2_codec, c2.nom as compte2_nom, s2.nom as compte2_section";

        return $this->db
            ->select($select)
            ->from('ecritures')
            ->join('comptes as c1', 'c1.id = ecritures.compte1')
            ->join('comptes as c2', 'c2.id = ecritures.compte2')
            ->join('sections as s1', 's1.id = c1.club', 'left')
            ->join('sections as s2', 's2.id = c2.club', 'left')
            ->where_in('ecritures.id', $safe_ids)
            ->order_by('ecritures.date_op ASC, ecritures.id ASC')
            ->get()->result_array();
    }

    // ...existing code...
}

/* End of file */
