<?php
/**
 *    GVV Gestion vol à voile
 *    Copyright (C) 2011  Philippe Boissel & Frédéric Peignot
 *
 *    This program is free software: you can redistribute it and/or modify
 *    it under the terms of the GNU General Public License as published by
 *    the Free Software Foundation, either version 3 of the License, or
 *    (at your option) any later version.
 *
 *    This program is distributed in the hope that it will be useful,
 *    but WITHOUT ANY WARRANTY; without even the implied warranty of
 *    MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *    GNU General Public License for more details.
 *
 *    You should have received a copy of the GNU General Public License
 *    along with this program.  If not, see <http://www.gnu.org/licenses/>.
 *
 * Règles d'affichage des cartes de compte de l'espace personnel.
 *
 * Un membre voit ses comptes de toutes les sections. Dans une section où il
 * n'est plus actif (pas de rôle 'user'), il ne voit son compte que s'il reste
 * un solde significatif, et la carte d'approvisionnement que s'il est débiteur.
 */
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

/** Solde en dessous duquel (en valeur absolue) un compte est considéré soldé. */
if (!defined('DASHBOARD_SEUIL_COMPTE_SOLDE')) {
    define('DASHBOARD_SEUIL_COMPTE_SOLDE', 3.0);
}

if (!function_exists('dashboard_carte_compte_visible')) {
    /**
     * La carte « Mon compte – section » est-elle affichée ?
     *
     * @param float|null $solde          Solde du compte (positif = crédit du membre)
     * @param bool       $actif_section  Le membre a le rôle 'user' dans la section du compte
     * @return bool
     */
    function dashboard_carte_compte_visible($solde, $actif_section) {
        if ($actif_section) {
            return true;
        }
        return abs((float) $solde) > DASHBOARD_SEUIL_COMPTE_SOLDE;
    }
}

if (!function_exists('dashboard_carte_approvisionnement_visible')) {
    /**
     * La carte « Approvisionner mon compte section » est-elle affichée ?
     *
     * Un ancien membre de la section ne la voit que pour régler un solde
     * débiteur ; la page de paiement applique la même règle.
     *
     * @param float|null $solde          Solde du compte (positif = crédit du membre)
     * @param bool       $actif_section  Le membre a le rôle 'user' dans la section du compte
     * @return bool
     */
    function dashboard_carte_approvisionnement_visible($solde, $actif_section) {
        if ($actif_section) {
            return true;
        }
        return (float) $solde < 0;
    }
}
