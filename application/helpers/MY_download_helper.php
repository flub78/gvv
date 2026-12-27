<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

/**
 * force_download() lit l'en-tête User-Agent sans vérifier sa présence, or un
 * client peut ne pas l'envoyer.
 */
if (!isset($_SERVER['HTTP_USER_AGENT'])) {
    $_SERVER['HTTP_USER_AGENT'] = '';
}
