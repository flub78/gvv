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
     * Scénario: Le mot de passe de l'administrateur n'est pas conservé en clair
     *   Étant donné un premier administrateur dont le mot de passe est saisi
     *   Quand son compte est enregistré
     *   Alors seule une empreinte du mot de passe est conservée
     *   Et deux enregistrements du même mot de passe donnent des empreintes différentes
     *   Et l'empreinte permet de reconnaître le bon mot de passe et lui seul
     */
    public function testPasswordIsStoredAsSaltedFingerprint()
    {
        $a = Premier_administrateur::empreinte('mot-de-passe');
        $b = Premier_administrateur::empreinte('mot-de-passe');
        $this->assertStringNotContainsString('mot-de-passe', $a);
        $this->assertNotSame($a, $b);
        $this->assertLessThanOrEqual(34, strlen($a));
        $code = function ($mdp) {
            $sel = '';
            foreach (str_split($mdp) as $c) {
                $sel .= md5($c);
            }
            return md5($sel);
        };
        $this->assertSame($a, crypt($code('mot-de-passe'), $a));
        $this->assertNotSame($a, crypt($code('autre'), $a));
    }
}
