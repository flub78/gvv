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
 * @filesource avion.php *
 * Playwright tests:
 *   - npx playwright test tests/licences-checkbox.spec.js * @package controllers
 * Controleur de gestion des avions.
 */
include ('./application/libraries/Gvv_Controller.php');
class Licences extends Gvv_Controller {

    // Actions qui modifient des données : POST exigé (voir MY_Controller)
    protected $post_only_methods = array('delete', 'set', 'switch_it');

    // Tout le travail est fait par le parent
    protected $controller = 'licences';
    protected $back_dashboard = 'welcome/section/admin_club';
    protected $model = 'licences_model';
    protected $modification_level = 'ca';
    protected $rules = array ();


    /**
     * Constructor
     */
    function __construct() {
        parent::__construct();

        $this->require_roles(['ca']);
    }

    /**
     * Licences par année
     */
    public function per_year() {
        $this->lang->load('licences');

        $data ['controller'] = $this->controller;
        $data ['year'] = $this->session->userdata('year');
        $data ['year_selector'] = $this->gvv_model->getYearSelector("date");
        $data ['type'] = $this->session->userdata('licence_type');

        $min_year_data = $this->gvv_model->get_min_year();
        $max_year_data = $this->gvv_model->get_max_year();

        // Charger la liste des sections
        $this->load->model('sections_model');
        $this->load->model('licences_model');
        $data['sections'] = array_column(
            $this->sections_model->section_list(), 'nom', 'id');

        // Par défaut, la vue globale s'arrête aux années récentes
        $filtre = filtre_recevoir('licences', array(
            'membres' => array('active', 'inactive'),
            'section_id' => filtre_proposes($data['sections']),
            'annee_min' => array_map('strval', range($min_year_data, $max_year_data)),
            'annee_max' => array_map('strval', range($min_year_data, $max_year_data)),
            'cotisation' => array('paid', 'unpaid')
        ), array(
            'annee_min' => (string) max($min_year_data, $max_year_data - 5),
            'annee_max' => (string) $max_year_data
        ));
        $this->push_return_url("Tarifs");

        $year_min = (int) min($filtre['annee_min'], $filtre['annee_max']);
        $year_max = (int) max($filtre['annee_min'], $filtre['annee_max']);
        $member_status = $filtre['membres'] ?: 'all';
        $section_id = $filtre['section_id'] ?: 'all';

        // Passer les données à la vue
        $data['filtre'] = $filtre;
        $data['min_year_data'] = $min_year_data;
        $data['max_year_data'] = $max_year_data;

        // Récupérer les données et le total séparément
        $format = $this->user_has_role('ca') ? "html" : "text";
        $result = $this->gvv_model->per_year($data ['type'], $year_min, $year_max, $member_status, $section_id, $format);
        $data['table'] = $result['data'];
        $data['total'] = $result['total'];

        // Vue par année détaillée
        $detail_year = $this->session->userdata('licence_detail_year');
        if (!$detail_year) {
            $detail_year = $max_year_data ?: (int)date("Y");
            $this->session->set_userdata('licence_detail_year', $detail_year);
        }
        $data['detail_year'] = (int)$detail_year;
        $data['detail_data'] = $this->detail_filtre((int) $detail_year);

        load_last_view('licences/TablePerYear', $data);
    }

    /**
     * Active la licence pour le pilote et pour l'année
     *
     * @param unknown_type $pilote
     * @param unknown_type $year
     * @param unknown_type $type
     */
    public function set($pilote, $year, $type = 0) {
        // Détection AJAX - vérifier le header directement car is_ajax_request() peut échouer
        $is_ajax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) &&
                   strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest';

        $username = $this->dx_auth->get_username();
        $categorie = ($type == 0) ? 'COTISATION' : 'LICENCE';

        log_message('debug', "Licences::set - pilote=$pilote, year=$year, type=$type, ajax=" . ($is_ajax ? 'YES' : 'NO'));

        $row = array (
                'pilote' => $pilote,
                'year' => $year,
                'type' => $type,
                'date' => "$year-01-01",
                'comment' => ''  // Valeur par défaut pour le champ comment
        );

        // Activer le mode strict des erreurs DB pour cette opération
        $this->db->db_debug = FALSE;

        $result = $this->gvv_model->create($row);

        // Vérifier s'il y a une erreur de base de données (CodeIgniter 2.x)
        $db_error_msg = $this->db->_error_message();
        $db_error_num = $this->db->_error_number();

