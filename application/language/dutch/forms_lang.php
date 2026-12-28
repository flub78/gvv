<?php
/**
 * Language file for forms module (Dutch)
 */

// General
$lang['forms_title_forms']                = 'Formulieren';
$lang['forms_subtitle_admin']             = 'Beheer van de formulierenmodule.';
$lang['forms_list_forms_title']           = 'Lijst van formulieren';

// Status
$lang['forms_status_draft']               = 'Concept';
$lang['forms_status_published']           = 'Gepubliceerd';
$lang['forms_status_archived']            = 'Gearchiveerd';

// Labels - common
$lang['forms_label_code']                 = 'Code';
$lang['forms_label_title']                = 'Titel';
$lang['forms_label_description']          = 'Beschrijving';
$lang['forms_label_section']              = 'Sectie';
$lang['forms_label_status']               = 'Status';
$lang['forms_label_public_link']          = 'Publieke link';
$lang['forms_label_actions']              = 'Acties';
$lang['forms_label_global']               = 'Globaal';
$lang['forms_label_id']                   = 'ID';
$lang['forms_label_uuid']                 = 'UUID';
$lang['forms_label_date']                 = 'Datum';
$lang['forms_label_last_modified']        = 'Laatst gewijzigd';
$lang['forms_label_type']                 = 'Type';
$lang['forms_label_value']                = 'Waarde';
$lang['forms_label_field']                = 'Veld';
$lang['forms_label_order']                = 'Volgorde';
$lang['forms_label_label']                = 'Label';
$lang['forms_label_technical_name']       = 'Technische naam';
$lang['forms_label_required']             = 'Verplicht';
$lang['forms_label_page_number']          = 'Paginanummer';
$lang['forms_label_format']               = 'Bronformaat';
$lang['forms_label_content']              = 'Inhoud';
$lang['forms_label_preview']              = 'Voorbeeld';
$lang['forms_label_submitted_by']         = 'Ingediend door';
$lang['forms_label_anonymous']            = 'Anoniem';
$lang['forms_label_reference']            = 'Referentie';
$lang['forms_label_files_attached']       = 'Bijgevoegde bestanden';
$lang['forms_label_css_scope']            = 'CSS-scope';
$lang['forms_label_display_order']        = 'Weergavevolgorde';
$lang['forms_label_options']              = 'Opties';
$lang['forms_label_name_optional']        = 'Naam (optioneel)';
$lang['forms_label_email_optional']       = 'E-mail (optioneel)';
$lang['forms_label_page']                 = 'Pagina';
$lang['forms_label_number']               = '#';
$lang['forms_label_identifier']           = 'Identificatie';
$lang['forms_checkbox_identifier']        = 'Antwoordidentificatie';
$lang['forms_help_identifier']            = 'Aangevinkte velden worden samengevoegd (gescheiden door een spatie) als identificatie in de lijst van antwoorden.';
$lang['forms_help_fields_readonly']       = 'Alleen-lezen lijst, automatisch gedetecteerd vanuit de pagina-HTML. Om een veld te wijzigen (naam, type, verplicht), bewerk de pagina-HTML.';

