<!-- VIEW: application/views/archived_documents/bs_documentsListView.php -->
<?php
/**
 * Admin documents list view (datatable + filters)
 */

$this->load->view('bs_header');
$this->load->view('bs_menu');
$this->load->view('bs_banner');

$this->lang->load('archived_documents');

$filters = isset($filters) ? $filters : array();
$is_bureau       = !empty($is_bureau);
$is_strict_admin = !empty($is_strict_admin);
$current_user    = isset($current_user) ? $current_user : '';
$filter_expired       = !empty($filters['expired']);
$filter_expiring_soon = !empty($filters['expiring_soon']);
$filter_pending       = !empty($filters['pending']);
$filter_type = isset($filters['document_type_id']) ? $filters['document_type_id'] : '';
$filter_section = isset($filters['section_id']) ? $filters['section_id'] : '';
$filter_pilot = isset($filters['pilot_login']) ? $filters['pilot_login'] : '';
$filter_machine = isset($filters['machine_immat']) ? $filters['machine_immat'] : '';
$filter_scope = isset($filters['scope']) ? $filters['scope'] : '';
?>

<div id="body" class="body container-fluid">

<h3><i class="fas fa-archive"></i> <?= $filter_pending ? $this->lang->line('archived_documents_pending_documents') : $this->lang->line('archived_documents_all_documents') ?></h3>

<?php if ($this->session->flashdata('message')): ?>
    <?= $this->session->flashdata('message') ?>
<?php endif; ?>

<div class="mb-3">
    <a href="<?= site_url('archived_documents/create') ?>" class="btn btn-sm btn-success">
        <i class="fas fa-plus"></i> <?= $this->lang->line('archived_documents_add') ?>
    </a>
    <a href="<?= site_url('document_types') ?>" class="btn btn-sm btn-outline-secondary">
        <i class="fas fa-tags"></i> <?= $this->lang->line('archived_documents_manage_types') ?>
    </a>
</div>

<style>
#doc-filter-form .select2-container { width: 100% !important; }
#doc-filter-form .select2-selection--single {
    height: 38px !important;
    padding: 6px 12px !important;
    border-color: #ced4da !important;
    border-radius: 0.375rem !important;
}
#doc-filter-form .select2-selection__rendered {
    line-height: 24px !important;
    padding: 0 !important;
}
#doc-filter-form .select2-selection__arrow {
    height: 36px !important;
}
/* Colonne fichier : toujours compacte - max-width prend le dessus sur le width inline que
   DataTables impose, overflow:hidden empêche tout texte de déborder. */
#archived-docs-table th:first-child,
#archived-docs-table td:first-child {
    max-width: 80px !important;
    overflow: hidden !important;
    white-space: nowrap !important;
}
</style>
<div class="card mb-3">
    <div class="card-header">
        <i class="fas fa-filter" aria-hidden="true"></i> Filtres
    </div>
    <div class="card-body">
