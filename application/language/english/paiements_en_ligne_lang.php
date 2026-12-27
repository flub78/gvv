<?php
$lang['gvv_bar_title']                   = "Pay my bar tab";
$lang['gvv_bar_intro']                   = "Declare your bar purchases and debit your pilot balance directly.";
$lang['gvv_bar_label_solde']             = "Your current balance";
$lang['gvv_bar_label_section']           = "Section";
$lang['gvv_bar_montant']                 = "Amount";
$lang['gvv_bar_montant_help']            = "Minimum amount: €1 (whole euros only)";
$lang['gvv_bar_description']             = "Description of purchases";
$lang['gvv_bar_description_placeholder'] = "E.g.: 2 coffees, 1 sandwich – 28/03/2026";
$lang['gvv_bar_description_help']        = "Describe what you consumed (required).";
$lang['gvv_bar_button_valider']          = "Confirm payment";
$lang['gvv_bar_button_link']             = "Pay my bar tab";
$lang['gvv_provision_button_link']       = "Top up my account online";
$lang['gvv_bar_success']                 = "Payment of €%s recorded. Your balance has been updated.";
$lang['gvv_bar_error_section']           = "Please select a section before making a payment.";
$lang['gvv_bar_error_no_bar']            = "This section does not have a bar.";
$lang['gvv_bar_error_no_account']        = "The bar revenue account is not configured for this section. Contact the administrator.";
$lang['gvv_bar_error_no_pilot_account']  = "Your pilot account could not be found in this section.";
$lang['gvv_bar_error_montant_min']       = "The amount must be a whole number of euros, minimum %s.";
$lang['gvv_bar_error_montant_max']       = "The amount must not exceed %s euros.";
$lang['gvv_bar_error_description']       = "A description of your purchases is required.";
$lang['gvv_bar_error_solde']             = "Insufficient balance: you have €%.2f available.";
$lang['gvv_bar_error_creation']          = "An error occurred while recording the payment. Please try again.";

// Bar by card — authenticated pilot (UC1)
$lang['gvv_bar_carte_title']             = "Pay my bar tab by card";
$lang['gvv_bar_carte_intro']             = "Pay your bar purchases directly by card via HelloAsso.";
$lang['gvv_bar_carte_button_link']       = "Pay my bar tab by card";
$lang['gvv_bar_carte_button_valider']    = "Pay by card";
$lang['gvv_bar_carte_helloasso_notice']  = "You will be redirected to HelloAsso to complete the card payment.";
$lang['gvv_bar_carte_error_section']     = "No active section found in your session. Please log in again.";
$lang['gvv_bar_carte_error_disabled']    = "Online payments are not enabled for this section. Contact the administrator.";
$lang['gvv_decouverte_error_cb_disabled']  = "Discovery flight payment by card is not enabled for this section. Contact the administrator.";
$lang['gvv_provision_error_cb_disabled']   = "Account top-up by card is not enabled for this section. Contact the administrator.";
$lang['gvv_provision_error_section_inactive'] = "You are no longer active in this section: online top-up is only possible there to settle a negative balance.";
$lang['gvv_bar_carte_error_checkout']    = "Unable to initiate HelloAsso payment. Please try again or contact the administrator.";

// Index / pilot transactions (EF6)
$lang['gvv_pel_index_title']         = "My online payments";
$lang['gvv_pel_index_intro']         = "History of your online payments (HelloAsso).";
$lang['gvv_pel_index_empty']         = "No payments recorded.";
$lang['gvv_pel_col_date']            = "Date";
$lang['gvv_pel_col_montant']         = "Amount";
$lang['gvv_pel_col_statut']          = "Status";
$lang['gvv_pel_col_plateforme']      = "Platform";
$lang['gvv_pel_statut_pending']      = "Pending";
$lang['gvv_pel_statut_completed']    = "Paid";
$lang['gvv_pel_statut_failed']       = "Failed";
$lang['gvv_pel_statut_cancelled']    = "Cancelled";

