<!-- VIEW: application/views/briefing_passager/bs_uploadView.php -->
<?php
$this->load->view('bs_header');
$this->load->view('bs_menu');
$this->load->view('bs_banner');
$this->lang->load('briefing_passager');
$this->lang->load('vols_decouverte');
?>

<div id="body" class="body container-fluid">

<h3><i class="fas fa-upload"></i> <?= $this->lang->line('briefing_passager_upload') ?></h3>

<?= $message ?>

<?php if ($vld): ?>

<!-- Single unified form: VLD fields + action buttons -->
<form method="post" enctype="multipart/form-data" action="<?= site_url('briefing_passager/upload_submit/' . $vld_id) ?>">

<div class="card mb-3">
    <div class="card-header"><i class="fas fa-plane"></i> <?= $this->lang->line('briefing_passager_field_vld') ?> #<?= htmlspecialchars($vld['id']) ?></div>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-3">
                <label class="form-label small text-muted"><?= $this->lang->line('briefing_passager_field_date_vol') ?> <span class="text-danger">*</span></label>
                <input type="date" name="date_vol" class="form-control form-control-sm" required
                       value="<?= htmlspecialchars($vld['date_vol'] ?: date('Y-m-d')) ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label small text-muted"><?= $this->lang->line('briefing_passager_field_aerodrome') ?></label>
                <select name="aerodrome" class="form-select form-select-sm">
                    <?php foreach ($terrain_selector as $oaci => $nom): ?>
                    <option value="<?= htmlspecialchars($oaci) ?>"
                        <?= ($vld['aerodrome'] === $oaci) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($nom) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small text-muted"><?= $this->lang->line('briefing_passager_field_appareil') ?></label>
                <select name="airplane_immat" class="form-select form-select-sm">
                    <?php foreach ($machine_selector as $immat => $label): ?>
                    <option value="<?= htmlspecialchars($immat) ?>"
                        <?= ($vld['airplane_immat'] === $immat) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($label) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small text-muted"><?= $this->lang->line('briefing_passager_field_nom') ?> <span class="text-danger">*</span></label>
                <input type="text" name="beneficiaire" class="form-control form-control-sm" required
                       value="<?= htmlspecialchars($vld['beneficiaire'] ?? '') ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label small text-muted"><?= $this->lang->line('briefing_passager_field_pilote') ?></label>
                <select name="pilote" class="form-select form-select-sm">
                    <?php foreach ($pilote_selector as $login => $nom): ?>
                    <option value="<?= htmlspecialchars($login) ?>"
                        <?= ($vld['pilote'] === $login) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($nom) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
    </div>
</div>

<?php if ($briefing): ?>
<div class="alert alert-warning d-flex align-items-center gap-3 mb-3">
    <div>
        <?php echo attachment($briefing['id'], $briefing['file_path'], site_url('archived_documents/preview/' . $briefing['id']), site_url('archived_documents/thumbnail/' . $briefing['id'])); ?>
    </div>
    <div class="flex-grow-1">
        <i class="fas fa-exclamation-triangle"></i>
        <?= $this->lang->line('briefing_passager_already_exists') ?>
        <div class="text-muted small mt-1">
            <?= htmlspecialchars($briefing['original_filename'] ?? '') ?>
            <?= $briefing['uploaded_at'] ? '— ' . date('d/m/Y H:i', strtotime($briefing['uploaded_at'])) : '' ?>
        </div>
    </div>
    <?php if ($peut_corriger): ?>
    <div>
        <button type="submit" form="form-delete-briefing" class="btn btn-sm btn-danger"
                onclick="return confirm(<?= js_str($this->lang->line('briefing_passager_confirm_delete')) ?>)">
            <i class="fas fa-trash"></i>
        </button>
    </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php if (!empty($form_submission)): ?>
