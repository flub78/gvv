# Conception : pages statiques

*Statut : validé — 2026-12-20. Exigences : [PRD pages statiques](../prds/pages_statiques_prd.md). Plan : [plan pages statiques](../plans/pages_statiques_plan.md).*

## 1. Vue d'ensemble

Un module neuf remplace le module Procédures. Il en reprend ce qui fonctionne (rendu markdown par Parsedown en mode sûr, PDF par TCPDF, envoi des fichiers par `File_response`) et y ajoute le contrôle d'accès, les rattachements et les échanges de contenu.

![Composants](diagrams/pages_statiques_composants.png)

*Conventions des diagrammes : [PlantUML dans GVV](../development/plantuml_conventions.md#composants).*

Séparation des responsabilités :

* **`pages`** (contrôleur, dérivé de `MY_Controller`, sans connexion obligatoire) : tout ce qu'un lecteur fait sur une page (lire, image, `.md`, PDF, archive). Il ne décide rien lui-même : il demande l'accès à la bibliothèque.
* **`pages_admin`** (contrôleur, dérivé de `Gvv_Controller`, réservé à `club-admin`) : liste, édition, images, rattachements, import. Tables et formulaires par `Gvvmetadata`.
* **`Pages_statiques`** (bibliothèque) : règle d'accès, rendu, exports, import. Seul point qui connaît le répertoire des images et le format de l'archive.
* **`pages_model`, `pages_emplacements_model`** : accès aux tables, sans règle métier.
* **Navigation** (menu, tableaux de bord, recherche du menu) : demande à la bibliothèque les emplacements que l'utilisateur courant peut voir.

## 2. Données

![Schéma](diagrams/pages_statiques_schema.png)

*Conventions des diagrammes : [PlantUML dans GVV](../development/plantuml_conventions.md#entité-association).*

* **Le markdown est en base**, pas dans un fichier : il suit la sauvegarde de la base, se copie et s'exporte sans lecture de fichier, et le multi-clubs l'isole avec la base du club.
* **Les images sont des fichiers**, dans `uploads/pages/<id>/` sous la racine des données du club (`gvv_upload_path`). Le répertoire porte l'identifiant, pas le slug : changer le slug ne déplace rien. Elles sont incluses dans la sauvegarde des médias, qui archive `uploads/`.
* **`slug`** : fixé à la création à partir du titre, modifiable seulement par une action explicite de l'administrateur. L'adresse publique est `pages/<slug>`.
* **`acces`** : `public`, `connectes` ou `roles` ; la liste des rôles (`pages_roles.role`, nom de `types_roles`) n'a de sens que pour `roles`.
* **`pages_emplacements`** : un rattachement par ligne. `menu` est une clé de menu fermée (§4.1) ; `tableau_de_bord` reprend les valeurs des raccourcis (`user`, `flights`…), `rubrique` le sous-titre où ranger la carte.
* **`procedure_id`** : identifiant de la procédure reprise, seul moyen de rediriger ses anciennes adresses une fois la table `procedures` supprimée.
* **Jeu de caractères** : les tables sont en `utf8mb4`, mais GVV se connecte en `utf8`, qui refuse les caractères sur 4 octets (emoji, fréquents dans les procédures) et les altère à la lecture. Les modèles des pages passent la connexion en `utf8mb4` le temps de leurs requêtes, puis rétablissent le jeu de caractères d'origine. Le reste de GVV n'est pas touché.

## 3. Accès

![Contrôle d'accès](diagrams/pages_statiques_acces.png)

*Conventions des diagrammes : [PlantUML dans GVV](../development/plantuml_conventions.md#activité).*

* Une seule méthode de la bibliothèque, `peut_voir($page, $user_id)`, applique cette règle. Lecture, images, exports, menu, tableaux de bord et recherche l'appellent tous : une image ou un export n'est jamais plus accessible que sa page.
* « Un des rôles, dans une section quelconque » s'appuie sur `Gvv_authorization::has_any_role($user_id, $roles, NULL)`.
* Une page non publiée répond 404 à tout autre qu'un administrateur du club : son existence ne fuit pas.
* La redirection vers la connexion conserve l'adresse demandée (`requested_url`), comme pour les autres pages protégées.
* Le refus répond 403 avec une page qui nomme les rôles requis : le membre comprend pourquoi, sans voir le contenu.
* Les noms d'action du contrôleur (`voir`, `image`, `markdown`, `pdf`, `archive`) ne peuvent pas servir de slug : `pages/<slug>` ne les masquerait pas.

## 4. Navigation

### 4.1 Menu

* Les menus de la barre qui peuvent recevoir des pages ont une clé : `gestion`, `vols_decouverte`, `membres`, `planeurs`, `avions`, `compta`, `ecritures`, `aide`, `dev`. La liste et les libellés sont définis une fois dans la bibliothèque, qui sert aussi la liste de choix de l'administrateur.
* Chaque menu se termine par l'appel d'un helper qui ajoute les entrées des pages placées sous sa clé et visibles par l'utilisateur. Le menu « Aide », défini dans les fichiers de menu propres au club (`bs_menu_<club>.php`), l'appelle aussi.
* Une entrée n'apparaît que si son menu est lui-même affiché pour l'utilisateur. L'écran des rattachements le signale à l'administrateur : un menu réservé (tous sauf Membres et Aide) ne montre la page qu'à ceux qui voient ce menu.
* Menu, tableaux de bord et recherche ne montrent que les pages publiées, administrateur compris : un brouillon se retrouve dans la liste des pages.

### 4.2 Tableaux de bord

* Les cartes des pages se comportent comme les raccourcis de tableau de bord : `welcome::_section_data()` ajoute les emplacements de type tableau de bord, filtrés par `peut_voir`, à `shortcuts_by_section`, dans le format des raccourcis. Le rendu (`render_dashboard_shortcut_cards`) est donc le même et la carte se range dans la rubrique choisie.
* Les raccourcis eux-mêmes ne changent pas : les cartes des pages ne sont pas stockées dans `dashboard_shortcuts`, pour que la règle d'accès des pages (plusieurs rôles, public) ne soit pas ramenée au seul `role_required` des raccourcis.

### 4.3 Recherche du menu

* La recherche trouve déjà les entrées de menu (lues dans la page) et les cartes (lues dans les tableaux de bord générés). Les pages placées y apparaissent donc sans autre travail.
* `welcome/recherche_menu` ajoute les pages publiées et visibles qui n'ont aucun emplacement, avec le chemin « Pages ».

## 5. Affichage et exports

* **Rendu** : Parsedown en mode sûr (pas de HTML brut, pas de script). Après le rendu, une image dont la source est un simple nom de fichier est réécrite vers `pages/image/<slug>/<fichier>`. Les cases à cocher sont rendues comme dans les procédures.
* **Cadre** : `bs_header`, `bs_menu`, `bs_banner`, `bs_footer`, comme toute page. `bs_menu` n'affiche les menus qu'à un utilisateur connecté : un visiteur voit la barre réduite.
* **Copie** : le markdown est placé dans la page, dans un élément caché ; un bouton le copie avec l'API presse-papier du navigateur et affiche le résultat.
* **`.md`** : le markdown tel quel, en `text/markdown`, nommé `<slug>.md`.
* **PDF** : le HTML du rendu passé à TCPDF. Les images jointes y sont intégrées (`@` suivi des données), TCPDF refusant les chemins locaux, et réduites à la largeur de la page ; une image absente ou d'un autre site est omise, TCPDF n'allant rien chercher sur le réseau. Le titre ouvre le document, comme dans les procédures.
* **Archive** : un zip à plat contenant `<slug>.md`, les images, et un `page.json` (`format: "gvv-page"`, `version`, `titre`, `slug`). Le markdown cite les images par leur nom : décompressée, l'archive s'affiche telle quelle dans un lecteur de markdown.

## 6. Import

* L'archive est lue avec `ZipArchive` sans jamais être décompressée telle quelle : chaque entrée est validée par son nom (sans répertoire, sans `..`), lue en mémoire avec une longueur bornée (la taille annoncée par l'archive n'est pas crue), le total lu étant lui aussi plafonné par un paramètre de `config/pages_statiques.php`, puis écrite sous le répertoire de la nouvelle page. Cela écarte le « zip slip » corrigé ailleurs dans GVV et les archives qui gonflent à la décompression.
* Validation avant toute écriture : `page.json` présent et de format connu, un seul `.md`, toute autre entrée est une image acceptée (§7). Une archive invalide ne crée rien ; le message donne la première raison.
* La page est créée en brouillon, accès `roles` réservé à `club-admin`, sans emplacement. Si le slug existe, un suffixe numérique est ajouté et signalé.

## 7. Images

* Types acceptés : PNG, JPEG, GIF, WebP, vérifiés par le contenu (`getimagesize`) et non par l'extension. SVG refusé : il peut contenir du script.
* Taille maximale fixée par un paramètre de configuration (`config/pages_statiques.php`).
* L'extension du nom rangé suit le type réel du fichier.
* Répertoire et fichiers créés modifiables par le groupe, quel que soit l'umask du serveur : sauvegardes et maintenance doivent pouvoir les retirer.
* Nom de fichier normalisé (minuscules, caractères sûrs) ; un nom déjà présent est refusé avec un message, pour ne pas changer silencieusement une image citée par le markdown.
* L'aperçu de l'éditeur est rendu par le serveur avec la même méthode que la page publiée : ce que voit l'administrateur est ce que liront les membres.

## 8. Reprise des procédures

* Une migration crée les tables puis reprend chaque procédure : une page par ligne de `procedures`, slug dérivé du nom de la procédure (`inscription_club` → `inscription-club`), markdown lu dans son fichier, images copiées depuis `uploads/procedures/<nom>/`, état brouillon, accès réservé à `club-admin`, `procedure_id` renseigné. Une procédure sans fichier donne une page au markdown vide.
* La table `procedures` et ses fichiers ne sont pas supprimés par cette migration. Son `down()` supprime seulement les tables des pages ; il ne supprime aucun fichier, les images copiées restent sur le disque. La reprise peut être rejouée : une procédure déjà reprise est ignorée.
* Seules les images sont reprises ; les autres fichiers joints d'une procédure sont signalés au journal et restent dans son répertoire. Toute insertion refusée par la base arrête la migration avec le message de la base.
* Une seconde migration (196), au dernier lot, supprime la table `procedures` une fois le module retiré, après avoir écrit au journal chaque procédure et sa page ; les fichiers de `uploads/procedures/` restent sur le disque. Les anciennes adresses `procedures/view/<id>` (et `pdf`) restent routées vers `pages`, qui redirige grâce à `procedure_id`, après la règle d'accès de la page.

## 9. Choix écartés

* **Faire évoluer le module Procédures** : écarté par le PRD ; le nom resterait trompeur.
* **Stocker les cartes dans `dashboard_shortcuts`** : une seule règle d'accès par carte (`role_required`) ne couvre ni le public ni plusieurs rôles (§4.2).
* **Markdown dans un fichier** comme les procédures : la base suffit, et simplifie sauvegarde, copie et isolation.
* **Rattachement à n'importe quel menu par son libellé** : fragile (libellés traduits ou propres au club) ; une liste fermée de clés est stable.
