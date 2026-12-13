<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');
/*
 * Ajout d'un club. Les mots de passe ne sont jamais représentés.
 *
 * @var array $saisie valeurs déjà saisies, après un refus
 * @var string[] $erreurs causes du refus
 * @var string $jeton
 */
$e = function ($texte) {
    return htmlspecialchars($texte, ENT_QUOTES, 'UTF-8');
};
$v = function ($cle) use ($saisie, $e) {
    return $e(isset($saisie[$cle]) ? $saisie[$cle] : '');
};
$champ = function ($nom, $libelle, $type = 'text', $aide = '', $requis = true, $autocomplete = 'off') use ($e, $v) {
    $valeur = $type === 'password' ? '' : $v($nom);
    return '<div class="mb-3"><label for="' . $nom . '" class="form-label">' . $e($libelle) . '</label>'
        . '<input type="' . $type . '" class="form-control" id="' . $nom . '" name="' . $nom . '" value="' . $valeur . '"'
        . ' autocomplete="' . $autocomplete . '"' . ($requis ? ' required' : '') . '>'
        . ($aide !== '' ? '<div class="form-text">' . $e($aide) . '</div>' : '') . '</div>';
};
$l = function ($cle) {
    return $this->lang->line($cle);
};
?>
<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?= $e(site_url('plateforme')) ?>"><?= $e($l('plateforme_nav_clubs')) ?></a></li>
        <li class="breadcrumb-item active" aria-current="page"><?= $e($l('plateforme_ajout_titre')) ?></li>
    </ol>
</nav>
<h1 class="h4"><?= $e($l('plateforme_ajout_titre')) ?></h1>

<?php if ($erreurs): ?>
    <div class="alert alert-danger alert-dismissible fade show" role="alert" id="message_console">
        <?= $e($l('plateforme_ajout_refus')) ?>
        <ul class="mb-0">
            <?php foreach ($erreurs as $erreur): ?>
                <li><?= $e($erreur) ?></li>
            <?php endforeach; ?>
        </ul>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fermer"></button>
    </div>
<?php endif; ?>

<div class="alert alert-info"><?= $e($l('plateforme_ajout_prealable')) ?></div>

<?= form_open('plateforme/ajout', array('id' => 'form_ajout', 'autocomplete' => 'off')) ?>
    <input type="hidden" name="jeton" value="<?= $e($jeton) ?>">
    <div class="row g-3">
        <div class="col-lg-4">
            <div class="card h-100"><div class="card-header"><?= $e($l('plateforme_ajout_club')) ?></div><div class="card-body">
                <?= $champ('club', $l('plateforme_club_identifiant'), 'text', $l('plateforme_ajout_identifiant_aide')) ?>
                <?= $champ('adresse_principale', $l('plateforme_club_adresse_principale'), 'text', 'https://…/') ?>
                <?= $champ('adresses_secondaires', $l('plateforme_club_adresses_secondaires'), 'text', $l('plateforme_adresses_secondaires_aide'), false) ?>
                <?= $champ('sigle', $l('plateforme_champ_sigle')) ?>
                <?= $champ('nom', $l('plateforme_champ_nom')) ?>
            </div></div>
        </div>
        <div class="col-lg-4">
            <div class="card h-100"><div class="card-header"><?= $e($l('plateforme_ajout_base')) ?></div><div class="card-body">
                <?= $champ('base_serveur', $l('plateforme_champ_serveur'), 'text', 'localhost', false) ?>
                <?= $champ('base_nom', $l('plateforme_champ_base')) ?>
                <?= $champ('base_utilisateur', $l('plateforme_champ_utilisateur')) ?>
                <?= $champ('base_mot_de_passe', $l('plateforme_champ_mdp_base'), 'password', '', true, 'new-password') ?>
            </div></div>
        </div>
        <div class="col-lg-4">
            <div class="card h-100"><div class="card-header"><?= $e($l('plateforme_ajout_admin')) ?></div><div class="card-body">
                <?= $champ('admin_identifiant', $l('plateforme_champ_identifiant_admin')) ?>
                <?= $champ('admin_email', $l('plateforme_champ_email'), 'email') ?>
                <?= $champ('admin_mot_de_passe', $l('plateforme_champ_mdp_admin'), 'password', '', true, 'new-password') ?>
                <?= $champ('admin_confirmation', $l('plateforme_champ_confirmation'), 'password', '', true, 'new-password') ?>
            </div></div>
        </div>
    </div>
    <p class="text-muted small mt-3"><?= $e($l('plateforme_ajout_duree')) ?></p>
    <button type="submit" class="btn btn-primary"><?= $e($l('plateforme_ajouter')) ?></button>
<?= form_close() ?>
