# Revue de la PR #135 — réglages de club dans les fichiers communs

Branche `feature/gvvctl-config-club`, commits `2198053d` et `1fa42819`, revue du 2026-12-16.

Périmètre : `Config_commune` (contrôle et rangement), écriture du titre et des secrets à l'ajout d'un club (`Ajout_club`), refus de l'ajout, `gvvctl info` / page Informations, commande `gvvctl fichiers-communs`, tests et documentation.

## Synthèse

La PR atteint son objectif : un club ajouté a son titre et ses secrets, les réglages d'un club laissés dans les fichiers communs sont visibles (CLI et console), bloquent l'ajout avant toute saisie et se rangent par une commande qui simule d'abord, ne montre jamais de valeur et garde des copies. Les tests couvrent le contrôle, le rangement, sa simulation et l'ajout réel.

Les points à traiter concernent surtout `ranger()`, qui réécrit des fichiers de configuration : erreur de club sans garde-fou, valeurs figées à la réécriture, écriture qui ne reprend pas les protections de `Config_file_writer`, et copies de secrets sous la racine web.

## Problèmes, par criticité décroissante

### 1. Un mauvais club en argument retire l'identité et la phrase de chiffrement au club qui les utilise — important

`gvvctl fichiers-communs <club>` recopie les réglages dans le club désigné et les retire des fichiers communs. Tout club qui n'a pas sa propre valeur en héritait. Avec un mauvais identifiant (par exemple `cpta` au lieu de `abbeville` en production), Abbeville perd son identité et sa `passphrase` : ses fichiers chiffrés deviennent illisibles, et rien ne l'annonce. La simulation ne dit pas quels clubs héritent aujourd'hui de chaque valeur.

*Mitigation* : afficher, en simulation comme à l'écriture, les clubs déclarés qui héritent de chaque réglage déplacé (ceux qui n'ont pas leur propre valeur) ; sans `--dry-run`, demander de ressaisir l'identifiant du club, comme `supprimer` et `reinitialiser`.

### 2. La réécriture d'un fichier commun fige les expressions et perd tout ce qui n'est pas une valeur — moyen

`ranger()` réécrit le fichier commun en « modèle + choix communs » à partir des valeurs évaluées par `include`. Une valeur calculée (`getenv(...)`, chemin construit avec `APPPATH`/`FCPATH`, constante) devient un littéral : un secret lu dans l'environnement est écrit en clair, un chemin devient celui de la machine. Les commentaires et le code qui n'est pas une affectation de `$config` disparaissent. Une clé que l'opérateur avait retirée revient avec la valeur du modèle.

*Mitigation* : ne retirer que les lignes des réglages signalés, au lieu de réécrire le fichier (une méthode de suppression dans `Config_file_writer`) ; à défaut, refuser de réécrire un fichier dont une valeur gardée n'est pas un littéral, et le dire.

### 3. `ajouter_au_club()` et `ecrire()` dupliquent `Config_file_writer` sans ses protections — moyen

`Config_file_writer` existe déjà pour écrire une clé dans un fichier de configuration : il insère avant une balise `?>` finale et vérifie la syntaxe avant d'écrire. `Config_commune` ajoute du texte en fin de fichier et écrit sans contrôle. Si le fichier du club se termine par `?>`, les lignes ajoutées sont envoyées telles quelles dans la page, secrets compris. Un fichier produit invalide n'est pas détecté.

*Mitigation* : écrire chaque réglage par `Config_file_writer::create()` / `write()`. Il faut l'étendre pour des valeurs sur plusieurs lignes (les tableaux comme `listes_de_destinataires`), ou au moins vérifier la syntaxe du contenu avant d'écrire.

### 4. Les copies de secrets sont écrites sous la racine web — moyen (sécurité)

Les copies `*.avant-multiclubs` sont dans `application/config/`. Sans extension `.php`, elles seraient servies en texte par un serveur qui ne bloque pas `application/` : Apache s'appuie sur `application/.htaccess`, nginx a besoin d'une règle explicite. La production actuelle répond 403, ce qui ne garantit rien pour les autres installations.

*Mitigation* : écrire les copies hors de la racine web, par exemple dans `<racine>/plateforme/copies/` ou dans le `tmp/` du club. Le refus d'écrire si le répertoire est servi n'est pas vérifiable depuis PHP.

### 5. Un fichier commun illisible passe pour propre — moyen

`charger()` renvoie `null` pour un fichier illisible, et le contrôle le saute. Si `gvvctl` tourne sous un utilisateur qui ne peut pas lire un fichier commun (par exemple un fichier en `0600` appartenant au serveur web), `info` affiche « aucun réglage propre à un club » et l'ajout est accepté. C'est un refus silencieux, contraire à la règle d'interface du projet.

*Mitigation* : remonter les fichiers illisibles et les signaler comme « non contrôlé ».

### 6. Les fichiers de configuration sont exécutés à chaque contrôle — faible

