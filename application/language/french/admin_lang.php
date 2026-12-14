<?php
/*
 * GVV French translation
*/

# Admin view
# $this->lang->line("gvv_admin_")

$lang['gvv_admin_title'] = "Administration du site et du programme";
$lang['gvv_admin_title_config'] = "Configuration";
$lang['gvv_admin_title_admin'] = "Supervision du serveur";
$lang['gvv_admin_title_rights'] = "Gestion des droits";
$lang['gvv_admin_title_tests'] = "Tests";
$lang['gvv_admin_title_restore'] = "Restauration des données";
$lang['gvv_admin_menu_certificates'] = "Types de dates et certificats";
$lang['gvv_admin_menu_certificates_desc'] = "Gérer les types d'événements, certificats et badges";

$lang['gvv_admin_menu_backup'] = "Sauvegarde de la base de données";
$lang['gvv_admin_menu_backup_media'] = "Sauvegarde des médias";
$lang['gvv_admin_menu_restore'] = "Restauration des données";
$lang['gvv_admin_menu_restore_media'] = "Restauration des médias";
$lang['gvv_admin_menu_migrate'] = "Migration de la base de données";
$lang['gvv_admin_menu_structure'] = "Structure de la base de données";
$lang['gvv_admin_menu_default'] = "Sauvegarde des tables par défaut";
$lang['gvv_admin_menu_lock'] = "Vérouillage du site";

$lang['gvv_admin_menu_users'] = "Utilisateurs";
$lang['gvv_admin_menu_permissions'] = "Permissions";

$lang['gvv_admin_menu_ut'] = "Tests unitaires";
$lang['gvv_admin_menu_coverage'] = "Mesure de couverture";
$lang['gvv_admin_menu_online_payments'] = "Paiements en ligne (HelloAsso)";
$lang['gvv_admin_menu_online_payments_desc'] = "Configuration par section";
$lang['gvv_admin_menu_open'] = "Ouvrir";

$lang['gvv_admin_menu_logs'] = "Fichiers journaux";
$lang['gvv_admin_menu_logs_desc'] = "Consulter et télécharger les logs";

$lang['gvv_admin_menu_sysres']      = "Ressources système";
$lang['gvv_admin_menu_sysres_desc'] = "Disque, CPU, mémoire, réseau";

$lang['gvv_sysres_title']   = "Ressources système";
$lang['gvv_sysres_disk']    = "Espace disque";
$lang['gvv_sysres_cpu']     = "Charge CPU";
$lang['gvv_sysres_memory']  = "Mémoire système";
$lang['gvv_sysres_network'] = "Réseau";
$lang['gvv_sysres_php']     = "PHP & Serveur";
$lang['gvv_sysres_uptime']  = "Disponibilité";
$lang['gvv_sysres_backup']  = "Dernière sauvegarde automatique";
$lang['gvv_logs_title'] = "Fichiers journaux";
$lang['gvv_logs_col_file'] = "Fichier";
$lang['gvv_logs_col_date'] = "Date";
$lang['gvv_logs_col_size'] = "Taille";
$lang['gvv_logs_col_actions'] = "Actions";
$lang['gvv_logs_download'] = "Télécharger";
$lang['gvv_logs_no_files'] = "Aucun fichier journal disponible.";

$lang['gvv_admin_db_warning'] = "Attention, par défaut la restauration de la base écrase toutes les données.";
$lang['gvv_admin_db_select'] = "Choisissez la sauvegarde que vous voulez recharger.";
$lang['gvv_admin_db_overwrite'] = "Ecraser la base actuelle";
$lang['gvv_admin_db_success'] = "La base a été rechargée depuis la sauvegarde";
$lang['gvv_admin_restore_tables_perdues'] = "Ces tables n'étaient pas dans l'ancien format de sauvegarde : elles ont été recréées vides et leurs données sont perdues : %s.";
$lang['gvv_admin_restore_migration_requise'] = "La base restaurée est au niveau de schéma %d, le programme attend le niveau %d : migrez la base avant de l'utiliser.";
$lang['gvv_admin_restore_migrer'] = "Migrer la base";

// Media backup/restore
$lang['gvv_admin_media_backup_title'] = "Sauvegarde des médias";
$lang['gvv_admin_media_restore_title'] = "Restauration des médias";
$lang['gvv_admin_media_backup_desc'] = "Télécharger tous les fichiers médias (images, documents) dans une archive";
$lang['gvv_admin_media_restore_desc'] = "Restaurer les fichiers médias depuis une archive";
$lang['gvv_admin_media_merge'] = "Fusionner avec les fichiers existants";
$lang['gvv_admin_media_replace'] = "Remplacer tous les fichiers existants";
$lang['gvv_admin_media_success'] = "Les médias ont été restaurés avec succès depuis";

// Test database generation
$lang['gvv_admin_test_db_title'] = "Génération de la base de test";
$lang['gvv_admin_test_db_desc'] = "Créer une base de données anonymisée et chiffrée pour les tests CI/CD";
$lang['gvv_admin_test_db_success'] = "Base de test générée avec succès";
$lang['gvv_admin_test_db_error'] = "Erreur lors de la génération de la base de test";

// Utilisateurs connectés
$lang['admin_connected_users_title']       = "Utilisateurs connectés";
$lang['admin_connected_users_window']      = "Sessions actives dans les %d dernières minutes";
$lang['admin_connected_users_none']        = "Aucun utilisateur connecté en ce moment.";
$lang['admin_connected_users_active']      = "utilisateur(s) connecté(s)";
$lang['admin_connected_col_user']          = "Utilisateur";
$lang['admin_connected_col_role']          = "Rôle";
$lang['admin_connected_col_ip']            = "Adresse IP";
$lang['admin_connected_col_last_activity'] = "Dernière activité";
$lang['admin_connected_col_browser']       = "Navigateur";
$lang['admin_connected_just_now']          = "À l'instant";
$lang['admin_connected_minutes_ago']       = "il y a %d min";
$lang['gvv_back']                          = "Retour";

$lang['admin_confirm_anonymize']           = "Cette action va anonymiser toutes les données personnelles. Continuer ?";
$lang['admin_confirm_backup']              = "Lancer une sauvegarde automatique sur le serveur ?";

