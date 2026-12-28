<?php
if (! defined('BASEPATH'))
    exit('No direct script access allowed');

/**
 * Filtre commun aux listes des vols avion et des vols planeur. La carte est
 * dans la vue vols/bs_filtre.php.
 */

if (! function_exists('filtre_vols_criteres')) {
    /**
     * Critères des deux listes, voir filtre_trier()
     *
     * @param array $categories types de vol, voir filtre_decaler()
     */
    function filtre_vols_criteres($categories) {
        return array(
            'filter_date' => 'date',
            'date_end' => 'date',
            'filter_pilote' => 'texte',
            'filter_machine' => 'texte',
            'filter_aero' => 'texte',
            'filter_25' => array('1', '2'),
            'filter_dc' => array('1'),
            'filter_vi' => filtre_proposes($categories)
        );
    }
}
