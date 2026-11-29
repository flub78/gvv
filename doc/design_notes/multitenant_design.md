# Conception : hébergement multi-clubs

*Statut : brouillon — 2026-11-28.*

PRD : [multitenant_prd.md](../prds/multitenant_prd.md). Les termes « instance indépendante », « instance historique », « club hébergé » et « opération serveur » sont définis dans son glossaire.

## 1. Principes

1. **Un seul chemin de code.** Chaque requête s'exécute avec un *contexte de club*, résolu avant le démarrage de CodeIgniter. Une instance indépendante est un contexte comme un autre, construit à partir des emplacements historiques. Le code de l'application ne sait pas s'il tourne en hébergement commun.
2. **Ce qui définit un club n'est pas dans ses données.** Adresses, accès à la base, clé de chiffrement, statut et chemins sont dans un fichier propre au club, hors de sa base et de ses sauvegardes. Ni une restauration ni un administrateur de club ne peut les modifier (EF13, EF14).
3. **L'isolation des bases repose sur MySQL.** Chaque club a son propre utilisateur MySQL, qui n'a de droits que sur sa base. Une sauvegarde piégée restaurée avec ces identifiants ne peut rien atteindre d'autre (EF13).
4. **Aucun fichier de club n'est servi directement par le web.** Les données sont hors de l'arborescence du code, et tout accès à un fichier passe par GVV (EF10).
5. **La plateforme de gestion des tenants n'est pas un club.** La console opérateur s'exécute dans un contexte « plateforme », sans base de club ni compte de club (EF16, EF18).

Limite assumée : tous les clubs tournent sous un même utilisateur système et un même pool PHP. Les clubs ne sont pas isolés au niveau du système, mais par GVV et par MySQL.

## 2. Vue d'ensemble

![Composants](diagrams/multitenant_composants.png)

