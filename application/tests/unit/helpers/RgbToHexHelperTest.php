<?php

use PHPUnit\Framework\TestCase;

require_once APPPATH . 'helpers/views_helper.php';

/**
 * Couleur des champs dans les écrans de mise en page (cartes de membre,
 * bons de vol de découverte).
 */
class RgbToHexHelperTest extends TestCase
{
    /**
     * Scénario: La couleur enregistrée d'un champ est proposée dans le sélecteur
     *   Étant donné un champ de mise en page enregistré en orange
     *   Quand l'écran de mise en page est affiché
     *   Alors le sélecteur de couleur de ce champ montre ce même orange
     */
    public function testConvertsRgbToCssNotation()
    {
        $this->assertSame('#ff8000', rgb_to_hex(array(255, 128, 0)));
    }

    /**
     * Scénario: Une couleur abîmée n'empêche pas d'afficher l'écran
     *   Étant donné un champ dont la couleur enregistrée est illisible
     *   Quand l'écran de mise en page est affiché
     *   Alors l'écran s'affiche et le champ est proposé en noir
     */
    public function testMalformedColorFallsBackToBlack()
    {
        $this->assertSame('#000000', rgb_to_hex('rouge'));
        $this->assertSame('#000000', rgb_to_hex(array(10, 20)));
        $this->assertSame('#000000', rgb_to_hex(null));
    }
}
