<!-- VIEW: application/views/categories_facturation/bs_formulaire.php -->
<?php
/**
 * Création ou modification d'une catégorie de facturation
 *
 * @var array  $categorie id (0 à la création), nom, actif
 * @var string $erreur    clé du motif de refus, vide sinon
 */
?>
<div id="body" class="body container-fluid">
<p class="mb-2"><a href="<?= site_url('categories_facturation/page') ?>" class="btn btn-outline-primary btn-sm"><i class="fas fa-arrow-left me-1"></i><?= $this->lang->line('cat_fact_retour') ?></a></p>
<h3><?= $this->lang->line($categorie['id'] ? 'cat_fact_modification' : 'cat_fact_creation') ?></h3>
<?php if ($erreur): ?>
<div class="alert alert-danger alert-dismissible fade show" role="alert" id="cat-erreur">
    <?= $this->lang->line('cat_fact_' . $erreur) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
<?php endif; ?>
<form method="post" action="<?= site_url('categories_facturation/enregistrer/' . $categorie['id']) ?>">
    <div class="col-12 col-md-6">
        <label class="form-label" for="cat-nom"><?= $this->lang->line('cat_fact_nom') ?></label>
        <input type="text" class="form-control" name="nom" id="cat-nom" maxlength="64" required value="<?= htmlspecialchars($categorie['nom']) ?>">
    </div>
    <div class="form-check my-3">
        <input type="checkbox" class="form-check-input" name="actif" id="cat-actif" value="1"<?= $categorie['actif'] ? ' checked' : '' ?>>
        <label class="form-check-label" for="cat-actif"><?= $this->lang->line('cat_fact_proposee') ?></label>
        <div class="form-text"><?= $this->lang->line('cat_fact_proposee_aide') ?></div>
    </div>
    <button type="submit" class="btn btn-primary" id="cat-enregistrer"><i class="fas fa-save"></i> <?= $this->lang->line('cat_fact_enregistrer') ?></button>
</form>
</div>
