<!-- VIEW: application/views/renouvellement_mots_de_passe/bs_verification_regles.php -->
<?php
/**
 * Renouvellement périodique, avant validation. La règle suit les titulaires
 * des rôles : aucun compte ne peut donc être décoché.
 *
 * $saisie, $cibles (utilisateurs, roles), $comptes (concernés aujourd'hui),
 * $modifiee (règle remplacée, ou null), $erreur, $utilisateur (connecté)
 */
$this->load->view('bs_header');
$this->load->view('bs_menu');
$this->load->view('bs_banner');
$h = function ($texte) {
	return htmlspecialchars((string) $texte, ENT_QUOTES, 'UTF-8');
};
$l = function ($cle) {
	return $this->lang->line('rmdp_' . $cle);
};
?>
<div id="body" class="body container-fluid">
<h3><?= $l('titre') ?></h3>
<h4><?= sprintf($l('regle_recapitulatif'), $saisie['mois']) ?></h4>
<?php
$dus = array_filter($comptes, function ($c) { return $c['echu']; });
?>
<?php if ($erreur !== null): ?>
<div class="alert alert-danger alert-dismissible fade show" role="alert">
	<?= $h($erreur) ?>
	<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
<?php endif; ?>
<?php if ($modifiee): ?>
<p id="regle_modifiee"><strong><?= $h(sprintf($l('regle_remplacee'), Renouvellement_mot_de_passe::nom_cible($modifiee), $modifiee['months'])) ?></strong></p>
<?php endif; ?>
<?php if ($cibles['roles']): ?>
<p id="roles_vises"><?= $l('roles') ?> : <?= $h(implode(', ', array_map('Renouvellement_mot_de_passe::nom_role', $cibles['roles']))) ?>. <?= $l('regle_roles_aide') ?></p>
<?php endif; ?>
<p id="bilan"><?= sprintf($l('regle_bilan'), count($comptes), count($dus)) ?></p>
<?php if (in_array($utilisateur, array_map('intval', array_column($dus, 'id')), true)): ?>
<div class="alert alert-warning" role="alert" id="votre_compte"><?= $l('votre_compte') ?></div>
<?php endif; ?>
<?php if ($saisie['motif'] !== ''): ?>
<p><?= $l('col_motif') ?> : <em>« <?= $h($saisie['motif']) ?> »</em></p>
<?php endif; ?>

<?= form_open('renouvellement_mots_de_passe/imposer', array('id' => 'form_confirmation')) ?>
<input type="hidden" name="nombre" value="<?= count($cibles['utilisateurs']) + count($cibles['roles']) ?>">
<input type="hidden" name="type" value="periodique">
<input type="hidden" name="regle" value="<?= (int) $saisie['regle'] ?>">
<input type="hidden" name="mois" value="<?= (int) $saisie['mois'] ?>">
<input type="hidden" name="motif" value="<?= $h($saisie['motif']) ?>">
<?php if ($saisie['prevenir']): ?>
<input type="hidden" name="prevenir" value="1">
<p><i class="fas fa-envelope" aria-hidden="true"></i> <?= $l('prevenir') ?></p>
<?php endif; ?>
<?php foreach (array('utilisateurs' => $cibles['utilisateurs'], 'roles' => array_column($cibles['roles'], 'id')) as $champ => $ids): foreach ($ids as $id): ?>
<input type="hidden" name="<?= $champ ?>[]" value="<?= (int) $id ?>">
<?php endforeach; endforeach; ?>
<p>
	<button type="submit" class="btn btn-primary" id="confirmer"><?= $l('regle_confirmer') ?></button>
	<button type="submit" class="btn btn-outline-secondary" id="modifier" formaction="<?= site_url('renouvellement_mots_de_passe') ?>"><?= $l('modifier') ?></button>
</p>
<?= form_close() ?>

<div class="table-responsive">
<table class="table table-striped text-nowrap" id="comptes">
	<thead><tr>
		<th><?= $l('utilisateur') ?></th><th><?= $l('nom') ?></th><th><?= $l('email') ?></th><th><?= $l('echeance') ?></th><th><?= $l('remarque') ?></th>
	</tr></thead>
	<tbody>
	<?php foreach ($comptes as $c): ?>
	<tr>
		<td><?= $h($c['username']) ?></td><td><?= $h($c['nom']) ?></td><td><?= $h($c['email']) ?></td>
		<td><?= $c['echeance'] === null ? $l('echu_inconnu') : ($c['echu'] ? $l('echu') : date('d/m/Y', strtotime($c['echeance']))) ?></td>
		<td><?= $saisie['prevenir'] && !filter_var($c['email'], FILTER_VALIDATE_EMAIL) ? $l('sans_email') : '' ?></td>
	</tr>
	<?php endforeach; ?>
	</tbody>
</table>
</div>
</div>
