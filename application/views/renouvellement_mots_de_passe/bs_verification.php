<!-- VIEW: application/views/renouvellement_mots_de_passe/bs_verification.php -->
<?php
/**
 * Comptes concernés par une demande de renouvellement, avant validation.
 *
 * $saisie, $comptes, $coches (identifiants), $erreur, $utilisateur (connecté)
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
<h4><?= sprintf($l('recapitulatif'), count($comptes)) ?></h4>

<?php if ($erreur !== null): ?>
<div class="alert alert-danger alert-dismissible fade show" role="alert">
	<?= $h($erreur) ?>
	<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
<?php endif; ?>
<p><?= $l('decocher') ?></p>
<?php if (in_array($utilisateur, array_map('intval', array_column($comptes, 'id')), true)): ?>
<div class="alert alert-warning" role="alert" id="votre_compte"><?= $l('votre_compte') ?></div>
<?php endif; ?>
<?php if ($saisie['motif'] !== ''): ?>
<p><?= $l('col_motif') ?> : <em>« <?= $h($saisie['motif']) ?> »</em></p>
<?php endif; ?>

<?= form_open('renouvellement_mots_de_passe/demander', array('id' => 'form_confirmation')) ?>
<?php // En tête, pour être reçu même si PHP tronque le formulaire ?>
<input type="hidden" name="nombre" id="nombre" value="<?= count($coches) ?>">
<?php foreach (array('utilisateurs', 'roles') as $champ): foreach ($saisie[$champ] as $id): ?>
<input type="hidden" name="<?= $champ ?>[]" value="<?= (int) $id ?>">
<?php endforeach; endforeach; ?>
<input type="hidden" name="motif" value="<?= $h($saisie['motif']) ?>">
<?php foreach (array('ancien_format', 'prevenir') as $champ): if ($saisie[$champ]): ?>
<input type="hidden" name="<?= $champ ?>" value="1">
<?php endif; endforeach; ?>
<?php if ($saisie['prevenir']): ?>
<p><i class="fas fa-envelope" aria-hidden="true"></i> <?= $l('prevenir') ?></p>
<?php endif; ?>
<p>
	<button type="submit" class="btn btn-primary" id="confirmer" data-texte="<?= $h($l('confirmer')) ?>"><?= sprintf($l('confirmer'), count($coches)) ?></button>
	<button type="submit" class="btn btn-outline-secondary" id="modifier" formaction="<?= site_url('renouvellement_mots_de_passe') ?>"><?= $l('modifier') ?></button>
</p>

<div class="table-responsive">
<table class="table table-striped text-nowrap" style="table-layout:auto;" id="comptes">
	<thead><tr>
		<th><input type="checkbox" class="form-check-input" id="tout"<?= count($coches) === count($comptes) ? ' checked' : '' ?> aria-label="<?= $h($l('tout')) ?>" title="<?= $h($l('tout')) ?>"></th>
		<th><?= $l('utilisateur') ?></th><th><?= $l('nom') ?></th><th><?= $l('email') ?></th><th><?= $l('remarque') ?></th>
	</tr></thead>
	<tbody>
	<?php foreach ($comptes as $c):
		$remarques = array();
		if ($c['en_attente']) {
			$remarques[] = $l('deja');
		}
		if ($saisie['prevenir'] && !filter_var($c['email'], FILTER_VALIDATE_EMAIL)) {
			$remarques[] = $l('sans_email');
		} ?>
	<tr>
		<td><input type="checkbox" class="form-check-input" name="comptes[]" value="<?= (int) $c['id'] ?>"<?= in_array($c['id'], $coches) ? ' checked' : '' ?> aria-label="<?= $h($c['username']) ?>"></td>
		<td><?= $h($c['username']) ?></td><td><?= $h($c['nom']) ?></td><td><?= $h($c['email']) ?></td><td><?= $h(implode(' ; ', $remarques)) ?></td>
	</tr>
	<?php endforeach; ?>
	</tbody>
</table>
</div>
<?= form_close() ?>
<?php $this->load->view('renouvellement_mots_de_passe/bs_tout_cocher', array('tableau' => 'comptes')); ?>
<script>
(function () {
	var form = document.getElementById('form_confirmation');
	var bouton = document.getElementById('confirmer');
	var avertissement = document.getElementById('votre_compte');
	function actualiser() {
		var coches = form.querySelectorAll('[name="comptes[]"]:checked');
		bouton.textContent = bouton.dataset.texte.replace('%d', coches.length);
		document.getElementById('nombre').value = coches.length;
		if (avertissement) {
			avertissement.classList.toggle('d-none', !form.querySelector(
				'[name="comptes[]"][value="<?= $utilisateur ?>"]:checked'));
		}
	}
	form.addEventListener('change', actualiser);
	// Aussi au retour en arrière, où le navigateur rétablit les cases
	window.addEventListener('pageshow', actualiser);
})();
</script>
</div>
