<?php
    $this->lang->load('forms');
    $this->lang->load('archived_documents');
?>
<div class="container mt-4">
    <?php
        $form = isset($form) ? $form : array('id' => 0, 'title' => '', 'code' => '');
        $submissions = isset($submissions) ? $submissions : array();
        $identifier_fields = isset($identifier_fields) ? $identifier_fields : array();
        $identifier_values = isset($identifier_values) ? $identifier_values : array();
        $upload_files = isset($upload_files) ? $upload_files : array();
        $export_urls = isset($export_urls) ? $export_urls : array();
        $target_label = trim((string) ($form['target_label'] ?? ''));
        $public_slug = trim((string) ($form['public_slug'] ?? ''));
        $can_fill_form = ($public_slug !== '');
        $required_params = (string) ($form['required_params'] ?? 'none');
        $requires_generate = $required_params !== 'none';
        $fill_label = $requires_generate ? $this->lang->line('forms_button_generate') : $this->lang->line('forms_generate_button');
        $fill_url = $requires_generate
            ? site_url('forms_admin/generate/' . rawurlencode($public_slug))
            : site_url('forms/' . rawurlencode($public_slug));
        $allow_upload_response = !empty($form['allow_upload_response']);
        $date_from = isset($date_from) ? (string) $date_from : '';
        $date_to   = isset($date_to)   ? (string) $date_to   : '';
        $has_date_filter = ($date_from !== '' || $date_to !== '');
    ?>

    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h1 class="h3 mb-1"><?= $this->lang->line('forms_title_submissions') ?></h1>
            <p class="text-muted mb-0"><?= html_escape($form['title']) ?> (<?= html_escape($form['code']) ?>)</p>
        </div>
        <div class="d-flex gap-2">
            <?php if ($can_fill_form): ?>
                <a class="btn btn-primary" href="<?= $fill_url ?>"><?= $fill_label ?></a>
            <?php endif; ?>
            <?php if ($allow_upload_response && $public_slug !== ''): ?>
                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#uploadResponseModal">
                    <?= $this->lang->line('forms_button_upload_response') ?>
                </button>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!empty($success)): ?>
        <div class="alert alert-success"><?= $success ?></div>
    <?php endif; ?>

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger"><?= $error ?></div>
    <?php endif; ?>

    <form method="get" action="<?= site_url('forms_admin/submissions/' . (int) $form['id']) ?>" class="mb-3">
        <div class="row g-2 align-items-end">
            <div class="col-auto">
                <label for="date_from" class="form-label mb-1"><?= $this->lang->line('forms_filter_date_from') ?></label>
                <input type="date" class="form-control" id="date_from" name="date_from" value="<?= html_escape($date_from) ?>">
            </div>
            <div class="col-auto">
                <label for="date_to" class="form-label mb-1"><?= $this->lang->line('forms_filter_date_to') ?></label>
                <input type="date" class="form-control" id="date_to" name="date_to" value="<?= html_escape($date_to) ?>">
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-filter"></i> <?= $this->lang->line('forms_button_filter') ?>
                </button>
            </div>
            <?php if ($has_date_filter): ?>
                <div class="col-auto">
                    <a class="btn btn-outline-secondary" href="<?= site_url('forms_admin/submissions/' . (int) $form['id']) ?>">
                        <?= $this->lang->line('forms_button_reset') ?>
                    </a>
                </div>
            <?php endif; ?>
        </div>
        <?php if ($has_date_filter): ?>
            <div class="form-text mt-1"><?= sprintf($this->lang->line('forms_filter_active_note'), count($submissions)) ?></div>
        <?php endif; ?>
    </form>

    <div class="card shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0 datatable" id="dt-submissions">
                    <thead>
                        <tr>
                            <th><?= $this->lang->line('forms_label_id') ?></th>
                            <?php if (!empty($identifier_fields)): ?>
                                <?php foreach ($identifier_fields as $id_field): ?>
                                    <th><?= html_escape($id_field['label']) ?></th>
                                <?php endforeach; ?>
                            <?php elseif ($allow_upload_response): ?>
                                <?php // Upload forms have no field values: keep one column for the
                                      // upload comment, the only identifier a scanned response carries. ?>
                                <th><?= $this->lang->line('forms_label_identifier') ?></th>
                            <?php endif; ?>
                            <th><?= $this->lang->line('forms_label_submitted_by') ?></th>
                            <th><?= $this->lang->line('forms_label_date') ?></th>
                            <th class="text-end"><?= $this->lang->line('forms_label_actions') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($submissions)): ?>
                            <?php foreach ($submissions as $submission): ?>
                                <?php
                                    $sid = (int) $submission['id'];
                                    $ident = trim((string) ($submission['response_identifier'] ?? ''));
                                    $is_upload_row = ($submission['submission_method'] ?? 'online') === 'upload';
                                    $is_unattached_subform = !empty($submission['link_token'])
                                        && empty($submission['subject_type']);
                                ?>
                                <tr>
                                    <td>
                                        <?= $sid ?>
                                        <?php if ($is_unattached_subform): ?>
                                            <span class="badge bg-warning text-dark ms-1" title="<?= $this->lang->line('forms_help_badge_subform_unattached') ?>">
                                                <?= $this->lang->line('forms_badge_subform_unattached') ?>
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <?php if (!empty($identifier_fields)): ?>
                                        <?php foreach ($identifier_fields as $col_idx => $id_field): ?>
                                            <td>
                                                <?php
                                                    $cell = isset($identifier_values[$sid][$id_field['name']])
                                                        ? trim((string) $identifier_values[$sid][$id_field['name']])
                                                        : '';
                                                    // Upload responses carry no field values: surface the
                                                    // upload comment in the first identifier column.
                                                    if ($cell === '' && $col_idx === 0 && $is_upload_row) {
                                                        $cell = trim((string) ($submission['upload_comment'] ?? ''));
                                                    }
                                                ?>
                                                <?= $cell !== '' ? html_escape($cell) : '<span class="text-muted">—</span>' ?>
                                            </td>
                                        <?php endforeach; ?>
                                    <?php elseif ($allow_upload_response): ?>
                                        <td>
                                            <?php // No data-gvv-identifier field: fall back to response_identifier
                                                  // (= upload comment for upload responses, blank otherwise). ?>
                                            <?= $ident !== '' ? html_escape($ident) : '<span class="text-muted">—</span>' ?>
                                        </td>
                                    <?php endif; ?>
                                    <td>
                                        <?php
                                            $name = trim((string) $submission['submitter_name']);
                                            $email = trim((string) $submission['submitter_email']);
                                        ?>
                                        <?php if ($name !== '' || $email !== ''): ?>
                                            <?= html_escape($name !== '' ? $name : $email) ?>
                                            <?php if ($name !== '' && $email !== ''): ?>
                                                <br><span class="text-muted"><?= html_escape($email) ?></span>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="text-muted"><?= $this->lang->line('forms_label_anonymous') ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= html_escape((string) $submission['submitted_at']) ?></td>
                                    <td class="text-end">
                                        <?php
                                            $is_upload = ($submission['submission_method'] ?? 'online') === 'upload';
                                            $upload_file = $is_upload && isset($upload_files[(int) $submission['id']]) ? $upload_files[(int) $submission['id']] : null;
                                        ?>
                                        <?php if ($is_upload && $upload_file): ?>
                                            <?php $preview_url = site_url('forms_admin/submission_file/' . (int) $form['id'] . '/' . (int) $submission['id'] . '/' . (int) $upload_file['id']) . '?inline=1'; ?>
                                            <?php $thumb_url = site_url('forms_admin/submission_file_thumbnail/' . (int) $form['id'] . '/' . (int) $submission['id'] . '/' . (int) $upload_file['id']); ?>
                                            <span class="d-inline-block align-middle me-1" title="<?= html_escape((string) $upload_file['original_name']) ?>">
                                                <?= attachment((int) $upload_file['id'], $upload_file['storage_path'], $preview_url, $thumb_url) ?>
                                            </span>
                                            <a class="btn btn-sm btn-outline-secondary me-1"
                                               href="<?= site_url('forms_admin/submission_rotate/' . (int) $form['id'] . '/' . (int) $submission['id'] . '/ccw') ?>" data-gvv-post="1"
                                               onclick="return confirm(<?= js_str($this->lang->line('archived_documents_rotate_ccw') . ' ?') ?>);"
                                               title="<?= $this->lang->line('archived_documents_rotate_ccw') ?>">
                                                <i class="fas fa-undo"></i>
                                            </a>
                                            <a class="btn btn-sm btn-outline-secondary me-1"
                                               href="<?= site_url('forms_admin/submission_rotate/' . (int) $form['id'] . '/' . (int) $submission['id'] . '/cw') ?>" data-gvv-post="1"
                                               onclick="return confirm(<?= js_str($this->lang->line('archived_documents_rotate_cw') . ' ?') ?>);"
                                               title="<?= $this->lang->line('archived_documents_rotate_cw') ?>">
                                                <i class="fas fa-redo"></i>
                                            </a>
                                        <?php elseif ($is_upload): ?>
                                            <span class="text-muted small me-1"><?= $this->lang->line('forms_empty_no_files') ?></span>
                                        <?php else: ?>
                                            <a class="btn btn-sm btn-outline-primary me-1" href="<?= site_url('forms_admin/submission/' . (int) $form['id'] . '/' . (int) $submission['id']) ?>"><?= $this->lang->line('forms_button_open') ?></a>
                                            <a class="btn btn-sm btn-outline-secondary me-1" href="<?= site_url('forms_admin/submission_pdf/' . (int) $form['id'] . '/' . (int) $submission['id']) ?>"><?= $this->lang->line('forms_button_pdf') ?></a>
                                            <a class="btn btn-sm btn-outline-secondary me-1" href="<?= site_url('forms_admin/submission_edit/' . (int) $form['id'] . '/' . (int) $submission['id']) ?>"><?= $this->lang->line('forms_button_edit_submission') ?></a>
                                            <?php if ($target_label !== '' && !empty($export_urls[(int) $submission['id']])): ?>
                                                <a class="btn btn-sm btn-outline-success me-1" target="_blank" rel="noopener"
                                                   href="<?= $export_urls[(int) $submission['id']] ?>"><?= html_escape($target_label) ?></a>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                        <?php if (!empty($can_delete_submissions)): ?>
                                            <button type="button" class="btn btn-sm btn-outline-danger btn-delete-submission"
                                                data-submission-id="<?= (int) $submission['id'] ?>"
                                                data-form-id="<?= (int) $form['id'] ?>"
                                                data-identifier="<?= html_escape($ident) ?>"
                                                data-protected-until="<?= !empty($retention_until[$sid]) ? date('d/m/Y', strtotime($retention_until[$sid])) : '' ?>"
                                                data-bs-toggle="modal" data-bs-target="#deleteSubmissionModal">
                                                <?= $this->lang->line('forms_button_delete') ?>
                                            </button>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <?php
        $export_qs = http_build_query(array_filter(array(
            'date_from' => $date_from,
            'date_to'   => $date_to,
        )));
        $export_suffix = ($export_qs !== '') ? '?' . $export_qs : '';
    ?>
    <?php if (!empty($submissions)): ?>
        <?= button_bar4(array(
            array('label' => 'CSV', 'url' => site_url('forms_admin/submissions_csv/' . (int) $form['id']) . $export_suffix),
            array('label' => 'Xlsx', 'url' => site_url('forms_admin/submissions_xlsx/' . (int) $form['id']) . $export_suffix),
            array('label' => 'Pdf',   'url' => site_url('forms_admin/submissions_pdf/' . (int) $form['id']) . $export_suffix),
        )) ?>
    <?php endif; ?>
