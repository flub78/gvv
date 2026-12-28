# Faille critique : accès direct aux fichiers de `uploads/` et `backups/`

**Gravité : critique** — divulgation de données personnelles (dont données de santé et
pièces d'identité) et, selon la configuration, de sauvegardes complètes de la base.

Ce document est destiné à **tous les administrateurs ayant déployé GVV**. Il décrit la
vulnérabilité, comment vérifier si votre installation est concernée, et les correctifs à
appliquer. Il ne contient aucune information propre à un club particulier.

---

## 1. Résumé

Le répertoire `uploads/` se trouve à l'intérieur de la racine web (`DocumentRoot`). Le
serveur web (Apache ou nginx) sert **directement** tout fichier existant sous cette
racine, sans passer par l'application. Le routeur de CodeIgniter (`index.php`) ne prend en
charge que les URL qui **ne correspondent pas** à un fichier réel.

Conséquence : tous les fichiers déposés dans `uploads/` sont téléchargeables par leur URL,
**sans authentification**, quels que soient les contrôles d'accès implémentés dans les
contrôleurs PHP.

La fonctionnalité de **gestion documentaire** (`$config['gestion_documentaire']`,
contrôleur `archived_documents`) est la plus exposée : elle stocke sous
`uploads/documents/` des certificats médicaux, des pièces d'identité, des licences et des
attestations de formation, en s'appuyant uniquement sur les vérifications d'accès des
méthodes `preview()` / `download()` — vérifications entièrement contournées par un accès
direct au fichier.

Si le **listing de répertoire** est activé sur le serveur, n'importe qui peut en plus
parcourir `uploads/documents/pilots/<login>/<type>/` et énumérer l'ensemble des documents
de tous les membres.

La fonctionnalité de **sauvegarde/restauration** est également concernée. Elle utilise
deux répertoires, tous deux dans la racine web :

- `backups/` — bibliothèque **persistante** de sauvegardes (`admin::backup()`,
  `backup2()`, `backup_media()` y écrivent ; `admin::restore()` la liste pour choisir
  quoi restaurer). Les archives `.zip` / `.tar.gz` et les dumps `.sql` en clair y restent
  indéfiniment. Noms prévisibles : `<nom_club>_..._<date>_migration_<n>.zip`.
- `uploads/restore/` — zone de transit lors d'une restauration ; pouvait contenir un dump
  `.sql` **déchiffré** après restauration d'une sauvegarde chiffrée. Depuis le lot 1
  multi-clubs, elle est vidée au début et à la fin de chaque restauration, en succès
  comme en échec (§11).

Le contenu de ces répertoires (sauvegarde complète de la base : données de tous les
membres, empreintes de mots de passe, comptabilité) est téléchargeable sans
authentification.

---

## 2. Composants concernés

- Toute installation où `uploads/` et `backups/` sont sous la racine web (cas par défaut).
- Impact maximal si `$config['gestion_documentaire'] = true` (documents personnels
  sensibles) et/ou si des archives de sauvegarde sont présentes dans `backups/` ou
  `uploads/restore/`.
- Indépendant de la version de PHP et du serveur web ; concerne aussi bien les
  déploiements Apache + mod_php que les déploiements nginx en frontal (reverse proxy)
  servant les fichiers statiques directement.

---

## 3. Détail technique

1. `uploads/` et `backups/` sont physiquement dans le `DocumentRoot` (la lib de
   sauvegarde écrit dans `getcwd() . "/backups/"`, soit `<racine_web>/backups/`).
2. La règle de réécriture fournie (`.htaccess` racine) ne redirige vers `index.php` que
   les requêtes dont la cible **n'est ni un fichier ni un répertoire existant**
   (`!-f !-d`). Un fichier réel est donc servi tel quel par le serveur web.
3. Les noms de fichiers stockés suivent le schéma
   `<timestamp>_<rand(1000,9999)>_<nom_original>` : entropie faible (le nombre aléatoire
   ne couvre que 9000 valeurs), et le nom original est souvent prévisible ou affiché dans
   l'interface. Un listing de répertoire actif supprime même cette barrière.
4. Les vignettes PDF sont générées à côté du fichier sous le nom `thumb_<nom>.jpg` et
   suivent la même logique d'exposition.

### Pourquoi les contrôleurs PHP ne protègent pas

`archived_documents::preview()` et `::download()` vérifient bien les droits (propriétaire,
rôle, caractère privé du type de document) **avant** de lire le fichier depuis le disque.
Mais ces méthodes ne sont appelées que si l'URL passe par `index.php`. L'URL directe
`/uploads/documents/...` court-circuite entièrement l'application.

---

## 4. Impact

- Téléchargement non authentifié de **données personnelles** : certificats médicaux
  (donnée de santé — catégorie particulière au sens du RGPD), pièces d'identité,
  licences, attestations.
- Si listing actif : **énumération exhaustive** des documents de tous les membres.
- Si des sauvegardes sont présentes dans `backups/` ou `uploads/restore/` :
  **compromission totale de la base** (PII, empreintes de mots de passe, données
  financières). Sur un déploiement nginx, `.zip` / `.tar.gz` / `.gz` sont servis
  directement par nginx ; les dumps `.sql` en clair le sont via le backend Apache.
- En cas d'accès avéré par un tiers non autorisé à des données de santé ou des pièces
  d'identité : obligation de **notification à la CNIL sous 72 h** et, potentiellement,
  information des personnes concernées.

### 4.1 Imprévisibilité des noms de fichiers

Hors listing de répertoire, l'attaquant doit deviner le nom du fichier. Certaines
catégories y résistent par un aléa dans le nom. Les autres n'ont aucune protection.
Constat sur gvv.net, novembre 2026 :

| Répertoire | Forme du nom | Aléa | Résistance à la devinette |
|---|---|---|---|
| `uploads/motd/` | `md5(uniqid(mt_rand()))` (`encrypt_name` de CodeIgniter) | ~128 bits apparents, non cryptographique | bonne en pratique |
| `uploads/newsletters/` | `veille_<id>_` + `random_bytes(8)` | 64 bits cryptographiques | bonne |
| `uploads/signatures/`, `uploads/forms_submissions/` | `sig_` + `uniqid('', true)` | horodatage à la microseconde + LCG | moyenne : prévisible si la date du dépôt est connue |
| `uploads/attachments/`, `uploads/formation/` | `rand(100000,999999)_<nom d'origine>` | ~20 bits, plus le nom d'origine à deviner | faible |
| `uploads/photos/` | `rand(100000,999999)_<login>.png` | ~20 bits, login connu ou devinable | faible : 900 000 essais par membre |
| `uploads/vols_decouverte/` | `vol_decouverte_<n° du bon>.pdf` | aucun, numéro séquentiel | nulle |
| `uploads/configuration/`, `uploads/email_lists/` | `carte_layout_<année>.json`, `<horodatage>_<nom>.csv` | aucun ou presque | nulle |
| `tmp/`, `captcha/` | noms libres ou horodatage | aucun, et listing actif sur gvv.net | nulle |

Cet aléa limite l'exposition sans la supprimer : il ne vaut que si le listing est
désactivé, et il ne résiste pas à la force brute pour les noms à ~20 bits. Il ne
dispense donc d'aucun correctif. La cible reste la sortie de tous les répertoires de
travail hors de la racine web ([conception détaillée multi-clubs §1](../design_notes/multitenant_detailed_design.md)) :
les catégories à aléa fort y gagnent une défense en profondeur, les autres leur seule
protection réelle.

---

## 5. Suis-je vulnérable ?

Depuis une machine **non connectée** à GVV (ou en navigation privée / avec `curl`) :

```bash
HOST="https://VOTRE-HOTE-GVV"

# a) listing de répertoire
curl -sI "$HOST/uploads/documents/" | head -1

# b) accès direct à un document réel
#    Récupérez un chemin dans la base :
#      SELECT file_path FROM archived_documents WHERE is_current_version = 1 LIMIT 1;
#    puis, en retirant le "./" initial :
curl -sI "$HOST/uploads/documents/pilots/.../....pdf" | head -1

# c) archives de sauvegarde — répertoire de transit
curl -sI "$HOST/uploads/restore/" | head -1

# d) bibliothèque de sauvegardes persistante (le point le plus grave)
curl -sI "$HOST/backups/" | head -1
#    puis un fichier réel, nom visible dans admin/restore ou dans le répertoire :
curl -sI "$HOST/backups/VOTRE_CLUB_..._migration_NN.zip" | head -1
```

**Vous êtes vulnérable si l'un de ces appels renvoie `200` ou un listing HTML.**
Le résultat attendu après correctif est `403` (ou `404`).

Un `403` sur le **répertoire** (a, c, d) ne suffit pas : c'est la réponse sur un
**fichier** (b, d) qui fait foi. Beaucoup de configurations désactivent le listing tout en
servant les fichiers.

---

## 6. Correctifs

### 6.1 Immédiat — sortir les sauvegardes de la racine web

Déplacez toute archive de sauvegarde hors du `DocumentRoot`.

```bash
mkdir -p /chemin/hors/racine/gvv-backups
mv <racine_web>/uploads/restore/*.zip <racine_web>/uploads/restore/*.sql \
   <racine_web>/backups/*            /chemin/hors/racine/gvv-backups/ 2>/dev/null
```

Note : sans `application/config/paths.php`, GVV écrit ses sauvegardes dans
`<racine_web>/backups/`. Videz ce répertoire régulièrement et/ou appliquez le blocage
ci-dessous. Depuis le lot 1 multi-clubs, `paths.php` peut placer tous les fichiers du club
hors de la racine web, après déplacement des répertoires existants (§11).

### 6.2 Serveur nginx (y compris nginx en frontal servant les statiques)

Ajoutez au bloc `server { … }` du domaine, **avant** toute règle servant les fichiers
statiques :

```nginx
location ^~ /uploads/documents/ { return 403; }
location ^~ /uploads/restore/   { return 403; }
location ^~ /backups/           { return 403; }
location ^~ /tmp/               { return 403; }
```

`tmp/`, à la racine du code, ne sert pas à l'application, mais des fichiers de travail
(exports, scripts, notes) peuvent y avoir été déposés. Regardez ce qu'il contient et
déplacez hors de la racine web ce qui est sensible.

Le préfixe `^~` est indispensable : il fait primer ces règles sur la `location` en
expression régulière qui sert les extensions statiques (`\.(pdf|jpg|png|…)$`), quelle que
soit sa position dans la configuration.

Si vous utilisez un panneau de gestion qui régénère la configuration nginx depuis un
gabarit (HestiaCP, etc.), placez ces directives dans le mécanisme d'**include
personnalisé** du domaine afin qu'elles survivent aux régénérations, et non directement
dans le fichier généré.

Rechargez : `nginx -t && systemctl reload nginx`

### 6.3 Serveur Apache

Créez un fichier `.htaccess` contenant :

```apache
Require all denied
```

dans **chacun** des répertoires à protéger : `uploads/documents/`, `uploads/restore/`,
`backups/`, `tmp/` (Apache 2.2 : `Deny from all`).

Les accès légitimes aux fichiers (via `preview()` / `download()`) passent par PHP qui lit
le fichier **sur le disque** : ils ne sont pas affectés par ces directives.

### 6.4 Désactiver le listing de répertoire

- nginx : `autoindex off;` (valeur par défaut — vérifiez qu'aucun gabarit ne l'active).
- Apache : `Options -Indexes` (dans la configuration du vhost ou un `.htaccess` à la
  racine de `uploads/`).

### 6.5 Pérenniser le correctif dans le dépôt

Pour qu'un redéploiement ne réintroduise pas la faille, versionnez dans le dépôt :

- `uploads/.htaccess` → `Options -Indexes`
- `uploads/documents/.htaccess` → `Require all denied`
- `uploads/restore/.htaccess` → `Require all denied`
- `backups/.htaccess` → `Require all denied`
- `tmp/.htaccess` → `Require all denied` (versionné depuis le 2026-12-28)

Ces fichiers étant doublement ignorés par `.gitignore` (`uploads/*`, `backups/*` et
`.htaccess`), ajoutez les règles de négation correspondantes.

(sans effet sur les déploiements nginx, mais inoffensif ; le correctif nginx de la
section 6.2 reste à appliquer côté serveur).

---

## 7. Régression connue après correctif — **corrigée**

Les listes de la gestion documentaire (`archived_documents/my_documents`,
`archived_documents/page`) affichaient les **vignettes** via des balises `<img>` pointant
directement sur le fichier (`uploads/documents/.../thumb_*.jpg`). Après blocage, ces
vignettes ne s'affichaient plus (icône d'image cassée).

