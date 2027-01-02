## Fait récemment

* [x] Tests qui lisaient ou recopiaient le code, remplacés par des tests de comportement (HTTP, modèle ou Playwright)
  * [x] Lot 1, droits : `MembreAdminAuthorizationTest`, `ComptaAuthorizationTest`, `TarifsSectionsAuthorizationTest`
  * [x] Lot 2, données et solde : `SuppressionEcritureJustificatifsTest`, `ReservationsBalanceCheckTest`
  * [x] Lot 3, le reste : `SaisieVolsTest`, `TerrainsAjoutRapideTest`, `CarnetsRouteTest`, `MembresFusionAuthorizationTest`, `ArchivedDocumentsSendTest`, et côté Playwright `archived-documents-email`, recherche dans la balance et clic sur une réservation du planning
  * [x] Vérification des lots 2 et 3 : les tests échouent quand la règle qu'ils protègent est retirée du code (pour les deux règles des terrains protégées deux fois, quand les deux protections le sont) ; deux tests renforcés (`ReservationsBalanceCheckTest`, deux tiers du temps réservé ; `SaisieVolsTest`, payeur d'une autre section)
* [x] Vols avion : « Créer et faire une autre saisie » reprend la date du vol précédent
* [x] Vols planeur : la saisie part du dernier vol de l'année en cours, et non toutes années confondues
* [x] Lot sécurité des cookies (PR #119)
  * [x] Cookie de session `Secure` (en HTTPS) et `HttpOnly` ; jeton CSRF `Secure`, resté lisible par le script
  * [x] Clé `encryption_key` : valeur d'exemple publique retirée de `config.example.php`, clé générée par l'assistant d'installation, alerte aux administrateurs tant qu'un serveur utilise encore l'ancienne valeur
* [x] Synchronisation des réservations avec Google Agenda (PRD `doc/prds/synchronisation_agenda_google_reservations_prd.md`, guide `doc/users/fr/14_rappels_reservations.md` §8) — recette avec un vrai compte Google restant à faire
  * [x] Un seul point d'écriture des réservations : les rappels partent aussi après un glisser-déposer
* [x] Unifier la configuration globale de l'application : page Configuration à onglets (PRD `doc/prds/configuration_unifiee_prd.md`, guide `doc/users/fr/21_configuration.md`)
  * [x] Gestion des emails (onglet Messagerie)
  * [x] Gestion des documents (onglet Documents et cartes)
  * [x] Gestion des vols de découverte (onglet Vols de découverte)
  * [x] Tarifs et produits, types de qualification, types de documents, types de maintenance : accès depuis l'onglet Référentiels
* [x] Vérifier les exports pdf/csv des comptes
  * Testé sur Échéance pret ULM, OK en local, OK Chez Ionos, CSV et PDF
  * Testé sur compte client Ionos, OK CSV et PDF
* [x] Correction du téléchargement des photos                                  
* [x] Documentation de la sauvegarde automatique            
* [x] Vue des photos dans la fiche membre            
* [x] Analyse et documentation du mécanisme de sauvegarde automatique
* [x] Support des attachments                                  5j
* [x] Les écritures devraient accepter les dates en 1/1/2025
* [x] Les écritures devraient accepter les montants avec virgule comme séparateur
* [x] Retour vers le compte emploi après passage des écritures
* [x] Les heures de début et de fin ne sont pas rechargés sur les vols avion
* [x] avec créer et continuer, afficher le message dans la page plutôt que comme popup, Les popups doivent être réservés pour les demandes de confirmation ou action utilisateur 
* [x] correction du nombre d'éléments du bandeau bas des journaux lors de la selection d'une section
* [x] "A propos" ne fonctionne plus en production HTTP ERROR 500
* [x] Le sélecteur de compte n'est pas filtré par section..
* [x] Ne pas créer deux comptes 411 depuis la section générale
* [x] Verifier la synchro HEVA
* [x] Vérifier qu'il n'y a pas d'écriture entre deux sections dans la validation
* [x] bilan et clôture par section
  * [x] bilan par section
  * [x] clôture par section
* [x] Vue compte, autoriser les vues sur plusieurs années
* [x] Tableau de bord comptable
* [x] En mode édition d'écritures les comptes ne sont pas filtrés par section
* [x] Supprimer les choix par défaut pour les écritures
* [x] Écriture spéciale de remise de liquide en banque
* [x] Prise en compte des comptes de caisse dans le bilan
* [x] Fixer la date de gel par section
* [x] Gestion des prêts dans le bilan
* [x] Réactiver les tris par colonnes dans les datatable
* [x] utiliser les accordéons bootstrap sur la vue compte pilote
* [x] Supprimer watir
* [x] emails des vols de découverte

* [x] synchro avec OpenFlyer
  * [] Vérifier les pages de retour des associations
  * [x] Filtrer les associations par sections
  * [x] Mécanisme d'association des comptes de soldes 
  * [x] Import des soldes
  * [x] Vérification des soldes
  * [x] import des écritures
  * [x] Annulation des imports
  * [x] prendre la date en compte pour l'import des soldes
  * [x] Openflyers fusionner import et vérification des soldes
  * [x] OpenFlyers afficher les vols non existant dans les imports OF
* [x] Export CSV du tableau de bord
* [x] Gérer les suggestions de saisie par section
* [x] Pb de parseur des opérations en cas de flux à plus de deux comptes
* [x] La comparaison des soldes incite à des initialisations multiples incorrectes
* [x] Problèmes de CSS avec les boutons du calendrier et ceux des sélecteurs de date
* [x] Plus d'affichage des petites flèches quand le tri par colone est actif
* [x] Comparaison des soldes, recharger la date en cas d'erreur fichier non sélectionné
* [x] Vérifier le cadrage à droite pour tous les chiffres, 
  * grand journal, montants
  * Ventes, cadrer Produit à gauche
* [x] supprimer les textes orientés planeur dans les pages
* [x] Rapprochements bancaires
  
* [x] Compléter les exports CSV/PDF manquants

  - [x] application/views/plan_comptable/bs_tableView.php
  - [x] application/views/planeur/bs_tableView.php
  - [x] application/views/avion/bs_tableView.php
  - [x] application/views/sections/bs_tableView.php

  - application/views/attachments/bs_tableView.php
  - application/views/associations_ecriture/bs_tableView.php
  - application/views/associations_releve/bs_tableView.php
  - application/views/categorie/bs_tableView.php
  - application/views/historique/bs_tableView.php
  - application/views/licences/bs_tableView.php
  - application/views/pompes/bs_tableView.php
  - application/views/tarifs/bs_tableView.php
  - application/views/user_roles_per_section/bs_tableView.php
  - application/views/event/bs_tableView.php
  - application/views/achats/bs_tableView.php

* [x] gestion des vols de découverte
  * [x] Fonctionnalité minimum
  * [x] filtre
  * [x] présentation par année
  * [x] export CSV et Pdf

* [x] Les attachements devraient-être listé par section et par années
* [x] Gérer la configuration dans la base.
* [x] Sauvegarde/restauration des medias et attachements (optimisé mémoire)

* [x] Quand un trésorier saisie une écriture à partir du menu Écritures, il a le choix entre Recette, Règlement par pilote, Dépenses, etc. Dans chaque cas, il y a présélection des comptes possibles. Mais quand la saisie est rejetée suite à une erreur de validation, il n'y a plus de présélection et l'utilisateur peut choisir n'importe quel compte en emploi et resource. Cela va à l'encontre de la volonté de guider l'utilisateur.

* [x] Attachements lors de la création d'écriture (plan OK)
  * [x] tester les téléchargements avec espace (upload->do_upload)
  * [x] compression des attachements
  * [x] tester upload photo

* [x] Supporter des comptes masqués
  [x] créer une migration pour ajouter un champ boolean dans comptes "masked" 
  [x]  modifier le formulaire et le modèle pour pouvoir le modifier. Il n'est possible de masquer un compte que quand son solde est à 0.
  [x] Modifier le filtre dans comptes/detail pour afficher tous les comptes, les comptes non masqués et les comptes masqués. Le défaut est d'afficher les comptes non masqués.
  [x] Modifier les sélecteurs de comptes pour que les comptes masqués ne soient plus visible

  * [x] **la page après changement de la checkbox gel est incorrecte**

* [x] Support du markdown
* [x] Images de configuration
* [x] Vérifier les photos des membres sur le site déployé
* [x] Amélioration de la gestion des licences
  * [x] Vérifier la création et la mise à jour des licences
  * [x] Ajouter des tests pour la gestion des licences
  * [x] Améliorer l'interface utilisateur pour la gestion des licences
* [x] Le rechargement d'un vol avion ne recharge pas les heures de début et de fin (faux positif du à une corruption des heurs de début et de fin qui c'étaient retrouvées hors norme)

