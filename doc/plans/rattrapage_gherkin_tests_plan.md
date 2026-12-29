# Plan de rattrapage — Scénarios Gherkin des tests existants

Date : 30 octobre 2026

## Objectif

Donner à chaque test existant une description Gherkin de son comportement, conformément à la règle « Behavior description » de [doc/AI_INSTRUCTIONS.md](../AI_INSTRUCTIONS.md). Le code des tests n'est pas modifié.

## État de départ

- 3 260 tests documentés dans [doc/testing/test_docs.html](../testing/test_docs.html), dont 10 avec scénario : **3 250 à rédiger**, ramenés à 3 238 après le retrait de 12 tests de débogage (étape 0.2).
- Les étapes font environ 100 tests, 120 au maximum, pour rester relisibles en une fois.
- Les nombres sont ceux du 30 octobre 2026. Ils servent à dimensionner les étapes : la référence vivante est la colonne « avec scénario » de la page. Les tests ajoutés depuis ont déjà leur scénario.

## Règles du rattrapage

- **Comportement, pas code** : la description reste valide si l'implémentation change. Elle ne contient ni classe, méthode, table, colonne, route, sélecteur ou valeur technique.
- **Relire le test, pas son nom** : le scénario décrit ce que le test vérifie vraiment. Un nom trompeur ne se recopie pas.
- **Feature** : un seul `@feature` par fichier, dans un commentaire attaché à aucun test. Un test d'une autre feature déclare la sienne.
- **Test dans une boucle** : un seul scénario décrit toute la famille.
- **Commentaires uniquement** : aucune ligne de code de test ne change pendant le rattrapage.
- **Test impossible à décrire** : s'il ne vérifie aucun comportement, il reste sans scénario et figure dans « Tests laissés sans scénario ». Si le scénario révèle un défaut, ne rien corriger et l'inscrire dans « Anomalies relevées ».

## Critères de fin d'une étape

Une case se coche quand :

1. tous les tests de l'étape ont un scénario, visible dans la page, ou figurent dans « Tests laissés sans scénario » ;
2. le diff ne touche que des commentaires, et `php -l` passe sur les fichiers PHP modifiés ;
3. `php bin/gen_test_docs.php` a régénéré la page, commitée avec l'étape ;
4. l'étape fait l'objet d'un commit dédié.

## Phase 0 — Préparation

- [x] **0.1 Contrôle du vocabulaire** : le générateur signale les scénarios contenant des traces de code (appels de fonction, variables, noms techniques, sélecteurs, noms de fichiers).
- [x] **0.2 Tri des tests de débogage** : retrait de `DebugExampleTest`, `example`, `diagnostic-remote` (avec `playwright/diagnose-remote.sh`), `debug-balance-page` et `email-lists-create-debug`, soit 12 tests. `balance-search-debug` est conservé : malgré son nom, il vérifie le filtre de la balance.
- [x] **0.3 Pilote, relu et validé** (42 tests) : `AcceptanceItemsModelTest`. Ce lot fixe le ton et le niveau de détail attendus pour toutes les étapes suivantes.

## Phase 1 — Argent et vols

Priorité aux fonctions où une régression coûte le plus cher.

