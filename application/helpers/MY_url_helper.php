<?php
if (!defined('BASEPATH')) exit('No direct script access allowed');

/**
 * Surcharge de liens de l'url_helper : leur libellé vient de la base et
 * doit être échappé.
 */

if (!function_exists('anchor_compte')) {
    function anchor_compte($compte, $attributes = '', $params = array()) {
        $CI = &get_instance();
        $CI->load->model('comptes_model');
        return anchor(controller_url('compta/journal_compte/' . $compte),
            texte_html($CI->comptes_model->image($compte)),
            $attributes, $params);
    }
}

if (!function_exists('anchor_ecriture')) {
    function anchor_ecriture($ecriture, $attributes = '') {
        $CI = &get_instance();
        $CI->load->model('ecritures_model');
        return anchor(controller_url('compta/edit/' . $ecriture),
            texte_html($CI->ecritures_model->image($ecriture)),
            $attributes);
    }
}

if (! function_exists('annee_valide')) {
    /**
     * Année reçue dans une adresse. Elle est gardée en session et entre dans
     * des requêtes : l'année en cours remplace ce qui n'est pas une année.
     *
     * @param mixed $annee
     * @return string
     */
    function annee_valide($annee) {
        return is_scalar($annee) && preg_match('/^(19|20|21)\d\d$/D', (string) $annee)
            ? (string) $annee : date('Y');
    }
}
