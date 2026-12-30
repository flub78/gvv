<?php

/**
 * @feature Facturation et tarifs
 */

require_once __DIR__ . '/../integration/TransactionalTestCase.php';

/**
 * Facturation des vols avion par grilles tarifaires, comparée au module
 * générique. Tout est créé dans une transaction annulée en fin de test.
 */
class FacturationGrillesAvionTest extends TransactionalTestCase
{
    const DATE = '2098-06-15';
    const MACHINE = 'F-ZZGT';

    private $club;
    private $section;
    private $vaid;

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
            'Facturation_configurable' => 'grilles',
            'Grilles_reprise' => 'grilles_reprise') as $classe => $nom) {
            $this->CI->load->library($classe, NULL, $nom);
        }
        $this->club = $this->CI->config->item('club');
        $this->fixtures();
    }

    protected function tearDown(): void
    {
        $this->choisir($this->club);
        parent::tearDown();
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

    private function fixtures()
    {
        // Aucune configuration du club ne doit influencer les tests
        $this->CI->db->where('statut', 'active')
            ->update('facturation_configs', array('statut' => 'archivee'));

        $active = $this->CI->achats_model->section_id();
        $this->section = $active ? (int) $active
            : $this->inserer('sections', array('nom' => 'zz grilles'));
        foreach (array('zzpilote', 'zzpayeur') as $login) {
            $this->inserer('membres', array('mlogin' => $login,
                'mnom' => 'Nom', 'mprenom' => $login, 'actif' => 1));
            $this->compte($login, '411', $login);
        }
        $compte = $this->compte('zz heures', '706', NULL);
        foreach (array('zz heure' => 100, 'zz dc' => 20, 'zz prop' => 60)
            as $reference => $prix) {
            $id = $this->inserer('produits', array(
                'reference' => $reference, 'compte' => $compte,
                'description' => "Tarif $reference",
                'club' => $this->section));
            $this->inserer('tarifs', array('produit_id' => $id,
                'date' => '2090-01-01', 'prix' => $prix));
        }
        $this->inserer('machinesa', array('macconstruc' => 'Z',
            'macmodele' => 'Z', 'macimmat' => self::MACHINE,
            'maprix' => 'zz heure', 'maprixdc' => 'zz dc',
            'maprixproprio' => 'zz prop', 'club' => $this->section));
        $this->vaid = $this->inserer('volsa', $this->vol());
    }

    private function vol($autres = array())
    {
        return $autres + array(
            'vadate' => self::DATE, 'vapilid' => 'zzpilote',
            'vamacid' => self::MACHINE, 'vacdeb' => '10.00',
            'vacfin' => '11.50', 'vaduree' => '1.50', 'vaobs' => '',
            'vadc' => 0, 'vacategorie' => 0, 'vaatt' => 1, 'facture' => 0,
            'payeur' => '', 'pourcentage' => 0, 'club' => $this->section,
            'vahdeb' => '10.00', 'vahfin' => '11.50', 'gel' => 0,
            'vainst' => '', 'valieudeco' => '', 'valieuatt' => '',
            'local' => 0, 'nuit' => 0, 'reappro' => 0, 'essence' => 0,
        );
    }

    private function choisir($module)
    {
        $this->CI->config->set_item('club', $module);
        unset($this->CI->facturation_club);
    }

    private function reprise($autres = array())
    {
        $connus = $this->CI->grilles_tarifaires_model->connus('avion', NULL);
        return $autres + $this->CI->grilles_reprise->avion_generique(
            $connus['produits']);
    }

    private function activer($config)
    {
        $id = $this->CI->grilles_tarifaires_model->creer_brouillon($config);
        $this->assertSame(array(),
            $this->CI->grilles_tarifaires_model->activer($id));
        return $id;
    }

    /** « quantité produit pilote libellé » de chaque achat */
    private function resume($achats)
    {
        return array_map(function ($a) {
            return (float) $a['quantite'] . " {$a['produit']}"
                . " {$a['pilote']} {$a['description']}";
        }, $achats);
    }

    public function cas()
    {
        $vol = '15/06/2098 10.00 ' . self::MACHINE;
        $heures = "1.5 zz heure zzpilote $vol";
        $dc = '1.5 zz dc zzpilote Tarif zz dc';
        $payeur = array('payeur' => 'zzpayeur');
        return array(
            'ordinaire' => array(array(), array($heures)),
            'double commande' => array(array('vadc' => 1),
                array($heures, $dc)),
            'découverte' => array(
                array('vacategorie' => 1, 'vadc' => 1), array()),
            'essai' => array(array('vacategorie' => 2), array()),
            'remorquage' => array(array('vacategorie' => 3), array()),
            'propriétaire' => array(array('vacategorie' => 4, 'vadc' => 1),
                array("1.5 zz prop zzpilote $vol", $dc)),
            'porte ouverte' => array(array('vacategorie' => 5), array()),
            'BIA' => array(array('vacategorie' => 6), array()),
            'convoyage' => array(array('vacategorie' => 7, 'vadc' => 1),
                array("0.75 zz heure zzpilote $vol Convoyage", $dc)),
            'remise en vol' => array(
                array('vacategorie' => 8, 'vadc' => 1),
                array("$heures Remise en vol")),
            'standardisation' => array(
                array('vacategorie' => 9, 'vadc' => 1), array()),
            'solo supervisé' => array(array('vacategorie' => 10),
                array("$heures Solo supervisé", $dc)),
            'vol DC' => array(array('vacategorie' => 11),
                array("$heures DC", $dc)),
            'partagé' => array(array('pourcentage' => 50) + $payeur, array(
                "0.75 zz heure zzpilote $vol facturation_shared_50",
                "0.75 zz heure zzpayeur $vol facturation_shared_50")),
            'payé par un autre, supplément au pilote' => array(
                array('pourcentage' => 100, 'vadc' => 1) + $payeur, array(
                "1.5 zz heure zzpayeur $vol facturation_paid_for"
                    . ' Nom zzpilote', $dc)),
        );
    }

    /**
     * Scénario: Les grilles reprises facturent comme le module générique
     *   Étant donné un club qui utilise la facturation générique
     *   Et les grilles tarifaires qui en sont l'équivalent
     *   Quand un vol avion de n'importe quel type est facturé
     *   Alors les deux méthodes donnent les produits, quantités, libellés et
     *     payeurs attendus
     *
     * @dataProvider cas
     */
    public function testRepriseIdentique($vol, $attendu)
    {
        $vol = $this->vol($vol) + array('vaid' => $this->vaid);
        $avant = $this->CI->db->count_all_results('achats');

        $ancien = $this->CI->facturation_generique->simuler_vol_avion($vol);
        $nouveau = $this->CI->grilles->essayer_vol_avion($this->reprise(),
            $vol);

        $this->assertSame($attendu, $this->resume($ancien), 'générique');
        $this->assertSame($attendu, $this->resume($nouveau), 'grilles');
        $this->assertSame(array_column($ancien, 'prix'),
            array_column($nouveau, 'prix'));
        $this->assertSame($avant,
            $this->CI->db->count_all_results('achats'));
    }

    /**
     * Scénario: Un vol est facturé avec les grilles en vigueur
     *   Étant donné un club passé à la facturation configurable
     *   Et des grilles tarifaires activées
     *   Quand un vol en double commande est saisi, puis sa durée corrigée
     *   Alors les heures et le supplément sont facturés, puis refacturés
     *   Et chaque achat garde la référence des grilles appliquées
     */
    public function testVolFactureEtRefacture()
    {
        $id = $this->activer($this->reprise());
        $this->choisir('configurable');
        $vol = $this->vol(array('vadc' => 1));
        $vol['vaid'] = $this->CI->vols_avion_model->create($vol);
        $lire = function () use ($vol) {
            return $this->CI->db->where('vol_avion', $vol['vaid'])
                ->order_by('id')->get('achats')->result_array();
        };

        $achats = $lire();
        $this->assertSame(array('1.50', '1.50'),
            array_column($achats, 'quantite'));
        $this->assertSame(array('100.00', '20.00'),
            array_column($achats, 'prix'));
        $this->assertSame(array((string) $id, (string) $id),
            array_column($achats, 'facturation_config_id'));

        $this->CI->vols_avion_model->update('vaid',
            array('vaduree' => '2.00') + $vol);
        $this->assertSame(array('2.00', '2.00'),
            array_column($lire(), 'quantite'));
    }

    /**
     * Scénario: Le vol suit les grilles de sa date et de sa section
     *   Étant donné des grilles communes, remplacées à partir d'une date
     *   Et des grilles propres à une section à partir d'une date ultérieure
     *   Quand on cherche les grilles d'un vol
     *   Alors ce sont celles en vigueur à sa date
     *   Et celles de sa section l'emportent dès qu'elles existent
     */
    public function testChoixDeLaVersion()
    {
        $a = $this->activer($this->reprise(
            array('date_effet' => '2098-01-01')));
        $b = $this->activer($this->reprise(
            array('date_effet' => '2098-07-01')));
        $lignes = array(array('composante' => 'heures',
            'produit_source' => 'machine_heure', 'libelle' => '{vol}'));
        $s = $this->activer(array('date_effet' => '2098-10-01',
            'club' => $this->section, 'lignes' => $lignes)
            + $this->reprise());
        $choix = function ($section, $date) {
            $c = $this->CI->grilles_tarifaires_model->en_vigueur('avion',
                $section, $date);
            return $c ? (int) $c['id'] : NULL;
        };

        $this->assertNull($choix($this->section, '2097-12-31'));
        $this->assertSame($a, $choix($this->section, '2098-01-01'));
        $this->assertSame($a, $choix($this->section, '2098-06-30'));
        $this->assertSame($b, $choix($this->section, '2098-07-01'));
        $this->assertSame($s, $choix($this->section, '2098-10-01'));
        $this->assertSame($b, $choix(0, '2098-10-01'));
        $this->assertNull($this->CI->grilles_tarifaires_model->en_vigueur(
            'planeur', $this->section, '2098-10-01'));
    }

    /**
     * Scénario: Une nouvelle version remplace celle de même date d'effet
     *   Étant donné des grilles actives
     *   Quand une version de même date d'effet est activée
     *   Alors la première est archivée, et reste consultable
     *   Et une version déjà activée ne peut pas l'être de nouveau
     */
    public function testVersionRemplacee()
    {
        $modele = $this->CI->grilles_tarifaires_model;
        $a = $this->activer($this->reprise());
        $b = $this->activer($this->reprise());

        $this->assertSame('archivee', $modele->charger($a)['statut']);
        $this->assertCount(count($this->reprise()['lignes']),
            $modele->charger($a)['lignes']);
        $this->assertSame((string) $b, (string) $modele->en_vigueur('avion',
            $this->section, self::DATE)['id']);
        $this->assertCount(1, $modele->activer($b));
    }

    /**
     * Scénario: Des grilles invalides ne peuvent pas être activées
     *   Étant donné un brouillon qui oublie des types de vol
     *   Quand le trésorier veut l'activer
     *   Alors l'activation est refusée avec la raison
     *   Et les vols continuent de suivre les grilles précédentes
     */
    public function testActivationRefusee()
    {
        $modele = $this->CI->grilles_tarifaires_model;
        $a = $this->activer($this->reprise());
        $config = $this->reprise();
        $config['lignes'] = array_slice($config['lignes'], 0, 2);
        $id = $modele->creer_brouillon($config);

        $this->assertCount(1, $modele->activer($id));
        $this->assertSame('brouillon', $modele->charger($id)['statut']);
        $this->assertSame((string) $a, (string) $modele->en_vigueur('avion',
            $this->section, self::DATE)['id']);
    }

    /**
     * Scénario: Des grilles avion ne facturent pas les vols planeur
     *   Étant donné un club qui n'a que des grilles pour l'avion
     *   Quand un vol planeur doit être facturé
     *   Alors il est refusé, et non enregistré sans être facturé
     */
    public function testPlaneurRefuse()
    {
        $this->activer($this->reprise());
        $this->expectExceptionMessage('facturation_no_configuration');
        $this->CI->grilles->verifie_facturable('planeur',
            array('vpdate' => self::DATE));
    }

    /**
     * Scénario: Un brouillon se modifie, une version active non
     *   Étant donné un brouillon de grilles
     *   Quand son contenu est remplacé
     *   Alors le nouveau contenu est relu à l'identique
     *   Quand la version est activée, puis qu'on tente de la modifier ou de
     *     la supprimer
     *   Alors son contenu reste celui qui a été activé
     */
    public function testModificationDuBrouillonSeulement()
    {
        $model = $this->CI->grilles_tarifaires_model;
        $id = $model->creer_brouillon($this->reprise());
        $config = $model->charger($id);
        $avant = $model->empreinte($config);
        $config['commentaire'] = 'Nouveau tarif';
        $config['lignes'] = array_reverse($config['lignes']);
        $model->modifier_brouillon($id, $config);
        $relu = $model->charger($id);
        $this->assertSame('Nouveau tarif', $relu['commentaire']);
        $this->assertCount(count($config['lignes']), $relu['lignes']);
        $this->assertNotSame($avant, $model->empreinte($relu));

        $model->modifier_brouillon($id, $this->reprise());
        $this->assertSame(array(), $model->activer($id));
        $actif = $model->empreinte($model->charger($id));
        $this->assertFalse($model->modifier_brouillon($id, $config));
        $model->supprimer_brouillon($id);
        $this->assertSame($actif, $model->empreinte($model->charger($id)));
    }

    /**
     * Scénario: Une version retirée ne s'applique plus
     *   Étant donné une version active pour une section
     *   Quand le trésorier la retire
     *   Alors plus aucune grille ne s'applique aux vols de sa période
     *   Et elle reste dans la liste des versions
     */
    public function testVersionRetiree()
    {
        $model = $this->CI->grilles_tarifaires_model;
        $id = $this->activer($this->reprise());
        $this->assertNotNull(
            $model->en_vigueur('avion', $this->section, self::DATE));
        $model->archiver($id);
        $this->assertNull(
            $model->en_vigueur('avion', $this->section, self::DATE));
        $statuts = array_column($model->lister('avion'), 'statut', 'id');
        $this->assertSame('archivee', $statuts[$id]);
    }

    /**
     * Scénario: Le simulateur annonce ce qui sera réellement facturé
     *   Étant donné des grilles en vigueur
     *   Quand un vol est simulé avant d'être saisi, avec ou sans partage
     *   Alors les produits, quantités, prix, libellés et payeurs annoncés
     *     sont ceux des achats créés à la saisie du vol
     *   Et chaque ligne annoncée indique la ligne de grille en cause
     */
    public function testSimulationIdentiqueALaFacturation()
    {
        $this->activer($this->reprise());
        $config = $this->CI->grilles_tarifaires_model->en_vigueur('avion',
            $this->section, self::DATE);
        $champs = array_flip(array('date', 'produit', 'quantite', 'prix',
            'description', 'pilote', 'machine'));
        $reduire = function ($achats) use ($champs) {
            return array_map(function ($a) use ($champs) {
                $a = array_intersect_key($a, $champs);
                ksort($a);
                $a['quantite'] = sprintf('%.2f', $a['quantite']);
                $a['prix'] = sprintf('%.2f', $a['prix']);
                return $a;
            }, $achats);
        };
        foreach (array(0, 50, 100) as $part) {
            $vol = $this->vol(array('vadc' => 1, 'pourcentage' => $part,
                'payeur' => $part ? 'zzpayeur' : ''));
            $simules = $this->CI->grilles->essayer_vol_avion($config,
                $vol + array('vaid' => 0));
            $this->assertSame(array('composante' => 'heures', 'rang' => 6),
                $simules[0]['origine']);
            $this->assertSame(
                array('heures' => array(6), 'supplements' => array(1)),
                array_map(function ($rangs) {
                    return array_slice($rangs, 0, 1);
                }, $this->CI->grilles->lignes_appliquees($config,
                    $vol + array('vaid' => 0))));

            $this->choisir('configurable');
            $vaid = $this->CI->vols_avion_model->create($vol);
            $reels = $this->CI->db->where('vol_avion', $vaid)
                ->order_by('id')->get('achats')->result_array();
            $this->assertNotEmpty($reels);
            $this->assertSame($reduire($reels), $reduire($simules));
        }
    }

    /**
     * Scénario: Un vol garde sa facturation si sa modification est refusée
     *   Étant donné un vol en double commande déjà facturé
     *   Quand on le déplace à une date où ses produits n'ont pas de tarif
     *   Alors la modification est refusée avec une explication
     *   Et le vol et sa facturation sont inchangés
     *
     * @dataProvider modules
     */
    public function testRefusSansTarifConserveLaFacturation($module)
    {
        $this->activer($this->reprise());
        $this->choisir($module);
        $vol = $this->vol(array('vadc' => 1));
        $vol['vaid'] = $this->CI->vols_avion_model->create($vol);
        $achats = function () use ($vol) {
            return $this->CI->db->where('vol_avion', $vol['vaid'])
                ->order_by('id')->get('achats')->result_array();
        };
        $avant = $achats();
        $this->assertCount(2, $avant);

        $message = '';
        try {
            $this->CI->vols_avion_model->update('vaid',
                array('vadate' => '2089-06-15') + $vol);
        } catch (Exception $e) {
            $message = $e->getMessage();
        }
        $this->assertStringContainsString('zz heure', $message);
        $this->assertSame($avant, $achats());
        $enregistre = $this->CI->db->where('vaid', $vol['vaid'])
            ->get('volsa')->row_array();
        $this->assertSame(self::DATE, $enregistre['vadate']);
    }

    public function modules()
    {
        return array('module générique' => array(''),
            'configurable' => array('configurable'));
    }

    /**
     * Scénario: Un brouillon modifié ailleurs n'est pas écrasé
     *   Étant donné un brouillon affiché par deux personnes
     *   Quand l'une l'enregistre, puis l'autre
     *   Alors le second enregistrement est refusé
     *   Et le brouillon garde la première modification
     */
    public function testModificationSimultaneeRefusee()
    {
        $model = $this->CI->grilles_tarifaires_model;
        $id = $model->creer_brouillon($this->reprise());
        $affiche = $model->charger($id);
        $vu = $model->empreinte($affiche);

        $this->assertTrue($model->modifier_brouillon($id,
            array('commentaire' => 'première') + $affiche, $vu));
        $this->assertFalse($model->modifier_brouillon($id,
            array('commentaire' => 'seconde') + $affiche, $vu));
        $relu = $model->charger($id);
        $this->assertSame('première', $relu['commentaire']);
    }

    /**
     * Scénario: Le trésorier est averti d'un produit absent d'une section
     *   Étant donné des grilles communes à deux sections
     *   Quand une ligne facture un produit que l'une d'elles n'a pas
     *   Alors ce produit est signalé pour cette section seulement
     *   Mais il ne l'est pas si la ligne a un remplaçant dans cette section
     *   Et il ne l'est pas pour des grilles propres à une section
     */
    public function testProduitAbsentDUneSection()
    {
        $autre = $this->inserer('sections', array('nom' => 'zz autre'));
        $this->inserer('produits', array('reference' => 'zz ailleurs',
            'compte' => $this->compte('zz autre', '706', NULL),
            'description' => 'x', 'club' => $autre));
        $sections = array($this->section => 'Ici', $autre => 'Là-bas');
        $absents = function ($ligne, $club = NULL) use ($sections) {
            return $this->CI->grilles_tarifaires_model->produits_absents(
                $this->reprise(array('club' => $club, 'lignes' => array(
                    $ligne + Grilles_vocabulaire::LIGNE))), $sections);
        };
        $ligne = array('composante' => 'heures',
            'produit_source' => 'produit', 'produit' => 'zz heure');

        $this->assertSame(array('Là-bas' => array('zz heure')),
            $absents($ligne));
        $this->assertSame(array(), $absents(
            array('produit_defaut' => 'zz ailleurs') + $ligne));
        $this->assertSame(array(), $absents($ligne, $autre));
    }
}
