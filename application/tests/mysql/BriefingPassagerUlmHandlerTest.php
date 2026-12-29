<?php

/**
 * @feature Briefing passager
 */

use PHPUnit\Framework\TestCase;

/**
 * MySQL tests for BriefingPassagerUlmHandler (Lot 6, étape 6.4).
 */
class BriefingPassagerUlmHandlerTest extends TestCase
{
    /** @var RealDatabase */
    private $db;
    private $form_id;
    private $page_id;
    private $vld_id;
    private $submission_ids = array();

    protected function setUp(): void
    {
        $CI = &get_instance();
        $this->db = $CI->db;
        $CI->load->model('form_submissions_model');
        $CI->load->model('vols_decouverte_model');

        require_once APPPATH . 'libraries/form_handlers/GvvFormHandlerInterface.php';
        require_once APPPATH . 'libraries/form_handlers/BriefingPassagerUlmHandler.php';

        $suffix = uniqid();

        $this->db->insert('forms', array(
            'code'        => 'briefing_ulm_test_' . $suffix,
            'title'       => 'Briefing ULM test',
            'public_slug' => 'briefing-ulm-test-' . $suffix,
            'status'      => 'published',
        ));
        $this->form_id = $this->db->insert_id();

        $this->db->insert('form_pages', array(
            'form_id'     => $this->form_id,
            'page_number' => 1,
        ));
        $this->page_id = $this->db->insert_id();

        $this->db->insert('vols_decouverte', array(
            'date_vente'  => date('Y-m-d'),
            'club'        => 1,
            'product'     => 'ulm',
            'saisie_par'  => 'test',
            'beneficiaire' => 'Ancien Nom',
            'urgence'      => 'Ancien contact',
        ));
        $this->vld_id = $this->db->insert_id();
    }

    protected function tearDown(): void
    {
        $CI = &get_instance();
        $CI->session->unset_userdata('flash:new:message');

        foreach ($this->submission_ids as $submission_id) {
            $this->db->where('submission_id', $submission_id)->delete('form_submission_values');
            $this->db->where('id', $submission_id)->delete('form_submissions');
        }
        if ($this->vld_id) {
            $this->db->where('id', $this->vld_id)->delete('vols_decouverte');
        }
        if ($this->form_id) {
            $this->db->where('form_id', $this->form_id)->delete('form_pages');
            $this->db->where('id', $this->form_id)->delete('forms');
        }
    }

    private function createSubmission(array $values_by_name, $subject_id)
    {
        $CI = &get_instance();

        $submission_id = $CI->form_submissions_model->create_submission(array(
            'form_id'      => $this->form_id,
            'status'       => 'submitted',
            'subject_type' => 'vols_decouverte',
            'subject_id'   => $subject_id,
            'values'       => $values_by_name,
        ));
        $this->submission_ids[] = $submission_id;

        return $submission_id;
    }

    /**
     * Scénario: Le briefing rempli complète le vol de découverte
     *   Étant donné un vol de découverte ULM
     *   Quand le passager remplit son briefing avec son nom, son poids et une personne à prévenir
     *   Alors le vol de découverte est complété avec ces informations
     *   Et un message confirme l'enregistrement
     */
    public function testAfterSubmitUpdatesVolDecouverteFromSubmittedValues()
    {
        $submission_id = $this->createSubmission(array(
            'nom'                  => 'Dupont',
            'prenom'               => 'Jean',
            'poids_declare'        => '82',
            'personne_a_prevenir'  => 'Marie Dupont',
            'telephone'            => '0600000000',
            'date_vol'             => '2026-08-01',
        ), $this->vld_id);

        $handler = new BriefingPassagerUlmHandler();
        $result = $handler->after_submit($submission_id, 'vols_decouverte', $this->vld_id);

        $this->assertNull($result['error']);
        $this->assertStringContainsString('vols_decouverte/page', $result['redirect_url']);

        $vld = $this->db->where('id', $this->vld_id)->get('vols_decouverte')->row_array();
        $this->assertSame('Dupont Jean', $vld['beneficiaire']);
        $this->assertSame('82', $vld['participation']);
        $this->assertSame('Marie Dupont', $vld['urgence']);
        $this->assertSame('0600000000', $vld['beneficiaire_tel']);
        $this->assertSame('2026-08-01', $vld['date_vol']);

        $message = $this->flashMessage();
        $this->assertStringContainsString('alert-success', $message);
        $this->assertStringContainsString('alert-dismissible', $message);
        $this->assertStringContainsString('btn-close', $message);
    }

