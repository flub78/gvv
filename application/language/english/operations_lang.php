<?php
/*
 * GVV English translation — server operations
 */

$lang['operations_alerte_titre'] = "Server operations to perform";
$lang['operations_alerte_texte'] = "This version of GVV offers operations to run on the server. GVV works without them, but those marked \"security\" protect the club's data. The server administrator runs them from the command line; this alert disappears once they are done.";
$lang['operations_securite'] = "security";
$lang['operations_maintenance'] = "maintenance";
$lang['operations_commande'] = "Command";
$lang['operations_annulation'] = "Rollback";
$lang['operations_documentation'] = "Documentation";
$lang['operations_fermer'] = "Close";
$lang['operations_aucune'] = "No server operation to perform.";
$lang['operations_cli_entete'] = "Server operations to perform:";

$lang['operations_stockage_hors_racine_web_titre'] = "Move files out of the web root";
$lang['operations_stockage_hors_racine_web_explication'] = "The club's files (documents, receipts, photos, backups) are still stored in the directory served by the web server. This operation moves them to a data directory that cannot be reached from the web: they are then only served by GVV, after an access check. GVV is in maintenance mode during the move; suspend the scheduled tasks before running it.";
