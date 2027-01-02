<?php

/**
 *
 *    GVV Gestion vol à voile
 *    Copyright(C) 2011  Philippe Boissel & Frédéric Peignot
 *
 *    This program is free software: you can redistribute it and/or modify
 *    it under the terms of the GNU General Public License as published by
 *    the Free Software Foundation, either version 3 of the License, or
 *   (at your option) any later version.
 *
 *    This program is distributed in the hope that it will be useful,
 *    but WITHOUT ANY WARRANTY; without even the implied warranty of
 *    MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *    GNU General Public License for more details.
 *
 *    You should have received a copy of the GNU General Public License
 *    along with this program.  If not, see <http://www.gnu.org/licenses/>.
 *
 * @filesource compta.php
 * @packages controllers
 *
 * Controleur de gestion des écritures comptables
 * TODO: renomer en Ecriture (ou pas pour limiter les risques)
 *
 * Playwright tests:
 *   - npx playwright test tests/compta_frozen_entry_buttons.spec.js
 *   - npx playwright test tests/compta_journal_search.spec.js
 *   - npx playwright test tests/gaulois-users-accounts.spec.js
 *   - npx playwright test tests/saisie-cotisation.spec.js
 */
include('./application/libraries/Gvv_Controller.php');
require_once APPPATH . 'libraries/Droits_justificatifs.php';
require_once APPPATH . 'libraries/Transaction_metier.php';
class Compta extends Gvv_Controller {
    /**
     * Clé de session des pièces déposées pendant la saisie d'une écriture.
     * Sans l'identifiant de session, que CodeIgniter renouvelle toutes les
     * cinq minutes : les pièces déjà déposées seraient perdues.
     */
    const PIECES_EN_ATTENTE = 'pending_attachments';

    use Droits_justificatifs;

    protected $controller = 'compta';
    /** aller_section change la section de la session : POST seulement (CSRF). */
    protected $post_only_methods = array('delete', 'aller_section',
        'switch_line', 'create_attachment', 'update_attachment',
        'delete_attachment');
    protected $back_dashboard = 'welcome/section/treasurer';
    protected $model = 'ecritures_model';
    protected $modification_level = 'tresorier';
    protected $rules = ['club' => "callback_section_selected"];

    // Account selector filters to preserve during validation errors
    protected $emploi_selection = [];
    protected $resource_selection = [];

    /**
     * Constructor
     */
    function __construct() {
        parent::__construct();
        // Check if user is logged in or not
        if (!$this->dx_auth->is_logged_in()) {
            // For AJAX requests, don't redirect - let the method handle it
            if (!$this->input->is_ajax_request()) {
                redirect("auth/login");
            }
        }

        // mon_compte, journal_compte, export, pdf, new_year, datatable_journal_compte and filterValidation are accessible to regular users (own data only)
        // get_attachments_section, attachment_file and attachment_thumbnail are also accessible to account owners (authorization checked inside the method)
        $method = $this->router->fetch_method();
        if (!in_array($method, ['mon_compte', 'aller_section', 'journal_compte', 'export', 'pdf', 'new_year', 'datatable_journal_compte', 'filterValidation', 'transfert', 'export_ecritures', 'preview_export_ecritures', 'import_ecritures', 'confirm_import', 'ajax_ecritures_for_transfer', 'create_missing_compte', 'get_attachments_section', 'attachment_file', 'attachment_thumbnail'])) {
            $this->require_roles(['tresorier', 'bureau']);
        }

        $this->load->model('comptes_model');
        $this->load->model('produits_model');
        $this->load->model('categorie_model');
        $this->load->model('attachments_model');
        $this->load->model('sections_model');
        $this->lang->load('compta');
        $this->lang->load('comptes');
        $this->lang->load('attachments');
    }

    /**
     * (non-PHPdoc)
     *
     * @see Gvv_Controller::edit()
     */
    function edit($id = "", $load_view = true, $action = MODIFICATION) {
        // Bouton retour → journal
        $this->set_nav_back($this->controller . '/page', 'db_btn_retour_liste');

        // Any tresorier (in any section) can access this page for reading.
        // Section-scoped modification rights are checked below per entry.
        if (!$this->has_modification_rights()) {
            $this->_deny_access();
            return;
        }

        $section = $this->gvv_model->section();
        if (!$section) {
            $msg = $this->lang->line('gvv_compta_no_section');
            $this->session->set_flashdata('message', $msg);
            echo $msg;
        }
        $this->data = $this->gvv_model->get_by_id($this->kid, $id);
        if (!$this->data) {
            $this->element_introuvable($id);
            return;
        }
        $this->session->set_userdata('back_url', current_url());

        if ($this->data['achat']) {
            redirect("achats/edit/" . $this->data['achat']);
            return;
        }

        // On initial GET, save the origin page to return to after modification.
        // Exclude edit form URLs to avoid overwriting the real return URL when the
        // page is reloaded after an in-form unfreeze (location.reload() sets the
        // edit form itself as referer).
        if (!$this->input->post()) {
            $referer = $this->input->server('HTTP_REFERER');
            if ($referer && strpos($referer, base_url()) === 0
                && strpos($referer, site_url('compta/edit')) === false) {
                $this->session->set_userdata('ecriture_return_url', $referer);
            }
        }

        $this->push_return_url("edit ecriture");

        // Determine display mode: tresoriers can view entries from any section,
        // but can only modify entries belonging to their own section.
        $is_frozen = $this->data['gel'];
        $entry_section_id = isset($this->data['club']) ? $this->data['club'] : NULL;
        $can_modify_entry = $this->has_modification_rights($entry_section_id);
        $freeze_date = '';
        $is_closed = $this->gvv_model->update_freeze_date_violation($id, $this->data['date_op'], $freeze_date)
            == 'previous_before_freeze_date';

        if ($is_frozen) {
            $this->form_static_element(VISUALISATION);
            $this->data['frozen_message'] = $this->lang->line('gvv_compta_frozen_line_cannot_modify');
        } elseif ($is_closed) {
            $this->form_static_element(VISUALISATION);
            $this->data['frozen_message'] = sprintf(
                $this->lang->line('gvv_compta_error_update_previous_before_freeze_date'), date_db2ht($freeze_date));
        } elseif (!$can_modify_entry) {
            $this->form_static_element(VISUALISATION);
            $this->data['frozen_message'] = $this->lang->line('gvv_compta_other_section_cannot_modify');
        } else {
            $this->form_static_element(MODIFICATION);
        }

        $this->attachments_model->select_page(
            0,
            0,
            ['referenced_table' => 'ecritures', 'referenced_id' => $id]
        );
        $this->data[$this->kid] = $id;
        $this->data['title'] = $this->lang->line("gvv_compta_title_line");
        $this->data['annulable'] = $can_modify_entry
            && !$this->gvv_model->refus_inverse($this->data);
        $this->data['inversee_par'] = $this->gvv_model->inverse_de($id);

        $section = $this->gvv_model->section();
        if ($section) {
            $this->data['title'] .= " section " . $section['nom'];
        }

        return load_last_view($this->form_view, $this->data, $this->unit_test);
    }

    /**
     */
    function to_hash($select, &$total_actif, &$total_passif) {
        $data = array();
        foreach ($select as $row) {
            $actif = $row['actif'];
            $nom = $row['nom'];

            if ($actif) {
                $solde = $row['debit'] - $row['credit'];
                $data[$nom] = euro($solde);
                $total_actif += $solde;
            } else {
                $solde = $row['credit'] - $row['debit'];
                $data[$nom] = euro($solde);
                $total_passif += $solde;
            }
        }
        return $data;
    }

    /**
     * Génération des éléments à passer au formulaire en cas de création,
     * modification ou réaffichage après erreur.
     *
     * @param $action CREATION
     *            | VISUALISATION | MODIFICATION
     */
    protected function form_static_element($action) {
        parent::form_static_element($action);

        // Restore account selection filters from POST data (during validation errors)
        $emploi_selection_json = $this->input->post('emploi_selection');
        $resource_selection_json = $this->input->post('resource_selection');

        if ($emploi_selection_json) {
            $this->emploi_selection = json_decode($emploi_selection_json, true);
        }
        if ($resource_selection_json) {
            $this->resource_selection = json_decode($resource_selection_json, true);
        }

        // Restore title from POST data and rebuild with section
        $title_key = $this->input->post('title_key');
        if ($title_key) {
            $this->data['title_key'] = $title_key;
            // Rebuild title with section name
            $title = $this->lang->line($title_key);
            $section = $this->gvv_model->section();
            if ($section) {
                $title .= " section " . $section['nom'];
            }
            $this->data['title'] = $title;
        } else {
            $this->data['title_key'] = "gvv_compta_title_line";
        }

        // Pass selection filters to view for hidden fields
        $this->data['emploi_selection'] = $this->emploi_selection;
        $this->data['resource_selection'] = $this->resource_selection;

        // Use stored account filters to preserve selection restrictions during validation errors.
        // When editing an existing entry, force-include the current compte1/compte2 even if they
        // are masked, so the user can still see which accounts are referenced.
        $current_compte1 = isset($this->data['compte1']) ? $this->data['compte1'] : null;
        $current_compte2 = isset($this->data['compte2']) ? $this->data['compte2'] : null;

        // Écriture inversée (création uniquement) : les listes de débit et de
        // crédit sont échangées. $this->data['inverse'] prime sur le POST pour
        // permettre de revenir à l'état normal après "Créer et continuer".
        $inverse = 0;
        if ($action == CREATION) {
            $inverse = isset($this->data['inverse'])
                ? (int) $this->data['inverse']
                : (int) $this->input->post('inverse');
        }
        $this->data['inverse'] = $inverse;
        $compte1_selection = $inverse ? $this->resource_selection : $this->emploi_selection;
        $compte2_selection = $inverse ? $this->emploi_selection : $this->resource_selection;

        $this->gvvmetadata->set_selector('compte1_selector',
            $this->comptes_model->selector_with_null_force_include($compte1_selection, TRUE, $current_compte1));
        $this->gvvmetadata->set_selector('compte2_selector',
            $this->comptes_model->selector_with_null_force_include($compte2_selection, TRUE, $current_compte2));

        $this->data['date_creation'] = date("d/m/Y");

        $this->data['saisie_par'] = $this->dx_auth->get_username();
        $this->data['categorie_selector'] = $this->categorie_model->selector_with_null();
        $this->gvvmetadata->set_selector('categorie_selector', $this->categorie_model->selector_with_null());

        // Restore pending attachments from session (during validation errors - PRD CA1.9)
        if ($action == CREATION) {
            $pending = $this->session->userdata(self::PIECES_EN_ATTENTE);

            if (!empty($pending)) {
                $this->data['pending_attachments'] = $pending;
            }
        }
    }

    /**
     *
     * Supprime un élèment
     *
     * @param $id clé
     */
    function delete($id) {
        $this->data = $this->gvv_model->get_by_id($this->kid, $id);

        if (!$this->data || !isset($this->data['id'])) {
            $msg = "Suppression impossible : écriture introuvable ou inaccessible dans la section active.";
            $this->session->set_flashdata('popup', $msg);
            redirect(controller_url('compta/page') . '?delete_error=' . rawurlencode($msg));
            return;
        }

        // Écriture close : proposer de l'annuler par une écriture inverse
        $close = $this->gvv_model->motif_cloture($this->data);
        if ($close && $this->has_modification_rights(
                isset($this->data['club']) ? $this->data['club'] : NULL)) {
            $this->session->set_flashdata('error', $close);
            redirect("compta/annuler/$id");
            return;
        }

        if ($this->data['achat']) {
            // 307 : la suppression reste un POST, jeton CSRF compris
            redirect("achats/delete/" . $this->data['achat'], 'location', 307);
            return;
        }

        // Tresoriers can only delete entries in their own section.
        $entry_section_id = isset($this->data['club']) ? $this->data['club'] : NULL;
        if (!$this->has_modification_rights($entry_section_id)) {
            $msg = $this->lang->line('gvv_compta_other_section_cannot_modify');
            $this->session->set_flashdata('popup', $msg);
            redirect(controller_url('compta/page') . '?delete_error=' . rawurlencode($msg));
            return;
        }

        // Check if line is frozen before attempting deletion
        if ($this->data['gel']) {
            $msg = $this->lang->line('gvv_compta_frozen_line_cannot_delete');
            $this->session->set_flashdata('popup', $msg);
            redirect(controller_url('compta/page') . '?delete_error=' . rawurlencode($msg));
            return;
        }

        $this->load->model('ecritures_model');
        $delete_reason = null;
        try {
            $deleted = $this->ecritures_model->delete_ecriture($id, $delete_reason);
            $msg = $deleted ? '' : $this->ecritures_model->message_refus($delete_reason);
        } catch (Exercice_clos $e) {
            $deleted = false;
            $msg = $e->getMessage();
        }
        if (!$deleted) {
            $this->session->set_flashdata('popup', $msg);
            redirect(controller_url('compta/page') . '?delete_error=' . rawurlencode($msg));
            return;
        }
        $this->pop_return_url();
    }

    /**
     * Calcule l'année d'exercice à partir de la date d'opération.
     */
    private function exercise_year_from_date_op($date_op) {
        $timestamp = strtotime((string) $date_op);
        if ($timestamp === false) {
            return date('Y');
        }
        return date('Y', $timestamp);
    }

    /**
     * Validation callback to check that compte1 and compte2 are different
     * 
     * @return boolean True if accounts are different, false if they are the same
     */
    public function check_compte1_compte2() {
        $compte1 = $this->input->post('compte1');
        $compte2 = $this->input->post('compte2');

        if ($compte1 === $compte2) {
            $this->form_validation->set_message(
                'check_compte1_compte2',
                $this->lang->line('gvv_compta_error_same_accounts')
            );
            return FALSE;
        }

        return TRUE;
    }

    /**
     * Validation du formulaire de passage d'écriture.
     * Il est spécifique dans le sens ou il doit enregistrer l'écriture et modifier
     * les soldes de façon atomique(transaction)
     *
     * @param $action CREATION
     *            | VISUALISATION | MODIFICATION
     */
    public function formValidation($action, $return_on_success = false) {
        // Check authorization - only users with modification_level role can submit entries
        if (!$this->has_modification_rights()) {
            $this->_deny_access();
            return;
        }

        $button = $this->input->post('button');

        if ($button == "Abandonner") {
            redirect("welcome");
        } elseif ($button == "Supprimer") {
            $id = $this->input->post($this->kid);
            $this->delete($id);
            return;
        }

        // Le droit dépend de la section de l'écriture enregistrée, pas de la
        // section active ni de celle du formulaire. Toute action autre que la
        // création modifie l'écriture.
        if ($action != CREATION) {
            $enregistree = $this->gvv_model->get_by_id($this->kid,
                $this->input->post($this->kid));
            if (!$enregistree
                    || !$this->has_modification_rights((int) $enregistree['club'])) {
                $this->_deny_access();
                return;
            }
        }

        // Validates the form entries
        $this->form_validation->set_error_delimiters('<div class="error">', '</div>');

        $table = $this->gvv_model->table();
        $fields_list = $this->gvvmetadata->fields_list($table);
        
        // Pre-process decimal fields to clean currency formatting before validation
        $this->load->helper('validation');
        foreach ($fields_list as $field) {
            $field_type = $this->gvvmetadata->field_type($table, $field);
            $value = $this->input->post($field);
            
            // Clean currency input for decimal fields before validation
            if ($field_type == 'decimal' && $value !== '' && $value !== null) {
                $cleaned_value = clean_currency_input($value);
                $_POST[$field] = $cleaned_value; // Update $_POST for validation
                $this->data[$field] = $cleaned_value;
            } else {
                $this->data[$field] = $value;
            }
        }
        // 'annee_exercise'
        if (!isset($this->data['annee_exercise']) || empty($this->data['annee_exercise'])) {
            $this->data['annee_exercise'] = date("Y");
        }

        // Add the compte1/compte2 same account check to the extra rules before setting metadata rules
        $extra_rules = $this->rules;
        $extra_rules['compte1'] = isset($extra_rules['compte1'])
            ? $extra_rules['compte1'] . '|callback_check_compte1_compte2'
            : 'callback_check_compte1_compte2';

        $this->gvvmetadata->set_rules($table, $fields_list, $extra_rules, $action);

        if ($this->form_validation->run()) {
            // get the processed data. It must not be done before because all the
            // processing is done by the run method.
            $processed_data = $this->form2database($action);
            // Rattachements tenus par le modèle, jamais par le formulaire
            unset($processed_data['cloture_id'], $processed_data['annule_id']);

            // L'année d'exercice suit toujours l'année de la date d'opération.
            if (isset($processed_data['date_op'])) {
                $processed_data['annee_exercise'] = $this->exercise_year_from_date_op($processed_data['date_op']);
            }

            if ($action == CREATION) {
                unset($processed_data['id']);

                // Check if RAN mode is enabled and date is in 2024 (admin only)
                $this->config->load('program');
                $ran_mode_enabled = $this->config->item('ran_mode_enabled') && $this->user_has_role('club-admin');
                $date_op = $processed_data['date_op'];
                $use_ran_mode = $ran_mode_enabled && $date_op >= '2024-01-01' && $date_op < '2025-01-01';

                if ($use_ran_mode) {
                    // RAN mode: use retrospective entry with automatic compensation
                    $this->load->model('ecritures_model');
                    $result = $this->ecritures_model->saisir_ecriture_retrospective($processed_data);

                    if ($result === FALSE) {
                        // Error during RAN entry creation
                        // Récupérer le message d'erreur détaillé de la session temporaire
                        $error_message = $this->session->userdata('ran_error');
                        // Supprimer immédiatement la variable de session pour éviter qu'elle persiste
                        $this->session->unset_userdata('ran_error');

                        if (empty($error_message)) {
                            $error_message = "Impossible de créer l'écriture rétrospective. Vérifier les logs.";
                        }

                        // Afficher le message détaillé dans le formulaire (pas de flashdata)
                        $this->data['errors'] = "<strong>ERREUR Mode RAN:</strong><br><pre>" . htmlspecialchars($error_message) . "</pre>";
                        $this->form_static_element($action);
                        load_last_view($this->form_view, $this->data);
                        return;
                    }

                    $id = $result['id_principale'];
                    $compensations = $result['compensations'];

                    // Build detailed success message
                    $this->load->model('comptes_model');
                    $image = $this->gvv_model->image($id);
                    $msg = "Écriture rétrospective $image créée avec succès en mode RAN.<br><br>";
                    $msg .= "<strong>Écritures passées:</strong><ul>";
                    $msg .= "<li>Écriture principale: $image (ID: $id)</li>";
                    foreach ($compensations as $comp_id) {
                        $comp_image = $this->gvv_model->image($comp_id);
                        $msg .= "<li>Écriture de compensation: $comp_image (ID: $comp_id)</li>";
                    }
                    $msg .= "</ul>";
                } else {
                    // Normal mode: standard entry creation
                    $errors = "ERREUR: Impossible de créer l'écriture.";
                    try {
                        $id = $this->gvv_model->create_ecriture($processed_data);
                    } catch (Exercice_clos $e) {
                        $id = false;
                        $errors = texte_html($e->getMessage());
                    }

                    if (!$id) {
                        $this->data['errors'] = $errors;
                        $this->form_static_element($action);
                        load_last_view($this->form_view, $this->data);
                        return;
                    }

                    $image = $this->gvv_model->image($id);
                    $msg = "Ecriture $image créée avec succés.";
                }

                // Process pending attachments only if record was successfully created
                if ($id) {
                    $this->process_pending_attachments('ecritures', $id);
                }

                if ($button != "Créer") {
                    // Créer et continuer, on reste sur la page de création
                    $this->data['message'] = '<div class="text-success">' . $msg . '</div>';
                    // Retour à l'état normal si l'écriture était inversée
                    if ($this->input->post('inverse')) {
                        $compte1 = $this->data['compte1'];
                        $this->data['compte1'] = $this->data['compte2'];
                        $this->data['compte2'] = $compte1;
                    }
                    $this->data['inverse'] = 0;
                    // Display the form again
                    $this->form_static_element($action);
                    load_last_view($this->form_view, $this->data);
                    return;
                } else {
                    // Retourner à la page d'origine (dashboard, journal, liste…)
                    $this->pop_return_url();
                }
            } else {
                // form2database() met la section active : l'écriture garde la sienne
                $processed_data['club'] = $enregistree['club'];

                // Une écriture gelée ne peut pas être modifiée, ni une écriture sortir
                // d'une période clôturée ou y entrer. Contrôle avant change_ecriture(),
                // qui annule les soldes précédents avant d'enregistrer.
                $freeze_date = '';
                $violation = $this->gvv_model->update_freeze_date_violation(
                    $processed_data['id'], $processed_data['date_op'], $freeze_date);
                if ($violation) {
                    $line = $this->lang->line('gvv_compta_error_update_' . $violation);
                    if (!$line) {
                        $line = $this->lang->line('gvv_compta_error_update_refused');
                    }
                    $this->data['errors'] = sprintf($line, date_db2ht($freeze_date));
                    $this->form_static_element($action);
                    load_last_view($this->form_view, $this->data);
                    return;
                }

                try {
                    $this->gvv_model->update_ecriture($processed_data);
                } catch (Exception $e) {
                    gvv_error("Modification de l'écriture "
                        . $processed_data['id'] . ' annulée : '
                        . $e->getMessage());
                    $this->data['errors'] = ($e instanceof Exercice_clos)
                        ? texte_html($e->getMessage())
                        : $this->lang->line(
                            'gvv_compta_error_update_cancelled');
                    $this->form_static_element($action);
                    load_last_view($this->form_view, $this->data);
                    return;
                }

                $message = isset($processed_data['gel']) && $processed_data['gel'] == 1
                    ? 'Écriture modifiée et gelée avec succès.'
                    : 'Écriture modifiée avec succès.';
                $this->session->set_flashdata('message', $message);

                // Return to the page the user came from (journal_compte origin)
                $return_url = $this->session->userdata('ecriture_return_url');
                if ($return_url) {
                    $this->session->unset_userdata('ecriture_return_url');
                    redirect($return_url);
                } else {
                    // Fallback: journal of compte1
                    $compte = isset($processed_data['compte1']) ? $processed_data['compte1'] : '';
                    redirect($compte ? "compta/journal_compte/" . $compte : "compta/page");
                }
            }
        }
        // Display the form again
        $this->form_static_element($action);
        load_last_view($this->form_view, $this->data);
    }

