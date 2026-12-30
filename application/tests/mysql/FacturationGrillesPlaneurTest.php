<?php

/**
 * @feature Facturation et tarifs
 */

require_once __DIR__ . '/../integration/TransactionalTestCase.php';

/**
 * Facturation des vols planeur par grilles tarifaires, comparée aux modules
 * historiques. Tout est créé dans une transaction annulée en fin de test.
 */
class FacturationGrillesPlaneurTest extends TransactionalTestCase
{
    const DATE = '2098-06-15';
    const TICKET = 0;

    private $club;
    private $chargeur;
    private $section;
    private $compte;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (array('vols_avion_model', 'vols_planeur_model',
            'planeurs_model', 'event_model', 'achats_model', 'membres_model',
            'avions_model', 'sections_model', 'tarifs_model',
            'tickets_model', 'comptes_model', 'ecritures_model',
            'clotures_model', 'grilles_tarifaires_model') as $model) {
            $this->CI->load->model($model);
        }
        if (!isset($this->CI->gvv_model)) {
            $this->CI->gvv_model = $this->CI->tarifs_model;
        }
        foreach (array('club', 'program') as $fichier) {
            $this->CI->config->load($fichier, FALSE, TRUE);
        }
        foreach (array('Facturation' => 'facturation_generique',
            'Facturation_accabs' => 'module_accabs',
            'Facturation_ulm' => 'module_ulm',
            'Facturation_cpta' => 'module_cpta',
            'Facturation_dac' => 'module_dac',
            'Facturation_configurable' => 'grilles',
            'Comparateur_facturation' => 'comparateur',
            'Grilles_reprise' => 'grilles_reprise') as $classe => $nom) {
            $this->CI->load->library($classe, NULL, $nom);
        }
        $this->club = $this->CI->config->item('club');
        $this->garder_les_modeles();
        $this->fixtures();
    }

    protected function tearDown(): void
    {
        $this->CI->load = $this->chargeur;
        $this->CI->config->set_item('club', $this->club);
        unset($this->CI->facturation_club);
        parent::tearDown();
    }

    /**
     * Comme dans GVV, un modèle déjà chargé n'est pas recréé. Sinon chaque
     * achat simulé relirait la structure de toute la base.
     */
    private function garder_les_modeles()
    {
        $this->chargeur = $this->CI->load;
        $this->CI->load = new class($this->chargeur, $this->CI) {
            private $chargeur;
            private $CI;

            public function __construct($chargeur, $CI)
            {
                $this->chargeur = $chargeur;
                $this->CI = $CI;
            }

            public function model($modele, ...$autres)
            {
                return isset($this->CI->{strtolower($modele)})
                    || $this->chargeur->model($modele, ...$autres);
            }

            public function __call($methode, $arguments)
            {
                return $this->chargeur->$methode(...$arguments);
            }
        };
    }

    private function inserer($table, $data)
    {
        $this->assertNotFalse($this->CI->db->insert($table, $data), $table);
        return (int) $this->CI->db->insert_id();
    }

    private function compte($nom, $codec, $pilote)
    {
        $this->CI->db->query('INSERT INTO comptes'
            . ' (nom, codec, pilote, `desc`, club) VALUES (?, ?, ?, ?, ?)',
            array($nom, $codec, $pilote, 'test', $this->section));
        return (int) $this->CI->db->insert_id();
    }

    /** Produit et tarif, y compris si le club a déjà ce produit */
    private function produit($reference, $prix)
    {
        $cle = array('reference' => $reference, 'club' => $this->section);
        $connu = $this->CI->db->where($cle)->get('produits')->row_array();
        $id = $connu ? $connu['id'] : $this->inserer('produits', $cle
            + array('description' => $reference,
                'compte' => $this->compte));
        $this->inserer('tarifs', array('produit_id' => $id,
            'date' => '2090-01-01', 'prix' => $prix));
    }

    private function fixtures()
    {
        // Aucune configuration du club ne doit influencer les tests
        $this->CI->db->where('statut', 'active')
            ->update('facturation_configs', array('statut' => 'archivee'));

        $active = $this->CI->achats_model->section_id();
        $this->section = $active ? (int) $active
            : $this->inserer('sections', array('nom' => 'zz planeur'));
        $this->compte = $this->compte('zz ventes', '706', NULL);

        $prix = 10;
        foreach (array('', ' extérieur') as $lieu) {
            foreach (array('300m', '500m') as $hauteur) {
                $this->produit("Remorqué$lieu $hauteur", $prix++);
                $this->produit("Remorqué$lieu $hauteur -25ans", $prix++);
            }
        }
        foreach (array('Remorqué 100m', 'Remorqué concours', 'Treuillé',
            'Forfait heures', 'Treuillée', 'Lierstart ESW',
            'Sleepstart 2000ft', 'Sleepstart 3000ft', 'Forfait_illimité',
            'Forfait_illimité_-25', 'Forfait_annuel', 'Forfait_annuel_jeunes',
            'Forfait_début', 'Forfait_début_-25',
            'Complément_forfait_début', 'zz heure', 'zz forfait', 'zz moteur')
            as $reference) {
            $this->produit($reference, $prix++);
        }

        // Pilotes : jeune ou non, au forfait ou non
        foreach (array('zzjeune' => '2080-05-01', 'zzjeunef' => '2080-05-01',
            'zzvieux' => '2050-05-01', 'zzvieuxf' => '2050-05-01',
            'zzpayeur' => '2050-05-01') as $login => $naissance) {
            $this->inserer('membres', array('mlogin' => $login,
                'mnom' => 'Nom', 'mprenom' => $login, 'actif' => 1,
                'mdaten' => $naissance));
            $this->compte($login, '411', $login);
        }
        foreach (array('zzjeunef', 'zzvieuxf') as $login) {
            // Dans l'année du vol, et dans l'année en cours
            foreach (array('2098-02-01', date('Y') . '-02-01') as $date) {
                $this->inserer('achats', array('date' => $date,
                    'produit' => 'Forfait heures', 'quantite' => 1,
                    'prix' => 1, 'pilote' => $login, 'facture' => 0,
                    'saisie_par' => 'test', 'club' => $this->section));
            }
        }
        foreach (array(0, 1, 2) as $propriete) {
            $this->inserer('machinesp', array('mpconstruc' => 'Z',
                'mpmodele' => 'Z', 'mpimmat' => "F-ZZP$propriete",
                'mpprive' => $propriete, 'mprix' => 'zz heure',
                'mprix_forfait' => 'zz forfait',
                'mprix_moteur' => 'zz moteur', 'mmax_facturation' => 180,
                'club' => $this->section, 'actif' => 1));
        }
    }

    private function types_ticket($present)
    {
        foreach (array(self::TICKET, TREUIL, REM) as $type) {
            $this->CI->db->where('id', $type)->delete('type_ticket');
            if ($present) {
                $this->inserer('type_ticket', array('id' => $type,
                    'nom' => "zz $type"));
            }
        }
    }

    private function acheter($pilote, $produit, $quantite)
    {
        $this->inserer('achats', array('date' => '2098-03-01',
            'produit' => $produit, 'quantite' => $quantite, 'prix' => 1,
            'pilote' => $pilote, 'facture' => 0, 'saisie_par' => 'test',
            'club' => $this->section));
    }

    private function tickets($pilote, $nombre, $type = self::TICKET)
    {
        $this->inserer('tickets', array('date' => '2098-01-01',
            'pilote' => $pilote, 'quantite' => $nombre,
            'description' => 'achat', 'saisie_par' => 'test',
            'club' => $this->section, 'type' => $type));
    }

    private function vol($autres = array())
    {
        return $autres + array(
            'vpdate' => self::DATE, 'vppilid' => 'zzvieux',
            'vpmacid' => 'F-ZZP0', 'vpcdeb' => '14.05', 'vpcfin' => '15.35',
            'vpduree' => '90.00', 'vpobs' => '', 'vpdc' => 0,
            'vpcategorie' => 0, 'vpautonome' => 3, 'vpnumvi' => '',
            'vplieudeco' => 'LFOI', 'vpaltrem' => 500, 'facture' => 0,
            'payeur' => '', 'pourcentage' => 0, 'club' => $this->section,
            'remorqueur' => '', 'pilote_remorqueur' => '',
            'tempmoteur' => '0.00', 'vpticcolle' => 0,
        );
    }

    private function configuration($module)
    {
        $connus = $this->CI->grilles_tarifaires_model->connus('planeur',
            NULL);
        // Le club peut ne pas avoir saisi le terrain des modules
        $connus['terrains'][] = 'LFOI';
        $config = $this->CI->grilles_reprise->{"planeur_$module"}($connus);
        $this->CI->load->library('Grilles_validation');
        $this->assertSame(array(),
            $this->CI->grilles_validation->erreurs($config, $connus));
        return $config;
    }

    /**
     * Croise les lancements et les heures avec ce qui les modifie. Le
     * payeur, l'âge et le forfait varient d'un vol à l'autre : croiser le
     * tout prendrait plusieurs minutes.
     */
    private function vols()
    {
        $vols = array();
        foreach (array(0, 1, 2, 3, 4, 5) as $type) {
            foreach (array(300, 350, 351, 500, 599, 1250) as $hauteur) {
                foreach (array('LFOI', 'LFAY', NULL) as $terrain) {
                    $vols[] = $this->varier(count($vols), array(
                        'vpcategorie' => $type, 'vpaltrem' => $hauteur,
                        'vplieudeco' => $terrain));
                }
            }
            foreach (array(1, 2, 4) as $lancement) {
                foreach (array('F-ZZP0', 'F-ZZP1', 'F-ZZP2') as $machine) {
                    $vols[] = $this->varier(count($vols), array(
                        'vpcategorie' => $type, 'vpautonome' => $lancement,
                        'vpmacid' => $machine));
                }
            }
        }
        return $vols;
    }

    /** Toujours les mêmes valeurs pour un même numéro */
    private function varier($n, $vol)
    {
        $parts = array(0, 50, 100, 100);
        $choix = function ($champ, $valeurs) use ($n) {
            return $valeurs[crc32("$champ $n") % count($valeurs)];
        };
        $part = $choix('part', $parts);
        return $vol + array(
            'pourcentage' => $part,
            'payeur' => $part ? 'zzpayeur' : '',
            'vppilid' => $choix('pilote', array('zzjeune', 'zzjeunef',
                'zzvieux', 'zzvieuxf')),
            'vpduree' => $choix('duree', array('90.00', '200.00')),
            'tempmoteur' => $choix('moteur', array('0.00', '0.25')),
        );
    }

    public function modules()
    {
        return array(
            'accabs, sans ticket' => array('accabs', FALSE),
            'accabs, avec tickets' => array('accabs', TRUE),
            'ulm, avec tickets' => array('ulm', TRUE),
            'cpta, avec tickets' => array('cpta', TRUE),
        );
    }

    /**
     * Scénario: Les grilles facturent les vols planeur comme l'ancien module
     *   Étant donné les grilles équivalentes au module de facturation d'un
     *     club
     *   Et des pilotes jeunes ou non, au forfait ou non, avec ou sans ticket
     *   Quand un vol est facturé, quels que soient son type, son lancement,
     *     sa hauteur de largage, son terrain, son planeur et son payeur
     *   Alors les deux méthodes donnent les mêmes achats et décomptent les
     *     mêmes tickets
     *   Et rien n'est enregistré pendant la comparaison
     *
     * @dataProvider modules
     */
    public function testRepriseIdentique($module, $tickets)
    {
        $this->types_ticket($tickets);
        $this->tickets('zzjeune', 5);
        $this->tickets('zzpayeur', 5);
        foreach (array('zzjeune', 'zzvieux', 'zzpayeur') as $pilote) {
            $this->tickets($pilote, 5, TREUIL);
        }
        $config = $this->configuration($module);
        $achats = $this->CI->achats_model;
        $ancien = $this->CI->{"module_$module"};
        $avant = array($this->CI->db->count_all_results('achats'),
            $this->CI->db->count_all_results('tickets'));

        $decomptes = 0;
        $factures = 0;
        foreach ($this->vols() as $vol) {
            $vol = $this->vol($vol) + array('vpid' => 1);
            $vol += array('prive' => (int) substr($vol['vpmacid'], -1),
                'mprix' => 'zz heure', 'mprix_forfait' => 'zz forfait',
                'mprix_moteur' => 'zz moteur', 'mmax_facturation' => 180);
            $r = $this->CI->comparateur->comparer(
                function () use ($ancien, $achats, $vol) {
                    return array_merge($ancien->simuler_vol_planeur($vol),
                        $achats->tickets_simules());
                },
                function () use ($config, $achats, $vol) {
                    return array_merge($this->CI->grilles
                        ->essayer_vol_planeur($config, $vol),
                        $achats->tickets_simules());
                });
            $this->assertSame('identique', $r['resultat'],
                json_encode(array($vol, $r)));
            $factures += count($r['nouveau']);
            $decomptes += count($achats->tickets_simules());
        }

        // La comparaison n'a de sens que si les cas sont bien exercés
        $this->assertGreaterThan(200, $factures);
        $this->assertSame($tickets, $decomptes > 0);
        $this->assertSame($avant, array($this->CI->db->count_all_results('achats'),
            $this->CI->db->count_all_results('tickets')));
    }

    private function comparer_module($module, $config, $vol)
    {
        $achats = $this->CI->achats_model;
        $fiche = $this->CI->planeurs_model->get_by_id('mpimmat',
            $vol['vpmacid']);
        $vol += array('vpid' => 1, 'prive' => $fiche['mpprive'],
            'mprix' => $fiche['mprix'],
            'mprix_forfait' => $fiche['mprix_forfait'],
            'mprix_moteur' => $fiche['mprix_moteur'],
            'mmax_facturation' => $fiche['mmax_facturation']);
        $r = $this->CI->comparateur->comparer(
            function () use ($module, $achats, $vol) {
                return array_merge($this->CI->{"module_$module"}
                    ->simuler_vol_planeur($vol), $achats->tickets_simules());
            },
            function () use ($config, $achats, $vol) {
                return array_merge($this->CI->grilles->essayer_vol_planeur(
                    $config, $vol), $achats->tickets_simules());
            });
        $this->assertSame('identique', $r['resultat'],
            json_encode(array($vol, $r), JSON_UNESCAPED_UNICODE));
        return $r['nouveau'];
    }

    /**
     * Scénario: Les heures d'un forfait limité s'épuisent
     *   Étant donné des pilotes aux forfaits différents : illimité, de début
     *     avec ou sans complément, annuel, ou plusieurs à la fois
     *   Et qui ont déjà volé plus ou moins d'heures dans l'année
     *   Quand ils font un vol court, ou un vol de plus de cinq heures
     *   Alors les heures restantes sont au tarif du forfait, puis le reste
     *     du vol au tarif horaire, comme avec l'ancien module
     */
    public function testForfaitsLimites()
    {
        $this->types_ticket(FALSE);
        $config = $this->configuration('cpta');
        $forfaits = array(
            array('Forfait_illimité'), array('Forfait_illimité_-25'),
            array('Forfait_début'), array('Forfait_début_-25'),
            array('Forfait_début', 'Complément_forfait_début'),
            array('Forfait_annuel'), array('Forfait_annuel_jeunes'),
            array('Forfait_début', 'Forfait_annuel'),
            array('Forfait_illimité', 'Forfait_annuel'),
        );
        $partages = 0;
        foreach ($forfaits as $n => $produits) {
            foreach (array(0, 14, 15, 24.5, 28.5, 30) as $i => $heures) {
                $pilote = "zzf$n$i";
                $this->inserer('membres', array('mlogin' => $pilote,
                    'mnom' => 'Nom', 'mprenom' => $pilote, 'actif' => 1,
                    'mdaten' => '2050-05-01'));
                foreach ($produits as $produit) {
                    $this->acheter($pilote, $produit, 1);
                }
                if ($heures) {
                    $this->acheter($pilote, 'zz forfait', $heures);
                }
                foreach (array('60.00', '330.00') as $duree) {
                    $achats = $this->comparer_module('cpta', $config,
                        $this->vol(array('vppilid' => $pilote,
                            'vpautonome' => 2, 'vpduree' => $duree)));
                    $partages += count($achats) === 2;
                }
            }
        }
        // Trois forfaits de 15 h entamés à 14 h, trois de 30 h à 28 h 30
        $this->assertSame(6, $partages);
    }

    /**
     * Scénario: Le propriétaire d'un planeur banalisé ne paie pas ses heures
     *   Étant donné un planeur privé que son propriétaire prête au club
     *   Quand le propriétaire vole avec
     *   Alors ses heures ne sont pas facturées
     *   Quand un autre pilote vole avec
     *   Alors il paie ses heures
     *   Quand le planeur n'est plus prêté
     *   Alors les heures ne sont facturées à personne
     */
    public function testPlaneurBanalise()
    {
        $this->types_ticket(FALSE);
        $config = $this->configuration('cpta');
        $planeur = array('mpconstruc' => 'Z', 'mpmodele' => 'Z',
            'mpprive' => 1, 'proprio' => 'zzvieux', 'mprix' => 'zz heure',
            'mprix_forfait' => 'zz forfait', 'mprix_moteur' => 'zz moteur',
            'mmax_facturation' => 180, 'club' => $this->section,
            'actif' => 1);
        $nombre = array();
        foreach (array(1, 0) as $banalise) {
            $this->inserer('machinesp', $planeur + array(
                'mpimmat' => "F-ZZB$banalise", 'banalise' => $banalise));
            foreach (array('zzvieux', 'zzjeune') as $pilote) {
                $nombre[] = count($this->comparer_module('cpta', $config,
                    $this->vol(array('vppilid' => $pilote,
                        'vpmacid' => "F-ZZB$banalise",
                        'vpautonome' => 2))));
            }
        }
        $this->assertSame(array(0, 1, 0, 0), $nombre);
    }

    /**
     * Scénario: Le treuillard gagne une part de ticket à chaque treuillée
     *   Étant donné un vol treuillé dont le treuillard est connu
     *   Quand le vol est facturé, même un vol de découverte gratuit
     *   Alors le treuillard reçoit un dixième de ticket
     *   Mais rien n'est donné si le vol n'indique pas de treuillard
     */
    public function testCreditDuTreuillard()
    {
        $this->types_ticket(TRUE);
        $config = $this->configuration('cpta');
        foreach (array(0, VI, VE, CONCOURS) as $type) {
            foreach (array('zzvieux' => 1, '' => 0) as $treuillard => $n) {
                $lignes = $this->comparer_module('cpta', $config,
                    $this->vol(array('vpcategorie' => $type,
                        'vpautonome' => TREUIL,
                        'pilote_remorqueur' => $treuillard)));
                $credits = array_filter($lignes, function ($l) {
                    return !isset($l['produit']) && $l['quantite'] > 0;
                });
                $this->assertCount($n, $credits);
            }
        }
        $id = $this->CI->grilles_tarifaires_model->creer_brouillon($config);
        $this->assertSame(array(),
            $this->CI->grilles_tarifaires_model->activer($id));
        $this->CI->config->set_item('club', 'configurable');
        unset($this->CI->facturation_club);
        $vol = $this->vol(array('vpautonome' => TREUIL,
            'pilote_remorqueur' => 'zzvieuxf'));
        $vpid = $this->CI->vols_planeur_model->create($vol);
        $solde = function () {
            return round($this->CI->tickets_model->solde('zzvieuxf',
                TREUIL), 2);
        };
        $this->assertSame(0.1, $solde());
        $this->CI->vols_planeur_model->delete(array('vpid' => $vpid));
        $this->assertSame(0.0, $solde());
    }

    /**
     * Scénario: Un vol de découverte ne paie que ce qui dépasse 30 minutes
     *   Étant donné les grilles équivalentes au module d'un club belge
     *   Et des planeurs avec ou sans plafond de facturation
     *   Quand un vol de découverte, un vol d'essai ou un vol ordinaire
     *     dure de 20 minutes à plus de trois heures
     *   Alors la facturation est la même qu'avec l'ancien module
     *   Et une hauteur de remorqué sans prix empêche l'activation
     *
     * @dataProvider presence
     */
    public function testFranchise($tickets)
    {
        $this->types_ticket($tickets);
        $this->tickets('zzjeune', 5, REM);
        $this->tickets('zzpayeur', 5, TREUIL);
        $connus = $this->CI->grilles_tarifaires_model->connus('planeur',
            NULL);
        $config = $this->CI->grilles_reprise->planeur_dac($connus);
        $this->CI->load->library('Grilles_validation');
        $erreurs = $this->CI->grilles_validation->details($config, $connus);
        $this->assertCount(1, $erreurs, json_encode($erreurs));
        $this->assertSame('lancement', $erreurs[0]['composante']);
        $this->assertSame(array(REM),
            $erreurs[0]['criteres']['lancement']);

        $this->CI->db->where('mpimmat', 'F-ZZP2')->update('machinesp',
            array('mmax_facturation' => 0));
        $n = 0;
        $factures = 0;
        foreach (array(0, VI, VE, CONCOURS) as $type) {
            foreach (array('20.00', '30.00', '45.00', '200.00', '230.00')
                as $duree) {
                foreach (array('F-ZZP0', 'F-ZZP1', 'F-ZZP2') as $planeur) {
                    $factures += count($this->comparer_module('dac', $config,
                        $this->vol(array('vpcategorie' => $type,
                            'vpduree' => $duree, 'vpmacid' => $planeur,
                            'vpautonome' => array(REM, TREUIL, 2, 4)[$n % 4],
                            'vpaltrem' => array(2000, 3000)[$n % 2])
                            + $this->varier($n++, array()))));
                }
            }
        }
        $this->assertGreaterThan(60, $factures);
    }

    public function presence()
    {
        return array('sans ticket' => array(FALSE),
            'avec tickets' => array(TRUE));
    }

    private function resume($vpid)
    {
        $achats = $this->CI->db->where('vol_planeur', $vpid)
            ->order_by('id')->get('achats')->result_array();
        return array_map(function ($a) {
            return (float) $a['quantite'] . " {$a['produit']}"
                . " {$a['pilote']}{$a['description']}";
        }, $achats);
    }

    /**
     * Scénario: Un vol corrigé ne consomme pas un second ticket
     *   Étant donné un club passé à la facturation configurable
     *   Et un pilote qui a deux tickets de remorqué
     *   Quand il fait un vol remorqué
     *   Alors un ticket est décompté et seules les heures sont facturées
     *   Quand la durée du vol est corrigée
     *   Alors les heures sont refacturées et un seul ticket reste décompté
     *   Quand le vol est supprimé
     *   Alors le pilote retrouve ses deux tickets
     */
    public function testTicketDecompteUneSeuleFois()
    {
        $this->types_ticket(TRUE);
        $this->tickets('zzvieux', 2);
        if (!$this->CI->db->where('oaci', 'LFOI')
            ->count_all_results('terrains')) {
            $this->inserer('terrains', array('oaci' => 'LFOI'));
        }
        $modele = $this->CI->grilles_tarifaires_model;
        $id = $modele->creer_brouillon($this->configuration('accabs'));
        $this->assertSame(array(), $modele->activer($id));
        $this->CI->config->set_item('club', 'configurable');
        unset($this->CI->facturation_club);
        $solde = function () {
            return (float) $this->CI->tickets_model->solde('zzvieux',
                self::TICKET);
        };

        $vol = $this->vol();
        $vol['vpid'] = $this->CI->vols_planeur_model->create($vol);
        $this->assertSame(1.0, $solde());
        $this->assertSame(
            array('1.5 zz heure zzvieux à 14h05  sur F-ZZP0'),
            $this->resume($vol['vpid']));
        $config = $this->CI->db->select('facturation_config_id AS id')
            ->where('vol_planeur', $vol['vpid'])->get('achats')
            ->row_array();
        $this->assertSame((string) $id, (string) $config['id']);

        $this->CI->vols_planeur_model->update('vpid',
            array('vpduree' => '60.00') + $vol);
        $this->assertSame(1.0, $solde());
        $this->assertSame(
            array('1 zz heure zzvieux à 14h05  sur F-ZZP0'),
            $this->resume($vol['vpid']));

        $this->CI->vols_planeur_model->delete(
            array('vpid' => $vol['vpid']));
        $this->assertSame(2.0, $solde());
        $this->assertSame(array(), $this->resume($vol['vpid']));
    }

    /**
     * Scénario: Un tarif peut dépendre de la catégorie du membre
     *   Étant donné une grille qui offre les heures d'une catégorie
     *   Quand un membre de cette catégorie et un autre membre volent
     *   Alors seul l'autre membre paie ses heures
     *   Et la grille est signalée comme utilisant cette catégorie
     */
    public function testTarifSelonLaCategorie()
    {
        $categorie = $this->inserer('categories_facturation',
            array('nom' => 'zz offerte'));
        $this->CI->db->where('mlogin', 'zzjeune')->update('membres',
            array('categorie_facturation' => $categorie));
        $config = $this->configuration('accabs');
        array_unshift($config['lignes'], array('composante' => 'heures',
            'criteres' => array('categorie' => array($categorie))));
        $compter = function ($pilote) use ($config) {
            return array_column($this->CI->grilles->essayer_vol_planeur(
                $config, $this->vol(array('vppilid' => $pilote,
                    'vpautonome' => 2, 'vpid' => 0))), 'produit');
        };

        $this->assertSame(array(), $compter('zzjeune'));
        $this->assertSame(array('zz heure'), $compter('zzvieux'));

        $modele = $this->CI->grilles_tarifaires_model;
        $this->assertSame(array(),
            $modele->versions_citant('categorie', $categorie));
        $id = $modele->creer_brouillon($config);
        $this->assertSame(array((string) $id), array_map('strval',
            array_column($modele->versions_citant('categorie', $categorie),
                'id')));
    }

    /**
     * Scénario: Un vol planeur garde sa facturation si sa modification est
     *     refusée
     *   Étant donné un vol déjà facturé, pour lequel un ticket est décompté
     *   Quand on le déplace à une date où ses produits n'ont pas de tarif
     *   Alors la modification est refusée avec une explication
     *   Et le vol, sa facturation et le ticket décompté sont inchangés
     *
     * @dataProvider modulesDeFacturation
     */
    public function testRefusSansTarifConserveLaFacturation($module)
    {
        $this->types_ticket(TRUE);
        $this->tickets('zzvieux', 2);
        if (!$this->CI->db->where('oaci', 'LFOI')
            ->count_all_results('terrains')) {
            $this->inserer('terrains', array('oaci' => 'LFOI'));
        }
        // Dates sans aucun tarif, même celui d'un produit du club
        $this->CI->db->where('date <', '2090-01-01')->delete('tarifs');
        $modele = $this->CI->grilles_tarifaires_model;
        $this->assertSame(array(), $modele->activer(
            $modele->creer_brouillon($this->configuration('accabs'))));
        $this->CI->config->set_item('club', $module);
        unset($this->CI->facturation_club);

        $vol = $this->vol();
        $vol['vpid'] = $this->CI->vols_planeur_model->create($vol);
        $solde = $this->CI->tickets_model->solde('zzvieux', self::TICKET);
        $this->assertEquals(1, $solde);
        $avant = $this->resume($vol['vpid']);
        $this->assertNotEmpty($avant);

        $message = '';
        try {
            $this->CI->vols_planeur_model->update('vpid',
                array('vpdate' => '2089-06-15') + $vol);
        } catch (Exception $e) {
            $message = $e->getMessage();
        }
        $this->assertStringContainsString("n'existe pas dans les tarifs",
            $message);
        $this->assertSame($avant, $this->resume($vol['vpid']));
        $this->assertEquals($solde,
            $this->CI->tickets_model->solde('zzvieux', self::TICKET));
        $enregistre = $this->CI->db->where('vpid', $vol['vpid'])
            ->get('volsp')->row_array();
        $this->assertSame(self::DATE, $enregistre['vpdate']);
    }

    public function modulesDeFacturation()
    {
        return array('module Abbeville' => array('accabs'),
            'configurable' => array('configurable'));
    }
}
