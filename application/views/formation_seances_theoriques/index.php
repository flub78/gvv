<?php
/**
 * Vue : liste des séances théoriques
 * @package vues
 */

$this->load->view('bs_header');
$this->load->view('bs_menu');
$this->load->view('bs_banner');
?>
<div id="body" class="body container-fluid">

    <div class="d-flex justify-content-between align-items-center mb-3">
        <h3>
            <i class="fas fa-chalkboard" aria-hidden="true"></i>
            <?= $this->lang->line('formation_seances_theoriques_title') ?>
        </h3>
        <a href="<?= controller_url($controller) ?>/create" class="btn btn-success">
            <i class="fas fa-plus" aria-hidden="true"></i>
            <?= $this->lang->line('formation_seance_theorique_create') ?>
        </a>
    </div>

    <?php
    echo render_flash($this->session);
    ?>

    <!-- Filtres -->
    <?= filtre_carte_debut($controller, controller_url($controller)) ?>
    <?= filtre_choix('instructeur_id', $this->lang->line('formation_seance_instructeur'), $instructeurs, $filters['instructeur_id']) ?>
    <?= filtre_choix('participant_id', $this->lang->line('formation_seance_participants'), $membres, $filters['participant_id']) ?>
    <?= filtre_choix('programme_id', $this->lang->line('formation_seance_programme'), $programmes, $filters['programme_id']) ?>
    <?= filtre_date('date_debut', $this->lang->line('gvv_filtre_du'), $filters['date_debut']) ?>
    <?= filtre_date('date_fin', $this->lang->line('gvv_filtre_au'), $filters['date_fin']) ?>
    <?= filtre_carte_fin() ?>
    </div>

    <!-- Tableau -->
    <div class="card">
        <div class="card-header">
            <strong><?= count($seances) ?></strong> séance(s)
        </div>
        <div class="card-body">
            <?php if (empty($seances)): ?>
                <p class="text-muted"><?= $this->lang->line('formation_seances_theoriques_empty') ?></p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-striped table-hover">
                        <thead>
                            <tr>
                                <th><?= $this->lang->line('formation_seance_date') ?></th>
                                <th><?= $this->lang->line('formation_seance_type') ?></th>
                                <th><?= $this->lang->line('formation_seance_instructeur') ?></th>
                                <th><?= $this->lang->line('formation_seance_programme') ?></th>
                                <th><?= $this->lang->line('formation_seance_commentaires') ?></th>
                                <th><?= $this->lang->line('formation_seance_lieu') ?></th>
                                <th><?= $this->lang->line('formation_seance_duree_cours') ?></th>
                                <th><?= $this->lang->line('formation_seance_nb_participants') ?></th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($seances as $s): ?>
                                <tr>
                                    <td><?= date('d/m/Y', strtotime($s['date_seance'])) ?></td>
                                    <td><?= htmlspecialchars($s['type_seance_nom'] ?? '') ?></td>
                                    <td><?= htmlspecialchars(
                                        trim(($s['instructeur_prenom'] ?? '') . ' ' . ($s['instructeur_nom'] ?? ''))
                                    ) ?></td>
                                    <td><?= htmlspecialchars($s['programme_titre'] ?? '') ?></td>
                                    <td><?= htmlspecialchars(mb_strimwidth($s['commentaires'] ?? '', 0, 80, '…')) ?></td>
                                    <td><?= htmlspecialchars($s['lieu'] ?? '') ?></td>
                                    <td><?= !empty($s['duree']) ? substr($s['duree'], 0, 5) : '—' ?></td>
                                    <td>
                                        <span class="badge bg-secondary">
                                            <?= (int)$s['nb_participants'] ?>
                                        </span>
                                    </td>
                                    <td>
                                        <a href="<?= controller_url($controller) ?>/detail/<?= $s['id'] ?>"
                                           class="btn btn-sm btn-info" title="Détail">
                                            <i class="fas fa-eye" aria-hidden="true"></i>
                                        </a>
                                        <a href="<?= controller_url($controller) ?>/edit/<?= $s['id'] ?>"
                                           class="btn btn-sm btn-warning" title="Modifier">
                                            <i class="fas fa-edit" aria-hidden="true"></i>
                                        </a>
                                        <a href="<?= controller_url($controller) ?>/delete/<?= $s['id'] ?>" data-gvv-post="1"
                                           class="btn btn-sm btn-danger" title="Supprimer"
                                           onclick="return confirm(<?= js_str($this->lang->line('formation_seance_theorique_delete_confirm')) ?>)">
                                            <i class="fas fa-trash" aria-hidden="true"></i>
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

</div>
<?php $this->load->view('bs_footer'); ?>
