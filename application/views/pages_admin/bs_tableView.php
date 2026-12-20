<!-- VIEW: application/views/pages_admin/bs_tableView.php -->
<?php
/**
 * Liste des pages statiques (administration du club).
 */
$this->load->view('bs_header');
$this->load->view('bs_menu');
$this->load->view('bs_banner');

// L'adresse mène à la page telle que les membres la lisent
$lignes = array();
foreach ($select_result as $row) {
    // Nom repris dans la confirmation de suppression
    $row['image'] = htmlspecialchars(
        str_replace(array('"', "'"), '', $row['titre']), ENT_QUOTES, 'UTF-8');
    $row['titre'] = htmlspecialchars($row['titre'], ENT_QUOTES, 'UTF-8');
    $row['slug'] = '<a href="' . site_url('pages/' . $row['slug']) . '">'
        . htmlspecialchars('pages/' . $row['slug'], ENT_QUOTES, 'UTF-8')
        . '</a>';
    $lignes[] = $row;
}
?>
<div id="body" class="body container-fluid">
    <h3><i class="fas fa-file-alt text-primary me-1"></i><?= $this->lang->line('pages_admin_titre') ?></h3>
    <p class="text-muted"><?= $this->lang->line('pages_admin_intro') ?></p>

    <?= render_flash($this->session) ?>

    <div class="mb-3 d-flex flex-wrap gap-2 align-items-start">
        <a href="<?= site_url('pages_admin/create') ?>" class="btn btn-sm btn-success">
            <i class="fas fa-plus" aria-hidden="true"></i>
            <?= $this->lang->line('pages_admin_nouvelle') ?>
        </a>
        <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="collapse"
            data-bs-target="#import-page" aria-expanded="false" aria-controls="import-page" id="ouvrir-import">
            <i class="fas fa-file-import" aria-hidden="true"></i>
            <?= $this->lang->line('pages_import') ?>
        </button>
    </div>
    <div class="collapse mb-3" id="import-page">
        <form method="post" enctype="multipart/form-data" class="row g-2 align-items-center"
            action="<?= site_url('pages_admin/importer') ?>">
            <div class="col-auto">
                <input type="file" name="archive" id="archive" class="form-control form-control-sm"
                    accept=".zip,application/zip" required>
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-sm btn-primary" id="importer">
                    <i class="fas fa-upload me-1" aria-hidden="true"></i><?= $this->lang->line('pages_import_envoyer') ?>
                </button>
            </div>
            <div class="col-12 form-text">
                <?= sprintf($this->lang->line('pages_import_aide'), ini_get('upload_max_filesize')) ?>
            </div>
        </form>
    </div>

    <?= $this->gvvmetadata->table('vue_pages', array(
        'controller' => $controller,
        'actions' => array('edit', 'delete'),
        'fields' => array('titre', 'slug', 'etat', 'acces', 'nb_emplacements',
            'updated_at', 'updated_by'),
        'mode' => 'rw',
        'class' => 'datatable table table-striped',
    ), $lignes) ?>
</div>
