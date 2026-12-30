# Suggestions d'amélioration

Mis à jour le 2026-12-30. Fiches classées par section ; index trié par rapport
bénéfice/coût. Statuts : proposée · acceptée · en cours · faite · reportée · refusée.

Ce fichier contient les idées et propositions qui ne sont pas encore du travail décidé.
Le travail décidé est dans `doc/todo.md`, le travail réalisé dans `doc/done.md`.
Règles de tenue et commandes associées : section « Improvement Suggestions » de `CLAUDE.md`.

Règles de tenue :
- Identifiants stables (`S-001`, `S-002`…), jamais réutilisés.
- Bénéfices et coûts toujours décrits, pas seulement notés. Coût : S, moins d'une
  session ; M, quelques sessions ; L, un chantier.
- Rapport bénéfice/coût : élevé, moyen ou faible. Il classe l'index.
- Pas de doublon : si une idée revient, compléter la fiche existante
  (« revue le … : toujours pertinente parce que … »).
- Une suggestion refusée garde sa raison. On ne la repropose que si un fait nouveau
  change la donne.
- Une suggestion faite ou refusée depuis plus de 3 mois passe dans l'archive.
- À chaque mise à jour, changer la date en tête et l'index.

Modèle de fiche :

```markdown
### S-NNN · Titre
- **Statut** : proposée · **Date** : AAAA-MM-JJ · **Origine** : au fil de l'eau | /suggestions | audit | revue
- **Constat** :
- **Proposition** :
- **Bénéfices** :
- **Coûts** : S/M/L. Ce qu'il faut faire, risques, ce qu'on perd.
- **Rapport** :
- **Premier pas** :
- **Décision** : (date, choix, raison)
```

## Index

| ID | Section | Suggestion | Bénéfice | Coût | Rapport | Statut |
|---|---|---|---|---|---|---|
| S-013 | Configuration | Déclarer l'option `tresorers_can_access_others_sections` dans la configuration | option connue et réglable, comportement des trésoriers explicite | S | élevé | proposée |
| S-011 | Comptabilité | Ne plus garder le relevé bancaire après le rapprochement | données bancaires non conservées sur le serveur | S à M | élevé | proposée |
| S-010 | Transverses | Refuser l'accès web à `tmp/` sous la racine du code | notes et fichiers de travail non publiés | S | élevé | faite |
| S-007 | Transverses | Détecter l'échec de chaque requête d'une migration | migrations fiables, prérequis multi-clubs | S | élevé | proposée |
| S-009 | Transverses | Journaliser les requêtes bloquées par les règles nginx de protection des fichiers | tentatives d'accès visibles en cas d'incident | S | élevé | proposée |
| S-014 | Transverses | Supprimer les tables de formation de 2016, inutilisées | schéma allégé, plus de tables à recréer pour les vieilles sauvegardes | S | moyen | proposée |
| S-004 | Système | Cron testable en ligne de commande sur la plateforme de développement | testabilité des entrées cron | S | élevé | faite |
| S-012 | Paiements en ligne | Approvisionner en ligne le compte d'une section où l'on n'est plus actif | dettes des anciens membres réglables en ligne | M | moyen | proposée |
| S-005 | Méthodes | Exécuter en série les tests Playwright qui modifient program.php | fiabilité de la suite | S | moyen | proposée |
| S-015 | Méthodes | Une suite Playwright complète qui passe sans relance à la main | échecs significatifs, moins de temps perdu avant une PR | M | moyen | proposée |
| S-008 | Méthodes | Mettre les diagrammes existants en conformité avec les conventions PlantUML (audit fait) | diagrammes lisibles sans deviner les flèches, plus d'image cassée | M | moyen | proposée |
| S-006 | Architecture | Sortir le stockage de la racine web, en lot autonome | sécurité des fichiers, prérequis multi-clubs | L | moyen | proposée |
| S-016 | Architecture | Retirer jQuery UI | une bibliothèque de moins sur chaque page, un seul style d'interface | M | moyen | proposée |
| S-003 | Architecture | Un seul mécanisme de chiffrement des secrets (Secret_box) | une clé, une méthode | M | moyen | proposée |
| S-001 | Saisie des vols | Accès à un carnet de vol ULM pour les membres | à évaluer | à évaluer | à évaluer | proposée |
| S-002 | Membres | Seconde adresse email | à évaluer | à évaluer | à évaluer | proposée |