    /**
     * Écriture entre deux comptes
     */
    function ecriture(string $title_key, $emploi_selection, $resource_selection, $message = "", array $valeurs = array()) {
        // Check authorization - only users with modification_level role can create entries
        $authorized = $this->has_modification_rights();
        if (!$authorized) {
            $this->_deny_access();
            return;
        }
        parent::create(FALSE);
        $this->data = array_merge($this->data, $valeurs);
        $this->session->set_userdata('current_url', current_url());

        // Store account selection filters to preserve them during validation errors
        $this->emploi_selection = $emploi_selection;
        $this->resource_selection = $resource_selection;

        $title = $this->lang->line($title_key);
        $section = $this->gvv_model->section();
        if ($section) {
            $title .= " section " . $section['nom'];
        }
        $this->data['title'] = $title;
        $this->data['title_key'] = $title_key;
        if ($message) $this->data['message'] = $message;

        // Pass selection filters to view for hidden fields
        $this->data['emploi_selection'] = $emploi_selection;
        $this->data['resource_selection'] = $resource_selection;

        // RAN mode detection (config + admin rights required)
        $this->config->load('program');
        $ran_mode_enabled = $this->config->item('ran_mode_enabled') && $this->user_has_role('club-admin');
        $this->data['ran_mode_enabled'] = $ran_mode_enabled;

        $compte1_selector = $this->comptes_model->selector_with_null_force_include($emploi_selection, TRUE, $valeurs ? $valeurs['compte1'] : null);
        $this->gvvmetadata->set_selector('compte1_selector', $compte1_selector);

        $compte2_selector = $this->comptes_model->selector_with_null_force_include($resource_selection, TRUE, $valeurs ? $valeurs['compte2'] : null);
        $this->gvvmetadata->set_selector('compte2_selector', $compte2_selector);

        $count_compte1_selector = count($compte1_selector) - 1;
        $count_compte2_selector = count($compte2_selector) - 1;

        $errors = "";
        if ($count_compte1_selector < 1) {
            $errors = "Pas de comptes d'emploi correspondant à ce type d'écriture. Il faut créer les comptes.";
        }
        if ($count_compte2_selector < 1) {
            $errors .= " Pas de comptes de ressource correspondant à ce type d'écriture. Il faut créer les comptes.";
        }
        if ($errors) $this->data['errors'] = $errors;

        load_last_view('compta/formView', $this->data);
    }

    /**
     * Ecriture Générale
     */
    function create() {
        $this->require_roles(['tresorier']);
        $this->ecriture("gvv_compta_title_line", [], []);
    }

    /** Écriture que l'utilisateur peut corriger, sinon affiche le refus */
    private function ecriture_a_corriger($id) {
        $ecriture = $this->gvv_model->get_by_id('id', (int) $id);
        if (!$ecriture) {
            $this->element_introuvable($id);
            return null;
        }
        if (!$this->has_modification_rights((int) $ecriture['club'])) {
            $this->_deny_access();
            return null;
        }
        return $ecriture;
    }

    /**
     * Annule une écriture d'un exercice clos par l'écriture inverse, après
     * confirmation, puis propose de saisir l'écriture correcte.
     */
    function annuler($id = 0) {
        if (!($ecriture = $this->ecriture_a_corriger($id))) {
            return;
        }
        $this->set_nav_back('compta/journal_compte/' . $ecriture['compte1'],
            'db_btn_retour_liste');
        $date = date('d/m/Y');
        $description = sprintf(
            $this->lang->line('gvv_compta_inverse_description'),
            $ecriture['id'], date_db2ht($ecriture['date_op']),
            $ecriture['description']);
        $erreur = '';
        if ($this->input->post('confirmer')) {
            $date = trim((string) $this->input->post('date_op'));
            $description = trim((string) $this->input->post('description'));
            $erreur = $this->passer_inverse($ecriture, $date, $description);
            if ($erreur === '') {
                $this->session->set_flashdata('success',
                    $this->lang->line('gvv_compta_inverse_ok'));
                redirect('compta/annuler/' . $ecriture['id']);
                return;
            }
        }
        $comptes = array();
        $resultat = false;
        foreach (array('compte1', 'compte2') as $champ) {
            $comptes[$champ] = $this->comptes_model->image($ecriture[$champ]);
            $fiche = $this->comptes_model->get_by_id('id', $ecriture[$champ]);
            $resultat = $resultat
                || in_array(substr($fiche['codec'], 0, 1), array('6', '7'));
        }
        load_last_view('compta/annuler', array('ecriture' => $ecriture,
            'comptes' => $comptes, 'resultat' => $resultat,
            'date' => $date, 'description' => $description,
            'erreur' => $erreur,
            'refus' => $this->gvv_model->refus_inverse($ecriture),
            'inverse' => $this->gvv_model->inverse_de($ecriture['id'])),
            $this->unit_test);
    }

    /** @return string '' si l'écriture inverse est passée, sinon l'erreur */
    private function passer_inverse($ecriture, $date, $description) {
        $jour = Clotures_model::db_date($date);
        if (!$jour || !checkdate((int) substr($jour, 5, 2),
                (int) substr($jour, 8, 2), (int) substr($jour, 0, 4))) {
            return $this->lang->line('gvv_compta_inverse_refus_date');
        }
        try {
            $this->gvv_model->annuler($ecriture['id'], $jour, $description);
            return '';
        } catch (Transaction_annulee $e) {
            gvv_error("Écriture inverse de {$ecriture['id']} : "
                . $e->getMessage());
            return $this->lang->line('gvv_compta_inverse_refus_erreur');
        } catch (RuntimeException $e) {
            return $e->getMessage();
        } catch (InvalidArgumentException $e) {
            return $e->getMessage();
        }
    }

    /** Nouvelle écriture préremplie d'après une écriture annulée */
    function corriger($id = 0) {
        if (!($ecriture = $this->ecriture_a_corriger($id))) {
            return;
        }
        // Une nouvelle écriture est enregistrée dans la section active
        $active = $this->gvv_model->section();
        if (!$active || $active['id'] != $ecriture['club']) {
            $section = $this->sections_model->get_by_id('id',
                $ecriture['club']);
            $this->session->set_flashdata('error', sprintf(
                $this->lang->line('gvv_compta_inverse_refus_section'),
                $section ? $section['nom'] : $ecriture['club']));
            redirect('compta/annuler/' . $ecriture['id']);
            return;
        }
        $this->ecriture("gvv_compta_title_line", [], [], '', array(
            'date_op' => date('d/m/Y'), 'compte1' => $ecriture['compte1'],
            'compte2' => $ecriture['compte2'],
            'montant' => $ecriture['montant'],
            'description' => $ecriture['description'],
            'num_cheque' => $ecriture['num_cheque']));
    }

    /**
     * Handle attachment upload during creation (AJAX)
     * Returns JSON response with temp file info
     */
    public function upload_temp_attachment() {
        // Clean any output buffer that might contain HTML/errors
        while (ob_get_level()) {
            ob_end_clean();
        }

        // Always set JSON content type first
        $this->output->set_content_type('application/json');

        // Log entry for debugging
        log_message('debug', 'upload_temp_attachment called - User logged in: ' . ($this->dx_auth->is_logged_in() ? 'yes' : 'no'));

        try {
            // Check authentication FIRST (before constructor redirect can trigger)
            if (!$this->dx_auth->is_logged_in()) {
                log_message('error', 'upload_temp_attachment: User not logged in');
                $this->output->set_output(json_encode([
                    'success' => false,
                    'error' => 'Session expirée. Veuillez vous reconnecter.'
                ]));
                return;
            }

            if (!$this->input->is_ajax_request()) {
                $this->output->set_output(json_encode([
                    'success' => false,
                    'error' => 'Invalid request'
                ]));
                return;
            }

            $session_id = $this->session->userdata('session_id');
            if (empty($session_id)) {
                $this->output->set_output(json_encode([
                    'success' => false,
                    'error' => 'Session invalide'
                ]));
                return;
            }

            $year = date('Y');
            $club_id = $this->session->userdata('section');
            $this->load->model('sections_model');
            $section_name = $this->sections_model->image($club_id);

            if (empty($section_name)) {
                $section_name = 'Unknown';
            }
            $section_name = $this->sanitize_filename($section_name);

        // Create temp directory
        $temp_dir = gvv_upload_path('attachments/temp/' . $session_id . '/');

        // Generate unique filename
        $storage_file = rand(100000, 999999) . '_' . $this->sanitize_filename($_FILES['file']['name']);

        // Upload file
        $config['upload_path'] = $temp_dir;
        $config['allowed_types'] = $this->types_pieces_jointes();
        $config['ignore_mime'] = TRUE;
        $config['max_size'] = '20000';
        $config['file_name'] = $storage_file;

        $this->load->library('upload', $config);

        if (!$this->upload->do_upload('file')) {
            // Error
            $response = [
                'success' => false,
                'error' => $this->upload->display_errors('', '')
            ];
        } else {
            // Success - store in session
            $upload_data = $this->upload->data();

            $file_info = [
                'temp_id' => uniqid(),
                'temp_path' => $upload_data['full_path'],
                'original_name' => $_FILES['file']['name'],
                'storage_name' => $upload_data['file_name'],
                'size' => $upload_data['file_size'] * 1024, // Convert KB to bytes
                'club' => $club_id,
                'section_name' => $section_name,
                'description' => '' // PRD CA1.9: Empty by default, user can add later
            ];

            // Add to session
            $pending_key = self::PIECES_EN_ATTENTE;
            $pending = $this->session->userdata($pending_key) ?: [];
            $pending[$file_info['temp_id']] = $file_info;
            $this->session->set_userdata($pending_key, $pending);

            $response = [
                'success' => true,
                'file' => $file_info
            ];
        }

            $this->output->set_output(json_encode($response));

        } catch (Exception $e) {
            log_message('error', 'Upload temp attachment error: ' . $e->getMessage());
            $this->output->set_output(json_encode([
                'success' => false,
                'error' => 'Erreur lors de l\'upload: ' . $e->getMessage()
            ]));
        }
    }

    /**
     * Remove temp attachment (AJAX)
     */
    public function remove_temp_attachment() {
        $this->output->set_content_type('application/json');

        try {
            if (!$this->input->is_ajax_request()) {
                $this->output->set_output(json_encode(['success' => false, 'error' => 'Invalid request']));
                return;
            }

            $temp_id = $this->input->post('temp_id');
            $pending_key = self::PIECES_EN_ATTENTE;
            $pending = $this->session->userdata($pending_key) ?: [];

            if (isset($pending[$temp_id])) {
                // Delete file
                $file_path = $pending[$temp_id]['temp_path'];
                if (file_exists($file_path)) {
                    unlink($file_path);
                }

                // Remove from session
                unset($pending[$temp_id]);
                $this->session->set_userdata($pending_key, $pending);

                $response = ['success' => true];
            } else {
                $response = ['success' => false, 'error' => 'File not found'];
            }

            $this->output->set_output(json_encode($response));

        } catch (Exception $e) {
            log_message('error', 'Remove temp attachment error: ' . $e->getMessage());
            $this->output->set_output(json_encode(['success' => false, 'error' => $e->getMessage()]));
        }
    }

    /**
     * Update temp attachment description (AJAX)
     * PRD CA1.9: Allow user to associate description with attachment
     */
    public function update_temp_attachment_description() {
        $this->output->set_content_type('application/json');

        try {
            if (!$this->input->is_ajax_request()) {
                $this->output->set_output(json_encode(['success' => false, 'error' => 'Invalid request']));
                return;
            }

            $temp_id = $this->input->post('temp_id');
            $description = $this->input->post('description');
            $pending_key = self::PIECES_EN_ATTENTE;
            $pending = $this->session->userdata($pending_key) ?: [];

            if (isset($pending[$temp_id])) {
                // Update description
                $pending[$temp_id]['description'] = $description;
                $this->session->set_userdata($pending_key, $pending);

                $response = ['success' => true];
            } else {
                $response = ['success' => false, 'error' => 'File not found'];
            }

            $this->output->set_output(json_encode($response));

        } catch (Exception $e) {
            log_message('error', 'Update temp attachment description error: ' . $e->getMessage());
            $this->output->set_output(json_encode(['success' => false, 'error' => $e->getMessage()]));
        }
    }

    /**
     * Process pending attachments after successful record creation
     *
     * @param string $referenced_table Table name (e.g., 'ecritures')
     * @param int $referenced_id ID of the created record
     * @return int Number of attachments processed
     */
    private function process_pending_attachments($referenced_table, $referenced_id) {
        $pending_key = self::PIECES_EN_ATTENTE;
        $pending = $this->session->userdata($pending_key);

        if (empty($pending)) {
            return 0;
        }

        $processed = 0;
        $year = date('Y');

        foreach ($pending as $temp_id => $file_info) {
            $temp_path = $file_info['temp_path'];

            if (!file_exists($temp_path)) {
                log_message('error', "GVV: Pending attachment file not found: $temp_path");
                continue;
            }

            // Build permanent path
            $section_name = $file_info['section_name'];
            $permanent_dir = gvv_upload_path('attachments/' . $year . '/' . $section_name . '/');


            $storage_name = $file_info['storage_name'];
            $permanent_path = $permanent_dir . $storage_name;

            // Move file from temp to permanent
            if (rename($temp_path, $permanent_path)) {
                gvv_debug("Moved pending attachment: $storage_name → $permanent_path");

                // Attempt compression
                $this->load->library('file_compressor');
                gvv_debug("Attempting compression for: $permanent_path");

                $compression_result = $this->file_compressor->compress($permanent_path);

                if ($compression_result['success']) {
                    $compressed_path = $compression_result['compressed_path'];
                    $final_path = $compressed_path;

                    // Delete original if path changed (for .gz files)
                    if ($permanent_path !== $compressed_path && file_exists($permanent_path)) {
                        unlink($permanent_path);
                    }

                    gvv_debug("File compressed successfully: $final_path");
                } else {
                    // Use original file
                    $final_path = $permanent_path;
                    gvv_debug("Compression skipped: " . $compression_result['error']);
                }

                // Create attachment database record (PRD CA1.9: use description from file_info)
                $attachment_data = [
                    'referenced_table' => $referenced_table,
                    'referenced_id' => $referenced_id,
                    'user_id' => $this->dx_auth->get_username(),
                    'filename' => $file_info['original_name'],
                    'description' => $file_info['description'] ?? '', // PRD CA1.9: User-provided description
                    'file' => gvv_file_ref('uploads', $final_path),
                    'club' => $file_info['club']
                ];

                $this->db->insert('attachments', $attachment_data);
                $processed++;

                gvv_info("Created attachment record with file: $final_path");
            } else {
                gvv_error("Failed to move pending attachment: $temp_path → $permanent_path");
            }
        }

        // Clear session data
        $this->session->unset_userdata($pending_key);

        // Clean up temp directories (several if the session was renewed)
        $temp_dirs = array_unique(array_map('dirname',
            array_column($pending, 'temp_path')));
        foreach ($temp_dirs as $temp_dir) {
            if (is_dir($temp_dir)) {
                @rmdir($temp_dir);
            }
        }

        return $processed;
    }

    /**
     * Ecriture entre un compte de charge et un compte de banque
     */
    function depenses() {
        $this->ecriture("gvv_compta_title_depense", [
            "codec >=" => "6",
            'codec <' => "7"
        ], [
            "codec >=" => "5",
            'codec <' => "6"
        ]);
    }

    /**
     * La saisie d'une recette est juste le passage d'une écriture mais uniquement
     * sur un compte de produit.
     */
    function recettes() {
        $this->ecriture("gvv_compta_title_recette", [
            "codec >=" => "5",
            'codec <' => "6"
        ], [
            "codec >=" => "7",
            'codec <' => "8"
        ]);
    }

    /**
     * La facturation pilote est une opération entre un compte client et un
     * compte produit
     */
    function factu_pilote() {
        $this->ecriture(
            "gvv_compta_title_manual",
            ["codec =" => "411"],
            [
                "codec >=" => "7",
                'codec <' => "8"
            ],
            $this->lang->line("gvv_compta_message_advice_manual")
        );
    }

    /**
     * Credit d'un compte pilote à partir d'un compte de charge
     */
    function credit_pilote() {
        $this->ecriture("gvv_compta_title_remboursement", [
            "codec >=" => "6",
            'codec <' => "7"
        ], ["codec =" => "411"]);
    }

    /**
     * Le règlement pilote est une opération entre un compte pilote et un compte
     * de caisse.
     */
    function reglement_pilote() {
        $this->ecriture("gvv_compta_title_paiement", [
            "codec >=" => "5",
            'codec <' => "6"
        ], ["codec" => "411"]);
    }

    /**
     * Remboursement avance pilote est une opération entre un compte pilote et un compte
     * de caisse.
     */
    function debit_pilote() {
        $this->ecriture("gvv_compta_title_avance", ["codec" => "411"], [
            "codec >=" => "5",
            'codec <' => "6"
        ]);
    }

    /**
     * Enregistrement d'un avoir fournisseur
     */
    function avoir_fournisseur() {
        $this->ecriture("gvv_compta_title_avoir", ["codec" => "401"], [
            "codec >=" => "6",
            'codec <' => "7"
        ]);
    }

