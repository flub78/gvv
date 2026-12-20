# PRD : Pages statiques

*Statut : brouillon — 2026-12-19*

## 1. Contexte

Les clubs ont besoin de mettre à disposition des contenus rédigés : aide-mémoire d'inscription, consignes de piste, règles de réservation, mode d'emploi d'un écran de GVV, informations pratiques pour les visiteurs. Aujourd'hui, ces contenus vivent hors de GVV (site du club, courriels, documents partagés) ou dans le module « Procédures ».

Le module Procédures a été conçu comme l'amorce d'un moteur de parcours guidés. Ce besoin est désormais couvert par les formulaires. Ce qu'il en reste est utile, une page en markdown avec ses images, mais incomplet :

* une procédure ne peut pas être rattachée au menu ou à un tableau de bord : il faut connaître son adresse ;
* elle ne peut pas être réservée à certains membres, ni ouverte à des visiteurs non connectés ;
* son nom laisse croire à un parcours guidé, ce qu'elle n'est pas.

Ce PRD décrit un module « Pages statiques » qui remplace le module Procédures.

## 2. Objectifs

* Un administrateur du club publie un contenu rédigé sans intervention technique.
* Les membres trouvent ce contenu là où ils le cherchent : dans le menu, sur un tableau de bord ou par la recherche du menu.
* Chaque page n'est visible que par ceux à qui elle est destinée.
* Le contenu d'une page peut être réutilisé ailleurs, ou transféré d'un club à un autre.

## 3. Périmètre

### 3.1 Inclus

* La création, la modification et la suppression de pages en markdown par un administrateur du club.
* Les images jointes à une page et référencées dans son markdown.
* Le rattachement d'une page à des entrées de menu et à des sections de tableau de bord.
* L'accès public ou réservé à certains rôles.
* L'affichage d'une page dans le cadre habituel de GVV.
* La copie du markdown dans le presse-papier, son téléchargement seul, le téléchargement de la page en PDF, et l'export d'une page en archive avec ses images.
* L'import d'une archive exportée, pour créer une page à partir d'une autre, du même club ou d'un autre club.
* La reprise du contenu des procédures existantes, puis le retrait du module Procédures.

### 3.2 Hors périmètre

* Les parcours guidés à plusieurs étapes, couverts par les formulaires.
* Les pages publiques « Règles de confidentialité » et « Conditions d'utilisation », gérées par la configuration.
* L'historique des versions d'une page et la comparaison entre versions.
* La traduction d'une page : une page est rédigée dans une seule langue.
* Les pièces jointes autres que des images (PDF, tableurs) : elles relèvent des documents archivés.

## 4. Parties prenantes

* Administrateurs du club (rôle `club-admin`) : rédigent et publient les pages.
* Membres : consultent les pages qui leur sont destinées.
* Visiteurs non connectés : consultent les pages publiques (futurs membres, passagers de vols de découverte).
* Clubs utilisateurs de GVV, dont ceux en hébergement commun : chaque club a ses propres pages.

## 5. Exigences fonctionnelles

### 5.1 Gestion des pages

* Une page a un titre, un contenu en markdown et un état : brouillon ou publiée. Seule une page publiée est visible des membres et des visiteurs.
* L'administrateur voit la liste des pages avec leur titre, leur état, leur accès et leurs rattachements.
* Il crée, modifie et supprime une page. La suppression demande une confirmation et supprime aussi les images et les rattachements de la page.
* L'éditeur de markdown propose un aperçu du rendu avant l'enregistrement.
* Chaque page a une adresse stable, lisible et partageable, qui ne change pas quand son titre change.

### 5.2 Images

* L'administrateur joint des images à une page et les supprime.
* Le markdown référence une image jointe par son nom de fichier, sans chemin à connaître.
* Une image n'est visible que par ceux qui peuvent voir sa page.
* Le téléversement refuse, avec un message explicite, les fichiers qui ne sont pas des images et ceux qui dépassent la taille autorisée.

### 5.3 Rattachements

* Une page peut être rattachée à zéro, un ou plusieurs emplacements.
* **Menu** : l'administrateur choisit un menu de la barre de menu (Gestion, Membres, Planeurs…) et le libellé de l'entrée.
* **Tableau de bord** : l'administrateur choisit un tableau de bord (Mon espace personnel, Gestion des vols…), la rubrique où placer la carte, son libellé et son icône. Ces cartes se présentent et se gèrent comme les raccourcis de tableau de bord existants.
* Une entrée ou une carte n'apparaît que pour les utilisateurs qui ont accès à la page, et seulement une fois la page publiée.
* Quand l'administrateur choisit un menu qui n'est pas affiché à tous les membres, il en est prévenu.
* Une page sans rattachement reste accessible par son adresse et par la recherche du menu.

### 5.4 Accès

* Une page a l'un de ces trois accès :
  * **publique** : visible par tous, y compris sans être connecté ;
  * **membres connectés** : visible par tout utilisateur connecté ;
  * **réservée** à une liste de rôles.
* Une page réservée est visible par un utilisateur connecté qui a au moins un des rôles choisis, dans n'importe quelle section.
* Un administrateur du club voit toutes les pages, brouillons compris.
* Un visiteur non connecté qui ouvre une page non publique est invité à se connecter, puis arrive sur la page. Un membre connecté sans le rôle requis reçoit un message d'accès refusé explicite.

### 5.5 Affichage

