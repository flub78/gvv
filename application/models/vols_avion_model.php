<?php

/**
 *    GVV Gestion vol à voile
 *    Copyright (C) 2011  Philippe Boissel & Frédéric Peignot
 *
 *    This program is free software: you can redistribute it and/or modify
 *    it under the terms of the GNU General Public License as published by
 *    the Free Software Foundation, either version 3 of the License, or
 *    (at your option) any later version.
 *
 *    This program is distributed in the hope that it will be useful,
 *    but WITHOUT ANY WARRANTY; without even the implied warranty of
 *    MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *    GNU General Public License for more details.
 *
 *    You should have received a copy of the GNU General Public License
 *    along with this program.  If not, see <http://www.gnu.org/licenses/>.
 *
 * @package models
 */
if (! defined('BASEPATH'))
    exit('No direct script access allowed');

require_once APPPATH . 'libraries/Transaction_metier.php';

$CI = &get_instance();
$CI->load->model('common_model');
$CI->load->model('sections_model');

/**
 * Modèle vols avion
 *
 * C'est un CRUD de base, la seule chose que fait cette classe
 * est de définir le nom de la table. Tous les méthodes sont
 * implémentés dans Common_Model
 */
class Vols_avion_model extends Common_Model {
    public $table = 'volsa';
    protected $primary_key = 'vaid';

    /**
     * Retourne le total des heures
     *
     * @param array $where
     *            Tableau associatif permettant de définir des conditions
     * @return integer La somme du champ satisfaisant la condition
     */
    public function sum($field, $where = array(), $selection = array()) {
        $where2 = 'volsa.vapilid = membres.mlogin and volsa.vamacid = machinesa.macimmat';

        $this->db->select("MIN('vaduree'), MIN('mdaten')")
            ->from('volsa, membres, machinesa');

        if ($field === 'vaduree') {
            // vaduree est affichée ligne par ligne arrondie à la minute
            // (centieme_to_hhmm()) ; sommer les valeurs brutes puis arrondir une
            // seule fois dérive du total obtenu en additionnant les lignes
            // affichées. On somme ici les minutes déjà arrondies par ligne, puis
            // on reconvertit en heures décimales pour garder le même contrat de
            // retour (centieme_to_hhmm() appliqué ensuite par l'appelant).
            $this->db->select("SUM(ROUND($field * 60)) / 60 as $field", false);
        } else {
            $this->db->select_sum($field);
        }

        $this->db
            ->where($where2)
            ->where($where)
            ->where($selection);
        // select per section
        if ($this->section) {
            $this->db->where('volsa.club', $this->section_id);
        }

        $res = $this->db->get();

        gvv_debug("sql: sum hours avion: " . $this->db->last_query());
        if ($this->db->_error_number()) {
            gvv_debug("sql: error: " .  $this->db->_error_number() . " - " . $this->db->_error_message());
        }
        if ($res) {
            return $res->row()->$field;
        } else {
            return 0;
        }
        return $row->$field;
    }

    /**
     * Retourne le nombre de lignes
     *
     * @param array $where
     *            Tableau associatif permettant de définir des conditions
     * @return integer Le nombre de lignes satisfaisant la condition
     */
    public function count($where = array(), $selection = array()) {
        $where2 = 'volsa.vapilid = membres.mlogin and volsa.vamacid = machinesa.macimmat';

        $this->db->select('vaduree, mdaten')
            ->from('volsa, membres, machinesa')
            ->where($where2)
            ->where($where);
        // select per section
        if ($this->section) {
            $this->db->where('volsa.club', $this->section_id);
        }
        $count = $this->db->count_all_results();

        return $count;
    }

    /**
     * Retourne les vols et heures par catégorie de vol
     *
     * @param mixed $where   Condition WHERE (string ou array)
     * @param array $extra   Conditions supplémentaires
     * @return array [cat_id => ['flights' => int, 'hours' => float]]
     */
    public function stats_by_category($where = array(), $extra = array()) {
        $where2 = 'volsa.vapilid = membres.mlogin and volsa.vamacid = machinesa.macimmat';

        // total_hours : somme des minutes arrondies ligne par ligne (voir sum() ci-dessus)
        $this->db->select('vacategorie, SUM(vaatt) as total_flights, SUM(ROUND(vaduree * 60)) / 60 as total_hours', false)
            ->from('volsa, membres, machinesa')
            ->where($where2)
            ->where($where)
            ->where($extra)
            ->group_by('vacategorie');

        if ($this->section) {
            $this->db->where('volsa.club', $this->section_id);
        }

        $result = $this->db->get()->result_array();
        gvv_debug("sql: stats_by_category: " . $this->db->last_query());

        $stats = array();
        foreach ($result as $row) {
            $stats[intval($row['vacategorie'])] = array(
                'flights' => intval($row['total_flights']),
                'hours'   => floatval($row['total_hours'])
            );
        }
        return $stats;
    }

