<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

require_once __DIR__ . '/Grilles_vocabulaire.php';

/**
 * Configurations équivalentes aux modules de facturation historiques
 * (EF18). Le comparateur vérifie qu'elles donnent les mêmes achats.
 */
class Grilles_reprise {

    /** Antérieure à tous les vols */
    const DEBUT = '1900-01-01';

    /** Facturé si la machine n'a pas de tarif propriétaire */
    const PROPRIETAIRE = 'hdv_proprio';

    /** Aérodrome du club ACCABS, écrit dans son module */
    const TERRAIN_ACCABS = 'LFOI';

    const FORFAIT = 'Forfait heures';

    const TICKET_REMORQUE = 0;

    const TYPE_STANDARD = 0;
    const TYPE_PROPRIETAIRE = 4;

    /**
     * Équivalent de Facturation::facture_vol_avion()
     *
     * @param array $produits références connues du club
     */
    public function avion_generique($produits) {
        $lignes = array(array(
            'composante' => 'exceptions',
            'criteres' => array('type_vol' => array(VI, VE, REM, PO, BIA,
                STANDARDISATION)),
        ));

        $proprietaire = $this->heures(self::TYPE_PROPRIETAIRE);
        $proprietaire['produit_source'] = 'machine_proprio';
        if (in_array(self::PROPRIETAIRE, $produits, TRUE)) {
            $proprietaire['produit_defaut'] = self::PROPRIETAIRE;
        }
        $lignes[] = $proprietaire;
        $lignes[] = array('quantite_parametre' => 0.5)
            + $this->heures(CONVOYAGE, ' Convoyage');
        $lignes[] = $this->heures(REMISE_EN_VOL, ' Remise en vol');
        $lignes[] = $this->heures(VOL_SOLO_SUPERVISE, ' Solo supervisé');
        $lignes[] = $this->heures(VOL_DC, ' DC');
        $lignes[] = $this->heures(NULL);

        $lignes[] = $this->supplement(array(
            'type_vol' => array(self::TYPE_STANDARD,
                self::TYPE_PROPRIETAIRE, CONVOYAGE),
            'double_commande' => array(1)));
        $lignes[] = $this->supplement(array(
            'type_vol' => array(VOL_SOLO_SUPERVISE, VOL_DC)));

        return array(
            'domaine' => 'avion',
            'club' => NULL,
            'date_effet' => self::DEBUT,
            'commentaire' => 'Équivalent du module générique',
            'lignes' => $lignes,
        );
    }

    private function heures($type, $mention = '') {
        return array(
            'composante' => 'heures',
            'criteres' => $type === NULL
                ? array() : array('type_vol' => array($type)),
            'produit_source' => 'machine_heure',
            'libelle' => '{vol}' . $mention,
        );
    }

    /**
     * Le module historique facture toujours le supplément au pilote, même
     * si un payeur prend le vol. Reproduit à l'identique (décision du
     * 2026-12-29).
     */
    private function supplement($criteres) {
        return array(
            'composante' => 'supplements',
            'criteres' => $criteres,
            'produit_source' => 'machine_dc',
            'libelle' => '{description}',
            'facture_a' => 'pilote',
            'ignorer_prix_nul' => 1,
        );
    }

    /**
     * Équivalent de Facturation_accabs::facture_vol_planeur()
     *
     * @param array $connus voir Grilles_tarifaires_model::connus()
     */
    public function planeur_accabs($connus) {
        $gratuits = array(VI, VE, VP_BIA);
        $types = $this->types_ordinaires($connus, $gratuits);
        $lancements = array_merge(
            $this->remorques($connus, $types, '-350', 'Remorqué',
                array('terrain' => array(self::TERRAIN_ACCABS))),
            $this->remorques($connus, $types, '-350',
                'Remorqué extérieur'),
            $this->remorques($connus, $types, NULL, 'Remorqué',
                array('terrain' => array(self::TERRAIN_ACCABS))),
            $this->remorques($connus, $types, NULL, 'Remorqué extérieur'));
        $heures = array(
            $this->ligne('heures',
                array('propriete' => array(PROPRIO_PRIVE)), 'aucun'),
            $this->ligne('heures', array(
                'propriete' => array(0, 2),
                'forfait' => array(self::FORFAIT)), 'machine_forfait',
                ' à {heure}  sur {machine} au forfait', 'duree_plafonnee'),
            $this->ligne('heures', array(), 'machine_heure',
                ' à {heure}  sur {machine}', 'duree_plafonnee'),
        );
        return $this->planeur($gratuits, $types, $lancements, $heures,
            'accabs');
    }

