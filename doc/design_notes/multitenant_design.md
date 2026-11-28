# Conception : hébergement multi-clubs

*Statut : brouillon — 2026-11-28.*

PRD : [multitenant_prd.md](../prds/multitenant_prd.md)

## 1. Principes

1. **Un seul chemin de code.** Chaque requête s'exécute avec un *contexte de club*, résolu avant le démarrage de CodeIgniter. Une instance indépendante est un contexte comme un autre, construit à partir des emplacements historiques. Le code de l'application ne sait pas s'il tourne en hébergement commun.
2. **Ce qui définit un club n'est pas dans ses données.** Adresses, accès à la base, clé de chiffrement, statut et chemins sont dans un fichier propre au club, hors de sa base et de ses sauvegardes. Ni une restauration ni un administrateur de club ne peut les modifier (EF13, EF14).
3. **L'isolation des bases repose sur MySQL.** Chaque club a son propre utilisateur MySQL, qui n'a de droits que sur sa base. Une sauvegarde piégée restaurée avec ces identifiants ne peut rien atteindre d'autre (EF13).
4. **Aucun fichier de club n'est servi directement par le web.** Les données sont hors de l'arborescence du code, et tout accès à un fichier passe par GVV (EF10).
5. **La plateforme n'est pas un club.** La console opérateur s'exécute dans un contexte « plateforme », sans base de club ni compte de club (EF16, EF18).

Limite assumée : tous les clubs tournent sous un même utilisateur système et un même pool PHP. Les clubs ne sont pas isolés au niveau du système, mais par GVV et par MySQL.

## 2. Vue d'ensemble

![Composants](diagrams/multitenant_composants.png)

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
│   └── logs/
└── clubs/<club>/
    ├── club_plateforme.php     adresses, adresse principale, statut, accès à la base,
    │                           clé de chiffrement, destination des sauvegardes
    ├── config/                 fichiers de configuration propres au club
    ├── uploads/
    ├── backups/
    └── logs/