<form method="get" id="doc-filter-form">
    <input type="hidden" name="filter_submitted" value="1">
    <div class="row g-2 align-items-end">
        <div class="col-sm-3">
            <div class="form-check">
                <input class="form-check-input" type="checkbox" name="filter_expired" id="filter_expired" value="1" <?= $filter_expired ? 'checked' : '' ?>>
                <label class="form-check-label <?= (isset($expired_count) && $expired_count > 0) ? 'text-danger fw-bold' : '' ?>" for="filter_expired">
                    <?= $this->lang->line('archived_documents_expired') ?> (<?= isset($expired_count) ? $expired_count : 0 ?>)
                </label>
            </div>
            <div class="form-check">
                <input class="form-check-input" type="checkbox" name="filter_expiring_soon" id="filter_expiring_soon" value="1" <?= $filter_expiring_soon ? 'checked' : '' ?>>
                <label class="form-check-label <?= (isset($expiring_soon_count) && $expiring_soon_count > 0) ? 'text-warning fw-bold' : '' ?>" for="filter_expiring_soon">
                    <?= $this->lang->line('archived_documents_expiring_soon') ?> (<?= isset($expiring_soon_count) ? $expiring_soon_count : 0 ?>)
                </label>
            </div>
            <div class="form-check">
                <input class="form-check-input" type="checkbox" name="filter_pending" id="filter_pending" value="1" <?= $filter_pending ? 'checked' : '' ?>>
                <label class="form-check-label <?= (isset($pending_count) && $pending_count > 0) ? 'text-primary fw-bold' : '' ?>" for="filter_pending">
                    <?= $this->lang->line('archived_documents_pending_documents') ?> (<?= isset($pending_count) ? $pending_count : 0 ?>)
                </label>
            </div>
        </div>
        <div class="col-sm-2">
            <label for="document_type_id" class="form-label"><?= $this->lang->line('archived_documents_type') ?></label>
            <?= form_dropdown('document_type_id', $type_selector, $filter_type, 'class="form-select big_select" id="document_type_id"') ?>
        </div>
        <div class="col-sm-2">
            <label for="section_id" class="form-label"><?= $this->lang->line('archived_documents_section') ?></label>
            <?= form_dropdown('section_id', $section_selector, $filter_section, 'class="form-select" id="section_id"') ?>
        </div>
        <div class="col-sm-2">
            <label for="pilot_login" class="form-label"><?= $this->lang->line('archived_documents_pilot') ?></label>
            <?= form_dropdown('pilot_login', $pilot_selector, $filter_pilot, 'class="form-select big_select" id="pilot_login"') ?>
        </div>
        <div class="col-sm-2 ps-3">
            <label for="machine_immat" class="form-label"><?= $this->lang->line('archived_documents_machine') ?></label>
            <?php
            $count_machines = count($machine_selector) - 1;
            $select_class = ($count_machines > 10) ? 'form-select big_select' : 'form-select';
            echo form_dropdown('machine_immat', $machine_selector, $filter_machine, 'class="' . $select_class . '" id="machine_immat"');
            ?>
        </div>
        <div class="col-sm-1">
            <label for="scope" class="form-label"><?= $this->lang->line('archived_documents_scope') ?></label>
            <?= form_dropdown('scope', $scope_selector, $filter_scope, 'class="form-select" id="scope"') ?>
        </div>
        <div class="col-sm-1 d-flex gap-1">
            <button type="submit" class="btn btn-primary flex-grow-1" title="<?= $this->lang->line('archived_documents_filter_apply') ?>">
                <i class="fas fa-filter"></i>
            </button>
            <button type="button" class="btn btn-outline-secondary" id="clear-filters" title="<?= $this->lang->line('archived_documents_filter_clear') ?>">
                <i class="fas fa-times"></i>
            </button>
        </div>
    </div>
</form>
    </div>
</div>
<script>
// Purge le state DataTables sauvegardé pour cette table afin que les largeurs de colonnes
// ne soient pas restaurées depuis une ancienne session où du texte d'erreur les avait élargies.
(function() {
    try {
        var prefix = 'DataTables_';
        Object.keys(localStorage).forEach(function(key) {
            if (key.indexOf(prefix) === 0 && key.indexOf('archived_documents') !== -1) {
                localStorage.removeItem(key);
            }
        });
    } catch(e) {}
})();

document.getElementById('clear-filters').addEventListener('click', function() {
    try {
        document.getElementById('filter_expired').checked = false;
        document.getElementById('filter_expiring_soon').checked = false;
        document.getElementById('filter_pending').checked = false;
        ['document_type_id', 'section_id', 'pilot_login', 'machine_immat', 'scope'].forEach(function(id) {
            var el = document.getElementById(id);
            if (el) el.value = '';
        });
        if (typeof $ !== 'undefined' && $.fn.select2) {
            $('#document_type_id, #section_id, #pilot_login, #machine_immat, #scope').val('').trigger('change');
        }
        // DataTables 1.9.x API (fnFilter)
        try {
            if (typeof $ !== 'undefined' && $.fn.dataTable) {
                $('.datatable').dataTable().fnFilter('');
            }
        } catch(e) {}
    } catch(e) {}
    document.getElementById('doc-filter-form').submit();
});
</script>

