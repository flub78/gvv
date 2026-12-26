# Conception détaillée : hébergement multi-clubs

*Statut : brouillon — 2026-11-30.*

Complète la [note de conception](multitenant_design.md), qui fait foi pour l'architecture. Les renvois « conception §N » désignent ses sections. PRD : [multitenant_prd.md](../prds/multitenant_prd.md).

## 1. Répertoires de travail hors de l'arborescence web

Cette section décrit comment sortir de la racine web les répertoires dans lesquels GVV écrit. Le mécanisme sert d'abord aux instances indépendantes. Il est conçu pour que l'hébergement commun n'ajoute qu'un identifiant de club dans le chemin.

Il prolonge le lot 1 du [plan multi-clubs](../plans/multitenant_plan.md), qui remplace les chemins écrits en dur par des helpers et les URL directes par des routes de contrôleur. Le lot 1 réalise les phases 1 à 3 du §1.6. La présente section ajoute l'indirection par le club, le déplacement physique et la migration des instances.

### 1.1 Situation actuelle

```
<code GVV>/                       dépôt git = racine web servie par Apache ou nginx
├── index.php
├── application/
│   ├── config/                   configuration (fichiers propres au club non suivis par git)
│   ├── logs/                     journaux CodeIgniter et HelloAsso (8 Go sur gvv.net)
│   └── storage/newsletter/       brouillons de la veille
├── uploads/                      fichiers déposés (≈ 200 Mo)
│   ├── attachments/              justificatifs comptables
│   ├── documents/                documents archivés : certificats médicaux, pièces d'identité
│   ├── photos/  signatures/      photos et signatures des membres
│   ├── forms_submissions/        réponses aux formulaires
│   ├── restore/                  transit des restaurations (SQL déchiffré)
│   └── configuration/ email_lists/ formation/ formulaires/ motd/
│       newsletters/ procedures/ reponses/ vols_decouverte/
├── backups/                      sauvegardes complètes de la base et des médias
├── tmp/                          fichiers temporaires
├── captcha/                      images de captcha (éphémères)
└── assets/images/                images publiques, dont deux propres au club :
                                  avion_mois_<année>.png, vd_carousel/
```

La protection repose aujourd'hui sur la configuration du serveur web :

* des `.htaccess` dans `uploads/`, `uploads/documents/`, `uploads/restore/`, `backups/` et `application/`. Ils sont ignorés par nginx ;
* une règle nginx ajoutée à la main en production, qui ne couvre pas encore `backups/` ([exposition_directe_uploads.md](../security/exposition_directe_uploads.md)).

Le code construit ses chemins de plusieurs façons, sans point central :

| Forme | Exemples |
|---|---|
| Relatif au répertoire courant | `'./uploads/documents/'`, `getcwd() . "/backups/"`, `getcwd() . "/../application/logs/"` |
| Relatif à la racine du code | `FCPATH . image_dir() . 'vd_carousel/'`, `APPPATH . 'storage/newsletter/'` |
| `/tmp` commun | `"/tmp/vol_decouverte_acs_" . $id . ".pdf"`, `sys_get_temp_dir()` |
| URL directe | `base_url() . 'uploads/' . $file['thumbnail']` |

Environ 115 fichiers de `application/` citent `uploads/`. Les chemins sont aussi **enregistrés en base**, sous trois formes :

| Forme enregistrée | Colonnes |
|---|---|
| `./uploads/…` | `attachments.file`, `attachments.file_backup`, `archived_documents.file_path`, `newsletters.pdf_path` |
| `uploads/…` | `form_submission_files.storage_path`, `vols_decouverte_looks.fond_recto_path`, `fond_verso_path` |
| Chemin absolu | `newsletters.draft_path` (`/var/www/html/…/application/storage/newsletter/…`) |
| Nom seul, répertoire implicite | `membres.photo`, `procedures.markdown_file`, `email_list_external.source_file` |

### 1.2 Avantages en termes de sécurité

