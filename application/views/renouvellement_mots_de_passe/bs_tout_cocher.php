<?php
/**
 * Vue partielle : la case « tout » d'un tableau coche ou décoche ses lignes,
 * et reste cochée tant qu'elles le sont toutes.
 */
?>
<script>
(function () {
	var tout = document.getElementById('tout');
	var lignes = tout.closest('table').querySelectorAll('tbody [type="checkbox"]');
	tout.closest('table').addEventListener('change', function (e) {
		if (e.target === tout) {
			lignes.forEach(function (c) { c.checked = tout.checked; });
		}
		tout.checked = Array.from(lignes).every(function (c) { return c.checked; });
	});
})();
</script>
