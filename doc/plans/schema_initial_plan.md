# Plan — Schéma initial de la base construit à partir des migrations

Date : 10 décembre 2026
Statut : à réaliser, sur une branche dédiée après le lot 3 multi-clubs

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
| Contenu produit | Structure sans données, avec les compteurs `AUTO_INCREMENT` remis à zéro et sans ligne variable (date d'export, version du serveur), pour que deux générations identiques donnent un fichier identique et que les différences restent lisibles en revue. Puis les données minimales, et le niveau de migration atteint. |
| Données minimales | Sorties du contrôleur `admin` vers un emplacement partagé, utilisé par la commande seule. |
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

- Vide la base de travail, y charge `gvv_init.sql`, applique les migrations jusqu'à `migration_version`, exporte la structure, ajoute les données minimales et réécrit `gvv_init.sql`.
- Données minimales déplacées hors du contrôleur `admin`.
- Sortie stable, sans compteur ni date variable.
- Tests : génération deux fois de suite sans changement donnant un fichier identique ; migration en échec laissant `gvv_init.sql` intact ; mot de passe absent de la ligne de commande.

### Étape 2 — Rattrapage du niveau 103 au niveau 188 (0,5 j)

- Première génération. La correction de la migration 130 (lot 3) en est le préalable.
- Installation neuve par l'assistant à partir du nouveau fichier : base au niveau 188, connexion de l'administrateur créé, tableau de bord affiché.

### Étape 3 — Garde-fou et consignes (0,25 j)

- Test PHPUnit du niveau de `gvv_init.sql`.
- `doc/AI_INSTRUCTIONS.md` (CLAUDE.md) : après l'ajout d'une migration, lancer la commande et committer `gvv_init.sql` avec la migration.
- `doc/development/workflow.md`, partie migration : même consigne, et préparation de la base de travail.

### Étape 4 — Suppression de la carte (0,25 j)

- Action `admin/generate_initial_schema`, vue `admin/bs_initial_schema_generation.php`, carte du tableau de bord et lien de `admin/bs_admin.php`, libellés `db_card_gen_schema` (français, anglais, néerlandais).
- Ancienne copie suivie `install/gvv_init.sql.backup_20251224_105514`.
- Test HTTP : l'ancienne adresse de la carte n'est plus servie.

### Étape 5 — Non-régression (0,25 j)

- Suites PHPUnit complètes et tests Playwright de l'assistant d'installation et du tableau de bord d'administration.

## Hors périmètre

- `install/dusk_tests.sql`, base de test proposée par l'assistant d'installation : même problème de retard, à traiter séparément si besoin.
- Réécriture des anciennes migrations : on ne corrige que celles qui échouent sur une base neuve, comme la migration 130.

## Suivi

- [x] Étape 0 — base de travail (2026-12-11)
- [ ] Étape 1 — commande de génération
- [ ] Étape 2 — rattrapage du niveau 103 au niveau 188
- [ ] Étape 3 — garde-fou et consignes
- [ ] Étape 4 — suppression de la carte
- [ ] Étape 5 — non-régression
