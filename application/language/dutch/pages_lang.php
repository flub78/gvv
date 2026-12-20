<?php
/*
 * Statische pagina's
 */
$lang['pages_brouillon_visible_admin'] = "Concept: deze pagina is alleen zichtbaar voor clubbeheerders zolang ze niet gepubliceerd is.";
$lang['pages_vide'] = "Deze pagina heeft nog geen inhoud.";
$lang['pages_refus_titre'] = "Toegang geweigerd";
$lang['pages_refus_texte'] = "De pagina \"%s\" is voorbehouden aan bepaalde clubleden.";
$lang['pages_refus_roles'] = "Ze is toegankelijk voor de rollen:";
$lang['pages_refus_contact'] = "Denkt u dat u toegang zou moeten hebben, neem dan contact op met een clubbeheerder.";
$lang['pages_retour_accueil'] = "Terug naar de startpagina";
$lang['pages_se_connecter'] = "Aanmelden bij GVV";

// Administration
$lang['pages_admin_titre'] = "Statische pagina's";
$lang['pages_admin_intro'] = "Informatiepagina's in markdown, in GVV te lezen door bezoekers of leden volgens hun toegang.";
$lang['pages_admin_nouvelle'] = "Nieuwe pagina";
$lang['pages_admin_introuvable'] = "Deze pagina bestaat niet of is verwijderd.";
$lang['pages_admin_titre_requis'] = "De titel is verplicht.";
$lang['pages_admin_role_requis'] = "Kies minstens één rol, of een andere toegang.";
$lang['pages_admin_erreur_base'] = "De pagina kon niet worden opgeslagen:";
$lang['pages_admin_enregistree'] = "Pagina opgeslagen.";
$lang['pages_admin_slug_change'] = "Het adres \"%s\" is al bezet of voorbehouden; de pagina staat op \"%s\".";
$lang['pages_admin_supprimee'] = "De pagina \"%s\" is verwijderd, met haar afbeeldingen en plaatsingen.";
$lang['pages_admin_slug_aide_creation'] = "Leeg laten om het van de titel af te leiden.";
$lang['pages_admin_slug_aide'] = "Het adres wijzigen breekt de reeds verspreide links naar deze pagina.";
$lang['pages_admin_roles_aide'] = "Rollen die de pagina mogen lezen, in eender welke sectie. De clubbeheerder ziet alle pagina's.";
$lang['pages_admin_ecrire'] = "Schrijven";
$lang['pages_admin_apercu'] = "Voorbeeld";
$lang['pages_admin_apercu_attente'] = "Voorbeeld wordt voorbereid…";
$lang['pages_admin_apercu_erreur'] = "Het voorbeeld kon niet worden getoond. De ingevoerde tekst is niet verloren.";
$lang['pages_admin_markdown_aide'] = "Markdown: # titel, **vet**, - lijst, - [ ] vinkje, | tabel |. Een bijgevoegde afbeelding wordt met haar naam aangehaald: ![bijschrift](naam.png). HTML wordt niet geïnterpreteerd.";
$lang['pages_admin_enregistrer'] = "Opslaan";
$lang['pages_admin_retour_liste'] = "Terug naar de lijst";
$lang['pages_admin_images'] = "Bijgevoegde afbeeldingen";
$lang['pages_admin_images_apres_creation'] = "Sla de pagina eerst op om er afbeeldingen aan toe te voegen.";
$lang['pages_admin_images_aucune'] = "Geen bijgevoegde afbeelding.";
$lang['pages_admin_images_aide'] = "PNG, JPEG, GIF of WebP, hoogstens %d KB. Een afbeelding met dezelfde naam moet eerst verwijderd worden.";
$lang['pages_admin_image_nom'] = "Naam";
$lang['pages_admin_image_citer'] = "Aan te halen in de tekst";
$lang['pages_admin_image_taille'] = "Grootte";
$lang['pages_admin_image_copier'] = "Kopiëren";
$lang['pages_admin_image_ajouter'] = "Afbeelding toevoegen";
$lang['pages_admin_image_confirmer'] = "Afbeelding %s verwijderen? Verwijzingen ernaar in de tekst tonen haar niet meer.";
$lang['pages_image_ajoutee'] = "Afbeelding \"%s\" toegevoegd: haal ze in de tekst aan met haar naam.";
$lang['pages_image_supprimee'] = "Afbeelding \"%s\" verwijderd.";
$lang['pages_image_inconnue'] = "Deze afbeelding bestaat niet.";
$lang['pages_image_absente'] = "Geen bestand ontvangen. Kies een afbeelding.%s";
$lang['pages_image_trop_grande'] = "Afbeelding geweigerd: ze is groter dan %d KB.";
$lang['pages_image_type'] = "Bestand geweigerd: alleen PNG-, JPEG-, GIF- en WebP-afbeeldingen zijn toegestaan.%s";
$lang['pages_image_existe'] = "Afbeelding geweigerd: er is al een afbeelding \"%s\". Verwijder ze eerst om ze te vervangen.";
$lang['pages_image_ecriture'] = "De afbeelding kon niet op de server worden opgeslagen.%s";
$lang['pages_admin_menu'] = "Statische pagina's";
$lang['pages_admin_carte_desc'] = "Informatiepagina's van de club";