1. **Protection par construction.** Un serveur web ne sert que ce qui se trouve sous sa racine. Un fichier situé ailleurs n'a pas d'URL. La protection ne dépend plus d'Apache, de nginx, de Hestia, de `AllowOverride` ni d'une règle oubliée lors d'une installation. Le cas de `backups/` en production, encore téléchargeable, ne peut plus se produire.
2. **Les contrôles d'accès ne peuvent plus être contournés.** Le seul chemin entre un fichier et un navigateur est un contrôleur qui vérifie les droits (EF10). Cela concerne les documents archivés, les justificatifs, les réponses aux formulaires, les sauvegardes et le SQL déchiffré en transit.
3. **Aucun fichier déposé n'est exécutable par URL.** Un fichier `.php` ou `.phtml` déposé sous la racine web peut être exécuté selon la configuration de PHP-FPM. Hors de la racine, il ne peut pas l'être. Un fichier HTML ne peut plus être rendu dans l'origine du site autrement que par le service de fichiers, qui force `Content-Disposition: attachment` pour tout ce qui n'est ni image ni PDF.
4. **Les journaux sortent de la zone servie.** Ils contiennent des données personnelles et, en mode debug, des requêtes complètes.
5. **Le code peut devenir non modifiable par le serveur web.** Une fois les données sorties, l'utilisateur PHP n'a plus besoin d'écrire dans l'arborescence du code. Une faille d'écriture de fichier ne peut alors plus modifier le code. L'`open_basedir` du pool PHP se limite à deux racines : le code et les données.
6. **Les déploiements ne touchent plus aux données.** `git pull`, `git clean`, rsync ou Ansible opèrent sur le code seulement. Les fichiers du club ne risquent plus d'être écrasés ou supprimés, et la sauvegarde des fichiers porte sur un seul répertoire.
7. **Chaque club a son propre répertoire.** C'est la condition de l'isolation des fichiers entre clubs (EF10). Les fichiers temporaires deviennent eux aussi propres au club. Aujourd'hui, `/tmp/vol_decouverte_acs_<id>.pdf` serait partagé entre deux clubs qui ont un bon de même numéro.

Limite : le déplacement ne protège pas d'une faille dans le code PHP lui-même, par exemple un paramètre `../` dans un contrôleur. Le service de fichiers vérifie donc que le chemin résolu reste sous la racine du type de fichier demandé (§1.4).

### 1.3 Arborescence cible

```
<code GVV>/                       racine web, en lecture seule pour le serveur web
├── index.php
├── application/
│   └── config/paths.php          pointeur vers la racine de données (non suivi par git)
├── assets/                       images communes à tous les clubs
├── captcha/                      inchangé : public, éphémère, sans donnée de club
└── system/  themes/ …

<racine de données>/              hors racine web, par exemple /var/lib/gvv
├── plateforme/                   uniquement en hébergement commun (conception §3)
└── clubs/<club>/
    ├── config/                   ex-application/config/ propre au club (conception §5)
    ├── uploads/                  mêmes sous-répertoires qu'aujourd'hui, sauf restore/
    ├── backups/                  ex-backups/
    ├── storage/                  ex-application/storage/ (veille)
    ├── public/                   ex-images propres au club dans assets/images/
    ├── tmp/                      fichiers temporaires du club, dont restore/ (ex-uploads/restore/)
    └── logs/                     ex-application/logs/
```

| Type | Contenu | Servi au navigateur |
|---|---|---|
| `uploads` | fichiers déposés | par le contrôleur du module, après contrôle des droits |
| `backups` | sauvegardes | téléchargement réservé aux administrateurs |
| `storage` | fichiers de travail des modules | par le contrôleur du module |
| `public` | images publiques du club | par un contrôleur sans authentification, limité à ce type |
| `tmp` | fichiers temporaires | jamais |
| `logs` | journaux | jamais (lecture dans l'écran d'administration) |
| `config` | configuration du club | jamais |

Restent communs à tous les clubs, dans le code : `captcha/` et le cache de phpqrcode, qui ne contiennent aucune donnée de club.