- [x] **1.1 Paiements en ligne, cœur** (86) : `HelloassoLibraryTest`, `PaiementsEnLigneModelTest`, `PaiementsEnLigneWebhookTest`, `paiements-en-ligne-webhook`, `PaiementsEnLigneProvisionTest`, `PaiementGeneriqueTest`, `paiement-generique-smoke`, `SectionsHelloAssoFlagsRegressionTest`
- [x] **1.2 Paiements en ligne, parcours** (79) : `PaiementsEnLignePublicVdTest`, `PaiementsEnLigneBarTest`, `PaiementsEnLigneBarExterneTest`, `PaiementsEnLigneCotisationPiloteTest`, `PaiementsEnLigneHistoriqueTest`, `PaiementsEnLigneListeTest`, `paiements-en-ligne-base`, `paiements-en-ligne-admin-config`, `paiements-en-ligne-ef1-demande`, `paiements-en-ligne-ef3-mon-compte`, `paiements-en-ligne-ef4-liste`, `paiements-en-ligne-uc2-bar-externe`, `paiements-en-ligne-uc3-cotisation-pilote`, `paiements-en-ligne-uc4-decouverte`
- [x] **1.3 Facturation et tarifs** (78) : tous les fichiers de la feature, sauf `TarifsIsCotisationMigrationTest`
- [x] **1.4 Cotisations, licences et relances** (67) : features « Cotisations et licences » et « Relances »
- [x] **1.5 Comptabilité, écritures et journaux** (98) : `EcritureUpdateFreezeDateTest`, `EcritureAttachmentDeletionTest`, `compta_journal_serverside`, `grand-journal-compte-selector`, `EcrituresModelSoldeCompteGestionMySqlTest`, `EcrituresBalanceTest`, `EcritureSelectorCompteMasqueTest`, `journal-compte-soldes-pagination`, `journal-compte-soldes-simple`, `ComptesModelSectionTest`, `compta-attachments-non-tresorier`, `compta_frozen_entry_buttons`, `compta_journal_search`, `compta_modification_date_gel`, `compte-411-pilote-required`, `migrated/compta`, `compta_inverser_comptes`, `compta-journal-xlsx-export`
- [x] **1.6 Comptabilité, bilans et rapprochements** (98) : `BalanceHelperTest`, `CategorieModelMySqlTest`, `CategorieModelIntegrationTest`, `ReportsModelMySqlTest`, `SmartAdjustorCorrelationIntegrationTest`, `ComptesResultatPdfExportTest`, `rapprochements-*`, `comptes-*-xlsx-export`, `resultat-*`, `resultat_par_sections_detail_links`, `balance-search-debug`
- [x] **1.7 Saisie des vols avion** (100) : `VolsAvionValidationTest`, `HorametreHelperTest`, `VolsAvionHorametreTest`, `VolsAvionCategoriesTest`, `vols-avion-horametre-widget`, `bugfix-vols-avion-form-validation`, `VolsAvionSumRoundingTest`, `VolsAvionVolsPlaneurAuditMySqlTest`, `audit-fields-vols-avion-create`, `migrated/plane_flight`
- [x] **1.8 Vols planeur et carnets de route** (61) : `migrated/glider-flights`, `migrated/planeur`, `VolsPlaneurDernierVolTest`, `PreparationCardsModelTest`, feature « Carnets de route »
- [x] **1.9 Vols de découverte et briefing passager** (99) : les deux features, sauf `VolsDecouverteMigrationTest` et `VolsDecouverteLooksMigrationTest`
- [x] **1.10 Réservations** (111) : toute la feature

## Phase 2 — Membres et droits

- [x] **2.1 Gestion des membres** (85) : `MembresFusionTest`, `membres-fusion-smoke`, `RenameMembreTest`, `membre-renommer-smoke`, `MembreMnumeroModelTest`, `MembresSelectorActifTest`, `MembresSelectorAllSectionsTest`, `membre-create-smoke`, `membre-checkboxes-smoke`, `membre-signature-status-smoke`, `membre-email-vide-smoke`, `actif-par-section-smoke`
- [x] **2.2 Statistiques d'adhérents et cartes de membre** (76) : `AdherentsStatsTest`, `AdherentsStatsIntegrationTest`, `adherents_report`, `cartes-membre-smoke`, `CartesMemberModelTest`
- [x] **2.3 Autorisations, règles** (99) : `Gvv_AuthorizationTest`, `TypesRolesModelMySqlTest`, `AuthorizationSmokeTest`, `AuthorizationIntegrationTest`, `AuthorizationHelperTest`, `AuthorizationControllerTest`, `LoginAttemptsWindowTest`, `DXAuthIsPasswordTest`
- [x] **2.4 Autorisations, parcours et comptes de test** (95) : `obelix-authorization`, `asterix-authorization`, `migrated/access-control`, `gaulois-users-accounts`, `legacy-users-accounts`, `migrated/login`, `navigation-policy`, `auth-login`, `*-recursive-authorizations`
- [x] **2.5 Autorisations, comptes restants** (81) : `abraracourcix-authorization`, `goudurix-authorization`. Reprendre les formulations de l'étape 2.4 quand le comportement vérifié est le même.
- [x] **2.6 Sections, tableau de bord et configuration** (87) : features « Sections », « Tableau de bord » et « Configuration »

