<!-- VIEW: application/views/pages_admin/bs_formView.php -->
<?php
/**
 * Création et modification d'une page statique : propriétés, accès,
 * contenu markdown avec aperçu, images jointes.
 */
$this->load->view('bs_header');
$this->load->view('bs_menu');
$this->load->view('bs_banner');

$e = function ($s) {
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
};
$nouvelle = empty($page['id']);
?>
<div id="body" class="body container-fluid" style="max-width: 1200px;">
    <h3>
        <i class="fas fa-file-alt text-primary me-1"></i>
        <?= $nouvelle ? $this->lang->line('pages_admin_nouvelle')
            : $e($page['titre']) ?>
    </h3>

    <?= render_flash($this->session) ?>

    <?php if (!empty($erreurs)): ?>
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <?php foreach ($erreurs as $err): ?><div><?= $e($err) ?></div><?php endforeach; ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>

    <?php if (!$nouvelle): ?>
    <p>
        <a href="<?= site_url('pages/' . $page['slug']) ?>" target="_blank" rel="noopener">
            <i class="fas fa-external-link-alt me-1"></i><?= $e(site_url('pages/' . $page['slug'])) ?>
        </a>
    </p>
    <?php endif; ?>

    <form method="post" action="<?= site_url('pages_admin/enregistrer') ?>" id="page-form">
        <input type="hidden" name="id" value="<?= (int) $page['id'] ?>">

        <div class="row g-3 mb-3">
            <div class="col-md-6">
                <?= $this->gvvmetadata->label('pages', 'titre') ?>
                <?= $this->gvvmetadata->input_field('pages', 'titre', $page['titre'], 'rw',
                    array('class' => 'form-control', 'id' => 'titre')) ?>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="slug"><?= $this->lang->line('gvv_pages_field_slug') ?></label>
                <div class="input-group">
                    <span class="input-group-text">pages/</span>
                    <?= $this->gvvmetadata->input_field('pages', 'slug', $page['slug'], 'rw',
                        array('class' => 'form-control', 'id' => 'slug')) ?>
                </div>
                <div class="form-text">
                    <?= $this->lang->line($nouvelle ? 'pages_admin_slug_aide_creation'
                        : 'pages_admin_slug_aide') ?>
                </div>
            </div>
        </div>

        <div class="row g-3 mb-3">
            <div class="col-md-4">
                <?= $this->gvvmetadata->label('pages', 'etat') ?>
                <div><?= $this->gvvmetadata->input_field('pages', 'etat', $page['etat'], 'rw') ?></div>
            </div>
            <div class="col-md-8">
                <?= $this->gvvmetadata->label('pages', 'acces') ?>
                <div id="acces"><?= $this->gvvmetadata->input_field('pages', 'acces', $page['acces'], 'rw') ?></div>
                <div id="roles-bloc" class="mt-2 border rounded p-2"
                    <?= $page['acces'] === 'roles' ? '' : 'style="display:none"' ?>>
                    <div class="small text-muted mb-1"><?= $this->lang->line('pages_admin_roles_aide') ?></div>
                    <?php foreach ($roles_disponibles as $nom => $libelle): ?>
                    <div class="form-check form-check-inline">
                        <input class="form-check-input" type="checkbox" name="roles[]"
                            id="role-<?= $e($nom) ?>" value="<?= $e($nom) ?>"
                            <?= in_array($nom, $roles, TRUE) ? 'checked' : '' ?>>
                        <label class="form-check-label" for="role-<?= $e($nom) ?>"><?= $e($libelle) ?></label>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header">
                <ul class="nav nav-tabs card-header-tabs" role="tablist">
                    <li class="nav-item">
                        <button type="button" class="nav-link active" data-bs-toggle="tab"
                            data-bs-target="#onglet-ecrire" role="tab" id="btn-ecrire">
                            <i class="fab fa-markdown me-1"></i><?= $this->lang->line('pages_admin_ecrire') ?>
                        </button>
                    </li>
                    <li class="nav-item">
                        <button type="button" class="nav-link" data-bs-toggle="tab"
                            data-bs-target="#onglet-apercu" role="tab" id="btn-apercu">
                            <i class="fas fa-eye me-1"></i><?= $this->lang->line('pages_admin_apercu') ?>
                        </button>
                    </li>
                </ul>
            </div>
            <div class="card-body tab-content">
                <div class="tab-pane fade show active" id="onglet-ecrire" role="tabpanel">
                    <textarea name="markdown" id="markdown" class="form-control" rows="22"
                        style="font-family: monospace;"><?= $e($page['markdown']) ?></textarea>
                    <div class="form-text"><?= $this->lang->line('pages_admin_markdown_aide') ?></div>
                </div>
                <div class="tab-pane fade page-statique" id="onglet-apercu" role="tabpanel">
                    <article class="markdown-content" id="apercu"></article>
                </div>
            </div>
        </div>

        <div class="mb-4">
            <button type="submit" class="btn btn-primary" id="enregistrer">
                <i class="fas fa-save me-1"></i><?= $this->lang->line('pages_admin_enregistrer') ?>
            </button>
            <a href="<?= site_url('pages_admin/page') ?>" class="btn btn-outline-secondary">
                <?= $this->lang->line('pages_admin_retour_liste') ?>
            </a>
        </div>
    </form>

    <div class="card mb-4" id="images">
        <div class="card-header">
            <i class="fas fa-images me-1"></i><?= $this->lang->line('pages_admin_images') ?>
        </div>
        <div class="card-body">
            <?php if ($nouvelle): ?>
            <p class="text-muted mb-0"><?= $this->lang->line('pages_admin_images_apres_creation') ?></p>
            <?php else: ?>
            <?php foreach (array('image_succes' => 'success', 'image_erreur' => 'danger') as $cle => $classe): ?>
            <?php if ($this->session->flashdata($cle)): ?>
            <div class="alert alert-<?= $classe ?> alert-dismissible fade show" role="alert">
                <?= $e($this->session->flashdata($cle)) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
            <?php endif; ?>
            <?php endforeach; ?>
            <?php if ($images): ?>
            <table class="table table-sm align-middle">
                <thead>
                    <tr>
                        <th></th>
                        <th><?= $this->lang->line('pages_admin_image_nom') ?></th>
                        <th><?= $this->lang->line('pages_admin_image_citer') ?></th>
                        <th class="text-end"><?= $this->lang->line('pages_admin_image_taille') ?></th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($images as $img): ?>
                    <?php $citation = '![' . pathinfo($img['nom'], PATHINFO_FILENAME) . '](' . $img['nom'] . ')'; ?>
                    <tr data-image="<?= $e($img['nom']) ?>">
                        <td><img src="<?= $e($img['url']) ?>" alt="" style="max-height: 48px; max-width: 80px;"></td>
                        <td><?= $e($img['nom']) ?></td>
                        <td>
                            <code><?= $e($citation) ?></code>
                            <button type="button" class="btn btn-sm btn-outline-secondary ms-1 copier-citation"
                                data-citation="<?= $e($citation) ?>"
                                title="<?= $e($this->lang->line('pages_admin_image_copier')) ?>">
                                <i class="fas fa-copy" aria-hidden="true"></i>
                            </button>
                        </td>
                        <td class="text-end"><?= number_format(ceil($img['taille'] / 1024), 0, ',', ' ') ?> Ko</td>
                        <td class="text-end">
                            <a href="<?= site_url('pages_admin/supprimer_image/' . (int) $page['id'] . '/' . rawurlencode($img['nom'])) ?>"
                                class="btn btn-sm btn-danger" data-gvv-post="1"
                                onclick="return confirm(<?= $e(json_encode(sprintf($this->lang->line('pages_admin_image_confirmer'), $img['nom']))) ?>)"
                                title="<?= $e($this->lang->line('gvv_button_delete')) ?>">
                                <i class="fas fa-trash" aria-hidden="true"></i>
                            </a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php else: ?>
            <p class="text-muted"><?= $this->lang->line('pages_admin_images_aucune') ?></p>
            <?php endif; ?>

            <form method="post" enctype="multipart/form-data" class="row g-2 align-items-center"
                action="<?= site_url('pages_admin/televerser/' . (int) $page['id']) ?>">
                <div class="col-auto">
                    <input type="file" name="image" id="image" class="form-control form-control-sm"
                        accept="image/png,image/jpeg,image/gif,image/webp" required>
                </div>
                <div class="col-auto">
                    <button type="submit" class="btn btn-sm btn-success" id="televerser">
                        <i class="fas fa-upload me-1"></i><?= $this->lang->line('pages_admin_image_ajouter') ?>
                    </button>
                </div>
                <div class="col-12 form-text">
                    <?= sprintf($this->lang->line('pages_admin_images_aide'), (int) $image_max_ko) ?>
                </div>
            </form>
            <?php endif; ?>
        </div>
    </div>

    <div class="card mb-4" id="rattachements">
        <div class="card-header">
            <i class="fas fa-sitemap me-1"></i><?= $this->lang->line('pages_emplacements') ?>
        </div>
        <div class="card-body">
            <?php if ($nouvelle): ?>
            <p class="text-muted mb-0"><?= $this->lang->line('pages_emplacements_apres_creation') ?></p>
            <?php else: ?>
            <?php foreach (array('emplacement_succes' => 'success', 'emplacement_erreur' => 'danger') as $cle => $classe): ?>
            <?php if ($this->session->flashdata($cle)): ?>
            <div class="alert alert-<?= $classe ?> alert-dismissible fade show" role="alert">
                <?= $e($this->session->flashdata($cle)) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
            <?php endif; ?>
            <?php endforeach; ?>

            <?php if ($emplacements): ?>
            <table class="table table-sm align-middle" id="liste-emplacements">
                <thead>
                    <tr>
                        <th><?= $this->lang->line('pages_emplacement_ou') ?></th>
                        <th><?= $this->lang->line('pages_emplacement_libelle') ?></th>
                        <th class="text-end"><?= $this->lang->line('pages_emplacement_ordre') ?></th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($emplacements as $l): ?>
                    <tr>
                        <td>
                            <?php if ($l['type'] === 'menu'): ?>
                            <i class="fas fa-bars text-muted me-1"></i>
                            <?= $e(sprintf($this->lang->line('pages_emplacement_dans_menu'),
                                isset($menus[$l['menu']]) ? $menus[$l['menu']] : $l['menu'])) ?>
                            <?php if (in_array($l['menu'], $menus_reserves, TRUE)): ?>
                            <span class="badge bg-warning text-dark"
                                title="<?= $e(sprintf($this->lang->line('pages_emplacement_menu_reserve'),
                                    $this->lang->line('pages_menu_visible_' . $l['menu']))) ?>">
                                <i class="fas fa-user-lock"></i> <?= $this->lang->line('pages_emplacement_reserve') ?>
                            </span>
                            <?php endif; ?>
                            <?php else: ?>
                            <i class="fas fa-th-large text-muted me-1"></i>
                            <?= $e(sprintf($this->lang->line('pages_emplacement_sur_tableau'),
                                isset($tableaux[$l['tableau_de_bord']]) ? $tableaux[$l['tableau_de_bord']] : $l['tableau_de_bord'])) ?>
                            <?php if ($l['rubrique'] !== NULL && $l['rubrique'] !== ''): ?>
                            <span class="text-muted">› <?= $e($l['rubrique']) ?></span>
                            <?php endif; ?>
                            <?php endif; ?>
                        </td>
                        <td>
                            <i class="fas <?= $e($l['icone'] ?: Pages_statiques::ICONE_DEFAUT) ?> <?= $e($l['couleur'] ?: Pages_statiques::COULEUR_DEFAUT) ?>"></i>
                            <?= $e($l['libelle']) ?>
                        </td>
                        <td class="text-end"><?= (int) $l['ordre'] ?></td>
                        <td class="text-end text-nowrap">
                            <a href="<?= site_url('pages_admin/edit/' . (int) $page['id']) ?>?emplacement=<?= (int) $l['id'] ?>#rattachements"
                                class="btn btn-sm btn-outline-primary"
                                title="<?= $e($this->lang->line('gvv_button_edit')) ?>"
                                aria-label="<?= $e($this->lang->line('gvv_button_edit')) ?>">
                                <i class="fas fa-edit" aria-hidden="true"></i>
                            </a>
                            <a href="<?= site_url('pages_admin/supprimer_emplacement/' . (int) $page['id'] . '/' . (int) $l['id']) ?>"
                                class="btn btn-sm btn-danger" data-gvv-post="1"
                                onclick="return confirm(<?= $e(json_encode($this->lang->line('pages_emplacement_confirmer'))) ?>)"
                                title="<?= $e($this->lang->line('gvv_button_delete')) ?>"
                                aria-label="<?= $e($this->lang->line('gvv_button_delete')) ?>">
                                <i class="fas fa-trash" aria-hidden="true"></i>
                            </a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php else: ?>
            <p class="text-muted"><?= $this->lang->line('pages_emplacements_aucun') ?></p>
            <?php endif; ?>

            <?php $em = $emplacement; $modif = !empty($em['id']); ?>
            <h6 class="mt-3"><?= $this->lang->line($modif ? 'pages_emplacement_modifier' : 'pages_emplacement_ajouter') ?></h6>
            <form method="post" id="form-emplacement" class="bg-transparent border-0 p-0"
                action="<?= site_url('pages_admin/enregistrer_emplacement/' . (int) $page['id']) ?>">
                <input type="hidden" name="emplacement_id" value="<?= (int) $em['id'] ?>">
                <div class="mb-2">
                    <?php foreach (array('menu' => 'pages_emplacement_type_menu', 'tableau_de_bord' => 'pages_emplacement_type_tableau') as $val => $cle): ?>
                    <div class="form-check form-check-inline">
                        <input class="form-check-input" type="radio" name="type" id="type-<?= $val ?>"
                            value="<?= $val ?>" <?= $em['type'] === $val ? 'checked' : '' ?>>
                        <label class="form-check-label" for="type-<?= $val ?>"><?= $this->lang->line($cle) ?></label>
                    </div>
                    <?php endforeach; ?>
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-md-4 champ-menu">
                        <label class="form-label" for="emplacement-menu"><?= $this->lang->line('pages_emplacement_menu') ?></label>
                        <select class="form-select" name="menu" id="emplacement-menu">
                            <?php foreach ($menus as $cle => $libelle): ?>
                            <option value="<?= $e($cle) ?>" <?= (string) $em['menu'] === $cle ? 'selected' : '' ?>><?= $e($libelle) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4 champ-tableau">
                        <label class="form-label" for="emplacement-tableau"><?= $this->lang->line('pages_emplacement_tableau') ?></label>
                        <select class="form-select" name="tableau_de_bord" id="emplacement-tableau">
                            <?php foreach ($tableaux as $cle => $libelle): ?>
                            <option value="<?= $e($cle) ?>" <?= (string) $em['tableau_de_bord'] === $cle ? 'selected' : '' ?>><?= $e($libelle) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4 champ-tableau">
                        <label class="form-label" for="emplacement-rubrique"><?= $this->lang->line('pages_emplacement_rubrique') ?></label>
                        <input class="form-control" type="text" name="rubrique" id="emplacement-rubrique"
                            maxlength="100" value="<?= $e($em['rubrique']) ?>">
                        <div class="form-text"><?= $this->lang->line('pages_emplacement_rubrique_aide') ?></div>
                    </div>
                </div>
                <div class="alert alert-warning py-2" id="avertissement-menu" style="display:none"></div>
                <div class="row g-2 mb-2">
                    <div class="col-md-4">
                        <label class="form-label" for="emplacement-libelle"><?= $this->lang->line('pages_emplacement_libelle') ?></label>
                        <input class="form-control" type="text" name="libelle" id="emplacement-libelle"
                            maxlength="100" required value="<?= $e($em['libelle']) ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="emplacement-icone"><?= $this->lang->line('pages_emplacement_icone') ?></label>
                        <input class="form-control font-monospace" type="text" name="icone" id="emplacement-icone"
                            maxlength="50" placeholder="<?= Pages_statiques::ICONE_DEFAUT ?>" value="<?= $e($em['icone']) ?>">
                        <div class="form-text"><?= $this->lang->line('pages_emplacement_icone_aide') ?></div>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="emplacement-couleur"><?= $this->lang->line('pages_emplacement_couleur') ?></label>
                        <select class="form-select" name="couleur" id="emplacement-couleur">
                            <option value=""><?= $this->lang->line('pages_emplacement_couleur_defaut') ?></option>
                            <?php foreach ($couleurs as $c): ?>
                            <option value="<?= $e($c) ?>" class="<?= $e($c) ?>" <?= (string) $em['couleur'] === $c ? 'selected' : '' ?>><?= $e($this->lang->line('pages_couleur_' . substr($c, 5))) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label" for="emplacement-ordre"><?= $this->lang->line('pages_emplacement_ordre') ?></label>
                        <input class="form-control" type="number" name="ordre" id="emplacement-ordre"
                            value="<?= (int) $em['ordre'] ?>">
                    </div>
                </div>
                <button type="submit" class="btn btn-sm btn-success" id="enregistrer-emplacement">
                    <i class="fas fa-<?= $modif ? 'save' : 'plus' ?> me-1"></i><?= $this->lang->line($modif ? 'pages_emplacement_enregistrer' : 'pages_emplacement_ajouter') ?>
                </button>
                <?php if ($modif): ?>
                <a href="<?= site_url('pages_admin/edit/' . (int) $page['id']) ?>#rattachements" class="btn btn-sm btn-outline-secondary">
                    <?= $this->lang->line('pages_emplacement_annuler') ?>
                </a>
                <?php endif; ?>
            </form>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
