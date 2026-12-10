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
 *  - encryption_key : clé de session du club ;
 *  - cookies limités à l'adresse exacte, sessions dans la base du club ;
 *  - fichiers de configuration cherchés d'abord dans clubs/<club>/config/.
 *
 * En instance indépendante, rien ne change.
 */
class MY_Config extends CI_Config {

    public function __construct() {
        parent::__construct();
        $contexte = Contexte_club::actuel();
        if (!$contexte->est_heberge()) {
            return;
        }
        $this->set_item('base_url', $contexte->adresse_principale());
        $this->set_item('encryption_key', $contexte->cle_session());
        $this->set_item('cookie_domain', '');
        $this->set_item('sess_use_database', TRUE);
        // CI_Config::load() retient le premier fichier trouvé dans ces chemins
        array_unshift($this->_config_paths, $contexte->repertoire_club());
    }
}

/* End of file MY_Config.php */
/* Location: ./application/core/MY_Config.php */
