<?php

use PHPUnit\Framework\TestCase;

require_once APPPATH . 'libraries/Premier_administrateur.php';

/*
 * Premier administrateur d'une base neuve, commun à l'assistant
 * d'installation et à l'ajout d'un club hébergé (lot 4 multi-clubs, étape 5).
 *
 * @feature Hébergement multi-clubs
 */
class PremierAdministrateurTest extends TestCase
{
    /**
     * Scénario: La saisie du premier administrateur est contrôlée
     *   Étant donné un opérateur qui crée le premier administrateur d'un club
     *   Quand il saisit un identifiant, un email valide et un mot de passe assez long, confirmé à l'identique
     *   Alors la saisie est acceptée
     *   Mais un identifiant avec des espaces, un email invalide, un mot de passe trop court ou une confirmation différente sont refusés
     */
    public function testInputIsChecked()
    {
        $this->assertSame(array(), Premier_administrateur::erreurs('admin.club', 'admin@club.fr', 'mot-de-passe', 'mot-de-passe'));
        $this->assertCount(1, Premier_administrateur::erreurs('admin club', 'admin@club.fr', 'mot-de-passe'));
        $this->assertCount(1, Premier_administrateur::erreurs('admin', 'admin', 'mot-de-passe'));
        $this->assertCount(1, Premier_administrateur::erreurs('admin', 'admin@club.fr', 'court'));
        $this->assertCount(1, Premier_administrateur::erreurs('admin', 'admin@club.fr', 'mot-de-passe', 'autre-chose'));
    }

    /**
     * Scénario: Le mot de passe du premier administrateur suit les mêmes règles que les autres
     *   Étant donné un opérateur qui crée le premier administrateur d'un club
     *   Quand il saisit l'identifiant du compte ou un mot courant suivi d'une année comme mot de passe
     *   Alors la saisie est refusée et la raison est donnée
     */
    public function testPasswordFollowsTheCommonRules()
    {
        $e = Premier_administrateur::erreurs('admin.club', 'admin@club.fr', 'Admin.Club');
        $this->assertCount(1, $e);
        $this->assertStringContainsString("différent de l'identifiant", $e[0]);
        $e = Premier_administrateur::erreurs('admin', 'admin@club.fr', 'Vacances2026!');
        $this->assertCount(1, $e);
        $this->assertStringContainsString('trop facile à deviner', $e[0]);
    }
}
