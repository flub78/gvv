<?php
/**
 * Vue partielle : refus expliqué par DX_Auth (mot de passe actuel faux,
 * nouveau mot de passe refusé...). Rien s'il n'y en a pas.
 */
$erreur = (string) $this->dx_auth->get_auth_error();
if ($erreur === '') {
	return;
}
?>
<div class="alert alert-danger alert-dismissible fade show" role="alert">
	<?= htmlspecialchars($erreur, ENT_QUOTES, 'UTF-8') ?>
	<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
