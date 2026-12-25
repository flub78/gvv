# PRD - Sécurité des mots de passe

Statut : validé. Date : 2026-12-24.
Conception : [note de conception](../design_notes/securite_mots_de_passe_design.md).
Plan : [plan de développement](../plans/securite_mots_de_passe_plan.md).

## 1. Problème

- Les mots de passe sont enregistrés avec un hachage ancien et rapide à
  calculer. Si une copie de la base tombe entre de mauvaises mains, les mots
  de passe simples peuvent être retrouvés.
- Le seul contrôle à la saisie est la longueur, de 8 à 20 caractères. Un mot
  de passe évident est accepté, une phrase de passe est refusée.
- Un administrateur ne peut pas imposer à un membre, ni à un groupe, de
  changer son mot de passe.
- Au changement, un membre peut choisir son identifiant comme mot de passe :
  GVV annonce un succès, puis lui redemande aussitôt d'en changer.

## 2. Objectifs

1. Enregistrer les mots de passe avec bcrypt, sans gêner les membres.
2. Permettre à un administrateur d'imposer un renouvellement, unique ou
   périodique, à des utilisateurs ou à des rôles.
3. Refuser les mots de passe trop faibles en expliquant pourquoi.
4. Imposer un nouveau mot de passe aux comptes longtemps inactifs.

## 3. Périmètre

**Inclus** : tous les comptes de connexion à GVV et tous les endroits où leur
mot de passe est choisi ou vérifié, y compris le premier administrateur créé
à l'installation ou à l'ajout d'un club.

**Hors périmètre** :

- double authentification, connexion par un service tiers ;
- mot de passe de la console de la plateforme, géré séparément ;
- mots de passe des services externes (messagerie, paiement…) ;
- refonte de la limitation des tentatives de connexion ;
- confirmation par e-mail d'un renouvellement imposé : le mot de passe actuel
  suffit. Risque jugé faible (opérations traçables, dommages réparables) ;
- mot de passe initial des nouveaux membres : il reste l'identifiant, et
  l'usage reste de passer par « mot de passe oublié » à la première
  connexion. L'invitation actuelle à le changer est conservée. Risque jugé
  faible (quelques inscriptions par an et par club, droits limités).

## 4. Utilisateurs concernés

| Profil | Besoin |
|---|---|
| Membre | Comprendre pourquoi il doit changer son mot de passe et y arriver du premier coup |
| Administrateur du club (`club-admin`) | Imposer un renouvellement et suivre son avancement |

## 5. Exigences fonctionnelles

### 5.1 Enregistrement avec bcrypt

- EF-01 : Tout nouveau mot de passe est enregistré avec bcrypt, quel que soit
  l'endroit où il est défini.
- EF-02 : Un membre dont le mot de passe est à l'ancien format se connecte
  normalement. Son mot de passe passe à bcrypt lors de cette connexion, sans
  action de sa part.
- EF-03 : La mise à jour ne rend inutilisable aucun mot de passe valide, y
  compris s'il contient des accents, des espaces ou des
  caractères spéciaux.
- EF-04 : Tout nouveau mot de passe est pris exactement tel qu'il est saisi.
  Aucun caractère n'est retiré ou modifié silencieusement.
- EF-05 : La restauration d'une sauvegarde antérieure à cette évolution reste
  possible ; ses comptes fonctionnent selon EF-02.
- EF-06 : Les comptes encore à l'ancien format sont marqués dans la liste des
  utilisateurs existante. Aucune nouvelle vue n'est créée pour cela.

### 5.2 Robustesse

- EF-10 : Un nouveau mot de passe compte au moins 10 caractères et au plus
  72 octets (limite de bcrypt ; un caractère accentué compte pour 2 octets).
  Au-delà, il est refusé avec un message, jamais tronqué.
- EF-11 : La robustesse est évaluée sur une échelle de 0 à 4. Un score
  inférieur à 3 est refusé. Le niveau 3 commence à 10^8,5 essais estimés pour
  deviner le mot de passe : un mot suivi d'une année et de symboles
  (« Vacances2026! ») reste en dessous.
- EF-12 : L'évaluation pénalise les mots de passe courants, les mots du
  dictionnaire, les suites, les répétitions, les dates, et les mots liés à
  l'utilisateur ou au club : identifiant, nom, prénom, e-mail, nom du club,
  termes du vol à voile.
- EF-13 : Aucune composition n'est imposée (majuscule, chiffre, symbole).
  Une phrase de passe assez longue est acceptée.
- EF-14 : Un indicateur montre la robustesse pendant la saisie. Le contrôle
  décisif est fait par le serveur.
- EF-15 : Un refus indique la raison et un conseil pour y remédier.
- EF-16 : Les mêmes règles s'appliquent, sans dérogation, que le mot de passe
  soit changé par l'utilisateur ou par un administrateur. Elles valent aussi
  pour la réinitialisation par e-mail, l'inscription et la création du
  premier administrateur.
