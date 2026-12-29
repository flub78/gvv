<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

/**
 * Vocabulaire des grilles tarifaires : tout ce qu'une configuration de
 * facturation peut exprimer, et rien d'autre.
 *
 * Ces listes sont fermées : une configuration ne contient que des
 * références à ces éléments, jamais de code (ENF1). Un besoin nouveau
 * ajoute un élément ici, pour tous les clubs.
 *
 * Une configuration est un tableau :
 *   domaine, club (NULL = commune), date_effet, commentaire, lignes
 * et chaque ligne :
 *   composante, criteres (critère => valeurs acceptées ; un critère absent
 *   accepte tout), produit_source, produit, produit_defaut,
 *   quantite_fonction, quantite_parametre, libelle, facture_a,
 *   ignorer_prix_nul
 */
class Grilles_vocabulaire {

    /** Première ligne qui correspond, ou toutes */
    const PREMIERE = 'premiere';
    const TOUTES = 'toutes';

    /** Grilles de chaque domaine, dans l'ordre de facturation */
    const COMPOSANTES = array(
        'avion' => array(
            'exceptions' => self::PREMIERE,
            'heures' => self::PREMIERE,
            'supplements' => self::TOUTES,
        ),
    );

    const CRITERES = array(
        'avion' => array('type_vol', 'double_commande', 'machine'),
    );

    /** Tarifs portés par la fiche de la machine => colonne de la fiche */
    const TARIFS_MACHINE = array(
        'avion' => array(
            'machine_heure' => 'maprix',
            'machine_dc' => 'maprixdc',
            'machine_proprio' => 'maprixproprio',
        ),
    );

    const AUCUN = 'aucun';
    const PRODUIT = 'produit';

    /** Quantité fixe, ou durée du vol multipliée par un coefficient */
    const QUANTITES = array('fixe', 'duree');

    /** Éléments variables d'un libellé */
    const LIBELLES = array('{vol}', '{description}');

    const FACTURE_A = array('payeur', 'pilote');

    /** Valeurs d'une ligne quand elles ne sont pas précisées */
    const LIGNE = array(
        'criteres' => array(),
        'produit_source' => self::AUCUN,
        'produit' => NULL,
        'produit_defaut' => NULL,
        'quantite_fonction' => 'duree',
        'quantite_parametre' => 1,
        'libelle' => '',
        'facture_a' => 'payeur',
        'ignorer_prix_nul' => 0,
    );

    /** Sources de produit autorisées dans une grille */
    public static function sources($domaine, $composante) {
        if ($composante === 'exceptions') {
            return array(self::AUCUN);
        }
        return array_merge(array(self::AUCUN, self::PRODUIT),
            array_keys(self::TARIFS_MACHINE[$domaine]));
    }

    /** Vrai si toutes les valeurs du cas sont acceptées par les critères */
    public static function correspond($criteres, $cas) {
        foreach ($criteres as $critere => $valeurs) {
            if (!in_array((string) $cas[$critere],
                array_map('strval', $valeurs), TRUE)) {
                return FALSE;
            }
        }
        return TRUE;
    }
}