* [x] Gestionnaire de liste d'adresse email.
  * [x] import de fichiers
  * [x] tester export TXT/MD
  * [x] ajouter toutes les adresses email d'un membre dans la liste d'email
  * [x] La gestion des listes devrait passer de membre à gestion
  * [x] Prévisualisation, il y a un ascenseur, pas de raison de limiter la liste à 20 éléments
  * [x] Tester le découpage

* [x] quand on essaye de visualiser un compte d'une autre section on arrive sur la vieille page de la balance.
  * choisir un compte dans une section http://gvv.net/compta/journal_compte/37
  * changer de section
  * rappeler l'URL
* [x] Balance, mise à jour des sous-totaux en cas de filtrage.
* [x] Cotisations permettre de voir les cotisations de l'année prochaine (2026)
* [x] Le mécanisme de pilotes qui volent sur le compte d'autres pilote ne fonctionne pas avec les sections. La recherche du compte cible ne prend pas les sections en compte.
* [x] retour à la balance hiérarchique après la suppression d'un compte
* [x] suppression de compte depuis la balance,il manque le message de confirmation
* [x] Comptes > 400 lignes, passer aux datatable serveur side.
* [x] Ajout d'une date de validité aux vols de découvertes. 
* [x] **Déconnexion intempestive**  (plus de plaintes depuis le changement des paramètres de timeout dans le php.ini du serveur)
* [x] problème d'alignement sur la page résultats, les chiffres devraient être alignés à droite.
* [x] Création d'une vue planche ULM ()
* [x] Mes vols Avion/ULM
* [x] Gestion des fiches de progressions
* [x] archived_documents. Quand le fichier n'existe pas, on affiche un message d'erreur dans la première colonne qui est remplacé par un icône de warning. Après plusieurs tentative, claude code a fait un patch pour remplacer le contenu et contraindre la largeur de la colonne. Il faudrait identifier la cause racine et ne pas envoyer la chaîne pour la remplacer après.
* [x] Définir un aérodrome par défaut dans les paramètres de configuration, et l'utiliser pour les réservations et les vols de découverte. Cela permettra d'éviter les erreurs de saisie et de simplifier le processus de réservation. 
* [x] supprimer la configuration des emails dans la base de données.

