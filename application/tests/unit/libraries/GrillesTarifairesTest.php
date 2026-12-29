<?php

/**
 * @feature Facturation et tarifs
 */

use PHPUnit\Framework\TestCase;

require_once APPPATH . 'libraries/Grilles_moteur.php';
require_once APPPATH . 'libraries/Grilles_validation.php';
require_once APPPATH . 'libraries/Comparateur_facturation.php';

/** Contrôle et évaluation des grilles tarifaires, sans base de données */
class GrillesTarifairesTest extends TestCase
{
    private $CI;
    private $lang;

    protected function setUp(): void
    {
        $this->CI = &get_instance();
        $this->lang = $this->CI->lang;
        $this->CI->lang = new class {
            private $textes = array();

            public function load($fichier)
            {
                $lang = array();
                include APPPATH . "language/french/{$fichier}_lang.php";
                $this->textes += $lang;
            }

            public function line($cle)
            {
                return $this->textes[$cle];
            }
        };
    }

    protected function tearDown(): void
    {
        $this->CI->lang = $this->lang;
    }

    private function heures($criteres = array(), $autres = array())
    {
        return $autres + array('composante' => 'heures',
            'criteres' => $criteres, 'produit_source' => 'machine_heure',
            'libelle' => '{vol}');
    }

    private function supplement($criteres, $autres = array())
    {
        return array('composante' => 'supplements')
            + $this->heures($criteres, $autres);
    }

    private function gratuit($criteres)
    {
        return array('composante' => 'exceptions', 'criteres' => $criteres);
    }

    private function config($lignes)
    {
        return array('domaine' => 'avion', 'club' => NULL,
            'date_effet' => '2026-01-01', 'commentaire' => '',
            'lignes' => $lignes);
    }

    private function erreurs($lignes, $entete = array())
    {
        $validation = new Grilles_validation();
        return $validation->erreurs($entete + $this->config($lignes),
            $this->connus());
    }

    private function connus()
    {
        return array(
            'types_vol' => array(0 => 'Standard', 1 => 'Découverte',
                7 => 'Convoyage'),
            'machines' => array('F-AAAA', 'F-BBBB'),
            'produits' => array('Heure', 'Double'),
            'sections' => array(1, 2),
        );
    }

    private function assertErreur($attendu, $lignes, $entete = array())
    {
        $erreurs = $this->erreurs($lignes, $entete);
        $this->assertCount(1, $erreurs, implode("\n", $erreurs));
        $this->assertStringContainsString($attendu, $erreurs[0]);
    }

    private function evaluer($lignes, $vol = array())
    {
        $moteur = new Grilles_moteur();
        return $moteur->evaluer($this->config($lignes), $vol + array(
            'type_vol' => 0, 'double_commande' => 0, 'machine' => 'F-AAAA',
            'duree' => '1.50', 'image' => 'VOL'),
            array('maprix' => 'Heure', 'maprixdc' => 'Double',
                'maprixproprio' => ''),
            function ($produit) {
                $tarifs = array(
                    'Heure' => array('prix' => '100.00',
                        'description' => 'Une heure'),
                    'Double' => array('prix' => '0.00',
                        'description' => 'Instruction'));
                return isset($tarifs[$produit]) ? $tarifs[$produit] : array();
            });
    }

    /**
     * Scénario: Une grille complète est acceptée
     *   Étant donné une grille qui offre les vols de découverte
     *   Et qui facture le convoyage à moitié et les autres vols en entier
     *   Quand le trésorier la fait contrôler
     *   Alors aucune erreur n'est signalée
     */
    public function testGrilleCompleteAcceptee()
    {
        $this->assertSame(array(), $this->erreurs(array(
            $this->gratuit(array('type_vol' => array(1))),
            $this->heures(array('type_vol' => array(7)),
                array('quantite_parametre' => 0.5)),
            $this->heures(),
            $this->supplement(array('double_commande' => array(1))),
        )));
    }

    /**
     * Scénario: Un cas oublié est signalé
     *   Étant donné une grille qui ne parle pas du convoyage
     *   Quand le trésorier la fait contrôler
     *   Alors le convoyage est cité comme cas oublié
     *   Mais pas le vol de découverte, qui est offert
     */
    public function testCasOublie()
    {
        $lignes = array($this->gratuit(array('type_vol' => array(1))),
            $this->heures(array('type_vol' => array(0))));
        $this->assertErreur('2 cas', $lignes);
        $message = $this->erreurs($lignes)[0];
        $this->assertStringContainsString('Convoyage', $message);
        $this->assertStringNotContainsString('Découverte', $message);
    }

