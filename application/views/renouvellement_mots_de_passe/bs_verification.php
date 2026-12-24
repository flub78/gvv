<!-- VIEW: application/views/renouvellement_mots_de_passe/bs_verification.php -->
<?php
/**
 * Comptes concernés par une demande de renouvellement, avant validation.
 *
 * $saisie, $comptes, $votre_compte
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

<?php if ($votre_compte): ?>
<div class="alert alert-warning" role="alert" id="votre_compte"><?= $l('votre_compte') ?></div>
<?php endif; ?>
<?php if ($saisie['motif'] !== ''): ?>
<p><?= $l('col_motif') ?> : <em>« <?= $h($saisie['motif']) ?> »</em></p>
<?php endif; ?>

<?= form_open('renouvellement_mots_de_passe/demander', array('id' => 'form_confirmation')) ?>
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
	<button type="submit" class="btn btn-primary" id="confirmer"><?= sprintf($l('confirmer'), count($comptes)) ?></button>
	<button type="submit" class="btn btn-outline-secondary" id="modifier" formaction="<?= site_url('renouvellement_mots_de_passe') ?>"><?= $l('modifier') ?></button>
</p>
<?= form_close() ?>

<div class="table-responsive">
<table class="table table-striped" id="comptes">
	<thead><tr><th><?= $l('utilisateur') ?></th><th><?= $l('nom') ?></th><th><?= $l('email') ?></th><th><?= $l('remarque') ?></th></tr></thead>
	<tbody>
	<?php foreach ($comptes as $c):
		$remarques = array();
		if ($c['en_attente']) {
			$remarques[] = $l('deja');
		}
		if ($saisie['prevenir'] && !filter_var($c['email'], FILTER_VALIDATE_EMAIL)) {
			$remarques[] = $l('sans_email');
		} ?>
	<tr><td><?= $h($c['username']) ?></td><td><?= $h($c['nom']) ?></td><td><?= $h($c['email']) ?></td><td><?= $h(implode(' ; ', $remarques)) ?></td></tr>
	<?php endforeach; ?>
	</tbody>
</table>
</div>
</div>