* [x] Ajout de vues semaines et mois aux réservations
* [x] Ajout de séance de formation théoriques sans vol.
* [x] Gestion des visites médicales (à travers la validité des documents)
* [x] Reservation des avions                                  10j (plan OK)

* [x] basculer à tfpdf pour les exports PDF
* [x] Affichage des listing des comptes. Quand il y a plus de 400 écritures, on bascule sur le mode de pagination de codeigniter. Il faudrait utiliser le mode datatable partout. Et supprimer le code relatif à la pagination CodeIgniter.
* [x] Corriger les tests qui ne passent pas
* [x] Redéployer un serveur CI/CD fonctionnel
* [x] Supprimer les vues non bootstrap
* [x] Vérifier que toutes les opérations CRUD sont loggèes
* [x] Améliorer les vues saisies des vols (avion, planeur)

* [x] Paiements en ligne                                       10j (PRD OK)

* [x] Rapprochement, lors des rapprochements, au lieu de considérer rapprochés les écritures qui ont une entrée de rapprochement, il faudrait aussi vérifier qu'elle pointe sur une écriture existante. Et sinon supprimer l'écriture de rapprochement.
* [x] Si il n'y a pas de sections avec des ventes de vol de découverte, la page doit être informative
* [x]Supprimer la date du jour par défaut dans les écritures
* [x] Les trésoriers doivent avoir accès à l'option toutes.
* [x] Supprimer l'ancienne vue du bilan
* [x] **la page de retour après une modification des écritures est discutable**
* [x] Vérifier ou sont placées les unités sur la timeline de réservation
* [x] Timeout, il faut mieux déconnecter. 
* [x] Des utilisateurs arrivent à générer deux vols de découvertes, pourquoi ?
* [x]violation du principe qu'un membre ne devrait voir dans les menus que les actions qui lui sont permises... pman sur config
* [x] comptes/resultat_par_sections, essayer d'optimiser le nombre de requêtes SQL, c'est très lent quand on a beaucoup de sections et de comptes.
* [x] Sur créer et continuer, ne pas garder les montants, libellés et numéro de pièce. Discutable, c'est pratique quand on fait des ajustements comptables.
* [x] Le gel/dégel des écritures ne retourne pas exactement sur l'endroit ou était l'utilisateur, il faudrait faire mieux.