// Confirmation / cancellation / error (EF6)
$lang['gvv_pel_confirm_title']       = "Payment confirmed";
$lang['gvv_pel_confirm_intro']       = "Your payment has been successfully recorded.";
$lang['gvv_pel_confirm_back']        = "Back to my account";
$lang['gvv_pel_cancel_title']        = "Payment cancelled";
$lang['gvv_pel_cancel_intro']        = "You have cancelled the payment. No amount has been debited.";
$lang['gvv_pel_cancel_back']         = "Back to my account";
$lang['gvv_pel_error_title']         = "Payment error";
$lang['gvv_pel_error_intro']         = "An error occurred during the payment. Please try again or contact the administrator.";
$lang['gvv_pel_error_back']          = "Back to my account";

// HelloAsso admin config (EF5)
$lang['gvv_admin_config_title']              = "Online Payment Configuration (HelloAsso)";
$lang['gvv_admin_config_section']            = "Section";
$lang['gvv_admin_config_select_section']     = "— Select a section —";
$lang['gvv_admin_config_helloasso_title']    = "HelloAsso Credentials";
$lang['gvv_admin_config_client_id']         = "Client ID";
$lang['gvv_admin_config_client_secret']     = "Client Secret";
$lang['gvv_admin_config_secret_set']        = "● set (leave blank to keep current)";
$lang['gvv_admin_config_secret_empty']      = "not set";
$lang['gvv_admin_config_secret_help']       = "Leave blank to keep the current secret.";
$lang['gvv_admin_config_account_slug']      = "Organisation Slug";
$lang['gvv_admin_config_slug_help']         = "Your association's identifier in HelloAsso (e.g. aeroclub-de-xxx).";
$lang['gvv_admin_config_environment']       = "Environment";
$lang['gvv_admin_config_webhook_secret']    = "Webhook Secret";
$lang['gvv_admin_config_webhook_url']       = "Webhook URL (copy to HelloAsso)";
$lang['gvv_admin_config_webhook_url_help']  = "Copy this URL into your HelloAsso interface to receive payment confirmations.";
$lang['gvv_admin_config_test_btn']          = "Test connection";
$lang['gvv_admin_config_test_ok']           = "HelloAsso connection established successfully.";
$lang['gvv_admin_config_test_fail']         = "HelloAsso connection failed. Check your credentials.";
$lang['gvv_admin_config_error_crypto_key']  = "Configuration error: encryption key not defined.";
$lang['gvv_admin_config_test_pending']      = "Testing…";
$lang['gvv_admin_config_test_error']        = "Network error during test.";
$lang['gvv_admin_config_bar_title']         = "Bar Configuration";
$lang['gvv_admin_config_has_bar']           = "This section has a bar";
$lang['gvv_admin_config_bar_account']       = "Bar revenue account (7xx)";
$lang['gvv_admin_config_bar_account_help']  = "Account credited when bar purchases are settled.";
$lang['gvv_admin_config_transaction_title'] = "Transaction Parameters";
$lang['gvv_admin_config_compte_passage']    = "Transit account (HelloAsso debit)";
$lang['gvv_admin_config_compte_passage_help'] = "Account debited for HelloAsso payments, pending platform transfer (e.g. 467).";
$lang['gvv_admin_config_montant_min']       = "Minimum amount (€)";
$lang['gvv_admin_config_montant_max']       = "Maximum amount (€)";
$lang['gvv_admin_config_enabled']           = "HelloAsso credentials configured and active";
$lang['gvv_admin_config_enabled_help']      = "Technical prerequisite for all CB flows. Disable to suspend all CB payments (invalid credentials or suspended contract). Each feature also requires its own flag above.";
$lang['gvv_admin_config_cb_features_title']      = "CB features enabled";
$lang['gvv_admin_config_has_vd_par_cb']          = "Allow discovery flight payment by credit card";
$lang['gvv_admin_config_has_approvisio_par_cb']  = "Allow account top-up by credit card";
$lang['gvv_admin_config_saved']             = "Configuration saved.";
$lang['gvv_admin_config_error_no_section']  = "Please select a section.";
$lang['gvv_admin_config_error_no_compte_passage'] = "The transit account is required.";

