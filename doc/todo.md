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
* [] Remplacer les tests qui lisent le code source (recherche de texte dans un contrôleur, une vue, une bibliothèque) par des tests de comportement HTTP : ils cassent à chaque réorganisation sans détecter de vrai défaut. Une quinzaine de fichiers, dont `CarnetRouteSmokeTest`, `ReservationsBalanceCheckTest`, `MembreAdminAuthorizationTest`, `TerrainsAjaxCreateTest`, `ComptaEditAuthorizationTest`, `EcritureAttachmentDeletionTest`, `timeline_smoke_test`, `ArchivedDocumentsEmailTest`, `ComptaAttachmentsAuthorizationTest`. Règle d'ici là : un tel test qui casse lors d'une réorganisation est remplacé par un test HTTP, pas satisfait en contournant le code.


## Idées et suggestions

Les idées non décidées sont dans [suggestions.md](suggestions.md).
  
