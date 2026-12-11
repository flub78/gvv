# Revue de code — multi-clubs, lot 3 (résolution du club et isolation)

Branche `feature/multitenant-lot3-resolution-club`, comparée à `main` (2026-12-11).
Périmètre : 62 fichiers de `application/`, `bin/`, `index.php` et `run-all-tests.sh` (+2 338 / −291 lignes). Les tests et la documentation ont été lus pour contrôler leur couverture, sans être revus ligne à ligne.

## Synthèse

La résolution du club est solide et faite au bon endroit : avant CodeIgniter, sur un index d'adresses construit à partir des déclarations. L'en-tête `Host` n'est jamais recopié, une adresse inconnue n'obtient aucune donnée, un index en retard sur les déclarations ne fait jamais servir un autre club, et un club désactivé reste joignable en ligne de commande. Le contexte est immuable et seul à fournir le club. La configuration commune est complétée clé par clé par celle du club, et les valeurs tirées du contexte sont réimposées après chaque chargement.

En chemin, la branche ferme plusieurs défauts de sécurité anciens :
- le contournement par `getenv('TEST')`, qui désactivait le contrôle de connexion dans 9 contrôleurs ;
- les outils `coverage` et `import`, ouverts sans connexion ;
- le mot de passe de la base passé en ligne de commande dans la sauvegarde ;
- `source_host`, tiré de l'adresse saisie par le visiteur.

La revue n'a trouvé ni défaut bloquant ni régression. Les points relevés sont listés ci-dessous, du plus au moins important.

## Problèmes relevés

### 1. Mot de passe de la base en ligne de commande dans quatre fonctions de développement — moyenne, antérieur à la branche

`application/controllers/admin.php` : `extract_test_data` (l. 1999), `generate_test_database` (l. 2128 et 2201) et `generate_initial_schema` (l. 2282) lancent `mysqldump` ou `mysql` avec `-p<mot de passe>`. Tout utilisateur du serveur peut le lire, par exemple avec `ps`.

- En hébergement commun, ces fonctions sont fermées (`is_dev_user()` est faux), donc le critère « Secrets et connexion » du §5.5 est tenu pour les clubs hébergés.
- En instance, le défaut demeure. La sauvegarde, elle, a été corrigée (`Database::fichier_options_mysql()`).
- Correction : réutiliser le fichier d'options temporaire de `Database`. `generate_initial_schema` doit de toute façon disparaître avec le plan du schéma initial.

### 2. La règle « réglages propres au club » est appliquée en trois endroits — faible

`MY_Config::load()`, `MY_Loader::configuration_bibliotheque()` et `Parametres_store::get()` retirent chacun, à leur manière, les identifiants d'envoi du fichier commun. Les deux derniers ne repèrent même pas ce fichier de la même façon : l'un compare les chaînes, l'autre passe par `realpath`.

- Un quatrième lecteur de configuration (comme `Newsletter_mailer`, qui lit ses fichiers lui-même) pourrait oublier la règle.
- `MultiClubsConfigAccessTest` protège seulement l'accès aux chemins, pas la règle elle-même.
- Correction : une méthode du contexte qui renvoie les valeurs d'un fichier, fusionnées et filtrées, utilisée par `MY_Loader` et `Parametres_store`. `MY_Config` garderait son propre filtrage, car il dépend des mécanismes internes de CodeIgniter.

### 3. Lire une clé de club crée le répertoire de configuration du club — faible

`Contexte_club::fichier_cle()` délègue à `fichier_configuration_a_ecrire()`, qui passe par `Gvv_storage::chemin()`, et `chemin()` crée le répertoire. Une simple lecture, par exemple le constructeur de `Secret_box` ou la clé HelloAsso, crée donc `clubs/<club>/config/` s'il manque.

- Ce n'est pas dangereux, le répertoire appartenant au club, mais c'est un effet de bord inattendu.
- Si le serveur web n'a pas le droit de créer ce répertoire, une lecture peut échouer là où on attendrait simplement « clé absente ».
- Correction : un chemin de lecture qui ne crée rien.

