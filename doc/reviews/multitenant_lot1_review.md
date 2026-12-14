# Revue de code — multi-clubs, lot 1 (stockage centralisé)

- **Périmètre** : branche `feature/multitenant-lot1-stockage` par rapport à `main` (113 fichiers d'`application/`, `scripts/`, `bin/`), plus les modifications non commitées de l'étape 8.
- **Date** : 2026-12-02
- **Référence** : [plan multi-clubs](../plans/multitenant_plan.md) §3, [conception détaillée](../design_notes/multitenant_detailed_design.md) §1.4.
- **Lu en entier** : `Gvv_storage`, `gvv_paths_helper`, `File_response`, `Restore_workdir`, `Migration_references_fichiers` et les migrations 187-188, `public_files`, le helper `attachment()`, `crypto_helper` (chiffrement). Diff relu pour `admin.php`, `Database.php`, `archived_documents.php`. Recherche transversale des lecteurs de références de fichiers et des envois de fichiers.

## Synthèse

L'architecture tient : un seul point connaît l'arborescence, les références en base sont relatives, et les deux modes (historique, racine de données) passent la suite complète. La revue a trouvé **une régression fonctionnelle** (fond des bons VD), **un oubli du périmètre** (`Forms_file_storage`) et **un angle mort du garde-fou** (envois de fichiers sans `Content-Disposition`), tous trois corrigés. Les droits des répertoires créés (R4) sont décidés, avec une suite au lot 2 ; restent des points mineurs ou antérieurs au lot.

Trois défauts trouvés pendant les vérifications de l'étape 8 sont déjà corrigés (§ Corrigés).

## Problèmes, par criticité décroissante

### R1 — Fond des bons de vol de découverte ignoré après la migration 188 · régression · important

`configuration_model::get_file()` renvoie la valeur brute de `configuration.file`. Ses deux appelants testent `file_exists()` sur cette valeur, relative au répertoire courant :

- `controllers/vols_decouverte.php:1134` ;
- `controllers/paiements_en_ligne.php:2207`.

Depuis l'étape 7 (écriture canonique) et la migration 188, la valeur est `configuration/vd.background_image.jpg` : `file_exists()` échoue, et le bon est produit avec l'image par défaut au lieu du fond choisi par le club. Invisible sur gvv.net, où aucun fond n'est configuré.

**Corrigé** : `get_file()` renvoie le chemin résolu par `gvv_file_path('uploads', …)`, ou `null` si le fichier manque ; test `ConfigurationModelMySqlTest::testGetFile_ResolvesCurrentAndHistoricReferences` (formes actuelle et ancienne, fichier absent).

### R2 — `Forms_file_storage` écrit encore sous la racine du code · oubli du périmètre · important

`libraries/Forms_file_storage.php:18` : `rtrim(FCPATH, '/') . '/uploads/formulaires'`. En mode racine de données, le contenu des formulaires (pages, images, modèles PDF, tampons) resterait sous la racine web, séparé des autres fichiers du club. Le garde-fou ne reconnaît pas cette forme (`rtrim(FCPATH…) . '/uploads…'`).

**Corrigé** : répertoire obtenu de `Gvv_storage` ; `FormsFileStorageTest` reçoit un répertoire temporaire par paramètre au lieu de redéfinir `FCPATH`. Le motif du garde-fou couvre toute ligne où `FCPATH` précède `uploads` (vérifié sur l'ancien code). Reste hors de l'application : `bin/forms-push.sh` (outil de déploiement des formulaires) vise `uploads/formulaires` en dur, à reprendre au déplacement physique (lot 2).

### R3 — Envois de fichiers hors de `File_response` non détectés · garde-fou · important

Le garde-fou ne repère que les en-têtes `Content-Disposition`. D'autres envois de fichiers enregistrés lui échappent :

| Emplacement | Envoi |
|---|---|
| `controllers/archived_documents.php:1050` (`download`) | `force_download(…, file_get_contents($file))` : fichier entier en mémoire, type deviné par l'extension, sans `nosniff` |
| `controllers/acceptance_admin.php:710` | idem pour le PDF d'un élément à accepter |
| `controllers/forms_public.php:762, 793, 840` | `header('Content-Type')` + `readfile()` (images et modèle PDF des formulaires, contrôle de confinement par `strpos` sans `/` final) |

**Corrigé** : les cinq envois passent par `File_response` (pièce jointe pour les deux téléchargements, comme avant) ; `Forms_file_storage::reference()` donne la référence d'un fichier de formulaire, et `File_response` en vérifie le chemin réel. Le garde-fou détecte aussi `readfile`, `fpassthru` et `force_download` ; les huit exports produits à la volée (CSV, JSON, zip de formulaire, sauvegarde de la base) sont nommés dans ses exceptions.

### R4 — Répertoires créés en `02770` illisibles hors du groupe · décidé · faible

`Gvv_storage::DIR_MODE = 02770`. Un répertoire créé par un processus dont le groupe n'est pas celui du serveur web, sous un parent sans bit setgid, devient illisible pour le serveur web. Constaté pendant l'étape 8 avec `assets/images/` (type `public` en mode historique), dont un test créait un sous-répertoire. Avant le lot, les répertoires étaient créés en `0755` ou `0777`.

`Gvv_storage` ne crée un répertoire que s'il manque. Hors du serveur web, seuls passent par lui :

- les tâches planifiées en ligne de commande (`reservation_scheduler cron`, `agenda_google_traitement cron`) : répertoire des journaux, et en mode racine de données celui des temporaires ;
- `scripts/cleanup_temp_attachments.php` : `uploads/attachments/temp/` ;
- les tests et outils de développement (PHPUnit, `bin/regen_fixtures.php`, `bin/gen_test_docs.php`).

Sur une instance en service, ces répertoires existent déjà, créés par l'installation ou par le serveur web. Les scripts de sauvegarde, de restauration et de formulaires (`tools/autobackup*.py`, `bin/restore_media.sh`, `bin/forms-push.sh`, `bin/pdf_forms.py`, `scripts/batch_compress_attachments.py`) créent leurs répertoires eux-mêmes, avec les droits par défaut de leur utilisateur, comme avant le lot.

**Décision (2026-12-04)** : `02770` conservé, plus confidentiel entre clubs. La règle de groupe est reportée au lot 2 : l'opération serveur qui crée la racine de données lui donne le groupe du serveur web et le bit setgid, pour que tout répertoire créé dessous en hérite, et l'on vérifie alors en production l'utilisateur de php-fpm et celui de la crontab.

### R5 — Copies de sécurité des fichiers accumulées dans `backups/` · moyen (antérieur, déplacé)

`do_restore_media()` copie tout `uploads/` dans `backups/uploads_backup_<date>/` avant de le vider. Ces copies ne sont jamais purgées et n'apparaissent pas dans l'écran de restauration, qui ne liste que les fichiers. Avant le lot, elles étaient sous la racine du code, servies par le web : le lot les a mises à l'abri, sans régler l'accumulation (213 Mo par restauration sur gvv.net).

**Corrigé (décision du 2026-12-04)** : la copie est supprimée quand l'extraction réussit ; si elle échoue, la copie est conservée et le message d'erreur indique où elle se trouve, puisque `uploads/` a déjà été vidé. Vérifié par une restauration réelle dans une racine de données temporaire, en succès (copie supprimée, fichiers restaurés) et en échec (copie conservée, emplacement affiché).

### R6 — `remove_directory()` suit les liens symboliques imbriqués · faible (antérieur)

`admin.php::remove_directory()` descend dans un lien vers un répertoire (`is_dir()` est vrai pour un lien) et en supprime le contenu hors de `uploads/`. `_empty_uploads()` ne protège que le premier niveau. Les archives contenant un lien sont désormais refusées, ce qui limite le risque aux liens créés par un administrateur système.

**Corrigé** : un lien est supprimé, jamais suivi.

### R7 — Répertoire de travail partagé entre restauration et import OpenFlyers · faible

`openflyers.php` garde en session le chemin d'un fichier de `uploads/restore/`, relu à la requête suivante. Une restauration lancée entre-temps vide ce répertoire : l'import échoue avec « fichier introuvable ». À l'inverse, un import OpenFlyers vide le répertoire et supprime l'archive d'une restauration en cours. Usage concurrent improbable (mêmes administrateurs).

**Non corrigé (décision du 2026-12-04)** : aucun club n'utilise plus l'import OpenFlyers, qui sera déprécié ; le défaut disparaîtra avec lui.

### R8 — `attachment()` : repli sur `FCPATH` et URL non échappées · faible

`helpers/MY_html_helper.php:619` : si la référence ne se résout pas, le helper teste un chemin relatif à `FCPATH` ou absolu tel quel ; plus aucun appelant n'en a besoin (code mort). Lignes 626 et 635, `$url` est inséré sans `htmlspecialchars()` (les URL viennent de `site_url()`, risque faible). `svg` figure dans les extensions affichées en `<img>`, alors que `File_response` l'envoie en pièce jointe : image cassée.

**Corrigé** : le helper n'affiche que les fichiers déposés du club (une autre référence est signalée introuvable), échappe l'URL dans le lien et la vignette, et présente un SVG par une icône. Tests `MyHtmlHelperIntegrationTest::testAttachment_FileOutsideUploadsIsReportedMissing`, `testAttachment_EscapesUrl`, `testAttachment_SvgShownAsIcon` (en échec sur l'ancien code) ; les tests existants du helper créent leurs fichiers parmi les fichiers déposés.

### R9 — Détails · nit

- `File_response` : nom de fichier non ASCII transmis brut dans `filename=`. **Corrigé** : nom ASCII de repli plus `filename*=UTF-8''…` (RFC 6266) ; test `ArchivedDocumentsThumbnailAccessTest::testDownload_KeepsAccentedOriginalFilename`.
- `Gvv_storage::canonique()` : pour un chemin absolu d'une autre installation, la première occurrence de `/uploads/` est retenue (`/srv/uploads/gvv/uploads/x` → `gvv/uploads/x`). **Corrigé** : dernière occurrence retenue (GVV ne crée aucun sous-répertoire `uploads` dans ses types) ; test `GvvStorageTest::testResoudre_InstallationEtrangereSousUnRepertoireUploads`, en échec sur l'ancien code.
- `openssl_enc_run()` lit la sortie standard puis la sortie d'erreur l'une après l'autre : blocage possible si `openssl` écrivait plus de 64 Ko d'erreurs (improbable). **Corrigé** : sortie d'erreur redirigée dans le tube de la sortie standard, un seul flux lu ; test `CryptoHelperTest::testOpensslEncRun_WrongPassphraseReportsError` (message d'erreur toujours rapporté ; le blocage lui-même n'est pas reproductible en test).

### R10 — Restauration d'une archive de fichiers en échec si `uploads/` n'appartient pas au serveur web · moyen (antérieur)

La sauvegarde des fichiers archive `uploads/` par `tar … .` : l'archive contient l'entrée `./`. À l'extraction, `tar` veut redonner sa date à `uploads/` lui-même ; si ce répertoire n'appartient pas à l'utilisateur du serveur web, `tar` échoue (« Cannot utime: Operation not permitted », code 2) après avoir extrait les fichiers, et `PharData` échoue aussi sur `.`. La restauration est alors annoncée en échec alors que les fichiers sont en place. C'est le cas sur gvv.net, où `uploads/` appartient au développeur. Constaté pendant la vérification de R5 (racine de données temporaire, 2026-12-04).

**Corrigé** : extraction avec `--no-overwrite-dir` (les répertoires existants gardent leurs attributs), pour la restauration d'une archive envoyée comme pour celle d'une archive déjà sur le serveur. Vérifié par une restauration réelle d'une archive contenant `./`, `uploads/` appartenant au développeur : succès, fichiers en place, copie supprimée.

### R11 — Échec de la copie de sécurité non signalé avant une restauration des fichiers · moyen (revue de la PR #121)

Sans fusion, si la copie de `uploads/` dans `backups/` échouait (disque plein, droits), `uploads/` n'était pas vidé mais l'extraction avait lieu : le remplacement devenait une fusion sans que l'administrateur le sache. En cas d'échec de l'extraction, le message citait une copie partielle ou absente.

**Corrigé** : la restauration est annulée avant toute modification, la copie partielle supprimée, et le formulaire affiche la cause. Vérifié avec `backups/` non inscriptible : message d'annulation, fichiers en place intacts, archive non extraite.

**Test automatique reporté** (décision du 2026-12-04) : R10 et R11 ont été vérifiés à la main. Un test PHPUnit devrait aujourd'hui basculer tout gvv.net sur une racine de données temporaire ; il sera écrit quand le support multi-clubs permettra de créer facilement un club de test (plan, lot 4).

## Corrigés pendant l'étape 8

| Défaut | Correction |
|---|---|
| Descente de migration à travers 188 et 187 : erreur fatale « classe déjà déclarée » (CodeIgniter inclut chaque migration par `include`, et 188 chargeait 187) | mécanisme commun déplacé dans `libraries/Migration_references_fichiers.php` ; test `MigrationReferencesFichiersLoadTest` ; `migration-test.spec.js` (descente de 10 versions, remontée, restauration) passe |
| `Restore_workdir::vider()` supprimait `uploads/restore/.htaccess`, qui protège ce répertoire sous Apache | fichiers de protection conservés ; `RestoreWorkdirTest` complété |
| Journal du jour créé en `0644` par la suite de tests : le serveur web ne journalisait plus de la journée (antérieur au lot) | `integration_bootstrap.php` : `chmod 0666`, comme `CI_Log` |

## Suivi

- [x] R1 — fond des bons VD résolu par `gvv_file_path()`
- [x] R2 — `Forms_file_storage` par `gvv_upload_path()` ; motif du garde-fou étendu
- [x] R3 — envois restants par `File_response` ; garde-fou étendu à `readfile`/`force_download`
- [x] R4 — droits des répertoires : `02770` conservé ; groupe et setgid de la racine de données au lot 2
- [x] R5 — copie `uploads_backup_*` supprimée après une restauration réussie
- [x] R6 — `remove_directory()` sans suivre les liens
- [x] R7 — non corrigé : import OpenFlyers inutilisé, à déprécier
- [x] R8 — `attachment()` : repli retiré, URL échappées, `svg` retiré des images
- [x] R10 — restauration des fichiers sans toucher aux attributs de `uploads/` (`--no-overwrite-dir`)
- [x] R11 — restauration des fichiers annulée si la copie de sécurité échoue
- [x] R10/R11 — test automatique de la restauration des fichiers sur un club de test (lot 4, `multi-clubs-restauration.spec.js`, 2026-12-14)
- [x] R9 — détails : nom de fichier UTF-8, `canonique()` sur une installation étrangère, sorties d'`openssl_enc_run()`
