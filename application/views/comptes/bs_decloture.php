<!-- VIEW: application/views/comptes/bs_decloture.php -->
<?php
$this->load->view('bs_header');
$this->load->view('bs_menu');
$this->load->view('bs_banner');
$t = function ($cle) {
    return texte_html($this->lang->line($cle));
};
?>
<div id="body" class="body container-fluid">
<h2><?= $t('comptes_decloture_title') ?><?= $section ? ' — section ' . texte_html($section['nom']) : '' ?></h2>
<?= render_flash($this->session) ?>
<?php if ($erreurs): ?>
<div class="alert alert-danger alert-dismissible fade show" role="alert">
    <?= implode('<br>', array_map('texte_html', $erreurs)) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
<?php endif; ?>
<?php if (!$section): ?>
<div class="alert alert-warning"><?= $t('gvv_cloture_refus_section') ?></div>
<?php elseif (!$cloture): ?>
<div class="alert alert-info"><?= $t('gvv_gel_aucune') ?></div>
<?php else: ?>
<div class="card border-danger mb-4">
    <div class="card-body">
        <dl class="row mb-3">
            <dt class="col-sm-3"><?= $t('comptes_decloture_freeze_date') ?></dt>
            <dd class="col-sm-9"><strong><?= texte_html(date_db2ht($cloture['date'])) ?></strong></dd>
            <dt class="col-sm-3"><?= $t('comptes_decloture_description') ?></dt>
            <dd class="col-sm-9"><?= texte_html($cloture['description']) ?></dd>
        </dl>
        <div class="alert alert-danger"><?= $t('gvv_cloture_avertissement') ?></div>

        <h5><?= $t('comptes_decloture_entries_title') ?> <?= texte_html(substr($cloture['date'], 0, 4)) ?></h5>
        <?php if (!$ecritures): ?>
        <p><?= $t('comptes_decloture_entries_none') ?></p>
        <?php else: ?>
        <div class="table-responsive mb-4">
            <table class="table table-sm table-striped" id="ecritures-cloture">
                <thead><tr>
                    <th><?= $t('comptes_decloture_col_date') ?></th>
                    <th><?= $t('comptes_decloture_col_compte1') ?></th>
                    <th><?= $t('comptes_decloture_col_compte2') ?></th>
                    <th class="text-end"><?= $t('comptes_decloture_col_montant') ?></th>
                    <th><?= $t('comptes_decloture_col_description') ?></th>
                </tr></thead>
                <tbody>
                <?php foreach ($ecritures as $e): ?>
                    <tr>
                        <td><?= texte_html(date_db2ht($e['date_op'])) ?></td>
                        <td><?= texte_html($e['compte1']) ?></td>
                        <td><?= texte_html($e['compte2']) ?></td>
                        <td class="text-end"><?= euro($e['montant']) ?></td>
                        <td><?= texte_html($e['description']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>

        <?= form_open('comptes/decloture') ?>
            <?= form_hidden('cloture_id', $cloture['id']) ?>
            <?= form_hidden('ecritures', implode(',', array_column($ecritures, 'id'))) ?>
            <label class="form-label" for="motif"><?= $t('gvv_cloture_motif') ?> *</label>
            <textarea class="form-control mb-3" required name="motif" id="motif" rows="2"><?= texte_html($motif) ?></textarea>
            <button type="submit" id="btn-confirm-decloture" class="btn btn-danger">
                <i class="fas fa-unlock me-1"></i> <?= $t('gvv_cloture_rouvrir') ?></button>
            <a href="<?= controller_url('comptes/historique_clotures') ?>" id="btn-cancel-decloture"
               class="btn btn-secondary"><?= $t('comptes_decloture_btn_cancel') ?></a>
        <?= form_close() ?>
    </div>
</div>
<?php endif; ?>
</div>
