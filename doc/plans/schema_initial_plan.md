# Plan — Schéma initial de la base construit à partir des migrations

Date : 10 décembre 2026
Statut : réalisé (2026-12-11), branche `feature/schema-initial-base`

---

## Contexte

Une installation neuve crée la base à partir de `install/gvv_init.sql` : la structure, puis des données minimales (utilisateurs de test, rôles, réglages de départ). Ce fichier est aujourd'hui produit par la carte « Schéma initial DB » (`admin/generate_initial_schema`), qui exporte la structure de la base de développement, une copie de production.

Problèmes constatés :

- `gvv_init.sql` est au niveau 103 alors que le code est au niveau 188. Une installation neuve part donc d'un niveau ancien et doit passer 85 migrations.
- Une migration peut être correcte sur les bases existantes et échouer sur une base neuve. C'est le cas de la migration 130, découvert le 10 décembre 2026 en installant le club d'essai du lot 3 : rien ne vérifie ce chemin.
- La structure exportée est celle de la copie de production, pas celle que produisent les migrations : modifications faites à la main, tables laissées par des tests, compteurs `AUTO_INCREMENT` hérités des données réelles (56 tables concernées).
- La carte passe le mot de passe de la base sur la ligne de commande de `mysqldump`.
- La génération dépend d'une action manuelle que rien ne rappelle.

## Objectif

`gvv_init.sql` est toujours au niveau du code. Il est construit à partir du `gvv_init.sql` précédent auquel on applique les nouvelles migrations, dans une base de travail. Chaque migration est ainsi essayée sur une base neuve au moment où elle est écrite, sur le poste de développement, et non chez un club au moment de son installation.

## Décisions

