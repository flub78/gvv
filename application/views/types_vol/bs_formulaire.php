<!-- VIEW: application/views/types_vol/bs_formulaire.php -->
<?php
/**
 * Création ou modification d'un type de vol
 *
 * @var array  $type   id (0 à la création), domaine, nom, abrege, actif
 * @var string $erreur clé du motif de refus, vide sinon
 */
?>
<div id="body" class="body container-fluid">
<p class="mb-2"><a href="<?= site_url('types_vol/page') ?>" class="btn btn-outline-primary btn-sm"><i class="fas fa-arrow-left me-1"></i><?= $this->lang->line('types_vol_retour') ?></a></p>
<h3><?= $this->lang->line($type['id'] ? 'types_vol_modification' : 'types_vol_creation') ?> —
    <?= $this->lang->line('types_vol_domaine_' . $type['domaine']) ?></h3>
<?php if ($erreur): ?>
<div class="alert alert-danger alert-dismissible fade show" role="alert" id="types-erreur">
    <?= $this->lang->line('types_vol_' . $erreur) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
<?php endif; ?>
<form method="post" id="types-form" action="<?= site_url('types_vol/enregistrer/' . $type['id']) ?>">
    <input type="hidden" name="domaine" value="<?= $type['domaine'] ?>">
    <div class="row g-2">
        <div class="col-12 col-md-6">
            <label class="form-label" for="types-nom"><?= $this->lang->line('types_vol_nom') ?></label>
            <input type="text" class="form-control" name="nom" id="types-nom" maxlength="64" required value="<?= htmlspecialchars($type['nom']) ?>">
        </div>
        <div class="col-12 col-md-3">
            <label class="form-label" for="types-abrege"><?= $this->lang->line('types_vol_abrege') ?></label>
            <input type="text" class="form-control" name="abrege" id="types-abrege" maxlength="10" required value="<?= htmlspecialchars($type['abrege']) ?>">
            <div class="form-text"><?= $this->lang->line('types_vol_abrege_aide') ?></div>
        </div>
    </div>
    <div class="form-check my-3">
        <input type="checkbox" class="form-check-input" name="actif" id="types-actif" value="1"<?= $type['actif'] ? ' checked' : '' ?>>
        <label class="form-check-label" for="types-actif"><?= $this->lang->line('types_vol_propose') ?></label>
        <div class="form-text"><?= $this->lang->line('types_vol_propose_aide') ?></div>
    </div>
    <button type="submit" class="btn btn-primary" id="types-enregistrer"><i class="fas fa-save"></i> <?= $this->lang->line('types_vol_enregistrer') ?></button>
</form>
</div>