        if (!empty($db_error_msg) || !empty($db_error_num)) {
            $error_text = "Error #$db_error_num: $db_error_msg";
            log_message('error', "Database error creating licence: " . $error_text);
            log_message('error', "COTISATION/LICENCE - operation=ACTIVATION - operateur=$username - membre=$pilote - annee=$year - categorie=$categorie - type=$type - etat_final=ECHEC - motif=" . $error_text);

            if ($is_ajax) {
                while (ob_get_level()) {
                    ob_end_clean();
                }
                header('Content-Type: application/json');
                echo json_encode(array(
                    'success' => false,
                    'error' => 'Erreur de base de données: ' . $db_error_msg
                ));
                exit();
            } else {
                show_error('Erreur lors de la création de la licence: ' . $error_text);
            }
        }

        log_message('info', "COTISATION/LICENCE - operation=ACTIVATION - operateur=$username - membre=$pilote - annee=$year - categorie=$categorie - type=$type - etat_final=ACTIF");

        // Si c'est une requête AJAX, retourner JSON
        if ($is_ajax) {
            // Nettoyer tout output précédent
            while (ob_get_level()) {
                ob_end_clean();
            }
            header('Content-Type: application/json');
            echo json_encode(array('success' => true, 'data' => $row));
            exit(); // Important : arrêter l'exécution pour éviter tout output supplémentaire
        } else {
            $this->per_year();
        }
    }

    /**
     * Desactive la licence pour le pilote et pour l'année
     *
     * @param unknown_type $pilote
     * @param unknown_type $year
     * @param unknown_type $type
     */
    public function switch_it($pilote, $year, $type = 0) {
        // Détection AJAX - vérifier le header directement car is_ajax_request() peut échouer
        $is_ajax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) &&
                   strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest';

        $username = $this->dx_auth->get_username();
        $categorie = ($type == 0) ? 'COTISATION' : 'LICENCE';

        log_message('debug', "Licences::switch_it - pilote=$pilote, year=$year, type=$type, ajax=" . ($is_ajax ? 'YES' : 'NO'));

        // Activer le mode strict des erreurs DB pour cette opération
        $this->db->db_debug = FALSE;

        $result = $this->gvv_model->delete(array (
                'pilote' => $pilote,
                'year' => $year,
                'type' => $type
        ));

        // Vérifier s'il y a une erreur de base de données (CodeIgniter 2.x)
        $db_error_msg = $this->db->_error_message();
        $db_error_num = $this->db->_error_number();

        if (!empty($db_error_msg) || !empty($db_error_num)) {
            $error_text = "Error #$db_error_num: $db_error_msg";
            log_message('error', "Database error deleting licence: " . $error_text);
            log_message('error', "COTISATION/LICENCE - operation=DESACTIVATION - operateur=$username - membre=$pilote - annee=$year - categorie=$categorie - type=$type - etat_final=ECHEC - motif=" . $error_text);

            if ($is_ajax) {
                while (ob_get_level()) {
                    ob_end_clean();
                }
                header('Content-Type: application/json');
                echo json_encode(array(
                    'success' => false,
                    'error' => 'Erreur de base de données: ' . $db_error_msg
                ));
                exit();
            } else {
                show_error('Erreur lors de la suppression de la licence: ' . $error_text);
            }
        }

        log_message('info', "COTISATION/LICENCE - operation=DESACTIVATION - operateur=$username - membre=$pilote - annee=$year - categorie=$categorie - type=$type - etat_final=INACTIF");

        // Si c'est une requête AJAX, retourner JSON
        if ($is_ajax) {
            // Nettoyer tout output précédent
            while (ob_get_level()) {
                ob_end_clean();
            }
            header('Content-Type: application/json');
            echo json_encode(array('success' => true));
            exit(); // Important : arrêter l'exécution pour éviter tout output supplémentaire
        } else {
            $this->per_year();
        }
    }

    /**
     * Active le type de licence par défaut
     *
     * @param unknown_type $type
     */
    public function switch_to($type) {
        $this->session->set_userdata('licence_type', (int) $type);
        redirect(controller_url("licences/per_year"));
    }


    /**
     * Export CSV de la vue par année
     */
    public function per_year_detail_csv() {
        list($title, $csv_data) = $this->per_year_detail_rows();

        $this->load->helper('csv');
        csv_file($title, $csv_data);
    }

    /**
     * Export xlsx du détail des licences de l'année : mêmes lignes que
     * per_year_detail_csv()
     */
    public function per_year_detail_xlsx() {
        list($title, $csv_data) = $this->per_year_detail_rows();

        $this->load->helper('csv');
        xlsx_file($title, $csv_data, 3);
    }

    /**
     * Licences et cotisations d'une année, selon les critères du filtre
     *
     * @param int $year
     * @return array voir Licences_model::per_year_detail()
     */
    private function detail_filtre($year) {
        $detail = $this->licences_model->per_year_detail($year,
            filtre_critere('licences', 'membres') ?: 'all');
        $cotisation = filtre_critere('licences', 'cotisation');
        if ($cotisation) {
            $detail['members'] = array_values(array_filter($detail['members'],
                function ($membre) use ($cotisation) {
                    return ($cotisation == 'paid') == (bool) $membre['cotisation'];
                }));
        }
        return $detail;
    }

    /**
     * Lignes du détail des licences de l'année (filtres de session), partagées
     * par les exports CSV et xlsx
     *
     * @return array [titre, lignes]
     */
    private function per_year_detail_rows() {
        $this->load->model('licences_model');
        $this->load->model('sections_model');

        $detail_year = (int)($this->session->userdata('licence_detail_year') ?: date('Y'));
        $detail_data = $this->detail_filtre($detail_year);

        $title = "Licences_" . $detail_year;

        $header = array('Pilote', 'Email', 'Cotisation');
        foreach ($detail_data['sections'] as $s) {
            $header[] = $s['nom'];
        }

        $csv_data = array();
        $csv_data[] = array($title);
        $csv_data[] = array('Année', $detail_year);
        $csv_data[] = array();
        $csv_data[] = $header;

        foreach ($detail_data['members'] as $m) {
            $row = array(
                $m['nom'] . ' ' . $m['prenom'],
                $m['email'],
                $m['cotisation'] ? 'Oui' : 'Non',
            );
            foreach ($detail_data['sections'] as $s) {
                $row[] = $m['section_' . $s['id']] ? 'Oui' : 'Non';
            }
            $csv_data[] = $row;
        }

        return array($title, $csv_data);
    }

    /**
     * Export PDF de la vue par année
     */
    public function per_year_detail_pdf() {
        $this->load->model('licences_model');
        $this->load->model('sections_model');

        $detail_year = (int)($this->session->userdata('licence_detail_year') ?: date('Y'));
        $detail_data = $this->detail_filtre($detail_year);

        $title = "Licences et cotisations " . $detail_year;

        $header = array('Pilote', 'Email', 'Cotisation');
        foreach ($detail_data['sections'] as $s) {
            $header[] = $s['nom'];
        }

        $rows = array($header);
        foreach ($detail_data['members'] as $m) {
            $row = array(
                $m['nom'] . ' ' . $m['prenom'],
                $m['email'],
                $m['cotisation'] ? 'Oui' : 'Non',
            );
            foreach ($detail_data['sections'] as $s) {
                $row[] = $m['section_' . $s['id']] ? 'Oui' : 'Non';
            }
            $rows[] = $row;
        }

        $this->load->library('Pdf');
        $pdf = new Pdf();
        $pdf->AddPage('L');
        $pdf->title($title, 1);

        $nb_cols = count($header);
        $usable = 270;
        $w_pilote = 55;
        $w_email  = 65;
        $w_extra  = max(1, $nb_cols - 2);
        $w_each   = ($usable - $w_pilote - $w_email) / $w_extra;
        $widths = array($w_pilote, $w_email);
        $aligns = array('L', 'L');
        for ($i = 2; $i < $nb_cols; $i++) {
            $widths[] = $w_each;
            $aligns[] = 'C';
        }

        $pdf->table($widths, 6, $aligns, $rows);
        $pdf->Output('I', pdf_filename($title));
    }

    /**
     * Contrôle : pilotes ayant volé (planeur, avion, ULM) sans cotisation activée pour l'année.
     *
     * @param int $year Année contrôlée, année courante par défaut
     */
    public function vols_sans_cotisation($year = '') {
        $this->lang->load('licences');
        $this->load->model('licences_model');

        $year = ($year === '') ? (int) date('Y') : (int) $year;
        if ($year < 1990 || $year > 2100) {
            $year = (int) date('Y');
        }

        $data['controller'] = $this->controller;
        $data['year'] = $year;
        $data['year_selector'] = $this->licences_model->vols_year_selector();
        $data['pilotes'] = $this->licences_model->pilotes_vols_sans_cotisation($year);

        load_last_view('licences/vols_sans_cotisation', $data);
    }

    /**
     * Définit l'année pour la vue par année détaillée
     *
     * @param int $year Année à afficher
     */
    public function set_detail_year($year) {
        $year = (int)$year;
        $this->session->set_userdata('licence_detail_year', $year);

        $is_ajax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) &&
                   strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest';

        if ($is_ajax) {
            while (ob_get_level()) {
                ob_end_clean();
            }
            header('Content-Type: application/json');
            echo json_encode(array('success' => true, 'year' => $year));
            exit();
        } else {
            redirect(controller_url("licences/per_year"));
        }
    }

}