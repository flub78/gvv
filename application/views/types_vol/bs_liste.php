<!-- VIEW: application/views/types_vol/bs_liste.php -->
<?php
/**
 * Types de vol, par domaine
 *
 * @var array $domaines domaine => types, avec systeme
 * @var array|false $compte_rendu type et texte
 */
?>
<div id="body" class="body container-fluid">
<h3><i class="fas fa-tags text-primary me-2"></i><?= $this->lang->line('types_vol_titre') ?></h3>
<?php if (!empty($compte_rendu)): ?>
<div class="alert alert-<?= $compte_rendu['type'] ?> alert-dismissible fade show" role="alert" id="types-compte-rendu">
    <?= htmlspecialchars($compte_rendu['texte']) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
<?php endif; ?>
<p class="text-muted"><?= $this->lang->line('types_vol_aide') ?></p>
<div class="row g-4">
<?php foreach ($domaines as $domaine => $types): ?>
<div class="col-12 col-xl-6">
    <h5><?= $this->lang->line('types_vol_domaine_' . $domaine) ?></h5>
    <div class="table-responsive">
    <table class="table table-sm table-striped align-middle" id="types-<?= $domaine ?>">
        <thead><tr>
            <th><?= $this->lang->line('types_vol_nom') ?></th>
            <th><?= $this->lang->line('types_vol_abrege') ?></th>
            <th><?= $this->lang->line('types_vol_propose') ?></th>
            <th></th>
        </tr></thead>
        <tbody>
        <?php foreach ($types as $t): ?>
        <tr>
            <td><?= htmlspecialchars($t['nom']) ?></td>
            <td><?= htmlspecialchars($t['abrege']) ?></td>
            <td><?= $this->lang->line($t['actif'] ? 'grilles_ed_oui' : 'grilles_ed_non') ?></td>
            <td class="text-nowrap">
                <a class="btn btn-sm btn-outline-primary" href="<?= site_url('types_vol/edit/' . $t['id']) ?>"><i class="fas fa-edit"></i> <?= $this->lang->line('grilles_modifier') ?></a>
                <?php if ($t['systeme']): ?>
                <span class="text-muted small" title="<?= $this->lang->line('types_vol_systeme_aide') ?>"><i class="fas fa-lock"></i> <?= $this->lang->line('types_vol_systeme') ?></span>
                <?php else: ?>
                <form method="post" class="d-inline border-0 p-0 bg-transparent" action="<?= site_url('types_vol/supprimer/' . $t['id']) ?>" data-confirmer="<?= htmlspecialchars(sprintf($this->lang->line('types_vol_supprimer_question'), $t['nom'])) ?>">
                    <button type="submit" class="btn btn-sm btn-outline-danger"><i class="fas fa-trash"></i> <?= $this->lang->line('grilles_supprimer') ?></button>
                </form>
                <?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <a class="btn btn-primary btn-sm" href="<?= site_url('types_vol/create/' . $domaine) ?>"><i class="fas fa-plus"></i> <?= $this->lang->line('types_vol_ajouter') ?></a>
</div>
<?php endforeach; ?>
</div>
</div>
<?php $this->load->view('grilles_tarifaires/bs_confirmation'); ?>
