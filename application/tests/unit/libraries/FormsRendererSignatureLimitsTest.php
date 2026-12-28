<?php

use PHPUnit\Framework\TestCase;

/**
 * Signature dessinée : limites de taille.
 *
 * @feature Formulaires
 */
class FormsRendererSignatureLimitsTest extends TestCase
{
    /** En-tête d'une image PNG annonçant ces dimensions */
    private function png($largeur, $hauteur, $complement = 0)
    {
        $ihdr = 'IHDR' . pack('NN', $largeur, $hauteur) . "\x08\x06\0\0\0";
        return base64_encode("\x89PNG\r\n\x1a\n" . pack('N', 13) . $ihdr
            . pack('N', crc32($ihdr)) . str_repeat("\0", 40 + $complement));
    }

    /**
     * Scénario: Une signature démesurée n'est pas enregistrée
     *   Étant donné un formulaire à signer
     *   Quand la signature reçue est un fichier énorme, une image immense ou autre chose qu'une image
     *   Alors elle n'est pas enregistrée
     *   Mais une signature de taille normale est enregistrée
     */
    public function testOversizedSignatureIsRefused()
    {
        require_once APPPATH . 'libraries/Forms_renderer.php';
        $renderer = (new ReflectionClass('Forms_renderer'))
            ->newInstanceWithoutConstructor();
        $dossier = 'test_sig_' . uniqid();

        try {
            foreach (array($this->png(30000, 30000),
                    $this->png(400, 150, 3000000),
                    base64_encode(str_repeat('x', 200))) as $signature) {
                $this->assertNull($renderer->make_signature_file($signature,
                    $dossier, 'sig'));
            }
            $r = $renderer->make_signature_file($this->png(400, 150),
                $dossier, 'sig');
            $this->assertIsArray($r);
            $this->assertFileExists(gvv_upload_path($r['storage_path']));
        } finally {
            foreach (array('/' . date('Y/m'), '/' . date('Y'), '') as $d) {
                $chemin = rtrim(gvv_upload_path($dossier . $d . '/'), '/');
                array_map('unlink', glob($chemin . '/*.png'));
                @rmdir($chemin);
            }
        }
    }
}
