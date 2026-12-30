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
     *     heure et uur (celle du décollage) et temps_moteur
     * @param array $fiche fiche de la machine, avec ses tarifs
     * @param callable $tarif référence de produit => tarif à la date du
     *     vol (prix, description), vide s'il n'y en a pas
     * @param callable $consomme référence de produit => heures déjà
     *     achetées par le pilote dans l'année du vol
     * @return array lignes : composante, rang, produit, quantite,
     *     quantite_fonction, description, facture_a, paiement, ticket_type ;
     *     celles de la grille credits sont des tickets à donner
     * @throws Cas_non_couvert_exception
     */
    public function evaluer($config, $vol, $fiche, $tarif,
        $consomme = NULL) {
        $domaine = $config['domaine'];
        $resultat = array();
        foreach (Grilles_vocabulaire::COMPOSANTES[$domaine]
            as $composante => $politique) {
            $lignes = $this->lignes($config, $composante, $politique, $vol);
            if ($composante === 'exceptions' && $lignes) {
                return $resultat;
            }
            if (!$lignes && $composante !== 'exceptions'
                && $politique === Grilles_vocabulaire::PREMIERE) {
                throw new Cas_non_couvert_exception($vol['image'],
                    $composante);
            }
            $reste = NULL;
            $quota = FALSE;
            foreach ($lignes as $rang => $ligne) {
                $facturee = $this->facturer($ligne, $domaine, $vol, $fiche,
                    $tarif);
                $quota = (string) $ligne['quantite_quota'] !== '';
                if ($facturee && ($quota || $reste !== NULL)) {
                    list($facturee['quantite'], $reste) = $this->partager(
                        $ligne, $facturee, $vol, $reste, $consomme);
                }
                if ($facturee && $facturee['quantite'] !== NULL) {
                    $resultat[] = array('composante' => $composante,
                        'rang' => $rang) + $facturee;
                }
                if ($quota && $reste === 0.0) {
                    break;
                }
            }
            if ($quota && $reste !== 0.0) {
                // Quota épuisé, sans ligne pour la suite
                throw new Cas_non_couvert_exception($vol['image'],
                    $composante);
            }
        }
        return $resultat;
    }

    /**
     * Part d'un vol facturée par une ligne à quota, ou par celle qui la suit
     *
     * @param float|null $reste heures laissées par la ligne précédente
     * @return array quantité (NULL si la ligne ne sert pas), et heures
     *     restantes (NULL si le vol est encore entier)
     */
    private function partager($ligne, $facturee, $vol, $reste, $consomme) {
        $parametre = (float) $ligne['quantite_parametre'];
        if ((string) $ligne['quantite_quota'] === '') {
            return array($parametre * $reste, 0.0);
        }
        $duree = $this->duree($ligne, $vol);
        $disponible = $ligne['quantite_quota']
            - $consomme($facturee['produit']);
        if ($disponible <= 0) {
            return array(NULL, NULL);
        }
        return array($parametre * min($duree, $disponible),
            (float) max(0, $duree - $disponible));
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
        $quota = FALSE;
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
            $limitee = (string) $ligne['quantite_quota'] !== '';
            if ($limitee && $quota) {
                continue;
            }
            $retenues[$rang] = $ligne;
            if ($politique === Grilles_vocabulaire::PREMIERE && !$limitee) {
                break;
            }
            $quota = $quota || $limitee;
        }
        return $retenues;
    }

    private function facturer($ligne, $domaine, $vol, $fiche, $tarif) {
        $source = $ligne['produit_source'];
        if ($source === Grilles_vocabulaire::AUCUN) {
            return NULL;
        }
        if ($source === Grilles_vocabulaire::CREDIT) {
            $produit = NULL;
        } elseif ($source === Grilles_vocabulaire::PRODUIT) {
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
            $applicable = $produit === NULL ? array() : $tarif($produit);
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
                '{uur}' => isset($vol['uur']) ? $vol['uur'] : '',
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
                return $this->duree($ligne, $vol);
            case 'duree_plafonnee':
                return min($this->duree($ligne, $vol),
                    $fiche['mmax_facturation'] / 60);
            case 'duree_plafond_facultatif':
                return $fiche['mmax_facturation'] > 0
                    ? min($this->duree($ligne, $vol),
                        $fiche['mmax_facturation'] / 60)
                    : $this->duree($ligne, $vol);
            case 'temps_moteur':
                return (float) $vol['temps_moteur'];
            case 'tranches':
                return max(0, intdiv(
                    (int) $vol['hauteur'] - (int) $ligne['quantite_seuil'],
                    (int) $ligne['quantite_pas']));
        }
        return 1;
    }

    /** Heures de vol, sans la franchise de la ligne */
    private function duree($ligne, $vol) {
        return max(0.0,
            (float) $vol['duree'] - (int) $ligne['quantite_seuil'] / 60);
    }
}
