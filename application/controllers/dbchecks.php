<?php
if (! defined('BASEPATH'))
    exit('No direct script access allowed');
/**
 * GVV Gestion vol à voile
 * Copyright (C) 2011 Philippe Boissel & Frédéric Peignot
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <http://www.gnu.org/licenses/>.
 */
include('./application/libraries/Gvv_Controller.php');
class Dbchecks extends Gvv_Controller {

    protected $model = 'dbchecks_model';
    protected $modification_level = 'tresorier';

    // Actions qui modifient des données : POST exigé (voir MY_Controller)
    protected $post_only_methods = array('delete', 'delete_ecritures',
        'delete_associations');

    function __construct() {
        date_default_timezone_set('Europe/Paris');
        parent::__construct();

        // La connexion est contrôlée par Gvv_Controller. Ces pages montrent et
        // suppriment des écritures : trésorier et administrateur du club.
        if (!$this->user_has_role('tresorier')) {
            $this->_deny_access();
        }
        $this->lang->load('dbchecks');
    }

    /** Message de la page dans la langue de l'utilisateur */
    private function _texte($cle, ...$valeurs) {
        return vsprintf($this->lang->line('dbchecks_' . $cle), $valeurs);
    }

    function index() {
        $dt = $this->gvv_model->unreferenced_accounts(true);
        $data['wrong_lines'] = $dt['lines'];
        $data['wrong_accounts'] = $dt['accounts'];
        $data['wrong_purchases'] = $dt['bad_purchase_lines'];

        load_last_view('checks/dbchecks', $data);
    }

    function volsp() {
        $dt = $this->gvv_model->volsp_references();
        $dt['title'] = "Vols planeur";
        load_last_view('checks/volsp', $dt);
    }

    function volsa() {
        $dt = $this->gvv_model->volsa_references();
        $dt['title'] = "Vols avion/ULM";
        load_last_view('checks/volsp', $dt);
    }

    function achats() {
        $dt = $this->gvv_model->achats_references();
        $dt['title'] = "Achats";
        load_last_view('checks/achats', $dt);
    }

    function soldes() {
        $dt['soldes'] = $this->gvv_model->soldes();
        load_last_view('checks/soldes', $dt);
    }

    function sections() {
        $dt['sections'] = $this->gvv_model->sections();
        load_last_view('checks/sections', $dt);
    }

    /** Compare les soldes des exercices clos à ceux relevés à leur clôture */
    function clotures() {
        $this->load->library('Controle_clotures');
        $this->lang->load('clotures');
        $section = $this->sections_model->section();
        load_last_view('checks/clotures', array(
            'clotures' => $this->controle_clotures->controler(
                $section ? $section['id'] : null),
            'peut_accepter' => $this->_peut_accepter()));
    }

    private function _peut_accepter() {
        return $this->user_has_role('club-admin')
            && peut_corriger_donnees_club();
    }

    /** L'administrateur du club accepte les écarts affichés, avec un motif */
    function accepter_ecarts() {
        if (!$this->_peut_accepter()) {
            $this->_deny_access();
            return;
        }
        $this->load->library('Controle_clotures');
        $this->lang->load('clotures');
        try {
            $this->controle_clotures->accepter(
                (int) $this->input->post('cloture_id'),
                (string) $this->input->post('empreinte'),
                $this->input->post('motif'));
            $this->session->set_flashdata('success',
                $this->lang->line('gvv_controle_accepte'));
        } catch (Cloture_refusee $e) {
            $this->session->set_flashdata('error', $e->getMessage());
        } catch (Exception $e) {
            gvv_error('Acceptation des écarts : ' . $e->getMessage());
            $this->session->set_flashdata('error',
                (new Cloture_refusee('erreur'))->getMessage());
        }
        redirect('dbchecks/clotures');
    }

    /**
     * Display orphaned bank reconciliation associations
     * 
     * Shows associations in associations_ecriture table that point to 
     * non-existent ecritures. Allows selection and deletion of these
     * orphaned associations to maintain database integrity.
     * 
     * @return void Loads the associations_orphelines view
     */
    function associations_orphelines() {
        $dt['associations'] = $this->gvv_model->orphaned_associations();
        load_last_view('checks/associations_orphelines', $dt);
    }

    /**
     * Supprime les écritures cochées. Comme pour toute suppression
     * d'écriture, un trésorier n'agit que sur celles de sa section.
     *
     * @param string $from page de contrôle à réafficher
     */
    function delete_ecritures($from = 'index') {
        $this->lang->load('compta');
        $supprimees = array();
        $refus = array();

        // Toutes les écritures cochées, ou aucune
        $ids = $this->_selection();
        foreach ($ids as $id) {
            $supprimees[] = $this->_texte('ecriture_supprimee',
                $this->ecritures_model->image($id));
        }
        try {
            $this->ecritures_model->supprimer_ecritures($ids,
                function ($ecriture) {
                    return $this->dx_auth->is_admin()
                        || $this->allow_roles('tresorier',
                            (int) $ecriture['club'])
                        ? NULL : $this->lang->line(
                            'gvv_compta_other_section_cannot_modify');
                });
        } catch (Ecritures_refusees $e) {
            $supprimees = array();
            $refus = array_values($e->refus);
            if (count($ids) > 1) {
                array_unshift($refus,
                    $this->lang->line('gvv_compta_refus_aucune'));
            }
        } catch (Transaction_annulee $e) {
            $supprimees = array();
            $refus[] = $this->ecritures_model
                ->message_refus('database_delete_error');
        }

        $this->_bilan($supprimees, $refus,
            $this->_texte('aucune_ecriture'));
        redirect('dbchecks/' . ($from === 'sections' ? 'sections' : 'index'));
    }

    /**
     * Delete selected orphaned bank reconciliation associations
     * 
     * Processes form submission from associations_orphelines view to delete
     * selected orphaned associations. Provides feedback on deleted associations
     * and redirects back to the associations_orphelines page.
     * 
     * @return void Redirects to associations_orphelines with status message
     */
    function delete_associations() {
        $this->load->model('associations_ecriture_model');
        $supprimees = array();
        $refus = array();

        foreach ($this->_selection() as $id) {
            $association = $this->associations_ecriture_model->get_by_id('id', $id);
            if (!$association) {
                $refus[] = $this->_texte('association_introuvable', $id);
                continue;
            }
            $this->associations_ecriture_model->delete(['id' => $id]);
            $supprimees[] = $this->_texte('association_supprimee', $id,
                $association['id_ecriture_gvv']);
        }

        $this->_bilan($supprimees, $refus,
            $this->_texte('aucune_association'));
        redirect("dbchecks/associations_orphelines");
    }

    /** Identifiants des lignes cochées (valeurs « cbdel_<id> ») */
    private function _selection() {
        $ids = array();
        foreach ((array) $this->input->post('selection') as $value) {
            if (is_string($value)
                && preg_match('/^cbdel_(\d+)$/', $value, $matches)) {
                $ids[] = (int) $matches[1];
            }
        }
        return $ids;
    }

    /** Annonce le résultat d'une suppression sur la page suivante */
    private function _bilan($supprimees, $refus, $aucune) {
        if (!$supprimees && !$refus) {
            $refus[] = $aucune;
        }
        // Le motif figure dans le bilan, pas dans une alerte séparée
        $this->session->set_flashdata('popup', '');
        if ($supprimees) {
            $this->session->set_flashdata('success', implode("\n", $supprimees));
        }
        if ($refus) {
            $this->session->set_flashdata('error', implode("\n", $refus));
        }
    }
}

/* End of file tests.php */
/* Location: ./application/controllers/tests.php */