    /**
     * Scénario: Les machines sans tarif sont signalées
     *   Étant donné une grille qui ne donne un tarif que pour une machine
     *   Quand le trésorier la fait contrôler
     *   Alors les vols sur les autres machines sont signalés
     */
    public function testMachineOubliee()
    {
        $this->assertErreur('6 cas', array(
            $this->heures(array('machine' => array('F-AAAA')))));
    }

    /**
     * Scénario: Deux lignes contradictoires sont signalées
     *   Étant donné une ligne pour le convoyage et une pour la double
     *     commande, qui ne facturent pas la même chose
     *   Quand le trésorier fait contrôler la grille
     *   Alors la contradiction est signalée pour un convoyage en double
     */
    public function testContradiction()
    {
        $this->assertErreur('contredit la ligne 1', array(
            $this->heures(array('type_vol' => array(7)),
                array('quantite_parametre' => 0.5)),
            $this->heures(array('double_commande' => array(1)),
                array('produit_source' => 'machine_dc')),
            $this->heures(),
        ));
    }

    /**
     * Scénario: Une ligne qui ne sert jamais est signalée
     *   Étant donné une ligne générale placée avant une ligne particulière
     *   Quand le trésorier fait contrôler la grille
     *   Alors la ligne particulière est signalée comme jamais appliquée
     */
    public function testLigneJamaisAppliquee()
    {
        $this->assertErreur('ligne 2 : elle ne s\'applique jamais', array(
            $this->heures(),
            $this->heures(array('type_vol' => array(7)))));
    }

    /**
     * Scénario: Un supplément facturé deux fois est signalé
     *   Étant donné deux suppléments identiques pour la double commande
     *   Quand le trésorier fait contrôler la grille
     *   Alors le second est signalé comme un doublon
     */
    public function testSupplementEnDouble()
    {
        $this->assertErreur('une seconde fois', array($this->heures(),
            $this->supplement(array('double_commande' => array(1))),
            $this->supplement(array('type_vol' => array(0)))));
    }

    public function lignesInvalides()
    {
        return array(
            'produit inconnu' => array('« Absent » n\'existe pas',
                array(), array('produit_source' => 'produit',
                    'produit' => 'Absent')),
            'produit de remplacement inconnu' => array('« Absent »',
                array(), array('produit_defaut' => 'Absent')),
            'produit non choisi' => array('aucun produit',
                array(), array('produit_source' => 'produit')),
            'type de vol inconnu' => array('« 42 »',
                array('type_vol' => array(42)), array()),
            'machine inconnue' => array('« F-ZZZZ »',
                array('machine' => array('F-ZZZZ')), array()),
            'critère inconnu' => array('critère inconnu',
                array('phpinfo()' => array(1)), array()),
            'quantité négative' => array('quantité invalide',
                array(), array('quantite_parametre' => -1)),
            'calcul inconnu' => array('quantité invalide',
                array(), array('quantite_fonction' => 'system')),
            'code dans le libellé' => array('libellé invalide',
                array(), array('libelle' => '<?php echo 1; ?>')),
            'élément variable inconnu' => array('libellé invalide',
                array(), array('libelle' => '{mot_de_passe}')),
            'libellé trop long' => array('libellé invalide',
                array(), array('libelle' => str_repeat('é', 81))),
        );
    }

    /**
     * Scénario: Une ligne incorrecte est refusée avec son emplacement
     *   Étant donné une grille dont une ligne cite un élément inconnu, une
     *     quantité absurde ou du code
     *   Quand le trésorier la fait contrôler
     *   Alors l'erreur dit ce qui ne va pas, dans quelle grille et sur
     *     quelle ligne
     *
     * @dataProvider lignesInvalides
     */
    public function testLigneInvalide($attendu, $criteres, $autres)
    {
        $lignes = array($this->heures($criteres, $autres), $this->heures());
        $this->assertErreur($attendu, $lignes);
        $this->assertStringStartsWith('Grille « Heures de vol », ligne 1 :',
            $this->erreurs($lignes)[0]);
    }

