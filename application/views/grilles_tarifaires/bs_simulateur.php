<!-- VIEW: application/views/grilles_tarifaires/bs_simulateur.php -->
<?php
/**
 * Simulateur : facturation d'un vol fictif par une version des grilles
 *
 * @var array  $grille   version essayée
 * @var string $section  sections où elle s'applique
 * @var bool   $possible la section affichée est concernée
 * @var array  $vol      saisie
 * @var array  $choix    listes : champ => (valeur => texte)
 * @var string $refus    motif du refus, vide sinon
 * @var array|null $achats résultat, NULL si rien n'est calculé
 * @var array  $appliquees grille => rangs des lignes qui correspondent
 */
$ligne = function ($composante, $rang) {
    return sprintf($this->lang->line('grilles_sim_ligne'),
        $this->lang->line('grilles_composante_' . $composante), $rang);
};
$nombre = function ($valeur) {
    return number_format((float) $valeur, 2, ',', ' ');
};
$libelles = array('vamacid' => 'grilles_ed_col_machine',
    'vacategorie' => 'grilles_ed_col_type_vol');
$liste = function ($champ) use ($choix, $libelles, &$vol) {
    $cle = isset($libelles[$champ]) ? $libelles[$champ] : "grilles_sim_$champ";
    $html = '<div class="col-12 col-md-4"><label class="form-label" for="sim-' . $champ . '">'
        . $this->lang->line($cle) . '</label><select class="form-select" name="'
        . $champ . '" id="sim-' . $champ . '">';
    foreach ($choix[$champ] as $valeur => $texte) {
        $html .= '<option value="' . htmlspecialchars($valeur) . '"'
            . ((string) $valeur === (string) $vol[$champ] ? ' selected' : '')
            . '>' . htmlspecialchars((string) $texte) . '</option>';
    }
    return $html . '</select></div>';
};
?>
<div id="body" class="body container-fluid">
<p class="mb-2">
    <a href="<?= site_url('grilles_tarifaires/page') ?>" class="btn btn-outline-primary btn-sm"><i class="fas fa-arrow-left me-1"></i><?= $this->lang->line('grilles_retour') ?></a>
    <a href="<?= site_url('grilles_tarifaires/edit/' . $grille['id']) ?>" class="btn btn-outline-primary btn-sm"><i class="fas fa-table me-1"></i><?= sprintf($this->lang->line('grilles_version'), $grille['version']) ?></a>
</p>
<h3><?= $this->lang->line('grilles_sim_titre') ?> —
    <?= sprintf($this->lang->line('grilles_version'), $grille['version']) ?>
    <span class="fs-6"><?php $this->load->view('grilles_tarifaires/bs_statut', array('statut' => $grille['statut'])); ?></span></h3>
<p><?= $this->lang->line('grilles_section') ?> : <strong><?= htmlspecialchars($section) ?></strong></p>
<?php if (!$possible): ?>
<div class="alert alert-warning" id="sim-section"><?= $this->lang->line('grilles_sim_section') ?></div>
<?php else: ?>
<p class="text-muted"><?= $this->lang->line('grilles_sim_aide') ?></p>
<form method="post" id="sim-form" action="<?= site_url('grilles_tarifaires/simulateur/' . $grille['id']) ?>">
    <div class="row g-2">
        <div class="col-12 col-md-4">
            <label class="form-label" for="sim-vadate"><?= $this->lang->line('grilles_sim_vadate') ?></label>
            <input type="date" class="form-control" name="vadate" id="sim-vadate" required value="<?= htmlspecialchars($vol['vadate']) ?>">
        </div>
        <?= $liste('vamacid') ?>
        <?= $liste('vapilid') ?>
        <?php foreach (array('vacdeb', 'vaduree') as $champ): ?>
        <div class="col-12 col-md-4">
            <label class="form-label" for="sim-<?= $champ ?>"><?= $this->lang->line('grilles_sim_' . $champ) ?></label>
            <input type="text" inputmode="decimal" class="form-control" name="<?= $champ ?>" id="sim-<?= $champ ?>" required value="<?= htmlspecialchars(str_replace('.', ',', $vol[$champ])) ?>">
        </div>
        <?php endforeach; ?>
        <?= $liste('vacategorie') ?>
        <div class="col-12 col-md-4 d-flex align-items-end">
            <div class="form-check">
                <input type="checkbox" class="form-check-input" name="vadc" id="sim-vadc" value="1"<?= $vol['vadc'] ? ' checked' : '' ?>>
                <label class="form-check-label" for="sim-vadc"><?= $this->lang->line('grilles_ed_col_double_commande') ?></label>
            </div>
        </div>
        <?php if (count($choix['payeur']) > 1): ?>
        <?= $liste('payeur') ?>
        <?= $liste('pourcentage') ?>
        <?php else: ?>
        <input type="hidden" name="pourcentage" value="0">
        <?php endif; ?>
    </div>
    <button type="submit" name="simuler" value="1" class="btn btn-primary mt-3" id="sim-calculer"><i class="fas fa-calculator"></i> <?= $this->lang->line('grilles_sim_calculer') ?></button>
