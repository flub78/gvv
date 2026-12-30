<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

$lang['cat_fact_titre'] = 'Catégories de facturation';
$lang['cat_fact_carte_detail'] = 'Tarifs selon le membre';
$lang['cat_fact_aide'] = 'Une catégorie permet d\'appliquer un tarif particulier à certains membres. Elle ne change que lorsque vous la modifiez ici. Un membre sans catégorie paie le tarif ordinaire.';
$lang['cat_fact_categories'] = 'Catégories';
$lang['cat_fact_categorie'] = 'Catégorie';
$lang['cat_fact_membres'] = 'Membres';
$lang['cat_fact_membre'] = 'Membre';
$lang['cat_fact_nom'] = 'Nom';
$lang['cat_fact_aucune'] = 'Aucune';
$lang['cat_fact_proposee'] = 'Peut être affectée';
$lang['cat_fact_proposee_aide'] = 'Décochée, la catégorie ne peut plus être affectée ; les membres qui l\'ont la gardent.';
$lang['cat_fact_systeme'] = 'catégorie de GVV';
$lang['cat_fact_systeme_aide'] = 'Un module de facturation de GVV se sert de cette catégorie : elle peut être renommée, mais pas supprimée.';
$lang['cat_fact_ajouter'] = 'Ajouter une catégorie';
$lang['cat_fact_creation'] = 'Nouvelle catégorie de facturation';
$lang['cat_fact_modification'] = 'Modifier une catégorie de facturation';
$lang['cat_fact_retour'] = 'Retour aux catégories';
$lang['cat_fact_affecter'] = 'Affecter';
$lang['cat_fact_enregistrer'] = 'Enregistrer';
$lang['cat_fact_enregistree'] = 'La catégorie « %s » est enregistrée.';
$lang['cat_fact_supprimer_question'] = 'Supprimer la catégorie « %s » ?';
$lang['cat_fact_supprimee'] = 'La catégorie « %s » est supprimée.';
$lang['cat_fact_affectee'] = '%s a maintenant la catégorie « %s ».';
$lang['cat_fact_retiree'] = '%s n\'a plus de catégorie particulière.';
$lang['cat_fact_inconnue'] = 'Cette catégorie n\'existe pas.';
$lang['cat_fact_membre_inconnu'] = 'Choisissez un membre dans la liste.';
$lang['cat_fact_refus_systeme'] = 'La catégorie « %s » ne peut pas être supprimée : un module de facturation de GVV s\'en sert.';
$lang['cat_fact_refus_citee'] = 'La catégorie « %s » ne peut pas être supprimée : elle est utilisée par les grilles tarifaires (%s).';
$lang['cat_fact_refus_utilisee'] = 'La catégorie « %s » ne peut pas être supprimée : %d membre(s) la portent (%s).';
$lang['cat_fact_refus_inactive'] = 'La catégorie « %s » ne peut plus être affectée. Modifiez-la pour la proposer de nouveau.';
$lang['cat_fact_echec'] = 'La catégorie « %s » n\'a pas pu être supprimée. Réessayez.';
$lang['cat_fact_echec_enregistrer'] = 'La base de données a refusé l\'opération : rien n\'est enregistré. Réessayez.';
$lang['cat_fact_erreur_nom'] = 'Le nom est obligatoire, 64 caractères au plus.';
$lang['cat_fact_erreur_pris'] = 'Une autre catégorie porte déjà ce nom.';