    /**
     * Équivalent de Facturation_ulm::facture_vol_planeur(). Il cherche le
     * forfait dans l'année en cours, et non dans celle du vol.
     */
    public function planeur_ulm($connus) {
        $gratuits = array(VI, VE);
        $types = $this->types_ordinaires($connus, $gratuits);
        $lancements = array_merge(
            $this->remorques($connus, $types, '300-300', 'Remorqué'),
            $this->remorques($connus, $types, NULL, 'Remorqué'));
        $heures = array();
        foreach (array(
            array('propriete' => array(PROPRIO_PRIVE)),
            array()) as $criteres) {
            $prive = $criteres ? ' privé' : '';
            $quantite = $criteres ? 'duree' : 'duree_plafonnee';
            $libelle = " à {heure} $prive sur {machine}";
            $heures[] = $this->ligne('heures', $criteres
                + array('forfait_en_cours' => array(self::FORFAIT)),
                'machine_forfait', $libelle . ' au forfait', $quantite);
            $heures[] = $this->ligne('heures', $criteres, 'machine_heure',
                $libelle, $quantite);
        }
        return $this->planeur($gratuits, $types, $lancements, $heures,
            'ulm');
    }

    /**
     * Équivalent de Facturation_cpta::facture_vol_planeur()
     *
     * Le forfait complémentaire passe avant les autres : il porte le quota
     * à 30 h, même pour un forfait début.
     */
    public function planeur_cpta($connus) {
        $paye = array('titre_prive' => array(0));
        $depart = ' à {heure}  sur {machine}';
        $heures = array($this->ligne('heures',
            array('titre_prive' => array(1)), 'aucun'));
        $limites = array();
        foreach (array(
            array(NULL, array('Forfait_illimité', 'Forfait_illimité_-25')),
            array(30, array('Complément_forfait_début')),
            array(15, array('Forfait_début', 'Forfait_début_-25')),
            array(30, array('Forfait_annuel', 'Forfait_annuel_jeunes')),
        ) as $forfait) {
            list($quota, $produits) = $forfait;
            $produits = array_values(array_intersect($produits,
                $connus['produits']));
            if (!$produits) {
                continue;
            }
            $heures[] = array('quantite_quota' => $quota)
                + $this->ligne('heures',
                    $paye + array('forfait' => $produits),
                    'machine_forfait', $depart . ' au forfait', 'duree');
            if ($quota) {
                $limites = array_merge($limites, $produits);
            }
        }
        if ($limites) {
            $heures[] = $this->ligne('heures',
                $paye + array('forfait' => $limites), 'machine_heure',
                $depart . ' après forfait', 'duree_plafonnee');
        }
        $heures[] = $this->ligne('heures', array(), 'machine_heure',
            $depart, 'duree');

        $credits = array();
        if ($this->ticket_connu(TREUIL, $connus)) {
            $credits[] = array('ticket_type' => TREUIL,
                'quantite_parametre' => 0.1)
                + $this->ligne('credits',
                    array('lancement' => array(TREUIL)), 'ticket',
                    'Treuillard du vol de {heure} ');
        }
        return $this->config_planeur('cpta', array_merge($credits, array(
            $this->ligne('exceptions',
                array('type_vol' => array(VI, VE)), 'aucun'),
            $this->ligne('lancement', array(
                'type_vol' => array(CONCOURS), 'lancement' => array(REM)),
                'Remorqué 500m', ' à {heure}  concours'),
            $this->ligne('lancement', array('lancement' => array(REM)),
                'Remorqué 500m', ' à {heure} '),
            $this->avec_ticket(TREUIL, $connus) + $this->ligne('lancement',
                array('lancement' => array(TREUIL)), 'Treuillée',
                'Treuillée à {heure} '),
            $this->ligne('lancement',
                array('lancement' => array(AUTONOME, 4)), 'aucun'),
        ), $heures, array($this->ligne('moteur', array(), 'machine_moteur',
            ' à {heure} ', 'temps_moteur'))));
    }

    /**
     * Équivalent de Facturation_dac::facture_vol_planeur()
     *
     * Le module cherche un produit par hauteur de remorqué. Une hauteur sans
     * produit reste un cas oublié : c'est au trésorier d'en fixer le prix.
     */
    public function planeur_dac($connus) {
        $gratuits = array('type_vol' => array(VI, VE));
        $payants = array('type_vol' => array_values(array_diff(
            array_keys($connus['types_vol']), array(VI, VE))));
        $club = array('propriete' => array(0, 2));
        $lignes = array($this->ligne('lancement', $gratuits, 'aucun'));
        $hauteurs = array();
        foreach ($connus['produits'] as $produit) {
            if (preg_match('/^Sleepstart (\d{1,5})ft$/', $produit, $m)) {
                $hauteurs[(int) $m[1]] = $produit;
            }
        }
        ksort($hauteurs);
        foreach ($hauteurs as $hauteur => $produit) {
            $lignes[] = $this->avec_ticket(REM, $connus)
                + $this->ligne('lancement', $payants + array(
                    'lancement' => array(REM),
                    'hauteur' => array("$hauteur-$hauteur")), $produit,
                    'Sleepstart vlucht {uur} ');
        }
        $lignes[] = $this->avec_ticket(TREUIL, $connus)
            + $this->ligne('lancement',
                $payants + array('lancement' => array(TREUIL)),
                'Lierstart ESW', 'Lierstart ESW vlucht {uur} ');
        $lignes[] = $this->ligne('lancement',
            array('lancement' => array(AUTONOME, 4)), 'aucun');

        $lignes[] = $this->ligne('heures',
            array('propriete' => array(PROPRIO_PRIVE)), 'aucun');
        foreach (array(
            VI => ' Initiatievlucht meer dan 30min',
            VE => ' PR vlucht deel boven 30min ten laste piloot')
            as $type => $mention) {
            $lignes[] = array('quantite_seuil' => 30)
                + $this->ligne('heures',
                    $club + array('type_vol' => array($type)),
                    'machine_heure', 'Minutengeld vlucht  {uur} ' . $mention
                    . ' op {machine} ', 'duree_plafond_facultatif');
        }
        $lignes[] = $this->ligne('heures', array(), 'machine_heure',
            'Minutengeld vlucht  {uur}  op {machine} ',
            'duree_plafond_facultatif');
        $lignes[] = $this->ligne('moteur', $gratuits, 'aucun');
        $lignes[] = $this->ligne('moteur', array(), 'machine_moteur',
            'Vlucht {heure} ', 'temps_moteur');
        return $this->config_planeur('dac', $lignes);
    }