</form>

<?php if ($refus !== ''): ?>
<div class="alert alert-danger mt-3" id="sim-refus"><strong><?= $this->lang->line('grilles_sim_refuse') ?></strong> <?= htmlspecialchars($refus) ?></div>
<?php elseif ($achats !== NULL): ?>
<h5 class="mt-3"><?= $this->lang->line('grilles_sim_resultat') ?></h5>
<?php if (!$achats): ?>
<div class="alert alert-info" id="sim-rien"><?= $this->lang->line('grilles_sim_rien') ?></div>
<?php else: ?>
<div class="table-responsive">
<table class="table table-sm table-striped" id="sim-resultat">
    <thead><tr>
        <th><?= $this->lang->line('grilles_ed_col_produit') ?></th>
        <th class="text-end"><?= $this->lang->line('grilles_ed_col_quantite') ?></th>
        <th class="text-end"><?= $this->lang->line('grilles_sim_prix') ?></th>
        <th class="text-end"><?= $this->lang->line('grilles_sim_montant') ?></th>
        <th><?= $this->lang->line('grilles_ed_col_libelle') ?></th>
        <th><?= $this->lang->line('grilles_ed_col_facture_a') ?></th>
        <th><?= $this->lang->line('grilles_sim_pourquoi') ?></th>
    </tr></thead>
    <tbody>
    <?php $total = 0; foreach ($achats as $a): $montant = round($a['quantite'] * $a['prix'], 2); $total += $montant; ?>
    <tr>
        <td><?= htmlspecialchars($a['produit']) ?></td>
        <td class="text-end"><?= $nombre($a['quantite']) ?></td>
        <td class="text-end"><?= $nombre($a['prix']) ?> €</td>
        <td class="text-end"><?= $nombre($montant) ?> €</td>
        <td><?= htmlspecialchars($a['description']) ?></td>
        <td><?= htmlspecialchars($choix['vapilid'][$a['pilote']]) ?></td>
        <td><?= $ligne($a['origine']['composante'], $a['origine']['rang']) ?></td>
    </tr>
    <?php endforeach; ?>
    </tbody>
    <tfoot><tr>
        <th colspan="3"><?= $this->lang->line('grilles_sim_total') ?></th>
        <th class="text-end" id="sim-total"><?= $nombre($total) ?> €</th>
        <th colspan="3"></th>
    </tr></tfoot>
</table>
</div>
<?php endif; ?>
<p class="mb-0"><?= $this->lang->line('grilles_sim_appliquees') ?></p>
<ul id="sim-appliquees">
<?php foreach ($appliquees as $composante => $rangs): foreach ($rangs as $rang): ?>
    <li><?= $ligne($composante, $rang) ?></li>
<?php endforeach; endforeach; ?>
</ul>
<?php endif; ?>
<?php endif; ?>
</div>
