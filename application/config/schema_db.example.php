<?php
/*
|--------------------------------------------------------------------------
| Base de travail du schéma initial (modèle)
|--------------------------------------------------------------------------
| La commande de génération de install/gvv_init.sql y charge le schéma en
| vigueur, y applique les nouvelles migrations, puis en exporte la structure
| (doc/plans/schema_initial_plan.md). Elle vide cette base à chaque
| génération : ce ne doit jamais être la base de développement.
|
| Préparation, une fois par poste :
|   bin/preparer_base_schema.sh
| crée la base gvv_schema, un utilisateur MySQL qui n'a de droits que sur
| elle, et écrit application/config/schema_db.php (droits 0600, non suivi par
| git) avec un mot de passe tiré au hasard.
|
| À la main : copier ce fichier en application/config/schema_db.php et le
| compléter avec la base et l'utilisateur créés par l'administrateur MySQL.
| Ne jamais committer schema_db.php.
|--------------------------------------------------------------------------
*/

return array(
    'hostname' => 'localhost',
    'username' => 'gvv_schema',
    'password' => '',
    'database' => 'gvv_schema',
);