    private function ticket_connu($type, $connus) {
        return in_array((string) $type,
            array_map('strval', $connus['tickets']), TRUE);
    }

    /**
     * Paiement par ticket. Sans ce type de ticket, un module historique n'en
     * trouve jamais : il facture, sans citer le pilote.
     */
    private function avec_ticket($type, $connus) {
        return $this->ticket_connu($type, $connus)
            ? array('paiement' => 'ticket', 'ticket_type' => $type)
            : array('facture_a' => 'payeur_sans_mention');
    }

    private function config_planeur($module, $lignes) {
        return array(
            'domaine' => 'planeur',
            'club' => NULL,
            'date_effet' => self::DEBUT,
            'commentaire' => "Équivalent du module $module",
            'lignes' => $lignes,
        );
    }

    /** Ce que les modules accabs et ulm ont en commun */
    private function planeur($gratuits, $types, $lancements, $heures,
        $module) {
        return $this->config_planeur($module, array_merge(
            array(
                $this->ligne('exceptions',
                    array('type_vol' => $gratuits), 'aucun'),
                $this->ligne('lancement', array(
                    'type_vol' => array(CONCOURS),
                    'lancement' => array(REM)), 'Remorqué concours',
                    ' à {heure}  concours'),
            ),
            $lancements,
            array(
                $this->ligne('lancement',
                    array('lancement' => array(TREUIL)), 'Treuillé',
                    ' à {heure} '),
                // Autonome et extérieur
                $this->ligne('lancement',
                    array('lancement' => array(AUTONOME, 4)), 'aucun'),
                array('quantite_seuil' => 500, 'quantite_pas' => 100)
                + $this->ligne('supplements', array(
                    'type_vol' => $types,
                    'lancement' => array(REM),
                    'hauteur' => array('501-')), 'Remorqué 100m',
                    ' à {heure}', 'tranches'),
            ),
            $heures,
            array($this->ligne('moteur', array(), 'machine_moteur',
                ' à {heure} ', 'temps_moteur'))));
    }

    /**
     * Remorqués à 300 m (hauteur donnée) ou 500 m, avec le produit des moins
     * de 25 ans s'il existe. Celui à 500 m se paie avec un ticket.
     */
    private function remorques($connus, $types, $hauteur, $produit,
        $criteres = array()) {
        $produit .= $hauteur === NULL ? ' 500m' : ' 300m';
        $criteres += array('type_vol' => $types, 'lancement' => array(REM));
        if ($hauteur !== NULL) {
            $criteres['hauteur'] = array($hauteur);
        }
        $ligne = $this->ligne('lancement', $criteres, $produit,
            ' à {heure} ');
        if ($hauteur === NULL) {
            $ligne = $this->avec_ticket(self::TICKET_REMORQUE, $connus)
                + $ligne;
        }
        $lignes = array($ligne);
        $jeune = $produit . ' -25ans';
        if (in_array($jeune, $connus['produits'], TRUE)) {
            array_unshift($lignes, array(
                'criteres' => $criteres + array('moins_25ans' => array(1)),
                'produit' => $jeune,
                'produit_defaut' => $produit,
            ) + $ligne);
        }
        return $lignes;
    }

    /** Types de vol dont le remorqué est facturé au tarif habituel */
    private function types_ordinaires($connus, $gratuits) {
        return array_values(array_diff(array_keys($connus['types_vol']),
            $gratuits, array(CONCOURS)));
    }

    /** @param string $source source du produit, ou nom d'un produit */
    private function ligne($composante, $criteres, $source, $libelle = '',
        $quantite = 'fixe') {
        $ligne = array(
            'composante' => $composante,
            'criteres' => $criteres,
            'produit_source' => $source,
            'quantite_fonction' => $quantite,
            'libelle' => $libelle,
        );
        if (!in_array($source, Grilles_vocabulaire::sources('planeur',
            $composante), TRUE)) {
            $ligne['produit_source'] = 'produit';
            $ligne['produit'] = $source;
        }
        return $ligne;
    }
}
