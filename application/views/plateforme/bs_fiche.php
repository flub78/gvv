<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');
/*
 * Fiche d'un club : déclaration sans secret, désactivation ou réactivation,
 * changement des adresses.
 *
 * @var string $club
 * @var array $declaration déclaration validée (statut, adresse_principale, adresses, base)
 * @var array $saisie adresses présentées dans le formulaire
 * @var array|null $message résultat de la dernière action
 * @var string $jeton
 */
$e = function ($texte) {
    return htmlspecialchars($texte, ENT_QUOTES, 'UTF-8');
};
$actif = $declaration['statut'] === 'actif';
$secondaires = array_slice($declaration['adresses'], 1);
$base = $declaration['base'];
?>
<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?= $e(site_url('plateforme')) ?>"><?= $e($this->lang->line('plateforme_nav_clubs')) ?></a></li>
        <li class="breadcrumb-item active" aria-current="page"><?= $e($club) ?></li>
    </ol>
</nav>
<?php $this->load->view('plateforme/bs_message', array('message' => $message)); ?>

<h1 class="h4" id="fiche_club" data-club="<?= $e($club) ?>"><?= $e(sprintf($this->lang->line('plateforme_fiche_titre'), $club)) ?>
    <span class="badge <?= $actif ? 'bg-success' : 'bg-secondary' ?>" id="statut_club"><?= $e($this->lang->line('plateforme_statut_' . $declaration['statut'])) ?></span></h1>

<div class="card mb-3">
    <div class="card-body">
        <dl class="row mb-0">
            <dt class="col-sm-4"><?= $e($this->lang->line('plateforme_club_adresse_principale')) ?></dt>
            <dd class="col-sm-8"><a href="<?= $e($declaration['adresse_principale']) ?>" target="_blank" rel="noopener noreferrer"><?= $e($declaration['adresse_principale']) ?></a></dd>
            <dt class="col-sm-4"><?= $e($this->lang->line('plateforme_club_adresses_secondaires')) ?></dt>
            <dd class="col-sm-8"><?= $e($secondaires ? implode(', ', $secondaires) : '-') ?></dd>
            <dt class="col-sm-4"><?= $e($this->lang->line('plateforme_club_base')) ?></dt>
            <dd class="col-sm-8 mb-0"><code><?= $e($base['username'] . '@' . $base['hostname'] . '/' . $base['database']) ?></code></dd>
        </dl>
    </div>
</div>

<div class="card mb-3">
    <div class="card-header"><?= $e($this->lang->line('plateforme_club_statut')) ?></div>
    <div class="card-body">
        <p class="text-muted small"><?= $e($this->lang->line($actif ? 'plateforme_desactiver_aide' : 'plateforme_activer_aide')) ?></p>
        <?= form_open('plateforme/changer_statut/' . $club . '/' . ($actif ? 'desactiver' : 'activer'), array('id' => 'form_statut')) ?>
            <input type="hidden" name="jeton" value="<?= $e($jeton) ?>">
            <button type="submit" class="btn <?= $actif ? 'btn-warning' : 'btn-success' ?>"><?= $e($this->lang->line($actif ? 'plateforme_desactiver' : 'plateforme_activer')) ?></button>
        <?= form_close() ?>
    </div>
</div>

<div class="card mb-3">
    <div class="card-header"><?= $e($this->lang->line('plateforme_adresses_titre')) ?></div>
    <div class="card-body">
        <?= form_open('plateforme/changer_adresses/' . $club, array('id' => 'form_adresses')) ?>
            <input type="hidden" name="jeton" value="<?= $e($jeton) ?>">
            <div class="mb-3">
                <label for="adresse_principale" class="form-label"><?= $e($this->lang->line('plateforme_club_adresse_principale')) ?></label>
                <input type="text" class="form-control" id="adresse_principale" name="adresse_principale" value="<?= $e($saisie['adresse_principale']) ?>" required>
            </div>
            <div class="mb-3">
                <label for="adresses_secondaires" class="form-label"><?= $e($this->lang->line('plateforme_club_adresses_secondaires')) ?></label>
                <input type="text" class="form-control" id="adresses_secondaires" name="adresses_secondaires" value="<?= $e($saisie['adresses_secondaires']) ?>">
                <div class="form-text"><?= $e($this->lang->line('plateforme_adresses_secondaires_aide')) ?></div>
            </div>
            <button type="submit" class="btn btn-primary"><?= $e($this->lang->line('plateforme_enregistrer_adresses')) ?></button>
        <?= form_close() ?>
    </div>
</div>

<p class="text-muted small" id="aide_admin"><?= $e(sprintf($this->lang->line('plateforme_admin_aide'), $club)) ?></p>
