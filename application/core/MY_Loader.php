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
 * Configuration des bibliothèques (email…) : CodeIgniter ne lit que le
 * fichier de application/config/. En hébergement commun, le fichier du club
 * complète et remplace le fichier commun, qui ne donne jamais les réglages
 * propres au club (conception §5).
 *
 * En instance indépendante, rien ne change.
 */
class MY_Loader extends CI_Loader {

    /**
     * Chargements automatiques réduits dans le contexte plateforme : aucune
     * base, session, authentification, configuration ni modèle de club
     * (conception §7) ; seulement les helpers des pages de la console.
     */
    public function initialize() {
        if (!Contexte_club::actuel()->est_plateforme()) {
            return parent::initialize();
        }
        $this->_ci_classes = array();
        $this->_ci_loaded_files = array();
        $this->_ci_models = array();
        $this->_base_classes =& is_loaded();
        $this->helper(array('url', 'html', 'form'));
        return $this;
    }

    public function database($params = '', $return = FALSE, $active_record = NULL) {
        $contexte = Contexte_club::actuel();
        if ($contexte->est_plateforme()) {
            show_error('Base de données : la plateforme n\'a accès à aucune base de club.', 500);
        }
        if ($contexte->est_heberge() && !is_array($params)) {
            if ($params !== '' && $params !== NULL) {
                show_error('Base de données : seule la base du club est accessible en hébergement commun.', 500);
            }
            $params = self::parametres_base_club($contexte);
        }
        return parent::database($params, $return, $active_record);
    }

    /**
     * Configuration d'une bibliothèque chargée sans paramètres : en
     * hébergement commun, celle du club (voir configuration_bibliotheque).
     */
    protected function _ci_init_class($class, $prefix = '', $config = FALSE, $object_name = NULL) {
        $contexte = Contexte_club::actuel();
        if ($config === NULL && $contexte->est_heberge()) {
            $config = self::configuration_bibliotheque($contexte, strtolower($class));
        }
        return parent::_ci_init_class($class, $prefix, $config, $object_name);
    }

    /**
     * Fichier commun de la bibliothèque, sans les réglages propres au club,
     * puis fichier du club, dont chaque valeur l'emporte.
     *
     * @return array|null NULL si aucun fichier
     */
    public static function configuration_bibliotheque(Contexte_club $contexte, $nom) {
        if (!preg_match('/^[a-z0-9_]+$/', $nom)) {
            return NULL;
        }
        $resultat = NULL;
        foreach ($contexte->fichiers_configuration($nom) as $fichier) {
            $config = NULL;
            include $fichier;
            if (!is_array($config)) {
                continue;
            }
            foreach ($contexte->reglages_ignores($nom, $fichier) as $cle) {
                unset($config[$cle]);
            }
            $resultat = array_merge((array) $resultat, $config);
        }
        return $resultat;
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
