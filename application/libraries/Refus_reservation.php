<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

/**
 * Réservation refusée par une règle du club (solde, cotisation, conflit,
 * droits…). Le message, traduit, est affiché à l'utilisateur. Ce n'est pas
 * une erreur de l'application : le refus est journalisé en information.
 */
class Refus_reservation extends Exception
{
}
