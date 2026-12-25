<!-- VIEW: application/views/backend/bs_users.php -->
<html>
<head>
<title>Manage users</title>
</head>
<body>
<?php
$this->load->view('bs_header');
$this->load->view('bs_menu');

$this->load->view('bs_banner');
$this->lang->load('backend');

$this->load->library('ButtonNew');
$this->load->library('ButtonDelete');

echo '<div id="body" class="body container-fluid">';

echo render_flash($this->session);

// Show error
echo validation_errors();

$this->lang->load('renouvellement_mdp');
echo '<div class="mb-4">' . anchor('renouvellement_mots_de_passe',
	$this->lang->line('rmdp_titre'), 'class="btn btn-outline-primary btn-sm"'
	. ' id="renouvellement_mots_de_passe"') . '</div>';

$this->lang->load('gvv');
$this->lang->load('mot_de_passe');
$h = function ($texte) {
	return htmlspecialchars((string) $texte, ENT_QUOTES, 'UTF-8');
};
$l = function ($cle) {
	return $this->lang->line('mdp_' . $cle);
};
$noms_roles = array();
foreach ($roles as $r) {
	$noms_roles[$r['nom']] = Renouvellement_mot_de_passe::nom_role($r);
}
?>
<form method="get" action="<?= site_url('backend/users') ?>" class="row g-2 align-items-end mb-2" id="filtre_utilisateurs">
	<div class="col-auto">
		<label for="role"><?= $l('filtre_role') ?></label>
		<select name="role" id="role" class="form-select form-select-sm">
			<option value=""><?= $l('filtre_tous') ?></option>
			<?php foreach ($roles as $r): ?>
			<option value="<?= (int) $r['id'] ?>"<?= (int) $r['id'] === $role ? ' selected' : '' ?>><?= $h($noms_roles[$r['nom']]) ?></option>
			<?php endforeach; ?>
		</select>
	</div>
	<div class="col-auto">
		<label for="etat"><?= $l('filtre_etat') ?></label>
		<select name="etat" id="etat" class="form-select form-select-sm">
			<option value=""><?= $l('filtre_tous') ?></option>
			<?php foreach (array('ancien', 'exige', 'inactif', 'jamais') as $e): ?>
			<option value="<?= $e ?>"<?= $e === $etat ? ' selected' : '' ?>><?= $h(sprintf($l('filtre_' . $e), $delai)) ?></option>
			<?php endforeach; ?>
		</select>
	</div>
	<div class="col-auto"><button type="submit" class="btn btn-outline-primary btn-sm" id="filtrer"><?= $l('filtrer') ?></button></div>
</form>
<?php
$create = new ButtonNew(array(
	'controller' => 'backend',
	'param' => ''));

$header = $this->lang->line("gvv_backend_header");
$header[] = $l('colonne');
$header[] = $l('suivi_change_le');
$header[] = $l('suivi_exige');
$header[] = $l('suivi_echeance');
$header[] = '';
$header[] = $create->image();
$this->table->set_heading($header);

foreach ($users as $user)
{
	$delete_button = new ButtonDelete(array(
				'controller' => 'backend',
				'confirmMsg' => $this->lang->line("gvv_backend_delete_confirm") . " " . $user->username . " ",
				'param' => $user->id));

	$edit_button = new ButtonEdit(array(
				'controller' => 'backend',
			    'param' => $user->id));
	
	// Date nulle : compte jamais connecté. La clé de tri masquée classe
	// ces comptes avant la connexion la plus ancienne.
	$never = empty($user->last_login)
		|| strpos($user->last_login, '0000-00-00') === 0;
	$login_date = $never
		? '0000-00-00' : date('Y-m-d', strtotime($user->last_login));
	$last_login = '<span class="d-none">' . $login_date . '</span>'
		. ($never ? $this->lang->line("gvv_backend_never") : $login_date);

	$banned = ($user->banned == 1) ? $this->lang->line("gvv_backend_yes") : $this->lang->line("gvv_backend_no");

	$password_format = Mot_de_passe::est_ancien_format($user->password)
		? '<span class="badge bg-warning text-dark" title="'
			. $this->lang->line('mdp_ancien_format_aide') . '">'
			. $this->lang->line('mdp_ancien_format') . '</span>'
		: $this->lang->line('mdp_format_actuel');

	if ($delai_actif && in_array($user->id, $inactifs)) {
		$last_login .= ' <span class="badge bg-secondary" title="'
			. $h(sprintf($l('suivi_inactif_aide'), $delai)) . '">'
			. $l('suivi_inactif') . '</span>';
	}

	$s = isset($suivi[$user->id]) ? $suivi[$user->id] : NULL;
	$change_le = ($s && $s->password_changed_at)
		? date('Y-m-d', strtotime($s->password_changed_at)) : $l('suivi_inconnu');
	$regle = ($s && $s->periode) ? sprintf($l('suivi_echu'), $s->periode)
		. ($s->periode_role ? ', ' . sprintf($l('suivi_role'), $noms_roles[$s->periode_role]) : '') : '';
	$exige = $echeance = '';
	if ($s && $s->demande !== NULL) {
		$exige = $h(sprintf($l('suivi_demande'), $s->demande_par,
			date('Y-m-d', strtotime($s->demande_le))));
	} elseif ($s && $s->echu) {
		$exige = $h($regle);
	}
	if ($s && $s->periode && !$s->echu) {
		$echeance = date('Y-m-d', strtotime($s->echeance))
			. ' <small>(' . $h($regle) . ')</small>';
	}

	$this->table->add_row(
	form_checkbox('checkbox_'.$user->id, 'accept', $user->id),
	$user->username,
	$user->email,
	$banned,
	$user->last_ip,
	$last_login,
	date('Y-m-d', strtotime($user->created)),
	$password_format,
	$change_le,
	$exige,
	$echeance,
	$edit_button->image(),
	$delete_button->image());
}

echo form_open($this->uri->uri_string());        // backend/users

// echo form_submit('ban', 'Désactive');
// echo form_submit('unban', 'Réactive');

// echo '<hr/>';

$datatable = ($this->config->item('ajax')) ? "datatable" : "fixed_datatable";
$datatable .= " table table-striped";
$tmpl = array (
	'table_open'=> '<table border="1" cellpadding="4" cellspacing="0" class="' . $datatable . '">',
	'row_start'           => '<tr style="color:black">',
	'row_alt_start'       => '<tr style="color:black">'
);
$this->table->set_template($tmpl);
if (isset($pagination)) echo $pagination;
echo $this->table->generate();



echo form_close();

echo '</div>';
?>
</body>
</html>
