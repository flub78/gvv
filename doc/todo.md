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
  
* [] Informer le trésorier des renouvellement de cotisation par email


## Dette technique

* [~] IA revues de code et refactoring
* [] Import OpenFlyers, inutilisé : le retirer ; s'il est conservé, aligner `associations_of/associate` sur `associations_releve/associate`.
* [] Justificatifs d'Abbeville : effacer `backups/nettoyage_justificatifs/` sur le serveur (37 fichiers mis de côté le 2 janvier 2027, avec des données personnelles), une fois confirmé par le trésorier que rien ne manque. À faire début février 2027.
* [] Justificatifs des autres clubs : rechercher les fichiers sans enregistrement dans `attachments/` et les dépôts abandonnés dans `attachments/temp/`, comme à Abbeville.


## Idées et suggestions

Les idées non décidées sont dans [suggestions.md](suggestions.md).
  
