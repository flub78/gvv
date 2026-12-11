<?php
/**
 * Console et commandes de la plateforme (hébergement multi-clubs)
 */
$lang['plateforme_titre'] = 'Console de la plateforme GVV';
$lang['plateforme_accueil'] = 'Gestion des clubs hébergés sur cette installation.';
$lang['plateforme_connexion_titre'] = 'Connexion de l\'opérateur';
$lang['plateforme_mot_de_passe'] = 'Mot de passe';
$lang['plateforme_se_connecter'] = 'Se connecter';
$lang['plateforme_deconnexion'] = 'Se déconnecter';
$lang['plateforme_deconnecte'] = 'Vous êtes déconnecté.';
$lang['plateforme_mdp_aide'] = 'Le mot de passe de l\'opérateur se définit et se change sur le serveur : php index.php plateforme mot_de_passe.';
$lang['plateforme_mdp_incorrect'] = 'Mot de passe incorrect.';
$lang['plateforme_mdp_non_defini'] = 'Aucun mot de passe n\'est défini pour l\'opérateur : définissez-le sur le serveur avec php index.php plateforme mot_de_passe.';
$lang['plateforme_bloque'] = 'Trop d\'échecs de connexion depuis votre adresse : la connexion est refusée pendant encore %d minute(s).';
$lang['plateforme_jeton_invalide'] = 'Le formulaire a expiré : saisissez à nouveau le mot de passe.';
$lang['plateforme_action_refusee'] = 'Action refusée : elle doit être lancée depuis un formulaire de la console. Rechargez la page et recommencez.';
$lang['plateforme_cli_titre'] = 'Commandes de la plateforme GVV : php index.php plateforme <commande>';
$lang['plateforme_cli_commandes'] = "  mot_de_passe                       définit ou remplace le mot de passe de l'opérateur\n  clubs                              liste les clubs déclarés\n  club <id>                          affiche un club\n  club <id> desactiver               rend le club indisponible à ses adresses\n  club <id> activer                  réactive un club désactivé\n  club <id> adresses <principale> [<secondaire> ...]\n                                     change les adresses du club";
$lang['plateforme_cli_mdp_saisie'] = 'Nouveau mot de passe de l\'opérateur :';
$lang['plateforme_cli_mdp_confirmation'] = 'Confirmation :';
$lang['plateforme_cli_mdp_differents'] = 'Les deux saisies diffèrent : mot de passe inchangé.';
$lang['plateforme_cli_mdp_court'] = 'Le mot de passe doit compter au moins %d caractères : mot de passe inchangé.';
$lang['plateforme_cli_mdp_defini'] = 'Mot de passe de l\'opérateur enregistré.';
$lang['plateforme_cli_aucun_club'] = 'Aucun club déclaré.';
$lang['plateforme_cli_club_invalide'] = 'déclaration invalide : %s';
$lang['plateforme_cli_club_usage'] = 'Usage : php index.php plateforme club <id> [desactiver | activer | adresses <adresse principale> [<adresse secondaire> ...]]';
$lang['plateforme_cli_club_refus'] = 'Refusé : %s. Rien n\'a été modifié.';
$lang['plateforme_cli_club_desactive'] = 'Club %s désactivé : ses adresses affichent une page d\'indisponibilité.';
$lang['plateforme_cli_club_deja_desactive'] = 'Le club %s était déjà désactivé : rien n\'a été modifié.';
$lang['plateforme_cli_club_active'] = 'Club %s réactivé.';
$lang['plateforme_cli_club_deja_actif'] = 'Le club %s était déjà actif : rien n\'a été modifié.';
$lang['plateforme_cli_club_adresses'] = 'Adresses du club %s enregistrées, index des adresses régénéré.';
$lang['plateforme_club_statut'] = 'Statut';
$lang['plateforme_club_adresse_principale'] = 'Adresse principale';
$lang['plateforme_club_adresses_secondaires'] = 'Adresses secondaires';
$lang['plateforme_club_base'] = 'Base';
$lang['plateforme_statut_actif'] = 'actif';
$lang['plateforme_statut_desactive'] = 'désactivé';
