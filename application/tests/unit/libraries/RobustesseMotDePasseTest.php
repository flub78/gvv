<?php

use PHPUnit\Framework\TestCase;

require_once APPPATH . 'libraries/Robustesse_mot_de_passe.php';

/*
 * Règles d'acceptation d'un nouveau mot de passe.
 *
 * @feature Authentification et autorisations
 */
class RobustesseMotDePasseTest extends TestCase
{
    private $jean = array('identifiant' => 'jdupont', 'nom' => 'Dupont',
        'prenom' => 'Jean', 'email' => 'jean.dupont@example.org',
        'club' => "Aéroclub d'Abbeville");

    private function refuse($motif, array $mots_de_passe)
    {
        foreach ($mots_de_passe as $m) {
            $r = Robustesse_mot_de_passe::evaluer($m, $this->jean);
            $this->assertFalse($r['accepte'], $m);
            $this->assertLessThan(Robustesse_mot_de_passe::NIVEAU_MIN,
                $r['niveau'], $m);
            if ($motif !== null) {
                $this->assertSame($motif, $r['motif'], $m);
            }
        }
    }

    private function accepte(array $mots_de_passe)
    {
        foreach ($mots_de_passe as $m) {
            $r = Robustesse_mot_de_passe::evaluer($m, $this->jean);
            $this->assertTrue($r['accepte'], $m . ' : ' . $r['motif']);
            $this->assertGreaterThanOrEqual(
                Robustesse_mot_de_passe::NIVEAU_MIN, $r['niveau'], $m);
        }
    }

    /**
     * Scénario: Une phrase de quelques mots est acceptée, sans autre exigence
     *   Étant donné un membre qui choisit une phrase de quelques mots sans lien entre eux
     *   Quand elle ne contient ni majuscule, ni chiffre, ni symbole
     *   Alors elle est acceptée
     */
    public function testPassphraseIsAccepted()
    {
        $this->accepte(array('violon sable orange', 'trois petits chats',
            'girafe-tambour-citron', 'camion citron vert',
            'zut mon café froid', 'Rk7dPq2xWz'));
    }

    /**
     * Scénario: La longueur du mot de passe est limitée
     *   Étant donné des mots de passe de longueurs différentes
     *   Quand ils sont évalués
     *   Alors moins de 10 caractères est refusé, les accents comptant pour un seul caractère
     *   Et plus de 72 caractères est refusé
     */
    public function testLengthLimits()
    {
        $this->refuse('trop_court', array('', 'Rk7dPq2xW', 'éèàùçôîû!'));
        $this->accepte(array('éxàvçzîwùk'));
        $long = substr(str_repeat('violon sable orange tulipe ', 4), 0, 72);
        $this->accepte(array($long));
        $this->refuse('trop_long', array($long . 'x', str_repeat('é', 37)));
    }

    /**
     * Scénario: L'identifiant est refusé comme mot de passe
     *   Étant donné un membre
     *   Quand il choisit son identifiant comme mot de passe, avec ou sans majuscules
     *   Alors le mot de passe est refusé pour cette raison
     */
    public function testLoginIsRejectedWhateverTheCase()
    {
        $this->refuse('identifiant', array('jdupont', 'JDupont', 'JDUPONT',
            ' jdupont '));
    }

    /**
     * Scénario: Ce que tout le club connaît du membre est refusé
     *   Étant donné un membre
     *   Quand il choisit son nom, son adresse ou le nom du club, suivi d'une année ou de symboles
     *   Alors le mot de passe est refusé
     *   Mais il le serait pour une autre personne seulement s'il est aussi courant
     */
    public function testPersonalInformationIsRejected()
    {
        $this->refuse('personnel', array('jean.dupont80', 'Jeandupont80!',
            'dupont.jean1', 'Abbeville2026!!'));
        $this->refuse(null, array('jean.dupont@example.org'));

        $nom = array('nom' => 'Kerouzec', 'prenom' => 'Maelwenn');
        $m = 'kerouzec.maelwenn';
        $this->assertFalse(
            Robustesse_mot_de_passe::evaluer($m, $nom)['accepte']);
        $this->assertTrue(
            Robustesse_mot_de_passe::evaluer($m, $this->jean)['accepte']);
    }

    /**
     * Scénario: Un mot courant complété d'une année ou de symboles est refusé
     *   Étant donné un membre
     *   Quand il choisit un mot français, un prénom ou un terme de vol à voile suivi d'une année et de symboles
     *   Alors le mot de passe est refusé
     */
    public function testCommonFrenchWordWithSuffixIsRejected()
    {
        $this->refuse(null, array('Vacances2026!', 'MotDePasse2026!',
            'planeur2026!', 'volavoile80', 'Philippe2024!!', 'Soleil2026!!',
            'Azertyuiop1!'));
    }

    /**
     * Scénario: Une suite, une répétition ou une date est refusée
     *   Étant donné un membre
     *   Quand il choisit une suite de lettres, un caractère répété ou une date
     *   Alors le mot de passe est refusé et la raison lui est donnée
     */
    public function testPatternsAreRejectedWithTheirReason()
    {
        $this->refuse('suite', array('abcdefghij12'));
        $this->refuse('repetition', array('aaaaaaaaaaaa'));
        $this->refuse('date', array('14071982140'));
        $this->refuse('caractere', array("violon\0sable orange",
            "violon \xff sable"));
    }

    /**
     * Scénario: Chaque refus est expliqué dans la langue de l'utilisateur
     *   Étant donné un mot de passe refusé
     *   Quand la raison est affichée en français, en anglais ou en néerlandais
     *   Alors elle est rédigée dans cette langue
     *   Et un mot de passe trop facile à deviner est accompagné d'un conseil
     */
    public function testEveryRefusalIsExplainedInEveryLanguage()
    {
        $francais = Robustesse_mot_de_passe::textes_francais();
        foreach (array('french', 'english', 'dutch') as $langue) {
            $lang = array();
            include APPPATH . "language/$langue/mot_de_passe_lang.php";
            $this->assertSame(array_keys($francais), array_keys($lang));
            foreach (array_keys($lang) as $cle) {
                if (strpos($cle, 'mdp_refus_') === 0) {
                    $motif = substr($cle, strlen('mdp_refus_'));
                    $message = Robustesse_mot_de_passe::message($motif, $lang);
                    $this->assertNotSame('', $message);
                    $this->assertStringNotContainsString('%d', $message);
                }
            }
            $this->assertStringContainsString($lang['mdp_conseil'],
                Robustesse_mot_de_passe::message('mot', $lang));
        }
    }
}
