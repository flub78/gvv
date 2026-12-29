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
}