(function () {
    // Rôles proposés seulement pour l'accès « rôles choisis »
    function majRoles() {
        var choisi = document.querySelector('#acces input[name="acces"]:checked');
        document.getElementById('roles-bloc').style.display =
            (choisi && choisi.value === 'roles') ? '' : 'none';
    }
    document.querySelectorAll('#acces input[name="acces"]').forEach(function (r) {
        r.addEventListener('change', majRoles);
    });

    // Aperçu rendu par le serveur, comme la page publiée
    document.getElementById('btn-apercu').addEventListener('show.bs.tab', function () {
        var cible = document.getElementById('apercu');
        var donnees = new URLSearchParams();
        donnees.append('id', <?= (int) $page['id'] ?>);
        donnees.append('slug', <?= json_encode((string) $page['slug']) ?>);
        donnees.append('markdown', document.getElementById('markdown').value);
        cible.innerHTML = '<p class="text-muted"><?= $e($this->lang->line('pages_admin_apercu_attente')) ?></p>';
        fetch(<?= json_encode(site_url('pages_admin/apercu')) ?>, {
            method: 'POST', body: donnees, credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).then(function (r) {
            if (!r.ok) { throw new Error(r.status); }
            return r.json();
        }).then(function (j) {
            cible.innerHTML = j.html;
        }).catch(function () {
            cible.innerHTML = '<div class="alert alert-danger"><?= $e($this->lang->line('pages_admin_apercu_erreur')) ?></div>';
        });
    });

    // Le presse-papier asynchrone n'existe qu'en HTTPS : repli sur une
    // sélection copiée
    function copier(texte) {
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(texte);
            return;
        }
        var t = document.createElement('textarea');
        t.value = texte;
        t.style.position = 'fixed';
        t.style.opacity = '0';
        document.body.appendChild(t);
        t.select();
        document.execCommand('copy');
        document.body.removeChild(t);
    }

    // Rattachements : champs du type choisi, avertissement pour un menu
    // qui n'est pas affiché à tous les membres
    var formEmpl = document.getElementById('form-emplacement');
    if (formEmpl) {
        var reserves = <?= json_encode(empty($menus_reserves) ? array() : array_combine($menus_reserves, array_map(function ($m) {
            return sprintf($this->lang->line('pages_emplacement_menu_reserve'), $this->lang->line('pages_menu_visible_' . $m));
        }, $menus_reserves))) ?>;
        var majEmplacement = function () {
            var type = formEmpl.querySelector('input[name="type"]:checked').value;
            formEmpl.querySelectorAll('.champ-menu').forEach(function (el) {
                el.style.display = type === 'menu' ? '' : 'none';
            });
            formEmpl.querySelectorAll('.champ-tableau').forEach(function (el) {
                el.style.display = type === 'menu' ? 'none' : '';
            });
            var menu = document.getElementById('emplacement-menu').value;
            var avert = document.getElementById('avertissement-menu');
            var texte = type === 'menu' ? reserves[menu] : '';
            avert.textContent = texte || '';
            avert.style.display = texte ? '' : 'none';
        };
        formEmpl.querySelectorAll('input[name="type"]').forEach(function (r) {
            r.addEventListener('change', majEmplacement);
        });
        document.getElementById('emplacement-menu').addEventListener('change', majEmplacement);
        majEmplacement();
    }

    // Copie de la citation d'une image, à coller dans le markdown
    document.querySelectorAll('.copier-citation').forEach(function (b) {
        b.addEventListener('click', function () {
            copier(b.dataset.citation);
            b.innerHTML = '<i class="fas fa-check" aria-hidden="true"></i>';
            setTimeout(function () {
                b.innerHTML = '<i class="fas fa-copy" aria-hidden="true"></i>';
            }, 1500);
        });
    });
})();
</script>
