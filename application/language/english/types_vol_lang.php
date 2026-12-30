<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

$lang['types_vol_titre'] = 'Flight types';
$lang['types_vol_carte_detail'] = 'Aeroplane, microlight and glider';
$lang['types_vol_aide'] = 'The types offered when entering a flight, on which billing relies. A type no longer used can stop being offered: past flights keep it.';
$lang['types_vol_domaine_avion'] = 'Aeroplane and microlight flights';
$lang['types_vol_domaine_planeur'] = 'Glider flights';
$lang['types_vol_nom'] = 'Name';
$lang['types_vol_abrege'] = 'Short name';
$lang['types_vol_abrege_aide'] = 'In tables, at most 10 characters';
$lang['types_vol_propose'] = 'Offered on entry';
$lang['types_vol_propose_aide'] = 'When unticked, the type disappears from new flights; it stays visible on past flights and in filters.';
$lang['types_vol_systeme'] = 'GVV type';
$lang['types_vol_systeme_aide'] = 'GVV gives this type a special meaning (entry rights, statistics, billing): it can be renamed or no longer offered, but not deleted.';
$lang['types_vol_ajouter'] = 'Add a type';
$lang['types_vol_creation'] = 'New flight type';
$lang['types_vol_modification'] = 'Edit a flight type';
$lang['types_vol_retour'] = 'Back to flight types';
$lang['types_vol_enregistrer'] = 'Save';
$lang['types_vol_enregistre'] = 'The type "%s" has been saved.';
$lang['types_vol_supprimer_question'] = 'Delete the type "%s"?';
$lang['types_vol_supprime'] = 'The type "%s" has been deleted.';
$lang['types_vol_inconnu'] = 'This flight type does not exist.';
$lang['types_vol_refus_systeme'] = 'The type "%s" cannot be deleted: GVV uses it. You can stop offering it on entry.';
$lang['types_vol_refus_utilise'] = 'The type "%s" cannot be deleted, it is in use: %s. You can stop offering it on entry.';
$lang['types_vol_dans_vols'] = '%d flight(s)';
$lang['types_vol_dans_grilles'] = 'price grids, version(s) %s';
$lang['types_vol_erreur_nom'] = 'The name (at most 64 characters) and short name (at most 10) are required.';
$lang['types_vol_erreur_pris'] = 'Another type already has this name.';
$lang['types_vol_erreur_standard'] = 'This is the type of an ordinary flight: it must remain offered on entry.';
$lang['types_vol_echec'] = 'The database refused the operation: nothing has been saved. Try again.';
