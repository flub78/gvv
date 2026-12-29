<?php
/*
 * GVV English translation : grilles tarifaires de la facturation
 */

$lang['grilles_ou'] = 'Grid "%s", line %d:';
$lang['grilles_composante_exceptions'] = 'Exceptions';
$lang['grilles_composante_heures'] = 'Flight hours';
$lang['grilles_composante_supplements'] = 'Surcharges';
$lang['grilles_cas_non_couvert'] = 'No line of the price grid matches the flight %s: it is not saved. The treasurer must complete the flight hours grid.';
$lang['grilles_erreur_domaine'] = 'Unknown billing domain: %s.';
$lang['grilles_erreur_date'] = 'Invalid effective date: %s.';
$lang['grilles_erreur_section'] = 'Unknown section: %s.';
$lang['grilles_erreur_composante'] = 'Unknown grid: %s.';
$lang['grilles_erreur_critere'] = 'unknown criterion: %s.';
$lang['grilles_erreur_critere_vide'] = 'no value selected for the criterion %s.';
$lang['grilles_erreur_valeur'] = 'unknown value "%s" for the criterion %s.';
$lang['grilles_erreur_source'] = 'product origin not allowed: %s.';
$lang['grilles_erreur_produit_absent'] = 'no product is selected.';
$lang['grilles_erreur_produit'] = 'the product "%s" does not exist.';
$lang['grilles_erreur_quantite'] = 'invalid quantity: %s.';
$lang['grilles_erreur_facture_a'] = 'unknown invoice recipient: %s.';
$lang['grilles_erreur_libelle'] = 'invalid label "%s". It is mandatory, limited to 80 characters, and its only variable elements are: %s.';
$lang['grilles_erreur_cas_oublies'] = 'Grid "Flight hours": %d cases are not covered by any line (%s).';
$lang['grilles_erreur_inutile'] = 'it never applies, its cases are already handled before it.';
$lang['grilles_erreur_contradiction'] = 'it contradicts line %d: some flights match both, with different results.';
$lang['grilles_erreur_doublon'] = 'it bills the same thing as line %d a second time.';
$lang['grilles_erreur_nom_double_commande'] = 'dual instruction';
$lang['grilles_erreur_statut'] = 'Only a draft configuration can be activated.';