// Pilot account top-up (EF1)
$lang['gvv_provision_title']                = "Top up my pilot account";
$lang['gvv_provision_intro']                = "Recharge your pilot account by card via HelloAsso.";
$lang['gvv_provision_montant_help']         = "Amount between €%s and €%s.";
$lang['gvv_provision_montant_help_multi']   = "Choose an amount in multiples of €100.";
$lang['gvv_provision_select_montant']       = "— Choose an amount —";
$lang['gvv_provision_error_montant_invalid']  = "The amount must be a positive number.";
$lang['gvv_provision_error_montant_multiple'] = "The amount must be a multiple of €100.";
$lang['gvv_provision_button_valider']       = "Top up by card";
$lang['gvv_provision_checkout_description'] = "Pilot account top-up — %s";
$lang['gvv_provision_error_montant_min']    = "The minimum amount is €%s.";
$lang['gvv_provision_error_montant_max']    = "The maximum amount is €%s.";
$lang['gvv_provision_error_limit_day']      = "You have reached the limit of 5 pending requests per day. Try again tomorrow or contact the administrator.";
$lang['gvv_provision_motif_label']          = "Purpose (optional)";
$lang['gvv_provision_motif_help']           = "Describe the reason for payment (e.g. 2025 membership, course, …)";
$lang['gvv_provision_motif_too_long']       = "Purpose must not exceed 100 characters.";
$lang['gvv_button_cancel']                  = "Cancel";

// Dashboard — Mes paiements
$lang['gvv_dashboard_payments_title']       = "My payments";
$lang['gvv_dashboard_pay_cotisation']       = "Pay my membership fee";
$lang['gvv_dashboard_pay_cotisation_sub']   = "Online renewal";
$lang['gvv_dashboard_pay_bar']              = "Pay my bar tab";
$lang['gvv_dashboard_pay_bar_sub']          = "Balance debit or card";
$lang['gvv_dashboard_provision_account']    = "Top up my %s account (card)";
$lang['gvv_dashboard_provision_sub']        = "HelloAsso online payment";

// Bar hub
$lang['gvv_bar_hub_title']                  = "Pay my bar tab";
$lang['gvv_bar_hub_intro']                  = "Choose your payment method for bar purchases.";
$lang['gvv_bar_hub_debit_title']            = "Debit my account";
$lang['gvv_bar_hub_debit_sub']              = "Deduct amount from your available pilot balance";
$lang['gvv_bar_hub_carte_title']            = "Online payment (card)";
$lang['gvv_bar_hub_carte_sub']              = "Pay by credit card via HelloAsso";
$lang['gvv_bar_hub_back']                   = "Back";


// Treasurer list (EF4)
$lang['gvv_liste_title']                    = "Online Payments";
$lang['gvv_liste_filter_from']              = "From";
$lang['gvv_liste_filter_to']               = "To";
$lang['gvv_liste_filter_statut']            = "Status";
$lang['gvv_liste_filter_plateforme']        = "Platform";
$lang['gvv_liste_filter_section']           = "Section";
$lang['gvv_liste_stat_count']               = "Completed this month";
$lang['gvv_liste_stat_total']               = "Total amount";
$lang['gvv_liste_stat_commissions']         = "Commissions";
$lang['gvv_liste_export_csv']               = "Export CSV";
$lang['gvv_liste_empty']                    = "No payments for the selected period.";
$lang['gvv_liste_col_pilote']               = "Pilot";
$lang['gvv_liste_col_commission']           = "Commission";
$lang['gvv_liste_col_reference']            = "Reference";
$lang['gvv_liste_col_section']              = "Section";
$lang['gvv_liste_menu']                     = "Online payments";
$lang['gvv_decouverte_payment_pending']     = "Payment recorded — the voucher will be confirmed in a few seconds.";
$lang['gvv_decouverte_already_paid']        = "This voucher has already been paid.";