## 1. Système et organisation du projet
Artefacts, chaînes de fabrication, doublons, répartition des rôles entre outils.

### S-004 · Cron testable en ligne de commande sur la plateforme de développement
- **Statut** : faite · **Date** : 2026-11-25 · **Origine** : au fil de l'eau (synchronisation Google Agenda)
- **Constat** : le `config.php` local de gvv.net fixe `uri_protocol = REQUEST_URI`. En ligne de commande, CodeIgniter ne route alors pas les arguments : `php index.php reservation_scheduler cron` et `php index.php agenda_google_traitement cron` ne font rien, sans message. `config.example.php` utilise `AUTO`, qui route la ligne de commande.
- **Proposition** : passer le `config.php` de développement à `AUTO`, comme l'exemple.
- **Bénéfices** : les entrées cron (rappels, alarmes, Google Agenda) deviennent testables localement, comme en production.
- **Coûts** : S. Risque : une adresse du site qui dépendrait de `REQUEST_URI` ; à vérifier par la suite Playwright.
- **Rapport** : élevé.
- **Premier pas** : passer à `AUTO`, lancer la suite Playwright et une cron en ligne de commande.
- **Décision** : 2026-12-05, acceptée pendant le lot 2 multi-clubs, qui ajoute des commandes en ligne (`operations`, `paths`). `config.php` de gvv.net passé à `AUTO` (fichier local, non suivi par git) ; `php index.php operations` testé par `OperationsServeurAlerteTest`, suite Playwright complète relancée.

## 2. Architecture
Découpage en modules, flux de données, dépendances, choix techniques.