*Conventions des diagrammes : [PlantUML dans GVV](../development/plantuml_conventions.md#composants).*

| Composant | Responsabilité |
|---|---|
| **Résolveur de club** | Avant CodeIgniter : trouve le club à partir de l'adresse (web) ou de `GVV_TENANT` (ligne de commande), redirige les adresses secondaires, refuse les adresses inconnues. |
| **Contexte de club** | Valeur immuable pour la requête : identifiant, adresse principale, accès à la base, clé de chiffrement, chemins de stockage et de configuration, type de contexte (club, plateforme, instance indépendante). Seule source de ces informations pour le reste du code. |
| **Registre des clubs** | Lecture et écriture des fichiers qui décrivent les clubs. Seuls la console et la ligne de commande y écrivent. |
| **Console opérateur** | Gestion des clubs et carte des migrations. Elle n'est disponible que dans le contexte plateforme. |
| **Orchestrateur multi-clubs** | Exécute une opération (migration, tâche planifiée, sauvegarde) pour un club ou pour tous, à raison d'un processus par club, et produit un compte rendu par club. |
| **Provisionneur** | Crée et supprime la base et l'utilisateur MySQL d'un club. Une implémentation par type de serveur (§8). |

## 3. Organisation des données

```
<code GVV>/                     dépôt git, racine web
<racine de données>/            hors racine web
├── plateforme/
│   ├── plateforme.php          authentification opérateur, adresse de la console,
│   │                           provisionneur et son secret, destination des sauvegardes
│   ├── adresses.php            index adresse → club, régénéré par le registre
│   ├── historique/<club>/      comptes rendus des migrations
│   ├── sessions/               sessions de la console
│   ├── securite/               compteurs d'échecs de connexion
│   └── logs/                   dont le journal des connexions et actions de l'opérateur
└── clubs/<club>/
    ├── club_plateforme.php     adresses, adresse principale, statut, accès à la base,
    │                           clé de chiffrement, destination des sauvegardes
    ├── config/                 fichiers de configuration propres au club
    ├── uploads/
    ├── backups/
    ├── storage/
    ├── public/
    ├── tmp/
    └── logs/
```

L'emplacement de la racine de données est indiqué par un fichier non suivi par git, dans le code (`application/config/paths.php`, §6.4). Si ce fichier est absent, GVV fonctionne en instance indépendante, avec les emplacements historiques (EF32). Le détail des répertoires d'un club est donné au §6.3.

Sur Hestia, la racine de données doit se trouver dans un chemin autorisé par l'`open_basedir` du pool PHP, par exemple `/home/<compte>/web/<domaine>/private/`.

## 4. Résolution d'une requête

![Résolution](diagrams/multitenant_resolution.png)

*Conventions des diagrammes : [PlantUML dans GVV](../development/plantuml_conventions.md#activité).*

* **Liste blanche.** L'en-tête `Host` n'est utilisé que pour être cherché dans l'index des adresses, et n'est jamais recopié dans une URL (EF8). L'index est un tableau PHP lu par `include`, ce qui n'ajoute aucune requête à la base (ENF1).
* **Adresse principale.** `base_url` est l'adresse principale du club, calculée dans `config.php` à partir du contexte, y compris en ligne de commande (EF2). Toute adresse secondaire est redirigée par une 301 avant le démarrage de CodeIgniter (EF5).
* **Session.** Les cookies sont limités à l'adresse exacte, sans `cookie_domain` partagé. La clé de chiffrement est propre au club, et les sessions sont stockées dans la base du club (EF11).
* **Code qui contourne `base_url`.** Ces usages sont à remplacer par le contexte : `curPageURL()` (`SERVER_NAME`) et la valeur de repli sur `HTTP_HOST` de `compta.php`.

## 5. Configuration propre au club

Les fichiers de configuration d'un club (`club.php`, `program.php`, `email.php`, `google.php`, `helloasso*.php`, `agenda_google.php`, `gvv_config.php`…) sont lus dans `clubs/<club>/config/` en priorité, sinon dans `application/config/`. `config.php` et `database.php`, lus par CodeIgniter avant tout le reste, prennent leurs valeurs propres au club dans le contexte. Les fichiers suivis par git ne gardent que des valeurs communes.

La configuration unifiée ([configuration_unifiee_design.md](configuration_unifiee_design.md)) écrit ses paramètres stockés dans des fichiers dans le répertoire de configuration du contexte, ce qui ne demande aucun changement de son modèle.

## 6. Répertoires de travail hors de l'arborescence web

Cette section décrit comment sortir de la racine web les répertoires dans lesquels GVV écrit. Le mécanisme sert d'abord aux instances indépendantes. Il est conçu pour que l'hébergement commun n'ajoute qu'un identifiant de club dans le chemin.

Il prolonge le lot 1 de [uploads_hors_webroot_lot1_plan.md](../plans/uploads_hors_webroot_lot1_plan.md), qui remplace les chemins écrits en dur par des helpers et les URL directes par des routes de contrôleur. Le lot 1 réalise les phases 1 à 3 du §6.6. La présente section ajoute l'indirection par le club, le déplacement physique et la migration des instances.

### 6.1 Situation actuelle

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

### 6.2 Avantages en termes de sécurité

1. **Protection par construction.** Un serveur web ne sert que ce qui se trouve sous sa racine. Un fichier situé ailleurs n'a pas d'URL. La protection ne dépend plus d'Apache, de nginx, de Hestia, de `AllowOverride` ni d'une règle oubliée lors d'une installation. Le cas de `backups/` en production, encore téléchargeable, ne peut plus se produire.
2. **Les contrôles d'accès ne peuvent plus être contournés.** Le seul chemin entre un fichier et un navigateur est un contrôleur qui vérifie les droits (EF10). Cela concerne les documents archivés, les justificatifs, les réponses aux formulaires, les sauvegardes et le SQL déchiffré en transit.
3. **Aucun fichier déposé n'est exécutable par URL.** Un fichier `.php` ou `.phtml` déposé sous la racine web peut être exécuté selon la configuration de PHP-FPM. Hors de la racine, il ne peut pas l'être. Un fichier HTML ne peut plus être rendu dans l'origine du site autrement que par le service de fichiers, qui force `Content-Disposition: attachment` pour tout ce qui n'est ni image ni PDF.
4. **Les journaux sortent de la zone servie.** Ils contiennent des données personnelles et, en mode debug, des requêtes complètes.
5. **Le code peut devenir non modifiable par le serveur web.** Une fois les données sorties, l'utilisateur PHP n'a plus besoin d'écrire dans l'arborescence du code. Une faille d'écriture de fichier ne peut alors plus modifier le code. L'`open_basedir` du pool PHP se limite à deux racines : le code et les données.
6. **Les déploiements ne touchent plus aux données.** `git pull`, `git clean`, rsync ou Ansible opèrent sur le code seulement. Les fichiers du club ne risquent plus d'être écrasés ou supprimés, et la sauvegarde des fichiers porte sur un seul répertoire.
7. **Chaque club a son propre répertoire.** C'est la condition de l'isolation des fichiers entre clubs (EF10). Les fichiers temporaires deviennent eux aussi propres au club. Aujourd'hui, `/tmp/vol_decouverte_acs_<id>.pdf` serait partagé entre deux clubs qui ont un bon de même numéro.

Limite : le déplacement ne protège pas d'une faille dans le code PHP lui-même, par exemple un paramètre `../` dans un contrôleur. Le service de fichiers vérifie donc que le chemin résolu reste sous la racine du type de fichier demandé (§6.4).

### 6.3 Arborescence cible

```
<code GVV>/                       racine web, en lecture seule pour le serveur web
├── index.php
├── application/
│   └── config/paths.php          pointeur vers la racine de données (non suivi par git)
├── assets/                       images communes à tous les clubs
├── captcha/                      inchangé : public, éphémère, sans donnée de club
└── system/  themes/ …

<racine de données>/              hors racine web, par exemple /var/lib/gvv
├── plateforme/                   uniquement en hébergement commun (§3)
└── clubs/<club>/
    ├── config/                   ex-application/config/ propre au club (§5)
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

**Une instance indépendante utilise la même arborescence avec un seul club.** Son passage en hébergement commun (§11) se réduit alors à créer `plateforme/` : les fichiers du club sont déjà au bon endroit.

### 6.4 Mécanisme : indirection par l'identifiant du club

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

Ce fichier remplace `$config['gvv_var_path']` prévu par le lot 1 : il n'existe qu'un seul réglage.

**Le stockage.** Une classe `Gvv_storage`, chargée avant CodeIgniter comme le contexte, est la seule à connaître l'arborescence. Elle fournit deux opérations :

* `chemin(type, relatif)` : construit le chemin absolu à partir du contexte ;
* `resoudre(type, référence)` : convertit une référence lue en base en chemin absolu vérifié.

| Mode | `chemin('uploads', 'documents/x.pdf')` |
|---|---|
| Historique | `<code>/uploads/documents/x.pdf` |
| Racine de données | `<racine>/clubs/<club>/uploads/documents/x.pdf` |

En mode historique, chaque type est associé à son emplacement actuel : `uploads/`, `backups/`, `application/storage/`, `application/logs/`, `tmp/`, `assets/images/`, `application/config/`. Le mode historique produit donc exactement les chemins d'aujourd'hui.

**Règles de sûreté.**

* L'identifiant du club suit le format `^[a-z0-9][a-z0-9-]{0,31}$`. Il vient du pointeur, du registre ou de `GVV_TENANT` validé contre le registre, jamais directement de l'en-tête `Host`.
* Les types sont une liste fermée. Un type inconnu provoque une erreur.
* Un chemin relatif contenant `..`, un octet nul ou commençant par `/` est refusé.
* `resoudre()` applique `realpath()` et vérifie que le résultat est sous la racine du type. Un lien symbolique qui sort de cette racine est refusé.
* Les répertoires sont créés en `02770` (groupe du serveur web, bit setgid) pour rester gérables par les comptes de maintenance et les tests.

**Les helpers.** Le code de l'application n'appelle pas la classe directement mais des helpers courts, dont les deux premiers sont ceux du lot 1 : `gvv_upload_path()`, `gvv_backup_path()`, `gvv_storage_path()`, `gvv_public_path()`, `gvv_tmp_path()`, `gvv_log_path()`. `config.php` prend `log_path` dans le contexte. `helloasso_log_file` et `newsletter_storage_path` deviennent des chemins relatifs au type `logs` ou `storage`.

**Les références enregistrées en base.** La forme canonique est relative à la racine du type : `documents/pilots/x/medical/y.pdf` pour le type `uploads`. Toute nouvelle écriture enregistre cette forme. `resoudre()` accepte en plus, de façon permanente, les formes historiques : `./uploads/…`, `uploads/…` et un chemin absolu contenant `/uploads/` ou `/application/storage/`. Elles restent acceptées après la migration des données (§6.6) parce qu'une sauvegarde ancienne restaurée les réintroduit.

**Le service de fichiers.** C'est la brique `File_response` du lot 1. Elle est l'unique chemin entre un fichier et le navigateur, et le contrôleur l'appelle après avoir vérifié les droits ([diagramme](diagrams/multitenant_stockage.puml)).

![Stockage](diagrams/multitenant_stockage.png)

*Conventions des diagrammes : [PlantUML dans GVV](../development/plantuml_conventions.md#séquence).*

**Compatibilité avec l'hébergement commun.** D'un club à l'autre, seul l'identifiant change dans le chemin. Le code de l'application ne connaît ni la racine ni l'identifiant. Deux évolutions possibles n'auraient d'effet que dans `Gvv_storage` :

* placer un club sur un autre disque, par une clé facultative `storage_root` dans `club_plateforme.php` ;
* calculer l'espace occupé par club pour un quota : c'est la taille de `clubs/<club>/`.

Toute opération en ligne de commande (cron, migration, sauvegarde) s'exécute avec `GVV_TENANT` et obtient donc les chemins de son club (§9, §10).

### 6.5 Exemples avant / après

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

### 6.6 Migration

La migration est découpée en phases livrables séparément. Les phases 1 à 3 ne déplacent aucun fichier et sont déployées partout. La phase 4 est faite instance par instance, au moment choisi par l'opérateur.

| Phase | Contenu | Effet visible |
|---|---|---|
| 1. Stockage | `Gvv_storage`, helpers, `paths.php` facultatif. Remplacement de tous les chemins écrits en dur, y compris `getcwd()`, `/tmp` et `application/logs` | aucun : le mode historique produit les mêmes chemins |
| 2. Service de fichiers | Plus aucune URL directe vers `uploads/` ou `assets/images/` propre au club. Contrôleur `public` pour les images publiques | aucun, sauf les vignettes de documents archivés qui s'affichent de nouveau |
| 3. Références en base | Migration CodeIgniter qui réécrit les colonnes du §6.1 en forme canonique. Sa descente rétablit le préfixe `./uploads/` ou `uploads/` d'origine | aucun |
| 4. Déplacement physique | Opération serveur `stockage_hors_racine_web` (§14) : script de déplacement, puis écriture de `paths.php` | les fichiers n'ont plus d'URL |
| 5. Scripts externes | Les scripts hors application obtiennent les chemins du club | aucun |

**Phase 3, données.** La réécriture ne concerne que les valeurs reconnues ; les autres sont laissées telles quelles et listées dans le compte rendu. Les chemins absolus de `newsletters.draft_path` sont ramenés à la partie qui suit `application/storage/newsletter/`.

**Phase 4, script de déplacement** (`bin/gvv_storage_move.php --root=<racine> --club=<id> [--dry-run]`, idempotent) :

1. **Contrôles préalables.** La racine n'est pas sous la racine web (comparaison des `realpath`). Le groupe du serveur web peut y écrire. Elle est dans l'`open_basedir` du pool PHP. L'espace libre dépasse la taille à déplacer. Aucun `paths.php` n'existe déjà avec une autre racine.
2. **Arrêt des écritures.** Page de maintenance et suspension des crons de l'instance.
3. **Sauvegarde complète** de la base et des médias par le mécanisme existant.
4. **Inventaire avant** : nombre de fichiers et somme de contrôle par type ; nombre de références en base qui ne pointent sur aucun fichier (elles peuvent déjà exister et ne sont pas des régressions).
5. **Déplacement** des répertoires du §6.1 vers ceux du §6.3, par `rename()` quand la racine est sur le même système de fichiers, sinon par copie vérifiée puis suppression. `uploads/restore/` va dans `tmp/restore/`. Les journaux anciens peuvent être compressés ou laissés à la rotation.
6. **Inventaire après**, comparé à l'inventaire avant : mêmes nombres, mêmes sommes, même nombre de références introuvables. Toute différence arrête le script avant l'étape 7.
7. **Bascule** : écriture atomique de `paths.php` (fichier temporaire puis `rename()`), puis vidage de l'OPcache.
8. **Contrôle en ligne** : une requête de chaque type de fichier par le service de fichiers, et un accès direct `GET /uploads/…` qui doit répondre 404.
9. **Reprise** des crons et levée de la maintenance.

Retour arrière : le même script avec `--rollback` supprime `paths.php` et replace les répertoires. Grâce à la phase 3 et à l'acceptation des formes historiques, aucune donnée en base n'a besoin d'être modifiée dans un sens ou dans l'autre.

Les règles `.htaccess` et nginx actuelles sont conservées : elles ne protègent plus rien, mais ne gênent pas.

**Phase 5, scripts externes.** `tools/autobackup.py`, `tools/autobackup_media.py`, `tools/rclone_offsite_upload.sh`, `bin/restore_media.sh`, `bin/forms-push.sh`, `scripts/cleanup_temp_attachments.php`, `scripts/batch_compress_attachments.py`, `install/install.sh`, `install_local_gvv.sh`, `update_gvv.sh` et `ansible/deploy.yml` obtiennent les chemins par une commande `php index.php paths <type>`, exécutée avec `GVV_TENANT`. Ils n'en calculent plus eux-mêmes. La restauration des médias accepte les archives produites avant et après le déplacement.

**Instances indépendantes.** Le déplacement s'applique à elles aussi (EF38). Il leur est proposé comme opération serveur de sécurité, signalée jusqu'à ce qu'elle soit faite. Il reste facultatif : sans `paths.php`, rien ne change (EF32, EF40).

**gvv.net.** Le dépôt de développement est la racine web de gvv.net. La racine de données de gvv.net est donc distincte du dépôt, et les tests PHPUnit, qui partagent la base, utilisent le même `paths.php`.

### 6.7 Tests de non-régression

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
| Garde-fou | Plus aucun `'./uploads/'`, `getcwd()` suivi d'un répertoire de travail, `/tmp/` écrit en dur ni `base_url()` vers `uploads/` dans `application/`, hors tests et migrations |
| Playwright, accès direct | Après déplacement, `GET /uploads/documents/…` et `GET /backups/…` répondent 404 |
| Playwright, ligne de commande | Une tâche planifiée lancée avec `GVV_TENANT` écrit son journal dans le répertoire de son club |

**Tests existants à exécuter.** Toute la suite est exécutée deux fois : en mode historique (sans `paths.php`), puis avec une racine de données temporaire. Les tests suivants touchent directement aux fichiers et sont à surveiller en priorité :

* PHPUnit : `FormsFileStorageTest`, `FormsFileStorageMigrationTest`, `FormsUploadSubmitTest`, `FormsSubmissionEditTest`, `FormsMultiPageSubmitTest`, `FormsStampTest`, `FormsPdfTemplateTest`, `FormsPublicPdfTemplateTest`, `AttachmentStorageFeatureTest`, `AttachmentsControllerTest`, `EcritureAttachmentDeletionTest`, `ArchivedDocumentsVisibilityTest`, `ArchivedDocumentsModelTest`, `ArchivedDocumentsMigrationTest`, `ArchivedDocumentsEmailTest`, `AcceptanceSignaturesModelTest`, `ProceduresIntegrationTest`, `CartesMemberModelTest`, `FormationSeanceAttachmentsTest`, `ConfigurationModelTest`, `LogHelperTest`, `LogHelperIntegrationTest`, `RcloneOffsiteScriptsTest`, `DatabaseRestoreTest`, `FileRotatorTest` ;
* Playwright : `archived-documents-smoke`, `archived-documents-rotate-smoke`, `acceptance-from-archived-document-smoke`, `forms-file-storage-smoke`, `forms-stamp-smoke`, `vd-pdf-storage-smoke`, `cartes-membre-smoke`, `procedures-edit-markdown-smoke`, `newsletter-review-smoke`, `motd-security-smoke`, `briefing-passager-smoke`, `email-lists-import-phone-numbers`, `migration-test`, `all-pages-smoke`.

**Recette manuelle** sur gvv.net, puis sur une copie de chaque instance avant sa phase 4 : sauvegarde et restauration de la base et des médias, envoi hors site, dépôt et consultation d'un document archivé, d'un justificatif, d'une photo de membre, d'une réponse à un formulaire avec fichier, carrousel public des vols de découverte, image de l'avion du mois, lecture des journaux dans l'écran d'administration.

Les tests qui écrivent des fichiers créent leur propre racine temporaire et la suppriment, y compris en cas d'échec.

## 7. Console opérateur et contexte plateforme

* La console est servie sur une adresse dédiée déclarée dans `plateforme.php`. Cette adresse n'est celle d'aucun club.
* Dans le contexte plateforme, les chargements automatiques propres aux clubs (base, session de club, modèle des membres) ne sont pas faits. La console a sa propre authentification et sa propre session, stockée dans `plateforme/sessions/`.
* La console ne dépend donc d'aucune table de club. Si elle reposait sur les sessions ou les utilisateurs d'un club, un administrateur de ce club pourrait s'en ouvrir l'accès en restaurant une base modifiée (EF18).
* Les fonctions système, réservées aujourd'hui aux `dev_users`, sont absentes des contextes club en hébergement commun (EF16). Elles restent disponibles en instance indépendante.

**Accès à la console (EF18).** Le contexte plateforme n'a ni base d'utilisateurs, ni messagerie, ni système d'authentification de club. Tout ce qui protège la console est donc dans le répertoire de la plateforme, et deux barrières indépendantes s'empilent :

| Barrière | Portée | Mécanisme |
|---|---|---|
| Serveur web | facultative, recommandée | Le vhost de l'adresse de la console restreint l'accès : liste d'adresses IP autorisées ou authentification basique (§12). Elle ne dépend pas de PHP. |
| Console | obligatoire | Mot de passe de l'opérateur, vérifié par GVV. |

* **Compte.** Un seul opérateur. L'empreinte du mot de passe (`password_hash`) est dans `plateforme.php`. Des comptes nommés pourront être ajoutés avec l'auto-inscription, quand plusieurs personnes administreront la plateforme.
* **Mot de passe.** Il se définit, se change et se réinitialise uniquement par `php index.php plateforme mot_de_passe`, exécutée sur le serveur. La console n'offre aucun écran de récupération : l'accès au serveur est la preuve d'identité.
* **Essais répétés.** Les échecs sont comptés par adresse IP dans `plateforme/securite/`. Au-delà d'un seuil, les tentatives sont refusées pendant un délai croissant, et l'écran de connexion indique que l'accès est temporairement bloqué. Le décompte n'est pas en base, une restauration ne peut donc pas le remettre à zéro.
* **Session.** Cookie au nom distinct de celui des clubs, sans attribut `Domain` (il n'est envoyé qu'à l'adresse de la console), avec `Secure`, `HttpOnly` et `SameSite=Strict`. Identifiant régénéré à la connexion. Expiration après inactivité et durée maximale. Un cookie posé par un club sur un domaine parent n'est jamais pris pour une session de console.
* **Requêtes forgées.** Toute action qui modifie un état (ajout, retrait, migration, changement d'adresse) est faite en POST, avec un jeton lié à la session. Les actions irréversibles demandent en plus une confirmation explicite (EF20).
* **Journal.** Les connexions, les échecs et chaque action de l'opérateur (date, adresse IP, action, club concerné, résultat) sont écrits dans `plateforme/logs/`. La console les affiche.

Limite : tous les clubs tournent sous le même utilisateur PHP (§1). Une exécution de code arbitraire dans un club permettrait de lire `plateforme.php`, donc l'empreinte et le secret du provisionneur. La barrière du serveur web, qui ne dépend pas de PHP, garde alors son effet sur l'accès à la console. Un second facteur (TOTP) n'apporterait rien contre ce scénario, puisque son secret serait dans le même fichier. Il est reporté à l'auto-inscription.

## 8. Provisionnement

Le provisionneur crée et supprime une base et son utilisateur MySQL. Il existe trois implémentations :

| Implémentation | Usage | Secret détenu |
|---|---|---|
| **Hestia** | Appels à l'API Hestia (`v-add-database`, `v-delete-database`) avec une clé limitée à ces commandes | Clé API |
| **MySQL** | Serveur sans panneau : compte MySQL de provisionnement créé une fois par root | Mot de passe du compte de provisionnement |
| **Manuelle** | L'opérateur crée la base dans son panneau et saisit les identifiants | Aucun |

![Ajout d'un club](diagrams/multitenant_ajout_club.png)

*Conventions des diagrammes : [PlantUML dans GVV](../development/plantuml_conventions.md#séquence).*

Le retrait d'un club suit trois étapes : désactivation (l'adresse ne répond plus), production de l'archive complète (EF31), puis suppression de la base et des fichiers sur confirmation explicite de l'opérateur (EF20).

## 9. Migrations multi-clubs

* **Un processus par club.** L'orchestrateur lance la migration de chaque club dans un processus séparé (`GVV_TENANT=<club>`). Une erreur fatale, ou une base dans un état inattendu, n'arrête donc que ce club (EF23).
* **État initial.** Il est lu avant toute action : le niveau de chaque base (table `migrations`) comparé au niveau attendu par le code (EF22).
* **Détection d'erreur à chaque requête.** Aujourd'hui, `MY_Migration` ne contrôle l'erreur SQL qu'après la dernière requête d'une migration. La détection doit porter sur chaque requête. Une migration qui échoue après avoir modifié la base est marquée « appliquée en partie », car MySQL n'annule pas les changements de structure (EF24).
* **Compte rendu par club** : niveau initial, migrations appliquées, migration et requête en échec, code et message MySQL, niveau final. Il est écrit dans `plateforme/historique/<club>/`, hors de la base du club (EF25). La console et la ligne de commande affichent le même compte rendu. Le code de retour est non nul si un club n'a pas atteint le niveau attendu (EF26).

## 10. Tâches planifiées et sauvegardes

* Chaque tâche planifiée a une seule entrée cron, qui passe par l'orchestrateur pour tous les clubs actifs. Chaque club est traité dans son propre processus avec `GVV_TENANT` (EF3).
* Les sauvegardes de base et de fichiers sont produites par club, avec les identifiants et les chemins du club. L'envoi hors site prend la destination dans `club_plateforme.php`. Par défaut, c'est le compte distant rclone commun et le dossier `<racine distante>/<club>/{database,media}` (EF29). La rétention et la surveillance (deux contrôles Healthchecks par club) s'appliquent par dossier (EF30).

**Chiffrement par club (EF35 à EF37).** Aujourd'hui, seule la sauvegarde manuelle depuis l'interface peut être chiffrée, avec une phrase secrète saisie ou la `passphrase` de la configuration. Les sauvegardes automatiques (`tools/autobackup.py`, `tools/autobackup_media.py`) et leur envoi hors site par rclone ne le sont pas.

* Chaque club a une clé de sauvegarde, distincte de sa clé de session. Elle est enregistrée dans `club_plateforme.php`, ou pour une instance indépendante dans `application/config/backup_key.php`, non suivi par git, en lecture seule pour le serveur web et ignoré par les écrans de configuration. Elle n'est donc ni dans la base, ni dans les sauvegardes, ni modifiable depuis GVV (EF36).
* Les sauvegardes automatiques de base et de fichiers sont chiffrées avant d'être écrites dans `backups/`. L'envoi hors site ne transporte donc que des fichiers chiffrés.
* Le chiffrement réutilise `encrypt_file()` (AES-256-CBC, PBKDF2) en passant la clé par un descripteur ou une variable d'environnement, et non plus sur la ligne de commande d'`openssl`, où elle est visible dans la liste des processus.
* La restauration déchiffre avec la clé du club. Elle accepte toujours les sauvegardes non chiffrées et celles chiffrées avec une phrase secrète saisie (EF37). Pour une sauvegarde venant d'un autre serveur (EF33), l'opérateur fournit la clé d'origine.
* La création d'un club génère sa clé et l'affiche une fois à l'opérateur, qui la conserve hors du serveur. La console signale les clubs dont la clé n'a pas été confirmée comme conservée.

## 11. Conversion d'une instance indépendante (CU8)

Elle se fait par un script, sans toucher à la base :

1. créer la racine de données et `plateforme.php` ;
2. si l'instance utilise encore les emplacements historiques, déplacer ses fichiers par le script du §6.6 ; sinon, ils sont déjà dans `clubs/<club>/` ;
3. écrire `club_plateforme.php` à partir de `database.php` et de `config.php` actuels (l'adresse actuelle devient l'adresse principale), puis retirer la clé `club` de `paths.php` ;
4. déclarer les nouvelles adresses dans le registre et sur le serveur web ;
5. déplacer à la main les sauvegardes hors site existantes dans le dossier du club (pour Abbeville : de `gdrive:GVV_backups/{database,media}/` vers `gdrive:GVV_backups/abbeville/{database,media}/`), puis vérifier que la rétention et la surveillance portent sur ce dossier (EF34).

Le club d'origine n'a ensuite aucun statut particulier : c'est un club hébergé comme les autres.

## 12. Déploiement

| Besoin | Hestia (référence) | Serveur Linux sans panneau |
|---|---|---|
| Plusieurs adresses vers le même code | Alias du domaine web de la plateforme | `server_name` multiples du vhost |
| Certificats | Let's Encrypt par adresse, via Hestia | certbot par adresse |
| Restriction de l'adresse de la console (§7) | Domaine web distinct avec modèle nginx personnalisé (`allow`/`deny` ou `auth_basic`) | Bloc `server` dédié avec `allow`/`deny` ou `auth_basic` |
| Création des bases | Provisionneur Hestia ou manuel | Provisionneur MySQL ou manuel |
| Tâches planifiées | Cron du compte Hestia | Cron de l'utilisateur du service |

Un certificat commun à plusieurs alias ne se renouvelle pas si le DNS de l'un d'eux est faux. Cette contrainte est acceptable tant que l'opérateur maîtrise tous les DNS. Un certificat wildcard, validé par DNS-01, deviendra nécessaire avec l'auto-inscription.

## 13. Préparation de l'auto-inscription

Le formulaire public d'inscription n'aura jamais accès au provisionneur. Il déposera une demande dans le répertoire de la plateforme. Un traitement en ligne de commande, seul détenteur du secret de provisionnement, l'exécutera après confirmation du paiement, en suivant la même séquence que l'ajout par l'opérateur.

## 14. Opérations serveur

Une opération serveur (EF39 à EF43) est une action sur le serveur qu'une version de GVV propose sans l'imposer. La première est le déplacement des fichiers hors de la racine web (§6.6, phase 4).

**Pourquoi pas une migration de base sans changement de schéma.** Une migration de ce type pourrait annoncer l'opération, mais elle ne convient pas pour en suivre l'état :

* l'état appartient au serveur, pas à la base. Une base restaurée sur un autre serveur, ou transférée vers un club hébergé (CU7), indiquerait « faite » à tort (EF42) ;
* en hébergement commun, certaines opérations portent sur la plateforme entière et non sur la base d'un club ;
* les migrations s'appliquent automatiquement, alors qu'une opération serveur demande un shell, des droits sur les répertoires et souvent une fenêtre de maintenance. GVV ne l'exécute jamais depuis le web.

Les opérations serveur sont donc un registre parallèle aux migrations. Elles s'affichent au même endroit que l'état des migrations, mais leur état est **constaté** sur le serveur et jamais enregistré.

**Description d'une opération.** Un fichier par opération dans `application/operations/`, numéroté comme les migrations (`001_stockage_hors_racine_web.php`). Il fournit :

| Élément | Exemple pour `001_stockage_hors_racine_web` |
|---|---|
| Titre et explication | « Sortir les fichiers de la racine web » ; ce qui change ; lien vers la documentation |
| Nature | sécurité |
| Portée | instance (indépendante) ou plateforme |
| Proposée à partir du niveau de migration | le niveau de la phase 3 (§6.6), qui la rend possible |
| Commande exacte, complétée avec les valeurs de l'instance | `php bin/gvv_storage_move.php --root=/var/lib/gvv --club=abbeville` |
| Commande d'annulation (EF43) | la même avec `--rollback` |
| Contrôle « faite ? » | `paths.php` existe, sa racine est hors de la racine web, et `uploads/` et `backups/` n'existent plus dans le code |

Le contrôle ne lit que l'état réel du serveur. Une opération faite à la main est donc reconnue comme faite, et une restauration de base ne change rien à son état (EF42).

**Signalement (EF41).**

* Instance indépendante : une alerte Bootstrap refermable sur les pages d'administration liste les opérations à faire, avec leur commande. Une opération de sécurité est marquée comme telle. Refermer l'alerte la masque pour la session seulement : elle revient tant que l'opération n'est pas faite.
* Hébergement commun : la console de l'opérateur affiche les opérations à côté de la carte des migrations.
* Ligne de commande : `php index.php operations` liste les opérations à faire. Son code de retour est non nul s'il en reste une de sécurité, ce qui permet à `update_gvv.sh` et au déploiement Ansible de l'afficher après chaque mise à jour.

**Fonctionnement sans l'opération (EF40).** Tout le code fonctionne dans les deux états. Pour le stockage, le mode historique de `Gvv_storage` donne les chemins actuels (§6.4). Une opération dont l'absence empêcherait GVV de fonctionner ne serait pas une opération serveur mais un prérequis d'installation.

**Tests.** Pour chaque opération : le contrôle répond « non faite » puis « faite » sur une arborescence de test temporaire, avant et après l'exécution de la commande, puis de nouveau « non faite » après l'annulation. Un test vérifie aussi que l'application fonctionne dans les deux états (§6.7).
