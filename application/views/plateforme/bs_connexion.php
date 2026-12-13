<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');
/*
 * Connexion de l'opérateur : mot de passe seul, aucune récupération par
 * email (il se définit sur le serveur).
 *
 * @var array|null $message
 * @var string $jeton
 */
$e = function ($texte) {
    return htmlspecialchars($texte, ENT_QUOTES, 'UTF-8');
};
?>
<div class="row justify-content-center">
    <div class="col-md-6 col-lg-4">
        <h1 class="h4 mb-3"><?= $e($this->lang->line('plateforme_connexion_titre')) ?></h1>
        <?php $this->load->view('plateforme/bs_message', array('message' => $message)); ?>
        <?= form_open('plateforme/connexion', array('id' => 'form_connexion')) ?>
            <input type="hidden" name="jeton" value="<?= $e($jeton) ?>">
            <div class="mb-3">
                <label for="mot_de_passe" class="form-label"><?= $e($this->lang->line('plateforme_mot_de_passe')) ?></label>
                <input type="password" class="form-control" id="mot_de_passe" name="mot_de_passe" autocomplete="current-password" required autofocus>
            </div>
            <button type="submit" class="btn btn-primary w-100"><?= $e($this->lang->line('plateforme_se_connecter')) ?></button>
        <?= form_close() ?>
        <p class="text-muted small mt-3"><?= $e($this->lang->line('plateforme_mdp_aide')) ?></p>
    </div>
</div>
