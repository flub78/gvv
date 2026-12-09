<?php
/*
 * GVV French translation — opérations serveur
 */

$lang['operations_alerte_titre'] = "Opérations serveur à faire";
$lang['operations_alerte_texte'] = "Cette version de GVV propose des opérations à exécuter sur le serveur. GVV fonctionne sans elles, mais celles marquées « sécurité » protègent les données du club. L'administrateur du serveur les lance en ligne de commande ; cette alerte disparaît quand elles sont faites.";
$lang['operations_securite'] = "sécurité";
$lang['operations_maintenance'] = "maintenance";
$lang['operations_commande'] = "Commande";
$lang['operations_annulation'] = "Annulation";
$lang['operations_documentation'] = "Documentation";
$lang['operations_fermer'] = "Fermer";
$lang['operations_aucune'] = "Aucune opération serveur à faire.";
$lang['operations_cli_entete'] = "Opérations serveur à faire :";

$lang['operations_stockage_hors_racine_web_titre'] = "Sortir les fichiers de la racine web";
$lang['operations_stockage_hors_racine_web_explication'] = "Les fichiers du club (documents, justificatifs, photos, sauvegardes) sont encore rangés dans le répertoire servi par le serveur web. Cette opération les déplace dans un répertoire de données inaccessible depuis le web : ils ne sont plus servis que par GVV, après contrôle des droits. GVV passe en maintenance pendant le déplacement ; suspendez les tâches planifiées avant de la lancer.";
