<?php
/*
 * Static pages
 */
$lang['pages_brouillon_visible_admin'] = "Draft: this page is only visible to club administrators until it is published.";
$lang['pages_vide'] = "This page has no content yet.";
$lang['pages_refus_titre'] = "Access denied";
$lang['pages_refus_texte'] = "The page \"%s\" is restricted to some club members.";
$lang['pages_refus_roles'] = "It is available to the roles:";
$lang['pages_refus_contact'] = "If you think you should have access, please contact a club administrator.";
$lang['pages_retour_accueil'] = "Back to home";
$lang['pages_se_connecter'] = "Log in to GVV";

// Administration
$lang['pages_admin_titre'] = "Static pages";
$lang['pages_admin_intro'] = "Information pages written in markdown, read in GVV by visitors or members depending on their access.";
$lang['pages_admin_nouvelle'] = "New page";
$lang['pages_admin_introuvable'] = "This page does not exist or has been deleted.";
$lang['pages_admin_titre_requis'] = "The title is required.";
$lang['pages_admin_role_requis'] = "Choose at least one role, or another access.";
$lang['pages_admin_erreur_base'] = "The page could not be saved:";
$lang['pages_admin_enregistree'] = "Page saved.";
$lang['pages_admin_slug_change'] = "The address \"%s\" being already taken or reserved, the page is at \"%s\".";
$lang['pages_admin_supprimee'] = "The page \"%s\" has been deleted, with its images and placements.";
$lang['pages_admin_slug_aide_creation'] = "Leave empty to derive it from the title.";
$lang['pages_admin_slug_aide'] = "Changing the address breaks links already shared to this page.";
$lang['pages_admin_roles_aide'] = "Roles that can read the page, in any section. The club administrator sees all pages.";
$lang['pages_admin_ecrire'] = "Write";
$lang['pages_admin_apercu'] = "Preview";
$lang['pages_admin_apercu_attente'] = "Preparing the preview…";
$lang['pages_admin_apercu_erreur'] = "The preview could not be displayed. The text you typed is not lost.";
$lang['pages_admin_markdown_aide'] = "Markdown: # heading, **bold**, - list, - [ ] checkbox, | table |. An attached image is cited by its name: ![caption](name.png). HTML is not interpreted.";
$lang['pages_admin_enregistrer'] = "Save";
$lang['pages_admin_retour_liste'] = "Back to the list";
$lang['pages_admin_images'] = "Attached images";
$lang['pages_admin_images_apres_creation'] = "Save the page first to attach images to it.";
$lang['pages_admin_images_aucune'] = "No attached image.";
$lang['pages_admin_images_aide'] = "PNG, JPEG, GIF or WebP, %d KB at most. An image with the same name must be deleted first.";
$lang['pages_admin_image_nom'] = "Name";
$lang['pages_admin_image_citer'] = "To cite in the text";
$lang['pages_admin_image_taille'] = "Size";
$lang['pages_admin_image_copier'] = "Copy";
$lang['pages_admin_image_ajouter'] = "Attach the image";
$lang['pages_admin_image_confirmer'] = "Delete the image %s? Citations of this image in the text will no longer display it.";
$lang['pages_image_ajoutee'] = "Image \"%s\" attached: cite it in the text by its name.";
$lang['pages_image_supprimee'] = "Image \"%s\" deleted.";
$lang['pages_image_inconnue'] = "This image does not exist.";
$lang['pages_image_absente'] = "No file received. Choose an image to attach.%s";
$lang['pages_image_trop_grande'] = "Image refused: it exceeds %d KB.";
$lang['pages_image_type'] = "File refused: only PNG, JPEG, GIF and WebP images are accepted.%s";
$lang['pages_image_existe'] = "Image refused: an image named \"%s\" is already attached. Delete it first to replace it.";
$lang['pages_image_ecriture'] = "The image could not be stored on the server.%s";
$lang['pages_admin_menu'] = "Static pages";
$lang['pages_admin_carte_desc'] = "Club information pages";

// Libellés des champs du formulaire
$lang['gvv_pages_field_titre'] = "Title";
$lang['gvv_pages_field_etat'] = "Status";
$lang['gvv_pages_field_acces'] = "Access";
$lang['gvv_pages_field_slug'] = "Page address";

