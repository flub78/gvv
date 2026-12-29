<?php

/**
 * @feature Formulaires
 */

use PHPUnit\Framework\TestCase;

/**
 * PHPUnit Tests — Forms_renderer::repopulate_html_fields() checkbox handling.
 *
 * A "checkbox" field in practice is a single toggle: extract_html_fields() dedupes
 * form_fields by exact HTML name, so several <input type="checkbox"> sharing one name
 * can never produce more than one form_fields row — every real form (e.g.
 * attestation_de_fin_de_formation_spl-planeur) instead declares one uniquely-named
 * checkbox per option. Its stored value_text is therefore the plain string the browser
 * submits when checked ("on", or the input's own value= attribute) or "" when not —
 * never a JSON array. repopulate_html_fields() used to only handle an array $value
 * (checked_values), so every single-checkbox old_value was silently treated as
 * "nothing checked" — this broke checkbox prefill in Forms_admin::submission_edit().
 */
class FormsRendererCheckboxTest extends TestCase
{
    private $renderer;

    protected function setUp(): void
    {
        require_once APPPATH . 'libraries/Forms_renderer.php';
        $this->renderer = new Forms_renderer();
    }

    private function repopulate($html, array $fields, array $old_values)
    {
        return $this->renderer->repopulate_html_fields($html, $fields, $old_values);
    }

    /**
     * Scénario: Une case cochée le reste quand on rouvre la réponse
     *   Étant donné une réponse où une case a été cochée
     *   Quand on affiche de nouveau le formulaire avec cette réponse
     *   Alors la case est cochée
     */
    public function test_single_checkbox_checked_when_value_is_non_empty_string()
    {
        $fields = array(array('name' => 'rp_masculin', 'field_type' => 'checkbox'));
        $html = '<input type="checkbox" name="rp_masculin">';

        $out = $this->repopulate($html, $fields, array('rp_masculin' => 'on'));

        $this->assertStringContainsString('checked', $out);
    }

    /**
     * Scénario: Une case non cochée le reste quand on rouvre la réponse
     *   Étant donné une réponse où une case n'a pas été cochée
     *   Quand on affiche de nouveau le formulaire avec cette réponse
     *   Alors la case n'est pas cochée
     */
    public function test_single_checkbox_not_checked_when_value_is_empty_string()
    {
        $fields = array(array('name' => 'candidat_male', 'field_type' => 'checkbox'));
        $html = '<input type="checkbox" name="candidat_male">';

        $out = $this->repopulate($html, $fields, array('candidat_male' => ''));

        $this->assertStringNotContainsString('checked', $out);
    }

    /**
     * Scénario: Chaque case d'une page retrouve son propre état
     *   Étant donné une réponse où deux cases sur trois ont été cochées
     *   Quand on affiche de nouveau le formulaire avec cette réponse
     *   Alors seules les deux cases choisies sont cochées
     */
    public function test_multiple_independently_named_checkboxes_are_each_repopulated_correctly()
    {
        // Reproduces the real attestation_de_fin_de_formation_spl-planeur shape: several
        // single-toggle checkbox fields on the same page, a mix of checked/unchecked.
        $fields = array(
            array('name' => 'instruction_15', 'field_type' => 'checkbox'),
            array('name' => 'dc_10', 'field_type' => 'checkbox'),
            array('name' => 'treuil', 'field_type' => 'checkbox'),
        );
        $html = '<input type="checkbox" name="instruction_15">'
            . '<input type="checkbox" name="dc_10">'
            . '<input type="checkbox" name="treuil">';

        $out = $this->repopulate($html, $fields, array('instruction_15' => 'on', 'dc_10' => 'on', 'treuil' => ''));

        $this->assertRegExp('/name="instruction_15"[^>]*checked/', $out);
        $this->assertRegExp('/name="dc_10"[^>]*checked/', $out);
        $this->assertNotRegExp('/name="treuil"[^>]*checked/', $out);
    }

    /**
     * Scénario: Une question à plusieurs réponses retrouve les réponses choisies
     *   Étant donné une question à deux réponses possibles dont une seule a été choisie
     *   Quand on affiche de nouveau le formulaire avec cette réponse
     *   Alors seule la réponse choisie est cochée
     */
    public function test_checkbox_group_with_array_value_still_works()
    {
        // Theoretical multi-value case (kept for backward compatibility): $value is an
        // array of checked option values, matched against each checkbox's own value=.
        $fields = array(array('name' => 'options', 'field_type' => 'checkbox'));
        $html = '<input type="checkbox" name="options" value="a">'
            . '<input type="checkbox" name="options" value="b">';

        $out = $this->repopulate($html, $fields, array('options' => array('b')));

        $this->assertNotRegExp('/value="a"[^>]*checked/', $out);
        $this->assertRegExp('/value="b"[^>]*checked/', $out);
    }
}
