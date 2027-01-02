-- Schéma initial de GVV, niveau de migration 208.
-- Fichier généré par bin/gvv_schema_initial.php à partir des migrations : ne pas modifier à la main.

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;
DROP TABLE IF EXISTS `acceptance_item_roles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `acceptance_item_roles` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `item_id` int(11) unsigned NOT NULL COMMENT 'FK acceptance_items',
  `types_roles_id` int(11) NOT NULL COMMENT 'FK types_roles',
  `section_id` int(11) DEFAULT NULL COMMENT 'FK sections, NULL = toutes sections',
  `created_at` datetime NOT NULL,
  `updated_at` datetime DEFAULT NULL,
  `created_by` varchar(25) DEFAULT NULL,
  `updated_by` varchar(25) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_item_id` (`item_id`),
  KEY `idx_types_roles_id` (`types_roles_id`),
  KEY `idx_section_id` (`section_id`),
  CONSTRAINT `fk_acceptance_item_roles_item` FOREIGN KEY (`item_id`) REFERENCES `acceptance_items` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_acceptance_item_roles_role` FOREIGN KEY (`types_roles_id`) REFERENCES `types_roles` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_acceptance_item_roles_section` FOREIGN KEY (`section_id`) REFERENCES `sections` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci COMMENT='Ciblage role x section des elements a accepter';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `acceptance_item_roles` WRITE;
