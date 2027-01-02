<!-- VIEW: application/views/dates_gel/bs_formView.php -->
<?php
$this->load->view('bs_header');
$this->load->view('bs_menu');
$this->load->view('bs_banner');
$t = function ($cle) {
    return texte_html($this->lang->line($cle));
};
$titres = array('create' => 'gvv_gel_ajouter', 'edit' => 'gvv_gel_modifier',
    'delete' => 'gvv_gel_supprimer');
$lecture = $operation === 'delete' ? ' readonly' : '';
?>
<div id="body" class="body container-fluid">
<h3><?= $t('db_title_freeze_date_edit') ?> — <?= $t($titres[$operation]) ?></h3>
<p class="text-muted"><?= $t('gvv_gel_section') ?> : <strong><?= texte_html($active_section['nom']) ?></strong></p>
<?php if ($erreur): ?>
<div class="alert alert-danger alert-dismissible fade show" role="alert"><?= texte_html($erreur) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
<?php endif; ?>
<?= form_open("dates_gel/$operation" . ($id ? '/' . (int) $id : ''), array('style' => 'max-width: 40rem')) ?>
    <?= form_hidden('enregistrer', '1') ?>
    <div class="mb-3">
        <label class="form-label" for="date"><?= $t('gvv_gel_date') ?> *</label>
        <input type="text" class="form-control<?= $lecture ? '' : ' datepicker' ?>" id="date" name="date" required
               placeholder="JJ/MM/AAAA" value="<?= texte_html($date) ?>"<?= $lecture ?>>
    </div>
    <div class="mb-3">
        <label class="form-label" for="description"><?= $t('gvv_gel_description') ?></label>
        <input type="text" class="form-control" id="description" name="description" maxlength="124"
               value="<?= texte_html($description) ?>"<?= $lecture ?>>
    </div>
    <div class="mb-3">
        <label class="form-label" for="motif"><?= $t('gvv_cloture_motif') ?> *</label>
        <textarea class="form-control" id="motif" name="motif" rows="2" required><?= texte_html($motif) ?></textarea>
    </div>
    <button type="submit" class="btn <?= $lecture ? 'btn-danger' : 'btn-primary' ?>"><?= $t($lecture ? 'gvv_gel_supprimer' : 'gvv_gel_enregistrer') ?></button>
    <a class="btn btn-secondary" href="<?= controller_url('dates_gel/page') ?>"><?= $t('gvv_gel_annuler') ?></a>
<?= form_close() ?>
</div>