## Phase 3 — Documents, communication et autres fonctions

- [x] **3.1 Acceptation, suite, et messages du jour** (102) : le reste de la feature « Acceptation de documents » et la feature « Messages du jour », hors migrations
- [x] **3.2 Documents archivés** (79) : toute la feature, hors migrations
- [x] **3.3 Alarmes et procédures** (91) : features « Alarmes et notifications » et « Procédures », hors migrations
- [x] **3.4 Listes de diffusion, adresses** (70) : `EmailHelperTest`, `EmailExtractTest`, `EmailListsPrivacyTest`, `Email_lists_model_smoke_test`
- [x] **3.5 Listes de diffusion, gestion** (87) : `EmailListsModelTest`, `EmailListsSublistsModelTest`, `EmailListsDeletionTest`, `EmailListsResolutionTest`, tous les fichiers Playwright de la feature
- [x] **3.6 Newsletter** (73) : toute la feature, hors migrations
- [x] **3.7 Formulaires, fichiers et champs** (83) : `FormsFileStorageTest`, `FormsFieldParserTest`, `FormsRendererLocalUrlRewriteTest`, `PdfFormsScriptTest`
- [x] **3.8 Formulaires, affichage et soumissions** (103) : le reste de la feature, hors migrations
- [x] **3.9 Formation, programmes et suivi** (90) : `FormationMarkdownParserTest`, `SuiviSeanceModelTest`, `SuiviProgrammeModelTest`, `FormationProgrammeSectionFilterMySqlTest`, `formation/programmes`, `formation/progressions`, `FormationProgressionTest`, `FormationInscriptionMysqlTest`, `formation/inscriptions`, `FormationEleveRoleTest`
- [x] **3.10 Formation, séances** (86) : le reste de la feature, hors migrations
- [x] **3.11 Maintenance des aéronefs** (73) : toute la feature, hors migrations
- [x] **3.12 Calendrier, terrains et événements** (101) : features « Calendrier et présences », « Terrains » et « Événements et qualifications », hors migrations
- [x] **3.13 Pièces jointes, exports et sauvegarde** (76) : features « Pièces jointes » et « Exports », `DatabaseRestoreTest`, `FileRotatorTest`

## Phase 4 — Socle technique

