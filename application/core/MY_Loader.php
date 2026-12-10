<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

require_once dirname(__DIR__) . '/libraries/Contexte_club.php';

/**
 * Accès à la base du club servi (conception multi-clubs §4).
 *
 * En hébergement commun, database.php est commun à tous les clubs : il ne
 * donne que les réglages du pilote (dbdriver, char_set…). Le serveur, le
 * compte et la base viennent du contexte de club. Les groupes nommés de
 * database.php, communs à tous les clubs, sont refusés.
 *
 * En instance indépendante, rien ne change.
 */
class MY_Loader extends CI_Loader {

    public function database($params = '', $return = FALSE, $active_record = NULL) {
        $contexte = Contexte_club::actuel();
        if ($contexte->est_heberge() && !is_array($params)) {
            if ($params !== '' && $params !== NULL) {
                show_error('Base de données : seule la base du club est accessible en hébergement commun.', 500);
            }
            $params = self::parametres_base_club($contexte);
        }
        return parent::database($params, $return, $active_record);
    }

    /**
     * Réglages communs de database.php (groupe par défaut), complétés par
     * l'accès à la base du club.
     *
     * @return array
     */
    public static function parametres_base_club(Contexte_club $contexte) {
        $db = array();
        $active_group = 'default';
        $fichier = APPPATH . 'config/database.php';
        if (is_file($fichier)) {
            include $fichier;
        }
        $commun = isset($db[$active_group]) && is_array($db[$active_group]) ? $db[$active_group] : array(
            'dbdriver' => 'mysqli',
            'dbprefix' => '',
            'pconnect' => FALSE,
            'db_debug' => FALSE,
            'cache_on' => FALSE,
            'cachedir' => '',
            'char_set' => 'utf8',
            'dbcollat' => 'utf8_general_ci',
            'swap_pre' => '',
            'autoinit' => TRUE,
            'stricton' => FALSE,
        );
        return array_merge($commun, $contexte->base());
    }
}

/* End of file MY_Loader.php */
/* Location: ./application/core/MY_Loader.php */