**Une instance indépendante utilise la même arborescence avec un seul club.** Son passage en hébergement commun (conception §11) se réduit alors à créer `plateforme/` : les fichiers du club sont déjà au bon endroit.

### 1.4 Mécanisme : indirection par l'identifiant du club

**Le pointeur.** `application/config/paths.php` est un fichier PHP non suivi par git, lu par le résolveur de club avant CodeIgniter. Il ne contient que des chemins, jamais de secret.

```php
<?php
// Instance indépendante, fichiers hors racine web
return array(
    'data_root' => '/var/lib/gvv',
    'club'      => 'abbeville',  // absent en hébergement commun : le club vient de l'adresse
);
```

| Situation | `paths.php` | Origine du club |
|---|---|---|
| Instance historique (EF32) | absent | aucune : emplacements historiques |
| Instance indépendante hors racine web | `data_root` + `club` | le fichier |
| Hébergement commun | `data_root` seul | index des adresses (web) ou `GVV_TENANT` (ligne de commande) |

C'est le seul réglage de l'emplacement des fichiers : aucune option de `config.php` ne le double.

**Le stockage.** Une classe `Gvv_storage`, chargée avant CodeIgniter comme le contexte, est la seule à connaître l'arborescence. Elle fournit deux opérations :

* `chemin(type, relatif)` : construit le chemin absolu à partir du contexte ;
* `resoudre(type, référence)` : convertit une référence lue en base en chemin absolu vérifié.

| Mode | `chemin('uploads', 'documents/x.pdf')` |
|---|---|
| Historique | `<code>/uploads/documents/x.pdf` |
| Racine de données | `<racine>/clubs/<club>/uploads/documents/x.pdf` |

En mode historique, chaque type est associé à son emplacement actuel : `uploads/`, `backups/`, `application/storage/`, `application/logs/`, `assets/images/`, `application/config/`. Le mode historique produit donc exactement les chemins d'aujourd'hui, à une exception près : le type `tmp` y est le répertoire temporaire du système, et non `tmp/` sous la racine du code, qui est servi par le web. Aucune route n'envoie un fichier du type `tmp`, où qu'il soit rangé.

**Règles de sûreté.**

* L'identifiant du club suit le format `^[a-z0-9][a-z0-9-]{0,31}$`. Il vient du pointeur, du registre ou de `GVV_TENANT` validé contre le registre, jamais directement de l'en-tête `Host`.
* Les types sont une liste fermée. Un type inconnu provoque une erreur.
* Un chemin relatif contenant `..`, un octet nul ou commençant par `/` est refusé.
* `resoudre()` applique `realpath()` et vérifie que le résultat est sous la racine du type. Un lien symbolique qui sort de cette racine est refusé.
* Les répertoires sont créés en `02770` (groupe du serveur web, bit setgid) pour rester gérables par les comptes de maintenance et les tests.

**Les helpers.** Le code de l'application n'appelle pas la classe directement mais des helpers courts, dont les deux premiers sont ceux du lot 1 : `gvv_upload_path()`, `gvv_backup_path()`, `gvv_storage_path()`, `gvv_public_path()`, `gvv_tmp_path()`, `gvv_log_path()`. La journalisation (`MY_Log`) prend son répertoire dans le stockage quand `log_path` est vide : `config.php` n'est pas versionné et ne peut pas porter ce choix. `helloasso_log_file` et `newsletter_storage_path` deviennent des chemins relatifs au type `logs` ou `storage`.

**Les références enregistrées en base.** La forme canonique est relative à la racine du type : `documents/pilots/x/medical/y.pdf` pour le type `uploads`. Toute nouvelle écriture enregistre cette forme. `resoudre()` accepte en plus, de façon permanente, les formes historiques : `./uploads/…`, `uploads/…` et un chemin absolu contenant `/uploads/` ou `/application/storage/`. Elles restent acceptées après la migration des données (§1.6) parce qu'une sauvegarde ancienne restaurée les réintroduit.