    /**
     * Scénario: Une date ou une section inconnue est refusée
     *   Étant donné une grille par ailleurs correcte
     *   Quand sa date d'effet n'existe pas ou sa section est inconnue
     *   Alors l'erreur est signalée
     */
    public function testEnteteInvalide()
    {
        $lignes = array($this->heures());
        $this->assertErreur('2026-02-30', $lignes,
            array('date_effet' => '2026-02-30'));
        $this->assertErreur('Section inconnue', $lignes,
            array('club' => 9));
    }

    /**
     * Scénario: Le vol est facturé selon la première ligne qui correspond
     *   Étant donné un tarif réduit pour le convoyage et un tarif général
     *   Quand un convoyage et un vol ordinaire ont lieu
     *   Alors le convoyage est facturé pour la moitié de sa durée
     *   Et le vol ordinaire pour sa durée entière
     */
    public function testPremiereLigne()
    {
        $lignes = array($this->heures(array('type_vol' => array('7')),
            array('quantite_parametre' => '0.5000',
                'libelle' => '{vol} Convoyage')), $this->heures());

        $convoyage = $this->evaluer($lignes, array('type_vol' => 7));
        $this->assertCount(1, $convoyage);
        $this->assertSame(0.75, $convoyage[0]['quantite']);
        $this->assertSame('VOL Convoyage', $convoyage[0]['description']);
        $this->assertSame(1, $convoyage[0]['rang']);

        $ordinaire = $this->evaluer($lignes);
        $this->assertSame(1.5, $ordinaire[0]['quantite']);
        $this->assertSame(2, $ordinaire[0]['rang']);
    }

    /**
     * Scénario: Les suppléments s'ajoutent, un vol offert ne paie rien
     *   Étant donné deux suppléments forfaitaires pour la double commande
     *   Quand un vol en double commande a lieu
     *   Alors les heures et les deux suppléments sont facturés
     *   Et rien n'est facturé si ce vol est offert
     */
    public function testSupplementsEtExceptions()
    {
        $fixe = array('produit_source' => 'produit', 'produit' => 'Heure',
            'quantite_fonction' => 'fixe');
        $lignes = array($this->gratuit(array('type_vol' => array(1))),
            $this->heures(),
            $this->supplement(array('double_commande' => array(1)),
                array('quantite_parametre' => 2) + $fixe),
            $this->supplement(array('machine' => array('F-AAAA')), $fixe));
        $double = array('double_commande' => 1);

        $this->assertSame(array(1.5, 2.0, 1.0), array_column(
            $this->evaluer($lignes, $double), 'quantite'));
        $this->assertSame(array(), $this->evaluer($lignes,
            $double + array('type_vol' => 1)));
    }

    /**
     * Scénario: Un supplément sans prix peut être omis de la facture
     *   Étant donné un supplément dont le tarif est nul
     *   Quand la grille demande d'ignorer les prix nuls
     *   Alors le supplément n'apparaît pas
     *   Mais il apparaît si elle ne le demande pas
     */
    public function testPrixNul()
    {
        $supplement = array('produit_source' => 'machine_dc',
            'libelle' => '{description}');
        $this->assertSame(array(), $this->evaluer(array(
            $this->heures(array(), array('produit_source' => 'aucun')),
            $this->supplement(array(),
                array('ignorer_prix_nul' => 1) + $supplement))));
        $this->assertSame('Instruction', $this->evaluer(array(
            $this->heures(array(), array('produit_source' => 'aucun')),
            $this->supplement(array(), $supplement)))[0]['description']);
    }

    /**
     * Scénario: Un produit de remplacement sert si la machine n'a pas de
     *   tarif
     *   Étant donné une machine sans tarif propriétaire
     *   Quand son propriétaire vole
     *   Alors le produit de remplacement est facturé
     */
    public function testProduitDeRemplacement()
    {
        $this->assertSame('Double', $this->evaluer(array(
            $this->heures(array(), array(
                'produit_source' => 'machine_proprio',
                'produit_defaut' => 'Double'))))[0]['produit']);
    }

    /**
     * Scénario: Un vol non prévu n'est jamais enregistré sans être facturé
     *   Étant donné une grille qui ne prévoit que le convoyage
     *   Quand un vol ordinaire a lieu
     *   Alors la facturation le refuse
     */
    public function testVolNonPrevu()
    {
        $this->expectException(Cas_non_couvert_exception::class);
        $this->evaluer(array($this->heures(array('type_vol' => array(7)))));
    }