* [x] Afficher une marque sur les écritures rapprochés.
* [x] Simplifier le workflow de vente de vol de découverte
* [x] Simplifier le workflow des briefings passagers avec le QRCode 
* [x] On perd l'occasion sur les vols de découverte
* [x] Droits partiels d'affectation de rôles pour le CA.

* [x] Quand on saisie un vol planeur en DC, puis qu'on utilise créer et continuer, et qu'on essaye de saisir un vol monoplace, la checkbox DC est masquée mais toujours active et on se retrouve avec un vol monoplace en DC. Il faut désactiver la checkbox DC quand on passe en monoplace.

* [x] Ajouter un bouton "Aujourd'hui" a coté des datepicker de saisie des vols.

* [x] Ajuster les marges des cartes de membre

* [x] Interdire les réservations pour les gens qui ne sont pas à jour de leurs cotisations et qui n'ont pas le crédit suffisant sur leur compte.

* [x] Ajout des types vol de découverte et vol propriétaire dans les réservations. et types VLD.

* [x] Forcer la saisie d'un numéro de vol de découverte pour les vols de découverte.

* [x] Test approfondi gestion des vols avion et ULM.

* [x] il faudrait afficher un asterix rouge à côté des champs obligatoires dans les formulaires.

* [x] Quand une opération pointe sur un compte masqué, il faut montrer le compte.

* [x] Ajout des contrôle de compétence des pilotes VLD et REP dans les types de séance

* [x] Les briefings passagers doivent mettre à jour la date des vols de découverte. ✓ Implémenté via `create_briefing_and_update_date_vol()` dans `archived_documents_model.php`. Test: `BriefingDateVolUpdateTest`.

* [x] Vérifier/completer la validation des vols avion, pilote en vol, machine en vol, etc

* [x] Masses maximales pour la réservation de VI

* [x] Corriger les tests playwrights 100% le 14/06/2026

* [x] Ajout d'un calendrier des échéances

* [x] Ajouter un mode remise en vol. Le supplément DC n'est pas facturé.

* [x] ajout autonomie pour limiter la durée des vols et les séances de formation en vol

* [x] Searchbox datatable sur les paiements HelloAsso

* [x] Ajouter une page de recherche des trous dans les vols, cette page affiche tous les cas ou l'horamètre de début ne correspond pas à l'horamètre de fin du vol précédent. Cette page permet de corriger les vols manquants.

* [x] export csv et pdf des relances. 

* [x] remplacement de l'actif/inactif global par un actif/inactif par section, pour permettre à un pilote d'être actif dans une section et inactif dans une autre. Renommage auto_planchiste réservation.

* [x] Rappel des réservations par email pour le pilote et l'instructeur.

* [x] Rappels de réservation, cumuler les rappels de réservation dans un seul message.

* [x] Génération des certificats de formation et de pilotes VD.