### 4. Noms de variables qui ne disent plus ce qu'ils contiennent — faible

- `briefing_passager.php` passe `is_dev_user` aux vues, mais la valeur est désormais `peut_corriger_donnees_club()`. En hébergement commun, elle est vraie pour l'administrateur du club.
- Dans `welcome.php`, `is_dev_authorized` et `corrections_club` coexistent.
- Un futur lecteur pourrait réutiliser `is_dev_user` dans une vue pour une fonction de serveur.
- Correction : renommer la variable des vues en `peut_corriger`.

### 5. Double test « club hébergé » dans `Operations_serveur::a_faire_sur_ce_serveur()` — détail

La méthode teste `club_heberge()`, puis appelle `a_signaler()`, qui le teste à nouveau. Le premier test évite une requête sur la base (`niveau_base()`), il est donc justifié, mais aucun commentaire ne le dit. Correction : ajouter une ligne de commentaire, ou appeler `a_faire()` directement.

### 6. Assertion conditionnelle dans `MultiClubsConfigTest::testHostedClub_SendsOnlyWithItsOwnAccounts` — détail

La vérification que le serveur SMTP commun reste acquis au club ne s'exécute que si `application/config/email.php` existe et donne `smtp_host`. Sur une installation sans ce fichier, cette partie du scénario « les réglages communs sans identifiant lui restent acquis » n'est pas vérifiée.

Le test ne peut pas créer lui-même ce fichier commun sans toucher à un fichier existant. La limite est acceptable, mais elle mérite un commentaire.

## Points vérifiés sans remarque

- **`Resolveur_club`** :
  - normalisation stricte du nom d'hôte ;
  - redirection 301 bâtie sur l'adresse principale déclarée, jamais sur `Host` ;
  - pages d'erreur sans valeur de la requête ;
  - message d'erreur détaillé au journal seulement ;
  - en ligne de commande, `GVV_TENANT` contrôlé contre les déclarations, et refusé en instance s'il désigne un autre club.
- **`Plateforme_clubs`** :
  - validation complète des déclarations ;
  - index écrit de façon atomique et invalidé dans OPcache ;
  - conflit d'adresse entre deux clubs signalé, sans écriture de l'index.
- **`MY_Loader::database()`** : refuse les groupes nommés de `database.php` en hébergement commun ; seule la base du club est accessible.
- **`MY_Config`** : clé de session, adresse et cookies propres au club, réimposés après chaque chargement.
- **`Database`** : fichier d'options en 0600 dans le répertoire temporaire du club, supprimé dans un `finally` ; la commande journalisée ne contient pas le mot de passe.
- **`_get_crypto_key()`** : la variable d'environnement, commune au serveur, n'est lue qu'en instance.
- **`is_dev_user()` et `peut_corriger_donnees_club()`** :
  - fonctions de serveur toujours fermées en hébergement commun ;
  - corrections des données ouvertes au seul administrateur du club ;
  - le contrôle `club-admin` est conservé dans `comptes::decloture` et `dates_gel`.
- **`bin/gvv_index_adresses.php`** : simulation possible, aucune écriture en cas d'erreur, refus en instance.

## Suivi des corrections

| # | Gravité | Problème | État |
|---|---|---|---|
| 1 | Moyenne (antérieur) | Mot de passe en ligne de commande dans 4 fonctions de développement d'`admin.php` | corrigé : fichier d'options temporaire de `Database`, test `DatabaseBackupPasswordTest` |
| 2 | Faible | Règle « réglages propres au club » appliquée en 3 endroits | corrigé : une seule règle, `Contexte_club::reglages_ignores()`, appelée par les trois lecteurs |
| 3 | Faible | Lecture d'une clé de club qui crée le répertoire du club | non retenu (décision du 2026-12-11) |
| 4 | Faible | Variable `is_dev_user` des vues de briefing mal nommée | corrigé : `peut_corriger` |
| 5 | Détail | Double test dans `a_faire_sur_ce_serveur()` sans commentaire | corrigé : commentaire |
| 6 | Détail | Assertion conditionnelle dans le test des comptes d'envoi | non retenu (décision du 2026-12-11) |
