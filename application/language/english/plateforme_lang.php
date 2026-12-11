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
$lang['plateforme_cli_commandes'] = '  mot_de_passe   sets or replaces the operator password';
$lang['plateforme_cli_mdp_saisie'] = 'New operator password:';
$lang['plateforme_cli_mdp_confirmation'] = 'Confirm:';
$lang['plateforme_cli_mdp_differents'] = 'The two entries differ: password unchanged.';
$lang['plateforme_cli_mdp_court'] = 'The password must be at least %d characters long: password unchanged.';
$lang['plateforme_cli_mdp_defini'] = 'Operator password saved.';
