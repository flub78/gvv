# Revue de code — PR #144 : pages statiques, lots 4 à 7

*2026-12-20. Branche `feature/pages-statiques`. Revue des fichiers de code
modifiés (bibliothèque `Pages_statiques`, contrôleurs `pages` et
`pages_admin`, modèles, vues, migration 196, tests).*

## Bilan

Le code suit les conventions du projet. Il est couvert par des tests
PHPUnit et Playwright qui passent, et les contrôles d'accès sont
centralisés dans `Pages_statiques::acces()`. Le lot 7 ne laisse aucune
référence aux procédures dans le code, et les anciennes adresses
respectent la règle d'accès de la page avant de rediriger.

La revue ne trouve aucun défaut bloquant. Le problème principal est la
mémoire consommée par l'import d'une archive volumineuse.

## Problèmes, par criticité décroissante

### 1. Import : pas de plafond sur le total décompressé — moyen

`Pages_statiques::lire_archive()` borne chaque entrée : 200 entrées au
plus, 1 Mo pour le markdown, `pages_image_max_ko` (5 Mo) par image. Mais
les images validées restent toutes en mémoire dans `$images`.

Une archive de 200 entrées très compressibles (un en-tête PNG valide
suivi de zéros) pèse quelques kilo-octets. Décompressée, elle représente
jusqu'à 1 Go, et la limite mémoire de PHP est de 128 Mo.

**Conséquence** : erreur fatale (page 500), au lieu du refus expliqué que
demande la conception. L'action est réservée aux administrateurs du club,
donc l'impact est limité.

**Correction proposée** : cumuler la taille lue et refuser l'archive
au-delà d'un budget global, par exemple 50 Mo, avec un nouveau message de
langue. Ajouter un cas au test d'import.

### 2. Méthode morte : `Pages_emplacements_model::du_menu()` — faible

Plus aucun appelant : `des_menus()` l'a remplacée quand la lecture des
entrées de menu a été regroupée en une requête.

**Correction proposée** : la supprimer.

### 3. Rendu des cases à cocher dupliqué — faible

`rendu()` et `rendu_pdf()` contiennent la même expression régulière
`/<li>\[( |x|X)?\]\s*/` et la même détection de la case cochée. Seul le
HTML produit diffère.

**Correction proposée** : une méthode privée
`cases_a_cocher($html, callable $case)` qui reçoit l'état coché et le
rang de la case.

### 4. Fonction JavaScript de copie dupliquée — faible

`copierSelection()` (`pages/bs_voir.php`) et `copier()`
(`pages_admin/bs_formView.php`) reprennent le même repli
`execCommand('copy')` quand `navigator.clipboard` est absent (adresse en
HTTP).

**Correction proposée** : un petit fichier
`assets/javascript/copie_presse_papier.js` inclus par les deux vues.

### 5. Contrôle d'accès des entrées de menu : une requête par page réservée — faible

`navigable()` appelle `peut_voir()` pour chaque entrée. Pour une page
réservée à des rôles, `acces()` lit les rôles de la page avec
`pages_model->roles()`, une requête par page. La barre de menu étant
affichée sur chaque écran, cela fait N requêtes supplémentaires par
écran. Les rôles de l'utilisateur, eux, sont en cache.

Avec quelques pages, c'est négligeable.

**Correction proposée**, seulement si le nombre de pages grandit : lire en
une requête les rôles de toutes les pages des entrées.

### 6. `Pages_statiques` concentre trop de responsabilités — faible (maintenabilité)

874 lignes et 28 méthodes publiques : accès, rendu HTML, rendu PDF,
images, archive, import, navigation (menus, tableaux de bord, recherche).
Chaque partie est simple, mais la classe grossit à chaque lot.

**Correction proposée**, à discuter et pas dans cette PR : sortir
l'archive et l'import dans `Pages_archive`, et la navigation dans
`Pages_navigation`. L'accès reste dans `Pages_statiques`, qu'elles
utilisent.

### 7. Modification d'un rattachement non testée — faible (tests)

Les tests couvrent l'ajout et la suppression d'un rattachement, pas sa
modification (`?emplacement=<id>` puis enregistrement). Un test
temporaire lancé pendant la revue a confirmé que la modification
fonctionne et met à jour l'entrée sans la dupliquer.

**Correction proposée** : ajouter ce cas à
`pages-statiques-rattachements.spec.js`.

## Points vérifiés sans remarque

- **Migration 196** : elle écrit au journal chaque procédure avec sa page
  avant de supprimer la table. Le `down()` la recrée vide, ce qui est
  documenté. Le test de migration restaure l'état initial de la base.
- **Anciennes adresses** : la règle d'accès de la page s'applique avant
  la redirection, et une page réservée ne révèle pas son adresse au
  visiteur. La redirection est temporaire (302).
- **Exports** :
  - les fichiers temporaires sont créés sous `gvv_tmp_path()` et
    supprimés après envoi ;
  - l'envoi passe par l'exception documentée de `UploadsNoDirectUrlTest`.
- **Import** :
  - les noms d'entrée sont contrôlés avant toute lecture ;
  - chaque lecture est bornée ;
  - le type d'image est reconnu par le contenu et doit correspondre à
    l'extension ;
  - une page créée puis en échec est supprimée.
- **Navigation** : seules les pages publiées et visibles apparaissent, et
  les tables absentes sont ignorées.

## Suivi des corrections

| # | Problème | Criticité | État |
|---|---|---|---|
| 1 | Plafond global de l'import | moyenne | fait : `pages_import_max_ko` (50 Mo), message, test PHPUnit |
| 2 | `du_menu()` morte | faible | fait : supprimée |
| 3 | Cases à cocher dupliquées | faible | fait : `cases_a_cocher()` |
| 4 | Copie JS dupliquée | faible | fait : `copie_presse_papier.js` ; l'échec de copie d'une citation est désormais signalé |
| 7 | Test de modification d'un rattachement | faible | fait : étape ajoutée au test d'administration |
| 5 | Rôles des pages lus un par un | faible | à surveiller |
| 6 | Découpage de `Pages_statiques` | faible | à discuter |
