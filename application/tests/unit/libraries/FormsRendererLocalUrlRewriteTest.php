<?php

/**
 * @feature Formulaires
 */

use PHPUnit\Framework\TestCase;

/**
 * PHPUnit tests — Forms_renderer::rewrite_local_image_urls() /
 * rewrite_shared_css_import() (Lot 2-quater).
 *
 * A form's stored page/style.css always references its own images
 * (`images/{file}`) and shared resources (`.commun/style.css`,
 * `.commun/images/{file}`) by a plain relative path — never a GVV route —
 * so the file stays openable in a browser (`file://`) and portable across
 * installations. These two methods rewrite that convention into the actual
 * serving route at render time, never mutating the stored file itself. See
 * "Ressources locales et partagées" in doc/design_notes/formulaires_sync_fichiers_design.md.
 */
class FormsRendererLocalUrlRewriteTest extends TestCase
{
    private $renderer;

    protected function setUp(): void
    {
        require_once APPPATH . 'libraries/Forms_renderer.php';
        $this->renderer = new Forms_renderer();

        global $CI;
        $CI->config->set_item('base_url', 'http://gvv.net/');
        $CI->config->set_item('index_page', '');
    }

    // -------------------------------------------------------------------
    // rewrite_local_image_urls()
    // -------------------------------------------------------------------

    /**
     * Scénario: Une image propre à un formulaire s'affiche en ligne
     *   Étant donné un formulaire qui contient l'une de ses propres images
     *   Quand on l'affiche en ligne
     *   Alors l'image est fournie par l'application pour ce formulaire
     */
    public function testOwnFormImageIsRewrittenToImageRoute()
    {
        $html = '<img src="images/logo.jpg" alt="Logo">';

        $out = $this->renderer->rewrite_local_image_urls($html, 'mon-formulaire');

        $this->assertSame(
            '<img src="http://gvv.net/forms_public/image/mon-formulaire/logo.jpg" alt="Logo">',
            $out
        );
    }

    /**
     * Scénario: Une image commune s'affiche dans un formulaire
     *   Étant donné un formulaire qui contient une image commune au club
     *   Quand on l'affiche en ligne
     *   Alors l'image est fournie par l'application depuis l'espace commun
     */
    public function testSharedImageIsRewrittenToSharedImageRoute()
    {
        $html = '<img src=".commun/images/logo-club.jpg" alt="Club">';

        $out = $this->renderer->rewrite_local_image_urls($html, 'mon-formulaire');

        $this->assertSame(
            '<img src="http://gvv.net/forms_public/shared_image/logo-club.jpg" alt="Club">',
            $out
        );
    }

    /**
     * Scénario: Une image s'affiche quelle que soit la façon de l'écrire
     *   Étant donné un formulaire où l'image est désignée avec une autre sorte de guillemets
     *   Quand on l'affiche en ligne
     *   Alors l'image est fournie par l'application
     */
    public function testSingleQuotedSrcIsAlsoRewritten()
    {
        $html = "<img src='images/logo.jpg'>";

        $out = $this->renderer->rewrite_local_image_urls($html, 'mon-formulaire');

        $this->assertSame("<img src='http://gvv.net/forms_public/image/mon-formulaire/logo.jpg'>", $out);
    }

    /**
     * Scénario: Une image d'un autre site est conservée
     *   Étant donné un formulaire qui contient une image d'un autre site
     *   Quand on l'affiche en ligne
     *   Alors l'adresse de l'image est inchangée
     */
    public function testAbsoluteUrlIsLeftUntouched()
    {
        $html = '<img src="https://exemple.fr/logo.jpg">';

        $out = $this->renderer->rewrite_local_image_urls($html, 'mon-formulaire');

        $this->assertSame($html, $out);
    }

    /**
     * Scénario: Une image de l'application est conservée
     *   Étant donné un formulaire qui contient une illustration fournie par l'application
     *   Quand on l'affiche en ligne
     *   Alors l'adresse de l'image est inchangée
     */
    public function testRootRelativeUrlIsLeftUntouched()
    {
        $html = '<img src="/assets/images/forms-widgets/signature-placeholder.svg">';

        $out = $this->renderer->rewrite_local_image_urls($html, 'mon-formulaire');

        $this->assertSame($html, $out);
    }

