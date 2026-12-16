# PRD : Hébergement multi-clubs (multitenant de base)

*Statut : brouillon — 2026-11-28.*

Conception associée : [multitenant_design.md](../design_notes/multitenant_design.md)

## 1. Contexte

GVV n'est pas multi-clubs : chaque club déploie sa propre instance sur son propre serveur. Cela impose à chaque club :

* de disposer d'un serveur et de quelqu'un capable de l'administrer ;
* d'installer chaque mise à jour de GVV lui-même, ce qui fait coexister des versions différentes d'un club à l'autre ;
* d'organiser ses propres sauvegardes.

GVV est redéployé presque à chaque modification. Avec une instance par club, chaque mise à jour coûte autant de fois qu'il y a d'instances, et des clubs à des niveaux différents compliquent tout diagnostic. Le gain attendu porte donc surtout sur les mises à jour, bien plus que sur l'installation initiale d'un club.

L'objectif est de proposer, en plus du mode actuel, un **hébergement commun** : une seule installation de GVV sert plusieurs clubs, chacun accessible par sa propre adresse :

* `https://gestion.aeroclub-abbeville.fr` (adresse actuelle, conservée)
* `https://abbeville.gvv.org`
* `https://cpta.gvv.org`
* …

Chaque club garde ses propres données, qui restent séparées de celles des autres clubs.

## 2. Glossaire

| Terme | Définition |
|---|---|
| **Instance indépendante** | Installation de GVV qui ne sert qu'un seul club, avec sa propre copie du code, sa propre base, sa propre configuration, ses propres fichiers et une seule adresse. C'est le mode de déploiement actuel de tous les clubs. |
| **Instance historique** | Instance indépendante dont les fichiers (documents déposés, sauvegardes, journaux) sont encore rangés dans l'arborescence du code, donc sous la racine web, comme avant cette évolution. |
| **Hébergement commun** (ou **plateforme**) | Installation unique de GVV qui sert plusieurs clubs, chacun avec sa base, ses fichiers et ses adresses. |
| **Club hébergé** (ou **tenant**) | Club servi par un hébergement commun. Le club d'origine d'une instance indépendante convertie (CU8) est un club hébergé comme les autres, sans statut particulier. |
| **Opérateur** | Personne qui administre l'hébergement commun (§4). |
| **Adresse principale, adresse secondaire** | L'adresse principale est celle que GVV utilise dans les liens qu'il produit. Une adresse secondaire renvoie vers l'adresse principale (EF5). |
| **Sauvegarde hors site** | Copie des sauvegardes de base et de fichiers envoyée hors du serveur, aujourd'hui sur un Google Drive. |
| **Opération serveur** | Action à exécuter sur le serveur lors d'une mise à jour de GVV, qui ne porte pas sur la base de données (par exemple réorganiser les répertoires de fichiers). Elle est facultative : GVV fonctionne sans elle (§6.8). |

## 3. Objectifs

* O1 : servir plusieurs clubs depuis une seule installation, mise à jour en une seule fois. Le coût d'une mise à jour ne dépend pas du nombre de clubs.
* O2 : à tout moment, tous les clubs sont au même niveau de code et de base de données, ou l'opérateur sait lesquels ne le sont pas et pourquoi.
* O3 : pour les membres et les administrateurs d'un club, aucune différence perceptible avec une instance indépendante.
* O4 : ajouter un club rapidement, sans compétence de développement et sans droits d'administration du système du serveur.
* O5 : transformer une instance indépendante existante en hébergement commun sans la réinstaller.
* O6 : continuer à permettre le déploiement indépendant actuel, sans changement pour les clubs qui l'utilisent.

## 4. Acteurs

| Acteur | Rôle |
|---|---|
| **Opérateur de la plateforme** | Administre l'hébergement commun : installe GVV, le met à jour, ajoute ou retire des clubs, supervise les migrations et les sauvegardes. Une seule personne en pratique. |
| **Administrateur de club** | Administre GVV pour son club, comme aujourd'hui sur une instance indépendante : configuration, utilisateurs, sauvegardes et restaurations. |
| **Membre** | Utilise GVV pour son club, comme aujourd'hui. |

