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

    /** Au-delà, ce n'est plus une grille tarifaire */
    const MAX_LIGNES = 300;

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

    /**
     * Lignes reçues d'un formulaire, réduites aux éléments du vocabulaire.
     * Rien d'autre n'est gardé ; les références (produits, machines…) sont
     * vérifiées ensuite par Grilles_validation.
     *
     * @param mixed $recu JSON décodé, d'origine non sûre
     * @return array|null lignes, NULL si la forme n'est pas celle attendue
     */
    public static function lire_lignes($domaine, $recu) {
        if (!is_array($recu) || count($recu) > self::MAX_LIGNES) {
            return NULL;
        }
        $lignes = array();
        foreach ($recu as $r) {
            $ligne = is_array($r) ? self::lire_ligne($domaine, $r) : NULL;
            if ($ligne === NULL) {
                return NULL;
            }
            $lignes[] = $ligne;
        }
        return $lignes;
    }

    private static function lire_ligne($domaine, $r) {
        $r += self::LIGNE + array('composante' => '');
        $criteres = $r['criteres'];
        unset($r['criteres']);
        if (!is_array($criteres)
            || count(array_filter($r, 'is_array'))) {
            return NULL;
        }
        $quantite = str_replace(',', '.', trim((string)
            $r['quantite_parametre']));
        $libelle = trim((string) $r['libelle']);
        if (!isset(self::COMPOSANTES[$domaine][$r['composante']])
            || !in_array($r['produit_source'],
                self::sources($domaine, $r['composante']), TRUE)
            || !in_array($r['quantite_fonction'], self::QUANTITES, TRUE)
            || !in_array($r['facture_a'], self::FACTURE_A, TRUE)
            || !preg_match('/^\d{1,4}(\.\d{1,4})?$/', $quantite)
            || mb_strlen($libelle, 'UTF-8') > 80
            || mb_strlen((string) $r['produit'], 'UTF-8') > 32
            || mb_strlen((string) $r['produit_defaut'], 'UTF-8') > 32) {
            return NULL;
        }
        $lus = array();
        foreach ($criteres as $critere => $valeurs) {
            if (!in_array($critere, self::CRITERES[$domaine], TRUE)
                || !is_array($valeurs)) {
                return NULL;
            }
            foreach ($valeurs as $valeur) {
                if (is_array($valeur) || strlen((string) $valeur) > 64) {
                    return NULL;
                }
                $lus[$critere][] = (string) $valeur;
            }
        }
        $produit = (string) $r['produit'];
        $defaut = (string) $r['produit_defaut'];
        $machine = isset(
            self::TARIFS_MACHINE[$domaine][$r['produit_source']]);
        return array(
            'composante' => $r['composante'],
            'criteres' => array_map('array_values',
                array_map('array_unique', $lus)),
            'produit_source' => $r['produit_source'],
            // Un champ sans objet pour cette source n'est pas gardé
            'produit' => $r['produit_source'] === self::PRODUIT
                && $produit !== '' ? $produit : NULL,
            'produit_defaut' => $machine && $defaut !== ''
                ? $defaut : NULL,
            'quantite_fonction' => $r['quantite_fonction'],
            'quantite_parametre' => $quantite,
            'libelle' => $libelle,
            'facture_a' => $r['facture_a'],
            'ignorer_prix_nul' => empty($r['ignorer_prix_nul']) ? 0 : 1,
        );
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
