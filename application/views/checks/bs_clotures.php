<!-- VIEW: application/views/checks/bs_clotures.php -->
<?php
$this->load->view('bs_header');
$this->load->view('bs_menu');
$this->load->view('bs_banner');
$t = function ($cle) {
    return texte_html($this->lang->line($cle));
};
?>
<div id="body" class="body container-fluid">
<h3><?= $t('gvv_controle_titre') ?></h3>
<p><?= $t('gvv_controle_aide') ?></p>
<?= render_flash($this->session) ?>
<?php if (!$clotures): ?>
<div class="alert alert-info"><?= $t('gvv_controle_vide') ?></div>
<?php endif; ?>
<?php foreach ($clotures as $c): $ecarts = $c['ecarts']; ?>
<div class="card mb-3 <?= $ecarts ? 'border-danger' : 'border-success' ?>" id="controle-<?= (int) $c['id'] ?>">
    <div class="card-header d-flex justify-content-between">
        <a href="<?= controller_url('comptes/photographie_cloture/' . (int) $c['id']) ?>"><?= texte_html($c['section_nom'] . ' — ' . date_db2ht($c['date'])) ?></a>
        <span class="badge <?= $ecarts ? 'bg-danger' : 'bg-success' ?>"><?= $ecarts
            ? texte_html(sprintf($this->lang->line('gvv_controle_ecarts'), count($ecarts)))
            : $t('gvv_controle_conforme') ?></span>
    </div>
    <?php if ($ecarts || $c['photo_apres_coup']): ?>
    <div class="card-body">
        <?php if ($c['photo_apres_coup']): ?>
        <p class="text-muted"><?= $t('gvv_cloture_apres_coup') ?></p>
        <?php endif; ?>
        <?php if ($ecarts): ?>
        <?php $this->load->view('comptes/_soldes_changes', array(
            'ecarts' => $ecarts,
            'avant' => $this->lang->line('gvv_controle_attendu'),
            'apres' => $this->lang->line('gvv_controle_constate'))); ?>
        <p><?= $t('gvv_controle_bloque') ?></p>
        <?php if ($peut_accepter): ?>
        <?= form_open('dbchecks/accepter_ecarts') ?>
            <?= form_hidden('cloture_id', $c['id']) ?>
            <?= form_hidden('empreinte', $c['empreinte']) ?>
            <label class="form-label" for="motif-<?= (int) $c['id'] ?>"><?= $t('gvv_cloture_motif') ?> *</label>
            <textarea class="form-control mb-2" required name="motif" rows="2" id="motif-<?= (int) $c['id'] ?>"></textarea>
            <button type="submit" class="btn btn-danger"><?= $t('gvv_controle_accepter') ?></button>
        <?= form_close() ?>
        <?php endif; ?>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>
<?php endforeach; ?>
</div>
