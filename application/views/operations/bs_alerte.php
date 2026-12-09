<?php
/**
 * Alerte des opérations serveur à faire (conception multi-clubs §14, EF41).
 *
 * Refermée, elle reste masquée pour la session du navigateur seulement :
 * elle revient à la session suivante tant que les opérations ne sont pas
 * faites, et dès qu'une nouvelle opération apparaît.
 *
 * @var Operation_serveur[] $operations_a_faire
 */
if (empty($operations_a_faire)) {
    return;
}
$this->lang->load('operations');
$CI =& get_instance();
$contexte = $CI->operations_serveur->contexte();
$securite = Operations_serveur::contient_securite($operations_a_faire);
$signature = implode('-', array_map(function ($operation) {
    return $operation->numero();
}, $operations_a_faire));
?>
<div class="alert <?= $securite ? 'alert-danger' : 'alert-warning' ?> alert-dismissible fade show" role="alert"
     id="operationsServeurAlert" data-signature="<?= html_escape($signature) ?>">
    <h5 class="alert-heading">
        <i class="fas fa-server" aria-hidden="true"></i>
        <?= $this->lang->line('operations_alerte_titre') ?>
    </h5>
    <p><?= $this->lang->line('operations_alerte_texte') ?></p>
    <?php foreach ($operations_a_faire as $operation): ?>
    <?php $nom = $operation->nom(); ?>
    <div class="mb-2 operation-serveur" data-operation="<?= html_escape($nom) ?>">
        <strong><?= sprintf('%03d', $operation->numero()) ?> — <?= html_escape($this->lang->line('operations_' . $nom . '_titre')) ?></strong>
        <span class="badge <?= $operation->securite() ? 'bg-danger' : 'bg-secondary' ?>"><?= html_escape($this->lang->line('operations_' . $operation->nature())) ?></span>
        <div class="small"><?= html_escape($this->lang->line('operations_' . $nom . '_explication')) ?></div>
        <div class="small mt-1"><?= $this->lang->line('operations_commande') ?> : <code><?= html_escape($operation->commande($contexte)) ?></code></div>
        <div class="small"><?= $this->lang->line('operations_annulation') ?> : <code><?= html_escape($operation->annulation($contexte)) ?></code></div>
        <?php if ($operation->documentation()): ?>
        <div class="small"><?= $this->lang->line('operations_documentation') ?> : <code><?= html_escape($operation->documentation()) ?></code></div>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="<?= html_escape($this->lang->line('operations_fermer')) ?>"></button>
</div>
<script>
(function () {
    var alerte = document.getElementById('operationsServeurAlert');
    if (!alerte) { return; }
    var cle = 'gvv_operations_serveur_masquees';
    try {
        if (sessionStorage.getItem(cle) === alerte.dataset.signature) {
            alerte.remove();
            return;
        }
        alerte.addEventListener('closed.bs.alert', function () {
            sessionStorage.setItem(cle, alerte.dataset.signature);
        });
    } catch (e) { /* stockage indisponible : l'alerte reste affichée */ }
})();
</script>