// Buttons
$lang['forms_button_new_form']            = 'Nieuw formulier';
$lang['forms_button_edit']                = 'Bewerken';
$lang['forms_button_save']                = 'Opslaan';
$lang['forms_button_create']              = 'Aanmaken';
$lang['forms_button_cancel']              = 'Annuleren';
$lang['forms_button_delete']              = 'Verwijderen';
$lang['forms_button_duplicate']           = 'Dupliceren';
$lang['forms_button_publish']             = 'Publiceren';
$lang['forms_button_copy_link']           = 'Link kopiëren';
$lang['forms_button_manage_pages']        = 'Pagina\'s beheren';
$lang['forms_button_view_responses']      = 'Reacties bekijken';
$lang['forms_button_preview_css']         = 'CSS-voorbeeld';
$lang['forms_button_export_html']         = 'Exporteren HTML';
$lang['forms_button_export_txt']          = 'Exporteren TXT';
$lang['forms_button_backup']              = 'Opslaan (ZIP)';
$lang['forms_button_restore']             = 'Herstellen uit ZIP';
$lang['forms_button_upload_image']        = 'Afbeelding versturen';
$lang['forms_button_import_html']         = 'Importeren vanuit HTML';
$lang['forms_button_import_zip']          = 'Importeren vanuit backup';
$lang['forms_title_import_zip']           = 'Formulier aanmaken vanuit een backup';
$lang['forms_button_add_field']           = 'Veld toevoegen';
$lang['forms_button_fields']              = 'Velden';
$lang['forms_button_responses']           = 'Reacties';
$lang['forms_button_open']                = 'Openen';
$lang['forms_button_close']               = 'Sluiten';
$lang['forms_button_preview']             = 'Voorbeeld';
$lang['forms_button_download']            = 'Downloaden';
$lang['forms_button_back_responses']      = 'Reacties bekijken';
$lang['forms_button_back_to_responses']   = 'Reacties bekijken';
$lang['forms_button_back_form']           = 'Formulier bewerken';
$lang['forms_button_back_pages']          = 'Terug naar pagina\'s';
$lang['forms_button_back_fields']         = 'Terug naar velden';
$lang['forms_button_pdf']                 = 'PDF genereren';
$lang['forms_button_back_submissions']    = 'Terug naar reacties';
$lang['forms_button_back_edit']           = 'Terug naar bewerken';
$lang['forms_button_previous_page']       = 'Vorige pagina';
$lang['forms_button_next_page']           = 'Volgende pagina';
$lang['forms_button_submit']              = 'Mijn reactie versturen';
$lang['forms_button_pages']               = 'Pagina\'s';
$lang['forms_button_upload_response']     = 'Een ingevuld formulier uploaden';
$lang['forms_button_edit_submission']     = 'Wijzigen';
$lang['forms_edit_button_save']           = 'Wijzigingen opslaan';

// Upload response modal
$lang['forms_upload_modal_title']         = 'Een ingevuld formulier uploaden';
$lang['forms_upload_modal_comment_label'] = 'Opmerking (optioneel)';
$lang['forms_upload_modal_submit']        = 'Bevestigen';
$lang['forms_upload_error_disabled']      = 'Dit formulier aanvaardt geen upload-reacties.';
$lang['forms_upload_error_no_file']       = 'Selecteer een bestand om te uploaden.';
$lang['forms_upload_error_storage']       = 'Kan de opslagmap niet voorbereiden.';
$lang['forms_upload_error_generic']       = 'Uw reactie kan momenteel niet worden opgeslagen.';
$lang['forms_upload_error_file_type']     = 'Bestand geweigerd (toegestane formaten: PDF, JPG, PNG, GIF, WEBP).';
$lang['forms_submit_error_db']            = 'Uw reactie kan niet worden opgeslagen: de database heeft de registratie geweigerd (code %s). Uw invoer is bewaard, u kunt het opnieuw proberen. Meld deze code aan de club als het probleem aanhoudt.';
$lang['forms_submit_error_unknown']       = 'Uw reactie kan niet worden opgeslagen: onverwachte fout bij het opslaan. Uw invoer is bewaard, u kunt het opnieuw proberen. Meld het aan de club als het probleem aanhoudt.';
$lang['forms_submit_error_detail']        = 'Technisch detail: %s';

// Blank PDF template (Lot 16 / EF18)
$lang['forms_title_pdf_template']         = 'Blanco formulier (PDF)';
$lang['forms_help_pdf_template']          = 'Blanco PDF (afdrukbaar formulier) die op de publieke pagina gedownload kan worden wanneer inzending via upload is ingeschakeld. Eén bestand: een nieuwe upload vervangt het vorige. Optioneel — maximaal 10 MB.';
$lang['forms_button_upload_pdf_template'] = 'PDF versturen';
$lang['forms_button_download_pdf_template'] = 'Huidige PDF downloaden';
$lang['forms_confirm_delete_pdf_template'] = 'De blanco PDF verwijderen? De downloadlink verdwijnt van de publieke pagina.';
$lang['forms_success_pdf_template_uploaded'] = 'Blanco PDF opgeslagen.';
$lang['forms_success_pdf_template_deleted'] = 'Blanco PDF verwijderd.';
$lang['forms_error_signature'] = 'De handtekening kon niet worden opgeslagen: de afbeelding is te groot of onleesbaar. De andere gegevens blijven bewaard, teken opnieuw.';
$lang['forms_error_pdf_template_missing'] = 'Selecteer een PDF-bestand.';
$lang['forms_error_pdf_template_too_large'] = 'Bestand te groot (maximaal 10 MB).';
$lang['forms_error_pdf_template_invalid'] = 'Het bestand moet een geldige PDF zijn.';
$lang['forms_button_download_blank_pdf']  = 'Blanco formulier downloaden (PDF)';

