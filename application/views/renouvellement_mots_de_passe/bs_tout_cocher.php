<?php
/**
 * Vue partielle : la case « tout » d'un tableau coche ou décoche ses lignes,
 * et reste cochée tant qu'elles le sont toutes.
 *
 * $tableau : identifiant du tableau
 */
?>
<script>
(function () {
	var tableau = document.getElementById(<?= json_encode($tableau) ?>);
	var tout = tableau.querySelector('thead [type="checkbox"]');
	var lignes = tableau.querySelectorAll('tbody [type="checkbox"]');
	tableau.addEventListener('change', function (e) {
		if (e.target === tout) {
			lignes.forEach(function (c) { c.checked = tout.checked; });
		}
		tout.checked = Array.from(lignes).every(function (c) { return c.checked; });
	});
})();
</script>
