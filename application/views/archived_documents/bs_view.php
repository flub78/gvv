<!-- VIEW: application/views/archived_documents/bs_view.php -->
<?php
/**
 * View for document details
 */

$this->load->view('bs_header');
$this->load->view('bs_menu');
$this->load->view('bs_banner');

$this->lang->load('archived_documents');

$status = $document['expiration_status'];
$badge_class = Archived_documents_model::status_badge_class($status);
$status_label = Archived_documents_model::status_label($status);
$type_label = (!empty($type) && !empty($type['name'])) ? $type['name'] : $this->lang->line('archived_documents_type_other');
$show_type = ($type_label !== $this->lang->line('archived_documents_type_other'));
$can_access_file = isset($can_access_file) ? $can_access_file : true;
$is_private = !empty($type['is_private']);
$mime_type = !empty($document['mime_type']) ? $document['mime_type'] : '';
$ext = strtolower(pathinfo($document['original_filename'], PATHINFO_EXTENSION));
$is_owner = isset($current_user) && $current_user === $document['pilot_login'];
$is_rotatable = $can_access_file && (!empty($is_admin) || $is_owner) && (
    $mime_type === 'application/pdf' ||
    strpos($mime_type, 'image/') === 0 ||
    in_array($ext, array('pdf', 'jpg', 'jpeg', 'png', 'gif'))
);
?>

<div id="body" class="body container-fluid">

<h3>
    <i class="fas fa-file"></i> Visualisation d'un document
</h3>

<?php if ($this->session->flashdata('message')): ?>
    <?= $this->session->flashdata('message') ?>
<?php endif; ?>

<div class="mb-3">
    <a href="<?= $back_url ?>" class="btn btn-sm btn-outline-secondary">
        <i class="fas fa-arrow-left"></i> <?= $this->lang->line('archived_documents_back') ?>
    </a>
    <?php if ($can_access_file): ?>
    <a href="<?= site_url('archived_documents/download/' . $document['id']) ?>" class="btn btn-sm btn-primary">
        <i class="fas fa-download"></i> <?= $this->lang->line('archived_documents_download') ?>
    </a>
    <?php else: ?>
    <span class="btn btn-sm btn-secondary disabled" title="<?= $this->lang->line('archived_documents_no_file_access') ?>">
        <i class="fas fa-lock"></i> <?= $this->lang->line('archived_documents_download') ?>
    </span>
    <?php endif; ?>
    <a href="<?= site_url('archived_documents/edit_doc/' . $document['id']) ?>" class="btn btn-sm btn-outline-primary">
        <i class="fas fa-edit"></i> <?= $this->lang->line('archived_documents_edit') ?>
    </a>
    <a href="<?= site_url('archived_documents/new_version/' . $document['id']) ?>" class="btn btn-sm btn-outline-success">
        <i class="fas fa-code-branch"></i> <?= $this->lang->line('archived_documents_new_version') ?>
    </a>
    <?php if (!empty($can_delete)): ?>
    <a href="<?= site_url('archived_documents/delete/' . $document['id']) ?>" data-gvv-post="1"
       class="btn btn-sm btn-danger"
       onclick="return confirm(<?= js_str($this->lang->line('archived_documents_confirm_delete')) ?>);">
        <i class="fas fa-trash"></i> <?= $this->lang->line('archived_documents_delete') ?>
    </a>
    <?php endif; ?>
    <?php if (isset($is_bureau) && $is_bureau): ?>
    <button type="button" class="btn btn-sm btn-warning toggle-alarm" data-id="<?= $document['id'] ?>">
        <i class="fas <?= $document['alarm_disabled'] ? 'fa-bell' : 'fa-bell-slash' ?>"></i>
        <?= $document['alarm_disabled'] ? $this->lang->line('archived_documents_enable_alarm') : $this->lang->line('archived_documents_disable_alarm') ?>
    </button>
    <?php endif; ?>
    <?php
    $can_validate = isset($is_ca) && $is_ca
        && (!$is_private || (isset($is_bureau) && $is_bureau) || (isset($is_strict_admin) && $is_strict_admin));
    if ($can_validate && isset($document['validation_status']) && $document['validation_status'] === 'pending'):
    ?>
    <a href="<?= site_url('archived_documents/approve/' . $document['id']) ?>" data-gvv-post="1"
         class="btn btn-sm btn-success">
        <i class="fas fa-check"></i> <?= $this->lang->line('archived_documents_approve') ?>
    </a>
    <button type="button" class="btn btn-sm btn-danger" data-bs-toggle="modal" data-bs-target="#rejectModal">
        <i class="fas fa-times"></i> <?= $this->lang->line('archived_documents_reject') ?>
    </button>
    <?php endif; ?>
