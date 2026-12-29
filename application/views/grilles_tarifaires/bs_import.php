<!-- VIEW: application/views/grilles_tarifaires/bs_import.php -->
<?php
/**
 * Ce que changerait un fichier chargé, avant la création du brouillon
 *
 * @var string $fichier     nom du fichier
 * @var array  $grille      configuration lue
 * @var string $section
 * @var array  $erreurs     ce qui empêche la lecture
 * @var array  $a_corriger  ce qui empêchera l'activation
 * @var array|null $actuelle version en vigueur à la date d'effet
 * @var array  $differences lignes : etat, cellules
 */
$etats = array('+' => array('table-success', 'import_ajoutee'),
    '-' => array('table-danger', 'import_retiree'));
$titres = array('grilles_ed_col_type_vol', 'grilles_ed_col_double_commande',
    'grilles_ed_col_machine', 'grilles_ed_col_produit',
    'grilles_ed_col_defaut', 'grilles_ed_col_quantite',
    'grilles_ed_col_libelle', 'grilles_ed_col_facture_a',
    'grilles_ed_col_prix_nul');
$changements = array_filter($differences, function ($d) {
    return $d['etat'] !== '=';
});
?>
<div id="body" class="body container-fluid">
<p class="mb-2"><a href="<?= site_url('grilles_tarifaires/page') ?>" class="btn btn-outline-primary btn-sm"><i class="fas fa-arrow-left me-1"></i><?= $this->lang->line('grilles_retour') ?></a></p>
<h3><?= $this->lang->line('grilles_importer') ?></h3>
<p><?= $this->lang->line('grilles_fichier') ?> : <strong><?= htmlspecialchars($fichier) ?></strong><br>
<?= $this->lang->line('grilles_section') ?> : <strong><?= htmlspecialchars($section) ?></strong></p>
<?php foreach (array('danger' => $erreurs, 'warning' => $a_corriger) as $type => $messages): if ($messages): ?>
<div class="alert alert-<?= $type ?>" id="import-<?= $type ?>">
    <?= $this->lang->line($type === 'danger' ? 'grilles_import_erreurs' : 'grilles_import_a_corriger') ?>
    <ul class="mb-0">
    <?php foreach ($messages as $message): ?>
        <li><?= htmlspecialchars($message) ?></li>
    <?php endforeach; ?>
    </ul>
</div>
<?php endif; endforeach; ?>
<?php if (!$erreurs): ?>
<p><?= $this->lang->line('grilles_date_effet') ?> : <strong><?= date_db2ht($grille['date_effet']) ?></strong><br>
<?= $this->lang->line('grilles_commentaire') ?> : <?= htmlspecialchars($grille['commentaire']) ?></p>
<p id="import-comparaison"><?= $actuelle
    ? sprintf($this->lang->line('grilles_import_compare'), sprintf($this->lang->line('grilles_version'), $actuelle['version']))
    : $this->lang->line('grilles_import_nouvelle') ?></p>
<?php if (!$changements): ?>
<div class="alert alert-info" id="import-identique"><?= $this->lang->line('grilles_import_identique') ?></div>
<?php else: ?>
<div class="table-responsive">
<table class="table table-sm" id="import-differences">
    <thead><tr><th></th><th></th>
    <?php foreach ($titres as $titre): ?><th><?= $this->lang->line($titre) ?></th><?php endforeach; ?>
    </tr></thead>
    <tbody>
    <?php foreach ($changements as $d): list($couleur, $cle) = $etats[$d['etat']];
        list($composante, $type, $dc, $machine, $source, $produit, $defaut, $fonction, $parametre, $libelle, $facture_a, $nul) = $d['cellules'];
        $gratuit = $source === Grilles_vocabulaire::AUCUN;
        $tous = $this->lang->line('grilles_ed_tous');
        $cellules = array($type ?: $tous, $dc ?: $tous, $machine ?: $tous,
            $source === Grilles_vocabulaire::PRODUIT ? $produit : $this->lang->line('grilles_source_' . $source),
            $defaut,
            $gratuit ? '' : $this->lang->line('grilles_quantite_' . $fonction) . ' ' . $parametre,
            $gratuit ? '' : $libelle,
            $gratuit ? '' : $this->lang->line('grilles_facture_' . $facture_a),
            $gratuit ? '' : $this->lang->line('grilles_ed_' . $nul)); ?>
    <tr class="<?= $couleur ?>" data-etat="<?= $d['etat'] ?>">
        <td><?= $this->lang->line('grilles_' . $cle) ?></td>
        <td><?= $this->lang->line('grilles_composante_' . $composante) ?></td>
        <?php foreach ($cellules as $cellule): ?><td><?= htmlspecialchars($cellule) ?></td><?php endforeach; ?>
    </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
<?php endif; ?>
<form method="post" action="<?= site_url('grilles_tarifaires/importer_confirmer') ?>" id="import-form">
    <input type="hidden" name="club" value="<?= $grille['club'] ?>">
    <input type="hidden" name="date_effet" value="<?= htmlspecialchars($grille['date_effet']) ?>">
    <input type="hidden" name="commentaire" value="<?= htmlspecialchars($grille['commentaire']) ?>">
    <input type="hidden" name="lignes" value="<?= htmlspecialchars(json_encode($grille['lignes'])) ?>">
    <button type="submit" class="btn btn-primary" id="import-confirmer"><i class="fas fa-check"></i> <?= $this->lang->line('grilles_import_confirmer') ?></button>
    <a href="<?= site_url('grilles_tarifaires/page') ?>" class="btn btn-secondary"><?= $this->lang->line('grilles_annuler') ?></a>
    <p class="form-text mb-0"><?= $this->lang->line('grilles_import_suite') ?></p>
</form>
<?php endif; ?>
</div>