    /**
     * return the latest value for the horameter
     */
    public function latest_horametre($where = array()) {
        $this->db
            ->select('vacfin')
            ->from('volsa')
            ->where($where)
            ->order_by('vacfin', 'desc');
        // select per section
        if ($this->section) {
            $this->db->where('volsa.club', $this->section_id);
        }
        $row = $this->db->limit(1)->get()->row();

        gvv_debug("sql: " . $this->db->last_query());
        return isset($row->vacfin) ? $row->vacfin : 0;
    }

    /**
     * Retourne le dernier horamètre enregistré par machine
     * @return array [vamacid => vacfin]
     */
    public function latest_horametre_per_machine() {
        $this->db
            ->select('vamacid, MAX(vacfin) as last_hora')
            ->from('volsa')
            ->group_by('vamacid');
        if ($this->section) {
            $this->db->where('volsa.club', $this->section_id);
        }
        $rows = $this->db->get()->result_array();

        gvv_debug("sql: " . $this->db->last_query());
        $result = array();
        foreach ($rows as $row) {
            $result[$row['vamacid']] = $row['last_hora'];
        }
        return $result;
    }

    /**
     * Retourne le dernier ou le premier vol
     *
     * @param array $where conditions supplémentaires, par exemple l'année
     * @param string $order "desc" pour le dernier vol, "asc" pour le premier
     * @return objet La liste
     */
    public function latest_flight($where = array(), $order = "desc") {
        $this->db
            ->select('vaid, vadate, vacdeb, vacfin, vamacid, vapilid, year(vadate) as year, vahdeb, vahfin, vaobs')
            ->from('volsa')
            ->where($where)
            ->order_by("vadate $order, vacfin $order");
        // select per section
        if ($this->section) {
            $this->db->where('volsa.club', $this->section_id);
        }
        $result = $this->db->limit(1)->get()->result_array();

        return $result;
    }

    /**
     * Retourne le tableau tableau utilisé pour l'affichage par page
     *
     * @return objet La liste
     */
    public function select_page($year, $nb = 1000, $debut = 0, $selection = array(), $order = 'desc') {
        $this->load->model('membres_model');

        $date25 = date_m25ans($year);
        $where = "volsa.vapilid = membres.mlogin and volsa.vamacid = machinesa.macimmat";

        $select = 'vaid, vadate, vapilid, vamacid, vacdeb, vacfin, vaduree, vaatt, vaobs, vainst as instructeur, valieudeco, volsa.club';
        $select .= ', concat(mprenom," ", mnom) as pilote, vacategorie, vadc, maprive as prive, machinesa.horametre_mode';
        $select .= ", facture, mdaten, (mdaten > \"$date25\") as m25ans, payeur, essence, reappro, volsa.created_at";

        $from = 'volsa, membres, machinesa';

        // echo "select $select from $from where $where and $selection" . br(); exit;

        $this->db
            ->select($select, FALSE)
            ->from($from)
            ->where($where)
            ->where($selection)
            ->order_by("vadate $order, vacdeb $order");
        // select per section
        if ($this->section) {
            $this->db->where('volsa.club', $this->section_id);
        }
        $result = $this->db->get()->result_array();

        gvv_debug("sql: " . $this->db->last_query());

        foreach ($result as $key => $row) {
            // var_dump($row);
            $kid = $this->primary_key;
            $image = $this->image($row[$kid], TRUE);
            $result[$key]['image'] = "le vol " . $image;
            $result[$key]['instructeur'] = $this->membres_model->image($row['instructeur'], true);

            $section = $this->sections_model->get_by_id('id', $row['club']);
            if ($section) {
                $result[$key]['section_name'] = $section['nom'];
            } else {
                $result[$key]['section_name'] = '';
            }
        }

        $this->gvvmetadata->store_table("vue_vols_avion", $result);
        return $result;
    }

