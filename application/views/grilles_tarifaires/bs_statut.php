<?php
/** @var string $statut brouillon, active ou archivee */
$couleurs = array('brouillon' => 'bg-warning text-dark',
    'active' => 'bg-success', 'archivee' => 'bg-secondary');
?>
<span class="badge <?= $couleurs[$statut] ?>"><?= $this->lang->line('grilles_statut_' . $statut) ?></span>