</div>

<div class="row">
    <!-- Document info -->
    <div class="col-md-6">
        <div class="card mb-3">
            <div class="card-header">
                <h5 class="mb-0"><?= $this->lang->line('archived_documents_document_info') ?></h5>
            </div>
            <div class="card-body">
                <table class="table table-borderless">
                    <tr>
                        <th style="width: 40%"><?= $this->lang->line('archived_documents_file') ?></th>
                        <td><?= htmlspecialchars($document['original_filename']) ?></td>
                    </tr>
                    <?php if ($show_type): ?>
                    <tr>
                        <th><?= $this->lang->line('archived_documents_type') ?></th>
                        <td><?= htmlspecialchars($type_label) ?></td>
                    </tr>
                    <?php endif; ?>
                    <?php if ($document['description']): ?>
                    <tr>
                        <th><?= $this->lang->line('archived_documents_description') ?></th>
                        <td><?= htmlspecialchars($document['description']) ?></td>
                    </tr>
                    <?php endif; ?>
                    <tr>
                        <th><?= $this->lang->line('archived_documents_valid_from') ?></th>
                        <td>
                            <?php if ($document['valid_from']): ?>
                                <?= date('d/m/Y', strtotime($document['valid_from'])) ?>
                            <?php else: ?>
                                <span class="text-muted"><?= $this->lang->line('archived_documents_not_defined') ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th><?= $this->lang->line('archived_documents_valid_until') ?></th>
                        <td>
                            <?php if ($document['valid_until']): ?>
                                <?= date('d/m/Y', strtotime($document['valid_until'])) ?>
                            <?php else: ?>
                                <span class="text-muted"><?= $this->lang->line('archived_documents_no_expiration') ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php if ($document['alarm_disabled']): ?>
                    <tr>
                        <th><?= $this->lang->line('archived_documents_alarm_disabled') ?></th>
                        <td>
                            <span class="badge bg-secondary">
                                <i class="fas fa-bell-slash"></i> <?= $this->lang->line('archived_documents_alarm_disabled') ?>
                            </span>
                        </td>
                    </tr>
                    <?php endif; ?>
                    <tr>
                        <th><?= $this->lang->line('archived_documents_uploaded_at') ?></th>
                        <td><?= date('d/m/Y H:i', strtotime($document['uploaded_at'])) ?></td>
                    </tr>
                    <tr>
                        <th><?= $this->lang->line('archived_documents_uploaded_by') ?></th>
                        <td><?= htmlspecialchars($document['uploaded_by']) ?></td>
                    </tr>
                    <?php if ($document['file_size']): ?>
                    <tr>
                        <th><?= $this->lang->line('archived_documents_size') ?></th>
                        <td><?= number_format($document['file_size'] / 1024, 1) ?> Ko</td>
                    </tr>
                    <?php endif; ?>
                    <?php if (isset($document['validation_status']) && $document['validation_status'] !== 'approved'): ?>
                    <tr>
                        <th><?= $this->lang->line('archived_documents_status') ?></th>
                        <td>
                            <span class="badge <?= Archived_documents_model::status_badge_class($document['validation_status'] === 'pending' ? Archived_documents_model::STATUS_PENDING : Archived_documents_model::STATUS_REJECTED) ?>">
                                <?= Archived_documents_model::status_label($document['validation_status'] === 'pending' ? Archived_documents_model::STATUS_PENDING : Archived_documents_model::STATUS_REJECTED) ?>
                            </span>
                        </td>
                    </tr>
                    <?php endif; ?>
                    <?php if (!empty($document['validated_by'])): ?>
                    <tr>
                        <th><?= $this->lang->line('archived_documents_validated_by') ?></th>
                        <td><?= htmlspecialchars($document['validated_by']) ?></td>
                    </tr>
                    <?php endif; ?>
                    <?php if (!empty($document['validated_at'])): ?>
                    <tr>
                        <th><?= $this->lang->line('archived_documents_validated_at') ?></th>
                        <td><?= date('d/m/Y H:i', strtotime($document['validated_at'])) ?></td>
                    </tr>
                    <?php endif; ?>
                    <?php if (!empty($document['rejection_reason'])): ?>
                    <tr>
                        <th><?= $this->lang->line('archived_documents_rejection_reason') ?></th>
                        <td><span class="text-danger"><?= htmlspecialchars($document['rejection_reason']) ?></span></td>
                    </tr>
                    <?php endif; ?>
                    <?php if ($is_private): ?>
                    <tr>
                        <th><?= $this->lang->line('archived_documents_private') ?></th>
                        <td><span class="badge bg-secondary"><i class="fas fa-lock"></i> <?= $this->lang->line('archived_documents_private') ?></span></td>
                    </tr>
                    <?php endif; ?>
                </table>
            </div>
        </div>
    </div>

    <!-- Preview -->
    <div class="col-md-6">
        <div class="card mb-3">
            <div class="card-header">
                <h5 class="mb-0"><?= $this->lang->line('archived_documents_preview') ?></h5>
            </div>
            <div class="card-body text-center">
                <?php if ($can_access_file): ?>
                <?php
                $preview_url = site_url('archived_documents/preview/' . $document['id']);
                ?>
                <style>.doc-preview-large .doc-thumbnail { width: 300px; max-height: 400px; } .doc-preview-large .fas { font-size: 5em; }</style>
                <div class="mb-3 doc-preview-large">
                    <?= attachment($document['id'], $document['file_path'], $preview_url, site_url('archived_documents/thumbnail/' . $document['id'])) ?>
                </div>
                <?php if ($is_rotatable): ?>
                <a href="<?= site_url('archived_documents/rotate/' . $document['id'] . '/ccw') ?>" data-gvv-post="1"
                   class="btn btn-outline-secondary"
                   onclick="return confirm(<?= js_str($this->lang->line('archived_documents_rotate_ccw') . ' ?') ?>);"
                   title="<?= $this->lang->line('archived_documents_rotate_ccw') ?>">
                    <i class="fas fa-undo"></i>
                </a>
                <?php endif; ?>
                <a href="<?= $preview_url ?>" class="btn btn-outline-primary">
                    <i class="fas fa-external-link-alt"></i> <?= $this->lang->line('archived_documents_preview') ?>
                </a>
                <?php if ($is_rotatable): ?>
                <a href="<?= site_url('archived_documents/rotate/' . $document['id'] . '/cw') ?>" data-gvv-post="1"
                   class="btn btn-outline-secondary"
                   onclick="return confirm(<?= js_str($this->lang->line('archived_documents_rotate_cw') . ' ?') ?>);"
                   title="<?= $this->lang->line('archived_documents_rotate_cw') ?>">
                    <i class="fas fa-redo"></i>
                </a>
                <?php endif; ?>
                <?php else: ?>
                <div class="text-muted py-4">
                    <i class="fas fa-lock fa-3x mb-3 d-block"></i>
                    <?= $this->lang->line('archived_documents_no_file_access') ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Version history -->
