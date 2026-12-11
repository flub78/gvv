<?php
/*
|--------------------------------------------------------------------------
| Déclaration d'un club hébergé (hébergement commun à plusieurs clubs)
|--------------------------------------------------------------------------
|
| Modèle de <data_root>/clubs/<club>/club_plateforme.php, écrit par
| l'opérateur de la plateforme, jamais par le club. <club> est l'identifiant
| du club : minuscules, chiffres et tirets, 32 caractères au plus.
|
| Le fichier contient des secrets : droits 0640, groupe du serveur web.
|
| Les commandes de la plateforme modifient ce fichier et régénèrent l'index
| des adresses dans la même opération :
|   php index.php plateforme club <club> desactiver | activer | adresses …
| Après l'avoir créé ou modifié à la main, régénérer l'index des adresses :
|   php bin/gvv_index_adresses.php
|
| En ligne de commande, le club est désigné par la variable GVV_TENANT :
|   GVV_TENANT=<club> php index.php paths backups
|
| Voir doc/devops/hebergement_multi_clubs.md (exploitation) et
| doc/design_notes/multitenant_design.md §3 et §4.
*/
return array(
    // actif, ou desactive : le club est alors indisponible sur le web
    'statut' => 'actif',

    // Adresse principale, complète et terminée par / : base de tous les
    // liens produits par GVV pour ce club
    'adresse_principale' => 'https://gestion.monclub.fr/',

    // Autres noms d'hôte du club, redirigés vers l'adresse principale
    'adresses_secondaires' => array(
        // 'www.monclub.fr',
    ),

    // Base du club, avec un utilisateur MySQL qui n'a de droits que sur elle
    'base' => array(
        'hostname' => 'localhost',
        'username' => 'gvv_monclub',
        'password' => '',
        'database' => 'gvv_monclub',
    ),

    // Clé de session du club, propre à lui seul, 32 caractères au moins :
    //   php -r 'echo bin2hex(random_bytes(32)), "\n";'
    'cle_session' => '',
);
