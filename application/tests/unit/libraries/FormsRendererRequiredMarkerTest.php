<?php

/**
 * @feature Formulaires
 */

use PHPUnit\Framework\TestCase;

/**
 * PHPUnit tests — Forms_renderer::inject_required_markers().
 *
 * A required field is marked with a red asterisk (`text-danger`, the same
 * convention already used by render_signature_widget()) at render time only —
 * the stored file itself is never mutated, same rewrite-only rationale as
 * rewrite_local_image_urls()/rewrite_shared_css_import().
 */
class FormsRendererRequiredMarkerTest extends TestCase
{
    private $renderer;

    protected function setUp(): void
    {
        require_once APPPATH . 'libraries/Forms_renderer.php';
        $this->renderer = new Forms_renderer();
    }

    /**
     * Scénario: Les champs obligatoires sont signalés par une étoile
     *   Étant donné un formulaire qui contient un champ obligatoire avec un libellé
     *   Quand on l'affiche
     *   Alors une étoile rouge suit le libellé
     */
    public function testRequiredFieldLabelGetsMarked()
    {
        $html = '<label for="nom">Nom</label><input type="text" id="nom" name="nom" required>';

        $out = $this->renderer->inject_required_markers($html);

        $this->assertStringContainsString(
            '<label for="nom">Nom <span class="text-danger">*</span></label>',
            $out
        );
    }

    /**
     * Scénario: Les champs facultatifs ne sont pas signalés
     *   Étant donné un formulaire qui contient un champ facultatif
     *   Quand on l'affiche
     *   Alors son libellé est inchangé
     */
    public function testOptionalFieldLabelIsLeftUntouched()
    {
        $html = '<label for="profession">Profession</label><input type="text" id="profession" name="profession">';

        $out = $this->renderer->inject_required_markers($html);

        $this->assertSame($html, $out);
    }

    /**
     * Scénario: Un champ obligatoire est signalé quelle que soit la façon de le déclarer
     *   Étant donné un champ déclaré obligatoire avec une autre écriture
     *   Quand on affiche le formulaire
     *   Alors une étoile rouge suit le libellé
     */
    public function testRequiredAttributeWithExplicitValueIsAlsoDetected()
    {
        $html = '<label for="nom">Nom</label><input type="text" id="nom" name="nom" required="required">';

        $out = $this->renderer->inject_required_markers($html);

        $this->assertStringContainsString('text-danger', $out);
    }

    /**
     * Scénario: Une case à cocher obligatoire est signalée après son texte
     *   Étant donné une case obligatoire suivie du texte « Lu et approuvé »
     *   Quand on affiche le formulaire
     *   Alors une étoile rouge suit le texte
     */
    public function testRequiredCheckboxWrappedByItsOwnLabelIsMarked()
    {
        $html = '<label for="lu_approuve">'
              . '<input type="checkbox" id="lu_approuve" name="lu_approuve" required>'
              . ' Lu et approuvé</label>';

        $out = $this->renderer->inject_required_markers($html);

        $this->assertStringContainsString(
            'Lu et approuvé <span class="text-danger">*</span></label>',
            $out
        );
    }

    /**
     * Scénario: Un champ sans lien avec son libellé n'est pas signalé
     *   Étant donné un champ obligatoire dont le libellé ne lui est pas rattaché
     *   Quand on affiche le formulaire
     *   Alors le formulaire est inchangé
     */
    public function testFieldWithoutIdIsNotMarked()
    {
        // No `id` on the input: nothing for a `for="..."` label to pair against.
        $html = '<label>Nom <span class="text-danger">*</span></label><input type="text" name="nom" required>';

        $out = $this->renderer->inject_required_markers($html);

        $this->assertSame($html, $out);
    }

    /**
     * Scénario: Un champ déjà signalé ne reçoit pas de seconde étoile
     *   Étant donné un champ obligatoire dont l'auteur a déjà ajouté l'étoile
     *   Quand on affiche le formulaire
     *   Alors une seule étoile suit le libellé
     */
    public function testAlreadyManuallyMarkedLabelIsNotDoubleMarked()
    {
        $html = '<label for="nom">Nom <span class="text-danger">*</span></label>'
              . '<input type="text" id="nom" name="nom" required>';

        $out = $this->renderer->inject_required_markers($html);

        $this->assertSame(1, substr_count($out, 'text-danger'));
    }

    /**
     * Scénario: Seul le champ obligatoire est signalé
     *   Étant donné un formulaire qui contient un champ obligatoire et un champ facultatif
     *   Quand on l'affiche
     *   Alors l'étoile suit le libellé du champ obligatoire
     *   Mais pas celui du champ facultatif
     */
    public function testLabelForUnrelatedFieldIsNotMarked()
    {
        $html = '<label for="nom">Nom</label><input type="text" id="nom" name="nom" required>'
              . '<label for="prenom">Prenom</label><input type="text" id="prenom" name="prenom">';

        $out = $this->renderer->inject_required_markers($html);

        $this->assertStringContainsString(
            '<label for="nom">Nom <span class="text-danger">*</span></label>',
            $out
        );
        $this->assertStringContainsString('<label for="prenom">Prenom</label>', $out);
    }

    /**
     * Scénario: Un formulaire sans champ obligatoire est inchangé
     *   Étant donné un formulaire dont aucun champ n'est obligatoire
     *   Quand on l'affiche
     *   Alors son contenu est inchangé
     */
    public function testHtmlWithoutRequiredIsReturnedUnchanged()
    {
        $html = '<label for="nom">Nom</label><input type="text" id="nom" name="nom">';

        $out = $this->renderer->inject_required_markers($html);

        $this->assertSame($html, $out);
    }

    /**
     * Scénario: Un champ obligatoire sans libellé ne reçoit pas d'étoile
     *   Étant donné un champ obligatoire sans libellé
     *   Quand on affiche le formulaire
     *   Alors son contenu est inchangé
     */
    public function testHtmlWithoutLabelIsReturnedUnchanged()
    {
        $html = '<input type="text" id="nom" name="nom" required>';

        $out = $this->renderer->inject_required_markers($html);

        $this->assertSame($html, $out);
    }
}
