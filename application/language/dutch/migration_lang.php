<?php
/*
 * GVV Nederlandse vertaling
 */

# $this->lang->line("")
$lang['migration_title'] = "Bijwerken database.";

$lang['migration_explain'] = 'Het bijwerken van de dabase zorgt dat de laatste updates verwerkt worden in het systeem.';
$lang['migration_advice'] = 'Het is sterk aanbevolen alvorens bij te werken een backup te nemen.';

$lang['migration_program_level'] = 'Versie toepassing';
$lang['migration_base_level'] = 'Oorspronkelijke versie';
$lang['migration_target_level'] = 'Doelversie';
$lang['migration_uptodate'] = 'De database is bijgewerkt';
$lang['migration_doublons_title'] = "Dubbele e-mailadressen";
$lang['migration_doublons_explain'] = "%d e-mailadres(sen) worden door meerdere ledenfiches gedeeld. De migratie naar niveau %d vereist één adres per fiche: kies voor elk adres de fiche die het behoudt. Het wordt van de andere fiches gewist, die u daarna kunt aanvullen.";
$lang['migration_doublons_garde'] = "Behoudt het adres";
$lang['migration_doublons_membre'] = "Lid";
$lang['migration_doublons_identifiant'] = "Gebruikersnaam";
$lang['migration_doublons_actif'] = "Actief";
$lang['migration_doublons_oui'] = "ja";
$lang['migration_doublons_non'] = "nee";
$lang['migration_doublons_appliquer'] = "Deze keuzes toepassen";
$lang['migration_doublons_annuler'] = "Annuleren";
$lang['migration_doublons_corriges'] = "Dubbele adressen gecorrigeerd: adres gewist van %d fiche(s). U kunt de migratie nu starten.";

// Foutmeldingen vereist door system/libraries/Migration.php. Dit bestand
// vervangt het systeembestand met dezelfde naam volledig (geen samenvoeging):
// een ontbrekende sleutel hier laat CI_Migration::error_string() stil falen
// (sprintf(FALSE, ...) geeft een lege string terug), wat een lege foutpagina oplevert.
$lang['migration_none_found']          = "Geen migraties gevonden.";
$lang['migration_not_found']           = "Deze migratie kon niet worden gevonden.";
$lang['migration_multiple_version']    = "Er zijn meerdere migraties met hetzelfde versienummer: %d.";
$lang['migration_class_doesnt_exist']  = "De migratieklasse \"%s\" kon niet worden gevonden.";
$lang['migration_missing_up_method']   = "De migratieklasse \"%s\" heeft geen 'up'-methode.";
$lang['migration_missing_down_method'] = "De migratieklasse \"%s\" heeft geen 'down'-methode.";
$lang['migration_invalid_filename']    = "Migratie \"%s\" heeft een ongeldige bestandsnaam.";