    /**
     * Utilisation d'un avoir fournisseur
     */
    function utilisation_avoir_fournisseur() {
        $this->ecriture("gvv_compta_title_avoir_use", [
            "codec >=" => "6",
            'codec <' => "7"
        ], ["codec" => "401"]);
    }

    /**
     * Virement entre comptes bancaire
     */
    function virement() {
        $this->ecriture("gvv_compta_title_wire", ["codec" => "512"], ["codec" => "512"]);
    }

    /**
     * Dépot d'especes en banque
     */
    function depot_especes() {
        $this->ecriture("gvv_compta_title_depot", 
        ["codec" => "512"],
        ["codec" => "531"]);
    }

   /**
     * Retrait d'argent en liquide
     */
    function retrait_liquide() {
        $this->ecriture("gvv_compta_title_retrait", 
        ["codec" => "531"],
        ["codec" => "512"]);
    }

    /**
     * Ecriture d'amortissement (68x → 281x)
     */
    function amortissement() {
        $this->ecriture("gvv_compta_title_amortissement",
        ["codec" => "68"],
        ["codec" => "281"]);
    }

    /**
     * Remboursement capital d'un emprunt
     */
    function remb_capital() {
        $this->ecriture("gvv_compta_title_remb_capital", 
        ["codec" => "164"],
        ["codec" => "512"]);
    }

    /**
     * Mise a disposition d'un emprunt (banque contre compte 164)
     */
    function mise_a_disposition_emprunt() {
        $this->ecriture("gvv_compta_title_mise_disposition_emprunt",
        ["codec" => "512"],
        ["codec" => "164"]);
    }

    /**
     * Encaissement pour une section
     */
    function encaissement_pour_une_section() {
        $this->ecriture("gvv_compta_title_encaissement_section", 
        ["codec" => "512"],
        ["codec" => "467"]);
    }

     /**
     * Reversement section
     */
    function reversement_section() {
        $this->ecriture("gvv_compta_title_reversement_section",
        ["codec" => "467"],
        ["codec" => "512"]);
    }

    /**
     * Répartition d'un encaissement HelloAsso vers le compte d'un membre.
     * Suite logique de encaissement_pour_une_section() (512 -> 467) : une fois
     * l'encaissement posé sur le compte de passage HelloAsso, cette écriture
     * le répartit vers le compte pilote concerné.
     */
    function repartition_helloasso() {
        $this->ecriture("gvv_compta_title_repartition_helloasso",
        ["codec" => "467", "nom" => "HelloAsso"],
        ["codec" => "411"]);
    }

    /**
     * Virement entre deux comptes membres (changement de compte, transfert familial...)
     */
    function transfert_membre() {
        $this->ecriture("gvv_compta_title_transfert_membre",
        ["codec" => "411"],
        ["codec" => "411"]);
    }

    /**
     * Remboursement à un membre d'une recette de vol (annulation, remboursement partiel)
     */
    function remb_recette_vol() {
        $this->ecriture("gvv_compta_title_remb_recette_vol", [
            "codec >=" => "7",
            'codec <' => "8"
        ], ["codec" => "411"]);
    }

    /**
     * Remboursement par un membre d'une charge (achat) avancée par le club
     */
    function remb_charges_membre() {
        $this->ecriture("gvv_compta_title_remb_charges_membre",
        ["codec" => "411"],
        ["codec" => "606"]);
    }

    /**
     * Saisie simplifiée de cotisation
     * Permet d'enregistrer le paiement d'une cotisation et de générer automatiquement
     * les écritures comptables associées en une seule opération
     */
    function saisie_cotisation() {
        // Charger les modèles nécessaires
        $this->load->model('comptes_model');
        $this->load->model('licences_model');
        $this->load->model('membres_model');
        $this->load->model('configuration_model');

        // Préparer les données du formulaire
        $this->data['controller'] = 'compta';
        $this->data['action'] = 'saisie_cotisation';
        $this->data['title'] = $this->lang->line('gvv_compta_title_saisie_cotisation');

        // Initialiser les valeurs par défaut
        $this->data['date_op'] = $this->input->post('date_op') ?: '';
        $this->data['annee_cotisation'] = $this->input->post('annee_cotisation') ?: date('Y');
        $this->data['pilote'] = $this->input->post('pilote') ?: '';
        $this->data['compte_banque'] = $this->input->post('compte_banque') ?: '';
        $this->data['compte_pilote'] = $this->input->post('compte_pilote') ?: '';
        $this->data['compte_recette'] = $this->input->post('compte_recette') ?: '';
        $this->data['montant'] = $this->input->post('montant') ?: '';
        $this->data['description'] = $this->input->post('description') ?: '';
        $this->data['num_cheque'] = $this->input->post('num_cheque') ?: '';

        // Préparer les sélecteurs
        $this->data['pilote_selector'] = $this->membres_model->selector_with_null(array('actif' => 1));
        $this->data['compte_banque_selector'] = $this->comptes_model->selector_comptes_512();
        $this->data['compte_pilote_selector'] = $this->comptes_model->selector_comptes_411();
        $this->data['compte_recette_selector'] = $this->comptes_model->selector_comptes_700();

        // Si un seul compte 512 existe, le présélectionner automatiquement et masquer le sélecteur
        $comptes_512 = $this->data['compte_banque_selector'];
        // Retirer l'option null pour compter les vrais comptes
        $comptes_512_sans_null = array_filter($comptes_512, function($key) {
            return $key !== '';
        }, ARRAY_FILTER_USE_KEY);
        
        $this->data['single_compte_banque'] = false;
        $this->data['compte_banque_label'] = '';
        
        if (count($comptes_512_sans_null) === 1) {
            // Présélectionner le seul compte disponible
            $compte_ids = array_keys($comptes_512_sans_null);
            $this->data['compte_banque'] = $compte_ids[0];
            $this->data['single_compte_banque'] = true;
            $this->data['compte_banque_label'] = $comptes_512_sans_null[$compte_ids[0]];
        }

        // Vérifier si un compte de recette par défaut est configuré pour les cotisations
        $compte_cotisation_config = $this->configuration_model->get_param('comptes.cotisations');
        $this->data['single_compte_recette'] = false;
        $this->data['compte_recette_label'] = '';
        
        if (!empty($compte_cotisation_config)) {
            // Utiliser le compte configuré
            $this->data['compte_recette'] = $compte_cotisation_config;
            $this->data['single_compte_recette'] = true;
            // Récupérer le libellé du compte
            if (isset($this->data['compte_recette_selector'][$compte_cotisation_config])) {
                $this->data['compte_recette_label'] = $this->data['compte_recette_selector'][$compte_cotisation_config];
            }
        }

        // Charger la vue
        load_last_view('compta/bs_saisie_cotisation_formView', $this->data);
    }

    /**
     * Validation du formulaire de saisie de cotisation
     */
    public function formValidation_saisie_cotisation() {
        // Charger les modèles nécessaires
        $this->load->model('comptes_model');
        $this->load->model('licences_model');
        $this->load->model('ecritures_model');
        $this->load->model('membres_model');

        // Définir les règles de validation
        $this->form_validation->set_error_delimiters('<div class="error">', '</div>');

        $this->form_validation->set_rules('pilote', 'Membre', 'required');
        $this->form_validation->set_rules('date_op', 'Date opération', 'required');
        $this->form_validation->set_rules('annee_cotisation', 'Année de cotisation', 'required|integer');
        $this->form_validation->set_rules('compte_banque', 'Compte banque', 'required');
        $this->form_validation->set_rules('compte_pilote', 'Compte pilote', 'required');
        $this->form_validation->set_rules('compte_recette', 'Compte recette', 'required');
        $this->form_validation->set_rules('montant', 'Montant', 'required|numeric|greater_than[0]');
        $this->form_validation->set_rules('description', 'Libellé', 'trim');
        $this->form_validation->set_rules('num_cheque', 'Numéro de pièce', 'trim');

        if ($this->form_validation->run() == FALSE) {
            // Validation échouée, réafficher le formulaire avec les erreurs
            $this->saisie_cotisation();
            return;
        }

        // Récupérer les données validées
        $pilote = $this->input->post('pilote');
        $date_op = $this->input->post('date_op');
        $annee_cotisation = $this->input->post('annee_cotisation');
        $compte_banque = $this->input->post('compte_banque');
        $compte_pilote = $this->input->post('compte_pilote');
        $compte_recette = $this->input->post('compte_recette');
        $montant = $this->input->post('montant');
        $description = trim($this->input->post('description'));
        $num_cheque = $this->input->post('num_cheque');

        // Si le libellé est vide ou correspond au pattern "Cotisation YYYY", utiliser l'année de cotisation
        if (empty($description) || preg_match('/^Cotisation \d{4}$/', $description)) {
            $description = 'Cotisation ' . $annee_cotisation;
        }

        // Convertir la date du format d/m/Y vers Y-m-d
        $date_parts = explode('/', $date_op);
        if (count($date_parts) == 3) {
            $date_op_sql = $date_parts[2] . '-' . $date_parts[1] . '-' . $date_parts[0];
        } else {
            $date_op_sql = date('Y-m-d');
        }

        // Vérifier qu'il n'y a pas de double cotisation
        if ($this->licences_model->check_cotisation_exists($pilote, $annee_cotisation)) {
            $this->data['error_message'] = $this->lang->line('gvv_compta_error_double_cotisation');
            $this->saisie_cotisation();
            return;
        }

        // ── Chemin classique ─────────────────────────────────────────────────
        $result = $this->process_saisie_cotisation(
            $pilote,
            $date_op_sql,
            $annee_cotisation,
            $compte_banque,
            $compte_pilote,
            $compte_recette,
            $montant,
            $description,
            $num_cheque
        );

        if ($result === true) {
            $this->session->set_flashdata('success', $this->lang->line('gvv_compta_success_cotisation'));
            redirect('compta/saisie_cotisation');
        } else {
            $this->data['error_message'] = is_string($result) ? $result
                : $this->lang->line('gvv_compta_error_cotisation');
            $this->saisie_cotisation();
        }
    }

    /**
     * Traite la saisie de cotisation en créant les écritures et la licence
     *
     * @return bool|string true si succès, sinon false ou le motif du refus
     */
    private function process_saisie_cotisation(
        $pilote,
        $date_op,
        $annee_cotisation,
        $compte_banque,
        $compte_pilote,
        $compte_recette,
        $montant,
        $description,
        $num_cheque
    ) {
        $club_id = $this->session->userdata('section');
        $username = $this->dx_auth->get_username();

        try {
            $ids = Transaction_metier::executer($this->db, function () use (
                $pilote, $date_op, $annee_cotisation, $compte_banque,
                $compte_pilote, $compte_recette, $montant, $description,
                $num_cheque, $club_id, $username) {
                $annee_exercise = date('Y');

                log_message('debug', "Process cotisation - club_id: $club_id, username: $username, annee: $annee_exercise");
                log_message('debug', "Comptes: banque=$compte_banque, pilote=$compte_pilote, recette=$compte_recette");

                // 1. Créer l'écriture encaissement (512 → 411)
                $ecriture_encaissement = array(
                    'annee_exercise' => $annee_exercise,
                    'date_creation' => date('Y-m-d'),
                    'date_op' => $date_op,
                    'compte1' => $compte_banque,
                    'compte2' => $compte_pilote,
                    'montant' => $montant,
                    'description' => $description,
                    'type' => 0,
                    'num_cheque' => $num_cheque,
                    'saisie_par' => $username,
                    'gel' => 0,
                    'club' => $club_id,
                    'categorie' => 0
                );
                $this->load->model('ecritures_model');
                $ecriture_id_1 = $this->ecritures_model->create_ecriture($ecriture_encaissement);

                log_message('debug', "Ecriture encaissement créée: ID=$ecriture_id_1");

                if (!$ecriture_id_1) {
                    log_message('error', "COTISATION/LICENCE - operation=CREATION - operateur=$username - membre=$pilote - annee=$annee_cotisation - etat_final=ECHEC - motif=ecriture_encaissement");
                    throw new Exception('Erreur lors de la création de l\'écriture encaissement');
                }

                // 2. Créer l'écriture facturation (411 → 700)
                $ecriture_facturation = array(
                    'annee_exercise' => $annee_exercise,
                    'date_creation' => date('Y-m-d'),
                    'date_op' => $date_op,
                    'compte1' => $compte_pilote,
                    'compte2' => $compte_recette,
                    'montant' => $montant,
                    'description' => $description,
                    'type' => 0,
                    'num_cheque' => $num_cheque,
                    'saisie_par' => $username,
                    'gel' => 0,
                    'club' => $club_id,
                    'categorie' => 0
                );
                $ecriture_id_2 = $this->ecritures_model->create_ecriture($ecriture_facturation);

                log_message('debug', "Ecriture facturation créée: ID=$ecriture_id_2");

                if (!$ecriture_id_2) {
                    log_message('error', "COTISATION/LICENCE - operation=CREATION - operateur=$username - membre=$pilote - annee=$annee_cotisation - etat_final=ECHEC - motif=ecriture_facturation");
                    throw new Exception('Erreur lors de la création de l\'écriture facturation');
                }

                // 3. Créer la licence
                $licence_id = $this->licences_model->create_cotisation(
                    $pilote,
                    0, // Type 0 = cotisation simple
                    $annee_cotisation,
                    $date_op,
                    'Cotisation enregistrée via saisie simplifiée'
                );

                log_message('debug', "Licence créée: ID=$licence_id");

                if (!$licence_id) {
                    log_message('error', "COTISATION/LICENCE - operation=CREATION - operateur=$username - membre=$pilote - annee=$annee_cotisation - etat_final=ECHEC - motif=licence");
                    throw new Exception('Erreur lors de la création de la licence');
                }

                // 4. Gérer les pièces jointes (si présentes)
                // Les justificatifs sont attachés uniquement à l'écriture d'encaissement (512 → 411)
                if (isset($_FILES['attachment_files']) && !empty($_FILES['attachment_files']['name'][0])) {
                    $this->handle_file_uploads('ecritures', $ecriture_id_1);
                }

                return array($licence_id, $ecriture_id_1, $ecriture_id_2);
            });

            log_message('info', "COTISATION/LICENCE - operation=CREATION - operateur=$username - membre=$pilote - annee=$annee_cotisation - etat_final=ACTIF - licence_id={$ids[0]} - ecritures={$ids[1]},{$ids[2]}");
            return true;
        } catch (Exercice_clos $e) {
            return $e->getMessage();
        } catch (Exception $e) {
            // Rien n'a été enregistré
            log_message('error', "COTISATION/LICENCE - operation=CREATION - operateur=$username - membre=$pilote - annee=$annee_cotisation - etat_final=ECHEC - motif=exception:" . $e->getMessage());
            return false;
        }
    }

    /**
     * Méthode AJAX pour récupérer le compte 411 d'un pilote
     * Retourne les informations du compte au format JSON
     */
    public function ajax_get_compte_pilote() {
        // Vérifier que l'utilisateur est connecté
        if (!$this->dx_auth->is_logged_in()) {
            echo json_encode(['success' => false, 'message' => 'Non autorisé - veuillez vous connecter']);
            return;
        }

        $pilote_id = $this->input->post('pilote_id');
        
        log_message('debug', "ajax_get_compte_pilote appelé pour pilote_id: $pilote_id");
        
        if (empty($pilote_id)) {
            echo json_encode(['success' => false, 'message' => 'Pilote non spécifié']);
            return;
        }

        try {
            $this->load->model('comptes_model');
            $compte = $this->comptes_model->compte_pilote($pilote_id);
            
            if ($compte) {
                log_message('debug', "Compte trouvé pour pilote $pilote_id: " . $compte['id']);
                echo json_encode([
                    'success' => true,
                    'compte_id' => $compte['id'],
                    'compte_label' => $compte['nom']
                ]);
            } else {
                log_message('debug', "Aucun compte 411 trouvé pour pilote $pilote_id");
                echo json_encode([
                    'success' => false,
                    'message' => 'Aucun compte 411 trouvé pour ce pilote'
                ]);
            }
        } catch (Exception $e) {
            log_message('error', 'Erreur ajax_get_compte_pilote: ' . $e->getMessage());
            echo json_encode([
                'success' => false,
                'message' => 'Erreur lors de la récupération du compte'
            ]);
        }
    }

    /**
     * Gère l'upload des fichiers joints lors de la soumission du formulaire
     * Utilise la bibliothèque CodeIgniter Upload (comme dans attachments.php)
     *
     * @param string $referenced_table Table de référence (ex: 'ecritures')
     * @param int $referenced_id ID de l'enregistrement
     * @return bool True si succès, false sinon
     */
    private function handle_file_uploads($referenced_table, $referenced_id) {
        $year = date('Y');
        $club_id = $this->session->userdata('section');
        $this->load->model('sections_model');
        $section_name = $this->sections_model->image($club_id);

        if (empty($section_name)) {
            $section_name = 'Unknown';
        }
        $section_name = $this->sanitize_filename($section_name);

        // Créer le répertoire de destination (avec section pour cohérence)
        $upload_dir = gvv_upload_path('attachments/' . $year . '/' . $section_name . '/');

        $this->load->model('attachments_model');
        $files = $_FILES['attachment_files'];
        $file_count = count($files['name']);

        for ($i = 0; $i < $file_count; $i++) {
            if ($files['error'][$i] == UPLOAD_ERR_OK) {
                // Générer un nom de fichier unique
                $original_name = $files['name'][$i];
                $storage_file = rand(100000, 999999) . '_' . $this->sanitize_filename($original_name);

                // Configurer la bibliothèque Upload CI (comme dans attachments.php)
                $config = [
                    'upload_path' => $upload_dir,
                    'allowed_types' => $this->types_pieces_jointes(),
                    'ignore_mime' => true,
                    'max_size' => 20000, // 20MB en kilobytes
                    'file_name' => $storage_file,
                    'overwrite' => false
                ];

                // Initialiser/réinitialiser la bibliothèque upload avec la nouvelle config
                $this->load->library('upload', $config);
                $this->upload->initialize($config);

                // Simuler un upload depuis le tableau $_FILES multiple
                // On doit temporairement remplacer $_FILES pour que do_upload() fonctionne
                $temp_files = $_FILES;
                $_FILES['userfile'] = [
                    'name' => $files['name'][$i],
                    'type' => $files['type'][$i],
                    'tmp_name' => $files['tmp_name'][$i],
                    'error' => $files['error'][$i],
                    'size' => $files['size'][$i]
                ];

                if ($this->upload->do_upload('userfile')) {
                    // Upload réussi
                    $upload_data = $this->upload->data();
                    $file_path = gvv_file_ref('uploads', $upload_data['full_path']);

                    // Enregistrer dans la base de données (même structure que attachments)
                    $attachment_data = [
                        'referenced_table' => $referenced_table,
                        'referenced_id' => $referenced_id,
                        'user_id' => $this->dx_auth->get_username(),
                        'filename' => $original_name,
                        'description' => '', // Vide par défaut
                        'file' => $file_path,
                        'club' => $club_id
                    ];

                    $this->db->insert('attachments', $attachment_data);
                    log_message('debug', "Attachment created: $file_path for $referenced_table #$referenced_id");
                } else {
                    // Erreur d'upload
                    $error = $this->upload->display_errors('', '');
                    log_message('error', "Failed to upload file: $original_name - $error");

                    // Restaurer $_FILES et lancer l'exception
                    $_FILES = $temp_files;
                    throw new Exception("Erreur lors de l'upload du fichier $original_name: $error");
                }

                // Restaurer $_FILES
                $_FILES = $temp_files;

            } elseif ($files['error'][$i] != UPLOAD_ERR_NO_FILE) {
                // Erreur d'upload (sauf si aucun fichier sélectionné)
                log_message('error', "Upload error for file $i: " . $files['error'][$i]);
                throw new Exception("Erreur lors de l'upload du fichier: " . $files['name'][$i]);
            }
        }

        return true;
    }