/*!40000 ALTER TABLE `acceptance_item_roles` DISABLE KEYS */;
/*!40000 ALTER TABLE `acceptance_item_roles` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `acceptance_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `acceptance_items` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(255) NOT NULL COMMENT 'Titre de l element',
  `description` text DEFAULT NULL COMMENT 'Description complementaire au titre',
  `category` enum('document','formation','controle','briefing','autorisation') NOT NULL COMMENT 'Categorie acceptation',
  `pdf_path` varchar(255) DEFAULT NULL COMMENT 'Chemin fichier PDF',
  `archived_document_id` bigint(20) unsigned DEFAULT NULL COMMENT 'Document deja archive reference (archived_documents.id)',
  `target_type` enum('internal','external') NOT NULL DEFAULT 'internal' COMMENT 'Interne ou externe',
  `version_date` date DEFAULT NULL COMMENT 'Date de creation/version',
  `mandatory_level` enum('optional','mandatory_soft','mandatory_hard') NOT NULL DEFAULT 'optional' COMMENT 'Niveau d obligation',
  `deadline` date DEFAULT NULL COMMENT 'Date limite acceptation',
  `dual_validation` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'Necessite double validation',
  `role_1` varchar(64) DEFAULT NULL COMMENT 'Premier role (ex: instructeur)',
  `role_2` varchar(64) DEFAULT NULL COMMENT 'Second role (ex: eleve)',
  `target_roles` varchar(255) DEFAULT NULL COMMENT 'Roles cibles separes par virgule',
  `target_user_login` varchar(25) DEFAULT NULL COMMENT 'Membre individuel cible, alternative a target_roles',
  `active` tinyint(1) NOT NULL DEFAULT 1 COMMENT 'Element actif',
  `created_by` varchar(25) NOT NULL COMMENT 'Administrateur createur',
  `created_at` datetime NOT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_category` (`category`),
  KEY `idx_active` (`active`),
  KEY `idx_deadline` (`deadline`),
  KEY `idx_target_user_login` (`target_user_login`),
  KEY `idx_archived_document_id` (`archived_document_id`),
  CONSTRAINT `fk_acceptance_items_archived_document` FOREIGN KEY (`archived_document_id`) REFERENCES `archived_documents` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_acceptance_items_target_user` FOREIGN KEY (`target_user_login`) REFERENCES `membres` (`mlogin`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci COMMENT='Elements a faire accepter';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `acceptance_items` WRITE;
/*!40000 ALTER TABLE `acceptance_items` DISABLE KEYS */;
/*!40000 ALTER TABLE `acceptance_items` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `acceptance_records`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `acceptance_records` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `item_id` int(11) unsigned NOT NULL COMMENT 'Element concerne',
  `user_login` varchar(25) DEFAULT NULL COMMENT 'Membre (NULL si externe)',
  `external_name` varchar(128) DEFAULT NULL COMMENT 'Nom complet personne externe',
  `status` enum('pending','accepted','refused') NOT NULL DEFAULT 'pending',
  `validation_role` varchar(64) DEFAULT NULL COMMENT 'Role dans double validation',
  `partner_record_id` bigint(20) unsigned DEFAULT NULL COMMENT 'Enregistrement partenaire (double validation)',
  `formula_text` text DEFAULT NULL COMMENT 'Formule enregistree',
  `acted_at` datetime DEFAULT NULL COMMENT 'Date action',
  `created_at` datetime NOT NULL,
  `initiated_by` varchar(25) DEFAULT NULL COMMENT 'Responsable ayant initie (si externe)',
  `signature_mode` enum('direct','link','qrcode','paper') DEFAULT NULL COMMENT 'Mode signature externe',
  `linked_pilot_login` varchar(25) DEFAULT NULL COMMENT 'Pilote rattache ulterieurement',
  `linked_by` varchar(25) DEFAULT NULL COMMENT 'Utilisateur ayant effectue le rattachement',
  `linked_at` datetime DEFAULT NULL COMMENT 'Date du rattachement',
  PRIMARY KEY (`id`),
  KEY `idx_item` (`item_id`),
  KEY `idx_user` (`user_login`),
  KEY `idx_status` (`status`),
  KEY `idx_partner` (`partner_record_id`),
  KEY `idx_linked_pilot` (`linked_pilot_login`),
  KEY `fk_acceptance_records_linked_by` (`linked_by`),
  CONSTRAINT `fk_acceptance_records_item` FOREIGN KEY (`item_id`) REFERENCES `acceptance_items` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_acceptance_records_linked_by` FOREIGN KEY (`linked_by`) REFERENCES `membres` (`mlogin`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_acceptance_records_linked_pilot` FOREIGN KEY (`linked_pilot_login`) REFERENCES `membres` (`mlogin`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_acceptance_records_partner` FOREIGN KEY (`partner_record_id`) REFERENCES `acceptance_records` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_acceptance_records_user` FOREIGN KEY (`user_login`) REFERENCES `membres` (`mlogin`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci COMMENT='Enregistrements acceptation/refus';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `acceptance_records` WRITE;
/*!40000 ALTER TABLE `acceptance_records` DISABLE KEYS */;
/*!40000 ALTER TABLE `acceptance_records` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `acceptance_signatures`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `acceptance_signatures` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `record_id` bigint(20) unsigned NOT NULL,
  `signer_first_name` varchar(64) NOT NULL,
  `signer_last_name` varchar(64) NOT NULL,
  `signer_quality` varchar(64) DEFAULT NULL COMMENT 'pere, mere, tuteur legal (pour autorisation)',
  `beneficiary_first_name` varchar(64) DEFAULT NULL COMMENT 'Prenom mineur (pour autorisation)',
  `beneficiary_last_name` varchar(64) DEFAULT NULL COMMENT 'Nom mineur (pour autorisation)',
  `signature_type` enum('tactile','upload') NOT NULL,
  `signature_data` mediumtext DEFAULT NULL COMMENT 'Donnees base64 signature tactile',
  `file_path` varchar(255) DEFAULT NULL COMMENT 'Chemin fichier uploade',
  `original_filename` varchar(255) DEFAULT NULL,
  `file_size` int(11) unsigned DEFAULT NULL,
  `mime_type` varchar(64) DEFAULT NULL,
  `signed_at` datetime NOT NULL,
  `pilot_attestation` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'Attestation presence pilote (mode papier)',
  PRIMARY KEY (`id`),
  KEY `idx_record` (`record_id`),
  CONSTRAINT `fk_signatures_record` FOREIGN KEY (`record_id`) REFERENCES `acceptance_records` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci COMMENT='Signatures externes';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `acceptance_signatures` WRITE;
/*!40000 ALTER TABLE `acceptance_signatures` DISABLE KEYS */;
/*!40000 ALTER TABLE `acceptance_signatures` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `acceptance_tokens`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `acceptance_tokens` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `token` varchar(128) NOT NULL COMMENT 'Token aleatoire',
  `item_id` int(11) unsigned NOT NULL,
  `record_id` bigint(20) unsigned DEFAULT NULL COMMENT 'Enregistrement associe une fois cree',
  `mode` enum('direct','link','qrcode') NOT NULL,
  `created_by` varchar(25) NOT NULL,
  `created_at` datetime NOT NULL,
  `expires_at` datetime NOT NULL,
  `used` tinyint(1) NOT NULL DEFAULT 0,
  `used_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_token` (`token`),
  KEY `idx_item` (`item_id`),
  KEY `idx_expires` (`expires_at`),
  CONSTRAINT `fk_tokens_item` FOREIGN KEY (`item_id`) REFERENCES `acceptance_items` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci COMMENT='Liens temporaires pour signatures externes';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `acceptance_tokens` WRITE;
/*!40000 ALTER TABLE `acceptance_tokens` DISABLE KEYS */;
/*!40000 ALTER TABLE `acceptance_tokens` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `achats`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `achats` (
  `id` int(11) NOT NULL AUTO_INCREMENT COMMENT 'Identifiant',
  `date` date NOT NULL COMMENT 'Date',
  `produit` varchar(32) NOT NULL COMMENT 'Produit',
  `quantite` decimal(8,2) NOT NULL COMMENT 'Quantité',
  `prix` decimal(8,2) DEFAULT 0.00 COMMENT 'Prix',
  `description` varchar(80) DEFAULT NULL COMMENT 'Description',
  `pilote` varchar(25) NOT NULL COMMENT 'Pilote',
  `facture` int(11) DEFAULT 0 COMMENT 'Numéro de facture',
  `saisie_par` varchar(25) NOT NULL COMMENT 'Opérateur',
  `club` int(11) NOT NULL DEFAULT 0 COMMENT 'Gestion multi-club',
  `machine` varchar(10) DEFAULT NULL COMMENT 'Machine pour stats (planeur ou avion)',
  `vol_planeur` int(11) DEFAULT NULL COMMENT 'Vol planeur',
  `vol_avion` int(11) DEFAULT NULL COMMENT 'Vol avion',
  `mvt_pompe` int(11) DEFAULT NULL COMMENT 'Livraison essence',
  `facturation_config_id` int(11) DEFAULT NULL COMMENT 'Configuration de facturation appliquée',
  `num_cheque` varchar(50) DEFAULT NULL COMMENT 'Numéro de pièce comptable',
  `created_by` varchar(25) DEFAULT NULL COMMENT 'User who created the row',
  `created_at` datetime DEFAULT NULL COMMENT 'Creation timestamp',
  `updated_by` varchar(25) DEFAULT NULL COMMENT 'User who last updated the row',
  `updated_at` datetime DEFAULT NULL COMMENT 'Last update timestamp',
  PRIMARY KEY (`id`),
  KEY `pilote` (`pilote`),
  KEY `saisie_par` (`saisie_par`),
  KEY `vol_planeur` (`vol_planeur`),
  KEY `vol_avion` (`vol_avion`),
  KEY `fk_achats_facturation_config` (`facturation_config_id`),
  CONSTRAINT `fk_achats_facturation_config` FOREIGN KEY (`facturation_config_id`) REFERENCES `facturation_configs` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci ROW_FORMAT=DYNAMIC COMMENT='Lignes de factures';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `achats` WRITE;
/*!40000 ALTER TABLE `achats` DISABLE KEYS */;
/*!40000 ALTER TABLE `achats` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `agenda_google_bouchon`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `agenda_google_bouchon` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `type` enum('code','jeton','evenement') NOT NULL,
  `cle` varchar(255) NOT NULL,
  `compte` varchar(255) DEFAULT NULL,
  `contenu` mediumtext DEFAULT NULL,
  `revoque` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `created_by` varchar(50) DEFAULT NULL,
  `updated_by` varchar(50) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_agenda_google_bouchon` (`type`,`cle`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Bouchon Google des plateformes de test';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `agenda_google_bouchon` WRITE;
/*!40000 ALTER TABLE `agenda_google_bouchon` DISABLE KEYS */;
/*!40000 ALTER TABLE `agenda_google_bouchon` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `agenda_google_evenements`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `agenda_google_evenements` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `liaison_id` int(11) unsigned NOT NULL,
  `reservation_id` bigint(20) unsigned NOT NULL,
  `google_event_id` varchar(255) NOT NULL,
  `empreinte` char(64) NOT NULL COMMENT 'Empreinte du dernier contenu envoyé',
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `created_by` varchar(50) DEFAULT NULL,
  `updated_by` varchar(50) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_agenda_google_evenements` (`liaison_id`,`reservation_id`),
  KEY `idx_agenda_google_evenements_reservation` (`reservation_id`),
  CONSTRAINT `fk_agenda_google_evenements_liaison` FOREIGN KEY (`liaison_id`) REFERENCES `agenda_google_liaisons` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Événements Google créés par GVV';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `agenda_google_evenements` WRITE;
/*!40000 ALTER TABLE `agenda_google_evenements` DISABLE KEYS */;
/*!40000 ALTER TABLE `agenda_google_evenements` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `agenda_google_file`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `agenda_google_file` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `reservation_id` bigint(20) unsigned NOT NULL,
  `version` int(11) unsigned NOT NULL DEFAULT 0 COMMENT 'Incrémentée à chaque nouvelle inscription',
  `tentatives` int(11) NOT NULL DEFAULT 0,
  `prochain_essai_at` datetime DEFAULT NULL,
  `derniere_erreur` varchar(255) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `created_by` varchar(50) DEFAULT NULL,
  `updated_by` varchar(50) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_agenda_google_file_reservation` (`reservation_id`),
  KEY `idx_agenda_google_file_essai` (`prochain_essai_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Réservations à réconcilier avec les agendas Google';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `agenda_google_file` WRITE;
/*!40000 ALTER TABLE `agenda_google_file` DISABLE KEYS */;
/*!40000 ALTER TABLE `agenda_google_file` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `agenda_google_liaisons`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `agenda_google_liaisons` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `mlogin` varchar(25) NOT NULL COMMENT 'Membre propriétaire de la liaison',
  `compte_google` varchar(255) DEFAULT NULL COMMENT 'Adresse du compte Google, pour affichage',
  `jeton_renouvellement` text DEFAULT NULL COMMENT 'Jeton de renouvellement chiffré ; effacé à l''arrêt',
  `etat` enum('active','suspendue','arretee') NOT NULL DEFAULT 'active',
  `cause_suspension` varchar(255) DEFAULT NULL,
  `echecs_consecutifs` int(11) NOT NULL DEFAULT 0,
  `derniere_reussite_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `created_by` varchar(50) DEFAULT NULL,
  `updated_by` varchar(50) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_agenda_google_liaisons_mlogin` (`mlogin`),
  KEY `idx_agenda_google_liaisons_etat` (`etat`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Liaisons des membres avec leur agenda Google';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `agenda_google_liaisons` WRITE;
/*!40000 ALTER TABLE `agenda_google_liaisons` DISABLE KEYS */;
/*!40000 ALTER TABLE `agenda_google_liaisons` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `alarm_definitions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `alarm_definitions` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(64) NOT NULL COMMENT 'Identifiant stable de l''alarme',
  `label` varchar(128) NOT NULL COMMENT 'Libellé de référence (affichage traduit par le modèle)',
  `description` text DEFAULT NULL,
  `source` enum('document','missing_document','computed') NOT NULL,
  `document_type_id` int(11) unsigned DEFAULT NULL COMMENT 'FK document_types (source document)',
  `rule` varchar(64) DEFAULT NULL COMMENT 'Règle calculée (source computed)',
  `section_id` int(11) DEFAULT NULL COMMENT 'FK sections, NULL = toutes sections',
  `target_role_id` int(11) DEFAULT NULL COMMENT 'Seulement les membres ayant ce rôle (FK types_roles), NULL = tous',
  `lead_days` int(11) NOT NULL DEFAULT 30 COMMENT 'Délai d''anticipation (jours)',
  `active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `created_by` varchar(25) DEFAULT NULL,
  `updated_by` varchar(25) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_alarm_definitions_code` (`code`),
  KEY `idx_alarm_definitions_type` (`document_type_id`),
  KEY `fk_alarm_definitions_section` (`section_id`),
  KEY `fk_alarm_definitions_target_role` (`target_role_id`),
  CONSTRAINT `fk_alarm_definitions_section` FOREIGN KEY (`section_id`) REFERENCES `sections` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_alarm_definitions_target_role` FOREIGN KEY (`target_role_id`) REFERENCES `types_roles` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_alarm_definitions_type` FOREIGN KEY (`document_type_id`) REFERENCES `document_types` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci COMMENT='Catalogue des alarmes';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `alarm_definitions` WRITE;
/*!40000 ALTER TABLE `alarm_definitions` DISABLE KEYS */;
INSERT INTO `alarm_definitions` VALUES (1,'missing_document','Documents obligatoires manquants',NULL,'missing_document',NULL,NULL,NULL,NULL,0,1,'2026-12-11 10:40:17',NULL,'migration',NULL);
INSERT INTO `alarm_definitions` VALUES (2,'computed_vols_sans_cotisation','Vols sans cotisation',NULL,'computed',NULL,'vols_sans_cotisation',NULL,NULL,0,1,'2026-12-11 10:40:17',NULL,'migration',NULL);
INSERT INTO `alarm_definitions` VALUES (3,'computed_vols_sans_licence','Vols sans licence',NULL,'computed',NULL,'vols_sans_licence',NULL,NULL,0,1,'2026-12-11 10:40:17',NULL,'migration',NULL);
INSERT INTO `alarm_definitions` VALUES (4,'computed_emport_passager','Emport passager',NULL,'computed',NULL,'emport_passager',NULL,NULL,15,1,'2026-12-11 10:40:17',NULL,'migration',NULL);
INSERT INTO `alarm_definitions` VALUES (5,'computed_inactivite','120 jours sans voler',NULL,'computed',NULL,'inactivite',NULL,NULL,15,1,'2026-12-11 10:40:17',NULL,'migration',NULL);
INSERT INTO `alarm_definitions` VALUES (6,'computed_remorquages','Remorquage (10 remorqués en 12 mois)',NULL,'computed',NULL,'remorquages',NULL,NULL,15,1,'2026-12-11 10:40:17',NULL,'migration',NULL);
INSERT INTO `alarm_definitions` VALUES (7,'computed_compte_debiteur','Compte débiteur',NULL,'computed',NULL,'compte_debiteur',NULL,NULL,0,1,'2026-12-11 10:40:17',NULL,'migration',NULL);
/*!40000 ALTER TABLE `alarm_definitions` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `alarm_dismissals`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `alarm_dismissals` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `alarm_definition_id` int(11) unsigned NOT NULL,
  `alarm_key` varchar(191) NOT NULL COMMENT 'Clé de l''occurrence (AlarmItem.key)',
  `label` varchar(255) DEFAULT NULL COMMENT 'Libellé de l''occurrence à la désactivation',
  `member_login` varchar(25) DEFAULT NULL COMMENT 'Membre pour qui elle est désactivée, NULL = pour tout le monde',
  `until_date` date DEFAULT NULL COMMENT 'Désactivée jusqu''à cette date incluse, NULL = définitive',
  `reason` varchar(255) DEFAULT NULL,
  `state_snapshot` enum('upcoming','active') NOT NULL,
  `due_date_snapshot` date DEFAULT NULL,
  `reactivated_at` datetime DEFAULT NULL COMMENT 'NULL = désactivation en cours',
  `reactivated_by` varchar(25) DEFAULT NULL COMMENT 'NULL = réactivation automatique',
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `created_by` varchar(25) DEFAULT NULL,
  `updated_by` varchar(25) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_alarm_dismissals_key` (`alarm_key`),
  KEY `idx_alarm_dismissals_current` (`reactivated_at`),
  KEY `fk_alarm_dismissals_definition` (`alarm_definition_id`),
  KEY `fk_alarm_dismissals_login` (`member_login`),
  CONSTRAINT `fk_alarm_dismissals_definition` FOREIGN KEY (`alarm_definition_id`) REFERENCES `alarm_definitions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_alarm_dismissals_login` FOREIGN KEY (`member_login`) REFERENCES `membres` (`mlogin`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci COMMENT='Désactivations d''occurrences d''alarmes';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `alarm_dismissals` WRITE;
/*!40000 ALTER TABLE `alarm_dismissals` DISABLE KEYS */;
/*!40000 ALTER TABLE `alarm_dismissals` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `alarm_member_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `alarm_member_settings` (
  `member_login` varchar(25) NOT NULL,
  `channel_email` tinyint(1) NOT NULL DEFAULT 0,
  `channel_motd` tinyint(1) NOT NULL DEFAULT 0,
  `sms` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'Rappel SMS le jour de synthèse',
  `frequency` enum('immediate','weekly','monthly') NOT NULL DEFAULT 'weekly',
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `created_by` varchar(25) DEFAULT NULL,
  `updated_by` varchar(25) DEFAULT NULL,
  PRIMARY KEY (`member_login`),
  CONSTRAINT `fk_alarm_settings_login` FOREIGN KEY (`member_login`) REFERENCES `membres` (`mlogin`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci COMMENT='Réglages des alarmes par membre';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `alarm_member_settings` WRITE;
/*!40000 ALTER TABLE `alarm_member_settings` DISABLE KEYS */;
/*!40000 ALTER TABLE `alarm_member_settings` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `alarm_subscription_optouts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `alarm_subscription_optouts` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `subscription_id` int(11) unsigned NOT NULL,
  `member_login` varchar(25) NOT NULL,
  `section_id` int(11) DEFAULT NULL COMMENT 'Case retirée : section, NULL = Club',
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `created_by` varchar(25) DEFAULT NULL,
  `updated_by` varchar(25) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_alarm_optouts` (`subscription_id`,`member_login`),
  KEY `fk_alarm_optouts_login` (`member_login`),
  KEY `fk_alarm_optouts_section` (`section_id`),
  CONSTRAINT `fk_alarm_optouts_login` FOREIGN KEY (`member_login`) REFERENCES `membres` (`mlogin`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_alarm_optouts_section` FOREIGN KEY (`section_id`) REFERENCES `sections` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_alarm_optouts_subscription` FOREIGN KEY (`subscription_id`) REFERENCES `alarm_subscriptions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci COMMENT='Cases retirées d''un abonnement de catégorie';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `alarm_subscription_optouts` WRITE;
/*!40000 ALTER TABLE `alarm_subscription_optouts` DISABLE KEYS */;
/*!40000 ALTER TABLE `alarm_subscription_optouts` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `alarm_subscriptions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `alarm_subscriptions` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `alarm_definition_id` int(11) unsigned NOT NULL,
  `subscriber_login` varchar(25) DEFAULT NULL COMMENT 'Abonné individuel',
  `role_id` int(11) DEFAULT NULL COMMENT 'Catégorie : FK types_roles',
  `section_id` int(11) DEFAULT NULL COMMENT 'Colonne : section ; NULL = Club (individuel), sections du rôle + Club (catégorie)',
  `mandatory` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'Non désabonnable par le membre',
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `created_by` varchar(25) DEFAULT NULL,
  `updated_by` varchar(25) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_alarm_subscriptions_def` (`alarm_definition_id`),
  KEY `idx_alarm_subscriptions_login` (`subscriber_login`),
  KEY `idx_alarm_subscriptions_role` (`role_id`,`section_id`),
  KEY `fk_alarm_subscriptions_section` (`section_id`),
  CONSTRAINT `fk_alarm_subscriptions_def` FOREIGN KEY (`alarm_definition_id`) REFERENCES `alarm_definitions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_alarm_subscriptions_login` FOREIGN KEY (`subscriber_login`) REFERENCES `membres` (`mlogin`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_alarm_subscriptions_role` FOREIGN KEY (`role_id`) REFERENCES `types_roles` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_alarm_subscriptions_section` FOREIGN KEY (`section_id`) REFERENCES `sections` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci COMMENT='Abonnements aux alarmes : un abonné ou une catégorie, par section';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `alarm_subscriptions` WRITE;
/*!40000 ALTER TABLE `alarm_subscriptions` DISABLE KEYS */;
/*!40000 ALTER TABLE `alarm_subscriptions` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `archived_documents`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `archived_documents` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `document_type_id` int(11) unsigned DEFAULT NULL COMMENT 'Type de document',
  `pilot_login` varchar(25) DEFAULT NULL COMMENT 'Pilote associe (NULL si club/section)',
  `section_id` int(11) DEFAULT NULL COMMENT 'Section associee',
  `vld_id` int(11) DEFAULT NULL,
  `machine_immat` varchar(20) DEFAULT NULL,
  `file_path` varchar(255) NOT NULL COMMENT 'Chemin du fichier',
  `original_filename` varchar(255) NOT NULL COMMENT 'Nom fichier original',
  `description` varchar(255) DEFAULT NULL COMMENT 'Description libre',
  `uploaded_by` varchar(25) NOT NULL COMMENT 'Utilisateur ayant uploade',
  `uploaded_at` datetime NOT NULL COMMENT 'Date upload',
  `valid_from` date DEFAULT NULL COMMENT 'Date debut validite',
  `valid_until` date DEFAULT NULL COMMENT 'Date fin validite',
  `alarm_disabled` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'Alerte desactivee par admin',
  `previous_version_id` bigint(20) unsigned DEFAULT NULL COMMENT 'Lien vers version precedente',
  `is_current_version` tinyint(1) NOT NULL DEFAULT 1 COMMENT 'Version courante',
  `file_size` int(11) unsigned DEFAULT NULL COMMENT 'Taille fichier en octets',
  `mime_type` varchar(64) DEFAULT NULL COMMENT 'Type MIME',
  `validation_status` enum('pending','approved','rejected') NOT NULL DEFAULT 'approved' COMMENT 'Statut de validation',
  `validated_by` varchar(25) DEFAULT NULL COMMENT 'Utilisateur ayant valide',
  `validated_at` datetime DEFAULT NULL COMMENT 'Date de validation',
  `rejection_reason` varchar(255) DEFAULT NULL COMMENT 'Motif du refus',
  `updated_by` varchar(25) DEFAULT NULL COMMENT 'User who last updated metadata',
  PRIMARY KEY (`id`),
  KEY `idx_pilot` (`pilot_login`),
  KEY `idx_section` (`section_id`),
  KEY `idx_type` (`document_type_id`),
  KEY `idx_expiration` (`valid_until`),
  KEY `idx_current` (`is_current_version`),
  KEY `idx_alarm` (`alarm_disabled`),
  KEY `idx_validation_status` (`validation_status`),
  KEY `fk_archived_documents_prev` (`previous_version_id`),
  KEY `fk_archived_documents_vld` (`vld_id`),
  CONSTRAINT `fk_archived_documents_pilot` FOREIGN KEY (`pilot_login`) REFERENCES `membres` (`mlogin`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_archived_documents_prev` FOREIGN KEY (`previous_version_id`) REFERENCES `archived_documents` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_archived_documents_section` FOREIGN KEY (`section_id`) REFERENCES `sections` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_archived_documents_type` FOREIGN KEY (`document_type_id`) REFERENCES `document_types` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `fk_archived_documents_vld` FOREIGN KEY (`vld_id`) REFERENCES `vols_decouverte` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci COMMENT='Documents archives avec expiration';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `archived_documents` WRITE;
/*!40000 ALTER TABLE `archived_documents` DISABLE KEYS */;
/*!40000 ALTER TABLE `archived_documents` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `associations_ecriture`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `associations_ecriture` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `string_releve` varchar(512) NOT NULL,
  `id_ecriture_gvv` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_associations_ecriture_ecritures` (`id_ecriture_gvv`),
  CONSTRAINT `fk_associations_ecriture_ecritures` FOREIGN KEY (`id_ecriture_gvv`) REFERENCES `ecritures` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `associations_ecriture` WRITE;
/*!40000 ALTER TABLE `associations_ecriture` DISABLE KEYS */;
/*!40000 ALTER TABLE `associations_ecriture` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `associations_of`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `associations_of` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `id_compte_of` int(11) NOT NULL,
  `nom_of` varchar(60) NOT NULL,
  `id_compte_gvv` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_associations_of_comptes` (`id_compte_gvv`),
  CONSTRAINT `fk_associations_of_comptes` FOREIGN KEY (`id_compte_gvv`) REFERENCES `comptes` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `associations_of` WRITE;
/*!40000 ALTER TABLE `associations_of` DISABLE KEYS */;
/*!40000 ALTER TABLE `associations_of` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `associations_releve`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `associations_releve` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `string_releve` varchar(128) NOT NULL,
  `type` varchar(60) DEFAULT NULL,
  `id_compte_gvv` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_associations_releve_comptes` (`id_compte_gvv`),
  CONSTRAINT `fk_associations_releve_comptes` FOREIGN KEY (`id_compte_gvv`) REFERENCES `comptes` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `associations_releve` WRITE;
/*!40000 ALTER TABLE `associations_releve` DISABLE KEYS */;
/*!40000 ALTER TABLE `associations_releve` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `attachments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `attachments` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `referenced_table` varchar(128) DEFAULT NULL,
  `referenced_id` varchar(128) DEFAULT NULL,
  `user_id` varchar(25) DEFAULT NULL,
  `filename` varchar(128) DEFAULT NULL,
  `description` varchar(124) DEFAULT NULL,
  `file` varchar(255) DEFAULT NULL,
  `club` int(11) DEFAULT 0 COMMENT 'Commentaire gestion multi-section',
  `file_backup` varchar(255) DEFAULT NULL COMMENT 'Backup of original file path before section reorganization',
  `created_by` varchar(25) DEFAULT NULL COMMENT 'User who created the row',
  `created_at` datetime DEFAULT NULL COMMENT 'Creation timestamp',
  `updated_by` varchar(25) DEFAULT NULL COMMENT 'User who last updated the row',
  `updated_at` datetime DEFAULT NULL COMMENT 'Last update timestamp',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `attachments` WRITE;
/*!40000 ALTER TABLE `attachments` DISABLE KEYS */;
/*!40000 ALTER TABLE `attachments` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `authorization_audit_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `authorization_audit_log` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `action_type` enum('grant_role','revoke_role','modify_permission','access_denied','access_granted') NOT NULL,
  `actor_user_id` int(11) DEFAULT NULL,
  `target_user_id` int(11) DEFAULT NULL,
  `types_roles_id` int(11) DEFAULT NULL,
  `section_id` int(11) DEFAULT NULL,
  `controller` varchar(64) DEFAULT NULL,
  `action` varchar(64) DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `details` text DEFAULT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_actor` (`actor_user_id`),
  KEY `idx_target` (`target_user_id`),
  KEY `idx_timestamp` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `authorization_audit_log` WRITE;
/*!40000 ALTER TABLE `authorization_audit_log` DISABLE KEYS */;
/*!40000 ALTER TABLE `authorization_audit_log` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `briefing_tokens`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `briefing_tokens` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `vld_id` int(11) NOT NULL,
  `token` varchar(64) NOT NULL,
  `created_at` datetime NOT NULL,
  `expires_at` datetime DEFAULT NULL,
  `used_at` datetime DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_briefing_tokens_token` (`token`),
  KEY `fk_briefing_tokens_vld` (`vld_id`),
  CONSTRAINT `fk_briefing_tokens_vld` FOREIGN KEY (`vld_id`) REFERENCES `vols_decouverte` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `briefing_tokens` WRITE;
/*!40000 ALTER TABLE `briefing_tokens` DISABLE KEYS */;
/*!40000 ALTER TABLE `briefing_tokens` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `calendar`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `calendar` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `date` date DEFAULT NULL COMMENT 'Deprecated - use start_datetime/end_datetime',
  `start_datetime` datetime NOT NULL COMMENT 'Presence start date/time',
  `end_datetime` datetime NOT NULL COMMENT 'Presence end date/time',
  `full_day` tinyint(1) NOT NULL DEFAULT 1 COMMENT 'True = journée complète (00:00-23:59), False = heures spécifiques',
  `mlogin` varchar(64) NOT NULL,
  `role` varchar(64) NOT NULL,
  `commentaire` varchar(256) NOT NULL,
  `color` varchar(7) DEFAULT NULL,
  `status` enum('confirmed','pending','completed','cancelled') DEFAULT 'confirmed' COMMENT 'Presence status',
  `created_by` varchar(64) DEFAULT NULL COMMENT 'User who created the presence',
  `updated_by` varchar(64) DEFAULT NULL COMMENT 'User who last updated the presence',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp() COMMENT 'Creation timestamp',
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp() COMMENT 'Last update timestamp',
  PRIMARY KEY (`id`),
  KEY `idx_date_range` (`start_datetime`,`end_datetime`),
  KEY `idx_mlogin` (`mlogin`),
  KEY `idx_status` (`status`),
  KEY `idx_full_day` (`full_day`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_bin;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `calendar` WRITE;
/*!40000 ALTER TABLE `calendar` DISABLE KEYS */;
/*!40000 ALTER TABLE `calendar` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `categorie`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `categorie` (
  `id` int(11) NOT NULL AUTO_INCREMENT COMMENT 'Identifiant',
  `nom` varchar(32) NOT NULL COMMENT 'Nom',
  `description` varchar(80) DEFAULT NULL COMMENT 'Commentaire',
  `parent` int(11) NOT NULL DEFAULT 0 COMMENT 'Catégorie parente',
  `type` int(11) NOT NULL DEFAULT 0 COMMENT 'Type de catégorie',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_general_ci ROW_FORMAT=DYNAMIC COMMENT='Catégorie d''écritures pour comptabilité analytique';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `categorie` WRITE;
/*!40000 ALTER TABLE `categorie` DISABLE KEYS */;
/*!40000 ALTER TABLE `categorie` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `categories_facturation`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `categories_facturation` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nom` varchar(64) NOT NULL,
  `role` varchar(32) DEFAULT NULL COMMENT 'Sens particulier pour GVV, NULL sinon',
  `actif` tinyint(1) NOT NULL DEFAULT 1 COMMENT 'Peut être affectée à un membre',
  `created_by` varchar(25) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_by` varchar(25) DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_categories_facturation_nom` (`nom`),
  UNIQUE KEY `uk_categories_facturation_role` (`role`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `categories_facturation` WRITE;
/*!40000 ALTER TABLE `categories_facturation` DISABLE KEYS */;
INSERT INTO `categories_facturation` VALUES (1,'Moins de 25 ans','moins_25_ans',1,NULL,'2026-12-29 21:07:22',NULL,NULL);
/*!40000 ALTER TABLE `categories_facturation` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `ci_sessions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `ci_sessions` (
  `session_id` varchar(40) NOT NULL DEFAULT '0',
  `ip_address` varchar(16) NOT NULL DEFAULT '0',
  `user_agent` varchar(150) NOT NULL,
  `last_activity` int(10) unsigned NOT NULL DEFAULT 0,
  `user_data` text DEFAULT NULL,
  PRIMARY KEY (`session_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_bin ROW_FORMAT=DYNAMIC;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `ci_sessions` WRITE;
/*!40000 ALTER TABLE `ci_sessions` DISABLE KEYS */;
/*!40000 ALTER TABLE `ci_sessions` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `clotures`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `clotures` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `section` int(11) DEFAULT NULL,
  `date` date DEFAULT NULL,
  `description` varchar(124) DEFAULT NULL,
  `statut` enum('en_vigueur','retiree') NOT NULL DEFAULT 'en_vigueur' COMMENT 'retiree : exercice rouvert, sans effet',
  `photo_apres_coup` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'Photographie prise après le jour de la clôture',
  `created_at` datetime DEFAULT NULL,
  `created_by` varchar(25) DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `updated_by` varchar(25) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `section_date` (`section`,`date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `clotures` WRITE;
/*!40000 ALTER TABLE `clotures` DISABLE KEYS */;
/*!40000 ALTER TABLE `clotures` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `clotures_ecarts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `clotures_ecarts` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `historique_id` int(11) NOT NULL,
  `compte_id` int(11) NOT NULL,
  `codec` varchar(10) NOT NULL DEFAULT '',
  `nom` varchar(124) NOT NULL DEFAULT '',
  `debit_avant` decimal(14,2) NOT NULL DEFAULT 0.00,
  `credit_avant` decimal(14,2) NOT NULL DEFAULT 0.00,
  `debit_apres` decimal(14,2) NOT NULL DEFAULT 0.00,
  `credit_apres` decimal(14,2) NOT NULL DEFAULT 0.00,
  `created_at` datetime DEFAULT NULL,
  `created_by` varchar(25) DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `updated_by` varchar(25) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `historique_id` (`historique_id`),
  CONSTRAINT `fk_clotures_ecarts_historique` FOREIGN KEY (`historique_id`) REFERENCES `clotures_historique` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Changements autorisés d''une photographie';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `clotures_ecarts` WRITE;
/*!40000 ALTER TABLE `clotures_ecarts` DISABLE KEYS */;
/*!40000 ALTER TABLE `clotures_ecarts` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `clotures_historique`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `clotures_historique` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `cloture_id` bigint(20) unsigned DEFAULT NULL,
  `section` int(11) NOT NULL,
  `action` varchar(20) NOT NULL,
  `ancienne_date` date DEFAULT NULL,
  `nouvelle_date` date DEFAULT NULL,
  `motif` text DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `created_by` varchar(25) DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `updated_by` varchar(25) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `section` (`section`),
  KEY `cloture_id` (`cloture_id`),
  CONSTRAINT `fk_clotures_historique_cloture` FOREIGN KEY (`cloture_id`) REFERENCES `clotures` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Clôtures, réouvertures, écarts acceptés';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `clotures_historique` WRITE;
/*!40000 ALTER TABLE `clotures_historique` DISABLE KEYS */;
/*!40000 ALTER TABLE `clotures_historique` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `clotures_soldes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `clotures_soldes` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `cloture_id` bigint(20) unsigned NOT NULL,
  `compte_id` int(11) NOT NULL COMMENT 'Sans clé étrangère : survit au compte',
  `codec` varchar(10) NOT NULL DEFAULT '',
  `nom` varchar(124) NOT NULL DEFAULT '',
  `debit` decimal(14,2) NOT NULL DEFAULT 0.00,
  `credit` decimal(14,2) NOT NULL DEFAULT 0.00,
  `created_at` datetime DEFAULT NULL,
  `created_by` varchar(25) DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `updated_by` varchar(25) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `cloture_compte` (`cloture_id`,`compte_id`),
  CONSTRAINT `fk_clotures_soldes_cloture` FOREIGN KEY (`cloture_id`) REFERENCES `clotures` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Photographie des soldes à la date de gel';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `clotures_soldes` WRITE;
/*!40000 ALTER TABLE `clotures_soldes` DISABLE KEYS */;
/*!40000 ALTER TABLE `clotures_soldes` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `comptes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `comptes` (
  `id` int(11) NOT NULL AUTO_INCREMENT COMMENT 'Identifiant',
  `nom` varchar(48) NOT NULL COMMENT 'Nom du compte',
  `pilote` varchar(25) DEFAULT NULL COMMENT 'Référence du pilote',
  `desc` varchar(80) DEFAULT NULL COMMENT 'Description',
  `codec` varchar(10) NOT NULL COMMENT 'Code comptable',
  `actif` tinyint(1) NOT NULL DEFAULT 1 COMMENT 'Actif = 1, passif = 0',
  `debit` decimal(14,2) NOT NULL DEFAULT 0.00 COMMENT 'Débit',
  `credit` decimal(14,2) NOT NULL DEFAULT 0.00 COMMENT 'Crédit',
  `saisie_par` varchar(25) NOT NULL DEFAULT '""' COMMENT 'Créateur',
  `club` int(11) DEFAULT 0 COMMENT 'Gestion multi-club',
  `masked` tinyint(1) NOT NULL DEFAULT 0,
  `created_by` varchar(25) DEFAULT NULL COMMENT 'User who created the row',
  `created_at` datetime DEFAULT NULL COMMENT 'Creation timestamp',
  `updated_by` varchar(25) DEFAULT NULL COMMENT 'User who last updated the row',
  `updated_at` datetime DEFAULT NULL COMMENT 'Last update timestamp',
  PRIMARY KEY (`id`),
  KEY `codec` (`codec`),
  KEY `pilote` (`pilote`),
  CONSTRAINT `fk_comptes_planc` FOREIGN KEY (`codec`) REFERENCES `planc` (`pcode`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci ROW_FORMAT=DYNAMIC;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `comptes` WRITE;
/*!40000 ALTER TABLE `comptes` DISABLE KEYS */;
INSERT INTO `comptes` VALUES (292,'Immobilisations','','Immobilisations','215',1,0.00,0.00,'testadmin',1,0,'testadmin',NULL,'testadmin',NULL);
INSERT INTO `comptes` VALUES (293,'Fonds associatifs','','Fonds associatifs','102',1,0.00,0.00,'testadmin',1,0,'testadmin',NULL,'testadmin',NULL);
INSERT INTO `comptes` VALUES (294,'Banque','','Banque','512',1,850.47,152.63,'testadmin',1,0,'testadmin',NULL,'testadmin',NULL);
INSERT INTO `comptes` VALUES (295,'Emprunt','','Emprunt','164',1,0.00,0.00,'testadmin',1,0,'testadmin',NULL,'testadmin',NULL);
INSERT INTO `comptes` VALUES (296,'Atelier de la Somme','','Fournisseur','401',1,350.00,350.00,'testadmin',1,0,'testadmin',NULL,'testadmin',NULL);
INSERT INTO `comptes` VALUES (297,'Frais de bureau','','Frais de bureau','606',1,25.50,0.00,'testadmin',1,0,'testadmin',NULL,'testadmin',NULL);
INSERT INTO `comptes` VALUES (298,'Essence plus huile','','Essence plus huile','606',1,125.50,0.00,'testadmin',1,0,'testadmin',NULL,'testadmin',NULL);
INSERT INTO `comptes` VALUES (299,'Entretien','','Entretien','615',1,350.00,350.00,'testadmin',1,0,'testadmin',NULL,'testadmin',NULL);
INSERT INTO `comptes` VALUES (300,'Assurances','','Assurances','616',1,0.00,0.00,'testadmin',1,0,'testadmin',NULL,'testadmin',NULL);
INSERT INTO `comptes` VALUES (301,'Heures de vol planeur','','Heures de vol planeur','706',1,0.00,0.00,'testadmin',1,0,'testadmin',NULL,'testadmin',NULL);
INSERT INTO `comptes` VALUES (302,'Heures de vol avion','','Heures de vol avion','706',1,0.00,0.00,'testadmin',1,0,'testadmin',NULL,'testadmin',NULL);
INSERT INTO `comptes` VALUES (303,'Heures de vol ULM','','Heures de vol ULM','706',1,0.00,0.00,'testadmin',1,0,'testadmin',NULL,'testadmin',NULL);
INSERT INTO `comptes` VALUES (304,'Subventions','','Subventions','74',1,0.00,0.00,'testadmin',1,0,'testadmin',NULL,'testadmin',NULL);
INSERT INTO `comptes` VALUES (309,'Boutique','','Boutique','707',1,0.00,0.00,'testadmin',1,0,'testadmin',NULL,'testadmin',NULL);
/*!40000 ALTER TABLE `comptes` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `configuration`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `configuration` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `cle` varchar(128) NOT NULL,
  `valeur` text DEFAULT NULL,
  `lang` varchar(10) DEFAULT NULL,
  `categorie` varchar(64) DEFAULT NULL,
  `club` int(11) DEFAULT NULL,
  `description` varchar(128) DEFAULT NULL,
  `file` varchar(255) DEFAULT NULL COMMENT 'Fichier de configuration',
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `created_by` varchar(50) DEFAULT NULL,
  `updated_by` varchar(50) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_cle_lang_club` (`cle`,`lang`,`club`),
  KEY `idx_cle` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `configuration` WRITE;
/*!40000 ALTER TABLE `configuration` DISABLE KEYS */;
INSERT INTO `configuration` VALUES (17,'relances.seuil_alarme','300',NULL,'relances',NULL,'Seuil alarme (jaune) pour la page Relances en euros',NULL,NULL,NULL,NULL,NULL);
INSERT INTO `configuration` VALUES (18,'relances.seuil_critique','500',NULL,'relances',NULL,'Seuil critique (rouge) pour la page Relances en euros',NULL,NULL,NULL,NULL,NULL);
/*!40000 ALTER TABLE `configuration` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `cotisation_produits`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `cotisation_produits` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `section_id` int(11) NOT NULL COMMENT 'Identifiant de la section',
  `libelle` varchar(150) NOT NULL COMMENT 'Libellé du produit de cotisation',
  `montant` decimal(10,2) NOT NULL COMMENT 'Montant en euros',
  `annee` int(4) NOT NULL COMMENT 'Année de validité de la cotisation',
  `compte_cotisation_id` int(11) NOT NULL COMMENT 'Compte 417 à créditer',
  `actif` tinyint(1) NOT NULL DEFAULT 1 COMMENT 'Produit actif (visible au pilote)',
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `created_by` varchar(50) DEFAULT NULL,
  `updated_by` varchar(50) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_section_actif` (`section_id`,`actif`),
  KEY `idx_section_annee` (`section_id`,`annee`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `cotisation_produits` WRITE;
/*!40000 ALTER TABLE `cotisation_produits` DISABLE KEYS */;
/*!40000 ALTER TABLE `cotisation_produits` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `dashboard_shortcuts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `dashboard_shortcuts` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `dashboard` varchar(50) NOT NULL COMMENT 'valeur welcome.php section(): user/flights/treasurer/formation/maintenance/admin_club/admin_sys/dev',
  `section` varchar(100) DEFAULT NULL COMMENT 'sous-titre de regroupement dans le dashboard, NULL = non catégorisé',
  `title_key` varchar(100) DEFAULT NULL,
  `title` varchar(100) NOT NULL,
  `description_key` varchar(255) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `url` varchar(255) NOT NULL,
  `icon` varchar(50) DEFAULT NULL COMMENT 'classe Font Awesome, ex. fa-file-signature',
  `color` varchar(20) DEFAULT NULL COMMENT 'classe Bootstrap text-*, ex. text-primary',
  `role_required` varchar(50) DEFAULT NULL COMMENT 'NULL = tous ; sinon types_roles.nom',
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `active` tinyint(1) NOT NULL DEFAULT 1,
  `club_id` int(11) DEFAULT NULL COMMENT 'NULL = toutes sections',
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `created_by` varchar(50) DEFAULT NULL,
  `updated_by` varchar(50) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_dashboard_shortcuts_lookup` (`dashboard`,`active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `dashboard_shortcuts` WRITE;
/*!40000 ALTER TABLE `dashboard_shortcuts` DISABLE KEYS */;
/*!40000 ALTER TABLE `dashboard_shortcuts` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `data_access_rules`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `data_access_rules` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `types_roles_id` int(11) NOT NULL,
  `table_name` varchar(64) NOT NULL,
  `access_scope` enum('own','section','all') NOT NULL DEFAULT 'own',
  `field_name` varchar(64) DEFAULT NULL,
  `section_field` varchar(64) DEFAULT NULL,
  `description` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_rule` (`types_roles_id`,`table_name`,`access_scope`),
  CONSTRAINT `fk_data_access_rules_role` FOREIGN KEY (`types_roles_id`) REFERENCES `types_roles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `data_access_rules` WRITE;
/*!40000 ALTER TABLE `data_access_rules` DISABLE KEYS */;
/*!40000 ALTER TABLE `data_access_rules` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `document_types`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `document_types` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(32) NOT NULL COMMENT 'Code unique (ex: medical, insurance, license)',
  `name` varchar(128) NOT NULL COMMENT 'Libelle affiche',
  `section_id` int(11) DEFAULT NULL COMMENT 'Section specifique (NULL = toutes sections)',
  `scope` enum('pilot','section','club','machine') NOT NULL DEFAULT 'pilot' COMMENT 'Portee du document',
  `required` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'Document obligatoire',
  `required_role_id` int(11) DEFAULT NULL COMMENT 'Obligatoire seulement pour le rôle (vide = tous les pilotes)',
  `has_expiration` tinyint(1) NOT NULL DEFAULT 1 COMMENT 'Document avec date expiration',
  `storage_by_year` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'Stockage organise par annee',
  `alert_days_before` int(11) DEFAULT 30 COMMENT 'Jours avant expiration pour alerte',
  `alarm_enabled` tinyint(1) NOT NULL DEFAULT 1 COMMENT 'Alarmes possibles sur ce type',
  `active` tinyint(1) NOT NULL DEFAULT 1 COMMENT 'Type actif',
  `is_private` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'Acces aux fichiers restreint au bureau, admins et proprietaire',
  `is_admin_only` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'If 1, hidden from pilot my_documents view, visible to admins only',
  `display_order` int(11) NOT NULL DEFAULT 0 COMMENT 'Ordre affichage',
  `created_by` varchar(25) DEFAULT NULL COMMENT 'User who created the row',
  `created_at` datetime DEFAULT NULL COMMENT 'Creation timestamp',
  `updated_by` varchar(25) DEFAULT NULL COMMENT 'User who last updated the row',
  `updated_at` datetime DEFAULT NULL COMMENT 'Last update timestamp',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_code_section` (`code`,`section_id`),
  KEY `idx_section` (`section_id`),
  KEY `fk_document_types_required_role` (`required_role_id`),
  CONSTRAINT `fk_document_types_required_role` FOREIGN KEY (`required_role_id`) REFERENCES `types_roles` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_document_types_section` FOREIGN KEY (`section_id`) REFERENCES `sections` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci COMMENT='Types de documents et regles associees';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `document_types` WRITE;
/*!40000 ALTER TABLE `document_types` DISABLE KEYS */;
INSERT INTO `document_types` VALUES (32,'maintenance_programme','Programme entretien',NULL,'machine',0,NULL,0,0,NULL,1,1,0,0,20,NULL,NULL,NULL,NULL);
INSERT INTO `document_types` VALUES (33,'maintenance_bulletin','Bulletin de service',NULL,'machine',0,NULL,0,0,NULL,1,1,0,0,21,NULL,NULL,NULL,NULL);
INSERT INTO `document_types` VALUES (34,'maintenance_compte_rendu','Compte rendu de maintenance',NULL,'machine',0,NULL,0,0,NULL,1,1,0,0,22,NULL,NULL,NULL,NULL);
/*!40000 ALTER TABLE `document_types` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `ecritures`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `ecritures` (
  `id` int(11) NOT NULL AUTO_INCREMENT COMMENT 'Identifiant',
  `annee_exercise` int(11) NOT NULL COMMENT 'Année d''exercice',
  `date_creation` date NOT NULL COMMENT 'Date',
  `date_op` date NOT NULL COMMENT 'Date de l''opération',
  `compte1` int(11) NOT NULL COMMENT 'Emploi',
  `compte2` int(11) NOT NULL COMMENT 'Ressource',
  `montant` decimal(14,2) NOT NULL COMMENT 'Montant de l''écriture',
  `description` varchar(255) DEFAULT NULL,
  `type` int(11) DEFAULT 0 COMMENT 'Type de paiement',
  `num_cheque` varchar(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci DEFAULT NULL COMMENT 'Numéro de piéce comptable',
  `saisie_par` varchar(25) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci NOT NULL COMMENT 'Opérateur',
  `gel` int(11) DEFAULT 0 COMMENT 'Vérifié',
  `club` int(11) DEFAULT 0 COMMENT 'Gestion multi-club',
  `achat` int(11) DEFAULT NULL COMMENT 'Achat correspondant',
  `quantite` varchar(11) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci DEFAULT '0' COMMENT 'Quantitè de l''achat',
  `prix` decimal(8,2) DEFAULT -1.00 COMMENT 'Prix de l''achat',
  `categorie` int(11) NOT NULL DEFAULT 0 COMMENT 'Catégorie de dépense ou recette',
  `cloture_id` bigint(20) unsigned DEFAULT NULL COMMENT 'Écriture de clôture : sa clôture',
  `annule_id` int(11) DEFAULT NULL COMMENT 'Écriture inverse : celle qu''elle annule',
  `created_by` varchar(25) DEFAULT NULL COMMENT 'User who created the row',
  `created_at` datetime DEFAULT NULL COMMENT 'Creation timestamp',
  `updated_by` varchar(25) DEFAULT NULL COMMENT 'User who last updated the row',
  `updated_at` datetime DEFAULT NULL COMMENT 'Last update timestamp',
  PRIMARY KEY (`id`),
  UNIQUE KEY `annule_id` (`annule_id`),
  KEY `compte1` (`compte1`),
  KEY `saisie_par` (`saisie_par`),
  KEY `compte2` (`compte2`),
  KEY `cloture_id` (`cloture_id`),
  CONSTRAINT `fk_ecritures_annule` FOREIGN KEY (`annule_id`) REFERENCES `ecritures` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_ecritures_cloture` FOREIGN KEY (`cloture_id`) REFERENCES `clotures` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_bin ROW_FORMAT=DYNAMIC;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `ecritures` WRITE;
/*!40000 ALTER TABLE `ecritures` DISABLE KEYS */;
/*!40000 ALTER TABLE `ecritures` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `email_list_external`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `email_list_external` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `email_list_id` int(11) NOT NULL,
  `external_email` varchar(255) NOT NULL,
  `external_name` varchar(100) DEFAULT NULL,
  `source_file` varchar(255) DEFAULT NULL COMMENT 'Filename source if imported from file (NULL if manually added)',
  `added_at` datetime NOT NULL DEFAULT current_timestamp() COMMENT 'When email was added',
  PRIMARY KEY (`id`),
  KEY `idx_email_list_id` (`email_list_id`),
  CONSTRAINT `fk_ele_email_list_id` FOREIGN KEY (`email_list_id`) REFERENCES `email_lists` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `email_list_external` WRITE;
/*!40000 ALTER TABLE `email_list_external` DISABLE KEYS */;
/*!40000 ALTER TABLE `email_list_external` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `email_list_members`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `email_list_members` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `email_list_id` int(11) NOT NULL,
  `membre_id` varchar(25) NOT NULL,
  `added_at` datetime NOT NULL DEFAULT current_timestamp() COMMENT 'When member was added',
  PRIMARY KEY (`id`),
  KEY `idx_email_list_id` (`email_list_id`),
  KEY `idx_membre_id` (`membre_id`),
  CONSTRAINT `fk_elm_email_list_id` FOREIGN KEY (`email_list_id`) REFERENCES `email_lists` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_elm_membre_id` FOREIGN KEY (`membre_id`) REFERENCES `membres` (`mlogin`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `email_list_members` WRITE;
/*!40000 ALTER TABLE `email_list_members` DISABLE KEYS */;
/*!40000 ALTER TABLE `email_list_members` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `email_list_roles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `email_list_roles` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `email_list_id` int(11) NOT NULL,
  `types_roles_id` int(11) NOT NULL,
  `section_id` int(11) NOT NULL,
  `granted_by` int(11) DEFAULT NULL,
  `granted_at` datetime NOT NULL DEFAULT current_timestamp() COMMENT 'When role was granted',
  `revoked_at` datetime DEFAULT NULL,
  `notes` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_email_list_id` (`email_list_id`),
  KEY `idx_types_roles_id` (`types_roles_id`),
  KEY `idx_section_id` (`section_id`),
  CONSTRAINT `fk_elr_email_list_id` FOREIGN KEY (`email_list_id`) REFERENCES `email_lists` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_elr_section_id` FOREIGN KEY (`section_id`) REFERENCES `sections` (`id`),
  CONSTRAINT `fk_elr_types_roles_id` FOREIGN KEY (`types_roles_id`) REFERENCES `types_roles` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `email_list_roles` WRITE;
/*!40000 ALTER TABLE `email_list_roles` DISABLE KEYS */;
/*!40000 ALTER TABLE `email_list_roles` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `email_list_sublists`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `email_list_sublists` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `parent_list_id` int(11) NOT NULL COMMENT 'La liste parente qui contient des sous-listes',
  `child_list_id` int(11) NOT NULL COMMENT 'La liste simple incluse comme sous-liste',
  `added_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_parent_child` (`parent_list_id`,`child_list_id`),
  KEY `idx_parent` (`parent_list_id`),
  KEY `idx_child` (`child_list_id`),
  CONSTRAINT `fk_email_list_sublists_child` FOREIGN KEY (`child_list_id`) REFERENCES `email_lists` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `fk_email_list_sublists_parent` FOREIGN KEY (`parent_list_id`) REFERENCES `email_lists` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `email_list_sublists` WRITE;
/*!40000 ALTER TABLE `email_list_sublists` DISABLE KEYS */;
/*!40000 ALTER TABLE `email_list_sublists` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `email_lists`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `email_lists` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_bin NOT NULL,
  `description` text DEFAULT NULL,
  `active_member` enum('active','inactive','all') NOT NULL DEFAULT 'active',
  `visible` tinyint(1) DEFAULT 1,
  `created_by` int(11) NOT NULL COMMENT 'User ID who created the list',
  `created_at` datetime NOT NULL DEFAULT current_timestamp() COMMENT 'Creation timestamp',
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp() COMMENT 'Last update timestamp',
  `updated_by` int(11) DEFAULT NULL COMMENT 'User ID who last updated the list',
  `require_cotisation` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_name` (`name`),
  KEY `idx_created_by` (`created_by`),
  CONSTRAINT `fk_email_lists_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `email_lists` WRITE;
/*!40000 ALTER TABLE `email_lists` DISABLE KEYS */;
/*!40000 ALTER TABLE `email_lists` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `events`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `events` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `emlogin` varchar(25) NOT NULL,
  `etype` int(11) NOT NULL,
  `edate` date DEFAULT NULL,
  `evaid` double DEFAULT NULL,
  `evpid` double DEFAULT NULL,
  `ecomment` varchar(128) DEFAULT NULL COMMENT 'Commentaire',
  `year` int(11) DEFAULT NULL COMMENT 'Année',
  `date_expiration` date DEFAULT NULL COMMENT 'date expiration',
  `signature_path` varchar(255) DEFAULT NULL COMMENT 'Chemin vers la signature image associée à cet événement',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_bin ROW_FORMAT=DYNAMIC;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `events` WRITE;
/*!40000 ALTER TABLE `events` DISABLE KEYS */;
/*!40000 ALTER TABLE `events` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `events_types`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `events_types` (
  `id` int(11) NOT NULL AUTO_INCREMENT COMMENT 'Numéro',
  `name` varchar(64) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci NOT NULL,
  `activite` tinyint(2) NOT NULL DEFAULT 0 COMMENT 'Activité associée',
  `en_vol` tinyint(4) NOT NULL COMMENT 'Associé à un vol',
  `multiple` tinyint(1) DEFAULT NULL COMMENT 'Multiple',
  `expirable` tinyint(1) DEFAULT NULL COMMENT 'a une date d_expiration',
  `ordre` tinyint(2) DEFAULT NULL COMMENT 'ordre d_affichage',
  `annual` tinyint(1) DEFAULT NULL COMMENT 'Evénement annuel',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_bin ROW_FORMAT=DYNAMIC;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `events_types` WRITE;
/*!40000 ALTER TABLE `events_types` DISABLE KEYS */;
INSERT INTO `events_types` VALUES (53,'FI ULM',2,0,0,1,90,0);
INSERT INTO `events_types` VALUES (54,'FE ULM',2,0,0,1,91,0);
/*!40000 ALTER TABLE `events_types` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `facturation_configs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `facturation_configs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `domaine` varchar(16) NOT NULL COMMENT 'avion ou planeur',
  `club` int(11) DEFAULT NULL COMMENT 'Section, NULL = configuration commune',
  `version` int(11) NOT NULL COMMENT 'Numéro dans le domaine',
  `statut` enum('brouillon','active','archivee') NOT NULL DEFAULT 'brouillon',
  `date_effet` date NOT NULL COMMENT 'Premier jour de vol concerné',
  `commentaire` varchar(255) DEFAULT NULL,
  `created_by` varchar(25) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_by` varchar(25) DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_facturation_configs_version` (`domaine`,`version`),
  KEY `idx_facturation_configs_vigueur` (`domaine`,`statut`,`date_effet`),
  KEY `fk_facturation_configs_club` (`club`),
  CONSTRAINT `fk_facturation_configs_club` FOREIGN KEY (`club`) REFERENCES `sections` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `facturation_configs` WRITE;
/*!40000 ALTER TABLE `facturation_configs` DISABLE KEYS */;
/*!40000 ALTER TABLE `facturation_configs` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `facturation_criteres`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `facturation_criteres` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `ligne_id` int(11) NOT NULL,
  `critere` varchar(32) NOT NULL,
  `valeur` varchar(64) NOT NULL COMMENT 'Une ligne par valeur acceptée',
  `created_by` varchar(25) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_by` varchar(25) DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_facturation_criteres_valeur` (`ligne_id`,`critere`,`valeur`),
  CONSTRAINT `fk_facturation_criteres_ligne` FOREIGN KEY (`ligne_id`) REFERENCES `facturation_lignes` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `facturation_criteres` WRITE;
/*!40000 ALTER TABLE `facturation_criteres` DISABLE KEYS */;
/*!40000 ALTER TABLE `facturation_criteres` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `facturation_lignes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `facturation_lignes` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `config_id` int(11) NOT NULL,
  `composante` varchar(32) NOT NULL COMMENT 'Grille de la ligne',
  `rang` int(11) NOT NULL COMMENT 'Ordre dans la grille',
  `produit_source` varchar(32) NOT NULL COMMENT 'Aucun, produit nommé ou tarif de la machine',
  `produit` varchar(32) DEFAULT NULL,
  `produit_defaut` varchar(32) DEFAULT NULL COMMENT 'Si la machine n''a pas le tarif demandé',
  `quantite_fonction` varchar(32) NOT NULL DEFAULT 'duree',
  `quantite_parametre` decimal(8,4) NOT NULL DEFAULT 1.0000,
  `quantite_seuil` int(11) DEFAULT NULL COMMENT 'Début des tranches (m), ou minutes non facturées',
  `quantite_pas` int(11) DEFAULT NULL COMMENT 'Largeur d''une tranche',
  `quantite_quota` int(11) DEFAULT NULL COMMENT 'Heures par an, au-delà la ligne suivante s''applique',
  `libelle` varchar(120) NOT NULL DEFAULT '',
  `facture_a` varchar(32) NOT NULL DEFAULT 'payeur' COMMENT 'payeur = partage habituel, ou pilote',
  `paiement` varchar(16) NOT NULL DEFAULT 'tarif' COMMENT 'tarif, ou ticket = ticket s''il en reste',
  `ticket_type` int(11) DEFAULT NULL COMMENT 'Type de ticket à décompter',
  `ignorer_prix_nul` tinyint(1) NOT NULL DEFAULT 0,
  `created_by` varchar(25) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_by` varchar(25) DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_facturation_lignes_rang` (`config_id`,`composante`,`rang`),
  CONSTRAINT `fk_facturation_lignes_config` FOREIGN KEY (`config_id`) REFERENCES `facturation_configs` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `facturation_lignes` WRITE;
/*!40000 ALTER TABLE `facturation_lignes` DISABLE KEYS */;
/*!40000 ALTER TABLE `facturation_lignes` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `form_config_params`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `form_config_params` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `club_id` int(11) DEFAULT NULL COMMENT 'NULL = portée globale',
  `param_key` varchar(100) NOT NULL,
  `param_value` text DEFAULT NULL,
  `param_label` varchar(255) NOT NULL,
  `param_description` text DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `created_by` varchar(50) DEFAULT NULL,
  `updated_by` varchar(50) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_form_config_key` (`club_id`,`param_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `form_config_params` WRITE;
/*!40000 ALTER TABLE `form_config_params` DISABLE KEYS */;
INSERT INTO `form_config_params` VALUES (1,NULL,'organisme_formation','','Organisme de formation','Nom et identification de l\'organisme de formation utilisé dans les attestations et certificats.','2026-12-11 11:40:14','2026-12-11 11:40:14',NULL,NULL);
/*!40000 ALTER TABLE `form_config_params` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `form_pages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `form_pages` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `form_id` int(11) NOT NULL,
  `page_number` int(11) NOT NULL,
  `title` varchar(255) DEFAULT NULL,
  `content_html` mediumtext DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `created_by` varchar(50) DEFAULT NULL,
  `updated_by` varchar(50) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_form_pages_number` (`form_id`,`page_number`),
  CONSTRAINT `fk_form_pages_form` FOREIGN KEY (`form_id`) REFERENCES `forms` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `form_pages` WRITE;
/*!40000 ALTER TABLE `form_pages` DISABLE KEYS */;
/*!40000 ALTER TABLE `form_pages` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `form_submission_deletions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `form_submission_deletions` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `form_id` int(11) NOT NULL,
  `submission_id` int(11) NOT NULL,
  `subject_type` varchar(50) DEFAULT NULL,
  `subject_id` int(11) DEFAULT NULL,
  `submitted_at` datetime DEFAULT NULL,
  `protected_until` date NOT NULL,
  `reason` text NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `created_by` varchar(50) DEFAULT NULL,
  `updated_by` varchar(50) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_form_submission_deletions_subject` (`subject_type`,`subject_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci COMMENT='Suppressions de réponses avant la fin de leur conservation';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `form_submission_deletions` WRITE;
/*!40000 ALTER TABLE `form_submission_deletions` DISABLE KEYS */;
/*!40000 ALTER TABLE `form_submission_deletions` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `form_submission_files`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `form_submission_files` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `submission_id` int(11) NOT NULL,
  `widget_name` varchar(100) DEFAULT NULL,
  `original_name` varchar(255) NOT NULL,
  `stored_name` varchar(255) NOT NULL,
  `mime_type` varchar(100) DEFAULT NULL,
  `size_bytes` int(11) DEFAULT NULL,
  `storage_path` varchar(500) NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `created_by` varchar(50) DEFAULT NULL,
  `updated_by` varchar(50) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_form_submission_files_submission` (`submission_id`),
  CONSTRAINT `fk_form_submission_files_submission` FOREIGN KEY (`submission_id`) REFERENCES `form_submissions` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `form_submission_files` WRITE;
/*!40000 ALTER TABLE `form_submission_files` DISABLE KEYS */;
/*!40000 ALTER TABLE `form_submission_files` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `form_submission_values`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `form_submission_values` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `submission_id` int(11) NOT NULL,
  `field_name` varchar(100) NOT NULL,
  `value_text` mediumtext DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `created_by` varchar(50) DEFAULT NULL,
  `updated_by` varchar(50) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_form_submission_value` (`submission_id`,`field_name`),
  CONSTRAINT `fk_form_submission_values_submission` FOREIGN KEY (`submission_id`) REFERENCES `form_submissions` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `form_submission_values` WRITE;
/*!40000 ALTER TABLE `form_submission_values` DISABLE KEYS */;
/*!40000 ALTER TABLE `form_submission_values` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `form_submissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `form_submissions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `form_id` int(11) NOT NULL,
  `submission_uuid` varchar(64) NOT NULL,
  `status` enum('started','submitted','archived') NOT NULL DEFAULT 'submitted',
  `submitter_email` varchar(255) DEFAULT NULL,
  `submitter_name` varchar(255) DEFAULT NULL,
  `source_ip` varchar(45) DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `submitted_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `created_by` varchar(50) DEFAULT NULL,
  `updated_by` varchar(50) DEFAULT NULL,
  `submission_method` enum('online','upload') NOT NULL DEFAULT 'online',
  `upload_comment` varchar(255) DEFAULT NULL COMMENT 'Commentaire saisi lors du telechargement, utilise comme identification de la reponse',
  `subject_type` varchar(50) DEFAULT NULL COMMENT 'Type generique du sujet lie (ex: vols_decouverte)',
  `subject_id` int(11) DEFAULT NULL COMMENT 'Identifiant generique du sujet lie',
  `link_token` varchar(64) DEFAULT NULL COMMENT 'Jeton de correlation sous-formulaire -> maitre, sans signification metier',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_form_submissions_uuid` (`submission_uuid`),
  KEY `idx_form_submissions_form` (`form_id`),
  KEY `idx_form_submissions_status` (`status`),
  KEY `idx_subject` (`subject_type`,`subject_id`),
  KEY `idx_link_token` (`link_token`),
  CONSTRAINT `fk_form_submissions_form` FOREIGN KEY (`form_id`) REFERENCES `forms` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `form_submissions` WRITE;
/*!40000 ALTER TABLE `form_submissions` DISABLE KEYS */;
/*!40000 ALTER TABLE `form_submissions` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `formation_autorisations_solo`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `formation_autorisations_solo` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `inscription_id` int(11) NOT NULL COMMENT 'FK to formation_inscriptions',
  `eleve_id` varchar(25) NOT NULL COMMENT 'Student member login',
  `instructeur_id` varchar(25) NOT NULL COMMENT 'Instructor member login',
  `date_autorisation` date NOT NULL COMMENT 'Authorization date',
  `section_id` int(11) DEFAULT NULL COMMENT 'Section ID',
  `machine_id` varchar(10) NOT NULL COMMENT 'Aircraft registration',
  `consignes` text NOT NULL COMMENT 'Instructions (min 250 chars)',
  `date_creation` datetime NOT NULL COMMENT 'Creation timestamp',
  `date_modification` datetime DEFAULT NULL COMMENT 'Last modification timestamp',
  `created_by` varchar(25) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_by` varchar(25) DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_inscription` (`inscription_id`),
  KEY `idx_eleve` (`eleve_id`),
  KEY `idx_instructeur` (`instructeur_id`),
  KEY `idx_date` (`date_autorisation`),
  KEY `idx_section` (`section_id`),
  CONSTRAINT `fk_autosolo_eleve` FOREIGN KEY (`eleve_id`) REFERENCES `membres` (`mlogin`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_autosolo_inscription` FOREIGN KEY (`inscription_id`) REFERENCES `formation_inscriptions` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_autosolo_instructeur` FOREIGN KEY (`instructeur_id`) REFERENCES `membres` (`mlogin`) ON UPDATE CASCADE,
  CONSTRAINT `fk_autosolo_section` FOREIGN KEY (`section_id`) REFERENCES `sections` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci COMMENT='Solo flight authorizations for students';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `formation_autorisations_solo` WRITE;
/*!40000 ALTER TABLE `formation_autorisations_solo` DISABLE KEYS */;
/*!40000 ALTER TABLE `formation_autorisations_solo` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `formation_chapitres`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `formation_chapitres` (
  `name` varchar(64) NOT NULL,
  `description` varchar(128) NOT NULL,
  `ordre` int(4) NOT NULL DEFAULT 9999,
  `created_by` varchar(25) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_by` varchar(25) DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_bin;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `formation_chapitres` WRITE;
/*!40000 ALTER TABLE `formation_chapitres` DISABLE KEYS */;
/*!40000 ALTER TABLE `formation_chapitres` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `formation_evaluations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `formation_evaluations` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `seance_id` int(11) NOT NULL COMMENT 'Parent session ID',
  `sujet_id` int(11) NOT NULL COMMENT 'Evaluated topic ID',
  `niveau` enum('-','A','R','Q') NOT NULL DEFAULT '-' COMMENT 'Evaluation level: - (not covered), A (introduced), R (review needed), Q (acquired)',
  `commentaire` text DEFAULT NULL COMMENT 'Evaluation comment',
  `created_by` varchar(25) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_by` varchar(25) DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_seance_sujet` (`seance_id`,`sujet_id`),
  KEY `idx_seance` (`seance_id`),
  KEY `idx_sujet` (`sujet_id`),
  KEY `idx_niveau` (`niveau`),
  CONSTRAINT `fk_form_eval_seance` FOREIGN KEY (`seance_id`) REFERENCES `formation_seances` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_form_eval_sujet` FOREIGN KEY (`sujet_id`) REFERENCES `formation_sujets` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci COMMENT='Topic evaluations within training sessions';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `formation_evaluations` WRITE;
/*!40000 ALTER TABLE `formation_evaluations` DISABLE KEYS */;
/*!40000 ALTER TABLE `formation_evaluations` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `formation_inscriptions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `formation_inscriptions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `pilote_id` varchar(25) NOT NULL COMMENT 'Student member login',
  `programme_id` int(11) NOT NULL COMMENT 'Training program ID',
  `version_programme` int(11) NOT NULL COMMENT 'Program version at enrollment',
  `instructeur_referent_id` varchar(25) DEFAULT NULL COMMENT 'Reference instructor login',
  `statut` enum('ouverte','suspendue','cloturee','abandonnee') NOT NULL DEFAULT 'ouverte' COMMENT 'Enrollment status',
  `date_ouverture` date NOT NULL COMMENT 'Enrollment opening date',
  `date_suspension` date DEFAULT NULL COMMENT 'Suspension date',
  `motif_suspension` text DEFAULT NULL COMMENT 'Suspension reason',
  `date_cloture` date DEFAULT NULL COMMENT 'Closure date',
  `motif_cloture` text DEFAULT NULL COMMENT 'Closure reason',
  `commentaires` text DEFAULT NULL COMMENT 'General comments',
  `created_by` varchar(25) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_by` varchar(25) DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_pilote` (`pilote_id`),
  KEY `idx_programme` (`programme_id`),
  KEY `idx_statut` (`statut`),
  KEY `idx_instructeur` (`instructeur_referent_id`),
  CONSTRAINT `fk_form_inscr_inst` FOREIGN KEY (`instructeur_referent_id`) REFERENCES `membres` (`mlogin`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_form_inscr_pilote` FOREIGN KEY (`pilote_id`) REFERENCES `membres` (`mlogin`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_form_inscr_prog` FOREIGN KEY (`programme_id`) REFERENCES `formation_programmes` (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci COMMENT='Student enrollments in training programs';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `formation_inscriptions` WRITE;
/*!40000 ALTER TABLE `formation_inscriptions` DISABLE KEYS */;
/*!40000 ALTER TABLE `formation_inscriptions` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `formation_item`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `formation_item` (
  `id` int(8) NOT NULL AUTO_INCREMENT,
  `description` varchar(128) NOT NULL,
  `phase` varchar(64) NOT NULL,
  `ordre` int(8) NOT NULL DEFAULT 9999,
  `created_by` varchar(25) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_by` varchar(25) DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `to_phase` (`phase`),
  CONSTRAINT `belongs_to` FOREIGN KEY (`phase`) REFERENCES `formation_chapitres` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_bin;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `formation_item` WRITE;
/*!40000 ALTER TABLE `formation_item` DISABLE KEYS */;
/*!40000 ALTER TABLE `formation_item` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `formation_lecons`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `formation_lecons` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `programme_id` int(11) NOT NULL COMMENT 'Parent program ID',
  `numero` int(11) NOT NULL COMMENT 'Lesson number',
  `titre` varchar(255) NOT NULL COMMENT 'Lesson title',
  `description` text DEFAULT NULL COMMENT 'Lesson description',
  `ordre` int(11) NOT NULL COMMENT 'Display order',
  `created_by` varchar(25) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_by` varchar(25) DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_programme` (`programme_id`),
  KEY `idx_ordre` (`programme_id`,`ordre`),
  CONSTRAINT `fk_form_lecon_prog` FOREIGN KEY (`programme_id`) REFERENCES `formation_programmes` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci COMMENT='Lessons within training programs';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `formation_lecons` WRITE;
/*!40000 ALTER TABLE `formation_lecons` DISABLE KEYS */;
/*!40000 ALTER TABLE `formation_lecons` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `formation_programmes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `formation_programmes` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `code` varchar(50) NOT NULL COMMENT 'Program code (e.g., SPL, BPP)',
  `titre` varchar(255) NOT NULL COMMENT 'Program title',
  `description` text DEFAULT NULL COMMENT 'Program description',
  `contenu_markdown` longtext NOT NULL COMMENT 'Full program content in Markdown',
  `section_id` int(11) DEFAULT NULL COMMENT 'Section ID (NULL = all sections)',
  `version` int(11) NOT NULL DEFAULT 1 COMMENT 'Program version number',
  `type_aeronef` enum('planeur','avion') NOT NULL DEFAULT 'planeur' COMMENT 'Aircraft type: planeur or avion',
  `statut` enum('actif','archive') NOT NULL DEFAULT 'actif' COMMENT 'Program status',
  `date_creation` datetime NOT NULL COMMENT 'Creation date',
  `date_modification` datetime DEFAULT NULL COMMENT 'Last modification date',
  `created_by` varchar(25) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_by` varchar(25) DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_code` (`code`),
  KEY `idx_section` (`section_id`),
  KEY `idx_statut` (`statut`),
  CONSTRAINT `fk_form_prog_section` FOREIGN KEY (`section_id`) REFERENCES `sections` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci COMMENT='Training programs for glider pilots';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `formation_programmes` WRITE;
/*!40000 ALTER TABLE `formation_programmes` DISABLE KEYS */;
/*!40000 ALTER TABLE `formation_programmes` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `formation_progres`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `formation_progres` (
  `id` int(8) NOT NULL AUTO_INCREMENT,
  `pilote` varchar(25) NOT NULL,
  `instructeur` varchar(25) NOT NULL,
  `date` date NOT NULL,
  `subject` int(8) NOT NULL,
  `niveau` int(4) NOT NULL,
  `created_by` varchar(25) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_by` varchar(25) DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `pilote` (`pilote`),
  UNIQUE KEY `instructeur` (`instructeur`),
  UNIQUE KEY `subject` (`subject`),
  CONSTRAINT `formation_progres_ibfk_1` FOREIGN KEY (`subject`) REFERENCES `formation_item` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_bin;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `formation_progres` WRITE;
/*!40000 ALTER TABLE `formation_progres` DISABLE KEYS */;
/*!40000 ALTER TABLE `formation_progres` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `formation_seances`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `formation_seances` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `type_seance_id` int(11) DEFAULT NULL COMMENT 'Type de séance (formation_types_seance.id)',
  `inscription_id` int(11) DEFAULT NULL COMMENT 'Enrollment ID (NULL = free session)',
  `pilote_id` varchar(25) DEFAULT NULL COMMENT 'NULL pour séances théoriques (participants dans table dédiée)',
  `programme_id` int(11) DEFAULT NULL,
  `categorie_seance` varchar(100) DEFAULT NULL COMMENT 'Session category (Formation, Remise en vol, Réentrainement, Contrôle pilote VLD)',
  `seance_theorique` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'Séance uniquement théorique : aéronef/durée/atterrissages non requis',
  `date_seance` date NOT NULL COMMENT 'Session date',
  `instructeur_id` varchar(25) DEFAULT NULL COMMENT 'NULL autorisé pour séances théoriques sans instructeur désigné',
  `machine_id` varchar(10) DEFAULT NULL COMMENT 'NULL pour séances théoriques',
  `duree` time DEFAULT NULL COMMENT 'NULL si non renseigné',
  `nb_atterrissages` int(11) DEFAULT NULL COMMENT 'NULL pour séances théoriques',
  `meteo` text DEFAULT NULL COMMENT 'Weather conditions (JSON array)',
  `lieu` varchar(255) DEFAULT NULL,
  `commentaires` text DEFAULT NULL COMMENT 'Session comments',
  `prochaines_lecons` varchar(255) DEFAULT NULL COMMENT 'Recommended next lessons',
  `created_by` varchar(25) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_by` varchar(25) DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_inscription` (`inscription_id`),
  KEY `idx_pilote` (`pilote_id`),
  KEY `idx_programme` (`programme_id`),
  KEY `idx_date` (`date_seance`),
  KEY `idx_instructeur` (`instructeur_id`),
  KEY `idx_machine` (`machine_id`),
  KEY `idx_categorie` (`categorie_seance`),
  KEY `fk_seance_type` (`type_seance_id`),
  CONSTRAINT `fk_form_seance_inscr` FOREIGN KEY (`inscription_id`) REFERENCES `formation_inscriptions` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_form_seance_inst` FOREIGN KEY (`instructeur_id`) REFERENCES `membres` (`mlogin`) ON UPDATE CASCADE,
  CONSTRAINT `fk_form_seance_pilote` FOREIGN KEY (`pilote_id`) REFERENCES `membres` (`mlogin`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_form_seance_prog` FOREIGN KEY (`programme_id`) REFERENCES `formation_programmes` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `fk_seance_type` FOREIGN KEY (`type_seance_id`) REFERENCES `formation_types_seance` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci COMMENT='Training sessions (with or without enrollment)';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `formation_seances` WRITE;
/*!40000 ALTER TABLE `formation_seances` DISABLE KEYS */;
/*!40000 ALTER TABLE `formation_seances` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `formation_seances_participants`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `formation_seances_participants` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `seance_id` int(11) NOT NULL,
  `pilote_id` varchar(25) NOT NULL,
  `created_by` varchar(25) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_by` varchar(25) DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_seance_pilote` (`seance_id`,`pilote_id`),
  KEY `fk_part_pilote` (`pilote_id`),
  CONSTRAINT `fk_part_pilote` FOREIGN KEY (`pilote_id`) REFERENCES `membres` (`mlogin`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_part_seance` FOREIGN KEY (`seance_id`) REFERENCES `formation_seances` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `formation_seances_participants` WRITE;
/*!40000 ALTER TABLE `formation_seances_participants` DISABLE KEYS */;
/*!40000 ALTER TABLE `formation_seances_participants` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `formation_sujets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `formation_sujets` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `lecon_id` int(11) NOT NULL COMMENT 'Parent lesson ID',
  `numero` varchar(20) NOT NULL COMMENT 'Topic number (e.g., 1.1, 1.2)',
  `titre` varchar(255) NOT NULL COMMENT 'Topic title',
  `description` text DEFAULT NULL COMMENT 'Topic description',
  `objectifs` text DEFAULT NULL COMMENT 'Learning objectives',
  `ordre` int(11) NOT NULL COMMENT 'Display order',
  `created_by` varchar(25) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_by` varchar(25) DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_lecon` (`lecon_id`),
  KEY `idx_ordre` (`lecon_id`,`ordre`),
  CONSTRAINT `fk_form_sujet_lecon` FOREIGN KEY (`lecon_id`) REFERENCES `formation_lecons` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci COMMENT='Topics within training lessons';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `formation_sujets` WRITE;
/*!40000 ALTER TABLE `formation_sujets` DISABLE KEYS */;
/*!40000 ALTER TABLE `formation_sujets` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `formation_types_seance`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `formation_types_seance` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nom` varchar(100) NOT NULL COMMENT 'Libellé court du type de séance',
  `nature` enum('vol','theorique') NOT NULL COMMENT 'vol = séance en vol, theorique = cours au sol',
  `description` text DEFAULT NULL COMMENT 'Description détaillée',
  `periodicite_max_jours` int(11) DEFAULT NULL COMMENT 'Délai max en jours entre deux séances de ce type pour un même élève (NULL = sans contrainte)',
  `actif` tinyint(1) NOT NULL DEFAULT 1 COMMENT '1 = utilisable lors de la saisie',
  `created_by` varchar(25) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_by` varchar(25) DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_nature` (`nature`),
  KEY `idx_actif` (`actif`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci COMMENT='Types de séances de formation (vol ou sol)';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `formation_types_seance` WRITE;
/*!40000 ALTER TABLE `formation_types_seance` DISABLE KEYS */;
/*!40000 ALTER TABLE `formation_types_seance` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `forms`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `forms` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `club` int(11) DEFAULT NULL,
  `code` varchar(50) NOT NULL,
  `title` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `status` enum('draft','published','archived') NOT NULL DEFAULT 'draft',
  `public_slug` varchar(100) NOT NULL,
  `css_scope` varchar(100) DEFAULT NULL,
  `global_css` mediumtext DEFAULT NULL,
  `required_params` enum('none','pilot','instructor','machine','pilot+instructor','pilot+machine','instructor+machine','pilot+instructor+machine') NOT NULL DEFAULT 'none',
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `created_by` varchar(50) DEFAULT NULL,
  `updated_by` varchar(50) DEFAULT NULL,
  `allow_upload_response` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'Autorise le telechargement d une reponse scannee a la place du remplissage en ligne',
  `handler_class` varchar(100) DEFAULT NULL COMMENT 'Classe PHP du handler post-soumission, NULL = aucun',
  `target_url` varchar(255) DEFAULT NULL COMMENT 'URL du formulaire de creation GVV a prereplir depuis une reponse, NULL = pas de bouton export',
  `target_label` varchar(100) DEFAULT NULL COMMENT 'Libelle du bouton export, affiche sur la liste des reponses',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_forms_code` (`code`),
  UNIQUE KEY `uq_forms_public_slug` (`public_slug`),
  KEY `idx_forms_club` (`club`),
  KEY `idx_forms_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `forms` WRITE;
/*!40000 ALTER TABLE `forms` DISABLE KEYS */;
/*!40000 ALTER TABLE `forms` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `historique`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `historique` (
  `id` int(8) NOT NULL AUTO_INCREMENT COMMENT 'Identifiant',
  `machine` varchar(20) NOT NULL COMMENT 'Machine',
  `annee` int(4) NOT NULL COMMENT 'Année',
  `heures` int(4) NOT NULL COMMENT 'Heures',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci COMMENT='Historique des heures de vol';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `historique` WRITE;
/*!40000 ALTER TABLE `historique` DISABLE KEYS */;
/*!40000 ALTER TABLE `historique` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `licences`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `licences` (
  `id` int(11) NOT NULL AUTO_INCREMENT COMMENT 'Identifiant',
  `pilote` varchar(25) NOT NULL COMMENT 'Pilote',
  `type` tinyint(2) NOT NULL DEFAULT 0 COMMENT 'Type de licence',
  `year` int(4) NOT NULL COMMENT 'Année de validité',
  `date` date NOT NULL COMMENT 'Date de souscription',
  `comment` varchar(250) NOT NULL COMMENT 'Commentaire',
  `created_by` varchar(25) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_by` varchar(25) DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_general_ci ROW_FORMAT=DYNAMIC;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `licences` WRITE;
/*!40000 ALTER TABLE `licences` DISABLE KEYS */;
/*!40000 ALTER TABLE `licences` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `login_attempts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `login_attempts` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `ip_address` varchar(40) NOT NULL,
  `time` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_bin ROW_FORMAT=DYNAMIC;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `login_attempts` WRITE;
/*!40000 ALTER TABLE `login_attempts` DISABLE KEYS */;
/*!40000 ALTER TABLE `login_attempts` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `machinesa`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `machinesa` (
  `macconstruc` varchar(64) NOT NULL,
  `macmodele` varchar(24) NOT NULL,
  `macimmat` varchar(10) NOT NULL DEFAULT 'F-B' COMMENT 'Immatriculation',
  `numero_identification` varchar(20) DEFAULT NULL COMMENT 'Numéro d''identification',
  `macnbhdv` decimal(8,2) NOT NULL DEFAULT 0.00 COMMENT 'Heures hors système',
  `macplaces` tinyint(1) DEFAULT 2 COMMENT 'Nombre de places',
  `macrem` tinyint(1) DEFAULT NULL COMMENT 'Avion remorqueur',
  `maprive` tinyint(4) NOT NULL DEFAULT 0 COMMENT 'Machine privée',
  `club` int(11) DEFAULT 0 COMMENT 'Gestion multi-club',
  `actif` tinyint(4) NOT NULL DEFAULT 1 COMMENT 'Machine active',
  `comment` varchar(250) DEFAULT NULL COMMENT 'Description',
  `maprix` varchar(32) NOT NULL COMMENT 'prix de l''heure',
  `maprixdc` varchar(32) DEFAULT NULL COMMENT 'Prix double commande',
  `maprixproprio` varchar(32) DEFAULT NULL COMMENT 'Prix de l''heure propriétaire',
  `proprio` varchar(25) DEFAULT NULL,
  `horametre_mode` int(11) DEFAULT 0 COMMENT 'Format horamètre (0=1/100h, 1=heures/minutes, 2=1/10h)',
  `fabrication` int(11) DEFAULT NULL COMMENT 'Année de mise en service',
  `created_by` varchar(25) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_by` varchar(25) DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `autonomie_en_heures` decimal(4,1) DEFAULT NULL,
  PRIMARY KEY (`macimmat`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci ROW_FORMAT=DYNAMIC;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `machinesa` WRITE;
/*!40000 ALTER TABLE `machinesa` DISABLE KEYS */;
INSERT INTO `machinesa` VALUES ('Robin','DR400','F-GUFB',NULL,0.00,4,1,0,1,1,'','gratuit','gratuit',NULL,NULL,0,0,NULL,NULL,NULL,NULL,NULL);
INSERT INTO `machinesa` VALUES ('Aeropol','Dynamic','F-JUFA',NULL,0.00,2,1,0,1,1,'','hdv-ULM','hdv-ULM',NULL,NULL,0,0,NULL,NULL,NULL,NULL,NULL);
/*!40000 ALTER TABLE `machinesa` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `machinesp`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `machinesp` (
  `mpconstruc` varchar(64) NOT NULL,
  `mpmodele` varchar(32) NOT NULL,
  `mpimmat` varchar(10) NOT NULL COMMENT 'immatriculation',
  `mpnumc` varchar(5) DEFAULT NULL COMMENT 'Numéro de concours',
  `mpnbhdv` decimal(8,2) NOT NULL DEFAULT 0.00 COMMENT 'Heures hors système',
  `mpbiplace` varchar(1) DEFAULT '1' COMMENT 'Nombre de places',
  `mpautonome` tinyint(1) DEFAULT NULL COMMENT 'Autonome',
  `mptreuil` tinyint(1) DEFAULT NULL COMMENT 'Treuillable',
  `mpprive` tinyint(4) NOT NULL DEFAULT 0 COMMENT 'Propriétaire',
  `club` int(11) DEFAULT 0 COMMENT 'Gestion multi-club',
  `mprix` varchar(32) DEFAULT NULL COMMENT 'Prix de l''heure',
  `mprix_forfait` varchar(32) DEFAULT NULL COMMENT 'Prix de l''heure au forfait',
  `mprix_moteur` varchar(32) DEFAULT NULL COMMENT 'Prix de l''heure moteur',
  `mmax_facturation` int(11) NOT NULL DEFAULT 180 COMMENT 'Temps max de facturation en minutes',
  `actif` tinyint(4) NOT NULL DEFAULT 1 COMMENT 'Machine active',
  `comment` varchar(250) DEFAULT NULL COMMENT 'Description',
  `horametre_en_minutes` int(11) DEFAULT 0 COMMENT 'Horamètre en heures et minutes',
  `fabrication` int(11) DEFAULT NULL COMMENT 'Année de mise en service',
  `banalise` tinyint(1) DEFAULT NULL COMMENT 'Machine banalisée',
  `proprio` varchar(25) DEFAULT NULL COMMENT 'Propriétaire',
  `created_by` varchar(25) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_by` varchar(25) DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`mpimmat`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci ROW_FORMAT=DYNAMIC;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `machinesp` WRITE;
/*!40000 ALTER TABLE `machinesp` DISABLE KEYS */;
INSERT INTO `machinesp` VALUES ('Alexander Schleicher','Ask21','F-CGAA','',0.00,'2',0,0,0,1,'hdv-planeur','hdv-planeur-forfait','gratuit',180,1,'',0,0,0,'',NULL,NULL,NULL,NULL);
INSERT INTO `machinesp` VALUES ('Centrair','Pégase','F-CGAB','EG',0.00,'1',0,0,0,1,'hdv-planeur','hdv-planeur-forfait','gratuit',180,1,'',0,0,0,'',NULL,NULL,NULL,NULL);
INSERT INTO `machinesp` VALUES ('DG','DG800','F-CGAC','AC',0.00,'1',0,0,0,1,'gratuit','gratuit','gratuit',180,1,'',0,0,0,'',NULL,NULL,NULL,NULL);
/*!40000 ALTER TABLE `machinesp` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `maintenance_bulletin_statuts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `maintenance_bulletin_statuts` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `archived_document_id` bigint(20) unsigned NOT NULL COMMENT 'Bulletin de service concerne',
  `statut` enum('a_traiter','traite','non_applicable') NOT NULL DEFAULT 'a_traiter',
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `updated_by` varchar(25) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_maintenance_bulletin_statuts_document` (`archived_document_id`),
  CONSTRAINT `fk_maint_bulletin_document` FOREIGN KEY (`archived_document_id`) REFERENCES `archived_documents` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci COMMENT='Statut applicatif des bulletins de service';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `maintenance_bulletin_statuts` WRITE;
/*!40000 ALTER TABLE `maintenance_bulletin_statuts` DISABLE KEYS */;
/*!40000 ALTER TABLE `maintenance_bulletin_statuts` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `maintenance_dossiers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `maintenance_dossiers` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `entite_type` enum('aeronef','equipement') NOT NULL COMMENT 'Type de l entite maintenable',
  `entite_id` varchar(10) NOT NULL COMMENT 'macimmat si aeronef, maintenance_equipements.id si equipement',
  `programme_id` int(11) NOT NULL COMMENT 'Programme d entretien suivi',
  `mecano_referent_id` varchar(25) DEFAULT NULL COMMENT 'Mecano referent (membres.mlogin)',
  `statut` enum('ouvert','suspendu','cloture','abandonne') NOT NULL DEFAULT 'ouvert',
  `date_ouverture` date NOT NULL,
  `date_suspension` date DEFAULT NULL,
  `date_cloture` date DEFAULT NULL,
  `echeance_courante` date DEFAULT NULL COMMENT 'Calculee, mise a jour a chaque operation',
  `heures_restantes_courant` decimal(8,2) DEFAULT NULL COMMENT 'Calculee, mise a jour a chaque operation',
  `commentaire` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `created_by` varchar(25) DEFAULT NULL,
  `updated_by` varchar(25) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_maintenance_dossiers_entite` (`entite_type`,`entite_id`),
  KEY `idx_maintenance_dossiers_programme` (`programme_id`),
  KEY `idx_maintenance_dossiers_statut` (`statut`),
  KEY `idx_maintenance_dossiers_mecano` (`mecano_referent_id`),
  CONSTRAINT `fk_maint_dossier_mecano` FOREIGN KEY (`mecano_referent_id`) REFERENCES `membres` (`mlogin`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_maint_dossier_prog` FOREIGN KEY (`programme_id`) REFERENCES `maintenance_programmes` (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci COMMENT='Dossiers d entretien (miroir de formation_inscriptions)';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `maintenance_dossiers` WRITE;
/*!40000 ALTER TABLE `maintenance_dossiers` DISABLE KEYS */;
/*!40000 ALTER TABLE `maintenance_dossiers` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `maintenance_equipements`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `maintenance_equipements` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aeronef_id` varchar(10) NOT NULL COMMENT 'Immatriculation aeronef de rattachement (machinesa.macimmat, FK logique)',
  `nom` varchar(100) NOT NULL COMMENT 'Nom de l equipement (ex: Moteur, Helice, Parachute)',
  `description` varchar(255) DEFAULT NULL,
  `actif` tinyint(1) NOT NULL DEFAULT 1 COMMENT 'Desactivation logique',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `created_by` varchar(25) DEFAULT NULL,
  `updated_by` varchar(25) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_maintenance_equipements_aeronef` (`aeronef_id`),
  KEY `idx_maintenance_equipements_actif` (`actif`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci COMMENT='Equipements maintenables rattaches a un aeronef';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `maintenance_equipements` WRITE;
/*!40000 ALTER TABLE `maintenance_equipements` DISABLE KEYS */;
/*!40000 ALTER TABLE `maintenance_equipements` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `maintenance_operations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `maintenance_operations` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `dossier_id` int(11) NOT NULL COMMENT 'Dossier d entretien concerne',
  `date_operation` date NOT NULL,
  `mecano_id` varchar(25) NOT NULL COMMENT 'Mecano ayant enregistre l operation (membres.mlogin)',
  `mode_saisie` enum('directe','compte_rendu') NOT NULL,
  `document_id` bigint(20) unsigned DEFAULT NULL COMMENT 'Compte rendu joint (archived_documents) si mode_saisie = compte_rendu',
  `horametre_releve` decimal(8,2) DEFAULT NULL,
  `nouvelle_echeance` date DEFAULT NULL,
  `commentaire` varchar(500) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `created_by` varchar(25) DEFAULT NULL,
  `updated_by` varchar(25) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_maintenance_operations_dossier` (`dossier_id`),
  KEY `idx_maintenance_operations_date` (`date_operation`),
  KEY `idx_maintenance_operations_mecano` (`mecano_id`),
  KEY `idx_maintenance_operations_document` (`document_id`),
  CONSTRAINT `fk_maint_op_document` FOREIGN KEY (`document_id`) REFERENCES `archived_documents` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_maint_op_dossier` FOREIGN KEY (`dossier_id`) REFERENCES `maintenance_dossiers` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_maint_op_mecano` FOREIGN KEY (`mecano_id`) REFERENCES `membres` (`mlogin`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci COMMENT='Operations de maintenance (miroir de formation_seances)';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `maintenance_operations` WRITE;
/*!40000 ALTER TABLE `maintenance_operations` DISABLE KEYS */;
/*!40000 ALTER TABLE `maintenance_operations` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `maintenance_programme_sections`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `maintenance_programme_sections` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `programme_id` int(11) NOT NULL COMMENT 'Programme parent',
  `ordre` int(11) NOT NULL COMMENT 'Ordre d affichage',
  `titre` varchar(255) NOT NULL,
  `actif` tinyint(1) NOT NULL DEFAULT 1 COMMENT 'Desactivation logique (version obsolete encore referencee)',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `created_by` varchar(25) DEFAULT NULL,
  `updated_by` varchar(25) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_maintenance_programme_sections_programme` (`programme_id`),
  KEY `idx_maintenance_programme_sections_ordre` (`programme_id`,`ordre`),
  CONSTRAINT `fk_maint_progsec_prog` FOREIGN KEY (`programme_id`) REFERENCES `maintenance_programmes` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci COMMENT='Sections d un programme d entretien (miroir de formation_lecons, sans rapport avec la table sections)';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `maintenance_programme_sections` WRITE;
/*!40000 ALTER TABLE `maintenance_programme_sections` DISABLE KEYS */;
/*!40000 ALTER TABLE `maintenance_programme_sections` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `maintenance_programmes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `maintenance_programmes` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `code` varchar(50) NOT NULL COMMENT 'Code du programme (ex: VISITE100H)',
  `titre` varchar(255) NOT NULL COMMENT 'Titre du programme',
  `section_id` int(11) DEFAULT NULL COMMENT 'Section de rattachement (NULL = toutes sections)',
  `document_id` bigint(20) unsigned DEFAULT NULL COMMENT 'Document markdown source (archived_documents), version courante',
  `regle_butee_date` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'Butee calendaire active',
  `regle_butee_heures` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'Butee horaire active',
  `seuil_heures` decimal(8,2) DEFAULT NULL COMMENT 'Seuil heures de vol si regle_butee_heures = 1',
  `periodicite_mois` int(11) DEFAULT NULL COMMENT 'Periodicite calendaire en mois si regle_butee_date = 1',
  `statut` enum('actif','inactif') NOT NULL DEFAULT 'actif',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `created_by` varchar(25) DEFAULT NULL,
  `updated_by` varchar(25) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_maintenance_programmes_code` (`code`),
  KEY `idx_maintenance_programmes_section` (`section_id`),
  KEY `idx_maintenance_programmes_statut` (`statut`),
  KEY `idx_maintenance_programmes_document` (`document_id`),
  CONSTRAINT `fk_maint_prog_document` FOREIGN KEY (`document_id`) REFERENCES `archived_documents` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_maint_prog_section` FOREIGN KEY (`section_id`) REFERENCES `sections` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci COMMENT='Programmes d entretien (miroir de formation_programmes)';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `maintenance_programmes` WRITE;
/*!40000 ALTER TABLE `maintenance_programmes` DISABLE KEYS */;
/*!40000 ALTER TABLE `maintenance_programmes` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `maintenance_realisations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `maintenance_realisations` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `operation_id` int(11) NOT NULL COMMENT 'Operation parente',
  `tache_id` int(11) NOT NULL COMMENT 'Tache evaluee',
  `statut` enum('fait','non_fait','non_applicable') NOT NULL DEFAULT 'non_fait',
  `commentaire` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `created_by` varchar(25) DEFAULT NULL,
  `updated_by` varchar(25) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_maintenance_realisations_op_tache` (`operation_id`,`tache_id`),
  KEY `idx_maintenance_realisations_operation` (`operation_id`),
  KEY `idx_maintenance_realisations_tache` (`tache_id`),
  KEY `idx_maintenance_realisations_statut` (`statut`),
  CONSTRAINT `fk_maint_real_op` FOREIGN KEY (`operation_id`) REFERENCES `maintenance_operations` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_maint_real_tache` FOREIGN KEY (`tache_id`) REFERENCES `maintenance_taches` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci COMMENT='Realisations de taches lors d une operation (miroir de formation_evaluations)';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `maintenance_realisations` WRITE;
/*!40000 ALTER TABLE `maintenance_realisations` DISABLE KEYS */;
/*!40000 ALTER TABLE `maintenance_realisations` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `maintenance_taches`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `maintenance_taches` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `programme_section_id` int(11) NOT NULL COMMENT 'Section parente',
  `ordre` int(11) NOT NULL COMMENT 'Ordre d affichage',
  `titre` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `actif` tinyint(1) NOT NULL DEFAULT 1 COMMENT 'Desactivation logique (version obsolete encore referencee)',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `created_by` varchar(25) DEFAULT NULL,
  `updated_by` varchar(25) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_maintenance_taches_section` (`programme_section_id`),
  KEY `idx_maintenance_taches_ordre` (`programme_section_id`,`ordre`),
  CONSTRAINT `fk_maint_tache_progsec` FOREIGN KEY (`programme_section_id`) REFERENCES `maintenance_programme_sections` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci COMMENT='Taches d un programme d entretien (miroir de formation_sujets)';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `maintenance_taches` WRITE;
/*!40000 ALTER TABLE `maintenance_taches` DISABLE KEYS */;
/*!40000 ALTER TABLE `maintenance_taches` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `membres`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `membres` (
  `mlogin` varchar(25) NOT NULL COMMENT 'identifiant unique',
  `mnom` varchar(80) NOT NULL COMMENT 'Nom du membre',
  `mprenom` varchar(80) NOT NULL COMMENT 'Prénom du membre',
  `memail` varchar(50) DEFAULT NULL COMMENT 'Email',
  `memailparent` varchar(50) DEFAULT NULL COMMENT 'Email des parents',
  `madresse` varchar(80) DEFAULT NULL COMMENT 'Adresse',
  `cp` int(5) DEFAULT NULL COMMENT 'Code postal',
  `ville` varchar(64) DEFAULT NULL,
  `pays` varchar(64) DEFAULT NULL COMMENT 'Pays',
  `mtelf` varchar(14) DEFAULT NULL COMMENT 'Téléphone fixe',
  `mtelm` varchar(14) DEFAULT NULL COMMENT 'Mobile',
  `mdaten` date DEFAULT NULL COMMENT 'Date de naissance',
  `m25ans` tinyint(1) DEFAULT 0 COMMENT 'Remplacé par categorie_facturation, plus utilisé',
  `mlieun` varchar(25) DEFAULT NULL COMMENT 'Lieu de naissance',
  `msexe` char(1) NOT NULL DEFAULT 'M',
  `ext` tinyint(4) NOT NULL DEFAULT 0 COMMENT 'Pilote exterieur',
  `actif` tinyint(4) NOT NULL DEFAULT 1 COMMENT 'Pilote actif',
  `username` varchar(25) DEFAULT NULL COMMENT 'Utilisateur autorisé à accéder au compte',
  `photo` varchar(64) DEFAULT NULL COMMENT 'Photo',
  `comment` text DEFAULT NULL,
  `trigramme` varchar(12) DEFAULT NULL COMMENT 'Trigramme',
  `categorie` varchar(12) DEFAULT '' COMMENT 'Cat?gorie du pilote',
  `profession` varchar(64) DEFAULT NULL COMMENT 'Profession',
  `inst_glider` varchar(25) DEFAULT NULL COMMENT 'Instructeur planeur',
  `inst_airplane` varchar(25) DEFAULT NULL COMMENT 'Instructeur avion',
  `licfed` int(11) DEFAULT NULL COMMENT 'Numéro de licence fédérale',
  `place_of_birth` varchar(128) DEFAULT NULL COMMENT 'Lieu de naissance',
  `inscription_date` date DEFAULT NULL COMMENT 'Date d''inscription',
  `validation_date` date DEFAULT NULL COMMENT 'Date de validation de l''adhésion',
  `created_by` varchar(25) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_by` varchar(25) DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `mnumero` int(10) unsigned NOT NULL AUTO_INCREMENT COMMENT 'Numéro de membre pour impression carte',
  `exemption_solde` tinyint(1) NOT NULL DEFAULT 0,
  `signature_path` varchar(255) DEFAULT '',
  `reminder_channel` enum('email','sms','email+sms','none') NOT NULL DEFAULT 'email',
  `reminder_period_hours` smallint(5) unsigned NOT NULL DEFAULT 24,
  `exemption_vol_recent` tinyint(1) NOT NULL DEFAULT 0,
  `categorie_facturation` int(11) DEFAULT NULL COMMENT 'NULL = aucune catégorie particulière',
  PRIMARY KEY (`mlogin`),
  UNIQUE KEY `uk_membres_mnumero` (`mnumero`),
  UNIQUE KEY `idx_membres_memail` (`memail`),
  KEY `fk_membres_categorie_facturation` (`categorie_facturation`),
  CONSTRAINT `fk_membres_categorie_facturation` FOREIGN KEY (`categorie_facturation`) REFERENCES `categories_facturation` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci ROW_FORMAT=DYNAMIC;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `membres` WRITE;
/*!40000 ALTER TABLE `membres` DISABLE KEYS */;
/*!40000 ALTER TABLE `membres` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `migration_187_references`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `migration_187_references` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `table_name` varchar(64) NOT NULL,
  `column_name` varchar(64) NOT NULL,
  `row_key` varchar(64) NOT NULL,
  `original_value` varchar(1024) NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `created_by` varchar(50) DEFAULT NULL,
  `updated_by` varchar(50) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_migration_187_references` (`table_name`,`column_name`,`row_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Valeurs d''origine des références de fichiers (descente de la migration 187)';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `migration_187_references` WRITE;
/*!40000 ALTER TABLE `migration_187_references` DISABLE KEYS */;
/*!40000 ALTER TABLE `migration_187_references` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `migration_188_references`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `migration_188_references` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `table_name` varchar(64) NOT NULL,
  `column_name` varchar(64) NOT NULL,
  `row_key` varchar(64) NOT NULL,
  `original_value` varchar(1024) NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `created_by` varchar(50) DEFAULT NULL,
  `updated_by` varchar(50) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_migration_188_references` (`table_name`,`column_name`,`row_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Valeurs d''origine des références de fichiers (descente de la migration 188)';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `migration_188_references` WRITE;
/*!40000 ALTER TABLE `migration_188_references` DISABLE KEYS */;
/*!40000 ALTER TABLE `migration_188_references` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `migrations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `migrations` (
  `version` int(3) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci ROW_FORMAT=DYNAMIC;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `migrations` WRITE;
/*!40000 ALTER TABLE `migrations` DISABLE KEYS */;
INSERT INTO `migrations` VALUES (208);
/*!40000 ALTER TABLE `migrations` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `motd_media`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `motd_media` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `message_id` int(11) unsigned DEFAULT NULL COMMENT 'Message associe (motd_messages.id)',
  `filename` varchar(255) NOT NULL COMMENT 'Nom de stockage non predictible',
  `original_filename` varchar(255) NOT NULL COMMENT 'Nom de fichier d origine',
  `mime_type` varchar(100) NOT NULL COMMENT 'Type MIME reel detecte',
  `size_bytes` int(11) unsigned NOT NULL COMMENT 'Taille en octets',
  `sha256` char(64) NOT NULL COMMENT 'Empreinte SHA-256 du fichier',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `created_by` varchar(25) DEFAULT NULL COMMENT 'Acteur (pas de FK, cf. commentaire de migration)',
  `updated_by` varchar(25) DEFAULT NULL COMMENT 'Acteur (pas de FK, cf. commentaire de migration)',
  PRIMARY KEY (`id`),
  KEY `idx_motd_media_message` (`message_id`),
  CONSTRAINT `fk_motd_media_message` FOREIGN KEY (`message_id`) REFERENCES `motd_messages` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci COMMENT='Images televersees pour les messages du jour';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `motd_media` WRITE;
/*!40000 ALTER TABLE `motd_media` DISABLE KEYS */;
/*!40000 ALTER TABLE `motd_media` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `motd_messages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `motd_messages` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(255) DEFAULT NULL COMMENT 'Titre optionnel',
  `content` text NOT NULL COMMENT 'Contenu Markdown',
  `level` enum('urgent','important','info','alerte') DEFAULT NULL COMMENT 'Niveau optionnel',
  `start_date` datetime NOT NULL COMMENT 'Debut de periode d affichage',
  `end_date` datetime NOT NULL COMMENT 'Fin de periode d affichage',
  `target_type` enum('all','list','user') NOT NULL DEFAULT 'all' COMMENT 'Type de cible',
  `target_list_id` int(11) DEFAULT NULL COMMENT 'Liste de diffusion ciblee (email_lists.id)',
  `target_user_login` varchar(25) DEFAULT NULL COMMENT 'Utilisateur unique cible (membres.mlogin)',
  `origin` enum('admin','system') NOT NULL DEFAULT 'admin' COMMENT 'Origine du message',
  `dismissible` tinyint(1) NOT NULL DEFAULT 1 COMMENT 'Masquable par l utilisateur cible',
  `source_type` varchar(50) DEFAULT NULL COMMENT 'Tag libre pour messages generes (ex: alarm_medical)',
  `source_ref` varchar(100) DEFAULT NULL COMMENT 'Reference libre vers l entite source',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `created_by` varchar(25) DEFAULT NULL COMMENT 'Acteur (pas de FK, cf. commentaire de migration)',
  `updated_by` varchar(25) DEFAULT NULL COMMENT 'Acteur (pas de FK, cf. commentaire de migration)',
  PRIMARY KEY (`id`),
  KEY `idx_motd_messages_period` (`start_date`,`end_date`),
  KEY `idx_motd_messages_target_type` (`target_type`),
  KEY `idx_motd_messages_target_list` (`target_list_id`),
  KEY `idx_motd_messages_target_user` (`target_user_login`),
  CONSTRAINT `fk_motd_messages_target_list` FOREIGN KEY (`target_list_id`) REFERENCES `email_lists` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_motd_messages_target_user` FOREIGN KEY (`target_user_login`) REFERENCES `membres` (`mlogin`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci COMMENT='Messages du jour';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `motd_messages` WRITE;
/*!40000 ALTER TABLE `motd_messages` DISABLE KEYS */;
/*!40000 ALTER TABLE `motd_messages` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `motd_replies`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `motd_replies` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `message_id` int(11) unsigned NOT NULL COMMENT 'Message associe (motd_messages.id)',
  `parent_reply_id` int(11) unsigned DEFAULT NULL COMMENT 'Reponse parente (reponse d un admin a une reponse)',
  `author_login` varchar(25) NOT NULL COMMENT 'Acteur (pas de FK, cf. commentaire de migration)',
  `content` text NOT NULL COMMENT 'Contenu Markdown',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `created_by` varchar(25) DEFAULT NULL COMMENT 'Acteur (pas de FK, cf. commentaire de migration)',
  `updated_by` varchar(25) DEFAULT NULL COMMENT 'Acteur (pas de FK, cf. commentaire de migration)',
  PRIMARY KEY (`id`),
  KEY `idx_motd_replies_message` (`message_id`),
  KEY `idx_motd_replies_parent` (`parent_reply_id`),
  CONSTRAINT `fk_motd_replies_message` FOREIGN KEY (`message_id`) REFERENCES `motd_messages` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_motd_replies_parent` FOREIGN KEY (`parent_reply_id`) REFERENCES `motd_replies` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci COMMENT='Reponses aux messages du jour';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `motd_replies` WRITE;
/*!40000 ALTER TABLE `motd_replies` DISABLE KEYS */;
/*!40000 ALTER TABLE `motd_replies` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `motd_user_message_state`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `motd_user_message_state` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `message_id` int(11) unsigned NOT NULL COMMENT 'Message associe (motd_messages.id)',
  `user_login` varchar(25) NOT NULL COMMENT 'Acteur (pas de FK, cf. commentaire de migration)',
  `hidden` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'Message masque par l utilisateur',
  `acknowledged` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'Pris connaissance',
  `acknowledged_at` datetime DEFAULT NULL COMMENT 'Date de prise de connaissance',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `created_by` varchar(25) DEFAULT NULL COMMENT 'Acteur (pas de FK, cf. commentaire de migration)',
  `updated_by` varchar(25) DEFAULT NULL COMMENT 'Acteur (pas de FK, cf. commentaire de migration)',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_motd_user_message_state` (`message_id`,`user_login`),
  KEY `idx_motd_user_message_state_user` (`user_login`),
  CONSTRAINT `fk_motd_ums_message` FOREIGN KEY (`message_id`) REFERENCES `motd_messages` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci COMMENT='Etat utilisateur par message (masque, pris connaissance)';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `motd_user_message_state` WRITE;
/*!40000 ALTER TABLE `motd_user_message_state` DISABLE KEYS */;
/*!40000 ALTER TABLE `motd_user_message_state` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `motd_user_prefs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `motd_user_prefs` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `user_login` varchar(25) NOT NULL COMMENT 'Acteur (pas de FK, cf. commentaire de migration)',
  `section_collapsed` tinyint(1) NOT NULL DEFAULT 1 COMMENT 'Section repliee par defaut',
  `sort_by` enum('priority','date') NOT NULL DEFAULT 'priority' COMMENT 'Critere de tri',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `created_by` varchar(25) DEFAULT NULL COMMENT 'Acteur (pas de FK, cf. commentaire de migration)',
  `updated_by` varchar(25) DEFAULT NULL COMMENT 'Acteur (pas de FK, cf. commentaire de migration)',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_motd_user_prefs_user` (`user_login`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci COMMENT='Preferences d affichage des messages du jour par utilisateur';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `motd_user_prefs` WRITE;
/*!40000 ALTER TABLE `motd_user_prefs` DISABLE KEYS */;
/*!40000 ALTER TABLE `motd_user_prefs` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `newsletter_annotations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `newsletter_annotations` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `newsletter_id` int(11) unsigned NOT NULL,
  `version` int(11) unsigned NOT NULL,
  `block_index` int(11) unsigned NOT NULL,
  `anchor_text` varchar(255) DEFAULT NULL COMMENT 'Début du bloc annoté',
  `label` varchar(100) NOT NULL,
  `content` text NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `created_by` varchar(25) DEFAULT NULL,
  `updated_by` varchar(25) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_newsletter_annotations_version` (`newsletter_id`,`version`),
  CONSTRAINT `fk_newsletter_annotations_newsletter` FOREIGN KEY (`newsletter_id`) REFERENCES `newsletters` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci COMMENT='Commentaires de l''administrateur sur un brouillon de veille';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `newsletter_annotations` WRITE;
/*!40000 ALTER TABLE `newsletter_annotations` DISABLE KEYS */;
/*!40000 ALTER TABLE `newsletter_annotations` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `newsletter_reviews`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `newsletter_reviews` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `newsletter_id` int(11) unsigned DEFAULT NULL,
  `iteration` int(11) unsigned NOT NULL DEFAULT 0,
  `submitted_via` enum('email','gvv') NOT NULL DEFAULT 'gvv',
  `message_id` varchar(255) DEFAULT NULL,
  `reviewer_email` varchar(255) NOT NULL,
  `reviewer_name` varchar(255) DEFAULT NULL,
  `content` text NOT NULL,
  `decision` enum('en_attente','acceptee','modifiee','rejetee','reportee') NOT NULL DEFAULT 'en_attente',
  `admin_text` text DEFAULT NULL,
  `decided_by` varchar(25) DEFAULT NULL,
  `decided_at` datetime DEFAULT NULL,
  `has_attachments` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `created_by` varchar(25) DEFAULT NULL,
  `updated_by` varchar(25) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_newsletter_reviews_message_id` (`message_id`),
  KEY `idx_newsletter_reviews_newsletter` (`newsletter_id`),
  KEY `idx_newsletter_reviews_decision` (`decision`),
  CONSTRAINT `fk_newsletter_reviews_newsletter` FOREIGN KEY (`newsletter_id`) REFERENCES `newsletters` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci COMMENT='Retours des relecteurs et validateurs';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `newsletter_reviews` WRITE;
/*!40000 ALTER TABLE `newsletter_reviews` DISABLE KEYS */;
/*!40000 ALTER TABLE `newsletter_reviews` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `newsletter_sendings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `newsletter_sendings` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `newsletter_id` int(11) unsigned NOT NULL,
  `subscriber_id` int(11) unsigned NOT NULL,
  `sent_at` datetime NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `created_by` varchar(25) DEFAULT NULL,
  `updated_by` varchar(25) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_newsletter_sendings` (`newsletter_id`,`subscriber_id`),
  KEY `fk_newsletter_sendings_subscriber` (`subscriber_id`),
  CONSTRAINT `fk_newsletter_sendings_newsletter` FOREIGN KEY (`newsletter_id`) REFERENCES `newsletters` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_newsletter_sendings_subscriber` FOREIGN KEY (`subscriber_id`) REFERENCES `newsletter_subscribers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci COMMENT='Journal des envois aux abonnés';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `newsletter_sendings` WRITE;
/*!40000 ALTER TABLE `newsletter_sendings` DISABLE KEYS */;
/*!40000 ALTER TABLE `newsletter_sendings` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `newsletter_subscribers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `newsletter_subscribers` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `email` varchar(255) NOT NULL,
  `first_name` varchar(100) NOT NULL,
  `last_name` varchar(100) NOT NULL,
  `confirmed` tinyint(1) NOT NULL DEFAULT 0,
  `confirmation_token` varchar(64) DEFAULT NULL,
  `unsubscribe_token` varchar(64) NOT NULL,
  `confirmed_at` datetime DEFAULT NULL,
  `unsubscribed_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `created_by` varchar(25) DEFAULT NULL,
  `updated_by` varchar(25) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_newsletter_subscribers_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci COMMENT='Abonnés externes à la newsletter';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `newsletter_subscribers` WRITE;
/*!40000 ALTER TABLE `newsletter_subscribers` DISABLE KEYS */;
/*!40000 ALTER TABLE `newsletter_subscribers` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `newsletters`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `newsletters` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(255) NOT NULL,
  `period_start` date NOT NULL,
  `period_end` date NOT NULL,
  `status` enum('draft','reviewing','validating','approved','published') NOT NULL DEFAULT 'draft',
  `review_iteration` int(11) unsigned NOT NULL DEFAULT 0,
  `draft_path` varchar(500) DEFAULT NULL COMMENT 'Chemin du fichier Markdown de travail',
  `pdf_path` varchar(500) DEFAULT NULL COMMENT 'Chemin du PDF publié',
  `review_sent_at` datetime DEFAULT NULL COMMENT 'Dernière transmission aux relecteurs',
  `review_deadline` date DEFAULT NULL COMMENT 'Date limite de réponse des relecteurs',
  `approved_by` varchar(25) DEFAULT NULL,
  `approved_at` datetime DEFAULT NULL,
  `published_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `created_by` varchar(25) DEFAULT NULL,
  `updated_by` varchar(25) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_newsletters_status` (`status`),
  KEY `idx_newsletters_period` (`period_start`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci COMMENT='Éditions de la newsletter de veille';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `newsletters` WRITE;
/*!40000 ALTER TABLE `newsletters` DISABLE KEYS */;
/*!40000 ALTER TABLE `newsletters` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `notification_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `notification_history` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `recipient_login` varchar(25) NOT NULL,
  `alarm_definition_id` int(11) unsigned DEFAULT NULL,
  `occurrence_key` varchar(191) DEFAULT NULL,
  `occurrence_state` enum('upcoming','active') DEFAULT NULL,
  `channel` enum('email','motd','sms') NOT NULL,
  `kind` enum('trigger','digest') NOT NULL,
  `period_key` varchar(32) DEFAULT NULL COMMENT 'Ex. 2026-W43, 2026-11',
  `status` enum('sent','failed') NOT NULL,
  `error` text DEFAULT NULL,
  `sent_at` datetime NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `created_by` varchar(25) DEFAULT NULL,
  `updated_by` varchar(25) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_notification_history_period` (`recipient_login`,`channel`,`kind`,`period_key`),
  KEY `idx_notification_history_occurrence` (`recipient_login`,`occurrence_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci COMMENT='Historique des notifications d''alarmes';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `notification_history` WRITE;
/*!40000 ALTER TABLE `notification_history` DISABLE KEYS */;
/*!40000 ALTER TABLE `notification_history` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `pages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `pages` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `slug` varchar(100) NOT NULL COMMENT 'Adresse de la page : pages/<slug>',
  `titre` varchar(255) NOT NULL,
  `markdown` mediumtext DEFAULT NULL,
  `etat` enum('brouillon','publiee') NOT NULL DEFAULT 'brouillon',
  `acces` enum('public','connectes','roles') NOT NULL DEFAULT 'roles',
  `procedure_id` bigint(20) unsigned DEFAULT NULL COMMENT 'Procédure reprise, pour rediriger ses anciennes adresses',
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `created_by` varchar(50) DEFAULT NULL,
  `updated_by` varchar(50) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_pages_slug` (`slug`),
  KEY `idx_pages_procedure` (`procedure_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Pages statiques en markdown';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `pages` WRITE;
/*!40000 ALTER TABLE `pages` DISABLE KEYS */;
/*!40000 ALTER TABLE `pages` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `pages_emplacements`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `pages_emplacements` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `page_id` int(11) NOT NULL,
  `type` enum('menu','tableau_de_bord') NOT NULL,
  `menu` varchar(50) DEFAULT NULL COMMENT 'Clé du menu (type menu)',
  `tableau_de_bord` varchar(50) DEFAULT NULL COMMENT 'Tableau de bord : user, flights… (type tableau_de_bord)',
  `rubrique` varchar(100) DEFAULT NULL COMMENT 'Sous-titre du tableau de bord, NULL = non catégorisé',
  `libelle` varchar(100) NOT NULL,
  `icone` varchar(50) DEFAULT NULL COMMENT 'Classe Font Awesome, ex. fa-book',
  `couleur` varchar(20) DEFAULT NULL COMMENT 'Classe Bootstrap text-*',
  `ordre` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `created_by` varchar(50) DEFAULT NULL,
  `updated_by` varchar(50) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_pages_emplacements_page` (`page_id`),
  KEY `idx_pages_emplacements_menu` (`type`,`menu`),
  KEY `idx_pages_emplacements_tdb` (`type`,`tableau_de_bord`),
  CONSTRAINT `fk_pages_emplacements_page` FOREIGN KEY (`page_id`) REFERENCES `pages` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Entrées de menu et cartes de tableau de bord des pages';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `pages_emplacements` WRITE;
/*!40000 ALTER TABLE `pages_emplacements` DISABLE KEYS */;
/*!40000 ALTER TABLE `pages_emplacements` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `pages_roles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `pages_roles` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `page_id` int(11) NOT NULL,
  `role` varchar(64) NOT NULL COMMENT 'types_roles.nom',
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `created_by` varchar(50) DEFAULT NULL,
  `updated_by` varchar(50) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_pages_roles` (`page_id`,`role`),
  CONSTRAINT `fk_pages_roles_page` FOREIGN KEY (`page_id`) REFERENCES `pages` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Rôles ayant accès à une page réservée';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `pages_roles` WRITE;
/*!40000 ALTER TABLE `pages_roles` DISABLE KEYS */;
/*!40000 ALTER TABLE `pages_roles` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `paiements_en_ligne`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `paiements_en_ligne` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `montant` decimal(10,2) NOT NULL,
  `plateforme` varchar(50) NOT NULL,
  `transaction_id` varchar(255) DEFAULT NULL,
  `ecriture_id` int(11) DEFAULT NULL,
  `statut` enum('pending','completed','failed','cancelled') NOT NULL DEFAULT 'pending',
  `date_demande` datetime NOT NULL,
  `date_paiement` datetime DEFAULT NULL,
  `metadata` text DEFAULT NULL,
  `commission` decimal(10,2) DEFAULT 0.00,
  `club` int(11) NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `created_by` varchar(50) DEFAULT NULL,
  `updated_by` varchar(50) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_transaction_id` (`transaction_id`),
  KEY `idx_user_id` (`user_id`),
  KEY `idx_statut` (`statut`),
  KEY `idx_date_paiement` (`date_paiement`),
  KEY `idx_club` (`club`),
  KEY `fk_pel_ecriture` (`ecriture_id`),
  CONSTRAINT `fk_pel_ecriture` FOREIGN KEY (`ecriture_id`) REFERENCES `ecritures` (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `paiements_en_ligne` WRITE;
/*!40000 ALTER TABLE `paiements_en_ligne` DISABLE KEYS */;
/*!40000 ALTER TABLE `paiements_en_ligne` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `paiements_en_ligne_config`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `paiements_en_ligne_config` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `plateforme` varchar(50) NOT NULL,
  `param_key` varchar(100) NOT NULL,
  `param_value` text DEFAULT NULL,
  `club` int(11) NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `created_by` varchar(50) DEFAULT NULL,
  `updated_by` varchar(50) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_config_key` (`plateforme`,`param_key`,`club`),
  KEY `idx_config_club` (`club`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `paiements_en_ligne_config` WRITE;
/*!40000 ALTER TABLE `paiements_en_ligne_config` DISABLE KEYS */;
/*!40000 ALTER TABLE `paiements_en_ligne_config` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `parametres_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `parametres_history` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `cle` varchar(100) NOT NULL,
  `onglet` varchar(50) NOT NULL,
  `section` int(11) DEFAULT NULL,
  `lang` varchar(20) DEFAULT NULL,
  `ancienne_valeur` mediumtext DEFAULT NULL,
  `nouvelle_valeur` mediumtext DEFAULT NULL,
  `secret` tinyint(1) NOT NULL DEFAULT 0,
  `action` varchar(20) NOT NULL DEFAULT 'modification',
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `created_by` varchar(50) DEFAULT NULL,
  `updated_by` varchar(50) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_parametres_history_onglet` (`onglet`,`created_at`),
  KEY `idx_parametres_history_cle` (`cle`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Historique des modifications de la page Configuration';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `parametres_history` WRITE;
/*!40000 ALTER TABLE `parametres_history` DISABLE KEYS */;
/*!40000 ALTER TABLE `parametres_history` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `password_renewals`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `password_renewals` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL COMMENT 'Utilisateur qui doit changer son mot de passe',
  `reason` varchar(255) DEFAULT NULL COMMENT 'Motif affiché à l''utilisateur',
  `completed_at` datetime DEFAULT NULL COMMENT 'Date du changement qui a satisfait la demande',
  `cancelled_at` datetime DEFAULT NULL COMMENT 'Date d''annulation ou de remplacement',
  `cancelled_by` varchar(25) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `created_by` varchar(25) DEFAULT NULL,
  `updated_by` varchar(25) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_password_renewals_pending` (`user_id`,`completed_at`,`cancelled_at`),
  CONSTRAINT `fk_password_renewals_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Changements de mot de passe exigés par un administrateur';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `password_renewals` WRITE;
/*!40000 ALTER TABLE `password_renewals` DISABLE KEYS */;
/*!40000 ALTER TABLE `password_renewals` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `password_rules`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `password_rules` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) DEFAULT NULL COMMENT 'Utilisateur visé, ou NULL si un rôle est visé',
  `types_roles_id` int(11) DEFAULT NULL COMMENT 'Rôle visé, ou NULL si un utilisateur est visé',
  `months` smallint(5) unsigned NOT NULL COMMENT 'Âge maximal du mot de passe, en mois',
  `reason` varchar(255) DEFAULT NULL COMMENT 'Motif affiché à l''utilisateur',
  `ended_at` datetime DEFAULT NULL COMMENT 'Date d''arrêt ou de remplacement',
  `ended_by` varchar(25) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `created_by` varchar(25) DEFAULT NULL,
  `updated_by` varchar(25) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_password_rules_user` (`user_id`,`ended_at`),
  KEY `idx_password_rules_role` (`types_roles_id`,`ended_at`),
  CONSTRAINT `fk_password_rules_role` FOREIGN KEY (`types_roles_id`) REFERENCES `types_roles` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_password_rules_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Renouvellements périodiques des mots de passe';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `password_rules` WRITE;
/*!40000 ALTER TABLE `password_rules` DISABLE KEYS */;
/*!40000 ALTER TABLE `password_rules` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `permissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `permissions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `role_id` int(11) NOT NULL,
  `data` text DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_bin ROW_FORMAT=DYNAMIC;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `permissions` WRITE;
/*!40000 ALTER TABLE `permissions` DISABLE KEYS */;
INSERT INTO `permissions` VALUES (1,1,'a:1:{s:3:\"uri\";a:22:{i:0;s:8:\"/membre/\";i:1;s:14:\"/planeur/page/\";i:2;s:12:\"/avion/page/\";i:3;s:12:\"/vols_avion/\";i:4;s:14:\"/vols_planeur/\";i:5;s:19:\"/rapports/licences/\";i:6;s:19:\"/compta/mon_compte/\";i:7;s:23:\"/compta/journal_compte/\";i:8;s:25:\"/compta/filterValidation/\";i:9;s:12:\"/compta/pdf/\";i:10;s:15:\"/compta/export/\";i:11;s:17:\"/compta/new_year/\";i:12;s:18:\"/comptes/new_year/\";i:13;s:17:\"/achats/new_year/\";i:14;s:14:\"/tickets/page/\";i:15;s:13:\"/event/stats/\";i:16;s:12:\"/event/page/\";i:17;s:17:\"/event/formation/\";i:18;s:11:\"/event/fai/\";i:19;s:11:\"/presences/\";i:20;s:10:\"/licences/\";i:21;s:9:\"/welcome/\";}}');
INSERT INTO `permissions` VALUES (2,7,'a:1:{s:3:\"uri\";a:3:{i:0;s:12:\"/vols_avion/\";i:1;s:14:\"/vols_planeur/\";i:2;s:0:\"\";}}');
INSERT INTO `permissions` VALUES (3,9,'a:1:{s:3:\"uri\";a:8:{i:0;s:10:\"/factures/\";i:1;s:8:\"/compta/\";i:2;s:9:\"/comptes/\";i:3;s:10:\"/remorque/\";i:4;s:16:\"/plan_comptable/\";i:5;s:11:\"/categorie/\";i:6;s:8:\"/tarifs/\";i:7;s:0:\"\";}}');
INSERT INTO `permissions` VALUES (4,8,'a:1:{s:3:\"uri\";a:20:{i:0;s:8:\"/membre/\";i:1;s:9:\"/planeur/\";i:2;s:7:\"/avion/\";i:3;s:12:\"/vols_avion/\";i:4;s:14:\"/vols_planeur/\";i:5;s:10:\"/factures/\";i:6;s:8:\"/compta/\";i:7;s:8:\"/compta/\";i:8;s:8:\"/compta/\";i:9;s:9:\"/comptes/\";i:10;s:9:\"/tickets/\";i:11;s:7:\"/event/\";i:12;s:10:\"/rapports/\";i:13;s:10:\"/licences/\";i:14;s:8:\"/achats/\";i:15;s:10:\"/terrains/\";i:16;s:7:\"/admin/\";i:17;s:9:\"/reports/\";i:18;s:7:\"/mails/\";i:19;s:12:\"/historique/\";}}');
INSERT INTO `permissions` VALUES (5,3,'a:1:{s:3:\"uri\";a:2:{i:0;s:23:\"/compta/journal_compte/\";i:1;s:13:\"/compta/view/\";}}');
INSERT INTO `permissions` VALUES (6,2,'a:1:{s:3:\"uri\";a:32:{i:0;s:8:\"/membre/\";i:1;s:9:\"/planeur/\";i:2;s:7:\"/avion/\";i:3;s:17:\"/vols_avion/page/\";i:4;s:29:\"/vols_avion/filterValidation/\";i:5;s:16:\"/vols_avion/pdf/\";i:6;s:23:\"/vols_avion/statistics/\";i:7;s:21:\"/vols_avion/new_year/\";i:8;s:19:\"/vols_planeur/page/\";i:9;s:24:\"/vols_planeur/statistic/\";i:10;s:31:\"/vols_planeur/filterValidation/\";i:11;s:18:\"/vols_planeur/pdf/\";i:12;s:24:\"/vols_planeur/pdf_month/\";i:13;s:26:\"/vols_planeur/pdf_machine/\";i:14;s:25:\"/vols_planeur/export_per/\";i:15;s:21:\"/vols_planeur/export/\";i:16;s:23:\"/vols_planeur/new_year/\";i:17;s:19:\"/factures/en_cours/\";i:18;s:15:\"/factures/page/\";i:19;s:15:\"/factures/view/\";i:20;s:21:\"/factures/ma_facture/\";i:21;s:19:\"/compta/mon_compte/\";i:22;s:23:\"/compta/journal_compte/\";i:23;s:25:\"/compta/filterValidation/\";i:24;s:12:\"/compta/pdf/\";i:25;s:17:\"/compta/new_year/\";i:26;s:18:\"/comptes/new_year/\";i:27;s:14:\"/tickets/page/\";i:28;s:13:\"/event/stats/\";i:29;s:12:\"/event/page/\";i:30;s:17:\"/event/formation/\";i:31;s:11:\"/event/fai/\";}}');
/*!40000 ALTER TABLE `permissions` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `planc`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `planc` (
  `pcode` varchar(10) NOT NULL,
  `pdesc` varchar(128) NOT NULL,
  `created_by` varchar(25) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_by` varchar(25) DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  UNIQUE KEY `pcode` (`pcode`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci ROW_FORMAT=DYNAMIC;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `planc` WRITE;
/*!40000 ALTER TABLE `planc` DISABLE KEYS */;
INSERT INTO `planc` VALUES ('102','Fonds associatif (sans droit de reprise)',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('110','Report à nouveau (solde créditeur)',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('119','Report à nouveau (solde débiteur)',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('120','Résultat de l\'exercice (excédent)',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('129','Résultat de l\'exercice (déficit)',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('164','Emprunts auprès des établissements de crédit',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('215','Matériel',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('218','Mobilier.',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('281','Amortissement des immobilisations corporelles',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('371','Marchandises',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('401','Fournisseurs',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('409','Fournisseurs débiteurs. Accomptes',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('411','Clients',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('441','Etat - Subventions',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('46','Débiteurs divers et créditeur divers',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('487','Produits constatés d\'avance',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('512','Banque',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('531','Caisse',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('60','Achats',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('601','Achats stockés - Matières premières et fournitures',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('602','Achats stockés - Autres approvisionements',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('604','Achats d\'études et prestations de services',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('605','Achat autres.',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('606','Achats non stockés de matières et fournitures',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('607','Achats de marchandises',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('61','Services extérieurs',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('611','Sous-traitance générale',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('612','Redevances de crédit-bail',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('613','Locations',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('615','Entretien et réparations',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('616','Assurances',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('62','Autres services extérieurs',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('621','Personels extérieur à l\'association',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('622','Rémunérations et Honoraires.',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('623','Publicité, Publications, Relations publiques',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('624','Transport de bien et transport collectif du person',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('625','Déplacement, missions et reception',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('626','Frais postaux et télécommunications',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('628','Divers, cotisations',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('629','Rabais, ristournes, remises sur services extérieur',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('63','Impôts et Taxes',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('631','Impots sur rémunération',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('635','Autres impôts et Taxes.',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('64','Charges de Personnel',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('65','Autres Charges de gestion courante',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('651','Redevance pour concessions, brevets',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('654','Pertes sur créances irrécouvrables',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('657','Subventions versées par l\'association',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('66','Charges financières',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('67','Chages Exceptionnelles',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('674','Autres.',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('678','Autres charges exceptionnelles',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('68','Dotation aux Amortissements',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('70','Ventes',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('701','Ventes de produits finis',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('706','Prestations de services',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('707','Ventes de marchandises',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('708','Produit des activités annexes',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('74','Subventions d\'exploitation',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('75','Autres produits de gestion courante',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('753','Assurances licences FFVV.',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('754','Retour des Fédérations (bourses).',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('756','Cotisations',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('76','Produits financiers',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('774','Autres produits exceptionnels',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('775','Produits des cessions d\'éléments d\'actif',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('778','Autres produits exceptionnels',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('78','Reprise sur amortissements',NULL,NULL,NULL,NULL);
INSERT INTO `planc` VALUES ('781','Reprises sur amortissements et provisions',NULL,NULL,NULL,NULL);
/*!40000 ALTER TABLE `planc` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `pompes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `pompes` (
  `pid` int(11) NOT NULL AUTO_INCREMENT,
  `pnum` int(8) NOT NULL DEFAULT 0 COMMENT 'numéro de la pompe',
  `pdatesaisie` date NOT NULL COMMENT 'Date',
  `pdatemvt` date NOT NULL COMMENT 'Date',
  `ppilid` varchar(25) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci NOT NULL COMMENT 'Pilote',
  `pmacid` varchar(10) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci NOT NULL COMMENT 'Machine',
  `ptype` varchar(1) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci NOT NULL COMMENT 'Type d''opération',
  `pqte` decimal(8,2) NOT NULL COMMENT 'quantité en litres',
  `ppu` decimal(8,2) NOT NULL COMMENT 'prix du litre',
  `pprix` decimal(8,2) NOT NULL COMMENT 'Prix total',
  `pdesc` varchar(200) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci DEFAULT NULL COMMENT 'commentaires',
  `psaisipar` varchar(25) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci NOT NULL COMMENT 'Nom de l''opérateur',
  `created_by` varchar(25) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_by` varchar(25) DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`pid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_bin ROW_FORMAT=DYNAMIC;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `pompes` WRITE;
/*!40000 ALTER TABLE `pompes` DISABLE KEYS */;
/*!40000 ALTER TABLE `pompes` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `preparation_cards`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `preparation_cards` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(255) NOT NULL COMMENT 'Titre de la carte',
  `type` enum('html','link','iframe') NOT NULL DEFAULT 'html' COMMENT 'Type de carte',
  `html_fragment` mediumtext DEFAULT NULL COMMENT 'Snippet HTML tiers (optionnel)',
  `image_url` varchar(255) DEFAULT NULL COMMENT 'URL miniature',
  `link_url` varchar(255) DEFAULT NULL COMMENT 'URL de redirection',
  `category` varchar(128) DEFAULT NULL COMMENT 'Categorie libre',
  `display_order` int(11) NOT NULL DEFAULT 0 COMMENT 'Ordre affichage',
  `visible` tinyint(1) NOT NULL DEFAULT 1 COMMENT 'Visibilite',
  `created_at` datetime NOT NULL COMMENT 'Date creation',
  `updated_at` datetime DEFAULT NULL COMMENT 'Date mise a jour',
  PRIMARY KEY (`id`),
  KEY `idx_type` (`type`),
  KEY `idx_visible` (`visible`),
  KEY `idx_display_order` (`display_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci COMMENT='Cartes de preparation des vols';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `preparation_cards` WRITE;
/*!40000 ALTER TABLE `preparation_cards` DISABLE KEYS */;
/*!40000 ALTER TABLE `preparation_cards` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `produits`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `produits` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `reference` varchar(32) NOT NULL COMMENT 'Référence du produit',
  `description` varchar(80) DEFAULT NULL COMMENT 'Description',
  `compte` int(11) NOT NULL DEFAULT 0 COMMENT 'Numéro de compte associé',
  `club` int(11) DEFAULT 0 COMMENT 'Gestion multi-club',
  `is_cotisation` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'Produit de cotisation',
  `nb_personnes_max` tinyint(3) unsigned NOT NULL DEFAULT 1,
  `public` tinyint(4) DEFAULT 1 COMMENT 'Permet le filtrage sur l''impression',
  `type_ticket` int(11) DEFAULT NULL COMMENT 'Type de ticket à créditer',
  `created_by` varchar(25) DEFAULT NULL COMMENT 'User who created the row',
  `created_at` datetime DEFAULT NULL COMMENT 'Creation timestamp',
  `updated_by` varchar(25) DEFAULT NULL COMMENT 'User who last updated the row',
  `updated_at` datetime DEFAULT NULL COMMENT 'Last update timestamp',
  PRIMARY KEY (`id`),
  UNIQUE KEY `reference_club` (`reference`,`club`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `produits` WRITE;
/*!40000 ALTER TABLE `produits` DISABLE KEYS */;
/*!40000 ALTER TABLE `produits` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `public_rate_limit`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `public_rate_limit` (
  `ip` varchar(45) NOT NULL,
  `endpoint` varchar(50) NOT NULL,
  `attempts` int(11) NOT NULL DEFAULT 1,
  `window_start` datetime NOT NULL,
  PRIMARY KEY (`ip`,`endpoint`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `public_rate_limit` WRITE;
/*!40000 ALTER TABLE `public_rate_limit` DISABLE KEYS */;
/*!40000 ALTER TABLE `public_rate_limit` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `reports`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `reports` (
  `nom` varchar(64) NOT NULL COMMENT 'Nom du rapport',
  `titre` varchar(64) NOT NULL COMMENT 'Titre du rapport',
  `fields_list` varchar(128) NOT NULL COMMENT 'Titres des champs',
  `align` varchar(128) NOT NULL COMMENT 'Alignement des colonnes',
  `width` varchar(128) NOT NULL COMMENT 'Largeur des colonnes PDF',
  `landscape` tinyint(4) NOT NULL COMMENT 'Orientation du PDF en paysage',
  `sql` varchar(2048) NOT NULL COMMENT 'Requête sql',
  PRIMARY KEY (`nom`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci ROW_FORMAT=DYNAMIC COMMENT='Rapports définis par l''utilisateur';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `reports` WRITE;
/*!40000 ALTER TABLE `reports` DISABLE KEYS */;
/*!40000 ALTER TABLE `reports` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `reservation_reminder_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `reservation_reminder_log` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `idempotency_key` varchar(255) NOT NULL,
  `reservation_id` bigint(20) unsigned NOT NULL,
  `trigger_source` enum('event_create','event_update','event_cancel','cron','public_url') NOT NULL,
  `action_type` enum('scheduled_reminder','event_notification') NOT NULL,
  `notification_type` varchar(50) DEFAULT NULL,
  `recipients` text DEFAULT NULL,
  `channel` enum('email','sms','email+sms') DEFAULT NULL,
  `provider` varchar(50) DEFAULT NULL,
  `sent_at` datetime DEFAULT NULL,
  `status` enum('success','failure','skipped') NOT NULL DEFAULT 'skipped',
  `message_body` text DEFAULT NULL,
  `error_message` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `created_by` varchar(255) DEFAULT NULL,
  `updated_by` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_idempotency_key` (`idempotency_key`),
  KEY `idx_reservation_id` (`reservation_id`),
  KEY `idx_status` (`status`),
  KEY `idx_sent_at` (`sent_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `reservation_reminder_log` WRITE;
/*!40000 ALTER TABLE `reservation_reminder_log` DISABLE KEYS */;
/*!40000 ALTER TABLE `reservation_reminder_log` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `reservations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `reservations` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT COMMENT 'Unique reservation identifier',
  `aircraft_id` varchar(10) NOT NULL COMMENT 'Aircraft registration (macimmat from machinesa table)',
  `start_datetime` datetime NOT NULL COMMENT 'Reservation start date/time',
  `end_datetime` datetime NOT NULL COMMENT 'Reservation end date/time',
  `pilot_member_id` varchar(25) DEFAULT NULL COMMENT 'Pilot member login, optional for maintenance/unavailable (mlogin from membres table)',
  `instructor_member_id` varchar(25) DEFAULT NULL COMMENT 'Instructor member login, optional (mlogin from membres table)',
  `purpose` varchar(255) DEFAULT NULL COMMENT 'Purpose of reservation (e.g., training, cross-country)',
  `status` enum('reservation','maintenance','unavailable','vol_local','navigation','vld','convoyage') NOT NULL DEFAULT 'reservation' COMMENT 'Type de réservation',
  `notes` text DEFAULT NULL COMMENT 'Additional notes about the reservation',
  `section_id` int(11) NOT NULL COMMENT 'Section ID (from sections.id)',
  `created_by` varchar(25) DEFAULT NULL COMMENT 'User who created the reservation',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp() COMMENT 'Creation timestamp',
  `updated_by` varchar(25) DEFAULT NULL COMMENT 'User who last updated the reservation',
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp() COMMENT 'Last update timestamp',
  PRIMARY KEY (`id`),
  KEY `idx_aircraft` (`aircraft_id`),
  KEY `idx_start_datetime` (`start_datetime`),
  KEY `idx_end_datetime` (`end_datetime`),
  KEY `idx_pilot` (`pilot_member_id`),
  KEY `idx_instructor` (`instructor_member_id`),
  KEY `idx_section` (`section_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci COMMENT='Aircraft reservations for FullCalendar booking system';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `reservations` WRITE;
/*!40000 ALTER TABLE `reservations` DISABLE KEYS */;
/*!40000 ALTER TABLE `reservations` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `role_permissions_legacy`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `role_permissions_legacy` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `types_roles_id` int(11) NOT NULL,
  `section_id` int(11) DEFAULT NULL,
  `controller` varchar(64) NOT NULL,
  `action` varchar(64) DEFAULT NULL,
  `permission_type` enum('view','create','edit','delete','admin') NOT NULL DEFAULT 'view',
  `created` datetime NOT NULL,
  `modified` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_role_section` (`types_roles_id`,`section_id`),
  KEY `idx_controller_action` (`controller`,`action`),
  KEY `idx_permission_lookup` (`types_roles_id`,`controller`,`action`),
  KEY `fk_role_permissions_section` (`section_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `role_permissions_legacy` WRITE;
/*!40000 ALTER TABLE `role_permissions_legacy` DISABLE KEYS */;
/*!40000 ALTER TABLE `role_permissions_legacy` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `roles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `roles` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `parent_id` int(11) NOT NULL DEFAULT 0,
  `name` varchar(30) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_bin ROW_FORMAT=DYNAMIC;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `roles` WRITE;
/*!40000 ALTER TABLE `roles` DISABLE KEYS */;
INSERT INTO `roles` VALUES (1,0,'membre');
INSERT INTO `roles` VALUES (2,9,'admin');
INSERT INTO `roles` VALUES (3,8,'bureau');
INSERT INTO `roles` VALUES (7,1,'planchiste');
INSERT INTO `roles` VALUES (8,7,'ca');
INSERT INTO `roles` VALUES (9,3,'tresorier');
/*!40000 ALTER TABLE `roles` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `sections`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `sections` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nom` varchar(64) NOT NULL,
  `description` varchar(128) DEFAULT NULL,
  `acronyme` varchar(10) DEFAULT NULL,
  `couleur` varchar(7) DEFAULT NULL,
  `ordre_affichage` int(11) DEFAULT NULL,
  `gestion_planeurs` tinyint(1) NOT NULL DEFAULT 0,
  `gestion_avions` tinyint(1) NOT NULL DEFAULT 0,
  `libelle_menu_avions` varchar(64) DEFAULT NULL,
  `show_presences` tinyint(1) NOT NULL DEFAULT 1,
  `has_bar` tinyint(1) NOT NULL DEFAULT 0,
  `bar_account_id` int(11) DEFAULT NULL,
  `has_vd_par_cb` tinyint(1) NOT NULL DEFAULT 0,
  `has_approvisio_par_cb` tinyint(1) NOT NULL DEFAULT 0,
  `show_on_member_card` tinyint(1) NOT NULL DEFAULT 1 COMMENT 'Afficher cette section sur les cartes de membre',
  `reservation_reminders_enabled` tinyint(1) NOT NULL DEFAULT 0,
  `licence_type` tinyint(2) DEFAULT NULL COMMENT 'Type de licence (licences.type) exigé pour voler dans la section, NULL = aucune',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `sections` WRITE;
/*!40000 ALTER TABLE `sections` DISABLE KEYS */;
INSERT INTO `sections` VALUES (1,'Planeur','Section planeur de l\'aéroclub d\'Abbeville',NULL,NULL,NULL,0,0,NULL,1,0,NULL,0,0,0,0,NULL);
/*!40000 ALTER TABLE `sections` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `tarifs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `tarifs` (
  `id` int(11) NOT NULL AUTO_INCREMENT COMMENT 'Identifiant',
  `produit_id` int(11) NOT NULL COMMENT 'Produit (produits.id)',
  `date` date DEFAULT NULL COMMENT 'Date d''application',
  `prix` decimal(8,2) NOT NULL DEFAULT 0.00 COMMENT 'Prix unitaire',
  `nb_tickets` decimal(8,2) NOT NULL DEFAULT 0.00 COMMENT 'Quantité de ticket à créditer',
  `created_by` varchar(25) DEFAULT NULL COMMENT 'User who created the row',
  `created_at` datetime DEFAULT NULL COMMENT 'Creation timestamp',
  `updated_by` varchar(25) DEFAULT NULL COMMENT 'User who last updated the row',
  `updated_at` datetime DEFAULT NULL COMMENT 'Last update timestamp',
  PRIMARY KEY (`id`),
  KEY `fk_tarifs_produit` (`produit_id`),
  CONSTRAINT `fk_tarifs_produit` FOREIGN KEY (`produit_id`) REFERENCES `produits` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci ROW_FORMAT=DYNAMIC;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `tarifs` WRITE;
/*!40000 ALTER TABLE `tarifs` DISABLE KEYS */;
/*!40000 ALTER TABLE `tarifs` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `terrains`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `terrains` (
  `oaci` varchar(10) NOT NULL COMMENT 'Code OACI',
  `nom` varchar(64) DEFAULT NULL COMMENT 'Nom du terrain',
  `freq1` decimal(6,3) DEFAULT 0.000 COMMENT 'Fréquence principale',
  `freq2` decimal(6,3) DEFAULT 0.000 COMMENT 'Fréquence secondaire',
  `comment` varchar(256) DEFAULT NULL COMMENT 'Description',
  `created_by` varchar(25) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_by` varchar(25) DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`oaci`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_general_ci ROW_FORMAT=DYNAMIC;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `terrains` WRITE;
/*!40000 ALTER TABLE `terrains` DISABLE KEYS */;
INSERT INTO `terrains` VALUES ('LFAY','Amiens Glisy',123.400,0.000,'',NULL,NULL,NULL,NULL);
INSERT INTO `terrains` VALUES ('LFEG','Argenton Sur Creuse',123.500,0.000,'',NULL,NULL,NULL,NULL);
INSERT INTO `terrains` VALUES ('LFJR','Angers',0.000,0.000,'',NULL,NULL,NULL,NULL);
INSERT INTO `terrains` VALUES ('LFLV','Vichy',121.400,0.000,'253m',NULL,NULL,NULL,NULL);
INSERT INTO `terrains` VALUES ('LFNC','montdauphin saint crepin',123.500,123.050,'alt 903 m',NULL,NULL,NULL,NULL);
INSERT INTO `terrains` VALUES ('LFOI','Abbeville',123.500,0.000,'',NULL,NULL,NULL,NULL);
INSERT INTO `terrains` VALUES ('LFON','Dreux',123.500,0.000,'',NULL,NULL,NULL,NULL);
INSERT INTO `terrains` VALUES ('LFQB','Troyes - Barberey',123.725,0.000,'',NULL,NULL,NULL,NULL);
INSERT INTO `terrains` VALUES ('LFQO','Lille - Marq en Bareuil',0.000,0.000,'',NULL,NULL,NULL,NULL);
INSERT INTO `terrains` VALUES ('LFRI','la Roche sur Yon',0.000,0.000,'',NULL,NULL,NULL,NULL);
INSERT INTO `terrains` VALUES ('LFYG','Cambrai',999.999,0.000,'',NULL,NULL,NULL,NULL);
INSERT INTO `terrains` VALUES ('LFYR','Romorantin',119.070,0.000,'',NULL,NULL,NULL,NULL);
/*!40000 ALTER TABLE `terrains` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `tickets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `tickets` (
  `id` int(11) NOT NULL AUTO_INCREMENT COMMENT 'Identifiant',
  `date` date NOT NULL COMMENT 'Date de l''opération',
  `pilote` varchar(25) NOT NULL COMMENT 'Pilote à créditer/débiter',
  `achat` int(11) DEFAULT NULL COMMENT 'Numéro de l''achat',
  `quantite` decimal(11,2) NOT NULL DEFAULT 0.00 COMMENT 'Incrément',
  `description` varchar(120) DEFAULT NULL COMMENT 'Commentaire',
  `saisie_par` varchar(25) NOT NULL COMMENT 'Opérateur',
  `club` int(11) NOT NULL COMMENT 'Gestion multi-club',
  `type` int(11) NOT NULL DEFAULT 0 COMMENT 'Type de ticket',
  `vol` int(11) DEFAULT NULL COMMENT 'Vol associé',
  `created_by` varchar(25) DEFAULT NULL COMMENT 'User who created the row',
  `created_at` datetime DEFAULT NULL COMMENT 'Creation timestamp',
  `updated_by` varchar(25) DEFAULT NULL COMMENT 'User who last updated the row',
  `updated_at` datetime DEFAULT NULL COMMENT 'Last update timestamp',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci ROW_FORMAT=DYNAMIC COMMENT='Tickets de remorqué ou treuillé';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `tickets` WRITE;
/*!40000 ALTER TABLE `tickets` DISABLE KEYS */;
/*!40000 ALTER TABLE `tickets` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `type_ticket`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `type_ticket` (
  `id` int(11) NOT NULL COMMENT 'Identifiant',
  `nom` varchar(64) NOT NULL COMMENT 'Nom',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci ROW_FORMAT=DYNAMIC COMMENT='Type de tickets';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `type_ticket` WRITE;
/*!40000 ALTER TABLE `type_ticket` DISABLE KEYS */;
INSERT INTO `type_ticket` VALUES (0,'Remorqué');
INSERT INTO `type_ticket` VALUES (1,'treuillé');
/*!40000 ALTER TABLE `type_ticket` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `types_roles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `types_roles` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nom` varchar(64) NOT NULL,
  `description` varchar(128) DEFAULT NULL,
  `scope` enum('global','section') NOT NULL DEFAULT 'section',
  `is_system_role` tinyint(1) NOT NULL DEFAULT 0,
  `display_order` int(11) NOT NULL DEFAULT 100,
  `translation_key` varchar(64) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Type de rôle pour les section';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `types_roles` WRITE;
/*!40000 ALTER TABLE `types_roles` DISABLE KEYS */;
INSERT INTO `types_roles` VALUES (1,'user','Capacity to login and see user data','section',1,80,'role_user');
INSERT INTO `types_roles` VALUES (2,'auto_planchiste','Capacity to create, modify and delete the user own data','section',1,70,'role_auto_planchiste');
INSERT INTO `types_roles` VALUES (5,'planchiste','Authorization to create, modify and delete flight data','section',1,60,'role_planchiste');
INSERT INTO `types_roles` VALUES (6,'ca','capacity to see all data for a section including global financial data','section',1,50,'role_ca');
INSERT INTO `types_roles` VALUES (7,'bureau','capacity to see all data for a section including personnal financial data','section',1,30,'role_bureau');
INSERT INTO `types_roles` VALUES (8,'tresorier','Capacity to edit financial data for one section','section',1,40,'role_tresorier');
INSERT INTO `types_roles` VALUES (9,'super-tresorier','Capacity to see an edit financial data for all sections','global',1,20,'role_super_tresorier');
INSERT INTO `types_roles` VALUES (10,'club-admin','capacity to access all data and change everything','global',1,10,'role_club_admin');
INSERT INTO `types_roles` VALUES (11,'instructeur','Instructeur','section',1,100,'role_instructor');
INSERT INTO `types_roles` VALUES (12,'mecano','Mécanicien','section',1,100,'role_mecano');
INSERT INTO `types_roles` VALUES (13,'rp','Responsable pédagogique','section',1,90,'role_rp');
INSERT INTO `types_roles` VALUES (14,'gestion_vd','Gestion des vols de découverte','section',1,95,'role_gestion_vd');
INSERT INTO `types_roles` VALUES (15,'pilote_vd','Pilote vols de découverte','section',1,96,'role_pilote_vd');
INSERT INTO `types_roles` VALUES (16,'backup_db','Sauvegarde et restauration','global',1,15,'role_backup_db');
INSERT INTO `types_roles` VALUES (17,'pilote_rem','Pilote remorqueur','section',1,97,'role_pilote_rem');
INSERT INTO `types_roles` VALUES (18,'treuillard','Opérateur de treuil','section',1,98,'role_treuillard');
INSERT INTO `types_roles` VALUES (19,'eleve','Élève (formation en cours)','section',1,99,'role_eleve');
INSERT INTO `types_roles` VALUES (20,'emport_passager','Emport de passagers','section',1,98,'role_emport_passager');
/*!40000 ALTER TABLE `types_roles` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `types_vol`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `types_vol` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `domaine` varchar(16) NOT NULL COMMENT 'avion ou planeur',
  `numero` tinyint(4) NOT NULL COMMENT 'Valeur enregistrée dans les vols, immuable',
  `nom` varchar(64) NOT NULL,
  `abrege` varchar(10) NOT NULL COMMENT 'Nom dans les tableaux',
  `actif` tinyint(1) NOT NULL DEFAULT 1 COMMENT 'Proposé à la saisie d''un vol',
  `created_by` varchar(25) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_by` varchar(25) DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_types_vol_numero` (`domaine`,`numero`),
  UNIQUE KEY `uk_types_vol_nom` (`domaine`,`nom`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `types_vol` WRITE;
/*!40000 ALTER TABLE `types_vol` DISABLE KEYS */;
INSERT INTO `types_vol` VALUES (1,'avion',0,'Standard pilote breveté','Std',1,NULL,'2026-12-29 20:11:33',NULL,NULL);
INSERT INTO `types_vol` VALUES (2,'avion',1,'Vol de découverte','VD',1,NULL,'2026-12-29 20:11:33',NULL,NULL);
INSERT INTO `types_vol` VALUES (3,'avion',2,'Vol d\'essai','VE',1,NULL,'2026-12-29 20:11:33',NULL,NULL);
INSERT INTO `types_vol` VALUES (4,'avion',3,'Remorquage','R',1,NULL,'2026-12-29 20:11:33',NULL,NULL);
INSERT INTO `types_vol` VALUES (5,'avion',4,'Vol propriétaire','PROP',1,NULL,'2026-12-29 20:11:33',NULL,NULL);
INSERT INTO `types_vol` VALUES (6,'avion',5,'Vol porte ouverte','PO',1,NULL,'2026-12-29 20:11:33',NULL,NULL);
INSERT INTO `types_vol` VALUES (7,'avion',6,'Vol BIA','BIA',1,NULL,'2026-12-29 20:11:33',NULL,NULL);
INSERT INTO `types_vol` VALUES (8,'avion',7,'Convoyage','Conv',1,NULL,'2026-12-29 20:11:33',NULL,NULL);
INSERT INTO `types_vol` VALUES (9,'avion',9,'Vol de standardisation','Stdz',1,NULL,'2026-12-29 20:11:33',NULL,NULL);
INSERT INTO `types_vol` VALUES (10,'avion',10,'Vol solo supervisé','SoloSup',1,NULL,'2026-12-29 20:11:33',NULL,NULL);
INSERT INTO `types_vol` VALUES (11,'avion',11,'Vol DC','DC',1,NULL,'2026-12-29 20:11:33',NULL,NULL);
INSERT INTO `types_vol` VALUES (12,'avion',8,'Remise en vol','REV',0,NULL,'2026-12-29 20:11:33',NULL,NULL);
INSERT INTO `types_vol` VALUES (13,'planeur',0,'Standard','Std',1,NULL,'2026-12-29 20:11:33',NULL,NULL);
INSERT INTO `types_vol` VALUES (14,'planeur',1,'Vol de découverte','VI',1,NULL,'2026-12-29 20:11:33',NULL,NULL);
INSERT INTO `types_vol` VALUES (15,'planeur',2,'Vol d\'essai','VE',1,NULL,'2026-12-29 20:11:33',NULL,NULL);
INSERT INTO `types_vol` VALUES (16,'planeur',3,'Concours','CONC',1,NULL,'2026-12-29 20:11:33',NULL,NULL);
INSERT INTO `types_vol` VALUES (17,'planeur',4,'Vol Porte Ouverte','PO',1,NULL,'2026-12-29 20:11:33',NULL,NULL);
INSERT INTO `types_vol` VALUES (18,'planeur',5,'Vol BIA','BIA',1,NULL,'2026-12-29 20:11:33',NULL,NULL);
/*!40000 ALTER TABLE `types_vol` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `user_autologin`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `user_autologin` (
  `key_id` char(32) NOT NULL,
  `user_id` mediumint(8) NOT NULL DEFAULT 0,
  `user_agent` varchar(150) NOT NULL,
  `last_ip` varchar(40) NOT NULL,
  `last_login` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`key_id`,`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_bin ROW_FORMAT=DYNAMIC;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `user_autologin` WRITE;
/*!40000 ALTER TABLE `user_autologin` DISABLE KEYS */;
/*!40000 ALTER TABLE `user_autologin` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `user_profile`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `user_profile` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `country` varchar(20) DEFAULT NULL,
  `website` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_bin ROW_FORMAT=DYNAMIC;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `user_profile` WRITE;
/*!40000 ALTER TABLE `user_profile` DISABLE KEYS */;
/*!40000 ALTER TABLE `user_profile` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `user_roles_per_section`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `user_roles_per_section` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `types_roles_id` int(11) NOT NULL,
  `section_id` int(11) DEFAULT NULL,
  `granted_by` int(11) DEFAULT NULL,
  `granted_at` datetime NOT NULL DEFAULT current_timestamp(),
  `revoked_at` datetime DEFAULT NULL,
  `notes` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `types_roles_id` (`types_roles_id`),
  KEY `user_id` (`user_id`),
  KEY `section_id` (`section_id`),
  KEY `fk_user_roles_granted_by` (`granted_by`),
  KEY `idx_user_section_active` (`user_id`,`section_id`,`revoked_at`),
  CONSTRAINT `fk_user_roles_granted_by` FOREIGN KEY (`granted_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `section_id` FOREIGN KEY (`section_id`) REFERENCES `sections` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `types_roles_id` FOREIGN KEY (`types_roles_id`) REFERENCES `types_roles` (`id`),
  CONSTRAINT `user_id` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `user_roles_per_section` WRITE;
/*!40000 ALTER TABLE `user_roles_per_section` DISABLE KEYS */;
/*!40000 ALTER TABLE `user_roles_per_section` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `user_temp`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `user_temp` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `username` varchar(255) NOT NULL,
  `password` varchar(255) NOT NULL,
  `email` varchar(100) NOT NULL,
  `activation_key` varchar(50) NOT NULL,
  `last_ip` varchar(40) NOT NULL,
  `created` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_bin ROW_FORMAT=DYNAMIC;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `user_temp` WRITE;
/*!40000 ALTER TABLE `user_temp` DISABLE KEYS */;
/*!40000 ALTER TABLE `user_temp` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `role_id` int(11) NOT NULL DEFAULT 1,
  `username` varchar(25) NOT NULL,
  `password` varchar(255) NOT NULL,
  `email` varchar(100) NOT NULL,
  `banned` tinyint(1) NOT NULL DEFAULT 0,
  `ban_reason` varchar(255) DEFAULT NULL,
  `newpass` varchar(34) DEFAULT NULL,
  `newpass_key` varchar(32) DEFAULT NULL,
  `newpass_time` datetime DEFAULT NULL,
  `last_ip` varchar(40) NOT NULL,
  `last_login` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `created` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `modified` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `password_changed_at` datetime DEFAULT NULL,
  `password_is_login` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_bin ROW_FORMAT=DYNAMIC;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `users` WRITE;
/*!40000 ALTER TABLE `users` DISABLE KEYS */;
/*!40000 ALTER TABLE `users` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `vols_decouverte`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `vols_decouverte` (
  `id` int(20) NOT NULL AUTO_INCREMENT,
  `date_vente` date NOT NULL,
  `date_validite` date DEFAULT NULL,
  `pdf_path` varchar(255) DEFAULT NULL COMMENT 'Chemin du PDF stocké, généré à la vente/modification',
  `club` int(11) NOT NULL,
  `product` varchar(64) NOT NULL,
  `saisie_par` varchar(32) NOT NULL,
  `beneficiaire` varchar(64) DEFAULT NULL,
  `de_la_part` varchar(64) DEFAULT NULL,
  `occasion` varchar(64) DEFAULT NULL,
  `paiement` varchar(64) DEFAULT NULL,
  `participation` varchar(64) DEFAULT NULL,
  `beneficiaire_email` varchar(64) DEFAULT NULL,
  `beneficiaire_tel` varchar(64) DEFAULT NULL,
  `urgence` varchar(128) DEFAULT NULL,
  `date_planning` date DEFAULT NULL,
  `time_planning` time DEFAULT NULL,
  `date_vol` date DEFAULT NULL,
  `time_vol` time DEFAULT NULL,
  `pilote` varchar(64) DEFAULT NULL,
  `airplane_immat` varchar(10) DEFAULT NULL,
  `aerodrome` varchar(10) CHARACTER SET latin1 COLLATE latin1_general_ci DEFAULT NULL,
  `cancelled` tinyint(1) DEFAULT 0,
  `nb_personnes` tinyint(1) DEFAULT NULL,
  `prix` decimal(14,12) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `created_by` varchar(25) DEFAULT NULL COMMENT 'User who created the row',
  `updated_by` varchar(25) DEFAULT NULL COMMENT 'User who last updated the row',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_vd_no_double_submit` (`club`,`date_vente`,`beneficiaire`,`product`),
  KEY `fk_vd_aerodrome` (`aerodrome`),
  CONSTRAINT `fk_vd_aerodrome` FOREIGN KEY (`aerodrome`) REFERENCES `terrains` (`oaci`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `vols_decouverte` WRITE;
/*!40000 ALTER TABLE `vols_decouverte` DISABLE KEYS */;
/*!40000 ALTER TABLE `vols_decouverte` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `vols_decouverte_look_sections`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `vols_decouverte_look_sections` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `section_id` int(11) NOT NULL COMMENT 'Section associée (sections.id)',
  `look_id` int(11) unsigned NOT NULL COMMENT 'Look associé (vols_decouverte_looks.id)',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `created_by` varchar(25) DEFAULT NULL COMMENT 'Acteur ayant créé l''association',
  `updated_by` varchar(25) DEFAULT NULL COMMENT 'Acteur ayant modifié l''association',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_vols_decouverte_look_sections_section` (`section_id`),
  KEY `idx_vols_decouverte_look_sections_look` (`look_id`),
  CONSTRAINT `fk_vd_look_sections_look` FOREIGN KEY (`look_id`) REFERENCES `vols_decouverte_looks` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_vd_look_sections_section` FOREIGN KEY (`section_id`) REFERENCES `sections` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Association section -> look de bon de vol de découverte';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `vols_decouverte_look_sections` WRITE;
/*!40000 ALTER TABLE `vols_decouverte_look_sections` DISABLE KEYS */;
/*!40000 ALTER TABLE `vols_decouverte_look_sections` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `vols_decouverte_looks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `vols_decouverte_looks` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `nom` varchar(64) NOT NULL COMMENT 'Nom du look',
  `layout_json` longtext NOT NULL COMMENT 'Mise en page recto/verso (JSON)',
  `fond_recto_path` varchar(255) DEFAULT NULL COMMENT 'Image de fond recto (uploads/configuration/vd/)',
  `fond_verso_path` varchar(255) DEFAULT NULL COMMENT 'Image de fond verso (uploads/configuration/vd/)',
  `is_default` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'Look par défaut pour les sections non associées',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `created_by` varchar(25) DEFAULT NULL COMMENT 'Acteur ayant créé le look',
  `updated_by` varchar(25) DEFAULT NULL COMMENT 'Acteur ayant modifié le look',
  PRIMARY KEY (`id`),
  KEY `idx_vols_decouverte_looks_default` (`is_default`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Configurations de mise en page des bons de vol de découverte';
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `vols_decouverte_looks` WRITE;
/*!40000 ALTER TABLE `vols_decouverte_looks` DISABLE KEYS */;
/*!40000 ALTER TABLE `vols_decouverte_looks` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `volsa`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `volsa` (
  `vaid` int(11) NOT NULL AUTO_INCREMENT COMMENT 'Identifiant du vol',
  `vadate` date NOT NULL COMMENT 'Date',
  `vapilid` varchar(25) NOT NULL COMMENT 'Pilote',
  `vamacid` varchar(10) NOT NULL COMMENT 'Machine',
  `vacdeb` decimal(8,2) NOT NULL COMMENT 'Horamètre début',
  `vacfin` decimal(8,2) NOT NULL COMMENT 'Horamètre fin',
  `vaduree` decimal(8,2) NOT NULL COMMENT 'Durée du vol',
  `vaobs` varchar(200) DEFAULT NULL COMMENT 'Observations',
  `vadc` tinyint(1) NOT NULL COMMENT 'Double commande',
  `vacategorie` tinyint(1) NOT NULL COMMENT 'Catégorie',
  `varem` tinyint(4) DEFAULT NULL COMMENT 'Remorqué',
  `vanumvi` varchar(64) DEFAULT NULL COMMENT 'Numéro du vol d''initiation',
  `vanbpax` varchar(1) DEFAULT NULL COMMENT 'Nombre de passagers',
  `vaprixvol` decimal(6,2) DEFAULT NULL COMMENT 'Prix du vol',
  `vainst` varchar(25) DEFAULT NULL COMMENT 'Instructeur',
  `valieudeco` varchar(15) DEFAULT NULL COMMENT 'Lieu de décollage',
  `valieuatt` varchar(15) DEFAULT NULL COMMENT 'Lieu d''atterrissage',
  `facture` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'Facturé',
  `payeur` varchar(25) DEFAULT NULL COMMENT 'Payeur si ce n''est pas le pilote',
  `pourcentage` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'Pourcentage payé par le payeur, unité = 50%',
  `club` int(11) DEFAULT 0 COMMENT 'Gestion multi-club',
  `gel` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'Modification interdites',
  `saisie_par` varchar(25) DEFAULT NULL COMMENT 'Planchard',
  `vaatt` int(11) NOT NULL DEFAULT 1 COMMENT 'Nombre d''atterrissages',
  `local` tinyint(4) DEFAULT 0 COMMENT 'Eloignement',
  `nuit` tinyint(4) DEFAULT 0 COMMENT 'Vol de nuit',
  `reappro` tinyint(4) DEFAULT 0 COMMENT 'Ravitaillement',
  `essence` decimal(8,2) DEFAULT 0.00,
  `vahdeb` decimal(4,2) NOT NULL COMMENT 'Heure de décollage',
  `vahfin` decimal(4,2) NOT NULL COMMENT 'Heure d''atterrissage',
  `created_by` varchar(25) DEFAULT NULL COMMENT 'User who created the row',
  `created_at` datetime DEFAULT NULL COMMENT 'Creation timestamp',
  `updated_by` varchar(25) DEFAULT NULL COMMENT 'User who last updated the row',
  `updated_at` datetime DEFAULT NULL COMMENT 'Last update timestamp',
  PRIMARY KEY (`vaid`),
  KEY `vapilid` (`vapilid`),
  KEY `vamacid` (`vamacid`),
  KEY `saisie_par` (`saisie_par`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci ROW_FORMAT=DYNAMIC;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `volsa` WRITE;
/*!40000 ALTER TABLE `volsa` DISABLE KEYS */;
/*!40000 ALTER TABLE `volsa` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `volsp`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `volsp` (
  `vpid` int(11) NOT NULL AUTO_INCREMENT COMMENT 'Identifiant',
  `vpdate` date NOT NULL COMMENT 'Date du vol',
  `vppilid` varchar(25) CHARACTER SET latin1 COLLATE latin1_general_ci NOT NULL COMMENT 'Pilote',
  `vpmacid` varchar(10) CHARACTER SET latin1 COLLATE latin1_general_ci NOT NULL COMMENT 'Planeur',
  `vpcdeb` decimal(4,2) NOT NULL COMMENT 'Heure début',
  `vpcfin` decimal(4,2) NOT NULL COMMENT 'Heure fin',
  `vpduree` decimal(8,2) NOT NULL COMMENT 'Durée en minutes',
  `vpobs` varchar(200) DEFAULT NULL COMMENT 'Observations',
  `vpdc` tinyint(1) NOT NULL COMMENT 'Double commande',
  `vpcategorie` tinyint(1) NOT NULL COMMENT 'Catégorie',
  `vpautonome` tinyint(4) DEFAULT 3 COMMENT 'Lancement',
  `vpnumvi` varchar(20) CHARACTER SET latin1 COLLATE latin1_general_ci DEFAULT NULL COMMENT 'Numéro de VI',
  `vpnbkm` int(11) DEFAULT 0 COMMENT 'Nombre de Km',
  `vplieudeco` varchar(15) CHARACTER SET latin1 COLLATE latin1_general_ci DEFAULT NULL COMMENT 'Lieu de décollage',
  `vplieuatt` varchar(15) DEFAULT NULL COMMENT 'Lieu d''atterrissage',
  `vpaltrem` int(11) DEFAULT 500 COMMENT 'Altitude de remorquage',
  `vpinst` varchar(25) DEFAULT NULL COMMENT 'Instructeur',
  `facture` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'Vrai quand le vol a été facturé',
  `payeur` varchar(25) DEFAULT NULL COMMENT 'Payeur du vol quand ce n''est pas le pilote',
  `pourcentage` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'Pourcentage du vol pour le payeur, unité = 50%',
  `club` int(11) DEFAULT 0 COMMENT 'Gestion multi-club',
  `saisie_par` varchar(25) CHARACTER SET utf8mb3 COLLATE utf8mb3_bin DEFAULT NULL COMMENT 'Planchard',
  `remorqueur` varchar(10) DEFAULT NULL COMMENT 'Avion remorqueur',
  `pilote_remorqueur` varchar(25) DEFAULT NULL COMMENT 'Pilote remorqueur',
  `tempmoteur` decimal(6,2) DEFAULT 0.00 COMMENT 'Temps moteur',
  `reappro` tinyint(4) NOT NULL DEFAULT 0 COMMENT 'Ravitaillement',
  `essence` int(11) DEFAULT 0,
  `vpticcolle` tinyint(1) NOT NULL COMMENT 'Si ticket collé ou pas',
  `created_by` varchar(25) DEFAULT NULL COMMENT 'User who created the row',
  `created_at` datetime DEFAULT NULL COMMENT 'Creation timestamp',
  `updated_by` varchar(25) DEFAULT NULL COMMENT 'User who last updated the row',
  `updated_at` datetime DEFAULT NULL COMMENT 'Last update timestamp',
  PRIMARY KEY (`vpid`),
  KEY `saisie_par` (`saisie_par`),
  KEY `pilote_remorqueur` (`pilote_remorqueur`),
  KEY `remorqueur` (`remorqueur`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci ROW_FORMAT=DYNAMIC;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `volsp` WRITE;
/*!40000 ALTER TABLE `volsp` DISABLE KEYS */;
/*!40000 ALTER TABLE `volsp` ENABLE KEYS */;
UNLOCK TABLES;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

