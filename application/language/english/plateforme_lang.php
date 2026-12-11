<?php
/**
 * Console et commandes de la plateforme (hébergement multi-clubs)
 */
$lang['plateforme_titre'] = 'GVV platform console';
$lang['plateforme_accueil'] = 'Management of the clubs hosted on this installation.';
$lang['plateforme_connexion_titre'] = 'Operator sign-in';
$lang['plateforme_mot_de_passe'] = 'Password';
$lang['plateforme_se_connecter'] = 'Sign in';
$lang['plateforme_deconnexion'] = 'Sign out';
$lang['plateforme_deconnecte'] = 'You are signed out.';
$lang['plateforme_mdp_aide'] = 'The operator password is set and changed on the server: php index.php plateforme mot_de_passe.';
$lang['plateforme_mdp_incorrect'] = 'Wrong password.';
$lang['plateforme_mdp_non_defini'] = 'No operator password is set: set it on the server with php index.php plateforme mot_de_passe.';
$lang['plateforme_bloque'] = 'Too many failed sign-ins from your address: sign-in is refused for %d more minute(s).';
$lang['plateforme_jeton_invalide'] = 'The form has expired: enter the password again.';
$lang['plateforme_action_refusee'] = 'Action refused: it must be started from a console form. Reload the page and try again.';
$lang['plateforme_cli_titre'] = 'GVV platform commands: php index.php plateforme <command>';
$lang['plateforme_cli_commandes'] = "  mot_de_passe                       sets or replaces the operator password\n  clubs                              lists the declared clubs\n  club <id>                          shows a club\n  club <id> desactiver               makes the club unavailable at its addresses\n  club <id> activer                  reactivates a deactivated club\n  club <id> adresses <main> [<secondary> ...]\n                                     changes the club addresses";
$lang['plateforme_cli_mdp_saisie'] = 'New operator password:';
$lang['plateforme_cli_mdp_confirmation'] = 'Confirm:';
$lang['plateforme_cli_mdp_differents'] = 'The two entries differ: password unchanged.';
$lang['plateforme_cli_mdp_court'] = 'The password must be at least %d characters long: password unchanged.';
$lang['plateforme_cli_mdp_defini'] = 'Operator password saved.';
$lang['plateforme_cli_aucun_club'] = 'No club declared.';
$lang['plateforme_cli_club_invalide'] = 'invalid declaration: %s';
$lang['plateforme_cli_club_usage'] = 'Usage: php index.php plateforme club <id> [desactiver | activer | adresses <main address> [<secondary address> ...]]';
$lang['plateforme_cli_club_refus'] = 'Refused: %s. Nothing was changed.';
$lang['plateforme_cli_club_desactive'] = 'Club %s deactivated: its addresses show an unavailability page.';
$lang['plateforme_cli_club_deja_desactive'] = 'Club %s was already deactivated: nothing was changed.';
$lang['plateforme_cli_club_active'] = 'Club %s reactivated.';
$lang['plateforme_cli_club_deja_actif'] = 'Club %s was already active: nothing was changed.';
$lang['plateforme_cli_club_adresses'] = 'Addresses of club %s saved, address index regenerated.';
$lang['plateforme_club_statut'] = 'Status';
$lang['plateforme_club_adresse_principale'] = 'Main address';
$lang['plateforme_club_adresses_secondaires'] = 'Secondary addresses';
$lang['plateforme_club_base'] = 'Database';
$lang['plateforme_statut_actif'] = 'active';
$lang['plateforme_statut_desactive'] = 'deactivated';
