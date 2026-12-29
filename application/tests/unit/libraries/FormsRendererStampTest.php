<?php

/**
 * @feature Formulaires
 */

use PHPUnit\Framework\TestCase;

/**
 * PHPUnit Tests — Forms_renderer::inject_stamp() (Lot 17 / EF19, tampon de l'association).
 */
class FormsRendererStampTest extends TestCase
{
    private $renderer;
    private $uri = 'data:image/png;base64,AAAA';

    protected function setUp(): void
    {
        require_once APPPATH . 'libraries/Forms_renderer.php';
        $this->renderer = new Forms_renderer();
    }

    /**
     * Scénario: Un formulaire qui ne prévoit pas de tampon est inchangé
     *   Étant donné un formulaire sans emplacement de tampon
     *   Quand on y appose le tampon du club
     *   Alors son contenu est inchangé
     */
    public function test_html_without_stamp_widget_is_untouched()
    {
        $html = '<p>Texte</p><div data-gvv-type="signature" data-gvv-name="sig">Signature</div>';
        $this->assertSame($html, $this->renderer->inject_stamp($html, $this->uri));
    }

    /**
     * Scénario: Le tampon remplace son emplacement réservé
     *   Étant donné un formulaire qui réserve un emplacement au tampon
     *   Quand on y appose le tampon du club
     *   Alors le tampon apparaît à la place et à la taille prévues
     *   Et l'illustration et le texte provisoires disparaissent
     */
    public function test_placeholder_is_replaced_by_stamp_image_and_div_style_kept()
    {
        $html = '<div style="position:relative"><div data-gvv-type="stamp" style="position:absolute; right:0; width:4cm">'
              . '<img src="/assets/images/forms-widgets/stamp-placeholder.svg" alt="Tampon"> Tampon de l\'association</div></div>';

        $out = $this->renderer->inject_stamp($html, $this->uri);

        $this->assertStringContainsString('src="' . $this->uri . '"', $out);
        $this->assertStringContainsString('position:absolute; right:0; width:4cm', $out);
        $this->assertStringNotContainsString('stamp-placeholder.svg', $out);
        $this->assertStringNotContainsString('Tampon de l', $out);
    }

    /**
     * Scénario: Sans tampon enregistré, l'emplacement reste vide
     *   Étant donné un formulaire qui réserve un emplacement au tampon
     *   Quand on l'affiche alors que le club n'a pas de tampon
     *   Alors l'illustration et le texte provisoires disparaissent
     */
    public function test_without_stamp_the_widget_is_emptied()
    {
        $html = '<div data-gvv-type="stamp"><img src="/assets/images/forms-widgets/stamp-placeholder.svg"> Tampon</div>';

        $out = $this->renderer->inject_stamp($html, null);

        $this->assertStringNotContainsString('<img', $out);
        $this->assertStringNotContainsString('Tampon', $out);
        $this->assertStringContainsString('data-gvv-type="stamp"', $out);
    }

    /**
     * Scénario: Le tampon est apposé à tous les emplacements prévus
     *   Étant donné un formulaire qui réserve deux emplacements au tampon
     *   Quand on y appose le tampon du club
     *   Alors le tampon apparaît aux deux emplacements
     *   Et le texte accentué du formulaire est conservé
     */
    public function test_every_stamp_widget_is_replaced_and_type_is_case_insensitive()
    {
        $html = '<div data-gvv-type="stamp">A</div><p>é</p><div data-gvv-type="STAMP">B</div>';

        $out = $this->renderer->inject_stamp($html, $this->uri);

        $this->assertSame(2, substr_count($out, $this->uri));
        $this->assertStringContainsString('é', $out, 'UTF-8 text must survive the DOM round-trip.');
    }
}