- EF-17 : Les règles ne bloquent pas la connexion avec un mot de passe
  existant. Pour remplacer les mots de passe faibles déjà en place,
  l'administrateur impose un renouvellement.
- EF-18 : L'évaluation n'envoie aucune donnée hors du serveur GVV.
- EF-19 : Lors d'un changement, un mot de passe identique à l'identifiant du
  compte est toujours refusé, sans distinction de majuscules, avec un message
  explicite. Un administrateur ne peut pas non plus l'attribuer.

### 5.3 Imposer un renouvellement

- EF-20 : Seul un administrateur du club accède à cette fonction.
- EF-21 : Il sélectionne un ou plusieurs utilisateurs, un ou plusieurs rôles,
  ou une combinaison des deux. Un filtre permet de sélectionner les comptes
  encore à l'ancien format.
- EF-22 : Il choisit le type de renouvellement :
  - **unique** : un seul changement est exigé, puis l'obligation est levée ;
  - **périodique** : le changement est exigé dès que le mot de passe dépasse
    un âge fixé en mois.
- EF-23 : Il peut saisir un motif, affiché aux utilisateurs concernés.
- EF-24 : Avant validation, un récapitulatif donne le nombre et la liste des
  comptes concernés, et signale si son propre compte en fait partie. Des
  comptes peuvent y être décochés : ils ne sont ni visés, ni prévenus.
- EF-25 : Un renouvellement unique imposé à un rôle vise ses titulaires au
  moment du récapitulatif, moins les comptes décochés.
- EF-26 : Un renouvellement périodique imposé à un rôle suit ses titulaires :
  il s'applique à ceux qui reçoivent le rôle et cesse pour ceux qui le
  perdent. Un rôle attribué dans une seule section suffit.
- EF-27 : Si plusieurs périodicités visent un utilisateur, la plus courte
  s'applique.
- EF-28 : Un mot de passe dont la date de changement est inconnue est
  considéré comme arrivé à échéance dès qu'une périodicité s'applique.
- EF-29 : L'administrateur peut modifier ou supprimer une règle périodique et
  annuler un renouvellement unique encore en attente.
- EF-30 : Aucune périodicité n'est active par défaut. L'écran conseille de la
  réserver aux rôles sensibles, car un renouvellement fréquent incite à des
  variantes prévisibles.
- EF-31 : L'administrateur peut demander l'envoi d'un e-mail aux utilisateurs
  concernés. L'option est décochée par défaut. Le message explique la demande
  et son motif, et ne contient aucun lien de connexion, pour ne pas favoriser
  l'hameçonnage. Le nombre d'envois et les échecs sont affichés.

### 5.4 Parcours de l'utilisateur

- EF-40 : Après sa connexion, un utilisateur soumis à un renouvellement est
  dirigé vers la page de changement de mot de passe.
- EF-41 : La page explique pourquoi : demande de l'administrateur avec son
  motif, ou mot de passe trop ancien avec son âge. Elle rappelle les règles
  de robustesse.
- EF-42 : Tant que le changement n'est pas fait, toute autre page ramène à
  celle-ci. Seule la déconnexion reste possible.
- EF-43 : L'obligation vaut aussi pour les connexions automatiques et pour
  les sessions déjà ouvertes, dès la page suivante.
- EF-44 : Le nouveau mot de passe doit être différent de l'actuel.
- EF-45 : Après le changement, un message de succès s'affiche, avec un bouton
  qui ouvre la page demandée au départ.
- EF-46 : Le changement déconnecte les autres sessions de l'utilisateur et
  annule ses connexions automatiques.
- EF-47 : Une réinitialisation par e-mail satisfait aussi l'obligation.
- EF-48 : Le renouvellement passe avant les autres étapes obligatoires à la
  connexion, comme l'acceptation de documents.
- EF-49 : Un administrateur connecté à la place d'un membre n'est pas soumis à
  l'obligation de ce membre, et celle-ci reste due.

### 5.5 Comptes inactifs

- EF-50 : Le mot de passe d'un compte sans connexion depuis un délai donné est
  invalidé, quel que soit son format d'enregistrement. Le délai proposé est de
  24 mois ; l'administrateur peut le modifier.
- EF-51 : La règle est permanente : elle s'applique à chaque compte dès qu'il
  atteint le délai. Pour un compte jamais utilisé, le délai court depuis sa
  création.
- EF-52 : Une connexion automatique compte comme une connexion. La connexion
  d'un administrateur à la place du membre ne compte pas.
- EF-53 : La règle prend effet quand l'administrateur l'active. Il voit
  auparavant les comptes concernés ; ceux sans adresse e-mail sont signalés,
  car ils ne pourront pas utiliser « mot de passe oublié ».
- EF-54 : L'invalidation ne supprime ni le compte, ni ses droits, ni ses
  données. Le membre choisit un nouveau mot de passe par « mot de passe
  oublié ». S'il tente de se connecter, le message d'échec lui indique cette
  possibilité, sans révéler l'état du compte.