    /**
     * Retourne le tableau des consomations.
     * Les consomations doivent être calcullées sur
     * l'ensemble de la selection, pas seulement sur les pages affichées
     *
     * @param unknown_type $selection
     */
    public function conso($year, $selection = array()) {
        $conso = array();
        // On extrait la selection complète
        $select_result = $this->select_page($year, 1000000000, 0, $selection, "asc");

        // Calcul des infos par machine sur tout l'intervalle
        foreach ($select_result as $vol) {
            $machine = $vol['vamacid'];
            $essence = $vol['essence'];
            $debut = $vol['vacdeb'];
            $fin = $vol['vacfin'];
            $reappro = $vol['reappro'];

            // aucun = 0, avant = 1, après = 2
            $avant = 1;
            $apres = 2;

            // si pas d'essence on passe à la ligne suivante
            if ($essence <= 0)
                continue;

            // Il y a un avitaillement
            // echo "machine=$machine, essence=$essence, debut=$debut, fin=$fin, reappro=$reappro" . br();

            if (! array_key_exists($machine, $conso)) {
                // creation de la machine
                $conso[$machine] = array(
                    'debut' => $debut,
                    'fin' => $fin,
                    'essence' => $essence,
                    'ess_avant' => 0
                );
                if ($reappro == $avant) {
                    $conso[$machine]['essence'] = 0;
                    $conso[$machine]['ess_avant'] = $essence;
                } else {
                    $conso[$machine]['essence'] = $essence;
                }
            }

            if ($fin > $conso[$machine]['fin']) {
                // étend l'interval par sa limite supérieure
                $conso[$machine]['fin'] = $fin;
                $conso[$machine]['essence'] += $essence;
            }
        }

        $conso_tab = array();
        $conso_tab[] = array(
            "Machine",
            "Temps",
            "Essence",
            "Moyenne"
        );
        foreach ($conso as $machine => $row) {
            $temps = $row['fin'] - $row['debut'];
            $essence = $row['essence'];
            $moyenne = $essence / $temps;
            $conso_tab[] = array(
                $machine,
                sprintf("%6.2f", $temps),
                $essence,
                sprintf("%6.2f", $moyenne)
            );
        }
        return $conso_tab;
    }

    /** Texte qui identifie un vol, même s'il n'est pas enregistré */
    public function image_vol($vals) {
        return date_db2ht($vals['vadate']) . " " . $vals['vacdeb']
            . " " . $vals['vamacid'];
    }

    /**
     * Retourne une chaine de caractère qui identifie une ligne de façon unique.
     * Cette chaine est utilisé dans les affichages.
     * Par défaut elle retourne la valeur de la clé, mais elle est conçue pour être
     * surchargée.
     */
    public function image($key) {
        if ($key == "")
            return "";
        $vals = $this->get_by_id('vaid', $key);
        if (
            array_key_exists('vamacid', $vals) &&
            array_key_exists('vacdeb', $vals) &&
            array_key_exists('vadate', $vals)
        ) {
            return $this->image_vol($vals);
        } else {
            return "Vol inconnu $key";
        }
    }

    /**
     * select count(*) as count, sum(vpduree) as minutes, month(vpdate) as month
     * from volsp group by month;
     */
    public function monthly_sum($group_by = '', $where = array(), $selection = array()) {

        $this->db
            ->select('count(*) as count, year(vadate) as current_year, month(vadate) as month, mdaten, msexe, vacategorie, vadc, vamacid')
            ->from('volsa, membres')
            ->select_sum('vaduree', 'centiemes')
            ->where($where)
            ->where($selection)
            ->where('volsa.vapilid = membres.mlogin');

        // select per section
        if ($this->section) {
            $this->db->where('volsa.club', $this->section_id);
        }

        $select = $this->db->group_by($group_by)->get()->result_array();

        $query = $this->db->last_query();

        return $select;
    }

    /**
     * select count(*) as count, sum(vpduree) as minutes, month(vpdate) as month
     * from volsp group by month;
     */
    public function line_monthly($type = 'count', $where = array(), $percent = array()) {
        $what = 'count(*) as count, year(vadate) as current_year, month(vadate) as month, mdaten, msexe, vacategorie, vadc, vamacid';

        $this->db->select($what)
            ->from('volsa, membres')
            ->select_sum('vaduree', 'centiemes')
            ->where($where)
            ->where('volsa.vapilid = membres.mlogin');
        // select per section
        if ($this->section) {
            $this->db->where('volsa.club', $this->section_id);
        }
        $db_res = $this->db->get();
        $total = $this->get_to_array($db_res);

        $this->db->select($what)
            ->from('volsa, membres')
            ->select_sum('vaduree', 'centiemes')
            ->where($where)
            ->where('volsa.vapilid = membres.mlogin');
        // select per section
        if ($this->section) {
            $this->db->where('volsa.club', $this->section_id);
        }
        $db_res = $this->db->group_by('month')
            ->get();
        $per_month = $this->get_to_array($db_res);


        $res = array(
            ''
        );
        $res[] = $total[0][$type];
        for ($i = 1; $i <= 12; $i++) {
            $res[] = '';
        }
        foreach ($per_month as $row) {
            $month = $row['month'];
            $res[$month + 1] = $row[$type];
        }

        if ($percent) {
            for ($i = 1; $i <= 12; $i++) {
                if ($percent[$i]) {
                    $res[$i] = (int) ((float)$res[$i] * 1000 / $percent[$i]) / 10;
                    if (abs($res[$i]) < 0.00001)
                        $res[$i] = '';
                } else {
                    $res[$i] = '';
                }
            }
        }

        array_shift($res);
        return $res;
    }

