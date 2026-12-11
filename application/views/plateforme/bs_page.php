<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');
/*
 * Page de la console de la plateforme : autonome, sans menu ni donnée de club
 * (le contexte plateforme ne charge ni session ni authentification de club).
 *
 * @var string $titre
 * @var string $texte
 */
?><!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= htmlspecialchars($titre, ENT_QUOTES, 'UTF-8') ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
    <nav class="navbar navbar-dark bg-dark">
        <div class="container">
            <span class="navbar-brand"><?= htmlspecialchars($titre, ENT_QUOTES, 'UTF-8') ?></span>
        </div>
    </nav>
    <main class="container py-4">
        <p class="lead"><?= htmlspecialchars($texte, ENT_QUOTES, 'UTF-8') ?></p>
    </main>
</body>
</html>
