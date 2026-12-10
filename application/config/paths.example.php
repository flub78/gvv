<?php
/*
|--------------------------------------------------------------------------
| Emplacement des fichiers de travail du club
|--------------------------------------------------------------------------
|
| Copier ce fichier en paths.php (non suivi par git) pour placer les
| fichiers du club hors de la racine web :
|   <data_root>/clubs/<club>/{uploads,backups,storage,public,tmp,logs,config}/
|
| Sans paths.php, GVV garde ses emplacements historiques sous la racine du
| code (uploads/, backups/, application/logs/...).
|
| Ce fichier ne contient que des chemins, jamais de secret.
| Voir doc/design_notes/multitenant_detailed_design.md §1.4.
|
| Ne créez pas paths.php sur une instance existante sans avoir déplacé les
| fichiers : GVV ne les trouverait plus.
|
| Hébergement commun à plusieurs clubs : omettre 'club'. Le club est alors
| déterminé par l'adresse de la requête (index <data_root>/plateforme/adresses.php)
| ou, en ligne de commande, par GVV_TENANT. Chaque club est déclaré dans
| <data_root>/clubs/<club>/club_plateforme.php (modèle club_plateforme.example.php).
*/
return array(
    // Chemin absolu, hors de la racine web
    'data_root' => '/var/lib/gvv',
    // Identifiant du club : minuscules, chiffres et tirets, 32 caractères au plus
    'club'      => 'monclub',
);
