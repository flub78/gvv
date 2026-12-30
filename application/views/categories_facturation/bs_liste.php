<!-- VIEW: application/views/categories_facturation/bs_liste.php -->
<?php
/**
 * Catégories de facturation, et membres qui en ont une
 *
 * @var array $categories avec le nombre de membres
 * @var array $membres membres qui ont une catégorie
 * @var array $pilotes login => nom, tous les membres
 * @var array|false $compte_rendu type et texte
 */
$choix = function ($actuelle) use ($categories) {
    $html = '<option value="">' . $this->lang->line('cat_fact_aucune')
        . '</option>';
    foreach ($categories as $c) {
        if ($c['actif'] || $c['id'] == $actuelle) {
            $html .= '<option value="' . $c['id'] . '"'
                . ($c['id'] == $actuelle ? ' selected' : '') . '>'
                . htmlspecialchars($c['nom']) . '</option>';
        }
    }
    return $html;
};
?>
<div id="body" class="body container-fluid">
<h3><i class="fas fa-user-tag text-primary me-2"></i><?= $this->lang->line('cat_fact_titre') ?></h3>
<?php if (!empty($compte_rendu)): ?>
<div class="alert alert-<?= $compte_rendu['type'] ?> alert-dismissible fade show" role="alert" id="cat-compte-rendu">
    <?= htmlspecialchars($compte_rendu['texte']) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
<?php endif; ?>
<p class="text-muted"><?= $this->lang->line('cat_fact_aide') ?></p>
<div class="row g-4">
<div class="col-12 col-xl-6">
    <h5><?= $this->lang->line('cat_fact_categories') ?></h5>
    <div class="table-responsive">
    <table class="table table-sm table-striped align-middle" id="cat-categories">
        <thead><tr>
            <th><?= $this->lang->line('cat_fact_nom') ?></th>
            <th><?= $this->lang->line('cat_fact_proposee') ?></th>
            <th class="text-end"><?= $this->lang->line('cat_fact_membres') ?></th>
            <th></th>
        </tr></thead>
        <tbody>
        <?php foreach ($categories as $c): ?>
        <tr>
            <td><?= htmlspecialchars($c['nom']) ?></td>
            <td><?= $this->lang->line($c['actif'] ? 'grilles_ed_oui' : 'grilles_ed_non') ?></td>
            <td class="text-end"><?= (int) $c['membres'] ?></td>
            <td class="text-nowrap">
                <a class="btn btn-sm btn-outline-primary" href="<?= site_url('categories_facturation/edit/' . $c['id']) ?>"><i class="fas fa-edit"></i> <?= $this->lang->line('grilles_modifier') ?></a>
                <?php if ($c['role'] !== NULL): ?>
                <span class="text-muted small" title="<?= $this->lang->line('cat_fact_systeme_aide') ?>"><i class="fas fa-lock"></i> <?= $this->lang->line('cat_fact_systeme') ?></span>
                <?php else: ?>
                <form method="post" class="d-inline border-0 p-0 bg-transparent" action="<?= site_url('categories_facturation/supprimer/' . $c['id']) ?>" data-confirmer="<?= htmlspecialchars(sprintf($this->lang->line('cat_fact_supprimer_question'), $c['nom'])) ?>">
                    <button type="submit" class="btn btn-sm btn-outline-danger"><i class="fas fa-trash"></i> <?= $this->lang->line('grilles_supprimer') ?></button>
                </form>
                <?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <a class="btn btn-primary btn-sm" href="<?= site_url('categories_facturation/create') ?>"><i class="fas fa-plus"></i> <?= $this->lang->line('cat_fact_ajouter') ?></a>
</div>
<div class="col-12 col-xl-6">
    <h5><?= $this->lang->line('cat_fact_membres') ?></h5>
    <form method="post" id="cat-affecter" class="d-flex flex-wrap gap-2 align-items-end mb-3" action="<?= site_url('categories_facturation/affecter') ?>">
        <div>
            <label class="form-label" for="cat-membre"><?= $this->lang->line('cat_fact_membre') ?></label><br>
            <select name="mlogin" id="cat-membre" class="form-select big_select" required>
                <option value=""></option>
                <?php foreach ($pilotes as $login => $nom): ?>
                <option value="<?= htmlspecialchars($login) ?>"><?= htmlspecialchars($nom) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="form-label" for="cat-categorie"><?= $this->lang->line('cat_fact_categorie') ?></label>
            <select name="categorie" id="cat-categorie" class="form-select"><?= $choix(NULL) ?></select>
        </div>
        <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> <?= $this->lang->line('cat_fact_affecter') ?></button>
    </form>
    <div class="table-responsive">
    <table class="table table-sm table-striped align-middle" id="cat-membres">
        <thead><tr>
            <th><?= $this->lang->line('cat_fact_membre') ?></th>
            <th><?= $this->lang->line('cat_fact_categorie') ?></th>
        </tr></thead>
        <tbody>
        <?php foreach ($membres as $m): $nom = $m['mnom'] . ' ' . $m['mprenom']; ?>
        <tr>
            <td><?= htmlspecialchars($nom) ?></td>
            <td>
                <form method="post" class="d-flex gap-2 border-0 p-0 bg-transparent" action="<?= site_url('categories_facturation/affecter') ?>">
                    <input type="hidden" name="mlogin" value="<?= htmlspecialchars($m['mlogin']) ?>">
                    <select name="categorie" class="form-select form-select-sm w-auto" aria-label="<?= htmlspecialchars($this->lang->line('cat_fact_categorie') . ' : ' . $nom) ?>"><?= $choix($m['categorie_facturation']) ?></select>
                    <button type="submit" class="btn btn-sm btn-outline-primary"><?= $this->lang->line('cat_fact_enregistrer') ?></button>
                </form>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
</div>
</div>
<?php $this->load->view('grilles_tarifaires/bs_confirmation'); ?>
