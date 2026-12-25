# Conception : sécurité des mots de passe

*Statut : validé — 2026-12-24. Exigences : [PRD](../prds/securite_mots_de_passe_prd.md). Plan : [plan](../plans/securite_mots_de_passe_plan.md).*

## 1. Vue d'ensemble

Le hachage est aujourd'hui écrit deux fois (`DX_Auth` et `Premier_administrateur`), et chaque écran a ses propres règles de saisie. La conception ramène chaque responsabilité à un seul endroit.

![Composants](diagrams/securite_mots_de_passe_composants.png)

*Conventions des diagrammes : [PlantUML dans GVV](../development/plantuml_conventions.md#composants).*

* **`Mot_de_passe`** : hacher, vérifier, reconnaître l'ancien format. Seul point qui connaît les deux formats.
* **`Robustesse_mot_de_passe`** : dire si un mot de passe est acceptable, et sinon pourquoi. Seul point qui connaît les règles.
* **`Renouvellement_mot_de_passe`** : dire si un utilisateur doit changer son mot de passe, et pour quel motif ; gérer demandes et règles.
* **`Comptes_inactifs`** : dire si un compte est inactif au-delà du délai choisi ; gérer ce délai.
* **`DX_Auth`** : session, connexion, enregistrement. S'appuie sur les quatre précédentes.

`Mot_de_passe` et `Robustesse_mot_de_passe` ne dépendent pas de CodeIgniter : l'installeur et la console de la plateforme les utilisent sans lui.

## 2. Données

![Schéma](diagrams/securite_mots_de_passe_schema.png)

*Conventions des diagrammes : [PlantUML dans GVV](../development/plantuml_conventions.md#entité-association).*

* **`users.password`** passe de 34 à 255 caractères, comme `user_temp.password`, recopié à l'activation d'un compte. Le format se lit dans l'empreinte elle-même : pas de colonne dédiée.
* **`password_changed_at`** : vide quand la date est inconnue. La conversion à bcrypt ne la modifie pas, puisque le mot de passe reste le même.
* **`password_is_login`** : voir §6.
* **`password_renewals`** : une ligne par utilisateur visé par un renouvellement unique. Un rôle est traduit en utilisateurs au récapitulatif, et la demande vise exactement les comptes qui y restent cochés (EF-25). Une seule demande est en attente par utilisateur : une nouvelle annule et remplace la précédente. Les comptes exclus ne sont pas visés.
* **`password_rules`** : renouvellements périodiques. Le rôle est conservé et ses titulaires sont lus à chaque évaluation (EF-26).
* **Historique** : une demande ou une règle n'est jamais effacée, sauf avec son compte. Modifier une règle la termine et en crée une autre. Les deux tables suffisent ainsi à la traçabilité (EF-62).
* **Délai d'inactivité** : un paramètre de la table `configuration`, absent tant que l'administrateur n'a pas activé la règle, vide après un arrêt. La ligne garde l'auteur et la date de la dernière décision ; les précédentes sont dans le journal.

## 3. Hachage et conversion

* bcrypt est appliqué au mot de passe seul, sans l'ancien traitement ni `DX_salt`. `DX_salt` ne sert plus qu'à vérifier les anciennes empreintes.
* Le coût vient de la configuration, 12 par défaut (environ 0,15 s sur le poste de développement, à mesurer en production).
* **Saisie brute.** `global_xss_filtering` modifie tous les champs reçus avant que le code ne les voie : retirer `xss_clean` des règles ne suffit pas à EF-04. Les mots de passe sont donc lus dans le corps brut de la requête, par une fonction unique.
* **Compatibilité.** Une ancienne empreinte a été calculée sur la saisie filtrée. Elle est vérifiée avec cette même saisie filtrée, puis remplacée par l'empreinte bcrypt de la saisie brute, sans les espaces au bord : l'ancien traitement les retirait. Pour la même raison, un espace en trop au bord est toléré à la connexion, aux deux formats.
* **Base pas encore migrée.** Le nouveau code peut servir une base ancienne (mise à jour en cours, sauvegarde restaurée). Tant que la migration n'est pas faite, ce que montre l'absence de `password_is_login`, ajoutée en dernier, aucune empreinte bcrypt n'est écrite : elle serait tronquée et le compte perdu. La connexion fonctionne alors comme avant.
* **Retour en arrière.** Le `down()` de la migration ne réduit pas la colonne `password`, pour ne tronquer aucune empreinte.

## 4. Connexion

![Connexion](diagrams/securite_mots_de_passe_connexion.png)

*Conventions des diagrammes : [PlantUML dans GVV](../development/plantuml_conventions.md#activité).*

Aujourd'hui, l'échec distingue un compte inconnu d'un mot de passe faux. Les trois causes d'échec reçoivent le même message, sinon il révélerait l'état du compte (EF-54). La réponse prend aussi le même temps : une vérification bcrypt est faite même si le compte est inconnu ou resté à l'ancien format.

**Clés d'accès.** Celles du lien de réinitialisation et de la connexion automatique viennent d'un générateur aléatoire sûr. Le cookie de connexion automatique ne contient que deux valeurs simples, vérifiées à la lecture. Un cookie à l'ancien format est ignoré : ces utilisateurs saisissent une fois leur mot de passe après la mise à jour. Un compte exclu n'est pas reconnu, comme à la connexion par mot de passe.

## 5. Obligation de changement

* **Un seul point de contrôle**, dans `DX_Auth`, chargée pour toutes les requêtes avant le constructeur du contrôleur. Il couvre donc aussi les contrôleurs qui ne dérivent pas de `MY_Controller`, et passe avant l'acceptation de documents (EF-48).
* **Exceptions** : `auth` (changement, déconnexion), `legal`, `banniere` (images affichées aussi sur la page de changement), et la ligne de commande. Un appel de script reçoit une erreur JSON au lieu d'une redirection.
* **Motifs**, dans l'ordre : demande unique en attente, puis périodicité la plus courte dépassée. Sans date de changement connue, la périodicité est considérée comme dépassée (EF-28). Âges et échéances sont calculés par la base, dont l'horloge est la seule référence.
* **Page demandée** : la première est conservée en session et proposée par un bouton après le changement, sous le message de succès.
* **Règle de rôle** : elle suit ses titulaires. Le récapitulatif montre les comptes concernés sans permettre d'en décocher.
* **Connexion à la place d'un membre** : la session porte une marque qui suspend le contrôle (EF-49).
* **Autres sessions** : la session garde la date de changement connue à la connexion. Si elle diffère de celle du compte, la session est fermée. Cela évite de chercher les sessions d'un utilisateur dans des données sérialisées. Les clés de connexion automatique sont effacées en base.
* **Prévenir par e-mail** : envoi par groupes en copie cachée, repris adresse par adresse si un message groupé ne part pas. Les adresses refusées par le serveur sont signalées ; un rejet ultérieur ne peut pas l'être.
* **Mot de passe attribué par un administrateur à un autre utilisateur** : la date de changement est mise à jour, ce qui satisfait une périodicité, mais une demande unique en attente reste due, car l'utilisateur ne l'a pas choisi lui-même.

Coût : une lecture du compte et de ses obligations par requête d'un utilisateur connecté.

## 6. Mot de passe égal à l'identifiant

`check_login()` vérifie aujourd'hui à chaque page que le mot de passe n'est pas l'identifiant, en recalculant l'empreinte. Avec bcrypt, chaque page serait ralentie de 0,15 s.

Le résultat est donc enregistré dans `password_is_login`, calculé par la migration pour les comptes existants, puis à chaque création, connexion ou changement. Un compte marqué est revérifié avant d'imposer le changement, car l'identifiant peut avoir été renommé. Le comportement pour l'utilisateur est inchangé.

## 7. Robustesse

* **Moteur** : zxcvbn-php, copié dans `third_party/`. Il rend un nombre d'essais estimé, un score de 0 à 4 et la cause de la faiblesse.
* **Seuil** : 10^8,5 essais, un peu plus que le niveau 3 du moteur (10^8), pour refuser un mot suivi d'une année et de symboles. Un refus est affiché au niveau 2 au plus.
* **Contexte** : le moteur reçoit en plus l'identifiant, le nom, le prénom, l'e-mail, le nom du club, les combinaisons du nom et du prénom, et un lexique français (prénoms, mots courants, vol à voile). Son dictionnaire d'origine est surtout anglais.
* **Un seul point d'application** : `DX_Auth` applique les règles en enregistrant le mot de passe. Un formulaire ne peut pas les oublier.
* **Contrôles fixes**, hors score : longueur de 10 caractères à 72 octets, caractère nul refusé, différent de l'identifiant, différent du mot de passe actuel.
* **Un seul moteur.** L'indicateur de saisie interroge le serveur au lieu d'une seconde bibliothèque en JavaScript : même verdict à la saisie et à l'enregistrement, messages en trois langues, pas de lexique à télécharger. La saisie ne quitte pas le serveur de GVV et n'est ni enregistrée ni journalisée.
* **Pas de fuite d'identité** : le contexte personnel n'est utilisé que pour l'utilisateur connecté, le porteur d'un lien de réinitialisation valide, ou un administrateur. Sinon, le conseil « contient votre prénom » révélerait des données.

## 8. Comptes inactifs

* La règle est **évaluée à la connexion**, sans tâche planifiée ni modification du compte. L'effet pour le membre est celui d'une invalidation, et une erreur de réglage se corrige en changeant le délai.
* **Date d'activité** : la plus récente entre dernière connexion, création et changement de mot de passe. Un mot de passe choisi par « mot de passe oublié » rouvre donc l'accès aussitôt.
* Une connexion automatique est soumise à la même règle.
* **Prudence** : un compte sans aucune date connue n'est pas considéré inactif, et la règle ne s'applique pas si GVV n'enregistre pas les connexions.
* **Limite** : l'ancienne empreinte reste en base, mais elle ne donne plus accès à GVV.

## 9. Écrans

* **Liste des utilisateurs** (existante) : marque d'ancien format, colonnes et filtres de suivi, bouton vers les renouvellements.
* **Renouvellement des mots de passe** (nouvel écran, maquette du PRD) : demande unique ou règle périodique, demandes et règles en cours, délai d'inactivité. Le récapitulatif avant validation est une étape de cet écran.
* **Changement de mot de passe** : encadré de motif et indicateur de robustesse. L'indicateur est une vue partielle, partagée avec la réinitialisation, l'inscription et la fiche utilisateur de l'administrateur.

## 10. Points d'écriture à raccorder

| Point d'écriture | Particularité |
|---|---|
| Changement, réinitialisation par e-mail, inscription | Règles complètes |
| Création et modification d'un utilisateur par un administrateur | Règles complètes ; aujourd'hui aucune longueur minimale |
| Création d'une fiche membre | Identifiant conservé, sans contrôle de robustesse (hors périmètre du PRD) |
| Premier administrateur, accès de l'opérateur | Hors CodeIgniter, sur une base éventuellement ancienne |
| Comptes de test | Empreintes fixes à passer à bcrypt |
| Ancien `DX_Auth::reset_password()` et son bouton désactivé | À supprimer : remplace le mot de passe par une valeur vide |
| E-mail de détails du compte (`DX_email_account_details`) | Contient le mot de passe en clair : à retirer du message (EF-63) |
