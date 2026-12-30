<?php

/**
 * @feature Facturation et tarifs
 */

use PHPUnit\Framework\TestCase;

require_once APPPATH . 'libraries/Grilles_moteur.php';
require_once APPPATH . 'libraries/Grilles_validation.php';
require_once APPPATH . 'libraries/Comparateur_facturation.php';
require_once APPPATH . 'libraries/Grilles_echange.php';
require_once APPPATH . 'helpers/csv_helper.php';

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
            'terrains' => array('LFAA'),
            'categories' => array(1 => 'Jeunes'),
            'tickets' => array(0),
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
     *   Alors la contradiction est signalée, avec un convoyage en double
     *     commande comme exemple
     */
    public function testContradiction()
    {
        $this->assertErreur('Exemple : Convoyage, double commande', array(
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
                array(), array('libelle' => str_repeat('é', 121))),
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
            array('libelle' => str_repeat('a', 121)),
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

    /**
     * Scénario: Le produit de remplacement d'une ligne planeur est gardé
     *   Étant donné une ligne « Heure », ou « Double » s'il n'y a pas de
     *     tarif « Heure » à la date du vol
     *   Quand le trésorier enregistre la grille, ou la recharge depuis un
     *     fichier
     *   Alors le produit de remplacement n'est pas perdu
     */
    public function testProduitDeRemplacementGarde()
    {
        $ligne = $this->planeur('lancement', array(), array(
            'produit_source' => 'produit', 'produit' => 'Heure',
            'produit_defaut' => 'Double'));
        $lu = Grilles_vocabulaire::lire_lignes('planeur', array($ligne));
        $this->assertSame('Double', $lu[0]['produit_defaut']);

        $config = array('domaine' => 'planeur',
            'date_effet' => '2026-03-01', 'commentaire' => '')
            + $this->config(array($ligne));
        $echange = new Grilles_echange();
        $lu = $echange->importer(csv_file('', $echange->exporter($config,
            $this->connus(), ''), FALSE), 'planeur',
            $this->connus());
        $this->assertSame(array(), $lu['erreurs']);
        $this->assertSame('Double',
            $lu['config']['lignes'][0]['produit_defaut']);
    }

    /**
     * Scénario: Les grilles livrées avec GVV se chargent
     *   Étant donné les fichiers de grilles d'Abbeville et de CPTA livrés
     *     avec GVV
     *   Et un club qui a le type de ticket « treuillé » de CPTA
     *   Quand un administrateur en charge un
     *   Alors toutes ses lignes sont lues, sans erreur
     *
     * @dataProvider grillesLivrees
     */
    public function testGrillesLivrees($fichier, $domaine, $lignes)
    {
        $lu = (new Grilles_echange())->importer(file_get_contents(
            __DIR__ . '/../../../../install/grilles_tarifaires/'
            . $fichier), $domaine, array('noms_tickets' =>
                array(1 => 'treuillé')) + $this->connus());
        $this->assertSame(array(), $lu['erreurs']);
        $this->assertCount($lignes, $lu['config']['lignes']);
    }

    public function grillesLivrees()
    {
        return array(
            array('abbeville_planeur.csv', 'planeur', 17),
            array('abbeville_avion_ulm.csv', 'avion', 9),
            array('cpta_planeur.csv', 'planeur', 14),
            array('cpta_avion.csv', 'avion', 9),
        );
    }

    private function version()
    {
        return array('commentaire' => '=Tarif "été" ; 2026',
            'date_effet' => '2026-03-01') + $this->config(array(
            $this->gratuit(array('type_vol' => array('1'))),
            $this->heures(array('type_vol' => array('7'),
                'machine' => array('F-BBBB', 'F-AAAA')),
                array('quantite_parametre' => '0.5',
                    'libelle' => "'{vol}; Convoyage")),
            $this->heures(array('double_commande' => array('1'))),
            $this->heures(array(), array('libelle' => '-10 % {vol}',
                    'produit_defaut' => '1.50')),
            $this->supplement(array('double_commande' => array('1')),
                array('ignorer_prix_nul' => 1, 'facture_a' => 'pilote')),
        ));
    }

    private function echanger($contenu, $types = NULL)
    {
        return (new Grilles_echange())->importer($contenu, 'avion',
            ($types ? array('types_vol' => $types) : array())
                + $this->connus());
    }

    private function exporter()
    {
        return csv_file('', (new Grilles_echange())->exporter(
            $this->version(), $this->connus(), 'Avion'),
            FALSE);
    }

    private function assertMemeVersion($lu)
    {
        $this->assertSame(array(), $lu['erreurs']);
        $this->assertSame('2026-03-01', $lu['config']['date_effet']);
        $this->assertSame('=Tarif "été" ; 2026',
            $lu['config']['commentaire']);
        $etats = array_column((new Grilles_echange())->differences(
            $this->version(), $lu['config'],
            $this->connus()), 'etat');
        $this->assertSame(array_fill(0, 5, '='), $etats);
        $this->assertSame("'{vol}; Convoyage",
            $lu['config']['lignes'][1]['libelle']);
        $this->assertSame('-10 % {vol}',
            $lu['config']['lignes'][3]['libelle']);
        $this->assertSame('1.50',
            $lu['config']['lignes'][3]['produit_defaut']);
    }

    /**
     * Scénario: Une version exportée puis chargée est identique
     *   Étant donné une version avec des cas particuliers dans chaque grille
     *   Quand elle est exportée puis chargée
     *   Alors toutes ses lignes, leur ordre et sa date sont inchangés
     *   Et aucun texte n'est pris pour une formule par le tableur
     */
    public function testExportPuisImport()
    {
        $contenu = $this->exporter();
        $this->assertMemeVersion($this->echanger($contenu));
        $this->assertNotRegExp('/(^|;)"?[=+@-]/m',
            $contenu);
    }

    /**
     * Scénario: Un fichier réenregistré par un tableur reste lisible
     *   Étant donné une version exportée
     *   Quand un tableur change l'encodage, le séparateur et la date
     *   Alors elle est chargée à l'identique
     */
    public function testFichierDeTableur()
    {
        $contenu = str_replace('2026-03-01', '01/03/2026',
            substr($this->exporter(), 3));
        $this->assertMemeVersion($this->echanger(mb_convert_encoding(
            str_replace("\n", "\r\n", $contenu), 'Windows-1252', 'UTF-8')));

        $flux = fopen('php://temp', 'r+');
        foreach (explode("\n", trim($contenu)) as $ligne) {
            fputcsv($flux, str_getcsv($ligne, ';', '"', ''), ',', '"', '');
        }
        rewind($flux);
        $this->assertMemeVersion($this->echanger(
            stream_get_contents($flux)));
    }

    /**
     * Scénario: Un fichier incompris n'est pas chargé
     *   Étant donné un fichier qui n'est pas une version exportée, ou dont
     *     une valeur, une colonne ou la date est fausse
     *   Quand on le charge
     *   Alors l'erreur est signalée, avec la ligne en cause
     */
    public function testFichierRefuse()
    {
        $bon = $this->exporter();
        foreach (array(
            'version de grilles' => str_replace('tarifaires;avion',
                'tarifaires;planeur', $bon),
            'Ligne 8 du fichier' => str_replace('0,5', 'moitié', $bon),
            'libelle' => str_replace(';libelle;', ';', $bon),
            'intrus' => str_replace(';libelle;', ';intrus;', $bon),
            "date d'effet" => str_replace('2026-03-01', '2026-02-30', $bon),
        ) as $attendu => $contenu) {
            $lu = $this->echanger($contenu);
            $this->assertNotSame(array(), $lu['erreurs'], $attendu);
            $this->assertStringContainsString($attendu, $lu['erreurs'][0]);
        }
        $this->assertCount(1, $this->echanger('a;b;c')['erreurs']);
    }

    /**
     * Scénario: Les types de vol sont retrouvés par leur nom
     *   Étant donné un autre club, où les types de vol sont numérotés
     *     autrement et où l'un d'eux n'existe pas
     *   Quand il charge la version
     *   Alors les types connus prennent leur numéro dans ce club
     *   Et le type inconnu est signalé et empêche l'activation
     */
    public function testTypesDUnAutreClub()
    {
        $types = array(0 => 'Standard', 5 => 'découverte');
        $lu = $this->echanger($this->exporter(), $types);
        $this->assertSame(array(), $lu['erreurs']);
        $lignes = $lu['config']['lignes'];
        $this->assertSame(array('5'), $lignes[0]['criteres']['type_vol']);

        $erreurs = (new Grilles_validation())->erreurs(
            $lu['config'] + array('club' => NULL),
            array('types_vol' => $types,
                'produits' => array('Heure', 'Double', '1.50'))
                + $this->connus());
        $this->assertCount(1, $erreurs);
        $this->assertStringContainsString('Convoyage', $erreurs[0]);
    }

    /**
     * Scénario: Les changements d'une version chargée sont montrés
     *   Étant donné une version en place
     *   Quand une ligne est modifiée et une autre déplacée
     *   Alors seules ces lignes apparaissent retirées et ajoutées
     */
    public function testDifferences()
    {
        $avant = $this->version();
        $apres = $avant;
        $apres['lignes'][1]['quantite_parametre'] = 0.75;
        list($apres['lignes'][2], $apres['lignes'][3]) =
            array($avant['lignes'][3], $avant['lignes'][2]);
        $etats = array_count_values(array_column(
            (new Grilles_echange())->differences($avant, $apres,
                $this->connus()), 'etat'));
        $this->assertSame(array('=' => 3, '-' => 2, '+' => 2), array(
            '=' => $etats['='], '-' => $etats['-'], '+' => $etats['+']));
        $this->assertSame(array_fill(0, 5, '+'), array_column(
            (new Grilles_echange())->differences(NULL, $avant,
                $this->connus()), 'etat'));
    }

    private function planeur($composante, $criteres = array(),
        $autres = array())
    {
        return $autres + array('composante' => $composante,
            'criteres' => $criteres, 'produit_source' => 'produit',
            'produit' => 'Heure', 'quantite_fonction' => 'fixe',
            'libelle' => '{heure}');
    }

    /** Une ligne pour tous les cas dans chaque grille obligatoire */
    private function planeur_complet($lignes = array())
    {
        return array_merge($lignes, array($this->planeur('lancement'),
            $this->planeur('heures'), $this->planeur('moteur')));
    }

    private function erreurs_planeur($lignes)
    {
        return $this->erreurs($lignes, array('domaine' => 'planeur'));
    }

    private function facturer_planeur($lignes, $vol = array())
    {
        $moteur = new Grilles_moteur();
        return $moteur->evaluer(
            array('domaine' => 'planeur') + $this->config($lignes),
            $vol + array('type_vol' => 0, 'lancement' => 3,
                'hauteur' => 500, 'terrain' => 'LFAA',
                'machine' => 'F-AAAA', 'duree' => 4, 'temps_moteur' => 0.2,
                'forfait' => array(), 'heure' => '14h05', 'image' => 'VOL'),
            array('mmax_facturation' => '180'), function ($produit) {
                return $produit === 'Heure'
                    ? array('prix' => 1, 'description' => '') : array();
            });
    }

    /**
     * Scénario: Des grilles planeur exportées puis chargées sont identiques
     *   Étant donné des grilles qui utilisent tous les critères des vols
     *     planeur, des tranches de hauteur et des tickets
     *   Quand elles sont exportées puis chargées
     *   Alors toutes leurs lignes sont inchangées
     *   Et les espaces au début et à la fin des libellés sont gardés
     */
    public function testExportPuisImportPlaneur()
    {
        $connus = array('noms_tickets' => array(0 => 'Remorqué'))
            + $this->connus();
        $lignes = $this->planeur_complet(array(
            $this->planeur('lancement', array(
                'type_vol' => array('0', '7'), 'lancement' => array('3'),
                'hauteur' => array('-350', '501-'),
                'terrain' => array('LFAA'), 'double_commande' => array('1'),
                'machine' => array('F-AAAA', 'F-BBBB'),
                'propriete' => array('0', '2'), 'moins_25ans' => array('0'),
                'categorie' => array('0', '1'), 'forfait' => array('Double'),
                'forfait_en_cours' => array('Heure')),
                array('paiement' => 'ticket', 'ticket_type' => 0,
                    'libelle' => ' à {heure}  sur {machine} ')),
            $this->planeur('lancement', array('hauteur' => array('351-500')),
                array('quantite_fonction' => 'tranches',
                    'quantite_seuil' => 500, 'quantite_pas' => 100,
                    'facture_a' => 'payeur_sans_mention')),
            $this->planeur('heures', array('titre_prive' => array('1')),
                array('quantite_fonction' => 'duree',
                    'quantite_seuil' => 30, 'quantite_quota' => 15)),
            $this->planeur('credits', array(), array(
                'produit_source' => 'ticket', 'produit' => NULL,
                'quantite_parametre' => '0.1', 'ticket_type' => 0)),
        ));
        $config = array('domaine' => 'planeur') + $this->config($lignes);
        $config += array('commentaire' => '');
        $echange = new Grilles_echange();
        $contenu = csv_file('', $echange->exporter($config, $connus,
            'Planeur'), FALSE);
        $lu = $echange->importer($contenu, 'planeur', $connus);

        $this->assertSame(array(), $lu['erreurs']);
        $this->assertSame(array_fill(0, 7, '='), array_column(
            $echange->differences($config, $lu['config'], $connus), 'etat'));
        $trier = function ($criteres) {
            ksort($criteres);
            return array_map(function ($valeurs) {
                sort($valeurs);
                return $valeurs;
            }, $criteres);
        };
        foreach ($lignes as $i => $ligne) {
            $lue = $lu['config']['lignes'][$i];
            $this->assertSame($trier($ligne['criteres']),
                $trier($lue['criteres']));
            unset($ligne['criteres']);
            foreach ($ligne as $champ => $valeur) {
                $this->assertSame($valeur, $lue[$champ], $champ);
            }
        }

        // Le même fichier, chargé avec les grilles des vols avion
        $erreurs = $echange->importer($contenu, 'avion', $connus)['erreurs'];
        $this->assertCount(1, $erreurs);
        $this->assertStringContainsString('Planeur', $erreurs[0]);
    }

    /**
     * Scénario: Un forfait limité à quelques heures par an
     *   Étant donné une ligne qui couvre 15 heures par an au forfait
     *   Quand rien n'est prévu une fois le forfait épuisé
     *   Alors ces vols sont signalés comme oubliés
     *   Quand une ligne prévoit la suite
     *   Alors aucune erreur n'est signalée
     *   Et un vol commencé à la quatorzième heure est partagé entre les
     *     deux lignes, avant de passer entièrement à la seconde
     *   Mais une seconde limite pour les mêmes vols est signalée comme
     *     inutile
     */
    public function testQuotaAnnuel()
    {
        $limitee = $this->planeur('heures', array(), array(
            'quantite_fonction' => 'duree', 'quantite_quota' => 15));
        $suite = $this->planeur('heures', array(), array(
            'produit' => 'Double', 'quantite_fonction' => 'duree'));
        $autres = array($this->planeur('lancement'),
            $this->planeur('moteur'));
        $erreurs = $this->erreurs_planeur(
            array_merge($autres, array($limitee)));
        $this->assertCount(1, $erreurs);
        $this->assertStringContainsString('« Heures de vol »', $erreurs[0]);

        $lignes = array_merge($autres, array($limitee, $suite));
        $this->assertSame(array(), $this->erreurs_planeur($lignes));

        $moteur = new Grilles_moteur();
        $heures = array();
        foreach (array(0, 14, 15) as $deja) {
            $achats = $moteur->evaluer(
                array('domaine' => 'planeur') + $this->config($lignes),
                array('type_vol' => 0, 'lancement' => 2, 'hauteur' => 0,
                    'machine' => 'F-AAAA', 'duree' => 4,
                    'temps_moteur' => 0, 'heure' => '14h05',
                    'image' => 'VOL'),
                array(), function () { return array(); },
                function () use ($deja) { return $deja; });
            $heures[] = array_column(array_filter($achats, function ($a) {
                return $a['composante'] === 'heures';
            }), 'quantite', 'produit');
        }
        $this->assertSame(array(array('Heure' => 4.0),
            array('Heure' => 1.0, 'Double' => 3.0),
            array('Double' => 4.0)), $heures);

        $erreurs = $this->erreurs_planeur(array_merge($autres, array(
            $limitee, array('quantite_quota' => 30) + $limitee, $suite)));
        $this->assertCount(1, $erreurs);
        $this->assertStringContainsString('ligne 2', $erreurs[0]);
    }

    /**
     * Scénario: Une hauteur de largage oubliée est signalée
     *   Étant donné une grille qui facture le remorqué jusqu'à 350 m et
     *     au-dessus de 500 m
     *   Quand le trésorier la fait contrôler
     *   Alors le remorqué à 351 m est cité comme cas oublié
     *   Quand il complète la grille avec le cas général
     *   Alors aucune erreur n'est signalée
     */
    public function testHauteurOubliee()
    {
        $lignes = array(
            $this->planeur('lancement', array('hauteur' => array('-350'))),
            $this->planeur('lancement', array('hauteur' => array('501-')),
                array('quantite_parametre' => 2)),
            $this->planeur('heures'), $this->planeur('moteur'));
        $erreurs = $this->erreurs_planeur($lignes);
        $this->assertCount(1, $erreurs);
        $this->assertStringContainsString('351 m', $erreurs[0]);
        $this->assertStringContainsString('« Lancement »', $erreurs[0]);
        $this->assertStringNotContainsString(', 350 m', $erreurs[0]);

        $lignes[] = $this->planeur('lancement');
        $this->assertSame(array(), $this->erreurs_planeur($lignes));
    }

    /**
     * Scénario: Les cas particuliers successifs ne se contredisent pas
     *   Étant donné une ligne pour les jeunes sur le terrain du club, une
     *     pour le terrain du club, puis une pour les jeunes ailleurs
     *   Quand le trésorier fait contrôler la grille
     *   Alors aucune contradiction n'est signalée
     *   Mais sans la première ligne, les deux autres se contredisent
     */
    public function testCasParticuliersSuccessifs()
    {
        $ici = array('terrain' => array('LFAA'));
        $jeune = array('moins_25ans' => array(1));
        $lignes = $this->planeur_complet(array(
            $this->planeur('lancement', $ici + $jeune,
                array('quantite_parametre' => 2)),
            $this->planeur('lancement', $ici,
                array('quantite_parametre' => 3)),
            $this->planeur('lancement', $jeune,
                array('quantite_parametre' => 4))));
        $this->assertSame(array(), $this->erreurs_planeur($lignes));

        $erreurs = $this->erreurs_planeur(array_slice($lignes, 1));
        $this->assertCount(1, $erreurs);
        $this->assertStringContainsString('contredit', $erreurs[0]);
    }

    public function lignesPlaneurInvalides()
    {
        return array(
            'intervalle illisible' => array('500-300',
                array('hauteur' => array('500-300')), array()),
            'terrain inconnu' => array('LFZZ',
                array('terrain' => array('LFZZ')), array()),
            'tranches sans pas' => array('tranches', array(),
                array('quantite_fonction' => 'tranches',
                    'quantite_seuil' => 500)),
            'ticket inconnu' => array('ticket', array(),
                array('paiement' => 'ticket', 'ticket_type' => 9)),
            'ticket pour plusieurs unités' => array('ticket', array(),
                array('paiement' => 'ticket', 'ticket_type' => 0,
                    'quantite_parametre' => 2)),
            'libellé d\'un autre domaine' => array('{vol}', array(),
                array('libelle' => '{vol}')),
        );
    }

    /**
     * Scénario: Une ligne planeur incorrecte est refusée
     *   Étant donné une ligne dont un critère, une quantité, un mode de
     *     paiement ou un libellé n'a pas de sens
     *   Quand le trésorier fait contrôler la grille
     *   Alors l'erreur est signalée, avec la valeur en cause
     *
     * @dataProvider lignesPlaneurInvalides
     */
    public function testLignePlaneurInvalide($attendu, $criteres, $autres)
    {
        $erreurs = $this->erreurs_planeur(array(
            $this->planeur('lancement', $criteres, $autres),
            $this->planeur('heures'), $this->planeur('moteur')));
        $this->assertCount(1, $erreurs, implode("\n", $erreurs));
        $this->assertStringContainsString($attendu, $erreurs[0]);
    }

    /**
     * Scénario: Trop de critères combinés sont refusés sans bloquer GVV
     *   Étant donné une grille dont les critères se combinent à l'excès
     *   Quand le trésorier la fait contrôler
     *   Alors il lui est demandé de regrouper des lignes
     */
    public function testTropDeCombinaisons()
    {
        $lignes = array();
        for ($i = 1; $i < 60; $i++) {
            $lignes[] = $this->planeur('lancement', array(
                'hauteur' => array("$i-$i"), 'machine' => array('F-AAAA'),
                'moins_25ans' => array(1), 'double_commande' => array(1),
                'propriete' => array(1), 'terrain' => array('LFAA'),
                'categorie' => array(1)));
        }
        $erreurs = $this->erreurs_planeur($this->planeur_complet($lignes));
        $this->assertCount(1, $erreurs);
        $this->assertStringContainsString('trop de combinaisons',
            $erreurs[0]);
    }

    /**
     * Scénario: Les quantités d'un vol planeur
     *   Étant donné un vol de 4 heures sur un planeur plafonné à 3 heures,
     *     remorqué à 790 m, avec du temps moteur
     *   Quand il est facturé
     *   Alors les heures sont plafonnées, le temps moteur est repris
     *   Et seules les deux tranches entières de 100 m au-dessus de 500 m
     *     sont facturées
     *   Mais aucune tranche ne l'est pour un remorqué à 300 m
     */
    public function testQuantitesPlaneur()
    {
        $lignes = array(
            $this->planeur('lancement'),
            $this->planeur('supplements', array(), array(
                'quantite_fonction' => 'tranches',
                'quantite_seuil' => 500, 'quantite_pas' => 100)),
            $this->planeur('heures', array(),
                array('quantite_fonction' => 'duree_plafonnee')),
            $this->planeur('moteur', array(),
                array('quantite_fonction' => 'temps_moteur')));
        $quantites = function ($hauteur) use ($lignes) {
            return array_column($this->facturer_planeur($lignes,
                array('hauteur' => $hauteur)), 'quantite', 'composante');
        };
        $this->assertEquals(array('lancement' => 1, 'supplements' => 2,
            'heures' => 3, 'moteur' => 0.2), $quantites(790));
        $this->assertEquals(0, $quantites(300)['supplements']);
    }

    /**
     * Scénario: Le forfait et le tarif de remplacement
     *   Étant donné une grille qui double la quantité des pilotes au forfait
     *   Et un produit sans tarif à la date du vol, avec un remplaçant
     *   Quand un pilote au forfait, puis un autre, font un vol
     *   Alors seul le premier suit la ligne du forfait
     *   Et c'est le produit de remplacement qui est facturé
     */
    public function testForfaitEtProduitSansTarif()
    {
        $lignes = $this->planeur_complet(array($this->planeur('heures',
            array('forfait' => array('Double')), array(
                'produit' => 'Double', 'produit_defaut' => 'Heure',
                'quantite_parametre' => 2))));
        $heures = function ($forfait) use ($lignes) {
            $facture = $this->facturer_planeur($lignes,
                array('forfait' => $forfait));
            return array($facture[1]['produit'], $facture[1]['quantite']);
        };
        $this->assertEquals(array('Heure', 2), $heures(array('Double')));
        $this->assertEquals(array('Heure', 1), $heures(array()));
    }

    /**
     * Scénario: Un vol planeur non prévu est refusé
     *   Étant donné une grille des lancements qui ignore l'extérieur
     *   Quand un vol lancé à l'extérieur doit être facturé
     *   Alors il est refusé, en citant la grille à compléter
     */
    public function testLancementNonPrevu()
    {
        try {
            $this->facturer_planeur(array(
                $this->planeur('lancement',
                    array('lancement' => array(1, 2, 3))),
                $this->planeur('heures'), $this->planeur('moteur')),
                array('lancement' => 4));
            $this->fail('Le vol aurait dû être refusé');
        } catch (Cas_non_couvert_exception $e) {
            $this->assertSame('lancement', $e->composante);
        }
    }
}
