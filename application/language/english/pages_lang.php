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