Corrigé (2026-09-11) : les vignettes sont désormais servies via une action de contrôleur
soumise aux mêmes contrôles d'accès que `preview()`/`download()`, au lieu d'une URL directe :

- `archived_documents::thumbnail($id)` pour la gestion documentaire (et
  `briefing_passager`, qui partage la même table).
- `forms_admin::submission_file_thumbnail($form_id, $submission_id, $file_id)` pour les
  fichiers joints aux soumissions de formulaire (`uploads/reponses/`).

Les boutons **Télécharger** et **Prévisualiser** continuent de fonctionner (ils passaient
déjà par PHP).

---

## 8. Durcissement complémentaire

- **Autres sous-répertoires de `uploads/`** susceptibles de contenir des données
  personnelles selon les fonctionnalités activées : `email_lists/`, `forms_submissions/`,
  `configuration/`. À protéger de la même manière après vérification qu'ils ne servent pas
  de contenu public.
  - `reponses/` (fichiers joints aux soumissions de formulaire) est protégé depuis
    2026-09-11 (`uploads/reponses/.htaccess`, accès via `forms_admin::submission_file()` /
    `submission_file_thumbnail()`).
- **Principe cible** : rien sous `uploads/` ne devrait être accessible par URL directe,
  hormis une liste explicite d'actifs réellement publics. À terme, faire transiter tous
  les téléchargements par l'application.