// Titles
$lang['forms_title_new_form']             = 'Nieuw formulier';
$lang['forms_title_edit_form']            = 'Formulier bewerken';
$lang['forms_title_pages']                = 'Formulierpagina\'s';
$lang['forms_title_import_html']          = 'Formulier aanmaken vanuit HTML-pagina';
$lang['forms_title_backup_restore']       = 'Back-up en herstel';
$lang['forms_title_content_archive']      = 'Formulierinhoud (archief)';
$lang['forms_title_images']               = 'Afbeeldingen';
$lang['forms_title_fields']               = 'Velden — pagina';
$lang['forms_title_add_field']            = 'Veld toevoegen';
$lang['forms_title_edit_field']           = 'Veld bewerken';
$lang['forms_title_submissions']          = 'Formulierreacties';
$lang['forms_title_submission_detail']    = 'Reactiedetail';
$lang['forms_edit_title']                 = 'Reactie wijzigen';
$lang['forms_title_preview']              = 'Voorbeeld';
$lang['forms_title_thank_you']            = 'Bedankt voor uw reactie';

// Sections
$lang['forms_section_submitted_values']   = 'Ingediende waarden';
$lang['forms_section_uploaded_files']     = 'Geüploade bestanden';
$lang['forms_section_received_files']     = 'Ontvangen bestanden';
$lang['forms_section_submission']         = 'Inzending #';

// Empty states
$lang['forms_empty_no_forms']             = 'Geen formulieren.';
$lang['forms_empty_section']              = 'Geen formulieren voor de actieve sectie (en geen globale formulieren).';
$lang['forms_empty_no_pages']             = 'Geen pagina\'s voor dit formulier.';
$lang['forms_empty_no_fields']            = 'Geen velden gedefinieerd voor deze pagina.';
$lang['forms_empty_no_submissions']       = 'Geen reacties opgeslagen.';

// Filter voor reactielijst
$lang['forms_filter_date_from']           = 'Vanaf';
$lang['forms_filter_date_to']             = 'Tot';
$lang['forms_filter_active_note']         = '%d reactie(s) in de geselecteerde periode.';
$lang['forms_empty_no_values']            = 'Geen waarden.';
$lang['forms_empty_no_files']             = 'Geen bestanden voor deze inzending.';

// Alerts and messages
$lang['forms_alert_section_active']       = 'Actieve sectie:';
$lang['forms_alert_no_section']           = 'Geen actieve sectie: het formulier wordt aangemaakt als globaal.';
$lang['forms_alert_global_checkbox']      = 'Kies "Globale (toutes sections)" in het veld Sectie om een formulier zichtbaar in alle secties te maken.';
$lang['forms_alert_published_warning']    = 'Dit formulier is <strong>gepubliceerd</strong> en toegankelijk via de publieke link. Elke wijziging is direct zichtbaar.';
$lang['forms_alert_preview_mode']         = 'Voorbeeldmodus — het formulier kan hier niet worden ingediend.';
$lang['forms_alert_no_pages']             = 'Dit formulier bevat geen pagina\'s.';
$lang['forms_alert_no_content']           = 'Geen inhoud geconfigureerd op deze pagina.';
$lang['forms_alert_no_fields_page']       = 'Geen velden geconfigureerd op deze pagina.';
$lang['forms_message_submitted']          = 'Uw formulier "%s" is succesvol opgeslagen.';
$lang['forms_message_no_preview']         = 'Inline voorbeeld niet beschikbaar voor dit bestandstype.';

