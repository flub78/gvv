<?php
/*
 * Règles des mots de passe. Fichier aussi lu sans CodeIgniter, par
 * l'installeur et la console (Robustesse_mot_de_passe::textes_francais()).
 */
$lang['mdp_refus_trop_court'] = "Le mot de passe doit compter au moins %d caractères.";
$lang['mdp_refus_trop_long'] = "Le mot de passe est trop long (72 caractères au plus, moins s'il contient des accents).";
$lang['mdp_refus_caractere'] = "Le mot de passe contient un caractère qui ne peut pas être enregistré.";
$lang['mdp_refus_identifiant'] = "Le mot de passe doit être différent de l'identifiant.";
$lang['mdp_refus_actuel'] = "Le nouveau mot de passe doit être différent du mot de passe actuel.";
$lang['mdp_refus_personnel'] = "Le mot de passe est trop facile à deviner : il contient un nom, un identifiant, une adresse ou le nom du club.";
$lang['mdp_refus_courant'] = "Le mot de passe est trop facile à deviner : il ressemble à un mot de passe très utilisé.";
$lang['mdp_refus_mot'] = "Le mot de passe est trop facile à deviner : il repose sur un mot ou un prénom courant.";
$lang['mdp_refus_suite'] = "Le mot de passe est trop facile à deviner : il contient une suite de lettres, de chiffres ou de touches du clavier.";
$lang['mdp_refus_repetition'] = "Le mot de passe est trop facile à deviner : il répète les mêmes caractères.";
$lang['mdp_refus_date'] = "Le mot de passe est trop facile à deviner : il contient une date ou une année.";
$lang['mdp_refus_previsible'] = "Le mot de passe est trop facile à deviner.";
$lang['mdp_conseil'] = "Ajoutez un ou deux mots peu courants : une phrase de quelques mots sans lien entre eux convient très bien.";
$lang['mdp_aide'] = "10 caractères au moins. Une phrase de quelques mots convient très bien ; ni majuscule, ni chiffre, ni symbole n'est exigé.";
$lang['mdp_robustesse'] = "Robustesse";
$lang['mdp_niveau_0'] = "très faible";
$lang['mdp_niveau_1'] = "faible";
$lang['mdp_niveau_2'] = "insuffisante";
$lang['mdp_niveau_3'] = "bonne";
$lang['mdp_niveau_4'] = "très bonne";
$lang['mdp_ancien_format'] = "Ancien format";
$lang['mdp_ancien_format_aide'] = "Mot de passe à l'ancien format : il sera converti à la prochaine connexion de l'utilisateur.";
$lang['mdp_format_actuel'] = "À jour";
$lang['mdp_colonne'] = "Mot de passe";
$lang['mdp_changement_exige'] = "Vous devez changer votre mot de passe pour continuer.";
$lang['mdp_demande_admin'] = "C'est une demande de l'administrateur du club.";
$lang['mdp_session_fermee'] = "Votre mot de passe a été changé : cette session est fermée. Connectez-vous avec le nouveau.";
$lang['mdp_continuer'] = "Continuer";
$lang['mdp_se_deconnecter'] = "Se déconnecter";
