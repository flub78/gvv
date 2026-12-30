<!-- VIEW: application/views/grilles_tarifaires/bs_liste.php -->
<?php
/**
 * Versions des grilles tarifaires
 *
 * @var string $domaine     avion ou planeur
 * @var array $domaines     domaines, un onglet pour chacun
 * @var array $reprises     modules dont un brouillon peut partir
 * @var array $en_vigueur   section, config (NULL si aucune)
 * @var array $versions     versions, avec section_nom et modifiable
 * @var array $cibles       sections où créer une version ('' = commune)
 * @var bool  $module_actif la facturation configurable est choisie
 */
$auteur = function ($login) {
    return $login ? htmlspecialchars($login) : '—';
};
$lien = function ($config) {
    return '<a href="' . site_url('grilles_tarifaires/edit/' . $config['id'])
        . '">' . sprintf($this->lang->line('grilles_version'),
            $config['version']) . '</a>';
};
$action = function ($methode, $id, $classe, $icone, $texte, $question = '') {
    $confirmer = $question === '' ? ''
        : ' data-confirmer="' . htmlspecialchars($question) . '"';
    return '<form method="post" class="d-inline border-0 p-0 bg-transparent" action="'
        . site_url("grilles_tarifaires/$methode/$id") . '"' . $confirmer
        . '><button type="submit" class="btn btn-sm ' . $classe . '">'
        . '<i class="fas ' . $icone . '"></i> ' . $texte
        . '</button></form>';
};
?>
<div id="body" class="body container-fluid">
<h3><i class="fas fa-table text-primary me-2"></i><?= $this->lang->line('grilles_titre') ?></h3>
<?php $this->load->view('grilles_tarifaires/bs_compte_rendu'); ?>
<p class="text-muted"><?= $this->lang->line('grilles_aide') ?>
    <a href="https://github.com/flub78/gvv/blob/main/doc/users/fr/06_facturation.md#basculer-vers-la-facturation-configurable" target="_blank" rel="noopener noreferrer" id="grilles-guide"><i class="fas fa-book"></i> <?= $this->lang->line('grilles_guide') ?></a>
</p>
<div class="alert alert-<?= $module_actif ? 'info' : 'secondary' ?>" id="grilles-module">
    <i class="fas fa-info-circle me-1"></i>
    <?= $this->lang->line($module_actif ? 'grilles_module_actif' : 'grilles_module_inactif') ?>
</div>

<ul class="nav nav-tabs mb-3" id="grilles-domaines">
<?php foreach ($domaines as $d): ?>
    <li class="nav-item"><a class="nav-link<?= $d === $domaine ? ' active' : '' ?>"<?= $d === $domaine ? ' aria-current="page"' : '' ?> href="<?= site_url('grilles_tarifaires/page/' . $d) ?>"><?= $this->lang->line('grilles_domaine_' . $d) ?></a></li>
<?php endforeach; ?>
</ul>

<h5><?= $this->lang->line('grilles_en_vigueur') ?></h5>
<table class="table table-sm table-striped w-auto" id="grilles-en-vigueur">
    <thead><tr>
        <th><?= $this->lang->line('grilles_section') ?></th>
        <th><?= $this->lang->line('grilles_appliquees') ?></th>
        <th><?= $this->lang->line('grilles_depuis') ?></th>
    </tr></thead>
    <tbody>
    <?php foreach ($en_vigueur as $e): $c = $e['config']; ?>
    <tr>
        <td><?= htmlspecialchars($e['section']) ?></td>
        <?php if ($c): ?>
        <td><?= $lien($c) ?> (<?= $this->lang->line($c['club'] === NULL ? 'grilles_commune' : 'grilles_propre') ?>)</td>
        <td><?= date_db2ht($c['date_effet']) ?></td>
        <?php else: ?>
        <td colspan="2" class="text-danger"><?= $this->lang->line('grilles_aucune') ?></td>
        <?php endif; ?>
    </tr>
    <?php endforeach; ?>
    </tbody>
</table>