Ces tests ne décrivent pas une fonction du club. Le scénario se place au niveau de ce que voit l'utilisateur ou l'administrateur (« un montant s'affiche avec deux décimales »), jamais de la fonction appelée.

- [x] **4.1 Affichage** (92) : `MyHtmlHelperIntegrationTest`, `FormElementsIntegrationTest`, `GvvmetadataTest`
- [x] **4.2 Éléments de formulaire et boutons** (91) : `FormElementsHelperTest`, `ButtonSubclassesTest`, `ButtonNewTest`, `ButtonTest`, `ButtonLibraryTest`
- [x] **4.3 Journaux et sécurité** (94) : `LogHelperIntegrationTest`, `LogHelperTest`, `LogLibraryTest`, `CryptoHelperTest`, `WsseHelperTest`
- [x] **4.4 Validation et composants** (112) : `ValidationHelperTest`, `AssetsHelperTest` (2 fichiers), `AssetsHelperIntegrationTest`, `WidgetTest`, `WidgetLibraryTest`, `CsvHelperTest` (2 fichiers), `BitfieldsHelperTest`, `BitfieldTest`
- [x] **4.5 Reste du socle** (85) : tous les fichiers restants de la feature

## Phase 5 — Migrations de base de données

Traitées à part : leur scénario décrit ce que la mise à jour apporte et garantit (données conservées, retour arrière possible), pas la structure créée.

- [x] **5.1 Migrations des documents et de la communication** (74) : acceptation (41), documents archivés (21), alarmes (6), newsletter (3), messages du jour (3)
- [x] **5.2 Migrations des modules fonctionnels** (76) : formulaires (26), maintenance (22), paiements (15), listes de diffusion (13)
- [x] **5.3 Autres migrations** (58) : vols de découverte (13), sauvegarde et migrations (13), membres (10), calendrier (8), formation (6), facturation (2), comptabilité (2), saisie des vols (2), autorisations (2)

## Clôture

- [ ] **6.1 Vérification finale** : chaque test a un scénario ou un motif d'exception parmi ceux de « Tests laissés sans scénario ». Un contrôle échoue dorénavant si un test n'a ni l'un ni l'autre. Pour qu'il puisse lire les exceptions, le motif est inscrit au-dessus du test ou, si tous les tests d'un fichier sont concernés, une fois pour le fichier (par exemple `@sans-scenario structure`). La page affiche le nombre d'exceptions par motif.
- [ ] **6.2 Décision sur les doublons** : proposer un traitement des tests en double relevés pendant le rattrapage, par exemple entre `unit/enhanced/` et `unit/helpers/`.

## Tests laissés sans scénario

Un scénario inventé pour ces tests décrirait un comportement qu'ils ne vérifient pas. Motifs :

- **structure** : contrôle l'existence d'une table, d'une colonne, d'une clé ou d'une classe, ou le type d'un résultat ;
- **autonome** : évalue un calcul ou une requête écrits dans le test, sans passer par l'application ;
- **sans contrôle** : ne vérifie rien, accepte tous les résultats ou est ignoré en permanence ;
- **interne** : contrôle une brique technique (fragment de page, bouton, adresse, champ de bits) dont aucun effet n'est visible par l'utilisateur.

| Étape | Tests | Motif |
|---|---|---|
| 1.2 | `PaiementsEnLignePublicVdTest` : `testMigration101_*`, `testMigration102_*` ; `PaiementsEnLigneBarTest` : `testMigration096*` | structure |
| 1.2 | `PaiementsEnLigneBarTest` : `testBarPayment*`, `testSection*BarOption` ; `PaiementsEnLigneCotisationPiloteTest::testCotisationDebitSoldeInsuffisant` ; `PaiementsEnLigneHistoriqueTest::testNumCheque*` | autonome |
| 1.3 | `AchatsTest` : `testSelectRecords`, `testAchatsDeFunction`, `testTableStructure`, `testInitialCountTracking` ; `ProduitsModelMySqlTest::testModelInstantiation` ; 10 tests de `TypesTicketModelMySqlTest` ; `FacturationDateGelTest::test_date_achat_controlee_*` | structure |
| 1.4 | `ComptaSaisieCotisationTest` : `test_validation_*`, `test_process_saisie_cotisation_creates_two_ecritures`, `test_date_format_conversion` ; `LicencesActifRoleTest` : `testPerYearActiveOnly*`, `testPerYearInactive*`, `testPerYearAll*` | autonome |
| 1.4 | `RelancesTest::testGetDebiteursCategoryStructure` ; `LicencesActifRoleTest` : `testPerYearActiveReturnsArray`, `testPerYearDetailActiveReturnsArray` | structure |
| 1.4 | `saisie-cotisation` : `should reject double membership…` | sans contrôle |
| 1.5 | `EcritureUpdateFreezeDateTest::test_freeze_date_is_the_test_one` | autonome |
| 1.5 | `EcrituresModelSoldeCompteGestionMySqlTest::testSoldeCompteGestionBasicExecution` | sans contrôle |
| 1.6 | `BalanceHelperTest` : `testBalanceAccordionItemWithDotsInCodec`, `testBalanceDetailDatatableUniqueIds` ; 8 tests de `CategorieModelMySqlTest` ; 10 tests de `ReportsModelMySqlTest` | structure |
| 1.6 | `CategorieModelIntegrationTest` : `testDatabaseConstraints`, `testTransactionRollback` | sans contrôle |
| 1.6 | `SmartAdjustorCorrelationIntegrationTest`, `ComptesResultatPdfExportTest` | autonome |
| 1.7 | `HorametreHelperTest` : `testToHundredth*` (3), `testStorageIsNotMinutesFormatInDb`, `testAllModesStoreOneHour30AsDecimal` ; 10 tests de `VolsAvionHorametreTest` ; `VolsAvionValidationTest` : `testFlightDuration*` (2), `testFlight*Autonomie*` (3), `testNoAutonomieSetSkipsCheck`, `testAutonomieFieldIsReadable` | autonome |
| 1.7 | `plane_flight` : 3 tests d'accessibilité | sans contrôle |
| 1.8 | `glider-flights` : 5 tests ignorés en permanence | sans contrôle |
| 1.9 | `VolsDecouverteDateValiditeTest::testDateValiditeColumnExists` ; `VolsDecouverteLooksModelMySqlTest::testModelInstantiation` | structure |
| 1.10 | `ReservationReminderTest` : `testIdempotencyKey*` ; `ReservationReminderModelTest::testLogAttemptInsertsRecord` | structure |
| 1.10 | `ReservationSchedulerTest::testSchedulerSkipsReservationNotYetInReminderWindow` | autonome |
| 1.10 | `timeline` : `should have timeline routes defined`, `should have timeline entry in Dev menu` | sans contrôle |
| 2.1 | `MembresSelectorActifTest::testSelectorWithActifReturnsArray` | structure |
| 2.2 | `CartesMemberModelTest` : `testGetYears*`, `testGetMembresActifsAnneeReturnsArray`, `testGetAllMembresActifsReturnsOnlyActive` | structure |
| 2.3 | `AuthorizationHelperTest` : `test_logged_username_*` (3 sur 4) ; `Gvv_AuthorizationTest` : `test_library_loads_successfully`, `test_get_user_roles_caches_results`, `test_require_roles_accepts_string_or_array` ; `AuthorizationIntegrationTest::testDataAccessRulesWithScopes` ; 16 tests de `TypesRolesModelMySqlTest` | structure |
| 2.3 | `AuthorizationControllerTest` | autonome |
| 2.4 | `gaulois-users-accounts` : `should display account information on mon_compte page` | sans contrôle |
| 2.6 | `ConfigurationModelTest` | autonome |
| 2.6 | `ConfigurationModelMySqlTest` : `testLanguageAndClubPriority`, `testTransactionRollback` | sans contrôle |
| 2.6 | `SectionMenuFlagsTest` ; `Dashboard_shortcuts_test`, `Form_config_params_test` : `test_migration_*` | structure |
| 3.1 | `AcceptanceRecordsModelTest`, `AcceptanceSignaturesModelTest`, `AcceptanceTokensModelTest` : `testImage_EmptyKey` | structure |
| 3.1 | `migrated/motd` : `should show MOTD on first login…` | sans contrôle |
| 3.2 | `ArchivedDocumentsModelTest` : `testDocumentTypesModel_TypeSelector`, `*_StatusBadgeClass`, `*_ReturnsArray` (3), `*_GetPilotDocumentStatus`, `*_Image_Empty` | structure |
| 3.3 | `AlarmesLot2Test` : `test_catalogue_et_migration_idempotente`, `test_down_puis_up` ; `AlarmesLot3Test::test_migration_role_et_catalogue` ; `AlarmesLot4Test::test_migration_180` | structure |
| 3.3 | `AlarmesLot4Test::test_sans_la_table_rien_n_est_desactive` | interne |
| 3.4 | `Email_lists_model_smoke_test` | structure |
| 3.5 | `EmailListsModelTest` : `testGetAvailable*` (4), `testTextualList_ResolvesAllSources`, `testMultiRoleSelection_ReturnsUniqueUsers` | structure |
| 3.5 | `EmailListsDeletionTest::testDeleteChildList_RestrictedWhenUsedAsSublist` ; `email-lists-smoke` : `should check menu entry…` ; `email_lists_sublists_smoke` : `sublists tab shows appropriate message…` | sans contrôle |
| 3.9 | `FormationProgressionTest` | sans contrôle (4 ignorés en permanence) et interne (3) |
| 3.9 | `formation/inscriptions` : `Step 9` ; `formation/progressions` : `should access progressions from dashboard` | sans contrôle |
| 3.10 | `FormationSeancesAutonomieTest` ; `FormationSeanceAttachmentsTest` : `testAttachmentReferencesValidSeance`, `testNonExistentSeanceIdCanBeDetected` | autonome |
| 3.10 | `FormationSeanceTheoriqueModelTest` : `testMigration079TableExists`, `testGetStatsAnnuelsParProgrammeReturnsArray` ; `categorie-seance-test` : `should have migration at version 64 or higher` | structure |
| 3.10 | `formation/seances` : `Step 10` | sans contrôle |
| 3.12 | `EventsTypesMetadataTest` ; 15 tests de `EventsTypesModelMySqlTest` ; 11 tests de `TerrainsModelMySqlTest` ; `EventCreationAutoIncrementRegressionTest` : 2 tests ; `DeadlinesCalendarEventsTest::testGetDocumentsForCalendar_ReturnsArray` | structure |
| 3.12 | `DeadlinesCalendarEventsTest` : `testColorMapping_*` | autonome |
| 3.13 | `FinancialExportsTest`, `FlightDataExportsTest` ; 13 tests de `AttachmentsControllerTest` ; 4 tests de `AttachmentStorageFeatureTest` | autonome |
| 3.13 | `migrated/attachments` : `should navigate accounting pages…` | sans contrôle |
| 4.1 | 65 tests de `MyHtmlHelperIntegrationTest` ; `FormElementsIntegrationTest` | interne |
| 4.1 | `GvvmetadataTest`, sauf le dernier test | structure |
| 4.2 | `ButtonTest`, `ButtonNewTest`, `ButtonLibraryTest` ; `ButtonSubclassesTest`, sauf la confirmation de suppression ; 31 tests de `FormElementsHelperTest` | interne |
| 4.3 | `LogHelperTest`, `WsseHelperTest` ; 6 tests de `LogLibraryTest` ; 10 tests de `LogHelperIntegrationTest` ; `CryptoHelperTest` : `testModInverse*`, `testOutputWithinModuloRange` | interne |
| 4.4 | `WidgetTest`, `WidgetLibraryTest`, `AssetsHelperTest` (2 fichiers), `BitfieldTest`, `BitfieldsHelperTest` ; 12 tests de `AssetsHelperIntegrationTest` ; `CsvHelperTest::testCsvFileWithEmptyTable` | interne |
| 4.4 | `ValidationHelperTest` : `testEmailValidation`, `testMinuteToTimeWithNegativeValues` | sans contrôle |
| 4.5 | `CommonModelQueryFailureTest` ; 5 tests de `DatabaseHelperTest` | interne |
| 4.5 | `LanguageCompletenessTest` ; `migrated/filtering` : `should verify section filtering works…` ; `migrated/smoke` : `should handle form interactions…`, `should handle different screen sizes` | sans contrôle |
| 5.1 | `AcceptanceSystemMigrationTest`, `ArchivedDocumentsMigrationTest`, `NewsletterMigrationTest` ; tests de création et de répétition des autres fichiers de l'étape | structure |
| 5.2 | `PaiementsEnLigneMigrationTest` ; 12 tests de `EmailListSublistsMigrationTest`, 16 de `MaintenanceMigrationsTest`, 5 de `FlagsCbParUsageMigrationTest` ; tests de création, de répétition et de retour arrière des migrations de formulaires | structure |
| 5.3 | `Calendar_migration_test`, `VolsDecouverteMigrationTest`, `PreparationCardsMigrationTest`, `TarifsIsCotisationMigrationTest` ; tests de création, de répétition et de retour arrière des autres fichiers de l'étape | structure |
| 5.3 | `MyMigrationCoreCompatibilityTest` | garde d'architecture |

## Anomalies relevées

Tests sans comportement vérifiable, noms trompeurs ou défauts révélés pendant la rédaction.

| Étape | Test | Constat | Suite proposée |
|---|---|---|---|
| 0.3 | `testSelectPage_WithFilter` | Vérifie que l'élément filtré est présent, mais pas que les autres catégories sont exclues : le filtrage n'est pas prouvé. | Ajouter l'élément d'une autre catégorie et vérifier son absence. |
| 0.3 | `testSyncTargetMotd_UnrestrictedTargetsEveryActiveMember` | Le nom annonce tous les membres, le test n'en contrôle qu'un. Le scénario décrit ce qui est vérifié. | Renommer le test, ou comparer à toutes les personnes attendues. |
| 0.3 | `testCreate_AllCategories`, `testCreate_BothTargetTypes` | Couvrent la catégorie « autorisation » et les destinataires externes, sortis du périmètre lors de la révision du plan d'acceptation, mais toujours présents dans le code. | Décider de les garder tant que le code existe, ou de les retirer avec lui. |
| 1.1 | `testSectionsFormSubmissionPreservesHelloAssoFlags` | Le test retire lui-même les options avant l'enregistrement au lieu d'appeler le code corrigé : il passerait même si le correctif disparaissait. | Passer par le vrai traitement du formulaire de section. |
| 1.1 | `testFieldsListIncludesHelloAssoFlags`, `testParentBehaviorWouldOverwriteFlagsWithZero` | Vérifient la cause technique du bug, pas un comportement. | Les retirer une fois le test ci-dessus corrigé. |
| 1.1 | `testSectionToutesEstRefusee` | Calcule sa propre condition dans le test : le refus de la section Toutes n'est pas vérifié. Seule l'absence de paiement rattaché est contrôlée. | Tester la demande de paiement réelle sur la section Toutes. |
| 1.1 | `testLimite5PendingParJourEstBloquante` | Vérifie le comptage, pas le blocage de la sixième demande. | Tester le refus de la demande au-delà de la limite. |
| 1.1 | `testGetPendingTransactionsReturnsOnlyOldOnes` | Ne vérifie pas que la transaction récente est exclue, malgré son nom. | Contrôler l'absence de cette transaction. |
| 1.1 | `testGetTransactionsFiltersByStatut` | Vérifie la présence de la transaction, pas l'exclusion des autres statuts. | Ajouter une transaction d'un autre statut. |
| 1.1 | `testLogFilenameContainsDate` | Ne vérifie pas le nom du fichier : le journal est simulé et le test contrôle seulement qu'il n'est pas vide. | Renommer le test, ou tester le vrai nom de fichier. |
| 1.1 | `[SKIP SI SANDBOX] Soumission valide → page QR affichée` | Passe aussi quand la page affiche une erreur HelloAsso. | Séparer le cas nominal du cas d'erreur. |
| 1.1 | `PaiementGeneriqueTest` | Le réglage du compte de passage est modifié dans la préparation et n'est pas restauré, contrairement à `PaiementsEnLigneWebhookTest`. | Restaurer le réglage en fin de test (règle « Database state »). |
| 1.1 | `PaiementsEnLigneWebhookTest` | Dépend d'identifiants fixes présents en base et s'ignore s'ils manquent. | Créer ses propres données (règle « Database state »). |
| 1.2 | `PaiementsEnLigneBarTest`, `PaiementsEnLigneHistoriqueTest` | Les règles de paiement du bar (solde, montant minimal, libellé, affichage du choix) et la reconnaissance des paiements HelloAsso sont recalculées dans les tests : le code réel n'est pas exercé. | Tester la demande de paiement et l'écran réels. |
| 1.2 | `paiements-en-ligne-ef1-demande`, `paiements-en-ligne-uc2-bar-externe` | Un test de chaque fichier passe aussi quand le paiement échoue ou n'est pas configuré. | Séparer le cas nominal du cas d'erreur. |
| 1.4 | `ComptaSaisieCotisationTest` | La validation, la conversion de date et les écritures sont refaites dans le test : la saisie réelle d'une cotisation n'est pas vérifiée. | Passer par le vrai formulaire de saisie. |
| 1.4 | `saisie-cotisation` : `should reject double membership…` | Vérifie seulement que le formulaire est affiché, pas le refus de la seconde cotisation. | Saisir deux fois la même cotisation et contrôler le refus. |
| 1.6 | `ComptesResultatPdfExportTest` | Entièrement simulé : aucun export réel n'est produit. | Le remplacer par un test de l'export PDF réel, ou le retirer. |
| 1.6 | `SmartAdjustorCorrelationIntegrationTest` | Vérifie seulement que la corrélation est comprise entre 0 et 1. | Contrôler le classement des rapprochements proposés. |
| 1.6 | `CategorieModelIntegrationTest` | `testDatabaseConstraints` accepte les deux issues, `testTransactionRollback` ne vérifie pas l'annulation. | Fixer le résultat attendu. |
| 1.6 | `rapprochements-search` | Se termine sans rien vérifier s'il n'y a pas d'opération à rapprocher. | Créer ses propres opérations. |
| 1.7 | `VolsAvionValidationTest`, `VolsAvionHorametreTest` | Les limites de durée et d'autonomie et la conversion des horamètres sont recalculées dans les tests. | Tester la saisie réelle d'un vol au-delà des limites. |
| 1.8 | `migrated/glider-flights` | Conflit, modification, suppression, lancement et partage d'un vol planeur : 5 tests ignorés en permanence, donc aucune couverture. | Les réécrire ou les retirer. |
| 1.9 | `vols-decouverte-public` | Un test contient une condition toujours vraie, un autre ne contrôle pas le bouton de partage annoncé par son nom. | Corriger les vérifications. |
| 1.9 | `BriefingDateVolUpdateTest` | Un test accepte toutes les issues. | Fixer le résultat attendu. |
| 1.10 | `ReservationSchedulerTest::testSchedulerSkipsReservationNotYetInReminderWindow` | N'appelle pas l'envoi des rappels : la règle annoncée n'est pas vérifiée. | Appeler l'envoi avec une réservation trop lointaine. |
| 2.3 | `AuthorizationControllerTest` | Exécute ses propres requêtes : les écrans de gestion des droits ne sont pas exercés. | Le remplacer par des tests des écrans réels. |
| 2.4 | `access-control` : test annoncé pour tous les types d'utilisateurs | Ne contrôle que l'accueil de l'administrateur. | Parcourir les autres profils, ou renommer le test. |
| 2.4 | `gaulois-users-accounts` : `should display account information on mon_compte page` | Ne contrôle rien. | Vérifier le compte affiché. |
| 2.6 | `ConfigurationModelTest` | Entièrement simulé : le code réel n'est pas exercé. | S'appuyer sur les vrais réglages, ou retirer les tests. |
| 2.6 | `ConfigurationModelMySqlTest` | La priorité entre langue et club et l'annulation d'une modification sont annoncées, mais pas vérifiées. | Fixer le résultat attendu. |
| 3.2 | `archived-documents-smoke` | Trois tests passent aussi quand il n'y a aucun document. | Créer un document dans le test. |
| 3.5 | `EmailListsDeletionTest::testDeleteChildList_RestrictedWhenUsedAsSublist` | Accepte toutes les issues. | Fixer le résultat attendu. |
| 3.5 | `EmailListsModelTest` | Sept tests dépendent des membres présents en base. | Créer ses propres membres (règle « Database state »). |
| 3.9 | `FormationProgressionTest` | 4 tests ignorés en permanence. | Les réécrire ou les retirer. |
| 3.10 | `FormationSeancesAutonomieTest` | La règle est recopiée dans le test : la saisie réelle d'une séance n'est pas vérifiée. | Tester la saisie d'une séance au-delà de l'autonomie. |
| 3.10 | `categorie-seance-test` : `should show category column in session list` | Instable : a échoué une fois sur `main`, avant tout rattrapage, puis réussi seul. | Rechercher la cause de l'instabilité. |
| 3.12 | `EventsTypesModelMySqlTest` | Un test accepte toutes les issues pour un type d'événement inconnu, et signale en commentaire un défaut dans ce cas. | Corriger le défaut, puis le résultat attendu. |
| 3.13 | `FinancialExportsTest`, `FlightDataExportsTest` | Le contenu exporté est fabriqué par les tests : aucun export réel n'est vérifié. | Les remplacer par des tests des exports réels. |
| 3.13 | `AttachmentsControllerTest`, `AttachmentStorageFeatureTest` | Le dépôt, le remplacement et la suppression des fichiers sont refaits par les tests. | Passer par le vrai dépôt d'une pièce jointe. |
| 4.4 | `ValidationHelperTest::testEmailValidation` | Vérifie une fonction définie pour les tests, pas celle de l'application. | Charger la vraie fonction. |
| 4.5 | `LanguageCompletenessTest` | Une traduction manquante rend le test « incomplet », jamais en échec : elle passe inaperçue. | Le faire échouer, une fois les traductions complétées. |
