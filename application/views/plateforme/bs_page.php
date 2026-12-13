<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');
/*
 * Gabarit des pages de la console de la plateforme : autonome, sans menu ni
 * donnée de club (le contexte plateforme ne charge ni session ni
 * authentification de club).
 *
 * @var string $titre
 * @var string $contenu HTML de la page, déjà échappé par sa vue
 * @var bool   $connecte l'opérateur est connecté : bouton de déconnexion
 * @var string $jeton jeton des formulaires de la console
 */
$e = function ($texte) {
    return htmlspecialchars($texte, ENT_QUOTES, 'UTF-8');
};
?><!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= $e($titre) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
    <nav class="navbar navbar-dark bg-dark">
        <div class="container">
            <span class="navbar-brand"><?= $e($this->lang->line('plateforme_titre')) ?></span>
            <?php if ($connecte): ?>
                <?= form_open('plateforme/deconnexion', array('class' => 'd-flex', 'id' => 'form_deconnexion')) ?>
                    <input type="hidden" name="jeton" value="<?= $e($jeton) ?>">
                    <button type="submit" class="btn btn-outline-light btn-sm"><?= $e($this->lang->line('plateforme_deconnexion')) ?></button>
                <?= form_close() ?>
            <?php endif; ?>
        </div>
    </nav>
    <main class="container py-4">
        <?= $contenu ?>
    </main>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
