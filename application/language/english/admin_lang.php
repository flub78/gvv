<?php
/*
 * GVV English translation
*/

# Admin view
# $this->lang->line("")

$lang['gvv_admin_title'] = "WEB site and program administration";
$lang['gvv_admin_title_config'] = "Configuration";
$lang['gvv_admin_title_admin'] = "Server monitoring";
$lang['gvv_admin_title_rights'] = "Rights management";
$lang['gvv_admin_title_tests'] = "Tests";
$lang['gvv_admin_title_restore'] = "Database restore";
$lang['gvv_admin_menu_certificates'] = "Types of dates and certificates";
$lang['gvv_admin_menu_certificates_desc'] = "Manage event types, certificates and badges";

$lang['gvv_admin_menu_backup'] = "Database backup";
$lang['gvv_admin_menu_backup_media'] = "Media backup";
$lang['gvv_admin_menu_restore'] = "Database restore";
$lang['gvv_admin_menu_restore_media'] = "Media restore";
$lang['gvv_admin_menu_migrate'] = "Database migration";
$lang['gvv_admin_menu_structure'] = "Database structure";
$lang['gvv_admin_menu_default'] = "Backup of default tables";
$lang['gvv_admin_menu_lock'] = "Site locking";

$lang['gvv_admin_menu_users'] = "Users";
$lang['gvv_admin_menu_permissions'] = "Permissions";

$lang['gvv_admin_menu_ut'] = "Unit tests";
$lang['gvv_admin_menu_coverage'] = "Coverage";
$lang['gvv_admin_menu_online_payments'] = "Online payments (HelloAsso)";
$lang['gvv_admin_menu_online_payments_desc'] = "Per-section configuration";
$lang['gvv_admin_menu_open'] = "Open";

$lang['gvv_admin_menu_logs'] = "Log files";
$lang['gvv_admin_menu_logs_desc'] = "View and download logs";

$lang['gvv_admin_menu_sysres']      = "System resources";
$lang['gvv_admin_menu_sysres_desc'] = "Disk, CPU, memory, network";

$lang['gvv_sysres_title']   = "System resources";
$lang['gvv_sysres_disk']    = "Disk space";
$lang['gvv_sysres_cpu']     = "CPU load";
$lang['gvv_sysres_memory']  = "System memory";
$lang['gvv_sysres_network'] = "Network";
$lang['gvv_sysres_php']     = "PHP & Server";
$lang['gvv_sysres_uptime']  = "Uptime";
$lang['gvv_sysres_backup']  = "Last automatic backup";
$lang['gvv_logs_title'] = "Log files";
$lang['gvv_logs_col_file'] = "File";
$lang['gvv_logs_col_date'] = "Date";
$lang['gvv_logs_col_size'] = "Size";
$lang['gvv_logs_col_actions'] = "Actions";
$lang['gvv_logs_download'] = "Download";
$lang['gvv_logs_no_files'] = "No log files available.";

$lang['gvv_admin_db_warning'] = "By default, database restore overwrite all pre-existing data.";
$lang['gvv_admin_db_select'] = "Select the backup file that you want to restore.";
$lang['gvv_admin_db_overwrite'] = "Overwrite current database";
$lang['gvv_admin_db_success'] = "Database has been successfully restored from";
$lang['gvv_admin_restore_tables_perdues'] = "These tables were not in the old backup format: they have been recreated empty and their data is lost: %s.";
$lang['gvv_admin_restore_migration_requise'] = "The restored database is at schema level %d, the program expects level %d: migrate the database before using it.";
$lang['gvv_admin_restore_migrer'] = "Migrate the database";

// Media backup/restore
$lang['gvv_admin_media_backup_title'] = "Media backup";
$lang['gvv_admin_media_restore_title'] = "Media restore";
$lang['gvv_admin_media_backup_desc'] = "Download all media files (images, documents) in an archive";
$lang['gvv_admin_media_restore_desc'] = "Restore media files from an archive";
$lang['gvv_admin_media_merge'] = "Merge with existing files";
$lang['gvv_admin_media_replace'] = "Replace all existing files";
$lang['gvv_admin_media_success'] = "Media has been successfully restored from";

// Test database generation
$lang['gvv_admin_test_db_title'] = "Generate test database";
$lang['gvv_admin_test_db_desc'] = "Create an anonymized, encrypted database dump for CI/CD tests";
$lang['gvv_admin_test_db_success'] = "Test database generated successfully";
$lang['gvv_admin_test_db_error'] = "Error while generating the test database";

// Connected users
$lang['admin_connected_users_title']       = "Connected users";
$lang['admin_connected_users_window']      = "Active sessions in the last %d minutes";
$lang['admin_connected_users_none']        = "No users connected at this time.";
$lang['admin_connected_users_active']      = "connected user(s)";
$lang['admin_connected_col_user']          = "User";
$lang['admin_connected_col_role']          = "Role";
$lang['admin_connected_col_ip']            = "IP address";
$lang['admin_connected_col_last_activity'] = "Last activity";
$lang['admin_connected_col_browser']       = "Browser";
$lang['admin_connected_just_now']          = "Just now";
$lang['admin_connected_minutes_ago']       = "%d min ago";
$lang['gvv_back']                          = "Back";

$lang['admin_confirm_anonymize']           = "This action will anonymize all personal data. Continue?";
$lang['admin_confirm_backup']              = "Start an automatic backup on the server?";
