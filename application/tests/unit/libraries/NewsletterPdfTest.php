<?php

/**
 * @feature Newsletter
 */

use PHPUnit\Framework\TestCase;

/**
 * Tests de la mise en forme PDF de la newsletter (Newsletter_pdf).
 *
 * Non-régression : une citation contenant une liste produisait un </p>
 * orphelin dans la cellule de l'encadré ; TCPDF abandonnait alors le rendu
 * et le PDF ne contenait que le bandeau et le début du texte.
 *
 * Mise en page : chaque section (titre de niveau 2) commence sur une
 * nouvelle page, sauf si elle tient entièrement sur la page en cours.
 */
class NewsletterPdfTest extends TestCase
{
    private const DRAFT = "# Veille – essai\n\nPériode : du 1er mars au 31 mars 1990.\n\n"
        . "> **BROUILLON v3 – NON VALIDÉ.** À relire.\n>\n> **Changements :**\n> - premier point\n> - second point\n>\n> **Rappels :**\n> - un rappel\n\n"
        . "> Citation externe\n>\n> > Citation interne\n\n"
        . "> **Commentaire du DTO :** le plafond à 400 ft suffit\n\n"
        . "## 1. Rubrique\n\n### Article\n\nTexte de l'article ✈ 🛩\n\n| a | b |\n|---|---|\n| 1 | 2 |\n";

    private $pdf;

    protected function setUp(): void
    {
        if (!function_exists('log_message')) {
            function log_message($level, $message) {}
        }
        require_once APPPATH . 'libraries/Newsletter_pdf.php';
        $this->pdf = new Newsletter_pdf();
    }

    /**
     * Scénario: Les citations et les commentaires sont mis en valeur dans la newsletter
     *   Étant donné un brouillon qui contient une citation et un commentaire
     *   Quand on prépare sa mise en page
     *   Alors la citation est présente et le commentaire a sa couleur
     *   Et le titre n'est pas répété et les symboles non imprimables sont retirés
     */
    public function test_quotes_become_balanced_cells(): void
    {
        $html = $this->pdf->html(self::DRAFT, array('comment_labels' => array('Commentaire du DTO')));
        $this->assertStringNotContainsString('<blockquote', $html);
        $this->assertStringNotContainsString('Veille – essai', $html, 'le titre figure dans le bandeau');
        $this->assertStringNotContainsString('🛩', $html);

        preg_match_all('#<td[^>]*>(.*?)</td>#s', $html, $cells);
        foreach ($cells[1] as $cell) {
            $this->assertSame(substr_count($cell, '<p>'), substr_count($cell, '</p>'), $cell);
        }
        $this->assertStringContainsString('Citation interne', $html);
        $this->assertStringContainsString(Newsletter_pdf::COMMENT_BG, $html);
    }

    /**
     * Scénario: Un brouillon de newsletter est mis en page en PDF
     *   Étant donné un brouillon avec des citations, des listes et des commentaires
     *   Quand on produit son PDF
     *   Alors un document PDF est obtenu sans erreur de mise en page
     */
    public function test_render_goes_through_the_whole_document(): void
    {
        // Un avertissement de TCPDF (balise mal formée) fait échouer ce test
        $out = $this->pdf->render(self::DRAFT, 'Veille – essai', array('club' => 'Club', 'period' => 'mars 1990', 'badge' => 'Brouillon v3'));
        $this->assertStringStartsWith('%PDF-', $out);
        $this->assertGreaterThan(5000, strlen($out));
    }

    /**
     * @feature Newsletter
     * Scénario: Les images du brouillon figurent dans le PDF quand les fichiers du club sont hors du site web
     *   Étant donné un brouillon de newsletter illustré d'une photo et d'un dessin
     *   Et des fichiers du club rangés en dehors du répertoire publié par le serveur web
     *   Quand le PDF du brouillon est produit
     *   Alors le PDF est complet
     *   Et la photo y figure
     */
    public function test_images_outside_web_root_are_embedded(): void
    {
        $dir = sys_get_temp_dir() . '/gvv_nl_pdf_' . getmypid();
        @mkdir($dir . '/img', 0700, true);
        $png = imagecreatetruecolor(120, 80);
        imagefill($png, 0, 0, imagecolorallocate($png, 30, 90, 160));
        imagepng($png, $dir . '/img/photo.png');
        file_put_contents($dir . '/img/dessin.svg',
            '<svg xmlns="http://www.w3.org/2000/svg" width="100" height="40"><rect width="100" height="40" fill="#c33"/></svg>');
        $document_root = $_SERVER['DOCUMENT_ROOT'] ?? null;
        $_SERVER['DOCUMENT_ROOT'] = dirname(APPPATH);
        try {
            $markdown = self::DRAFT . "\n![Photo](img/photo.png)\n\n![Dessin](img/dessin.svg)\n";
            $out = $this->pdf->render($markdown, 'Veille – essai', array('image_dir' => $dir . '/img'));
            $this->assertStringStartsWith('%PDF-', $out);
            $this->assertStringContainsString('/Subtype /Image', $out);
        } finally {
            if ($document_root === null) {
                unset($_SERVER['DOCUMENT_ROOT']);
            } else {
                $_SERVER['DOCUMENT_ROOT'] = $document_root;
            }
            array_map('unlink', glob($dir . '/img/*'));
            @rmdir($dir . '/img');
            @rmdir($dir);
        }
    }

    private static function section(string $title, int $paragraphs): string
    {
        return "## $title\n\n" . str_repeat("Paragraphe de texte assez long pour occuper deux lignes dans la page du PDF de la newsletter de veille, sans plus.\n\n", $paragraphs);
    }

    /**
     * Scénario: Les rubriques courtes partagent la même page
     *   Étant donné une newsletter de trois rubriques courtes
     *   Quand on produit son PDF
     *   Alors les trois rubriques sont sur la première page
     */
    public function test_short_sections_share_a_page(): void
    {
        $this->pdf->render("# T\n\n" . self::section('1. Un', 2) . self::section('2. Deux', 2) . self::section('3. Trois', 2), 'T');
        $this->assertSame(array(1, 1, 1), $this->pdf->section_pages);
    }

    /**
     * Scénario: Une rubrique qui ne tient pas dans la page commence sur la suivante
     *   Étant donné une rubrique trop longue pour la place restante mais qui tient sur une page
     *   Quand on produit le PDF de la newsletter
     *   Alors elle commence en haut de la page suivante
     */
    public function test_section_that_does_not_fit_starts_on_a_new_page(): void
    {
        // La section 2 tient sur une page entière, mais pas dans la place laissée par la section 1
        $this->pdf->render("# T\n\n" . self::section('1. Un', 12) . self::section('2. Deux', 14) . self::section('3. Trois', 1), 'T');
        $this->assertSame(array(1, 2, 2), $this->pdf->section_pages);
    }

    /**
     * Scénario: Une rubrique plus longue qu'une page commence en haut de page et se poursuit
     *   Étant donné une rubrique plus longue qu'une page entière
     *   Quand on produit le PDF de la newsletter
     *   Alors elle commence sur une nouvelle page
     *   Et la rubrique qui la suit se trouve plus loin que la deuxième page
     */
    public function test_section_longer_than_a_page_starts_at_top_and_continues(): void
    {
        $this->pdf->render("# T\n\n" . self::section('1. Un', 2) . self::section('2. Long', 70) . self::section('3. Trois', 1), 'T');
        $this->assertSame(2, $this->pdf->section_pages[1]);
        $this->assertGreaterThan(2, $this->pdf->section_pages[2]);
    }
}