// Confirmations
$lang['forms_confirm_delete_form']        = 'Dit formulier verwijderen?';
$lang['forms_confirm_delete_workflow_form'] = 'Let op: dit formulier wordt gebruikt door een GVV-workflow (briefing passagier). Verwijderen maakt deze functie onbeschikbaar. Doorgaan?';
$lang['forms_confirm_unpublish_workflow_form'] = 'Let op: dit formulier wordt gebruikt door een GVV-workflow (briefing passagier). Depubliceren of archiveren maakt deze functie onbeschikbaar. Doorgaan?';
$lang['forms_confirm_delete_page']        = 'Deze pagina verwijderen?';
$lang['forms_confirm_delete_field']       = 'Dit veld verwijderen?';
$lang['forms_modal_title_delete']         = 'Reactie verwijderen';
$lang['forms_modal_confirm_delete']       = 'Verwijdering van reactie bevestigen';
$lang['forms_modal_help_delete']          = 'Deze actie is onomkeerbaar en verwijdert ook de bijbehorende bestanden.';
$lang['forms_retention_warning']          = 'Deze briefing moet worden bewaard tot %s. Verwijder deze alleen om een fout te herstellen, bijvoorbeeld een scan bij de verkeerde vlucht.';
$lang['forms_retention_reason_label']     = 'Reden van verwijdering (verplicht)';
$lang['forms_retention_reason_required']  = 'Deze briefing moet worden bewaard tot %s. Geef een reden op om deze te verwijderen.';
$lang['forms_retention_form_protected']   = 'Dit formulier bevat briefings die bewaard moeten worden: het kan niet worden verwijderd.';

// Field types
$lang['forms_type_text']                  = 'Tekst';
$lang['forms_type_email']                 = 'E-mail';
$lang['forms_type_date']                  = 'Datum';
$lang['forms_type_number']                = 'Getal';
$lang['forms_type_textarea']              = 'Tekstgebied';
$lang['forms_type_select']                = 'Vervolgkeuzelijst';
$lang['forms_type_radio']                 = 'Keuzerondjes';
$lang['forms_type_checkbox']              = 'Selectievakjes';
$lang['forms_type_file']                  = 'Bestand';

// Help texts
$lang['forms_help_code']                  = 'Stabiele identifier in snake_case of kebab-case.';
$lang['forms_help_technical_name']        = 'Letters, cijfers, underscore, koppelteken. Gebruikt als veldidentificator.';
$lang['forms_help_display_order']         = 'Laat leeg om aan het einde van de lijst toe te voegen.';
$lang['forms_help_options_format']        = '(één per regel)';
$lang['forms_help_options_usage']         = 'Elke regel is een optie die aan de gebruiker wordt aangeboden.';
$lang['forms_help_content_archive']       = 'Pagina\'s, CSS en inhoudsmetadata worden uitsluitend bewerkt door een archief (ZIP) te deponeren — er is geen HTML/CSS-tekstvak in GVV. Download het huidige archief, bewerk het (met een teksteditor of een AI-assistent) en deponeer het opnieuw: dit is de normale manier om een formulier te laten evolueren, niet enkel een noodoplossing.';
$lang['forms_help_restore']              = 'Vervangt de volledige inhoud (titel, beschrijving, CSS, pagina\'s, afbeeldingen) door die van het gedeponeerde archief. Code, status en publieke link blijven ongewijzigd.';
$lang['forms_help_backup']                = 'Downloadt de huidige inhoud van het formulier (metadata, CSS, HTML-pagina\'s en afbeeldingen) als ZIP-bestand, klaar om bewerkt en opnieuw gedeponeerd te worden.';
$lang['forms_confirm_restore']            = 'Dit archief deponeren? De huidige inhoud (pagina\'s, CSS, afbeeldingen) wordt vervangen.';
$lang['forms_help_pages_via_archive']     = 'De inhoud van de pagina\'s wordt bewerkt door een archief te deponeren, niet vanuit deze lijst — zie de sectie';
$lang['forms_help_images']                = 'Afbeeldingen bruikbaar in de HTML van de pagina\'s (logo, enz.). Kopieer het pad onder elke afbeelding naar een src="..." attribuut — het komt overeen met de map images/ van het formulierarchief. Toegestane formaten: PNG, JPEG, GIF, WEBP — maximaal 2 MB.';
$lang['forms_confirm_delete_image']       = 'Deze afbeelding verwijderen? Pagina\'s die ernaar verwijzen tonen ze niet meer.';