## 5. Cas d'utilisation

* **CU1 — Accéder à son club.** Un membre ouvre l'adresse de son club et utilise GVV comme sur une instance indépendante.
* **CU2 — Ajouter un club.** L'opérateur ajoute un nouveau club : il obtient une instance vide, à jour, accessible à l'adresse du club, avec un premier compte administrateur.
* **CU3 — Donner plusieurs adresses à un club.** L'opérateur ajoute une adresse à un club existant (par exemple `abbeville.gvv.org` pour le club servi à `gestion.aeroclub-abbeville.fr`), ou change son adresse principale.
* **CU4 — Configurer son club.** L'administrateur du club modifie la configuration (nom du club, logo, modules actifs, email, paiement en ligne, agenda…). Seul son club est concerné.
* **CU5 — Sauvegarder et restaurer son club.** L'administrateur du club sauvegarde et restaure la base et les fichiers de son club depuis GVV, comme aujourd'hui. Les autres clubs ne sont pas affectés.
* **CU6 — Mettre à jour la plateforme.** L'opérateur installe une nouvelle version de GVV. Tous les clubs passent à cette version, base de données comprise. L'opérateur voit l'état de chaque club avant et après, et les erreurs éventuelles club par club.
* **CU7 — Transférer un club.** Un club passe d'une instance indépendante à l'hébergement commun, ou l'inverse, à partir de ses sauvegardes de base et de fichiers, y compris quand elles proviennent d'une version ancienne de GVV.
* **CU8 — Convertir une instance indépendante.** L'opérateur transforme une instance indépendante en hébergement commun dont elle devient le premier club, sans réinstallation ni perte de données, puis y ajoute d'autres clubs.
* **CU9 — Retirer un club.** L'opérateur retire un club. Ses données ne sont plus accessibles, et l'opérateur peut en remettre une sauvegarde complète au club.
* **CU10 — Intervenir dans un club.** À la demande d'un club, l'opérateur se connecte comme administrateur du club, puis comme l'un de ses membres, pour examiner un problème.
* **CU11 — Remettre à neuf la base d'un club.** L'opérateur efface les données d'un club, par exemple un club de recette ou un club dont la restauration a échoué, et le retrouve tel qu'il était juste après son ajout, avec un nouveau premier administrateur.

## 6. Exigences fonctionnelles

### 6.1 Comportement identique à une instance indépendante