* [x] Gestion de l'inscription, y compris les autorisations parentales (wip). Ce sont essentiellement des création de formulaires.

* [x] Formulaires externes. 

* [x] Passer à php8, c'est fait, à déployer

* [x] vols planeur, les vols sont créés même en cas d'erreur sur la facturation (tarif manquant)
  - à vérifier aussi sur les vols avions

* [x] Supprimer les anciens modes de validation de formulaires

* [x] Vérification des traductions

* [x] Support des messages du jour, qui pourront inclure les alarmes.

* [x] Gérer le contexte des filtres par page.

* [x] Refactoring split produits et tarifs.

* [x] Type de vol solo supervisé.

* [x] Approbation de documents
  
* [x] Mettre en place un mécanisme d'export des sauvegardes automatiques vers une autre machine.

* [x] Corriger les rapports de formation.

* [x] Page archived_documents/view/154 est-il possible de modifier le lien pour afficher les documents archivés d'un autre pilote? Faire une étude globale sur les vulnérabilités.

* [x] Vérifier les problèmes de page qui s'affichent mal sur smartphone.

* [x] identifier s'il y a des tests qui créent des fichiers sans les nettoyer. 
  
* [x] Permettre les réservations sur plusieurs jours.

* [x] Configuration des vols de découverte comme les cartes de membres. Éditeur de bon de vol de découverte, avec des champs configurables, et génération d'un pdf à partir d'un template. Support des vols de découverte pour tous les clubs.

* [x] Utiliser les flexbox plutôt que les tableaux. [Vues non responsives](./reviews/non_responsive_views.md)

* [x] Verifier qu'il n'y a plus d'erreurs dans les logs pendant les tests phpunit et playwright.

* [x] Supprimer les warnings en mode développement
    passer en mode development, essayer toutes les vues, vérifier les erreurs php à l'écran
    corriger les erreurs.

* [x] Vérifier qu'il existe une écriture guidée pour tous les types d'écriture déjà passé dans GVV.

* [x] Définir une charte graphique et l'appliquer partout
* [x] Unifier les erreurs de validation

* [x] Message d'erreur de validation, les mettre dans un container qu'on peut fermer comme c'est fait dans la gestion des listes d'email. Unifier l'interface utilisateur des messages d'erreur.

* [x] Ajout de vrais export excel en sus des csv.
* [x] avoir un bouton pour inverser les comptes dans une écriture comptable

* [x] Alarmes par email sur les échéances à venir (visite médicale, licence, etc)

* [x] déplacer les répertoire de travail ailleurs que dans l'arborescence servie par apache.

* [x] Je n'arrive pas à activer ULM et planeur dans la section Club de CPTA. Erreur: 1366 Incorrect integer value: '' for column `gvv_cpta`.`sections`.`ordre_affichage` at row 1
  Corrigé par la PR 134 (un nombre entier facultatif laissé vide est enregistré sans valeur), test `FormulaireChampVideTest`.

* [x] mettre les images de la bannière dans la configuration des clubs.

* [x] Automatiser le déploiement pour héberger des clubs multiple dans des sous-domaines.

* [x] Déplacer les cartes Correction des données club vers Administration système.

* [x] Blocage des réservations. Si le pilote n'a pas volé depuis 120 jours, il doit indiquer un instructeur (qui recevra un rappel de réservation). Prévoir de pouvoir dispenser certain membres qui volent ailleurs de ce contrôle.

* [x] Nettoyage des erreurs et des warning dans les logs

* [x] Unifier le style des filtres (OpenFlyers, inutilisé, laissé de côté).

* [x] Configuration de la facturation

* [x] Justificatifs perdus ou laissés sur le disque (Abbeville, 2 janvier 2027)
  * [x] Envoi de plusieurs justificatifs pendant la saisie d'une écriture : plus aucun fichier perdu (PR 193, déployée).
  * [x] Justificatif 154 réparé ; quatre pièces perdues rattachées à leurs écritures (38671, 41191, 38958, 42229).
  * [x] 37 fichiers inutiles mis de côté : 8 sans enregistrement, 25 dépôts abandonnés, 4 vignettes sans source.
