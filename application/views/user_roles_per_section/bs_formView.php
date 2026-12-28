<!-- VIEW: application/views/user_roles_per_section/bs_formView.php -->
<?php

/**
 *    GVV Gestion vol à voile
 *    Copyright (C) 2011  Philippe Boissel & Frédéric Peignot
 *
 *    This program is free software: you can redistribute it and/or modify
 *    it under the terms of the GNU General Public License as published by
 *    the Free Software Foundation, either version 3 of the License, or
 *    (at your option) any later version.
 *
 *    This program is distributed in the hope that it will be useful,
 *    but WITHOUT ANY WARRANTY; without even the implied warranty of
 *    MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *    GNU General Public License for more details.
 *
 *    You should have received a copy of the GNU General Public License
 *    along with this program.  If not, see <http://www.gnu.org/licenses/>.
 *
 * Formulaire de saisie des terrains
 * @package vues
 */
$this->load->view('bs_header');
$this->load->view('bs_banner');
$this->load->view('bs_menu');

$this->lang->load('sections');
?>

<div id="body" class="body container-fluid">
	<?php
	if (isset($message)) {
		echo p($message) . br();
	}
	echo checkalert($this->session, isset($popup) ? $popup : "");
	?>

	<div class="card uper">
		<div class="card-header">
			<h3><?= $this->lang->line("gvv_user_roles_per_section_title") ?> </h3>
		</div>
		<div class="card-body">
			<?php echo validation_errors(); ?>
			<p><?= texte_html($image) ?></p>
			<form action="<?= controller_url($controller) . '/formValidation/' . $action ?>" method="post" accept-charset="utf-8" name="saisie" enctype="multipart/form-data">

				<?php
				// Add hidden field for original ID (required for MODIFICATION to work with race condition fix)
				if (isset($kid) && isset($$kid)) {
					echo '<input type="hidden" name="original_' . $kid . '" value="' . $$kid . '" />';
				}
				?>

				<?= ($this->gvvmetadata->form('user_roles_per_section', array(
					'user_id' => $user_id,
					'types_roles_id' => $types_roles_id,
					'section_id' => $section_id,
				))); ?>

				<?= validation_button($action); ?>

			</form>
		</div>
	</div>
</div>