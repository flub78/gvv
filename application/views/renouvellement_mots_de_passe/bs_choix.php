<!-- VIEW: application/views/renouvellement_mots_de_passe/bs_choix.php -->
<?php
/**
 * Choix des utilisateurs qui doivent changer leur mot de passe, demandes en
 * attente, règles périodiques et comptes inactifs.
 *
 * $saisie, $modifiee (règle en cours de modification, ou null), $erreur,
 * $roles, $comptes, $demandes, $regles, $inactivite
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
<?= render_flash($this->session) ?>
<?php if ($erreur !== null): ?>
<div class="alert alert-danger alert-dismissible fade show" role="alert">
	<?= $h($erreur) ?>
	<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
<?php endif; ?>

<p><?= $l('intro') ?></p>

<?= form_open('renouvellement_mots_de_passe/verifier', array('id' => 'form_renouvellement')) ?>
<?php if ($modifiee): ?>
<input type="hidden" name="regle" value="<?= (int) $modifiee['id'] ?>">
<div class="alert alert-info" role="status" id="regle_modifiee">
	<?= $h(sprintf($l('regle_modification'), Renouvellement_mot_de_passe::nom_cible($modifiee), $modifiee['months'])) ?>
	<a href="<?= site_url('renouvellement_mots_de_passe') ?>" class="ms-2"><?= $l('regle_abandonner') ?></a>
</div>
<?php endif; ?>
<fieldset class="mb-3">
	<legend class="fs-6 fw-bold"><?= $l('roles') ?></legend>
	<?php foreach ($roles as $role): ?>
	<div class="form-check form-check-inline">
		<input class="form-check-input" type="checkbox" name="roles[]" id="role_<?= (int) $role['id'] ?>" value="<?= (int) $role['id'] ?>"<?= in_array((int) $role['id'], $saisie['roles'], true) ? ' checked' : '' ?>>
		<label class="form-check-label" for="role_<?= (int) $role['id'] ?>"><?= $h(Renouvellement_mot_de_passe::nom_role($role)) ?> (<?= (int) $role['titulaires'] ?>)</label>
	</div>
	<?php endforeach; ?>
</fieldset>

<div class="mb-3">
	<label class="form-label fw-bold" for="utilisateurs"><?= $l('utilisateurs') ?></label><br>
	<select class="big_select" name="utilisateurs[]" id="utilisateurs" multiple style="width:100%;max-width:40rem;">
		<?php foreach ($comptes as $c): ?>
		<option value="<?= (int) $c['id'] ?>"<?= in_array((int) $c['id'], $saisie['utilisateurs'], true) ? ' selected' : '' ?>><?= $h($c['username'] . ($c['nom'] !== '' ? ' (' . $c['nom'] . ')' : '')) ?></option>
		<?php endforeach; ?>
	</select>
	<div class="form-check mt-2">
		<input class="form-check-input" type="checkbox" name="ancien_format" id="ancien_format" value="1"<?= $saisie['ancien_format'] ? ' checked' : '' ?>>
		<label class="form-check-label" for="ancien_format"><?= $l('ancien_format') ?></label>
	</div>
</div>

<fieldset class="mb-3">
	<legend class="fs-6 fw-bold"><?= $l('type') ?></legend>
	<div class="form-check">
		<input class="form-check-input" type="radio" name="type" id="type_unique" value="unique"<?= $saisie['periodique'] ? '' : ' checked' ?><?= $modifiee ? ' disabled' : '' ?>>
		<label class="form-check-label" for="type_unique"><?= $l('unique') ?></label>
	</div>
	<div class="form-check">
		<input class="form-check-input" type="radio" name="type" id="type_periodique" value="periodique"<?= $saisie['periodique'] ? ' checked' : '' ?>>
		<label class="form-check-label" for="type_periodique"><?= $l('periodique') ?></label>
		<input type="number" class="form-control form-control-sm d-inline-block" style="width:5rem;" name="mois" id="mois" min="<?= Renouvellement_mot_de_passe::PERIODE_MIN ?>" max="<?= Renouvellement_mot_de_passe::PERIODE_MAX ?>" value="<?= $h($saisie['mois']) ?>" aria-label="<?= $h($l('periodicite')) ?>">
		<?= $l('mois') ?>
		<div class="form-text"><?= $l('periodique_aide') ?></div>
	</div>
</fieldset>

<div class="mb-3">
	<label class="form-label fw-bold" for="motif"><?= $l('motif') ?></label>
	<input type="text" class="form-control" style="max-width:40rem;" name="motif" id="motif" maxlength="<?= Renouvellement_mot_de_passe::MOTIF_MAX ?>" value="<?= $h($saisie['motif']) ?>">
</div>

<div class="form-check mb-3">
	<input class="form-check-input" type="checkbox" name="prevenir" id="prevenir" value="1"<?= $saisie['prevenir'] ? ' checked' : '' ?>>
	<label class="form-check-label" for="prevenir"><?= $l('prevenir') ?></label>
	<div class="form-text"><?= $l('prevenir_aide') ?></div>
</div>

<button type="submit" class="btn btn-primary" id="verifier"><?= $l('verifier') ?></button>
<?= form_close() ?>

<h4 class="mt-4"><?= $l('en_cours') ?></h4>
<?php if (!$demandes): ?>
<p id="aucune_demande"><?= $l('aucune') ?></p>
<?php else: ?>
<?= form_open('renouvellement_mots_de_passe/annuler', array('id' => 'form_annulation')) ?>
<div class="table-responsive">
<table class="table table-striped text-nowrap" style="table-layout:auto;" id="demandes">
	<thead><tr>
		<th><input type="checkbox" class="form-check-input" id="tout" aria-label="<?= $h($l('tout')) ?>" title="<?= $h($l('tout')) ?>"></th>
		<th><?= $l('utilisateur') ?></th><th><?= $l('nom') ?></th><th><?= $l('col_motif') ?></th><th><?= $l('demande_le') ?></th><th><?= $l('demande_par') ?></th>
	</tr></thead>
	<tbody>
	<?php foreach ($demandes as $d): ?>
	<tr>
		<td><input type="checkbox" class="form-check-input" name="demandes[]" value="<?= (int) $d['id'] ?>" aria-label="<?= $h($d['username']) ?>"></td>
		<td><?= $h($d['username']) ?></td><td><?= $h($d['nom']) ?></td><td class="text-wrap" style="min-width:12rem;"><?= $h($d['reason']) ?></td>
		<td><?= date('d/m/Y H:i', strtotime($d['created_at'])) ?></td><td><?= $h($d['created_by']) ?></td>
	</tr>
	<?php endforeach; ?>
	</tbody>
</table>
</div>
<button type="submit" class="btn btn-outline-danger" id="annuler"><?= $l('annuler') ?></button>
<?= form_close() ?>
<?php $this->load->view('renouvellement_mots_de_passe/bs_tout_cocher', array('tableau' => 'demandes')); ?>
<?php endif; ?>

<?php $this->load->view('renouvellement_mots_de_passe/bs_regles', array('h' => $h, 'l' => $l)); ?>
<?php $this->load->view('renouvellement_mots_de_passe/bs_inactivite', array('h' => $h, 'l' => $l)); ?>
</div>
