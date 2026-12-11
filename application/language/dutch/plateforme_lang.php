<?php
/**
 * Console et commandes de la plateforme (hébergement multi-clubs)
 */
$lang['plateforme_titre'] = 'GVV-platformconsole';
$lang['plateforme_accueil'] = 'Beheer van de clubs die op deze installatie worden gehost.';
$lang['plateforme_connexion_titre'] = 'Aanmelden als beheerder';
$lang['plateforme_mot_de_passe'] = 'Wachtwoord';
$lang['plateforme_se_connecter'] = 'Aanmelden';
$lang['plateforme_deconnexion'] = 'Afmelden';
$lang['plateforme_deconnecte'] = 'U bent afgemeld.';
$lang['plateforme_mdp_aide'] = 'Het wachtwoord van de beheerder wordt op de server ingesteld en gewijzigd: php index.php plateforme mot_de_passe.';
$lang['plateforme_mdp_incorrect'] = 'Onjuist wachtwoord.';
$lang['plateforme_mdp_non_defini'] = 'Er is geen wachtwoord voor de beheerder ingesteld: stel het in op de server met php index.php plateforme mot_de_passe.';
$lang['plateforme_bloque'] = 'Te veel mislukte aanmeldingen vanaf uw adres: aanmelden wordt nog %d minuut/minuten geweigerd.';
$lang['plateforme_jeton_invalide'] = 'Het formulier is verlopen: voer het wachtwoord opnieuw in.';
$lang['plateforme_action_refusee'] = 'Actie geweigerd: ze moet vanuit een formulier van de console worden gestart. Laad de pagina opnieuw en probeer het nog eens.';
$lang['plateforme_cli_titre'] = 'Opdrachten van het GVV-platform: php index.php plateforme <opdracht>';
$lang['plateforme_cli_commandes'] = "  mot_de_passe                       stelt het wachtwoord van de beheerder in of vervangt het\n  clubs                              toont de aangemelde clubs\n  club <id>                          toont een club\n  club <id> desactiver               maakt de club onbeschikbaar op zijn adressen\n  club <id> activer                  heractiveert een gedeactiveerde club\n  club <id> adresses <hoofdadres> [<nevenadres> ...]\n                                     wijzigt de adressen van de club";
$lang['plateforme_cli_mdp_saisie'] = 'Nieuw wachtwoord van de beheerder:';
$lang['plateforme_cli_mdp_confirmation'] = 'Bevestiging:';
$lang['plateforme_cli_mdp_differents'] = 'De twee invoeren verschillen: wachtwoord ongewijzigd.';
$lang['plateforme_cli_mdp_court'] = 'Het wachtwoord moet minstens %d tekens lang zijn: wachtwoord ongewijzigd.';
$lang['plateforme_cli_mdp_defini'] = 'Wachtwoord van de beheerder opgeslagen.';
$lang['plateforme_cli_aucun_club'] = 'Geen club aangemeld.';
$lang['plateforme_cli_club_invalide'] = 'ongeldige aanmelding: %s';
$lang['plateforme_cli_club_usage'] = 'Gebruik: php index.php plateforme club <id> [desactiver | activer | adresses <hoofdadres> [<nevenadres> ...]]';
$lang['plateforme_cli_club_refus'] = 'Geweigerd: %s. Er is niets gewijzigd.';
$lang['plateforme_cli_club_desactive'] = 'Club %s gedeactiveerd: zijn adressen tonen een pagina van onbeschikbaarheid.';
$lang['plateforme_cli_club_deja_desactive'] = 'Club %s was al gedeactiveerd: er is niets gewijzigd.';
$lang['plateforme_cli_club_active'] = 'Club %s opnieuw geactiveerd.';
$lang['plateforme_cli_club_deja_actif'] = 'Club %s was al actief: er is niets gewijzigd.';
$lang['plateforme_cli_club_adresses'] = 'Adressen van club %s opgeslagen, adresindex opnieuw opgebouwd.';
$lang['plateforme_club_statut'] = 'Status';
$lang['plateforme_club_adresse_principale'] = 'Hoofdadres';
$lang['plateforme_club_adresses_secondaires'] = 'Nevenadressen';
$lang['plateforme_club_base'] = 'Database';
$lang['plateforme_statut_actif'] = 'actief';
$lang['plateforme_statut_desactive'] = 'gedeactiveerd';
