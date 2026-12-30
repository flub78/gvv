<?php /** @var array|false $compte_rendu type et clé du texte */ ?>
<?php if (!empty($compte_rendu)): ?>
<div class="alert alert-<?= $compte_rendu['type'] ?> alert-dismissible fade show" role="alert" id="grilles-compte-rendu">
    <?= $this->lang->line($compte_rendu['cle']) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
<?php endif; ?>