    /**
     * journal
     *
     * @param $premier élément
     *            à afficher
     * @param $message à
     *            afficher
     */
    function page($premier = 0, $message = '', $selection = array()) {
        $delete_error = $this->input->get('delete_error', true);
        if ($delete_error) {
            $message = $delete_error;
        }

        $current_url = current_url();

        $this->push_return_url("grand journal");

        $this->data = $this->comptes_model->get_first();
        $this->data['id'] = "";

        $year = $this->session->userdata('year');
        $this->data['year_selector'] = $this->gvv_model->getYearSelector("date_op");
        $this->data['year'] = $year;

        // Prepend an empty option so Select2 shows its placeholder ("Filtre...") when
        // no account is selected, instead of auto-selecting the first account in the list.
        $this->data['compte_selector'] = array('' => '') + $this->comptes_model->selector_with_all([], "asc", true);

        $this->selection_filter();
        $this->data['select_result'] = $this->gvv_model->select_journal('', $this->session->userdata('per_page'), $premier);
        // warning_count
        $this->data['count'] = $this->gvv_model->count_account();

        $this->data['kid'] = 'id';
        $this->data['controller'] = $this->controller;
        $this->data['premier'] = $premier;
        $this->data['compte'] = '';
        $page_section = $this->gvv_model->section();
        $page_section_id = $page_section ? $page_section['id'] : NULL;
        $this->data['tresorier'] = $this->has_modification_rights($page_section_id);

        $has_modification_rights = $this->has_modification_rights($page_section_id) && $page_section;

        $this->data['has_modification_rights'] = $has_modification_rights;

        $this->data['section'] = $page_section;

        load_last_view('compta/journalView', $this->data);
    }

    /**
     * Vérifie qu'un des éléments du tableau match le pattern
     */
    function matching_row($row, $pattern) {
        foreach ($row as $elt) {
            if (preg_match('/' . $pattern . '/', $elt, $matches)) {
                return TRUE;
            }
        }
        return false;
    }

    /**
     * Génere les information demandées par le datatable Jquery
     *
     * Support du filtrage, du tri par colonne et de la pagination.
     * La pagination doit être faite après le filtrage(on pagine sur les
     * données filtrées). Le filtrage doit être fait après formattage des
     * données de façon à pour voir filtrer sur les champs tels qu'ils sont
     * affichés.
     */
    function ajax_page() {
        $year = $this->session->userdata('year');

        gvv_debug("ajax_page compta $year");
        gvv_debug("ajax_page url = " . curPageURL());

        $selection = $this->ecritures_model->filtrage();

        /*
         * Paging
         */
        $per_page = 1000000;
        $first = 0;
        if (isset($_GET['iDisplayStart']) && $_GET['iDisplayLength'] != '-1') {
            $first = max(0, (int) $_GET['iDisplayStart']);
            $per_page = max(0, (int) $_GET['iDisplayLength']);
            gvv_debug("ajax_page first = $first, per_page = $per_page ");
        }

        $order = "";
        /*
         * Ordering
         */
        $direction = "desc";
        if (isset($_GET['iSortCol_0'])) {
            for ($i = 0; $i < intval($_GET['iSortingCols']); $i++) {
                // foreach column $i
                if ($_GET['bSortable_' . intval($_GET['iSortCol_' . $i])] == "true") {
                    $direction = (strtolower((string) $_GET['sSortDir_' . $i]) === 'asc') ? 'asc' : 'desc';

                    if ($i == 1) {
                        $order .= "date_op $direction, ";
                    }
                }
            }

            $order = substr_replace($order, "", -2); // remove last comma
        }

        $order = $direction;
        gvv_debug("ajax order = $order");

        /*
         * Filtering
         */
        $search = "";
        if (isset($_GET['sSearch'])) {
            if ($_GET['sSearch'] != "") {
                $search = mysql_real_escape_string($_GET['sSearch']);

                // En cas de filtrage, il faut faire la pagination à la main
                $per_page = 1000000;
                $first = 0;
            }
        }
        gvv_debug("ajax search = $search");

        $result = $this->ecritures_model->select_journal('', $per_page, $first, $selection);
        // Save raw data before normalisation to access numeric ids and descriptions
        $raw_result = $result;
        // gvv_debug("ajax result 1 =" . var_export($result, true));

        $ajax_section = $this->gvv_model->section();
        $ajax_section_id = $ajax_section ? $ajax_section['id'] : NULL;
        $has_modification_rights = $this->has_modification_rights($ajax_section_id) && $ajax_section;

        $actions = [];
        if ($has_modification_rights) {
            $actions = array(
                'edit',
                'delete'
            );
        }

        $attrs = array(
            // 'controller' => $controller,
            'actions' => $actions,
            'mode' => ($has_modification_rights) ? "rw" : "ro"
        );

        $result = $this->gvvmetadata->normalise("vue_journal", $result, $attrs);
        gvv_debug("ajax result 2 =" . var_export($result, true));

        // warning_count
        // $iTotal = $this->ecritures_model->count();
        $iTotal = $this->gvv_model->count_account();
        gvv_debug("\$iTotal = $iTotal");

        if ($search != "") {
            // selection
            $not_filtered = $result;
            $result = array();
            $iFilteredTotal = 0;

            // reset la pagination qui a pu être écrasée à cause de la gestion manuelle
            if (isset($_GET['iDisplayStart']) && $_GET['iDisplayLength'] != '-1') {
                $first = max(0, (int) $_GET['iDisplayStart']);
                $per_page = max(0, (int) $_GET['iDisplayLength']);
            }

            foreach ($not_filtered as $row) {

                $match = true;
                if ($this->matching_row($row, $search)) {
                    $iFilteredTotal++;

                    // in the window ?
                    if (($iFilteredTotal >= $first) && ($iFilteredTotal < $first + $per_page)) {
                        $result[] = $row;
                    }
                }
            }
        } else {
            $iFilteredTotal = $iTotal;
        }

        /*
         * Output generation
         */
        $output = array(
            "sEcho" => intval($_GET['sEcho']),
            "iTotalRecords" => $iTotal,
            "iTotalDisplayRecords" => $iFilteredTotal,
            "aaData" => array()
        );

        /*
         * Array of database columns which should be read and sent back to DataTables. Use a space where
         * you want to insert a non-database field(for example a counter or static image)
         */
        $out_cols = array(
            'id',
            'date_op',
            'code1',
            'compte1',
            'code2',
            'compte2',
            'description',
            'num_cheque',
            'montant',
            'section',
            'gel'
        );



        /* Indexed column(used for fast and accurate table cardinality) */
        $sIndexColumn = "id";

        foreach ($result as $idx => $select_row) {
            $row = array();

            foreach ($actions as $action) {
                $url = $this->controller . "/$action";
                $elt_image = $select_row['image'];
                $confirm = ($action == 'delete');

                $image = $this->gvvmetadata->action($action, $url, $select_row[$sIndexColumn], $elt_image, $confirm);
                $row[] = $image;
            }

            for ($i = 0; $i < count($out_cols); $i++) {
                if (isset($out_cols[$i]) && $out_cols[$i] != ' ') {
                    // General output
                    $value = $select_row[$out_cols[$i]];
                    if ($value == null)
                        $value = "";
                    $row[] = $value;
                } else {
                    $row[] = "";
                }
            }

            // Paperclip icon for attachments
            $raw_row = isset($raw_result[$idx]) ? $raw_result[$idx] : array();
            $ecriture_id = isset($raw_row['id']) ? (int)$raw_row['id'] : 0;
            if ($ecriture_id) {
                $this->db->where('referenced_table', 'ecritures');
                $this->db->where('referenced_id', $ecriture_id);
                $attachment_count = $this->db->count_all_results('attachments');
                $icon_class = $attachment_count > 0 ? 'text-success fw-bold' : 'text-muted';
                $title = $attachment_count > 0 ? $attachment_count . ' justificatif(s)' : 'Aucun justificatif';
                $date_op = isset($raw_row['date_op']) ? $raw_row['date_op'] : '';
                $montant = isset($raw_row['montant']) ? $raw_row['montant'] : '';
                $desc = htmlspecialchars(isset($raw_row['description']) ? $raw_row['description'] : '');
                $releve_rows = $this->db->select('string_releve')->where('id_ecriture_gvv', $ecriture_id)->get('associations_ecriture')->result_array();
                $releve_strings = array_column($releve_rows, 'string_releve');
                $reconciled_badge = !empty($releve_strings)
                    ? '<span class="reconciled-badge" '
                      . 'data-releve="' . htmlspecialchars(implode("\n", $releve_strings), ENT_QUOTES) . '" '
                      . 'title="Rapproché — cliquer pour voir le relevé" '
                      . 'style="display:inline-block;width:15px;height:15px;border-radius:50%;background-color:#198754;vertical-align:middle;margin-left:3px;cursor:pointer;"></span>'
                    : '';
                $row[] = '<i class="fas fa-paperclip ' . $icon_class . ' attachment-icon" '
                    . 'data-ecriture-id="' . $ecriture_id . '" '
                    . 'data-attachment-count="' . $attachment_count . '" '
                    . 'data-date="' . $date_op . '" '
                    . 'data-description="' . $desc . '" '
                    . 'data-montant="' . htmlspecialchars($montant) . '" '
                    . 'title="' . $title . '" '
                    . 'style="cursor: pointer; font-size: 1.1em;"></i>'
                    . $reconciled_badge;
            } else {
                $row[] = '';
            }

            $output['aaData'][] = $row;
        }

        $json = json_encode($output);
        gvv_debug("json = $json");
        echo $json;
    }

    /**
     * Export du journal soue Excel ou Pdf
     */
    function export_journal() {
        if ($_POST['button'] == 'Pdf') {
            $mode = 'pdf';
        } else if ($_POST['button'] == 'CSV') {
            $mode = 'csv';
        } else if ($_POST['button'] == 'Xlsx') {
            $mode = 'xlsx';
        } else if ($_POST['button'] == $this->lang->line("gvv_compta_button_freeze")) {
            $mode = 'gel';
        } else {
            $mode = "";
        }

        $year = $this->session->userdata('year');
        $title = $this->lang->line('gvv_comptes_title_journal');
        $section = $this->gvv_model->section();
        if ($section) {
            $title .= " - section - " . $section['nom'];
        }
        $title .= " $year";

        $this->selection_filter();
        $selection = $this->gvv_model->select_journal('');
        if ($mode == 'csv') {
            $this->gvvmetadata->csv("vue_journal", array('title' => $title));
        } else if ($mode == 'xlsx') {
            // Liste simple : mécanisme générique de la phase 0 (mêmes colonnes
            // que le CSV, montants typés par array_field() en mode xlsx).
            $this->gvvmetadata->xlsx_table("vue_journal", $selection, array('title' => $title));
        } else if ($mode == 'gel') {
            foreach ($selection as $row) {
                if (!$row['gel']) {
                    // echo "id=" . $row['id'] . ", gel=" . $row['gel'] . br();
                    $this->gvv_model->switch_line($row['id'], 1);
                }
            }
            $this->pop_return_url();
        } else {
            $this->load->library('Pdf');
            $pdf = new Pdf();
            $pdf->set_title($title);
            $pdf->AddPage('L');

            $attrs = array(
                'fields' => array(
                    'id',
                    'date_op',
                    'code1',
                    'compte1',
                    'code2',
                    'compte2',
                    'description',
                    'num_cheque',
                    'montant'
                ),
                'width' => array(
                    10,   // id
                    17,   // date_op
                    12,   // code1
                    38,   // compte1 (reduced from 40)
                    12,   // code2
                    38,   // compte2 (reduced from 40)
                    75,   // description (reduced from 80)
                    35,   // num_cheque (reduced from 40)
                    24    // montant (increased from 16 to fit "99 999,99 €")
                ),
                'mode' => "pdf"
            );
            $this->gvvmetadata->pdf("vue_journal", $pdf, $attrs);
            $pdf->Output('I', pdf_filename($title));
        }
    }

    /** Critères du filtre des écritures, voir filtre_trier() */
    private $criteres = array(
        'filter_date' => 'date',
        'date_end' => 'date',
        'montant_min' => 'nombre',
        'montant_max' => 'nombre',
        'filter_checked' => array('1', '2'),
        'filter_debit' => array('1', '2'),
        'query' => array('1', '2', '3', '4')
    );

    /**
     * Transmet à la vue les critères du filtre. Le journal et le relevé d'un
     * compte ont le même, mais le type d'écritures n'agit que sur le premier
     * et le sens que sur le second.
     *
     * @param bool $releve TRUE pour le relevé d'un compte
     */
    private function selection_filter($releve = FALSE) {
        $this->data['filtre_sans_effet'] =
            array($releve ? 'query' : 'filter_debit');
        $this->data['filter_active'] =
            filtre_actif('compta', $this->data['filtre_sans_effet']);
        $this->data = array_merge($this->data,
            filtre_lire('compta', $this->criteres));
    }

    /**
     * Le membre connecté peut-il consulter le relevé de ce compte ?
     * Règle unique pour la page du relevé (select_data) et le chargement de ses
     * lignes (datatable_journal_compte) : propriétaire, compte du pilote,
     * bureau, trésorier de la section du compte, trésorier d'une autre section
     * si l'option tresorers_can_access_others_sections est active, CA.
     *
     * @param int   $compte        Identifiant du compte
     * @param array $account_data  Ligne du compte (comptes)
     * @return bool
     */
    private function _can_view_account_journal($compte, $account_data) {
        $mlogin = $this->dx_auth->get_username();
        if ($this->comptes_model->user($compte) == $mlogin) {
            return TRUE;
        }
        if ($this->user_has_role('bureau')) {
            return TRUE;
        }
        $info_pilote = $this->membres_model->get_by_id('mlogin', $mlogin);
        if (isset($info_pilote['compte']) && $compte == $info_pilote['compte']) {
            return TRUE;
        }
        // Trésorier de la section du compte (même règle que journal_compte())
        if (isset($account_data['club']) && $this->has_modification_rights((int) $account_data['club'])) {
            return TRUE;
        }
        // Trésorier d'une autre section, lecture seule, si l'option est active
        if ($this->config->item('tresorers_can_access_others_sections') && $this->has_modification_rights(NULL)) {
            return TRUE;
        }
        // Membres du CA (toutes sections), lecture seule
        return $this->allow_roles(['ca'], NULL);
    }

    /**
     * Fetch data for account extract for display, PDF or export
     *
     * Enter description here ...
     *
     * @param unknown_type $data
     *            of the account from DB
     * @param unknown_type $compte
     * @param unknown_type $premier
     * @param unknown_type $message
     * @param unknown_type $per_page
     */
    private function select_data($account_data, $compte = '', $premier = 0, $message = '', $per_page = 0, $section = null) {
        if (!$per_page)
            $per_page = $this->session->userdata('per_page');

        // Determine which section to use for queries FIRST.
        // Authorization and section-scoped queries must be based on the account's own
        // section, not the session's current section (same rule as journal_compte(),
        // and as datatable_journal_compte() which always uses $data['club']).
        $query_section_id = null;
        if ($section && isset($section['id'])) {
            $query_section_id = $section['id'];
        } else if (isset($account_data['club'])) {
            $query_section_id = (int) $account_data['club'];
        } else if ($this->sections_model->section()) {
            $query_section_id = $this->sections_model->section_id();
        }

        // The following line has to be first
        $this->data = $account_data;
        
        // Build compte_selector with correct section filter
        // When explicit section provided, filter by that section; otherwise use session section
        $where_clause = [];
        if ($query_section_id) {
            $where_clause['club'] = $query_section_id;
        }
        $this->data['compte_selector'] = $this->comptes_model->selector_with_all($where_clause, false);

        $year = $this->session->userdata('year');
        $this->data['year_selector'] = $this->gvv_model->getYearSelector("date_op");
        $this->data['year'] = $year;

        $this->selection_filter(TRUE);

        // par défaut on utilise le début et la fin de l'année
        $date_deb = "01/01/$year";
        if ($year < date("Y")) {
            $date_fin = "31/12/$year";
        } else {
            $date_fin = date("d/m/Y");
        }
        if ($this->data['filter_active']) {
            // sauf en cas de selection explicit
            if ($this->data['filter_date']) {
                $date_deb = date_db2ht($this->data['filter_date']);
            }
            if ($this->data['date_end']) {
                $date_fin = date_db2ht($this->data['date_end']);
            }
        }

        $solde_previous_year = $this->ecritures_model->solde_compte($compte, $date_deb, "<", false, $query_section_id);

        $solde_deb = $this->ecritures_model->solde_compte($compte, $date_deb, $operation = "<", false, $query_section_id);
        $solde_fin = $this->ecritures_model->solde_compte($compte, $date_fin, $operation = "<=", false, $query_section_id);
        $this->data['date_deb'] = $date_deb;
        $this->data['date_fin'] = $date_fin;
        $this->data['solde_avant'] = $solde_deb;
        $this->data['solde_fin'] = $solde_fin;

        // echo "debut $date_deb, solde=$solde_deb fin=$date_fin, solde=$solde_fin" . br();
        // warning_count
        $this->data['count'] = $this->gvv_model->count_account($compte, $query_section_id);
        if ($this->data['count'] > 400) {
            $this->data['select_result'] = $this->gvv_model->select_journal($compte, $per_page, $premier, [], $query_section_id);
        } else {
            $this->data['select_result'] = $this->gvv_model->select_journal($compte, 1000000, 0, [], $query_section_id);
        }
        if (!$this->_can_view_account_journal($compte, $account_data)) {
            $this->_deny_access();
        }

        $this->data['kid'] = 'id';
        $this->data['controller'] = $this->controller;
        $this->data['nom'] = $this->comptes_model->image($compte);
        $this->data['premier'] = $premier;
        $this->data['compte'] = $compte;
        $this->data['navigation_allowed'] = $this->user_has_role('bureau');
        $this->data['tresorier'] = $this->has_modification_rights($query_section_id);

        // fields for purchase
        $this->data['date'] = date("d/m/Y", time());
        $this->data['produit_selector'] = $this->produits_model->selector();
        $this->data['quantite'] = 1;
        $this->data['produit'] = '';
        $this->data['description'] = '';
        $this->data['action'] = CREATION;

        // si c'est un compte pilote, ajoute les champs pour la facture
        $codec = $this->data['codec'];
        if ($codec == 411) {
            $pilote = $this->comptes_model->user($compte);
            // echo "pilote=$pilote<br>";
            $this->data['pilote_name'] = $this->membres_model->image($pilote);
            $this->data['pilote_info'] = $this->membres_model->get_by_id('mlogin', $pilote);
        } else if ($codec >= 600 && $codec < 800) {
            // recette ou dépense, ce sont des comptes remis à 0 en fin d'exercice
            // donc on ajuste pour ne prendre que l'exercice en compte
            $this->data['solde_avant'] -= $solde_previous_year;
            $this->data['solde_fin'] -= $solde_previous_year;
        }
        $this->data['has_modification_rights'] = $this->has_modification_rights($query_section_id);
    }

    /**
     * Display account extract
     */
    private function journal_data($data, $compte = '', $premier = 0, $message = '', $section = null) {
        $this->select_data($data, $compte, $premier, $message, 0, $section);
        $selected_section = $section ? $section : $this->gvv_model->section();
        $this->data['section'] = $selected_section;
        // Add section name for display in the form
        $this->data['section_name'] = $selected_section ? $selected_section['nom'] : '';
        // Bar payment link visibility (UC5)
        $this->data['has_bar'] = $selected_section && !empty($selected_section['has_bar']) && !empty($selected_section['bar_account_id']);

        $this->lang->load('paiements_en_ligne');
        load_last_view('compta/journalCompteView', $this->data);
    }