### 5.6 Suivi

- EF-60 : Le suivi se fait dans la liste des utilisateurs existante, sans
  nouvelle vue. Elle indique pour chaque compte : format du mot de passe, date
  de son dernier changement, obligation en attente et son origine, prochaine
  échéance, dernière connexion.
- EF-61 : La liste se filtre par rôle et par état, dont : ancien format,
  changement en attente, inactif, jamais connecté.
- EF-62 : Sont tracés, avec auteur et date : création, modification et
  suppression d'une règle, demande de renouvellement, changement effectué.
- EF-63 : Aucun mot de passe, ni en clair ni haché, n'apparaît dans les
  écrans, les journaux ou les e-mails de GVV.
- EF-64 : Un compte qui ne s'est jamais connecté est affiché « Jamais », au
  lieu de la date incohérente actuelle. Au tri, il est classé avant la
  connexion la plus ancienne.

## 6. Exigences techniques

- ET-01 : La mise à jour ne demande aucune action aux membres et ne supprime
  aucun compte. L'espace de stockage est agrandi avant tout enregistrement au
  nouveau format.
- ET-02 : Le coût de bcrypt est réglable. S'il est relevé, les mots de passe
  sont mis à niveau à la connexion suivante.
- ET-03 : La vérification à la connexion prend moins de 0,5 seconde sur
  l'hébergement de référence.
- ET-04 : Compatible PHP 8.4, sans Composer, et avec l'hébergement
  multi-clubs : règles et suivi sont propres à chaque club.
- ET-05 : Le retour à une version antérieure de GVV rend inutilisables les
  mots de passe déjà convertis. La documentation de mise à jour l'indique et
  demande une sauvegarde préalable.
- ET-06 : Textes en français, anglais et néerlandais.

## 7. Maquettes

### Imposer un renouvellement

```
+--------------------------------------------------------------+
| Renouvellement des mots de passe                             |
+--------------------------------------------------------------+
| Rôles        [x] Administrateur  [x] Trésorier  [ ] CA  ...  |
| Utilisateurs [ Rechercher...                             v ] |
|              [ ] Tous les comptes à l'ancien format          |
|                                                              |
| Type   (o) Unique    ( ) Périodique, tous les [ 12 ] mois    |
| Motif  [ Renforcement de la sécurité                       ] |
| [ ] Prévenir les utilisateurs par e-mail                     |
|                                                              |
|                              [ Annuler ]  [ Vérifier (7) ]   |
+--------------------------------------------------------------+
```

### Changement exigé à la connexion

```
+--------------------------------------------------------------+
| (!) Vous devez changer votre mot de passe pour continuer.    |
|     Demandé par l'administrateur du club :                   |
|     « Renforcement de la sécurité »                          |
+--------------------------------------------------------------+
| Mot de passe actuel     [                                  ] |
| Nouveau mot de passe    [                                  ] |
|   Robustesse : [######----] Trop faible                      |
|   Contient votre prénom. Ajoutez un ou deux mots sans lien.  |
| Confirmation            [                                  ] |
|                                                              |
|                      [ Se déconnecter ]  [ Enregistrer ]     |
+--------------------------------------------------------------+
```

## 8. Critères de succès

1. Un membre au mot de passe à l'ancien format se connecte sans rien
   remarquer, et son compte est ensuite à bcrypt.
2. Un mot de passe composé du prénom et d'une année est refusé avec une
   explication ; une phrase de passe de quatre mots sans lien est acceptée.
3. Un renouvellement unique imposé au rôle trésorier bloque chaque trésorier
   sur la page de changement, une seule fois, et ne touche personne d'autre.
4. Avec une périodicité de 12 mois, un mot de passe de 13 mois doit être
   changé, un mot de passe de 11 mois non.
5. Aucune page de GVV réservée aux utilisateurs connectés n'est accessible
   tant que le changement exigé n'est pas fait.
6. L'identifiant choisi comme nouveau mot de passe est refusé avec une
   explication, et le mot de passe reste inchangé. Le résultat est le même
   que le changement soit fait par le membre ou par un administrateur.
7. Avec un délai de 24 mois, le mot de passe d'un compte inactif depuis
   25 mois est invalidé, à l'ancien format comme à bcrypt ; celui d'un compte
   inactif depuis 23 mois ne l'est pas. Le membre retrouve son accès et ses
   droits par « mot de passe oublié ».
8. Les tests PHPUnit et Playwright couvrent ces critères.

## 9. Livraison proposée

| Lot | Contenu | Raison |
|---|---|---|
| 1 | bcrypt (5.1) et robustesse (5.2) | Un renouvellement n'a d'intérêt que si le nouveau mot de passe est solide et bien enregistré |
| 2 | Renouvellement unique et parcours de l'utilisateur (5.3, 5.4) | Permet le renouvellement général |
| 3 | Renouvellement périodique (5.3), comptes inactifs (5.5) et suivi (5.6) | Usage courant, moins urgent |
