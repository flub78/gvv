<?php
/**
 * Vue partielle : règles périodiques en vigueur.
 *
 * $regles, $h (échappement), $l (texte)
 */
?>
<h4 class="mt-4"><?= $l('regles') ?></h4>
<?php if (!$regles): ?>
<p id="aucune_regle"><?= $l('regle_aucune') ?></p>
<?php else: ?>
<?= form_open('renouvellement_mots_de_passe/arreter', array('id' => 'form_arret')) ?>
<div class="table-responsive">
<table class="table table-striped text-nowrap" style="table-layout:auto;" id="regles">
	<thead><tr>
		<th><input type="checkbox" class="form-check-input" aria-label="<?= $h($l('tout')) ?>" title="<?= $h($l('tout')) ?>"></th>
		<th><?= $l('cible') ?></th><th><?= $l('periodicite') ?></th><th><?= $l('col_motif') ?></th><th><?= $l('demande_le') ?></th><th><?= $l('demande_par') ?></th><th></th>
	</tr></thead>
	<tbody>
	<?php foreach ($regles as $r):
		$cible = $r['user_id']
			? $l('utilisateur') . ' : ' . $r['username'] . ($r['nom'] !== '' ? ' (' . $r['nom'] . ')' : '')
			: $l('role') . ' : ' . Renouvellement_mot_de_passe::nom_role(
				array('nom' => $r['role'], 'translation_key' => $r['translation_key'])); ?>
	<tr>
		<td><input type="checkbox" class="form-check-input" name="regles[]" value="<?= (int) $r['id'] ?>" aria-label="<?= $h($cible) ?>"></td>
		<td><?= $h($cible) ?></td><td><?= sprintf($l('tous_les'), $r['months']) ?></td>
		<td class="text-wrap" style="min-width:12rem;"><?= $h($r['reason']) ?></td>
		<td><?= date('d/m/Y H:i', strtotime($r['created_at'])) ?></td><td><?= $h($r['created_by']) ?></td>
		<td><a class="btn btn-outline-secondary btn-sm" href="<?= site_url('renouvellement_mots_de_passe') ?>?regle=<?= (int) $r['id'] ?>"><?= $l('regle_modifier') ?></a></td>
	</tr>
	<?php endforeach; ?>
	</tbody>
</table>
</div>
<button type="submit" class="btn btn-outline-danger" id="arreter"><?= $l('regle_arreter') ?></button>
<?= form_close() ?>
<?php $this->load->view('renouvellement_mots_de_passe/bs_tout_cocher', array('tableau' => 'regles')); ?>
<?php endif; ?>
