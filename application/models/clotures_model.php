<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

$CI = &get_instance();
$CI->load->model('common_model');

/**
 *	Accès base Clotures
 *
 *  C'est un CRUD de base, la seule chose que fait cette classe
 *  est de définir le nom de la table. Tous les méthodes sont 
 *  implémentés dans Common_Model
 */
class Clotures_model extends Common_Model {
    public $table = 'clotures';
    protected $primary_key = 'id';

    public function __construct() {
        parent::__construct();
        $this->load->model('sections_model');
    }

    /**
     *	Retourne le tableau tableau utilisé pour l'affichage par page
     *	@return objet		  La liste
     */
    public function select_page($nb = 1000, $debut = 0) {
        $where = array();
        $section = $this->section();
        if ($section && isset($section['id'])) {
            $where['section'] = $section['id'];
        }

        $select = $this->select_columns('id, date, section, description', $nb, $debut, $where);
        $this->gvvmetadata->store_table("vue_clotures", $select);
        return $select;
    }


    /**
     * Retourne une chaîne de caractère qui identifie une ligne de façon unique.
     * Cette chaîne est utilisé dans les affichages.
     * Par défaut elle retourne la valeur de la clé, mais elle est conçue pour être
     * surchargée.
     */
    public function image($key) {
        if ($key == "")
            return "";
        $vals = $this->get_by_id('id', $key);
        if (array_key_exists('id', $vals) && array_key_exists('section', $vals)) {
            return $vals['date'] . " " . $vals['section'] . " " . $vals['description'];
        } else {
            return "clôture inconnue $key";
        }
    }



    /**
     * Retrieves the most recent freeze date for a given section
     * 
     * @param bool $localized Whether to return the date in localized format
     * @param string $section_id Optional section identifier to filter the freeze date
     * @return string The freeze date, either in database or localized format
     */
    public function freeze_date($localized = false, $section_id = "") {

        $this->db->select('*');
        $this->db->from('clotures');
        if ($section_id != "") {
            $this->db->where('section', $section_id);
        } else {
            $section = $this->sections_model->section();
            if ($section) {
                $this->db->where('section', $section['id']);
            }
        }
        $this->db->order_by('date', 'DESC');
        $this->db->order_by('id', 'DESC'); // En cas d'égalité de date
        $this->db->limit(1);

        $query = $this->db->get();

        if ($query->num_rows() <= 0) {
            return "";
        }

        $elt = $query->row();

        if ($localized)
            return date_db2ht($elt->date);
        else
            return $elt->date;
    }

    /**
     * Date de gel d'une section ; une section vide ou 0 désigne la section active.
     *
     * @return string date de gel au format AAAA-MM-JJ, '' si aucune clôture
     */
    public function section_freeze_date($section_id = '') {
        return $this->freeze_date(false, !empty($section_id) ? $section_id : '');
    }

    /**
     * Dates de gel de plusieurs sections, garanties jusqu'à la fin de la
     * transaction : une clôture attend que les écritures en cours soient
     * enregistrées, et réciproquement.
     *
     * @return array section => date AAAA-MM-JJ, sans les sections jamais closes
     */
    public function dates_gel_garanties(array $sections) {
        $ids = array_unique(array_map('intval', $sections));
        sort($ids);
        if (!$ids) {
            return array();
        }
        $liste = implode(',', $ids);
        $this->db->query("SELECT id FROM sections WHERE id IN ($liste)"
            . ' ORDER BY id LOCK IN SHARE MODE');
        // Lecture verrouillante : elle voit une clôture qui vient d'aboutir
        $lignes = $this->db->query('SELECT section, MAX(date) AS date'
            . " FROM clotures WHERE section IN ($liste) GROUP BY section"
            . ' LOCK IN SHARE MODE')->result_array();
        return array_filter(array_column($lignes, 'date', 'section'));
    }

    /**
     * Vrai si $date est dans la période clôturée de la section
     * (antérieure ou égale à sa date de gel).
     *
     * @param string $date AAAA-MM-JJ ou JJ/MM/AAAA
     */
    public function is_closed($date, $section_id = '') {
        return self::date_is_closed($date, $this->section_freeze_date($section_id));
    }

    /**
     * Règle de la période clôturée : $date est antérieure ou égale à $freeze_date.
     * Toujours faux sans date de gel ou si la date est invalide (le format des
     * dates saisies est contrôlé par ailleurs).
     *
     * @param string $date AAAA-MM-JJ ou JJ/MM/AAAA
     * @param string $freeze_date AAAA-MM-JJ, '' si aucune clôture
     */
    public static function date_is_closed($date, $freeze_date) {
        $date = self::db_date($date);
        $freeze_date = self::db_date($freeze_date);
        return $date !== null && $freeze_date !== null && $date <= $freeze_date;
    }

    /**
     * Convertit une date AAAA-MM-JJ ou JJ/MM/AAAA au format AAAA-MM-JJ.
     *
     * @return string|null null si la date n'est dans aucun de ces formats
     */
    public static function db_date($date) {
        $date = trim((string) $date);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return $date;
        }
        if (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $date, $m)) {
            return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
        }
        return null;
    }

    /**
     * Check if the freeze date is after or before a given date
     * parameters:
     *      $date : a localized string date
     * return: a boolean value
     */
    public function before_freeze_date($date) {

        $freeze_date = $this->freeze_date();
        if ($freeze_date)
            return ($freeze_date >= $date);
        else
            return false;
    }

    /**
     * Creates a new freeze date record
     * 
     * @param string $date The date for the freeze record in database format
     * @param string $description Optional description for the freeze date
     */
    public function create_freeze_date($date, $description = "") {
        $data['date'] = $date;
        $data['description'] = $description;
        $section = $this->sections_model->section();

        if ($section) {
            $data['section'] = $section['id'];
        }
        parent::create($data);
    }

    public function section_freeze_dates($localized = false) {
        $this->db->select('s.id, s.nom, s.description, MAX(c.date) as latest_cloture_date');
        $this->db->from('sections s');
        $this->db->join('clotures c', 's.id = c.section', 'left');
        $this->db->group_by('s.id, s.nom, s.description');
        $this->db->order_by('s.nom', 'ASC');

        $query = $this->db->get();

        $res = $query->result();
        if ($localized) {
            foreach ($res as $row) {
                if ($row->latest_cloture_date) {
                    $row->latest_cloture_date = date_db2ht($row->latest_cloture_date);
                }
            }
        }

        return $res;
    }
}

/* End of file */