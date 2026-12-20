# Plan de développement — Pages statiques

*Branche `feature/pages-statiques`. Exigences : [PRD](../prds/pages_statiques_prd.md). Conception : [note de conception](../design_notes/pages_statiques_design.md).*

## 1. Découpage

Chaque lot laisse GVV utilisable et se termine par ses tests. Les lots 1 à 3 donnent un module complet pour un administrateur ; les lots suivants ajoutent la navigation, les échanges de contenu et le retrait des procédures.

| Lot | Contenu | Conception | État |
|---|---|---|---|
| 1 | Tables, reprise des procédures, modèles | §2, §8 | fait |
| 2 | Lecture d'une page et règle d'accès | §3, §5 (rendu, cadre) | fait |
| 3 | Administration : pages, images, accès | §1, §7 | fait |
| 4 | Rattachements : menu, tableaux de bord, recherche | §4 | fait |
| 5 | Copie, `.md`, PDF, archive | §5 (exports) | fait |
| 6 | Import d'une archive | §6 | fait |
| 7 | Retrait du module Procédures | §8 | fait |

## 2. Lot 1 — Tables, reprise, modèles

- [x] Migration 194 : tables `pages`, `pages_roles`, `pages_emplacements` (colonnes d'audit comprises) ; reprise de chaque procédure en page (markdown lu dans son fichier, images copiées dans `uploads/pages/<id>/`, brouillon, accès réservé à `club-admin`, `procedure_id`), rejouable, en `utf8mb4`. `down()` supprime les tables des pages, sans toucher aux fichiers.
- [x] `config/migration.php` à 194, `install/gvv_init.sql` regénéré.
- [x] `pages_model` (lecture par slug et par procédure, liste, slug normalisé et unique, rôles) et `pages_emplacements_model`, en `utf8mb4`.
- [x] Métadonnées `Gvvmetadata` des trois tables et de la liste d'administration.
- [x] Tests PHPUnit (`PagesStatiquesMigrationTest`, `PagesModelTest`) : reprise d'une procédure avec emoji, image reprise et document non repris ; reprise rejouée sans doublon ; descente qui garde les procédures ; slug normalisé et unique ; emoji conservés ; rôles remplacés.
- [x] Base de test : les quatre procédures sont devenues quatre pages en brouillon. Celle de la section planeur ne contient que « smoke test … », reste d'un ancien test.

## 3. Lot 2 — Lecture et accès

- [x] Bibliothèque `Pages_statiques` : `acces()` (OK, introuvable, connexion, refus) et `peut_voir()`, rendu (Parsedown sûr, réécriture des images citées par leur nom, cases à cocher), libellés des rôles pour le refus.
- [x] Contrôleur `pages` (`MY_Controller`) : `voir/<slug>` (routé depuis `pages/<slug>`), `image/<slug>/<fichier>`. Visiteur sur une page non publique : `requested_url` puis connexion ; membre sans le rôle : page de refus (403) qui nomme les rôles requis ; brouillon : 404 sauf administrateur, qui voit un bandeau « Brouillon ». Noms d'action réservés comme slug.
- [x] Vue avec le cadre GVV (menu complet si connecté, barre réduite et lien de connexion sinon), tableaux et images adaptés à la largeur.
- [x] Fichiers de langue `pages_lang.php` (fr, en, nl).
- [x] Tests PHPUnit (`PagesStatiquesAccesTest`) : les trois accès, brouillon, administrateur, page inconnue ; rendu (image jointe réécrite, image externe intacte, script neutralisé, chemin `..` refusé, cases à cocher).
- [x] Tests Playwright (`pages-statiques-lecture.spec.js`) : page publique sans connexion ; visiteur renvoyé à la connexion puis sur la page réservée ; membre sans rôle refusé (403) ; image d'une page réservée refusée à un visiteur ; brouillon introuvable.

## 4. Lot 3 — Administration

- [x] Contrôleur `pages_admin` (`club-admin`) : liste (titre, adresse, état, accès, rattachements), création, modification (titre, slug, état, accès et rôles), suppression avec confirmation (images et emplacements compris). Une saisie incomplète réaffiche le formulaire avec le texte saisi ; un slug pris ou réservé est remplacé et signalé.
- [x] Éditeur markdown avec onglet d'aperçu rendu par le serveur (même rendu que la page publiée). L'éditeur des procédures n'avait pas d'aperçu : rien à reprendre.
- [x] Images : liste avec vignette, téléversement (types vérifiés par le contenu, SVG refusé, taille maximale dans `config/pages_statiques.php`, nom normalisé, extension suivant le type réel, nom déjà présent refusé), suppression ; citation à copier affichée. Messages affichés dans le cadre des images.
- [x] Entrée de menu « Pages statiques » dans l'administration du club et carte sur son tableau de bord.
- [x] Tests PHPUnit (`PagesStatiquesImagesTest`) des validations d'images et de la suppression d'une page ; tests Playwright (`pages-statiques-admin.spec.js`) : créer, joindre une image, la citer, publier, lire en visiteur, supprimer ; saisie incomplète ; accès refusé à un non-administrateur.

## 5. Lot 4 — Rattachements

- [x] Liste fermée des menus et des tableaux de bord, avec leurs libellés, dans la bibliothèque ; helper `pages_statiques` (`pages_menu_entrees()`) appelé à la fin de chaque menu de `bs_menu.php` (y compris le sous-menu Vols de découverte de Gestion) et des menus « Aide » des clubs. Les entrées de menu sont lues en une requête par page affichée.
- [x] Ajout des cartes des pages à `shortcuts_by_section` dans `welcome::_section_data()`.
- [x] Pages sans emplacement dans `welcome/recherche_menu`, avec le chemin « Pages ».
- [x] Cadre « Rattachements » dans la modification d'une page : liste, ajout, modification, retrait (menu ou tableau de bord, rubrique, libellé, icône, couleur, ordre). Avertissement pour un menu réservé, à la saisie et dans le message de résultat ; rappel quand la page est un brouillon. Icône et couleur contrôlées (classe `fa-*`, couleurs proposées).
- [x] Tests PHPUnit (`PagesStatiquesRattachementsTest`) : validation d'un emplacement ; entrées de menu et cartes selon le rôle ; brouillon placé invisible ; pages trouvées par la recherche.
- [x] Tests Playwright (`pages-statiques-rattachements.spec.js`) : une page placée au menu et sur un tableau de bord y apparaît pour un rôle autorisé et pas pour un autre ; une page sans emplacement est trouvée par la recherche ; l'administrateur place une page dans un menu réservé puis la retire ; emplacement sans libellé refusé.

## 6. Lot 5 — Copie et exports

- [x] Barre d'actions de la page : bouton de copie du markdown (presse-papier, repli par sélection copiée hors HTTPS), avec message de résultat ; liens `.md`, PDF, archive.
- [x] `markdown/<slug>` : `.md` seul.
- [x] `pdf/<slug>` : PDF avec les images (intégrées au HTML, réduites à la largeur de la page), tableaux bordés, cases à cocher en champs du PDF ; une image absente ou d'un autre site est omise.
- [x] `archive/<slug>` : zip à plat (`.md`, images, `page.json`).
- [x] Tests PHPUnit (`PagesStatiquesExportsTest`) du contenu de l'archive et du PDF (images présentes, image large réduite, images absentes ou externes omises, cases à cocher) ; test Playwright (`pages-statiques-exports.spec.js`) : copie vérifiée par collage, les trois téléchargements pour un lecteur autorisé, aucun pour un visiteur ni pour un membre sans le rôle.

## 7. Lot 6 — Import

- [x] Import d'une archive depuis la liste de `pages_admin` : validation complète avant écriture, entrées lues une à une en mémoire, lecture bornée quelle que soit la taille annoncée (200 entrées, 1 Mo de markdown, taille maximale d'une image, 50 Mo décompressés au total, réglables dans `config/pages_statiques.php`), extension d'image conforme au contenu ; page créée en brouillon réservée à `club-admin`, sans emplacement, slug suffixé et signalé en cas de doublon ; la page importée s'ouvre en modification.
- [x] Tests PHPUnit (`PagesStatiquesImportTest`) : archive exportée puis importée identique ; adresse libre conservée ; archives refusées (fichier non zip, format inconnu ou plus récent, sans `.md` ou avec deux, entrée `../` ou en sous-répertoire, fichier non image, extension trompeuse) sans rien créer.
- [x] Test Playwright (`pages-statiques-import.spec.js`) : l'administrateur importe l'archive téléchargée d'une page ; une archive illisible est refusée avec sa raison.

