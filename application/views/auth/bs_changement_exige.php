<?php
/**
 * Vue partielle : pourquoi le changement de mot de passe est exigé.
 *
 * $motif : texte de l'administrateur, peut être vide
 */
$this->lang->load('mot_de_passe');
?>
<div class="alert alert-warning" role="alert" id="changement_exige" style="max-width:30rem;">
	<strong><?= $this->lang->line('mdp_changement_exige') ?></strong><br>
	<?= $this->lang->line('mdp_demande_admin') ?>
	<?php if ($motif !== ''): ?><br><em>« <?= htmlspecialchars($motif, ENT_QUOTES, 'UTF-8') ?> »</em><?php endif; ?>
</div>
