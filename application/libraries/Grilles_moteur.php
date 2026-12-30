<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

require_once __DIR__ . '/Grilles_vocabulaire.php';

/** Vol qu'aucune ligne d'une grille ne couvre */
class Cas_non_couvert_exception extends Exception {

    public $composante;

    public function __construct($vol, $composante) {
        parent::__construct($vol);
        $this->composante = $composante;
    }
}

/**
 * Moteur des grilles tarifaires : décide quoi facturer pour un vol.
 *
 * Il ne lit pas la base et n'écrit rien : il renvoie des lignes de
 * facturation, enregistrées ou non par l'appelant.
 */
class Grilles_moteur {

    /**
     * @param array $config configuration (voir Grilles_vocabulaire)
     * @param array $vol valeur de chaque critère du domaine, duree en
     *     heures, image (texte qui identifie le vol), et pour un planeur
     *     heure (celle du décollage) et temps_moteur
     * @param array $fiche fiche de la machine, avec ses tarifs
     * @param callable $tarif référence de produit => tarif à la date du
     *     vol (prix, description), vide s'il n'y en a pas
     * @return array lignes : composante, rang, produit, quantite,
     *     quantite_fonction, description, facture_a, paiement, ticket_type
     * @throws Cas_non_couvert_exception
     */
    public function evaluer($config, $vol, $fiche, $tarif) {
        $domaine = $config['domaine'];
        $resultat = array();
        foreach (Grilles_vocabulaire::COMPOSANTES[$domaine]
            as $composante => $politique) {
            $lignes = $this->lignes($config, $composante, $politique, $vol);
            if ($composante === 'exceptions' && $lignes) {
                return array();
            }
            if (!$lignes && $composante !== 'exceptions'
                && $politique === Grilles_vocabulaire::PREMIERE) {
                throw new Cas_non_couvert_exception($vol['image'],
                    $composante);
            }
            foreach ($lignes as $rang => $ligne) {
                $ligne = $this->facturer($ligne, $domaine, $vol, $fiche,
                    $tarif);
                if ($ligne) {
                    $resultat[] = array('composante' => $composante,
                        'rang' => $rang) + $ligne;
                }
            }
        }
        return $resultat;
    }

    /**
     * Lignes de grille qui s'appliquent au vol, y compris celles qui ne
     * facturent rien : c'est l'explication du résultat
     *
     * @return array composante => rangs
     */
    public function lignes_appliquees($config, $vol) {
        $resultat = array();
        foreach (Grilles_vocabulaire::COMPOSANTES[$config['domaine']]
            as $composante => $politique) {
            $rangs = array_keys(
                $this->lignes($config, $composante, $politique, $vol));
            if ($rangs) {
                $resultat[$composante] = $rangs;
                if ($composante === 'exceptions') {
                    break;
                }
            }
        }
        return $resultat;
    }

    /** Lignes d'une grille qui s'appliquent au vol, par rang (1 à n) */
    private function lignes($config, $composante, $politique, $vol) {
        $retenues = array();
        $rang = 0;
        foreach ($config['lignes'] as $ligne) {
            if ($ligne['composante'] !== $composante) {
                continue;
            }
            $rang++;
            $ligne += Grilles_vocabulaire::LIGNE;
            if (!Grilles_vocabulaire::correspond($ligne['criteres'], $vol)) {
                continue;
            }
            $retenues[$rang] = $ligne;
            if ($politique === Grilles_vocabulaire::PREMIERE) {
                break;
            }
        }
        return $retenues;
    }

    private function facturer($ligne, $domaine, $vol, $fiche, $tarif) {
        $source = $ligne['produit_source'];
        if ($source === Grilles_vocabulaire::AUCUN) {
            return NULL;
        }
        if ($source === Grilles_vocabulaire::PRODUIT) {
            $produit = $ligne['produit'];
            if ((string) $ligne['produit_defaut'] !== ''
                && !$tarif($produit)) {
                $produit = $ligne['produit_defaut'];
            }
        } else {
            $colonne = Grilles_vocabulaire::TARIFS_MACHINE[$domaine][$source];
            $produit = empty($fiche[$colonne])
                ? $ligne['produit_defaut'] : $fiche[$colonne];
        }

        $description = '';
        if ($ligne['ignorer_prix_nul']
            || strpos($ligne['libelle'], '{description}') !== FALSE) {
            $applicable = $tarif($produit);
            if ($ligne['ignorer_prix_nul']
                && (empty($applicable) || $applicable['prix'] <= 0)) {
                return NULL;
            }
            $description = empty($applicable)
                ? '' : (string) $applicable['description'];
        }

        return array(
            'produit' => $produit,
            'quantite' => (float) $ligne['quantite_parametre']
                * $this->mesure($ligne, $vol, $fiche),
            'quantite_fonction' => $ligne['quantite_fonction'],
            'description' => strtr($ligne['libelle'], array(
                '{vol}' => $vol['image'],
                '{heure}' => isset($vol['heure']) ? $vol['heure'] : '',
                '{machine}' => $vol['machine'],
                '{description}' => $description,
            )),
            'facture_a' => $ligne['facture_a'],
            'paiement' => $ligne['paiement'],
            'ticket_type' => $ligne['ticket_type'],
        );
    }

    /** Ce que la quantité multiplie (voir Grilles_vocabulaire) */
    private function mesure($ligne, $vol, $fiche) {
        switch ($ligne['quantite_fonction']) {
            case 'duree':
                return (float) $vol['duree'];
            case 'duree_plafonnee':
                return min((float) $vol['duree'],
                    $fiche['mmax_facturation'] / 60);
            case 'temps_moteur':
                return (float) $vol['temps_moteur'];
            case 'tranches':
                return max(0, intdiv(
                    (int) $vol['hauteur'] - (int) $ligne['quantite_seuil'],
                    (int) $ligne['quantite_pas']));
        }
        return 1;
    }
}
