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
 *   quantite_fonction, quantite_parametre, quantite_seuil, quantite_pas,
 *   quantite_quota, libelle, facture_a, paiement, ticket_type, ignorer_prix_nul
 */
class Grilles_vocabulaire {

    /** Première ligne qui correspond, ou toutes */
    const PREMIERE = 'premiere';
    const TOUTES = 'toutes';

    /**
     * Grilles de chaque domaine, dans l'ordre de facturation. Une exception
     * écarte le vol des grilles qui la suivent : les crédits de tickets
     * valent donc aussi pour les vols non facturés.
     */
    const COMPOSANTES = array(
        'avion' => array(
            'exceptions' => self::PREMIERE,
            'heures' => self::PREMIERE,
            'supplements' => self::TOUTES,
        ),
        'planeur' => array(
            'credits' => self::TOUTES,
            'exceptions' => self::PREMIERE,
            'lancement' => self::PREMIERE,
            'supplements' => self::TOUTES,
            'heures' => self::PREMIERE,
            'moteur' => self::PREMIERE,
        ),
    );

    /**
     * Critères des lignes. Une valeur est comparée telle quelle, sauf :
     *   hauteur : intervalle « min-max » en mètres, bornes comprises et
     *     facultatives (« -350 », « 501- »)
     *   forfait, forfait_en_cours : produits, dont le pilote a acheté l'un
     *     au moins dans l'année du vol, ou dans l'année en cours. Pour un
     *     pilote qui en a plusieurs, l'ordre des lignes décide
     *   titre_prive : planeur privé non banalisé, ou planeur banalisé
     *     piloté par son propriétaire
     */
    const CRITERES = array(
        'avion' => array('type_vol', 'double_commande', 'machine'),
        'planeur' => array('type_vol', 'lancement', 'hauteur', 'terrain',
            'double_commande', 'machine', 'propriete', 'titre_prive',
            'moins_25ans', 'categorie', 'forfait', 'forfait_en_cours'),
    );

    const FORFAITS = array('forfait', 'forfait_en_cours');

    /** Planeur du club, privé, ou extérieur au club */
    const PROPRIETES = array(0, 1, 2);

    /** Tarifs portés par la fiche de la machine => colonne de la fiche */
    const TARIFS_MACHINE = array(
        'avion' => array(
            'machine_heure' => 'maprix',
            'machine_dc' => 'maprixdc',
            'machine_proprio' => 'maprixproprio',
        ),
        'planeur' => array(
            'machine_heure' => 'mprix',
            'machine_forfait' => 'mprix_forfait',
            'machine_moteur' => 'mprix_moteur',
        ),
    );

    const AUCUN = 'aucun';
    const PRODUIT = 'produit';

    /** Tickets donnés au treuillard ou au remorqueur du vol */
    const CREDIT = 'ticket';

    /**
     * Quantités, multipliées par quantite_parametre :
     *   fixe : une unité
     *   duree : heures de vol, moins une franchise de quantite_seuil
     *     minutes (planeur)
     *   duree_plafonnee : idem, dans la limite fixée pour la machine ; sans
     *     limite fixée, rien n'est facturé
     *   duree_plafond_facultatif : idem, mais sans limite fixée tout est
     *     facturé
     *   temps_moteur : tel que saisi avec le vol
     *   tranches : tranches entières de quantite_pas mètres au-delà de
     *     quantite_seuil, pour la hauteur de largage
     *
     * quantite_quota limite les heures d'une ligne : ce que le pilote a déjà
     * acheté du même produit dans l'année du vol est déduit. Le reste du vol
     * va à la ligne suivante qui correspond, sans plafond. Une seule ligne à
     * quota sert par vol : un second forfait ne prolonge pas le premier.
     */
    const QUANTITES = array(
        'avion' => array('fixe', 'duree'),
        'planeur' => array('fixe', 'duree', 'duree_plafonnee',
            'duree_plafond_facultatif', 'temps_moteur', 'tranches'),
    );

    const DUREES = array('duree', 'duree_plafonnee',
        'duree_plafond_facultatif');

    const MAX_LIBELLE = 120;

    /** Éléments variables d'un libellé ; heure : 14h05, uur : 14u05 */
    const LIBELLES = array(
        'avion' => array('{vol}', '{description}'),
        'planeur' => array('{heure}', '{uur}', '{machine}',
            '{description}'),
    );

    /** Au-delà, ce n'est plus une grille tarifaire */
    const MAX_LIGNES = 300;

    /**
     * payeur : partage habituel, le libellé cite le pilote si un autre
     *   paie tout ; payeur_sans_mention : idem, sans citer le pilote
     * pilote : toujours le pilote
     */
    const FACTURE_A = array(
        'avion' => array('payeur', 'pilote'),
        'planeur' => array('payeur', 'payeur_sans_mention', 'pilote'),
    );

    /** Au tarif, ou avec un ticket de celui qui paie s'il en a un */
    const TARIF = 'tarif';
    const TICKET = 'ticket';

    /** Valeurs d'une ligne quand elles ne sont pas précisées */
    const LIGNE = array(
        'criteres' => array(),
        'produit_source' => self::AUCUN,
        'produit' => NULL,
        'produit_defaut' => NULL,
        'quantite_fonction' => 'duree',
        'quantite_parametre' => 1,
        'quantite_seuil' => NULL,
        'quantite_pas' => NULL,
        'quantite_quota' => NULL,
        'libelle' => '',
        'facture_a' => 'payeur',
        'paiement' => self::TARIF,
        'ticket_type' => NULL,
        'ignorer_prix_nul' => 0,
    );

