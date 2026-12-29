<?php

/**
 * @feature Formulaires
 */

use PHPUnit\Framework\TestCase;

/**
 * PHPUnit Tests — Forms_renderer::scope_css().
 *
 * Reproduces the CSS pollution observed on forms_admin/submission_edit/3/2:
 * a form's own `global_css` was injected as-is (only `body` rewritten to
 * `.forms-public-root`), so any other bare selector (e.g. `.header`) also
 * matched unrelated GVV elements sharing the same class name. scope_css()
 * prefixes every selector with the form's scope class, except selectors
 * that deliberately use `:has(<scope class>)` to restyle their own
 * Bootstrap wrapper from the outside (full-page print layouts) — see
 * doc/design_notes/formulaires_css_isolation_design.md.
 */
class FormsRendererCssScopeTest extends TestCase
{
    private $renderer;

    protected function setUp(): void
    {
        require_once APPPATH . 'libraries/Forms_renderer.php';
        $this->renderer = new Forms_renderer();
    }

    private function scope($css, $scope_class = 'forms-public-root')
    {
        return $this->renderer->scope_css($css, $scope_class);
    }

    /**
     * Scénario: La présentation d'un formulaire ne s'applique qu'à lui
     *   Étant donné un formulaire dont la présentation règle la couleur de ses en-têtes
     *   Quand on prépare son affichage
     *   Alors ce réglage est limité au formulaire
     */
    public function test_bare_selector_is_prefixed_with_scope_class()
    {
        $out = $this->scope('.header { background: #1a3a5c; }');

        $this->assertStringContainsString('.forms-public-root .header', $out);
    }

    /**
     * Scénario: Les réglages généraux d'une présentation sont limités au formulaire
     *   Étant donné une présentation qui règle les marges de toute la page
     *   Quand on prépare l'affichage du formulaire
     *   Alors le réglage s'applique au formulaire et non à toute l'application
     */
    public function test_body_selector_becomes_scope_class()
    {
        $out = $this->scope('body { margin: 0; }');

        $this->assertStringContainsString('.forms-public-root {', $out);
        $this->assertStringNotContainsString('body {', $out);
    }

    /**
     * Scénario: Chaque élément d'un réglage commun est limité au formulaire
     *   Étant donné une présentation qui donne la même couleur à deux sortes de titres
     *   Quand on prépare l'affichage du formulaire
     *   Alors le réglage est limité au formulaire pour chacune d'elles
     */
    public function test_grouped_selectors_are_each_prefixed()
    {
        $out = $this->scope('h1, .title { color: red; }');

        $this->assertStringContainsString('.forms-public-root h1', $out);
        $this->assertStringContainsString('.forms-public-root .title', $out);
    }

    /**
     * Scénario: Un réglage visant volontairement le cadre du formulaire est respecté
     *   Étant donné une présentation qui retire la bordure autour du formulaire
     *   Quand on prépare l'affichage du formulaire
     *   Alors ce réglage est conservé tel quel
     */
    public function test_has_escape_hatch_targeting_scope_class_is_left_untouched()
    {
        $out = $this->scope('.card:has(.forms-public-root) { border: none; }');

        $this->assertStringContainsString('.card:has(.forms-public-root) {', $out);
        $this->assertStringNotContainsString('.forms-public-root .card:has', $out);
    }

    /**
     * Scénario: Les réglages d'impression sont limités au formulaire
     *   Étant donné une présentation avec des réglages réservés à l'impression
     *   Quand on prépare l'affichage du formulaire
     *   Alors ils restent réservés à l'impression
     *   Et ils ne s'appliquent qu'au formulaire
     */
    public function test_media_query_content_is_prefixed_but_wrapper_kept()
    {
        $out = $this->scope('@media print { .document { box-shadow: none; } }');

        $this->assertStringContainsString('@media print {', $out);
        $this->assertStringContainsString('.forms-public-root .document', $out);
    }

    /**
     * Scénario: Les animations d'un formulaire sont conservées
     *   Étant donné une présentation qui contient une animation
     *   Quand on prépare l'affichage du formulaire
     *   Alors l'animation est inchangée
     */
    public function test_keyframes_steps_are_not_prefixed()
    {
        $out = $this->scope('@keyframes fade { 0% { opacity: 0; } 100% { opacity: 1; } }');

        $this->assertStringContainsString('@keyframes fade { 0% { opacity: 0; } 100% { opacity: 1; } }', $out);
    }

    /**
     * Scénario: Un formulaire peut avoir un réglage distinct des autres formulaires
     *   Étant donné un formulaire qui porte une marque de présentation particulière
     *   Quand on prépare son affichage
     *   Alors ses réglages ne s'appliquent qu'aux formulaires portant cette marque
     */
    public function test_scope_class_with_css_scope_suffix_uses_compound_selector()
    {
        $out = $this->scope('.title { color: blue; }', 'forms-public-root myform');

        $this->assertStringContainsString('.forms-public-root.myform .title', $out);
    }

    /**
     * Scénario: Un réglage déjà limité au formulaire n'est pas modifié deux fois
     *   Étant donné une présentation dont un réglage vise déjà seulement le formulaire
     *   Quand on prépare l'affichage du formulaire
     *   Alors sa portée reste la même
     */
    public function test_already_scoped_selector_is_not_double_prefixed()
    {
        $out = $this->scope('.forms-public-root .title { color: blue; }');

        $this->assertStringNotContainsString('.forms-public-root .forms-public-root', $out);
    }

    /**
     * Scénario: L'en-tête d'une attestation ne modifie pas le bandeau de l'application
     *   Étant donné la présentation de l'attestation de formation ULM, qui colore son en-tête
     *   Quand on prépare l'affichage du formulaire
     *   Alors ce réglage est limité au formulaire
     */
    public function test_real_form_css_header_collision_is_fixed()
    {
        // Reproduces the exact rule from forms.global_css of the attestation_de_formation_ulm
        // form (id 3) that collided with GVV's own <h1 class="header"> page banner.
        $css = '.header { background: #1a3a5c; color: #fff; padding: 14px 20px 12px; }';

        $out = $this->scope($css);

        $this->assertStringContainsString('.forms-public-root .header', $out);
    }

    /**
     * Scénario: Un formulaire sans présentation propre ne règle rien
     *   Étant donné une présentation vide
     *   Quand on prépare l'affichage du formulaire
     *   Alors aucun réglage n'est produit
     */
    public function test_empty_css_returns_empty()
    {
        $this->assertSame('', $this->scope(''));
    }
}