## 8. Lot 7 — Retrait des procédures

- [x] Routes `procedures/view/<id>` et `procedures/pdf/<id>` vers `pages/procedure`, qui redirige (302, l'adresse d'une page pouvant changer) par `procedure_id`, après la règle d'accès de la page ; `procedure` ajouté aux slugs réservés.
- [x] Suppression du contrôleur, du modèle, des vues, des fichiers de langue et des métadonnées des procédures, de l'entrée de menu « Procédures », de la clé de carte `db_card_procedures` et de la bibliothèque `File_manager`, qui ne servait qu'aux procédures.
- [x] Migration 196 (la 195 est prise par la suppression du membre payeur) : suppression de la table `procedures`, chaque procédure écrite au journal avec sa page ; le `down()` la recrée vide. Les fichiers `uploads/procedures/` restent sur le disque. `install/gvv_init.sql` regénéré.
- [x] Tests des procédures supprimés (`ProceduresIntegrationTest`, `procedures-edit-markdown-smoke.spec.js`, cas des procédures de `ModuleFileRoutesTest` et des quatre tests d'autorisation) ; `PagesStatiquesMigrationTest` recrée la table le temps du test ; tests `SuppressionProceduresMigrationTest` et `pages-statiques-anciennes-adresses.spec.js`. Ligne « Procédures » retirée du tableau des fonctionnalités de `CLAUDE.md`.
- [x] Aucun écran, texte affiché, entrée de menu ni raccourci ne mentionne plus les procédures. Les anciens PRD, plan et note de conception des procédures portent la mention « Retiré ».

## 9. Clôture

- [x] Suites PHPUnit et Playwright complètes ; documentation des tests regénérée. PHPUnit : 2728 tests, aucun échec. Playwright (2026-12-20) : 1025 réussis, 13 échecs, tous étrangers aux pages statiques et passés en relançant leurs fichiers, sauf trois : deux intermittents (bulletins de maintenance, terrains) et une réservation de test impossible, les aéronefs de la base étant tous réservés sur le créneau visé. La navigation ignore les pages tant que leurs tables n'existent pas (base d'un autre club hébergé pas encore migrée).
- [x] PRD et conception passés au statut « validé ».
