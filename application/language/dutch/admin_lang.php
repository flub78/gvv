<?php
/*
 * GVV Nederlandse vertaling
 */

# Admin view
# $this->lang->line("gvv_admin_")

$lang['gvv_admin_title'] = "Administratie site en programma";
$lang['gvv_admin_title_config'] = "Configuratie";
$lang['gvv_admin_title_admin'] = "Serverbewaking";
$lang['gvv_admin_title_rights'] = "Beheer gebruikersrechten";
$lang['gvv_admin_title_tests'] = "Testen";
$lang['gvv_admin_title_restore'] = "Terugzetten database";
$lang['gvv_admin_menu_certificates'] = "Type gegevens en certificaten";
$lang['gvv_admin_menu_certificates_desc'] = "Beheer type evenementen, certificaten en badges";

$lang['gvv_admin_menu_backup'] = "Database backup";
$lang['gvv_admin_menu_backup_media'] = "Media backup";
$lang['gvv_admin_menu_restore'] = "Database terugzetten";
$lang['gvv_admin_menu_restore_media'] = "Media terugzetten";
$lang['gvv_admin_menu_migrate'] = "Database migratie";
$lang['gvv_admin_menu_structure'] = "Database structuur";
$lang['gvv_admin_menu_default'] = "Standaard tabellen backup";
$lang['gvv_admin_menu_lock'] = "Vergrendel site";

$lang['gvv_admin_menu_users'] = "Gebruikers";
$lang['gvv_admin_menu_permissions'] = "Rechten";

$lang['gvv_admin_menu_ut'] = "Initialisatietesten";
$lang['gvv_admin_menu_coverage'] = "Testdekking";
$lang['gvv_admin_menu_online_payments'] = "Online betalingen (HelloAsso)";
$lang['gvv_admin_menu_online_payments_desc'] = "Configuratie per sectie";
$lang['gvv_admin_menu_open'] = "Openen";

$lang['gvv_admin_menu_logs'] = "Logbestanden";
$lang['gvv_admin_menu_logs_desc'] = "Logbestanden bekijken en downloaden";

$lang['gvv_admin_menu_sysres']      = "Systeembronnen";
$lang['gvv_admin_menu_sysres_desc'] = "Schijf, CPU, geheugen, netwerk";

$lang['gvv_sysres_title']   = "Systeembronnen";
$lang['gvv_sysres_disk']    = "Schijfruimte";
$lang['gvv_sysres_cpu']     = "CPU-belasting";
$lang['gvv_sysres_memory']  = "Systeemgeheugen";
$lang['gvv_sysres_network'] = "Netwerk";
$lang['gvv_sysres_php']     = "PHP & Server";
$lang['gvv_sysres_uptime']  = "Beschikbaarheid";
$lang['gvv_sysres_backup']  = "Laatste automatische back-up";
$lang['gvv_logs_title'] = "Logbestanden";
$lang['gvv_logs_col_file'] = "Bestand";
$lang['gvv_logs_col_date'] = "Datum";
$lang['gvv_logs_col_size'] = "Grootte";
$lang['gvv_logs_col_actions'] = "Acties";
$lang['gvv_logs_download'] = "Downloaden";
$lang['gvv_logs_no_files'] = "Geen logbestanden beschikbaar.";

$lang['gvv_admin_db_warning'] = "Opgelet, terug naar standaardinstellingen zetten wist alle gegevens!";
$lang['gvv_admin_db_select'] = "Selecteer de backup die u wil inladen.";
$lang['gvv_admin_db_overwrite'] = "Overschrijf de huidige database";
$lang['gvv_admin_db_success'] = "De opgeladen database werd weggeschreven in het systeem";
$lang['gvv_admin_restore_tables_perdues'] = "Deze tabellen zaten niet in het oude back-upformaat: ze zijn leeg opnieuw aangemaakt en hun gegevens zijn verloren: %s.";
$lang['gvv_admin_restore_migration_requise'] = "De herstelde database staat op schemaniveau %d, het programma verwacht niveau %d: migreer de database voordat u ze gebruikt.";
$lang['gvv_admin_restore_migrer'] = "De database migreren";

// Media backup/restore
$lang['gvv_admin_media_backup_title'] = "Media backup";
$lang['gvv_admin_media_restore_title'] = "Media terugzetten";
$lang['gvv_admin_media_backup_desc'] = "Download alle mediabestanden (afbeeldingen, documenten) in een archief";
$lang['gvv_admin_media_restore_desc'] = "Mediabestanden terugzetten vanuit een archief";
$lang['gvv_admin_media_merge'] = "Samenvoegen met bestaande bestanden";
$lang['gvv_admin_media_replace'] = "Alle bestaande bestanden vervangen";
$lang['gvv_admin_media_success'] = "Media zijn succesvol hersteld vanuit";

// Test database generation
$lang['gvv_admin_test_db_title'] = "Testdatabase genereren";
$lang['gvv_admin_test_db_desc'] = "Maak een geanonimiseerde en versleutelde database dump voor CI/CD-tests";
$lang['gvv_admin_test_db_success'] = "Testdatabase succesvol gegenereerd";
$lang['gvv_admin_test_db_error'] = "Fout bij het genereren van de testdatabase";

// Verbonden gebruikers
$lang['admin_connected_users_title']       = "Verbonden gebruikers";
$lang['admin_connected_users_window']      = "Actieve sessies in de laatste %d minuten";
$lang['admin_connected_users_none']        = "Momenteel geen verbonden gebruikers.";
$lang['admin_connected_users_active']      = "verbonden gebruiker(s)";
$lang['admin_connected_col_user']          = "Gebruiker";
$lang['admin_connected_col_role']          = "Rol";
$lang['admin_connected_col_ip']            = "IP-adres";
$lang['admin_connected_col_last_activity'] = "Laatste activiteit";
$lang['admin_connected_col_browser']       = "Browser";
$lang['admin_connected_just_now']          = "Zojuist";
$lang['admin_connected_minutes_ago']       = "%d min geleden";
$lang['gvv_back']                          = "Terug";

$lang['admin_confirm_anonymize']           = "Deze actie zal alle persoonlijke gegevens anonimiseren. Doorgaan?";
$lang['admin_confirm_backup']              = "Een automatische back-up starten op de server?";

