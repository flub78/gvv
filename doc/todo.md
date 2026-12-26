# Liste des choses à faire

## Bugs

* [] les big_select pour les gros select (800 comptes) ne fonctionnent pas

## Reste à faire

* [] AJouter une liste des machines sur laquelle les pilotes sont lachés.
  
* [~] Support de la gestion de la maintenance,  
  visite périodique, équipements à potentiel, 
  renouvellement d'assurance, etc.

  A tester en fonction du guide dans doc/users/fr/16_maintenance_aeronefs.md
  
* [] Blocage des réservations sur absence de licence ou visite médicale. Les autres cas sont traités.   
   
* [] Écrans de gestion des listes qui n'en ont pas encore (reliquat de « Unifier la configuration ») : types de vol (tableaux de `program.php`), types d'écriture comptable, types d'alerte.
  
* [] Insérer la liste des documents et qualifications d'un pilote dans sa page membre.
  
* [] Informer le trésorier des renouvellement de cotisation par email

* [] Configuration de la facturation

## Dette technique

* [~] IA revues de code et refactoring
* [] Unifier le style des filtres
* [~] Remplacer les tests qui ne vérifient pas le comportement de GVV. Deux défauts : ils cherchent un texte dans le code source (ils cassent à chaque réorganisation sans détecter de vrai défaut), ou ils recopient le code et testent leur copie (ils restent verts quand le code est faux). Pour chaque test :
  * sans valeur (un fichier, une méthode ou un commentaire existe) : le supprimer, après avoir vérifié qu'un autre test ouvre la page ;
  * déjà couvert, par exemple par Playwright : comparer, compléter si besoin, puis le supprimer ;
  * vraie règle non testée (droits, suppression de données) : écrire un test de comportement, par HTTP (`GvvTestHttp`) ou en appelant le modèle, et vérifier qu'il échoue quand la règle est retirée du code.

  Règle d'ici là : un tel test qui casse lors d'une réorganisation est remplacé, pas satisfait en contournant le code. Dans plusieurs fichiers, seule une partie des tests est concernée. Lots :
  * [x] Lot 1, droits : [x] `MembreAdminAuthorizationTest` ; [x] `ComptaEditAuthorizationTest`, `ComptaAttachmentsAuthorizationTest` et `ComptaExportAuthorizationTest`, réunis dans `ComptaAuthorizationTest` ; [x] liste des tarifs : `TarifsSectionsAuthorizationTest`
  * [~] Lot 2, données et solde : [x] `EcritureAttachmentDeletionTest`, remplacé par `SuppressionEcritureJustificatifsTest` ; [x] `ReservationsBalanceCheckTest`, réécrit par HTTP ; [] vérifier qu'ils échouent quand la règle est retirée, sur une copie isolée du code, de la base et des fichiers (jamais sur gvv.net : sans ses filtres, la suppression toucherait les vrais justificatifs)
  * [~] Lot 3, le reste : [x] `CarnetRouteSmokeTest`, remplacé par `CarnetsRouteTest` ; [x] `TerrainsAjaxCreateTest`, réduit aux traductions, et `TerrainsAjoutRapideTest` ; [x] `ArchivedDocumentsEmailTest`, réduit à l'adresse du titulaire, `ArchivedDocumentsSendTest` et `archived-documents-email.spec.js` ; [x] accès de `MembresFusionTest`, remplacé par `MembresFusionAuthorizationTest` ; [x] `BalanceAccordionSearchTest` et `timeline_smoke_test`, supprimés après compléments Playwright ; [x] `BugFixPayeurSelectorTest`, `VolsAvionCreateAndContinueTest` et `VolsPlaneurCreateAndContinueTest`, remplacés par `SaisieVolsTest` ; [] vérifier qu'ils échouent quand la règle est retirée, sur la copie isolée du lot 2
* [] Rotation des documents archivés et des fichiers joints aux formulaires : la faire passer par POST, comme celle des justificatifs (`data-gvv-post`, `$post_only_methods`), avec un test.
* [] Import OpenFlyers, inutilisé : le retirer ; s'il est conservé, aligner `associations_of/associate` sur `associations_releve/associate`.
* [] Justificatifs remplacés avant la PR 156 : leurs anciens fichiers sont restés sur le disque. Lister les fichiers de `attachments/` qu'aucun enregistrement ne référence, puis les supprimer après vérification de la liste.


## Idées et suggestions

Les idées non décidées sont dans [suggestions.md](suggestions.md).
  
