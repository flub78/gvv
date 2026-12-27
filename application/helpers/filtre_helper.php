<?php
if (! defined('BASEPATH'))
    exit('No direct script access allowed');

/**
 * Critères de filtrage des listes, gardés en session et propres à chaque page.
 *
 * Une page est désignée par le nom de son contrôleur. Un filtre est actif
 * quand au moins un de ses critères restreint la liste : cet état se déduit
 * des critères, il n'est jamais enregistré à part.
 */

if (! function_exists('filtre_criteres')) {
    /**
     * Critères enregistrés pour une page, ou ceux par défaut tant que
     * l'utilisateur n'a ni filtré ni réinitialisé cette page.
     *
     * @param string $page
     * @return array critère => valeur
     */
    function filtre_criteres($page) {
        // Par défaut, seuls les membres et les machines actifs sont listés
        $defauts = array(
            'membre' => array('filter_membre_actif' => 2),
            'avion' => array('filter_machine_actif' => 2),
            'planeur' => array('filter_machine_actif' => 2)
        );

        $criteres = get_instance()->session->userdata('filtre_' . $page);
        if (is_array($criteres)) {
            return $criteres;
        }
        return isset($defauts[$page]) ? $defauts[$page] : array();
    }
}

if (! function_exists('filtre_critere')) {
    /**
     * Valeur d'un critère, FALSE s'il n'est pas renseigné
     */
    function filtre_critere($page, $critere) {
        $criteres = filtre_criteres($page);
        return isset($criteres[$critere]) ? $criteres[$critere] : FALSE;
    }
}

if (! function_exists('filtre_enregistrer')) {
    /**
     * Remplace tous les critères d'une page
     */
    function filtre_enregistrer($page, $criteres) {
        get_instance()->session->set_userdata('filtre_' . $page, $criteres);
    }
}

if (! function_exists('filtre_effacer')) {
    /**
     * Efface les critères d'une page, y compris ceux par défaut
     */
    function filtre_effacer($page) {
        filtre_enregistrer($page, array());
    }
}

if (! function_exists('filtre_actif')) {
    /**
     * Un critère au moins restreint-il la liste de cette page ?
     *
     * @param string $page
     * @param array $sans_effet critères qui n'agissent pas sur la vue affichée
     */
    function filtre_actif($page, $sans_effet = array()) {
        foreach (filtre_criteres($page) as $critere => $valeur) {
            if (in_array($critere, $sans_effet, TRUE)) {
                continue;
            }
            // Les comptes masqués ne sont jamais listés sans le demander
            if ($page == 'comptes' && $critere == 'filter_masked' && $valeur == 1) {
                continue;
            }
            if (! empty($valeur) && $valeur !== 'all' && $valeur !== 'display_all') {
                return TRUE;
            }
        }
        return FALSE;
    }
}

if (! function_exists('filtre_demande')) {
    /**
     * L'utilisateur a-t-il demandé à filtrer (et non à ne pas filtrer) ?
     * Le bouton est reconnu à son nom : son libellé dépend de la langue.
     */
    function filtre_demande() {
        return get_instance()->input->post('filtrer') !== FALSE;
    }
}
