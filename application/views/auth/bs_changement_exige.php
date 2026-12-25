<?php
/**
 * Vue partielle : pourquoi le changement de mot de passe est exigé.
 *
 * $motif : texte de l'administrateur, peut être vide
 * $periode : âge maximal en mois, 0 pour une demande unique
 * $change_le : date du mot de passe, vide si elle est inconnue
 * $age : âge du mot de passe en mois
 */
$this->lang->load('mot_de_passe');
?>
<div class="alert alert-warning" role="alert" id="changement_exige" style="max-width:30rem;">
	<strong><?= $this->lang->line('mdp_changement_exige') ?></strong><br>
	<?php if ($periode === 0) {
		echo $this->lang->line('mdp_demande_admin');
	} elseif ($change_le === '') {
		echo sprintf($this->lang->line('mdp_periode_inconnue'), $periode);
	} else {
		echo sprintf($this->lang->line('mdp_periode_depassee'), $periode,
			date('d/m/Y', strtotime($change_le)), $age);
	} ?>
	<?php if ($motif !== ''): ?><br><em>« <?= htmlspecialchars($motif, ENT_QUOTES, 'UTF-8') ?> »</em><?php endif; ?>
</div>
