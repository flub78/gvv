<!-- VIEW: application/views/bs_banner.php -->
<?php
// Check RAN mode status (config + admin rights)
$CI =& get_instance();
$CI->config->load('program');
$ran_mode_active = $CI->config->item('ran_mode_enabled') && $CI->dx_auth->is_role('admin');
$CI->load->library('Banniere_club');
$banniere = $CI->banniere_club->donnees();
$banniere_css = 'background-color: ' . $banniere['couleur']
    . '; color: ' . $banniere['couleur_titre'] . ';';
?>

<header class="container-fluid banniere banniere-<?= $banniere['style'] ?><?= $banniere['reflet'] ? ' banniere-reflet' : '' ?>" style="<?= htmlspecialchars($banniere_css, ENT_QUOTES, 'UTF-8') ?>">
    <?php if ($banniere['style'] === 'horizon'): ?>
    <svg class="banniere-ciel" viewBox="0 0 1200 88" preserveAspectRatio="none" aria-hidden="true">
        <path d="M0 88 V66 Q150 40 330 62 T680 58 T1010 64 T1200 48 V88Z" fill="#fff" opacity=".10"/>
        <path d="M0 88 V78 Q220 56 470 76 T900 72 T1200 70 V88Z" fill="#fff" opacity=".12"/>
        <path d="M0 83 C420 87 800 88 950 62 S1120 14 1200 8" fill="none" stroke="#fff" stroke-width="1.5" stroke-dasharray="7 7" opacity=".5" vector-effect="non-scaling-stroke"/>
    </svg>
    <?php endif; ?>
    <div class="banniere-vignettes banniere-gauche">
        <?php foreach ($banniere['images']['left'] as $url): ?>
        <img src="<?= htmlspecialchars($url) ?>" alt="">
        <?php endforeach; ?>
    </div>
    <h1 class="header<?= $banniere['long'] ? ' banniere-long' : '' ?>"><?= htmlspecialchars($banniere['titre'], ENT_QUOTES, 'UTF-8', FALSE) ?></h1>
    <div class="banniere-vignettes banniere-droite">
        <?php foreach ($banniere['images']['right'] as $url): ?>
        <img src="<?= htmlspecialchars($url) ?>" alt="">
        <?php endforeach; ?>
    </div>
</header>

<?php if (isset($nav_back_url) && $nav_back_url): ?>
<div class="container-fluid px-3 pt-2 pb-3">
    <a href="<?= controller_url($nav_back_url) ?>" class="btn btn-outline-secondary btn-sm" id="navBackLink">
        <i class="fas fa-arrow-left me-1"></i><?= htmlspecialchars($nav_back_label ?? 'Retour') ?>
    </a>
</div>
<?php endif; ?>

<?php if ($ran_mode_active): ?>
<div class="container-fluid p-2 bg-danger text-white text-center" style="position: sticky; top: 0; z-index: 1030; border-bottom: 3px solid #8b0000; box-shadow: 0 2px 4px rgba(0,0,0,0.2);">
    <strong style="font-size: 1.1em;">
        <i class="bi bi-exclamation-triangle-fill"></i>
        MODE RAN ACTIVÉ - SAISIE RÉTROSPECTIVE AVEC COMPENSATION AUTOMATIQUE
        <i class="bi bi-exclamation-triangle-fill"></i>
    </strong>
</div>
<?php endif; ?>