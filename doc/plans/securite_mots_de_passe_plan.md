# Plan de développement — Sécurité des mots de passe

*Branches : `feature/securite-mots-de-passe` (lots 0 et 1, PR 150), `feature/renouvellement-mots-de-passe` (lot 2, PR 151), `feature/renouvellement-choix-comptes` (lot 2, choix des comptes au récapitulatif, PR 152), `feature/mots-de-passe-periodiques` (lot 3). Exigences : [PRD](../prds/securite_mots_de_passe_prd.md). Conception : [note de conception](../design_notes/securite_mots_de_passe_design.md).*

## 1. Découpage

Problème, objectifs et critères de succès sont dans le PRD. Chaque lot laisse GVV utilisable, se termine par ses tests et peut être livré seul, dans une pull request distincte.

| Lot | Contenu | Exigences | Réalisation | État |
|---|---|---|---|---|
| 0 | Vérification du moteur de robustesse | EF-10 à EF-13 | 5 à 10 min | fait |
| 1 | bcrypt et robustesse | EF-01 à EF-19, EF-60 (en partie), EF-63 | 25 à 40 min | fait ; mesure en production à faire |
| 2 | Renouvellement unique et parcours | EF-20 à EF-25, EF-29, EF-31, EF-40 à EF-49, EF-62 | 25 à 40 min | fait |
| 3 | Périodicité, comptes inactifs, suivi | EF-22, EF-26 à EF-30, EF-50 à EF-54, EF-60 à EF-62 | 20 à 30 min | fait |

Les durées sont des estimations du temps de Claude Code, corrections comprises. Elles ne comptent ni la suite Playwright complète, ni vos relectures et vos essais, qui fixeront le calendrier réel.

**Ressources** : base de test de gvv.net, comptes de `bin/create_test_users.sh`, bibliothèque zxcvbn-php (licence MIT). Aucun service externe.

Déjà fait avant ce plan : EF-64, affichage « Jamais » dans la liste des utilisateurs (`f664ba21`).

## 2. Lot 0 — Vérification du moteur

- [x] zxcvbn-php 1.4.3, licence MIT. Fonctionne sous PHP 8.4 sans Composer, sans erreur ni avertissement, et sans l'extension GMP. Environ 1,2 Mo.
- [x] Scores de mots de passe français, avec un lexique d'essai de 20 000 mots :
  - toutes les phrases de passe essayées (trois mots et plus) obtiennent 4 ;
  - prénom, nom, club ou mot courant suivi d'une année : refusé. Sans lexique, « volavoile80 » et « planeur2026! » obtiendraient 4 : le lexique est indispensable ;
  - le même mot avec une année et deux symboles (« Abbeville2026!! », « Vacances2026! ») atteint 3 de justesse, à 10^8 essais estimés.
- [x] Temps d'une évaluation sur le poste de développement : 4 à 17 ms, 118 ms au pire à 72 octets.

**À prévoir au lot 1** : ajouter au contexte les combinaisons du nom et du prénom et la partie de l'e-mail avant `@` (sans elles, « jean.dupont80 » est accepté). Lexique : fréquences de mots français FrequencyWords (CC BY-SA 4.0, attribution à conserver), prénoms et termes du vol à voile.

**Décision** : le seuil est relevé à 10^8,5 essais, pour refuser « mot + année + symboles ». Aucune des phrases essayées n'est refusée à ce seuil.

## 3. Lot 1 — bcrypt et robustesse

### Réalisation

- [x] Migration : `users.password` et `user_temp.password` à 255 caractères, `password_changed_at`, `password_is_login` (calculé pour les comptes existants). `down()` sans réduction de `password`. `config/migration.php`, `install/gvv_init.sql`.
- [x] `Mot_de_passe` : hachage, vérification des deux formats, lecture de la saisie brute. Coût réglable dans `dx_auth.example.php`, avec une valeur par défaut si le réglage manque.
- [x] `DX_Auth` : connexion avec conversion, protection d'une base pas encore migrée, `password_is_login` à la place du recalcul à chaque page.
- [x] `Robustesse_mot_de_passe`, `third_party/zxcvbn`, lexique français.
- [x] Raccordement de tous les points d'écriture (conception §10), dont `Premier_administrateur` et l'installeur ; suppression du code mort.
- [x] Indicateur de saisie : point d'accès serveur et vue partielle sur les quatre formulaires.
- [x] Message et durée d'échec de connexion identiques, que le compte existe ou non.
- [x] Clés de réinitialisation et de connexion automatique tirées d'un générateur aléatoire sûr ; cookie de connexion automatique dans un format de données simple (conception §4).
- [x] Compte exclu refusé à la connexion automatique.
- [x] Marque « ancien format » dans la liste des utilisateurs.
- [x] Comptes de test à bcrypt (`bin/create_test_users.sh`, `admin.php`).
- [x] Textes français, anglais, néerlandais.

### Tests

- PHPUnit : ancien mot de passe accepté puis converti, y compris avec accents, espaces, `<`, `&` et guillemets ; saisie conservée à l'identique ; base non migrée laissée intacte ; coût relevé ; limites de 10 caractères et 72 octets ; identifiant refusé quelle que soit la casse ; mêmes refus pour l'utilisateur et l'administrateur ; premier administrateur ; cookie de connexion automatique valide accepté, ancien ou altéré ignoré sans erreur, compte exclu non reconnu ; durée d'échec comparable ; inscription qui ne révèle pas le nom d'un membre ; échec d'enregistrement signalé.
- Playwright : connexion d'un compte à l'ancien format, puis disparition de sa marque dans la liste ; refus expliqué, puis acceptation d'une phrase de passe ; refus de l'identifiant par le membre et par l'administrateur ; réinitialisation par lien.

