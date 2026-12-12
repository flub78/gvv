<?php
/*
|--------------------------------------------------------------------------
| Club de test de l'hébergement commun (tests de l'ajout d'un club)
|--------------------------------------------------------------------------
|
| Modèle de application/config/club_test.php, propre au poste de
| développement et jamais commité. Sans ce fichier, les tests qui ajoutent un
| club pour de bon sont ignorés.
|
| À préparer une fois, avec un compte d'administration MySQL / MariaDB :
|   CREATE DATABASE gvv_test_ajout CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
|   CREATE USER 'gvv_test_ajout'@'localhost' IDENTIFIED BY '<mot de passe>';
|   GRANT ALL PRIVILEGES ON gvv_test_ajout.* TO 'gvv_test_ajout'@'localhost';
| La base doit rester vide entre deux tests : chaque test la vide à la fin.
|
| L'adresse est servie par le site des clubs (alias Apache, /etc/hosts),
| comme essai.gvv.net, et n'est celle d'aucun club déclaré.
*/
return array(
    'adresse' => 'http://ajout.gvv.net/',
    'base' => array(
        'hostname' => 'localhost',
        'username' => 'gvv_test_ajout',
        'password' => '',
        'database' => 'gvv_test_ajout',
    ),
);