- **Type de fichiers acceptés à l'upload** — **corrigé** (lot 1 multi-clubs) : la liste
  `allowed_types` de `archived_documents` autorisait `html|htm`, et `preview()` rendait un
  fichier HTML déposé dans l'origine du site (XSS stockée). `html|htm` est retiré, et tout
  ce qui n'est ni PDF ni image matricielle est envoyé en pièce jointe (§11).
- **Permissions** : `uploads/` et ses sous-répertoires sont créés en `0777` par
  l'application. À restreindre.

---

## 9. Vérification post-correctif

```bash
HOST="https://VOTRE-HOTE-GVV"

# doivent renvoyer 403 (ou 404)
curl -sI "$HOST/uploads/documents/" | head -1
curl -sI "$HOST/uploads/documents/pilots/.../....pdf" | head -1     # un chemin réel
curl -sI "$HOST/uploads/restore/" | head -1
curl -sI "$HOST/backups/" | head -1
curl -sI "$HOST/backups/UN_FICHIER_REEL.zip" | head -1
curl -sI "$HOST/tmp/temoin.txt" | head -1     # témoin créé pour le test, puis supprimé

# doit NE PAS renvoyer 403 (redirection login ou 200) — l'application fonctionne toujours
curl -sI "$HOST/index.php/archived_documents/preview/<id_document_existant>" | head -1
```