### S-003 · Un seul mécanisme de chiffrement des secrets
- **Statut** : proposée · **Date** : 2026-11-25 · **Origine** : au fil de l'eau (synchronisation Google Agenda)
- **Constat** : les paiements en ligne chiffrent leurs secrets avec openssl et une clé saisie à la main (`helloasso_crypto.php`), dans leur modèle. La synchronisation Google Agenda utilise `Secret_box` (sodium, clé générée automatiquement dans `agenda_google.php`). Deux méthodes, deux clés à sauvegarder.
- **Proposition** : faire utiliser `Secret_box` par les paiements en ligne, avec une clé commune.
- **Bénéfices** : une seule clé à sauvegarder, une seule méthode à maintenir, plus de clé par défaut identique d'une installation à l'autre.
- **Coûts** : M. Migrer les secrets HelloAsso déjà chiffrés (déchiffrer avec l'ancienne clé, rechiffrer) ; risque de perdre l'accès HelloAsso si la migration échoue.
- **Rapport** : moyen.
- **Premier pas** : relever les lectures et écritures de secrets chiffrés dans `paiements_en_ligne_model.php`.
- **Décision** :

### S-006 · Sortir le stockage de la racine web, en lot autonome
- **Statut** : proposée · **Date** : 2026-11-28 · **Origine** : au fil de l'eau (conception multi-clubs)
- **Constat** : les fichiers déposés (`uploads/`), les sauvegardes (`backups/`) et les journaux sont dans l'arborescence servie par le web, et les fichiers de `uploads/` sont servis sans contrôle des droits. Environ 120 fichiers PHP construisent eux-mêmes un chemin vers `uploads/`. `doc/todo.md` prévoit déjà de déplacer ces répertoires ; la conception multi-clubs ([multitenant_design.md](design_notes/multitenant_design.md), §6) en fait un prérequis.
- **Proposition** : traiter ce déplacement comme un premier lot indépendant du multi-clubs : un composant unique fournit les chemins de stockage à partir de la configuration, tous les accès directs passent par lui, et les fichiers sont servis par un contrôleur qui vérifie les droits.
- **Bénéfices** : corrige la faille des fichiers servis sans contrôle pour toutes les instances, même si le multi-clubs n'aboutit pas ; prépare le stockage par club sans le rendre obligatoire ; découpe le plus gros chantier du multi-clubs en étapes livrables.
- **Coûts** : L. Modification d'environ 120 fichiers, risque de régression sur chaque module qui lit ou écrit des fichiers ; déplacement des fichiers existants à prévoir lors de la mise à jour de chaque instance (question ouverte Q4 du PRD).
- **Rapport** : moyen.
- **Premier pas** : créer le composant de chemins avec les emplacements actuels par défaut, puis remplacer les accès directs à `uploads/` module par module.
- **Décision** :

### S-016 · Retirer jQuery UI
- **Statut** : proposée · **Date** : 2026-12-30 · **Origine** : au fil de l'eau (réparation des icônes supprimées en février 2026)
- **Constat** : l'interface est passée à Bootstrap 5, mais `bs_header.php` charge encore jQuery UI et sa feuille de style sur toutes les pages. Il sert aux calendriers de saisie de date (classe `datepicker`), à l'habillage des tableaux (`bJQueryUI` de DataTables, `datatable_jui.css`, classes `ui-state-default` et `ui-widget…`) et à une fenêtre de dialogue de `bs_footer.php` qui paraît inutilisée.
- **Proposition** : passer les champs de date au sélecteur du navigateur, habiller les tableaux avec Bootstrap, puis supprimer jQuery UI, ses fichiers de langue et ses images.
- **Bénéfices** : pages plus légères, un seul style d'interface, une bibliothèque de moins à maintenir.
- **Coûts** : M. Le sélecteur du navigateur envoie les dates au format AAAA-MM-JJ, alors que GVV attend souvent JJ/MM/AAAA : chaque formulaire est à vérifier. L'aspect de tous les tableaux change, et des tests Playwright peuvent dépendre des classes actuelles.
- **Rapport** : moyen.
- **Premier pas** : convertir les champs de date d'un seul écran, par exemple la saisie de cotisation, et noter ce que demande le format.
- **Décision** :

## 3. Méthodes de développement
Workflow git, tests, CI, revues, documentation, usage de l'assistant.

### S-005 · Exécuter en série les tests Playwright qui modifient program.php
- **Statut** : proposée · **Date** : 2026-11-25 · **Origine** : au fil de l'eau (synchronisation Google Agenda)
- **Constat** : `agenda-google-sync.spec.js` écrit des clés dans `program.php` puis les restaure. Les tests qui enregistrent la page Configuration écrivent le même fichier, et la suite tourne en parallèle : une écriture peut en écraser une autre.
- **Proposition** : regrouper les tests qui modifient les fichiers de configuration dans un projet Playwright exécuté en série, après les autres.
- **Bénéfices** : suite plus fiable, pas de configuration laissée dans un état inattendu.
- **Coûts** : S. Un projet de plus dans `playwright.config.js` ; durée de la suite légèrement allongée.
- **Rapport** : moyen.
- **Premier pas** : lister les tests qui écrivent `program.php` ou passent par la page Configuration.
- **Décision** :

### S-015 · Une suite Playwright complète qui passe sans relance à la main
- **Statut** : proposée · **Date** : 2026-12-25 · **Origine** : au fil de l'eau (renouvellement des mots de passe, PR 151)
- **Constat** : lancée en entier, la suite a eu 17 échecs, puis 8 le lendemain ; relancés avec un seul processus, les fichiers concernés passent tous. Cinq fichiers ont échoué les deux fois : `briefing-passager-smoke`, `compta_modification_date_gel`, `migrated/terrain`, `multi-clubs-reinitialisation` et `multi-clubs-restauration`. Les deux derniers sont pourtant déjà dans un projet à un seul processus : ils sont sans doute gênés par les tests des autres projets, ou par la charge. Les causes n'ont pas été recherchées. S-005 traite un cas particulier, les écritures de `program.php`.
- **Proposition** : trouver la cause de chaque échec répété, puis isoler les données du test ou l'exécuter à part. Ne pas masquer le problème par des relances automatiques ou des délais allongés.
- **Bénéfices** : un échec signale une vraie régression ; plus de relance ni de tri à la main avant chaque PR.
- **Coûts** : M. Causes probablement différentes selon les fichiers ; la suite, d'environ 10 minutes, peut s'allonger si davantage de tests s'exécutent à part.
- **Rapport** : moyen.
- **Premier pas** : relever le message d'échec des cinq fichiers, et les tests exécutés au même moment.
- **Décision** :

### S-008 · Mettre les diagrammes existants en conformité avec les conventions PlantUML
- **Statut** : proposée · **Date** : 2026-11-29 · **Origine** : au fil de l'eau (conception multi-clubs) ; audit des 37 diagrammes le 2026-11-29 ; types « états » et « Gantt » ajoutés aux conventions le même jour
- **Constat** : `doc/development/plantuml_conventions.md` fixe depuis le 2026-11-29 le sens des flèches de chaque type de diagramme. Les 37 diagrammes de `doc/` lui sont antérieurs. Seuls les quatre diagrammes multi-clubs sont conformes. Écarts relevés :

  **Écarts communs**
  * Aucun document, hors multi-clubs, n'a le lien vers les conventions sous ses images (26 images dans 16 documents).
  * Image absente, donc cassée sur GitHub : `email_lists_er.png` et `email_export_sequence.png`, affichées par `gestion_emails_design.md`.
  * Couleurs sans légende : `maintenance_aeronefs_classes`, `statistiques_adherents_composants`, `veille_composants`, `reconciliation_schema`, `migration_timeline`, `dual_mode_operation`, `role_hierarchy_comparison`, `authorization_flow`.
  * Libellés en anglais : `email_lists_er`, `rappels_email_reservations_architecture`, et les sept diagrammes de `doc/plans/diagrams/`.

  **Composants**
  * Pointillés avec un autre sens que « lit une configuration ou un secret » : `gestion_alarmes_composants` (« Lot 2 », « migrera vers » ; la légende n'explique que les couleurs), `synchronisation_agenda_google_composants` (signalement d'un changement), `veille_composants` (livrables remis à l'administrateur).
  * Lecture d'une configuration ou d'un secret en trait plein : `synchronisation_agenda_google_composants` (`box --> keyfile`), `configuration_unifiee` (`club.php`).
  * Flèche orientée de la donnée vers son utilisateur, au lieu de l'appelant vers l'appelé : `configuration_facturation_composants` (configurations, données et cas de référence vers le moteur), `rappels_email_reservations_architecture` (configuration vers l'ordonnanceur), `dual_mode_operation` (configuration et état de migration vers la décision).

  **Classes**
  * Tables de base dessinées en classes au lieu d'un diagramme entité-association : `maintenance_aeronefs_classes`, `database_schema`.
  * Pointillés pour une référence enregistrée, au lieu d'une association : `configuration_facturation_donnees_regles`, `configuration_facturation_donnees_tables` (« référence », « version appliquée »), `maintenance_aeronefs_classes` (`entite_id`), `database_schema` (relations « OLD »).
  * Création dessinée en association au lieu d'une dépendance : `reconciliation_schema` (« produit »).
  * Héritage dessiné en flèche simple étiquetée « inherits » au lieu de `<|--` : `role_hierarchy_comparison`.

  **Entité-association**
  * Relations sans libellé : `abonnements_alarmes` (3), `desactivations_alarmes` (1).

  **Activité**
  * Conditions et branches en anglais (`yes`/`no`) : `authorization_flow`, `permission_resolution`.

  **Gantt**
  * Planning dessiné en rectangles au lieu d'un diagramme de Gantt : `migration_timeline`.

  **Diagrammes orphelins**
  Les sept diagrammes de `doc/plans/diagrams/` (migration des autorisations) et `doc/design_notes/reconciliation_schema.puml` ne sont affichés par aucun document et n'ont pas d'image. `reconciliation_schema.puml` n'est pas non plus dans un répertoire `diagrams/`.

  Sont conformes, hors lien vers les conventions : le diagramme d'états `veille_workflow`, les diagrammes de séquence (`email_export_sequence`, `formulaires_sync_fichiers`, `gestion_documentaire_workflow`, `sauvegarde_hors_site_flow`), les autres schémas entité-association, `export_feuille_de_calcul_composants`, `gestion_documentaire_composants` et `gestion_documentaire_schema`.
- **Proposition** :
  1. Supprimer ou archiver les huit diagrammes orphelins plutôt que les corriger.
  2. Régénérer les deux images manquantes.
  3. Corriger les écarts ci-dessus document par document, en ajoutant le lien sous chaque image et en régénérant les images.
- **Bénéfices** : un lecteur ou un agent comprend tous les diagrammes avec la même règle ; les anciens diagrammes ne servent plus de mauvais exemple ; plus d'image cassée sur GitHub.
- **Coûts** : M. Il faut relire chaque diagramme avec son document pour retrouver l'intention. Les étapes 1 et 2 sont de coût S.
- **Rapport** : moyen ; élevé pour les étapes 1 et 2.
- **Premier pas** : régénérer `email_lists_er.png` et `email_export_sequence.png`, et décider du sort des huit diagrammes orphelins.
- **Décision** :

## 4. Interface et parcours
Cohérence, accessibilité, parcours naturels, mobile.

## 5. Par fonctionnalité
Une sous-section par fonctionnalité, nommée comme dans le tableau des fonctionnalités
de `CLAUDE.md`.

### 5.1 Saisie des vols

### S-001 · Accès à un carnet de vol ULM pour les membres
- **Statut** : proposée · **Date** : 2026-11-09 · **Origine** : `doc/todo.md`, section « Idées et suggestions »
- **Constat** : idée notée sans détail dans `doc/todo.md`.
- **Proposition** : donner aux membres l'accès à leur carnet de vol ULM.
- **Bénéfices** : à évaluer.
- **Coûts** : à évaluer.
- **Rapport** : à évaluer.
- **Premier pas** : préciser le besoin (contenu du carnet, différences avec le carnet planeur existant).
- **Décision** :

### 5.2 Membres

### S-002 · Seconde adresse email
- **Statut** : proposée · **Date** : 2026-11-09 · **Origine** : `doc/todo.md`, section « Idées et suggestions »
- **Constat** : idée notée sans détail dans `doc/todo.md`.
- **Proposition** : permettre d'enregistrer une seconde adresse email pour un membre.
- **Bénéfices** : à évaluer.
- **Coûts** : à évaluer.
- **Rapport** : à évaluer.
- **Premier pas** : préciser l'usage de la seconde adresse (envois en copie, listes de diffusion, connexion).
- **Décision** :

### 5.3 Comptabilité

### S-011 · Ne plus garder le relevé bancaire après le rapprochement
- **Statut** : proposée · **Date** : 2026-12-06 · **Origine** : au fil de l'eau (lot 2 multi-clubs, nettoyage des tests de rapprochement)
- **Constat** : l'import d'un relevé bancaire le dépose dans le répertoire de travail des restaurations, où chaque page du rapprochement le relit. Il n'est supprimé qu'à l'import suivant ou à la restauration suivante : le dernier relevé réel reste sur le serveur indéfiniment. Le déplacement des fichiers hors de la racine web le protège des accès directs, sans le faire disparaître.
- **Proposition** : supprimer le relevé à la fin du travail de rapprochement : bouton « terminer le rapprochement », déconnexion, ou durée maximale de conservation.
- **Bénéfices** : le serveur ne conserve plus de données bancaires au-delà de la session de travail ; moins de données sensibles dans les sauvegardes.
- **Coûts** : S à M. Choisir le moment de suppression ; un rapprochement interrompu devra réimporter le relevé.
- **Rapport** : élevé.
- **Premier pas** : décider du moment de suppression avec les trésoriers.
- **Décision** :

### 5.4 Paiements en ligne

### S-012 · Approvisionner en ligne le compte d'une section où l'on n'est plus actif
- **Statut** : proposée · **Date** : 2026-12-07 · **Origine** : au fil de l'eau (PR #123, cartes de compte par section)
- **Constat** : la page d'approvisionnement HelloAsso ne travaille que sur la section active. Un membre ne peut être dans une section, en session, que s'il y a le rôle « user ». Un ancien membre resté débiteur dans une section ne peut donc pas régler sa dette en ligne : la PR #123 masque pour lui la carte « Approvisionner mon compte … ».
- **Proposition** : `paiements_en_ligne/demande` accepte une section explicite, après avoir vérifié que le membre y a un compte. La carte est alors proposée à l'ancien membre dont le compte est débiteur.
- **Bénéfices** : les anciens membres peuvent solder leur compte sans passer par le trésorier ; moins de relances.
- **Coûts** : M. Il faut toucher au parcours HelloAsso : formulaire, redirections d'erreur, limite de demandes en attente, page de retour. C'est un flux de paiement, donc risqué ; les tests de paiement sont à reprendre.
- **Rapport** : moyen.
- **Premier pas** : relever dans `paiements_en_ligne.php` tout ce qui lit la section de la session pendant une demande d'approvisionnement.
- **Décision** :

### 5.5 Configuration

### S-013 · Déclarer l'option `tresorers_can_access_others_sections` dans la configuration
- **Statut** : proposée · **Date** : 2026-12-07 · **Origine** : au fil de l'eau (revue de la PR #123)
- **Constat** : le code lit `tresorers_can_access_others_sections` (relevés de compte, menus, tableau de bord), mais aucun fichier de configuration ne la déclare. Elle vaut donc toujours « désactivée », sans que l'administrateur sache qu'elle existe.
- **Proposition** : la déclarer, désactivée et commentée, dans `config.example.php`, avec une phrase sur ce qu'elle permet : un trésorier consulte en lecture les comptes des autres sections.
- **Bénéfices** : option connue et réglable par club ; comportement des trésoriers explicite.
- **Coûts** : S. Aucun risque tant que la valeur par défaut reste désactivée.
- **Rapport** : élevé.
- **Premier pas** : ajouter la ligne commentée dans `config.example.php`.
- **Décision** :

## 6. Transverses
Performances, sécurité, qualité, documentation.

### S-007 · Détecter l'échec de chaque requête d'une migration
- **Statut** : proposée · **Date** : 2026-11-28 · **Origine** : au fil de l'eau (conception multi-clubs)
- **Constat** : `MY_Migration::version()` ne lit l'erreur SQL qu'après l'exécution complète d'une migration, donc celle de sa dernière requête seulement. Si une requête du milieu échoue et que la dernière réussit, la migration est déclarée réussie et le niveau de la base avancé. MySQL n'annulant pas les changements de structure, la base reste alors modifiée en partie sans que personne le sache.
- **Proposition** : contrôler le résultat de chaque requête exécutée pendant une migration, arrêter à la première erreur, et signaler une migration appliquée en partie.
- **Bénéfices** : diagnostics fiables des mises à jour sur toutes les instances ; prérequis de la carte des migrations multi-clubs (EF24 du PRD multi-clubs).
- **Coûts** : S. Risque : des migrations anciennes qui ignorent volontairement une erreur (table déjà existante…) seraient désormais bloquées ; à repérer.
- **Rapport** : élevé.
- **Premier pas** : écrire un test qui reproduit le cas (une requête fautive suivie d'une requête correcte).
- **Décision** :

### S-009 · Journaliser les requêtes bloquées par les règles nginx de protection des fichiers
- **Statut** : proposée · **Date** : 2026-12-01 · **Origine** : au fil de l'eau (vérification SEC-030 en production)
- **Constat** : en production (nginx + HestiaCP), les règles `location ^~` qui bloquent `/uploads/documents/`, `/uploads/restore/` et `/backups/` n'ont pas de directive `access_log`. Les requêtes refusées (403) n'apparaissent donc dans aucun journal. Lors de la revue du 2026-12-01, les tests de vérification eux-mêmes étaient absents des journaux : on peut établir qu'aucun téléchargement n'a réussi, mais pas savoir si quelqu'un a essayé.
- **Proposition** : ajouter dans chacune de ces `location`, dans les includes personnalisés HTTP et HTTPS, la même directive que le reste du site : `access_log /var/log/apache2/domains/<domaine>.log combined;`. Mentionner cette directive dans l'avis `doc/security/exposition_directe_uploads.md` §6.2 pour les autres clubs.
- **Bénéfices** : tentatives d'accès aux sauvegardes et documents visibles ; une revue d'incident (et la décision de notification CNIL) s'appuie sur des faits plutôt que sur une absence de traces.
- **Coûts** : S. Modification manuelle par l'opérateur sur le serveur, hors dépôt ; volume de journal négligeable. Aucun risque fonctionnel.
- **Rapport** : élevé.
- **Premier pas** : modifier les deux fichiers `nginx*.conf_deny_uploads`, `nginx -t && systemctl reload nginx`, puis vérifier qu'un `curl -sI …/backups/x.zip` apparaît en 403 dans le journal.
- **Décision** :

### S-010 · Refuser l'accès web à `tmp/` sous la racine du code
- **Statut** : faite · **Date** : 2026-12-04 · **Origine** : revue (lot 1 multi-clubs, étape 8)
- **Constat** : le répertoire `tmp/` à la racine du code est servi par le serveur web : sur gvv.net, `http://gvv.net/tmp/analyse-herald-2026-11-25.md` répond 200. Des notes de travail, dont des analyses de sécurité, y sont lisibles par quiconque connaît ou devine le nom.
- **Proposition** : refuser l'accès à ce répertoire, `location ^~ /tmp/ { deny all; }` sous nginx, un `.htaccess` (`Require all denied`) sous Apache, et le mentionner dans l'avis `doc/security/exposition_directe_uploads.md` pour les autres clubs.
- **Bénéfices** : notes et fichiers de travail non publiés.
- **Coûts** : S. Une règle de serveur web, hors application ; aucun risque fonctionnel, l'application ne sert rien depuis `tmp/`.
- **Rapport** : élevé.
- **Premier pas** : ajouter la règle sur gvv.net, vérifier un 403 sur `/tmp/…`, puis vérifier si `tmp/` existe en production.
- **Décision** : 2026-12-28, faite. `tmp/.htaccess` versionné (42473861, PR #173), règle nginx ajoutée en production, 403 vérifié ; avis aux autres clubs complété.

### S-014 · Supprimer les tables de formation de 2016, inutilisées
- **Statut** : proposée · **Date** : 2026-12-14 · **Origine** : au fil de l'eau (restauration d'une ancienne sauvegarde de Troyes)
- **Constat** : la migration 18 (2016) crée `formation_chapitres`, `formation_item` et `formation_progres`. Aucun contrôleur, modèle ni vue ne les lit plus : la formation actuelle repose sur les tables de la migration 63 et suivantes. Elles ne servent qu'à la migration 94, qui leur ajoute les colonnes d'audit, et la restauration d'une ancienne sauvegarde doit les recréer vides pour que les migrations passent.
- **Proposition** : une migration qui les supprime (et les recrée vides en `down()`), puis retirer de la migration 94 et de `Database::$tables_non_sauvegardees` ce qui les concerne si cela simplifie.
- **Bénéfices** : schéma sans tables mortes, moins de confusion avec la formation actuelle.
- **Coûts** : S. Vérifier qu'aucun club n'y a de données à garder avant de les supprimer ; la migration 94 doit rester passable sur une base où elles existent encore.
- **Rapport** : moyen.
- **Premier pas** : compter les lignes de ces tables dans les bases des clubs.
- **Décision** :

## 7. Idées pour d'autres projets
Suggestions hors du périmètre actuel, gardées pour l'inspiration.

## Archive
Suggestions faites ou refusées depuis plus de 3 mois (fiche complète, statut final).
