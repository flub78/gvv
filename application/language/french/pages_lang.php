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

// Rattachements (entrées de menu et cartes de tableau de bord)
$lang['pages_emplacements'] = "Rattachements";
$lang['pages_emplacements_apres_creation'] = "Enregistrez d'abord la page pour pouvoir la placer dans un menu ou sur un tableau de bord.";
$lang['pages_emplacements_aucun'] = "Cette page n'est placée nulle part : on la trouve par son adresse et par la recherche du menu.";
$lang['pages_emplacement_ou'] = "Emplacement";
$lang['pages_emplacement_libelle'] = "Libellé";
$lang['pages_emplacement_ordre'] = "Ordre";
$lang['pages_emplacement_dans_menu'] = "menu %s";
$lang['pages_emplacement_sur_tableau'] = "tableau de bord %s";
$lang['pages_emplacement_rubrique_de'] = ", rubrique « %s »";
$lang['pages_emplacement_reserve'] = "menu réservé";
$lang['pages_emplacement_menu_reserve'] = "Ce menu n'est affiché %s. Les autres membres ne verront pas la page dans ce menu, même si son accès le leur permet.";
$lang['pages_menu_visible_gestion'] = "qu'aux membres du conseil d'administration";
$lang['pages_menu_visible_vols_decouverte'] = "qu'aux membres qui gèrent les vols de découverte";
$lang['pages_menu_visible_planeurs'] = "que dans les sections qui gèrent des planeurs";
$lang['pages_menu_visible_avions'] = "que dans les sections qui gèrent des avions";
$lang['pages_menu_visible_compta'] = "qu'au conseil d'administration, au bureau, aux trésoriers et aux administrateurs du club";
$lang['pages_menu_visible_ecritures'] = "qu'aux trésoriers";
$lang['pages_menu_visible_dev'] = "qu'aux administrateurs du club";
$lang['pages_emplacement_confirmer'] = "Retirer la page de cet emplacement ? La page elle-même n'est pas supprimée.";
$lang['pages_emplacement_ajouter'] = "Ajouter un emplacement";
$lang['pages_emplacement_modifier'] = "Modifier l'emplacement";
$lang['pages_emplacement_enregistrer'] = "Enregistrer l'emplacement";
$lang['pages_emplacement_annuler'] = "Annuler";
$lang['pages_emplacement_type_menu'] = "Entrée de menu";
$lang['pages_emplacement_type_tableau'] = "Carte de tableau de bord";
$lang['pages_emplacement_menu'] = "Menu";
$lang['pages_emplacement_tableau'] = "Tableau de bord";
$lang['pages_emplacement_rubrique'] = "Rubrique";
$lang['pages_emplacement_rubrique_aide'] = "Sous-titre du tableau de bord où ranger la carte, écrit comme il s'affiche. Vide ou inconnu : la carte va dans une rubrique à part.";
$lang['pages_emplacement_icone'] = "Icône";
$lang['pages_emplacement_icone_aide'] = "Icône Font Awesome, ex. fa-book.";
$lang['pages_emplacement_couleur'] = "Couleur de l'icône";
$lang['pages_emplacement_couleur_defaut'] = "Par défaut (bleu)";
$lang['pages_couleur_primary'] = "Bleu";
$lang['pages_couleur_secondary'] = "Gris";
$lang['pages_couleur_success'] = "Vert";
$lang['pages_couleur_danger'] = "Rouge";
$lang['pages_couleur_warning'] = "Jaune";
$lang['pages_couleur_info'] = "Cyan";
$lang['pages_couleur_dark'] = "Noir";
$lang['pages_emplacement_ajoute'] = "Page placée : %s.";
$lang['pages_emplacement_modifie'] = "Emplacement enregistré : %s.";
$lang['pages_emplacement_supprime'] = "Page retirée : %s.";
$lang['pages_emplacement_inconnu'] = "Cet emplacement n'existe pas.";
$lang['pages_emplacement_brouillon'] = "La page est encore un brouillon : elle n'apparaîtra qu'une fois publiée.";
$lang['pages_emplacement_menu_requis'] = "Choisissez un menu.";
$lang['pages_emplacement_tableau_requis'] = "Choisissez un tableau de bord.";
$lang['pages_emplacement_libelle_requis'] = "Le libellé est obligatoire.";
$lang['pages_emplacement_icone_invalide'] = "Icône refusée : indiquez une classe Font Awesome comme fa-book.";
$lang['pages_emplacement_couleur_invalide'] = "Couleur inconnue.";
$lang['pages_recherche_chemin'] = "Pages";