<h5><?= $this->lang->line('grilles_versions') ?></h5>
<?php if (!$versions): ?>
<p id="grilles-vide"><?= $this->lang->line('grilles_pas_de_version') ?></p>
<?php else: ?>
<div class="table-responsive">
<table class="table table-sm table-striped align-middle" id="grilles-versions">
    <thead><tr>
        <th><?= $this->lang->line('grilles_col_version') ?></th>
        <th><?= $this->lang->line('grilles_section') ?></th>
        <th><?= $this->lang->line('grilles_statut') ?></th>
        <th><?= $this->lang->line('grilles_date_effet') ?></th>
        <th><?= $this->lang->line('grilles_commentaire') ?></th>
        <th><?= $this->lang->line('grilles_cree') ?></th>
        <th><?= $this->lang->line('grilles_modifie') ?></th>
        <th></th>
    </tr></thead>
    <tbody>
    <?php foreach ($versions as $v): ?>
    <tr data-version="<?= (int) $v['version'] ?>">
        <td><?= $lien($v) ?></td>
        <td><?= $v['club'] === NULL ? $this->lang->line('grilles_commune') : htmlspecialchars($v['section_nom']) ?></td>
        <td><?php $this->load->view('grilles_tarifaires/bs_statut', array('statut' => $v['statut'])); ?></td>
        <td><?= date_db2ht($v['date_effet']) ?></td>
        <td><?= htmlspecialchars((string) $v['commentaire']) ?></td>
        <td><?= $auteur($v['created_by']) ?>, <?= date_db2ht(substr((string) $v['created_at'], 0, 10)) ?></td>
        <td><?php if ($v['updated_at']): ?><?= $auteur($v['updated_by']) ?>, <?= date_db2ht(substr($v['updated_at'], 0, 10)) ?><?php endif; ?></td>
        <td class="text-nowrap">
            <a class="btn btn-sm btn-outline-primary" href="<?= site_url('grilles_tarifaires/edit/' . $v['id']) ?>">
                <?php if ($v['modifiable'] && $v['statut'] === 'brouillon'): ?>
                <i class="fas fa-edit"></i> <?= $this->lang->line('grilles_modifier') ?>
                <?php else: ?>
                <i class="fas fa-eye"></i> <?= $this->lang->line('grilles_consulter') ?>
                <?php endif; ?>
            </a>
            <a class="btn btn-sm btn-outline-primary" href="<?= site_url('grilles_tarifaires/simulateur/' . $v['id']) ?>"><i class="fas fa-calculator"></i> <?= $this->lang->line('grilles_simuler') ?></a>
            <a class="btn btn-sm btn-outline-secondary" href="<?= site_url('grilles_tarifaires/exporter/' . $v['id']) ?>" title="<?= $this->lang->line('grilles_exporter_aide') ?>"><i class="fas fa-file-download"></i> <?= $this->lang->line('grilles_exporter') ?></a>
            <?php if ($cibles): ?>
            <form method="post" class="d-inline border-0 p-0 bg-transparent" action="<?= site_url('grilles_tarifaires/creer') ?>">
                <input type="hidden" name="domaine" value="<?= $domaine ?>">
                <input type="hidden" name="source" value="<?= (int) $v['id'] ?>">
                <input type="hidden" name="club" value="<?= isset($cibles[(string) $v['club']]) ? $v['club'] : key($cibles) ?>">
                <button type="submit" class="btn btn-sm btn-outline-secondary" title="<?= $this->lang->line('grilles_copier_aide') ?>"><i class="fas fa-copy"></i> <?= $this->lang->line('grilles_copier') ?></button>
            </form>
            <?php endif; ?>
            <?php if ($v['modifiable'] && $v['statut'] === 'brouillon'): ?>
            <?= $action('supprimer', $v['id'], 'btn-outline-danger', 'fa-trash', $this->lang->line('grilles_supprimer'), $this->lang->line('grilles_supprimer_question')) ?>
            <?php elseif ($v['modifiable'] && $v['statut'] === 'active'): ?>
            <?= $action('archiver', $v['id'], 'btn-outline-danger', 'fa-archive', $this->lang->line('grilles_archiver'), $this->lang->line('grilles_archiver_question')) ?>
            <?php endif; ?>
        </td>
    </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
<?php endif; ?>

<?php if ($cibles): ?>
<h5><?= $this->lang->line('grilles_nouvelle') ?></h5>
<form method="post" action="<?= site_url('grilles_tarifaires/creer') ?>" class="row g-2 align-items-end" id="grilles-creer">
    <input type="hidden" name="domaine" value="<?= $domaine ?>">
    <div class="col-auto">
        <label class="form-label" for="grilles-club"><?= $this->lang->line('grilles_section') ?></label>
        <select name="club" id="grilles-club" class="form-select">
        <?php foreach ($cibles as $id => $nom): ?>
            <option value="<?= $id ?>"><?= htmlspecialchars($nom) ?></option>
        <?php endforeach; ?>
        </select>
    </div>
    <div class="col-auto">
        <label class="form-label" for="grilles-source"><?= $this->lang->line('grilles_partir_de') ?></label>
        <select name="source" id="grilles-source" class="form-select">
            <?php foreach ($reprises as $module): ?>
            <option value="<?= $module ?>"><?= $this->lang->line('grilles_' . $module) ?></option>
            <?php endforeach; ?>
            <?php foreach ($versions as $v): ?>
            <option value="<?= (int) $v['id'] ?>"><?= sprintf($this->lang->line('grilles_version'), $v['version']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-auto">
        <button type="submit" class="btn btn-primary"><i class="fas fa-plus"></i> <?= $this->lang->line('grilles_creer') ?></button>
    </div>
</form>
<?php if ($peut_importer): ?>
<h5 class="mt-3"><?= $this->lang->line('grilles_importer') ?></h5>
<p class="text-muted"><?= $this->lang->line('grilles_importer_aide') ?></p>
<form method="post" enctype="multipart/form-data" action="<?= site_url('grilles_tarifaires/importer') ?>" class="row g-2 align-items-end" id="grilles-importer">
    <input type="hidden" name="domaine" value="<?= $domaine ?>">
    <div class="col-auto">
        <label class="form-label" for="grilles-import-club"><?= $this->lang->line('grilles_section') ?></label>
        <select name="club" id="grilles-import-club" class="form-select">
        <?php foreach ($cibles as $id => $nom): ?>
            <option value="<?= $id ?>"><?= htmlspecialchars($nom) ?></option>
        <?php endforeach; ?>
        </select>
    </div>
    <div class="col-auto">
        <label class="form-label" for="grilles-fichier"><?= $this->lang->line('grilles_fichier') ?></label>
        <input type="file" name="fichier" id="grilles-fichier" accept=".csv,text/csv" required class="form-control">
    </div>
    <div class="col-auto">
        <button type="submit" class="btn btn-primary"><i class="fas fa-file-upload"></i> <?= $this->lang->line('grilles_examiner') ?></button>
    </div>
</form>
<?php endif; ?>
<?php else: ?>
<p class="text-muted" id="grilles-lecture-seule"><?= $this->lang->line('grilles_lecture_seule') ?></p>
<?php endif; ?>
</div>
<?php $this->load->view('grilles_tarifaires/bs_confirmation'); ?>
