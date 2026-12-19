<?php
/**
 * GVV metadata definitions - field types, subtypes, selectors, and display properties.
 * Centralized metadata system for form rendering, validation, and table display.
 */
if (! defined('BASEPATH'))
        exit('No direct script access allowed');

include_once("MetaData.php");

class GVVMetadata extends Metadata {
        /**
         * Initializes all field metadata for GVV tables and views
         *
         * Defines field properties for every table: types, subtypes, selectors, defaults, constraints.
         * All metadata loaded at once (no lazy loading). Types must match actual table fields.
         */
        function __construct() {
                parent::__construct();

                $CI = &get_instance();
                $CI->lang->load('gvv');
                $CI->lang->load('comptes');
                $CI->lang->load('sections');
                $CI->lang->load('acceptance');

                /**
                 * Vue achats
                 */

                $this->field['achats']['id']['Name'] = 'Id';
                $this->field['achats']['date']['Name'] = 'Date';
                $this->field['achats']['date']['Subtype'] = 'activity_date';
                $this->field['produits']['reference']['Name'] = 'Produit';
                $this->field['achats']['quantite']['Name'] = 'Quantité';
                $this->field['achats']['prix']['Name'] = 'Prix';
                $this->field['achats']['description']['Name'] = 'Description';
                $this->field['achats']['pilote']['Name'] = 'Pilote';
                $this->field['achats']['facture']['Name'] = 'Facture';

                $this->field['vue_achats']['prix_unit']['Name'] = 'Prix unitaire';
                $this->field['vue_achats']['prix']['Name'] = 'Prix';
                $this->field['vue_achats_per_year']['prix']['Name'] = 'Prix';
                $this->field['vue_achats_per_year']['prix_unit']['Name'] = 'Prix unitaire';
                $this->field['vue_achats_per_year']['quantite']['Name'] = 'Quantité';
                $this->field['vue_achats_per_year']['quantite']['Type'] = 'decimal';
                $this->field['vue_achats_per_year']['prix']['Subtype'] = 'currency';
                $this->field['vue_achats_per_year']['prix_unit']['Subtype'] = 'currency';

                $this->field['achats']['produit']['Subtype'] = 'selector';
                $this->field['achats']['produit']['Selector'] = 'produit_selector';
                $this->field['achats']['pilote']['Subtype'] = 'selector';
                $this->field['achats']['pilote']['Selector'] = 'pilote_selector';

                /**
                 * Vue categories
                 */
                $this->field['categorie']['nom']['Name'] = 'Nom';
                $this->field['categorie']['description']['Name'] = 'Description';
                $this->field['categorie']['parent']['Name'] = 'Parent';
                $this->field['categorie']['type']['Name'] = 'Type';

                $this->field['categorie']['parent']['Subtype'] = 'selector';
                $this->field['categorie']['parent']['Selector'] = 'parent_selector';
                $this->field['categorie']['parent']['Image'] = 'parent_image';

                $this->field['vue_categories']['nom_parent']['Name'] = 'Parent';

                /**
                 * Liaisons Google Agenda suspendues (libellés dans agenda_google_lang)
                 */
                $this->field['vue_agenda_google_suspendues']['membre']['Type'] = 'varchar';
                $this->field['vue_agenda_google_suspendues']['etat']['Type'] = 'varchar';
                $this->field['vue_agenda_google_suspendues']['cause_suspension']['Type'] = 'varchar';
                $this->field['vue_agenda_google_suspendues']['updated_at']['Type'] = 'datetime';
                $this->field['vue_agenda_google_suspendues']['derniere_reussite_at']['Type'] = 'datetime';
                /**
                 * Vue comptes
                 */
                $this->field['vue_comptes']['id']['Name'] = 'Compte';
                $this->field['comptes']['codec']['Name'] = 'Code';
                $this->field['comptes']['actif']['Name'] = 'Actif';
                $this->field['comptes']['debit']['Name'] = 'Débit';
                $this->field['comptes']['credit']['Name'] = 'Crédit';
                $this->field['comptes']['masked']['Name'] = 'Masqué';
                $this->field['comptes']['codec']['Subtype'] = 'selector';
                $this->field['comptes']['codec']['Selector'] = 'codec_selector';
                $this->field['comptes']['pilote']['Subtype'] = 'selector';
                $this->field['comptes']['pilote']['Selector'] = 'pilote_selector';
                $this->field['vue_comptes']['solde_debit']['Name'] = 'Solde débiteur';
                $this->field['vue_comptes']['solde_credit']['Name'] = 'Solde créditeur';
                $this->field['comptes']['saisie_par']['Default'] = 'current_user';
                $this->field['comptes']['debit']['Attrs'] = array(
                        'readonly' => "readonly"
                );
                $this->field['comptes']['credit']['Attrs'] = array(
                        'readonly' => "readonly"
                );
                $this->field['comptes']['saisie_par']['Attrs'] = array(
                        'readonly' => "readonly"
                );

                $this->field['comptes']['actif']['Subtype'] = 'enumerate';
                $this->field['comptes']['actif']['Enumerate'] = $CI->lang->line("gvv_asset_liability");
                $this->field['comptes']['masked']['Subtype'] = 'checkbox';
                $this->field['comptes']['masked']['Type'] = 'tinyint';
                $this->field['comptes']['masked']['Comment'] = $CI->lang->line("gvv_comptes_comment_masked");
                $this->field['vue_comptes']['actif']['Enumerate'] = $CI->lang->line("gvv_asset_liability");
                $this->field['vue_comptes']['debit']['Subtype'] = 'currency';
                $this->field['vue_comptes']['credit']['Subtype'] = 'currency';
                $this->field['vue_comptes']['solde_debit']['Subtype'] = 'currency';
                $this->field['vue_comptes']['solde_credit']['Subtype'] = 'currency';
                $this->field['vue_comptes']['id']['Subtype'] = 'key';
                $this->field['vue_comptes']['id']['Action'] = 'compta/journal_compte';
                $this->field['vue_comptes']['id']['Image'] = 'nom';
                $this->field['vue_comptes']['nom']['Type'] = 'varchar';
                $this->db['default_fields']['vue_comptes'] = array(
                        'codec',
                        'id',
                        // 'debit',
                        // 'credit',
                        'solde_debit',
                        'solde_credit'
                );

                /**
                 * Vue écritures
                 */
                // $this->field['ecritures']['id']['Name'] = 'Id';
                // $this->field['ecritures']['date_op']['Name'] = 'Date';
                // $this->field['ecritures']['compte1']['Name'] = 'Débit';
                // $this->field['ecritures']['code2']['Name'] = 'Code';
                // $this->field['ecritures']['compte2']['Name'] = 'Crédit';
                // $this->field['ecritures']['montant']['Name'] = 'Montant';
                // $this->field['ecritures']['description']['Name'] = 'Description';
                // $this->field['ecritures']['num_cheque']['Name'] = 'Référence';
                // $this->field['ecritures']['nom_compte2']['Name'] = 'Compte';
                // $this->field['ecritures']['debit']['Name'] = 'Débit';
                // $this->field['ecritures']['credit']['Name'] = 'Credit';
                $this->field['ecritures']['date_op']['Subtype'] = 'activity_date';

                $this->field['ecritures']['description']['Attrs'] = array(
                        'class' => "description"
                );
                $this->field['ecritures']['num_cheque']['Attrs'] = array(
                        'class' => "num_cheque"
                );

                $this->db['default_fields']['ecritures'] = array(
                        'id',
                        'date_op',
                        'compte1',
                        'compte2',
                        'montant',
                        'description',
                        'num_cheque'
                );

                $this->field['ecritures']['annee_exercise']['Default'] = 'current_year';

                $this->field['ecritures']['compte1']['Subtype'] = 'selector';
                $this->field['ecritures']['compte1']['Selector'] = 'compte1_selector';
                $this->field['ecritures']['compte1']['Attrs'] = array(
                        'class' => "big_select big_select_large"
                );
                $this->field['ecritures']['compte2']['Subtype'] = 'selector';
                $this->field['ecritures']['compte2']['Selector'] = 'compte2_selector';
                $this->field['ecritures']['compte2']['Attrs'] = array(
                        'class' => "big_select big_select_large"
                );
                // temporaire
                $this->field['ecritures']['categorie']['Subtype'] = 'selector';
                $this->field['ecritures']['categorie']['Selector'] = 'categorie_selector';

                $this->field['ecritures']['debit']['Subtype'] = 'currency';
                $this->field['ecritures']['credit']['Subtype'] = 'currency';

                $this->db['default_fields']['vue_journal'] = array(
                        'id',
                        'date_op',
                        'code1',
                        'compte1',
                        'code2',
                        'compte2',
                        'description',
                        'num_cheque',
                        'montant',
                        'section',
                        'gel'
                );

                // TODO supporter la traduction
                $this->field['vue_journal']['autre_code']['Name'] = 'Code';
                $this->field['vue_journal']['code1']['Name'] = 'Emploi';
                $this->field['vue_journal']['code2']['Name'] = 'Ressource';
                $this->field['vue_journal']['autre_compte']['Name'] = 'Compte';
                $this->field['vue_journal']['prix']['Name'] = 'Prix unitaire';
                $this->field['vue_journal']['quantite']['Name'] = 'Quantité';
                $this->field['vue_journal']['debit']['Name'] = 'Débit';
                $this->field['vue_journal']['credit']['Name'] = 'Crédit';
                $this->field['vue_journal']['solde']['Name'] = 'Solde';
                $this->field['vue_journal']['gel']['Name'] = '';

                $this->field['ecritures']['gel']['Subtype'] = 'checkbox';
                $this->field['vue_journal']['gel']['Subtype'] = 'checkbox';

                $this->field['vue_journal']['quantite']['Subtype'] = 'int';

                $this->field['vue_journal']['compte1']['Subtype'] = 'key';
                $this->field['vue_journal']['compte1']['Action'] = 'compta/journal_compte';
                $this->field['vue_journal']['compte1']['Image'] = 'nom_compte1';

                $this->field['vue_journal']['compte2']['Subtype'] = 'key';
                $this->field['vue_journal']['compte2']['Action'] = 'compta/journal_compte';
                $this->field['vue_journal']['compte2']['Image'] = 'nom_compte2';

                $this->field['vue_journal']['autre_compte']['Subtype'] = 'key';
                $this->field['vue_journal']['autre_compte']['Action'] = 'compta/journal_compte';
                $this->field['vue_journal']['autre_compte']['Image'] = 'autre_nom_compte';

                $this->field['vue_journal']['date_op']['Type'] = 'date';
                $this->field['vue_journal']['description']['Type'] = 'varchar';
                $this->field['vue_journal']['num_cheque']['Type'] = 'varchar';

                $this->field['vue_journal']['montant']['Subtype'] = 'currency';

                $this->field['vue_journal']['debit']['Subtype'] = 'currency';
                $this->field['vue_journal']['credit']['Subtype'] = 'currency';
                $this->field['vue_journal']['solde']['Subtype'] = 'currency';
                $this->field['vue_journal']['prix']['Subtype'] = 'currency';

                /**
                 * Table event
                 */
                $this->alias_table["vue_exp_autre"] = "events";
                $this->alias_table["vue_exp_fai"] = "events";
                $this->alias_table["vue_exp_avion"] = "events";
                $this->alias_table["vue_exp_vv"] = "events";
                $this->alias_table["vue_exp_ulm"] = "events";

                // $this->field['events_year']['event_type']['Name'] = 'Type';
                $this->field['events_year']['event_type']['Type'] = 'varchar';

                $this->field['events_year']['stat']['Name'] = 'Nb';
                $this->field['events_year']['stat']['Type'] = 'int';

                for ($i = 1; $i < 10; $i++) {
                        $this->field['events_year'][$i]['Type'] = 'varchar';
                        $this->field['events_year'][$i]['Name'] = '';
                }

                $this->field['events']['event_type']['Type'] = 'varchar';
                $this->field['events']['date']['Type'] = 'date';
                $this->field['events']['glider_flight']['Subtype'] = 'key';
                $this->field['events']['glider_flight']['Action'] = 'vols_planeur/edit';
                $this->field['events']['glider_flight']['Image'] = 'glider_flight_image';
                // Vol planeur : ouvert au planchiste et à son pilote, sinon affiché sans lien
                // (vols_planeur/edit refuse les vols des autres pilotes).
                $this->field['events']['glider_flight']['RequiredRole'] = 'planchiste';
                $this->field['events']['glider_flight']['OwnerField'] = 'glider_flight_pilot';
                $this->field['events']['plane_flight']['Subtype'] = 'key';
                $this->field['events']['plane_flight']['Action'] = 'vols_avion/edit';
                $this->field['events']['plane_flight']['Image'] = 'plane_flight_image';

                /**
                 * Table planeur (machinesp)
                 */
                $this->keys['vue_planeurs'] = 'mpimmat';

                $this->alias_table["vue_planeurs"] = "machinesp";

                $this->field['machinesp']['prix']['Subtype'] = 'currency';
                $this->field['machinesp']['prix_forfait']['Subtype'] = 'currency';
                $this->field['machinesp']['prix_moteur']['Subtype'] = 'currency';

                $this->field['machinesp']['mpautonome']['Subtype'] = 'boolean';

                $this->field['machinesp']['mptreuil']['Subtype'] = 'boolean';
                $this->field['machinesp']['mpprive']['Subtype'] = 'enumerate';
                $this->field['machinesp']['mpprive']['Enumerate'] = $CI->lang->line("gvv_owner_type");
                $this->field['machinesp']['banalise']['Subtype'] = 'boolean';

                $this->field['machinesp']['actif']['Subtype'] = 'boolean';

                $this->field['machinesp']['mprix']['Subtype'] = 'selector';
                $this->field['machinesp']['mprix']['Selector'] = 'produit_selector';
                $this->field['machinesp']['mprix_forfait']['Subtype'] = 'selector';
                $this->field['machinesp']['mprix_forfait']['Selector'] = 'produit_selector';
                $this->field['machinesp']['mprix_moteur']['Subtype'] = 'selector';
                $this->field['machinesp']['mprix_moteur']['Selector'] = 'produit_selector';
                $this->field['machinesp']['proprio']['Subtype'] = 'selector';
                $this->field['machinesp']['proprio']['Selector'] = 'owner_selector';

                /**
                 * Table avion (machinesa)
                 */
                $this->keys['vue_avions'] = 'macimmat';

                $this->alias_table["vue_avions"] = "machinesa";

                $this->field['machinesa']['macconstruc']['Name'] = 'Constructeur';
                $this->field['machinesa']['macmodele']['Name'] = 'Modèle';
                $this->field['machinesa']['macimmat']['Name'] = 'Immat';
                $this->field['machinesa']['numero_identification']['Name'] = "N° d'identification";
                $this->field['machinesa']['macnbhdv']['Name'] = 'Pré-heures';
                $this->field['machinesa']['macplaces']['Name'] = 'Places';
                $this->field['machinesa']['macrem']['Name'] = 'Remorqueur';
                $this->field['machinesa']['maprive']['Name'] = 'Privé';
                $this->field['machinesa']['actif']['Name'] = 'Actif';
                $this->field['machinesa']['maprix']['Name'] = 'Prix';
                $this->field['machinesa']['maprixdc']['Name'] = 'Prix DC';
                $this->field['machinesa']['maprixproprio']['Name'] = 'Prix Proprio';
                $this->field['machinesa']['vols']['Name'] = 'Vols';
                $this->field['machinesa']['fabrication']['Name'] = 'Mise en service';
                $this->field['machinesa']['autonomie_en_heures']['Name'] = 'Autonomie (h)';

                $this->field['machinesa']['macrem']['Subtype'] = 'boolean';
                $this->field['machinesa']['maprive']['Subtype'] = 'boolean';
                $this->field['machinesa']['actif']['Subtype'] = 'boolean';
                                $CI->lang->load('avion');
                                $horametre_units = $CI->lang->line('gvv_horametre_units');
                                if (!is_array($horametre_units) || !count($horametre_units)) {
                                        $horametre_units = array(
                                                0 => 'Decimal (1/100 h)',
                                                1 => 'Hours/minutes',
                                                2 => 'Tenths of hour (1/10 h)'
                                        );
                                }
                $this->field['machinesa']['horametre_mode']['Subtype'] = 'enumerate';
                                $this->field['machinesa']['horametre_mode']['Enumerate'] = $horametre_units;
                                $this->field['machinesa']['horametre_mode']['Attrs'] = array(
                                        'class' => 'big_select'
                                );

                $this->field['machinesa']['maprix']['Subtype'] = 'selector';
                $this->field['machinesa']['maprix']['Selector'] = 'produit_selector';
                $this->field['machinesa']['maprixdc']['Subtype'] = 'selector';
                $this->field['machinesa']['maprixdc']['Selector'] = 'produit_selector';
                $this->field['machinesa']['maprixproprio']['Subtype'] = 'selector';
                $this->field['machinesa']['maprixproprio']['Selector'] = 'produit_selector';

                $this->field['machinesa']['proprio']['Name'] = 'Propriétaire';
                $this->field['machinesa']['proprio']['Subtype'] = 'selector';
                $this->field['machinesa']['proprio']['Selector'] = 'owner_selector';

                $this->field['machinesa']['prix']['Name'] = 'Prix';

                /*
         * $this->field['machinesa']['vols']['Subtype'] = 'key';
         * $this->field['machinesa']['vols']['Action'] = 'membre/edit';
         * $this->field['machinesa']['vols']['Image'] = 'vols';
         */

                /**
                 * Table membre
                 */
                $this->field['membres']['mtelf']['Title'] = 'chiffres, espaces ou tirets';
                $this->field['membres']['mtelm']['Title'] = 'chiffres, espaces ou tirets';

                $this->field['membres']['m25ans']['Subtype'] = 'boolean';
                $this->field['membres']['ext']['Subtype'] = 'boolean';
                $this->field['membres']['actif']['Subtype'] = 'boolean';
                $this->field['membres']['exemption_solde']['Subtype'] = 'boolean';
                $this->field['membres']['exemption_solde']['Name'] = 'Exemption solde réservations';
                $this->field['membres']['nom_prenom']['Type'] = 'varchar';
                $this->field['membres']['memail']['Subtype'] = 'email';
                $this->field['membres']['memail']['Null'] = 'NO';
                $this->field['membres']['memail']['NullOnEdit'] = 'YES';
                $this->field['membres']['memailparent']['Subtype'] = 'email';
                $this->field['membres']['photo']['Subtype'] = 'upload_image';
                $this->field['membres']['signature_path']['Subtype'] = 'upload_image';
                $this->field['membres']['photo_with_badges']['Type'] = 'varchar';
                $this->field['membres']['photo_with_badges']['Name'] = 'Photo';


                $this->field['membres']['mnumero']['Type'] = 'int';
                $this->field['membres']['mnumero']['Name'] = 'N° membre';

                $this->field['membres']['inscription_date']['Type'] = 'date';
                $this->field['membres']['inscription_date']['Default'] = 'today';
                $this->field['membres']['validation_date']['Type'] = 'date';

                // membre_payeur: Member who should be charged for this member's flights
                $this->field['membres']['membre_payeur']['Subtype'] = 'selector';
                $this->field['membres']['membre_payeur']['Selector'] = 'membre_payeur_selector';
                $this->field['membres']['membre_payeur']['Title'] = 'Membre payeur';

                $this->field['membres']['comment']['Title'] = 'Information supplémentaire';

                $this->field['membres']['inst_glider']['Subtype'] = 'selector';
                $this->field['membres']['inst_glider']['Selector'] = 'inst_glider_selector';
                $this->field['membres']['inst_airplane']['Subtype'] = 'selector';
                $this->field['membres']['inst_airplane']['Selector'] = 'inst_airplane_selector';

                $this->field['membres']['categorie']['Subtype'] = 'enumerate';
                $this->field['membres']['categorie']['Enumerate'] = $this->CI->config->item('categories_pilote');

                /**
                 * Table planc
                 */
                $this->field['planc']['pcode']['Name'] = 'Code';
                $this->field['planc']['pdesc']['Name'] = 'Description';

                /**
                 * Table tarifs (historique de prix d'un produit — voir Table produits
                 * ci-dessous pour l'identité du produit)
                 */
                $this->field['tarifs']['prix']['Subtype'] = 'currency';
                $this->field['tarifs']['date']['Default'] = 'today';

                $this->field['vue_tarifs']['prix']['Subtype'] = 'currency';
                $this->field['vue_tarifs']['date']['Type'] = 'date';

                /**
                 * Table produits (identité du produit — reference, description, compte,
                 * club, is_cotisation, nb_personnes_max, public, type_ticket)
                 */
                $this->field['produits']['compte']['Subtype'] = 'selector';
                $this->field['produits']['compte']['Selector'] = 'compte_selector';

                $this->field['produits']['type_ticket']['Subtype'] = 'selector';
                $this->field['produits']['type_ticket']['Selector'] = 'ticket_selector';
                $this->field['produits']['type_ticket']['Default'] = '';

                $this->field['produits']['public']['Subtype'] = 'boolean';
                $this->field['produits']['is_cotisation']['Subtype'] = 'boolean';

                $this->field['produits']['nb_personnes_max']['Type'] = 'int';
                $this->field['produits']['nb_personnes_max']['Name'] = 'Nb max passagers';
                $this->field['produits']['nb_personnes_max']['Min'] = 1;
                $this->field['produits']['nb_personnes_max']['Default'] = 1;

                $this->field['vue_produits']['nom_compte']['Type'] = 'varchar';
                $this->field['vue_produits']['reference']['Type'] = 'varchar';
                $this->field['vue_produits']['description']['Type'] = 'varchar';
                $this->field['vue_produits']['public']['Subtype'] = 'boolean';
                $this->field['vue_produits']['is_cotisation']['Subtype'] = 'boolean';
                $this->field['vue_produits']['nb_personnes_max']['Type'] = 'int';
                $this->field['vue_produits']['nb_personnes_max']['Name'] = 'Nb max passagers';
                $this->field['vue_produits']['nb_personnes_max']['Min'] = 1;
                $this->field['vue_produits']['prix']['Subtype'] = 'currency';

                /**
                 * Table clotures
                 */
                $this->field['clotures']['id']['Type'] = 'int';
                $this->field['clotures']['id']['Subtype'] = 'key';
                $this->field['clotures']['date']['Name'] = 'Date de gel';
                $this->field['clotures']['date']['Type'] = 'date';
                $this->field['clotures']['description']['Name'] = 'Description';
                $this->field['clotures']['section']['Name'] = 'Section';
                $this->field['clotures']['section']['Subtype'] = 'selector';
                $this->field['clotures']['section']['Selector'] = 'section_selector';

                $this->field['vue_clotures']['id']['Type'] = 'int';
                $this->field['vue_clotures']['id']['Subtype'] = 'key';
                $this->field['vue_clotures']['date']['Name'] = 'Date de gel';
                $this->field['vue_clotures']['date']['Type'] = 'date';
                $this->field['vue_clotures']['description']['Name'] = 'Description';
                $this->field['vue_clotures']['section']['Name'] = 'Section';

                $this->db['default_fields']['vue_clotures'] = array(
                        'date',
                        'description'
                );

                /**
                 * Table terrains
                 */
                $this->keys['vue_terrains'] = 'oaci';

                /**
                 * Table tickets
                 */
                $this->field['tickets']['date']['Name'] = 'Date';
                $this->field['tickets']['quantite']['Name'] = 'Quantité';
                $this->field['tickets']['description']['Name'] = 'Description';
                $this->field['vue_tickets']['vol']['Name'] = 'Vol';
                $this->field['vue_tickets']['pilote']['Name'] = 'Pilote';
                $this->field['tickets']['pilote']['Subtype'] = 'selector';
                $this->field['tickets']['pilote']['Selector'] = 'pilote_selector';

                $this->field['vue_tickets']['type']['Name'] = 'Type';
                $this->field['vue_tickets']['nom']['Name'] = 'Type';
                $this->field['tickets']['type']['Subtype'] = 'selector';
                $this->field['tickets']['type']['Selector'] = 'ticket_selector';

                $this->field['vue_tickets']['pilote']['Subtype'] = 'key';
                $this->field['vue_tickets']['pilote']['Action'] = 'membre/edit';
                $this->field['vue_tickets']['pilote']['Image'] = 'pilote_image';
                $this->field['vue_tickets']['pilote']['RequiredRole'] = 'ca';
                $this->field['vue_tickets']['vol']['Subtype'] = 'key';
                $this->field['vue_tickets']['vol']['Action'] = 'vols_planeur/edit';
                $this->field['vue_tickets']['vol']['Image'] = 'vol_image';

                $this->field['vue_tickets']['type']['Subtype'] = 'selector';
                $this->field['vue_tickets']['type']['Selector'] = 'ticket_selector';

                $this->db['default_fields']['vue_tickets'] = array(
                        'date',
                        'pilote',
                        'quantite',
                        'type',
                        'description',
                        'vol'
                );

                $this->field['vue_solde_tickets']['pilote']['Name'] = 'Pilote';
                $this->field['vue_solde_tickets']['type']['Name'] = 'Tickets';
                $this->field['vue_solde_tickets']['solde']['Name'] = 'Solde';

                $this->field['vue_solde_tickets']['solde']['Type'] = 'int';

                $this->field['vue_solde_tickets']['pilote']['Subtype'] = 'key';
                $this->field['vue_solde_tickets']['pilote']['Action'] = 'tickets/view';
                $this->field['vue_solde_tickets']['pilote']['Image'] = 'nom_prenom';
                $this->field['vue_solde_tickets']['nom']['Name'] = 'Type';

                /**
                 * Vols avion
                 */
                $this->keys['vue_vols_avion'] = 'vaid';

                $this->field['vue_vols_avion']['vadate']['Name'] = 'Date';
                $this->field['vue_vols_avion']['vapilid']['Name'] = 'Pilote';
                $this->field['vue_vols_avion']['instructeur']['Name'] = 'Instruct';
                $this->field['vue_vols_avion']['vamacid']['Name'] = 'Immat';
                $this->field['vue_vols_avion']['vacdeb']['Name'] = 'Début';
                $this->field['vue_vols_avion']['vacdeb']['Subtype'] = 'horametre';
                $this->field['vue_vols_avion']['vacfin']['Name'] = 'Fin';
                $this->field['vue_vols_avion']['vacfin']['Subtype'] = 'horametre';
                $this->field['vue_vols_avion']['vaduree']['Name'] = 'Durée';
                $this->field['vue_vols_avion']['vaduree']['Subtype'] = 'centieme';
                $this->field['vue_vols_avion']['vahdeb']['Subtype'] = 'centieme';
                $this->field['vue_vols_avion']['vahfin']['Subtype'] = 'centieme';
                $this->field['vue_vols_avion']['vaatt']['Name'] = 'Att';
                $this->field['vue_vols_avion']['vaobs']['Name'] = 'Observations';
                $this->field['vue_vols_avion']['valieudeco']['Name'] = 'Lieu';
                $this->field['vue_vols_avion']['vacategorie']['Name'] = 'VI';
                $this->field['vue_vols_avion']['vacategorie']['Name'] = 'Catégorie';
                $this->field['vue_vols_avion']['vadc']['Name'] = 'DC';
                $this->field['vue_vols_avion']['prive']['Name'] = 'Prv';
                $this->field['vue_vols_avion']['m25ans']['Name'] = '-25';
                $this->field['vue_vols_avion']['essence']['Name'] = 'Ess';

                $this->field['volsa']['vadate']['Default'] = 'today';

                $this->field['volsa']['vacategorie']['Subtype'] = 'boolean';
                // Remplacement vpcategorie par catégories_vol_planeur
                $this->field['volsa']['vacategorie']['Subtype'] = 'enumerate';
                $this->field['volsa']['vacategorie']['Enumerate'] = $this->CI->config->item('categories_vol_avion');

                $this->field['volsa']['vadate']['Subtype'] = 'activity_date';
                $this->field['volsa']['vadc']['Subtype'] = 'boolean';
                $this->field['volsa']['vadc']['Default'] = 0;
                $this->field['volsa']['nuit']['Subtype'] = 'boolean';
                $this->field['volsa']['m25ans']['Subtype'] = 'boolean';
                $this->field['volsa']['vamacid']['Subtype'] = 'selector';
                $this->field['volsa']['vamacid']['Selector'] = 'machine_selector';
                $this->field['volsa']['vapilid']['Subtype'] = 'selector';
                $this->field['volsa']['vapilid']['Selector'] = 'pilote_selector';
                $this->field['volsa']['vainst']['Subtype'] = 'selector';
                $this->field['volsa']['vainst']['Selector'] = 'inst_selector';
                $this->field['volsa']['prive']['Subtype'] = 'boolean';
                $this->field['volsa']['payeur']['Subtype'] = 'selector';
                $this->field['volsa']['payeur']['Selector'] = 'payeur_selector';
                $this->field['volsa']['vaduree']['Subtype'] = 'centieme';

                $this->field['volsa']['pourcentage']['Subtype'] = 'enumerate';
                $this->field['volsa']['pourcentage']['Enumerate'] = array(
                        '0' => 0,
                        '50' => 50,
                        '100' => 100
                );

                $attrs = array(
                        'onChange' => "calcul()"
                );
                $this->field['volsa']['vacdeb']['Attrs'] = $attrs;
                $this->field['volsa']['vacfin']['Attrs'] = $attrs;
                $this->field['volsa']['vaduree']['Attrs'] = array(
                        'readonly' => "readonly"
                );

                $this->field['volsa']['reappro']['Subtype'] = 'enumerate';
                $this->field['volsa']['reappro']['Enumerate'] = $CI->lang->line("gvv_refueling");

                $this->field['volsa']['local']['Subtype'] = 'enumerate';
                $this->field['volsa']['local']['Enumerate'] = $CI->lang->line("gvv_navigation");

                $this->field['volsa']['valieudeco']['Subtype'] = 'selector';
                $this->field['volsa']['valieudeco']['Selector'] = 'terrains_selector';
                $this->field['volsa']['valieuatt']['Subtype'] = 'selector';
                $this->field['volsa']['valieuatt']['Selector'] = 'terrains_selector';

                $this->field['volsa']['vahdeb']['Subtype'] = 'time';
                $this->field['volsa']['vahfin']['Subtype'] = 'time';

                $this->field['vue_vols_avion']['vadate']['Type'] = 'date';

                $this->field['vue_vols_avion']['vapilid']['Subtype'] = 'key';
                $this->field['vue_vols_avion']['vapilid']['Action'] = 'membre/edit';
                $this->field['vue_vols_avion']['vapilid']['Image'] = 'pilote';
                $this->field['vue_vols_avion']['vapilid']['RequiredRole'] = 'ca';
                $this->field['vue_vols_avion']['vamacid']['Subtype'] = 'key';
                $this->field['vue_vols_avion']['vamacid']['Action'] = 'avion/edit';
                $this->field['vue_vols_avion']['vamacid']['RequiredRole'] = 'planchiste';

                $this->field['vue_vols_avion']['vacategorie']['Subtype'] = 'boolean';
                // Remplacement vpcategorie par catégories_vol_planeur
                $this->field['vue_vols_avion']['vacategorie']['Subtype'] = 'enumerate';
                $this->field['vue_vols_avion']['vacategorie']['Enumerate'] = $this->CI->config->item('categories_vol_avion_short');

                $this->field['vue_vols_avion']['vadc']['Subtype'] = 'boolean';
                $this->field['vue_vols_avion']['prive']['Subtype'] = 'boolean';
                $this->field['vue_vols_avion']['m25ans']['Subtype'] = 'boolean';

                $this->db['default_fields']['vue_vols_avion'] = array(
                        'vadate',
                        'vapilid',
                        'instructeur',
                        'vamacid',
                        'section_name',
                        'vacdeb',
                        'vacfin',
                        'vaduree',
                        'vaatt',
                        'vaobs',
                        'valieudeco',
                        'm25ans',
                        'vadc',
                        'vacategorie',
                        'prive',
                        'essence'
                );

                /**
                 * Vols planeur
                 */
                $this->keys['vue_vols_planeur'] = 'vpid';
                // $this->alias_table["vue_vols_planeur"] = "volsp";

                $this->field['vue_vols_planeur']['vpdate']['Type'] = 'date';
                $this->field['vue_vols_planeur']['vpcdeb']['Subtype'] = 'time';
                $this->field['vue_vols_planeur']['vpcfin']['Subtype'] = 'time';

                $this->field['vue_vols_planeur']['vpduree']['Subtype'] = 'minute';
                $this->field['vue_vols_planeur']['vpobs']['Type'] = 'varchar';

                $this->field['vue_vols_planeur']['vppilid']['Subtype'] = 'key';
                $this->field['vue_vols_planeur']['vppilid']['Action'] = 'membre/edit';
                $this->field['vue_vols_planeur']['vppilid']['Image'] = 'pilote';
                $this->field['vue_vols_planeur']['vppilid']['RequiredRole'] = 'ca';
                $this->field['vue_vols_planeur']['vpmacid']['Subtype'] = 'key';
                $this->field['vue_vols_planeur']['vpmacid']['Action'] = 'planeur/edit';
                $this->field['vue_vols_planeur']['vpmacid']['RequiredRole'] = 'planchiste';

                if ($this->CI->config->item('remorque_100eme')) {
                        $this->field['volsp']['vpaltrem']['Default'] = 10;
                }
                $this->field['volsp']['vpduree']['Attrs'] = array(
                        'readonly' => "readonly"
                );

                $this->field['volsp']['vpcategorie']['Subtype'] = 'boolean';
                $this->field['volsp']['vpdc']['Subtype'] = 'boolean';
                $this->field['volsp']['vpdc']['Default'] = 0;

                // Remplacement vpcategorie par catégories_vol_planeur
                $this->field['volsp']['vpcategorie']['Subtype'] = 'enumerate';
                $this->field['volsp']['vpcategorie']['Enumerate'] = $this->CI->config->item('categories_vol_planeur');

                $this->field['volsp']['vpticcolle']['Subtype'] = 'boolean';

                $this->field['vue_vols_planeur']['vpcategorie']['Subtype'] = 'boolean';
                // Remplacement vpcategorie par catégories_vol_planeur
                $this->field['vue_vols_planeur']['vpcategorie']['Subtype'] = 'enumerate';
                $this->field['vue_vols_planeur']['vpcategorie']['Enumerate'] = $this->CI->config->item('categories_vol_planeur_short');

                $this->field['vue_vols_planeur']['vpdc']['Subtype'] = 'boolean';
                $this->field['vue_vols_planeur']['prive']['Subtype'] = 'boolean';
                $this->field['vue_vols_planeur']['m25ans']['Subtype'] = 'boolean';

                $this->field['vue_vols_planeur']['vpautonome']['Subtype'] = 'enumerate';
                $this->field['vue_vols_planeur']['vpautonome']['Enumerate'] = $CI->lang->line("gvv_short_launch_type");

                $this->field['volsp']['vpautonome']['Subtype'] = 'enumerate';
                $this->field['volsp']['vpautonome']['Enumerate'] = $CI->lang->line("gvv_launch_type");

                $this->field['volsp']['vpdate']['Subtype'] = 'activity_date';
                $this->field['volsp']['vpduree']['Subtype'] = 'minute';
                $this->field['volsp']['vpcdeb']['Subtype'] = 'time';
                $this->field['volsp']['vpcfin']['Subtype'] = 'time';
                $this->field['volsp']['vpmacid']['Subtype'] = 'selector';
                $this->field['volsp']['vpmacid']['Selector'] = 'machine_selector';
                $this->field['volsp']['vppilid']['Subtype'] = 'selector';
                $this->field['volsp']['vppilid']['Selector'] = 'pilote_selector';
                $this->field['volsp']['vpinst']['Subtype'] = 'selector';
                $this->field['volsp']['vpinst']['Selector'] = 'inst_selector';
                $this->field['volsp']['vppassager']['Subtype'] = 'selector';
                $this->field['volsp']['vppassager']['Selector'] = 'pilote_selector';
                $this->field['volsp']['vptreuillard']['Subtype'] = 'selector';
                $this->field['volsp']['vptreuillard']['Selector'] = 'treuillard_selector';

                $this->field['volsp']['remorqueur']['Subtype'] = 'selector';
                $this->field['volsp']['remorqueur']['Selector'] = 'rem_selector';
                $this->field['volsp']['pilote_remorqueur']['Subtype'] = 'selector';
                $this->field['volsp']['pilote_remorqueur']['Selector'] = 'pilrem_selector';
                $this->field['volsp']['payeur']['Subtype'] = 'selector';
                $this->field['volsp']['payeur']['Selector'] = 'payeur_selector';
                $this->field['volsp']['treuillard']['Subtype'] = 'selector';
                $this->field['volsp']['treuillard']['Selector'] = 'treuillard_selector';

                $this->field['volsp']['pourcentage']['Subtype'] = 'enumerate';
                $this->field['volsp']['pourcentage']['Enumerate'] = array(
                        '0' => 0,
                        '50' => 50,
                        '100' => 100
                );

                $this->field['volsp']['vplieudeco']['Subtype'] = 'selector';
                $this->field['volsp']['vplieudeco']['Selector'] = 'terrains_selector';
                $this->field['volsp']['vplieuatt']['Subtype'] = 'selector';
                $this->field['volsp']['vplieuatt']['Selector'] = 'terrains_selector';

                $this->field['volsp']['reappro']['Subtype'] = 'enumerate';
                $this->field['volsp']['reappro']['Enumerate'] = $CI->lang->line("gvv_refueling");

                $this->db['default_fields']['vue_vols_planeur'] = array(
                        'vpdate',
                        'vpcdeb',
                        'vpduree',
                        'vpmacid',
                        'vppilid',
                        'instructeur',
                        'vpautonome',
                        'rem_id',
                        'vpaltrem',
                        'vpobs',
                        'vplieudeco',
                        'vpnbkm',
                        'm25ans',
                        'vpdc',
                        'prive',
                        'vpcategorie'

                );
                // 'vpcfin'

                /*
         *
         * vue pompes
         */

                $this->keys['vue_pompes'] = 'pid';

                $this->field['vue_pompes']['pdatemvt']['Name'] = 'Date';
                $this->field['vue_pompes']['ppilid']['Name'] = 'Utilisateur';
                $this->field['vue_pompes']['ppilid']['Subtype'] = 'key';
                $this->field['vue_pompes']['ppilid']['Action'] = 'membre/edit';
                $this->field['vue_pompes']['ppilid']['Image'] = 'utilisateur';
                $this->field['vue_pompes']['ppilid']['RequiredRole'] = 'ca';
                $this->field['vue_pompes']['pmacid']['Name'] = 'Appareil';
                $this->field['vue_pompes']['ptype']['Name'] = 'Type Mvt';
                $this->field['vue_pompes']['ptype']['Subtype'] = 'enumerate';
                $this->field['vue_pompes']['ptype']['Enumerate'] = $CI->lang->line("gvv_gas_operation");

                $this->field['vue_pompes']['pqte']['Name'] = 'QTE';
                $this->field['vue_pompes']['pprix']['Name'] = 'Prix';
                $this->field['vue_pompes']['pdesc']['Name'] = 'Description';

                $this->db['default_fields']['vue_pompes'] = array(
                        'pdatemvt',
                        'ppilid',
                        'pmacid',
                        'ptype',
                        'pqte',
                        'pprix',
                        'pdesc'
                );

                $this->field['pompes']['pdatemvt']['Default'] = 'today';
                $this->field['pompes']['ppilid']['Name'] = 'Facturer à';
                $this->field['pompes']['ppilid']['Subtype'] = 'selector';
                $this->field['pompes']['ppilid']['Selector'] = 'pilote_selector';
                $this->field['pompes']['pmacid']['Name'] = 'Immatriculation';
                $this->field['pompes']['pqte']['Name'] = 'Quantité';
                $this->field['pompes']['pqte']['Attrs'] = array(
                        'onChange' => "calculpompe()"
                );
                $this->field['pompes']['ptype']['Name'] = 'Type de mvt';
                $this->field['pompes']['ptype']['Subtype'] = 'enumerate';
                $this->field['pompes']['ptype']['Enumerate'] = $CI->lang->line("gvv_gas_operation");

                $this->field['pompes']['ppu']['Name'] = 'Tarif';
                $this->field['pompes']['ppu']['Subtype'] = 'selector';
                $this->field['pompes']['ppu']['Selector'] = 'prixu_selector';
                $this->field['pompes']['ppu']['Attrs'] = array(
                        'onChange' => "calculpompe()"
                );

                $this->field['pompes']['pprix']['Name'] = 'Montant';
                $this->field['pompes']['pprix']['Attrs'] = array(
                        'readonly' => "readonly"
                );
                $this->field['pompes']['pprix']['Name'] = 'Montant';
                $this->field['pompes']['pdesc']['Name'] = 'Commentaires';

                /*
                * Facturation, ce n'est pas vraiment une table mais on fait comme si
                * pour pouvoir bénéficier des routines associées
                */
                $fields = array(
                        'rem',
                        'remex',
                        'rem_100m',
                        'rem_bas',
                        'treuille',
                        'forfait_id',
                        'via1p',
                        'via2p',
                        'via3p',
                        'vip',
                        'essexte',
                        'essbase',
                        'essaces'
                );
                $this->fields['facturation'] = $fields;
                $this->field['facturation']['payeur_non_pilote']['Type'] = 'int';
                $this->field['facturation']['payeur_non_pilote']['Subtype'] = 'boolean';
                $this->field['facturation']['gestion_pompes']['Type'] = 'int';
                $this->field['facturation']['gestion_pompes']['Subtype'] = 'boolean';
                $this->field['facturation']['partage']['Type'] = 'int';
                $this->field['facturation']['partage']['Subtype'] = 'boolean';
                $this->field['facturation']['remorque_100eme']['Type'] = 'int';
                $this->field['facturation']['remorque_100eme']['Subtype'] = 'boolean';
                $this->field['facturation']['date_gel']['Type'] = 'date';

                $this->field['facturation']['payeur_non_pilote']['Comment'] = $CI->lang->line("gvv_comment_billed_to");
                $this->field['facturation']['partage']['Comment'] = $CI->lang->line("gvv_comment_sharing");
                $this->field['facturation']['gestion_pompes']['Comment'] = $CI->lang->line("gvv_comment_gas_station");
                $this->field['facturation']['remorque_100eme']['Comment'] = $CI->lang->line("gvv_comment_towin100");
                $this->field['facturation']['date_gel']['Comment'] = $CI->lang->line("gvv_comment_freeze");

                /**
                 * Attachments
                 */
                $this->field['attachments']['file']['Subtype'] = 'loader';
                $this->field['attachments']['file']['Subtype'] = 'upload_image';
                $this->field['vue_attachments']['file']['Subtype'] = 'upload_image';
                $this->field['vue_attachments']['section']['Name'] = 'Section';


                /**
                 * Rôles par section
                 */
                $this->field['user_roles_per_section']['types_roles_id']['Subtype'] = 'selector';
                $this->field['user_roles_per_section']['types_roles_id']['Selector'] = 'role_selector';

                $this->field['user_roles_per_section']['section_id']['Subtype'] = 'selector';
                $this->field['user_roles_per_section']['section_id']['Selector'] = 'section_selector';

                $this->field['user_roles_per_section']['user_id']['Subtype'] = 'selector';
                $this->field['user_roles_per_section']['user_id']['Selector'] = 'user_selector';


                /**
                 * Table sections
                 */
                $this->field['sections']['id']['Type'] = 'int';
                $this->field['sections']['id']['Subtype'] = 'key';
                $this->field['sections']['nom']['Name'] = 'Nom';
                $this->field['sections']['description']['Name'] = 'Description';
                $this->field['sections']['acronyme']['Name'] = 'Acronyme';
                $this->field['sections']['couleur']['Name'] = 'Couleur';
                $this->field['sections']['couleur']['Subtype'] = 'color';
                $this->field['sections']['ordre_affichage']['Name'] = 'Ordre d\'affichage';
                $this->field['sections']['ordre_affichage']['Type'] = 'int';

                $this->field['sections']['gestion_planeurs']['Name']    = $CI->lang->line('gvv_sections_field_gestion_planeurs');
                $this->field['sections']['gestion_planeurs']['Type']    = 'int';
                $this->field['sections']['gestion_planeurs']['Subtype'] = 'boolean';

                $this->field['sections']['gestion_avions']['Name']    = $CI->lang->line('gvv_sections_field_gestion_avions');
                $this->field['sections']['gestion_avions']['Type']    = 'int';
                $this->field['sections']['gestion_avions']['Subtype'] = 'boolean';

                $this->field['sections']['libelle_menu_avions']['Name'] = $CI->lang->line('gvv_sections_field_libelle_menu_avions');

                $this->field['sections']['show_presences']['Name']    = $CI->lang->line('gvv_sections_field_show_presences');
                $this->field['sections']['show_presences']['Type']    = 'int';
                $this->field['sections']['show_presences']['Subtype'] = 'boolean';

                $this->field['sections']['has_bar']['Name']    = $CI->lang->line('gvv_sections_field_has_bar');
                $this->field['sections']['has_bar']['Type']    = 'int';
                $this->field['sections']['has_bar']['Subtype'] = 'boolean';

                $this->field['sections']['bar_account_id']['Name']    = $CI->lang->line('gvv_sections_field_bar_account_id');
                $this->field['sections']['bar_account_id']['Type']    = 'int';
                $this->field['sections']['bar_account_id']['Subtype'] = 'selector';
                $this->field['sections']['bar_account_id']['Selector'] = 'bar_compte_selector';

                $this->field['sections']['show_on_member_card']['Name']    = $CI->lang->line('gvv_sections_field_show_on_member_card');
                $this->field['sections']['show_on_member_card']['Type']    = 'int';
                $this->field['sections']['show_on_member_card']['Subtype'] = 'boolean';

                $this->field['sections']['licence_type']['Name']    = $CI->lang->line('gvv_sections_field_licence_type');
                $this->field['sections']['licence_type']['Type']    = 'int';
                $this->field['sections']['licence_type']['Subtype'] = 'selector';
                $this->field['sections']['licence_type']['Selector'] = 'licence_type_selector';

                $this->field['sections']['reservation_reminders_enabled']['Name']    = $CI->lang->line('gvv_sections_field_reservation_reminders_enabled');
                $this->field['sections']['reservation_reminders_enabled']['Type']    = 'int';
                $this->field['sections']['reservation_reminders_enabled']['Subtype'] = 'boolean';

                /**
                 * Vue sections
                 */
                $this->field['vue_sections']['id']['Type'] = 'int';
                $this->field['vue_sections']['id']['Subtype'] = 'key';
                $this->field['vue_sections']['nom']['Name'] = 'Nom';
                $this->field['vue_sections']['description']['Name'] = 'Description';
                $this->field['vue_sections']['acronyme']['Name'] = 'Acronyme';
                $this->field['vue_sections']['couleur']['Name'] = 'Couleur';
                $this->field['vue_sections']['couleur']['Subtype'] = 'color';
                $this->field['vue_sections']['ordre_affichage']['Name'] = 'Ordre d\'affichage';
                $this->field['vue_sections']['ordre_affichage']['Type'] = 'int';

                $this->field['vue_sections']['gestion_planeurs']['Name']    = $CI->lang->line('gvv_sections_field_gestion_planeurs');
                $this->field['vue_sections']['gestion_planeurs']['Subtype'] = 'boolean';

                $this->field['vue_sections']['gestion_avions']['Name']    = $CI->lang->line('gvv_sections_field_gestion_avions');
                $this->field['vue_sections']['gestion_avions']['Subtype'] = 'boolean';

                $this->field['vue_sections']['libelle_menu_avions']['Name'] = $CI->lang->line('gvv_sections_field_libelle_menu_avions');

                $this->field['vue_sections']['show_presences']['Name']    = $CI->lang->line('gvv_sections_field_show_presences');
                $this->field['vue_sections']['show_presences']['Subtype'] = 'boolean';

                $this->field['vue_sections']['show_on_member_card']['Name']    = $CI->lang->line('gvv_sections_field_show_on_member_card');
                $this->field['vue_sections']['show_on_member_card']['Subtype'] = 'boolean';

                $this->field['vue_sections']['reservation_reminders_enabled']['Name']    = $CI->lang->line('gvv_sections_field_reservation_reminders_enabled');
                $this->field['vue_sections']['reservation_reminders_enabled']['Subtype'] = 'boolean';

                /**
                 * Document types (archivage documentaire)
                 */
                $this->field['document_types']['id']['Type'] = 'int';
                $this->field['document_types']['id']['Subtype'] = 'key';
                $this->field['document_types']['code']['Name'] = 'Code';
                $this->field['document_types']['name']['Name'] = 'Nom';
                $this->field['document_types']['section_id']['Name'] = 'Section';
                $this->field['document_types']['section_id']['Subtype'] = 'selector';
                $this->field['document_types']['section_id']['Selector'] = 'section_selector_with_null';
                $this->field['document_types']['scope']['Name'] = 'Portee';
                $this->field['document_types']['scope']['Subtype'] = 'enumerate';
                $this->field['document_types']['scope']['Enumerate'] = array(
                    'pilot' => 'Pilote',
                    'section' => 'Section',
                    'club' => 'Club'
                );
                $this->field['document_types']['required']['Name'] = 'Obligatoire';
                $this->field['document_types']['required']['Subtype'] = 'checkbox';
                $this->field['document_types']['required_role_id']['Name'] = 'Obligatoire seulement pour le rôle';
                $this->field['document_types']['required_role_id']['Subtype'] = 'selector';
                $this->field['document_types']['required_role_id']['Selector'] = 'role_selector_with_null';
                $this->field['document_types']['has_expiration']['Name'] = 'Avec expiration';
                $this->field['document_types']['has_expiration']['Subtype'] = 'checkbox';
                $this->field['document_types']['storage_by_year']['Name'] = 'Stockage par annee';
                $this->field['document_types']['storage_by_year']['Subtype'] = 'checkbox';
                $this->field['document_types']['alert_days_before']['Name'] = 'Alerte (jours)';
                $this->field['document_types']['alert_days_before']['Type'] = 'int';
                $this->field['document_types']['alarm_enabled']['Name'] = 'Alarmes possibles';
                $this->field['document_types']['alarm_enabled']['Subtype'] = 'checkbox';
                $this->field['document_types']['active']['Name'] = 'Actif';
                $this->field['document_types']['active']['Subtype'] = 'checkbox';
                $this->field['document_types']['is_private']['Name'] = 'Confidentiel';
                $this->field['document_types']['is_private']['Subtype'] = 'checkbox';
                $this->field['document_types']['display_order']['Name'] = 'Ordre';
                $this->field['document_types']['display_order']['Type'] = 'int';

                /**
                 * Vue document types
                 */
                $this->field['vue_document_types']['id']['Type'] = 'int';
                $this->field['vue_document_types']['id']['Subtype'] = 'key';
                $this->field['vue_document_types']['code']['Name'] = 'Code';
                $this->field['vue_document_types']['name']['Name'] = 'Nom';
                $this->field['vue_document_types']['section_name']['Name'] = 'Section';
                $this->field['vue_document_types']['scope']['Name'] = 'Portee';
                $this->field['vue_document_types']['required']['Name'] = 'Obligatoire';
                $this->field['vue_document_types']['required']['Subtype'] = 'toggle';
                $this->field['vue_document_types']['required']['ToggleUrl'] = 'document_types/ajax_toggle';
                $this->field['vue_document_types']['has_expiration']['Name'] = 'Expiration';
                $this->field['vue_document_types']['has_expiration']['Subtype'] = 'toggle';
                $this->field['vue_document_types']['has_expiration']['ToggleUrl'] = 'document_types/ajax_toggle';
                $this->field['vue_document_types']['alert_days_before']['Name'] = 'Alerte (jours)';
                $this->field['vue_document_types']['alarm_enabled']['Name'] = 'Alarmes';
                $this->field['vue_document_types']['alarm_enabled']['Subtype'] = 'toggle';
                $this->field['vue_document_types']['alarm_enabled']['ToggleUrl'] = 'document_types/ajax_toggle';
                $this->field['vue_document_types']['active']['Name'] = 'Actif';
                $this->field['vue_document_types']['active']['Subtype'] = 'toggle';
                $this->field['vue_document_types']['active']['ToggleUrl'] = 'document_types/ajax_toggle';
                $this->field['vue_document_types']['display_order']['Name'] = 'Ordre';

                /**
                 * Historique des modifications de la page Configuration (parametres_history).
                 * Les lignes sont préparées par le contrôleur parametres : valeurs déjà
                 * échappées, bouton de retour arrière en HTML. Libellés traduits par
                 * gvv_vue_parametres_history_short_field_* (parametres_lang.php).
                 */
                $this->field['vue_parametres_history']['id']['Type'] = 'int';
                $this->field['vue_parametres_history']['id']['Subtype'] = 'key';
                foreach (array('date', 'auteur', 'parametre', 'action', 'ancienne', 'nouvelle', 'retour') as $f) {
                        $this->field['vue_parametres_history'][$f]['Type'] = 'varchar';
                }

                /**
                 * Archived documents (archivage documentaire)
                 */
                $this->field['archived_documents']['id']['Type'] = 'int';
                $this->field['archived_documents']['id']['Subtype'] = 'key';
                $this->field['archived_documents']['document_type_id']['Name'] = 'Type';
                $this->field['archived_documents']['document_type_id']['Subtype'] = 'selector';
                $this->field['archived_documents']['document_type_id']['Selector'] = 'type_selector';
                $this->field['archived_documents']['pilot_login']['Name'] = 'Pilote';
                $this->field['archived_documents']['pilot_login']['Subtype'] = 'selector';
                $this->field['archived_documents']['pilot_login']['Selector'] = 'pilote_selector';
                $this->field['archived_documents']['section_id']['Name'] = 'Section';
                $this->field['archived_documents']['section_id']['Subtype'] = 'selector';
                $this->field['archived_documents']['section_id']['Selector'] = 'section_selector_with_null';
                $this->field['archived_documents']['file_path']['Name'] = 'Fichier';
                $this->field['archived_documents']['original_filename']['Name'] = 'Nom fichier';
                $this->field['archived_documents']['description']['Name'] = 'Description';
                $this->field['archived_documents']['uploaded_by']['Name'] = 'Depose par';
                $this->field['archived_documents']['uploaded_at']['Name'] = 'Date depot';
                $this->field['archived_documents']['uploaded_at']['Type'] = 'datetime';
                $this->field['archived_documents']['valid_from']['Name'] = 'Valide depuis';
                $this->field['archived_documents']['valid_from']['Type'] = 'date';
                $this->field['archived_documents']['valid_until']['Name'] = 'Valide jusqu\'au';
                $this->field['archived_documents']['valid_until']['Type'] = 'date';
                $this->field['archived_documents']['alarm_disabled']['Name'] = 'Alerte desactivee';
                $this->field['archived_documents']['alarm_disabled']['Subtype'] = 'checkbox';
                $this->field['archived_documents']['is_current_version']['Name'] = 'Version courante';
                $this->field['archived_documents']['is_current_version']['Subtype'] = 'checkbox';
                $this->field['archived_documents']['file_size']['Name'] = 'Taille';
                $this->field['archived_documents']['file_size']['Type'] = 'int';
                $this->field['archived_documents']['mime_type']['Name'] = 'Type MIME';

                /**
                 * Vue archived documents
                 */
                $this->field['vue_archived_documents']['id']['Type'] = 'int';
                $this->field['vue_archived_documents']['id']['Subtype'] = 'key';
                $this->field['vue_archived_documents']['type_name']['Name'] = 'Type';
                $this->field['vue_archived_documents']['pilot_login']['Name'] = 'Pilote';
                $this->field['vue_archived_documents']['pilot_nom']['Name'] = 'Nom';
                $this->field['vue_archived_documents']['pilot_prenom']['Name'] = 'Prenom';
                $this->field['vue_archived_documents']['section_name']['Name'] = 'Section';
                $this->field['vue_archived_documents']['original_filename']['Name'] = 'Fichier';
                $this->field['vue_archived_documents']['description']['Name'] = 'Description';
                $this->field['vue_archived_documents']['uploaded_at']['Name'] = 'Date depot';
                $this->field['vue_archived_documents']['uploaded_at']['Type'] = 'datetime';
                $this->field['vue_archived_documents']['valid_from']['Name'] = 'Valide depuis';
                $this->field['vue_archived_documents']['valid_from']['Type'] = 'date';
                $this->field['vue_archived_documents']['valid_until']['Name'] = 'Valide jusqu\'au';
                $this->field['vue_archived_documents']['valid_until']['Type'] = 'date';
                $this->field['vue_archived_documents']['expiration_status']['Name'] = 'Statut';
                $this->field['vue_archived_documents']['alarm_disabled']['Name'] = 'Alerte desactivee';
                $this->field['vue_archived_documents']['alarm_disabled']['Subtype'] = 'checkbox';

                /**
                 * Messages du jour (MOTD)
                 */
                $CI->lang->load('motd');

                $this->field['motd_messages']['id']['Type'] = 'int';
                $this->field['motd_messages']['id']['Subtype'] = 'key';

                $this->field['motd_messages']['title']['Name'] = $CI->lang->line('motd_field_title');
                // Force a single-line input: the DB column is VARCHAR(255) but
                // the generic renderer switches to a textarea above 128 chars.
                $this->field['motd_messages']['title']['Type'] = 'varchar(128)';

                $this->field['motd_messages']['content']['Name'] = $CI->lang->line('motd_field_content');
                $this->field['motd_messages']['content']['Type'] = 'varchar(4000)';

                $this->field['motd_messages']['level']['Name'] = $CI->lang->line('motd_field_level');
                $this->field['motd_messages']['level']['Subtype'] = 'enumerate';
                $this->field['motd_messages']['level']['Enumerate'] = array(
                    'urgent' => $CI->lang->line('motd_level_urgent'),
                    'important' => $CI->lang->line('motd_level_important'),
                    'info' => $CI->lang->line('motd_level_info'),
                    'alerte' => $CI->lang->line('motd_level_alerte'),
                );

                $this->field['motd_messages']['start_date']['Name'] = $CI->lang->line('motd_field_start_date');
                $this->field['motd_messages']['start_date']['Type'] = 'date';

                $this->field['motd_messages']['end_date']['Name'] = $CI->lang->line('motd_field_end_date');
                $this->field['motd_messages']['end_date']['Type'] = 'date';

                $this->field['motd_messages']['target_type']['Name'] = $CI->lang->line('motd_field_target_type');
                $this->field['motd_messages']['target_type']['Subtype'] = 'enumerate';
                $this->field['motd_messages']['target_type']['Enumerate'] = array(
                    'all' => $CI->lang->line('motd_target_all'),
                    'list' => $CI->lang->line('motd_target_list'),
                    'user' => $CI->lang->line('motd_target_user'),
                );

                $this->field['motd_messages']['target_list_id']['Name'] = $CI->lang->line('motd_field_target_list_id');
                $this->field['motd_messages']['target_list_id']['Subtype'] = 'selector';
                $this->field['motd_messages']['target_list_id']['Selector'] = 'motd_list_selector';

                $this->field['motd_messages']['target_user_login']['Name'] = $CI->lang->line('motd_field_target_user_login');
                $this->field['motd_messages']['target_user_login']['Subtype'] = 'selector';
                $this->field['motd_messages']['target_user_login']['Selector'] = 'motd_user_selector';

                /**
                 * Vue motd_messages (liste admin)
                 */
                $this->field['vue_motd_messages']['id']['Type'] = 'int';
                $this->field['vue_motd_messages']['id']['Subtype'] = 'key';
                $this->field['vue_motd_messages']['title']['Name'] = $CI->lang->line('motd_field_title');
                $this->field['vue_motd_messages']['level']['Name'] = $CI->lang->line('motd_field_level');
                $this->field['vue_motd_messages']['start_date']['Name'] = $CI->lang->line('motd_field_start_date');
                $this->field['vue_motd_messages']['start_date']['Type'] = 'date';
                $this->field['vue_motd_messages']['end_date']['Name'] = $CI->lang->line('motd_field_end_date');
                $this->field['vue_motd_messages']['end_date']['Type'] = 'date';
                $this->field['vue_motd_messages']['target_label']['Name'] = $CI->lang->line('motd_field_target_type');
                $this->field['vue_motd_messages']['origin']['Name'] = $CI->lang->line('motd_field_origin');
                $this->field['vue_motd_messages']['recipient_count']['Name'] = $CI->lang->line('motd_field_recipient_count');
                $this->field['vue_motd_messages']['recipient_count']['Type'] = 'int';
                $this->field['vue_motd_messages']['acknowledged_count']['Name'] = $CI->lang->line('motd_field_acknowledged_count');
                $this->field['vue_motd_messages']['acknowledged_count']['Type'] = 'int';

                /**
                 * Acceptance Items - Elements a faire accepter
                 */
                $this->field['acceptance_items']['id']['Type'] = 'int';
                $this->field['acceptance_items']['id']['Subtype'] = 'key';
                $this->field['acceptance_items']['title']['Name'] = $CI->lang->line('acceptance_title');
                $this->field['acceptance_items']['description']['Name'] = $CI->lang->line('acceptance_description');
                $this->field['acceptance_items']['description']['Subtype'] = 'textarea';
                $this->field['acceptance_items']['category']['Name'] = $CI->lang->line('acceptance_category');
                $this->field['acceptance_items']['category']['Subtype'] = 'enumerate';
                $this->field['acceptance_items']['category']['Enumerate'] = array(
                    'document' => $CI->lang->line('acceptance_category_document'),
                    'formation' => $CI->lang->line('acceptance_category_formation'),
                    'controle' => $CI->lang->line('acceptance_category_controle'),
                    'briefing' => $CI->lang->line('acceptance_category_briefing'),
                    'autorisation' => $CI->lang->line('acceptance_category_autorisation')
                );
                $this->field['acceptance_items']['pdf_path']['Name'] = $CI->lang->line('acceptance_pdf_path');
                $this->field['acceptance_items']['archived_document_id']['Name'] = $CI->lang->line('acceptance_archived_document');
                $this->field['acceptance_items']['archived_document_id']['Type'] = 'int';
                $this->field['acceptance_items']['target_type']['Name'] = $CI->lang->line('acceptance_target_type');
                $this->field['acceptance_items']['target_type']['Subtype'] = 'enumerate';
                $this->field['acceptance_items']['target_type']['Enumerate'] = array(
                    'internal' => $CI->lang->line('acceptance_target_type_internal'),
                    'external' => $CI->lang->line('acceptance_target_type_external')
                );
                $this->field['acceptance_items']['version_date']['Name'] = $CI->lang->line('acceptance_version_date');
                $this->field['acceptance_items']['version_date']['Type'] = 'date';
                $this->field['acceptance_items']['mandatory_level']['Name'] = $CI->lang->line('acceptance_mandatory');
                $this->field['acceptance_items']['mandatory_level']['Subtype'] = 'enumerate';
                $this->field['acceptance_items']['mandatory_level']['Enumerate'] = array(
                    'optional' => $CI->lang->line('acceptance_mandatory_optional'),
                    'mandatory_soft' => $CI->lang->line('acceptance_mandatory_soft'),
                    'mandatory_hard' => $CI->lang->line('acceptance_mandatory_hard')
                );
                $this->field['acceptance_items']['deadline']['Name'] = $CI->lang->line('acceptance_deadline');
                $this->field['acceptance_items']['deadline']['Type'] = 'date';
                $this->field['acceptance_items']['dual_validation']['Name'] = $CI->lang->line('acceptance_dual_validation');
                $this->field['acceptance_items']['dual_validation']['Subtype'] = 'checkbox';
                $this->field['acceptance_items']['role_1']['Name'] = $CI->lang->line('acceptance_role_1');
                $this->field['acceptance_items']['role_2']['Name'] = $CI->lang->line('acceptance_role_2');
                $this->field['acceptance_items']['target_roles']['Name'] = $CI->lang->line('acceptance_target_roles');
                $this->field['acceptance_items']['target_user_login']['Name'] = $CI->lang->line('acceptance_target_user_login');
                $this->field['acceptance_items']['target_user_login']['Subtype'] = 'selector';
                $this->field['acceptance_items']['target_user_login']['Selector'] = 'acceptance_target_user_selector';
                $this->field['acceptance_items']['active']['Name'] = $CI->lang->line('acceptance_active');
                $this->field['acceptance_items']['active']['Subtype'] = 'boolean';
                $this->field['acceptance_items']['created_by']['Name'] = $CI->lang->line('acceptance_created_by');
                $this->field['acceptance_items']['created_at']['Name'] = $CI->lang->line('acceptance_created_at');
                $this->field['acceptance_items']['created_at']['Type'] = 'datetime';
                $this->field['acceptance_items']['updated_at']['Name'] = $CI->lang->line('acceptance_updated_at');
                $this->field['acceptance_items']['updated_at']['Type'] = 'datetime';

                /**
                 * Vue Acceptance Items
                 */
                $this->field['vue_acceptance_items']['id']['Type'] = 'int';
                $this->field['vue_acceptance_items']['id']['Subtype'] = 'key';
                $this->field['vue_acceptance_items']['title']['Name'] = $CI->lang->line('acceptance_title');
                $this->field['vue_acceptance_items']['description']['Name'] = $CI->lang->line('acceptance_description');
                $this->field['vue_acceptance_items']['description']['Subtype'] = 'textarea';
                $this->field['vue_acceptance_items']['category']['Name'] = $CI->lang->line('acceptance_category');
                $this->field['vue_acceptance_items']['target_type']['Name'] = $CI->lang->line('acceptance_target_type');
                $this->field['vue_acceptance_items']['mandatory_level']['Name'] = $CI->lang->line('acceptance_mandatory');
                $this->field['vue_acceptance_items']['mandatory_level']['Subtype'] = 'enumerate';
                $this->field['vue_acceptance_items']['mandatory_level']['Enumerate'] = array(
                    'optional' => $CI->lang->line('acceptance_mandatory_optional'),
                    'mandatory_soft' => $CI->lang->line('acceptance_mandatory_soft'),
                    'mandatory_hard' => $CI->lang->line('acceptance_mandatory_hard')
                );
                $this->field['vue_acceptance_items']['deadline']['Name'] = $CI->lang->line('acceptance_deadline');
                $this->field['vue_acceptance_items']['deadline']['Type'] = 'date';
                $this->field['vue_acceptance_items']['active']['Name'] = $CI->lang->line('acceptance_active');
                $this->field['vue_acceptance_items']['active']['Subtype'] = 'boolean';
                $this->field['vue_acceptance_items']['created_by_name']['Name'] = $CI->lang->line('acceptance_created_by');

                $this->db['default_fields']['vue_acceptance_items'] = array(
                    'title', 'category', 'target_type', 'mandatory_level', 'deadline', 'active', 'created_by_name'
                );

                /**
                 * Acceptance Records - Enregistrements acceptation/refus
                 */
                $this->field['acceptance_records']['id']['Type'] = 'int';
                $this->field['acceptance_records']['id']['Subtype'] = 'key';
                $this->field['acceptance_records']['item_id']['Name'] = $CI->lang->line('acceptance_item');
                $this->field['acceptance_records']['item_id']['Subtype'] = 'selector';
                $this->field['acceptance_records']['item_id']['Selector'] = 'acceptance_item_selector';
                $this->field['acceptance_records']['user_login']['Name'] = $CI->lang->line('acceptance_user');
                $this->field['acceptance_records']['user_login']['Subtype'] = 'selector';
                $this->field['acceptance_records']['user_login']['Selector'] = 'pilote_selector';
                $this->field['acceptance_records']['external_name']['Name'] = $CI->lang->line('acceptance_external_name');
                $this->field['acceptance_records']['status']['Name'] = $CI->lang->line('acceptance_status');
                $this->field['acceptance_records']['status']['Subtype'] = 'enumerate';
                $this->field['acceptance_records']['status']['Enumerate'] = array(
                    'pending' => $CI->lang->line('acceptance_status_pending'),
                    'accepted' => $CI->lang->line('acceptance_status_accepted'),
                    'refused' => $CI->lang->line('acceptance_status_refused')
                );
                $this->field['acceptance_records']['validation_role']['Name'] = $CI->lang->line('acceptance_validation_role');
                $this->field['acceptance_records']['formula_text']['Name'] = $CI->lang->line('acceptance_formula');
                $this->field['acceptance_records']['acted_at']['Name'] = $CI->lang->line('acceptance_acted_at');
                $this->field['acceptance_records']['acted_at']['Type'] = 'datetime';
                $this->field['acceptance_records']['created_at']['Name'] = $CI->lang->line('acceptance_created_at');
                $this->field['acceptance_records']['created_at']['Type'] = 'datetime';
                $this->field['acceptance_records']['initiated_by']['Name'] = $CI->lang->line('acceptance_initiated_by');
                $this->field['acceptance_records']['signature_mode']['Name'] = $CI->lang->line('acceptance_signature_mode');
                $this->field['acceptance_records']['signature_mode']['Subtype'] = 'enumerate';
                $this->field['acceptance_records']['signature_mode']['Enumerate'] = array(
                    'direct' => $CI->lang->line('acceptance_mode_direct'),
                    'link' => $CI->lang->line('acceptance_mode_link'),
                    'qrcode' => $CI->lang->line('acceptance_mode_qrcode'),
                    'paper' => $CI->lang->line('acceptance_mode_paper')
                );
                $this->field['acceptance_records']['linked_pilot_login']['Name'] = $CI->lang->line('acceptance_linked_pilot');
                $this->field['acceptance_records']['linked_pilot_login']['Subtype'] = 'selector';
                $this->field['acceptance_records']['linked_pilot_login']['Selector'] = 'pilote_selector';
                $this->field['acceptance_records']['linked_by']['Name'] = $CI->lang->line('acceptance_linked_by');
                $this->field['acceptance_records']['linked_at']['Name'] = $CI->lang->line('acceptance_linked_at');
                $this->field['acceptance_records']['linked_at']['Type'] = 'datetime';

                /**
                 * Vue Acceptance Records
                 */
                $this->field['vue_acceptance_records']['id']['Type'] = 'int';
                $this->field['vue_acceptance_records']['id']['Subtype'] = 'key';
                $this->field['vue_acceptance_records']['item_title']['Name'] = $CI->lang->line('acceptance_item');
                $this->field['vue_acceptance_records']['user_login']['Name'] = $CI->lang->line('acceptance_user');
                $this->field['vue_acceptance_records']['pilot_nom']['Name'] = 'Nom';
                $this->field['vue_acceptance_records']['pilot_prenom']['Name'] = 'Prenom';
                $this->field['vue_acceptance_records']['status']['Name'] = $CI->lang->line('acceptance_status');
                $this->field['vue_acceptance_records']['acted_at']['Name'] = $CI->lang->line('acceptance_acted_at');
                $this->field['vue_acceptance_records']['acted_at']['Type'] = 'datetime';
                $this->field['vue_acceptance_records']['created_at']['Name'] = $CI->lang->line('acceptance_created_at');
                $this->field['vue_acceptance_records']['created_at']['Type'] = 'datetime';

                $this->db['default_fields']['vue_acceptance_records'] = array(
                    'item_title', 'user_login', 'pilot_nom', 'pilot_prenom', 'status', 'acted_at'
                );

                /**
                 * Acceptance Signatures - Signatures externes
                 */
                $this->field['acceptance_signatures']['id']['Type'] = 'int';
                $this->field['acceptance_signatures']['id']['Subtype'] = 'key';
                $this->field['acceptance_signatures']['record_id']['Name'] = $CI->lang->line('acceptance_item');
                $this->field['acceptance_signatures']['signer_first_name']['Name'] = $CI->lang->line('acceptance_signer_first_name');
                $this->field['acceptance_signatures']['signer_last_name']['Name'] = $CI->lang->line('acceptance_signer_last_name');
                $this->field['acceptance_signatures']['signer_quality']['Name'] = $CI->lang->line('acceptance_signer_quality');
                $this->field['acceptance_signatures']['beneficiary_first_name']['Name'] = $CI->lang->line('acceptance_beneficiary_first_name');
                $this->field['acceptance_signatures']['beneficiary_last_name']['Name'] = $CI->lang->line('acceptance_beneficiary_last_name');
                $this->field['acceptance_signatures']['signature_type']['Name'] = $CI->lang->line('acceptance_signature_type');
                $this->field['acceptance_signatures']['signature_type']['Subtype'] = 'enumerate';
                $this->field['acceptance_signatures']['signature_type']['Enumerate'] = array(
                    'tactile' => $CI->lang->line('acceptance_signature_tactile'),
                    'upload' => $CI->lang->line('acceptance_signature_upload')
                );
                $this->field['acceptance_signatures']['file_path']['Name'] = $CI->lang->line('acceptance_pdf_path');
                $this->field['acceptance_signatures']['signed_at']['Name'] = $CI->lang->line('acceptance_signed_at');
                $this->field['acceptance_signatures']['signed_at']['Type'] = 'datetime';
                $this->field['acceptance_signatures']['pilot_attestation']['Name'] = $CI->lang->line('acceptance_pilot_attestation');
                $this->field['acceptance_signatures']['pilot_attestation']['Subtype'] = 'checkbox';

                /**
                 * Acceptance Tokens - Liens temporaires
                 */
                $this->field['acceptance_tokens']['id']['Type'] = 'int';
                $this->field['acceptance_tokens']['id']['Subtype'] = 'key';
                $this->field['acceptance_tokens']['token']['Name'] = $CI->lang->line('acceptance_token');
                $this->field['acceptance_tokens']['item_id']['Name'] = $CI->lang->line('acceptance_item');
                $this->field['acceptance_tokens']['item_id']['Subtype'] = 'selector';
                $this->field['acceptance_tokens']['item_id']['Selector'] = 'acceptance_item_selector';
                $this->field['acceptance_tokens']['mode']['Name'] = $CI->lang->line('acceptance_mode');
                $this->field['acceptance_tokens']['mode']['Subtype'] = 'enumerate';
                $this->field['acceptance_tokens']['mode']['Enumerate'] = array(
                    'direct' => $CI->lang->line('acceptance_mode_direct'),
                    'link' => $CI->lang->line('acceptance_mode_link'),
                    'qrcode' => $CI->lang->line('acceptance_mode_qrcode')
                );
                $this->field['acceptance_tokens']['created_by']['Name'] = $CI->lang->line('acceptance_created_by');
                $this->field['acceptance_tokens']['created_at']['Name'] = $CI->lang->line('acceptance_created_at');
                $this->field['acceptance_tokens']['created_at']['Type'] = 'datetime';
                $this->field['acceptance_tokens']['expires_at']['Name'] = $CI->lang->line('acceptance_expires_at');
                $this->field['acceptance_tokens']['expires_at']['Type'] = 'datetime';
                $this->field['acceptance_tokens']['used']['Name'] = $CI->lang->line('acceptance_used');
                $this->field['acceptance_tokens']['used']['Subtype'] = 'boolean';
                $this->field['acceptance_tokens']['used_at']['Name'] = $CI->lang->line('acceptance_used_at');
                $this->field['acceptance_tokens']['used_at']['Type'] = 'datetime';

                /**
                 * Vols de découverte
                 */
                $this->alias_table["vue_vols_decouverte"] = "vols_decouverte";

                $this->field['vols_decouverte']['cancelled']['Subtype'] = 'checkbox';
                $this->field['vols_decouverte']['beneficiaire']['Null'] = 'NO';
                $this->field['vols_decouverte']['beneficiaire_email']['Null'] = 'NO';
                $this->field['vols_decouverte']['beneficiaire_email']['Subtype'] = 'email';

                $this->field['vols_decouverte']['date_validite']['Type'] = 'date';
                $this->field['vols_decouverte']['validite']['Type'] = 'date';


                $this->field['vols_decouverte']['product']['Subtype'] = 'selector';
                $this->field['vols_decouverte']['product']['Selector'] = 'product_selector';

                $this->field['vols_decouverte']['pilote']['Subtype'] = 'selector';
                $this->field['vols_decouverte']['pilote']['Selector'] = 'pilote_selector';

                $this->field['vols_decouverte']['airplane_immat']['Subtype'] = 'selector';
                $this->field['vols_decouverte']['airplane_immat']['Selector'] = 'machine_selector';

                $this->field['vols_decouverte']['aerodrome']['Subtype'] = 'selector';
                $this->field['vols_decouverte']['aerodrome']['Selector'] = 'terrains_selector';

                $this->field['vols_decouverte']['prix']['Subtype'] = 'currency';

                /**
                 * Associations des comptes OpenFLyers
                 */
                $this->field['associations_of']['club']['Subtype'] = 'selector';
                $this->field['associations_of']['club']['Selector'] = 'section_selector';

                $this->field['associations_of']['id_compte_gvv']['Subtype'] = 'selector';
                $this->field['associations_of']['id_compte_gvv']['Selector'] = 'compte_selector';

                $this->field['vue_associations_of']['id_compte_gvv']['Subtype'] = 'key';
                $this->field['vue_associations_of']['id_compte_gvv']['Action'] = 'compta/journal_compte';
                $this->field['vue_associations_of']['id_compte_gvv']['Image'] = 'nom_compte';

                $this->field['vue_associations_of']['id_compte_of']['Name'] = 'Numéro Openflyers';
                $this->field['vue_associations_of']['nom_of']['Name'] = 'Nom Openflyers';
                $this->field['vue_associations_of']['id_compte_gvv']['Name'] = 'Compte GVV';

                /**
                 * Associations des relevés de compte
                 */
                $this->field['associations_releve']['club']['Subtype'] = 'selector';
                $this->field['associations_releve']['club']['Selector'] = 'section_selector';

                $this->field['associations_releve']['id_compte_gvv']['Subtype'] = 'selector';
                $this->field['associations_releve']['id_compte_gvv']['Selector'] = 'compte_selector';

                $this->field['vue_associations_releve']['id_compte_gvv']['Subtype'] = 'key';
                $this->field['vue_associations_releve']['id_compte_gvv']['Action'] = 'compta/journal_compte';
                $this->field['vue_associations_releve']['id_compte_gvv']['Image'] = 'nom_compte';

                $this->field['vue_associations_releve']['id_compte_gvv']['Name'] = 'Compte GVV';

                /**
                 * Associations des écritures des relevés
                 */

                $this->field['associations_ecriture']['id_ecriture_gvv']['Subtype'] = 'selector';
                $this->field['associations_ecriture']['id_ecriture_gvv']['Selector'] = 'ecriture_selector';

                $this->field['vue_associations_ecriture']['id_ecriture_gvv']['Subtype'] = 'key';
                $this->field['vue_associations_ecriture']['id_ecriture_gvv']['Action'] = 'compta/edit';
                $this->field['vue_associations_ecriture']['id_ecriture_gvv']['Image'] = 'image';

                $this->field['vue_associations_ecriture']['id_ecriture_gvv']['Name'] = 'Ecriture GVV';

                /**
                 * Paramètres de configuration
                 */

                $this->field['configuration']['cle']['Name'] = 'Clé';
                $this->field['configuration']['valeur']['Name'] = 'Valeur';
                $this->field['configuration']['file']['Name'] = 'Fichier';
                $this->field['configuration']['lang']['Name'] = 'Langue';
                $this->field['configuration']['categorie']['Name'] = 'Catégorie';
                $this->field['configuration']['club']['Name'] = 'Section';
                $this->field['configuration']['description']['Name'] = 'Description';

                $this->field['configuration']['cle']['Subtype'] = 'enumerate';
                $this->field['configuration']['cle']['Enumerate'] =  [
                        "vd.email.sender_email" => "Email sender email",
                        "vd.email.sender_name" => "Email sender Name",
                        "vd.email.sender_signature" => "Email sender Signature",

                        "vd.avion.contact_name" => "Nom du contact avion",
                        "vd.avion.contact_tel" => "Téléphone du contact avion",

                        "vd.planeur.contact_name" => "Nom du contact planeur",
                        "vd.planeur.contact_tel" => "Téléphone du contact planeur",

                        "vd.ulm.contact_name" => "Nom du contact ULM",
                        "vd.ulm.contact_tel" => "Téléphone du contact ULM",
                        "vd.background_image" => "Image de fond des bons vols de découverte",
                        "legal.confidentialite" => "Règles de confidentialité (page publique)",
                        "legal.conditions" => "Conditions d'utilisation (page publique)",

                        // Configuration club fields from config controller
                        "sigle_club" => "Logo du club",
                        "nom_club" => "Nom du club",
                        "code_club" => "Code d'identification fédéral du club",
                        "adresse_club" => "Rue",
                        "cp_club" => "Code postal",
                        "ville_club" => "Ville",
                        "tel_club" => "Téléphone",
                        "email_club" => "E-mail",
                        "url_club" => "Site WEB",
                        "calendar_id" => "Utilisateur du calendrier Google",
                        "theme" => "Thème graphique",
                        "palette" => "Palette de couleurs",
                        "club" => "Type de facturation",
                        "url_gcalendar" => "URL Google calendar",
                        "url_planche_auto" => "URL Planche Automatique",
                        "logo_club" => "Logo",
                        "mod" => "Message du jour",
                        "ffvv_id" => "Identifiant de connexion FFVP",
                        "ffvv_pwd" => "Mot de passe FFVP",
                        "ffvv_product" => "Produit pour la facturation des licences",
                        "gesasso" => "Export vers Gesasso",
                        "comptes.cotisations" => "Comptes de recette pour les cotisations",
                        "defaut.aerodrome" => "Code OACI de l'aérodrome par défaut (vols avion, ULM et découverte)",
                ];
                $this->field['configuration']['cle']['Attrs'] = array(
                        'class' => "big_select big_select_large"
                );

                $this->field['configuration']['club']['Subtype'] = 'selector';
                $this->field['configuration']['club']['Selector'] = 'section_selector';

                $this->field['configuration']['lang']['Subtype'] = 'enumerate';
                $this->field['configuration']['lang']['Enumerate'] = ["french" => "Français", "english" => "English", "deutch" => "Deutsch"];

                $this->field['configuration']['file']['Subtype'] = 'upload_image';

                // Vue configuration metadata
                $this->field['vue_configuration']['cle']['Name'] = 'Clé';
                $this->field['vue_configuration']['valeur']['Name'] = 'Valeur';
                $this->field['vue_configuration']['file']['Name'] = 'Fichier';
                $this->field['vue_configuration']['file']['Type'] = 'varchar';
                $this->field['vue_configuration']['file']['Subtype'] = 'upload_image';
                $this->field['vue_configuration']['lang']['Name'] = 'Langue';
                $this->field['vue_configuration']['categorie']['Name'] = 'Catégorie';
                $this->field['vue_configuration']['club']['Name'] = 'Section';
                $this->field['vue_configuration']['description']['Name'] = 'Description';

                /**
                 * Table procedures - Gestion des procédures
                 */
                $this->field['procedures']['id']['Name'] = 'ID';
                $this->field['procedures']['id']['Type'] = 'bigint';
                $this->field['procedures']['name']['Name'] = 'Nom';
                $this->field['procedures']['name']['Type'] = 'varchar';
                $this->field['procedures']['name']['Required'] = true;
                $this->field['procedures']['name']['Attrs'] = array('maxlength' => '128', 'pattern' => '[a-zA-Z0-9_]+');
                $this->field['procedures']['title']['Name'] = 'Titre';
                $this->field['procedures']['title']['Type'] = 'varchar';
                $this->field['procedures']['title']['Required'] = true;
                $this->field['procedures']['title']['Attrs'] = array('maxlength' => '255');
                $this->field['procedures']['description']['Name'] = 'Description';
                $this->field['procedures']['description']['Type'] = 'text';
                $this->field['procedures']['description']['Subtype'] = 'textarea';
                $this->field['procedures']['description']['Attrs'] = array('rows' => '3');
                $this->field['procedures']['markdown_file']['Name'] = 'Fichier markdown';
                $this->field['procedures']['markdown_file']['Type'] = 'varchar';
                $this->field['procedures']['section_id']['Name'] = 'Section';
                $this->field['procedures']['section_id']['Type'] = 'int';
                $this->field['procedures']['section_id']['Subtype'] = 'selector';
                $this->field['procedures']['section_id']['Selector'] = 'section_selector_with_null';
                $this->field['procedures']['status']['Name'] = 'Statut';
                $this->field['procedures']['status']['Type'] = 'enum';
                $this->field['procedures']['status']['Subtype'] = 'enumerate';
                $this->field['procedures']['status']['Enumerate'] = [
                        'draft' => 'Brouillon',
                        'published' => 'Publiée',
                        'archived' => 'Archivée'
                ];
                $this->field['procedures']['status']['Default'] = 'draft';
                $this->field['procedures']['version']['Name'] = 'Version';
                $this->field['procedures']['version']['Type'] = 'varchar';
                $this->field['procedures']['version']['Default'] = '1.0';
                $this->field['procedures']['version']['Attrs'] = array('maxlength' => '20');
                $this->field['procedures']['created_by']['Name'] = 'Créé par';
                $this->field['procedures']['created_by']['Type'] = 'varchar';
                $this->field['procedures']['created_at']['Name'] = 'Créé le';
                $this->field['procedures']['created_at']['Type'] = 'timestamp';
                $this->field['procedures']['created_at']['Subtype'] = 'date_time';
                $this->field['procedures']['updated_by']['Name'] = 'Modifié par';
                $this->field['procedures']['updated_by']['Type'] = 'varchar';
                $this->field['procedures']['updated_at']['Name'] = 'Modifié le';
                $this->field['procedures']['updated_at']['Type'] = 'timestamp';
                $this->field['procedures']['updated_at']['Subtype'] = 'date_time';

                // Vue procedures avec sections
                $this->field['vue_procedures']['id']['Name'] = 'ID';
                $this->field['vue_procedures']['name']['Name'] = 'Nom';
                $this->field['vue_procedures']['title']['Name'] = 'Titre';
                $this->field['vue_procedures']['description']['Name'] = 'Description';
                $this->field['vue_procedures']['section_name']['Name'] = 'Section';
                $this->field['vue_procedures']['section_acronym']['Name'] = 'Section';
                $this->field['vue_procedures']['status']['Name'] = 'Statut';
                $this->field['vue_procedures']['status']['Subtype'] = 'enumerate';
                $this->field['vue_procedures']['status']['Enumerate'] = [
                        'draft' => 'Brouillon',
                        'published' => 'Publiée', 
                        'archived' => 'Archivée'
                ];
                $this->field['vue_procedures']['version']['Name'] = 'Version';
                $this->field['vue_procedures']['created_at']['Name'] = 'Créé le';
                $this->field['vue_procedures']['created_at']['Subtype'] = 'date_time';
                $this->field['vue_procedures']['updated_at']['Name'] = 'Modifié le';
                $this->field['vue_procedures']['updated_at']['Subtype'] = 'date_time';
                $this->field['vue_procedures']['created_by']['Name'] = 'Auteur';
                $this->field['vue_procedures']['has_markdown']['Name'] = 'Fichier MD';
                $this->field['vue_procedures']['has_markdown']['Type'] = 'boolean';
                $this->field['vue_procedures']['attachments_count']['Name'] = 'Fichiers';
                $this->field['vue_procedures']['attachments_count']['Type'] = 'int';

                /**
                 * Pages statiques (doc/design_notes/pages_statiques_design.md)
                 */
                $etats_page = array(
                        'brouillon' => 'Brouillon',
                        'publiee' => 'Publiée',
                );
                $acces_page = array(
                        'public' => 'Public',
                        'connectes' => 'Membres connectés',
                        'roles' => 'Rôles choisis',
                );
                $this->field['pages']['id']['Name'] = 'ID';
                $this->field['pages']['id']['Type'] = 'int';
                $this->field['pages']['slug']['Name'] = 'Adresse';
                $this->field['pages']['slug']['Type'] = 'varchar';
                $this->field['pages']['slug']['Attrs'] = array('maxlength' => '100', 'pattern' => '[a-z0-9-]+');
                $this->field['pages']['titre']['Name'] = 'Titre';
                $this->field['pages']['titre']['Type'] = 'varchar';
                $this->field['pages']['titre']['Required'] = true;
                $this->field['pages']['titre']['Attrs'] = array('maxlength' => '255');
                $this->field['pages']['markdown']['Name'] = 'Contenu';
                $this->field['pages']['markdown']['Type'] = 'text';
                $this->field['pages']['markdown']['Subtype'] = 'textarea';
                $this->field['pages']['etat']['Name'] = 'État';
                $this->field['pages']['etat']['Type'] = 'enum';
                $this->field['pages']['etat']['Subtype'] = 'enumerate';
                $this->field['pages']['etat']['Enumerate'] = $etats_page;
                $this->field['pages']['etat']['Default'] = 'brouillon';
                $this->field['pages']['acces']['Name'] = 'Accès';
                $this->field['pages']['acces']['Type'] = 'enum';
                $this->field['pages']['acces']['Subtype'] = 'enumerate';
                $this->field['pages']['acces']['Enumerate'] = $acces_page;
                $this->field['pages']['acces']['Default'] = 'roles';
                $this->field['pages']['procedure_id']['Name'] = 'Procédure reprise';
                $this->field['pages']['procedure_id']['Type'] = 'int';
                $this->field['pages']['created_by']['Name'] = 'Créé par';
                $this->field['pages']['created_by']['Type'] = 'varchar';
                $this->field['pages']['created_at']['Name'] = 'Créé le';
                $this->field['pages']['created_at']['Type'] = 'datetime';
                $this->field['pages']['created_at']['Subtype'] = 'date_time';
                $this->field['pages']['updated_by']['Name'] = 'Modifié par';
                $this->field['pages']['updated_by']['Type'] = 'varchar';
                $this->field['pages']['updated_at']['Name'] = 'Modifié le';
                $this->field['pages']['updated_at']['Type'] = 'datetime';
                $this->field['pages']['updated_at']['Subtype'] = 'date_time';

                // Liste d'administration (pages_model::select_page)
                $this->field['vue_pages']['id']['Name'] = 'ID';
                $this->field['vue_pages']['slug']['Name'] = 'Adresse';
                $this->field['vue_pages']['titre']['Name'] = 'Titre';
                $this->field['vue_pages']['etat']['Name'] = 'État';
                $this->field['vue_pages']['etat']['Subtype'] = 'enumerate';
                $this->field['vue_pages']['etat']['Enumerate'] = $etats_page;
                $this->field['vue_pages']['acces']['Name'] = 'Accès';
                $this->field['vue_pages']['acces']['Subtype'] = 'enumerate';
                $this->field['vue_pages']['acces']['Enumerate'] = $acces_page;
                $this->field['vue_pages']['nb_emplacements']['Name'] = 'Rattachements';
                $this->field['vue_pages']['nb_emplacements']['Type'] = 'int';
                $this->field['vue_pages']['updated_at']['Name'] = 'Modifié le';
                $this->field['vue_pages']['updated_at']['Subtype'] = 'date_time';
                $this->field['vue_pages']['updated_by']['Name'] = 'Modifié par';

                $this->field['pages_roles']['id']['Name'] = 'ID';
                $this->field['pages_roles']['id']['Type'] = 'int';
                $this->field['pages_roles']['page_id']['Name'] = 'Page';
                $this->field['pages_roles']['page_id']['Type'] = 'int';
                $this->field['pages_roles']['role']['Name'] = 'Rôle';
                $this->field['pages_roles']['role']['Type'] = 'varchar';

                $this->field['pages_emplacements']['id']['Name'] = 'ID';
                $this->field['pages_emplacements']['id']['Type'] = 'int';
                $this->field['pages_emplacements']['page_id']['Name'] = 'Page';
                $this->field['pages_emplacements']['page_id']['Type'] = 'int';
                $this->field['pages_emplacements']['type']['Name'] = 'Emplacement';
                $this->field['pages_emplacements']['type']['Type'] = 'enum';
                $this->field['pages_emplacements']['type']['Subtype'] = 'enumerate';
                $this->field['pages_emplacements']['type']['Enumerate'] = array(
                        'menu' => 'Menu',
                        'tableau_de_bord' => 'Tableau de bord',
                );
                $this->field['pages_emplacements']['menu']['Name'] = 'Menu';
                $this->field['pages_emplacements']['menu']['Type'] = 'varchar';
                $this->field['pages_emplacements']['tableau_de_bord']['Name'] = 'Tableau de bord';
                $this->field['pages_emplacements']['tableau_de_bord']['Type'] = 'varchar';
                $this->field['pages_emplacements']['rubrique']['Name'] = 'Rubrique';
                $this->field['pages_emplacements']['rubrique']['Type'] = 'varchar';
                $this->field['pages_emplacements']['libelle']['Name'] = 'Libellé';
                $this->field['pages_emplacements']['libelle']['Type'] = 'varchar';
                $this->field['pages_emplacements']['libelle']['Required'] = true;
                $this->field['pages_emplacements']['libelle']['Attrs'] = array('maxlength' => '100');
                $this->field['pages_emplacements']['icone']['Name'] = 'Icône';
                $this->field['pages_emplacements']['icone']['Type'] = 'varchar';
                $this->field['pages_emplacements']['couleur']['Name'] = 'Couleur';
                $this->field['pages_emplacements']['couleur']['Type'] = 'varchar';
                $this->field['pages_emplacements']['ordre']['Name'] = 'Ordre';
                $this->field['pages_emplacements']['ordre']['Type'] = 'int';

                /**
                 * Email lists
                 */
                $this->field['email_lists']['id']['Name'] = 'ID';
                $this->field['email_lists']['id']['Type'] = 'int';
                $this->field['email_lists']['name']['Name'] = 'Nom';
                $this->field['email_lists']['name']['Type'] = 'varchar';
                $this->field['email_lists']['description']['Name'] = 'Description';
                $this->field['email_lists']['description']['Type'] = 'text';
                $this->field['email_lists']['active_member']['Name'] = 'Membres actifs';
                $this->field['email_lists']['active_member']['Type'] = 'enum';
                $this->field['email_lists']['active_member']['Subtype'] = 'enumerate';
                $this->field['email_lists']['active_member']['Enumerate'] = [
                        'active' => 'Actifs seulement',
                        'inactive' => 'Inactifs seulement',
                        'all' => 'Tous'
                ];
                $this->field['email_lists']['visible']['Name'] = 'Visible (Public/Privé)';
                $this->field['email_lists']['visible']['Type'] = 'tinyint';
                $this->field['email_lists']['visible']['Subtype'] = 'checkbox';
                $this->field['email_lists']['created_by']['Name'] = 'Créé par';
                $this->field['email_lists']['created_by']['Type'] = 'int';
                $this->field['email_lists']['created_at']['Name'] = 'Créé le';
                $this->field['email_lists']['created_at']['Type'] = 'datetime';
                $this->field['email_lists']['created_at']['Subtype'] = 'date_time';
                $this->field['email_lists']['updated_at']['Name'] = 'Modifié le';
                $this->field['email_lists']['updated_at']['Type'] = 'datetime';
                $this->field['email_lists']['updated_at']['Subtype'] = 'date_time';

                /**
                 * Cartes de préparation des vols
                 */
                $this->field['preparation_cards']['id']['Type'] = 'int';
                $this->field['preparation_cards']['id']['Subtype'] = 'key';
                $this->field['preparation_cards']['title']['Name'] = 'Titre';
                $this->field['preparation_cards']['title']['Type'] = 'varchar(255)';
                $this->field['preparation_cards']['title']['Required'] = true;
                $this->field['preparation_cards']['title']['Attrs'] = array('maxlength' => '255');
                $this->field['preparation_cards']['type']['Name'] = 'Type';
                $this->field['preparation_cards']['type']['Type'] = 'enum';
                $this->field['preparation_cards']['type']['Subtype'] = 'enumerate';
                $this->field['preparation_cards']['type']['Enumerate'] = array(
                        'html' => 'HTML embarqué',
                        'link' => 'Miniature + lien',
                        'iframe' => 'Aperçu iframe'
                );
                $this->field['preparation_cards']['html_fragment']['Name'] = 'HTML';
                $this->field['preparation_cards']['html_fragment']['Type'] = 'varchar(1024)';
                $this->field['preparation_cards']['html_fragment']['Subtype'] = 'textarea';
                $this->field['preparation_cards']['html_fragment']['Attrs'] = array('rows' => '6');
                $this->field['preparation_cards']['image_url']['Name'] = 'Miniature (URL)';
                $this->field['preparation_cards']['image_url']['Type'] = 'varchar(255)';
                $this->field['preparation_cards']['image_url']['Attrs'] = array('maxlength' => '255');
                $this->field['preparation_cards']['link_url']['Name'] = 'Lien (URL)';
                $this->field['preparation_cards']['link_url']['Type'] = 'varchar(255)';
                $this->field['preparation_cards']['link_url']['Attrs'] = array('maxlength' => '255');
                $this->field['preparation_cards']['category']['Name'] = 'Catégorie';
                $this->field['preparation_cards']['category']['Type'] = 'varchar(128)';
                $this->field['preparation_cards']['category']['Attrs'] = array('maxlength' => '128');
                $this->field['preparation_cards']['display_order']['Name'] = 'Ordre';
                $this->field['preparation_cards']['display_order']['Type'] = 'int';
                $this->field['preparation_cards']['visible']['Name'] = 'Visible';
                $this->field['preparation_cards']['visible']['Type'] = 'tinyint';
                $this->field['preparation_cards']['visible']['Subtype'] = 'checkbox';
                $this->field['preparation_cards']['created_at']['Name'] = 'Créé le';
                $this->field['preparation_cards']['created_at']['Type'] = 'datetime';
                $this->field['preparation_cards']['created_at']['Subtype'] = 'date_time';
                $this->field['preparation_cards']['updated_at']['Name'] = 'Modifié le';
                $this->field['preparation_cards']['updated_at']['Type'] = 'datetime';
                $this->field['preparation_cards']['updated_at']['Subtype'] = 'date_time';

                // Vue preparation_cards
                $this->field['vue_preparation_cards']['id']['Type'] = 'int';
                $this->field['vue_preparation_cards']['id']['Subtype'] = 'key';
                $this->field['vue_preparation_cards']['title']['Name'] = 'Titre';
                $this->field['vue_preparation_cards']['type']['Name'] = 'Type';
                $this->field['vue_preparation_cards']['type']['Subtype'] = 'enumerate';
                $this->field['vue_preparation_cards']['type']['Enumerate'] = array(
                        'html' => 'HTML embarqué',
                        'link' => 'Miniature + lien',
                        'iframe' => 'Aperçu iframe'
                );
                $this->field['vue_preparation_cards']['html_fragment']['Name'] = 'HTML';
                $this->field['vue_preparation_cards']['image_url']['Name'] = 'Miniature (URL)';
                $this->field['vue_preparation_cards']['link_url']['Name'] = 'Lien (URL)';
                $this->field['vue_preparation_cards']['category']['Name'] = 'Catégorie';
                $this->field['vue_preparation_cards']['display_order']['Name'] = 'Ordre';
                $this->field['vue_preparation_cards']['display_order']['Type'] = 'int';
                $this->field['vue_preparation_cards']['visible']['Name'] = 'Visible';
                $this->field['vue_preparation_cards']['visible']['Subtype'] = 'boolean';
                $this->field['vue_preparation_cards']['created_at']['Name'] = 'Créé le';
                $this->field['vue_preparation_cards']['created_at']['Subtype'] = 'date_time';
                $this->field['vue_preparation_cards']['updated_at']['Name'] = 'Modifié le';
                $this->field['vue_preparation_cards']['updated_at']['Subtype'] = 'date_time';

                /**
                 * Suivi de formation - Programmes
                 */
                $this->field['formation_programmes']['id']['Name'] = 'ID';
                $this->field['formation_programmes']['id']['Type'] = 'int';
                $this->field['formation_programmes']['code']['Name'] = 'Code';
                $this->field['formation_programmes']['code']['Type'] = 'varchar';
                $this->field['formation_programmes']['code']['Mandatory'] = TRUE;
                $this->field['formation_programmes']['titre']['Name'] = 'Titre';
                $this->field['formation_programmes']['titre']['Type'] = 'varchar';
                $this->field['formation_programmes']['titre']['Mandatory'] = TRUE;
                $this->field['formation_programmes']['description']['Name'] = 'Description';
                $this->field['formation_programmes']['description']['Type'] = 'text';
                $this->field['formation_programmes']['contenu_markdown']['Name'] = 'Contenu';
                $this->field['formation_programmes']['contenu_markdown']['Type'] = 'longtext';
                $this->field['formation_programmes']['contenu_markdown']['Subtype'] = 'markdown';
                $this->field['formation_programmes']['section_id']['Name'] = 'Section';
                $this->field['formation_programmes']['section_id']['Type'] = 'int';
                $this->field['formation_programmes']['section_id']['Subtype'] = 'selector';
                $this->field['formation_programmes']['section_id']['Selector'] = 'section_selector';
                $this->field['formation_programmes']['version']['Name'] = 'Version';
                $this->field['formation_programmes']['version']['Type'] = 'int';
                $this->field['formation_programmes']['statut']['Name'] = 'Statut';
                $this->field['formation_programmes']['statut']['Type'] = 'enum';
                $this->field['formation_programmes']['statut']['Subtype'] = 'enumerate';
                $this->field['formation_programmes']['statut']['Enumerate'] = [
                        'actif' => 'Actif',
                        'archive' => 'Archivé'
                ];
                $this->field['formation_programmes']['date_creation']['Name'] = 'Créé le';
                $this->field['formation_programmes']['date_creation']['Type'] = 'datetime';
                $this->field['formation_programmes']['date_creation']['Subtype'] = 'date_time';
                $this->field['formation_programmes']['date_modification']['Name'] = 'Modifié le';
                $this->field['formation_programmes']['date_modification']['Type'] = 'datetime';
                $this->field['formation_programmes']['date_modification']['Subtype'] = 'date_time';

                /**
                 * Suivi de formation - Lecons
                 */
                $this->field['formation_lecons']['id']['Name'] = 'ID';
                $this->field['formation_lecons']['id']['Type'] = 'int';
                $this->field['formation_lecons']['programme_id']['Name'] = 'Programme';
                $this->field['formation_lecons']['programme_id']['Type'] = 'int';
                $this->field['formation_lecons']['programme_id']['Mandatory'] = TRUE;
                $this->field['formation_lecons']['numero']['Name'] = 'Numéro';
                $this->field['formation_lecons']['numero']['Type'] = 'int';
                $this->field['formation_lecons']['numero']['Mandatory'] = TRUE;
                $this->field['formation_lecons']['titre']['Name'] = 'Titre';
                $this->field['formation_lecons']['titre']['Type'] = 'varchar';
                $this->field['formation_lecons']['titre']['Mandatory'] = TRUE;
                $this->field['formation_lecons']['description']['Name'] = 'Description';
                $this->field['formation_lecons']['description']['Type'] = 'text';
                $this->field['formation_lecons']['ordre']['Name'] = 'Ordre';
                $this->field['formation_lecons']['ordre']['Type'] = 'int';

                /**
                 * Suivi de formation - Sujets
                 */
                $this->field['formation_sujets']['id']['Name'] = 'ID';
                $this->field['formation_sujets']['id']['Type'] = 'int';
                $this->field['formation_sujets']['lecon_id']['Name'] = 'Leçon';
                $this->field['formation_sujets']['lecon_id']['Type'] = 'int';
                $this->field['formation_sujets']['lecon_id']['Mandatory'] = TRUE;
                $this->field['formation_sujets']['numero']['Name'] = 'Numéro';
                $this->field['formation_sujets']['numero']['Type'] = 'varchar';
                $this->field['formation_sujets']['numero']['Mandatory'] = TRUE;
                $this->field['formation_sujets']['titre']['Name'] = 'Titre';
                $this->field['formation_sujets']['titre']['Type'] = 'varchar';
                $this->field['formation_sujets']['titre']['Mandatory'] = TRUE;
                $this->field['formation_sujets']['description']['Name'] = 'Description';
                $this->field['formation_sujets']['description']['Type'] = 'text';
                $this->field['formation_sujets']['objectifs']['Name'] = 'Objectifs';
                $this->field['formation_sujets']['objectifs']['Type'] = 'text';
                $this->field['formation_sujets']['ordre']['Name'] = 'Ordre';
                $this->field['formation_sujets']['ordre']['Type'] = 'int';

                /**
                 * Suivi de formation - Inscriptions
                 */
                $this->field['formation_inscriptions']['id']['Name'] = 'ID';
                $this->field['formation_inscriptions']['id']['Type'] = 'int';
                $this->field['formation_inscriptions']['pilote_id']['Name'] = 'Élève';
                $this->field['formation_inscriptions']['pilote_id']['Type'] = 'varchar';
                $this->field['formation_inscriptions']['pilote_id']['Subtype'] = 'selector';
                $this->field['formation_inscriptions']['pilote_id']['Selector'] = 'pilote_selector';
                $this->field['formation_inscriptions']['pilote_id']['Mandatory'] = TRUE;
                $this->field['formation_inscriptions']['pilote_id']['Attrs'] = array('class' => 'big_select');
                $this->field['formation_inscriptions']['programme_id']['Name'] = 'Programme';
                $this->field['formation_inscriptions']['programme_id']['Type'] = 'int';
                $this->field['formation_inscriptions']['programme_id']['Subtype'] = 'selector';
                $this->field['formation_inscriptions']['programme_id']['Selector'] = 'programme_formation_selector';
                $this->field['formation_inscriptions']['programme_id']['Mandatory'] = TRUE;
                $this->field['formation_inscriptions']['version_programme']['Name'] = 'Version prog.';
                $this->field['formation_inscriptions']['version_programme']['Type'] = 'int';
                $this->field['formation_inscriptions']['instructeur_referent_id']['Name'] = 'Instructeur référent';
                $this->field['formation_inscriptions']['instructeur_referent_id']['Type'] = 'varchar';
                $this->field['formation_inscriptions']['instructeur_referent_id']['Subtype'] = 'selector';
                $this->field['formation_inscriptions']['instructeur_referent_id']['Selector'] = 'instructeur_selector';
                $this->field['formation_inscriptions']['instructeur_referent_id']['Attrs'] = array('class' => 'big_select');
                $this->field['formation_inscriptions']['statut']['Name'] = 'Statut';
                $this->field['formation_inscriptions']['statut']['Type'] = 'enum';
                $this->field['formation_inscriptions']['statut']['Subtype'] = 'enumerate';
                $this->field['formation_inscriptions']['statut']['Enumerate'] = [
                        'ouverte' => 'Ouverte',
                        'suspendue' => 'Suspendue',
                        'cloturee' => 'Clôturée',
                        'abandonnee' => 'Abandonnée'
                ];
                $this->field['formation_inscriptions']['date_ouverture']['Name'] = 'Date ouverture';
                $this->field['formation_inscriptions']['date_ouverture']['Type'] = 'date';
                $this->field['formation_inscriptions']['date_ouverture']['Mandatory'] = TRUE;
                $this->field['formation_inscriptions']['date_suspension']['Name'] = 'Date suspension';
                $this->field['formation_inscriptions']['date_suspension']['Type'] = 'date';
                $this->field['formation_inscriptions']['motif_suspension']['Name'] = 'Motif suspension';
                $this->field['formation_inscriptions']['motif_suspension']['Type'] = 'text';
                $this->field['formation_inscriptions']['date_cloture']['Name'] = 'Date clôture';
                $this->field['formation_inscriptions']['date_cloture']['Type'] = 'date';
                $this->field['formation_inscriptions']['motif_cloture']['Name'] = 'Motif clôture';
                $this->field['formation_inscriptions']['motif_cloture']['Type'] = 'text';
                $this->field['formation_inscriptions']['commentaires']['Name'] = 'Commentaires';
                $this->field['formation_inscriptions']['commentaires']['Type'] = 'text';

                /**
                 * Suivi de formation - Seances
                 */
                $this->field['formation_seances']['id']['Name'] = 'ID';
                $this->field['formation_seances']['id']['Type'] = 'int';
                $this->field['formation_seances']['inscription_id']['Name'] = 'Inscription';
                $this->field['formation_seances']['inscription_id']['Type'] = 'int';
                $this->field['formation_seances']['inscription_id']['Subtype'] = 'selector';
                $this->field['formation_seances']['inscription_id']['Selector'] = 'inscription_formation_selector';
                $this->field['formation_seances']['inscription_id']['Mandatory'] = FALSE;
                $this->field['formation_seances']['pilote_id']['Name'] = 'Élève';
                $this->field['formation_seances']['pilote_id']['Type'] = 'varchar';
                $this->field['formation_seances']['pilote_id']['Subtype'] = 'selector';
                $this->field['formation_seances']['pilote_id']['Selector'] = 'pilote_selector';
                $this->field['formation_seances']['pilote_id']['Mandatory'] = TRUE;
                $this->field['formation_seances']['pilote_id']['Attrs'] = array('class' => 'big_select');
                $this->field['formation_seances']['programme_id']['Name'] = 'Programme';
                $this->field['formation_seances']['programme_id']['Type'] = 'int';
                $this->field['formation_seances']['programme_id']['Subtype'] = 'selector';
                $this->field['formation_seances']['programme_id']['Selector'] = 'programme_formation_selector';
                $this->field['formation_seances']['programme_id']['Mandatory'] = TRUE;
                $this->field['formation_seances']['date_seance']['Name'] = 'Date';
                $this->field['formation_seances']['date_seance']['Type'] = 'date';
                $this->field['formation_seances']['date_seance']['Mandatory'] = TRUE;
                $this->field['formation_seances']['instructeur_id']['Name'] = 'Instructeur';
                $this->field['formation_seances']['instructeur_id']['Type'] = 'varchar';
                $this->field['formation_seances']['instructeur_id']['Subtype'] = 'selector';
                $this->field['formation_seances']['instructeur_id']['Selector'] = 'instructeur_selector';
                $this->field['formation_seances']['instructeur_id']['Mandatory'] = TRUE;
                $this->field['formation_seances']['instructeur_id']['Attrs'] = array('class' => 'big_select');
                $this->field['formation_seances']['machine_id']['Name'] = 'Machine';
                $this->field['formation_seances']['machine_id']['Type'] = 'varchar';
                $this->field['formation_seances']['machine_id']['Subtype'] = 'selector';
                $this->field['formation_seances']['machine_id']['Selector'] = 'planeur_selector';
                $this->field['formation_seances']['machine_id']['Mandatory'] = TRUE;
                $this->field['formation_seances']['duree']['Name'] = 'Durée';
                $this->field['formation_seances']['duree']['Type'] = 'time';
                $this->field['formation_seances']['duree']['Subtype'] = 'duration';
                $this->field['formation_seances']['duree']['Mandatory'] = TRUE;
                $this->field['formation_seances']['nb_atterrissages']['Name'] = 'Atterrissages';
                $this->field['formation_seances']['nb_atterrissages']['Type'] = 'int';
                $this->field['formation_seances']['nb_atterrissages']['Mandatory'] = TRUE;
                $this->field['formation_seances']['meteo']['Name'] = 'Météo';
                $this->field['formation_seances']['meteo']['Type'] = 'text';
                $this->field['formation_seances']['meteo']['Subtype'] = 'json_array';
                $this->field['formation_seances']['commentaires']['Name'] = 'Commentaires';
                $this->field['formation_seances']['commentaires']['Type'] = 'text';
                $this->field['formation_seances']['prochaines_lecons']['Name'] = 'Prochaines leçons';
                $this->field['formation_seances']['prochaines_lecons']['Type'] = 'varchar';

                /**
                 * Types de séances de formation
                 */
                $this->field['formation_types_seance']['id']['Type'] = 'int';
                $this->field['formation_types_seance']['id']['Subtype'] = 'key';
                $this->field['formation_types_seance']['nom']['Name'] = 'Nom';
                $this->field['formation_types_seance']['nom']['Type'] = 'varchar';
                $this->field['formation_types_seance']['nom']['Mandatory'] = TRUE;
                $this->field['formation_types_seance']['nature']['Name'] = 'Nature';
                $this->field['formation_types_seance']['nature']['Type'] = 'enum';
                $this->field['formation_types_seance']['nature']['Subtype'] = 'enumerate';
                $this->field['formation_types_seance']['nature']['Enumerate'] = array(
                    'vol'       => 'Vol',
                    'theorique' => 'Cours sol',
                );
                $this->field['formation_types_seance']['nature']['Mandatory'] = TRUE;
                $this->field['formation_types_seance']['description']['Name'] = 'Description';
                $this->field['formation_types_seance']['description']['Type'] = 'text';
                $this->field['formation_types_seance']['periodicite_max_jours']['Name'] = 'Périodicité max. (jours)';
                $this->field['formation_types_seance']['periodicite_max_jours']['Type'] = 'int';
                $this->field['formation_types_seance']['periodicite_max_jours']['Mandatory'] = FALSE;
                $this->field['formation_types_seance']['actif']['Name'] = 'Actif';
                $this->field['formation_types_seance']['actif']['Type'] = 'int';
                $this->field['formation_types_seance']['actif']['Subtype'] = 'checkbox';

                /**
                 * Suivi de formation - Evaluations
                 */
                $this->field['formation_evaluations']['id']['Name'] = 'ID';
                $this->field['formation_evaluations']['id']['Type'] = 'int';
                $this->field['formation_evaluations']['seance_id']['Name'] = 'Séance';
                $this->field['formation_evaluations']['seance_id']['Type'] = 'int';
                $this->field['formation_evaluations']['seance_id']['Mandatory'] = TRUE;
                $this->field['formation_evaluations']['sujet_id']['Name'] = 'Sujet';
                $this->field['formation_evaluations']['sujet_id']['Type'] = 'int';
                $this->field['formation_evaluations']['sujet_id']['Mandatory'] = TRUE;
                $this->field['formation_evaluations']['niveau']['Name'] = 'Niveau';
                $this->field['formation_evaluations']['niveau']['Type'] = 'enum';
                $this->field['formation_evaluations']['niveau']['Subtype'] = 'enumerate';
                $this->field['formation_evaluations']['niveau']['Enumerate'] = [
                        '-' => 'Non abordé',
                        'A' => 'Abordé',
                        'R' => 'À revoir',
                        'Q' => 'Acquis'
                ];
                $this->field['formation_evaluations']['commentaire']['Name'] = 'Commentaire';
                $this->field['formation_evaluations']['commentaire']['Type'] = 'text';

                /**
                 * Suivi de formation - Autorisations de vol solo
                 */
                $this->field['formation_autorisations_solo']['id']['Name'] = 'ID';
                $this->field['formation_autorisations_solo']['id']['Type'] = 'int';
                $this->field['formation_autorisations_solo']['inscription_id']['Name'] = 'Formation';
                $this->field['formation_autorisations_solo']['inscription_id']['Type'] = 'int';
                $this->field['formation_autorisations_solo']['inscription_id']['Subtype'] = 'selector';
                $this->field['formation_autorisations_solo']['inscription_id']['Selector'] = 'inscription_formation_selector';
                $this->field['formation_autorisations_solo']['inscription_id']['Mandatory'] = TRUE;
                $this->field['formation_autorisations_solo']['eleve_id']['Name'] = 'Élève';
                $this->field['formation_autorisations_solo']['eleve_id']['Type'] = 'varchar';
                $this->field['formation_autorisations_solo']['eleve_id']['Subtype'] = 'selector';
                $this->field['formation_autorisations_solo']['eleve_id']['Selector'] = 'pilote_selector';
                $this->field['formation_autorisations_solo']['eleve_id']['Mandatory'] = TRUE;
                $this->field['formation_autorisations_solo']['eleve_id']['Attrs'] = array('class' => 'big_select');
                $this->field['formation_autorisations_solo']['instructeur_id']['Name'] = 'Instructeur';
                $this->field['formation_autorisations_solo']['instructeur_id']['Type'] = 'varchar';
                $this->field['formation_autorisations_solo']['instructeur_id']['Subtype'] = 'selector';
                $this->field['formation_autorisations_solo']['instructeur_id']['Selector'] = 'instructeur_selector';
                $this->field['formation_autorisations_solo']['instructeur_id']['Mandatory'] = TRUE;
                $this->field['formation_autorisations_solo']['instructeur_id']['Attrs'] = array('class' => 'big_select');
                $this->field['formation_autorisations_solo']['date_autorisation']['Name'] = 'Date';
                $this->field['formation_autorisations_solo']['date_autorisation']['Type'] = 'date';
                $this->field['formation_autorisations_solo']['date_autorisation']['Mandatory'] = TRUE;
                $this->field['formation_autorisations_solo']['section_id']['Name'] = 'Section';
                $this->field['formation_autorisations_solo']['section_id']['Type'] = 'int';
                $this->field['formation_autorisations_solo']['section_id']['Subtype'] = 'selector';
                $this->field['formation_autorisations_solo']['section_id']['Selector'] = 'section_selector';
                $this->field['formation_autorisations_solo']['machine_id']['Name'] = 'Machine';
                $this->field['formation_autorisations_solo']['machine_id']['Type'] = 'varchar';
                $this->field['formation_autorisations_solo']['machine_id']['Subtype'] = 'selector';
                $this->field['formation_autorisations_solo']['machine_id']['Selector'] = 'planeur_selector';
                $this->field['formation_autorisations_solo']['machine_id']['Mandatory'] = TRUE;
                $this->field['formation_autorisations_solo']['consignes']['Name'] = 'Consignes';
                $this->field['formation_autorisations_solo']['consignes']['Type'] = 'text';
                $this->field['formation_autorisations_solo']['consignes']['Mandatory'] = TRUE;
                $this->field['formation_autorisations_solo']['consignes']['Attrs'] = array('minlength' => '250', 'rows' => '6');
                $this->field['formation_autorisations_solo']['date_creation']['Name'] = 'Date création';
                $this->field['formation_autorisations_solo']['date_creation']['Type'] = 'datetime';
                $this->field['formation_autorisations_solo']['date_modification']['Name'] = 'Date modification';
                $this->field['formation_autorisations_solo']['date_modification']['Type'] = 'datetime';

                // $this->dump();
        }
}