// Libellés des champs du formulaire
$lang['gvv_pages_field_titre'] = "Titel";
$lang['gvv_pages_field_etat'] = "Status";
$lang['gvv_pages_field_acces'] = "Toegang";
$lang['gvv_pages_field_slug'] = "Adres van de pagina";

// Plaatsingen (menu-items en dashboardkaarten)
$lang['pages_emplacements'] = "Plaatsingen";
$lang['pages_emplacements_apres_creation'] = "Sla de pagina eerst op om ze in een menu of op een dashboard te plaatsen.";
$lang['pages_emplacements_aucun'] = "Deze pagina is nergens geplaatst: ze is bereikbaar via haar adres en via de menuzoekfunctie.";
$lang['pages_emplacement_ou'] = "Plaatsing";
$lang['pages_emplacement_libelle'] = "Label";
$lang['pages_emplacement_ordre'] = "Volgorde";
$lang['pages_emplacement_dans_menu'] = "menu %s";
$lang['pages_emplacement_sur_tableau'] = "dashboard %s";
$lang['pages_emplacement_rubrique_de'] = ", rubriek \"%s\"";
$lang['pages_emplacement_reserve'] = "beperkt menu";
$lang['pages_emplacement_menu_reserve'] = "Dit menu wordt alleen getoond %s. Andere leden zien de pagina niet in dit menu, ook als de toegang het hun toestaat.";
$lang['pages_menu_visible_gestion'] = "aan bestuursleden";
$lang['pages_menu_visible_vols_decouverte'] = "aan leden die de initiatievluchten beheren";
$lang['pages_menu_visible_planeurs'] = "in afdelingen die zweefvliegtuigen beheren";
$lang['pages_menu_visible_avions'] = "in afdelingen die vliegtuigen beheren";
$lang['pages_menu_visible_compta'] = "aan het bestuur, het dagelijks bestuur, penningmeesters en clubbeheerders";
$lang['pages_menu_visible_ecritures'] = "aan penningmeesters";
$lang['pages_menu_visible_dev'] = "aan clubbeheerders";
$lang['pages_emplacement_confirmer'] = "De pagina van deze plaatsing verwijderen? De pagina zelf wordt niet verwijderd.";
$lang['pages_emplacement_ajouter'] = "Plaatsing toevoegen";
$lang['pages_emplacement_modifier'] = "Plaatsing wijzigen";
$lang['pages_emplacement_enregistrer'] = "Plaatsing opslaan";
$lang['pages_emplacement_annuler'] = "Annuleren";
$lang['pages_emplacement_type_menu'] = "Menu-item";
$lang['pages_emplacement_type_tableau'] = "Dashboardkaart";
$lang['pages_emplacement_menu'] = "Menu";
$lang['pages_emplacement_tableau'] = "Dashboard";
$lang['pages_emplacement_rubrique'] = "Rubriek";
$lang['pages_emplacement_rubrique_aide'] = "Subtitel van het dashboard waaronder de kaart komt, geschreven zoals getoond. Leeg of onbekend: de kaart komt in een aparte rubriek.";
$lang['pages_emplacement_icone'] = "Icoon";
$lang['pages_emplacement_icone_aide'] = "Font Awesome-icoon, bv. fa-book.";
$lang['pages_emplacement_couleur'] = "Kleur van het icoon";
$lang['pages_emplacement_couleur_defaut'] = "Standaard (blauw)";
$lang['pages_couleur_primary'] = "Blauw";
$lang['pages_couleur_secondary'] = "Grijs";
$lang['pages_couleur_success'] = "Groen";
$lang['pages_couleur_danger'] = "Rood";
$lang['pages_couleur_warning'] = "Geel";
$lang['pages_couleur_info'] = "Cyaan";
$lang['pages_couleur_dark'] = "Zwart";
$lang['pages_emplacement_ajoute'] = "Pagina geplaatst: %s.";
$lang['pages_emplacement_modifie'] = "Plaatsing opgeslagen: %s.";
$lang['pages_emplacement_supprime'] = "Pagina verwijderd uit: %s.";
$lang['pages_emplacement_inconnu'] = "Deze plaatsing bestaat niet.";
$lang['pages_emplacement_brouillon'] = "De pagina is nog een concept: ze verschijnt pas na publicatie.";
$lang['pages_emplacement_menu_requis'] = "Kies een menu.";
$lang['pages_emplacement_tableau_requis'] = "Kies een dashboard.";
$lang['pages_emplacement_libelle_requis'] = "Het label is verplicht.";
$lang['pages_emplacement_icone_invalide'] = "Icoon geweigerd: geef een Font Awesome-klasse zoals fa-book.";
$lang['pages_emplacement_couleur_invalide'] = "Onbekende kleur.";
$lang['pages_recherche_chemin'] = "Pagina's";

