<!-- VIEW: application/views/renouvellement_mots_de_passe/bs_inactifs.php -->
<?php
/**
 * Comptes concernés par un délai d'inactivité, avant validation.
 *
 * $mois, $comptes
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
<h4><?= sprintf($l('inactif_recapitulatif'), $mois, count($comptes)) ?></h4>
<p><?= $l('inactif_effet') ?></p>
<?php
$sans_email = array_filter($comptes, function ($c) {
	return !filter_var($c['email'], FILTER_VALIDATE_EMAIL)
		&& !filter_var($c['memail'], FILTER_VALIDATE_EMAIL);
});
if ($sans_email): ?>
<div class="alert alert-warning" role="alert" id="sans_email"><?= sprintf($l('inactif_sans_email'), count($sans_email)) ?></div>
<?php endif; ?>

<?= form_open('renouvellement_mots_de_passe/definir_inactivite') ?>
<input type="hidden" name="mois_inactivite" value="<?= $mois ?>">
<p>
	<button type="submit" class="btn btn-primary" id="confirmer"><?= sprintf($l('inactif_confirmer'), $mois) ?></button>
	<a class="btn btn-outline-secondary" href="<?= site_url('renouvellement_mots_de_passe') ?>"><?= $l('retour') ?></a>
</p>
<?= form_close() ?>

<div class="table-responsive">
<table class="table table-striped text-nowrap" id="comptes">
	<thead><tr>
		<th><?= $l('utilisateur') ?></th><th><?= $l('nom') ?></th><th><?= $l('email') ?></th><th><?= $l('activite') ?></th><th><?= $l('remarque') ?></th>
	</tr></thead>
	<tbody>
	<?php foreach ($comptes as $id => $c): ?>
	<tr>
		<td><?= $h($c['username']) ?></td><td><?= $h($c['nom']) ?></td><td><?= $h($c['email']) ?></td>
		<td><?= date('d/m/Y', strtotime($c['activite'])) ?><?= $c['jamais'] ? ' (' . $l('jamais') . ')' : '' ?></td>
		<td><?= isset($sans_email[$id]) ? $l('inactif_note_email') : '' ?></td>
	</tr>
	<?php endforeach; ?>
	</tbody>
</table>
</div>
</div>
