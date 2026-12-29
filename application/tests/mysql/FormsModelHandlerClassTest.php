<?php

/**
 * @feature Formulaires
 */

use PHPUnit\Framework\TestCase;

/**
 * MySQL tests for Forms_model handler_class persistence (forms_admin UI field).
 */
class FormsModelHandlerClassTest extends TestCase
{
    /** @var RealDatabase */
    private $db;
    private $form_id;

    protected function setUp(): void
    {
        $CI = &get_instance();
        $this->db = $CI->db;
        $CI->load->model('forms_model');
    }

    protected function tearDown(): void
    {
        if ($this->form_id) {
            $this->db->where('id', $this->form_id)->delete('forms');
        }
    }

    /**
     * Scénario: Le traitement particulier d'un formulaire est conservé à sa création
     *   Étant donné un formulaire dont les réponses déclenchent un traitement particulier
     *   Quand on crée ce formulaire
     *   Alors le traitement choisi est enregistré
     */
    public function testCreateFormPersistsHandlerClass()
    {
        $CI = &get_instance();
        $suffix = uniqid();

        $this->form_id = $CI->forms_model->create_form(array(
            'code'          => 'handler_test_' . $suffix,
            'title'         => 'Handler test',
            'public_slug'   => 'handler-test-' . $suffix,
            'handler_class' => 'BriefingPassagerUlmHandler',
        ));

        $row = $this->db->where('id', $this->form_id)->get('forms')->row_array();
        $this->assertSame('BriefingPassagerUlmHandler', $row['handler_class']);
    }

    /**
     * Scénario: Un formulaire n'a pas de traitement particulier par défaut
     *   Étant donné un administrateur qui prépare un formulaire
     *   Quand on crée un formulaire sans indiquer de traitement particulier
     *   Alors aucun traitement particulier ne lui est associé
     */
    public function testCreateFormWithoutHandlerClassDefaultsToNull()
    {
        $CI = &get_instance();
        $suffix = uniqid();

        $this->form_id = $CI->forms_model->create_form(array(
            'code'        => 'handler_test_' . $suffix,
            'title'       => 'Handler test',
            'public_slug' => 'handler-test-' . $suffix,
        ));

        $row = $this->db->where('id', $this->form_id)->get('forms')->row_array();
        $this->assertNull($row['handler_class']);
    }

    /**
     * Scénario: Associer puis retirer le traitement particulier d'un formulaire
     *   Étant donné un formulaire sans traitement particulier
     *   Quand on lui en associe un puis on le retire
     *   Alors le traitement est d'abord enregistré
     *   Et le formulaire se retrouve ensuite sans traitement particulier
     */
    public function testUpdateFormSetsAndClearsHandlerClass()
    {
        $CI = &get_instance();
        $suffix = uniqid();

        $this->form_id = $CI->forms_model->create_form(array(
            'code'        => 'handler_test_' . $suffix,
            'title'       => 'Handler test',
            'public_slug' => 'handler-test-' . $suffix,
        ));

        $CI->forms_model->update_form($this->form_id, array(
            'handler_class' => 'BriefingPassagerUlmHandler',
        ));
        $row = $this->db->where('id', $this->form_id)->get('forms')->row_array();
        $this->assertSame('BriefingPassagerUlmHandler', $row['handler_class']);

        $CI->forms_model->update_form($this->form_id, array(
            'handler_class' => '',
        ));
        $row = $this->db->where('id', $this->form_id)->get('forms')->row_array();
        $this->assertNull($row['handler_class']);
    }

    /**
     * Scénario: Renommer un formulaire ne lui fait pas perdre son traitement particulier
     *   Étant donné un formulaire associé à un traitement particulier
     *   Quand on modifie seulement son titre
     *   Alors le traitement particulier est conservé
     */
    public function testUpdateFormWithoutHandlerClassKeyKeepsCurrentValue()
    {
        $CI = &get_instance();
        $suffix = uniqid();

        $this->form_id = $CI->forms_model->create_form(array(
            'code'          => 'handler_test_' . $suffix,
            'title'         => 'Handler test',
            'public_slug'   => 'handler-test-' . $suffix,
            'handler_class' => 'BriefingPassagerUlmHandler',
        ));

        $CI->forms_model->update_form($this->form_id, array(
            'title' => 'Handler test renamed',
        ));

        $row = $this->db->where('id', $this->form_id)->get('forms')->row_array();
        $this->assertSame('BriefingPassagerUlmHandler', $row['handler_class']);
    }
}
