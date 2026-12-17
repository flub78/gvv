<?php
if (!defined('BASEPATH')) exit('No direct script access allowed');

/**
 * Images de la bannière du club :
 *   GET banniere/image/<n>   image n de la configuration (1 à 4)
 *
 * Accessibles sans connexion : la bannière figure aussi sur les pages
 * publiques et sur celle du mot de passe oublié. Seules les images choisies
 * dans la configuration sont servies, aucun autre fichier déposé.
 *
 * N'étend pas MY_Controller : une image ne dépend pas de l'utilisateur, et ne
 * doit pas être remplacée par un renvoi vers un document à accepter.
 */
class Banniere extends CI_Controller {

    public function image($n = '') {
        $this->load->library('Banniere_club');
        $this->load->library('file_response');
        $reference = ctype_digit((string) $n)
            ? $this->banniere_club->reference($n) : '';
        if ($reference === ''
            || !$this->file_response->send('uploads', $reference)) {
            show_404();
            return;
        }
        exit;
    }
}

/* End of file banniere.php */