// Kopiëren en exporteren van een pagina
$lang['pages_actions'] = "De pagina kopiëren of downloaden";
$lang['pages_copier'] = "Kopiëren";
$lang['pages_copier_aide'] = "De tekst van de pagina (markdown) naar het klembord kopiëren";
$lang['pages_markdown_aide'] = "De tekst van de pagina (markdown) downloaden, zonder afbeeldingen";
$lang['pages_pdf_aide'] = "De pagina als PDF downloaden, met afbeeldingen";
$lang['pages_archive'] = "Archief";
$lang['pages_archive_aide'] = "Een zip-archief van de pagina downloaden: tekst, afbeeldingen en beschrijving, om in een andere club te importeren";
$lang['pages_copie_ok'] = "Tekst van de pagina naar het klembord gekopieerd.";
$lang['pages_copie_echec'] = "Kopiëren mislukt: uw browser weigerde het. Download in plaats daarvan het .md-bestand.";
$lang['pages_archive_erreur'] = "Het archief van de pagina kon niet op de server worden aangemaakt.";


// Import van een archief
$lang['pages_import'] = "Een pagina importeren";
$lang['pages_import_envoyer'] = "Het archief importeren";
$lang['pages_import_aide'] = "Zip-archief gedownload van een pagina (knop \"Archief\"), van deze club of een andere, hoogstens %s. De pagina wordt aangemaakt als concept, voorbehouden aan de clubbeheerders, nergens geplaatst.";
$lang['pages_import_absente'] = "Geen archief ontvangen. Kies het zip-bestand om te importeren.";
$lang['pages_import_trop_grande'] = "Archief geweigerd: het overschrijdt de door de server toegestane grootte (%s).";
$lang['pages_import_refusee'] = "Archief geweigerd, geen pagina aangemaakt: %s";
$lang['pages_import_ok'] = "Pagina \"%s\" geïmporteerd als concept, voorbehouden aan de clubbeheerders. Controleer ze en kies daarna haar toegang en plaats.";
$lang['pages_import_illisible'] = "dit bestand is geen leesbaar zip-archief.%s";
$lang['pages_import_trop_entrees'] = "het bevat meer dan %d bestanden.";
$lang['pages_import_entree'] = "het bevat \"%s\", dat geen plat bestand met een eenvoudige naam is.";
$lang['pages_import_plusieurs_md'] = "het bevat meerdere .md-bestanden.%s";
$lang['pages_import_md_trop_grand'] = "de tekst is groter dan 1 MB.%s";
$lang['pages_import_image_trop_grande'] = "afbeelding \"%s\" overschrijdt de toegestane grootte voor een afbeelding.";
$lang['pages_import_trop_volumineuse'] = "de uitgepakte inhoud is groter dan %s MB.";
$lang['pages_import_pas_image'] = "\"%s\" is geen PNG-, JPEG-, GIF- of WebP-afbeelding waarvan de extensie overeenkomt met de inhoud.";
$lang['pages_import_format'] = "dit is geen GVV-paginaarchief (beschrijving page.json ontbreekt of is onbekend).%s";
$lang['pages_import_version'] = "het komt van een recentere versie van GVV.%s";
$lang['pages_import_sans_md'] = "het bevat geen tekst (.md-bestand).%s";
$lang['pages_import_encodage'] = "de tekst is niet in UTF-8.%s";
$lang['pages_import_sans_titre'] = "de beschrijving geeft geen titel.%s";
$lang['pages_import_ecriture'] = "de pagina kon niet op de server worden opgeslagen.%s";