<div class="table-responsive">
    <table class="datatable table table-striped" id="archived-docs-table">
        <thead>
            <tr>
                <th><?= $this->lang->line('archived_documents_file') ?></th>
                <th><?= $this->lang->line('archived_documents_type') ?></th>
                <th><?= $this->lang->line('archived_documents_description') ?></th>
                <th><?= $this->lang->line('archived_documents_section') ?></th>
                <th><?= $this->lang->line('archived_documents_machine') ?></th>
                <th><?= $this->lang->line('archived_documents_pilot') ?></th>
                <th><?= $this->lang->line('archived_documents_uploaded_at') ?></th>
                <th><?= $this->lang->line('archived_documents_valid_until') ?></th>
                <th><?= $this->lang->line('archived_documents_status') ?></th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($documents as $doc): ?>
            <tr>
                <td>
                    <?php
                    $doc_is_private = !empty($doc['is_private']);
                    $can_see_file = !$doc_is_private || $is_bureau || $is_strict_admin
                        || (!empty($current_user) && $doc['pilot_login'] === $current_user);
                    ?>
                    <?php if ($can_see_file): ?>
                    <?= $doc['attachment_html'] ?>
                    <?php else: ?>
                    <span class="text-muted" title="<?= $this->lang->line('archived_documents_no_file_access') ?>">
                        <i class="fas fa-lock"></i>
                    </span>
                    <?php endif; ?>
                </td>
                <td>
                    <?php $type_label = !empty($doc['type_name']) ? $doc['type_name'] : $this->lang->line('archived_documents_type_other'); ?>
                    <?= htmlspecialchars($type_label) ?>
                    <?php if (!empty($doc['is_private'])): ?>
                    <span class="badge bg-secondary ms-1" title="<?= $this->lang->line('archived_documents_private') ?>"><i class="fas fa-lock"></i></span>
                    <?php endif; ?>
                </td>
                <td><?= htmlspecialchars($doc['description'] ?? '') ?></td>
                <td>
                    <?php if (!empty($doc['section_name'])): ?>
                        <?= htmlspecialchars($doc['section_name']) ?>
                    <?php else: ?>
                        <span class="text-muted">-</span>
                    <?php endif; ?>
                </td>
                <td>
                    <?php if (!empty($doc['machine_immat'])): ?>
                        <?= htmlspecialchars($doc['machine_immat']) ?>
                    <?php else: ?>
                        <span class="text-muted">-</span>
                    <?php endif; ?>
                </td>
                <td>
                    <?php if (!empty($doc['pilot_nom'])): ?>
                        <?= htmlspecialchars($doc['pilot_prenom'] . ' ' . $doc['pilot_nom']) ?>
                    <?php else: ?>
                        <span class="text-muted">-</span>
                    <?php endif; ?>
                </td>
                <td><?= date('d/m/Y', strtotime($doc['uploaded_at'])) ?></td>
                <td>
                    <?php if ($doc['valid_until']):
                        $is_expired_date = strtotime($doc['valid_until']) < mktime(0,0,0);
                    ?>
                        <span <?= $is_expired_date ? 'class="text-danger fw-bold"' : '' ?>>
                            <?= date('d/m/Y', strtotime($doc['valid_until'])) ?>
                        </span>
                    <?php else: ?>
                        <span class="text-muted">-</span>
                    <?php endif; ?>
                </td>
                <td>
                    <?php
                    $is_expired_date = $doc['valid_until'] && strtotime($doc['valid_until']) < mktime(0,0,0);
                    if (!empty($doc['alarm_disabled']) && $is_expired_date):
                    ?>
                        <span class="badge bg-warning text-dark">
                            <i class="fas fa-bell-slash"></i> <?= $this->lang->line('archived_documents_alarm_disabled') ?>
                        </span>
                    <?php else:
                        $status = $doc['expiration_status'];
                        $badge_class = Archived_documents_model::status_badge_class($status);
                        $status_label = Archived_documents_model::status_label($status);
                    ?>
                        <span class="badge <?= $badge_class ?>"><?= $status_label ?></span>
                    <?php endif; ?>
                </td>
                <td>
                    <a href="<?= site_url('archived_documents/view/' . $doc['id']) ?>" class="btn btn-sm btn-outline-primary" title="<?= $this->lang->line('archived_documents_view') ?>">
                        <i class="fas fa-eye"></i>
                    </a>
                    <?php if ($can_see_file): ?>
                    <a href="<?= site_url('archived_documents/download/' . $doc['id']) ?>" class="btn btn-sm btn-outline-secondary" title="<?= $this->lang->line('archived_documents_download') ?>">
                        <i class="fas fa-download"></i>
                    </a>
                    <?php endif; ?>
                    <?php if (!empty($is_admin) && !empty($doc['mime_type']) && $doc['mime_type'] === 'application/pdf'): ?>
                    <a href="<?= site_url('acceptance_admin/page?filter_archived_document_id=' . $doc['id']) ?>" class="btn btn-sm btn-outline-success" title="<?= $this->lang->line('archived_documents_view_acceptances') ?>">
                        <i class="fas fa-clipboard-check"></i>
                    </a>
                    <?php endif; ?>
                    <a href="<?= site_url('archived_documents/delete/' . $doc['id']) ?>" data-gvv-post="1"
                       class="btn btn-sm btn-outline-danger"
                       title="<?= $this->lang->line('archived_documents_delete') ?>"
                       onclick="return confirm(<?= js_str($this->lang->line('archived_documents_confirm_delete')) ?>);">
                        <i class="fas fa-trash"></i>
                    </a>
                    <?php
                    $can_validate_doc = !empty($is_admin) && !empty($doc['pilot_login'])
                        && !empty($doc['validation_status']) && $doc['validation_status'] === 'pending'
                        && (!$doc_is_private || $is_bureau || $is_strict_admin);
                    if ($can_validate_doc): ?>
                    <a href="<?= site_url('archived_documents/approve/' . $doc['id']) ?>" data-gvv-post="1"
                        class="btn btn-sm btn-success"
                        title="<?= $this->lang->line('archived_documents_approve') ?>">
                        <i class="fas fa-check"></i>
                    </a>
                    <?php endif; ?>
                    <?php if (!empty($is_admin) || !empty($is_bureau) || !empty($is_strict_admin)):
                        // Build subject: description + pilot + machine, fallback to type name
                        $email_subject_parts = array();
                        $desc = trim($doc['description'] ?? '');
                        $type_label_for_subject = !empty($doc['type_name']) ? $doc['type_name'] : $this->lang->line('archived_documents_type_other');
                        $email_subject_parts[] = !empty($desc) ? $desc : $type_label_for_subject;
                        if (!empty($doc['pilot_nom'])) {
                            $email_subject_parts[] = trim(($doc['pilot_prenom'] ?? '') . ' ' . $doc['pilot_nom']);
                        }
                        if (!empty($doc['machine_immat'])) {
                            $email_subject_parts[] = $doc['machine_immat'];
                        }
                        $email_subject = implode(' - ', $email_subject_parts);
                        $email_recipient = $doc['pilot_email'] ?? '';
                    ?>
                    <button type="button"
                        class="btn btn-sm btn-outline-info doc-email-btn"
                        title="<?= $this->lang->line('archived_documents_send_email') ?>"
                        data-doc-id="<?= (int)$doc['id'] ?>"
                        data-recipient="<?= htmlspecialchars($email_recipient) ?>"
                        data-subject="<?= htmlspecialchars($email_subject) ?>">
                        <i class="fas fa-envelope"></i>
                    </button>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

