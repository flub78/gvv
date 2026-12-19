<!-- VIEW: application/views/pages/bs_refus.php -->
<?php
/**
 * Page statique réservée à des rôles que l'utilisateur connecté n'a pas.
 */
$this->load->view('bs_header', array('title' => $page['titre']));
$this->load->view('bs_menu');
$this->load->view('bs_banner');
?>
<div id="body" class="body container py-4" style="max-width: 960px;">
    <div class="alert alert-danger" role="alert">
        <h4 class="alert-heading">
            <i class="fas fa-lock me-1"></i>
            <?= $this->lang->line('pages_refus_titre') ?>
        </h4>
        <p class="mb-1">
            <?= sprintf($this->lang->line('pages_refus_texte'),
                htmlspecialchars($page['titre'], ENT_QUOTES, 'UTF-8')) ?>
        </p>
        <?php if (!empty($roles)): ?>
        <p class="mb-1">
            <?= $this->lang->line('pages_refus_roles') ?>
            <strong><?= htmlspecialchars(implode(', ', $roles), ENT_QUOTES, 'UTF-8') ?></strong>.
        </p>
        <?php endif; ?>
        <p class="mb-0"><?= $this->lang->line('pages_refus_contact') ?></p>
    </div>
    <a href="<?= site_url('welcome') ?>" class="btn btn-outline-secondary btn-sm">
        <i class="fas fa-arrow-left me-1"></i><?= $this->lang->line('pages_retour_accueil') ?>
    </a>
</div>
