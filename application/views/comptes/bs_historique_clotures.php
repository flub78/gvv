<!-- VIEW: application/views/comptes/bs_historique_clotures.php -->
<?php
$this->load->view('bs_header');
$this->load->view('bs_menu');
$this->load->view('bs_banner');
$t = function ($cle) {
    return texte_html($this->lang->line($cle));
};
?>
<div id="body" class="body container-fluid">
<h3><?= $t('gvv_cloture_historique') ?><?= $section ? ' — ' . texte_html($section['nom']) : '' ?></h3>
<?= render_flash($this->session) ?>
<?php if (!$lignes): ?>
<div class="alert alert-info"><?= $t('gvv_cloture_historique_vide') ?></div>
<?php else: ?>
<div class="table-responsive">
<table class="table table-striped" id="historique-clotures">
    <thead><tr>
        <th><?= $t('gvv_cloture_col_quand') ?></th>
        <th><?= $t('gvv_cloture_col_auteur') ?></th>
        <th><?= $t('comptes_decloture_section') ?></th>
        <th><?= $t('gvv_cloture_col_action') ?></th>
        <th><?= $t('gvv_cloture_col_exercice') ?></th>
        <th><?= $t('gvv_cloture_col_ancienne') ?></th>
        <th><?= $t('gvv_cloture_col_nouvelle') ?></th>
        <th><?= $t('gvv_cloture_motif') ?></th>
    </tr></thead>
    <tbody>
    <?php foreach ($lignes as $l):
        // Une réouverture porte sur l'exercice de l'ancienne date
        $retrait = $l['action'] === 'reouverture' || !$l['nouvelle_date'];
        $exercice = substr((string) ($retrait ? $l['ancienne_date'] : $l['nouvelle_date']), 0, 4); ?>
        <tr>
            <td><?= texte_html(date('d/m/Y H:i', strtotime($l['created_at']))) ?></td>
            <td><?= texte_html($l['created_by']) ?></td>
            <td><?= texte_html($l['section_nom']) ?></td>
            <td><?= $t('gvv_cloture_action_' . $l['action']) ?></td>
            <td><?php if ($l['cloture_id']): ?>
                <a href="<?= controller_url('comptes/photographie_cloture/' . (int) $l['cloture_id']) ?>"
                   title="<?= $t('gvv_cloture_photographie') ?>"><?= texte_html($exercice) ?></a>
            <?php endif; ?></td>
            <td><?= texte_html($l['ancienne_date'] ? date_db2ht($l['ancienne_date']) : '') ?></td>
            <td><?= texte_html($l['nouvelle_date'] ? date_db2ht($l['nouvelle_date']) : '') ?></td>
            <td><?= nl2br(texte_html($l['motif'])) ?>
            <?php if ($l['ecarts']): ?>
                <details>
                    <summary><?= texte_html(sprintf($this->lang->line('gvv_cloture_ecarts'), count($l['ecarts']))) ?></summary>
                    <?php $this->load->view('comptes/_soldes_changes', array(
                        'ecarts' => $l['ecarts'],
                        'avant' => $this->lang->line('gvv_cloture_col_avant'),
                        'apres' => $this->lang->line('gvv_cloture_col_apres'))); ?>
                </details>
            <?php endif; ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
<?php endif; ?>
</div>