En cas de doute sur une exfiltration passée, analysez les journaux d'accès du serveur
web : requêtes `GET /uploads/documents/...` **sans `Referer`** provenant de l'application,
et toute requête `2xx` sur `/uploads/restore/` ou `/backups/`. Les chargements légitimes
de vignettes
portent un `Referer` vers une page `archived_documents/…` et un `User-Agent` de
navigateur.

**Vérifiez avec `curl`, pas avec un navigateur.** Certains panneaux de gestion (HestiaCP
notamment) affichent la même page « 404 » pour un `403` : dans le navigateur, un blocage
effectif et un fichier absent se ressemblent. Seul le code renvoyé par `curl -sI` fait foi.

Pour tester sans manipuler de vraie sauvegarde, déposez un fichier témoin sans contenu
sensible (par exemple `backups/temoin.zip` et `backups/temoin.sql`), vérifiez qu'il
répond `403`, puis supprimez-le. Testez aussi au moins une vraie archive de chaque
extension présente (`.zip`, `.tar.gz`, `.sql`, `.txt`) : selon la configuration, nginx et
le backend ne servent pas les mêmes extensions.

**Installation de référence des développeurs** (nginx + HestiaCP) : blocage
`uploads/documents/`, `uploads/restore/` et `backups/` en place dans les includes
personnalisés HTTP et HTTPS ; `403` vérifié le 2026-12-01 sur des archives réelles de la
base et des médias, sur les journaux et sur un `.sql`.

