<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

/**
 * Permet de chercher un libellé facultatif sans journaliser son absence.
 */
class MY_Lang extends CI_Lang
{
    /**
     * @param string $line clé du libellé
     * @param bool $log_errors FALSE quand l'appelant a une valeur de
     *        remplacement : l'absence du libellé n'est pas une erreur
     * @return mixed libellé, ou FALSE s'il n'existe pas
     */
    function line($line = '', $log_errors = TRUE)
    {
        if (!$log_errors && ($line == '' || !isset($this->language[$line]))) {
            return FALSE;
        }
        return parent::line($line);
    }
}
