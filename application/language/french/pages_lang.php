<?php
/*
 * Pages statiques
 */
$lang['pages_brouillon_visible_admin'] = "Brouillon : cette page n'est visible que des administrateurs du club tant qu'elle n'est pas publiée.";
$lang['pages_vide'] = "Cette page n'a pas encore de contenu.";
$lang['pages_refus_titre'] = "Accès refusé";
$lang['pages_refus_texte'] = "La page « %s » est réservée à certains membres du club.";
$lang['pages_refus_roles'] = "Elle est accessible aux rôles :";
$lang['pages_refus_contact'] = "Si vous pensez devoir y accéder, adressez-vous à un administrateur du club.";
$lang['pages_retour_accueil'] = "Retour à l'accueil";
$lang['pages_se_connecter'] = "Se connecter à GVV";

// Administration
$lang['pages_admin_titre'] = "Pages statiques";
$lang['pages_admin_intro'] = "Pages d'information rédigées en markdown, lues dans GVV par les visiteurs ou les membres selon leur accès.";
$lang['pages_admin_nouvelle'] = "Nouvelle page";
$lang['pages_admin_introuvable'] = "Cette page n'existe pas ou a été supprimée.";
$lang['pages_admin_titre_requis'] = "Le titre est obligatoire.";
$lang['pages_admin_role_requis'] = "Choisissez au moins un rôle, ou un autre accès.";
$lang['pages_admin_erreur_base'] = "La page n'a pas pu être enregistrée :";
$lang['pages_admin_enregistree'] = "Page enregistrée.";
$lang['pages_admin_slug_change'] = "L'adresse « %s » étant déjà prise ou réservée, la page est à l'adresse « %s ».";
$lang['pages_admin_supprimee'] = "La page « %s » a été supprimée, avec ses images et ses rattachements.";
$lang['pages_admin_slug_aide_creation'] = "Laissez vide pour la déduire du titre.";
$lang['pages_admin_slug_aide'] = "Changer l'adresse casse les liens déjà diffusés vers cette page.";
$lang['pages_admin_roles_aide'] = "Rôles qui peuvent lire la page, dans n'importe quelle section. L'administrateur du club voit toutes les pages.";
$lang['pages_admin_ecrire'] = "Écrire";
$lang['pages_admin_apercu'] = "Aperçu";
$lang['pages_admin_apercu_attente'] = "Préparation de l'aperçu…";
$lang['pages_admin_apercu_erreur'] = "L'aperçu n'a pas pu être affiché. Le texte saisi n'est pas perdu.";
$lang['pages_admin_markdown_aide'] = "Markdown : # titre, **gras**, - liste, - [ ] case à cocher, | tableau |. Une image jointe se cite par son nom : ![légende](nom.png). Le HTML n'est pas interprété.";
$lang['pages_admin_enregistrer'] = "Enregistrer";
$lang['pages_admin_retour_liste'] = "Retour à la liste";
$lang['pages_admin_images'] = "Images jointes";
$lang['pages_admin_images_apres_creation'] = "Enregistrez d'abord la page pour pouvoir y joindre des images.";
$lang['pages_admin_images_aucune'] = "Aucune image jointe.";
$lang['pages_admin_images_aide'] = "PNG, JPEG, GIF ou WebP, %d Ko au plus. Une image du même nom doit d'abord être supprimée.";
$lang['pages_admin_image_nom'] = "Nom";
$lang['pages_admin_image_citer'] = "À citer dans le texte";
$lang['pages_admin_image_taille'] = "Taille";
$lang['pages_admin_image_copier'] = "Copier";
$lang['pages_admin_image_ajouter'] = "Joindre l'image";
$lang['pages_admin_image_confirmer'] = "Supprimer l'image %s ? Les citations de cette image dans le texte ne l'afficheront plus.";
$lang['pages_image_ajoutee'] = "Image « %s » jointe : citez-la dans le texte par son nom.";
$lang['pages_image_supprimee'] = "Image « %s » supprimée.";
$lang['pages_image_inconnue'] = "Cette image n'existe pas.";
$lang['pages_image_absente'] = "Aucun fichier reçu. Choisissez une image à joindre.%s";
$lang['pages_image_trop_grande'] = "Image refusée : elle dépasse %d Ko.";
$lang['pages_image_type'] = "Fichier refusé : seules les images PNG, JPEG, GIF et WebP sont acceptées.%s";
$lang['pages_image_existe'] = "Image refusée : une image nommée « %s » est déjà jointe. Supprimez-la d'abord pour la remplacer.";
$lang['pages_image_ecriture'] = "L'image n'a pas pu être enregistrée sur le serveur.%s";
$lang['pages_admin_menu'] = "Pages statiques";
$lang['pages_admin_carte_desc'] = "Pages d'information du club";

// Libellés des champs du formulaire
$lang['gvv_pages_field_titre'] = "Titre";
$lang['gvv_pages_field_etat'] = "État";
$lang['gvv_pages_field_acces'] = "Accès";
$lang['gvv_pages_field_slug'] = "Adresse de la page";