<div class="alert alert-warning d-flex align-items-center gap-3 mb-3">
    <div class="flex-grow-1">
        <i class="fas fa-clipboard-check"></i>
        <?= $this->lang->line('briefing_passager_already_exists') ?>
        <div class="text-muted small mt-1">
            <?= htmlspecialchars($form_submission['submitter_name'] ?? '') ?>
            <?= !empty($form_submission['created_at']) ? '— ' . date('d/m/Y H:i', strtotime($form_submission['created_at'])) : '' ?>
        </div>
    </div>
    <div>
        <a href="<?= site_url('forms_admin/submission_pdf/' . (int) $form_submission['form_id'] . '/' . (int) $form_submission['id']) ?>"
           class="btn btn-sm btn-outline-primary" target="_blank" rel="noopener noreferrer">
            <i class="fas fa-eye"></i> <?= $this->lang->line('briefing_passager_view') ?>
        </a>
    </div>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-body">
        <div class="mb-3">
            <label class="form-label" for="userfile"><?= $this->lang->line('briefing_passager_paper_file') ?></label>
            <div class="drop-zone" id="drop-zone">
                <i class="fas fa-cloud-upload-alt fa-2x text-muted mb-2"></i>
                <p class="mb-1"><?= $this->lang->line('gvv_drop_file_here') ?></p>
                <p class="text-muted small"><?= $this->lang->line('gvv_or') ?></p>
                <span class="btn btn-outline-secondary btn-sm">
                    <i class="fas fa-folder-open"></i> <?= $this->lang->line('gvv_choose_file') ?>
                </span>
                <input type="file" name="userfile" id="userfile" class="d-none"
                       accept=".pdf,.jpg,.jpeg,.png,.gif,.webp">
                <p class="mt-2 small text-muted" id="filename-userfile"><?= $this->lang->line('gvv_no_file_selected') ?></p>
            </div>
            <div class="form-text"><?= $this->lang->line('briefing_passager_paper_help') ?></div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <button type="submit" name="action" value="link2" class="btn btn-outline-secondary">
                <i class="fas fa-signature"></i> <?= $this->lang->line('briefing_passager_sign_online') ?>
            </button>
            <button type="submit" name="action" value="upload" class="btn btn-primary">
                <i class="fas fa-upload"></i> <?= $this->lang->line('briefing_passager_upload_paper') ?>
            </button>
            <button type="submit" name="action" value="save" class="btn btn-outline-primary">
                <i class="fas fa-save"></i> <?= $this->lang->line('gvv_button_save') ?>
            </button>
            <a href="<?= site_url('vols_decouverte') ?>" class="btn btn-outline-secondary">
                <i class="fas fa-arrow-left"></i> <?= $this->lang->line('gvv_button_cancel') ?>
            </a>
        </div>
    </div>
</div>

</form>

<style>
.drop-zone { border: 2px dashed #ccc; border-radius: 8px; padding: 20px; text-align: center; cursor: pointer; transition: border-color 0.2s, background-color 0.2s; background: #fafafa; }
.drop-zone.drag-over { border-color: #0d6efd; background-color: #e8f0fe; }
.drop-zone.has-file { border-color: #198754; background-color: #f0fff4; }
</style>
<script src="<?= base_url() ?>assets/javascript/gvv_drop_file.js?v=<?= filemtime(FCPATH . 'assets/javascript/gvv_drop_file.js') ?>"></script>
<script>
(function () {
    var input = document.getElementById('userfile');
    var zone  = document.getElementById('drop-zone');
    var label = document.getElementById('filename-userfile');

    function updateFilename(files) {
        if (files && files.length > 0) {
            label.textContent = files[0].name;
            zone.classList.add('has-file');
        }
    }

    zone.addEventListener('click', function (e) {
        if (e.target !== input) {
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

<?php if (isset($briefing) && $briefing && $peut_corriger): ?>
<form id="form-delete-briefing" method="post"
      action="<?= site_url('briefing_passager/delete/' . $briefing['id']) ?>"></form>
<?php endif; ?>

<?php else: ?>
<div class="alert alert-danger"><?= $this->lang->line('briefing_passager_not_found') ?></div>
<?php endif; ?>

</div><!-- /body -->