    /**
     * Retourne un hash qui peut-être utilisé dans un menu drow-down
     *
     * @param $where selection
     * @param $order ordre
     *            de tri
     */
    public function selector($where = array(), $order = "asc", $filter_section = false) {
        $key = $this->primary_key;

        $this->db
            ->select($key)
            ->from($this->table)
            ->where($where);
        // select per section
        if ($this->section && $filter_section) {
            $this->db->where('volsa.club', $this->section_id);
        }
        $allkeys = $this->db->order_by("vadate $order, vacdeb $order")
            ->get()->result_array();

        $result = array();
        foreach ($allkeys as $row) {
            $value = $row[$key];
            $result[$value] = $this->image($value);
        }
        return $result;
    }

    /**
     * Module de facturation choisi dans les paramètres, à défaut le module
     * générique
     */
    private function module_facturation() {
        $this->load->library("Facturation", '', 'facturation_generique');
        $club = $this->config->item('club');
        if (!$club) {
            return $this->facturation_generique;
        }
        $this->load->library("Facturation_" . $club, '', "facturation_club");
        return $this->facturation_club;
    }

    /*
     * Facture le vol
     *
     * @param $vol
     */
    public function facture($vol) {
        // Active la facturation
        $this->module_facturation()->facture_vol_avion($vol);
    }

    /*
     * Supprime les elements de facturation du vol
     *
     * @param $id identifiant du vol
     */
    public function delete_facture($id) {
        $this->load->model('achats_model');
        $this->achats_model->delete(array(
            'vol_avion' => $id
        ));
    }

    /**
     * Ajoute un vol avion
     *
     * @param
     *            hash des valeurs
     */
    public function create($data) {
        unset($data['vaid']);
        $this->inject_audit_fields($data, TRUE);
        // Le vol et sa facturation sont enregistrés ensemble : si la
        // facturation échoue (ex: tarif manquant), le vol n'est pas créé
        return Transaction_metier::executer($this->db,
            function () use ($data) {
                if (!$this->db->insert($this->table, $data)) {
                    gvv_error("sql error: " . $this->db->_error_message());
                    return FALSE;
                }
                $data['vaid'] = $this->db->insert_id();
                $this->facture($data);
                return $data['vaid'];
            });
    }

    /**
     * Mise à jour vol avion
     *
     * @param integer $id
     *            $id de l'élément
     * @param string $data
     *            donnée à remplacer
     * @return bool Le résultat de la requête
     */
    public function update($keyid, $data, $keyvalue = '') {
        // Refus avant toute modification si la facturation touche une période clôturée
        $this->load->model('achats_model');
        $this->achats_model->check_billing_modifiable(array('vol_avion' => $data[$keyid]), $data['vadate']);
        // Refus aussi avant de perdre la facturation en place
        $this->module_facturation()->verifie_facturable(
            'avion', $data);

        $this->inject_audit_fields($data, FALSE);
        return Transaction_metier::executer($this->db,
            function () use ($keyid, $data) {
                // detruit les lignes d'achat correspondante
                $this->delete_facture($data[$keyid]);

                // MAJ du vol
                $this->db->where($keyid, $data[$keyid]);
                $result = $this->db->update($this->table, $data);

                // Nouvelle facturation
                $this->facture($data);
                return $result;
            });
    }

    /**
     * delete
     *
     * @param unknown_type $data
     */
    function delete($where = array()) {
        $username = $this->dx_auth->get_username();
        gvv_info("delete requested, table=" . $this->table . ", by=" . $username . ", where=" . json_encode($where));

        Transaction_metier::executer($this->db, function () use ($where) {
            // detruit les lignes d'achat correspondante
            $selection = $this->select_all($where);
            foreach ($selection as $row) {
                $this->delete_facture($row['vaid']);
            }
            // Detruit le vol
            $this->db->delete($this->table, $where);
        });
    }

