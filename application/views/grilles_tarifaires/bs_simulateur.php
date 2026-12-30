<!-- VIEW: application/views/grilles_tarifaires/bs_simulateur.php -->
<?php
/**
 * Simulateur : facturation d'un vol fictif par une version des grilles
 *
 * @var array  $grille   version essayée
 * @var string $section  sections où elle s'applique
 * @var bool   $possible la section affichée est concernée
 * @var array  $champs   nom => (type, valeur initiale, choix)
 * @var array  $libelles nom => libellé
 * @var array  $saisie   nom => texte saisi
 * @var array  $pilotes  identifiant => nom
 * @var string $refus    motif du refus, vide sinon
 * @var array|null $achats résultat, NULL si rien n'est calculé
 * @var array  $tickets  tickets décomptés : pilote, quantite, nom
 * @var array  $appliquees grille => rangs des lignes qui correspondent
 */
$ligne = function ($composante, $rang) {
    return sprintf($this->lang->line('grilles_sim_ligne'),
        $this->lang->line('grilles_composante_' . $composante), $rang);
};
$nombre = function ($valeur) {
    return number_format((float) $valeur, 2, ',', ' ');
};
$types = array('date' => 'type="date"',
    'nombre' => 'type="text" inputmode="decimal"',
    'entier' => 'type="text" inputmode="numeric"',
    'heure' => 'type="text" placeholder="14:05"',
    'duree' => 'type="text" placeholder="1:30"');
?>
<div id="body" class="body container-fluid">
<p class="mb-2">
    <a href="<?= site_url('grilles_tarifaires/page/' . $grille['domaine']) ?>" class="btn btn-outline-primary btn-sm"><i class="fas fa-arrow-left me-1"></i><?= $this->lang->line('grilles_retour') ?></a>
    <a href="<?= site_url('grilles_tarifaires/edit/' . $grille['id']) ?>" class="btn btn-outline-primary btn-sm"><i class="fas fa-table me-1"></i><?= sprintf($this->lang->line('grilles_version'), $grille['version']) ?></a>
</p>
<h3><?= $this->lang->line('grilles_sim_titre') ?> (<?= $this->lang->line('grilles_domaine_' . $grille['domaine']) ?>) —
    <?= sprintf($this->lang->line('grilles_version'), $grille['version']) ?>
    <span class="fs-6"><?php $this->load->view('grilles_tarifaires/bs_statut', array('statut' => $grille['statut'])); ?></span></h3>
<p><?= $this->lang->line('grilles_section') ?> : <strong><?= htmlspecialchars($section) ?></strong></p>
<?php if (!$possible): ?>
<div class="alert alert-warning" id="sim-section"><?= $this->lang->line('grilles_sim_section') ?></div>
<?php else: ?>
<p class="text-muted"><?= $this->lang->line('grilles_sim_aide') ?></p>
<form method="post" id="sim-form" action="<?= site_url('grilles_tarifaires/simulateur/' . $grille['id']) ?>">
    <div class="row g-2">
        <?php foreach ($champs as $nom => $champ): ?>
        <?php if ($champ[0] === 'case'): ?>
        <div class="col-12 col-md-4 d-flex align-items-end">
            <div class="form-check">
                <input type="checkbox" class="form-check-input" name="<?= $nom ?>" id="sim-<?= $nom ?>" value="1"<?= $saisie[$nom] !== '' ? ' checked' : '' ?>>
                <label class="form-check-label" for="sim-<?= $nom ?>"><?= $libelles[$nom] ?></label>
            </div>
        </div>
        <?php else: ?>
        <div class="col-12 col-md-4">
            <label class="form-label" for="sim-<?= $nom ?>"><?= $libelles[$nom] ?></label>
            <?php if (isset($types[$champ[0]])): ?>
            <input <?= $types[$champ[0]] ?> class="form-control" name="<?= $nom ?>" id="sim-<?= $nom ?>" required value="<?= htmlspecialchars($saisie[$nom]) ?>">
            <?php else: ?>
            <select class="form-select" name="<?= $nom ?>" id="sim-<?= $nom ?>">
                <?php foreach ($champ[2] as $valeur => $texte): ?>
                <option value="<?= htmlspecialchars($valeur) ?>"<?= (string) $valeur === (string) $saisie[$nom] ? ' selected' : '' ?>><?= htmlspecialchars((string) $texte) ?></option>
                <?php endforeach; ?>
            </select>
            <?php endif; ?>
        </div>
        <?php endif; ?>
        <?php endforeach; ?>
    </div>
    <button type="submit" name="simuler" value="1" class="btn btn-primary mt-3" id="sim-calculer"><i class="fas fa-calculator"></i> <?= $this->lang->line('grilles_sim_calculer') ?></button>
</form>

<?php if ($refus !== ''): ?>
<div class="alert alert-danger mt-3" id="sim-refus"><strong><?= $this->lang->line('grilles_sim_refuse') ?></strong> <?= htmlspecialchars($refus) ?></div>
<?php elseif ($achats !== NULL): ?>
<h5 class="mt-3"><?= $this->lang->line('grilles_sim_resultat') ?></h5>
<?php if (!$achats && !$tickets): ?>
<div class="alert alert-info" id="sim-rien"><?= $this->lang->line('grilles_sim_rien') ?></div>
<?php elseif ($achats): ?>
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
        <td><?= htmlspecialchars(isset($pilotes[$a['pilote']])
            ? $pilotes[$a['pilote']] : $a['pilote']) ?></td>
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
<?php foreach (array('tickets' => -1, 'credits' => 1) as $cle => $signe):
    $mouvements = array_filter($tickets, function ($t) use ($signe) {
        return $t['quantite'] * $signe > 0;
    });
    if ($mouvements): ?>
<p id="sim-<?= $cle ?>"><strong><?= $this->lang->line('grilles_sim_' . $cle) ?></strong> :
    <?= htmlspecialchars(implode(', ', array_map(function ($t) use ($pilotes) {
        return sprintf($this->lang->line('grilles_sim_ticket'),
            str_replace('.', ',', abs($t['quantite'])), $t['nom'],
            isset($pilotes[$t['pilote']])
                ? $pilotes[$t['pilote']] : $t['pilote']);
    }, $mouvements))) ?></p>
<?php endif; endforeach; ?>
<p class="mb-0"><?= $this->lang->line('grilles_sim_appliquees') ?></p>
<ul id="sim-appliquees">
<?php foreach ($appliquees as $composante => $rangs): foreach ($rangs as $rang): ?>
    <li><?= $ligne($composante, $rang) ?></li>
<?php endforeach; endforeach; ?>
</ul>
<?php endif; ?>
<?php endif; ?>
</div>