### Validation

- [ ] Connexion en moins de 0,5 s (0,2 s sur gvv.net) mesurée sur l'hébergement de référence (ET-03). La mesure en production demande votre accord ou votre exécution.
- [x] Une sauvegarde antérieure, restaurée puis migrée, laisse ses comptes se connecter (vérifié sur gvv.net, avant et après la migration).

## 4. Lot 2 — Renouvellement unique et parcours

### Réalisation

- [x] Migration : `password_renewals`, avec ses colonnes d'audit.
- [x] `Renouvellement_mot_de_passe` : traduction des rôles en utilisateurs, création, annulation, obligation due.
- [x] Contrôle dans `DX_Auth` avant tout contrôleur ; réponse JSON aux scripts ; page demandée conservée et proposée après le changement.
- [x] Marque de session pour `login_as` ; fermeture des autres sessions ; effacement des connexions automatiques.
- [x] Écran de renouvellement : sélection d'utilisateurs, de rôles ou des comptes à l'ancien format, motif, récapitulatif où décocher des comptes, demandes en cours, annulation.
- [x] Encadré de motif sur la page de changement.
- [x] Option d'e-mail aux utilisateurs concernés, sans lien, avec bilan des envois.
- [x] Bouton depuis la liste des utilisateurs, textes en trois langues.

### Tests

- PHPUnit : titulaires d'un rôle au moment de la demande ; rôle révoqué ignoré ; demande levée par un changement ou une réinitialisation, pas par une attribution de l'administrateur ; annulation ; e-mail sans lien ni mot de passe.
- Playwright : un membre visé est ramené à la page de changement depuis plusieurs pages, dont le calendrier et les réservations, puis retrouve la page demandée ; un membre non visé n'est pas gêné ; priorité sur l'acceptation de documents ; session ouverte dans un second navigateur fermée ; administrateur à la place du membre non bloqué ; accès refusé à un non-administrateur.

### Validation

- [x] Essai sur gvv.net avec les comptes de test : demande pour un rôle, changement, annulation.
- [x] Un administrateur qui se vise lui-même est averti, et peut toujours changer son mot de passe.

## 5. Lot 3 — Périodicité, comptes inactifs, suivi

### Réalisation

- [x] Migration : `password_rules`, avec ses colonnes d'audit.
- [x] Évaluation des règles : par utilisateur et par rôle, la plus courte l'emporte, date inconnue considérée comme échue.
- [x] Écran : création, modification et arrêt d'une règle ; conseil de la réserver aux rôles sensibles.
- [x] Délai d'inactivité : activation après affichage des comptes concernés, comptes sans e-mail signalés, contrôle à la connexion et à la connexion automatique. Délai minimal de 3 mois, pour écarter une erreur de saisie.
- [x] Liste des utilisateurs : colonnes de suivi (EF-60), filtres par rôle et par état (EF-61).
- [x] Textes en trois langues.

### Tests

- PHPUnit : 11 et 13 mois pour une périodicité de 12 ; rôle reçu, puis perdu ; rôle d'une seule section ; plusieurs périodicités ; 23 et 25 mois d'inactivité, aux deux formats ; compte jamais utilisé ; accès rétabli par réinitialisation ; règle désactivée.
- Playwright : règle créée, appliquée puis arrêtée ; compte inactif refusé avec le même message qu'un mot de passe faux ; filtres de la liste.

### Validation

- [x] Nombre de comptes inactifs annoncé conforme à la base de test (182 au 2026-12-24 pour 24 mois).

## 6. Documentation

- [x] `doc/users/fr/01_demarrage.md` : choisir un mot de passe.
- [x] `doc/users/fr/01_demarrage.md` : changement exigé à la connexion.
- [x] `doc/users/fr/09_autorisations.md` : format des mots de passe dans la liste.
- [x] `doc/users/fr/09_autorisations.md` : imposer un renouvellement.
- [x] `doc/users/fr/09_autorisations.md` : périodicité, comptes inactifs, suivi dans la liste.
- [x] `doc/maj.md` : sauvegarde préalable, et avertissement sur le retour à une version antérieure (ET-05).
- [x] `CLAUDE.md` : mots-clés de fichiers des nouveaux tests, rattachés à « Authentification et autorisations ».

## 7. Risques

| Risque | Parade |
|---|---|
| Un utilisateur ne peut plus se connecter | Ancienne saisie vérifiée comme avant ; aucune écriture si la colonne est trop courte ; « mot de passe oublié » reste ouvert |
| Tout le club bloqué par une erreur de contrôle | Contrôle inactif si les tables manquent ; page de changement et déconnexion toujours accessibles ; accès de l'opérateur par la console |
| Moteur de robustesse trop sévère ou trop indulgent en français | Lot 0, avant tout développement |
| Tests existants qui attribuent des mots de passe courts | Adapter leurs données au nouveau comportement, en le signalant ; jamais en assouplissant la règle |

## 8. Clôture

- [ ] À chaque lot : suites PHPUnit et Playwright, documentation des tests regénérée, état de ce plan mis à jour.
- [x] PRD et conception passés au statut « validé ».
- [ ] Premier renouvellement après déploiement : rôles sensibles d'abord, puis ensemble des membres (décision et exécution par l'administrateur du club).