// Placements (menu entries and dashboard cards)
$lang['pages_emplacements'] = "Placements";
$lang['pages_emplacements_apres_creation'] = "Save the page first to place it in a menu or on a dashboard.";
$lang['pages_emplacements_aucun'] = "This page is not placed anywhere: it can be reached by its address and by the menu search.";
$lang['pages_emplacement_ou'] = "Placement";
$lang['pages_emplacement_libelle'] = "Label";
$lang['pages_emplacement_ordre'] = "Order";
$lang['pages_emplacement_dans_menu'] = "menu %s";
$lang['pages_emplacement_sur_tableau'] = "dashboard %s";
$lang['pages_emplacement_rubrique_de'] = ", section \"%s\"";
$lang['pages_emplacement_reserve'] = "restricted menu";
$lang['pages_emplacement_menu_reserve'] = "This menu is only shown %s. Other members will not see the page in this menu, even if its access allows them to.";
$lang['pages_menu_visible_gestion'] = "to board members";
$lang['pages_menu_visible_vols_decouverte'] = "to members who manage discovery flights";
$lang['pages_menu_visible_planeurs'] = "in sections that manage gliders";
$lang['pages_menu_visible_avions'] = "in sections that manage airplanes";
$lang['pages_menu_visible_compta'] = "to the board, the executive committee, treasurers and club administrators";
$lang['pages_menu_visible_ecritures'] = "to treasurers";
$lang['pages_menu_visible_dev'] = "to club administrators";
$lang['pages_emplacement_confirmer'] = "Remove the page from this placement? The page itself is not deleted.";
$lang['pages_emplacement_ajouter'] = "Add a placement";
$lang['pages_emplacement_modifier'] = "Edit the placement";
$lang['pages_emplacement_enregistrer'] = "Save the placement";
$lang['pages_emplacement_annuler'] = "Cancel";
$lang['pages_emplacement_type_menu'] = "Menu entry";
$lang['pages_emplacement_type_tableau'] = "Dashboard card";
$lang['pages_emplacement_menu'] = "Menu";
$lang['pages_emplacement_tableau'] = "Dashboard";
$lang['pages_emplacement_rubrique'] = "Section";
$lang['pages_emplacement_rubrique_aide'] = "Dashboard sub-title under which the card goes, written as displayed. Empty or unknown: the card goes into a separate section.";
$lang['pages_emplacement_icone'] = "Icon";
$lang['pages_emplacement_icone_aide'] = "Font Awesome icon, e.g. fa-book.";
$lang['pages_emplacement_couleur'] = "Icon color";
$lang['pages_emplacement_couleur_defaut'] = "Default (blue)";
$lang['pages_couleur_primary'] = "Blue";
$lang['pages_couleur_secondary'] = "Grey";
$lang['pages_couleur_success'] = "Green";
$lang['pages_couleur_danger'] = "Red";
$lang['pages_couleur_warning'] = "Yellow";
$lang['pages_couleur_info'] = "Cyan";
$lang['pages_couleur_dark'] = "Black";
$lang['pages_emplacement_ajoute'] = "Page placed: %s.";
$lang['pages_emplacement_modifie'] = "Placement saved: %s.";
$lang['pages_emplacement_supprime'] = "Page removed: %s.";
$lang['pages_emplacement_inconnu'] = "This placement does not exist.";
$lang['pages_emplacement_brouillon'] = "The page is still a draft: it will only appear once published.";
$lang['pages_emplacement_menu_requis'] = "Choose a menu.";
$lang['pages_emplacement_tableau_requis'] = "Choose a dashboard.";
$lang['pages_emplacement_libelle_requis'] = "The label is required.";
$lang['pages_emplacement_icone_invalide'] = "Icon rejected: enter a Font Awesome class such as fa-book.";
$lang['pages_emplacement_couleur_invalide'] = "Unknown color.";
$lang['pages_recherche_chemin'] = "Pages";

// Copy and exports of a page
$lang['pages_actions'] = "Copy or download the page";
$lang['pages_copier'] = "Copy";
$lang['pages_copier_aide'] = "Copy the page text (markdown) to the clipboard";
$lang['pages_markdown_aide'] = "Download the page text (markdown), without images";
$lang['pages_pdf_aide'] = "Download the page as PDF, images included";
$lang['pages_archive'] = "Archive";
$lang['pages_archive_aide'] = "Download a zip archive of the page: text, images and description, to import into another club";
$lang['pages_copie_ok'] = "Page text copied to the clipboard.";
$lang['pages_copie_echec'] = "Copy failed: your browser refused it. Download the .md file instead.";
$lang['pages_archive_erreur'] = "The page archive could not be created on the server.";


// Archive import
$lang['pages_import'] = "Import a page";
$lang['pages_import_envoyer'] = "Import the archive";
$lang['pages_import_aide'] = "Zip archive downloaded from a page (\"Archive\" button), from this club or another, %s at most. The page is created as a draft, reserved to club administrators, placed nowhere.";
$lang['pages_import_absente'] = "No archive received. Choose the zip file to import.";
$lang['pages_import_trop_grande'] = "Archive rejected: it exceeds the size allowed by the server (%s).";
$lang['pages_import_refusee'] = "Archive rejected, no page created: %s";
$lang['pages_import_ok'] = "Page \"%s\" imported as a draft, reserved to club administrators. Check it, then choose its access and placement.";
$lang['pages_import_illisible'] = "this file is not a readable zip archive.%s";
$lang['pages_import_trop_entrees'] = "it contains more than %d files.";
$lang['pages_import_entree'] = "it contains \"%s\", which is not a flat file with a simple name.";
$lang['pages_import_plusieurs_md'] = "it contains several .md files.%s";
$lang['pages_import_md_trop_grand'] = "its text exceeds 1 MB.%s";
$lang['pages_import_image_trop_grande'] = "image \"%s\" exceeds the size allowed for an image.";
$lang['pages_import_trop_volumineuse'] = "its uncompressed content exceeds %s MB.";
$lang['pages_import_pas_image'] = "\"%s\" is not a PNG, JPEG, GIF or WebP image whose extension matches its content.";
$lang['pages_import_format'] = "this is not a GVV page archive (page.json description missing or unknown).%s";
$lang['pages_import_version'] = "it comes from a newer version of GVV.%s";
$lang['pages_import_sans_md'] = "it contains no text (.md file).%s";
$lang['pages_import_encodage'] = "its text is not UTF-8.%s";
$lang['pages_import_sans_titre'] = "its description gives no title.%s";
$lang['pages_import_ecriture'] = "the page could not be saved on the server.%s";