</div>

<?php if ($allow_upload_response && $public_slug !== ''): ?>
<div class="modal fade" id="uploadResponseModal" tabindex="-1" aria-labelledby="uploadResponseModalLabel" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <form method="post" enctype="multipart/form-data"
            action="<?= site_url('forms/upload/' . rawurlencode($public_slug)) ?>">
        <div class="modal-header">
          <h5 class="modal-title" id="uploadResponseModalLabel"><?= $this->lang->line('forms_upload_modal_title') ?></h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <div class="drop-zone" id="drop-zone-upload_response_file">
              <i class="fas fa-cloud-upload-alt fa-2x text-muted mb-2"></i>
              <p class="mb-1"><?= $this->lang->line('gvv_drop_file_here') ?></p>
              <p class="text-muted small"><?= $this->lang->line('gvv_or') ?></p>
              <label for="upload_response_file" class="btn btn-outline-secondary btn-sm">
                  <i class="fas fa-folder-open"></i> <?= $this->lang->line('gvv_choose_file') ?>
              </label>
              <input type="file" name="upload_response_file" id="upload_response_file" class="d-none" required
                     accept=".pdf,.jpg,.jpeg,.png,.gif,.webp">
              <p class="mt-2 small text-muted" id="filename-upload_response_file"><?= $this->lang->line('gvv_no_file_selected') ?></p>
          </div>
          <div class="mb-3 mt-3">
              <label for="upload_comment" class="form-label"><?= $this->lang->line('forms_upload_modal_comment_label') ?></label>
              <textarea class="form-control" name="upload_comment" id="upload_comment" rows="2"></textarea>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= $this->lang->line('forms_button_cancel') ?></button>
          <button type="submit" class="btn btn-success"><?= $this->lang->line('forms_upload_modal_submit') ?></button>
        </div>
      </form>
    </div>
  </div>
