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
* [~] Tests qui lisaient ou recopiaient le code : remplacés par des tests de comportement (voir [done.md](done.md)). Reste :
  * [] Vérifier que les tests des lots 2 et 3 échouent quand la règle est retirée du code, sur une copie isolée du code, de la base et des fichiers (jamais sur gvv.net : sans ses filtres, la suppression toucherait les vrais justificatifs).

  Règle : si un autre test de ce genre casse lors d'une réorganisation, il est remplacé par un test de comportement, pas satisfait en contournant le code.
* [] Rotation des documents archivés et des fichiers joints aux formulaires : la faire passer par POST, comme celle des justificatifs (`data-gvv-post`, `$post_only_methods`), avec un test.
* [] Import OpenFlyers, inutilisé : le retirer ; s'il est conservé, aligner `associations_of/associate` sur `associations_releve/associate`.
* [] Justificatifs remplacés avant la PR 156 : leurs anciens fichiers sont restés sur le disque. Lister les fichiers de `attachments/` qu'aucun enregistrement ne référence, puis les supprimer après vérification de la liste.


## Idées et suggestions

Les idées non décidées sont dans [suggestions.md](suggestions.md).
  