// Form fields
$lang['forms_checkbox_global_form']       = 'Globaal formulier (niet gekoppeld aan een sectie)';
$lang['forms_checkbox_allow_upload_response'] = 'Antwoord via upload toestaan (scan)';
$lang['forms_help_allow_upload_response'] = 'Laat de gebruiker een scan of foto van het afgedrukte en handmatig ingevulde formulier uploaden in plaats van online invullen.';
$lang['forms_checkbox_required']          = 'Verplicht veld';
$lang['forms_subtitle_form_container']    = 'Maak de formuliercontainer aan voordat u pagina\'s en velden toevoegt.';
$lang['forms_placeholder_select']         = 'Selecteren...';
$lang['forms_label_yes']                  = 'Ja';
$lang['forms_label_no']                   = 'Nee';
$lang['forms_unit_bytes']                 = 'bytes';
$lang['forms_label_form_context']         = 'Formulier:';

// Config params
$lang['forms_config_title']               = 'Configuratieparameters';
$lang['forms_config_subtitle']            = 'Configureerbare waarden bruikbaar in formulieren via de bron config.*.';
$lang['forms_config_label_key']           = 'Technische sleutel';
$lang['forms_config_label_value']         = 'Waarde';
$lang['forms_config_label_label']         = 'Label';
$lang['forms_config_label_description']   = 'Beschrijving';
$lang['forms_config_label_scope']         = 'Bereik';
$lang['forms_config_scope_global']        = 'Globaal';
$lang['forms_config_help_key']            = 'Alfanumerieke identifier (letters, cijfers, _). Bijv.: organisme_formation';
$lang['forms_config_help_source']         = 'Verwijs naar deze parameter in een formulier met data-gvv-source="config.SLEUTELhier"';
$lang['forms_config_empty']               = 'Geen configuratieparameters gedefinieerd.';
$lang['forms_config_button_new']          = 'Nieuwe parameter';
$lang['forms_config_button_edit']         = 'Bewerken';
$lang['forms_config_button_delete']       = 'Verwijderen';
$lang['forms_config_button_save']         = 'Opslaan';
$lang['forms_config_button_cancel']       = 'Annuleren';
$lang['forms_config_confirm_delete']      = 'Deze parameter verwijderen?';
$lang['forms_config_created']             = 'Parameter aangemaakt.';
$lang['forms_config_updated']             = 'Parameter bijgewerkt.';
$lang['forms_config_deleted']             = 'Parameter verwijderd.';
$lang['forms_config_error_key_exists']    = 'Deze sleutel bestaat al voor dit bereik.';
$lang['forms_config_error_key_required']  = 'De technische sleutel is verplicht.';
$lang['forms_config_error_label_required']= 'Het label is verplicht.';
$lang['forms_config_error_invalid_key']   = 'De sleutel mag alleen letters, cijfers en _ bevatten.';
$lang['forms_config_card_title']          = 'Configuratie';
$lang['forms_config_card_description']    = 'Sleutel/waarde parameters bruikbaar in formulieren.';

/* required_params */
$lang['forms_label_required_params']  = 'GVV-context';
$lang['forms_help_required_params']   = 'Selectoren nodig om velden vanuit GVV voor te vullen (leden, instructeurs, evenementen).';
$lang['forms_required_none']          = 'Openbaar formulier (geen GVV-voorvulling)';
$lang['forms_required_pilot']         = 'Ledselectie (kandidaat/piloot)';
$lang['forms_required_instructor']    = 'Instructeurselectie';
$lang['forms_required_both']          = 'Lid + instructeurselectie';
$lang['forms_required_machine']       = 'Machineselectie';
$lang['forms_required_pilot_machine'] = 'Lid + machineselectie';
$lang['forms_required_instructor_machine'] = 'Instructeur + machineselectie';
$lang['forms_required_all']           = 'Lid + instructeur + machineselectie';