---

## 10. Checklist

- [x] Contenu de `backups/` et `uploads/restore/` déplacé hors de la racine web — installation de référence, 2026-12-09 (opération serveur 001, §12)
- [x] Blocage `uploads/documents/`, `uploads/restore/` **et** `backups/` (nginx `^~` ou Apache `Require all denied`) — installation de référence, vérifié le 2026-12-01
- [x] Listing de répertoire désactivé — installation de référence, 2026-12-09 : `/uploads/` répond `403`
- [x] Vérification : accès direct à un fichier (document **et** sauvegarde) → `403` ; `preview()` via PHP → OK — installation de référence, 2026-12-09 : contrôle en ligne du script (404) et documents ouverts dans GVV
- [ ] `.htaccess` de protection versionnés dans le dépôt (+ règles `.gitignore`)
- [x] Journaux d'accès examinés ; décision de notification CNIL prise si nécessaire — installation de référence, 2026-12-01 : aucun téléchargement réussi sur `/backups/` dans les journaux conservés (un mois)
- [x] Suivi : vignettes servies via contrôleur (`archived_documents`, `forms_admin`)
- [x] Suivi : `html|htm` retiré de `allowed_types` ; tous les fichiers envoyés par l'application (lot 1 multi-clubs)
- [x] Suivi : `backups/` et `uploads/` hors racine web (`paths.php` et déplacement, lot 2 multi-clubs) — code livré ; l'opération serveur reste à lancer sur chaque installation (§12)
- [x] `uploads/reponses/` protégé (2026-09-11)
- [ ] Autres sous-répertoires `uploads/` sensibles passés en revue (`email_lists/`, `forms_submissions/`, `configuration/`)

---

## 11. État après le lot 1 multi-clubs (code)

Le lot 1 du [plan multi-clubs](../plans/multitenant_plan.md) supprime la dépendance du
code à l'accès direct, sans encore déplacer les fichiers :

- **Plus aucune URL directe vers `uploads/`** : chaque fichier est envoyé par la route de
  son module, après contrôle des droits, par un service unique (`File_response`) :
  `Content-Type` explicite, affichage dans la page réservé aux PDF et aux images
  matricielles, tout le reste en pièce jointe, `X-Content-Type-Options: nosniff`. Un test
  garde-fou empêche le retour d'un chemin écrit en dur ou d'un envoi de fichier hors de ce
  service.
- **Emplacements configurables** : tous les répertoires (fichiers déposés, sauvegardes,
  journaux, fichiers de travail, temporaires) viennent d'un point unique ; un fichier
  `application/config/paths.php` les place hors de la racine web. Les références en base
  sont relatives à leur répertoire, si bien qu'un déplacement ne demande aucune
  réécriture de la base.
- **Restauration** : répertoire de travail vidé au début et à la fin, archive de fichiers
  refusée si elle contient un lien, un chemin absolu ou `..`, avant que les fichiers en
  place ne soient supprimés.
- **Phrase secrète** des sauvegardes chiffrées : transmise à `openssl` hors de la ligne de
  commande ; elle n'apparaît plus dans la liste des processus.
- **Fichiers temporaires** : dans le répertoire temporaire du système, jamais servis.

Les règles de blocage des §6.2 à §6.5 restent nécessaires tant que les répertoires sont
sous la racine web : le déplacement physique est le lot 2 (§12).

