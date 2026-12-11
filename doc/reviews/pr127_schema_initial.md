# Revue de code — PR #127, schéma initial construit à partir des migrations

Branche `feature/schema-initial-base`, comparée à `main` (2026-12-11).
Périmètre : 25 fichiers (+3 089 / −2 618 lignes). Le code nouveau tient dans `Generateur_schema`, le contrôleur `schema_initial`, `bin/gvv_schema_initial.php` et `bin/preparer_base_schema.sh`, auxquels s'ajoutent 5 fichiers de tests. Le reste est la suppression de la carte et la régénération de `install/gvv_init.sql`.

## Synthèse

La conception tient. Le fichier n'est remplacé qu'en cas de succès, et d'un seul coup. La base de l'application est rétablie dans un `finally` après les migrations. Le mot de passe passe par un fichier d'options temporaire. La sortie est stable, grâce au rechargement suivi d'un second export. La commande refuse de tourner depuis le web, et les tests vérifient les chemins d'échec.

Aucun défaut bloquant. Le point le plus sérieux est le garde-fou contre une mauvaise base de travail : il ne protège que la base du club courant. GitGuardian bloque aussi la PR sur un mot de passe fictif.

## Problèmes relevés

### 1. Seule la base du club courant est protégée contre l'effacement — moyenne

`Generateur_schema::generer()` refuse une base de travail qui porte le nom de la base du club servi, et c'est tout. Si `schema_db.php` désigne une autre base réelle, la génération la vide sans prévenir. Cela peut arriver :
- par erreur de saisie ;
- en hébergement commun, avec la base d'un autre club, comme `gvv_essai` sur gvv.net ;
- sur un poste qui garde plusieurs copies de bases de clubs.

Le script de préparation l'évite, car son utilisateur n'a de droits que sur `gvv_schema`. Mais le modèle `schema_db.example.php` propose aussi une configuration à la main, avec un compte qui peut voir d'autres bases.

Correction : avant de vider la base, refuser si le compte de la base de travail voit une autre base qu'elle-même (hors `information_schema`). C'est la règle que le script de préparation vérifie déjà.

### 2. GitGuardian bloque la PR sur l'administrateur fictif du test d'installation — moyenne (fusion)

`playwright/tests/installation-neuve.spec.js` déclare `ADMIN = { username: 'admin_installation', …, password: 'Essai-Installation-1' }`, que GitGuardian classe en « Username Password » (incident 43061500). Le compte n'existe que dans la base de travail le temps du test, mais l'alerte bloque le contrôle et reviendra à chaque nouveau test de ce genre.

Correction :
- tirer le mot de passe au hasard à chaque exécution (`crypto.randomBytes`) ;
- marquer l'incident comme faux positif, puisque la valeur reste dans l'historique de la PR.

### 3. Les déclencheurs seraient perdus sans avertissement — faible

L'export utilise `--skip-triggers`. Cette option est nécessaire, car l'assistant d'installation découpe les requêtes ligne par ligne et ne comprend pas les blocs `DELIMITER` des déclencheurs. Aujourd'hui, aucun déclencheur n'existe : la migration 071 a supprimé celui de la 048. Mais une future migration qui en créerait un produirait un `gvv_init.sql` sans lui, sans aucun message ; les procédures stockées connaîtraient le même sort.

Correction : refuser la génération si la base de travail contient un déclencheur ou une procédure, avec un message qui explique pourquoi.

### 4. Les erreurs de l'export sont masquées — faible

`exporter()` envoie la sortie d'erreur de `mysqldump` vers `/dev/null`. En cas d'échec, le message ne donne que le code de retour.

Correction : récupérer cette sortie dans un fichier temporaire et l'ajouter au message.

### 5. La trace Playwright peut enregistrer le mot de passe de la base de travail — faible

La configuration (`trace: 'on-first-retry'`) enregistre une trace quand un test est relancé après un échec. Le test d'installation saisit le mot de passe de la base de travail dans l'assistant, et cette trace le contiendrait. Elle reste en local, dans `test-results/` que git ignore, mais elle peut être partagée pour un diagnostic.

Correction : désactiver la trace pour cette spec (`test.use({ trace: 'off' })`).

### 6. Résultats non vérifiés lors du rechargement de l'export — détail

Dans `generer()`, les résultats de `tempnam()` et de `file_put_contents()` ne sont pas contrôlés. Un échec reste sans danger : la base rechargée serait vide, et `exporter()` refuserait alors un export sans niveau de migration. Mais le message ne désignerait pas la vraie cause.

Correction : lever une exception explicite.

### 7. Message de succès inadapté hors de l'usage courant — détail

La commande annonce toujours « mis à jour : à committer avec la migration », y compris quand elle écrit dans un fichier temporaire (`--destination`), comme le font les tests.

Correction : réserver ce conseil au cas où la destination est `install/gvv_init.sql`.

### 8. Les migrations qui touchent aux fichiers tournent pendant la génération — détail

La migration 165 écrit sur le disque les fichiers des formulaires présents en base. La base de travail n'en contient aucun, donc rien n'est écrit. Mais une future migration qui agirait sur les fichiers d'après les lignes de la base le ferait sur l'espace de stockage du poste.

Correction : une mention dans `doc/development/workflow.md` (une migration ne doit pas supposer que ses fichiers existent), ou rien.

## Points vérifiés sans remarque

- **Base de l'application** : la base remplacée et `dbforge` sont rétablis dans un `finally`. Le contrôle « base substituée » est fait avant toute migration.
- **Écriture du fichier** : fichier temporaire puis `rename` ; les droits de l'ancien fichier sont conservés.
- **Accès** : le contrôleur répond 404 hors de la ligne de commande (vérifié). Les options du script `bin/` sont contrôlées : `--niveau` doit être un entier, les chemins sont rendus absolus.
- **Script de préparation** : noms et hôte validés, base de développement refusée. Le mot de passe passe sur l'entrée standard ou par `printf`, une commande interne à bash, et le fichier d'options est en 0600.
- **Suppression de la carte** : seules les méthodes prévues ont été retirées. `_unique_by_key` et `_executer_client_mysql` sont toujours utilisés, et aucune référence restante n'a été trouvée.
- **`gvv_init.sql`** : toutes ses tables viennent d'une migration ; il se charge sans erreur avec l'assistant (test `installation-neuve.spec.js`).

## Suivi des corrections

| # | Gravité | Problème | État |
|---|---|---|---|
| 1 | Moyenne | Seule la base du club courant est protégée contre l'effacement | corrigé : refus si le compte de la base de travail voit une autre base ; test |
| 2 | Moyenne (fusion) | Mot de passe fictif du test d'installation signalé par GitGuardian | corrigé : mot de passe tiré à chaque exécution ; incident à marquer comme faux positif sur GitGuardian |
| 3 | Faible | Déclencheurs et procédures perdus sans avertissement | corrigé : génération refusée, en nommant les objets ; test |
| 4 | Faible | Erreurs de `mysqldump` masquées | corrigé : sortie d'erreur ajoutée au message |
| 5 | Faible | Trace Playwright contenant le mot de passe de la base de travail | corrigé : trace désactivée pour cette spec |
| 6 | Détail | Résultats non vérifiés lors du rechargement de l'export | corrigé : exceptions explicites |
| 7 | Détail | Message de succès inadapté hors de l'usage courant | corrigé : conseil réservé à `install/gvv_init.sql` |
| 8 | Détail | Migrations qui touchent aux fichiers pendant la génération | non retenu (décision du 2026-12-11) |
