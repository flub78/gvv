<?php
/**
 * Comptes dont le solde a changé, avec l'ancienne et la nouvelle valeur.
 *
 * Variables : $ecarts (Clotures_model::differences), $avant et $apres,
 * titres des colonnes de soldes.
 */
$solde = function ($ecart, $quand) {
    return $ecart["credit_$quand"] - $ecart["debit_$quand"];
};
?>
<div class="table-responsive">
<table class="table table-sm table-striped ecarts">
    <thead><tr>
        <th><?= texte_html($this->lang->line('gvv_cloture_col_compte')) ?></th>
        <th class="text-end"><?= texte_html($avant) ?></th>
        <th class="text-end"><?= texte_html($apres) ?></th>
        <th class="text-end"><?= texte_html($this->lang->line('gvv_cloture_col_ecart')) ?></th>
    </tr></thead>
    <tbody>
    <?php foreach ($ecarts as $ecart): ?>
        <tr>
            <td><?= texte_html('(' . $ecart['codec'] . ') ' . $ecart['nom']) ?></td>
            <td class="text-end"><?= euro($solde($ecart, 'avant')) ?></td>
            <td class="text-end"><?= euro($solde($ecart, 'apres')) ?></td>
            <td class="text-end fw-bold"><?= euro($solde($ecart, 'apres') - $solde($ecart, 'avant')) ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