* Une page s'affiche avec la bannière, la barre de menu et le pied de page de GVV.
* Un membre connecté voit son menu habituel. Un visiteur non connecté voit le menu réduit des pages publiques.
* Le markdown est rendu avec les titres, listes, tableaux, liens, images et cases à cocher.
* Le contenu saisi ne peut pas exécuter de script dans le navigateur des lecteurs.
* L'affichage s'adapte aux téléphones.

### 5.6 Réutilisation du contenu

* Un lecteur peut copier le markdown de la page dans le presse-papier par un bouton. Un message confirme la copie.
* Un lecteur peut télécharger le markdown seul, sans les images, quand il n'en a pas besoin.
* Un lecteur peut télécharger la page en PDF, mise en forme comme à l'écran, images comprises, pour l'imprimer ou l'envoyer.
* Un lecteur peut télécharger une archive de la page, contenant son markdown et ses images, que le markdown référence par des chemins relatifs. Ouverte avec un lecteur de markdown, l'archive décompressée affiche la page avec ses images.
* Ces quatre actions sont proposées à tous ceux qui peuvent voir la page.

### 5.7 Import d'une archive

* L'administrateur du club crée une page en important une archive exportée, de son club ou d'un autre.
* La page importée reprend le titre, le markdown et les images de l'archive. Elle est créée à l'état brouillon et réservée aux administrateurs du club, sans rattachement : l'administrateur décide ensuite de son accès et de sa place.
* Une archive invalide (format inconnu, markdown absent, fichier qui n'est pas une image) est refusée avec un message qui en donne la raison, sans rien créer.
* Si une page de même adresse existe déjà, l'import ne l'écrase pas : la page importée reçoit une autre adresse, signalée à l'administrateur.

### 5.8 Reprise des procédures

* Le contenu des procédures existantes (markdown et images) est repris en pages statiques, une page par procédure, à l'état brouillon et réservées aux administrateurs du club, pour que rien ne devienne visible sans décision.
* Le module Procédures disparaît ensuite : écrans, entrées de menu et données. Ses anciennes adresses mènent à la page reprise correspondante.
* La reprise est testée sur la base de test, dont les quatre procédures deviennent quatre pages statiques.

## 6. Exigences non fonctionnelles

* **Multi-clubs** : les pages et les images d'un club ne sont jamais visibles d'un autre club hébergé sur le même serveur.
* **Fichiers** : les images ne sont accessibles qu'en passant par le contrôle d'accès de GVV, jamais par une adresse directe.
* **Sauvegarde** : les pages et leurs images sont incluses dans la sauvegarde du club et restaurées avec elle.
* **Langues** : les écrans de gestion sont traduits en français, anglais et néerlandais.
* **Retour utilisateur** : chaque action (enregistrement, téléversement, suppression, copie, export) affiche son résultat.

## 7. User stories

* En tant qu'administrateur du club, je rédige un aide-mémoire d'inscription illustré et je le place dans le menu Membres, pour que les nouveaux membres le trouvent sans le demander.
* En tant qu'administrateur du club, je réserve les consignes d'instruction aux instructeurs et je les place sur le tableau de bord Formation.
* En tant qu'administrateur du club, je publie les informations pratiques pour les passagers et je donne leur adresse sur le site du club, sans qu'ils aient de compte GVV.
* En tant que membre, je copie une consigne pour la coller dans un message aux autres pilotes.
* En tant qu'administrateur d'un club, je télécharge une page avec ses images pour la proposer à un autre club, dont l'administrateur l'importe.
* En tant que membre, je télécharge le markdown d'une consigne pour le reprendre dans un autre document.
* En tant que membre, je télécharge l'aide-mémoire d'inscription en PDF pour l'imprimer et le remplir à la main.
* En tant que membre sans le rôle requis, je comprends pourquoi je ne peux pas ouvrir une page dont on m'a donné l'adresse.

## 8. Critères de succès

* Les quatre procédures de la base de test sont devenues des pages statiques, avec leur contenu et leurs images.
* Une page rattachée au menu et à un tableau de bord y apparaît pour les utilisateurs autorisés, et pour eux seuls.
* Une page publique s'ouvre sans être connecté ; une page réservée refuse l'accès, avec un message, à un membre sans le rôle requis.
* Une image d'une page réservée n'est pas accessible à un visiteur qui connaît son adresse.
* Le PDF d'une page contient son texte mis en forme et ses images.
* L'archive téléchargée affiche la page avec ses images dans un lecteur de markdown, et son import dans un autre club recrée la même page.
* Plus aucun écran ni entrée de menu ne mentionne les procédures.

## 9. Décisions

* **2026-12-19** — Nouveau module, qui remplace les Procédures, plutôt qu'une évolution des Procédures : le nom « procédure » reste disponible pour les parcours guidés des formulaires.
* **2026-12-19** — Une page publique vue par un membre connecté garde son menu habituel ; un visiteur voit le menu réduit.
* **2026-12-19** — L'accès réservé porte sur des rôles, quelle que soit la section où l'utilisateur les détient.
* **2026-12-19** — Réutilisation du contenu par copie du markdown, téléchargement du markdown seul, téléchargement en PDF et archive avec images.
* **2026-12-19** — Import d'une archive inclus : c'est le moyen de transférer une page d'un club à un autre.
* **2026-12-19** — Les cartes de tableau de bord des pages se comportent comme les raccourcis de tableau de bord existants.
* **2026-12-19** — Trois accès : public, membres connectés, rôles choisis.
