<?php
/**
 * Vue partielle : règle des mots de passe et robustesse pendant la saisie,
 * à placer sous le champ, dans son formulaire.
 *
 * $champ : id du champ de saisie du nouveau mot de passe
 *
 * L'évaluation est faite par le serveur (auth/robustesse), avec les mêmes
 * règles qu'à l'enregistrement. Si elle échoue, l'indicateur se cache et le
 * formulaire reste utilisable.
 */
$this->lang->load('mot_de_passe');
?>
<div class="form-text" style="max-width:30rem;"><?= $this->lang->line('mdp_aide') ?></div>
<div id="robustesse_<?= $champ ?>" style="max-width:30rem;" aria-live="polite" hidden>
	<div class="progress mt-1" style="height:6px;"><div class="progress-bar"></div></div>
	<small><?= $this->lang->line('mdp_robustesse') ?> : <strong class="robustesse-libelle"></strong>
		<span class="robustesse-message d-block"></span></small>
</div>
<script>
(function () {
	var champ = document.getElementById(<?= json_encode($champ) ?>);
	var zone = document.getElementById(<?= json_encode('robustesse_' . $champ) ?>);
	var barre = zone.querySelector('.progress-bar');
	var attente = null;
	var numero = 0;

	function evaluer() {
		var demande = ++numero;
		if (champ.value === '') {
			zone.hidden = true;
			return;
		}
		var donnees = new URLSearchParams();
		donnees.append('mot_de_passe', champ.value);
		// Ce que le formulaire dit déjà du titulaire
		['username', 'email', 'key', 'gvv_csrf_token'].forEach(function (nom) {
			// Le premier : form.elements rend une liste si le nom est répété
			var c = champ.form.querySelector('[name="' + nom + '"]');
			if (c) donnees.append(nom, c.value);
		});
		fetch(<?= json_encode(site_url('auth/robustesse')) ?>, {
			method: 'POST', body: donnees, credentials: 'same-origin'
		}).then(function (r) {
			if (!r.ok) throw new Error(r.status);
			return r.json();
		}).then(function (r) {
			// Une saisie plus récente est en cours d'évaluation
			if (demande !== numero) return;
			barre.style.width = (20 + 20 * r.niveau) + '%';
			barre.className = 'progress-bar '
				+ (r.accepte ? 'bg-success' : (r.niveau ? 'bg-warning' : 'bg-danger'));
			zone.querySelector('.robustesse-libelle').textContent = r.libelle;
			zone.querySelector('.robustesse-message').textContent = r.message;
			zone.hidden = false;
		}).catch(function () {
			if (demande === numero) zone.hidden = true;
		});
	}

	champ.addEventListener('input', function () {
		clearTimeout(attente);
		attente = setTimeout(evaluer, 300);
	});
})();
</script>
