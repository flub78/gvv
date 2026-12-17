<?php

use PHPUnit\Framework\TestCase;

/**
 * @feature Configuration
 *
 * Vignettes rondes de la bannière, fabriquées à partir des images déposées.
 * Tous les fichiers sont temporaires.
 */
class BanniereClubTest extends TestCase
{
    private $dir;

    protected function setUp(): void
    {
        require_once APPPATH . 'libraries/Banniere_club.php';
        $this->dir = sys_get_temp_dir() . '/gvv_banniere_' . uniqid();
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir . '/*'));
        rmdir($this->dir);
    }

    /** Image de la taille donnée : fond, puis rectangles [x, y, l, h, couleur] */
    private function image($l, $h, $fond, $rectangles = array())
    {
        $image = imagecreatetruecolor($l, $h);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefilledrectangle($image, 0, 0, $l, $h, $fond);
        foreach ($rectangles as $r) {
            imagefilledrectangle($image, $r[0], $r[1], $r[0] + $r[2] - 1, $r[1] + $r[3] - 1, $r[4]);
        }
        return $image;
    }

    private function vignette($source)
    {
        $destination = $this->dir . '/vignette.jpg';
        $this->assertTrue(Banniere_club::vignette($source, $destination));
        $this->assertSame(
            array(Banniere_club::COTE_VIGNETTE, Banniere_club::COTE_VIGNETTE),
            array_slice(getimagesize($destination), 0, 2));
        return imagecreatefromjpeg($destination);
    }

    private function assertCouleur($attendue, $image, $x, $y, $message)
    {
        $c = imagecolorsforindex($image, imagecolorat($image, $x, $y));
        foreach (array('red' => 16, 'green' => 8, 'blue' => 0) as $nom => $decalage) {
            $this->assertEqualsWithDelta(($attendue >> $decalage) & 0xFF, $c[$nom], 25, "$message ($nom)");
        }
    }

    /**
     * Scénario: Une photo est recadrée sur son centre
     *   Étant donné une photo plus large que haute
     *   Quand elle est choisie pour la bannière
     *   Alors la vignette montre le centre de la photo, sans la déformer
     *   Et les côtés de la photo n'y figurent pas
     */
    public function testPhotoIsCroppedToItsCentre()
    {
        $source = $this->dir . '/photo.jpg';
        imagejpeg($this->image(900, 300, 0x0000FF, array(array(300, 0, 300, 300, 0xFF0000))), $source, 95);

        $vignette = $this->vignette($source);
        $this->assertCouleur(0xFF0000, $vignette, 5, 80, 'bord gauche');
        $this->assertCouleur(0xFF0000, $vignette, 80, 80, 'centre');
        $this->assertCouleur(0xFF0000, $vignette, 154, 80, 'bord droit');
    }

    /**
     * Scénario: Un logo rectangulaire à fond transparent est montré en entier
     *   Étant donné un logo plus large que haut, à fond transparent
     *   Quand il est choisi pour la bannière
     *   Alors ses deux extrémités sont visibles dans le rond
     *   Et le fond est blanc
     */
    public function testTransparentLogoIsShownInFull()
    {
        $source = $this->dir . '/logo.png';
        imagepng($this->image(800, 400, 127 << 24, array(
            array(0, 150, 100, 100, 0xFF0000),
            array(100, 150, 600, 100, 0x00FF00),
            array(700, 150, 100, 100, 0x0000FF),
        )), $source);

        $vignette = $this->vignette($source);
        $this->assertCouleur(0xFF0000, $vignette, 14, 80, 'extrémité gauche');
        $this->assertCouleur(0x00FF00, $vignette, 80, 80, 'centre');
        $this->assertCouleur(0x0000FF, $vignette, 145, 80, 'extrémité droite');
        $this->assertCouleur(0xFFFFFF, $vignette, 80, 20, 'fond');
    }

    /**
     * Scénario: Un logo blanc à fond transparent reste visible
     *   Étant donné un logo blanc à fond transparent
     *   Quand il est choisi pour la bannière
     *   Alors il est blanc sur un fond sombre
     */
    public function testWhiteLogoIsShownOnDarkBackground()
    {
        $source = $this->dir . '/blanc.png';
        imagepng($this->image(400, 400, 127 << 24, array(array(100, 150, 200, 100, 0xFFFFFF))), $source);

        $vignette = $this->vignette($source);
        $this->assertCouleur(0xFFFFFF, $vignette, 80, 80, 'logo');
        $this->assertCouleur(0x343A40, $vignette, 80, 10, 'fond');
    }

    /**
     * Scénario: La taille des photos acceptées suit la mémoire du serveur
     *   Étant donné un serveur dont la mémoire est limitée
     *   Quand on choisit une photo qu'il ne pourrait pas traiter
     *   Alors elle fait partie des images refusées
     *   Mais une photo de téléphone courante est acceptée si la mémoire suffit
     */
    public function testAcceptedSizeFollowsServerMemory()
    {
        $mo = 1024 * 1024;
        $photo = 4000 * 3000;
        $this->assertLessThan($photo, Banniere_club::points_max(64 * $mo, 10 * $mo));
        $this->assertGreaterThan($photo, Banniere_club::points_max(128 * $mo, 10 * $mo));
        $this->assertSame(0, Banniere_club::points_max(16 * $mo, 10 * $mo));
        $this->assertSame(Banniere_club::PIXELS_MAX, Banniere_club::points_max(-1, 10 * $mo));
    }

    /**
     * Scénario: Une photo de téléphone est affichée à l'endroit
     *   Étant donné une photo prise avec un téléphone tenu droit, enregistrée couchée
     *   Quand elle est choisie pour la bannière
     *   Alors le haut de la photo est en haut de la vignette
     */
    public function testPhonePhotoIsUpright()
    {
        if (!function_exists('exif_read_data')) {
            $this->markTestSkipped('Extension exif absente');
        }
        $source = $this->dir . '/telephone.jpg';
        // Le haut de la scène est à gauche de l'image enregistrée
        imagejpeg($this->image(400, 400, 0x00FF00, array(array(0, 0, 200, 400, 0x0000FF))), $source, 95);
        $jpeg = file_get_contents($source);
        $exif = "Exif\0\0MM\0\x2A\0\0\0\x08\0\x01" . "\x01\x12\0\x03\0\0\0\x01\0\x06\0\0" . "\0\0\0\0";
        file_put_contents($source, substr($jpeg, 0, 2) . "\xFF\xE1" . pack('n', strlen($exif) + 2)
            . $exif . substr($jpeg, 2));
        $this->assertSame(6, exif_read_data($source)['Orientation']);

        $vignette = $this->vignette($source);
        $this->assertCouleur(0x0000FF, $vignette, 80, 20, 'haut');
        $this->assertCouleur(0x00FF00, $vignette, 80, 140, 'bas');
    }

    /**
     * Scénario: Un fichier qui n'est pas une image est refusé
     *   Étant donné un fichier texte présenté comme une image
     *   Quand il est choisi pour la bannière
     *   Alors il est refusé
     *   Et aucune vignette n'est créée
     */
    public function testUnreadableFileIsRefused()
    {
        $source = $this->dir . '/faux.png';
        file_put_contents($source, 'ceci est un texte');
        $this->assertFalse(Banniere_club::vignette($source, $this->dir . '/v.jpg'));
        $this->assertFileNotExists($this->dir . '/v.jpg');
    }
}