    /** Sources de produit autorisées dans une grille */
    public static function sources($domaine, $composante) {
        if ($composante === 'exceptions') {
            return array(self::AUCUN);
        }
        if ($composante === 'credits') {
            return array(self::CREDIT);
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
        // Ses espaces comptent : une reprise doit garder les libellés
        $libelle = (string) $r['libelle'];
        $tranches = $r['quantite_fonction'] === 'tranches';
        $duree = $domaine === 'planeur'
            && in_array($r['quantite_fonction'], self::DUREES, TRUE);
        $ticket = $r['paiement'] === self::TICKET
            || $r['produit_source'] === self::CREDIT;
        $entiers = array(
            'quantite_seuil' => $tranches || $duree,
            'quantite_pas' => $tranches,
            'quantite_quota' => $duree && $r['composante'] === 'heures',
        );
        foreach ($entiers as $champ => $utile) {
            $valeur = trim((string) $r[$champ]);
            if ($utile && !preg_match('/^\d{0,5}$/D', $valeur)) {
                return NULL;
            }
            // Un champ vide ou sans objet n'est pas gardé
            $entiers[$champ] = $utile && $valeur !== ''
                ? (int) $valeur : NULL;
        }
        if (!isset(self::COMPOSANTES[$domaine][$r['composante']])
            || !in_array($r['produit_source'],
                self::sources($domaine, $r['composante']), TRUE)
            || !in_array($r['quantite_fonction'],
                self::QUANTITES[$domaine], TRUE)
            || !in_array($r['facture_a'],
                self::FACTURE_A[$domaine], TRUE)
            || !preg_match('/^\d{1,4}(\.\d{1,4})?$/', $quantite)
            || !in_array($r['paiement'],
                array(self::TARIF, self::TICKET), TRUE)
            || ($ticket && !preg_match('/^\d{1,9}$/D',
                (string) $r['ticket_type']))
            || mb_strlen($libelle, 'UTF-8') > self::MAX_LIBELLE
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
        // Au planeur, un produit nommé peut ne pas avoir de tarif à la date
        // du vol : lui aussi accepte un remplaçant
        $remplacable = $machine || ($domaine === 'planeur'
            && $r['produit_source'] === self::PRODUIT);
        return array(
            'composante' => $r['composante'],
            'criteres' => array_map('array_values',
                array_map('array_unique', $lus)),
            'produit_source' => $r['produit_source'],
            // Un champ sans objet pour cette source n'est pas gardé
            'produit' => $r['produit_source'] === self::PRODUIT
                && $produit !== '' ? $produit : NULL,
            'produit_defaut' => $remplacable && $defaut !== ''
                ? $defaut : NULL,
            'quantite_fonction' => $r['quantite_fonction'],
            'quantite_parametre' => $quantite,
            'libelle' => $libelle,
            'facture_a' => $r['facture_a'],
            'paiement' => $r['paiement'],
            'ticket_type' => $ticket ? (int) $r['ticket_type'] : NULL,
            'ignorer_prix_nul' => empty($r['ignorer_prix_nul']) ? 0 : 1,
        ) + $entiers;
    }

    /** Vrai si toutes les valeurs du cas sont acceptées par les critères */
    public static function correspond($criteres, $cas) {
        foreach ($criteres as $critere => $valeurs) {
            if (!self::accepte($critere, $valeurs, $cas[$critere])) {
                return FALSE;
            }
        }
        return TRUE;
    }

    private static function accepte($critere, $valeurs, $valeur) {
        if ($critere === 'hauteur') {
            foreach ($valeurs as $texte) {
                $bornes = self::intervalle($texte);
                if ($bornes && $valeur >= $bornes[0]
                    && ($bornes[1] === NULL || $valeur <= $bornes[1])) {
                    return TRUE;
                }
            }
            return FALSE;
        }
        $valeurs = array_map('strval', $valeurs);
        if (in_array($critere, self::FORFAITS, TRUE)) {
            return (bool) array_intersect($valeurs, $valeur);
        }
        return in_array((string) $valeur, $valeurs, TRUE);
    }

    /**
     * @param string $texte intervalle « min-max »
     * @return array|null minimum, et maximum ou NULL ; NULL si illisible
     */
    public static function intervalle($texte) {
        if (!preg_match('/^(\d{0,5})-(\d{0,5})$/', (string) $texte, $m)
            || $m[1] . $m[2] === ''
            || ($m[1] !== '' && $m[2] !== '' && $m[1] > $m[2])) {
            return NULL;
        }
        return array((int) $m[1], $m[2] === '' ? NULL : (int) $m[2]);
    }

    /** Valeurs d'un critère citées par des lignes, sans doublon */
    public static function valeurs_citees($lignes, $critere) {
        $citees = array();
        foreach ($lignes as $ligne) {
            if (isset($ligne['criteres'][$critere])) {
                $citees = array_merge($citees,
                    $ligne['criteres'][$critere]);
            }
        }
        return array_values(array_unique(array_map('strval', $citees)));
    }
}