* **EF1** : Un club hébergé se comporte exactement comme s'il était déployé sur un serveur indépendant. Toutes les fonctions sont disponibles, y compris la sauvegarde et la restauration de la base et des fichiers.
* **EF2** : Les adresses produites par GVV (liens dans les emails, QR codes, retours de paiement en ligne, liens d'agenda, pages publiques) désignent l'adresse principale du club concerné, y compris quand elles sont produites par une tâche automatique.
* **EF3** : Les tâches automatiques (alarmes, relances, rappels de réservation, synchronisation d'agenda, sauvegardes planifiées) s'exécutent pour chaque club, avec ses propres données et sa propre configuration.
* **EF4** : Chaque club choisit son module de facturation, comme aujourd'hui.

### 6.2 Adresses des clubs

* **EF5** : Un club a une adresse principale et peut avoir des adresses secondaires. Une adresse secondaire renvoie vers l'adresse principale, de sorte que les liens existants (QR codes imprimés, favoris) continuent de fonctionner.
* **EF6** : Les adresses des clubs peuvent appartenir à des domaines différents (`aeroclub-abbeville.fr`, `gvv.org`…). Ajouter un domaine ne demande pas de réinstaller la plateforme ni de modifier les clubs existants.
* **EF7** : Une adresse qui ne correspond à aucun club affiche un message clair et ne donne accès à aucune donnée.
* **EF8** : Une requête ne peut pas amener GVV à produire des liens vers une adresse qui n'est pas celle du club.

### 6.3 Isolation entre clubs

* **EF9** : Un club n'accède jamais aux données d'un autre club : base de données, documents et fichiers déposés, photos, sauvegardes, journaux.
* **EF10** : Les fichiers de chaque club sont stockés séparément de ceux des autres clubs et ne sont jamais accessibles directement par le web : chaque accès passe par GVV, qui vérifie les droits.
* **EF11** : Une session ouverte sur un club ne donne aucun accès à un autre club.
* **EF12** : Une modification de configuration faite par un club ne concerne que ce club.
* **EF13** : La restauration d'une sauvegarde par un club ne peut modifier que les données de ce club, même si la sauvegarde restaurée provient d'un autre serveur ou contient des instructions visant d'autres données.
* **EF14** : Ni la restauration d'une sauvegarde, ni une modification faite par l'administrateur d'un club ne peut changer ce qui définit le club sur la plateforme : ses adresses, son accès à sa base, son statut de club hébergé, ses droits.
* **EF15** : Les identifiants et secrets propres à un club (paiement en ligne, agenda, envoi d'emails et de SMS) ne sont ni visibles ni utilisables par un autre club. Les identifiants propres à la plateforme ne figurent dans aucune donnée d'un club, ni dans ses sauvegardes. Chaque club hébergé utilise ces services avec ses propres identifiants : le paiement en ligne, en particulier, y fonctionne comme dans une instance indépendante, les paiements revenant à l'adresse du club. Un club qui n'a pas réglé ses identifiants d'envoi d'emails ou de SMS n'envoie pas, et ne se sert jamais de ceux d'un autre ; des clubs d'accord pour partager un compte y reportent chacun les mêmes identifiants. L'administrateur du club règle lui-même ses comptes d'envoi d'emails et de SMS.
* **EF16** : Les fonctions qui agissent hors de la base du club (génération et extraction de bases de test, anonymisation de toute la base, couverture et tableau de bord des tests, import OpenFlyers) sont absentes des clubs hébergés ; dans une installation indépendante, elles sont réservées à l'administrateur du club. Les outils de diagnostic (informations sur l'environnement PHP, essais d'envoi d'emails et de SMS, essai de paiement en ligne, essai des rappels de réservation, prise de session d'un membre, vérifications de cohérence de la base) et les fonctions de correction des données du club (fusion de membres en doublon, changement d'identifiant d'un membre, réouverture d'un exercice clôturé, dates de gel, suppression d'un briefing passager) sont accessibles à l'administrateur du club, dans les deux modes. La session d'un autre administrateur du club ne peut pas être prise.

### 6.4 Console de l'opérateur

* **EF17** : La plateforme offre à l'opérateur une console web pour gérer les clubs : liste, ajout, modification des adresses, désactivation, réinitialisation de la base, retrait. Les mêmes opérations sont disponibles en ligne de commande.
* **EF18** : La console n'est accessible qu'à l'opérateur. Son accès ne dépend d'aucun compte d'un club : aucun administrateur de club, ni aucune restauration de sauvegarde d'un club, ne peut en obtenir l'accès. En particulier :
  * la console est servie sur une adresse qui n'est celle d'aucun club, et une session ouverte sur un club n'y donne aucun accès ;
  * le mot de passe de l'opérateur ne se définit, ne se change et ne se réinitialise que par une commande exécutée sur le serveur ; la console ne propose aucune récupération par email ;
  * après plusieurs échecs de connexion, les tentatives suivantes sont temporairement refusées, et l'opérateur voit pourquoi ;
  * la session de la console expire après une période d'inactivité ;
  * une action de la console ne peut être déclenchée que depuis la console elle-même, par l'opérateur connecté, et non par un lien ou une page tiers ;
  * les connexions, les échecs de connexion et les actions de l'opérateur sont enregistrés hors de la base des clubs et consultables par l'opérateur ;
  * l'accès à la console peut en outre être restreint par le serveur web (adresses réseau autorisées, authentification supplémentaire), indépendamment de GVV.
* **EF19** : L'opérateur ajoute un club en indiquant ses adresses, son premier administrateur et l'accès à la base de données qu'il a créée pour lui. L'ajout ne demande ni modification du code, ni intervention de développement, ni droits d'administration du système du serveur. Une base qui contient déjà des données, ou dont l'utilisateur a accès à d'autres bases, est refusée, avec la raison. L'ajout est aussi refusé, avec la liste des réglages en cause, tant que la configuration commune à tous les clubs contient l'identité ou les secrets d'un club, dont le nouveau club hériterait. Le nouveau club reçoit son propre titre et ses propres secrets.
* **EF20** : Le retrait d'un club ne supprime pas ses données de façon irréversible sans confirmation explicite de l'opérateur, après production de sa sauvegarde complète. GVV indique alors à l'opérateur la base et l'utilisateur de base de données à supprimer.
* **EF47** : L'opérateur obtient, par une commande exécutée sur le serveur, un compte administrateur dans un club : le compte est créé s'il n'existe pas ; s'il existe, seul son mot de passe est remplacé et le compte est débloqué, sans changer ses droits ni la fiche du membre. Cela reste possible après la restauration d'une sauvegarde, qui remplace tous les comptes du club. Chaque accès est inscrit au journal de la console. Depuis ce compte, l'opérateur peut se connecter comme un membre existant.
* **EF48** : L'opérateur peut réinitialiser la base d'un club, après une confirmation explicite. La base est effacée puis remise dans l'état d'un club qui vient d'être ajouté (EF19), avec un premier administrateur qu'il saisit. L'adresse du club, sa configuration, ses clés et ses fichiers ne changent pas. Aucune sauvegarde n'est faite par la réinitialisation : l'opérateur en fait une avant s'il veut garder les données. Un échec est annoncé, et la réinitialisation peut être relancée.

### 6.5 Mises à jour et migrations de base

* **EF21** : Une mise à jour de GVV met à jour la base de chaque club. L'opérateur peut lancer la mise à jour des bases pour tous les clubs ou pour un club donné, depuis la console ou en ligne de commande.
* **EF22** : Avant toute mise à jour des bases, la console présente l'état de chaque club : niveau actuel de sa base, niveau attendu par la version installée, résultat et date de la dernière tentative. Les clubs ne sont pas supposés être au même niveau au départ.
* **EF23** : L'échec de la mise à jour d'un club n'empêche pas celle des autres. Un club en échec reste à un niveau connu et affiché.
* **EF24** : Pour chaque club, toutes les erreurs rencontrées sont consultables : étape de mise à jour en cause, opération qui a échoué, message d'erreur de la base, niveau atteint. Une étape appliquée seulement en partie est signalée comme telle.
* **EF25** : L'historique des tentatives de mise à jour de chaque club est conservé et reste consultable même si la base du club est endommagée ou a été restaurée depuis.
* **EF26** : En ligne de commande, la mise à jour produit le même compte rendu et signale un échec si au moins un club n'a pas atteint le niveau attendu.
* **EF27** : Un club qui restaure une sauvegarde faite avec une version antérieure de GVV retrouve une base à jour, comme sur une instance indépendante.

### 6.6 Sauvegardes

* **EF28** : L'opérateur sauvegarde hors site tous les clubs (base et fichiers) et peut restaurer un club donné sans toucher aux autres.
* **EF29** : Les sauvegardes hors site de tous les clubs peuvent être envoyées vers un même espace Google Drive, rangées par club et par type (base, fichiers). La destination est réglable club par club, de sorte qu'un club puisse plus tard avoir son propre espace.
* **EF30** : La surveillance des sauvegardes hors site signale un échec en indiquant le club et le type de sauvegarde concernés.
* **EF31** : L'opérateur peut retirer un club. Il remet alors au club ses sauvegardes, y compris les sauvegardes hors site, et sa clé de sauvegarde. Ce qui est remis suffit pour réinstaller ailleurs une instance indépendante de GVV, et pour déchiffrer toutes les données du club avec des outils standard, par exemple pour les reprendre dans un autre système.
* **EF35** : Les sauvegardes automatiques et hors site sont chiffrées, avec une clé propre à chaque club. Une sauvegarde n'est lisible qu'avec la clé du club qu'elle concerne. Cela vaut aussi pour les instances indépendantes.
* **EF36** : La clé de sauvegarde d'un club ne figure ni dans sa base, ni dans ses sauvegardes, et ni une restauration ni l'administrateur du club ne peut la modifier. Le club en est propriétaire : son administrateur peut à tout moment la consulter et la télécharger depuis GVV, pour déchiffrer ses sauvegardes et retrouver ses données ailleurs. L'opérateur en conserve aussi une copie hors du serveur, pour que la perte du serveur ne rende pas les sauvegardes illisibles.
* **EF37** : Les sauvegardes faites avant la mise en place du chiffrement restent restaurables.
* **EF44** : Les clés qui chiffrent des données d'un club (secrets de paiement en ligne, accès à l'agenda) appartiennent au club, qu'il ait une ou plusieurs sections. Elles sont incluses dans ses sauvegardes, de sorte qu'une sauvegarde complète restaurée seule, sur n'importe quel serveur, donne un club entièrement fonctionnel, paiement en ligne et synchronisation d'agenda compris. Une simple lecture de la base ne suffit pas à les obtenir. Une sauvegarde faite avant cette évolution est restaurée avec les clés déjà en place.
* **EF45** : Une sauvegarde de la base contient aussi la configuration du club (nom, modules, envoi d'emails, paiement en ligne, agenda…), et la restauration la remet. Ce qui définit le club sur la plateforme (EF14) n'en fait pas partie.

### 6.7 Compatibilité

* **EF32** : Une instance indépendante continue de fonctionner comme aujourd'hui, sans configuration supplémentaire.
* **EF33** : Une sauvegarde faite sur une instance indépendante se restaure sur un club hébergé, et inversement.
* **EF46** : Avant de restaurer une sauvegarde qui provient d'un autre club, ou dont le club d'origine n'est pas identifié, l'administrateur en est averti avec le nom des deux clubs, et la restauration n'a lieu qu'après sa confirmation explicite. La restauration ne modifie toujours que son propre club (EF13).
* **EF34** : La conversion d'une instance indépendante en hébergement commun (CU8) conserve sa base, ses fichiers, son adresse et l'historique de ses sauvegardes hors site. Les sauvegardes hors site existantes sont déplacées à la main par l'opérateur dans le dossier du club, nommé d'après son identifiant.
* **EF38** : Une instance indépendante peut, elle aussi, stocker ses fichiers hors de l'accès web direct, avec la même garantie que EF10. Le passage se fait par une opération serveur (§6.8).

### 6.8 Opérations serveur

* **EF39** : Une version de GVV peut proposer des opérations serveur. Chacune indique précisément ce qu'il faut exécuter, ce qu'elle change et pourquoi, et si elle relève de la sécurité.
* **EF40** : GVV continue de fonctionner normalement tant qu'une opération serveur n'est pas faite, et même si l'administrateur décide de ne jamais la faire.
* **EF41** : Les opérations serveur qui restent à faire sont signalées à l'administrateur d'une instance indépendante dans GVV, et à l'opérateur dans la console et en ligne de commande, jusqu'à ce qu'elles soient faites.
* **EF42** : L'état d'une opération (faite ou non) reflète l'état réel du serveur, y compris après la restauration d'une sauvegarde, le transfert d'un club ou une opération faite à la main.
* **EF43** : Une opération serveur peut être annulée pour revenir à l'état précédent.

## 7. Exigences non fonctionnelles

* **ENF1** : Le choix du club à partir de l'adresse n'introduit pas de délai notable dans les temps de réponse par rapport à une instance indépendante.
* **ENF2** : L'ajout de clubs ne dégrade pas les temps de réponse des clubs existants, tant que les ressources du serveur sont suffisantes. Le nombre de clubs qu'un serveur peut accueillir est documenté.
* **ENF3** : Ajouter un club prend moins d'une heure à l'opérateur, DNS compris.
* **ENF4** : Les tests automatisés vérifient l'isolation entre deux clubs (EF9 à EF16) et l'impossibilité d'accéder à la console avec une session ou un compte de club (EF18).
* **ENF5** : La plateforme ne dépend pas d'un panneau d'hébergement particulier. Hestia Control Panel est la plateforme de référence, et la procédure pour un serveur Linux sans panneau est documentée.

## 8. Contraintes

* Tous les clubs hébergés utilisent la même version de GVV.
* Toutes les adresses des clubs sont servies en HTTPS.
* Tous les clubs d'une plateforme fonctionnent sous un même compte d'hébergement, sauf si un blocage est identifié.
* Les sauvegardes de GVV sont le mécanisme de référence. Les sauvegardes propres au panneau d'hébergement ne sont pas utilisées.
* Les modules de facturation propres à un club font partie du code commun : un nouveau module ou sa modification passe par l'opérateur, comme toute mise à jour de GVV.
* Dans un premier temps, un club hébergé choisit son module de facturation par son nom, comme aujourd'hui. La configuration de la facturation sans programmation ([configuration_facturation_prd.md](configuration_facturation_prd.md)) n'est pas un préalable à l'hébergement commun.
* Chaque club reste responsable de sa politique de gestion des données personnelles et de sa communication auprès de ses membres. L'hébergement commun ne donne pas lieu à un accord de sous-traitance entre l'opérateur et chaque club.

## 9. Hors périmètre

* Un compte utilisateur commun à plusieurs clubs : un membre de deux clubs a un compte dans chacun.
* La facturation de l'hébergement aux clubs et les quotas d'espace disque.
* Le partage de données entre clubs (statistiques communes, annuaire).
* L'auto-inscription des clubs (§10).
* La création et la suppression des bases de données des clubs et de leurs utilisateurs : l'opérateur les fait avec les outils de son serveur (panneau d'hébergement, ou MySQL / MariaDB), quelle que soit la façon dont la base a été créée.

## 10. Évolution envisagée : auto-inscription

À terme, un club pourrait s'inscrire lui-même, payer une participation aux frais et disposer d'un GVV opérationnel sans intervention de l'opérateur. Ce n'est pas demandé pour cette version, mais les choix faits maintenant ne doivent pas l'empêcher :

* l'ajout d'un club doit pouvoir s'exécuter de bout en bout sans étape manuelle, DNS et certificat compris ;
* une demande d'inscription venant du public ne doit jamais donner accès aux moyens de créer ou de supprimer des clubs ;
* il faudra alors traiter : le paiement au profit de l'opérateur, la vérification de l'email du demandeur, la protection contre les abus, les quotas, la suspension et la suppression des clubs qui ne paient pas, l'acceptation des conditions d'utilisation, qui rappellent que chaque club reste responsable de ses données personnelles.

## 11. Questions ouvertes

Aucune. Les questions précédentes sont tranchées :

| Question | Décision | Exigences |
|---|---|---|
| Sauvegardes hors site existantes lors de la conversion d'Abbeville | Déplacées à la main dans le dossier du club. Le club d'origine est un club hébergé comme les autres. | EF34, glossaire |
| Facturation sans programmation préalable à l'hébergement commun | Non : sélection du module PHP par son nom, comme aujourd'hui. | §8 |
| Accord de sous-traitance RGPD avec chaque club | Non : chaque club reste responsable de sa politique. Les sauvegardes sont chiffrées avec une clé par club. | §8, EF35 à EF37 |
| Stockage hors web pour les instances indépendantes | Oui, par une opération serveur facultative. | EF38 à EF43 |
| Restitution d'un club retiré | Remise des sauvegardes, y compris hors site, et de la clé de sauvegarde, suffisantes pour réinstaller une instance indépendante et déchiffrer les données hors de GVV. Le dossier hors site est ensuite supprimé sur confirmation. | EF20, EF31 |
| Premier administrateur d'un nouveau club | Saisi par l'opérateur, comme dans l'installeur. | EF19 |
| Création des bases des clubs | Hors de GVV : l'opérateur crée la base et son utilisateur avec les outils de son serveur, puis indique leurs accès à l'ajout du club. Elle devra être automatisée pour l'auto-inscription (§10). | EF19, EF20 |
| Propriété des clés | Le club est propriétaire de ses clés. Celles qui chiffrent ses données voyagent dans ses sauvegardes ; la clé de sauvegarde reste hors des sauvegardes, consultable et téléchargeable par l'administrateur du club, qui ne peut pas la modifier. | EF36, EF44 |