| Point | Décision |
|---|---|
| Point de départ | Le `gvv_init.sql` en vigueur : le dernier schéma vérifié. On ne lui applique que les migrations ajoutées depuis. |
| Base de travail | Base dédiée `gvv_schema`, avec son propre utilisateur MySQL qui n'a de droits que sur elle. Créée une fois par l'administrateur du poste. Jamais la base de développement. |
| Exécution | Commande en ligne de commande, utilisable par un développeur ou un agent IA ; refusée depuis le web. Paramètres de la base de travail dans un fichier non suivi par git, à partir d'un modèle documenté. |
| Échec d'une migration | La commande s'arrête, affiche la migration et l'erreur SQL, et laisse `gvv_init.sql` intact. |
| Contenu produit | Structure et données de la base de travail : les données minimales du `gvv_init.sql` précédent, complétées par celles que les migrations insèrent (rôles, réglages, types de documents, alarmes…), et le niveau de migration atteint. Sans compteur `AUTO_INCREMENT` ni ligne variable (version de l'outil, serveur, date), une ligne par enregistrement, pour que deux générations sans nouvelle migration donnent un fichier identique et que les différences restent lisibles en revue. |
| Données minimales | Portées par `gvv_init.sql` lui-même, d'une génération à la suivante (décision du 2026-12-11). Les ajouter en dur après un export de la structure seule perdrait les données insérées par les migrations : 8 migrations postérieures au niveau 103 en insèrent. Les données écrites en dur dans le contrôleur `admin` disparaissent avec la carte. |
| Mot de passe de la base | Par un fichier d'options temporaire, comme les sauvegardes depuis l'étape 7 du lot 3. |
| Garde-fou | Un test PHPUnit sans base de données échoue si le niveau inscrit dans `gvv_init.sql` diffère de `migration_version`. La consigne dit quand lancer la commande ; le test empêche de l'oublier. |
| Carte « Schéma initial DB » | Supprimée, avec son action, sa vue, ses libellés dans les trois langues et le lien du tableau d'administration. |

## Étapes

### Étape 0 — Base de travail (0,25 j)

- Script de préparation, lancé une fois avec les droits d'administration MySQL : base `gvv_schema` et utilisateur dédié.
- Modèle documenté du fichier de paramètres, non suivi par git.

**Résultat (2026-12-11).**
- `bin/preparer_base_schema.sh` :
  - crée la base `gvv_schema` (utf8mb4, comme la base de développement) et l'utilisateur `gvv_schema`, avec tous les droits sur cette base et aucun autre ;
  - écrit `application/config/schema_db.php` (droits 0600, ignoré par git) avec un mot de passe tiré au hasard ;
  - vérifie ensuite que l'utilisateur atteint sa base et ne voit aucune autre base.
- Garde-fous du script :
  - il refuse la base de développement et les noms invalides ;
  - relancé, il garde la base, l'utilisateur et le mot de passe ;
  - le mot de passe ne passe jamais sur une ligne de commande : les ordres SQL sont envoyés sur l'entrée standard ;
  - `--dry-run` affiche les ordres, mot de passe masqué, sans rien toucher.
- Modèle : `application/config/schema_db.example.php`.
- Test : `PreparerBaseSchemaTest` (simulation, refus de la base de développement, refus d'un nom invalide).

### Étape 1 — Commande de génération (1,5 j)

- Vide la base de travail, y charge `gvv_init.sql`, applique les migrations jusqu'à `migration_version`, exporte la structure et les données, et réécrit `gvv_init.sql`.
- Sortie stable, sans compteur ni ligne variable.
- Tests : génération deux fois de suite sans changement donnant un fichier identique ; migration en échec laissant `gvv_init.sql` intact ; mot de passe absent de la ligne de commande.

**Résultat (2026-12-11).**
- Commande `php bin/gvv_schema_initial.php`, avec `GVV_TENANT=<club>` en hébergement commun, comme toute commande de GVV. Options pour les tests et les cas particuliers : `--source`, `--destination`, `--parametres`, `--migrations`, `--niveau`.
- Organisation : le script `bin/` passe ses options au contrôleur `schema_initial`, réservé à la ligne de commande (404 depuis le web). Le travail est fait par la bibliothèque `Generateur_schema`.
- Déroulement : la base de l'application est remplacée par la base de travail le temps des migrations, puis rétablie quoi qu'il arrive. La commande refuse une base de travail qui serait la base du club.
- Le fichier n'est remplacé qu'en cas de succès complet, d'un seul coup.
- Mot de passe : par le fichier d'options temporaire de la bibliothèque `Database`.
- Stabilité :
  - l'export est rechargé puis réexporté, car MariaDB réordonne les index d'une table rechargée ; sans ce passage, le fichier ne se stabilisait qu'à la génération suivante ;
  - les lignes propres à l'outil d'export et les clauses `DEFINER` sont retirées ;
  - les dates enregistrées par une migration sont celles de la génération où elle entre dans `gvv_init.sql`, puis ne bougent plus.
- Essai sur un fichier temporaire : niveau 103 → 188 en 8 s, 121 tables. Le fichier produit se charge sans erreur avec le découpage de l'assistant d'installation. `install/gvv_init.sql` n'est pas encore remplacé (étape 2).
- Tests : `SchemaInitialGenerationTest` (stabilité, migration en échec, base du club refusée, mot de passe absent des commandes). Suites PHPUnit complètes vertes dans les deux modes.

### Étape 2 — Rattrapage du niveau 103 au niveau 188 (0,5 j)

- Première génération. La correction de la migration 130 (lot 3) en est le préalable.
- Installation neuve par l'assistant à partir du nouveau fichier : base au niveau 188, connexion de l'administrateur créé, tableau de bord affiché.

**Résultat (2026-12-11).**
- `install/gvv_init.sql` est régénéré du niveau 103 au niveau 188 : 121 tables. Une deuxième génération le laisse inchangé.
- Contenu vérifié :
  - toutes les tables sont créées par une migration ;
  - aucune table laissée par des tests n'est transmise ;
  - `mails`, supprimée par la migration 126, disparaît.
- Installation neuve vérifiée :
  - sur une copie propre du code (les fichiers suivis par git et le nouveau `gvv_init.sql`), servie par le serveur intégré de PHP, puisque l'assistant est désactivé sur gvv.net en hébergement commun ;
  - avec la base de travail comme base vide ;
  - les 9 étapes de l'assistant passent sans erreur ; la base est au niveau 188 avec 121 tables ;
  - l'administrateur créé se connecte, et le tableau de bord s'affiche avec ses rubriques d'administration ;
  - aucune erreur au journal.
- Cette vérification devient un test automatique à l'étape 5 (décision du 2026-12-11).

### Étape 3 — Garde-fou et consignes (0,25 j)

- Test PHPUnit du niveau de `gvv_init.sql`.
- `doc/AI_INSTRUCTIONS.md` (CLAUDE.md) : après l'ajout d'une migration, lancer la commande et committer `gvv_init.sql` avec la migration.
- `doc/development/workflow.md`, partie migration : même consigne, et préparation de la base de travail.

**Résultat (2026-12-11).**
- `SchemaInitialNiveauTest` (suite unitaire, sans base de données) compare le niveau inscrit dans `gvv_init.sql` à `migration_version`. Son message d'échec dit quoi faire. Vérifié sur un fichier en retard d'un niveau.
- `CLAUDE.md` (`doc/AI_INSTRUCTIONS.md`) : consigne dans l'étape « Database Migration » du déroulé, dans la règle 7 et dans le piège 5. En cas d'échec d'une migration, la corriger ; si la base de travail manque, demander de la préparer.
- `doc/development/workflow.md` : nouvelle partie « Schéma initial d'une installation neuve » (commande, commit avec la migration, préparation de la base de travail).

### Étape 4 — Suppression de la carte (0,25 j)

- Action `admin/generate_initial_schema` et ses données minimales écrites en dur, vue `admin/bs_initial_schema_generation.php`, carte du tableau de bord et lien de `admin/bs_admin.php`, libellés `db_card_gen_schema` (français, anglais, néerlandais).
- Ancienne copie suivie `install/gvv_init.sql.backup_20251224_105514`.
- Test HTTP : l'ancienne adresse de la carte n'est plus servie.

**Résultat (2026-12-11).**
- Retirés :
  - l'action `admin/generate_initial_schema` et les données minimales écrites en dur (`_generate_minimal_test_data`), soit 315 lignes d'`admin.php` ;
  - la vue `admin/bs_initial_schema_generation.php` ;
  - la carte du tableau de bord et celle d'`admin/bs_admin.php` ;
  - les libellés `db_card_gen_schema` et `db_desc_for_install`, qui ne servaient qu'à elle, dans les trois langues ;
  - `install/gvv_init.sql.backup_20251224_105514`.
- `doc/devops/ci_cd_plan.md` renvoie maintenant à `admin/generate_test_database`, la fonction qui produit réellement la base de test chiffrée.
- Test : `schema-initial-carte-retiree.spec.js`. Aucune carte ne propose plus l'ancienne fonction, et son adresse répond 404 ; avant la suppression, elle répondait 403.
- Suites PHPUnit complètes et specs Playwright des tableaux de bord vertes.

### Étape 5 — Test d'une installation neuve et non-régression (0,75 j)

- Test Playwright d'une installation neuve, qui refait automatiquement la vérification de l'étape 2 :
  - copie propre du code (fichiers suivis par git, avec le `gvv_init.sql` du poste), servie par le serveur intégré de PHP sur un port local ;
  - base de travail comme base vide ;
  - déroulé de l'assistant, connexion de l'administrateur créé, tableau de bord affiché ;
  - serveur arrêté et copie supprimée, y compris en cas d'échec ;
  - ignoré si la base de travail n'est pas préparée.
- Suites PHPUnit complètes et tests Playwright du tableau de bord d'administration.

**Résultat (2026-12-11).**
- `installation-neuve.spec.js` :
  - copie des fichiers suivis par git dans un répertoire temporaire, servie par `bin/php8 -S` sur un port libre ;
  - déroulé des 9 étapes de l'assistant, chacune vérifiée ; réinitialisation forcée si la base de travail contient déjà des tables ;
  - vérifie la base au niveau de `migration_version`, la connexion de l'administrateur créé et l'accès à l'administration du club depuis le tableau de bord ;
  - environ 10 s ; ni copie ni serveur ne restent après le test.
- Correction en chemin : la création de `application/logs` dans la copie, signalée par le garde-fou des chemins Playwright, était inutile. Une vraie installation crée ce répertoire à l'étape 10 de l'assistant, et l'application fonctionne sans lui.
- Non-régression :
  - PHPUnit : 2 570 tests, 0 échec, en hébergement commun ; en instance, le seul échec était ce même signalement, corrigé depuis ;
  - Playwright, dans les deux modes : installation neuve, carte retirée et 4 specs des tableaux de bord, soit 18 tests réussis.
- Revue de code de la PR #127 (`doc/reviews/pr127_schema_initial.md`). Points 1 à 7 corrigés, point 8 non retenu :
  - la génération est refusée si le compte de la base de travail voit une autre base, si bien qu'une base de club désignée par erreur n'est jamais vidée ;
  - elle est refusée aussi si les migrations créent un déclencheur ou une procédure, que l'assistant ne sait pas charger ;
  - les erreurs de l'export sont rapportées ;
  - le test d'installation tire le mot de passe de l'administrateur à chaque exécution et n'enregistre pas de trace.

## Hors périmètre

- `install/dusk_tests.sql`, ancienne base de test proposée par l'assistant d'installation : retirée le 2026-12-21 avec les tests Dusk, aucune base de données n'est plus versionnée.
- Réécriture des anciennes migrations : on ne corrige que celles qui échouent sur une base neuve, comme la migration 130.

## Suivi

- [x] Étape 0 — base de travail (2026-12-11)
- [x] Étape 1 — commande de génération (2026-12-11)
- [x] Étape 2 — rattrapage du niveau 103 au niveau 188 (2026-12-11)
- [x] Étape 3 — garde-fou et consignes (2026-12-11)
- [x] Étape 4 — suppression de la carte (2026-12-11)
- [x] Étape 5 — test d'une installation neuve et non-régression (2026-12-11)
