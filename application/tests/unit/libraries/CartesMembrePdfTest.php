<?php

use PHPUnit\Framework\TestCase;

require_once APPPATH . 'libraries/Cartes_membre_pdf.php';

/**
 * Carte PDF qui garde les images insérées au lieu de les composer.
 */
class Cartes_membre_pdf_espion extends Cartes_membre_pdf
{
    public $images = array();

    public function Image($file, $x = null, $y = null, $w = 0, $h = 0,
        $type = '', $link = '', $align = '', $resize = false, $dpi = 300,
        $palign = '', $ismask = false, $imgmask = false, $border = 0,
        $fitbox = false, $hidden = false, $fitonpage = false, $alt = false,
        $altimgs = array())
    {
        $this->images[] = $file;
    }
}

/**
 * @feature Cartes de membre
 *
 * Photo du membre sur la carte. Tous les fichiers sont temporaires.
 */
class CartesMembrePdfTest extends TestCase
{
    private $dir;

    protected function setUp(): void
    {
        if (!function_exists('exif_read_data')) {
            $this->markTestSkipped('Extension exif absente');
        }
        $this->dir = sys_get_temp_dir() . '/gvv_carte_pdf_' . uniqid();
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        if ($this->dir && is_dir($this->dir)) {
            array_map('unlink', glob($this->dir . '/*'));
            rmdir($this->dir);
        }
    }

    /**
     * JPEG couché (paysage) : moitié gauche rouge, moitié droite bleue, avec
     * l'orientation EXIF 6 (« tourner de 90° vers la droite pour afficher »),
     * comme une photo prise au téléphone tenu en hauteur.
     */
    private function photo_telephone()
    {
        $image = imagecreatetruecolor(80, 60);
        imagefilledrectangle($image, 0, 0, 39, 59, 0xFF0000);
        imagefilledrectangle($image, 40, 0, 79, 59, 0x0000FF);
        ob_start();
        imagejpeg($image, null, 95);
        $jpeg = ob_get_clean();
        $exif = "Exif\0\0MM\0\x2A\0\0\0\x08\0\x01"
            . "\x01\x12\0\x03\0\0\0\x01\0\x06\0\0" . "\0\0\0\0";
        $source = $this->dir . '/photo.png';
        file_put_contents($source, substr($jpeg, 0, 2) . "\xFF\xE1"
            . pack('n', strlen($exif) + 2) . $exif . substr($jpeg, 2));
        $this->assertSame(6, exif_read_data($source)['Orientation']);
        return $source;
    }

    private function couleur($image, $x, $y)
    {
        $c = imagecolorsforindex($image, imagecolorat($image, $x, $y));
        return $c['red'] > $c['blue'] ? 'rouge' : 'bleu';
    }

    /**
     * Scénario: Une photo prise au téléphone tenu en hauteur reste debout
     *   Étant donné un membre dont la photo a été prise au téléphone en portrait
     *   Et qu'elle apparaît en portrait dans la liste des membres
     *   Quand sa carte de membre est générée
     *   Alors la photo apparaît en portrait sur la carte
     *   Et le haut de la photo est bien en haut
     */
    public function testPhoneJpegIsUprightOnCard()
    {
        $pdf = new Cartes_membre_pdf_espion();
        $methode = new ReflectionMethod('Cartes_membre_pdf',
            'render_photo_cropped');

        $methode->invoke($pdf, $this->photo_telephone(), 0, 0, 20, 25);

        $this->assertCount(1, $pdf->images);
        $data = substr($pdf->images[0], 1);
        $image = imagecreatefromstring($data);
        $l = imagesx($image);
        $h = imagesy($image);
        $this->assertGreaterThan($l, $h, 'photo en portrait');
        // Debout, la moitié gauche de la photo couchée passe en haut
        $this->assertSame('rouge', $this->couleur_au_milieu($image, $l, 4));
        $this->assertSame('bleu', $this->couleur_au_milieu($image, $l, $h - 5));
    }

    private function couleur_au_milieu($image, $l, $y)
    {
        return $this->couleur($image, intdiv($l, 2), $y);
    }

    /**
     * Scénario: Une photo déjà droite et au bon format est reprise telle quelle
     *   Étant donné un membre dont la photo est droite et au format du cadre
     *   Quand sa carte de membre est générée
     *   Alors la photo d'origine est placée sur la carte sans être retravaillée
     */
    public function testUprightPhotoWithFrameRatioIsNotReencoded()
    {
        $image = imagecreatetruecolor(40, 50);
        $source = $this->dir . '/droite.jpg';
        imagejpeg($image, $source, 95);
        $pdf = new Cartes_membre_pdf_espion();
        $methode = new ReflectionMethod('Cartes_membre_pdf',
            'render_photo_cropped');

        $methode->invoke($pdf, $source, 0, 0, 20, 25);

        $this->assertSame(array($source), $pdf->images);
    }
}