<?php if (count($versions) > 1): ?>
<div class="card">
    <div class="card-header">
        <h5 class="mb-0"><i class="fas fa-history"></i> <?= $this->lang->line('archived_documents_versions') ?></h5>
    </div>
    <div class="card-body p-0">
        <table class="table table-striped mb-0">
            <thead>
                <tr>
                    <th><?= $this->lang->line('archived_documents_version') ?></th>
                    <th><?= $this->lang->line('archived_documents_file') ?></th>
                    <th><?= $this->lang->line('archived_documents_uploaded_at') ?></th>
                    <th><?= $this->lang->line('archived_documents_valid_until') ?></th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($versions as $idx => $ver): ?>
                <tr <?= $ver['is_current_version'] ? 'class="table-primary"' : '' ?>>
                    <td>
                        <?php if ($ver['is_current_version']): ?>
                            <span class="badge bg-primary"><?= $this->lang->line('archived_documents_current_version') ?></span>
                        <?php else: ?>
                            <span class="text-muted">v<?= count($versions) - $idx ?></span>
                        <?php endif; ?>
                    </td>
                    <td><?= htmlspecialchars($ver['original_filename']) ?></td>
                    <td><?= date('d/m/Y H:i', strtotime($ver['uploaded_at'])) ?></td>
                    <td>
                        <?php if ($ver['valid_until']): ?>
                            <?= date('d/m/Y', strtotime($ver['valid_until'])) ?>
                        <?php else: ?>
                            -
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if (!$ver['is_current_version']): ?>
                        <a href="<?= site_url('archived_documents/view/' . $ver['id']) ?>" class="btn btn-sm btn-outline-info" target="_blank" title="Visualiser cette version">
                            <i class="fas fa-eye"></i>
                        </a>
                        <?php endif; ?>
                        <a href="<?= site_url('archived_documents/download/' . $ver['id']) ?>" class="btn btn-sm btn-outline-secondary" title="<?= $this->lang->line('archived_documents_download') ?>">
                            <i class="fas fa-download"></i>
                        </a>
                        <?php
                        $can_delete_ver = $is_admin ||
                            ($ver['pilot_login'] === $current_user &&
                             (!isset($ver['validation_status']) || $ver['validation_status'] !== 'approved'));
                        if ($can_delete_ver):
                        ?>
                        <a href="<?= site_url('archived_documents/delete/' . $ver['id']) ?>?from=<?= $document['id'] ?>" data-gvv-post="1"
                           class="btn btn-sm btn-outline-danger"
                           onclick="return confirm(<?= js_str($this->lang->line('archived_documents_confirm_delete')) ?>);"
                           title="<?= $this->lang->line('archived_documents_delete') ?>">
                            <i class="fas fa-trash"></i>
                        </a>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