    /**
     * journal
     */
    function journal_compte($compte = '', $premier = 0, $message = '', $section = null) {
        $current_url = current_url();

        /*
         * Patch. Je ne sais pas pourquoi mais journal_compte est rappelé
         * avec un current_url incohérent. Ce patch évite juste de ré-enregistrer une URL de
         * retour fausse.
         */
        if (!preg_match("/favicon/", $current_url) && !preg_match("/filterValidation/", $current_url) && !preg_match("/switch_line/", $current_url)) {
            $this->push_return_url("journal compte");
        }

        $data = $this->comptes_model->get_by_id('id', $compte);

        // if no account is found
        if (count($data) == 0) {
            $this->session->set_flashdata('error', $this->lang->line('gvv_comptes_error_account_not_found'));
            redirect("comptes/balance");
        }

        // Tresoriers can view any section's account journal (cross-section read access).
        // Regular users can only view their own account.
        $section_context = $section ? $section : $this->gvv_model->section();
        // Authorization must be based on the account section, not the session section.
        $modification_section_id = isset($data['club']) ? (int) $data['club'] : null;
        if (!$this->has_modification_rights($modification_section_id)) {
            // Cross-section tresorier: has modification_level role in some other section — read-only allowed
            // when the feature flag is active.
            $cross_section_ok = $this->config->item('tresorers_can_access_others_sections')
                && $this->has_modification_rights(NULL);
            // CA and bureau members can view any account journal (read-only).
            $is_global_ca = $this->allow_roles(['ca'], NULL);
            $is_bureau = $this->user_has_role('bureau');
            if ($cross_section_ok || $is_global_ca || $is_bureau) {
                // read-only access granted, no deny
            } else {
                $owner = $this->comptes_model->user($compte);
                $mlogin = $this->dx_auth->get_username();
                if ($owner != $mlogin) {
                    $this->_deny_access();
                    return;
                }
            }
        }

        // If a section is explicitly provided, validate that the account belongs to it
        if ($section && isset($section['id']) && isset($data['club'])) {
            if ($section['id'] != $data['club']) {
                // Account does not belong to the requested section - this is an error
                $this->session->set_flashdata('error', $this->lang->line('gvv_comptes_error_account_not_found'));
                redirect("comptes/balance");
            }
        }
        
        // Check section mismatch for session-based section (existing logic)
        $section_mismatch = $section_context && ($section_context['id'] != $data['club']);
        if ($section_mismatch && !$section) {
            // Only apply owner check if no explicit section was provided (session-based access)
            $owner = $this->comptes_model->user($compte);
            $mlogin = $this->dx_auth->get_username();
            $has_board_rights = $this->user_has_role('bureau');
            if (($owner != $mlogin) && !$has_board_rights) {
                $this->session->set_flashdata('error', $this->lang->line('gvv_comptes_error_account_not_found'));
                redirect("comptes/balance");
            }
        }

        $this->journal_data($data, $compte, $premier, $message, $section_context);
    }

    /**
     * AJAX endpoint for DataTables server-side processing (older format)
     */
    function datatable_journal_compte($compte = '', $section_id = null) {
        // Clear any previous output buffer to prevent contamination
        if (ob_get_level()) {
            ob_clean();
        }
        
        // Set JSON content type early
        $this->output->set_content_type('application/json');
        
        // Check authentication
        if (!$this->dx_auth->is_logged_in()) {
            $this->output->set_output(json_encode(['error' => 'Not authenticated']));
            return;
        }

        $data = $this->comptes_model->get_by_id('id', $compte);

        // Check account exists and user has access
        if (count($data) == 0) {
            $this->output->set_output(json_encode(['error' => 'Account not found: ' . $compte]));
            return;
        }
        
        if ($this->gvv_model->section() && ($this->gvv_model->section_id() != $data['club'])) {
            $account_owner = isset($data['pilote']) ? $data['pilote'] : $this->comptes_model->user($compte);
            $mlogin = $this->dx_auth->get_username();
            $has_board_rights = $this->user_has_role('bureau');
            if (($account_owner != $mlogin) && !$has_board_rights) {
                $this->output->set_output(json_encode(['error' => 'Access denied to account: ' . $compte]));
                return;
            }
        }

        // Same rule as the page itself (select_data()): the rows load only if the page may show them
        if (!$this->_can_view_account_journal($compte, $data)) {
            $mlogin = $this->dx_auth->get_username();
            log_message('error', "Unauthorized access attempt to datatable_journal_compte by user=$mlogin for compte=$compte");
            $this->output->set_output(json_encode(['error' => 'Access denied']));
            return;
        }

        try {
            // Get DataTables parameters in older format (GET params)
            $sEcho = isset($_GET['sEcho']) ? intval($_GET['sEcho']) : 1;
            $iDisplayStart = isset($_GET['iDisplayStart']) ? intval($_GET['iDisplayStart']) : 0;
            $iDisplayLength = isset($_GET['iDisplayLength']) ? intval($_GET['iDisplayLength']) : 100;

            // Handle search parameter - clean it properly
            $sSearch = isset($_GET['sSearch']) ? trim($_GET['sSearch']) : '';

            // When all=1, return all records for client-side processing (search/filter done by DataTables in browser)
            if (isset($_GET['all']) && $_GET['all'] == '1') {
                $iDisplayStart  = 0;
                $iDisplayLength = 0;  // 0 = no LIMIT in get_datatable_data
                $sSearch        = '';
            }

            // Build SQL query with filters
            $this->load->model('ecritures_model');
            
            // Get total count without search filter
            $total_count = $this->gvv_model->count_account($compte, $section_id);
            
            // Get filtered data using our method
            $result = $this->ecritures_model->get_datatable_data([
                'compte' => $compte,
                'start' => $iDisplayStart,
                'length' => $iDisplayLength,
                'search' => $sSearch,
                'order_column' => 'date_op', // Default for now
                'order_direction' => 'ASC',  // Chronological order (oldest first) for correct balance display
                'section_id' => $section_id   // Filter by explicit section if provided
            ]);

            $filtered_count = $result['filtered_count'];
            $ecritures = $result['data'];
            
            // Add debugging
            log_message('debug', "DataTables: Model returned filtered_count=$filtered_count, data rows=" . count($ecritures));
            if (count($ecritures) > 0) {
                log_message('debug', "DataTables: First row keys: " . implode(', ', array_keys($ecritures[0])));
            }

            // Check permissions for actions.
            // Resolve the same section context the view used to render the header
            // (explicit $section_id from the page's own AJAX URL when given, session
            // section otherwise), so the "Actions" column presence here matches what
            // the header/aoColumns declared — otherwise DataTables errors on missing
            // row data ("Requested unknown parameter '11'...").
            $section = $section_id ? $this->sections_model->get_by_id('id', $section_id) : $this->gvv_model->section();
            $journal_section_id = isset($data['club']) ? (int) $data['club'] : NULL;
            $has_modification_rights = $this->has_modification_rights($journal_section_id);

            // Écritures closes et pas encore annulées : proposer l'inverse
            $gel = $this->clotures_model->section_freeze_date($journal_section_id);
            $inverses = $this->gvv_model->annulees(array_column($ecritures, 'id'));

            // Format data for older DataTables format
            $aaData = [];
            foreach ($ecritures as $ecriture) {
                $row = [];
                
                // Actions column first
                if ($has_modification_rights && $section) {
                    $actions = '';
                    $is_frozen = isset($ecriture['gel']) && $ecriture['gel'] == '1';

                    // Edit/View button - shows eye icon when frozen (view mode), edit icon otherwise
                    if ($is_frozen) {
                        // View button (eye icon) - active even when frozen, same blue color as edit
                        $actions .= '<a href="' . site_url("compta/edit/{$ecriture['id']}") . '" class="btn btn-sm btn-primary edit-entry-btn view-mode" title="Visualiser" data-ecriture-id="' . $ecriture['id'] . '" data-frozen="1"><i class="fas fa-eye"></i></a> ';
                    } else {
                        // Edit button (edit icon) - normal mode
                        $actions .= '<a href="' . site_url("compta/edit/{$ecriture['id']}") . '" class="btn btn-sm btn-primary edit-entry-btn" title="Modifier" data-ecriture-id="' . $ecriture['id'] . '" data-frozen="0"><i class="fas fa-edit"></i></a> ';
                    }

                    // Delete button - disabled if frozen
                    $disabled_class = $is_frozen ? ' disabled' : '';
                    $disabled_attr = $is_frozen ? ' disabled tabindex="-1" aria-disabled="true"' : '';
                    $delete_onclick = $is_frozen ? '' : ' onclick="return confirm(\'Êtes-vous sûr de vouloir supprimer cette écriture ?\')"';
                    $actions .= '<a href="' . site_url("compta/delete/{$ecriture['id']}") . '" data-gvv-post="1" class="btn btn-sm btn-danger delete-entry-btn' . $disabled_class . '" title="' . ($is_frozen ? 'Écriture gelée' : 'Supprimer') . '"' . $disabled_attr . $delete_onclick . ' data-ecriture-id="' . $ecriture['id'] . '"><i class="fas fa-trash"></i></a>';

                    if ($journal_section_id && !isset($inverses[$ecriture['id']])
                            && !Ecritures_model::est_de_cloture($ecriture)
                            && Clotures_model::date_is_closed($ecriture['date_op'], $gel)) {
                        $actions .= ' <a href="' . site_url("compta/annuler/{$ecriture['id']}") . '" class="btn btn-sm btn-warning annuler-entry-btn" title="' . texte_html($this->lang->line('gvv_compta_inverse_titre')) . '"><i class="fas fa-undo"></i></a>';
                    }

                    $row[] = $actions;
                }
                
                // Add basic data validation and fallbacks
                $row[] = date_db2ht($ecriture['date_op']); 
                
                // Make "Autre compte" a clickable link to the other account's journal (for users with modification rights only)
                $autre_compte_nom = isset($ecriture['autre_nom_compte']) ? $ecriture['autre_nom_compte'] : '';
                $autre_compte_id = isset($ecriture['autre_compte']) ? $ecriture['autre_compte'] : '';
                if ($has_modification_rights && !empty($autre_compte_id) && !empty($autre_compte_nom)) {
                    $row[] = '<a href="' . site_url("compta/journal_compte/$autre_compte_id") . '">' . htmlspecialchars($autre_compte_nom) . '</a>';
                } else {
                    $row[] = htmlspecialchars($autre_compte_nom);
                }
                
                // Description
                $description = isset($ecriture['description']) ? $ecriture['description'] : '';
                $ecriture_id = $ecriture['id'];
                $row[] = htmlspecialchars($description);
                $num_cheque = isset($ecriture['num_cheque']) ? $ecriture['num_cheque'] : '';
                if (strpos($num_cheque, 'HelloAsso:') === 0) {
                    $ref = htmlspecialchars(substr($num_cheque, strlen('HelloAsso:')));
                    $num_cheque = '<span class="badge bg-info me-1">HelloAsso</span>' . $ref;
                }
                $row[] = $num_cheque;
                $row[] = isset($ecriture['prix']) ? euros($ecriture['prix']) : '';
                $row[] = isset($ecriture['quantite']) ? $ecriture['quantite'] : '';
                $row[] = isset($ecriture['debit']) ? euros($ecriture['debit']) : '';
                $row[] = isset($ecriture['credit']) ? euros($ecriture['credit']) : '';
                $row[] = isset($ecriture['solde']) ? euros($ecriture['solde']) : '';
                
                // Gel column as checkbox with AJAX functionality
                $gel_checked = ($ecriture['gel'] == '1') ? 'checked="checked"' : '';
                $gel_disabled = $has_modification_rights ? '' : ' disabled="disabled"';
                $gel_checkbox = '<input type="checkbox" class="gel-checkbox" data-ecriture-id="' . $ecriture['id'] . '" ' . $gel_checked . $gel_disabled . ' />';
                $row[] = $gel_checkbox;

                // Paperclip column for attachments
                $this->db->where('referenced_table', 'ecritures');
                $this->db->where('referenced_id', $ecriture_id);
                $attachment_count = $this->db->count_all_results('attachments');
                $icon_class = $attachment_count > 0 ? 'text-success fw-bold' : 'text-muted';
                $attach_title = $attachment_count > 0 ? $attachment_count . ' justificatif(s)' : 'Aucun justificatif';
                $date_op = isset($ecriture['date_op']) ? $ecriture['date_op'] : '';
                $debit = isset($ecriture['debit']) ? $ecriture['debit'] : '';
                $credit = isset($ecriture['credit']) ? $ecriture['credit'] : '';
                $releve_rows = $this->db->select('string_releve')->where('id_ecriture_gvv', $ecriture_id)->get('associations_ecriture')->result_array();
                $releve_strings = array_column($releve_rows, 'string_releve');
                $reconciled_badge = !empty($releve_strings)
                    ? '<span class="reconciled-badge" '
                      . 'data-releve="' . htmlspecialchars(implode("\n", $releve_strings), ENT_QUOTES) . '" '
                      . 'title="Rapproché — cliquer pour voir le relevé" '
                      . 'style="display:inline-block;width:15px;height:15px;border-radius:50%;background-color:#198754;vertical-align:middle;margin-left:3px;cursor:pointer;"></span>'
                    : '';
                $row[] = '<i class="fas fa-paperclip ' . $icon_class . ' attachment-icon" '
                    . 'data-ecriture-id="' . $ecriture_id . '" '
                    . 'data-attachment-count="' . $attachment_count . '" '
                    . 'data-date="' . $date_op . '" '
                    . 'data-description="' . htmlspecialchars($description) . '" '
                    . 'data-debit="' . $debit . '" '
                    . 'data-credit="' . $credit . '" '
                    . 'title="' . $attach_title . '" '
                    . 'style="cursor: pointer; font-size: 1.1em;"></i>'
                    . $reconciled_badge;

                $aaData[] = $row;
            }

            // Log some debug info
            log_message('debug', "DataTables: Found " . count($ecritures) . " rows, formatted " . count($aaData) . " rows");

            // Use older DataTables response format
            $output = [
                'sEcho' => $sEcho,
                'iTotalRecords' => intval($total_count),
                'iTotalDisplayRecords' => intval($filtered_count),
                'aaData' => $aaData
            ];

            // Ensure clean JSON output
            $json = json_encode($output);
            if ($json === false) {
                throw new Exception('JSON encoding failed: ' . json_last_error_msg());
            }
            
            $this->output->set_output($json);
            
        } catch (Exception $e) {
            log_message('error', 'DataTables AJAX error: ' . $e->getMessage());
            // Return valid JSON even for errors
            $error_output = [
                'sEcho' => isset($sEcho) ? $sEcho : 1,
                'iTotalRecords' => 0,
                'iTotalDisplayRecords' => 0,
                'aaData' => [],
                'error' => $e->getMessage()
            ];
            $this->output->set_output(json_encode($error_output));
        }
    }

    /**
     * Message de refus si l'utilisateur ne peut ni geler ni dégeler cette
     * écriture, sinon NULL. Comme edit() : le trésorier n'agit que dans la
     * section de l'écriture.
     */
    private function _refus_gel($id) {
        if (!$this->has_modification_rights()) {
            return $this->lang->line('gvv_compta_gel_not_allowed');
        }
        $ecriture = is_numeric($id)
            ? $this->gvv_model->get_by_id('id', (int) $id) : NULL;
        if (!$ecriture) {
            return $this->lang->line('gvv_compta_entry_not_found');
        }
        if (!$this->has_modification_rights((int) $ecriture['club'])) {
            return $this->lang->line('gvv_compta_other_section_cannot_modify');
        }
        return NULL;
    }

    /**
     * AJAX endpoint to toggle gel (freeze) status of an ecriture
     */
    function toggle_gel() {
        // Set JSON content type
        $this->output->set_content_type('application/json');
        
        // Check authentication
        if (!$this->dx_auth->is_logged_in()) {
            $this->output->set_output(json_encode(['success' => false, 'message' => 'Not authenticated']));
            return;
        }
        
        // Get POST parameters
        $id = $this->input->post('id');
        $gel = $this->input->post('gel');
        
        $refus = $this->_refus_gel($id);
        if ($refus) {
            $this->output->set_output(json_encode(['success' => false, 'message' => $refus]));
            return;
        }
        
        try {
            // Load the ecritures model
            $this->load->model('ecritures_model');

            // Update the gel status
            $this->ecritures_model->switch_line((int) $id, intval($gel));
            
            $this->output->set_output(json_encode(['success' => true, 'message' => 'Status updated']));
            
        } catch (Exception $e) {
            log_message('error', 'Toggle gel error: ' . $e->getMessage());
            $this->output->set_output(json_encode(['success' => false, 'message' => 'Database error']));
        }
    }

