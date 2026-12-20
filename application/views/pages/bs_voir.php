<!-- VIEW: application/views/pages/bs_voir.php -->
<?php
/**
 * Lecture d'une page statique, dans le cadre de GVV : menu complet pour un
 * membre connecté, barre réduite pour un visiteur (bs_menu).
 */
$this->load->view('bs_header', array('title' => $page['titre']));
$this->load->view('bs_menu');
$this->load->view('bs_banner');
?>
<div id="body" class="body container py-3 page-statique" style="max-width: 960px;">

    <?php if ($page['etat'] !== 'publiee'): ?>
    <div class="alert alert-warning" role="alert">
        <i class="fas fa-eye-slash me-1"></i>
        <?= $this->lang->line('pages_brouillon_visible_admin') ?>
    </div>
    <?php endif; ?>

    <?= render_flash($this->session) ?>

    <div class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-3">
        <h2 class="mb-0"><?= htmlspecialchars($page['titre'], ENT_QUOTES, 'UTF-8') ?></h2>
        <div class="btn-group btn-group-sm d-print-none" role="group" id="actions-page"
            aria-label="<?= htmlspecialchars($this->lang->line('pages_actions'), ENT_QUOTES, 'UTF-8') ?>">
            <button type="button" class="btn btn-outline-secondary" id="copier-markdown"
                title="<?= htmlspecialchars($this->lang->line('pages_copier_aide'), ENT_QUOTES, 'UTF-8') ?>">
                <i class="fas fa-copy me-1" aria-hidden="true"></i><?= $this->lang->line('pages_copier') ?>
            </button>
            <a class="btn btn-outline-secondary" id="telecharger-markdown"
                href="<?= site_url('pages/markdown/' . $page['slug']) ?>"
                title="<?= htmlspecialchars($this->lang->line('pages_markdown_aide'), ENT_QUOTES, 'UTF-8') ?>">
                <i class="fab fa-markdown me-1" aria-hidden="true"></i>.md
            </a>
            <a class="btn btn-outline-secondary" id="telecharger-pdf" target="_blank" rel="noopener"
                href="<?= site_url('pages/pdf/' . $page['slug']) ?>"
                title="<?= htmlspecialchars($this->lang->line('pages_pdf_aide'), ENT_QUOTES, 'UTF-8') ?>">
                <i class="fas fa-file-pdf me-1" aria-hidden="true"></i>PDF
            </a>
            <a class="btn btn-outline-secondary" id="telecharger-archive"
                href="<?= site_url('pages/archive/' . $page['slug']) ?>"
                title="<?= htmlspecialchars($this->lang->line('pages_archive_aide'), ENT_QUOTES, 'UTF-8') ?>">
                <i class="fas fa-file-archive me-1" aria-hidden="true"></i><?= $this->lang->line('pages_archive') ?>
            </a>
        </div>
    </div>
    <div id="copie-resultat" class="alert py-2 d-none" role="status"></div>
    <textarea id="page-markdown" hidden readonly><?= htmlspecialchars((string) $page['markdown'], ENT_QUOTES, 'UTF-8') ?></textarea>

    <article class="markdown-content">
        <?php if (trim((string) $page['markdown']) === ''): ?>
        <p class="text-muted"><?= $this->lang->line('pages_vide') ?></p>
        <?php else: ?>
        <?= $html ?>
        <?php endif; ?>
    </article>

    <?php if (!$this->dx_auth->is_logged_in()): ?>
    <p class="mt-4 small">
        <a href="<?= site_url('auth/login') ?>">
            <i class="fas fa-sign-in-alt me-1"></i><?= $this->lang->line('pages_se_connecter') ?>
        </a>
    </p>
    <?php endif; ?>
</div>

<script>
(function () {
    var bouton = document.getElementById('copier-markdown');
    var resultat = document.getElementById('copie-resultat');
    function afficher(ok) {
        resultat.className = 'alert py-2 ' + (ok ? 'alert-success' : 'alert-danger');
        resultat.textContent = ok
            ? <?= json_encode($this->lang->line('pages_copie_ok')) ?>
            : <?= json_encode($this->lang->line('pages_copie_echec')) ?>;
    }
    // Le presse-papier asynchrone n'existe qu'en HTTPS : repli sur une
    // sélection copiée
    function copierSelection(texte) {
        var t = document.createElement('textarea');
        t.value = texte;
        t.style.position = 'fixed';
        t.style.opacity = '0';
        document.body.appendChild(t);
        t.select();
        var ok = false;
        try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
        document.body.removeChild(t);
        return ok;
    }
    bouton.addEventListener('click', function () {
        var texte = document.getElementById('page-markdown').value;
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(texte).then(function () {
                afficher(true);
            }, function () {
                afficher(copierSelection(texte));
            });
        } else {
            afficher(copierSelection(texte));
        }
    });
})();
</script>
