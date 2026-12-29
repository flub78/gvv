<?php

/**
 * @feature Listes de diffusion
 */

use PHPUnit\Framework\TestCase;

/**
 * Tests for extract_email() and normalize_email() helpers.
 * Verifies that "Name <email>" format is correctly parsed at input points.
 */
class EmailExtractTest extends TestCase {

    protected function setUp(): void {
        if (!function_exists('extract_email')) {
            require_once APPPATH . 'helpers/email_helper.php';
        }
    }

    /**
     * Scénario: L'adresse est reconnue quand elle est précédée d'un nom
     *   Étant donné un destinataire écrit avec son nom suivi de son adresse entre chevrons
     *   Quand on en extrait l'adresse
     *   Alors seule l'adresse est conservée
     */
    public function testExtractEmailFromNameFormat() {
        $this->assertEquals('louis.adams@orange.fr', extract_email('Louis ADAMS <louis.adams@orange.fr>'));
    }

    /**
     * Scénario: Les espaces superflus autour du nom et de l'adresse sont ignorés
     *   Étant donné un nom et une adresse entre chevrons, entourés d'espaces
     *   Quand on en extrait l'adresse
     *   Alors l'adresse est obtenue sans espace
     */
    public function testExtractEmailFromNameFormatWithSpaces() {
        $this->assertEquals('a@b.com', extract_email('  Jean Dupont  <  a@b.com  >  '));
    }

    /**
     * Scénario: Une adresse seule est conservée telle quelle
     *   Étant donné une adresse sans nom
     *   Quand on en extrait l'adresse
     *   Alors l'adresse est inchangée
     */
    public function testExtractEmailPlain() {
        $this->assertEquals('user@example.com', extract_email('user@example.com'));
    }

    /**
     * Scénario: Les espaces autour d'une adresse seule sont retirés
     *   Étant donné une adresse entourée d'espaces
     *   Quand on en extrait l'adresse
     *   Alors l'adresse est obtenue sans espace
     */
    public function testExtractEmailTrimOnly() {
        $this->assertEquals('user@example.com', extract_email('  user@example.com  '));
    }

    /**
     * Scénario: Une saisie vide ne donne aucune adresse
     *   Étant donné une saisie vide
     *   Quand on en extrait l'adresse
     *   Alors aucune adresse n'est obtenue
     */
    public function testExtractEmailEmpty() {
        $this->assertEquals('', extract_email(''));
    }

    /**
     * Scénario: Le nom est écarté quand une adresse est mise en forme
     *   Étant donné un nom suivi d'une adresse entre chevrons
     *   Quand l'adresse est mise en forme
     *   Alors il ne reste que l'adresse
     */
    public function testNormalizeEmailStripsName() {
        $this->assertEquals('louis.adams@orange.fr', normalize_email('Louis ADAMS <louis.adams@orange.fr>'));
    }

    /**
     * Scénario: Une adresse est mise en minuscules
     *   Étant donné une adresse contenant des majuscules
     *   Quand l'adresse est mise en forme
     *   Alors elle est entièrement en minuscules
     */
    public function testNormalizeEmailLowercases() {
        $this->assertEquals('user@example.com', normalize_email('User@Example.COM'));
    }

    /**
     * Scénario: Le nom est écarté et l'adresse mise en minuscules
     *   Étant donné un nom suivi d'une adresse en majuscules entre chevrons
     *   Quand l'adresse est mise en forme
     *   Alors il ne reste que l'adresse, en minuscules
     */
    public function testNormalizeEmailStripsNameAndLowercases() {
        $this->assertEquals('user@example.com', normalize_email('John DOE <User@Example.COM>'));
    }

    /**
     * Scénario: Mettre en forme une saisie vide ne donne rien
     *   Étant donné une saisie vide
     *   Quand elle est mise en forme
     *   Alors le résultat est vide
     */
    public function testNormalizeEmailEmpty() {
        $this->assertEquals('', normalize_email(''));
    }

    /**
     * Scénario: Une adresse précédée d'un nom est acceptée
     *   Étant donné un nom suivi d'une adresse correcte entre chevrons
     *   Quand on contrôle l'adresse
     *   Alors elle est acceptée
     */
    public function testValidateEmailAcceptsNameFormat() {
        $this->assertTrue(validate_email('Louis ADAMS <louis.adams@orange.fr>'));
    }

    /**
     * Scénario: Une adresse correcte est acceptée
     *   Étant donné une adresse correcte sans nom
     *   Quand on contrôle l'adresse
     *   Alors elle est acceptée
     */
    public function testValidateEmailAcceptsPlain() {
        $this->assertTrue(validate_email('user@example.com'));
    }

    /**
     * Scénario: Un texte qui n'est pas une adresse est refusé
     *   Étant donné un texte sans adresse
     *   Quand on contrôle l'adresse
     *   Alors il est refusé
     */
    public function testValidateEmailRejectsInvalid() {
        $this->assertFalse(validate_email('not-an-email'));
    }

    /**
     * Scénario: Une adresse vide est refusée
     *   Étant donné une saisie vide
     *   Quand on contrôle l'adresse
     *   Alors elle est refusée
     */
    public function testValidateEmailRejectsEmpty() {
        $this->assertFalse(validate_email(''));
    }
}