    /**
     * Generate a json string containing the hours per month
     *
     * @param unknown_type $year
     */
    public function cumul_heures($year, $first_year) {
        $json = "[";
        $y = $first_year;
        while ($y <= $year) {
            $yearly_res = $this->monthly_sum('month', array(
                'year(vadate)' => $y
            ));

            $partial_json = "[";

            $total = 0;
            foreach ($yearly_res as $month_values) {
                $month = $month_values['month'];
                $hours = $month_values['centiemes'];

                $total += $hours;
                if (strlen($partial_json) > 2) {
                    $partial_json .= ", ";
                }
                $partial_json .= "[$month, $total]";
            }

            $partial_json .= "]";

            $json .= $partial_json;
            if ($y != $year) {
                $json .= ", ";
            }
            $y++;
        }
        $json .= "]";

        return $json;
    }

    /**
     * Vérifie si un membre (pilote ou instructeur) est déjà en vol
     * sur un créneau donné. Renvoie true si un conflit existe.
     *
     * @param string $login   Login du membre à vérifier
     * @param string $date    Date du vol (format Y-m-d)
     * @param float  $hdeb    Heure de début (HH.MM ou centième)
     * @param float  $hfin    Heure de fin   (HH.MM ou centième)
     * @param int    $exclude_vaid  Vol à exclure (0 = aucun, pour les modifications)
     * @return bool true si le membre est déjà en vol
     */
    public function is_person_in_flight($login, $date, $hdeb, $hfin, $exclude_vaid = 0)
    {
        if (!$login || !floatval($hdeb) || !floatval($hfin)) {
            return false;
        }

        $hdeb = floatval($hdeb);
        $hfin = floatval($hfin);

        $sql = "SELECT COUNT(*) as cnt FROM volsa
                WHERE vadate = ?
                  AND (vapilid = ? OR (vainst = ? AND vainst != ''))
                  AND vahdeb < ? AND vahfin > ? AND vahdeb > 0 AND vahfin > 0";
        $params = array($date, $login, $login, $hfin, $hdeb);

        if ($exclude_vaid > 0) {
            $sql .= " AND vaid != ?";
            $params[] = $exclude_vaid;
        }

        if ($this->section) {
            $sql .= " AND club = ?";
            $params[] = $this->section_id;
        }

        $result = $this->db->query($sql, $params);
        if (!$result) return false;
        $row = $result->row();
        return intval($row->cnt) > 0;
    }

    /**
     * Vérifie si une machine est déjà en vol sur un créneau donné.
     * Renvoie true si un conflit existe.
     *
     * @param string $macimmat  Immatriculation de la machine
     * @param string $date      Date du vol (format Y-m-d)
     * @param float  $hdeb      Heure de début (HH.MM ou centième)
     * @param float  $hfin      Heure de fin   (HH.MM ou centième)
     * @param int    $exclude_vaid  Vol à exclure (0 = aucun, pour les modifications)
     * @return bool true si la machine est déjà en vol
     */
    public function is_machine_in_flight($macimmat, $date, $hdeb, $hfin, $exclude_vaid = 0)
    {
        if (!$macimmat || !floatval($hdeb) || !floatval($hfin)) {
            return false;
        }

        $hdeb = floatval($hdeb);
        $hfin = floatval($hfin);

        $sql = "SELECT COUNT(*) as cnt FROM volsa
                WHERE vamacid = ? AND vadate = ?
                  AND vahdeb < ? AND vahfin > ? AND vahdeb > 0 AND vahfin > 0";
        $params = array($macimmat, $date, $hfin, $hdeb);

        if ($exclude_vaid > 0) {
            $sql .= " AND vaid != ?";
            $params[] = $exclude_vaid;
        }

        if ($this->section) {
            $sql .= " AND club = ?";
            $params[] = $this->section_id;
        }

        $result = $this->db->query($sql, $params);
        if (!$result) return false;
        $row = $result->row();
        return intval($row->cnt) > 0;
    }

    /*
     * Retourne les vols
     */
    function get($where = array()) {

        // $selection = $this->select_all($where);

        $selection = $this->db
            ->from($this->table)
            ->where($where);
        // select per section
        if ($this->section) {
            $this->db->where('volsa.club', $this->section_id);
        }
        $selection = $this->db->get()->result_array();

        foreach ($selection as $row) {
        }
        return $selection;
    }
}

/* End of file vols_avion_model.php */
/* Location: ./application/models/vols_avion_model.php */