</div>

<!-- Modal: envoi d'email sur un document -->
<div class="modal fade" id="docEmailModal" tabindex="-1" aria-labelledby="docEmailModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="docEmailModalLabel"><i class="fas fa-envelope"></i> <?= $this->lang->line('archived_documents_send_email') ?></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
      </div>
      <form id="docEmailForm" method="post" action="">
        <div class="modal-body">
          <div class="mb-3">
            <label class="form-label fw-semibold"><?= $this->lang->line('archived_documents_email_recipients') ?> *</label>
            <div id="recipientChips" class="d-flex flex-wrap gap-1 p-2 border rounded bg-light mb-2" style="min-height:38px;"></div>
            <input type="hidden" id="docEmailRecipients" name="recipients">
            <div id="recipientError" class="text-danger small mb-2" style="display:none;"></div>
            <div class="input-group mb-2">
              <input type="text" class="form-control" id="memberEmailSearch"
                     list="memberEmailDatalist" autocomplete="off"
                     placeholder="<?= $this->lang->line('archived_documents_email_add_member') ?>">
              <datalist id="memberEmailDatalist">
                <?php if (!empty($member_emails)): ?>
                <?php foreach ($member_emails as $m): ?>
                <option value="<?= htmlspecialchars($m['memail']) ?>"
                        label="<?= htmlspecialchars(trim($m['mprenom'] . ' ' . $m['mnom'])) ?>">
                <?php endforeach; ?>
                <?php endif; ?>
              </datalist>
              <button type="button" class="btn btn-outline-secondary" id="addMemberEmailBtn">
                <i class="fas fa-plus"></i> <?= $this->lang->line('archived_documents_email_add') ?>
              </button>
            </div>
            <div class="input-group">
              <input type="email" class="form-control" id="freeEmailInput"
                     placeholder="<?= $this->lang->line('archived_documents_email_add_free') ?>">
              <button type="button" class="btn btn-outline-secondary" id="addFreeEmailBtn">
                <i class="fas fa-plus"></i> <?= $this->lang->line('archived_documents_email_add') ?>
              </button>
            </div>
          </div>
          <div class="mb-3">
            <label for="docEmailSubject" class="form-label"><?= $this->lang->line('archived_documents_email_subject') ?></label>
            <input type="text" class="form-control" id="docEmailSubject" name="subject" required>
          </div>
          <div class="mb-3">
            <label for="docEmailBody" class="form-label"><?= $this->lang->line('archived_documents_email_body') ?></label>
            <textarea class="form-control" id="docEmailBody" name="body" rows="8" required></textarea>
          </div>
        </div>
        <div class="modal-footer">
          <div class="d-flex gap-2 justify-content-end w-100">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Fermer</button>
            <button type="submit" class="btn btn-primary">
              <i class="fas fa-paper-plane"></i> <?= $this->lang->line('archived_documents_email_send') ?>
            </button>
          </div>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
