<?php
if (!defined('BASEPATH')) exit('No direct script access allowed');

/**
 * Calcule les catégories de vol accessibles selon les rôles de l'utilisateur.
 *
 * Logique métier pure, sans dépendance au framework CI.
 *
 * Règles :
 *   - admin / planchiste       : toutes les catégories sauf Vol d'essai
 *   - Vol d'essai              : réservé à club_admin et mecano
 *   - instructeur              : Standard, VD, Propriétaire, PO, BIA, Convoyage, Standardisation, Solo supervisé, DC
 *   - pilote_vd                : Standard, VD, PO, BIA, Solo supervisé, DC
 *   - pilote_rem               : Standard, Remorquage, Convoyage, Solo supervisé, DC (JS filtre selon machine)
 *   - propriétaire de machine  : Standard, Vol propriétaire (JS filtre selon machine)
 *   - mecano                   : Vol d'essai uniquement
 *   - auto_planchiste seul     : Standard, Solo supervisé, DC
 *
 * Un type ajouté par le club suit les règles du vol standard.
 *
 * @param array $all   Types proposés à la saisie [int => string]
 * @param array $roles Drapeaux booléens : admin, club_admin, planchiste, instructeur,
 *                     pilote_vd, pilote_rem, auto_planchiste, owns_machine, mecano
 * @return array       Sous-tableau des catégories autorisées (clés préservées)
 */
function compute_vols_avion_categories(array $all, array $roles)
{
    $r = array_merge(array(
        'admin'           => false,
        'club_admin'      => false,
        'planchiste'      => false,
        'instructeur'     => false,
        'pilote_vd'       => false,
        'pilote_rem'      => false,
        'auto_planchiste' => false,
        'owns_machine'    => false,
        'mecano'          => false,
    ), $roles);

    $can_essai = $r['club_admin'] || $r['mecano'];

    if ($r['admin'] || $r['planchiste'] || $r['club_admin']) {
        $allowed = $all;
        if (!$can_essai) {
            unset($allowed[2]);
        }
        return $allowed;
    }

    // Accès par numéro de type (config/constants.php)
    $eleve = $r['instructeur'] || $r['pilote_vd'] || $r['pilote_rem']
        || $r['auto_planchiste'];
    $accueil = $r['instructeur'] || $r['pilote_vd'];
    $acces = array(
        0  => $eleve,            // Standard
        1  => $accueil,          // Vol de découverte
        2  => $can_essai,        // Vol d'essai
        // Remorquage ; JS masque si la machine n'est pas remorqueur
        3  => $r['pilote_rem'],
        // Vol propriétaire : au moins une machine
        4  => $r['instructeur'] || $r['owns_machine'],
        5  => $accueil,          // Porte ouverte
        6  => $accueil,          // BIA
        7  => $r['instructeur'] || $r['pilote_rem'], // Convoyage
        8  => $r['instructeur'], // Remise en vol
        9  => $r['instructeur'], // Standardisation
        10 => $eleve,            // Solo supervisé
        11 => $eleve,            // Vol DC
    );

    $allowed = array();
    foreach ($all as $numero => $nom) {
        // Un type ajouté par le club suit les règles du vol standard
        if (isset($acces[$numero]) ? $acces[$numero] : $eleve) {
            $allowed[$numero] = $nom;
        }
    }
    ksort($allowed);
    return $allowed;
}
