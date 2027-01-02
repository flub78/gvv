<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

$CI = &get_instance();
$CI->load->model('common_model');

/**
 * Clôtures : dates de gel, photographies des soldes et historique. Seul point
 * d'écriture de ces tables.
 *
 * La date de gel d'une section est la plus récente de ses clôtures en vigueur.
 * Une clôture n'est jamais supprimée : rouvrir l'exercice la retire.
 *
 * Voir doc/design_notes/integrite_exercices_clos_design.md
 */
class Clotures_model extends Common_Model {
    public $table = 'clotures';
    protected $primary_key = 'id';

    public function __construct() {
        parent::__construct();
        $this->load->model('sections_model');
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
        $this->db->where('statut', 'en_vigueur');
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
            . " FROM clotures WHERE section IN ($liste)"
            . " AND statut = 'en_vigueur' GROUP BY section"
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

    public function section_freeze_dates($localized = false) {
        $this->db->select('s.id, s.nom, s.description, MAX(c.date) as latest_cloture_date');
        $this->db->from('sections s');
        $this->db->join('clotures c', 's.id = c.section'
            . " AND c.statut = 'en_vigueur'", 'left');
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

    // Clôtures

    /**
     * Réserve une section jusqu'à la fin de la transaction : les écritures en
     * cours y sont terminées, les suivantes attendent. À appeler avant toute
     * autre lecture, pour voir l'état après cette attente.
     */
    public function reserver_section($section) {
        $this->db->query('SELECT id FROM sections WHERE id = '
            . (int) $section . ' FOR UPDATE');
    }

    /** Clôtures en vigueur d'une section, la plus récente d'abord */
    public function en_vigueur($section) {
        return $this->db->where('section', (int) $section)
            ->where('statut', 'en_vigueur')
            ->order_by('date', 'DESC')->order_by('id', 'DESC')
            ->get($this->table)->result_array();
    }

    /** Dernière clôture en vigueur, NULL si la section n'en a pas */
    public function derniere($section) {
        $lignes = $this->en_vigueur($section);
        return $lignes ? $lignes[0] : null;
    }

    /** Nouvelle clôture, sans effet jusqu'à mettre_en_vigueur() */
    public function preparer($section, $date, $description) {
        return (int) $this->create(array('section' => (int) $section,
            'date' => $date, 'description' => $description,
            'statut' => 'retiree'));
    }

    public function mettre_en_vigueur($id) {
        $this->update('id', array('statut' => 'en_vigueur'), $id);
    }

    public function retirer($id) {
        $this->update('id', array('statut' => 'retiree'), $id);
    }

    // Photographies

    /**
     * Totaux de tous les comptes d'une section à une date, écritures de ce
     * jour comprises, en une seule requête.
     *
     * @return array compte => array(compte_id, codec, nom, debit, credit)
     */
    public function soldes($section, $date) {
        $section = (int) $section;
        $date = $this->db->escape($date);
        $totaux = function ($champ) use ($section, $date) {
            return "SELECT e.$champ AS compte, SUM(e.montant) AS total"
                . " FROM ecritures e JOIN comptes c ON c.id = e.$champ"
                . " WHERE c.club = $section AND e.date_op <= $date"
                . " GROUP BY e.$champ";
        };
        $lignes = $this->db->query('SELECT c.id AS compte_id, c.codec, c.nom,'
            . ' COALESCE(d.total, 0) AS debit,'
            . ' COALESCE(r.total, 0) AS credit FROM comptes c'
            . ' LEFT JOIN (' . $totaux('compte1') . ') d ON d.compte = c.id'
            . ' LEFT JOIN (' . $totaux('compte2') . ') r ON r.compte = c.id'
            . " WHERE c.club = $section ORDER BY c.codec, c.nom, c.id")
            ->result_array();
        return array_column($lignes, null, 'compte_id');
    }

    /** Photographie d'une clôture, dans la même forme que soldes() */
    public function photographie($cloture_id) {
        $lignes = $this->db->select('compte_id, codec, nom, debit, credit')
            ->where('cloture_id', (int) $cloture_id)
            ->order_by('codec, nom, compte_id')
            ->get('clotures_soldes')->result_array();
        return array_column($lignes, null, 'compte_id');
    }

    /** Enregistre les soldes de la section à la date de la clôture */
    public function photographier(array $cloture, $apres_coup = false) {
        $this->db->delete('clotures_soldes',
            array('cloture_id' => $cloture['id']));
        $lignes = array();
        foreach ($this->soldes($cloture['section'], $cloture['date'])
            as $solde) {
            $lignes[] = $this->signer(array_merge($solde,
                array('cloture_id' => $cloture['id'])));
        }
        if ($lignes) {
            $this->db->insert_batch('clotures_soldes', $lignes);
        }
        $this->update('id', array('photo_apres_coup' => $apres_coup ? 1 : 0),
            $cloture['id']);
    }

    /** Colonnes d'audit d'une ligne créée ici */
    private function signer(array $ligne) {
        return array_merge($ligne, array('created_at' => date('Y-m-d H:i:s'),
            'created_by' => substr($this->current_username(), 0, 25)));
    }

    /**
     * Comptes dont les totaux diffèrent entre deux relevés. Un compte absent
     * d'un relevé y compte pour zéro.
     *
     * @return array liste de compte_id, codec, nom, debit_avant, credit_avant,
     *     debit_apres, credit_apres
     */
    public static function differences(array $avant, array $apres) {
        $vide = array('debit' => 0, 'credit' => 0);
        $resultat = array();
        foreach ($avant + $apres as $id => $compte) {
            $a = isset($avant[$id]) ? $avant[$id] : $vide;
            $b = isset($apres[$id]) ? $apres[$id] : $vide;
            if (round($a['debit'] - $b['debit'], 2) != 0
                    || round($a['credit'] - $b['credit'], 2) != 0) {
                $resultat[] = array('compte_id' => (int) $id,
                    'codec' => $compte['codec'], 'nom' => $compte['nom'],
                    'debit_avant' => $a['debit'],
                    'credit_avant' => $a['credit'],
                    'debit_apres' => $b['debit'],
                    'credit_apres' => $b['credit']);
            }
        }
        return $resultat;
    }

    /**
     * Ce qui a changé depuis la clôture précédente du même exercice, rouvert
     * entre-temps ; vide s'il n'a pas été rouvert.
     */
    public function changements_depuis_reouverture(array $cloture) {
        $precedente = $this->db->where('section', $cloture['section'])
            ->where('date', $cloture['date'])
            ->where('id <', $cloture['id'])
            ->where('id IN (SELECT cloture_id FROM clotures_soldes)', null,
                false)
            ->order_by('id', 'DESC')->limit(1)
            ->get($this->table)->row_array();
        return $precedente ? self::differences(
            $this->photographie($precedente['id']),
            $this->photographie($cloture['id'])) : array();
    }

    // Historique

    /**
     * @param string $action cloture, reouverture, date_gel, ecart_accepte,
     *     fusion ou saisie_ran
     * @param array $ecarts voir differences()
     */
    public function historiser($action, $section, $cloture_id,
        $ancienne_date, $nouvelle_date, $motif = '', array $ecarts = array())
    {
        $this->db->insert('clotures_historique', $this->signer(array(
            'action' => $action, 'section' => (int) $section,
            'cloture_id' => $cloture_id ?: null,
            'ancienne_date' => $ancienne_date ?: null,
            'nouvelle_date' => $nouvelle_date ?: null, 'motif' => $motif)));
        $id = $this->db->insert_id();
        foreach ($ecarts as $ecart) {
            $this->db->insert('clotures_ecarts', $this->signer(
                array_merge($ecart, array('historique_id' => $id))));
        }
        return $id;
    }

    /** Historique d'une section, ou de toutes, le plus récent d'abord */
    public function historique($section = null) {
        $this->db->select('h.*, s.nom AS section_nom, COUNT(e.id) AS ecarts')
            ->from('clotures_historique h')
            ->join('sections s', 's.id = h.section', 'left')
            ->join('clotures_ecarts e', 'e.historique_id = h.id', 'left')
            ->group_by('h.id')->order_by('h.id', 'DESC');
        if ($section) {
            $this->db->where('h.section', (int) $section);
        }
        return $this->db->get()->result_array();
    }

    public function ecarts($historique_id) {
        return $this->db->where('historique_id', (int) $historique_id)
            ->order_by('codec, nom, compte_id')
            ->get('clotures_ecarts')->result_array();
    }

    // Opérations autorisées à changer une photographie

    /** Remplace dans la photographie les totaux des comptes désignés */
    public function accepter_ecarts(array $cloture, array $ecarts, $motif) {
        $this->appliquer($cloture['id'], $ecarts);
        $this->historiser('ecart_accepte', $cloture['section'],
            $cloture['id'], $cloture['date'], $cloture['date'], $motif,
            $ecarts);
    }

    private function appliquer($cloture_id, array $ecarts) {
        foreach ($ecarts as $e) {
            $cle = array('cloture_id' => $cloture_id,
                'compte_id' => $e['compte_id']);
            $totaux = array('debit' => $e['debit_apres'],
                'credit' => $e['credit_apres']);
            if ($this->db->where($cle)
                    ->count_all_results('clotures_soldes')) {
                $this->db->where($cle)->update('clotures_soldes', $totaux
                    + array('updated_at' => date('Y-m-d H:i:s'),
                        'updated_by' => substr(
                            $this->current_username(), 0, 25)));
            } else {
                $this->db->insert('clotures_soldes', $this->signer($cle
                    + $totaux + array('codec' => $e['codec'],
                        'nom' => $e['nom'])));
            }
        }
    }

    /**
     * Ajoute des montants aux photographies d'une section, sans recalcul : un
     * écart antérieur reste visible.
     *
     * @param array $ajouts compte => array(debit, credit)
     * @param string $depuis première date de gel concernée, '' pour toutes
     * @return int nombre de photographies modifiées
     */
    private function ajouter($section, array $ajouts, $depuis, $action,
        $motif)
    {
        if ($depuis) {
            $this->db->where('date >=', $depuis);
        }
        $clotures = $this->db->where('section', (int) $section)
            ->where('id IN (SELECT cloture_id FROM clotures_soldes)', null,
                false)->get($this->table)->result_array();
        $nombre = 0;
        foreach ($clotures as $cloture) {
            $avant = $this->photographie($cloture['id']);
            $apres = $avant;
            foreach ($ajouts as $compte => $ajout) {
                if (!isset($apres[$compte])) {
                    $fiche = $this->db->select('codec, nom')
                        ->where('id', $compte)->get('comptes')->row_array();
                    $apres[$compte] = $fiche
                        + array('debit' => 0, 'credit' => 0);
                }
                $apres[$compte]['debit'] += $ajout[0];
                $apres[$compte]['credit'] += $ajout[1];
            }
            $ecarts = self::differences($avant, $apres);
            if ($ecarts) {
                $this->appliquer($cloture['id'], $ecarts);
                $this->historiser($action, $section, $cloture['id'],
                    $cloture['date'], $cloture['date'], $motif, $ecarts);
                $nombre++;
            }
        }
        return $nombre;
    }

    /** Fusion de comptes : les totaux de la source passent à la destination */
    public function adapter_fusion($source, $destination) {
        $compte = $this->db->where('id', $destination)->get('comptes')
            ->row_array();
        $clotures = $this->db->query('SELECT g.id, g.section, g.date,'
            . ' s.debit, s.credit FROM clotures g JOIN clotures_soldes s'
            . ' ON s.cloture_id = g.id WHERE s.compte_id = '
            . (int) $source)->result_array();
        foreach ($clotures as $g) {
            $avant = $this->photographie($g['id']);
            $cible = isset($avant[$destination]) ? $avant[$destination]
                : array('codec' => $compte['codec'],
                    'nom' => $compte['nom'],
                    'debit' => 0, 'credit' => 0);
            $apres = $avant;
            $apres[$source]['debit'] = $apres[$source]['credit'] = 0;
            $cible['debit'] += $g['debit'];
            $cible['credit'] += $g['credit'];
            $apres[$destination] = $cible;
            $ecarts = self::differences($avant, $apres);
            if ($ecarts) {
                $this->appliquer($g['id'], $ecarts);
                $this->historiser('fusion', $g['section'], $g['id'],
                    $g['date'], $g['date'], '', $ecarts);
            }
        }
    }

    /**
     * Saisie en mode RAN : ajoute ses écritures aux photographies de leur
     * période, et l'inscrit toujours dans l'historique.
     */
    public function adapter_saisie_ran(array $ids) {
        $ecritures = $this->db->where_in('id', $ids)->order_by('id')
            ->get('ecritures')->result_array();
        $ajouts = array();
        foreach ($ecritures as $e) {
            foreach (array('compte1', 'compte2') as $rang => $champ) {
                $club = $this->db->select('club')->where('id', $e[$champ])
                    ->get('comptes')->row()->club;
                if (!isset($ajouts[$club][$e[$champ]])) {
                    $ajouts[$club][$e[$champ]] = array(0, 0);
                }
                $ajouts[$club][$e[$champ]][$rang] += $e['montant'];
            }
        }
        $motif = $ecritures[0]['date_op'] . ' '
            . $ecritures[0]['description'];
        foreach ($ajouts as $section => $comptes) {
            if (!$this->ajouter($section, $comptes,
                    $ecritures[0]['date_op'], 'saisie_ran', $motif)) {
                $this->historiser('saisie_ran', $section, null, null, null,
                    $motif);
            }
        }
    }
}

/* End of file */