// Bar externe via QR Code — external person without GVV account (UC2)
$lang['gvv_public_bar_title']              = "Pay my bar tab";
$lang['gvv_public_bar_intro']              = "Pay your bar purchases by card via HelloAsso —";
$lang['gvv_public_bar_prenom']             = "First name";
$lang['gvv_public_bar_nom']               = "Last name";
$lang['gvv_public_bar_email']             = "Email (optional)";
$lang['gvv_public_bar_email_placeholder'] = "your@email.com";
$lang['gvv_public_bar_email_help']        = "To receive a payment confirmation.";
$lang['gvv_public_bar_montant_help']      = "Minimum amount: €2.00";
$lang['gvv_public_bar_button_valider']    = "Pay by card";
$lang['gvv_public_bar_helloasso_notice']  = "You will be redirected to HelloAsso to complete the card payment.";
$lang['gvv_public_bar_error_club']        = "Missing or invalid section identifier. Please use the QR code provided by the club.";
$lang['gvv_public_bar_error_no_bar']      = "This section does not have a bar or online payment is not enabled.";
$lang['gvv_public_bar_error_disabled']    = "Online payments are not enabled for this section.";
$lang['gvv_public_bar_error_nom']         = "Last name is required.";
$lang['gvv_public_bar_error_prenom']      = "First name is required.";
$lang['gvv_public_bar_error_email']       = "The email address is not valid.";
$lang['gvv_public_bar_error_montant_min'] = "The minimum amount is %s.";
$lang['gvv_public_bar_error_montant_max'] = "The amount must not exceed %s.";
$lang['gvv_public_bar_error_checkout']    = "Unable to initiate HelloAsso payment. Please try again.";
$lang['gvv_public_bar_confirm_title']     = "Payment recorded";
$lang['gvv_public_bar_confirm_intro']     = "Your payment has been successfully recorded. Thank you!";
$lang['gvv_public_bar_confirm_section']   = "Section:";
$lang['gvv_public_bar_confirm_detail']    = "Your payment of %s has been recorded for %s.";
$lang['gvv_public_bar_confirm_description'] = "Description:";
$lang['gvv_public_bar_confirm_unknown']   = "Customer";

// Bar QR code poster generation — treasurer
$lang['gvv_bar_qrcode_menu']                  = "Generate bar QR code poster";
$lang['gvv_bar_qrcode_title']                 = "Generate a bar QR code poster";
$lang['gvv_bar_qrcode_intro']                 = "Customize the poster then generate a printable PDF for bar payments in section";
$lang['gvv_bar_qrcode_label_title']           = "Title";
$lang['gvv_bar_qrcode_label_text_top']        = "Text above the QR code";
$lang['gvv_bar_qrcode_label_text_bottom']     = "Text below the QR code";
$lang['gvv_bar_qrcode_label_url']             = "Payment URL encoded in the QR code";
$lang['gvv_bar_qrcode_button_generate_pdf']   = "Generate PDF";
$lang['gvv_bar_qrcode_error_title_required']  = "Title is required.";
$lang['gvv_bar_qrcode_default_title']         = "Bar purchases payment";
$lang['gvv_bar_qrcode_default_text_top']      = "Scan this QR code to pay your bar purchases by card.";
$lang['gvv_bar_qrcode_default_text_bottom']   = "Please show your payment confirmation at the bar.";

// Cotisation online — pilot (UC3, account debit)
$lang['gvv_cotisation_form_title']          = "Pay my membership fee";
$lang['gvv_cotisation_form_intro']          = "Select your membership. The amount will be debited from your pilot account.";
$lang['gvv_cotisation_form_no_produits']    = "No membership available for this section. Contact your treasurer.";
$lang['gvv_cotisation_form_choose']         = "Choose your membership";
$lang['gvv_cotisation_form_button']         = "Pay membership fee";
$lang['gvv_cotisation_solde_label']         = "Available balance on your account";
$lang['gvv_cotisation_error_produit']       = "Invalid or unavailable membership product.";
$lang['gvv_cotisation_error_already_paid']  = "You have already paid your membership for %d.";
$lang['gvv_cotisation_success']             = "Membership %d successfully registered. Your account has been debited.";
$lang['gvv_bar_error_solde_insuffisant']    = "Your balance is insufficient to pay your membership fee, please top up your account.";

