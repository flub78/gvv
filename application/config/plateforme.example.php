<?php
/*
|--------------------------------------------------------------------------
| Réglages de la plateforme (hébergement commun à plusieurs clubs)
|--------------------------------------------------------------------------
|
| Modèle de <data_root>/plateforme/plateforme.php, écrit par l'opérateur de
| la plateforme. Ce fichier n'appartient à aucun club : il est hors de toute
| base et de toute sauvegarde de club.
|
| Il contient des secrets : droits 0640, groupe du serveur web.
|
| Sans ce fichier, l'installation n'a pas de console : son adresse est
| refusée comme une adresse inconnue.
|
| Les commandes de la plateforme s'exécutent sans GVV_TENANT :
|   php index.php plateforme
|
| Voir doc/devops/hebergement_multi_clubs.md (exploitation) et
| doc/design_notes/multitenant_design.md §7 et §8.
*/
return array(
    // Adresse de la console, complète et terminée par / : elle n'est celle
    // d'aucun club. Elle s'ajoute au site web des clubs (alias), comme une
    // adresse de club ; le serveur web peut en restreindre l'accès.
    'adresse_console' => 'https://console.monhebergement.fr/',

    // Empreinte du mot de passe de l'opérateur. Ne pas l'écrire à la main :
    // elle est définie par une commande exécutée sur le serveur.
    'mot_de_passe' => '',

    // Création des bases des clubs : 'mysql' (compte de provisionnement) ou
    // 'manuel' (l'opérateur crée la base dans son panneau). Vide : à définir.
    'provisionneur' => array(),
);