// Copie et exports d'une page
$lang['pages_actions'] = "Copier ou télécharger la page";
$lang['pages_copier'] = "Copier";
$lang['pages_copier_aide'] = "Copier le texte de la page (markdown) dans le presse-papier";
$lang['pages_markdown_aide'] = "Télécharger le texte de la page (markdown), sans les images";
$lang['pages_pdf_aide'] = "Télécharger la page en PDF, images comprises";
$lang['pages_archive'] = "Archive";
$lang['pages_archive_aide'] = "Télécharger une archive zip de la page : texte, images et description, à importer dans un autre club";
$lang['pages_copie_ok'] = "Texte de la page copié dans le presse-papier.";
$lang['pages_copie_echec'] = "La copie a échoué : votre navigateur l'a refusée. Téléchargez plutôt le fichier .md.";
$lang['pages_archive_erreur'] = "L'archive de la page n'a pas pu être créée sur le serveur.";


// Import d'une archive
$lang['pages_import'] = "Importer une page";
$lang['pages_import_envoyer'] = "Importer l'archive";
$lang['pages_import_aide'] = "Archive zip téléchargée depuis une page (bouton « Archive »), de ce club ou d'un autre, %s au plus. La page est créée en brouillon, réservée aux administrateurs du club, placée nulle part.";
$lang['pages_import_absente'] = "Aucune archive reçue. Choisissez le fichier zip à importer.";
$lang['pages_import_trop_grande'] = "Archive refusée : elle dépasse la taille autorisée par le serveur (%s).";
$lang['pages_import_refusee'] = "Archive refusée, aucune page créée : %s";
$lang['pages_import_ok'] = "Page « %s » importée en brouillon, réservée aux administrateurs du club. Vérifiez-la, puis choisissez son accès et sa place.";
$lang['pages_import_illisible'] = "ce fichier n'est pas une archive zip lisible.%s";
$lang['pages_import_trop_entrees'] = "elle contient plus de %d fichiers.";
$lang['pages_import_entree'] = "elle contient « %s », qui n'est pas un fichier à plat au nom simple.";
$lang['pages_import_plusieurs_md'] = "elle contient plusieurs fichiers .md.%s";
$lang['pages_import_md_trop_grand'] = "son texte dépasse 1 Mo.%s";
$lang['pages_import_image_trop_grande'] = "l'image « %s » dépasse la taille autorisée pour une image.";
$lang['pages_import_trop_volumineuse'] = "son contenu décompressé dépasse %s Mo.";
$lang['pages_import_pas_image'] = "« %s » n'est pas une image PNG, JPEG, GIF ou WebP dont l'extension correspond au contenu.";
$lang['pages_import_format'] = "ce n'est pas une archive de page GVV (description page.json absente ou inconnue).%s";
$lang['pages_import_version'] = "elle vient d'une version plus récente de GVV.%s";
$lang['pages_import_sans_md'] = "elle ne contient pas de texte (fichier .md).%s";
$lang['pages_import_encodage'] = "son texte n'est pas en UTF-8.%s";
$lang['pages_import_sans_titre'] = "sa description ne donne pas de titre.%s";
$lang['pages_import_ecriture'] = "la page n'a pas pu être enregistrée sur le serveur.%s";