</div>

<?php if (isset($is_admin) && $is_admin && isset($document['validation_status']) && $document['validation_status'] === 'pending'): ?>
<!-- Reject modal -->
<div class="modal fade" id="rejectModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="post" action="<?= site_url('archived_documents/reject/' . $document['id']) ?>">
                <div class="modal-header">
                    <h5 class="modal-title"><?= $this->lang->line('archived_documents_reject') ?></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="rejection_reason" class="form-label"><?= $this->lang->line('archived_documents_rejection_reason') ?></label>
                        <textarea name="rejection_reason" id="rejection_reason" class="form-control" rows="3"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= $this->lang->line('archived_documents_back') ?></button>
                    <button type="submit" class="btn btn-danger"><i class="fas fa-times"></i> <?= $this->lang->line('archived_documents_reject') ?></button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if (isset($is_bureau) && $is_bureau): ?>
<script>
document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('.toggle-alarm').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var id = this.dataset.id;
            var btn = this;

            fetch('<?= site_url('archived_documents/toggle_alarm') ?>/' + id, {
                method: 'POST',
                headers: {'Content-Type': 'application/json'}
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    var icon = btn.querySelector('i');
                    if (data.alarm_disabled) {
                        icon.classList.remove('fa-bell-slash');
                        icon.classList.add('fa-bell');
                        btn.innerHTML = '<i class="fas fa-bell"></i> <?= $this->lang->line('archived_documents_enable_alarm') ?>';
                    } else {
                        icon.classList.remove('fa-bell');
                        icon.classList.add('fa-bell-slash');
                        btn.innerHTML = '<i class="fas fa-bell-slash"></i> <?= $this->lang->line('archived_documents_disable_alarm') ?>';
                    }
                }
            });
        });
    });
});
</script>
<?php endif; ?>