// Discovery voucher via public link / QR (UC4)
$lang['gvv_decouverte_menu']                        = "Discovery voucher (card payment)";
$lang['gvv_decouverte_manager_title']               = "Discovery voucher - Card payment";
$lang['gvv_decouverte_manager_intro']               = "Generate a public payment link or QR code for a discovery voucher in section";
$lang['gvv_decouverte_product']                     = "Product";
$lang['gvv_decouverte_product_choose']              = "- Choose a discovery product -";
$lang['gvv_decouverte_beneficiaire']                = "Beneficiary";
$lang['gvv_decouverte_de_la_part']                  = "From";
$lang['gvv_decouverte_email']                       = "Beneficiary email (optional)";
$lang['gvv_decouverte_email_help']                  = "Used to send voucher confirmation after payment.";
$lang['gvv_decouverte_helloasso_notice']            = "The beneficiary can pay by scanning the QR code or opening the HelloAsso link.";
$lang['gvv_decouverte_generate_button']             = "Generate QR code";
$lang['gvv_decouverte_payer_cb_label']              = "Card payment";
$lang['gvv_decouverte_payer_cb_button']             = "Pay by card (HelloAsso)";
$lang['gvv_decouverte_error_product']               = "Please select a valid discovery product.";
$lang['gvv_decouverte_error_beneficiaire']          = "Beneficiary name is required.";
$lang['gvv_decouverte_error_email']                 = "Beneficiary email address is required and must be valid.";
$lang['gvv_decouverte_error_amount']                = "Discovery product amount is invalid.";
$lang['gvv_decouverte_error_tx']                    = "Error while creating discovery transaction.";
$lang['gvv_decouverte_error_checkout']              = "Unable to start HelloAsso checkout for this discovery voucher.";
$lang['gvv_public_decouverte_title']                 = "Payment of your discovery voucher";
$lang['gvv_public_decouverte_button_payer']         = "Proceed to payment on HelloAsso";
$lang['gvv_decouverte_qr_title']                    = "Discovery voucher - HelloAsso card payment";
$lang['gvv_decouverte_qr_intro']                    = "Payment can be completed on this device, or transferred to the card holder with the small QR code.";
$lang['gvv_decouverte_qr_scan_title']               = "Transfer to phone";
$lang['gvv_decouverte_qr_scan_intro']               = "Small QR code: the customer opens the same HelloAsso payment page on their phone.";
$lang['gvv_decouverte_qr_scan_unnecessary']         = "Payment is initiated by the same user: QR transfer is not necessary.";
$lang['gvv_decouverte_qr_direct_title']             = "Pay on this screen";
$lang['gvv_decouverte_qr_direct_intro']             = "Opens the HelloAsso payment page on this device.";
$lang['gvv_decouverte_qr_direct_button']            = "Open HelloAsso";
$lang['gvv_decouverte_qr_url_missing']              = "Payment URL not available. Contact your administrator.";
$lang['gvv_decouverte_qr_back']                     = "Back to discovery voucher form";
$lang['gvv_decouverte_qr_email_button']             = "Send by email";
$lang['gvv_decouverte_qr_email_modal_title']        = "Transfer payment link by email";
$lang['gvv_decouverte_qr_email_to']                 = "Recipient";
$lang['gvv_decouverte_qr_email_subject']            = "Subject";
$lang['gvv_decouverte_qr_email_body']               = "Message";
$lang['gvv_decouverte_qr_email_send']               = "Send email";
$lang['gvv_decouverte_qr_email_success']            = "Email sent successfully.";
$lang['gvv_decouverte_qr_email_error']              = "Error sending the email.";
$lang['gvv_decouverte_qr_email_invalid_to']         = "Invalid recipient email address.";
$lang['gvv_decouverte_qr_email_default_subject']    = "Link to pay for your discovery flight by card";
$lang['gvv_decouverte_qr_email_default_body']       = "Hello %s,\n\nPlease find below the link to pay for your discovery flight by credit card via HelloAsso:\n\n%s\n\nKind regards,\n%s";
$lang['gvv_decouverte_public_confirm_title']         = "Payment recorded";
$lang['gvv_decouverte_public_confirm_beneficiaire']  = "Recipient";
$lang['gvv_decouverte_public_confirm_montant']       = "Amount";
$lang['gvv_decouverte_public_confirm_email']         = "Email address";
$lang['gvv_decouverte_public_confirm_intro']        = "Your discovery voucher payment has been successfully recorded.";
$lang['gvv_decouverte_email_subject']               = "Discovery voucher confirmed";