    /**
     * Scénario: Une image incluse dans la page est conservée
     *   Étant donné un formulaire dont l'image est incluse directement dans la page
     *   Quand on l'affiche en ligne
     *   Alors l'image est inchangée
     */
    public function testDataUriIsLeftUntouched()
    {
        $html = '<img src="data:image/png;base64,iVBORw0KGgo=">';

        $out = $this->renderer->rewrite_local_image_urls($html, 'mon-formulaire');

        $this->assertSame($html, $out);
    }

    /**
     * Scénario: Une image rangée ailleurs n'est pas reprise
     *   Étant donné un formulaire qui désigne une image hors des emplacements prévus
     *   Quand on l'affiche en ligne
     *   Alors l'adresse de l'image est inchangée
     */
    public function testUnrelatedRelativePathIsLeftUntouched()
    {
        $html = '<img src="autre-dossier/logo.jpg">';

        $out = $this->renderer->rewrite_local_image_urls($html, 'mon-formulaire');

        $this->assertSame($html, $out);
    }

    /**
     * Scénario: Un formulaire sans image est inchangé
     *   Étant donné un formulaire qui ne contient que du texte
     *   Quand on l'affiche en ligne
     *   Alors son contenu est inchangé
     */
    public function testHtmlWithoutImgTagIsReturnedUnchanged()
    {
        $html = '<p>Aucune image ici.</p>';

        $this->assertSame($html, $this->renderer->rewrite_local_image_urls($html, 'mon-formulaire'));
    }

    /**
     * Scénario: Un formulaire peut mélanger images propres, communes et externes
     *   Étant donné un formulaire qui contient une image de chaque sorte
     *   Quand on l'affiche en ligne
     *   Alors l'image propre et l'image commune sont fournies par l'application
     *   Et l'image externe garde son adresse
     */
    public function testMultipleImagesWithMixedConventionsAreAllRewritten()
    {
        $html = '<img src="images/a.jpg"><img src=".commun/images/b.jpg"><img src="https://ext.example/c.jpg">';

        $out = $this->renderer->rewrite_local_image_urls($html, 'code123');

        $this->assertStringContainsString('src="http://gvv.net/forms_public/image/code123/a.jpg"', $out);
        $this->assertStringContainsString('src="http://gvv.net/forms_public/shared_image/b.jpg"', $out);
        $this->assertStringContainsString('src="https://ext.example/c.jpg"', $out);
    }

    // -------------------------------------------------------------------
    // rewrite_shared_css_import()
    // -------------------------------------------------------------------

    /**
     * Scénario: Un formulaire peut reprendre la présentation commune
     *   Étant donné un formulaire qui reprend la présentation commune et y ajoute la sienne
     *   Quand on l'affiche en ligne
     *   Alors la présentation commune est fournie par l'application
     *   Et les réglages propres au formulaire sont conservés
     */
    public function testSharedCssImportIsRewrittenToSharedCssRoute()
    {
        $css = '@import url(".commun/style.css");' . "\n.forms-public-root h1 { color: red; }";

        $out = $this->renderer->rewrite_shared_css_import($css);

        $this->assertStringContainsString('@import url("http://gvv.net/forms_public/shared_css");', $out);
        $this->assertStringContainsString('.forms-public-root h1 { color: red; }', $out);
    }

    /**
     * Scénario: Une présentation qui ne reprend rien est inchangée
     *   Étant donné un formulaire qui n'utilise que sa propre présentation
     *   Quand on l'affiche en ligne
     *   Alors sa présentation est inchangée
     */
    public function testCssWithoutSharedImportIsReturnedUnchanged()
    {
        $css = '.forms-public-root h1 { color: red; }';

        $this->assertSame($css, $this->renderer->rewrite_shared_css_import($css));
    }

    /**
     * Scénario: Une présentation reprise d'un autre site est conservée
     *   Étant donné un formulaire qui utilise une police fournie par un autre site
     *   Quand on l'affiche en ligne
     *   Alors son adresse est inchangée
     */
    public function testExternalImportIsLeftUntouched()
    {
        $css = "@import url('https://fonts.googleapis.com/css2?family=Caveat');";

        $this->assertSame($css, $this->renderer->rewrite_shared_css_import($css));
    }
}
