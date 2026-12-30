# Gestion des Autorisations

Ce guide détaille le système complet de gestion des autorisations dans GVV : rôles, permissions, règles d'accès aux données et audit. Ce système permet de contrôler finement qui peut accéder à quelles fonctionnalités et quelles données dans l'application.

## Table des matières

1. [Vue d'ensemble](#vue-densemble)
2. [Tableau de bord des autorisations](#tableau-de-bord-des-autorisations)
3. [Gestion des rôles](#gestion-des-rôles)
4. [Gestion des utilisateurs et rôles](#gestion-des-utilisateurs-et-rôles)
5. [Journal d'audit](#journal-daudit)
6. [Bonnes pratiques](#bonnes-pratiques)

## Vue d'ensemble

Le système d'autorisations de GVV repose sur plusieurs concepts clés :

- **Rôles** : ce qu'une personne peut faire (ex : Trésorier, Planchiste, Actif). Les droits de chaque rôle sont fixés par GVV
- **Sections** : Contexte organisationnel (Planeur, ULM, Avion, Général)
- **Journal d'audit** : Traçabilité des rôles attribués ou retirés, et des accès refusés

### Accès

Pour accéder à la gestion des autorisations :
1. Connectez-vous avec un compte administrateur
2. Ouvrez le menu **Gestion**, **Club**, **Gestion des autorisations**
3. Ou naviguez directement vers `/authorization`

> **Important** : Seuls les utilisateurs ayant le rôle **Administrateur club** peuvent gérer les autorisations.

## Tableau de bord des autorisations

Le tableau de bord offre une vue d'ensemble du système d'autorisations et permet d'accéder rapidement aux différentes fonctionnalités.

![Tableau de bord des autorisations](screenshots/autorisations/01_dashboard_autorisation.png)

### Fonctionnalités disponibles

1. **Gérer les utilisateurs** : attribuer des rôles aux utilisateurs
2. **Gérer les rôles** : consulter les rôles et leurs titulaires
3. **Voir l'audit** : consulter l'historique

Les derniers changements sont affichés sous ces boutons.

## Gestion des rôles

Les rôles et leurs droits sont fixés par GVV : on ne peut ni en créer, ni en supprimer. L'administrateur choisit qui les reçoit.

### Liste des rôles

La liste des rôles affiche tous les rôles disponibles dans le système.

![Liste des rôles](screenshots/autorisations/02_liste_roles.png)

Le bouton **Membres** d'un rôle affiche ses titulaires et permet d'en ajouter ou d'en retirer.

### Rôles de GVV

| Rôle | Portée | Ce qu'il permet |
|------|--------|-----------------|
| Administrateur club | Club | Accéder à toutes les données et tout modifier |
| Super-trésorier | Club | Consulter et modifier les données financières de toutes les sections |
| Sauvegarde base de données | Club | Sauvegarder et restaurer la base de données |
| Trésorier | Section | Modifier les données financières de sa section |
| Bureau | Section | Consulter les données de sa section, y compris les données financières personnelles |
| Conseil d'Administration | Section | Consulter les données de sa section, y compris les données financières globales |
| Planchiste | Section | Créer, modifier et supprimer les vols de sa section |
| Réservation | Section | Créer, modifier et supprimer ses propres vols |
| Actif | Section | Se connecter et consulter ses propres données |
| Responsable pédagogique | Section | Gérer le programme de formation |
| Instructeur | Section | Encadrer les élèves pilotes |
| Élève | Section | Suivre une formation en cours |
| Gestionnaire vols de découverte | Section | Gérer les vols de découverte |
| Pilote vols de découverte | Section | Effectuer des vols de découverte |
| Pilote remorqueur | Section | Effectuer des remorquages |
| Treuillard | Section | Conduire le treuil |
| Emport passager | Section | Emporter des passagers |
| Mécano | Section | Suivre la maintenance des aéronefs |

## Gestion des utilisateurs et rôles

Cette section permet d'assigner des rôles aux utilisateurs et de gérer leurs autorisations par section.

### Vue de gestion des utilisateurs

![Gestion des utilisateurs](screenshots/autorisations/05_gestion_utilisateurs.png)

Le tableau affiche :
- **Nom d'utilisateur**, **email** et **nom**
- **Rôles actuels** : pastilles à la couleur de la section ; passez la souris dessus pour lire son nom
- **Actions** : Bouton "Gérer les rôles"

### Mots de passe des utilisateurs

Dans la liste des utilisateurs, la colonne **Mot de passe** indique :
- **À jour** : le mot de passe est enregistré au format actuel ;
- **Ancien format** : l'utilisateur ne s'est pas connecté depuis la mise à jour de GVV. Son mot de passe reste valable et sera converti à sa prochaine connexion.

Quand un administrateur attribue un mot de passe à un utilisateur, les règles sont les mêmes que si l'utilisateur le choisissait (voir [Choisir un mot de passe](01_demarrage.md#récupération-de-mot-de-passe)). Laisser le champ vide conserve le mot de passe actuel.

### Exiger un changement de mot de passe

L'écran **Renouvellement des mots de passe**, ouvert depuis l'administration système, la liste des utilisateurs ou la recherche dans le menu, permet à un administrateur du club d'exiger un changement, une seule fois :

1. choisissez des rôles, des utilisateurs, ou tous les comptes à l'ancien format ;
2. indiquez si possible un motif : il sera affiché aux utilisateurs ;
3. cochez **Prévenir les utilisateurs par e-mail** si vous le souhaitez : GVV indique ensuite les adresses refusées à l'envoi, mais pas celles rejetées plus tard ;
4. cliquez sur **Vérifier** : GVV affiche les comptes concernés et vous avertit si le vôtre en fait partie ;
5. décochez les comptes à épargner : ils ne seront pas prévenus non plus ;
6. confirmez. Si un compte coché n'est plus disponible, GVV ne demande rien et affiche la liste à jour.

Un rôle sert à présélectionner ses titulaires actuels, dans toutes les sections : la demande vise les comptes qui restent cochés, et non les futurs titulaires. Les comptes exclus ne sont pas concernés. Chaque utilisateur est ramené au changement de mot de passe dès sa prochaine page, même s'il est déjà connecté.

Les demandes en attente sont affichées sur le même écran, où vous pouvez les annuler. Une nouvelle demande remplace la précédente. Si vous attribuez vous-même un mot de passe à un utilisateur, la demande reste en attente : il doit en choisir un autre. Quand vous prenez la place d'un membre, le changement ne vous est pas demandé.

### Imposer un changement périodique

Sur le même écran, choisissez **Périodique** et une durée en mois. Le changement est exigé dès que le mot de passe dépasse cet âge. Un mot de passe dont la date est inconnue, ce qui est le cas de tous ceux choisis avant cette fonction, est à changer dès maintenant : le récapitulatif indique combien de comptes sont dans ce cas.

Une règle imposée à un rôle suit ses titulaires : elle s'applique à ceux qui le reçoivent et cesse pour ceux qui le perdent. Si plusieurs règles visent un utilisateur, la durée la plus courte s'applique. Les règles en vigueur sont affichées sur l'écran, où vous pouvez les modifier ou les arrêter. Une règle modifiée est remplacée, même si vous changez l'utilisateur ou le rôle visé. Celle d'un compte exclu peut seulement être arrêtée.

Réservez la périodicité aux rôles sensibles, comme les administrateurs et les trésoriers : des changements fréquents incitent à choisir des variantes prévisibles.

### Invalider le mot de passe des comptes inactifs

Dans la partie **Comptes inactifs** du même écran, choisissez un délai de 3 à 120 mois, 24 par défaut, puis **Voir les comptes concernés**. GVV signale ceux qui n'ont pas d'adresse e-mail valide. La règle ne prend effet que lorsque vous l'activez, et s'applique ensuite à chaque compte qui atteint le délai.

Rien n'est supprimé. Le membre retrouve son accès par **Mot de passe oublié**, ou avec un mot de passe que vous lui attribuez. S'il essaie de se connecter, il reçoit le même message que pour un mot de passe faux.

Vous pouvez arrêter la règle à tout moment : les mots de passe refusés sont alors de nouveau acceptés.

### Suivre les mots de passe

La liste des utilisateurs indique pour chaque compte le format du mot de passe, la date de son dernier changement, le changement exigé et son origine, et la prochaine échéance. Vous pouvez la filtrer par rôle et par état : ancien format, changement exigé, sans connexion depuis le délai choisi, jamais connecté.

### Assigner des rôles à un utilisateur

Pour assigner des rôles à un utilisateur :

1. Cliquez sur **"Gérer les rôles"** pour l'utilisateur concerné
2. Une fenêtre s'ouvre avec les rôles en lignes et les sections en colonnes

![Modale de gestion des rôles](screenshots/autorisations/06_modal_gerer_roles.png)

3. Cochez les cases des rôles à attribuer :
   - **Global** : pour les rôles qui valent pour tout le club
   - **Toutes sections** : attribue le rôle dans chacune des sections
   - **une section** : attribue le rôle dans cette section seulement

   Une personne peut avoir plusieurs rôles.

4. Chaque case cochée ou décochée est enregistrée aussitôt. Cliquez sur **Fermer** quand vous avez terminé.

### Comprendre les rôles par section

Un rôle de section ne donne des droits que dans la section où il est attribué. Par exemple, un trésorier de la section Planeur ne voit pas la comptabilité de la section Avion, sauf s'il a aussi le rôle dans cette section ou s'il est super-trésorier.

### Retirer des rôles

Ouvrez la même fenêtre et décochez les cases. GVV refuse de retirer le dernier administrateur du club.

## Journal d'audit

Le journal d'audit enregistre les rôles attribués, les rôles retirés et les accès refusés.

![Journal d'audit](screenshots/autorisations/08_journal_audit.png)

Pour chaque événement, il indique la date et l'heure, le type d'action, qui l'a faite, l'utilisateur, le rôle et la section concernés.

Ouvrez **Filtres** pour n'afficher qu'un type d'action ou qu'un utilisateur. Le journal est affiché par pages de 50 événements.

## Bonnes pratiques

- **Donnez seulement les rôles nécessaires**, dans les sections concernées.
- **Limitez le nombre d'administrateurs du club** à deux ou trois personnes, et gardez-en au moins deux.
- **Revoyez les rôles chaque année** et retirez ceux des personnes qui ont quitté leurs fonctions.
- **Consultez le journal d'audit** de temps en temps, pour repérer un changement inattendu.

### Cas courants

| Situation | Rôles à attribuer |
|-----------|-------------------|
| Nouveau membre | **Actif**, dans chacune de ses sections |
| Nouvel instructeur | **Instructeur**, dans sa section |
| Trésorier d'une section | **Trésorier**, dans cette section |
| Trésorier de tout le club | **Super-trésorier** |
| Membre du CA | **Conseil d'Administration**, dans les sections qu'il doit consulter |
| Pilote qui quitte le club | retirer tous ses rôles |

---

## Support

Pour toute question sur la gestion des autorisations :
- Consultez la FAQ sur le site GVV
- Contactez votre administrateur système
- Ouvrez un ticket de support si nécessaire

---

**Dernière mise à jour** : décembre 2026
**GVV - Gestion Vol à Voile**
