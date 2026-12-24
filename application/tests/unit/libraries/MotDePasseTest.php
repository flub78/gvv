<?php

use PHPUnit\Framework\TestCase;

require_once APPPATH . 'libraries/Mot_de_passe.php';

/*
 * Enregistrement et vérification des mots de passe, aux deux formats.
 *
 * @feature Authentification et autorisations
 */
class MotDePasseTest extends TestCase
{
    /** Coût le plus faible accepté, pour des tests rapides */
    const COUT = 10;

    private function reconnu($saisie, $empreinte)
    {
        return Mot_de_passe::verifier($saisie, $saisie, $empreinte);
    }

    /**
     * Scénario: Un nouveau mot de passe est pris exactement comme il est saisi
     *   Étant donné des mots de passe avec accents, espaces, symboles ou guillemets
     *   Quand ils sont enregistrés
     *   Alors chacun est reconnu quand il est saisi à l'identique
     *   Mais une saisie qui en diffère par un accent, une majuscule ou un symbole est refusée
     */
    public function testNewPasswordIsKeptExactlyAsTyped()
    {
        $paires = array(
            'été à Noël' => 'ete à Noël',
            'a<b> & "c"' => 'ab & "c"',
            "l'eau vive" => "l'eau Vive",
            'deux  espaces' => 'deux espaces',
            ' bord ' => 'bord',
        );
        foreach ($paires as $saisie => $autre) {
            $empreinte = Mot_de_passe::hacher($saisie, self::COUT);
            $this->assertFalse(Mot_de_passe::est_ancien_format($empreinte));
            $this->assertTrue($this->reconnu($saisie, $empreinte), $saisie);
            $this->assertFalse($this->reconnu($autre, $empreinte), $autre);
        }
    }

    /**
     * Scénario: Une saisie avec un espace en trop au bord reste acceptée
     *   Étant donné un mot de passe enregistré sans espace au bord
     *   Quand il est saisi avec un espace en trop, par exemple après un copier-coller
     *   Alors il est reconnu
     */
    public function testSpaceAroundInputIsTolerated()
    {
        $empreinte = Mot_de_passe::hacher('violon sable', self::COUT);
        $this->assertSame('violon sable', Mot_de_passe::reconnaitre(
            ' violon sable ', '', $empreinte));
    }

    /**
     * Scénario: Un mot de passe à l'ancien format reste reconnu
     *   Étant donné un mot de passe enregistré avant la mise à jour
     *   Quand il est saisi
     *   Alors il est reconnu
     *   Et il est signalé comme à remplacer
     *   Mais un autre mot de passe est refusé
     */
    public function testFormerFormatIsStillRecognized()
    {
        // Empreinte produite par la version précédente de GVV
        $empreinte = '$1$wu3.3t2.$Wgk43dHPPi3PTv5atdpnz0';
        $this->assertTrue(Mot_de_passe::est_ancien_format($empreinte));
        $this->assertTrue($this->reconnu('password', $empreinte));
        $this->assertFalse($this->reconnu('Password', $empreinte));
        $this->assertTrue(Mot_de_passe::a_remplacer($empreinte));

        $avec_sel = Mot_de_passe::hacher_ancien('été', 'sel du club');
        $this->assertSame(34, strlen($avec_sel));
        $this->assertTrue(Mot_de_passe::verifier(
            'été', 'été', $avec_sel, 'sel du club'));
        $this->assertFalse(Mot_de_passe::verifier('été', 'été', $avec_sel));
    }

    /**
     * Scénario: Un compte sans mot de passe valide n'accepte aucune saisie
     *   Étant donné un compte dont le mot de passe enregistré est vide ou inutilisable
     *   Quand quelqu'un essaie de se connecter, même sans rien saisir
     *   Alors la connexion est refusée
     */
    public function testUnusableFingerprintMatchesNothing()
    {
        foreach (array('', 'x', '!', '*0', '$2y$12$tronque') as $empreinte) {
            foreach (array('', 'x', '!', $empreinte) as $saisie) {
                $this->assertFalse($this->reconnu($saisie, $empreinte),
                    "« $saisie » pour « $empreinte »");
            }
        }
    }

    /**
     * Scénario: Relever la sécurité des mots de passe s'applique aux comptes existants
     *   Étant donné un mot de passe enregistré avec un réglage de sécurité
     *   Quand l'administrateur relève ce réglage
     *   Alors le mot de passe est signalé comme à remplacer
     *   Mais il ne l'est pas tant que le réglage n'a pas changé
     */
    public function testRaisedCostRequiresReplacement()
    {
        $empreinte = Mot_de_passe::hacher('violon sable', 10);
        $this->assertFalse(Mot_de_passe::a_remplacer($empreinte, 10));
        $this->assertTrue(Mot_de_passe::a_remplacer($empreinte, 11));
        $this->assertTrue(Mot_de_passe::a_remplacer($empreinte, null),
            'réglage absent : valeur par défaut');
    }

    /**
     * Scénario: Un mot de passe qui ne serait pas pris en entier n'est jamais enregistré
     *   Étant donné un mot de passe trop long, vide ou contenant un caractère nul
     *   Quand il doit être enregistré
     *   Alors l'enregistrement est refusé au lieu d'en ignorer une partie
     */
    public function testPasswordThatWouldBeTruncatedIsRejected()
    {
        $this->assertTrue(Mot_de_passe::hachable(str_repeat('a', 72)));
        foreach (array(str_repeat('a', 73), str_repeat('é', 37), "ab\0cd", '')
            as $refuse) {
            try {
                Mot_de_passe::hacher($refuse, self::COUT);
                $this->fail('refus attendu');
            } catch (InvalidArgumentException $e) {
                $this->assertFalse(Mot_de_passe::hachable($refuse));
            }
        }
    }
}
