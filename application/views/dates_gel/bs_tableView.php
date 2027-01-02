<!-- VIEW: application/views/dates_gel/bs_tableView.php -->
<?php
$this->load->view('bs_header');
$this->load->view('bs_menu');
$this->load->view('bs_banner');
$t = function ($cle) {
    return texte_html($this->lang->line($cle));
};
?>
<div id="body" class="body container-fluid">
<h3><?= $t('db_title_freeze_date_edit') ?></h3>
<p class="text-muted"><?= $t('gvv_gel_section') ?> : <strong><?= texte_html($active_section['nom']) ?></strong></p>
<?= render_flash($this->session) ?>
<div class="mb-3">
    <a href="<?= controller_url('dates_gel/create') ?>" class="btn btn-sm btn-success">
        <i class="fas fa-plus" aria-hidden="true"></i> <?= $t('gvv_gel_ajouter') ?></a>
    <a href="<?= controller_url('comptes/historique_clotures') ?>" class="btn btn-sm btn-secondary">
        <?= $t('gvv_cloture_historique') ?></a>
</div>
<?php if (!$gels): ?>
<div class="alert alert-info"><?= $t('gvv_gel_aucune') ?></div>
<?php else: ?>
<div class="table-responsive">
<table class="table table-striped" id="dates-gel">
    <thead><tr>
        <th></th>
        <th><?= $t('gvv_gel_date') ?></th>
        <th><?= $t('gvv_gel_description') ?></th>
        <th class="text-end"><?= $t('gvv_gel_ecritures') ?></th>
    </tr></thead>
    <tbody>
    <?php foreach ($gels as $rang => $g): ?>
        <tr>
            <td class="text-nowrap"><?php if ($rang === 0 && $g['ecritures']): ?>
                <a class="btn btn-sm btn-danger" href="<?= controller_url('comptes/decloture') ?>"><?= $t('gvv_cloture_rouvrir') ?></a>
            <?php elseif ($rang === 0): ?>
                <a class="btn btn-sm btn-primary" href="<?= controller_url('dates_gel/edit/' . (int) $g['id']) ?>"><?= $t('gvv_gel_modifier') ?></a>
                <a class="btn btn-sm btn-danger" href="<?= controller_url('dates_gel/delete/' . (int) $g['id']) ?>"><?= $t('gvv_gel_supprimer') ?></a>
            <?php endif; ?></td>
            <td><?= texte_html(date_db2ht($g['date'])) ?></td>
            <td><?= texte_html($g['description']) ?></td>
            <td class="text-end"><?= (int) $g['ecritures'] ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
<?php endif; ?>
</div>