    /**
     * Scénario: Un briefing rattaché à autre chose qu'un vol est signalé en erreur
     *   Étant donné un briefing rempli mais rattaché à un membre
     *   Quand il est traité
     *   Alors une erreur est affichée
     *   Et le vol de découverte n'est pas modifié
     */
    public function testAfterSubmitWithWrongSubjectTypeLogsErrorWithoutCrashing()
    {
        $submission_id = $this->createSubmission(array('nom' => 'Dupont'), $this->vld_id);

        $handler = new BriefingPassagerUlmHandler();
        $result = $handler->after_submit($submission_id, 'membres', $this->vld_id);

        $this->assertNotEmpty($result['error']);
        $this->assertStringContainsString('vols_decouverte/page', $result['redirect_url']);
        $this->assertStringContainsString('alert-danger', $this->flashMessage());

        $vld = $this->db->where('id', $this->vld_id)->get('vols_decouverte')->row_array();
        $this->assertSame('Ancien Nom', $vld['beneficiaire']);
    }

    /**
     * Régression : formulaire ouvert depuis le tableau de bord, sans vol de découverte.
     * La réponse est enregistrée, ce n'est pas une erreur.
     *
     * Scénario: Un briefing rempli sans vol de découverte est accepté
     *   Étant donné un briefing ouvert depuis le tableau de bord, sans vol
     *   Quand le passager le remplit
     *   Alors un message confirme l'enregistrement et précise qu'aucun vol n'est associé
     *   Et aucun vol de découverte n'est modifié
     */
    public function testAfterSubmitWithoutSubjectIsASuccess()
    {
        $submission_id = $this->createSubmission(array('nom' => 'Dupont'), null);

        $handler = new BriefingPassagerUlmHandler();
        $result = $handler->after_submit($submission_id, null, null);

        $this->assertNull($result['error']);
        $message = $this->flashMessage();
        $this->assertStringContainsString('alert-success', $message);
        $this->assertStringContainsString('briefing_passager_saved_without_vld', $message);

        $vld = $this->db->where('id', $this->vld_id)->get('vols_decouverte')->row_array();
        $this->assertSame('Ancien Nom', $vld['beneficiaire']);
    }

    /**
     * Scénario: Un briefing dont le vol a disparu est signalé en erreur
     *   Étant donné un briefing rattaché à un vol de découverte qui n'existe plus
     *   Quand il est traité
     *   Alors une erreur est affichée sans interrompre l'application
     */
    public function testAfterSubmitWithMissingVldLogsErrorWithoutCrashing()
    {
        $submission_id = $this->createSubmission(array('nom' => 'Dupont'), $this->vld_id);

        $handler = new BriefingPassagerUlmHandler();
        $result = $handler->after_submit($submission_id, 'vols_decouverte', 999999999);

        $this->assertNotEmpty($result['error']);
        $this->assertStringContainsString('vols_decouverte/page', $result['redirect_url']);
        $this->assertStringContainsString('alert-danger', $this->flashMessage());
    }

    /**
     * Le handler positionne la flashdata via set_flashdata(), lue en 'flash:new:'
     * tant que la requête courante n'est pas terminée (voir Session::set_flashdata()).
     */
    private function flashMessage()
    {
        $CI = &get_instance();
        return (string) $CI->session->userdata('flash:new:message');
    }
}