**Le service de fichiers.** C'est la brique `File_response` du lot 1. Elle est l'unique chemin entre un fichier et le navigateur, et le contrôleur l'appelle après avoir vérifié les droits ([diagramme](diagrams/multitenant_stockage.puml)).

![Stockage](diagrams/multitenant_stockage.png)

*Conventions des diagrammes : [PlantUML dans GVV](../development/plantuml_conventions.md#séquence).*

**Compatibilité avec l'hébergement commun.** D'un club à l'autre, seul l'identifiant change dans le chemin. Le code de l'application ne connaît ni la racine ni l'identifiant. Deux évolutions possibles n'auraient d'effet que dans `Gvv_storage` :

* placer un club sur un autre disque, par une clé facultative `storage_root` dans `club_plateforme.php` ;
* calculer l'espace occupé par club pour un quota : c'est la taille de `clubs/<club>/`.

Toute opération en ligne de commande (cron, migration, sauvegarde) s'exécute avec `GVV_TENANT` et obtient donc les chemins de son club (conception §9 et §10).

### 1.5 Exemples avant / après

**Sauvegarde de la base** (`libraries/Database.php`). Le chemin dépendait du répertoire courant, qui diffère entre le web et la ligne de commande.

```php
// Avant
$dirname = getcwd() . "/backups/";
if (!file_exists($dirname)) {
    mkdir($dirname, 0777, true);
}

// Après
$dirname = gvv_backup_path();          // créé en 02770 par le stockage
```

**Document archivé** (`controllers/archived_documents.php`).

```php
// Avant : chemin relatif au répertoire courant, enregistré tel quel en base
private function _get_storage_path($document_type, $pilot_login, $section_id = null) {
    $base = './uploads/documents/';
    ...
    return $base . 'pilots/' . $pilot_login . '/' . $document_type['code'] . '/';
}
// file_path = './uploads/documents/pilots/x/medical/1771758612_y.gif'

// Après : référence relative en base, chemin absolu calculé au moment de l'accès
private function _get_storage_ref($document_type, $pilot_login, $section_id = null) {
    $base = 'documents/';
    ...
    return $base . 'pilots/' . $pilot_login . '/' . $document_type['code'] . '/';
}
// écriture : $this->upload->initialize(array('upload_path' => gvv_upload_path($ref), ...));
// file_path = 'documents/pilots/x/medical/1771758612_y.gif'
// lecture   : $this->file_response->send('uploads', $doc['file_path']);
```

**Vignette d'une procédure** (`views/procedures/bs_view.php`).

```php
<!-- Avant : URL directe, aucun contrôle d'accès -->
<img src="<?= base_url() ?>uploads/<?= $file['thumbnail'] ?>">

<!-- Après : route du module, mêmes droits que la consultation de la procédure -->
<img src="<?= site_url('procedures/attachment_view/' . $procedure['id'] . '/thumb/' . rawurlencode($file['name'])) ?>">
```

**Fichier temporaire** (`controllers/vols_decouverte.php`).

```php
// Avant : /tmp commun, collision possible entre deux clubs
$temp_file = "/tmp/vol_decouverte_acs_" . $id . ".pdf";

// Après
$temp_file = gvv_tmp_path('vol_decouverte_acs_' . $id . '_' . uniqid() . '.pdf');
```

### 1.6 Migration

La migration est découpée en phases livrables séparément. Les phases 1 à 3 ne déplacent aucun fichier et sont déployées partout. La phase 4 est faite instance par instance, au moment choisi par l'opérateur.

| Phase | Contenu | Effet visible |
|---|---|---|
| 1. Stockage | `Gvv_storage`, helpers, `paths.php` facultatif. Remplacement de tous les chemins écrits en dur, y compris `getcwd()`, `/tmp` et `application/logs` | aucun : le mode historique produit les mêmes chemins |
| 2. Service de fichiers | Plus aucune URL directe vers `uploads/` ou `assets/images/` propre au club. Contrôleur `public` pour les images publiques | aucun, sauf les vignettes de documents archivés qui s'affichent de nouveau |
| 3. Références en base | Migration CodeIgniter qui réécrit les colonnes du §1.1 en forme canonique. Sa descente rétablit le préfixe `./uploads/` ou `uploads/` d'origine | aucun |
| 4. Déplacement physique | Opération serveur `stockage_hors_racine_web` (conception §14) : script de déplacement, puis écriture de `paths.php` | les fichiers n'ont plus d'URL |
| 5. Scripts externes | Les scripts hors application obtiennent les chemins du club | aucun |

**Phase 3, données.** La réécriture ne concerne que les valeurs reconnues ; les autres sont laissées telles quelles et listées dans le compte rendu. Les chemins absolus de `newsletters.draft_path` sont ramenés à la partie qui suit `application/storage/newsletter/`.

**Phase 4, script de déplacement** (`bin/gvv_storage_move.php --root=<racine> --club=<id> [--dry-run]`, idempotent) :

1. **Contrôles préalables.** La racine n'est pas sous la racine web (comparaison des `realpath`). Le groupe du serveur web peut y écrire. Elle est dans l'`open_basedir` du pool PHP. L'espace libre dépasse la taille à déplacer. Aucun `paths.php` n'existe déjà avec une autre racine.
2. **Arrêt des écritures.** Page de maintenance et suspension des crons de l'instance.
3. **Sauvegarde complète** de la base et des médias par le mécanisme existant.
4. **Inventaire avant** : nombre de fichiers et somme de contrôle par type ; nombre de références en base qui ne pointent sur aucun fichier (elles peuvent déjà exister et ne sont pas des régressions).
5. **Copie** des répertoires du §1.1 vers ceux du §1.3, toujours par copie vérifiée, même sur un seul système de fichiers : la source reste intacte jusqu'à la bascule, et un arrêt ne laisse rien à réparer. `uploads/restore/` va dans `tmp/restore/`. Les journaux anciens peuvent être compressés ou laissés à la rotation.
6. **Inventaire après**, comparé à l'inventaire avant : mêmes nombres, mêmes sommes, même nombre de références introuvables. Toute différence arrête le script avant l'étape 7.
7. **Bascule** : écriture atomique de `paths.php` (fichier temporaire puis `rename()`), puis vidage de l'OPcache. Les sources inchangées depuis leur copie sont alors supprimées ; un journal qui a grandi entre-temps reçoit sa fin dans la copie, tout autre fichier modifié reste en place et est signalé.
8. **Contrôle en ligne** : une requête de chaque type de fichier par le service de fichiers, et un accès direct `GET /uploads/…` qui doit répondre 404.
9. **Reprise** des crons et levée de la maintenance.

Retour arrière : le même script avec `--rollback` supprime `paths.php` et replace les répertoires. Grâce à la phase 3 et à l'acceptation des formes historiques, aucune donnée en base n'a besoin d'être modifiée dans un sens ou dans l'autre.

Les règles `.htaccess` et nginx actuelles sont conservées : elles ne protègent plus rien, mais ne gênent pas.

**Phase 5, scripts externes.** `tools/autobackup.py`, `tools/autobackup_media.py`, `tools/rclone_offsite_upload.sh`, `bin/restore_media.sh`, `bin/forms-push.sh`, `scripts/cleanup_temp_attachments.php`, `scripts/batch_compress_attachments.py`, `install/install.sh`, `install_local_gvv.sh`, `update_gvv.sh` et `ansible/deploy.yml` obtiennent les chemins par une commande `php index.php paths <type>`, exécutée avec `GVV_TENANT`. Ils n'en calculent plus eux-mêmes. La restauration des médias accepte les archives produites avant et après le déplacement.

**Instances indépendantes.** Le déplacement s'applique à elles aussi (EF38). Il leur est proposé comme opération serveur de sécurité, signalée jusqu'à ce qu'elle soit faite. Il reste facultatif : sans `paths.php`, rien ne change (EF32, EF40).

**gvv.net.** Le dépôt de développement est la racine web de gvv.net. La racine de données de gvv.net est donc distincte du dépôt, et les tests PHPUnit, qui partagent la base, utilisent le même `paths.php`.

### 1.7 Tests de non-régression

**Nouveaux tests.**

| Test | Ce qu'il établit |
|---|---|
| Stockage, mode historique | Pour chaque type, le chemin est identique à celui d'avant la phase 1 |
| Stockage, racine de données | Les chemins sont sous `<racine>/clubs/<club>/<type>/` |
| Stockage, refus | Identifiant de club invalide, type inconnu, `..`, chemin absolu, lien symbolique sortant : refusés |
| Résolution des références | Chaque forme historique observée en base et la forme canonique désignent le même fichier |
| Isolation entre clubs | Dans le contexte d'un club, aucune référence ne résout vers le répertoire d'un autre club |
| Migration des références | Montée puis descente : les colonnes reprennent exactement leurs valeurs d'origine ; données sauvegardées et restaurées dans le test |
| Script de déplacement | Sur une arborescence de test temporaire : `--dry-run` ne change rien ; déplacement complet ; deuxième exécution sans effet ; `--rollback` rétablit l'état initial |
| Garde-fou | Plus aucun `'./uploads/'`, `getcwd()` suivi d'un répertoire de travail, `/tmp/` ou `sys_get_temp_dir()` écrit en dur, `application/logs` ni `base_url()` vers `uploads/` dans `application/`, hors tests et migrations ; aucun envoi d'un fichier du type `tmp` ; `Content-Disposition` émis seulement par `File_response` et des fonctions nommées qui produisent un document à la volée |
| Playwright, accès direct | Après déplacement, `GET /uploads/documents/…` et `GET /backups/…` répondent 404 |
| Playwright, ligne de commande | Une tâche planifiée lancée avec `GVV_TENANT` écrit son journal dans le répertoire de son club |

**Tests existants à exécuter.** Toute la suite est exécutée deux fois : en mode historique (sans `paths.php`), puis avec une racine de données temporaire. Les tests suivants touchent directement aux fichiers et sont à surveiller en priorité :

* PHPUnit : `FormsFileStorageTest`, `FormsFileStorageMigrationTest`, `FormsUploadSubmitTest`, `FormsSubmissionEditTest`, `FormsMultiPageSubmitTest`, `FormsStampTest`, `FormsPdfTemplateTest`, `FormsPublicPdfTemplateTest`, `AttachmentStorageFeatureTest`, `AttachmentsControllerTest`, `EcritureAttachmentDeletionTest`, `ArchivedDocumentsVisibilityTest`, `ArchivedDocumentsModelTest`, `ArchivedDocumentsMigrationTest`, `ArchivedDocumentsHolderAddressTest`, `AcceptanceSignaturesModelTest`, `ProceduresIntegrationTest`, `CartesMemberModelTest`, `FormationSeanceAttachmentsTest`, `ConfigurationModelTest`, `LogHelperTest`, `LogHelperIntegrationTest`, `RcloneOffsiteScriptsTest`, `DatabaseRestoreTest`, `FileRotatorTest` ;
* Playwright : `archived-documents-smoke`, `archived-documents-rotate-smoke`, `acceptance-from-archived-document-smoke`, `forms-file-storage-smoke`, `forms-stamp-smoke`, `vd-pdf-storage-smoke`, `cartes-membre-smoke`, `procedures-edit-markdown-smoke`, `newsletter-review-smoke`, `motd-security-smoke`, `briefing-passager-smoke`, `email-lists-import-phone-numbers`, `migration-test`, `all-pages-smoke`.

**Recette manuelle** sur gvv.net, puis sur une copie de chaque instance avant sa phase 4 : sauvegarde et restauration de la base et des médias, envoi hors site, dépôt et consultation d'un document archivé, d'un justificatif, d'une photo de membre, d'une réponse à un formulaire avec fichier, carrousel public des vols de découverte, image de l'avion du mois, lecture des journaux dans l'écran d'administration.

Les tests qui écrivent des fichiers créent leur propre racine temporaire et la suppriment, y compris en cas d'échec.