// Generic QR code payment (treasurer)
$lang['gvv_paiement_generique_menu']                  = "HelloAsso payment";
$lang['gvv_paiement_generique_title']                 = "Card payment";
$lang['gvv_paiement_generique_intro']                 = "Create a HelloAsso card payment. The accounting entry will be created automatically upon receipt of payment.";
$lang['gvv_paiement_generique_field_montant']         = "Amount (€)";
$lang['gvv_paiement_generique_field_description']     = "Description";
$lang['gvv_paiement_generique_field_description_help']= "Label used in the accounting entry and in the listing. Max 255 characters.";
$lang['gvv_paiement_generique_field_compte']          = "Account to credit";
$lang['gvv_paiement_generique_field_email']           = "Payer email (optional)";
$lang['gvv_paiement_generique_btn_create']            = "Pay by card";
$lang['gvv_paiement_generique_error_montant']         = "Amount is required and must be between %s € and %s €.";
$lang['gvv_paiement_generique_error_description']     = "Description is required (max 255 characters).";
$lang['gvv_paiement_generique_error_compte']          = "Please select an accounting account.";
$lang['gvv_paiement_generique_error_email']           = "The email address is invalid.";
$lang['gvv_paiement_generique_error_checkout']        = "Unable to create HelloAsso payment. Check configuration and try again.";
$lang['gvv_paiement_generique_error_helloasso_off']   = "HelloAsso is not enabled for this section.";
$lang['gvv_paiement_generique_qr_title']              = "Payment link generated";
$lang['gvv_paiement_generique_qr_intro']              = "Show this QR code to the payer or share the link. The accounting entry will be created automatically upon receipt.";
$lang['gvv_paiement_generique_qr_label_description']  = "Subject";
$lang['gvv_paiement_generique_qr_label_montant']      = "Amount";
$lang['gvv_paiement_generique_qr_label_compte']       = "Account to credit";
$lang['gvv_paiement_generique_qr_link_label']         = "Payment link";
$lang['gvv_paiement_generique_qr_copy']               = "Copy link";
$lang['gvv_paiement_generique_qr_copied']             = "Link copied!";
$lang['gvv_paiement_generique_qr_open']               = "Open HelloAsso";
$lang['gvv_paiement_generique_qr_new']                = "New payment";
$lang['gvv_paiement_generique_cancel']                = "Cancel this request";
$lang['gvv_paiement_generique_cancel_confirm']        = "Cancel this payment request?";
$lang['gvv_paiement_generique_cancel_success']        = "Payment request cancelled.";
$lang['gvv_paiement_generique_confirmed']             = "Payment recorded.";
$lang['gvv_paiement_generique_confirm_email_subject'] = "Payment received: %s";
$lang['gvv_paiement_generique_confirm_email_body']    = "A generic payment has been received via HelloAsso.\n\nDescription: %s\nAmount: %s €\nDate: %s\n\nThe accounting entry has been created automatically.";
// Listing columns and filters
$lang['gvv_liste_filter_type']                        = "Type";
$lang['gvv_liste_col_description']                    = "Description";
$lang['gvv_liste_type_paiement_generique']            = "Generic payment";
