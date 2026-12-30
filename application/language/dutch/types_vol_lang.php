<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

$lang['types_vol_titre'] = 'Vluchttypes';
$lang['types_vol_carte_detail'] = 'Vliegtuig, ULM en zweefvliegtuig';
$lang['types_vol_aide'] = 'De types die bij het invoeren van een vlucht worden aangeboden en waarop de facturatie steunt. Een type dat niet meer dient, hoeft niet meer te worden aangeboden: eerdere vluchten behouden het.';
$lang['types_vol_domaine_avion'] = 'Vliegtuig- en ULM-vluchten';
$lang['types_vol_domaine_planeur'] = 'Zweefvluchten';
$lang['types_vol_nom'] = 'Naam';
$lang['types_vol_abrege'] = 'Afkorting';
$lang['types_vol_abrege_aide'] = 'In tabellen, hoogstens 10 tekens';
$lang['types_vol_propose'] = 'Aangeboden bij invoer';
$lang['types_vol_propose_aide'] = 'Uitgevinkt verdwijnt het type bij nieuwe vluchten; het blijft zichtbaar bij eerdere vluchten en in filters.';
$lang['types_vol_systeme'] = 'GVV-type';
$lang['types_vol_systeme_aide'] = 'GVV geeft dit type een bijzondere betekenis (invoerrechten, statistieken, facturatie): het kan worden hernoemd of niet meer aangeboden, maar niet verwijderd.';
$lang['types_vol_ajouter'] = 'Een type toevoegen';
$lang['types_vol_creation'] = 'Nieuw vluchttype';
$lang['types_vol_modification'] = 'Een vluchttype wijzigen';
$lang['types_vol_retour'] = 'Terug naar de vluchttypes';
$lang['types_vol_enregistrer'] = 'Opslaan';
$lang['types_vol_enregistre'] = 'Het type "%s" is opgeslagen.';
$lang['types_vol_supprimer_question'] = 'Het type "%s" verwijderen?';
$lang['types_vol_supprime'] = 'Het type "%s" is verwijderd.';
$lang['types_vol_inconnu'] = 'Dit vluchttype bestaat niet.';
$lang['types_vol_refus_systeme'] = 'Het type "%s" kan niet worden verwijderd: GVV gebruikt het. U kunt het niet meer laten aanbieden bij de invoer.';
$lang['types_vol_refus_utilise'] = 'Het type "%s" kan niet worden verwijderd, het is in gebruik: %s. U kunt het niet meer laten aanbieden bij de invoer.';
$lang['types_vol_dans_vols'] = '%d vlucht(en)';
$lang['types_vol_dans_grilles'] = 'tarieftabellen, versie(s) %s';
$lang['types_vol_erreur_nom'] = 'De naam (hoogstens 64 tekens) en de afkorting (hoogstens 10) zijn verplicht.';
$lang['types_vol_erreur_pris'] = 'Een ander type heeft deze naam al.';
$lang['types_vol_erreur_standard'] = 'Dit is het type van een gewone vlucht: het moet bij de invoer aangeboden blijven.';
$lang['types_vol_echec'] = 'De database heeft de bewerking geweigerd: er is niets opgeslagen. Probeer opnieuw.';
