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

    <h2 class="mb-3"><?= htmlspecialchars($page['titre'], ENT_QUOTES, 'UTF-8') ?></h2>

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
