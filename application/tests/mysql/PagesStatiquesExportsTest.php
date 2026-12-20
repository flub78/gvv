<?php

use PHPUnit\Framework\TestCase;

/**
 * @feature Pages statiques
 *
 * Exports d'une page statique : archive (markdown, images, description) et
 * PDF (texte et images). Les pages et leurs images sont créées et
 * supprimées par chaque test.
 */
class PagesStatiquesExportsTest extends TestCase
{
    private $CI;
    private $lib;
    private $pages = array();
    private $temporaires = array();

    protected function setUp(): void
    {
        $this->CI = &get_instance();
        $this->CI->load->model('pages_model');
        $this->CI->load->library('pages_statiques');
        $this->lib = $this->CI->pages_statiques;
    }

    protected function tearDown(): void
    {
        foreach ($this->pages as $page) {
            $this->lib->supprimer_page($page);
        }
        foreach ($this->temporaires as $f) {
            if (is_file($f)) {
                unlink($f);
            }
        }
    }

    private function page($markdown, $titre = 'Consignes hangar')
    {
        $slug = 'test-export-' . uniqid();
        $id = $this->CI->pages_model->create(array(
            'slug' => $slug, 'titre' => $titre, 'markdown' => $markdown,
            'etat' => 'publiee', 'acces' => 'public',
        ));
        $page = $this->CI->pages_model->get_by_slug($slug);
        $this->pages[] = $page;
        return $page;
    }

    /**
     * Joint à la page une image PNG unie de la taille donnée.
     */
    private function joindre(array $page, $nom, $largeur = 40, $hauteur = 30)
    {
        $img = imagecreatetruecolor($largeur, $hauteur);
        imagefill($img, 0, 0, imagecolorallocate($img, 200, 30, 30));
        $tmp = tempnam(sys_get_temp_dir(), 'gvv-test-');
        $this->temporaires[] = $tmp;
        imagepng($img, $tmp);
        $res = $this->lib->ajouter_image($page, $tmp, $nom);
        $this->assertSame($nom, $res['nom']);
        return file_get_contents($tmp);
    }

    /**
     * Scénario: L'archive d'une page contient son texte, ses images et sa description
     *   Étant donné une page illustrée de deux images, dont le titre comporte des accents
     *   Quand un lecteur télécharge son archive
     *   Alors l'archive contient le texte de la page, nommé d'après son adresse
     *   Et les deux images, à côté du texte, identiques aux images jointes
     *   Et une description qui donne le format, le titre et l'adresse de la page
     *   Et rien d'autre
     */
    public function testArchive_ContenuAPlat()
    {
        $markdown = "# Hangar\n\n![Plan](plan.png)\n\n![Porte](porte.png)\n";
        $page = $this->page($markdown, 'Consignes du hangar — été');
        $plan = $this->joindre($page, 'plan.png');
        $porte = $this->joindre($page, 'porte.png', 20, 20);

        $fichier = $this->lib->archive($page);
        $this->temporaires[] = $fichier;
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($fichier));

        $noms = array();
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $noms[] = $zip->getNameIndex($i);
        }
        sort($noms);
        $attendus = array($page['slug'] . '.md', 'page.json', 'plan.png',
            'porte.png');
        sort($attendus);
        $this->assertSame($attendus, $noms);
        $this->assertSame($markdown, $zip->getFromName($page['slug'] . '.md'));
        $this->assertSame($plan, $zip->getFromName('plan.png'));
        $this->assertSame($porte, $zip->getFromName('porte.png'));

        $description = json_decode($zip->getFromName('page.json'), TRUE);
        $this->assertSame('gvv-page', $description['format']);
        $this->assertSame(1, $description['version']);
        $this->assertSame('Consignes du hangar — été', $description['titre']);
        $this->assertSame($page['slug'], $description['slug']);
        $zip->close();
    }

    /**
     * Scénario: L'archive d'une page sans image ne contient que son texte et sa description
     *   Étant donné une page sans image jointe
     *   Quand un lecteur télécharge son archive
     *   Alors l'archive contient le texte de la page et sa description
     */
    public function testArchive_SansImage()
    {
        $page = $this->page("Texte seul.\n");

        $fichier = $this->lib->archive($page);
        $this->temporaires[] = $fichier;
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($fichier));
        $this->assertSame(2, $zip->numFiles);
        $this->assertSame("Texte seul.\n",
            $zip->getFromName($page['slug'] . '.md'));
        $zip->close();
    }

    /**
     * Scénario: Le PDF d'une page contient ses images
     *   Étant donné une page qui cite deux images jointes, dont une très large
     *   Quand un lecteur télécharge la page en PDF
     *   Alors le document contient les deux images
     *   Et la grande image est réduite à la largeur de la page
     */
    public function testPdf_ContientLesImages()
    {
        $page = $this->page("# Hangar\n\n![Plan](plan.png)\n\n![Vue](vue.png)\n");
        $this->joindre($page, 'plan.png');
        $this->joindre($page, 'vue.png', 1600, 400);

        $pdf = $this->lib->pdf($page);

        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertSame(2, preg_match_all('#/Subtype\s*/Image#', $pdf));
        $html = $this->lib->rendu_pdf($page);
        $this->assertStringContainsString('width="'
            . Pages_statiques::PDF_LARGEUR_MAX . '" height="125"', $html);
    }

    /**
     * Scénario: Le PDF ignore les images qu'il ne peut pas inclure
     *   Étant donné une page qui cite une image jointe absente et une image d'un autre site
     *   Quand un lecteur télécharge la page en PDF
     *   Alors le document est produit avec le texte
     *   Et sans image
     */
    public function testPdf_ImagesAbsentesOuExternes()
    {
        $page = $this->page("Texte du hangar.\n\n![Absente](absente.png)\n\n"
            . "![Ailleurs](https://example.com/photo.png)\n");

        $pdf = $this->lib->pdf($page);

        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertSame(0, preg_match_all('#/Subtype\s*/Image#', $pdf));
        $this->assertStringNotContainsString('example.com',
            $this->lib->rendu_pdf($page));
    }

    /**
     * Scénario: Les cases à cocher de la page restent cochables dans le PDF
     *   Étant donné une page avec une liste de deux cases, dont une cochée
     *   Quand un lecteur télécharge la page en PDF
     *   Alors le document contient deux cases à cocher, la seconde cochée
     */
    public function testPdf_CasesACocher()
    {
        $page = $this->page("- [ ] Pièce d'identité\n- [x] Tenue adaptée\n");

        $html = $this->lib->rendu_pdf($page);

        $this->assertSame(2, substr_count($html, 'type="checkbox"'));
        $this->assertSame(1, substr_count($html, 'checked="checked"'));
        $this->assertStringStartsWith('%PDF', $this->lib->pdf($page));
    }
}