</div>
<style>
.drop-zone { border: 2px dashed #ccc; border-radius: 8px; padding: 20px; text-align: center; cursor: pointer; transition: border-color 0.2s, background-color 0.2s; background: #fafafa; }
.drop-zone.drag-over { border-color: #0d6efd; background-color: #e8f0fe; }
.drop-zone.has-file { border-color: #198754; background-color: #f0fff4; }
</style>
<script src="<?= base_url() ?>assets/javascript/gvv_drop_file.js?v=<?= filemtime(FCPATH . 'assets/javascript/gvv_drop_file.js') ?>"></script>
<script>
(function () {
    var input = document.getElementById('upload_response_file');
    if (!input) return;
    var zone = input.closest('.drop-zone');
    var label = document.getElementById('filename-upload_response_file');

    function updateFilename(files) {
        if (files && files.length > 0) {
            label.textContent = files[0].name;
            zone.classList.add('has-file');
        }
    }

    zone.addEventListener('click', function (e) {
        if (e.target.tagName !== 'LABEL' && e.target.tagName !== 'INPUT') {
            input.click();
        }
    });
    input.addEventListener('change', function () { updateFilename(this.files); });
    zone.addEventListener('dragover', function (e) { e.preventDefault(); zone.classList.add('drag-over'); });
    zone.addEventListener('dragleave', function () { zone.classList.remove('drag-over'); });
    zone.addEventListener('drop', function (e) {
        e.preventDefault();
        zone.classList.remove('drag-over');
        var file = e.dataTransfer.files[0];
        if (file) {
            gvvDropFile(file, input, zone, <?= json_encode($this->lang->line('gvv_drop_file_unreadable')) ?>).then(function (copy) {
                if (copy) updateFilename(input.files);
            });
        }
    });
})();
</script>
<?php endif; ?>

<div class="modal fade" id="deleteSubmissionModal" tabindex="-1" aria-labelledby="deleteSubmissionModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="deleteSubmissionModalLabel"><?= $this->lang->line('forms_modal_title_delete') ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= $this->lang->line('forms_button_close') ?>"></button>
            </div>
            <div class="modal-body">
                <?= $this->lang->line('forms_modal_confirm_delete') ?> <strong><span id="deleteSubmissionId"></span></strong> ?
                <?= $this->lang->line('forms_modal_help_delete') ?>
                <div id="deleteRetention" class="alert alert-warning mt-3 mb-0 d-none">
                    <p><?= sprintf($this->lang->line('forms_retention_warning'), '<strong id="deleteRetentionUntil"></strong>') ?></p>
                    <label for="deleteRetentionReason" class="form-label"><?= $this->lang->line('forms_retention_reason_label') ?></label>
                    <textarea class="form-control" id="deleteRetentionReason" name="retention_override_reason"
                              form="deleteSubmissionForm" rows="2"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= $this->lang->line('forms_button_cancel') ?></button>
                <form id="deleteSubmissionForm" method="post" action="">
                    <button type="submit" class="btn btn-danger"><?= $this->lang->line('forms_button_delete') ?></button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
document.querySelectorAll('.btn-delete-submission').forEach(function(btn) {
    btn.addEventListener('click', function() {
        var submissionId = this.dataset.submissionId;
        var formId = this.dataset.formId;
        var identifier = this.dataset.identifier;
        var protectedUntil = this.dataset.protectedUntil;
        var reason = document.getElementById('deleteRetentionReason');
        document.getElementById('deleteRetention').classList.toggle('d-none', !protectedUntil);
        document.getElementById('deleteRetentionUntil').textContent = protectedUntil;
        reason.value = '';
        reason.required = !!protectedUntil;
        document.getElementById('deleteSubmissionId').textContent = identifier ? identifier : '#' + submissionId;
        document.getElementById('deleteSubmissionForm').action =
            '<?= site_url('forms_admin/submission_delete') ?>/' + formId + '/' + submissionId;
    });
});
</script>
