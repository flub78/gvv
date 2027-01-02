<!-- VIEW: application/views/compta/bs_annuler.php -->
<?php
$this->load->view('bs_header');
$this->load->view('bs_menu');
$this->load->view('bs_banner');
$this->lang->load('compta');
$t = function ($cle) {
    return texte_html($this->lang->line($cle));
};
?>
<div id="body" class="body container-fluid">
<h3><?= $t('gvv_compta_inverse_titre') ?></h3>
<?= render_flash($this->session) ?>
<?php if ($erreur): ?>
<div class="alert alert-danger alert-dismissible fade show" role="alert"><?= texte_html($erreur) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
<?php endif; ?>

<div class="table-responsive">
<table class="table" id="origine-inverse">
    <thead><tr>
        <th></th>
        <th><?= $t('gvv_compta_inverse_col_date') ?></th>
        <th><?= $t('gvv_compta_inverse_col_debit') ?></th>
        <th><?= $t('gvv_compta_inverse_col_credit') ?></th>
        <th class="text-end"><?= $t('gvv_compta_inverse_col_montant') ?></th>
        <th><?= $t('gvv_compta_inverse_col_libelle') ?></th>
    </tr></thead>
    <tbody>
        <tr>
            <th><?= $t('gvv_compta_inverse_origine') ?></th>
            <td><?= texte_html(date_db2ht($ecriture['date_op'])) ?></td>
            <td><?= texte_html($comptes['compte1']) ?></td>
            <td><?= texte_html($comptes['compte2']) ?></td>
            <td class="text-end"><?= euro($ecriture['montant']) ?></td>
            <td><?= texte_html($ecriture['description']) ?></td>
        </tr>
        <?php if ($inverse || !$refus): ?>
        <tr>
            <th><?= $t('gvv_compta_inverse_ligne') ?></th>
            <td><?= texte_html($inverse ? date_db2ht($inverse['date_op']) : $date) ?></td>
            <td><?= texte_html($comptes['compte2']) ?></td>
            <td><?= texte_html($comptes['compte1']) ?></td>
            <td class="text-end"><?= euro($ecriture['montant']) ?></td>
            <td><?= texte_html($inverse ? $inverse['description'] : $description) ?></td>
        </tr>
        <?php endif; ?>
    </tbody>
</table>
</div>

<?php if ($inverse): ?>
<div class="alert alert-info"><?= sprintf($t('gvv_compta_inverse_par'), '<a href="'
    . controller_url('compta/edit/' . (int) $inverse['id']) . '">' . (int) $inverse['id'] . '</a>') ?></div>
<p><?= $t('gvv_compta_inverse_suite') ?></p>
<a class="btn btn-primary" id="btn-corriger" href="<?= controller_url('compta/corriger/' . (int) $ecriture['id']) ?>"><?= $t('gvv_compta_inverse_corriger') ?></a>
<?php elseif ($refus): ?>
<div class="alert alert-warning"><?= texte_html($refus) ?></div>
<?php else: ?>
<p><?= $t('gvv_compta_inverse_aide') ?></p>
<?php if ($resultat): ?>
<div class="alert alert-warning"><?= $t('gvv_compta_inverse_resultat') ?></div>
<?php endif; ?>
<?= form_open('compta/annuler/' . (int) $ecriture['id'], array('style' => 'max-width: 50rem')) ?>
    <?= form_hidden('confirmer', '1') ?>
    <div class="mb-3">
        <label class="form-label" for="date_op"><?= $t('gvv_compta_inverse_col_date') ?> *</label>
        <input type="text" class="form-control datepicker" id="date_op" name="date_op" required value="<?= texte_html($date) ?>">
    </div>
    <div class="mb-3">
        <label class="form-label" for="description"><?= $t('gvv_compta_inverse_col_libelle') ?></label>
        <input type="text" class="form-control" id="description" name="description" maxlength="255" value="<?= texte_html($description) ?>">
    </div>
    <button type="submit" class="btn btn-warning" id="btn-confirmer"><?= $t('gvv_compta_inverse_confirmer') ?></button>
<?= form_close() ?>
<?php endif; ?>
</div>