    /**
     * Debug endpoint to test datatable data retrieval
     */
    function debug_datatable($compte = '775') {
        // Log that we reached this method
        log_message('debug', 'DEBUG_DATATABLE: Method called with compte: ' . $compte);
        
        // Set JSON content type
        $this->output->set_content_type('application/json');
        
        // Skip authentication for debugging
        // if (!$this->dx_auth->is_logged_in()) {
        //     $this->output->set_output(json_encode(['error' => 'Not authenticated']));
        //     return;
        // }
        
        try {
            log_message('debug', 'DEBUG_DATATABLE: Loading ecritures_model');
            $this->load->model('ecritures_model');
            
            // Test if the method exists
            if (!method_exists($this->ecritures_model, 'get_datatable_data')) {
                log_message('debug', 'DEBUG_DATATABLE: Method does not exist');
                $this->output->set_output(json_encode(['error' => 'Method get_datatable_data does not exist']));
                return;
            }
            
            log_message('debug', 'DEBUG_DATATABLE: Calling get_datatable_data');
            
            // Test simple parameters
            $result = $this->ecritures_model->get_datatable_data([
                'compte' => $compte,
                'start' => 0,
                'length' => 5,
                'search' => '',
                'order_column' => 'date_op',
                'order_direction' => 'DESC'
            ]);
            
            log_message('debug', 'DEBUG_DATATABLE: Method completed successfully');
            
            $response = [
                'debug' => true,
                'compte' => $compte,
                'result_structure' => array_keys($result),
                'data_count' => count($result['data']),
                'filtered_count' => $result['filtered_count'],
                'first_row' => isset($result['data'][0]) ? $result['data'][0] : null,
                'sql_last_query' => $this->db->last_query()
            ];
            
            $this->output->set_output(json_encode($response, JSON_PRETTY_PRINT));
            
        } catch (Exception $e) {
            log_message('error', 'DEBUG_DATATABLE: Exception: ' . $e->getMessage());
            $this->output->set_output(json_encode(['error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]));
        }
    }

    /**
     *
     * Visualisation d'un compte alias pour journal
     *
     * @param unknown_type $compte
     */
    function view($compte) {
        $this->journal_compte($compte);
    }

    /**
     * journal d'un compte pilote
     *
     * @param
     *            $pilote
     */
    function compte_pilote($pilote, $section = null) {
        if ($this->comptes_model->has_compte($pilote, $section)) {
            $compte = $this->comptes_model->compte_pilote_id($pilote, $section);
            $data = $this->comptes_model->get_by_id('id', $compte);
            $this->journal_data($data, $compte, 0, '', $section);
        } else {
            $data = array();
            $data['title'] = $this->lang->line("gvv_comptes_title_error");
            $data['text'] = $this->lang->line("gvv_comptes_error_no_account") . " $pilote.";
            load_last_view('message', $data);
        }
    }

    /**
     * journal
     */
    function mon_compte($section_id = null) {
        $this->push_return_url("mon compte");

        $mlogin = $this->dx_auth->get_username();

        $target_section = null;
        if ($section_id !== null) {
            $target_section = $this->sections_model->get_by_id('id', $section_id);
            if (!$target_section) {
                gvv_error("mon_compte: section $section_id not found");
                $this->session->set_flashdata('error', $this->lang->line('gvv_comptes_error_account_not_found'));
                redirect('welcome');
                return;
            }
            gvv_debug("mon_compte: target_section=" . $target_section['nom'] . " (id=$section_id)");

            if (!$this->comptes_model->has_compte_in_section($mlogin, $section_id)) {
                gvv_info("mon_compte: no account for $mlogin in section " . $target_section['nom']);
                $this->session->set_flashdata('error', $this->lang->line('gvv_comptes_error_account_not_found'));
                redirect('welcome');
                return;
            }
        } else {
            gvv_debug("mon_compte: no explicit section_id, using session section");
        }

        $compte_record = $this->comptes_model->compte_pilote($mlogin, $target_section);
        gvv_debug("mon_compte: compte_pilote returned: " . var_export($compte_record, true));
        
        if ($compte_record && isset($compte_record['id'])) {
            gvv_debug("mon_compte: calling journal_compte with id=" . $compte_record['id'] . ", section=" . ($target_section ? $target_section['nom'] : 'null'));
            $this->journal_compte($compte_record['id'], 0, '', $target_section);
            return;
        }

        gvv_debug("mon_compte: compte_pilote returned null, trying fallback with info_pilote");
        $info_pilote = $this->membres_model->get_by_id('mlogin', $mlogin);
        if (isset($info_pilote['compte']) && ($info_pilote['compte'] !== "0")) {
            gvv_debug("mon_compte: using info_pilote['compte']=" . $info_pilote['compte']);
            $this->journal_compte($info_pilote['compte'], 0, '', $target_section);
        } else {
            gvv_debug("mon_compte: calling compte_pilote fallback");
            $this->compte_pilote($mlogin, $target_section);
        }
    }

    /**
     * Bascule la section active sur une section où le membre est actif (rôle
     * 'user') et a un compte, puis ouvre la page demandée dans cette section :
     * son relevé de compte, ou le paiement en ligne (approvisionnement, bar),
     * qui ne travaillent que sur la section active. Appelé par les cartes de
     * l'espace personnel.
     *
     * @param int    $section_id  Section du compte
     * @param string $destination compte | approvisionner | bar
     */
    function aller_section($section_id = 0, $destination = 'compte') {
        $destinations = array(
            'compte'         => 'compta/mon_compte',
            'approvisionner' => 'paiements_en_ligne/demande',
            'bar'            => 'paiements_en_ligne/bar_debit_solde',
            'cotisation'     => 'paiements_en_ligne/cotisation',
        );
        $section_id = (int) $section_id;
        $mlogin = $this->dx_auth->get_username();

        // Le rôle 'user' dans la section est exigé pour y être en session
        // (MY_Controller::_check_login_permission déconnecte sinon).
        $has_user_role = in_array($section_id,
            $this->gvv_authorization->sections_with_user_role($this->dx_auth->get_user_id()), TRUE);

        if (!isset($destinations[$destination]) || $section_id <= 0 || !$has_user_role
            || !$this->comptes_model->has_compte_in_section($mlogin, $section_id)) {
            gvv_info("aller_section: $mlogin refusé vers la section $section_id ($destination)");
            $this->session->set_flashdata('error', $this->lang->line('gvv_comptes_error_account_not_found'));
            redirect('welcome');
            return;
        }

        $this->session->set_userdata('section', $section_id);
        redirect($destinations[$destination]);
    }

    /**
     * Enregistre ou efface les critères du filtre. Un critère propre à l'autre
     * page (voir selection_filter) est transmis par un champ caché.
     */
    private function _filterValidation() {
        filtre_saisir('compta', $this->criteres);
        filtre_ordonner_periode('compta', 'filter_date', 'date_end');
    }

    /**
     * Validation du filtre du relevé d'un compte
     *
     * @param int $compte
     * @param int $section_id section dont le relevé est affiché
     */
    public function filterValidation($compte, $section_id = null) {
        $this->_filterValidation();

        // Le titulaire peut consulter son compte d'une autre section que la
        // section active : il revient à la page de cette section
        $data = $this->comptes_model->get_by_id('id', $compte);
        if ($section_id && isset($data['codec']) && $data['codec'] == 411
                && $data['club'] == $section_id
                && $data['pilote'] == $this->dx_auth->get_username()) {
            redirect('compta/mon_compte/' . (int) $section_id);
        }
        redirect('compta/journal_compte/' . (int) $compte);
    }

    /**
     * Validation du filtre du grand journal
     */
    public function JournalFilterValidation() {
        $this->_filterValidation();
        redirect($this->controller . '/page'); // bug #1639
    }

    /**
     * Période du filtre à écrire en tête d'un extrait de compte, après
     * select_data() : array(début, fin), ou null si aucune date n'est filtrée.
     * Une date de début seule désigne ce seul jour, une date de fin seule part
     * du début de l'année affichée (Ecritures_model::filtrage).
     */
    private function periode_filtree() {
        $debut = $this->data['filter_date'];
        $fin = $this->data['date_end'];
        if (!$this->data['filter_active'] || (!$debut && !$fin)) {
            return null;
        }
        return array($debut ? date_db2ht($debut) : $this->data['date_deb'],
            date_db2ht($fin ?: $debut));
    }

    /**
     * Génère un extrait de compte en pdf
     *
     * @param unknown_type $compte
     */
    function pdf($compte = '', $section_id = null) {
        $separator = ',';
        if ($compte == '') {
            $user = $this->dx_auth->get_username();
            if (!$this->comptes_model->has_compte($user)) {
                return;
            }
            $compte = $this->comptes_model->compte_pilote_id($user);
        }

        $compte_data = $this->comptes_model->get_by_id('id', $compte);

        // Regular users can only export their own account.
        $modification_section_id = $section_id ? (int) $section_id : (isset($compte_data['club']) ? (int) $compte_data['club'] : null);
        if (!$this->has_modification_rights($modification_section_id)) {
            $owner = $this->comptes_model->user($compte);
            $mlogin = $this->dx_auth->get_username();
            if ($owner != $mlogin) {
                $this->_deny_access();
                return;
            }
        }

        $height = 6;
        
        // Determine which section to use
        $section = null;
        if ($section_id) {
            $section = $this->sections_model->get_by_id('id', $section_id);
        } else {
            $section = $this->gvv_model->section();
        }
        
        $this->select_data($compte_data, $compte, 0, '', 10000, $section);

        $nom_club = $this->config->item('nom_club');
        $tel_club = $this->config->item('tel_club');
        $email_club = $this->config->item('email_club');
        $adresse_club = $this->config->item('adresse_club');
        $cp_club = $this->config->item('cp_club');
        $ville_club = $this->config->item('ville_club');

        $this->load->library('Pdf');
        $pdf = new Pdf();
        $pdf->AddPage('L');  // 'L' for Landscape orientation

        // Build title with club name and section name if available
        $title = $nom_club;
        if ($section) {
            $title .= " section " . $section['nom'];
        }
        $pdf->title($title, 1);

        // Dates de filtrage
        if ($periode = $this->periode_filtree()) {
            $pdf->printl($this->lang->line("gvv_compta_date") . ": "
                . $periode[0] . ", " . $this->lang->line("gvv_compta_jusqua")
                . ": " . $periode[1]);
        }
        $pdf->Ln();

        // Information pilote si c'est un compte pilote
        if (isset($this->data['pilote_name'])) {

            $cp = $this->data['pilote_info']['cp'];
            $ville = $this->data['pilote_info']['ville'];

            $info = array();
            $info[] = array(
                $nom_club,
                $this->data['pilote_name']
            );
            $info[] = array(
                $adresse_club,
                $this->data['pilote_info']['madresse']
            );
            $info[] = array(
                $cp_club . ' ' . $ville_club,
                sprintf("%05d", $cp) . ' ' . $ville
            );
            $info[] = array(
                $tel_club . ', ' . $email_club,
                $this->data['pilote_info']['memail']
            );

            $pdf->table(array(
                120,
                75
            ), 5, array(
                'L',
                'L'
            ), $info, '');
            $pdf->Ln();
        } else {
            $pdf->printl($this->lang->line("gvv_compta_compte") . ': ' . $this->data['nom']);
            $pdf->printl($this->data['desc']);
            // print_r($this->data);
        }

        $solde = $this->lang->line("gvv_compta_label_balance_before") . " " . $this->data['date_deb'];
        $solde_avant = $this->data['solde_avant'];
        if ($solde_avant < 0) {
            $solde .= " " . $this->lang->line("gvv_compta_label_debitor") . " = ";
            $solde .= euro($solde_avant, $separator, 'pdf');
        } else {
            $solde .= " " . $this->lang->line("gvv_compta_label_creditor") . " = ";
            $solde .= euro($solde_avant, $separator, 'pdf');
        }
        $pdf->printl($solde);
        $pdf->Ln();

        // Lignes de factures
        $select_result = $this->data['select_result'];
        if ($this->data['codec'] == 411) {
            $w = array(
                20,
                95,
                40,
                18,
                18,
                25,
                25,
                29
            );
            $align = array(
                'L',
                'L',
                'L',
                'R',
                'R',
                'R',
                'R',
                'R'
            );
            $data[0] = $this->lang->line("gvv_compta_csv_header_411");
        } else {
            $w = array(
                20,
                12,
                35,
                95,
                40,
                25,
                25,
                29
            );
            $align = array(
                'L',
                'R',
                'L',
                'L',
                'L',
                'R',
                'R',
                'R'
            );
            $data[0] = $this->lang->line("gvv_compta_csv_header");
        }

        foreach ($select_result as $row) {
            $data_row = array();
            $quantite = $row['quantite'];
            $prix = ($row['prix'] < 0) ? '' : euro($row['prix'], $separator, 'pdf');
            $compte1 = $row['compte1'];
            if ($compte == $compte1) {
                // Débit
                $debit = euro($row['montant'], $separator, 'pdf');
                $credit = '';
                $code = $row['code2'];
                $nom_compte = $row['nom_compte2'];
            } else {
                $debit = '';
                $credit = euro($row['montant'], $separator, 'pdf');
                $code = $row['code1'];
                $nom_compte = $row['nom_compte1'];
            }

            $data_row[] = date_db2ht($row['date_op']);
            if ($this->data['codec'] != 411) {
                $data_row[] = $code;
                $data_row[] = $nom_compte;
            }
            $data_row[] = $row['description'];
            $data_row[] = $row['num_cheque'];
            if ($this->data['codec'] == 411) {
                $data_row[] = $prix;
                $data_row[] = $quantite;
            }
            $data_row[] = $debit;
            $data_row[] = $credit;
            $solde_formatted = isset($row['solde']) ? euro($row['solde'], $separator, 'pdf') : '';
            $data_row[] = $solde_formatted;
            $data[] = $data_row;
        }
        $pdf->table($w, $height, $align, $data);

        // Solde
        $pdf->Ln();
        $solde_fin = $this->data['solde_fin'];
        $solde = $this->lang->line("gvv_compta_label_balance_at") . " " . $this->data['date_fin'];
        if ($solde_fin < 0) {
            $solde .= " " . $this->lang->line("gvv_compta_label_debitor") . " = ";
            $solde .= euro($solde_fin, $separator, 'pdf');
        } else {
            $solde .= " " . $this->lang->line("gvv_compta_label_creditor") . " = ";
            $solde .= euro($solde_fin, $separator, 'pdf');
        }
        $pdf->printl($solde);

        // Génération d'un nom de fichier explicite
        date_default_timezone_set('Europe/Paris');
        $date_generation = date("Y-m-d");
        
        // Formatage des dates de période
        $date_debut = isset($this->data['date_deb']) ? str_replace('/', '-', $this->data['date_deb']) : '';
        $date_fin = isset($this->data['date_fin']) ? str_replace('/', '-', $this->data['date_fin']) : '';
        
        // Construction du nom de fichier
        $filename = "extrait_compte_" . $compte;
        if (!empty($date_debut)) {
            $filename .= "_" . $date_debut;
        }
        if (!empty($date_fin)) {
            $filename .= "_" . $date_fin;
        }
        $filename .= "_" . $date_generation . ".pdf";

        $pdf->Output($filename, 'I');
    }

    /**
     * Génère un extrait de compte sous Excel ou PDF
     *
     * @param unknown_type $compte
     */
    /**
     * Export accounting data
     *
     * Exports accounting records for a specific account and optional section.
     *
     * @param string $compte The account identifier (optional)
     * @param int|null $section_id The section ID to filter export results (optional)
     * @return void
     */
    function export($compte = '', $section_id = null) {
        if ($compte == '') {
            $user = $this->dx_auth->get_username();
            if (!$this->comptes_model->has_compte($user)) {
                return;
            }
            $compte = $this->comptes_model->compte_pilote_id($user);
        }

        $compte_data = $this->comptes_model->get_by_id('id', $compte);

        // Regular users can only export their own account.
        $modification_section_id = $section_id ? (int) $section_id : (isset($compte_data['club']) ? (int) $compte_data['club'] : null);
        if (!$this->has_modification_rights($modification_section_id)) {
            $owner = $this->comptes_model->user($compte);
            $mlogin = $this->dx_auth->get_username();
            if ($owner != $mlogin) {
                $this->_deny_access();
                return;
            }
        }

        if ($_POST['button'] == 'Pdf') {
            $this->pdf($compte, $section_id);
            return;
        }

        // Determine which section to use
        $section = null;
        if ($section_id) {
            $section = $this->sections_model->get_by_id('id', $section_id);
        } else {
            $section = $this->gvv_model->section();
        }
        
        $this->select_data($compte_data, $compte, 0, '', 10000, $section);

        if ($_POST['button'] == $this->lang->line("gvv_compta_button_freeze")) {
            $selection = $this->data['select_result'];
            foreach ($selection as $row) {
                if (!$row['gel']) {
                    // echo "id=" . $row['id'] . ", gel=" . $row['gel'] . br();
                    $this->gvv_model->switch_line($row['id'], 1);
                }
            }
            $this->pop_return_url();
        }

        if ($_POST['button'] == 'Xlsx') {
            $this->extrait_compte_xlsx($compte, $section);
            return;
        }

        // Generation de l'extrait de compte en csv
        $nom_club = $this->config->item('nom_club');
        $tel_club = $this->config->item('tel_club');
        $email_club = $this->config->item('email_club');
        $adresse_club = $this->config->item('adresse_club');
        $cp_club = $this->config->item('cp_club');
        $ville_club = $this->config->item('ville_club');

        $str = $this->lang->line("gvv_compta_title_entries") . "\n";

        // Dates de filtrage
        if ($periode = $this->periode_filtree()) {
            $str .= $this->lang->line("gvv_compta_date") . ":; "
                . $periode[0] . "; " . $this->lang->line("gvv_compta_jusqua")
                . ":; " . $periode[1] . "\n";
        }

        // Information pilote si c'est un compte pilote
        if (isset($this->data['pilote_name'])) {

            $cp = $this->data['pilote_info']['cp'];
            $ville = $this->data['pilote_info']['ville'];

            // Valeurs saisies (adresse multi-lignes...) encadrées si besoin,
            // espace de tête compris pour que le guillemet ouvre bien le champ
            $str .= "$nom_club;;" . csv_escape_cell(' ' . $this->data['pilote_name']) . "\n";
            // Add section name to CSV export if available
            if ($section) {
                $str .= $this->lang->line("gvv_compta_label_section") . ":;" . csv_escape_cell(' ' . $section['nom']) . ";;\n";
            }
            $str .= "$adresse_club;;" . csv_escape_cell(' ' . $this->data['pilote_info']['madresse']) . "\n";
            $str .= "$cp_club; $ville_club; " . sprintf("%05d", $cp) . ";" . csv_escape_cell(" $ville") . "\n";
            $str .= "$tel_club; $email_club;" . csv_escape_cell(' ' . $this->data['pilote_info']['memail']) . "\n";
        } else {
            $str .= $this->lang->line("gvv_compta_compte") . ";" . csv_escape_cell(' ' . $this->data['nom']) . ";" . csv_escape_cell(' ' . $this->data['desc']) . "\n";
        }

        $str .= $this->lang->line("gvv_compta_label_balance_before") . "; " . $this->data['date_deb'] . ";";
        $solde_avant = $this->data['solde_avant'];
        if ($solde_avant < 0) {
            $str .= " " . $this->lang->line("gvv_compta_label_debitor") . "; ";
            $str .= number_format($solde_avant, 2, ",", "");
        } else {
            $str .= " " . $this->lang->line("gvv_compta_label_creditor") . " ;";
            $str .= number_format($solde_avant, 2, ",", "");
        }
        $str .= "\n";

        // Lignes de factures
        $select_result = $this->data['select_result'];
        if ($this->data['codec'] == 411) {
            $str .= join("; ", $this->lang->line("gvv_compta_csv_header_411")) . "\n";
        } else {
            $str .= join("; ", $this->lang->line("gvv_compta_csv_header")) . "\n";
        }

        foreach ($select_result as $row) {
            $data_row = array();
            $montant = number_format($row['montant'], 2, ",", "");
            $quantite = $row['quantite'];
            $prix = ($row['prix'] < 0) ? '' : $row['prix']; // number_format($row['prix'], 2, ",", "");
            $compte1 = $row['compte1'];
            if ($compte == $compte1) {
                // Débit
                $debit = number_format($row['montant'], 2, ",", "");
                $credit = '';
                $code = $row['code2'];
                $nom_compte = $row['nom_compte2'];
            } else {
                $debit = '';
                $credit = number_format($row['montant'], 2, ",", "");
                $code = $row['code1'];
                $nom_compte = $row['nom_compte1'];
            }

            $cells = array(date_db2ht($row['date_op']));
            if ($this->data['codec'] != 411) {
                $cells[] = $code;
                $cells[] = $nom_compte;
            }
            $cells[] = $row['description'];
            $cells[] = $row['num_cheque'];
            if ($this->data['codec'] == 411) {
                $cells[] = $prix;
                $cells[] = $quantite;
            }
            $cells[] = $debit;
            $cells[] = $credit;
            $cells[] = isset($row['solde']) ? number_format($row['solde'], 2, ",", "") : '';
            // Encadrement RFC 4180 des champs texte (description multi-lignes,
            // point-virgules...), espace de tête compris : cf. csv_spaced_line()
            $str .= csv_spaced_line($cells);
        }

        // Solde
        $solde = $this->data['solde_fin'];
        $str .= $this->lang->line("gvv_compta_label_balance_at") . ";" . $this->data['date_fin'] . ";";
        if ($solde < 0) {
            $str .= $this->lang->line("gvv_compta_label_debitor") . "; ";
            $str .= number_format($solde, 2, ",", "") . "\n";
        } else {
            $str .= $this->lang->line("gvv_compta_label_creditor") . "; ";
            $str .= number_format($solde, 2, ",", "") . "\n";
        }
        # $str = iconv('UTF-8', 'windows-1252', $str);

        // echo $str; return;

        // Génération d'un nom de fichier explicite
        date_default_timezone_set('Europe/Paris');
        $date_generation = date("Y-m-d");
        
        // Formatage des dates de période
        $date_debut = isset($this->data['date_deb']) ? str_replace('/', '-', $this->data['date_deb']) : '';
        $date_fin = isset($this->data['date_fin']) ? str_replace('/', '-', $this->data['date_fin']) : '';
        
        // Construction du nom de fichier
        $filename = "extrait_compte_" . $compte;
        if (!empty($date_debut)) {
            $filename .= "_" . $date_debut;
        }
        if (!empty($date_fin)) {
            $filename .= "_" . $date_fin;
        }
        $filename .= "_" . $date_generation . ".csv";

        // Load the download helper and send the file to your desktop
        $this->load->helper('download');
        force_download($filename, $str);
    }

    /**
     * Extrait de compte en xlsx : mêmes blocs que le CSV d'export() (en-tête
     * club/pilote ou compte, solde avant, écritures, solde final), à partir
     * des mêmes données préparées par select_data(). Débit, crédit, solde,
     * prix et quantité sont des nombres natifs ; seuls les libellés (en-tête
     * de colonnes, soldes avant/final) sont en gras, jamais les montants.
     *
     * @param string $compte Identifiant du compte
     * @param array|null $section Section de l'extrait (affichée si compte pilote)
     */
    private function extrait_compte_xlsx($compte, $section) {
        require_once APPPATH . 'third_party/simplexlsxgen/SimpleXLSXGen.php';

        $is_411 = ($this->data['codec'] == 411);
        $num = function ($value) {
            return is_numeric($value) ? (float) $value : '';
        };

        $rows = array();
        $rows[] = array('<b>' . $this->lang->line("gvv_compta_title_entries") . '</b>');

        if ($periode = $this->periode_filtree()) {
            $rows[] = array($this->lang->line("gvv_compta_date"), $periode[0],
                $this->lang->line("gvv_compta_jusqua"), $periode[1]);
        }

        if (isset($this->data['pilote_name'])) {
            $info = $this->data['pilote_info'];
            $rows[] = array($this->config->item('nom_club'), '', $this->data['pilote_name']);
            if ($section) {
                $rows[] = array($this->lang->line("gvv_compta_label_section"), $section['nom']);
            }
            $rows[] = array($this->config->item('adresse_club'), '', $info['madresse']);
            $rows[] = array($this->config->item('cp_club'), $this->config->item('ville_club'),
                sprintf("%05d", $info['cp']), $info['ville']);
            $rows[] = array($this->config->item('tel_club'), $this->config->item('email_club'), $info['memail']);
        } else {
            $rows[] = array($this->lang->line("gvv_compta_compte"), $this->data['nom'], $this->data['desc']);
        }

        $solde_avant = $this->data['solde_avant'];
        $rows[] = array(
            '<b>' . $this->lang->line("gvv_compta_label_balance_before") . '</b>',
            $this->data['date_deb'],
            $this->lang->line($solde_avant < 0 ? "gvv_compta_label_debitor" : "gvv_compta_label_creditor"),
            (float) $solde_avant
        );

        $header = $this->lang->line($is_411 ? "gvv_compta_csv_header_411" : "gvv_compta_csv_header");
        $header_row = array();
        foreach ($header as $label) {
            $header_row[] = '<b>' . $label . '</b>';
        }
        $rows[] = $header_row;
        $header_line = count($rows); // ligne (1-based) de l'en-tête des colonnes

        foreach ($this->data['select_result'] as $row) {
            $is_debit = ($compte == $row['compte1']);
            $line = array(date_db2ht($row['date_op']));
            if (!$is_411) {
                $line[] = $is_debit ? $row['code2'] : $row['code1'];
                $line[] = $is_debit ? $row['nom_compte2'] : $row['nom_compte1'];
            }
            $line[] = $row['description'];
            $line[] = $row['num_cheque'];
            if ($is_411) {
                $line[] = ($row['prix'] < 0) ? '' : $num($row['prix']);
                $line[] = $num($row['quantite']);
            }
            $line[] = $is_debit ? (float) $row['montant'] : '';
            $line[] = $is_debit ? '' : (float) $row['montant'];
            $line[] = isset($row['solde']) ? $num($row['solde']) : '';
            $rows[] = $line;
        }

        $solde = $this->data['solde_fin'];
        $rows[] = array(
            '<b>' . $this->lang->line("gvv_compta_label_balance_at") . '</b>',
            $this->data['date_fin'],
            $this->lang->line($solde < 0 ? "gvv_compta_label_debitor" : "gvv_compta_label_creditor"),
            (float) $solde
        );

        $xlsx = \Shuchkin\SimpleXLSXGen::fromArray($rows, $this->lang->line("gvv_compta_title_entries"));
        $xlsx->freezePanes('A' . ($header_line + 1));

        // Même nom de fichier que le CSV, extension près
        date_default_timezone_set('Europe/Paris');
        $filename = "extrait_compte_" . $compte;
        if (!empty($this->data['date_deb'])) {
            $filename .= "_" . str_replace('/', '-', $this->data['date_deb']);
        }
        if (!empty($this->data['date_fin'])) {
            $filename .= "_" . str_replace('/', '-', $this->data['date_fin']);
        }
        $filename .= "_" . date("Y-m-d") . ".xlsx";

        $xlsx->downloadAs($filename);
    }

    /**
     * Pointe les écritures (AJAX)
     * Returns JSON response for checkbox toggle
     *
     * @param unknown_type $id
     * @param unknown_type $state
     *            avant bascule
     */
    function switch_line($id, $state, $compte, $premier) {
        header('Content-Type: application/json');

        $refus = $this->_refus_gel($id);
        if ($refus) {
            echo json_encode(['success' => false, 'error' => $refus]);
            return;
        }

        $new_state = ($state == 0) ? 1 : 0;
        $this->gvv_model->switch_line($id, $new_state);
        
        // Return JSON success response
        echo json_encode([
            'success' => true,
            'new_state' => $new_state,
            'id' => $id
        ]);
    }

    /*
     * Retourne la liste des dernierres références pour l'autocompletion
     *
     */
    function search_ref() {
        if (isset($_GET['term'])) {
            $term = $_GET['term'];
        } else {
            $term = "";
        }
        gvv_debug("search_ref term=$term");

        $res = $this->gvv_model->latest("num_cheque", $term);
        $json = json_encode($res);
        gvv_debug("json = $json");
        $this->output->set_content_type('application/json')->set_output($json);
    }

    /*
     * Retourne la liste des dernierres références pour l'autocompletion
     *
     */
    function search_description() {
        if (isset($_GET['term'])) {
            $term = $_GET['term'];
        } else {
            $term = "";
        }
        gvv_debug("search_description term=$term");

        $res = $this->gvv_model->latest("description", $term);
        $json = json_encode($res);
        gvv_debug("json = $json");
        $this->output->set_content_type('application/json')->set_output($json);
    }

    /**
     * Create attachment via AJAX
     */
    public function create_attachment() {
        header('Content-Type: application/json');

        // Check authorization - only tresorier can create attachments
        if (!has_role('tresorier')) {
            echo json_encode(['success' => false, 'error' => 'Accès non autorisé']);
            return;
        }

        try {
            $ecriture_id = isset($_POST['ecriture_id']) ? $_POST['ecriture_id'] : $this->input->post('ecriture_id');
            $description = isset($_POST['description']) ? $_POST['description'] : $this->input->post('description');

            // Debug logging
            log_message('debug', 'Create attachment - ecriture_id: ' . var_export($ecriture_id, true));
            log_message('debug', 'Create attachment - description: ' . var_export($description, true));
            log_message('debug', 'Create attachment - $_POST: ' . implode(', ', array_keys($_POST)));

            if (!$ecriture_id) {
                echo json_encode(['success' => false, 'error' => 'ID écriture manquant']);
                return;
            }

            if (empty($_FILES['file']['name'])) {
                echo json_encode(['success' => false, 'error' => 'Fichier requis']);
                return;
            }

            // Get section name from ecriture
            $ecriture = $this->db->where('id', $ecriture_id)->get('ecritures')->row_array();
            if (!$ecriture) {
                echo json_encode(['success' => false, 'error' => 'Écriture introuvable']);
                return;
            }

            $club_id = $ecriture['club'];
            if (!$this->has_modification_rights((int) $club_id)) {
                echo json_encode(['success' => false, 'error' =>
                    $this->lang->line('gvv_compta_other_section_cannot_modify')]);
                return;
            }

            $this->load->model('sections_model');
            $section_name = $this->sections_model->image($club_id);

            if (empty($section_name)) {
                $section_name = 'Unknown';
            }

            // Sanitize section name for directory
            $section_name = preg_replace('/[^a-zA-Z0-9_-]/', '_', $section_name);

            $year = date('Y');
            $dirname = gvv_upload_path('attachments/' . $year . '/' . $section_name . '/');


            // Generate unique filename
            $storage_file = rand(100000, 999999) . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $_FILES['file']['name']);

            $config['upload_path'] = $dirname;
            $config['allowed_types'] = $this->types_pieces_jointes();
            $config['ignore_mime'] = TRUE;
            $config['max_size'] = '20000';
            $config['file_name'] = $storage_file;

            $this->load->library('upload', $config);

            if (!$this->upload->do_upload('file')) {
                echo json_encode(['success' => false, 'error' => $this->upload->display_errors('', '')]);
                return;
            }

            $upload_data = $this->upload->data();
            $file_path = $upload_data['full_path'];

            // Attempt compression
            $this->load->library('file_compressor');
            $compression_result = $this->file_compressor->compress($file_path);

            if ($compression_result['success']) {
                $file_path = $compression_result['compressed_path'];
            }
            $file_ref = gvv_file_ref('uploads', $file_path);

            // Get current username (not user_id - the field name is misleading)
            $user_id = $this->dx_auth->get_username();

            // Debug: log user_id
            log_message('debug', 'Create attachment - user_id (username): ' . var_export($user_id, true));

            // Insert into database
            $insert_data = [
                'referenced_table' => 'ecritures',
                'referenced_id' => $ecriture_id,
                'user_id' => $user_id,
                'description' => $description,
                'file' => $file_ref,
                'club' => $club_id
            ];

            log_message('debug', 'Create attachment - insert_data: ' . print_r($insert_data, true));

            $this->db->insert('attachments', $insert_data);
            $attachment_id = $this->db->insert_id();

            if (!$attachment_id) {
                // Clean up uploaded file
                if (file_exists($file_path)) {
                    unlink($file_path);
                }
                echo json_encode(['success' => false, 'error' => 'Erreur lors de l\'insertion en base de données']);
                return;
            }

            // Return success with attachment data
            $file_url = $this->_attachment_url($attachment_id);
            echo json_encode([
                'success' => true,
                'attachment_id' => $attachment_id,
                'description' => $description,
                'file_name' => basename($file_path),
                'file_url' => $file_url
            ]);

        } catch (Exception $e) {
            log_message('error', 'Create attachment error: ' . $e->getMessage());
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Get attachments section HTML for AJAX modal display
     */
    public function get_attachments_section($ecriture_id) {
        try {
            // Load necessary models and language
            $this->load->model('attachments_model');
            $this->lang->load('attachments');

            // Trésorier et bureau : accès complet ; un membre ne voit que les
            // justificatifs des écritures de son propre compte.
            if (!$this->_can_view_ecriture_attachments($ecriture_id)) {
                $this->_deny_access();
                return;
            }

            // Get existing attachments directly from database
            $this->db->where('referenced_table', 'ecritures');
            $this->db->where('referenced_id', $ecriture_id);
            $query = $this->db->get('attachments');
            $attachments = $query->result_array();

            // Actions : trésorier de la section de l'écriture
            $peut_modifier = has_role('tresorier')
                && $this->_peut_modifier_justificatif(array(
                    'referenced_table' => 'ecritures',
                    'referenced_id' => $ecriture_id, 'club' => 0));

            // Build attachments section HTML
            $html = '<div class="ms-4">';

            // Add inline creation form
            if ($peut_modifier) {
                $html .= '<div class="card mb-3" id="createAttachmentCard" style="display: none;">';
                $html .= '<div class="card-body">';
                $html .= '<h5 class="card-title">Nouveau justificatif</h5>';
                $html .= '<div class="mb-2">';
                $html .= '<label class="form-label">Description</label>';
                $html .= '<input type="text" class="form-control form-control-sm" id="newDescription" placeholder="Description du justificatif">';
                $html .= '</div>';
                $html .= '<div class="mb-2">';
                $html .= '<label class="form-label">Fichier</label>';
                $html .= '<input type="file" class="form-control form-control-sm" id="newFile" accept=".pdf,.jpg,.jpeg,.png,.gif,.doc,.docx">';
                $html .= '</div>';
                $html .= '<div class="text-danger mb-2" id="createErrorMessage" style="display: none;"></div>';
                $html .= '<button class="btn btn-sm btn-success" id="saveNewAttachment"><i class="fas fa-save"></i> Enregistrer</button> ';
                $html .= '<button class="btn btn-sm btn-secondary" id="cancelNewAttachment"><i class="fas fa-times"></i> Annuler</button>';
                $html .= '</div>';
                $html .= '</div>';
            }

            // Add "Create" button
            if ($peut_modifier) {
                $html .= '<div class="mb-3">';
                $html .= '<button class="btn btn-sm btn-success" id="showCreateForm"><i class="fas fa-plus"></i> Créer</button>';
                $html .= '</div>';
            }

            // Generate attachments table with inline editing
            if (!empty($attachments)) {
                $html .= '<table class="table table-striped table-sm" id="attachmentsTable">';
                $html .= '<thead><tr>';
                $html .= '<th style="width: 40%;">Description</th>';
                $html .= '<th style="width: 35%;">Fichier</th>';
                $html .= '<th style="width: 25%;">Actions</th>';
                $html .= '</tr></thead><tbody>';

                foreach ($attachments as $attachment) {
                    $attach_id = $attachment['id'];
                    $html .= '<tr id="attachment-row-' . $attach_id . '" data-attachment-id="' . $attach_id . '">';

                    // Description cell - with view/edit mode
                    $html .= '<td class="attachment-cell">';
                    $html .= '<div class="view-mode">';
                    $html .= '<span class="description-text">' . htmlspecialchars($attachment['description']) . '</span>';
                    $html .= '</div>';
                    $html .= '<div class="edit-mode" style="display: none;">';
                    $html .= '<input type="text" class="form-control form-control-sm description-input" value="' . htmlspecialchars($attachment['description']) . '">';
                    $html .= '<div class="text-danger mt-1 error-message" style="display: none;"></div>';
                    $html .= '</div>';
                    $html .= '</td>';

                    // File cell - with view/edit mode
                    $file_path = $attachment['file'];
                    $file_url = $this->_attachment_url($attach_id);
                    $html .= '<td class="attachment-cell">';
                    $html .= '<div class="view-mode">';
                    $html .= attachment($attach_id, $file_path, $file_url, site_url('compta/attachment_thumbnail/' . $attach_id));
                    $html .= '</div>';
                    $html .= '<div class="edit-mode" style="display: none;">';
                    $html .= '<input type="file" class="form-control form-control-sm file-input" accept=".pdf,.jpg,.jpeg,.png,.gif,.doc,.docx">';
                    $html .= '<small class="text-muted">Laissez vide pour conserver le fichier actuel</small>';
                    $html .= '<div class="text-danger mt-1 error-message" style="display: none;"></div>';
                    $html .= '</div>';
                    $html .= '</td>';

                    // Actions cell
                    $html .= '<td style="white-space: nowrap;">';
                    if ($peut_modifier) {
                        $html .= '<div class="view-mode">';
                        $html .= '<button class="btn btn-sm btn-primary edit-attachment-btn" title="Modifier">';
                        $html .= '<i class="fas fa-edit"></i></button> ';
                        $html .= '<button class="btn btn-sm btn-danger delete-attachment-btn" title="Supprimer">';
                        $html .= '<i class="fas fa-trash"></i></button> ';
                        $html .= '<button class="btn btn-sm btn-outline-secondary rotate-attachment-btn" data-direction="ccw" data-id="' . $attach_id . '" title="Rotation anti-horaire">';
                        $html .= '<i class="fas fa-undo"></i></button> ';
                        $html .= '<button class="btn btn-sm btn-outline-secondary rotate-attachment-btn" data-direction="cw" data-id="' . $attach_id . '" title="Rotation horaire">';
                        $html .= '<i class="fas fa-redo"></i></button>';
                        $html .= '</div>';
                        $html .= '<div class="edit-mode" style="display: none;">';
                        $html .= '<button class="btn btn-sm btn-success save-attachment-btn" title="Enregistrer">';
                        $html .= '<i class="fas fa-check"></i></button> ';
                        $html .= '<button class="btn btn-sm btn-secondary cancel-edit-btn" title="Annuler">';
                        $html .= '<i class="fas fa-times"></i></button>';
                        $html .= '</div>';
                    } else {
                        $html .= '<span class="text-muted">-</span>';
                    }
                    $html .= '</td>';
                    $html .= '</tr>';
                }

                $html .= '</tbody></table>';
            } else {
                $html .= '<div class="alert alert-info">Aucun justificatif</div>';
            }

            $html .= '</div>';

            echo $html;
        } catch (Exception $e) {
            log_message('error', 'Error in get_attachments_section: ' . $e->getMessage());
            echo '<div class="alert alert-danger">Erreur: ' . htmlspecialchars($e->getMessage()) . '</div>';
        }
    }

    /**
     * Update attachment via AJAX
     */
    public function update_attachment() {
        header('Content-Type: application/json');

        // Check authorization - only tresorier can update attachments
        if (!has_role('tresorier')) {
            echo json_encode(['success' => false, 'error' => 'Accès non autorisé']);
            return;
        }

        try {
            // Debug: log everything we receive
            log_message('debug', 'Update attachment called');
            log_message('debug', 'Request method: ' . $_SERVER['REQUEST_METHOD']);
            log_message('debug', 'Content-Type: ' . (isset($_SERVER['CONTENT_TYPE']) ? $_SERVER['CONTENT_TYPE'] : 'not set'));
            log_message('debug', '$_POST: ' . implode(', ', array_keys($_POST)));
            log_message('debug', '$_FILES: ' . print_r($_FILES, true));
            log_message('debug', '$_REQUEST: ' . implode(', ', array_keys($_REQUEST)));
            log_message('debug', 'input->post: ' . implode(', ', array_keys((array) $this->input->post())));

            // Try multiple ways to get the data
            $attachment_id = null;
            $description = null;

            // Method 1: $_POST
            if (isset($_POST['attachment_id'])) {
                $attachment_id = $_POST['attachment_id'];
                $description = $_POST['description'];
                log_message('debug', 'Got data from $_POST');
            }
            // Method 2: $_REQUEST
            else if (isset($_REQUEST['attachment_id'])) {
                $attachment_id = $_REQUEST['attachment_id'];
                $description = $_REQUEST['description'];
                log_message('debug', 'Got data from $_REQUEST');
            }
            // Method 3: CodeIgniter input
            else if ($this->input->post('attachment_id')) {
                $attachment_id = $this->input->post('attachment_id');
                $description = $this->input->post('description');
                log_message('debug', 'Got data from input->post');
            }

            log_message('debug', 'Final attachment_id: ' . var_export($attachment_id, true));
            log_message('debug', 'Final description: ' . var_export($description, true));

            if (!$attachment_id) {
                // Debug: log what we received
                log_message('error', 'Update attachment - ID manquant. POST data: ' . implode(', ', array_keys($_POST)));
                echo json_encode(['success' => false, 'error' => 'ID manquant (reçu: ' . var_export($attachment_id, true) . ')']);
                return;
            }

            $this->load->model('attachments_model');

            // Get current attachment
            $attachment = $this->db->where('id', $attachment_id)->get('attachments')->row_array();
            if (!$attachment) {
                echo json_encode(['success' => false, 'error' => 'Justificatif introuvable']);
                return;
            }

            if (!$this->_peut_modifier_justificatif($attachment)) {
                echo json_encode(['success' => false, 'error' =>
                    $this->lang->line('gvv_compta_other_section_cannot_modify')]);
                return;
            }

            // Update description
            $update_data = ['description' => $description];

            // Handle file upload if present
            if (!empty($_FILES['file']['name'])) {
                $year = date('Y');
                $section_name = $this->sections_model->image($attachment['club']) ?: 'Unknown';
                $section_name = $this->sanitize_filename($section_name);
                $dirname = gvv_upload_path('attachments/' . $year . '/' . $section_name . '/');


                $storage_file = rand(100000, 999999) . '_' . $this->sanitize_filename($_FILES['file']['name']);
                $config['upload_path'] = $dirname;
                $config['allowed_types'] = $this->types_pieces_jointes();
                $config['ignore_mime'] = TRUE;
                $config['max_size'] = '20000';
                $config['file_name'] = $storage_file;

                $this->load->library('upload', $config);

                if (!$this->upload->do_upload('file')) {
                    echo json_encode(['success' => false, 'error' => $this->upload->display_errors('', '')]);
                    return;
                }

                // Delete old file
                $old_file = gvv_file_path('uploads', $attachment['file']);
                if ($old_file) {
                    unlink($old_file);
                }

                $upload_data = $this->upload->data();
                $update_data['file'] = gvv_file_ref('uploads', $upload_data['full_path']);
            }

            // Update database
            $this->db->where('id', $attachment_id);
            $this->db->update('attachments', $update_data);

            // Get updated file info
            $file_name = !empty($update_data['file']) ? basename($update_data['file']) : basename($attachment['file']);
            $file_path = !empty($update_data['file']) ? $update_data['file'] : $attachment['file'];
            $file_url = $this->_attachment_url($attachment_id);

            echo json_encode([
                'success' => true,
                'description' => $description,
                'file_name' => $file_name,
                'file_url' => $file_url
            ]);
        } catch (Exception $e) {
            log_message('error', 'Error updating attachment: ' . $e->getMessage());
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Delete attachment via AJAX. Réservé au trésorier de la section du
     * justificatif.
     */
    public function delete_attachment() {
        header('Content-Type: application/json');

        // Check authorization - only tresorier can delete attachments
        if (!has_role('tresorier')) {
            echo json_encode(['success' => false, 'error' => 'Accès non autorisé']);
            return;
        }

        try {
            $attachment_id = isset($_POST['attachment_id']) ? $_POST['attachment_id'] : $this->input->post('attachment_id');

            if (!$attachment_id) {
                log_message('error', 'Delete attachment - ID manquant. POST data: ' . implode(', ', array_keys($_POST)));
                echo json_encode(['success' => false, 'error' => 'ID manquant']);
                return;
            }

            // Get attachment
            $attachment = $this->db->where('id', $attachment_id)->get('attachments')->row_array();
            if (!$attachment) {
                echo json_encode(['success' => false, 'error' => 'Justificatif introuvable']);
                return;
            }

            if (!$this->_peut_modifier_justificatif($attachment)) {
                echo json_encode(['success' => false, 'error' =>
                    $this->lang->line('gvv_compta_other_section_cannot_modify')]);
                return;
            }

            // Delete file
            $file = gvv_file_path('uploads', $attachment['file']);
            if ($file) {
                unlink($file);
            }

            // Delete from database
            $this->db->where('id', $attachment_id);
            $this->db->delete('attachments');

            echo json_encode(['success' => true]);
        } catch (Exception $e) {
            log_message('error', 'Error deleting attachment: ' . $e->getMessage());
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
    }

    // -------------------------------------------------------------------------
    // Transfert d'écritures entre instances
    // Réservé aux super-tresorier et aux admins (role_id = 2)
    // -------------------------------------------------------------------------

    private function _check_transfert_access() {
        if (!has_role('super-tresorier') && !$this->user_has_role('club-admin')) {
            show_error($this->lang->line('gvv_error_not_authorized') ?: 'Accès non autorisé', 403);
        }
    }

    /**
     * Page de sélection des écritures à exporter.
     */
    public function transfert($year = null) {
        $this->_check_transfert_access();

        if ($year === null) {
            $year = $this->session->userdata('year') ?: date('Y');
        } else {
            $year = annee_valide($year);
            $this->session->set_userdata('year', $year);
        }

        $this->data['year']          = $year;
        $this->data['year_selector'] = $this->gvv_model->getYearSelector('date_op');
        $this->data['controller']    = $this->controller;
        $this->data['ecriture_selector'] = $this->gvv_model->selector_for_transfer($year);

        load_last_view('compta/bs_transfertView', $this->data);
    }

    /**
     * AJAX : retourne les écritures d'une année pour le big_select du transfert.
     */
    public function ajax_ecritures_for_transfer($year) {
        $this->_check_transfert_access();
        header('Content-Type: application/json');
        $year = (int)$year;
        $entries = $this->gvv_model->selector_for_transfer($year);
        $options = [];
        foreach ($entries as $id => $label) {
            $options[] = ['id' => $id, 'text' => $label];
        }
        echo json_encode($options);
    }

    /**
     * Construit le payload JSON d'export à partir d'une liste d'IDs.
     */
    private function _build_export_payload(array $ids) {
        $entries = $this->gvv_model->get_by_ids_for_export($ids);
        return [
            'version'     => '2.0',
            'exported_at' => date('Y-m-d\\TH:i:s'),
            // Adresse principale du club : jamais l'adresse saisie par le visiteur
            'source_host' => $this->config->item('base_url'),
            'entries'     => $entries,
        ];
    }

    /**
     * Génère le fichier JSON d'export à partir d'une liste d'IDs postés.
     */
    public function export_ecritures() {
        $this->_check_transfert_access();

        $ids = $this->input->post('ids');
        if (empty($ids) || !is_array($ids)) {
            redirect('compta/transfert');
            return;
        }

        $export = $this->_build_export_payload($ids);

        $json     = json_encode($export, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        $filename = 'ecritures_' . date('Ymd_His') . '.json';

        $this->load->helper('download');
        force_download($filename, $json);
    }

    /**
     * Retourne le JSON d'export pour prévisualisation/copie dans l'UI.
     */
    public function preview_export_ecritures() {
        $this->_check_transfert_access();
        $ids = $this->input->post('ids');

        if (empty($ids) || !is_array($ids)) {
            $this->output
                ->set_status_header(400)
                ->set_content_type('application/json', 'utf-8')
                ->set_output(json_encode(['error' => 'No entries selected']));
            return;
        }

        $export = $this->_build_export_payload($ids);
        $json = json_encode($export, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        $this->output
            ->set_content_type('application/json', 'utf-8')
            ->set_output($json);
    }

    /**
     * Valide une entrée d'import : résolution par ID, vérifications croisées.
     * Retourne ['valid' => bool, 'errors' => [], 'compte1_id' => int, 'compte2_id' => int, 'section_id' => int]
     */
    private function _validate_import_entry(array $entry) {
        $errors = [];
        $missing_accounts = [];
        $compte1_id = null;
        $compte2_id = null;
        $section_id = null;

        // Vérification format v2.0
        if (empty($entry['compte1_id']) || empty($entry['compte2_id'])) {
            return ['valid' => false, 'errors' => [$this->lang->line('gvv_import_error_old_format')],
                    'compte1_id' => null, 'compte2_id' => null, 'section_id' => null,
                    'missing_accounts' => []];
        }

        // Résolution compte1 par ID
        $c1 = $this->db->where('id', (int)$entry['compte1_id'])->get('comptes')->row_array();
        if (!$c1) {
            $errors[] = $this->lang->line('gvv_import_error_compte_not_found')
                . ' ' . $entry['compte1_codec'] . ' ' . $entry['compte1_nom']
                . ' (id=' . $entry['compte1_id'] . ')';
            $missing_accounts[] = [
                'codec' => (string)($entry['compte1_codec'] ?? ''),
                'nom'   => (string)($entry['compte1_nom'] ?? ''),
                'desc'  => (string)($entry['compte1_nom'] ?? ''),
            ];
        } else {
            if ($c1['codec'] !== (string)$entry['compte1_codec']) {
                $errors[] = $this->lang->line('gvv_import_error_codec_mismatch')
                    . ' ' . $entry['compte1_codec'] . ' ≠ ' . $c1['codec']
                    . ' (id=' . $c1['id'] . ')';
            }
            if ($c1['nom'] !== (string)$entry['compte1_nom']) {
                $errors[] = $this->lang->line('gvv_import_error_nom_mismatch')
                    . ' "' . $entry['compte1_nom'] . '" ≠ "' . $c1['nom'] . '"'
                    . ' (id=' . $c1['id'] . ')';
            }
            $compte1_id = $c1['id'];
            $section_id = $c1['club'];
        }

        // Résolution compte2 par ID
        $c2 = $this->db->where('id', (int)$entry['compte2_id'])->get('comptes')->row_array();
        if (!$c2) {
            $errors[] = $this->lang->line('gvv_import_error_compte_not_found')
                . ' ' . $entry['compte2_codec'] . ' ' . $entry['compte2_nom']
                . ' (id=' . $entry['compte2_id'] . ')';
            $missing_accounts[] = [
                'codec' => (string)($entry['compte2_codec'] ?? ''),
                'nom'   => (string)($entry['compte2_nom'] ?? ''),
                'desc'  => (string)($entry['compte2_nom'] ?? ''),
            ];
        } else {
            if ($c2['codec'] !== (string)$entry['compte2_codec']) {
                $errors[] = $this->lang->line('gvv_import_error_codec_mismatch')
                    . ' ' . $entry['compte2_codec'] . ' ≠ ' . $c2['codec']
                    . ' (id=' . $c2['id'] . ')';
            }
            if ($c2['nom'] !== (string)$entry['compte2_nom']) {
                $errors[] = $this->lang->line('gvv_import_error_nom_mismatch')
                    . ' "' . $entry['compte2_nom'] . '" ≠ "' . $c2['nom'] . '"'
                    . ' (id=' . $c2['id'] . ')';
            }
            $compte2_id = $c2['id'];
            // Vérification même section
            if ($compte1_id !== null && $c1['club'] !== $c2['club']) {
                $s1 = $this->db->select('nom')->where('id', (int)$c1['club'])->get('sections')->row_array();
                $s2 = $this->db->select('nom')->where('id', (int)$c2['club'])->get('sections')->row_array();
                $section1 = ($s1 && !empty($s1['nom'])) ? $s1['nom'] : ('id=' . $c1['club']);
                $section2 = ($s2 && !empty($s2['nom'])) ? $s2['nom'] : ('id=' . $c2['club']);
                $errors[] = $this->lang->line('gvv_import_error_section_mismatch')
                    . ' (' . $section1 . ' [id=' . $c1['club'] . '] / '
                    . $section2 . ' [id=' . $c2['club'] . '])';
            }
        }

        // Écriture d'un exercice clos : signalée dès la prévisualisation
        if (empty($errors)) {
            $motif = $this->gvv_model->motif_cloture([
                'date_op' => $entry['date_op'] ?? '', 'club' => $section_id,
                'compte1' => $compte1_id, 'compte2' => $compte2_id], false);
            if ($motif) {
                $errors[] = $motif;
            }
        }

        return [
            'valid'      => empty($errors),
            'errors'     => $errors,
            'compte1_id' => $compte1_id,
            'compte2_id' => $compte2_id,
            'section_id' => $section_id,
            'missing_accounts' => $missing_accounts,
        ];
    }

    /**
     * Ouvre la création d'un compte manquant depuis la prévisualisation d'import.
     * Les champs nom/desc/codec sont pré-remplis, puis l'utilisateur revient à l'import.
     */
    public function create_missing_compte() {
        $this->_check_transfert_access();

        $codec = trim((string)$this->input->get('codec', true));
        $nom   = trim((string)$this->input->get('nom', true));
        $desc  = trim((string)$this->input->get('desc', true));

        if ($desc === '') {
            $desc = $nom;
        }

        if ($codec === '' || $nom === '') {
            $this->session->set_flashdata('popup', $this->lang->line('gvv_import_missing_account_invalid_data'));
            redirect('compta/import_ecritures');
            return;
        }

        $return_to = site_url('compta/import_ecritures');

        // Permet au bouton Annuler de revenir vers la page d'import.
        $url_stack = $this->session->userdata('return_url_stack');
        if (!is_array($url_stack)) {
            $url_stack = [];
        }
        if ($this->validate_return_url($return_to)) {
            $url_stack[] = $return_to;
            $this->session->set_userdata('return_url_stack', $url_stack);
            $this->session->set_userdata('url_stack_time', time());
        }

        $this->session->set_userdata('import_missing_compte_context', [
            'codec' => $codec,
            'nom' => $nom,
            'desc' => $desc,
            'return_to' => $return_to,
        ]);

        $this->session->set_flashdata(
            'popup',
            sprintf($this->lang->line('gvv_import_missing_account_context_msg'), $codec, $nom)
        );

        redirect('comptes/create');
    }

    /**
     * Import d'un fichier JSON d'écritures — phase 1 : prévisualisation.
     * GET  : formulaire d'upload.
     * POST : validation et prévisualisation avec checkboxes.
     */
    public function import_ecritures() {
        $this->_check_transfert_access();
        $this->data['upload_error'] = null;
        $this->data['json_text'] = '';
        // Nettoie un éventuel contexte de création de compte manquant après retour.
        $this->session->unset_userdata('import_missing_compte_context');

        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $source = (string)$this->input->post('import_source', true);
            $raw = '';

            if ($source === 'text') {
                $raw = (string)$this->input->post('json_text', false);
                $this->data['json_text'] = $raw;
                if (trim($raw) === '') {
                    $this->data['upload_error'] = $this->lang->line('gvv_import_error_json');
                }
            } else {
                // Par défaut (et compatibilité), import par fichier.
                if (empty($_FILES['userfile']['tmp_name'])) {
                    $this->data['upload_error'] = $this->lang->line('gvv_import_error_json');
                } else {
                    $raw  = file_get_contents($_FILES['userfile']['tmp_name']);
                }
            }

            if ($this->data['upload_error'] === null) {
                $json = json_decode($raw, true);

                if (!$json || empty($json['entries'])) {
                    $this->data['upload_error'] = $this->lang->line('gvv_import_error_json');
                } elseif (($json['version'] ?? '') !== '2.0') {
                    $this->data['upload_error'] = $this->lang->line('gvv_import_error_old_format');
                } else {
                    // Validation de toutes les entrées (aucune écriture DB)
                    $validated = [];
                    foreach ($json['entries'] as $entry) {
                        $check       = $this->_validate_import_entry($entry);
                        $validated[] = array_merge($check, ['entry' => $entry]);
                    }

                    // Stockage en session pour confirm_import
                    $this->session->set_userdata('import_preview', [
                        'entries'   => $validated,
                        'timestamp' => time(),
                    ]);

                    $this->data['validated'] = $validated;
                    load_last_view('compta/bs_import_previewView', $this->data);
                    return;
                }
            }

            if ($source !== 'text') {
                $this->data['upload_error'] = $this->lang->line('gvv_import_error_json');
            }
        }

        load_last_view('compta/bs_import_ecrituresView', $this->data);
    }

    /**
     * Import d'un fichier JSON d'écritures — phase 2 : confirmation et insertion.
     * POST : indices des entrées sélectionnées par l'utilisateur.
     */
    public function confirm_import() {
        $this->_check_transfert_access();

        $preview = $this->session->userdata('import_preview');
        if (empty($preview['entries'])) {
            redirect('compta/import_ecritures');
            return;
        }

        $selected_indices = $this->input->post('selected_indices');
        if (empty($selected_indices) || !is_array($selected_indices)) {
            $this->session->set_flashdata('message', $this->lang->line('gvv_import_nothing_selected'));
            $this->data['validated'] = $preview['entries'];
            load_last_view('compta/bs_import_previewView', $this->data);
            return;
        }

        $all_entries = $preview['entries'];
        $inserted    = 0;
        $insert_errors = [];
        $username    = $this->dx_auth->get_username();

        // Toutes les écritures sélectionnées, ou aucune
        try {
            Transaction_metier::executer($this->db,
                function () use ($selected_indices, $all_entries, $username,
                    &$inserted, &$insert_errors) {
                foreach ($selected_indices as $idx) {
                    $idx = (int)$idx;
                    if (!isset($all_entries[$idx])) continue;

                    $row = $all_entries[$idx];

                    // Re-validation de sécurité
                    $check = $this->_validate_import_entry($row['entry']);
                    if (!$check['valid']) {
                        $insert_errors[] = '[' . ($row['entry']['date_op'] ?? '?') . '] '
                            . implode(', ', $check['errors']);
                        continue;
                    }

                    $entry = $row['entry'];
                    $ecriture = [
                        'annee_exercise' => $entry['annee_exercise'],
                        'date_creation'  => date('Y-m-d'),
                        'date_op'        => $entry['date_op'],
                        'compte1'        => $check['compte1_id'],
                        'compte2'        => $check['compte2_id'],
                        'montant'        => $entry['montant'],
                        'description'    => $entry['description'] ?? '',
                        'type'           => $entry['type'] ?? 0,
                        'num_cheque'     => $entry['num_cheque'] ?? '',
                        'quantite'       => $entry['quantite'] ?? '0',
                        'prix'           => $entry['prix'] ?? -1,
                        'categorie'      => $entry['categorie'] ?? 0,
                        'saisie_par'     => $username,
                        'club'           => $check['section_id'],
                        'gel'            => 0,
                    ];

                    $id = $this->gvv_model->create_ecriture($ecriture);

                    if (!$id) {
                        $insert_errors[] = $this->lang->line('gvv_import_error_insert') . ' ' . $entry['date_op'];
                    } else {
                        $inserted++;
                    }
                }
                    if ($insert_errors) {
                        throw new RuntimeException('import refusé');
                    }
                });
            $this->session->unset_userdata('import_preview');
        } catch (Exception $e) {
            gvv_error("Import d'écritures annulé : " . $e->getMessage());
            $inserted = 0;
            if (!$insert_errors) {
                $insert_errors[] = $this->lang->line(
                    'gvv_compta_error_update_cancelled');
            }
            $this->data['insert_errors'] = $insert_errors;
        }

        $this->data['count']     = $inserted;
        $this->data['validated'] = $all_entries;
        load_last_view('compta/bs_import_resultView', $this->data);
    }

    /**
     * Droit de voir les justificatifs d'une écriture : trésorier et bureau,
     * ou titulaire d'un des deux comptes de l'écriture.
     */
    private function _can_view_ecriture_attachments($ecriture_id) {
        if ($this->has_modification_rights() || $this->user_has_role('bureau')) {
            return true;
        }
        $ecriture = $this->db->where('id', (int) $ecriture_id)->get('ecritures')->row_array();
        if (!$ecriture) {
            return false;
        }
        $mlogin = $this->dx_auth->get_username();
        return $this->comptes_model->user($ecriture['compte1']) === $mlogin
            || $this->comptes_model->user($ecriture['compte2']) === $mlogin;
    }

    /**
     * Justificatif dont l'utilisateur peut voir le fichier, ou null.
     * Les justificatifs rattachés à autre chose qu'une écriture sont réservés
     * au trésorier et au bureau.
     */
    private function _viewable_attachment($id) {
        $attachment = $this->db->where('id', (int) $id)->get('attachments')->row_array();
        if (!$attachment) {
            return null;
        }
        if ($attachment['referenced_table'] === 'ecritures') {
            $allowed = $this->_can_view_ecriture_attachments($attachment['referenced_id']);
        } else {
            $allowed = $this->has_modification_rights() || $this->user_has_role('bureau');
        }
        return $allowed ? $attachment : null;
    }

    /**
     * Fichier d'un justificatif, affiché s'il s'agit d'un PDF ou d'une image,
     * téléchargé sinon.
     *
     * @param int $id identifiant du justificatif
     */
    function attachment_file($id = 0) {
        $attachment = $this->_viewable_attachment($id);
        $this->load->library('file_response');
        if (!$attachment || !$this->file_response->send('uploads', (string) $attachment['file'])) {
            show_404();
            return;
        }
        exit;
    }

    /**
     * Vignette d'un justificatif PDF, générée à la demande.
     *
     * @param int $id identifiant du justificatif
     */
    function attachment_thumbnail($id = 0) {
        $attachment = $this->_viewable_attachment($id);
        $file = $attachment ? gvv_file_path('uploads', $attachment['file']) : null;
        $this->load->library(array('pdf_thumbnail', 'file_response'));
        $thumb = $file ? $this->pdf_thumbnail->ensure($file) : null;
        if (!$thumb || !$this->file_response->send('uploads', $thumb, array('mime' => 'image/jpeg'))) {
            show_404();
            return;
        }
        exit;
    }

    /**
     * URL d'un justificatif : route qui contrôle les droits.
     */
    private function _attachment_url($attachment_id) {
        return site_url('compta/attachment_file/' . (int) $attachment_id);
    }

}