    /**
     * Scénario: La comparaison de deux facturations relève tout écart
     *   Étant donné un vol facturé par deux méthodes
     *   Quand le produit, la quantité, le prix, le libellé ou le payeur
     *     diffère, ou qu'une seule méthode refuse le vol
     *   Alors un écart est signalé
     *   Et un vol refusé par les deux n'est pas compté comme identique
     */
    public function testComparateur()
    {
        $comparateur = new Comparateur_facturation();
        $achat = array('date' => '2026-01-01', 'produit' => 'Heure',
            'quantite' => '1.50', 'prix' => '100.00', 'description' => 'VOL',
            'pilote' => 'a', 'machine' => 'F-AAAA', 'club' => 1);
        $resultat = function ($ancien, $nouveau) use ($comparateur) {
            $methode = function ($achats) {
                return function () use ($achats) {
                    if ($achats === NULL) {
                        throw new Exception('refus');
                    }
                    return $achats;
                };
            };
            return $comparateur->comparer($methode($ancien),
                $methode($nouveau))['resultat'];
        };

        $this->assertSame('identique', $resultat(array($achat),
            array(array('quantite' => 1.5) + $achat)));
        foreach (array('produit' => 'Double', 'quantite' => 1.51,
            'prix' => 99, 'description' => 'VOL ', 'pilote' => 'b')
            as $champ => $valeur) {
            $this->assertSame('ecart', $resultat(array($achat),
                array(array($champ => $valeur) + $achat)), $champ);
        }
        $this->assertSame('ecart', $resultat(array($achat), array()));
        $this->assertSame('ecart', $resultat(array($achat), NULL));
        $this->assertSame('ecart', $resultat(NULL, array()));
        $this->assertSame('refuse', $resultat(NULL, NULL));
    }

    /**
     * Scénario: Le cas oublié signalé est couvert par la ligne proposée
     *   Étant donné une grille qui oublie des vols
     *   Quand on ajoute, à chaque fois, une ligne pour le premier cas signalé
     *   Alors plus aucun vol n'est oublié à la fin
     */
    public function testCasOublieProposeUneLigne()
    {
        $lignes = array();
        $connus = $this->connus();
        for ($i = 0; $i < 20; $i++) {
            $oublis = array_filter((new Grilles_validation())->details(
                $this->config($lignes), $connus), function ($e) {
                    return $e['criteres'] !== NULL;
                });
            if (!$oublis) {
                break;
            }
            $oubli = reset($oublis);
            $this->assertSame('heures', $oubli['composante']);
            $lignes[] = $this->heures($oubli['criteres']);
        }
        $this->assertNotEmpty($lignes);
        $this->assertSame(array(), $oublis);
    }

    /**
     * Scénario: Une saisie hors du vocabulaire des grilles est refusée
     *   Étant donné des lignes de grille envoyées au serveur
     *   Quand l'une d'elles contient un élément qui n'existe pas
     *   Alors toute la saisie est refusée
     *   Et une saisie correcte est acceptée, virgule décimale comprise
     */
    public function testLectureDeLaSaisie()
    {
        $ligne = $this->heures(array('type_vol' => array(1, 1)),
            array('quantite_parametre' => '0,5', 'inconnu' => 'x'));
        $lu = Grilles_vocabulaire::lire_lignes('avion', array($ligne));
        $this->assertSame('0.5', $lu[0]['quantite_parametre']);
        $this->assertSame(array('1'), $lu[0]['criteres']['type_vol']);
        $this->assertArrayNotHasKey('inconnu', $lu[0]);

        foreach (array(
            array('composante' => 'autre'),
            array('produit_source' => 'system'),
            array('quantite_fonction' => 'eval'),
            array('facture_a' => 'club'),
            array('quantite_parametre' => '-1'),
            array('quantite_parametre' => '1e3'),
            array('libelle' => str_repeat('a', 81)),
            array('libelle' => array('a')),
            array('criteres' => array('age' => array('1'))),
            array('criteres' => array('machine' => 'F-AAAA')),
            array('criteres' => 'tous'),
        ) as $faux) {
            $this->assertNull(Grilles_vocabulaire::lire_lignes('avion',
                array($ligne, $faux + $ligne)), json_encode($faux));
        }
        $this->assertNull(Grilles_vocabulaire::lire_lignes('avion', NULL));
        $this->assertNull(Grilles_vocabulaire::lire_lignes('avion',
            array('texte')));
        $this->assertNull(Grilles_vocabulaire::lire_lignes('avion',
            array_fill(0, 301, $ligne)));
    }
}
