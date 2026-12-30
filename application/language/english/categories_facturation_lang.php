<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

$lang['cat_fact_titre'] = 'Billing categories';
$lang['cat_fact_carte_detail'] = 'Prices by member';
$lang['cat_fact_aide'] = 'A category lets you apply a specific price to some members. It only changes when you edit it here. A member without a category pays the ordinary price.';
$lang['cat_fact_categories'] = 'Categories';
$lang['cat_fact_categorie'] = 'Category';
$lang['cat_fact_membres'] = 'Members';
$lang['cat_fact_membre'] = 'Member';
$lang['cat_fact_nom'] = 'Name';
$lang['cat_fact_aucune'] = 'None';
$lang['cat_fact_proposee'] = 'Can be assigned';
$lang['cat_fact_proposee_aide'] = 'When unticked, the category can no longer be assigned; members who have it keep it.';
$lang['cat_fact_systeme'] = 'GVV category';
$lang['cat_fact_systeme_aide'] = 'A GVV billing module uses this category: it can be renamed, but not deleted.';
$lang['cat_fact_ajouter'] = 'Add a category';
$lang['cat_fact_creation'] = 'New billing category';
$lang['cat_fact_modification'] = 'Edit a billing category';
$lang['cat_fact_retour'] = 'Back to categories';
$lang['cat_fact_affecter'] = 'Assign';
$lang['cat_fact_enregistrer'] = 'Save';
$lang['cat_fact_enregistree'] = 'The category "%s" has been saved.';
$lang['cat_fact_supprimer_question'] = 'Delete the category "%s"?';
$lang['cat_fact_supprimee'] = 'The category "%s" has been deleted.';
$lang['cat_fact_affectee'] = '%s now has the category "%s".';
$lang['cat_fact_retiree'] = '%s no longer has a specific category.';
$lang['cat_fact_inconnue'] = 'This category does not exist.';
$lang['cat_fact_membre_inconnu'] = 'Choose a member from the list.';
$lang['cat_fact_refus_systeme'] = 'The category "%s" cannot be deleted: a GVV billing module uses it.';
$lang['cat_fact_refus_citee'] = 'The category "%s" cannot be deleted: it is used by the price grids (%s).';
$lang['cat_fact_refus_utilisee'] = 'The category "%s" cannot be deleted: %d member(s) have it (%s).';
$lang['cat_fact_refus_inactive'] = 'The category "%s" can no longer be assigned. Edit it to offer it again.';
$lang['cat_fact_echec'] = 'The category "%s" could not be deleted. Try again.';
$lang['cat_fact_echec_enregistrer'] = 'The database refused the operation: nothing has been saved. Try again.';
$lang['cat_fact_erreur_nom'] = 'The name is required, at most 64 characters.';
$lang['cat_fact_erreur_pris'] = 'Another category already has this name.';
