<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

$lang['types_vol_titre'] = 'Types de vol';
$lang['types_vol_carte_detail'] = 'Avion, ULM et planeur';
$lang['types_vol_aide'] = 'Les types proposés à la saisie d\'un vol, sur lesquels s\'appuie la facturation. Un type qui ne sert plus peut ne plus être proposé : les vols passés le gardent.';
$lang['types_vol_domaine_avion'] = 'Vols avion et ULM';
$lang['types_vol_domaine_planeur'] = 'Vols planeur';
$lang['types_vol_nom'] = 'Nom';
$lang['types_vol_abrege'] = 'Abrégé';
$lang['types_vol_abrege_aide'] = 'Dans les tableaux, 10 caractères au plus';
$lang['types_vol_propose'] = 'Proposé à la saisie';
$lang['types_vol_propose_aide'] = 'Décoché, le type disparaît des nouveaux vols ; il reste visible sur les vols passés et dans les filtres.';
$lang['types_vol_systeme'] = 'type de GVV';
$lang['types_vol_systeme_aide'] = 'GVV donne un sens particulier à ce type (droits de saisie, statistiques, facturation) : il peut être renommé ou ne plus être proposé, mais pas supprimé.';
$lang['types_vol_ajouter'] = 'Ajouter un type';
$lang['types_vol_creation'] = 'Nouveau type de vol';
$lang['types_vol_modification'] = 'Modifier un type de vol';
$lang['types_vol_retour'] = 'Retour aux types de vol';
$lang['types_vol_enregistrer'] = 'Enregistrer';
$lang['types_vol_enregistre'] = 'Le type « %s » est enregistré.';
$lang['types_vol_supprimer_question'] = 'Supprimer le type « %s » ?';
$lang['types_vol_supprime'] = 'Le type « %s » est supprimé.';
$lang['types_vol_inconnu'] = 'Ce type de vol n\'existe pas.';
$lang['types_vol_refus_systeme'] = 'Le type « %s » ne peut pas être supprimé : GVV s\'en sert. Vous pouvez ne plus le proposer à la saisie.';
$lang['types_vol_refus_utilise'] = 'Le type « %s » ne peut pas être supprimé, il est utilisé : %s. Vous pouvez ne plus le proposer à la saisie.';
$lang['types_vol_dans_vols'] = '%d vol(s)';
$lang['types_vol_dans_grilles'] = 'grilles tarifaires, version(s) %s';
$lang['types_vol_erreur_nom'] = 'Le nom (64 caractères au plus) et l\'abrégé (10 au plus) sont obligatoires.';
$lang['types_vol_erreur_pris'] = 'Un autre type porte déjà ce nom.';
$lang['types_vol_erreur_standard'] = 'Ce type est celui d\'un vol ordinaire : il doit rester proposé à la saisie.';
$lang['types_vol_echec'] = 'La base de données a refusé l\'opération : rien n\'est enregistré. Réessayez.';
