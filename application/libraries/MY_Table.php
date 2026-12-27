<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

/**
 * Déclare la propriété que CI_Table crée à la volée (obsolète en PHP 8.2)
 */
class MY_Table extends CI_Table
{
    public $temp = NULL;
}