Le contrôle exécute chaque fichier commun par `include`, y compris dans une requête de la console où CodeIgniter les a déjà chargés. Un fichier qui déclare une fonction provoquerait une erreur fatale, que `catch (Throwable)` ne rattrape pas. Aucun fichier actuel n'en déclare.

*Mitigation* : documenter la contrainte, ou lire les fichiers dans un processus séparé pour la console.

### 7. `fichiers-communs` n'est pas inscrit au journal de la console — faible

L'aide de `gvvctl` annonce : « Chaque modification est inscrite dans plateforme/logs/console.log ». `fichiers-communs` modifie des fichiers sans rien journaliser, pas plus que `index` avant lui.

*Mitigation* : journaliser le rangement (fichiers et noms de réglages, jamais les valeurs) ou corriger la phrase de l'aide.

### 8. Le formulaire d'ajout annonce « Club non ajouté » avant toute saisie — faible (interface)

À l'ouverture du formulaire, le refus préalable s'affiche sous l'en-tête « Club non ajouté, rien n'a été déclaré », alors que l'opérateur n'a encore rien soumis.

*Mitigation* : un en-tête propre à ce cas, par exemple « Ajout impossible pour l'instant : ».

### 9. Un rangement interrompu laisse un état intermédiaire — faible

Si une écriture échoue au milieu de la boucle, une partie des fichiers est rangée et le reste non. Relancer la commande termine le travail, puisque ce qui est déjà au club est classé « déjà dans le club ». Ni la commande ni le guide ne le disent.

*Mitigation* : le dire dans le message d'erreur et dans le guide §2 bis.

### 10. Le script et la commande ne sont pas couverts par un test — faible

`bin/gvv_fichiers_communs.php` (arguments, club inconnu, racine) et la commande de `gvvctl` ne sont essayés qu'à la main. Seule la bibliothèque est testée.

*Mitigation* : un test qui lance le script sur une racine et un répertoire de configuration temporaires, comme pour `gvv_index_adresses.php`.

### 11. Détails — nit

* Le message de refus de `Ajout_club::erreurs_config_commune()` est écrit en dur en français. C'est la convention existante de `Ajout_club`, mais elle n'est pas traduite.
* L'en-tête `<?php if (!defined('BASEPATH')) exit(...)` est répété dans `Ajout_club` et `Config_commune`.
* `REGLAGES_IDENTITE`, `FICHIERS_CLES` et `CLE_HELLOASSO` décrivent ensemble « ce qui est propre au club », en plus de `Contexte_club::REGLAGES_PROPRES_AU_CLUB`. Une seule liste, dans `Contexte_club`, éviterait que les deux divergent.

## Points positifs

* Aucune valeur n'apparaît dans les comptes rendus, les messages ni les journaux ; les tests le vérifient.
* Le refus est annoncé avant la saisie en ligne de commande et dès l'ouverture du formulaire.
* La simulation est le premier usage documenté. Les copies ne s'écrasent jamais et une relance n'a pas d'effet de bord.
* Le contrôle est injecté (`null` : pas de contrôle), ce qui laisse intacts les tests existants d'`Ajout_club` et d'`Etat_plateforme`.

## Suivi des mitigations

| # | Problème | Criticité | État |
|---|---|---|---|
| 1 | Mauvais club : identité et phrase retirées au club qui les utilise | important | fait : clubs héritiers nommés, identifiant à ressaisir, instance limitée à son club |
| 2 | Réécriture : expressions figées, commentaires perdus | moyen | fait : seules les affectations des réglages signalés changent (`Config_file_writer::remove()` puis valeur du modèle) |
| 3 | Écriture sans les protections de `Config_file_writer` | moyen | fait : écritures par `Config_file_writer` (balise `?>`, syntaxe vérifiée, tableaux) |
| 4 | Copies de secrets sous la racine web | moyen | fait : copies dans `<racine>/plateforme/copies/`, horodatées, 0640 |
| 5 | Fichier commun illisible compté comme propre | moyen | fait : fichier illisible signalé « illisible », rangement refusé sans rien écrire |
| 6 | Fichiers de configuration exécutés à chaque contrôle | faible | à faire |
| 7 | Rangement absent du journal de la console | faible | à faire |
| 8 | « Club non ajouté » avant toute saisie | faible | à faire |
| 9 | Rangement interrompu non documenté | faible | fait : message d'erreur et guide §2 bis |
| 10 | Script et commande sans test | faible | à faire |
| 11 | Détails (messages en dur, en-tête répété, listes dispersées) | nit | à faire ; en-tête répété supprimé de `Config_commune` |

Corrections 1 à 5 et 9 appliquées le 2026-12-16 (troisième commit de la PR). Constat de leur vérification : un fichier du club créé par le rangement porte le commentaire « Créé par la page Configuration de GVV », écrit par `Config_file_writer::create()`.
