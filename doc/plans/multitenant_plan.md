# Plan de développement — Hébergement multi-clubs

---

## 1. Contexte et documents de référence

| Document | Rôle |
|---|---|
| `doc/prds/multitenant_prd.md` | Exigences, dont EF10 (fichiers jamais servis directement), EF32 (instance indépendante inchangée sans configuration), EF38 (stockage hors web pour les instances indépendantes), EF40 (GVV fonctionne sans l'opération serveur) |
| `doc/design_notes/multitenant_design.md` | **Conception de référence** |
| `doc/design_notes/multitenant_detailed_design.md` | Conception détaillée (CD) : sortie des répertoires de travail de la racine web |
| `doc/design_notes/format_sauvegarde.md` | Format des sauvegardes et règles de restauration |
| `doc/security/exposition_directe_uploads.md` | Advisory de sécurité : faille critique, correctifs intérimaires déjà déployés, imprévisibilité des noms de fichiers par catégorie |
| `doc/features/Backup.md`, `doc/design_notes/sauvegarde_hors_site_design.md` | Sauvegardes locales et hors site |
| `doc/plans/attachments_improvement_plan.md` | Historique du sous-système pièces jointes |

## 2. Découpage en lots

La première étape sort les répertoires de travail de l'arborescence web. Elle sert d'abord la sécurité des instances indépendantes, et elle est la condition de l'isolation des fichiers entre clubs. Les lots suivants construisent l'hébergement commun.

| Lot | Contenu | Conception | État |
|---|---|---|---|
| **1** | Stockage centralisé, références relatives, service de fichiers. Aucun fichier déplacé | CD §1.6 phases 1 à 3 | fait (§3), PR #121 |
| **2** | Déplacement physique et opérations serveur, scripts de production | CD §1.6 phases 4 et 5, §14 | fait (§4), PR #125 |
| **3** | Résolution du club et isolation | §3 à §5, CD §1.4 | fait (§5), PR #126 |
| **4** | Console opérateur, registre des clubs, ajout et retrait des clubs | §7, §8, §12 | détaillé (§6) |
| 5 | Migrations multi-clubs, tâches planifiées, sauvegardes par club et chiffrement | §9, §10 | esquissé (§7) |
| 6 | Conversion d'une instance indépendante | §11 | esquissé (§7) |

Les lots 1 et 2 sont utiles seuls, aux instances indépendantes. Chaque lot est détaillé au moment où il démarre.

---

## 3. Lot 1 — Sortie des répertoires de travail : stockage centralisé, références relatives, service de fichiers

### 3.1 Périmètre dans la migration

La conception découpe la sortie des répertoires de travail en cinq phases (conception détaillée §1.6) :

| Phase | Contenu | Lot |
|---|---|---|
| 1 | Stockage centralisé : `Gvv_storage`, pointeur `paths.php`, helpers, plus aucun chemin écrit en dur | **1** |
| 2 | Service de fichiers : plus aucune URL directe vers un fichier de club | **1** |
| 3 | Références en base en forme relative | **1** |
| 4 | Déplacement physique, par l'opération serveur `001_stockage_hors_racine_web` | 2 |
| 5 | Scripts externes | 2 |

Le lot 1 ne déplace aucun fichier. Sans `paths.php`, toutes les instances gardent exactement leurs chemins actuels.

Les correctifs intérimaires sont **déjà en place** (à ne pas refaire) : `.htaccess` dans `uploads/`, `uploads/documents/`, `uploads/restore/`, `backups/` ; règle nginx `location ^~` pour `/uploads/documents/` et `/uploads/restore/` en production. Le lot 1 les rend redondants, et ils sont conservés.

L'aléa présent dans le nom de certains fichiers (advisory §4.1) ne dispense pas de la migration : il limite l'exposition sans la supprimer, et plusieurs catégories n'en ont pas.

### 3.2 Problème à résoudre

`uploads/`, `backups/`, `application/logs/` et `application/storage/` sont sous la racine web. Le serveur sert tout fichier existant sans passer par l'application : les contrôles d'accès PHP sont contournables par URL directe, et `backups/` expose des sauvegardes complètes de la base. En production, `/backups/` est bloqué par une règle nginx depuis le 2026-12-01 (vérifié), mais les sauvegardes restent sous la racine web.

Quatre obstacles empêchent de simplement déplacer les répertoires :

1. **Chemins écrits en dur sans point de configuration** : environ 115 fichiers citent `uploads/`, sous plusieurs formes (`'./uploads/…'`, `FCPATH.'uploads/…'`, `getcwd().'/backups/'`, `getcwd()."/../application/logs/"`, `APPPATH.'storage/…'`, `/tmp/…`).
2. **URL web directes** (`<img src="base_url()/uploads/…">`) pour des vignettes et images. Les déplacer casse l'affichage.
3. **Chemins enregistrés en base** sous trois formes (`./uploads/…`, `uploads/…`, chemin absolu), qui ne résolvent plus une fois les fichiers déplacés.
4. **Fichiers temporaires dans `/tmp` commun**, avec des noms prévisibles qui entreraient en collision entre clubs.

Conséquences déjà visibles du correctif intérimaire : vignettes des documents archivés cassées, et XSS stockée possible via `preview()` (dépôt d'un `.html` rendu `inline`).

Défaut indépendant relevé lors de la conception : `encrypt_file()` et `decrypt_file()` passent la phrase secrète des sauvegardes sur la ligne de commande d'`openssl`, où elle est visible dans la liste des processus.

### 3.3 Objectifs du lot

#### Dans le périmètre

- **O0** — Fermer immédiatement l'exposition de `/backups/` en production par une règle nginx. ✅ Fait, 403 vérifié le 2026-12-01.
- **O1** — Introduire le stockage centralisé : `Gvv_storage`, pointeur facultatif `application/config/paths.php`, helpers. Sans pointeur, chaque type de fichier résout exactement vers son emplacement actuel.
- **O2** — Remplacer tous les chemins écrits en dur par les helpers, pour tous les types : `uploads`, `backups`, `storage`, `public`, `tmp`, `logs`.
- **O3** — Remplacer les URL directes par des routes de contrôleur appliquant les contrôles d'accès du module. Les images publiques propres au club passent par un contrôleur sans authentification limité au type `public`.
- **O4** — Rétablir l'affichage des vignettes de documents archivés.
- **O5** — Fermer la XSS stockée : retirer `html|htm` de `allowed_types`, forcer `Content-Disposition: attachment` et un type non exécutable pour tout ce qui n'est ni image ni PDF.
- **O6** — Enregistrer en base des références relatives à la racine de leur type. Accepter de façon permanente les formes historiques, que réintroduit la restauration d'une ancienne sauvegarde.
- **O7** — Ne plus passer la phrase secrète des sauvegardes sur la ligne de commande.

#### Hors périmètre (lots suivants)

- Registre des opérations serveur et opération `001_stockage_hors_racine_web` : script de déplacement, inventaires, retour arrière (lot 2).
- Adaptation des scripts externes (lot 2).
- Chiffrement des sauvegardes automatiques avec une clé par club, EF35 à EF37 (lot 5).
- Tout ce qui relève du multi-clubs : résolveur de club, registre, console (lots 3 et 4).

### 3.4 État des lieux technique

#### 3.4.1 Chemins écrits en dur (O2)

| Zone | Fichiers principaux (occurrences) |
|---|---|
| Documents archivés | `controllers/archived_documents.php` (3) |
| Membres / photos | `controllers/membre.php` (8), `models/membres_model.php` (1) |
| Sauvegarde / restauration | `controllers/admin.php` (7 uploads + 9 backups), `libraries/Database.php` (2), `controllers/openflyers.php` (2) |
| Comptabilité (justificatifs) | `controllers/compta.php` (6), `controllers/rapprochements.php` (1) |
| Cartes membres | `controllers/cartes_membre.php` (2), `models/cartes_membre_model.php` (4), `views/cartes_membre/bs_config.php` (4) |
| Procédures | `models/procedures_model.php` (4), `controllers/procedures.php` (1) |
| Métadonnées / rendu générique | `libraries/MetaData.php` (6), `libraries/File_manager.php` (1) |
| Formulaires | `controllers/forms_admin.php` (3), `controllers/forms_public.php` (2), `libraries/Forms_file_storage.php` (1) |
| Journaux | `helpers/log_helper.php` (`current_logfile()`), `config/config.php` (`log_path`), `config/helloasso.php` (`helloasso_log_file`), `controllers/admin.php` (lecture des journaux) |
| Veille | `libraries/Newsletter_files.php`, `config/newsletter.php` (`newsletter_storage_path`) |
| Images propres au club | `controllers/vols_avion.php`, `views/vols_avion/bs_statistic.php` (`avion_mois_<année>.png`), `controllers/vols_decouverte.php` (`vd_carousel/`) |
| Fichiers temporaires | `controllers/vols_decouverte.php` (`/tmp/vol_decouverte_acs_<id>.pdf`), `controllers/forms_admin.php`, `controllers/newsletter_admin.php`, `controllers/admin.php`, `libraries/Pdf_thumbnail.php`, `libraries/Vd_bon_pdf.php`, `libraries/Newsletter_files.php`, `libraries/Newsletter_importer.php` (`sys_get_temp_dir()`) |
| Divers | `controllers/meteo.php` (4), `controllers/configuration.php` (4), `controllers/config.php` (2), `controllers/partage.php` (3), `models/email_lists_model.php` (3), `controllers/email_lists.php` (1), `controllers/attachments.php` (2), `controllers/acceptance_admin.php` (2), `controllers/briefing_passager.php` (1), `controllers/maintenance_*.php` (3), `controllers/formation_seances_theoriques.php` (1), `controllers/vols_decouverte*.php` (4) |
| Configuration | `config/attachments.php` (2 : `temp_upload_path`, `batch_compression_temp_backup`) |

À **ne pas toucher** : `application/migrations/044_procedures.php`, les fichiers de configuration non versionnés, `captcha/` et le cache de phpqrcode (communs, sans donnée de club).

#### 3.4.2 URL web directes (O3 / O4)

| # | Emplacement | Contenu | Route contrôleur cible | Contrôle d'accès |
|---|---|---|---|---|
| U1 | `helpers/MY_html_helper.php::attachment()` branche PDF | vignette `thumb_*.jpg` de document archivé | nouveau paramètre `$thumb_url` passé par l'appelant | celui de l'appelant |
| U2 | `controllers/archived_documents.php::generate_thumbnail()` (retour AJAX) + `views/archived_documents/bs_pdf_thumbnails_js.php` | vignette PDF générée à la volée | `archived_documents/thumbnail/$id` | `_can_access_private_file()` + propriétaire/CA |
| U3 | `libraries/MetaData.php` rendu `image`/`upload_image` et photo membre | images pilotées par métadonnées, photos, `vue_configuration` | route générique `attachments/serve/...` **ou** délégation au contrôleur courant | selon table/champ |
| U4 | `models/membres_model.php` (HTML photo dans la liste) | photo membre | `membre/photo/$mlogin` | connecté ; visibilité de la liste des membres |
| U5 | `controllers/compta.php::_attachment_url()` — 3 appels | justificatifs comptables | route de prévisualisation compta | droits compta de la section |
| U6 | `views/procedures/bs_view.php`, `views/procedures/bs_attachments.php` | vignettes et aperçus des pièces jointes de procédures | `procedures/file/$id/$fichier` (affichage, vignettes `thumb_*` comprises) et `procedures/download/$id/$fichier` | droits de consultation de la procédure |
| U7 | `views/cartes_membre/bs_config.php` | fonds recto/verso de carte | `cartes_membre/fond/{recto|verso}/$annee` | CA (configuration des cartes) |
| U8 | `controllers/vols_decouverte.php` (carrousel), `views/vols_avion/bs_statistic.php`, `views/vols_planeur/bs_statistic.php` | images publiques propres au club | `public_files/<chemin>` | aucun, limité aux images du type `public` |

**Déjà servis par contrôleur — aucune modification** : `motd/media/$id`, `forms_admin/submission_file/...`, `procedures/download/...`, `archived_documents/preview|download/...`.

#### 3.4.3 Références enregistrées en base (O6)

| Forme actuelle | Colonnes | Forme canonique |
|---|---|---|
| `./uploads/…` | `attachments.file`, `attachments.file_backup`, `archived_documents.file_path`, `newsletters.pdf_path` | relative au type `uploads` |
| `uploads/…` | `form_submission_files.storage_path`, `vols_decouverte_looks.fond_recto_path`, `fond_verso_path` | relative au type `uploads` |
| Chemin absolu | `newsletters.draft_path` | relative au type `storage` |
| `uploads/…` | `membres.signature_path` (2 lignes sur gvv.net) | relative au type `uploads` |
| Nom seul, répertoire implicite | `membres.photo`, `email_list_external.source_file`, `motd_media.filename` (`uploads/motd/`) | inchangée ; le répertoire implicite passe par les helpers |
| Relatif à `uploads/` | `procedures.markdown_file` (`procedures/<nom>/<nom>.md`) | déjà canonique |
| `./uploads/…`, `uploads/…` (oubliées par la migration 187, reprises par la 188) | `configuration.file`, `configuration.valeur` des clés `carte_recto_<année>`, `carte_verso_<année>`, `carte_layout_<année>`, `vols_decouverte.pdf_path` | relative au type `uploads` |
| `/uploads/preparation_cards/<nom>` ou URL externe | `preparation_cards.image_url` | inchangée ; l'image locale est servie par `meteo/card_image/<nom>` |
| `./uploads/<nom>` (fichier de configuration, pas en base) | `logo_club` (`config/club.php`) | relative au type `uploads` à l'enregistrement ; la forme historique reste lue |

Constat du cadrage (gvv.net, 2026-12-02) : `configuration.file`, `motd_media`, `acceptance_signatures`, `acceptance_items.pdf_path` sont vides. `vols_decouverte.pdf_path` (9 lignes), `membres.signature_path` (26), `events.signature_path` (2) et `attachments.file_backup` (3) contiennent la valeur parasite `0` : la migration la laisse telle quelle et les lecteurs la traitent comme une absence de fichier.

#### 3.4.4 XSS stockée (O5)

- `controllers/archived_documents.php` : `allowed_types` contient `html|htm` (`formValidation`, `edit_docValidation`).
- `preview()` émet le `Content-Type` détecté + `Content-Disposition: inline` : un `.html` déposé s'exécute dans l'origine du site.

#### 3.4.5 Phrase secrète sur la ligne de commande (O7)

| Emplacement | Usage |
|---|---|
| `helpers/crypto_helper.php::encrypt_file()`, `decrypt_file()` | `openssl enc … -pass pass:<phrase>` |
| `bin/restore_media.sh` | `-pass "pass:$PASSPHRASE"` |
| `bin/init_test_database.sh` | `-pass pass:"$GVV_TEST_DB_PASSPHRASE"` |

### 3.5 Architecture cible du lot

Le mécanisme est décrit en conception détaillée §1.4. Résumé de ce que le lot 1 met en place :

- **Pointeur** `application/config/paths.php`, non versionné (`paths.example.php` versionné). Il renvoie un tableau `data_root` + `club`. Absent : mode historique. Il ne contient aucun secret. Dans ce lot, `club` est obligatoire quand le pointeur existe ; son absence (hébergement commun) relève du lot 3.
- **`Gvv_storage`**, chargeable avant CodeIgniter (la journalisation en a besoin). C'est la seule classe qui connaît l'arborescence :
  - `chemin(type, relatif)` ;
  - `canonique(type, référence)`, forme canonique d'une référence, sans accès disque (utilisée par la migration des références) ;
  - `resoudre(type, référence)`, qui accepte la forme canonique et les formes historiques, applique `realpath()` et vérifie que le résultat reste sous la racine du type ;
  - types en liste fermée (`uploads`, `backups`, `storage`, `public`, `tmp`, `logs`, `config`), relatif contenant `..`, octet nul ou `/` initial refusé, identifiant de club validé ;
  - répertoires créés en `02770`.
- **Helpers** (`helpers/gvv_paths_helper.php`, autoload) : `gvv_upload_path()`, `gvv_backup_path()`, `gvv_storage_path()`, `gvv_public_path()`, `gvv_tmp_path()`, `gvv_log_path()`.
- **Mode historique**, sans pointeur : `uploads/`, `backups/`, `application/storage/`, `assets/images/`, `application/logs/`, `application/config/` sous la racine du code, qui sont les chemins actuels ; le type `tmp` est le répertoire temporaire du système, hors de l'arborescence servie par le web.
- **Fichiers temporaires jamais servis** : aucune route n'envoie un fichier du type `tmp`, où que ce type soit rangé ; un fichier temporaire est supprimé par la requête qui l'a créé.
- **`File_response`** : seule brique qui envoie un fichier au navigateur, appelée après le contrôle des droits par le contrôleur du module. Elle résout par `Gvv_storage::resoudre()` ; si le fichier est absent, elle n'envoie rien et le contrôleur répond (404 ou message). En-têtes : `Content-Type` explicite ; `inline` seulement pour `application/pdf` et les images matricielles (pas SVG), sinon `attachment` et `application/octet-stream` ; `X-Content-Type-Options: nosniff` ; `Cache-Control: private` ; `ETag` sur `filemtime+size` avec réponse `304`.
- **Helper `attachment()`** : signature étendue `attachment($id, $filename, $url = "", $thumb_url = null)`. Plus aucune URL construite avec `base_url()`.

### 3.6 Étapes

> Estimations en jours-personne (j). Développeur unique connaissant GVV.

#### Étape 0 — Mesures immédiates (0,5 j) ⭐

Indépendantes du reste, à faire en premier.

- **Production, à la main par l'opérateur** ✅ (2026-12-01) : règle `location ^~ /backups/ { return 403; }` présente dans les includes nginx personnalisés HTTP et HTTPS, à côté de celles de `/uploads/documents/` et `/uploads/restore/`. Vérifié avec `curl -sI` : archives de la base et des médias, journaux et `.sql` répondent 403. Le navigateur affiche la page « 404 » de l'hébergeur pour un 403 : la vérification se fait avec `curl`.
- **Phrase secrète (O7)** : `encrypt_file()` et `decrypt_file()` transmettent la phrase à `openssl` par une variable d'environnement du processus (`-pass env:…`) ou un descripteur (`-pass fd:…`), jamais dans les arguments. Même correction dans `bin/restore_media.sh` et `bin/init_test_database.sh`. Le format chiffré ne change pas : les sauvegardes existantes restent déchiffrables.
- **Tests** : §3.7.1.

#### Étape 1 — Cadrage et filet de tests (0,5 j)

- Pas de nouvelle note de conception : `multitenant_detailed_design.md` §1 fait foi.
- Vérifier les colonnes « à vérifier » du §3.4.3 sur une copie de production.
- Recenser les tests existants qui touchent aux fichiers (liste de départ dans la conception détaillée §1.7) et mesurer la couverture de départ.

#### Étape 2 — Stockage centralisé (1 j)

- `Gvv_storage`, `paths.example.php`, entrée `.gitignore` pour `paths.php`, `gvv_paths_helper.php` dans l'autoload.
- Journaux : `config.php` n'étant pas versionné, c'est `MY_Log` qui prend le répertoire du type `logs` quand `log_path` est vide (cas de toutes les instances). Un `log_path` explicite reste prioritaire.
- **Validation** : tests §3.7.2 ; suite complète inchangée (aucun appelant encore modifié).

#### Étape 3 — Références en base (1,5 j) ⭐

Livrée tôt parce qu'elle corrige déjà un défaut : le chemin absolu de `newsletters.draft_path` empêche de restaurer la veille sur un autre serveur.

- Tous les lecteurs des colonnes du §3.4.3 passent par `Gvv_storage::resoudre()`, et tous les écrivains enregistrent la forme canonique. Cela doit précéder la migration : un lecteur qui utiliserait encore la valeur brute ne trouverait plus le fichier. Les helpers `gvv_file_path(type, référence)` (chemin vérifié ou `null` pour une référence vide, `0`, invalide ou un fichier absent) et `gvv_file_ref(type, chemin)` servent de point d'entrée ; `acceptance_items.pdf_path` suit la même règle.
- Les URL directes qui subsistaient jusqu'aux étapes 4 à 6 passaient toutes par `gvv_upload_url()`, transitoire, supprimé à l'étape 6.
- Migration `187_references_fichiers_relatives` : réécrit en forme canonique les valeurs reconnues et liste les autres dans son journal. Les valeurs d'origine sont gardées dans `migration_187_references`, que la descente utilise pour les rétablir exactement ; une valeur écrite après la montée reçoit à la descente le préfixe historique de sa colonne. Mise à jour de `config/migration.php`.
- **Tests** : §3.7.3.

#### Étape 4 — Documents archivés et XSS (1,5 j) ⭐

Livre O4 et O5.

- **`File_response`** (§3.5) créée ; `preview()` l'utilise.
- **Vignettes servies par route.** `Pdf_thumbnail::ensure()` génère la vignette si elle manque ou si le PDF est plus récent ; `File_response` l'envoie, après le contrôle des droits. Routes : `archived_documents/thumbnail/$id` (mêmes droits que `preview()` et `download()`, regroupés dans `_file_access()`), `attachments/thumbnail/$id` (bureau, comme la liste des justificatifs), `forms_admin/submission_file_thumbnail` (déjà en place, génère désormais à la demande).
- **`attachment($id, $fichier, $url, $thumb_url)`** n'a plus de route par défaut : sans `$thumb_url`, un PDF est représenté par une icône. Le défaut pointait vers `archived_documents/thumbnail/<id>` avec l'identifiant du justificatif (vignette 404 ou vignette d'un autre document, constaté à l'étape 3). Les vues des documents archivés, du briefing passager et la liste des justificatifs (`MetaData`) passent leur route.
- **Génération par chemin supprimée.** Les deux `generate_thumbnail()` (documents archivés, justificatifs), qui traitaient tout fichier de `uploads/` désigné par son chemin sans vérifier les droits, sont retirées avec `bs_pdf_thumbnails_js.php`. Le script de `bs_footer.php` charge une à une les vignettes manquantes par leur route (`data-thumb-url`).
- **`preview()`** passe par `File_response` : un document ni PDF ni image matricielle (HTML, SVG…) est téléchargé au lieu d'être affiché.
- **`allowed_types`** sans `html|htm` (création et remplacement du fichier).
- **Tests** : §3.7.4.

#### Étape 5 — Rendu générique piloté par les métadonnées (2 j)

- **Délégation par champ** plutôt qu'une route générique : `MetaData::file_field()` associe chaque champ `image`/`upload_image` à la route de son module, qui contrôle les droits et envoie le fichier par `File_response`. Un champ sans route n'affiche que le nom du fichier.

  | Champ | Route | Droits |
  |---|---|---|
  | `membres.photo` | `membre/photo/$mlogin` | utilisateur connecté (comme les fiches des membres) |
  | `membres.signature_path` | `membre/signature_image/$mlogin` | le membre lui-même, club-admin |
  | `attachments.file`, `vue_attachments.file` | `attachments/file/$id`, vignette `attachments/thumbnail/$id` | bureau |
  | `configuration.file`, `vue_configuration.file` | `configuration/file/$id` | club-admin |

- `MetaData.php` (affichage en table et en formulaire) et `membres_model.php` (liste des membres) n'émettent plus d'URL directe. En formulaire, la clé de l'enregistrement est lue dans les variables de la vue.
- `Membres_model::photo_path()` trouve une photo dans `photos/` ou à son emplacement le plus ancien ; `membre.php` (dépôt, suppression, fiche PDF) et le formulaire de signature passent par les helpers et les routes.
- **Tests** : §3.7.5.

#### Étape 6 — Comptabilité, procédures, cartes membres, images publiques (2,5 j) ✅

- **Compta** (U5) : `compta/attachment_file/$id` et `compta/attachment_thumbnail/$id`, avec les droits de `get_attachments_section()` (bureau, trésorier, titulaire d'un des comptes de l'écriture) ; `_attachment_url()` renvoie la route et `get_attachments_section()` passe la route de vignette à `attachment()`. Les répertoires de `compta.php` et `rapprochements.php` viennent de `gvv_upload_path()`.
- **Procédures** (U6) : `procedures/file/$id/$fichier` affiche un fichier joint ou sa vignette, `procedures/download` le télécharge ; tous deux avec les droits de `view()` (procédure publiée, ou CA et administrateur) et un nom de fichier réduit à son nom de base. La gestion (création, modification, contenu, fichiers joints : `ajout`, `modifier`, `edit_markdown`, `save_markdown`, `attachments`, `upload_file`, `delete_file`) était ouverte à tout membre connecté : elle est réservée au CA, et `delete_file` réduit lui aussi le nom à son nom de base. `File_manager` et `procedures_model.php` prennent leurs chemins dans les helpers.
- **Cartes membres** (U7) : `cartes_membre/fond/{recto|verso}/$annee` (CA). Fonds et mises en page enregistrés en forme canonique, lus par `gvv_file_path()` ; la photo passe par `Membres_model::photo_path()`.
- **Images publiques du club** (U8) : contrôleur `public_files` (route `public_files/<chemin>`), sans authentification, limité aux images du type `public` ; helper `gvv_public_url()`. Carrousel des vols de découverte et graphiques des statistiques avion et planeur (générés dans `gvv_public_path()`).
- **Derniers appelants de `gvv_upload_url()`**, supprimé : pièces jointes des séances théoriques (`formation_seances_theoriques/attachment_file/$id`, droits de `detail()`), fonds des looks de bons VD (`vols_decouverte_looks/fond/$id/{recto|verso}`, droits VD complets), signatures dans la vue d'une soumission (`forms_admin/submission_file`).
- **Tests** : §3.7.5.

#### Étape 7 — Chemins restants : journaux, veille, temporaires, divers (2 j) ✅

- **Journaux** : `current_logfile()` (`log_path` de la configuration, sinon type `logs`), journaux HelloAsso dans `gvv_log_path()` (`helloasso_log_file` devient un nom de fichier), consultation et téléchargement des journaux dans `admin.php` (téléchargement par `File_response`).
- **Veille** : `Newsletter_files` prend sa racine dans `gvv_storage_path()` ; `newsletter_storage_path` devient relatif au type `storage` (défaut `newsletter/`, une valeur historique absolue reste acceptée).
- **Temporaires** : tous les `/tmp/…`, `tempnam()` et `sys_get_temp_dir()` passent par `gvv_tmp_path()`, avec des noms non prévisibles (`uniqid('', true)`) ; chaque fichier temporaire (QR codes, PDF intermédiaires, copies, archives) est supprimé par la requête qui l'a créé. En mode historique, le type `tmp` est le répertoire temporaire du système (décision du 2026-12-02 : `tmp/` sous la racine du code est servi par le web). Le répertoire de travail des restaurations reste `uploads/restore/` dans ce lot (bibliothèque `Restore_workdir` ; les imports OpenFlyers, inutilisés et à déprécier, y déposent aussi leurs fichiers) ; son passage dans le type `tmp` se fait au déplacement physique (lot 2).
- **Restauration** : `Restore_workdir` vide le répertoire de travail au début et à la fin de chaque restauration, en succès comme en échec, y compris quand une erreur affichée termine la requête ; la restauration des fichiers valide l'archive (lisible, sans lien, sans chemin absolu ni `..`) avant de vider `uploads/`, et la copie de sécurité des fichiers en place va dans `gvv_backup_path()` ([format_sauvegarde.md](../design_notes/format_sauvegarde.md) §4, règles 1 à 3). Sauvegardes de la base et des fichiers envoyées par `File_response`.
- **Envois de fichiers restants** : la veille (`newsletter.php`, `newsletter_admin.php` ; un SVG n'est affiché que sous une politique de sécurité qui interdit tout script), les acceptations (`acceptance.php`, `acceptance_admin.php`), les réponses aux formulaires (`forms_admin.php`, plus aucun `image/*` affiché d'office), les bons de vol de découverte (`print_vd`), les médias des messages du jour (`motd/media`) envoient leurs fichiers par `File_response`. Nouvelles routes : `meteo/card_image/<nom>` (images des cartes de préparation, membres connectés) et `parametres/image/<clé>` (logo du club, pour qui peut lire le paramètre).
- **Références de configuration et bons VD** : `configuration.php`, le logo du club (`parametres.php`) et les bons VD enregistrent des références canoniques ; la migration 188 reprend `configuration.file`, les fonds et mises en page de cartes de membre (`configuration.valeur`) et `vols_decouverte.pdf_path`, oubliés par la migration 187, avec le même mécanisme (valeurs d'origine conservées pour la descente). La forme historique reste lue.
- **Divers** : `admin.php`/`Database.php` (`getcwd().'/backups/'` → `gvv_backup_path()`), `config/attachments.php` (chemins relatifs aux fichiers déposés), `scripts/cleanup_temp_attachments.php`, `openflyers.php`, `email_lists`, `motd`, `meteo`.
- **Validation** : test garde-fou §3.7.6 ; `php -l` sur tous les fichiers modifiés.

#### Étape 8 — Non-régression, documentation, revue (1,5 j)

- **Deux modes** : suite complète en mode historique, puis avec un `paths.php` pointant vers une racine temporaire (§3.7.6). Les tests qui écrivaient leurs fixtures à un chemin historique écrit en dur obtiennent désormais leurs chemins du stockage centralisé ; le journal du jour créé par la suite de tests reste inscriptible par le serveur web.
- **Playwright** : `uploads-serving-smoke.spec.js` (§3.7.7) ; `migration-test.spec.js` (descente de dix versions, remontée, restauration) passe.
- **Défauts trouvés et corrigés** : descente de migration à travers 188 et 187 (classe déclarée deux fois : mécanisme commun dans `libraries/Migration_references_fichiers.php`) ; protection `.htaccess` du répertoire de travail des restaurations supprimée par son vidage.
- **Documentation** (§3.8).
- **`/code-review`** : [revue du lot 1](../reviews/multitenant_lot1_review.md). Corrigés : fond des bons VD ignoré après la migration 188 (`configuration_model::get_file()` résout la référence) ; `Forms_file_storage` sous `Gvv_storage` ; téléchargement des documents archivés et des éléments à accepter, images et modèle PDF des formulaires envoyés par `File_response` ; garde-fou étendu à `readfile`, `fpassthru`, `force_download` ; liens non suivis par le vidage de `uploads/` ; nom de fichier UTF-8 (RFC 6266). Droits des répertoires créés (R4) : `02770` conservé, règle de groupe reportée au lot 2. Copie de sécurité des fichiers supprimée après une restauration réussie (R5). Revue de la PR #121 : restauration des fichiers annulée si la copie de sécurité échoue (R11), attributs de `uploads/` préservés à l'extraction (R10), helper `attachment()` limité aux fichiers déposés, URL échappées, SVG présenté par une icône (R8). Détails corrigés (R9). R7 (répertoire de travail partagé avec l'import OpenFlyers) non corrigé : la fonctionnalité, inutilisée, sera dépréciée.
- **Tests qui lisent le code source** : remplacés par des tests HTTP (règle de `doc/todo.md`, Dette technique) pour le contrôle de propriété des justificatifs (`ComptaAttachmentsAuthorizationTest` → `ModuleFileRoutesTest`) et pour les droits sur les fichiers des documents archivés (`ArchivedDocumentsThumbnailAccessTest`) ; l'ancienne assertion de `ArchivedDocumentsEmailTest` est retirée.

**Total estimé : ~13 j** (hors aléas). Les étapes 0, 3 et 4 sont livrables et déployables séparément.

### 3.7 Stratégie de validation et de test

Principes (CLAUDE.md) : chaque nouveau test porte une description Gherkin en français ; tout test touchant la base ou le disque crée ses propres fixtures et nettoie en teardown, y compris sur échec ; aucun fichier ni `.htaccess` laissé derrière.

#### 3.7.1 Mesures immédiates (Étape 0)

- `CryptoHelperTest` complété (la phrase secrète passe sur le descripteur 3, `-pass fd:3`, en PHP comme dans les scripts) :
  - chiffrer puis déchiffrer redonne le contenu d'origine ;
  - un fichier chiffré par l'ancienne méthode se déchiffre avec la nouvelle ;
  - la commande construite ne contient pas la phrase secrète.
- Production : vérification manuelle du 403 sur `/backups/…`, consignée dans l'advisory. ✅ Faite le 2026-12-01.

#### 3.7.2 Stockage (Étape 2)

- `GvvStorageTest` :
  - mode historique : chaque type résout exactement vers son chemin actuel ;
  - avec pointeur : chemins sous `<racine>/clubs/<club>/<type>/` ;
  - refus : identifiant de club invalide, type inconnu, `..`, chemin absolu, lien symbolique sortant de la racine du type.

#### 3.7.3 Références en base (Étape 3)

- Résolution : chaque forme historique observée et la forme canonique désignent le même fichier.
- Migration (`ReferencesFichiersMigrationTest`) : montée puis descente sur des lignes de test créées par le test ; les valeurs reprennent exactement leur état d'origine. Les lignes préexistantes et la table de sauvegarde de la migration sont photographiées et restaurées à l'identique, que la base soit déjà migrée ou non. Une sauvegarde antérieure restaurée sans effacer la base, puis remise à jour, repasse la migration sans erreur ; la remise en état du test tient aussi quand la migration échoue.
- Restauration d'une sauvegarde antérieure à la migration : les fichiers restent accessibles.

#### 3.7.4 Documents archivés (Étape 4)

- `ArchivedDocumentsThumbnailAccessTest` (HTTP, suite mysql) :
  - propriétaire → vignette 200, `image/jpeg`, générée à la demande ; 304 sur `If-None-Match` ;
  - autre pilote non admin → refus ;
  - document privé : refus hors bureau, vignette pour le bureau ;
  - `preview()` d'une pièce ni image ni PDF → `attachment`, `application/octet-stream`, `nosniff` ; un PDF reste `inline` ;
  - dépôt d'un `.html` refusé avec un message d'erreur ;
  - vignette d'un justificatif : bureau oui, simple membre non ;
  - génération d'une vignette par chemin de fichier → 404.

#### 3.7.5 Rendu générique, compta, procédures, cartes, images publiques (Étapes 5 et 6)

- `MetadataFileRoutesTest` (HTTP, suite mysql) : photo d'un membre visible connecté, refusée sans connexion, 404 sans photo ; signature visible du membre et de l'administrateur seulement ; justificatif réservé au bureau ; fiche d'un membre et liste des justificatifs sans lien direct vers `uploads/`.
- `ModuleFileRoutesTest` (HTTP, suite mysql) : justificatif d'une écriture vu par le titulaire du compte (et sa vignette) et le bureau, refusé à un autre membre ; fichier d'une procédure publiée vu d'un membre, d'une procédure en préparation réservé au CA, téléchargement proposé en pièce jointe, nom de fichier sortant du répertoire refusé ; gestion des fichiers d'une procédure réservée au CA, suppression hors du répertoire sans effet ; fond de carte réservé au CA ; image publique servie sans authentification, fichier qui n'est pas une image et chemin sortant du type `public` refusés.

#### 3.7.6 Non-régression transverse

- `UploadsNoDirectUrlTest` (garde-fou) : échoue si `application/` contient encore, hors tests, migrations, bibliothèques tierces et `Gvv_storage`, un en-tête `Content-Disposition`, un `readfile`, `fpassthru` ou `force_download` ailleurs que dans `File_response` (exceptions nommées par fonction : documents générés à la volée, exports, `tfpdf::Output`), `'./uploads/'`, `FCPATH` suivi de `uploads` sur la même ligne, `getcwd()` suivi d'un répertoire de travail, `/tmp/` écrit en dur, `sys_get_temp_dir()`, `APPPATH.'storage` ou `'logs'`, `application/logs` dans un chemin, une URL `base_url()` vers `uploads/`, ou un envoi d'un fichier du type `tmp`. Une configuration non versionnée est remplacée par son modèle `*.example.php`.
- `RestoreWorkdirTest` : archive ordinaire acceptée ; archive avec `..`, lien ou illisible refusée ; répertoire de travail vidé au début et à la fin.
- `ReferencesFichiersConfigurationMigrationTest` (suite mysql) : migration 188 montée puis descendue, paramètre ordinaire non touché, état de la base rétabli.
- `ModuleFileRoutesTest` : images des cartes de préparation réservées aux membres connectés ; logo du club refusé à un simple membre, paramètre non image jamais servi.
- Suite complète en mode historique, puis avec une racine temporaire. Tests existants à surveiller : liste de la conception détaillée §1.7 (dont `FormsFileStorageTest`, `AttachmentStorageFeatureTest`, `ArchivedDocumentsVisibilityTest`, `ProceduresIntegrationTest`, `CartesMemberModelTest`, `LogHelperTest`, `DatabaseRestoreTest`, `CryptoHelperTest`).
- Couverture ≥ baseline.

#### 3.7.7 Smoke test Playwright

Scénario `uploads-serving-smoke.spec.js`, plus les smoke tests existants listés dans la conception détaillée §1.7 :

1. pilote → `archived_documents/my_documents` : la vignette d'un PDF s'affiche (route `thumbnail/<id>` = 200) ;
2. admin → documents d'un pilote (`archived_documents/pilot_documents/<login>`) : idem ;
3. fiche d'un membre : sa photo s'affiche ;
4. page publique des vols de découverte : le carrousel s'affiche ;
5. accès direct `GET /uploads/documents/<chemin>` → 403 (règles intérimaires toujours actives).

En cas d'échec : activer le mode développement dans `index.php`, reproduire, corriger, garder le test.

### 3.8 Documentation

- **`doc/security/exposition_directe_uploads.md`** : `/backups/` fermé en production ; régression des vignettes et XSS `.html` résolues ; phrase secrète retirée de la ligne de commande ; renvoi vers ce plan et vers la note de conception multi-clubs pour le déplacement physique.
- **`doc/design_notes/multitenant_detailed_design.md`** : mise à jour seulement si l'implémentation s'écarte de §1.4.
- **`doc/features/Backup.md`** : la phrase secrète n'apparaît plus dans la liste des processus.
- **Documentation utilisateur** : aucun changement visible attendu (mêmes écrans, mêmes vignettes, mêmes téléchargements). À confirmer au smoke test ; si un écran change, mettre à jour le guide concerné.
- **Pas de nouveau document de suivi** : l'avancement est tenu dans ce fichier (§8).

### 3.9 Critères de succès

- **CS1** — Sans `paths.php`, comportement disque identique à l'avant-lot (suite verte, couverture ≥ baseline).
- **CS2** — Avec un `paths.php` pointant vers une racine temporaire, la suite est également verte.
- **CS3** — Le garde-fou §3.7.6 passe : plus aucun chemin écrit en dur ni URL directe vers un fichier de club.
- **CS4** — Les références en base sont en forme canonique ; une sauvegarde antérieure restaurée reste fonctionnelle.
- **CS5** — Les vignettes des documents archivés s'affichent de nouveau (Playwright).
- **CS6** — Dépôt `.html` refusé ; `preview()` ne rend jamais `inline` un contenu ni image ni PDF (PHPUnit).
- **CS7** — `/backups/` répond 403 en production. ✅ Atteint le 2026-12-01.
- **CS8** — La phrase secrète n'apparaît dans aucune ligne de commande ; les sauvegardes chiffrées existantes se déchiffrent.
- **CS9** — `/code-review` du diff sans finding bloquant.

### 3.10 Risques

| Risque | Impact | Mitigation |
|---|---|---|
| URL directe oubliée (vue rarement rendue) | image cassée en production | garde-fou §3.7.6 ; smoke Playwright sur plusieurs écrans ; recette sur `gvv.net` |
| Lecteur d'une colonne non adapté avant la migration des références | fichier introuvable | Étape 3 : adapter tous les lecteurs avant la migration ; recherche des colonnes dans tout le code ; la descente de la migration rétablit l'état |
| Restauration d'une sauvegarde ancienne après la migration | références historiques réintroduites | `resoudre()` accepte les formes historiques de façon permanente ; test §3.7.3 |
| `MetaData.php` central → régression large | affichage KO sur plusieurs modules | Étape 5 isolée, tests de rendu sur plusieurs tables |
| Contrôle d'accès d'une nouvelle route trop laxiste ou trop strict | fuite ou blocage | réutiliser les règles d'autorisation du module ; test d'accès négatif systématique |
| Passage des fichiers statiques par PHP | charge accrue sur les listes avec vignettes | `ETag`/`304`, `Cache-Control: private` ; mesurer sur la liste admin |
| Journal non écrit si `log_path` mal résolu | perte de diagnostic | test du mode historique sur `log_path` ; vérification à la recette |
| Autre agent travaillant sur `gvv.net` | conflits | coordination avant recette |

### 3.11 Ressources

- 1 développeur familier de GVV (CodeIgniter 2, sous-système pièces jointes, MetaData).
- Accès `gvv.net` pour la recette (copie de production).
- Accès au serveur de production pour l'étape 0 (opérateur).
- PHP 8.4 (`setenv-php8.sh`).
- Utilisateurs de test (`bin/create_test_users.sql`).
- Revue via `/code-review` puis `/create-pr` : le lot modifie plus de 5 fichiers, crée une migration et touche la sécurité.

---

## 4. Lot 2 — Déplacement physique et opérations serveur

### 4.1 Périmètre

Le lot 1 a mis en place l'infrastructure sans rien déplacer : sans `application/config/paths.php`, chaque type de fichiers reste à son emplacement historique. Le lot 2 déplace réellement les fichiers sous une racine de données hors de la racine web, par une **opération serveur** facultative (PRD EF38 à EF43, conception §14, CD §1.6 phases 4 et 5). Une instance qui ne fait pas l'opération continue de fonctionner sans changement (EF40).

#### Dans le périmètre

- Registre des opérations serveur, état constaté sur le serveur, signalement dans GVV et en ligne de commande.
- Opération `001_stockage_hors_racine_web` et script de déplacement, avec annulation.
- Répertoire de travail de la restauration sous le type `tmp` en mode racine de données.
- Commande `php index.php paths <type>` et adaptation des **scripts de production** : sauvegardes automatiques de la base et des fichiers, envoi hors site, restauration des fichiers en ligne de commande.
- Exécution sur gvv.net.

#### Hors périmètre

- Scripts d'installation, de mise à jour et de développement (`install/install.sh`, `install_local_gvv.sh`, `update_gvv.sh`, `ansible/deploy.yml`, `bin/forms-push.sh`, `scripts/cleanup_temp_attachments.php`, `scripts/batch_compress_attachments.py`) : ils gardent leurs chemins historiques ; à reprendre quand l'hébergement commun en aura besoin (lots 3 à 5).
- `GVV_TENANT` et la résolution du club (lot 3) : en lot 2, une instance n'a qu'un club, celui de `paths.php`.
- Exécution sur les instances de production : au moment choisi par chaque opérateur, après le lot.

### 4.2 Décisions (2026-12-04)

| Sujet | Décision |
|---|---|
| Racine de données de gvv.net | `/var/lib/gvv`, club `gvvnet` ; création et groupe par sudo, à l'étape 5 |
| Arrêt des écritures pendant le déplacement | le mode maintenance existant : paramètre `locked` de `program.php` (les non-administrateurs sont déconnectés et ne peuvent plus se connecter, message `maintenance_message`). Le script l'active et le lève ; les crons sont suspendus par l'opérateur, à qui la commande le rappelle |
| Scripts externes | les scripts de production seulement (§4.1) |
| Droits de la racine de données (revue du lot 1, R4) | groupe du serveur web et bit setgid posés par le script, pour que les répertoires créés en `02770` restent lisibles par le serveur web, y compris par une tâche planifiée |
| OpenFlyers | inutilisé, à déprécier : ses fichiers suivent le répertoire de travail de la restauration sans autre adaptation (revue du lot 1, R7) |

### 4.3 État des lieux

| Élément | Situation |
|---|---|
| Mode maintenance | `locked` bloque les connexions des non-administrateurs (`DX_Auth`) ; il ne bloque ni les pages publiques (formulaires, paiements en ligne) ni les tâches planifiées |
| `tools/autobackup.py`, `tools/autobackup_media.py` | `backups/` et `uploads/` calculés depuis le répertoire du script, ou `BACKUP_DIR` et `UPLOADS_DIR` ([Backup.md](../features/Backup.md)) |
| `tools/rclone_offsite_upload.sh` | motif des sauvegardes passé par la crontab en chemin absolu (`/home/aeroclub/gvv/backups/…`) |
| `bin/restore_media.sh` | `uploads/` calculé depuis le répertoire du script |
| Répertoire de travail de la restauration | `uploads/restore/` dans les deux modes (`Restore_workdir`), partagé avec l'import OpenFlyers |
| gvv.net, serveur | Apache, PHP 8.4 en php-fpm (pool `www`, utilisateur et groupe `www-data`), sans `open_basedir` ni en php-fpm ni en ligne de commande ; développeur dans le groupe `www-data` (constaté le 2026-12-04) |
| gvv.net, racine web | `DocumentRoot /var/www/html/gvv.net`, montage lié du dépôt `/home/frederic/git/gvv` : la racine web a deux chemins réels selon qu'on passe par le web ou par la ligne de commande ; le contrôle « hors racine web » compare la racine de données aux deux |
| gvv.net, systèmes de fichiers | le dépôt est sur le répertoire personnel chiffré (ecryptfs), `/var/lib` sur la partition racine : le déplacement vers `/var/lib/gvv` passe par la copie vérifiée, pas par `rename()` ; 595 Go libres |
| gvv.net, crons | crontab du développeur : `tools/autobackup_media.py` à 2 h 10, journal dans `backups/` du dépôt ; aucun cron sous `www-data`. Après déplacement, ce cron écrit sous la racine de données, accessible par le groupe `www-data` |
| gvv.net, base et tests | PHPUnit et Playwright partagent la base et liront le même `paths.php` |

### 4.4 Étapes

#### Étape 0 — Cadrage (0,5 j)

Suivi du lot 1 fermé ; décisions (§4.2) ; vérification sur gvv.net de l'utilisateur de php-fpm, de celui des crons, de l'`open_basedir` du pool et du système de fichiers de `/var/lib`.

#### Étape 1 — Registre des opérations serveur (1,5 j)

- `application/operations/001_stockage_hors_racine_web.php` : titre, explication, nature (sécurité), portée (instance), niveau de migration à partir duquel elle est proposée, commande et commande d'annulation complétées avec les valeurs de l'instance, contrôle « faite ? » (conception §14).
- Bibliothèque qui charge le registre et constate l'état sur le serveur, jamais en base (EF42).
- `php index.php operations` : liste des opérations à faire, code de retour non nul s'il reste une opération de sécurité.
- Alerte Bootstrap refermable sur les pages d'administration, revenant à chaque session tant que l'opération n'est pas faite (EF41), et rappel à côté de l'état des migrations.

**Résultat (2026-12-05).** Registre (`Operation_serveur`, `Operations_serveur`) et opération 001 ; alerte sur le tableau de bord des administrateurs du club et sur la page des migrations, refermée pour la session du navigateur ; `php index.php operations` (code 1 s'il reste une opération de sécurité). Contrôle « faite ? » : les `.htaccess` suivis par git restant dans `uploads/` et `backups/` du code, la règle devient « ne contiennent plus que leurs fichiers de protection » (conception §14 mise à jour). Tests : `OperationsServeurTest` (arborescences temporaires), `OperationsServeurAlerteTest` (alerte par HTTP, ligne de commande). Pour tester la ligne de commande, `config.php` de gvv.net est passé à `uri_protocol = AUTO` (S-004). En chemin, faille corrigée : la page des migrations était ouverte à tout membre connecté (PR #122, fusionnée).

#### Étape 2 — Script de déplacement (2,5 j)

`bin/gvv_storage_move.php --root=<racine> --club=<id> [--dry-run] [--rollback]`, idempotent, selon CD §1.6 phase 4 :

1. contrôles préalables : racine hors de la racine web (`realpath`), groupe du serveur web autorisé à écrire, `open_basedir`, espace libre, pas de `paths.php` vers une autre racine ;
2. mode maintenance activé, rappel de suspendre les crons ;
3. sauvegarde complète de la base et des fichiers par le mécanisme existant ;
4. inventaire avant : nombre de fichiers et somme de contrôle par type, références en base qui ne pointent sur aucun fichier ;
5. copie vérifiée (empreinte des octets lus), jamais `rename()` : la source reste intacte jusqu'à la bascule ; `uploads/restore/` vers `tmp/restore/` ; groupe de la racine et setgid ; images du club seulement pour `public` (`vd_carousel/`, graphiques mensuels) ;
6. inventaire après, comparé ; toute différence arrête le script avant la bascule et supprime les copies ;
7. écriture atomique de `paths.php`, vidage de l'OPcache ;
8. suppression des sources inchangées depuis leur copie ; un journal qui a grandi reçoit sa fin dans la copie ; un autre fichier modifié ou créé pendant l'opération reste en place et est signalé (relancer la commande) ;
9. contrôle en ligne (`--url`) : `GET /uploads/…` et `GET /backups/…` en 404, ou en 403 quand une règle du serveur web refuse déjà le répertoire (`.htaccess` d'Apache), une image publique servie par `public_files` ;
10. levée du mode maintenance, maintenue si le contrôle en ligne échoue.

`--rollback` supprime `paths.php` et replace les répertoires ; aucune donnée en base n'est modifiée dans un sens ni dans l'autre (formes historiques acceptées).

#### Étape 3 — Répertoire de travail de la restauration (0,5 j)

En mode racine de données, `Restore_workdir::chemin()` donne `tmp/restore/` du club ; mode historique inchangé (`uploads/restore/`). Les imports de relevés bancaires et d'OpenFlyers, qui partagent ce répertoire, passent par la même méthode.

#### Étape 4 — Scripts de production (1,5 j)

- `php index.php paths <type>` : chemin absolu d'un type pour l'instance.
- `tools/autobackup.py`, `tools/autobackup_media.py`, `bin/restore_media.sh` obtiennent leurs répertoires par cette commande ; `BACKUP_DIR` et `UPLOADS_DIR` restent prioritaires.
- `tools/rclone_offsite_upload.sh`, `tools/rclone_safe_retention.sh` : motif et journal désignés par leur nom seul, dans le répertoire des sauvegardes ; la ligne de crontab documentée ne contient plus de chemin absolu sous le code. Une tâche cron n'écrit plus elle-même dans `backups/` du code, que l'opération 001 veut vide.
- La restauration des fichiers accepte les archives produites avant et après le déplacement.

#### Étape 5 — Exécution sur gvv.net (1 j)

Journaux de plus d'une semaine supprimés au préalable (fait le 2026-12-06 : 9,2 Go ramenés à 1 Go). Création de `/var/lib/gvv` (sudo), `--dry-run`, déplacement, suite complète et Playwright, contrôle des accès directs en 404, essai de `--rollback` puis nouveau déplacement.

#### Étape 6 — Secrets hors du dépôt, garde-fou des specs Playwright (0,5 j)

Suites de l'exécution sur gvv.net.

- Plus aucun mot de passe de base dans les fichiers suivis : modèle de configuration avec une valeur à remplacer, scripts et outils qui lisent `application/config/database.php` ou l'environnement, configuration des serveurs MCP sortie du suivi (modèle `.mcp.example.json`). Le mot de passe de l'utilisateur MySQL de gvv.net, présent dans l'historique git, n'est pas changé : gvv.net est une machine de développement à un seul utilisateur, derrière un pare-feu (décision du 2026-12-09).
- Un test échoue si un fichier de `playwright/` construit un chemin disque vers `uploads/`, `backups/`, `application/logs` ou `application/storage` à partir du code au lieu de passer par `gvvPaths.js`, cause de la suppression du tampon réel à l'étape 5.

#### Étape 7 — Non-régression, documentation, revue (1 j)

Suite complète dans les deux états (avant et après déplacement) ; documentation d'exploitation (opération, crontab, sauvegardes ; en production, supprimer avant le déplacement les journaux de plus d'un an) ; advisory mis à jour ; `/code-review`.

### 4.5 Validation et tests

| Test | Ce qu'il établit |
|---|---|
| Registre | Le contrôle répond « non faite », puis « faite » après la commande, puis « non faite » après l'annulation, sur une arborescence temporaire ; une restauration de base ne change pas l'état |
| `php index.php operations` | Liste et code de retour selon l'état |
| Alerte | Affichée aux administrateurs tant que l'opération n'est pas faite, refermable pour la session |
| Script de déplacement | Sur une arborescence temporaire : `--dry-run` ne change rien ; déplacement complet ; deuxième exécution sans effet ; inventaires identiques ; arrêt avant la bascule si un fichier manque ; `--rollback` rétablit l'état initial |
| `php index.php paths` | Chemin historique sans `paths.php`, chemin du club avec |
| Scripts de production | Sauvegarde de la base et des fichiers, envoi hors site (à blanc) et restauration en ligne de commande dans les deux états |
| Playwright | Après déplacement, `GET /uploads/…` et `GET /backups/…` en 404 ou 403 ; les fichiers restent servis par leurs routes ; les tests qui préparent ou lisent des fichiers sur le disque les cherchent à l'emplacement du club, dans les deux états |

Les tests qui écrivent des fichiers créent leur propre racine temporaire et la suppriment, y compris en cas d'échec. Le test automatique de la restauration des fichiers sur un club de test reste au lot 4.

### 4.6 Critères de succès

- gvv.net fonctionne avec ses fichiers sous `/var/lib/gvv`, suite complète verte, accès directs en 404 ou 403.
- L'annulation ramène gvv.net à l'état historique sans perte.
- Une instance sans l'opération ne voit qu'une alerte, et fonctionne comme avant.
- Les sauvegardes automatiques et l'envoi hors site fonctionnent dans les deux états.

### 4.7 Risques

| Risque | Mitigation |
|---|---|
| Écriture pendant le déplacement par une page publique ou une tâche planifiée | crons suspendus par l'opérateur ; inventaires comparés, arrêt avant la bascule en cas d'écart |
| Racine illisible par le serveur web (groupe, `open_basedir`) | contrôles préalables ; contrôle en ligne avant de lever la maintenance |
| Crontab de production pointant sur les anciens chemins | commande `paths`, documentation de la nouvelle crontab, rappel dans l'opération |
| Restauration de base après déplacement | état constaté sur le serveur (EF42), références historiques acceptées |

## 5. Lot 3 — Résolution du club et isolation

### 5.1 Périmètre

Le lot 3 rend l'hébergement commun possible : une seule installation sert plusieurs clubs, chacun reconnu à son adresse, avec sa base, ses fichiers, sa configuration et ses sessions, sans qu'un club puisse atteindre les données d'un autre (conception §2 à §5, CD §1.4 ; PRD EF1, EF2, EF5 à EF16). Les clubs sont déclarés par des fichiers écrits à la main : la console et le registre qui les écrivent sont au lot 4. Une instance indépendante, avec ou sans racine de données, fonctionne comme avant (EF32).

#### Dans le périmètre

- Contexte de club, construit avant CodeIgniter, seule source de l'identifiant, de l'adresse principale, de l'accès à la base, de la clé de session, des chemins et du type de contexte.
- Résolveur : adresse de la requête (web) ou `GVV_TENANT` (ligne de commande), redirection des adresses secondaires, refus des adresses inconnues et des clubs désactivés.
- Fichiers de la plateforme lus par le résolveur : `clubs/<club>/club_plateforme.php`, `plateforme/adresses.php`, et la commande qui régénère l'index des adresses.
- `config.php` et `database.php` alimentés par le contexte ; configuration propre au club lue et écrite dans `clubs/<club>/config/`, y compris par les accès directs.
- Adresses produites hors de `base_url` remplacées par l'adresse principale.
- Fonctions système absentes des clubs hébergés (EF16), installeur web bloqué, opérations serveur d'instance non signalées aux clubs hébergés.
- Durcissement nécessaire au partage d'un serveur : mot de passe de la base hors des lignes de commande de GVV, contrôle de connexion sans contournement (EF15, EF9).
- Tests d'isolation entre deux clubs (ENF4, partie club) et passage de gvv.net en hébergement commun.

#### Hors périmètre

- Console opérateur, contexte plateforme et ses chargements, écriture du registre, ajout et retrait des clubs (lot 4). En lot 3, la seule commande de plateforme est la régénération de l'index des adresses.
- Orchestrateur, tâches planifiées par club, sauvegardes et envoi hors site par club, `cles_donnees.php`, format 2 des sauvegardes (lot 5). En lot 3, une tâche planifiée se lance club par club avec `GVV_TENANT`.
- Script de conversion d'une instance indépendante (lot 6) ; la production reste une instance indépendante.
- Répertoire des captchas de DX_Auth (`./captcha/`, dans le code) : images éphémères sans donnée de club, laissé en place.

### 5.2 Décisions à prendre (étape 0)

| Sujet | Options | Proposition |
|---|---|---|
| Environnement de test de l'hébergement commun | (a) passer gvv.net en hébergement commun : club `gvvnet` à `gvv.net`, second club d'essai à une seconde adresse locale ; (b) garder gvv.net en instance et monter un second vhost : impossible sans copie du code, `paths.php` étant dans le dépôt monté | **décidé (2026-12-09)** : (a), en fin de lot (étape 9). Le mode instance reste couvert par les tests sur arborescence temporaire, et la production reste une instance |
| Déclaration des clubs avant la console | fichiers écrits à la main, ou première commande d'ajout | **décidé** : à la main, selon un modèle documenté (`club_plateforme.example.php`) ; les tests créent leurs clubs dans une arborescence temporaire |
| Club désactivé (EF17) | page d'indisponibilité, ou même réponse qu'une adresse inconnue | **décidé** : page d'indisponibilité, sans donnée du club |
| Paiement en ligne HelloAsso des clubs hébergés | réglages par variables d'environnement, ou par club | **décidé** : par club, sans variable d'environnement. L'intégration (`paiements_en_ligne`) n'en lit déjà aucune : identifiants et secret du webhook en base, par section, chiffrés ; adresses de retour et de webhook construites sur `base_url`, donc l'adresse principale du club. Seule la clé de chiffrement vient d'un fichier : `helloasso_crypto.php` lu dans le répertoire de configuration du club, `GVV_HELLOASSO_CRYPTO_KEY` ignorée. Les variables `HELLOASSO_*` et `APP_URL` de `helloasso.php` ne servent qu'à l'essai d'intégration `payments.php`, fonction système absente des clubs hébergés (EF16) |

### 5.3 État des lieux

| Élément | Situation |
|---|---|
| Point d'entrée | `index.php` démarre CodeIgniter sans étape préalable ; `Gvv_storage` lit `paths.php` à la demande, avec le club écrit dedans |
| `base_url`, `encryption_key` | dans `config.php`, non suivi par git, propre à chaque instance |
| Base | `database.php`, non suivi ; lu aussi directement par `admin.php` (génération de bases de test, fonction système) |
| Sessions | en base (`sess_use_database`), cookie `ci_session` limité à l'adresse exacte (`cookie_domain` vide) ; autres cookies : connexion automatique DX_Auth, jeton CSRF, mémorisation du login et de la section (`auth.php`) |
| Configuration propre au club | chargée par CodeIgniter depuis `application/config/` (chargement automatique de `club`, `program`, `dx_auth`, `facturation`, `gvv_config`) |
| Accès directs aux fichiers de configuration | lecture : `Secret_box` (`agenda_google.php`), `paiements_en_ligne_model` (`helloasso_crypto.php`), `Newsletter_mailer` (`newsletter.php`) ; écriture : `Parametres_store` (paramètres stockés dans des fichiers), `GoogleCal` (`google.php`), `admin::ajax_toggle_locked` (`program.php`) |
| Variables d'environnement | `GVV_HELLOASSO_CRYPTO_KEY` (`paiements_en_ligne_model`), prioritaire sur `helloasso_crypto.php` ; `HELLOASSO_*` et `APP_URL` dans `helloasso.php`, suivi par git, lus seulement par l'essai d'intégration `payments.php` (réservé à `dev_users`) |
| Paiement en ligne | identifiants HelloAsso et secret du webhook en base, par section, secrets chiffrés par la clé HelloAsso ; adresses de retour construites par `site_url()` |
| Adresses hors `base_url` | repli sur `HTTP_HOST` dans `compta.php` ; `DX_website_name` écrit en dur dans `dx_auth.php`, repris dans les emails de création et d'activation de compte ; `curPageURL()` (`SERVER_NAME`) ne sert qu'à un journal de débogage |
| Fonctions système | réservées aux logins de `dev_users` (`program.php`), contrôle recopié dans une dizaine de fichiers (contrôleurs, menu, helper `views_helper`) ; cinq autres contrôles comparent le login à une valeur écrite en dur (quatre dans `admin.php`, un dans `comptes.php`) |
| Installeur web | `install/` sans passer par `index.php`, bloqué par un fichier verrou, écrit dans `application/config/` |
| Opérations serveur | alerte d'instance affichée aux administrateurs de tout club |

### 5.4 Étapes

#### Étape 0 — Cadrage (0,5 j)

Décisions du §5.2 ; inventaire complet, par recherche dans le code, des lectures et écritures de fichiers de configuration, des variables d'environnement et des adresses construites hors de `base_url` ; vérification sur gvv.net de la seconde adresse (alias Apache, `/etc/hosts`) et de la création d'une seconde base et de son utilisateur MySQL.

**Résultat (2026-12-10).** Décisions du §5.2 validées. Inventaire :

- Chargement par CodeIgniter : `club`, `program`, `dx_auth`, `facturation`, `gvv_config`, `google`, `helloasso`, `helloasso_crypto`, `attachments`, `parametres_registry`, `migration`, `version`. `CI_Config::load()` retient le premier fichier trouvé dans `_config_paths` : une extension `MY_Config` y place le répertoire du club en tête, et fixe `base_url`, `encryption_key` et `cookie_domain` à partir du contexte. `DB()` lit `database.php` : une extension `MY_Loader::database()` fournit l'accès à la base du club, le fichier restant commun.
- Accès directs : ceux du §5.3, plus `bin/regen_fixtures.php` et `bin/gvv_storage_move.php` (instance seulement), `bin/db_config.sh` et `tools/autobackup.py` (scripts de sauvegarde, par club au lot 5).
- Variables d'environnement : celles du §5.3 ; `TEST`, lue par une dizaine de contrôleurs pour sauter le contrôle de connexion, commune au serveur comme en instance (hors du lot, à signaler à la revue de sécurité).
- Adresses : `compta.php` (repli `HTTP_HOST`), `DX_website_name`, `curPageURL()` (journal seulement) ; liens écrits en dur dans des vues de développeur (`bs_menu.php`, `coverage.php`) et dans `bs_menu_accabs.php`, vue inutilisée.
- gvv.net : Apache, un seul vhost `gvv.net` ; l'utilisateur MySQL de l'application n'a de droits que sur `gvv2`. La seconde adresse (`ServerAlias`, `/etc/hosts`) et la seconde base avec son utilisateur demandent les droits d'administrateur : commandes fournies à l'utilisateur, nécessaires à partir de l'étape 8. Les étapes 1 à 7 se testent sur des arborescences temporaires.

#### Étape 1 — Contexte de club et résolveur (2 j)

- Contexte immuable construit avant CodeIgniter, avec trois types : instance (sans `paths.php` ou avec un club dans `paths.php`), club hébergé (`paths.php` sans club), plateforme (réservé au lot 4).
- Web : l'adresse de la requête n'est cherchée que dans l'index des adresses, jamais recopiée (EF8) ; adresse secondaire redirigée par une 301 vers l'adresse principale (EF5) ; adresse inconnue : page d'erreur sans donnée (EF7) ; club désactivé : page d'indisponibilité.
- Ligne de commande : club donné par `GVV_TENANT`, validé contre les fichiers de la plateforme ; sans lui, en hébergement commun, refus avec un message.
- `Gvv_storage` prend le club dans le contexte (CD §1.4).
- En instance, le contexte reproduit exactement le comportement actuel.

**Résultat (2026-12-10).** `Contexte_club` (immuable, installé une fois ; hors du point d'entrée, résolu à la première demande comme une commande), `Resolveur_club` appelé par `index.php` avant CodeIgniter. Web : adresse normalisée (casse, port par défaut) cherchée dans l'index ; inconnue ou mal formée : 404 ; index absent ou en retard sur la déclaration : 500, jamais de repli ; club désactivé : 503 ; adresse secondaire : 301 vers l'adresse principale suivie du chemin demandé, jamais de l'adresse saisie. Ligne de commande : `GVV_TENANT` obligatoire en hébergement commun et validé contre les déclarations ; accepté pour un club désactivé (dernière sauvegarde avant retrait, conception §8) ; sur une instance, il ne peut désigner que son club. `Gvv_storage` prend le club du contexte quand `paths.php` n'en donne pas. Conception §4 et diagramme de résolution mis à jour. Tests : `ResolveurClubTest` (arborescences temporaires) ; dans `GvvStorageTest`, une racine sans club n'est plus refusée : elle désigne désormais l'hébergement commun.

#### Étape 2 — Fichiers de la plateforme (1 j)

- `clubs/<club>/club_plateforme.php` : adresses, adresse principale, statut, accès à la base, clé de session ; modèle documenté.
- `plateforme/adresses.php` : index adresse → club, lu par `include` (ENF1).
- Commande de régénération de l'index à partir des clubs déclarés, qui refuse une adresse revendiquée par deux clubs ou un identifiant invalide. Le registre du lot 4 la réutilisera.

**Résultat (2026-12-10).** `Plateforme_clubs` lit et valide les déclarations (statut, adresse principale complète, adresses secondaires, accès à la base, clé de session d'au moins 32 caractères) et construit l'index. `php bin/gvv_index_adresses.php [--root=<racine>] [--dry-run]` : écriture atomique, rien n'est écrit en cas d'erreur, d'adresse revendiquée deux fois ou d'absence de club ; refus sur une instance indépendante. Modèle `application/config/club_plateforme.example.php` ; `paths.example.php` documente l'hébergement commun.

#### Étape 3 — Base, adresse principale et session (1,5 j)

- Modèles de `config.php` et `database.php` pour l'hébergement commun : `base_url` (adresse principale, web et ligne de commande, EF2), `encryption_key` (clé de session du club) et accès à la base viennent du contexte.
- Sessions dans la base du club ; `cookie_domain` vide imposé en hébergement commun (EF11).
- Une session ouverte sur un club n'est pas reconnue sur un autre, y compris avec le cookie copié (clé et base différentes).

**Résultat (2026-12-10).** `MY_Config` : en hébergement commun, `base_url` (adresse principale), `encryption_key` (clé de session du club), `cookie_domain` vide et sessions en base viennent du contexte ; le fichier de configuration du club est lu après le fichier commun (étape 4). `MY_Loader::database()` : serveur, compte et base du club, réglages communs de `database.php` ; un groupe nommé (import OpenFlyers) est refusé. Les sauvegardes et restaurations prennent leurs identifiants dans la connexion ouverte, donc ceux du club. Modèles `config.example.php` et `database.example.php` commentés. En instance, rien ne change (suites complètes, connexion et service des fichiers par Playwright). Tests : `MultiClubsConfigTest` (suite enhanced). La vérification de bout en bout (session d'un club refusée sur l'autre) se fait aux étapes 8 et 9, avec deux bases réelles.

#### Étape 4 — Configuration propre au club (2 j)

- Fichiers de configuration du club lus dans `clubs/<club>/config/`, qui complètent et remplacent ceux de `application/config/` (conception §5), pour le chargement de CodeIgniter comme pour les accès directs, par un point unique.
- Écritures (paramètres stockés dans des fichiers, `google.php`, `program.php`) dans le répertoire du club (EF12).
- Paiement en ligne : clé de chiffrement HelloAsso lue dans `clubs/<club>/config/helloasso_crypto.php`, `GVV_HELLOASSO_CRYPTO_KEY` ignorée en hébergement commun ; identifiants et adresses déjà propres au club (base, `base_url`). L'essai `payments.php` et ses variables `HELLOASSO_*` / `APP_URL` restent réservés aux instances (étape 6).
- Instance : aucun changement, `application/config/` reste le répertoire de configuration.

**Résultat (2026-12-10).** Au lieu du premier fichier trouvé, le fichier du club complète et remplace clé par clé le fichier commun (`MY_Config::load()`) : une écriture ne crée dans le répertoire du club que les clés modifiées, et une clé ajoutée à un fichier commun suivi par git (`facturation.php`) vaut pour tous les clubs ; conception §5 mise à jour. Le contexte donne les fichiers à lire, le fichier à écrire et le fichier d'une clé (sans repli sur le fichier commun). Branchés : `Parametres_store` (page Configuration), `Newsletter_mailer`, `Secret_box`, clé HelloAsso (`GVV_HELLOASSO_CRYPTO_KEY` lue en instance seulement), jeton de `GoogleCal` et verrou de maintenance (`admin::ajax_toggle_locked`), ces deux derniers par `Config_file_writer`. Tests : `MultiClubsConfigTest` complété, garde-fou `MultiClubsConfigAccessTest` (chemins de `application/config/` écrits en dur, liste fermée d'exceptions : `database.php` commun) ; suites complètes et Playwright (Configuration, paiement en ligne, Agenda, newsletter) en instance.

#### Étape 5 — Adresses produites par GVV (0,5 j)

Repli `HTTP_HOST` de `compta.php` et `DX_website_name` remplacés par l'adresse principale du contexte ; autres cas trouvés à l'étape 0.

**Résultat (2026-12-10).** `compta.php` n'a plus de repli sur `HTTP_HOST` (`base_url` est toujours défini). En hébergement commun, `MY_Config` impose `DX_website_name` (adresse principale) avec `base_url`, la clé de session et les réglages de cookies, et les réimpose après chaque chargement : un fichier de configuration ne peut pas les remplacer (EF14). `curPageURL()` ne sert qu'à un journal ; les liens écrits en dur des vues de développeur disparaissent avec les fonctions système (étape 6). Test : `MultiClubsConfigTest::testHostedClub_CannotOverridePlatformValues`.

#### Étape 6 — Fonctions système et installeur (1 j)

- Un seul contrôle du statut de développeur, utilisé partout à la place des contrôles de `dev_users` et des logins écrits en dur ; il répond non pour un club hébergé, quelle que soit sa configuration (EF16).
- Corrections des données du club (fusion et renommage de membres, réouverture d'exercice, dates de gel, suppression d'un briefing passager) : contrôle distinct, développeurs en instance, administrateur du club en hébergement commun (EF16, décision du 2026-12-10).
- Installeur web refusé dès qu'une racine de données existe.
- Opérations serveur de portée instance non signalées aux clubs hébergés : leur signalement sera dans la console (lot 4).

**Résultat (2026-12-10).** `is_dev_user()` (helper `views_helper`) est le seul contrôle du statut de développeur : il remplace les copies de dix fichiers (contrôleurs, menu) et répond non pour un club hébergé, quel que soit son `dev_users`. Décision de l'utilisateur : les cinq fonctions réservées au login `fpeignot` (anonymisation, extraction de données de test, génération de base de test et du schéma initial, contrôle des comptes) le restent, avec en plus `is_dev_user()` ; aucun accès n'est élargi. L'installeur web (`install/index.php`, `install/reset.php`) répond 403 dès que `paths.php` existe ; gvv.net, sans `installed.lock`, l'exposait jusque-là. `Operations_serveur::a_signaler()` ne signale rien à un club hébergé ; `php index.php operations` les donne toujours. Tests : `MultiClubsConfigTest::testHostedClub_HasNoDeveloperFunctions`, `OperationsServeurTest::testSignalement_AbsentPourUnClubHeberge` ; dans `MembresFusionTest`, l'assertion sur le texte du code (`config->item('dev_users')`) est retirée avec l'accord de l'utilisateur, le refus d'accès restant vérifié par HTTP (`membres-fusion-smoke.spec.js`). Décision du 2026-12-10 : `peut_corriger_donnees_club()` (même helper) ouvre les corrections des données du club (fusion, renommage, réouverture d'exercice, dates de gel, suppression d'un briefing passager) aux développeurs en instance et à l'administrateur d'un club hébergé, qui les trouve au tableau de bord de l'administration du club (vue partielle `bs_cartes_corrections_club.php`, partagée avec le tableau de bord Développement). Test : `multi-clubs-isolation.spec.js` (administrateur du club et membre non administrateur).

#### Étape 7 — Durcissement (1 j)

- Sauvegardes lancées depuis GVV : le mot de passe de la base passe par un fichier d'options temporaire, comme dans `tools/autobackup.py`, et jamais par la ligne de commande de `mysqldump` ni par le journal. Sur un serveur commun, les clubs tournent sous le même utilisateur et liraient le mot de passe d'un autre club (EF15).
- Contrôle de connexion sans contournement : une variable d'environnement du serveur ne doit pas pouvoir dispenser une page de la connexion.

**Résultat (2026-12-10).** `Database::backup2()` et `backup_to_server()` passent par `mysqldump()` : fichier d'options 0600 dans le répertoire temporaire du club, supprimé même en cas d'erreur, arguments protégés ; la commande écrite au journal ne contient plus le mot de passe (elle l'y écrivait). Le contournement par la variable `TEST`, définie par aucun test ni script, est retiré de `Gvv_Controller` et de sept contrôleurs. En chemin : `import` (OpenFlyers) et `coverage` ne contrôlaient plus du tout la connexion (contrôle mis en commentaire) et s'exécutaient pour un visiteur anonyme ; ils sont réservés aux développeurs connectés. Tests : `DatabaseBackupPasswordTest` (suite mysql ; le double de base de l'amorce expose désormais les paramètres de connexion, et le chargeur simulé accepte `dbforge()`), `dev-tools-access-control.spec.js` (Playwright).

#### Étape 8 — Tests d'isolation (2 j)

Deux clubs dans une arborescence temporaire, puis sur gvv.net : bases, fichiers, sessions, configuration, restauration et ligne de commande (§5.5).

**Résultat (2026-12-10).** Arborescence temporaire : `ResolveurClubTest`, `MultiClubsConfigTest` (étapes 1 à 6). Sur gvv.net, entre les clubs `gvvnet` et `essai` : `multi-clubs-isolation.spec.js` (Playwright), ignoré hors d'un hébergement commun à deux clubs. Il établit qu'une adresse inconnue est refusée sans donnée ; que chaque club ne voit que les membres de sa base et que le compte MySQL d'un club n'a aucun droit sur l'autre base ; qu'un cookie de session copié d'un club à l'autre n'ouvre rien ; qu'un réglage modifié par un club ne change ni l'autre club ni les réglages communs ; qu'un club hébergé refuse les outils de développeur et l'onglet Système même si sa liste de développeurs l'inscrit ; qu'une sauvegarde est rangée chez le club qui la fait et que sa restauration ne modifie que ce club ; qu'une image publique d'un club n'est pas servie par l'autre, chemin détourné compris. Le test crée ses témoins et remet fichiers et bases dans leur état. Constat : en hébergement commun, l'onglet Système n'est accessible à personne dans un club, conformément à EF16 ; la liste des développeurs d'un club n'a plus d'effet. Le paiement HelloAsso en bac à sable sur chaque club (§5.5) n'est pas joué, par décision du 2026-12-10 : il demanderait un compte bac à sable par club ; l'isolation de ses identifiants et de sa clé reste établie par `MultiClubsConfigTest` et les tests du modèle de paiement.

#### Étape 9 — Hébergement commun sur gvv.net (1 j)

Club `gvvnet` (fichiers déjà dans `/var/lib/gvv/clubs/gvvnet`) et second club d'essai avec sa base et son utilisateur MySQL ; `paths.php` sans club ; suites PHPUnit et Playwright dans ce mode, le lanceur des suites PHPUnit refusant de démarrer sans club désigné (des tests interrompus laisseraient leurs données en base) ; retour en instance documenté et essayé.

**Résultat (2026-12-10).** gvv.net est en hébergement commun : `gvvnet` (http://gvv.net/, base `gvv2`) et `essai` (http://essai.gvv.net/, base `gvv_essai`, utilisateur MySQL sans droit sur `gvv2`), base d'essai chargée depuis `gvv_init.sql` puis migrée au niveau 188. Corrections trouvées en chemin : migration 130, qui échouait sur toute installation neuve (`DEFAULT ''` écrit par CodeIgniter 2 pour un `DECIMAL`, refusé en mode strict) ; tests PHPUnit et specs Playwright qui lisaient ou restauraient la configuration dans `application/config/` au lieu du fichier que GVV écrit (helpers `configWriteFile`, `configReadFiles`, `snapshotConfigFile` de `gvvPaths.js`). Un premier lancement des suites sans `GVV_TENANT` a interrompu des tests qui ont laissé leurs données dans `gvv2`, restaurée depuis la production : le lanceur refuse désormais de démarrer sans club. Clés propres à gvvnet (HelloAsso, agenda Google) copiées dans son répertoire de configuration. Suites PHPUnit complètes vertes dans les deux modes ; Playwright complet en hébergement commun : 959 réussis, les échecs restants venant de l'absence de développeur dans un club hébergé, d'où la décision du 2026-12-10 sur les corrections des données du club (étape 6) ; les deux tests de l'onglet Système sont ignorés en hébergement commun, l'ancienne adresse de la liste des paramètres y mène à la configuration. Retour en instance essayé selon `doc/devops/hebergement_multi_clubs.md` §6, puis retour en hébergement commun : specs concernées vertes dans les deux modes, la spec d'isolation ignorée en instance. Constat : en hébergement commun, les clés de configuration non déclarées (onglet Système) ne sont plus gérables par le club.

#### Étape 10 — Messagerie propre à chaque club (0,5 j)

- Identifiants d'envoi propres au club (compte SMTP, clé et expéditeur SMS) : en hébergement commun, jamais lus dans le fichier commun, pour toutes les lectures, y compris la configuration des bibliothèques de CodeIgniter (`email`), qui ne lisait jusqu'ici que le fichier commun (EF15, conception §5). Un club qui ne les a pas réglés n'envoie pas.
- Réglages SMS (clé, expéditeur, activation des alertes par SMS) déplacés de l'onglet Système, fermé aux clubs hébergés, vers l'onglet Messagerie, ouvert à l'administrateur du club.
- Partage d'un compte entre clubs d'accord : mêmes identifiants reportés dans chaque club.

**Résultat (2026-12-10).** `Contexte_club::REGLAGES_PROPRES_AU_CLUB` (`smtp_user`, `smtp_pass` d'`email` ; `brevo_sms_api_key`, `brevo_sms_sender` de `program`) : en hébergement commun, retirés du fichier commun par `MY_Config::load()`, par `MY_Loader::_ci_init_class()` pour la configuration des bibliothèques, et par `Parametres_store`. Défaut corrigé en chemin : la bibliothèque `email` ne lisait que le fichier commun, si bien qu'un compte d'envoi réglé par un club hébergé dans l'onglet Messagerie n'aurait jamais servi. Clé, expéditeur et activation des SMS dans l'onglet Messagerie, ouverts à l'administrateur du club (aussi en instance, comme les réglages SMTP). Comptes d'envoi de `gvvnet` recopiés dans son répertoire de configuration ; guide d'exploitation complété. Tests : `MultiClubsConfigTest` (club sans compte d'envoi, puis avec le sien ; instance inchangée), `multi-clubs-isolation.spec.js` (compte réglé chez l'un, absent chez l'autre, réglages SMS proposés) ; suites PHPUnit complètes vertes dans les deux modes.

#### Étape 11 — Non-régression, documentation, revue (1 j)

Suite complète en instance (arborescence temporaire) et en hébergement commun ; documentation d'exploitation (déclarer un club à la main, `GVV_TENANT` dans la crontab) ; `/code-review`.

**Résultat (2026-12-11).**
- PHPUnit : 2 561 tests, 0 échec, en hébergement commun comme en instance.
- Playwright, suite complète :
  - instance : 966 réussis, 44 ignorés, 0 échec ;
  - hébergement commun : 967 réussis, 36 ignorés, 6 échecs. Ces 6 tests (réservations, contrôles d'accès, droits sur les vols de découverte) passent quand on relance seuls leurs fichiers (32/32) : ce sont des instabilités sous charge parallèle, pas des régressions.
- Guide d'exploitation complet : déclarer un club, index des adresses, `GVV_TENANT` dans la crontab, retour en instance.
- Revue : `doc/reviews/multitenant_lot3_review.md`. Aucun défaut bloquant. 6 points relevés, dont un antérieur à la branche : quatre fonctions de développement d'`admin.php` passaient le mot de passe de la base en ligne de commande (fermées en hébergement commun, le défaut restait en instance).
- Décision du 2026-12-11 : points 1, 2, 4 et 5 corrigés ; points 3 et 6 non retenus.
  - Les fonctions de développement d'`admin.php` passent désormais le mot de passe par le fichier d'options temporaire de la sauvegarde.
  - La règle des réglages propres au club est une seule méthode du contexte, appelée par les trois lecteurs de configuration.
  - Après ces corrections : PHPUnit 2 562 tests, 0 échec, dans les deux modes ; specs Playwright touchées vertes.

### 5.5 Validation et tests

| Test | Ce qu'il établit |
|---|---|
| Résolution | adresse principale servie, adresse secondaire redirigée en 301 vers elle, adresse inconnue refusée sans donnée, club désactivé indisponible, en-tête `Host` jamais recopié dans une URL |
| Ligne de commande | `GVV_TENANT` choisit le club ; absent ou inconnu en hébergement commun : refus |
| Base | chaque club ne voit que sa base ; l'utilisateur MySQL d'un club n'a aucun droit sur la base de l'autre |
| Fichiers | un fichier d'un club n'est pas accessible depuis l'autre, ni par une route de GVV ni par une référence forgée |
| Sessions | une session d'un club n'ouvre rien sur l'autre, cookie copié compris |
| Configuration | une modification de configuration sur un club ne change rien sur l'autre ; un secret d'un club n'est pas lisible par l'autre |
| Paiement en ligne (non joué, décision du 2026-12-10) | un paiement HelloAsso (bac à sable) lancé sur chaque club utilise les identifiants de ce club, revient à son adresse, et son webhook ne met à jour que ce club ; la clé de chiffrement d'un club ne déchiffre pas les secrets de l'autre |
| Restauration | une sauvegarde restaurée sur un club, même provenant de l'autre, ne modifie que ce club |
| Fonctions système | absentes d'un club hébergé même si son `dev_users` les accorde ; présentes en instance |
| Secrets et connexion | le mot de passe d'une base n'apparaît ni dans une ligne de commande lancée par GVV ni dans un journal ; aucune page protégée n'est servie sans connexion |
| Instance | sans `paths.php` et avec `paths.php` à club unique : comportement identique à aujourd'hui |

### 5.6 Critères de succès

- gvv.net sert deux clubs à deux adresses, avec des données séparées, et ses suites de tests passent dans ce mode.
- Les tests d'isolation passent.
- Une instance indépendante fonctionne sans aucun changement de configuration.
- Le temps de réponse n'augmente pas de façon mesurable (ENF1).

### 5.7 Risques

| Risque | Mitigation |
|---|---|
| Régression des instances indépendantes (EF32) | le contexte d'instance reproduit les valeurs actuelles ; suite complète dans les deux modes |
| Accès direct à un fichier de configuration oublié, qui lirait ou écrirait la configuration commune | inventaire de l'étape 0 ; test garde-fou interdisant un chemin `APPPATH . 'config/…'` hors du point unique, comme celui du lot 1 pour les fichiers |
| `config.php` et `database.php` non suivis par git, à remplacer à la main | modèles documentés ; vérification au démarrage d'un contexte complet |
| Suites de tests qui supposent une seule base et un seul club | passage de gvv.net en fin de lot ; tests d'isolation dans une arborescence temporaire d'abord |
| Index des adresses absent ou incohérent | refus explicite au démarrage, jamais un repli sur un autre club |

---

## 6. Lot 4 — Console opérateur, registre des clubs, ajout et retrait des clubs

### 6.1 Périmètre

Le lot 4 permet à l'opérateur d'ajouter, de modifier, de désactiver et de retirer un club, depuis une console web ou en ligne de commande, sans écrire de fichier à la main ni avoir les droits d'administration du serveur (conception §7, §8, §12 ; PRD EF17 à EF20, EF31, ENF4 partie console). En lot 3, les clubs sont déclarés à la main ; ici, le registre écrit ces déclarations. La base de chaque club et son utilisateur sont créés par l'opérateur avec les outils de son serveur (panneau Hestia, ou MySQL / MariaDB), puis vérifiés par GVV.

#### Dans le périmètre

- Contexte plateforme : adresse dédiée de la console, fichier `plateforme/plateforme.php`, chargements automatiques réduits (ni base de club, ni session de club, ni DX_Auth).
- Accès à la console (EF18) : mot de passe de l'opérateur défini par une commande sur le serveur, session propre, blocage temporaire après des échecs répétés, jeton contre les requêtes forgées, confirmation des actions irréversibles, journal des connexions et des actions.
- Registre des clubs : liste, lecture, écriture des déclarations `club_plateforme.php`, régénération de l'index des adresses, désactivation et réactivation, changement d'adresses.
- Base fournie par l'opérateur : vérification avant tout usage (connexion, aucune autre base visible, base vide).
- Ajout d'un club (EF19) : base fournie vérifiée, chargée depuis `install/gvv_init.sql`, répertoires, configuration et clés propres au club, premier administrateur saisi par l'opérateur.
- Retrait d'un club (EF20, EF31) : désactivation, sauvegarde complète, remise au club de ce qui existe sur le serveur, suppression des fichiers sur confirmation ; base et utilisateur à supprimer indiqués à l'opérateur.
- Mêmes opérations en ligne de commande (EF17), regroupées sous `bin/gvvctl` avec son aide en ligne.
- Intervention de l'opérateur dans un club (CU10, EF47) : compte administrateur obtenu en ligne de commande.
- Déploiement : adresse de la console sur gvv.net, restriction par le serveur web, documentation Hestia et serveur sans panneau (§12).
- Tests : accès à la console impossible avec une session ou un compte de club (ENF4) ; ajout et retrait d'un club de bout en bout ; tests de restauration des fichiers sur un club créé pour le test (revue du lot 1, R10 et R11).

#### Hors périmètre

- Carte des migrations, orchestrateur et mise à jour des bases depuis la console (EF21 à EF26) : lot 5.
- Clé de sauvegarde, chiffrement des sauvegardes, envoi hors site par club (EF35 à EF37) : lot 5. Au lot 4, la remise d'un club retiré ne comprend donc ni ses sauvegardes hors site ni de clé de sauvegarde ; le lot 5 les y ajoutera.
- Création et suppression des bases et de leurs utilisateurs : faites par l'opérateur avec les outils de son serveur (conception §8, PRD §9).
- Auto-inscription, comptes d'opérateur nommés, second facteur (conception §13).

### 6.2 Décisions à prendre (étape 0)

| Sujet | Options | Proposition |
|---|---|---|
| Retrait avant les sauvegardes par club | (a) retrait au lot 4, avec ce qui existe : dernière sauvegarde locale de la base et des fichiers, configuration et clés de données, niveaux de version ; sauvegardes hors site et clé de sauvegarde ajoutées au lot 5 ; (b) retrait reporté au lot 5 | **décidé (2026-12-11)** : (a) ; l'ajout seul laisserait des clubs d'essai impossibles à retirer proprement, et les tests de bout en bout en ont besoin |
| Création des bases des clubs | (a) provisionneurs MySQL (compte de provisionnement) et manuel ; (b) hors de GVV : l'opérateur crée la base et son utilisateur avec les outils de son serveur et indique leurs accès, vérifiés par GVV | **décidé (2026-12-12)** : (b), qui remplace (a), retenue le 2026-12-11 ; la production est sous Hestia, qui gère déjà bases, quotas et sauvegardes ; MySQL ne sait pas limiter la création d'utilisateurs à un préfixe, et un compte de provisionnement serait un secret puissant lisible par tous les clubs en cas d'exécution de code (conception §1) ; à automatiser pour l'auto-inscription (conception §13) |
| Configuration d'un nouveau club | (a) copie de tous les modèles `*.example.php`, comme l'écrit la conception §8 ; (b) seulement ce qui est propre au club : identité (`club.php` : sigle, nom), clés de données (`helloasso_crypto.php`, `agenda_google.php`), le reste hérité des fichiers communs | **décidé (2026-12-11)** : (b) ; depuis le lot 3, le répertoire du club ne contient que ce qui remplace ou complète la configuration commune ; des copies complètes figeraient chaque club sur les valeurs du jour. conception §8 ajustée |
| Niveau de la base d'un nouveau club | (a) migrations appliquées après le chargement de `gvv_init.sql`, comme l'écrit la conception §8 ; (b) création refusée si `gvv_init.sql` n'est pas au niveau du code | **décidé (2026-12-11)** : (b) ; depuis la PR #127, `gvv_init.sql` est tenu au niveau du code par un test ; l'orchestrateur n'arrive qu'au lot 5. conception §8 ajustée |
| Console : socle | (a) contrôleurs CodeIgniter dans le contexte plateforme, chargements automatiques selon le contexte ; (b) PHP sans CodeIgniter, comme `install/` | **décidé (2026-12-11)** : (a) ; un seul chemin de code (conception §1, principe 1), réutilisation des vues Bootstrap et des fichiers de langue |
| Session de la console | (a) sessions PHP natives rangées dans `plateforme/sessions/` ; (b) bibliothèque de session de CodeIgniter | **décidé (2026-12-11)** : (a) ; la session de CodeIgniter vit en base de club ou dans un cookie signé par la clé du club ; aucune des deux n'existe dans le contexte plateforme |
| Désignation de la plateforme en ligne de commande | (a) commande `php index.php plateforme …`, reconnue par le résolveur quand `GVV_TENANT` est absent ; (b) valeur réservée `GVV_TENANT=plateforme` | **décidé (2026-12-11)** : (a) ; c'est la forme de la conception §7 ; l'identifiant de club `plateforme` est alors interdit pour éviter toute confusion |
| Adresse de la console sur gvv.net | `console.gvv.net` (alias Apache, `/etc/hosts`), ou autre | **décidé (2026-12-11)** : `console.gvv.net`, alias du site des clubs préparé par l'administrateur du poste, comme `essai.gvv.net` au lot 3 ; pas de site web distinct |

### 6.3 État des lieux

| Élément | Situation après le lot 3 |
|---|---|
| Contexte | types `instance` et `club` ; le type plateforme est annoncé, non implémenté |
| Résolveur | toute adresse absente de l'index est refusée ; en ligne de commande en hébergement commun, `GVV_TENANT` est obligatoire |
| Déclarations des clubs | écrites à la main d'après `club_plateforme.example.php` ; `Plateforme_clubs` les lit et les valide, construit et écrit l'index ; `bin/gvv_index_adresses.php` le régénère |
| `plateforme/` | ne contient que `adresses.php` ; ni `plateforme.php`, ni sessions, ni compteurs, ni journal |
| Chargements automatiques | fixes (`autoload.php`) : base, session, `DX_Auth`, modèle des membres, configuration `club`, `program`, `dx_auth`… ; tous supposent un club |
| Création d'une base de club | à la main par root (lot 3 : script SQL du club `essai`) |
| Schéma initial | `install/gvv_init.sql` au niveau du code, garanti par un test (PR #127) ; chargé par l'assistant d'installation, qui crée aussi le premier administrateur |
| Sauvegardes d'un club | `Database::backup_to_server()` et sauvegarde des fichiers dans le contexte du club, rangées dans `clubs/<club>/backups/` ; envoi hors site par instance (lot 5 pour l'hébergement commun) |
| Tests | isolation entre deux clubs déclarés à la main (`multi-clubs-isolation.spec.js`) ; aucune création de club automatisée |

### 6.4 Étapes

#### Étape 0 — Cadrage (0,5 j)

Décisions du §6.2, ajustement de la conception §8 en conséquence ; préparation sur gvv.net de `console.gvv.net`.

**Résultat (2026-12-11).** Décisions du §6.2 validées. Conception §8 et diagramme de l'ajout d'un club ajustés : configuration propre au club seulement, base chargée depuis `gvv_init.sql` au niveau du code, sans migration. `console.gvv.net` : alias du site des clubs (`ServerAlias`, `/etc/hosts`), reconnu par le résolveur ; pas de site web distinct, la restriction par le serveur web reste facultative (décision du 2026-12-11, après examen d'une console servie dans un club désigné, écartée : son accès aurait dépendu de la base de ce club, qu'une restauration remplace, contrairement à EF18 ; conception §7 et §12 ajustées). Alias en place : `console.gvv.net` répond, avec le refus des adresses inconnues tant que le résolveur ne la connaît pas ; gvv.net et essai.gvv.net inchangés. Le compte MySQL de provisionnement est reporté à l'étape 4 (puis abandonné : voir §6.2, création des bases).

#### Étape 1 — Contexte plateforme (1 j)

- Type plateforme dans le contexte ; `plateforme/plateforme.php` lu et validé (adresse de la console, empreinte du mot de passe), avec un modèle documenté.
- Résolveur : l'adresse de la console donne le contexte plateforme ; en ligne de commande, `php index.php plateforme …` aussi ; identifiant de club `plateforme` interdit.
- Chargements automatiques selon le type de contexte : dans le contexte plateforme, ni base, ni session, ni `DX_Auth`, ni modèle des membres, ni configuration de club ; contrôleurs de club inaccessibles.

**Résultat (2026-12-11).**
- Contexte plateforme dans `Contexte_club`. Le résolveur l'ouvre dans deux cas :
  - à l'adresse de la console : `plateforme.php` n'est lu que pour une adresse absente de l'index, donc jamais pour un club ;
  - par `php index.php plateforme …` sans `GVV_TENANT` ; la commande est refusée avec `GVV_TENANT`, en instance, et tant que `plateforme.php` manque.
- `plateforme.php` est lu et validé par `Plateforme_clubs` : adresse de la console, empreinte du mot de passe. Modèle : `plateforme.example.php`.
- Aucun club ne peut s'appeler `plateforme` ni prendre l'adresse de la console : l'index des adresses n'est alors pas construit.
- Chargements réduits dans le contexte plateforme (`MY_Loader::initialize`) : les helpers des pages, sans base (refusée), session, `DX_Auth`, configuration ni modèle de club.
- `MY_Router` n'accepte que le contrôleur `plateforme` dans le contexte plateforme, et le refuse ailleurs (404).
- Journaux et fichiers temporaires dans `plateforme/` ; tout autre type de fichiers y est refusé.
- Page d'accueil provisoire de la console, sans donnée, dans les trois langues.
- Sur gvv.net : `plateforme.php` installé, console à http://console.gvv.net/.
- Tests :
  - 7 tests PHPUnit (`ContextePlateformeTest`) ;
  - spec `multi-clubs-console` : console à son adresse, pages de club introuvables sur la console, console introuvable à l'adresse d'un club.
- Suites PHPUnit complètes vertes dans les deux modes : 2 579 tests, 0 échec. En instance, la console n'existe pas : son adresse sert le club de l'instance, et la commande est refusée. Playwright en hébergement commun : connexion, isolation, console et tableaux de bord, 26 réussis.

#### Étape 2 — Accès à la console (1,5 j)

- `php index.php plateforme mot_de_passe` : définit ou remplace l'empreinte, sans écho.
- Connexion, déconnexion ; session PHP native dans `plateforme/sessions/`, cookie au nom distinct, sans `Domain`, `Secure`, `HttpOnly`, `SameSite=Strict`, identifiant régénéré, expiration après inactivité et durée maximale.
- Échecs comptés par adresse dans `plateforme/securite/`, blocage temporaire à délai croissant, annoncé à l'écran.
- Jeton de formulaire lié à la session pour toute action, POST obligatoire ; journal des connexions, échecs et actions dans `plateforme/logs/`.

**Résultat (2026-12-11).**
- Bibliothèque `Console_acces`, qui range tout dans `plateforme/` : mot de passe, compteurs d'échecs, session, jeton, journal.
- `php index.php plateforme mot_de_passe` :
  - saisie double sans écho au terminal, ou lecture sur l'entrée standard, jamais sur la ligne de commande ;
  - 12 caractères au moins ; empreinte écrite par `Plateforme_clubs::modifier_plateforme`, qui valide le fichier avant de le remplacer ;
  - inscrite au journal.
- Connexion par mot de passe seul, sans récupération par email ; message explicite quand aucun mot de passe n'est défini.
- Session PHP native dans `plateforme/sessions/` :
  - cookie `gvv_console`, sans `Domain`, `HttpOnly`, `SameSite=Strict`, `Secure` en HTTPS ;
  - identifiant et jeton régénérés à la connexion ;
  - expiration après 30 minutes d'inactivité et 8 heures au plus.
- Blocage par adresse IP, compté dans `plateforme/securite/` : à partir de 5 échecs, une minute, doublée à chaque nouvel échec jusqu'à une heure ; échecs oubliés après une connexion réussie ou un jour sans échec ; délai annoncé à l'écran.
- Actions en POST avec le jeton de la session, en plus du jeton CSRF commun à GVV ; sinon refus en 403, avec un message.
- En-têtes `no-store` et interdiction de l'affichage dans un cadre.
- Journal `plateforme/logs/console.log`, une entrée JSON par connexion, échec, blocage, refus ou action.
- Tests :
  - 6 tests PHPUnit (`ConsoleAccesTest`) ;
  - spec `multi-clubs-console`, 7 tests : connexion et déconnexion, session et compte de club sans effet sur la console, action hors formulaire refusée, blocage visible. La spec définit son propre mot de passe tiré au hasard, puis rétablit les réglages et les compteurs.
- Suites PHPUnit complètes vertes : 2 585 tests.
- Constat : un fichier de la plateforme réécrit en ligne de commande n'est vu par le serveur web qu'après la revalidation de son cache PHP (2 secondes sur gvv.net). Sur un serveur où `opcache.validate_timestamps` est désactivé, il faudrait recharger PHP-FPM. Cela vaut aussi pour l'index des adresses du lot 3, et sera à documenter à l'étape 8.

#### Étape 3 — Registre des clubs (1 j)

- Bibliothèque du registre : liste et lecture des clubs, écriture atomique d'une déclaration sous verrou, régénération de l'index dans la même opération, refus d'une adresse déjà prise ou d'un identifiant invalide ou réservé.
- Changement d'adresses, désactivation, réactivation.
- Commandes : `php index.php plateforme clubs` (liste), `… club <id> desactiver|activer|adresses …`.

**Résultat (2026-12-11).**
- Bibliothèque `Registre_clubs` : liste des clubs (une déclaration illisible y figure avec son erreur), lecture, écriture d'une déclaration, désactivation, réactivation, changement d'adresses, régénération de l'index.
- Chaque écriture se fait sous le verrou du registre (`plateforme/registre.lock`) :
  - l'index est calculé avec la nouvelle déclaration avant toute écriture (`Plateforme_clubs::construire_index` accepte une déclaration pas encore écrite) ;
  - la déclaration puis l'index sont remplacés de façon atomique, en 0640 ;
  - si l'index ne peut pas être écrit, la déclaration reprend son état précédent.
- Refus sans rien écrire : identifiant invalide ou réservé, club non déclaré, déclaration invalide, adresse déjà prise par un autre club ou par la console, autre déclaration illisible.
- Un club désactivé garde ses adresses dans l'index : elles répondent 503. Une adresse principale donnée comme simple nom d'hôte garde le protocole actuel.
- Commandes, journalisées dans `plateforme/logs/console.log` :
  - `php index.php plateforme clubs` ;
  - `… club <id>` : détail, sans secret ;
  - `… club <id> desactiver|activer|adresses <principale> [<secondaire> …]`.
  Les adresses sont lues telles que saisies, sans passer par le découpage en segments du routeur.
- `bin/gvv_index_adresses.php` écrit l'index sous le même verrou. Guide d'exploitation §3 et §4 mis à jour.
- Tests :
  - 8 tests PHPUnit (`RegistreClubsTest`), sur une racine temporaire ;
  - spec `multi-clubs-registre`, 2 tests sur le second club de gvv.net : désactivé, il répond 503 et le premier reste servi, puis il revient après réactivation ; l'adresse du premier club lui est refusée. Les déclarations et l'index sont rétablis à l'identique.
- Suites PHPUnit complètes vertes : 2 593 tests, en hébergement commun. Playwright : console, registre, isolation et connexion, 22 réussis.

#### Étape 4 — Base fournie par l'opérateur (0,5 j)

- Vérification d'une base indiquée pour un nouveau club, quelle que soit la façon dont elle a été créée (panneau Hestia, MySQL ou MariaDB à la main) : accès complet, connexion possible, son utilisateur ne voit aucune autre base, base vide.
- Refus explicite, avec la raison, sans révéler le mot de passe.

**Résultat (2026-12-12).**
- Décision du §6.2 revue : GVV ne crée ni ne supprime les bases. Le provisionneur MySQL (compte de provisionnement, procédures stockées limitées au préfixe des clubs) a été écrit puis retiré avant tout commit ; la clé `provisionneur` de `plateforme.php` est supprimée.
- Bibliothèque `Base_club`, chargeable avant CodeIgniter : `verifier_nouvelle()` se connecte sans choisir la base, puis applique les règles d'acceptation (`erreurs_acces()`, `erreurs_base()`) à ce que l'utilisateur voit. Elle sera appelée par l'ajout d'un club (étape 5).
- PRD (EF19, EF20, hors périmètre, décisions), conception §2, §3, §7, §8, §12, §13 et les diagrammes des composants et de l'ajout d'un club mis à jour.
- Tests :
  - 5 tests PHPUnit (`BaseClubTest`) : base vide et réservée acceptée ; refus d'une base partagée, non vide, inaccessible, ou d'un accès incomplet ;
  - 2 tests MySQL (`BaseClubMysqlTest`), en lecture seule : la base d'un club en service est refusée parce qu'elle n'est pas vide ; un mot de passe faux est refusé sans apparaître dans le message.
- Suites PHPUnit complètes vertes en hébergement commun : 2 602 tests.

#### Étape 5 — Ajout d'un club (1,5 j)

- Séquence : identifiant et adresses contrôlés, accès à la base saisis par l'opérateur et vérifiés (`Base_club`), `gvv_init.sql` chargé (refus s'il n'est pas au niveau du code), comptes de test retirés, répertoires du club, configuration propre et clés générées (clé de session, clés de données), premier administrateur, déclaration active, index.
- Création du premier administrateur commune avec l'assistant d'installation, sortie dans une bibliothèque partagée.
- Échec à une étape : tout ce qui a été créé est défait (tables chargées, la base fournie redevenant vide ; répertoire du club), et rien n'est déclaré ; l'opérateur peut recommencer avec la même base.
- Console et `php index.php plateforme club <id> ajouter …`.

**Résultat (2026-12-12).**
- Bibliothèque `Ajout_club`, chargeable avant CodeIgniter : `erreurs()` contrôle toute la saisie sans rien écrire ni se connecter (identifiant et répertoire libres, adresses libres et distinctes de celle de la console, sigle et nom, accès à la base, premier administrateur, schéma initial au niveau du code) ; `ajouter()` vérifie la base (`Base_club`), puis crée le répertoire du club et sa configuration propre (`club.php`, `helloasso_crypto.php`, `agenda_google.php`), charge le schéma, contrôle le niveau de la base chargée, retire tous les comptes du schéma initial, crée le premier administrateur et déclare le club en dernier (`Registre_clubs::ecrire()`, index compris). Un échec défait le répertoire et vide la base.
- Niveau de migration et sel des mots de passe passés par le contrôleur, depuis la configuration commune lue par CodeIgniter : aucune bibliothèque ne désigne un fichier de configuration par son chemin.
- Bibliothèques partagées avec l'assistant d'installation : `Schema_initial` (niveau d'un fichier, chargement, vidage d'une base) et `Premier_administrateur` (contrôle de la saisie, empreinte compatible DX_Auth, retrait des comptes, création avec le rôle administrateur du club dans chaque section). L'assistant reçoit au passage ce rôle par section pour son administrateur ; sur une base vide, il retire désormais tous les comptes du schéma initial (testca, testbureau et testtresorier restaient, avec un mot de passe connu), et n'avertit plus des comptes de test qu'avec la base de test ou une base conservée. `Secret_box::contenu_fichier_cle()` fournit le fichier de clé de l'agenda.
- Ligne de commande : `php index.php plateforme club <id> ajouter` demande les valeurs une à une (mots de passe sans écho, mot de passe de l'administrateur confirmé), ou les lit ligne par ligne hors d'un terminal ; refus et ajouts inscrits au journal de la console. Libellés en français, anglais et néerlandais. L'écran de la console vient à l'étape 7.
- Guide d'exploitation (`hebergement_multi_clubs.md` §2) réécrit autour de la commande ; diagramme de l'ajout d'un club : déclaration écrite en dernier, sans statut intermédiaire.
- Base de test de l'ajout : `application/config/club_test.php` (modèle `club_test.example.php`, non suivi par git) décrit une base vide et une adresse de test servie par le site des clubs, préparées une fois à la main.
- Tests :
  - 5 tests PHPUnit (`AjoutClubTest`) : saisie complète acceptée ; adresse d'un autre club refusée sans rien écrire ; club déjà déclaré ou répertoire orphelin refusés ; erreurs de saisie signalées ensemble ; schéma initial en retard refusé ;
  - 2 tests PHPUnit (`PremierAdministrateurTest`) : contrôle de la saisie ; empreinte salée, vérifiable, sans le mot de passe en clair ;
  - 3 tests MySQL (`AjoutClubMysqlTest`) : la base d'un club en service est refusée ; avec la base de test, un club ajouté n'a que son administrateur, au bon niveau, avec son identité et ses clés, et un ajout interrompu ne laisse ni déclaration, ni répertoire, ni table ;
  - 1 test Playwright (`multi-clubs-ajout.spec.js`) : le premier administrateur d'un club ajouté se connecte à son adresse et voit le nom du club, un compte de test du schéma initial non ; le club est retiré à la fin ;
  - `installation-neuve.spec.js` vert avec l'assistant réécrit, et complété : après l'installation, le compte choisi est le seul de la base.
- Suites PHPUnit complètes vertes en hébergement commun : 2 612 tests. Les tests qui demandent la base de test sont ignorés tant qu'elle n'est pas préparée.

#### Étape 6 — Retrait d'un club (1 j)

- Désactivation, sauvegarde complète de la base et des fichiers dans le contexte du club.
- Archive de remise : sauvegardes du club, sa configuration et ses clés de données, version de GVV et niveau de sa base, procédure de déchiffrement des secrets en base avec `openssl`.
- Suppression des fichiers du club, seulement après confirmation explicite (saisie de l'identifiant du club) et une fois l'archive remise ; la base et son utilisateur, à supprimer par l'opérateur avec les outils de son serveur, lui sont indiqués.
- Console et ligne de commande.

#### Étape 7 — Écrans de la console (1 j)

- Liste des clubs : statut, adresses, niveau de la base ; formulaires d'ajout, de modification, de désactivation et de retrait ; journal consultable.
- Bootstrap 5, libellés dans les trois langues, résultat de chaque action annoncé.

**Avancement (2026-12-13).** Branche `feature/console-actions-gvvctl`.
- Décision : la console offre toutes les opérations de `gvvctl`, sauf le mot de passe de l'opérateur (EF18) et l'accès administrateur à un club (EF47), qui restent des commandes du serveur ; la fiche du club rappelle la commande.
- Accueil : tous les clubs déclarés (identifiant, statut, adresses, lien vers la fiche) et le nombre de clubs actifs ; une déclaration invalide y figure avec sa cause.
- Fiche d'un club : déclaration sans secret, désactivation ou réactivation, changement des adresses ; un refus est annoncé et garde la saisie.
- Ajout d'un club : formulaire en trois parties (club, base, premier administrateur) ; toutes les erreurs de saisie (`Ajout_club::erreurs()`) annoncées ensemble, valeurs gardées sauf les mots de passe.
- Informations (comme `gvvctl info`), avec la régénération de l'index ; bibliothèque `Etat_plateforme`, partagée avec `bin/gvv_info_plateforme.php` dont la sortie est inchangée.
- Journal : les 200 dernières entrées, à l'heure locale ; les entrées sont désormais datées à l'heure locale (fuseau fixé par le contrôleur de la plateforme, comme `Gvv_Controller`), les plus anciennes, en UTC, sont converties à l'affichage.
- Version du code dans les informations lue dans git (commit, branche, date), comme `gvvctl info`, sinon dans `application/config/version.php`.
- Chaque action passe par `exiger_action()` (POST, jeton) et est inscrite au journal avec l'adresse IP. Libellés en français, anglais et néerlandais. Guide d'exploitation : section « La console web ».
- Tests :
  - 5 tests PHPUnit (`EtatPlateformeTest`) ;
  - spec `multi-clubs-console-clubs`, 5 tests : désactivation et réactivation, changement d'adresses et refus de l'adresse d'un autre club, ajout mal saisi refusé sans rien créer, informations et index, journal ;
  - spec `multi-clubs-ajout` : ajout réussi depuis la console, ignoré tant que la base de test de l'ajout n'est pas préparée ;
  - specs `multi-clubs-*` regroupées dans un projet Playwright à un seul worker : elles changent les déclarations, l'index et le mot de passe de la console, communs à la plateforme. Mot de passe provisoire et rétablissement des fichiers dans `helpers/platformConsole.js` ; une déclaration réécrite par le serveur web est rétablie par renommage.
- Reste : retrait d'un club (étape 6), puis son écran.

#### Étape 8 — Non-régression, documentation, revue (1,5 j)

- **Deux modes** : suite complète en mode historique, puis avec un `paths.php` pointant vers une racine temporaire (§3.7.6). Les tests qui écrivaient leurs fixtures à un chemin historique écrit en dur obtiennent désormais leurs chemins du stockage centralisé ; le journal du jour créé par la suite de tests reste inscriptible par le serveur web.
- **Playwright** : `uploads-serving-smoke.spec.js` (§3.7.7) ; `migration-test.spec.js` (descente de dix versions, remontée, restauration) passe.
- **Défauts trouvés et corrigés** : descente de migration à travers 188 et 187 (classe déclarée deux fois : mécanisme commun dans `libraries/Migration_references_fichiers.php`) ; protection `.htaccess` du répertoire de travail des restaurations supprimée par son vidage.
- **Documentation** (§3.8).
- **`/code-review`** : [revue du lot 1](../reviews/multitenant_lot1_review.md). Corrigés : fond des bons VD ignoré après la migration 188 (`configuration_model::get_file()` résout la référence) ; `Forms_file_storage` sous `Gvv_storage` ; téléchargement des documents archivés et des éléments à accepter, images et modèle PDF des formulaires envoyés par `File_response` ; garde-fou étendu à `readfile`, `fpassthru`, `force_download` ; liens non suivis par le vidage de `uploads/` ; nom de fichier UTF-8 (RFC 6266). Droits des répertoires créés (R4) : `02770` conservé, règle de groupe reportée au lot 2. Copie de sécurité des fichiers supprimée après une restauration réussie (R5). Revue de la PR #121 : restauration des fichiers annulée si la copie de sécurité échoue (R11), attributs de `uploads/` préservés à l'extraction (R10), helper `attachment()` limité aux fichiers déposés, URL échappées, SVG présenté par une icône (R8). Détails corrigés (R9). R7 (répertoire de travail partagé avec l'import OpenFlyers) non corrigé : la fonctionnalité, inutilisée, sera dépréciée.
- **Tests qui lisent le code source** : remplacés par des tests HTTP (règle de `doc/todo.md`, Dette technique) pour le contrôle de propriété des justificatifs (`ComptaAttachmentsAuthorizationTest` → `ModuleFileRoutesTest`) et pour les droits sur les fichiers des documents archivés (`ArchivedDocumentsThumbnailAccessTest`) ; l'ancienne assertion de `ArchivedDocumentsEmailTest` est retirée.

**Total estimé : ~13 j** (hors aléas). Les étapes 0, 3 et 4 sont livrables et déployables séparément.

### 3.7 Stratégie de validation et de test

Principes (CLAUDE.md) : chaque nouveau test porte une description Gherkin en français ; tout test touchant la base ou le disque crée ses propres fixtures et nettoie en teardown, y compris sur échec ; aucun fichier ni `.htaccess` laissé derrière.

#### 3.7.1 Mesures immédiates (Étape 0)

- `CryptoHelperTest` complété (la phrase secrète passe sur le descripteur 3, `-pass fd:3`, en PHP comme dans les scripts) :
  - chiffrer puis déchiffrer redonne le contenu d'origine ;
  - un fichier chiffré par l'ancienne méthode se déchiffre avec la nouvelle ;
  - la commande construite ne contient pas la phrase secrète.
- Production : vérification manuelle du 403 sur `/backups/…`, consignée dans l'advisory. ✅ Faite le 2026-12-01.

#### 3.7.2 Stockage (Étape 2)

- `GvvStorageTest` :
  - mode historique : chaque type résout exactement vers son chemin actuel ;
  - avec pointeur : chemins sous `<racine>/clubs/<club>/<type>/` ;
  - refus : identifiant de club invalide, type inconnu, `..`, chemin absolu, lien symbolique sortant de la racine du type.

#### 3.7.3 Références en base (Étape 3)

- Résolution : chaque forme historique observée et la forme canonique désignent le même fichier.
- Migration (`ReferencesFichiersMigrationTest`) : montée puis descente sur des lignes de test créées par le test ; les valeurs reprennent exactement leur état d'origine. Les lignes préexistantes et la table de sauvegarde de la migration sont photographiées et restaurées à l'identique, que la base soit déjà migrée ou non. Une sauvegarde antérieure restaurée sans effacer la base, puis remise à jour, repasse la migration sans erreur ; la remise en état du test tient aussi quand la migration échoue.
- Restauration d'une sauvegarde antérieure à la migration : les fichiers restent accessibles.

#### 3.7.4 Documents archivés (Étape 4)

- `ArchivedDocumentsThumbnailAccessTest` (HTTP, suite mysql) :
  - propriétaire → vignette 200, `image/jpeg`, générée à la demande ; 304 sur `If-None-Match` ;
  - autre pilote non admin → refus ;
  - document privé : refus hors bureau, vignette pour le bureau ;
  - `preview()` d'une pièce ni image ni PDF → `attachment`, `application/octet-stream`, `nosniff` ; un PDF reste `inline` ;
  - dépôt d'un `.html` refusé avec un message d'erreur ;
  - vignette d'un justificatif : bureau oui, simple membre non ;
  - génération d'une vignette par chemin de fichier → 404.

#### 3.7.5 Rendu générique, compta, procédures, cartes, images publiques (Étapes 5 et 6)

- `MetadataFileRoutesTest` (HTTP, suite mysql) : photo d'un membre visible connecté, refusée sans connexion, 404 sans photo ; signature visible du membre et de l'administrateur seulement ; justificatif réservé au bureau ; fiche d'un membre et liste des justificatifs sans lien direct vers `uploads/`.
- `ModuleFileRoutesTest` (HTTP, suite mysql) : justificatif d'une écriture vu par le titulaire du compte (et sa vignette) et le bureau, refusé à un autre membre ; fichier d'une procédure publiée vu d'un membre, d'une procédure en préparation réservé au CA, téléchargement proposé en pièce jointe, nom de fichier sortant du répertoire refusé ; gestion des fichiers d'une procédure réservée au CA, suppression hors du répertoire sans effet ; fond de carte réservé au CA ; image publique servie sans authentification, fichier qui n'est pas une image et chemin sortant du type `public` refusés.

#### 3.7.6 Non-régression transverse

- `UploadsNoDirectUrlTest` (garde-fou) : échoue si `application/` contient encore, hors tests, migrations, bibliothèques tierces et `Gvv_storage`, un en-tête `Content-Disposition`, un `readfile`, `fpassthru` ou `force_download` ailleurs que dans `File_response` (exceptions nommées par fonction : documents générés à la volée, exports, `tfpdf::Output`), `'./uploads/'`, `FCPATH` suivi de `uploads` sur la même ligne, `getcwd()` suivi d'un répertoire de travail, `/tmp/` écrit en dur, `sys_get_temp_dir()`, `APPPATH.'storage` ou `'logs'`, `application/logs` dans un chemin, une URL `base_url()` vers `uploads/`, ou un envoi d'un fichier du type `tmp`. Une configuration non versionnée est remplacée par son modèle `*.example.php`.
- `RestoreWorkdirTest` : archive ordinaire acceptée ; archive avec `..`, lien ou illisible refusée ; répertoire de travail vidé au début et à la fin.
- `ReferencesFichiersConfigurationMigrationTest` (suite mysql) : migration 188 montée puis descendue, paramètre ordinaire non touché, état de la base rétabli.
- `ModuleFileRoutesTest` : images des cartes de préparation réservées aux membres connectés ; logo du club refusé à un simple membre, paramètre non image jamais servi.
- Suite complète en mode historique, puis avec une racine temporaire. Tests existants à surveiller : liste de la conception détaillée §1.7 (dont `FormsFileStorageTest`, `AttachmentStorageFeatureTest`, `ArchivedDocumentsVisibilityTest`, `ProceduresIntegrationTest`, `CartesMemberModelTest`, `LogHelperTest`, `DatabaseRestoreTest`, `CryptoHelperTest`).
- Couverture ≥ baseline.

#### 3.7.7 Smoke test Playwright

Scénario `uploads-serving-smoke.spec.js`, plus les smoke tests existants listés dans la conception détaillée §1.7 :

1. pilote → `archived_documents/my_documents` : la vignette d'un PDF s'affiche (route `thumbnail/<id>` = 200) ;
2. admin → documents d'un pilote (`archived_documents/pilot_documents/<login>`) : idem ;
3. fiche d'un membre : sa photo s'affiche ;
4. page publique des vols de découverte : le carrousel s'affiche ;
5. accès direct `GET /uploads/documents/<chemin>` → 403 (règles intérimaires toujours actives).

En cas d'échec : activer le mode développement dans `index.php`, reproduire, corriger, garder le test.

### 3.8 Documentation

- **`doc/security/exposition_directe_uploads.md`** : `/backups/` fermé en production ; régression des vignettes et XSS `.html` résolues ; phrase secrète retirée de la ligne de commande ; renvoi vers ce plan et vers la note de conception multi-clubs pour le déplacement physique.
- **`doc/design_notes/multitenant_detailed_design.md`** : mise à jour seulement si l'implémentation s'écarte de §1.4.
- **`doc/features/Backup.md`** : la phrase secrète n'apparaît plus dans la liste des processus.
- **Documentation utilisateur** : aucun changement visible attendu (mêmes écrans, mêmes vignettes, mêmes téléchargements). À confirmer au smoke test ; si un écran change, mettre à jour le guide concerné.
- **Pas de nouveau document de suivi** : l'avancement est tenu dans ce fichier (§8).

### 3.9 Critères de succès

- **CS1** — Sans `paths.php`, comportement disque identique à l'avant-lot (suite verte, couverture ≥ baseline).
- **CS2** — Avec un `paths.php` pointant vers une racine temporaire, la suite est également verte.
- **CS3** — Le garde-fou §3.7.6 passe : plus aucun chemin écrit en dur ni URL directe vers un fichier de club.
- **CS4** — Les références en base sont en forme canonique ; une sauvegarde antérieure restaurée reste fonctionnelle.
- **CS5** — Les vignettes des documents archivés s'affichent de nouveau (Playwright).
- **CS6** — Dépôt `.html` refusé ; `preview()` ne rend jamais `inline` un contenu ni image ni PDF (PHPUnit).
- **CS7** — `/backups/` répond 403 en production. ✅ Atteint le 2026-12-01.
- **CS8** — La phrase secrète n'apparaît dans aucune ligne de commande ; les sauvegardes chiffrées existantes se déchiffrent.
- **CS9** — `/code-review` du diff sans finding bloquant.

### 3.10 Risques

| Risque | Impact | Mitigation |
|---|---|---|
| URL directe oubliée (vue rarement rendue) | image cassée en production | garde-fou §3.7.6 ; smoke Playwright sur plusieurs écrans ; recette sur `gvv.net` |
| Lecteur d'une colonne non adapté avant la migration des références | fichier introuvable | Étape 3 : adapter tous les lecteurs avant la migration ; recherche des colonnes dans tout le code ; la descente de la migration rétablit l'état |
| Restauration d'une sauvegarde ancienne après la migration | références historiques réintroduites | `resoudre()` accepte les formes historiques de façon permanente ; test §3.7.3 |
| `MetaData.php` central → régression large | affichage KO sur plusieurs modules | Étape 5 isolée, tests de rendu sur plusieurs tables |
| Contrôle d'accès d'une nouvelle route trop laxiste ou trop strict | fuite ou blocage | réutiliser les règles d'autorisation du module ; test d'accès négatif systématique |
| Passage des fichiers statiques par PHP | charge accrue sur les listes avec vignettes | `ETag`/`304`, `Cache-Control: private` ; mesurer sur la liste admin |
| Journal non écrit si `log_path` mal résolu | perte de diagnostic | test du mode historique sur `log_path` ; vérification à la recette |
| Autre agent travaillant sur `gvv.net` | conflits | coordination avant recette |

### 3.11 Ressources

- 1 développeur familier de GVV (CodeIgniter 2, sous-système pièces jointes, MetaData).
- Accès `gvv.net` pour la recette (copie de production).
- Accès au serveur de production pour l'étape 0 (opérateur).
- PHP 8.4 (`setenv-php8.sh`).
- Utilisateurs de test (`bin/create_test_users.sql`).
- Revue via `/code-review` puis `/create-pr` : le lot modifie plus de 5 fichiers, crée une migration et touche la sécurité.

---

## 4. Lot 2 — Déplacement physique et opérations serveur

### 4.1 Périmètre

Le lot 1 a mis en place l'infrastructure sans rien déplacer : sans `application/config/paths.php`, chaque type de fichiers reste à son emplacement historique. Le lot 2 déplace réellement les fichiers sous une racine de données hors de la racine web, par une **opération serveur** facultative (PRD EF38 à EF43, conception §14, CD §1.6 phases 4 et 5). Une instance qui ne fait pas l'opération continue de fonctionner sans changement (EF40).

#### Dans le périmètre

- Registre des opérations serveur, état constaté sur le serveur, signalement dans GVV et en ligne de commande.
- Opération `001_stockage_hors_racine_web` et script de déplacement, avec annulation.
- Répertoire de travail de la restauration sous le type `tmp` en mode racine de données.
- Commande `php index.php paths <type>` et adaptation des **scripts de production** : sauvegardes automatiques de la base et des fichiers, envoi hors site, restauration des fichiers en ligne de commande.
- Exécution sur gvv.net.

#### Hors périmètre

- Scripts d'installation, de mise à jour et de développement (`install/install.sh`, `install_local_gvv.sh`, `update_gvv.sh`, `ansible/deploy.yml`, `bin/forms-push.sh`, `scripts/cleanup_temp_attachments.php`, `scripts/batch_compress_attachments.py`) : ils gardent leurs chemins historiques ; à reprendre quand l'hébergement commun en aura besoin (lots 3 à 5).
- `GVV_TENANT` et la résolution du club (lot 3) : en lot 2, une instance n'a qu'un club, celui de `paths.php`.
- Exécution sur les instances de production : au moment choisi par chaque opérateur, après le lot.

### 4.2 Décisions (2026-12-04)

| Sujet | Décision |
|---|---|
| Racine de données de gvv.net | `/var/lib/gvv`, club `gvvnet` ; création et groupe par sudo, à l'étape 5 |
| Arrêt des écritures pendant le déplacement | le mode maintenance existant : paramètre `locked` de `program.php` (les non-administrateurs sont déconnectés et ne peuvent plus se connecter, message `maintenance_message`). Le script l'active et le lève ; les crons sont suspendus par l'opérateur, à qui la commande le rappelle |
| Scripts externes | les scripts de production seulement (§4.1) |
| Droits de la racine de données (revue du lot 1, R4) | groupe du serveur web et bit setgid posés par le script, pour que les répertoires créés en `02770` restent lisibles par le serveur web, y compris par une tâche planifiée |
| OpenFlyers | inutilisé, à déprécier : ses fichiers suivent le répertoire de travail de la restauration sans autre adaptation (revue du lot 1, R7) |

### 4.3 État des lieux

| Élément | Situation |
|---|---|
| Mode maintenance | `locked` bloque les connexions des non-administrateurs (`DX_Auth`) ; il ne bloque ni les pages publiques (formulaires, paiements en ligne) ni les tâches planifiées |
| `tools/autobackup.py`, `tools/autobackup_media.py` | `backups/` et `uploads/` calculés depuis le répertoire du script, ou `BACKUP_DIR` et `UPLOADS_DIR` ([Backup.md](../features/Backup.md)) |
| `tools/rclone_offsite_upload.sh` | motif des sauvegardes passé par la crontab en chemin absolu (`/home/aeroclub/gvv/backups/…`) |
| `bin/restore_media.sh` | `uploads/` calculé depuis le répertoire du script |
| Répertoire de travail de la restauration | `uploads/restore/` dans les deux modes (`Restore_workdir`), partagé avec l'import OpenFlyers |
| gvv.net, serveur | Apache, PHP 8.4 en php-fpm (pool `www`, utilisateur et groupe `www-data`), sans `open_basedir` ni en php-fpm ni en ligne de commande ; développeur dans le groupe `www-data` (constaté le 2026-12-04) |
| gvv.net, racine web | `DocumentRoot /var/www/html/gvv.net`, montage lié du dépôt `/home/frederic/git/gvv` : la racine web a deux chemins réels selon qu'on passe par le web ou par la ligne de commande ; le contrôle « hors racine web » compare la racine de données aux deux |
| gvv.net, systèmes de fichiers | le dépôt est sur le répertoire personnel chiffré (ecryptfs), `/var/lib` sur la partition racine : le déplacement vers `/var/lib/gvv` passe par la copie vérifiée, pas par `rename()` ; 595 Go libres |
| gvv.net, crons | crontab du développeur : `tools/autobackup_media.py` à 2 h 10, journal dans `backups/` du dépôt ; aucun cron sous `www-data`. Après déplacement, ce cron écrit sous la racine de données, accessible par le groupe `www-data` |
| gvv.net, base et tests | PHPUnit et Playwright partagent la base et liront le même `paths.php` |

### 4.4 Étapes

#### Étape 0 — Cadrage (0,5 j)

Suivi du lot 1 fermé ; décisions (§4.2) ; vérification sur gvv.net de l'utilisateur de php-fpm, de celui des crons, de l'`open_basedir` du pool et du système de fichiers de `/var/lib`.

#### Étape 1 — Registre des opérations serveur (1,5 j)

- `application/operations/001_stockage_hors_racine_web.php` : titre, explication, nature (sécurité), portée (instance), niveau de migration à partir duquel elle est proposée, commande et commande d'annulation complétées avec les valeurs de l'instance, contrôle « faite ? » (conception §14).
- Bibliothèque qui charge le registre et constate l'état sur le serveur, jamais en base (EF42).
- `php index.php operations` : liste des opérations à faire, code de retour non nul s'il reste une opération de sécurité.
- Alerte Bootstrap refermable sur les pages d'administration, revenant à chaque session tant que l'opération n'est pas faite (EF41), et rappel à côté de l'état des migrations.

**Résultat (2026-12-05).** Registre (`Operation_serveur`, `Operations_serveur`) et opération 001 ; alerte sur le tableau de bord des administrateurs du club et sur la page des migrations, refermée pour la session du navigateur ; `php index.php operations` (code 1 s'il reste une opération de sécurité). Contrôle « faite ? » : les `.htaccess` suivis par git restant dans `uploads/` et `backups/` du code, la règle devient « ne contiennent plus que leurs fichiers de protection » (conception §14 mise à jour). Tests : `OperationsServeurTest` (arborescences temporaires), `OperationsServeurAlerteTest` (alerte par HTTP, ligne de commande). Pour tester la ligne de commande, `config.php` de gvv.net est passé à `uri_protocol = AUTO` (S-004). En chemin, faille corrigée : la page des migrations était ouverte à tout membre connecté (PR #122, fusionnée).

#### Étape 2 — Script de déplacement (2,5 j)

`bin/gvv_storage_move.php --root=<racine> --club=<id> [--dry-run] [--rollback]`, idempotent, selon CD §1.6 phase 4 :

1. contrôles préalables : racine hors de la racine web (`realpath`), groupe du serveur web autorisé à écrire, `open_basedir`, espace libre, pas de `paths.php` vers une autre racine ;
2. mode maintenance activé, rappel de suspendre les crons ;
3. sauvegarde complète de la base et des fichiers par le mécanisme existant ;
4. inventaire avant : nombre de fichiers et somme de contrôle par type, références en base qui ne pointent sur aucun fichier ;
5. copie vérifiée (empreinte des octets lus), jamais `rename()` : la source reste intacte jusqu'à la bascule ; `uploads/restore/` vers `tmp/restore/` ; groupe de la racine et setgid ; images du club seulement pour `public` (`vd_carousel/`, graphiques mensuels) ;
6. inventaire après, comparé ; toute différence arrête le script avant la bascule et supprime les copies ;
7. écriture atomique de `paths.php`, vidage de l'OPcache ;
8. suppression des sources inchangées depuis leur copie ; un journal qui a grandi reçoit sa fin dans la copie ; un autre fichier modifié ou créé pendant l'opération reste en place et est signalé (relancer la commande) ;
9. contrôle en ligne (`--url`) : `GET /uploads/…` et `GET /backups/…` en 404, ou en 403 quand une règle du serveur web refuse déjà le répertoire (`.htaccess` d'Apache), une image publique servie par `public_files` ;
10. levée du mode maintenance, maintenue si le contrôle en ligne échoue.

`--rollback` supprime `paths.php` et replace les répertoires ; aucune donnée en base n'est modifiée dans un sens ni dans l'autre (formes historiques acceptées).

#### Étape 3 — Répertoire de travail de la restauration (0,5 j)

En mode racine de données, `Restore_workdir::chemin()` donne `tmp/restore/` du club ; mode historique inchangé (`uploads/restore/`). Les imports de relevés bancaires et d'OpenFlyers, qui partagent ce répertoire, passent par la même méthode.

#### Étape 4 — Scripts de production (1,5 j)

- `php index.php paths <type>` : chemin absolu d'un type pour l'instance.
- `tools/autobackup.py`, `tools/autobackup_media.py`, `bin/restore_media.sh` obtiennent leurs répertoires par cette commande ; `BACKUP_DIR` et `UPLOADS_DIR` restent prioritaires.
- `tools/rclone_offsite_upload.sh`, `tools/rclone_safe_retention.sh` : motif et journal désignés par leur nom seul, dans le répertoire des sauvegardes ; la ligne de crontab documentée ne contient plus de chemin absolu sous le code. Une tâche cron n'écrit plus elle-même dans `backups/` du code, que l'opération 001 veut vide.
- La restauration des fichiers accepte les archives produites avant et après le déplacement.

#### Étape 5 — Exécution sur gvv.net (1 j)

Journaux de plus d'une semaine supprimés au préalable (fait le 2026-12-06 : 9,2 Go ramenés à 1 Go). Création de `/var/lib/gvv` (sudo), `--dry-run`, déplacement, suite complète et Playwright, contrôle des accès directs en 404, essai de `--rollback` puis nouveau déplacement.

#### Étape 6 — Secrets hors du dépôt, garde-fou des specs Playwright (0,5 j)

Suites de l'exécution sur gvv.net.

- Plus aucun mot de passe de base dans les fichiers suivis : modèle de configuration avec une valeur à remplacer, scripts et outils qui lisent `application/config/database.php` ou l'environnement, configuration des serveurs MCP sortie du suivi (modèle `.mcp.example.json`). Le mot de passe de l'utilisateur MySQL de gvv.net, présent dans l'historique git, n'est pas changé : gvv.net est une machine de développement à un seul utilisateur, derrière un pare-feu (décision du 2026-12-09).
- Un test échoue si un fichier de `playwright/` construit un chemin disque vers `uploads/`, `backups/`, `application/logs` ou `application/storage` à partir du code au lieu de passer par `gvvPaths.js`, cause de la suppression du tampon réel à l'étape 5.

#### Étape 7 — Non-régression, documentation, revue (1 j)

Suite complète dans les deux états (avant et après déplacement) ; documentation d'exploitation (opération, crontab, sauvegardes ; en production, supprimer avant le déplacement les journaux de plus d'un an) ; advisory mis à jour ; `/code-review`.

### 4.5 Validation et tests

| Test | Ce qu'il établit |
|---|---|
| Registre | Le contrôle répond « non faite », puis « faite » après la commande, puis « non faite » après l'annulation, sur une arborescence temporaire ; une restauration de base ne change pas l'état |
| `php index.php operations` | Liste et code de retour selon l'état |
| Alerte | Affichée aux administrateurs tant que l'opération n'est pas faite, refermable pour la session |
| Script de déplacement | Sur une arborescence temporaire : `--dry-run` ne change rien ; déplacement complet ; deuxième exécution sans effet ; inventaires identiques ; arrêt avant la bascule si un fichier manque ; `--rollback` rétablit l'état initial |
| `php index.php paths` | Chemin historique sans `paths.php`, chemin du club avec |
| Scripts de production | Sauvegarde de la base et des fichiers, envoi hors site (à blanc) et restauration en ligne de commande dans les deux états |
| Playwright | Après déplacement, `GET /uploads/…` et `GET /backups/…` en 404 ou 403 ; les fichiers restent servis par leurs routes ; les tests qui préparent ou lisent des fichiers sur le disque les cherchent à l'emplacement du club, dans les deux états |

Les tests qui écrivent des fichiers créent leur propre racine temporaire et la suppriment, y compris en cas d'échec. Le test automatique de la restauration des fichiers sur un club de test reste au lot 4.

### 4.6 Critères de succès

- gvv.net fonctionne avec ses fichiers sous `/var/lib/gvv`, suite complète verte, accès directs en 404 ou 403.
- L'annulation ramène gvv.net à l'état historique sans perte.
- Une instance sans l'opération ne voit qu'une alerte, et fonctionne comme avant.
- Les sauvegardes automatiques et l'envoi hors site fonctionnent dans les deux états.

### 4.7 Risques

| Risque | Mitigation |
|---|---|
| Écriture pendant le déplacement par une page publique ou une tâche planifiée | crons suspendus par l'opérateur ; inventaires comparés, arrêt avant la bascule en cas d'écart |
| Racine illisible par le serveur web (groupe, `open_basedir`) | contrôles préalables ; contrôle en ligne avant de lever la maintenance |
| Crontab de production pointant sur les anciens chemins | commande `paths`, documentation de la nouvelle crontab, rappel dans l'opération |
| Restauration de base après déplacement | état constaté sur le serveur (EF42), références historiques acceptées |

## 5. Lot 3 — Résolution du club et isolation

### 5.1 Périmètre

Le lot 3 rend l'hébergement commun possible : une seule installation sert plusieurs clubs, chacun reconnu à son adresse, avec sa base, ses fichiers, sa configuration et ses sessions, sans qu'un club puisse atteindre les données d'un autre (conception §2 à §5, CD §1.4 ; PRD EF1, EF2, EF5 à EF16). Les clubs sont déclarés par des fichiers écrits à la main : la console et le registre qui les écrivent sont au lot 4. Une instance indépendante, avec ou sans racine de données, fonctionne comme avant (EF32).

#### Dans le périmètre

- Contexte de club, construit avant CodeIgniter, seule source de l'identifiant, de l'adresse principale, de l'accès à la base, de la clé de session, des chemins et du type de contexte.
- Résolveur : adresse de la requête (web) ou `GVV_TENANT` (ligne de commande), redirection des adresses secondaires, refus des adresses inconnues et des clubs désactivés.
- Fichiers de la plateforme lus par le résolveur : `clubs/<club>/club_plateforme.php`, `plateforme/adresses.php`, et la commande qui régénère l'index des adresses.
- `config.php` et `database.php` alimentés par le contexte ; configuration propre au club lue et écrite dans `clubs/<club>/config/`, y compris par les accès directs.
- Adresses produites hors de `base_url` remplacées par l'adresse principale.
- Fonctions système absentes des clubs hébergés (EF16), installeur web bloqué, opérations serveur d'instance non signalées aux clubs hébergés.
- Durcissement nécessaire au partage d'un serveur : mot de passe de la base hors des lignes de commande de GVV, contrôle de connexion sans contournement (EF15, EF9).
- Tests d'isolation entre deux clubs (ENF4, partie club) et passage de gvv.net en hébergement commun.

#### Hors périmètre

- Console opérateur, contexte plateforme et ses chargements, écriture du registre, ajout et retrait des clubs (lot 4). En lot 3, la seule commande de plateforme est la régénération de l'index des adresses.
- Orchestrateur, tâches planifiées par club, sauvegardes et envoi hors site par club, `cles_donnees.php`, format 2 des sauvegardes (lot 5). En lot 3, une tâche planifiée se lance club par club avec `GVV_TENANT`.
- Script de conversion d'une instance indépendante (lot 6) ; la production reste une instance indépendante.
- Répertoire des captchas de DX_Auth (`./captcha/`, dans le code) : images éphémères sans donnée de club, laissé en place.

### 5.2 Décisions à prendre (étape 0)

| Sujet | Options | Proposition |
|---|---|---|
| Environnement de test de l'hébergement commun | (a) passer gvv.net en hébergement commun : club `gvvnet` à `gvv.net`, second club d'essai à une seconde adresse locale ; (b) garder gvv.net en instance et monter un second vhost : impossible sans copie du code, `paths.php` étant dans le dépôt monté | **décidé (2026-12-09)** : (a), en fin de lot (étape 9). Le mode instance reste couvert par les tests sur arborescence temporaire, et la production reste une instance |
| Déclaration des clubs avant la console | fichiers écrits à la main, ou première commande d'ajout | **décidé** : à la main, selon un modèle documenté (`club_plateforme.example.php`) ; les tests créent leurs clubs dans une arborescence temporaire |
| Club désactivé (EF17) | page d'indisponibilité, ou même réponse qu'une adresse inconnue | **décidé** : page d'indisponibilité, sans donnée du club |
| Paiement en ligne HelloAsso des clubs hébergés | réglages par variables d'environnement, ou par club | **décidé** : par club, sans variable d'environnement. L'intégration (`paiements_en_ligne`) n'en lit déjà aucune : identifiants et secret du webhook en base, par section, chiffrés ; adresses de retour et de webhook construites sur `base_url`, donc l'adresse principale du club. Seule la clé de chiffrement vient d'un fichier : `helloasso_crypto.php` lu dans le répertoire de configuration du club, `GVV_HELLOASSO_CRYPTO_KEY` ignorée. Les variables `HELLOASSO_*` et `APP_URL` de `helloasso.php` ne servent qu'à l'essai d'intégration `payments.php`, fonction système absente des clubs hébergés (EF16) |

### 5.3 État des lieux

| Élément | Situation |
|---|---|
| Point d'entrée | `index.php` démarre CodeIgniter sans étape préalable ; `Gvv_storage` lit `paths.php` à la demande, avec le club écrit dedans |
| `base_url`, `encryption_key` | dans `config.php`, non suivi par git, propre à chaque instance |
| Base | `database.php`, non suivi ; lu aussi directement par `admin.php` (génération de bases de test, fonction système) |
| Sessions | en base (`sess_use_database`), cookie `ci_session` limité à l'adresse exacte (`cookie_domain` vide) ; autres cookies : connexion automatique DX_Auth, jeton CSRF, mémorisation du login et de la section (`auth.php`) |
| Configuration propre au club | chargée par CodeIgniter depuis `application/config/` (chargement automatique de `club`, `program`, `dx_auth`, `facturation`, `gvv_config`) |
| Accès directs aux fichiers de configuration | lecture : `Secret_box` (`agenda_google.php`), `paiements_en_ligne_model` (`helloasso_crypto.php`), `Newsletter_mailer` (`newsletter.php`) ; écriture : `Parametres_store` (paramètres stockés dans des fichiers), `GoogleCal` (`google.php`), `admin::ajax_toggle_locked` (`program.php`) |
| Variables d'environnement | `GVV_HELLOASSO_CRYPTO_KEY` (`paiements_en_ligne_model`), prioritaire sur `helloasso_crypto.php` ; `HELLOASSO_*` et `APP_URL` dans `helloasso.php`, suivi par git, lus seulement par l'essai d'intégration `payments.php` (réservé à `dev_users`) |
| Paiement en ligne | identifiants HelloAsso et secret du webhook en base, par section, secrets chiffrés par la clé HelloAsso ; adresses de retour construites par `site_url()` |
| Adresses hors `base_url` | repli sur `HTTP_HOST` dans `compta.php` ; `DX_website_name` écrit en dur dans `dx_auth.php`, repris dans les emails de création et d'activation de compte ; `curPageURL()` (`SERVER_NAME`) ne sert qu'à un journal de débogage |
| Fonctions système | réservées aux logins de `dev_users` (`program.php`), contrôle recopié dans une dizaine de fichiers (contrôleurs, menu, helper `views_helper`) ; cinq autres contrôles comparent le login à une valeur écrite en dur (quatre dans `admin.php`, un dans `comptes.php`) |
| Installeur web | `install/` sans passer par `index.php`, bloqué par un fichier verrou, écrit dans `application/config/` |
| Opérations serveur | alerte d'instance affichée aux administrateurs de tout club |

### 5.4 Étapes

#### Étape 0 — Cadrage (0,5 j)

Décisions du §5.2 ; inventaire complet, par recherche dans le code, des lectures et écritures de fichiers de configuration, des variables d'environnement et des adresses construites hors de `base_url` ; vérification sur gvv.net de la seconde adresse (alias Apache, `/etc/hosts`) et de la création d'une seconde base et de son utilisateur MySQL.

**Résultat (2026-12-10).** Décisions du §5.2 validées. Inventaire :

- Chargement par CodeIgniter : `club`, `program`, `dx_auth`, `facturation`, `gvv_config`, `google`, `helloasso`, `helloasso_crypto`, `attachments`, `parametres_registry`, `migration`, `version`. `CI_Config::load()` retient le premier fichier trouvé dans `_config_paths` : une extension `MY_Config` y place le répertoire du club en tête, et fixe `base_url`, `encryption_key` et `cookie_domain` à partir du contexte. `DB()` lit `database.php` : une extension `MY_Loader::database()` fournit l'accès à la base du club, le fichier restant commun.
- Accès directs : ceux du §5.3, plus `bin/regen_fixtures.php` et `bin/gvv_storage_move.php` (instance seulement), `bin/db_config.sh` et `tools/autobackup.py` (scripts de sauvegarde, par club au lot 5).
- Variables d'environnement : celles du §5.3 ; `TEST`, lue par une dizaine de contrôleurs pour sauter le contrôle de connexion, commune au serveur comme en instance (hors du lot, à signaler à la revue de sécurité).
- Adresses : `compta.php` (repli `HTTP_HOST`), `DX_website_name`, `curPageURL()` (journal seulement) ; liens écrits en dur dans des vues de développeur (`bs_menu.php`, `coverage.php`) et dans `bs_menu_accabs.php`, vue inutilisée.
- gvv.net : Apache, un seul vhost `gvv.net` ; l'utilisateur MySQL de l'application n'a de droits que sur `gvv2`. La seconde adresse (`ServerAlias`, `/etc/hosts`) et la seconde base avec son utilisateur demandent les droits d'administrateur : commandes fournies à l'utilisateur, nécessaires à partir de l'étape 8. Les étapes 1 à 7 se testent sur des arborescences temporaires.

#### Étape 1 — Contexte de club et résolveur (2 j)

- Contexte immuable construit avant CodeIgniter, avec trois types : instance (sans `paths.php` ou avec un club dans `paths.php`), club hébergé (`paths.php` sans club), plateforme (réservé au lot 4).
- Web : l'adresse de la requête n'est cherchée que dans l'index des adresses, jamais recopiée (EF8) ; adresse secondaire redirigée par une 301 vers l'adresse principale (EF5) ; adresse inconnue : page d'erreur sans donnée (EF7) ; club désactivé : page d'indisponibilité.
- Ligne de commande : club donné par `GVV_TENANT`, validé contre les fichiers de la plateforme ; sans lui, en hébergement commun, refus avec un message.
- `Gvv_storage` prend le club dans le contexte (CD §1.4).
- En instance, le contexte reproduit exactement le comportement actuel.

**Résultat (2026-12-10).** `Contexte_club` (immuable, installé une fois ; hors du point d'entrée, résolu à la première demande comme une commande), `Resolveur_club` appelé par `index.php` avant CodeIgniter. Web : adresse normalisée (casse, port par défaut) cherchée dans l'index ; inconnue ou mal formée : 404 ; index absent ou en retard sur la déclaration : 500, jamais de repli ; club désactivé : 503 ; adresse secondaire : 301 vers l'adresse principale suivie du chemin demandé, jamais de l'adresse saisie. Ligne de commande : `GVV_TENANT` obligatoire en hébergement commun et validé contre les déclarations ; accepté pour un club désactivé (dernière sauvegarde avant retrait, conception §8) ; sur une instance, il ne peut désigner que son club. `Gvv_storage` prend le club du contexte quand `paths.php` n'en donne pas. Conception §4 et diagramme de résolution mis à jour. Tests : `ResolveurClubTest` (arborescences temporaires) ; dans `GvvStorageTest`, une racine sans club n'est plus refusée : elle désigne désormais l'hébergement commun.

#### Étape 2 — Fichiers de la plateforme (1 j)

- `clubs/<club>/club_plateforme.php` : adresses, adresse principale, statut, accès à la base, clé de session ; modèle documenté.
- `plateforme/adresses.php` : index adresse → club, lu par `include` (ENF1).
- Commande de régénération de l'index à partir des clubs déclarés, qui refuse une adresse revendiquée par deux clubs ou un identifiant invalide. Le registre du lot 4 la réutilisera.

**Résultat (2026-12-10).** `Plateforme_clubs` lit et valide les déclarations (statut, adresse principale complète, adresses secondaires, accès à la base, clé de session d'au moins 32 caractères) et construit l'index. `php bin/gvv_index_adresses.php [--root=<racine>] [--dry-run]` : écriture atomique, rien n'est écrit en cas d'erreur, d'adresse revendiquée deux fois ou d'absence de club ; refus sur une instance indépendante. Modèle `application/config/club_plateforme.example.php` ; `paths.example.php` documente l'hébergement commun.

#### Étape 3 — Base, adresse principale et session (1,5 j)

- Modèles de `config.php` et `database.php` pour l'hébergement commun : `base_url` (adresse principale, web et ligne de commande, EF2), `encryption_key` (clé de session du club) et accès à la base viennent du contexte.
- Sessions dans la base du club ; `cookie_domain` vide imposé en hébergement commun (EF11).
- Une session ouverte sur un club n'est pas reconnue sur un autre, y compris avec le cookie copié (clé et base différentes).

**Résultat (2026-12-10).** `MY_Config` : en hébergement commun, `base_url` (adresse principale), `encryption_key` (clé de session du club), `cookie_domain` vide et sessions en base viennent du contexte ; le fichier de configuration du club est lu après le fichier commun (étape 4). `MY_Loader::database()` : serveur, compte et base du club, réglages communs de `database.php` ; un groupe nommé (import OpenFlyers) est refusé. Les sauvegardes et restaurations prennent leurs identifiants dans la connexion ouverte, donc ceux du club. Modèles `config.example.php` et `database.example.php` commentés. En instance, rien ne change (suites complètes, connexion et service des fichiers par Playwright). Tests : `MultiClubsConfigTest` (suite enhanced). La vérification de bout en bout (session d'un club refusée sur l'autre) se fait aux étapes 8 et 9, avec deux bases réelles.

#### Étape 4 — Configuration propre au club (2 j)

- Fichiers de configuration du club lus dans `clubs/<club>/config/`, qui complètent et remplacent ceux de `application/config/` (conception §5), pour le chargement de CodeIgniter comme pour les accès directs, par un point unique.
- Écritures (paramètres stockés dans des fichiers, `google.php`, `program.php`) dans le répertoire du club (EF12).
- Paiement en ligne : clé de chiffrement HelloAsso lue dans `clubs/<club>/config/helloasso_crypto.php`, `GVV_HELLOASSO_CRYPTO_KEY` ignorée en hébergement commun ; identifiants et adresses déjà propres au club (base, `base_url`). L'essai `payments.php` et ses variables `HELLOASSO_*` / `APP_URL` restent réservés aux instances (étape 6).
- Instance : aucun changement, `application/config/` reste le répertoire de configuration.

**Résultat (2026-12-10).** Au lieu du premier fichier trouvé, le fichier du club complète et remplace clé par clé le fichier commun (`MY_Config::load()`) : une écriture ne crée dans le répertoire du club que les clés modifiées, et une clé ajoutée à un fichier commun suivi par git (`facturation.php`) vaut pour tous les clubs ; conception §5 mise à jour. Le contexte donne les fichiers à lire, le fichier à écrire et le fichier d'une clé (sans repli sur le fichier commun). Branchés : `Parametres_store` (page Configuration), `Newsletter_mailer`, `Secret_box`, clé HelloAsso (`GVV_HELLOASSO_CRYPTO_KEY` lue en instance seulement), jeton de `GoogleCal` et verrou de maintenance (`admin::ajax_toggle_locked`), ces deux derniers par `Config_file_writer`. Tests : `MultiClubsConfigTest` complété, garde-fou `MultiClubsConfigAccessTest` (chemins de `application/config/` écrits en dur, liste fermée d'exceptions : `database.php` commun) ; suites complètes et Playwright (Configuration, paiement en ligne, Agenda, newsletter) en instance.

#### Étape 5 — Adresses produites par GVV (0,5 j)

Repli `HTTP_HOST` de `compta.php` et `DX_website_name` remplacés par l'adresse principale du contexte ; autres cas trouvés à l'étape 0.

**Résultat (2026-12-10).** `compta.php` n'a plus de repli sur `HTTP_HOST` (`base_url` est toujours défini). En hébergement commun, `MY_Config` impose `DX_website_name` (adresse principale) avec `base_url`, la clé de session et les réglages de cookies, et les réimpose après chaque chargement : un fichier de configuration ne peut pas les remplacer (EF14). `curPageURL()` ne sert qu'à un journal ; les liens écrits en dur des vues de développeur disparaissent avec les fonctions système (étape 6). Test : `MultiClubsConfigTest::testHostedClub_CannotOverridePlatformValues`.

#### Étape 6 — Fonctions système et installeur (1 j)

- Un seul contrôle du statut de développeur, utilisé partout à la place des contrôles de `dev_users` et des logins écrits en dur ; il répond non pour un club hébergé, quelle que soit sa configuration (EF16).
- Corrections des données du club (fusion et renommage de membres, réouverture d'exercice, dates de gel, suppression d'un briefing passager) : contrôle distinct, développeurs en instance, administrateur du club en hébergement commun (EF16, décision du 2026-12-10).
- Installeur web refusé dès qu'une racine de données existe.
- Opérations serveur de portée instance non signalées aux clubs hébergés : leur signalement sera dans la console (lot 4).

**Résultat (2026-12-10).** `is_dev_user()` (helper `views_helper`) est le seul contrôle du statut de développeur : il remplace les copies de dix fichiers (contrôleurs, menu) et répond non pour un club hébergé, quel que soit son `dev_users`. Décision de l'utilisateur : les cinq fonctions réservées au login `fpeignot` (anonymisation, extraction de données de test, génération de base de test et du schéma initial, contrôle des comptes) le restent, avec en plus `is_dev_user()` ; aucun accès n'est élargi. L'installeur web (`install/index.php`, `install/reset.php`) répond 403 dès que `paths.php` existe ; gvv.net, sans `installed.lock`, l'exposait jusque-là. `Operations_serveur::a_signaler()` ne signale rien à un club hébergé ; `php index.php operations` les donne toujours. Tests : `MultiClubsConfigTest::testHostedClub_HasNoDeveloperFunctions`, `OperationsServeurTest::testSignalement_AbsentPourUnClubHeberge` ; dans `MembresFusionTest`, l'assertion sur le texte du code (`config->item('dev_users')`) est retirée avec l'accord de l'utilisateur, le refus d'accès restant vérifié par HTTP (`membres-fusion-smoke.spec.js`). Décision du 2026-12-10 : `peut_corriger_donnees_club()` (même helper) ouvre les corrections des données du club (fusion, renommage, réouverture d'exercice, dates de gel, suppression d'un briefing passager) aux développeurs en instance et à l'administrateur d'un club hébergé, qui les trouve au tableau de bord de l'administration du club (vue partielle `bs_cartes_corrections_club.php`, partagée avec le tableau de bord Développement). Test : `multi-clubs-isolation.spec.js` (administrateur du club et membre non administrateur).

#### Étape 7 — Durcissement (1 j)

- Sauvegardes lancées depuis GVV : le mot de passe de la base passe par un fichier d'options temporaire, comme dans `tools/autobackup.py`, et jamais par la ligne de commande de `mysqldump` ni par le journal. Sur un serveur commun, les clubs tournent sous le même utilisateur et liraient le mot de passe d'un autre club (EF15).
- Contrôle de connexion sans contournement : une variable d'environnement du serveur ne doit pas pouvoir dispenser une page de la connexion.

**Résultat (2026-12-10).** `Database::backup2()` et `backup_to_server()` passent par `mysqldump()` : fichier d'options 0600 dans le répertoire temporaire du club, supprimé même en cas d'erreur, arguments protégés ; la commande écrite au journal ne contient plus le mot de passe (elle l'y écrivait). Le contournement par la variable `TEST`, définie par aucun test ni script, est retiré de `Gvv_Controller` et de sept contrôleurs. En chemin : `import` (OpenFlyers) et `coverage` ne contrôlaient plus du tout la connexion (contrôle mis en commentaire) et s'exécutaient pour un visiteur anonyme ; ils sont réservés aux développeurs connectés. Tests : `DatabaseBackupPasswordTest` (suite mysql ; le double de base de l'amorce expose désormais les paramètres de connexion, et le chargeur simulé accepte `dbforge()`), `dev-tools-access-control.spec.js` (Playwright).

#### Étape 8 — Tests d'isolation (2 j)

Deux clubs dans une arborescence temporaire, puis sur gvv.net : bases, fichiers, sessions, configuration, restauration et ligne de commande (§5.5).

**Résultat (2026-12-10).** Arborescence temporaire : `ResolveurClubTest`, `MultiClubsConfigTest` (étapes 1 à 6). Sur gvv.net, entre les clubs `gvvnet` et `essai` : `multi-clubs-isolation.spec.js` (Playwright), ignoré hors d'un hébergement commun à deux clubs. Il établit qu'une adresse inconnue est refusée sans donnée ; que chaque club ne voit que les membres de sa base et que le compte MySQL d'un club n'a aucun droit sur l'autre base ; qu'un cookie de session copié d'un club à l'autre n'ouvre rien ; qu'un réglage modifié par un club ne change ni l'autre club ni les réglages communs ; qu'un club hébergé refuse les outils de développeur et l'onglet Système même si sa liste de développeurs l'inscrit ; qu'une sauvegarde est rangée chez le club qui la fait et que sa restauration ne modifie que ce club ; qu'une image publique d'un club n'est pas servie par l'autre, chemin détourné compris. Le test crée ses témoins et remet fichiers et bases dans leur état. Constat : en hébergement commun, l'onglet Système n'est accessible à personne dans un club, conformément à EF16 ; la liste des développeurs d'un club n'a plus d'effet. Le paiement HelloAsso en bac à sable sur chaque club (§5.5) n'est pas joué, par décision du 2026-12-10 : il demanderait un compte bac à sable par club ; l'isolation de ses identifiants et de sa clé reste établie par `MultiClubsConfigTest` et les tests du modèle de paiement.

#### Étape 9 — Hébergement commun sur gvv.net (1 j)

Club `gvvnet` (fichiers déjà dans `/var/lib/gvv/clubs/gvvnet`) et second club d'essai avec sa base et son utilisateur MySQL ; `paths.php` sans club ; suites PHPUnit et Playwright dans ce mode, le lanceur des suites PHPUnit refusant de démarrer sans club désigné (des tests interrompus laisseraient leurs données en base) ; retour en instance documenté et essayé.

**Résultat (2026-12-10).** gvv.net est en hébergement commun : `gvvnet` (http://gvv.net/, base `gvv2`) et `essai` (http://essai.gvv.net/, base `gvv_essai`, utilisateur MySQL sans droit sur `gvv2`), base d'essai chargée depuis `gvv_init.sql` puis migrée au niveau 188. Corrections trouvées en chemin : migration 130, qui échouait sur toute installation neuve (`DEFAULT ''` écrit par CodeIgniter 2 pour un `DECIMAL`, refusé en mode strict) ; tests PHPUnit et specs Playwright qui lisaient ou restauraient la configuration dans `application/config/` au lieu du fichier que GVV écrit (helpers `configWriteFile`, `configReadFiles`, `snapshotConfigFile` de `gvvPaths.js`). Un premier lancement des suites sans `GVV_TENANT` a interrompu des tests qui ont laissé leurs données dans `gvv2`, restaurée depuis la production : le lanceur refuse désormais de démarrer sans club. Clés propres à gvvnet (HelloAsso, agenda Google) copiées dans son répertoire de configuration. Suites PHPUnit complètes vertes dans les deux modes ; Playwright complet en hébergement commun : 959 réussis, les échecs restants venant de l'absence de développeur dans un club hébergé, d'où la décision du 2026-12-10 sur les corrections des données du club (étape 6) ; les deux tests de l'onglet Système sont ignorés en hébergement commun, l'ancienne adresse de la liste des paramètres y mène à la configuration. Retour en instance essayé selon `doc/devops/hebergement_multi_clubs.md` §6, puis retour en hébergement commun : specs concernées vertes dans les deux modes, la spec d'isolation ignorée en instance. Constat : en hébergement commun, les clés de configuration non déclarées (onglet Système) ne sont plus gérables par le club.

#### Étape 10 — Messagerie propre à chaque club (0,5 j)

- Identifiants d'envoi propres au club (compte SMTP, clé et expéditeur SMS) : en hébergement commun, jamais lus dans le fichier commun, pour toutes les lectures, y compris la configuration des bibliothèques de CodeIgniter (`email`), qui ne lisait jusqu'ici que le fichier commun (EF15, conception §5). Un club qui ne les a pas réglés n'envoie pas.
- Réglages SMS (clé, expéditeur, activation des alertes par SMS) déplacés de l'onglet Système, fermé aux clubs hébergés, vers l'onglet Messagerie, ouvert à l'administrateur du club.
- Partage d'un compte entre clubs d'accord : mêmes identifiants reportés dans chaque club.

**Résultat (2026-12-10).** `Contexte_club::REGLAGES_PROPRES_AU_CLUB` (`smtp_user`, `smtp_pass` d'`email` ; `brevo_sms_api_key`, `brevo_sms_sender` de `program`) : en hébergement commun, retirés du fichier commun par `MY_Config::load()`, par `MY_Loader::_ci_init_class()` pour la configuration des bibliothèques, et par `Parametres_store`. Défaut corrigé en chemin : la bibliothèque `email` ne lisait que le fichier commun, si bien qu'un compte d'envoi réglé par un club hébergé dans l'onglet Messagerie n'aurait jamais servi. Clé, expéditeur et activation des SMS dans l'onglet Messagerie, ouverts à l'administrateur du club (aussi en instance, comme les réglages SMTP). Comptes d'envoi de `gvvnet` recopiés dans son répertoire de configuration ; guide d'exploitation complété. Tests : `MultiClubsConfigTest` (club sans compte d'envoi, puis avec le sien ; instance inchangée), `multi-clubs-isolation.spec.js` (compte réglé chez l'un, absent chez l'autre, réglages SMS proposés) ; suites PHPUnit complètes vertes dans les deux modes.

#### Étape 11 — Non-régression, documentation, revue (1 j)

Suite complète en instance (arborescence temporaire) et en hébergement commun ; documentation d'exploitation (déclarer un club à la main, `GVV_TENANT` dans la crontab) ; `/code-review`.

**Résultat (2026-12-11).**
- PHPUnit : 2 561 tests, 0 échec, en hébergement commun comme en instance.
- Playwright, suite complète :
  - instance : 966 réussis, 44 ignorés, 0 échec ;
  - hébergement commun : 967 réussis, 36 ignorés, 6 échecs. Ces 6 tests (réservations, contrôles d'accès, droits sur les vols de découverte) passent quand on relance seuls leurs fichiers (32/32) : ce sont des instabilités sous charge parallèle, pas des régressions.
- Guide d'exploitation complet : déclarer un club, index des adresses, `GVV_TENANT` dans la crontab, retour en instance.
- Revue : `doc/reviews/multitenant_lot3_review.md`. Aucun défaut bloquant. 6 points relevés, dont un antérieur à la branche : quatre fonctions de développement d'`admin.php` passaient le mot de passe de la base en ligne de commande (fermées en hébergement commun, le défaut restait en instance).
- Décision du 2026-12-11 : points 1, 2, 4 et 5 corrigés ; points 3 et 6 non retenus.
  - Les fonctions de développement d'`admin.php` passent désormais le mot de passe par le fichier d'options temporaire de la sauvegarde.
  - La règle des réglages propres au club est une seule méthode du contexte, appelée par les trois lecteurs de configuration.
  - Après ces corrections : PHPUnit 2 562 tests, 0 échec, dans les deux modes ; specs Playwright touchées vertes.

### 5.5 Validation et tests

| Test | Ce qu'il établit |
|---|---|
| Résolution | adresse principale servie, adresse secondaire redirigée en 301 vers elle, adresse inconnue refusée sans donnée, club désactivé indisponible, en-tête `Host` jamais recopié dans une URL |
| Ligne de commande | `GVV_TENANT` choisit le club ; absent ou inconnu en hébergement commun : refus |
| Base | chaque club ne voit que sa base ; l'utilisateur MySQL d'un club n'a aucun droit sur la base de l'autre |
| Fichiers | un fichier d'un club n'est pas accessible depuis l'autre, ni par une route de GVV ni par une référence forgée |
| Sessions | une session d'un club n'ouvre rien sur l'autre, cookie copié compris |
| Configuration | une modification de configuration sur un club ne change rien sur l'autre ; un secret d'un club n'est pas lisible par l'autre |
| Paiement en ligne (non joué, décision du 2026-12-10) | un paiement HelloAsso (bac à sable) lancé sur chaque club utilise les identifiants de ce club, revient à son adresse, et son webhook ne met à jour que ce club ; la clé de chiffrement d'un club ne déchiffre pas les secrets de l'autre |
| Restauration | une sauvegarde restaurée sur un club, même provenant de l'autre, ne modifie que ce club |
| Fonctions système | absentes d'un club hébergé même si son `dev_users` les accorde ; présentes en instance |
| Secrets et connexion | le mot de passe d'une base n'apparaît ni dans une ligne de commande lancée par GVV ni dans un journal ; aucune page protégée n'est servie sans connexion |
| Instance | sans `paths.php` et avec `paths.php` à club unique : comportement identique à aujourd'hui |

### 5.6 Critères de succès

- gvv.net sert deux clubs à deux adresses, avec des données séparées, et ses suites de tests passent dans ce mode.
- Les tests d'isolation passent.
- Une instance indépendante fonctionne sans aucun changement de configuration.
- Le temps de réponse n'augmente pas de façon mesurable (ENF1).

### 5.7 Risques

| Risque | Mitigation |
|---|---|
| Régression des instances indépendantes (EF32) | le contexte d'instance reproduit les valeurs actuelles ; suite complète dans les deux modes |
| Accès direct à un fichier de configuration oublié, qui lirait ou écrirait la configuration commune | inventaire de l'étape 0 ; test garde-fou interdisant un chemin `APPPATH . 'config/…'` hors du point unique, comme celui du lot 1 pour les fichiers |
| `config.php` et `database.php` non suivis par git, à remplacer à la main | modèles documentés ; vérification au démarrage d'un contexte complet |
| Suites de tests qui supposent une seule base et un seul club | passage de gvv.net en fin de lot ; tests d'isolation dans une arborescence temporaire d'abord |
| Index des adresses absent ou incohérent | refus explicite au démarrage, jamais un repli sur un autre club |

---

## 6. Lot 4 — Console opérateur, registre des clubs, ajout et retrait des clubs

### 6.1 Périmètre

Le lot 4 permet à l'opérateur d'ajouter, de modifier, de désactiver et de retirer un club, depuis une console web ou en ligne de commande, sans écrire de fichier à la main ni avoir les droits d'administration du serveur (conception §7, §8, §12 ; PRD EF17 à EF20, EF31, ENF4 partie console). En lot 3, les clubs sont déclarés à la main ; ici, le registre écrit ces déclarations. La base de chaque club et son utilisateur sont créés par l'opérateur avec les outils de son serveur (panneau Hestia, ou MySQL / MariaDB), puis vérifiés par GVV.

#### Dans le périmètre

- Contexte plateforme : adresse dédiée de la console, fichier `plateforme/plateforme.php`, chargements automatiques réduits (ni base de club, ni session de club, ni DX_Auth).
- Accès à la console (EF18) : mot de passe de l'opérateur défini par une commande sur le serveur, session propre, blocage temporaire après des échecs répétés, jeton contre les requêtes forgées, confirmation des actions irréversibles, journal des connexions et des actions.
- Registre des clubs : liste, lecture, écriture des déclarations `club_plateforme.php`, régénération de l'index des adresses, désactivation et réactivation, changement d'adresses.
- Base fournie par l'opérateur : vérification avant tout usage (connexion, aucune autre base visible, base vide).
- Ajout d'un club (EF19) : base fournie vérifiée, chargée depuis `install/gvv_init.sql`, répertoires, configuration et clés propres au club, premier administrateur saisi par l'opérateur.
- Retrait d'un club (EF20, EF31) : désactivation, sauvegarde complète, remise au club de ce qui existe sur le serveur, suppression des fichiers sur confirmation ; base et utilisateur à supprimer indiqués à l'opérateur.
- Mêmes opérations en ligne de commande (EF17), regroupées sous `bin/gvvctl` avec son aide en ligne.
- Intervention de l'opérateur dans un club (CU10, EF47) : compte administrateur obtenu en ligne de commande.
- Déploiement : adresse de la console sur gvv.net, restriction par le serveur web, documentation Hestia et serveur sans panneau (§12).
- Tests : accès à la console impossible avec une session ou un compte de club (ENF4) ; ajout et retrait d'un club de bout en bout ; tests de restauration des fichiers sur un club créé pour le test (revue du lot 1, R10 et R11).

#### Hors périmètre

- Carte des migrations, orchestrateur et mise à jour des bases depuis la console (EF21 à EF26) : lot 5.
- Clé de sauvegarde, chiffrement des sauvegardes, envoi hors site par club (EF35 à EF37) : lot 5. Au lot 4, la remise d'un club retiré ne comprend donc ni ses sauvegardes hors site ni de clé de sauvegarde ; le lot 5 les y ajoutera.
- Création et suppression des bases et de leurs utilisateurs : faites par l'opérateur avec les outils de son serveur (conception §8, PRD §9).
- Auto-inscription, comptes d'opérateur nommés, second facteur (conception §13).

### 6.2 Décisions à prendre (étape 0)

| Sujet | Options | Proposition |
|---|---|---|
| Retrait avant les sauvegardes par club | (a) retrait au lot 4, avec ce qui existe : dernière sauvegarde locale de la base et des fichiers, configuration et clés de données, niveaux de version ; sauvegardes hors site et clé de sauvegarde ajoutées au lot 5 ; (b) retrait reporté au lot 5 | **décidé (2026-12-11)** : (a) ; l'ajout seul laisserait des clubs d'essai impossibles à retirer proprement, et les tests de bout en bout en ont besoin |
| Création des bases des clubs | (a) provisionneurs MySQL (compte de provisionnement) et manuel ; (b) hors de GVV : l'opérateur crée la base et son utilisateur avec les outils de son serveur et indique leurs accès, vérifiés par GVV | **décidé (2026-12-12)** : (b), qui remplace (a), retenue le 2026-12-11 ; la production est sous Hestia, qui gère déjà bases, quotas et sauvegardes ; MySQL ne sait pas limiter la création d'utilisateurs à un préfixe, et un compte de provisionnement serait un secret puissant lisible par tous les clubs en cas d'exécution de code (conception §1) ; à automatiser pour l'auto-inscription (conception §13) |
| Configuration d'un nouveau club | (a) copie de tous les modèles `*.example.php`, comme l'écrit la conception §8 ; (b) seulement ce qui est propre au club : identité (`club.php` : sigle, nom), clés de données (`helloasso_crypto.php`, `agenda_google.php`), le reste hérité des fichiers communs | **décidé (2026-12-11)** : (b) ; depuis le lot 3, le répertoire du club ne contient que ce qui remplace ou complète la configuration commune ; des copies complètes figeraient chaque club sur les valeurs du jour. conception §8 ajustée |
| Niveau de la base d'un nouveau club | (a) migrations appliquées après le chargement de `gvv_init.sql`, comme l'écrit la conception §8 ; (b) création refusée si `gvv_init.sql` n'est pas au niveau du code | **décidé (2026-12-11)** : (b) ; depuis la PR #127, `gvv_init.sql` est tenu au niveau du code par un test ; l'orchestrateur n'arrive qu'au lot 5. conception §8 ajustée |
| Console : socle | (a) contrôleurs CodeIgniter dans le contexte plateforme, chargements automatiques selon le contexte ; (b) PHP sans CodeIgniter, comme `install/` | **décidé (2026-12-11)** : (a) ; un seul chemin de code (conception §1, principe 1), réutilisation des vues Bootstrap et des fichiers de langue |
| Session de la console | (a) sessions PHP natives rangées dans `plateforme/sessions/` ; (b) bibliothèque de session de CodeIgniter | **décidé (2026-12-11)** : (a) ; la session de CodeIgniter vit en base de club ou dans un cookie signé par la clé du club ; aucune des deux n'existe dans le contexte plateforme |
| Désignation de la plateforme en ligne de commande | (a) commande `php index.php plateforme …`, reconnue par le résolveur quand `GVV_TENANT` est absent ; (b) valeur réservée `GVV_TENANT=plateforme` | **décidé (2026-12-11)** : (a) ; c'est la forme de la conception §7 ; l'identifiant de club `plateforme` est alors interdit pour éviter toute confusion |
| Adresse de la console sur gvv.net | `console.gvv.net` (alias Apache, `/etc/hosts`), ou autre | **décidé (2026-12-11)** : `console.gvv.net`, alias du site des clubs préparé par l'administrateur du poste, comme `essai.gvv.net` au lot 3 ; pas de site web distinct |

### 6.3 État des lieux

| Élément | Situation après le lot 3 |
|---|---|
| Contexte | types `instance` et `club` ; le type plateforme est annoncé, non implémenté |
| Résolveur | toute adresse absente de l'index est refusée ; en ligne de commande en hébergement commun, `GVV_TENANT` est obligatoire |
| Déclarations des clubs | écrites à la main d'après `club_plateforme.example.php` ; `Plateforme_clubs` les lit et les valide, construit et écrit l'index ; `bin/gvv_index_adresses.php` le régénère |
| `plateforme/` | ne contient que `adresses.php` ; ni `plateforme.php`, ni sessions, ni compteurs, ni journal |
| Chargements automatiques | fixes (`autoload.php`) : base, session, `DX_Auth`, modèle des membres, configuration `club`, `program`, `dx_auth`… ; tous supposent un club |
| Création d'une base de club | à la main par root (lot 3 : script SQL du club `essai`) |
| Schéma initial | `install/gvv_init.sql` au niveau du code, garanti par un test (PR #127) ; chargé par l'assistant d'installation, qui crée aussi le premier administrateur |
| Sauvegardes d'un club | `Database::backup_to_server()` et sauvegarde des fichiers dans le contexte du club, rangées dans `clubs/<club>/backups/` ; envoi hors site par instance (lot 5 pour l'hébergement commun) |
| Tests | isolation entre deux clubs déclarés à la main (`multi-clubs-isolation.spec.js`) ; aucune création de club automatisée |

### 6.4 Étapes

#### Étape 0 — Cadrage (0,5 j)

Décisions du §6.2, ajustement de la conception §8 en conséquence ; préparation sur gvv.net de `console.gvv.net`.

**Résultat (2026-12-11).** Décisions du §6.2 validées. Conception §8 et diagramme de l'ajout d'un club ajustés : configuration propre au club seulement, base chargée depuis `gvv_init.sql` au niveau du code, sans migration. `console.gvv.net` : alias du site des clubs (`ServerAlias`, `/etc/hosts`), reconnu par le résolveur ; pas de site web distinct, la restriction par le serveur web reste facultative (décision du 2026-12-11, après examen d'une console servie dans un club désigné, écartée : son accès aurait dépendu de la base de ce club, qu'une restauration remplace, contrairement à EF18 ; conception §7 et §12 ajustées). Alias en place : `console.gvv.net` répond, avec le refus des adresses inconnues tant que le résolveur ne la connaît pas ; gvv.net et essai.gvv.net inchangés. Le compte MySQL de provisionnement est reporté à l'étape 4 (puis abandonné : voir §6.2, création des bases).

#### Étape 1 — Contexte plateforme (1 j)

- Type plateforme dans le contexte ; `plateforme/plateforme.php` lu et validé (adresse de la console, empreinte du mot de passe), avec un modèle documenté.
- Résolveur : l'adresse de la console donne le contexte plateforme ; en ligne de commande, `php index.php plateforme …` aussi ; identifiant de club `plateforme` interdit.
- Chargements automatiques selon le type de contexte : dans le contexte plateforme, ni base, ni session, ni `DX_Auth`, ni modèle des membres, ni configuration de club ; contrôleurs de club inaccessibles.

**Résultat (2026-12-11).**
- Contexte plateforme dans `Contexte_club`. Le résolveur l'ouvre dans deux cas :
  - à l'adresse de la console : `plateforme.php` n'est lu que pour une adresse absente de l'index, donc jamais pour un club ;
  - par `php index.php plateforme …` sans `GVV_TENANT` ; la commande est refusée avec `GVV_TENANT`, en instance, et tant que `plateforme.php` manque.
- `plateforme.php` est lu et validé par `Plateforme_clubs` : adresse de la console, empreinte du mot de passe. Modèle : `plateforme.example.php`.
- Aucun club ne peut s'appeler `plateforme` ni prendre l'adresse de la console : l'index des adresses n'est alors pas construit.
- Chargements réduits dans le contexte plateforme (`MY_Loader::initialize`) : les helpers des pages, sans base (refusée), session, `DX_Auth`, configuration ni modèle de club.
- `MY_Router` n'accepte que le contrôleur `plateforme` dans le contexte plateforme, et le refuse ailleurs (404).
- Journaux et fichiers temporaires dans `plateforme/` ; tout autre type de fichiers y est refusé.
- Page d'accueil provisoire de la console, sans donnée, dans les trois langues.
- Sur gvv.net : `plateforme.php` installé, console à http://console.gvv.net/.
- Tests :
  - 7 tests PHPUnit (`ContextePlateformeTest`) ;
  - spec `multi-clubs-console` : console à son adresse, pages de club introuvables sur la console, console introuvable à l'adresse d'un club.
- Suites PHPUnit complètes vertes dans les deux modes : 2 579 tests, 0 échec. En instance, la console n'existe pas : son adresse sert le club de l'instance, et la commande est refusée. Playwright en hébergement commun : connexion, isolation, console et tableaux de bord, 26 réussis.

#### Étape 2 — Accès à la console (1,5 j)

- `php index.php plateforme mot_de_passe` : définit ou remplace l'empreinte, sans écho.
- Connexion, déconnexion ; session PHP native dans `plateforme/sessions/`, cookie au nom distinct, sans `Domain`, `Secure`, `HttpOnly`, `SameSite=Strict`, identifiant régénéré, expiration après inactivité et durée maximale.
- Échecs comptés par adresse dans `plateforme/securite/`, blocage temporaire à délai croissant, annoncé à l'écran.
- Jeton de formulaire lié à la session pour toute action, POST obligatoire ; journal des connexions, échecs et actions dans `plateforme/logs/`.

**Résultat (2026-12-11).**
- Bibliothèque `Console_acces`, qui range tout dans `plateforme/` : mot de passe, compteurs d'échecs, session, jeton, journal.
- `php index.php plateforme mot_de_passe` :
  - saisie double sans écho au terminal, ou lecture sur l'entrée standard, jamais sur la ligne de commande ;
  - 12 caractères au moins ; empreinte écrite par `Plateforme_clubs::modifier_plateforme`, qui valide le fichier avant de le remplacer ;
  - inscrite au journal.
- Connexion par mot de passe seul, sans récupération par email ; message explicite quand aucun mot de passe n'est défini.
- Session PHP native dans `plateforme/sessions/` :
  - cookie `gvv_console`, sans `Domain`, `HttpOnly`, `SameSite=Strict`, `Secure` en HTTPS ;
  - identifiant et jeton régénérés à la connexion ;
  - expiration après 30 minutes d'inactivité et 8 heures au plus.
- Blocage par adresse IP, compté dans `plateforme/securite/` : à partir de 5 échecs, une minute, doublée à chaque nouvel échec jusqu'à une heure ; échecs oubliés après une connexion réussie ou un jour sans échec ; délai annoncé à l'écran.
- Actions en POST avec le jeton de la session, en plus du jeton CSRF commun à GVV ; sinon refus en 403, avec un message.
- En-têtes `no-store` et interdiction de l'affichage dans un cadre.
- Journal `plateforme/logs/console.log`, une entrée JSON par connexion, échec, blocage, refus ou action.
- Tests :
  - 6 tests PHPUnit (`ConsoleAccesTest`) ;
  - spec `multi-clubs-console`, 7 tests : connexion et déconnexion, session et compte de club sans effet sur la console, action hors formulaire refusée, blocage visible. La spec définit son propre mot de passe tiré au hasard, puis rétablit les réglages et les compteurs.
- Suites PHPUnit complètes vertes : 2 585 tests.
- Constat : un fichier de la plateforme réécrit en ligne de commande n'est vu par le serveur web qu'après la revalidation de son cache PHP (2 secondes sur gvv.net). Sur un serveur où `opcache.validate_timestamps` est désactivé, il faudrait recharger PHP-FPM. Cela vaut aussi pour l'index des adresses du lot 3, et sera à documenter à l'étape 8.

#### Étape 3 — Registre des clubs (1 j)

- Bibliothèque du registre : liste et lecture des clubs, écriture atomique d'une déclaration sous verrou, régénération de l'index dans la même opération, refus d'une adresse déjà prise ou d'un identifiant invalide ou réservé.
- Changement d'adresses, désactivation, réactivation.
- Commandes : `php index.php plateforme clubs` (liste), `… club <id> desactiver|activer|adresses …`.

**Résultat (2026-12-11).**
- Bibliothèque `Registre_clubs` : liste des clubs (une déclaration illisible y figure avec son erreur), lecture, écriture d'une déclaration, désactivation, réactivation, changement d'adresses, régénération de l'index.
- Chaque écriture se fait sous le verrou du registre (`plateforme/registre.lock`) :
  - l'index est calculé avec la nouvelle déclaration avant toute écriture (`Plateforme_clubs::construire_index` accepte une déclaration pas encore écrite) ;
  - la déclaration puis l'index sont remplacés de façon atomique, en 0640 ;
  - si l'index ne peut pas être écrit, la déclaration reprend son état précédent.
- Refus sans rien écrire : identifiant invalide ou réservé, club non déclaré, déclaration invalide, adresse déjà prise par un autre club ou par la console, autre déclaration illisible.
- Un club désactivé garde ses adresses dans l'index : elles répondent 503. Une adresse principale donnée comme simple nom d'hôte garde le protocole actuel.
- Commandes, journalisées dans `plateforme/logs/console.log` :
  - `php index.php plateforme clubs` ;
  - `… club <id>` : détail, sans secret ;
  - `… club <id> desactiver|activer|adresses <principale> [<secondaire> …]`.
  Les adresses sont lues telles que saisies, sans passer par le découpage en segments du routeur.
- `bin/gvv_index_adresses.php` écrit l'index sous le même verrou. Guide d'exploitation §3 et §4 mis à jour.
- Tests :
  - 8 tests PHPUnit (`RegistreClubsTest`), sur une racine temporaire ;
  - spec `multi-clubs-registre`, 2 tests sur le second club de gvv.net : désactivé, il répond 503 et le premier reste servi, puis il revient après réactivation ; l'adresse du premier club lui est refusée. Les déclarations et l'index sont rétablis à l'identique.
- Suites PHPUnit complètes vertes : 2 593 tests, en hébergement commun. Playwright : console, registre, isolation et connexion, 22 réussis.

#### Étape 4 — Base fournie par l'opérateur (0,5 j)

- Vérification d'une base indiquée pour un nouveau club, quelle que soit la façon dont elle a été créée (panneau Hestia, MySQL ou MariaDB à la main) : accès complet, connexion possible, son utilisateur ne voit aucune autre base, base vide.
- Refus explicite, avec la raison, sans révéler le mot de passe.

**Résultat (2026-12-12).**
- Décision du §6.2 revue : GVV ne crée ni ne supprime les bases. Le provisionneur MySQL (compte de provisionnement, procédures stockées limitées au préfixe des clubs) a été écrit puis retiré avant tout commit ; la clé `provisionneur` de `plateforme.php` est supprimée.
- Bibliothèque `Base_club`, chargeable avant CodeIgniter : `verifier_nouvelle()` se connecte sans choisir la base, puis applique les règles d'acceptation (`erreurs_acces()`, `erreurs_base()`) à ce que l'utilisateur voit. Elle sera appelée par l'ajout d'un club (étape 5).
- PRD (EF19, EF20, hors périmètre, décisions), conception §2, §3, §7, §8, §12, §13 et les diagrammes des composants et de l'ajout d'un club mis à jour.
- Tests :
  - 5 tests PHPUnit (`BaseClubTest`) : base vide et réservée acceptée ; refus d'une base partagée, non vide, inaccessible, ou d'un accès incomplet ;
  - 2 tests MySQL (`BaseClubMysqlTest`), en lecture seule : la base d'un club en service est refusée parce qu'elle n'est pas vide ; un mot de passe faux est refusé sans apparaître dans le message.
- Suites PHPUnit complètes vertes en hébergement commun : 2 602 tests.

#### Étape 5 — Ajout d'un club (1,5 j)

- Séquence : identifiant et adresses contrôlés, accès à la base saisis par l'opérateur et vérifiés (`Base_club`), `gvv_init.sql` chargé (refus s'il n'est pas au niveau du code), comptes de test retirés, répertoires du club, configuration propre et clés générées (clé de session, clés de données), premier administrateur, déclaration active, index.
- Création du premier administrateur commune avec l'assistant d'installation, sortie dans une bibliothèque partagée.
- Échec à une étape : tout ce qui a été créé est défait (tables chargées, la base fournie redevenant vide ; répertoire du club), et rien n'est déclaré ; l'opérateur peut recommencer avec la même base.
- Console et `php index.php plateforme club <id> ajouter …`.

**Résultat (2026-12-12).**
- Bibliothèque `Ajout_club`, chargeable avant CodeIgniter : `erreurs()` contrôle toute la saisie sans rien écrire ni se connecter (identifiant et répertoire libres, adresses libres et distinctes de celle de la console, sigle et nom, accès à la base, premier administrateur, schéma initial au niveau du code) ; `ajouter()` vérifie la base (`Base_club`), puis crée le répertoire du club et sa configuration propre (`club.php`, `helloasso_crypto.php`, `agenda_google.php`), charge le schéma, contrôle le niveau de la base chargée, retire tous les comptes du schéma initial, crée le premier administrateur et déclare le club en dernier (`Registre_clubs::ecrire()`, index compris). Un échec défait le répertoire et vide la base.
- Niveau de migration et sel des mots de passe passés par le contrôleur, depuis la configuration commune lue par CodeIgniter : aucune bibliothèque ne désigne un fichier de configuration par son chemin.
- Bibliothèques partagées avec l'assistant d'installation : `Schema_initial` (niveau d'un fichier, chargement, vidage d'une base) et `Premier_administrateur` (contrôle de la saisie, empreinte compatible DX_Auth, retrait des comptes, création avec le rôle administrateur du club dans chaque section). L'assistant reçoit au passage ce rôle par section pour son administrateur ; sur une base vide, il retire désormais tous les comptes du schéma initial (testca, testbureau et testtresorier restaient, avec un mot de passe connu), et n'avertit plus des comptes de test qu'avec la base de test ou une base conservée. `Secret_box::contenu_fichier_cle()` fournit le fichier de clé de l'agenda.
- Ligne de commande : `php index.php plateforme club <id> ajouter` demande les valeurs une à une (mots de passe sans écho, mot de passe de l'administrateur confirmé), ou les lit ligne par ligne hors d'un terminal ; refus et ajouts inscrits au journal de la console. Libellés en français, anglais et néerlandais. L'écran de la console vient à l'étape 7.
- Guide d'exploitation (`hebergement_multi_clubs.md` §2) réécrit autour de la commande ; diagramme de l'ajout d'un club : déclaration écrite en dernier, sans statut intermédiaire.
- Base de test de l'ajout : `application/config/club_test.php` (modèle `club_test.example.php`, non suivi par git) décrit une base vide et une adresse de test servie par le site des clubs, préparées une fois à la main.
- Tests :
  - 5 tests PHPUnit (`AjoutClubTest`) : saisie complète acceptée ; adresse d'un autre club refusée sans rien écrire ; club déjà déclaré ou répertoire orphelin refusés ; erreurs de saisie signalées ensemble ; schéma initial en retard refusé ;
  - 2 tests PHPUnit (`PremierAdministrateurTest`) : contrôle de la saisie ; empreinte salée, vérifiable, sans le mot de passe en clair ;
  - 3 tests MySQL (`AjoutClubMysqlTest`) : la base d'un club en service est refusée ; avec la base de test, un club ajouté n'a que son administrateur, au bon niveau, avec son identité et ses clés, et un ajout interrompu ne laisse ni déclaration, ni répertoire, ni table ;
  - 1 test Playwright (`multi-clubs-ajout.spec.js`) : le premier administrateur d'un club ajouté se connecte à son adresse et voit le nom du club, un compte de test du schéma initial non ; le club est retiré à la fin ;
  - `installation-neuve.spec.js` vert avec l'assistant réécrit, et complété : après l'installation, le compte choisi est le seul de la base.
- Suites PHPUnit complètes vertes en hébergement commun : 2 612 tests. Les tests qui demandent la base de test sont ignorés tant qu'elle n'est pas préparée.

#### Étape 6 — Retrait d'un club (1 j)

- Désactivation, sauvegarde complète de la base et des fichiers dans le contexte du club.
- Archive de remise : sauvegardes du club, sa configuration et ses clés de données, version de GVV et niveau de sa base, procédure de déchiffrement des secrets en base avec `openssl`.
- Suppression des fichiers du club, seulement après confirmation explicite (saisie de l'identifiant du club) et une fois l'archive remise ; la base et son utilisateur, à supprimer par l'opérateur avec les outils de son serveur, lui sont indiqués.
- Console et ligne de commande.

#### Étape 7 — Écrans de la console (1 j)

- Liste des clubs : statut, adresses, niveau de la base ; formulaires d'ajout, de modification, de désactivation et de retrait ; journal consultable.
- Bootstrap 5, libellés dans les trois langues, résultat de chaque action annoncé.

**Avancement (2026-12-13).**
- Accueil de la console : tableau de tous les clubs déclarés (identifiant, statut, adresse principale en lien, adresses secondaires) et nombre de clubs actifs ; une déclaration invalide y figure avec sa cause. Test Playwright dans `multi-clubs-console.spec.js` : un second club désactivé pour le test y figure comme tel, puis sa déclaration et l'index sont rétablis.

#### Étape 8 — Déploiement et documentation (0,5 j)

- Guide d'exploitation (`doc/devops/hebergement_multi_clubs.md`) : adresse de la console comme alias du site, mot de passe, restriction facultative par le serveur web (Apache, nginx, modèle Hestia), alias et certificats, création de la base d'un club sous Hestia et à la main (MySQL / MariaDB).
- Outil `bin/gvvctl` : commandes de la plateforme sous un seul nom, aide en ligne, `gvvctl info` (installation, racine des données, plateforme, index des adresses).
- Intervention dans un club (EF47) : `gvvctl club <id> admin <identifiant>`.
- Comptes de test dans un club de recette : `create_test_users.sh` et `delete_test_users.sh` visent le club désigné par `GVV_TENANT`.

**Avancement (2026-12-13).**
- `bin/gvvctl` (`clubs`, `club`, `mot-de-passe`, `index`, `info`), présenté en tête du guide d'exploitation, dont les commandes passent par lui.
- `gvvctl club <id> admin <identifiant>` : crée un compte administrateur de toutes les sections, ou remplace seulement le mot de passe d'un compte existant et le débloque, avec un avertissement s'il n'est pas administrateur ; inscrit au journal. Guide §7 « Investiguer dans un club ». 2 tests MySQL (`AjoutClubMysqlTest`), ignorés tant que la base de test de l'ajout n'est pas préparée.
- `create_test_users.sh` retrouve sections et rôles par leur nom, crée les sections manquantes, s'arrête si un rôle manque, vérifie les connexions à l'adresse du club. Guide §8 « Comptes de test d'un club de recette ». Validé sur `essai`, puis comptes supprimés.
- Migration 189 : le schéma initial n'avait ni les rôles instructeur, mecano, rp, gestion_vd, pilote_vd, backup_db et pilote_rem, ni les métadonnées des rôles de base (migrations 042 à 091 jamais passées sur lui). Les rôles manquants sont ajoutés par leur nom, avec leur numéro de production, que du code utilise encore. Test `SchemaInitialNiveauTest`. Passée sur gvv2 (sans effet) et `essai`.
- Schéma initial sans aucun compte : comptes de connexion, rôles attribués, fiches de membre (dont des fiches gaulois sans compte, qui restaient dans les clubs créés à la main) et comptes 411 de test retirés de `install/gvv_init.sql`. Les comptes de test n'existent qu'après `create_test_users.sh` ; la suppression retire aussi le solde de départ d'`assurancetourix`. Test `SchemaInitialNiveauTest`. `essai` nettoyé.
- Reste : restriction par le serveur web, création de la base sous Hestia et à la main.

#### Étape 9 — Tests (1,5 j)

- Console (ENF4) : une session ou un compte de club n'ouvre pas la console ; une base de club restaurée n'y donne aucun accès ; blocage après échecs ; action refusée sans jeton.
- Registre sur une arborescence temporaire ; ajout et retrait de bout en bout sur gvv.net, avec un club créé pour le test et retiré à la fin, sur une base de test créée une fois à la main et rendue vide par le test.
- Restauration des fichiers sur un club créé pour le test (R10, R11) : remplacement réussi, copie de sécurité impossible, `uploads/` n'appartenant pas au serveur web.

#### Étape 10 — Non-régression, documentation, revue (0,5 j)

Suites complètes dans les deux modes ; PRD, conception et guide d'exploitation à jour ; `/code-review`.

#### Étape 11 — Administration et diagnostic d'un club sans statut de développeur (1,5 j)

Décision (2026-12-13) : le statut de développeur (`dev_users`) n'apporte pas de sécurité, puisqu'un administrateur du club l'obtient en prenant la session d'un développeur (`login_as`), et il prive un club hébergé d'outils de diagnostic légitimes. Il est supprimé ; l'administrateur du club le remplace, en instance comme en hébergement commun (EF16 révisée). Branche `feature/multitenant-autorisations`, avec la fin de l'ancien système d'autorisation (`2025_authorization_refactoring_plan.md`, phase 14).

- [x] Suppression de `dev_users` (réglage, paramètre, contrôle `is_dev_user()`) ; la section « Développement & Tests » du tableau de bord et le menu Dev sont réservés à l'administrateur du club : phpinfo, essais HelloAsso, email, SMS et rappel de réservation, prise de session d'un membre, vérifications de cohérence de la base, contrôle des soldes enregistrés, opérations one-shot (elles ne touchent que la base du club).
- [x] Corrections des données du club (fusion et renommage de membres, réouverture d'exercice, dates de gel, suppression d'un briefing passager) : administrateur du club dans les deux modes.
- [x] Outils qui agissent hors de la base du club, absents d'un club hébergé et réservés à l'administrateur en instance : génération et extraction de la base de test (écrivent dans le code commun), anonymisation de toute la base, couverture des tests, tableau de bord des tests, import OpenFlyers. Les contrôles sur un login écrit en dur disparaissent. `admin/spy` est supprimé.
- [x] Prise de session d'un membre : carte de la section « Développement & Tests », ouverte à l'administrateur du club ; la session d'un autre administrateur du club ne peut pas être prise.
- [x] Paramètres de niveau développeur : niveau administrateur du club ; l'onglet Système est donc visible dans un club hébergé. Réglages propres à chaque club, jamais hérités du fichier commun en hébergement commun : Google Agenda et Google Calendar (identifiants, secret, clé, jeton ; aucun club ne s'en sert aujourd'hui), secrets de déclenchement des tâches planifiées, SMS. L'heure des alarmes et le verrouillage du site restent hérités du fichier commun, qui en donne la valeur par défaut.
- [x] Guide d'exploitation : aucun secret dans l'environnement PHP du serveur, que phpinfo montre à l'administrateur de chaque club.
- [x] PRD (EF16), conception §7.

### 6.5 Validation et tests

| Test | Ce qu'il établit |
|---|---|
| Accès à la console | aucune session, aucun compte ni aucune restauration de club n'y donne accès ; mot de passe défini seulement en ligne de commande ; blocage temporaire visible après des échecs ; action refusée sans jeton ou par GET |
| Registre | écriture atomique, index toujours cohérent avec les déclarations ; adresse déjà prise refusée |
| Ajout | base partagée, non vide ou inaccessible refusée ; club joignable à son adresse, base au niveau du code, premier administrateur connecté, isolé des autres clubs ; échec en cours d'ajout sans reste |
| Retrait | adresse désactivée d'abord ; archive de remise complète ; rien n'est supprimé sans confirmation |
| Ligne de commande | mêmes opérations, mêmes refus |
| Instance | une instance indépendante n'a ni console ni registre, et fonctionne comme avant |

### 6.6 Critères de succès

- Sur gvv.net, l'opérateur ajoute un club depuis la console, l'administrateur du club s'y connecte, puis l'opérateur le retire, sans écrire de fichier à la main ni utiliser root : seule la base est créée et supprimée dans le panneau.
- Les tests d'accès à la console et d'isolation passent.
- Une instance indépendante fonctionne sans changement.

### 6.7 Risques

| Risque | Mitigation |
|---|---|
| Accès à la console obtenu par un club (EF18) | aucun chargement de club dans le contexte plateforme ; session hors de toute base ; tests ENF4 |
| Ajout interrompu laissant des tables ou une déclaration orphelines | séquence défaite à rebours en cas d'échec ; déclaration écrite en dernier |
| Retrait qui supprimerait avant la remise | suppression séparée, confirmée, après l'archive |
| Base fournie partagée avec un autre club, ou contenant déjà des données | vérification avant tout usage : connexion, aucune autre base visible, base vide (`Base_club`) |
| Écritures concurrentes du registre | verrou de fichier, écriture atomique |

---

## 7. Lots suivants (esquisse)

Contenu tiré de la note de conception. Chaque lot sera détaillé (état des lieux, étapes, tests, critères) au moment où il démarre.

### Lot 5 — Migrations, tâches planifiées et sauvegardes par club

- Orchestrateur multi-clubs : un processus par club, détection d'erreur à chaque requête, compte rendu par club hors de la base (§9, EF22 à EF26).
- Une entrée cron par tâche, passant par l'orchestrateur (§10, EF3).
- Sauvegardes et envoi hors site par club, rétention et surveillance par dossier (§10, EF29, EF30).
- Clé de sauvegarde par club et chiffrement des sauvegardes automatiques (§10, EF35 à EF37) ; écran de consultation et de téléchargement de la clé de sauvegarde par l'administrateur du club (§5, EF36).
- Clés de données (HelloAsso, Agenda) regroupées dans `cles_donnees.php` ; format 2 de la sauvegarde de la base : manifeste avec le club d'origine, confirmation explicite avant de restaurer la sauvegarde d'un autre club, répertoire de configuration du club, clés comprises, liste fermée d'entrées, compatibilité avec les versions qui ne connaissent que le format 1 ; anciennes sauvegardes acceptées (§5, EF44 à EF46, [format_sauvegarde.md](../design_notes/format_sauvegarde.md) §5). Utile aussi aux instances indépendantes.

### Lot 6 — Conversion d'une instance indépendante

- Script de conversion sans toucher à la base, reprise des sauvegardes hors site existantes (§11, CU8, EF34). Premier cas : Abbeville.

---

## 8. Suivi

### Lot 1

- [x] Étape 0 — ~~règle nginx `/backups/` en production~~ (fait, 2026-12-01) ; phrase secrète hors de la ligne de commande
- [x] Étape 1 — cadrage, colonnes à vérifier (§3.4.3), inventaire des tests. Couverture non mesurable sur le poste (Xdebug absent) : la référence est la suite complète verte
- [x] Étape 2 — `Gvv_storage`, `paths.php`, helpers, `log_path` (via `MY_Log`)
- [x] Étape 3 — lecteurs et écrivains des références, migration 187 (appliquée sur gvv.net le 2026-12-02 : 1006 références réécrites)
- [x] Étape 4 — `File_response`, vignettes par route, `attachment()` sans défaut, `generate_thumbnail` retirés, `preview()` durci, `allowed_types` sans `html`
- [x] Étape 5 — routes par champ des métadonnées (`membre/photo`, `membre/signature_image`, `attachments/file`, `configuration/file`)
- [x] Étape 6 — compta, procédures, cartes membres, images publiques
- [x] Étape 7 — journaux, veille, temporaires, chemins restants, garde-fou ; migration 188 (appliquée sur gvv.net le 2026-12-02 : 2 références de fonds de carte réécrites)
- [x] Étape 8 — non-régression dans les deux modes, Playwright, documentation, `/code-review` ; PR #121 fusionnée le 2026-12-04
- [x] Advisory mis à jour (`doc/security/exposition_directe_uploads.md` §11)

### Lot 2

- [x] Étape 0 — cadrage, vérifications sur gvv.net (§4.3)
- [x] Étape 1 — registre des opérations serveur, `php index.php operations`, alerte
- [x] Étape 2 — script de déplacement, `--dry-run`, `--rollback` : moteur `Gvv_storage_move` (testé sur arborescence temporaire, 9 tests), `bin/gvv_storage_move.php` (base, sauvegardes, contrôle en ligne). À blanc sur gvv.net le 2026-12-05 : 2 139 fichiers, 9,4 Go dont 9,1 Go de journaux, 181 références déjà introuvables en base
- [x] Étape 3 — répertoire de travail de la restauration dans `tmp/restore/` en mode racine de données (restaurations, imports de relevés et OpenFlyers)
- [x] Étape 4 — `php index.php paths <type>` ; `tools/gvv_paths.py` pour les sauvegardes Python ; `restore_media.sh` ; motif et journal sans dossier pour les scripts rclone (répertoire des sauvegardes du club) ; `BACKUP_DIR`, `UPLOADS_DIR` prioritaires, `GVV_PHP` pour choisir le PHP ; documentation des crontabs
- [x] Étape 5 — exécution sur gvv.net le 2026-12-06 : 2 037 fichiers déplacés sous `/var/lib/gvv/clubs/gvvnet`, 181 références introuvables avant comme après ; accès directs en 404 (`backups/` en 403 par son `.htaccess`, d'où le contrôle en ligne qui accepte 403), images publiques servies ; `--rollback` puis nouveau déplacement sans écart. Corrigés : tests et bootstraps de test qui supposaient fichiers et journaux dans le code (PHPUnit, helper Playwright `gvvPaths.js`), images du PDF des newsletters (TCPDF préfixait leur chemin par la racine web). Les specs qui écrivaient ou nettoyaient des fichiers à l'emplacement historique en laissaient dans la racine de données ; `forms-stamp-smoke` a ainsi supprimé le tampon global réel de gvv.net, restauré depuis sa source. Toutes passent par `gvvPaths.js`. Les specs de maintenance suppriment ce qu'elles créent (`maintenanceCleanup.js` : programmes, dossiers, opérations, documents et fichiers, équipements), restes existants purgés ; le mot de passe de la base est retiré des specs Playwright (`DB_CONFIG`). Après déplacement : PHPUnit vert avec les mêmes tests ignorés qu'avant ; Playwright 954 réussis, 1 échec dû à un programme de test laissé en base (corrigé depuis)
- [x] Étape 6 — secrets hors du dépôt, garde-fou des specs Playwright : mot de passe retiré des 8 fichiers suivis qui le contenaient (`.mcp.json` sorti du suivi, modèle `.mcp.example.json`) ; `PlaywrightGvvPathsTest` vert, et il signale les 13 specs fautives d'avant l'étape 5. Mot de passe MySQL de gvv.net non changé : machine de développement à un seul utilisateur, derrière un pare-feu (décision du 2026-12-09)
- [x] Étape 7 — non-régression, documentation, revue : fusion de `main`, PHPUnit vert après déplacement (2 535 tests, 0 échec) ; Playwright : sur 7 échecs de la suite complète, 6 non reproduits en exécution isolée, 1 corrigé (nettoyage de la spec de la veille, qui laissait ses dossiers d'édition) ; nettoyages des specs par `refPath()` (acceptation de documents, briefing passager, vols de découverte, bulletins de maintenance), restes de test supprimés de la racine de données (80 fichiers, 4 dossiers d'édition) ; import de la veille : un dossier de brouillon resté sur le disque est signalé comme tel. Revue de la PR #125 : bascule et mise en maintenance vérifiées, toute erreur avant la bascule arrête sans toucher aux sources, mot de passe de la base hors de la ligne de commande de la sauvegarde, erreurs d'une opération serveur rattrapées. PR #125 fusionnée le 2026-12-09. Advisory mis à jour (`doc/security/exposition_directe_uploads.md` §10, §12). Installation de référence déplacée le 2026-12-09 (racine dans le répertoire `private` du domaine, l'`open_basedir` du site n'autorisant pas `/var/lib/gvv` ; crontab et `autobackup.sh` corrigés) ; les autres installations, installation par installation

### Lot 3

- [x] Étape 0 — cadrage, décisions (§5.2), inventaire des accès à la configuration et des adresses (2026-12-10)
- [x] Étape 1 — contexte de club et résolveur, `GVV_TENANT` (2026-12-10)
- [x] Étape 2 — fichiers de la plateforme, régénération de l'index des adresses (2026-12-10)
- [x] Étape 3 — base, adresse principale et session par club (2026-12-10)
- [x] Étape 4 — configuration propre au club (2026-12-10)
- [x] Étape 5 — adresses produites par GVV (2026-12-10)
- [x] Étape 6 — fonctions système, installeur, opérations serveur (2026-12-10)
- [x] Étape 7 — durcissement : mot de passe de la base hors des lignes de commande, contrôle de connexion sans contournement (2026-12-10)
- [x] Étape 8 — tests d'isolation (2026-12-10)
- [x] Étape 9 — hébergement commun sur gvv.net (2026-12-10)
- [x] Étape 10 — messagerie propre à chaque club (2026-12-10)
- [x] Étape 11 — non-régression, documentation, revue (2026-12-11)

### Lot 4

- [x] Étape 0 — cadrage, décisions (§6.2), conception §7, §8 et §12 ; console.gvv.net en alias du site (2026-12-11)
- [x] Étape 1 — contexte plateforme (2026-12-11)
- [x] Étape 2 — accès à la console (2026-12-11)
- [x] Étape 3 — registre des clubs (2026-12-11)
- [x] Étape 4 — base fournie par l'opérateur : vérification (2026-12-12)
- [x] Étape 5 — ajout d'un club, en ligne de commande (2026-12-12)
- [ ] Étape 6 — retrait d'un club
- [ ] Étape 7 — écrans de la console
- [ ] Étape 8 — déploiement et documentation
- [ ] Étape 9 — tests
- [ ] Étape 10 — non-régression, documentation, revue
- [x] Étape 11 — administration et diagnostic d'un club sans statut de développeur (2026-12-13)

### Lots suivants

- [ ] Lot 5 — migrations, tâches planifiées et sauvegardes par club
- [ ] Lot 6 — conversion d'une instance indépendante