---

## 12. État après le lot 2 multi-clubs : déplacement des fichiers

Le lot 2 fournit le déplacement des fichiers hors de la racine web. C'est une
**opération serveur facultative** : GVV la propose sans l'imposer, et une installation
qui ne la fait pas continue de fonctionner comme avant, protégée par les règles des §6.2
à §6.5.

**Signalement.** Tant que l'opération n'est pas faite, GVV la signale :

- une alerte rouge, refermable pour la session, sur le tableau de bord des
  administrateurs et sur la page des migrations, avec la commande exacte à lancer ;
- `php index.php operations` liste les opérations à faire et rend un code de retour non
  nul s'il reste une opération de sécurité, pour une supervision ou un script de
  déploiement.

L'état est constaté sur le serveur à chaque consultation : une restauration de base ne le
fausse pas.

**Déroulement.** Sur le serveur, avec un utilisateur du groupe du serveur web :

1. Créer la racine des données hors de la racine web, par exemple
   `sudo install -d -o $USER -g www-data -m 2770 /var/lib/gvv`.
2. Suspendre les tâches planifiées de l'instance (sauvegardes, envois).
3. Supprimer les journaux anciens devenus inutiles, qui sinon seraient copiés eux aussi.
4. Lancer la commande donnée par l'alerte avec `--dry-run` : elle annonce le nombre et la
   taille des fichiers, et le nombre de références en base qui ne pointent déjà sur aucun
   fichier.
5. Lancer la même commande sans `--dry-run`, avec `--url=<adresse de l'instance>` pour le
   contrôle final, et `--web-root=<racine servie>` si le serveur web ne sert pas
   directement le répertoire du code.

Le script met l'instance en maintenance, fait une sauvegarde complète, copie les
fichiers en vérifiant chaque copie, vérifie que les références en base retrouvent leurs
fichiers, puis écrit `application/config/paths.php`. Les fichiers d'origine ne sont
supprimés qu'après cette bascule, et seulement s'ils n'ont pas changé. Toute erreur avant
la bascule arrête l'opération sans les toucher. Il vérifie enfin en ligne qu'un fichier
demandé directement répond 404 (ou 403). Une exécution interrompue se reprend en relançant
la même commande ; `--rollback` remet les fichiers à leur emplacement d'origine.

**Après l'opération.**

- `uploads/` et `backups/` ne contiennent plus que leurs `.htaccess` de protection ; les
  fichiers ne sont plus servis que par GVV, après contrôle des droits.
- Les scripts de sauvegarde, de restauration des médias et de sauvegarde hors site
  trouvent les fichiers par `php index.php paths <type>`.
- Les règles des §6.2 à §6.5 peuvent rester en place, en défense en profondeur.

**Pièges constatés sur un hébergement avec panneau de contrôle** (HestiaCP ou équivalent) :

- le PHP du site a souvent un `open_basedir` propre, défini dans son pool PHP-FPM, que le
  script ne voit pas en ligne de commande. Choisir une racine déjà autorisée et non servie,
  par exemple le répertoire `private` du domaine, plutôt que `/var/lib/gvv` ; et donner la
  racine au groupe sous lequel tourne ce PHP, qui n'est pas toujours celui du serveur web ;
- le PHP de la ligne de commande peut ne pas être celui du site : lancer le script et
  `index.php` avec la bonne version (`php8.4`), et mettre `GVV_PHP=php8.4` en tête de la
  crontab pour les scripts de sauvegarde ;
- la crontab et les scripts locaux non suivis par git (`autobackup.sh`) peuvent écrire en
  dur l'ancien chemin `backups/` : sauvegardes, motifs des envois hors site, journaux et
  redirections de sortie. Il faut les retirer. Un motif ou un journal sans dossier est
  cherché dans le répertoire des sauvegardes du club. Un fichier recréé dans `uploads/`
  ou `backups/` fait de nouveau signaler l'opération comme non faite.

Les cases du §10 sur le déplacement se cochent installation par installation, une fois
l'opération faite et le contrôle en ligne réussi.