/* handler_class */
$lang['forms_label_handler_class']    = 'Actie na indiening';
$lang['forms_help_handler_class']     = 'Activeert een GVV-actie (bijv. een kennismakingsvlucht bijwerken) net na het opslaan van het antwoord.';
$lang['forms_handler_class_none']     = 'Geen';

/* generate page */
$lang['forms_button_generate']          = 'Genereren';
$lang['forms_generate_title']           = 'Voorgevuld formulier genereren';
$lang['forms_generate_pilot']           = 'Kandidaat / Piloot';
$lang['forms_generate_instructor']      = 'Instructeur';
$lang['forms_generate_machine']         = 'Machine';
$lang['forms_generate_button']          = 'Formulier invullen';
$lang['forms_generate_select_placeholder'] = '— Selecteer —';
$lang['forms_generate_error_not_found'] = 'Formulier niet gevonden of niet gepubliceerd.';
$lang['forms_generate_error_pilot']     = 'Selecteer een kandidaat.';
$lang['forms_generate_error_instructor']= 'Selecteer een instructeur.';
$lang['forms_generate_error_machine']   = 'Selecteer een machine.';

/* export naar een GVV-aanmaakformulier (Lot 12) */
$lang['forms_label_target_url']   = 'Doel-aanmaakformulier (export)';
$lang['forms_label_target_label'] = 'Label van de exportknop';
$lang['forms_help_target_export'] = 'Als beide velden zijn ingevuld, verschijnt er een knop bij elk antwoord om dit GVV-formulier vooraf ingevuld te openen met de waarden van het antwoord (bv. membre/create).';

/* subformulieren (Lot 11) */
$lang['forms_badge_subform_unattached']      = 'Niet gekoppeld';
$lang['forms_help_badge_subform_unattached'] = 'Dit antwoord werd ingediend als subformulier, maar het hoofdformulier is nooit definitief ingediend.';

// Tampon de l'association (Lot 17 / EF19)
$lang['forms_stamp_title'] = 'Stempel van de vereniging';
$lang['forms_stamp_help'] = 'PNG-afbeelding met transparante achtergrond, aangebracht op de PDF en de detailweergave van antwoorden op de plaats die het formulier aangeeft. De stempel van een sectie vervangt de globale stempel voor de formulieren van die sectie. Hij is nooit zichtbaar op het openbare formulier.';
$lang['forms_stamp_help_html'] = 'In de HTML van het formulier: &lt;div data-gvv-type="stamp" style="position:absolute; right:0; width:4cm"&gt;Stempel van de vereniging&lt;/div&gt;, binnen een container met position:relative.';
$lang['forms_stamp_label_preview'] = 'Voorbeeld';
$lang['forms_stamp_none'] = 'Geen stempel';
$lang['forms_stamp_button_upload'] = 'Uploaden';
$lang['forms_stamp_button_replace'] = 'Vervangen';
$lang['forms_stamp_confirm_delete'] = 'Deze stempel verwijderen?';
$lang['forms_stamp_uploaded'] = 'Stempel opgeslagen.';
$lang['forms_stamp_deleted'] = 'Stempel verwijderd.';
$lang['forms_stamp_warning_opaque'] = 'Deze PNG heeft geen transparante achtergrond: de stempel zal de handtekening of tekst eronder bedekken. Gebruik bij voorkeur een uitgesneden afbeelding.';
$lang['forms_stamp_error_missing'] = 'Geen afbeelding ontvangen.';
$lang['forms_stamp_error_too_large'] = 'Afbeelding te groot (maximaal 2 MB).';
$lang['forms_stamp_error_not_png'] = 'De stempel moet een PNG-afbeelding zijn.';
$lang['forms_stamp_error_scope'] = 'Onbekend bereik voor de stempel.';
$lang['forms_stamp_error_origin'] = 'Verzoek geweigerd: het komt niet van een GVV-pagina. Laad de configuratiepagina opnieuw en probeer het nog eens.';

/* End of file forms_lang.php */
/* Location: ./application/language/dutch/forms_lang.php */
