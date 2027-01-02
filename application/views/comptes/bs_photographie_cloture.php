<!-- VIEW: application/views/comptes/bs_photographie_cloture.php -->
<?php
$this->load->view('bs_header');
$this->load->view('bs_menu');
$this->load->view('bs_banner');
$t = function ($cle) {
    return texte_html($this->lang->line($cle));
};
?>
<div id="body" class="body container-fluid">
<h3><?= $t('gvv_cloture_photographie') ?> : <?= texte_html(date_db2ht($cloture['date'])) ?>
    — <?= texte_html($section['nom']) ?></h3>
<?= render_flash($this->session) ?>
<?php if ($cloture['statut'] === 'retiree'): ?>
<div class="alert alert-warning"><?= $t('gvv_cloture_retiree') ?></div>
<?php endif; ?>
<?php if ($cloture['photo_apres_coup']): ?>
<div class="alert alert-info"><?= $t('gvv_cloture_apres_coup') ?></div>
<?php endif; ?>
<?php if ($changements): ?>
<h4><?= $t('gvv_cloture_changements') ?></h4>
<?php $this->load->view('comptes/_soldes_changes', array(
    'ecarts' => $changements,
    'avant' => $this->lang->line('gvv_cloture_col_avant'),
    'apres' => $this->lang->line('gvv_cloture_col_apres'))); ?>
<?php endif; ?>
<?php if (!$soldes): ?>
<div class="alert alert-info"><?= $t('gvv_cloture_sans_photo') ?></div>
<?php else: ?>
<h4><?= $t('gvv_cloture_photographie') ?></h4>
<div class="table-responsive">
<table class="table table-striped" id="photographie">
    <thead><tr>
        <th><?= $t('gvv_cloture_col_compte') ?></th>
        <th class="text-end"><?= $t('gvv_cloture_col_debit') ?></th>
        <th class="text-end"><?= $t('gvv_cloture_col_credit') ?></th>
        <th class="text-end"><?= $t('gvv_cloture_col_solde') ?></th>
    </tr></thead>
    <tbody>
    <?php foreach ($soldes as $s): ?>
        <tr>
            <td><?= texte_html('(' . $s['codec'] . ') ' . $s['nom']) ?></td>
            <td class="text-end"><?= euro($s['debit']) ?></td>
            <td class="text-end"><?= euro($s['credit']) ?></td>
            <td class="text-end"><?= euro($s['credit'] - $s['debit']) ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
<?php endif; ?>
</div>
