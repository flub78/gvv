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
$changements = array_filter($differences, function ($d) {
    return $d['etat'] !== '=';
});
$domaine = $grille['domaine'];
$criteres = Grilles_vocabulaire::CRITERES[$domaine];
$affichees = array_merge($criteres, array('produit', 'defaut', 'quantite',
    'libelle', 'facture_a'), $domaine === 'planeur'
    ? array('paiement') : array(), array('prix_nul'));
$tableau = array();
foreach ($changements as $d) {
    $l = array_combine(Grilles_echange::colonnes($domaine), $d['cellules']);
    $gratuit = $l['produit_source'] === Grilles_vocabulaire::AUCUN;
    $cellules = array_intersect_key($l, array_flip($criteres));
    $cellules['produit'] =
        $l['produit_source'] === Grilles_vocabulaire::PRODUIT
        ? $l['produit']
        : $this->lang->line('grilles_source_' . $l['produit_source']);
    if (!$gratuit) {
        $quantite = $this->lang->line('grilles_quantite_'
            . $l['quantite_fonction']) . ' ' . $l['quantite_parametre'];
        if ($l['quantite_fonction'] === 'tranches') {
            $quantite .= ' ' . $this->lang->line('grilles_ed_seuil') . ' '
                . $l['quantite_seuil'] . ' '
                . $this->lang->line('grilles_ed_pas') . ' '
                . $l['quantite_pas'];
        } else {
            foreach (array('franchise' => 'quantite_seuil',
                'quota' => 'quantite_quota') as $cle => $champ) {
                if (isset($l[$champ]) && $l[$champ] !== '') {
                    $quantite .= ', ' . $this->lang->line('grilles_ed_'
                        . $cle) . ' ' . $l[$champ];
                }
            }
        }
        $credit = $l['produit_source'] === Grilles_vocabulaire::CREDIT;
        $cellules += array(
            'defaut' => $l['produit_defaut'],
            'quantite' => $quantite,
            'libelle' => $l['libelle'],
            'facture_a' => $credit ? '' : $this->lang->line(
                'grilles_facture_' . $l['facture_a']),
            'paiement' => $credit ? $l['ticket_type']
                : (empty($l['ticket_type'])
                ? $this->lang->line('grilles_ed_au_tarif')
                : sprintf($this->lang->line('grilles_ed_avec_ticket'),
                    $l['ticket_type'])),
            'prix_nul' => $credit ? '' : $this->lang->line('grilles_ed_'
                . $l['ignorer_prix_nul']),
        );
    }
    $tableau[] = array('etat' => $d['etat'], 'grille' => $l['grille'],
        'cellules' => $cellules);
}
if ($domaine === 'planeur') {
    // La plupart des critères ne servent pas : ils sont omis
    $affichees = array_filter($affichees, function ($c) use ($tableau) {
        return array_filter(array_column(array_column($tableau,
            'cellules'), $c), 'strlen');
    });
}
?>
<div id="body" class="body container-fluid">
<p class="mb-2"><a href="<?= site_url('grilles_tarifaires/page/' . $grille['domaine']) ?>" class="btn btn-outline-primary btn-sm"><i class="fas fa-arrow-left me-1"></i><?= $this->lang->line('grilles_retour') ?></a></p>
<h3><?= $this->lang->line('grilles_importer') ?> (<?= $this->lang->line('grilles_domaine_' . $grille['domaine']) ?>)</h3>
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
    <?php foreach ($affichees as $c): ?><th><?= $this->lang->line('grilles_ed_col_' . $c) ?></th><?php endforeach; ?>
    </tr></thead>
    <tbody>
    <?php foreach ($tableau as $d): list($couleur, $cle) = $etats[$d['etat']]; ?>
    <tr class="<?= $couleur ?>" data-etat="<?= $d['etat'] ?>">
        <td><?= $this->lang->line('grilles_' . $cle) ?></td>
        <td><?= $this->lang->line('grilles_composante_' . $d['grille']) ?></td>
        <?php foreach ($affichees as $c):
            $texte = isset($d['cellules'][$c]) ? $d['cellules'][$c] : '';
            if ($texte === '' && in_array($c, $criteres, TRUE)) {
                $texte = $this->lang->line('grilles_ed_tous');
            } ?><td<?= $c === 'libelle' ? ' style="white-space: pre-wrap"' : '' ?>><?= htmlspecialchars($texte) ?></td><?php endforeach; ?>
    </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
<?php endif; ?>
<form method="post" action="<?= site_url('grilles_tarifaires/importer_confirmer') ?>" id="import-form">
    <input type="hidden" name="domaine" value="<?= $domaine ?>">
    <input type="hidden" name="club" value="<?= $grille['club'] ?>">
    <input type="hidden" name="date_effet" value="<?= htmlspecialchars($grille['date_effet']) ?>">
    <input type="hidden" name="commentaire" value="<?= htmlspecialchars($grille['commentaire']) ?>">
    <input type="hidden" name="lignes" value="<?= htmlspecialchars(json_encode($grille['lignes'])) ?>">
    <button type="submit" class="btn btn-primary" id="import-confirmer"><i class="fas fa-check"></i> <?= $this->lang->line('grilles_import_confirmer') ?></button>
    <a href="<?= site_url('grilles_tarifaires/page/' . $grille['domaine']) ?>" class="btn btn-secondary"><?= $this->lang->line('grilles_annuler') ?></a>
    <p class="form-text mb-0"><?= $this->lang->line('grilles_import_suite') ?></p>
</form>
<?php endif; ?>
</div>
