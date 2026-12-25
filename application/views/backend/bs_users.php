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
echo anchor('renouvellement_mots_de_passe', $this->lang->line('rmdp_titre'),
	'class="btn btn-outline-primary btn-sm mb-2" id="renouvellement_mots_de_passe"');

$create = new ButtonNew(array(
	'controller' => 'backend',
	'param' => ''));

$header = $this->lang->line("gvv_backend_header");
$this->lang->load('mot_de_passe');
$header[] = $this->lang->line('mdp_colonne');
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

	$this->table->add_row(
	form_checkbox('checkbox_'.$user->id, 'accept', $user->id),
	$user->username,
	$user->email,
	$banned,
	$user->last_ip,
	$last_login,
	date('Y-m-d', strtotime($user->created)),
	$password_format,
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