(function() {
    var senderSignature  = <?= json_encode(isset($sender_signature) ? $sender_signature : $this->config->item('nom_club')) ?>;
    var sendEmailBaseUrl = <?= json_encode(site_url('archived_documents/send_email')) ?> + '/';
    var msgInvalid       = <?= json_encode($this->lang->line('archived_documents_email_invalid')) ?>;
    var msgDuplicate     = <?= json_encode($this->lang->line('archived_documents_email_already_added')) ?>;
    var msgNoRecipient   = <?= json_encode($this->lang->line('archived_documents_email_no_recipients')) ?>;

    var recipients = [];

    function isValidEmail(email) {
        return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email);
    }

    function showError(msg) {
        var el = document.getElementById('recipientError');
        el.textContent = msg;
        el.style.display = '';
    }

    function clearError() {
        var el = document.getElementById('recipientError');
        el.textContent = '';
        el.style.display = 'none';
    }

    function escapeHtml(str) {
        return str.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function renderChips() {
        var container = document.getElementById('recipientChips');
        container.innerHTML = '';
        recipients.forEach(function(email) {
            var chip = document.createElement('span');
            chip.className = 'badge bg-secondary d-inline-flex align-items-center gap-1 py-1 px-2';
            chip.style.fontSize = '0.85em';
            var label = document.createElement('span');
            label.textContent = email;
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'btn-close btn-close-white';
            btn.style.fontSize = '0.55em';
            btn.setAttribute('aria-label', 'Retirer');
            btn.addEventListener('click', (function(e) {
                return function() { removeRecipient(e); };
            })(email));
            chip.appendChild(label);
            chip.appendChild(btn);
            container.appendChild(chip);
        });
        document.getElementById('docEmailRecipients').value = recipients.join(',');
    }

    function addRecipient(email) {
        email = email.trim().toLowerCase();
        if (!isValidEmail(email)) {
            showError(msgInvalid);
            return false;
        }
        if (recipients.indexOf(email) !== -1) {
            showError(msgDuplicate);
            return false;
        }
        clearError();
        recipients.push(email);
        renderChips();
        return true;
    }

    function removeRecipient(email) {
        recipients = recipients.filter(function(e) { return e !== email; });
        renderChips();
    }

    function buildEmailBody(subject) {
        return "Bonjour,\n\nVoici le document " + subject + "\n\nCordialement,\n" + senderSignature;
    }

    document.getElementById('addMemberEmailBtn').addEventListener('click', function() {
        var input = document.getElementById('memberEmailSearch');
        if (addRecipient(input.value)) { input.value = ''; }
    });

    document.getElementById('memberEmailSearch').addEventListener('keydown', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            if (addRecipient(this.value)) { this.value = ''; }
        }
    });

    document.getElementById('memberEmailSearch').addEventListener('change', function() {
        if (isValidEmail(this.value.trim())) {
            if (addRecipient(this.value)) { this.value = ''; }
        }
    });

    document.getElementById('addFreeEmailBtn').addEventListener('click', function() {
        var input = document.getElementById('freeEmailInput');
        if (addRecipient(input.value)) { input.value = ''; }
    });

    document.getElementById('freeEmailInput').addEventListener('keydown', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            if (addRecipient(this.value)) { this.value = ''; }
        }
    });

    document.getElementById('docEmailForm').addEventListener('submit', function(e) {
        if (recipients.length === 0) {
            e.preventDefault();
            showError(msgNoRecipient);
        }
    });

    document.querySelectorAll('.doc-email-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var docId     = this.getAttribute('data-doc-id');
            var recipient = this.getAttribute('data-recipient');
            var subject   = this.getAttribute('data-subject');

            recipients = [];
            clearError();
            document.getElementById('memberEmailSearch').value = '';
            document.getElementById('freeEmailInput').value    = '';
            document.getElementById('docEmailSubject').value   = subject;
            document.getElementById('docEmailBody').value      = buildEmailBody(subject);
            document.getElementById('docEmailForm').action     = sendEmailBaseUrl + docId;

            if (recipient) { addRecipient(recipient); }

            new bootstrap.Modal(document.getElementById('docEmailModal')).show();
        });
    });
})();
</script>
