<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

require_once dirname(__DIR__) . '/libraries/Contexte_club.php';

/**
 * Configuration propre au club servi (conception multi-clubs §4, §5).
 *
 * En hébergement commun, les valeurs propres au club viennent du contexte de
 * club, jamais de config.php commun ni de la requête :
 *  - base_url : adresse principale du club (web et ligne de commande) ;
 *  - DX_website_name : adresse principale, reprise dans les emails de compte ;
 *  - encryption_key : clé de session du club ;
 *  - cookies limités à l'adresse exacte, sessions dans la base du club ;
 *  - un fichier de configuration du club (clubs/<club>/config/) complète et
 *    remplace, clé par clé, le fichier commun de même nom.
 *
 * Les valeurs tirées du contexte sont réimposées après chaque chargement :
 * un fichier de configuration, commun ou du club, ne les remplace pas (EF14).
 *
 * En instance indépendante, rien ne change.
 */
class MY_Config extends CI_Config {

    public function __construct() {
        parent::__construct();
        $contexte = Contexte_club::actuel();
        if ($contexte->est_plateforme()) {
            $this->imposer_plateforme($contexte);
            return;
        }
        if (!$contexte->est_heberge()) {
            return;
        }
        $this->imposer_contexte($contexte);
    }

    /**
     * Contexte plateforme : liens vers l'adresse de la console ; aucune clé
     * de club, la console n'a pas de session CodeIgniter.
     */
    private function imposer_plateforme(Contexte_club $contexte) {
        $this->set_item('base_url', $contexte->adresse_principale());
        $this->set_item('encryption_key', '');
        $this->set_item('cookie_domain', '');
        $this->set_item('sess_use_database', FALSE);
    }

    /**
     * Valeurs propres au club servi, tirées de son contexte.
     */
    private function imposer_contexte(Contexte_club $contexte) {
        $this->set_item('base_url', $contexte->adresse_principale());
        $this->set_item('DX_website_name', rtrim($contexte->adresse_principale(), '/'));
        $this->set_item('encryption_key', $contexte->cle_session());
        $this->set_item('cookie_domain', '');
        $this->set_item('sess_use_database', TRUE);
    }

    /**
     * Charge le fichier commun, puis, en hébergement commun, celui du club.
     */
    public function load($file = '', $use_sections = FALSE, $fail_gracefully = FALSE) {
        $contexte = Contexte_club::actuel();
        if (!$contexte->est_heberge()) {
            return parent::load($file, $use_sections, $fail_gracefully);
        }
        $file = ($file == '') ? 'config' : str_replace('.php', '', $file);
        $deja_charges = count($this->is_loaded);
        $charge = parent::load($file, $use_sections, TRUE);
        if (count($this->is_loaded) > $deja_charges) {
            // Fichier commun lu à l'instant : il ne donne jamais les réglages
            // propres au club (identifiants d'envoi…), ceux d'un autre club
            foreach ($contexte->reglages_ignores($file, Contexte_club::fichier_configuration_commun($file)) as $cle) {
                if ($use_sections === TRUE) {
                    unset($this->config[$file][$cle]);
                } else {
                    unset($this->config[$cle]);
                }
            }
        }

        $fichier = $contexte->repertoire_club() . 'config/' . $file . '.php';
        if (preg_match('/^[a-z0-9_]+$/', $file) && is_file($fichier)) {
            if (in_array($fichier, $this->is_loaded, TRUE)) {
                return TRUE;
            }
            $config = NULL;
            include $fichier;
            if (!isset($config) || !is_array($config)) {
                if ($fail_gracefully === TRUE) {
                    return FALSE;
                }
                show_error('Le fichier de configuration du club ' . $file . '.php n\'est pas valide.');
            }
            if ($use_sections === TRUE) {
                $this->config[$file] = isset($this->config[$file]) && is_array($this->config[$file])
                    ? array_merge($this->config[$file], $config) : $config;
            } else {
                $this->config = array_merge($this->config, $config);
            }
            $this->is_loaded[] = $fichier;
            log_message('debug', 'Config file loaded: ' . $fichier);
            $charge = TRUE;
        }

        if (!$charge && $fail_gracefully !== TRUE) {
            show_error('The configuration file ' . $file . '.php does not exist.');
        }
        $this->imposer_contexte($contexte);
        return $charge;
    }
}

/* End of file MY_Config.php */
/* Location: ./application/core/MY_Config.php */
