<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');
/*
 * Fiche d'un club : déclaration sans secret, désactivation ou réactivation,
 * changement des adresses, réinitialisation de la base, retrait.
 *
 * @var string $club
 * @var array $declaration déclaration validée (statut, adresse_principale, adresses, base)
 * @var array $saisie adresses présentées dans le formulaire
 * @var array|null $message résultat de la dernière action
 * @var array[] $remises archives de remise du club (Retrait_club::archives())
 * @var array $saisie_reinitialisation administrateur d'une réinitialisation
 *      refusée (admin_identifiant, admin_email), à représenter
 * @var string $jeton
 */
$e = function ($texte) {
    return htmlspecialchars($texte, ENT_QUOTES, 'UTF-8');
};
$actif = $declaration['statut'] === 'actif';
$secondaires = array_slice($declaration['adresses'], 1);
$base = $declaration['base'];
$reinit = isset($saisie_reinitialisation) ? $saisie_reinitialisation : array();
$valeur = function ($cle) use ($reinit, $e) {
    return isset($reinit[$cle]) ? $e($reinit[$cle]) : '';
};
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

<div class="card mb-3 border-danger" id="reinitialisation_club">
    <div class="card-header text-danger"><?= $e($this->lang->line('plateforme_reinitialisation_titre')) ?></div>
    <div class="card-body">
        <p class="small"><?= $e($this->lang->line('plateforme_reinitialisation_aide')) ?></p>
        <?= form_open('plateforme/reinitialiser_club/' . $club, array('id' => 'form_reinitialiser_club', 'autocomplete' => 'off')) ?>
            <input type="hidden" name="jeton" value="<?= $e($jeton) ?>">
            <div class="row g-2">
                <div class="col-sm-6">
                    <label for="reinit_admin_identifiant" class="form-label"><?= $e($this->lang->line('plateforme_champ_identifiant_admin')) ?></label>
                    <input type="text" class="form-control" id="reinit_admin_identifiant" name="admin_identifiant" value="<?= $valeur('admin_identifiant') ?>" required>
                </div>
                <div class="col-sm-6">
                    <label for="reinit_admin_email" class="form-label"><?= $e($this->lang->line('plateforme_champ_email')) ?></label>
                    <input type="email" class="form-control" id="reinit_admin_email" name="admin_email" value="<?= $valeur('admin_email') ?>" required>
                </div>
                <div class="col-sm-6">
                    <label for="reinit_admin_mot_de_passe" class="form-label"><?= $e($this->lang->line('plateforme_champ_mdp_admin')) ?></label>
                    <input type="password" class="form-control" id="reinit_admin_mot_de_passe" name="admin_mot_de_passe" autocomplete="new-password" required>
                </div>
                <div class="col-sm-6">
                    <label for="reinit_admin_confirmation" class="form-label"><?= $e($this->lang->line('plateforme_champ_confirmation')) ?></label>
                    <input type="password" class="form-control" id="reinit_admin_confirmation" name="admin_confirmation" autocomplete="new-password" required>
                </div>
                <div class="col-sm-6">
                    <label for="reinit_confirmation" class="form-label"><?= $e($this->lang->line('plateforme_supprimer_confirmation')) ?></label>
                    <input type="text" class="form-control" id="reinit_confirmation" name="confirmation" required>
                </div>
                <div class="col-sm-6 d-flex align-items-end">
                    <button type="submit" class="btn btn-danger"><?= $e($this->lang->line('plateforme_reinitialiser_club')) ?></button>
                </div>
            </div>
        <?= form_close() ?>
    </div>
</div>

<div class="card mb-3 border-danger" id="retrait_club">
    <div class="card-header text-danger"><?= $e($this->lang->line('plateforme_retrait_titre')) ?></div>
    <div class="card-body">
        <p class="small"><?= $e($this->lang->line('plateforme_retrait_aide')) ?></p>
        <?= form_open('plateforme/preparer_retrait/' . $club, array('id' => 'form_preparer_retrait')) ?>
            <input type="hidden" name="jeton" value="<?= $e($jeton) ?>">
            <p class="text-muted small mb-2"><?= $e($this->lang->line('plateforme_preparer_aide')) ?></p>
            <button type="submit" class="btn btn-outline-danger"><?= $e($this->lang->line('plateforme_preparer_retrait')) ?></button>
        <?= form_close() ?>

        <?php if ($remises): ?>
            <?php $this->load->view('plateforme/bs_remises', array('remises' => $remises, 'avec_club' => false)); ?>
            <?php if (!$actif): ?>
                <?= form_open('plateforme/supprimer_club/' . $club, array('id' => 'form_supprimer_club', 'class' => 'mt-3')) ?>
                    <input type="hidden" name="jeton" value="<?= $e($jeton) ?>">
                    <p class="text-muted small"><?= $e($this->lang->line('plateforme_supprimer_aide')) ?></p>
                    <div class="row g-2 align-items-end">
                        <div class="col-sm-6">
                            <label for="confirmation" class="form-label"><?= $e($this->lang->line('plateforme_supprimer_confirmation')) ?></label>
                            <input type="text" class="form-control" id="confirmation" name="confirmation" autocomplete="off" required>
                        </div>
                        <div class="col-sm-6">
                            <button type="submit" class="btn btn-danger"><?= $e($this->lang->line('plateforme_supprimer_club')) ?></button>
                        </div>
                    </div>
                <?= form_close() ?>
            <?php endif; ?>
        <?php else: ?>
            <p class="text-muted small mt-3 mb-0" id="suppression_impossible"><?= $e($this->lang->line('plateforme_supprimer_impossible')) ?></p>
        <?php endif; ?>
    </div>
</div>

<p class="text-muted small" id="aide_admin"><?= $e(sprintf($this->lang->line('plateforme_admin_aide'), $club)) ?></p>