```

L'emplacement de la racine de données est indiqué par un fichier non suivi par git, dans le code. Si ce fichier est absent, GVV fonctionne en instance indépendante, avec les emplacements historiques (EF32).

Sur Hestia, la racine de données doit se trouver dans un chemin autorisé par l'`open_basedir` du pool PHP, par exemple `/home/<compte>/web/<domaine>/private/`.

## 4. Résolution d'une requête

![Résolution](diagrams/multitenant_resolution.png)

* **Liste blanche.** L'en-tête `Host` n'est utilisé que pour être cherché dans l'index des adresses, et n'est jamais recopié dans une URL (EF8). L'index est un tableau PHP lu par `include`, ce qui n'ajoute aucune requête à la base (ENF1).
* **Adresse principale.** `base_url` est l'adresse principale du club, calculée dans `config.php` à partir du contexte, y compris en ligne de commande (EF2). Toute adresse secondaire est redirigée par une 301 avant le démarrage de CodeIgniter (EF5).
* **Session.** Les cookies sont limités à l'adresse exacte, sans `cookie_domain` partagé. La clé de chiffrement est propre au club, et les sessions sont stockées dans la base du club (EF11).
* **Code qui contourne `base_url`.** Ces usages sont à remplacer par le contexte : `curPageURL()` (`SERVER_NAME`) et la valeur de repli sur `HTTP_HOST` de `compta.php`.

## 5. Configuration propre au club

Les fichiers de configuration d'un club (`club.php`, `program.php`, `email.php`, `google.php`, `helloasso*.php`, `agenda_google.php`, `gvv_config.php`…) sont lus dans `clubs/<club>/config/` en priorité, sinon dans `application/config/`. `config.php` et `database.php`, lus par CodeIgniter avant tout le reste, prennent leurs valeurs propres au club dans le contexte. Les fichiers suivis par git ne gardent que des valeurs communes.

La configuration unifiée ([configuration_unifiee_design.md](configuration_unifiee_design.md)) écrit ses paramètres stockés dans des fichiers dans le répertoire de configuration du contexte, ce qui ne demande aucun changement de son modèle.

## 6. Stockage des fichiers

Le contexte fournit les chemins `uploads`, `backups`, `logs` et `tmp`. Tout le code qui construit aujourd'hui un chemin vers `uploads/`, `backups/` ou `application/logs` les obtient du contexte. C'est le chantier le plus volumineux : environ 120 fichiers sont concernés.

Les fichiers déposés sont servis par un contrôleur qui vérifie les droits, et plus jamais par une URL directe. Les caches qui ne contiennent aucune donnée de club (par exemple celui de phpqrcode) peuvent rester communs.

## 7. Console opérateur et contexte plateforme

* La console est servie sur une adresse dédiée déclarée dans `plateforme.php`. Cette adresse n'est celle d'aucun club.
* Dans le contexte plateforme, les chargements automatiques propres aux clubs (base, session de club, modèle des membres) ne sont pas faits. La console a sa propre authentification (empreinte du mot de passe dans `plateforme.php`) et sa propre session, stockée dans le répertoire de la plateforme.
* La console ne dépend donc d'aucune table de club. Si elle reposait sur les sessions ou les utilisateurs d'un club, un administrateur de ce club pourrait s'en ouvrir l'accès en restaurant une base modifiée (EF18).
* Les fonctions système, réservées aujourd'hui aux `dev_users`, sont absentes des contextes club en hébergement commun (EF16). Elles restent disponibles en instance indépendante.

## 8. Provisionnement

Le provisionneur crée et supprime une base et son utilisateur MySQL. Il existe trois implémentations :

| Implémentation | Usage | Secret détenu |
|---|---|---|
| **Hestia** | Appels à l'API Hestia (`v-add-database`, `v-delete-database`) avec une clé limitée à ces commandes | Clé API |
| **MySQL** | Serveur sans panneau : compte MySQL de provisionnement créé une fois par root | Mot de passe du compte de provisionnement |
| **Manuelle** | L'opérateur crée la base dans son panneau et saisit les identifiants | Aucun |

![Ajout d'un club](diagrams/multitenant_ajout_club.png)

Le retrait d'un club suit trois étapes : désactivation (l'adresse ne répond plus), production de l'archive complète (EF31), puis suppression de la base et des fichiers sur confirmation explicite de l'opérateur (EF20).

## 9. Migrations multi-clubs

* **Un processus par club.** L'orchestrateur lance la migration de chaque club dans un processus séparé (`GVV_TENANT=<club>`). Une erreur fatale, ou une base dans un état inattendu, n'arrête donc que ce club (EF23).
* **État initial.** Il est lu avant toute action : le niveau de chaque base (table `migrations`) comparé au niveau attendu par le code (EF22).
* **Détection d'erreur à chaque requête.** Aujourd'hui, `MY_Migration` ne contrôle l'erreur SQL qu'après la dernière requête d'une migration. La détection doit porter sur chaque requête. Une migration qui échoue après avoir modifié la base est marquée « appliquée en partie », car MySQL n'annule pas les changements de structure (EF24).
* **Compte rendu par club** : niveau initial, migrations appliquées, migration et requête en échec, code et message MySQL, niveau final. Il est écrit dans `plateforme/historique/<club>/`, hors de la base du club (EF25). La console et la ligne de commande affichent le même compte rendu. Le code de retour est non nul si un club n'a pas atteint le niveau attendu (EF26).

## 10. Tâches planifiées et sauvegardes

* Chaque tâche planifiée a une seule entrée cron, qui passe par l'orchestrateur pour tous les clubs actifs. Chaque club est traité dans son propre processus avec `GVV_TENANT` (EF3).
* Les sauvegardes de base et de fichiers sont produites par club, avec les identifiants et les chemins du club. L'envoi hors site prend la destination dans `club_plateforme.php`. Par défaut, c'est le compte distant rclone commun et le dossier `<racine distante>/<club>/{database,media}` (EF29). La rétention et la surveillance (deux contrôles Healthchecks par club) s'appliquent par dossier (EF30).

## 11. Conversion d'une instance indépendante (CU8)

Elle se fait par un script, sans toucher à la base :

1. créer la racine de données et `plateforme.php` ;
2. créer `clubs/<club>/` et y déplacer la configuration propre au club, `uploads/`, `backups/` et les journaux ;
3. écrire `club_plateforme.php` à partir de `database.php` et de `config.php` actuels (l'adresse actuelle devient l'adresse principale) ;
4. déclarer les nouvelles adresses dans le registre et sur le serveur web.

## 12. Déploiement

| Besoin | Hestia (référence) | Serveur Linux sans panneau |
|---|---|---|
| Plusieurs adresses vers le même code | Alias du domaine web de la plateforme | `server_name` multiples du vhost |
| Certificats | Let's Encrypt par adresse, via Hestia | certbot par adresse |
| Création des bases | Provisionneur Hestia ou manuel | Provisionneur MySQL ou manuel |
| Tâches planifiées | Cron du compte Hestia | Cron de l'utilisateur du service |

Un certificat commun à plusieurs alias ne se renouvelle pas si le DNS de l'un d'eux est faux. Cette contrainte est acceptable tant que l'opérateur maîtrise tous les DNS. Un certificat wildcard, validé par DNS-01, deviendra nécessaire avec l'auto-inscription.

## 13. Préparation de l'auto-inscription

Le formulaire public d'inscription n'aura jamais accès au provisionneur. Il déposera une demande dans le répertoire de la plateforme. Un traitement en ligne de commande, seul détenteur du secret de provisionnement, l'exécutera après confirmation du paiement, en suivant la même séquence que l'ajout par l'opérateur.
