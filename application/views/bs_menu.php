<!-- VIEW: application/views/bs_menu.php -->
<?php

/**
 *    GVV Gestion vol à voile
 *    Copyright (C) 2011  Philippe Boissel & Frédéric Peignot
 *
 *    This program is free software: you can redistribute it and/or modify
 *    it under the terms of the GNU General Public License as published by
 *    the Free Software Foundation, either version 3 of the License, or
 *    (at your option) any later version.
 *
 *    This program is distributed in the hope that it will be useful,
 *    but WITHOUT ANY WARRANTY; without even the implied warranty of
 *    MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *    GNU General Public License for more details.
 *
 *    You should have received a copy of the GNU General Public License
 *    along with this program.  If not, see <http://www.gnu.org/licenses/>.
 *
 *    Menu horizontal
 *
 *    @package vues
 */

$this->lang->load('gvv');
$this->lang->load('welcome');
$this->lang->load('admin');
$this->lang->load('membre');
$this->lang->load('attachments');
$this->lang->load('sections');
$this->lang->load('archived_documents');
$this->lang->load('document_types');
$this->lang->load('acceptance');
$this->lang->load('briefing_passager');
$this->lang->load('paiements_en_ligne');
$this->lang->load('email_lists');
$this->lang->load('motd');
$this->lang->load('compta');

$CI = &get_instance();
$CI->config->load('program');
$banner_color = trim((string) $CI->config->item('banner_color'));
if ($banner_color === '') {
    $banner_color = 'green';
}

// Base antérieure aux rôles par section (restauration d'une très ancienne
// sauvegarde) : ni sections ni rôles par section. Le menu complet ne peut pas
// s'afficher ; un menu réduit mène à la migration (voir MY_Controller).
if (!$CI->dx_auth->roles_par_section_disponibles()) {
    $couleur = htmlspecialchars($banner_color, ENT_QUOTES, 'UTF-8');
?>
<body>
  <nav class="navbar navbar-dark bg-dark pb-3 sticky-top" id="menu_base_a_migrer">
    <div class="container-fluid">
      <span class="navbar-brand btn btn-sm" style="background-color:<?= texte_html($couleur) ?>;border-color:<?= texte_html($couleur) ?>;color:white;"><?= translation("gvv_base_a_migrer_title") ?></span>
      <?php if (is_logged_in()) : ?>
        <div class="d-flex">
          <?php if ($CI->dx_auth->is_admin()) : ?>
            <a class="btn btn-outline-light btn-sm ms-2" href="<?= controller_url("migration") ?>">
              <i class="fas fa-exchange-alt"></i> <?= translation("gvv_admin_menu_migrate") ?>
            </a>
          <?php endif; ?>
          <a class="btn btn-outline-light btn-sm ms-2" href="<?= controller_url("auth/logout") ?>">
            <i class="fas fa-sign-out-alt"></i> <?= translation("gvv_button_exit") ?>
          </a>
        </div>
      <?php endif; ?>
    </div>
  </nav>
<?php
    return;
}

$CI->load->model('sections_model');
$section = $CI->sections_model->section();
$current_section_id = (int) $CI->session->userdata('section');

// Nombre réel de sections dans la table (hors section interne id=0)
$total_real_sections = $CI->sections_model->count_real();

// Quand il n'y a qu'une seule section, synchroniser automatiquement la session
if ($total_real_sections == 1) {
    $unique_section = $CI->sections_model->get_unique_section();
    if ($unique_section && $current_section_id != (int) $unique_section['id']) {
        $CI->session->set_userdata('section', $unique_section['id']);
        $current_section_id = (int) $unique_section['id'];
    }
}

$public_vd_url = site_url('vols_decouverte/public_vd?section=' . $current_section_id);
// Sélecteur de sections filtré par droits
$selector_functional = true;
if ($CI->dx_auth->is_logged_in()) {
    $user_id = $CI->dx_auth->get_user_id();
    $section_selector = $CI->sections_model->selector_for_user($user_id);
} else {
    $section_selector = $CI->sections_model->selector_with_all();
}

// Nombre d'elements d'acceptation en attente pour le badge de menu (Lot 4)
$acceptance_pending_count = 0;
if ($CI->dx_auth->is_logged_in()) {
    $CI->load->model('acceptance_items_model');
    $acceptance_pending_count = count($CI->acceptance_items_model->get_pending_items_for_user($CI->dx_auth->get_username()));
}

// Entrées des pages statiques placées dans les menus
$CI->load->helper('pages_statiques');

?>

<body>
  <!-- Navbar -->
  <nav class="navbar navbar-expand-sm navbar-dark bg-dark pb-3 sticky-top">
    <div class="container-fluid">

      <a class="navbar-brand btn btn-sm" href="<?= controller_url("welcome") ?>" style="background-color:<?= htmlspecialchars($banner_color, ENT_QUOTES, 'UTF-8') ?>;border-color:<?= htmlspecialchars($banner_color, ENT_QUOTES, 'UTF-8') ?>;color:white;"><i class="fa fa-home me-1"></i>Accueil GVV</a>
      <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mynavbar">
        <span class="" role="button"><i class="fa fa-bars" aria-hidden="true" style="color:#e6e6ff"></i></span>
      </button>

      <?php if (is_logged_in()) : ?>
        <div class="collapse navbar-collapse" id="mynavbar">
          <ul class="navbar-nav me-auto">

            <?php if (has_role('ca') || has_role('backup_db')) : ?>
              <li class="nav-item dropdown">
                <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown"><?= translation("gvv_menu_admin") ?></a>
                <ul class="dropdown-menu">

                  <?php if ($this->config->item('gestion_vd')) : ?>
                    <li><a class="dropdown-item" href="#"><i class="fas fa-plane-departure text-info"></i> <?= translation("gvv_menu_vols_decouverte") ?>&raquo;</a>
                      <ul class="submenu dropdown-menu">

                        <?php if (has_vd_role()) : ?>
                          <li><a class="dropdown-item" href="<?= controller_url("vols_decouverte") ?>"><i class="fas fa-ticket-alt text-success"></i> <?= translation("gvv_menu_liste_des_bons") ?></a></li>
                          <?php if (has_role('gestion_vd')) : ?>
                          <li><a class="dropdown-item" href="<?= controller_url("vols_decouverte/create") ?>"><i class="fas fa-plus-circle text-warning"></i> <?= translation("gvv_menu_vendre_un_bon") ?></a></li>
                          <?php endif; ?>
                          <?php if ($current_section_id > 0) : ?>
                          <li><a class="dropdown-item" href="<?= $public_vd_url ?>" target="_blank" rel="noopener noreferrer"><i class="fas fa-globe text-info"></i> <?= translation("gvv_menu_public_page") ?></a></li>
                          <?php endif; ?>
                          <li><a class="dropdown-item" href="<?= controller_url("vols_decouverte/select_by_id") ?>"><i class="fas fa-search text-primary"></i> <?= translation("gvv_menu_vols_decouverte_select") ?></a></li>
                          <?php if (has_role('club-admin')) : ?>
                          <li><a class="dropdown-item" href="<?= controller_url("vols_decouverte_looks") ?>"><i class="fas fa-cog text-secondary"></i> <?= translation("gvv_menu_vd_looks") ?></a></li>
                          <?php endif; ?>
                          <?php if (has_briefing_admin_role() && $current_section_id === 2) : ?>
                          <li><a class="dropdown-item" href="<?= controller_url("forms_admin/submissions/briefing_passager_ulm") ?>"><i class="fas fa-clipboard-check text-success"></i> <?= translation("briefing_passager_menu") ?></a></li>
                          <?php endif; ?>
                          <?= pages_menu_entrees('vols_decouverte') ?>
                        <?php endif; ?>
                      </ul>
                    </li>
                  <?php endif; ?>

              <?php if (has_role('ca') || has_role('bureau') || has_role('admin')) : ?>
                  <li><a class="dropdown-item" href="#"><i class="fas fa-chart-line text-info"></i> <?= translation("gvv_menu_reports") ?> &raquo;</a>
                <ul class="submenu dropdown-menu">

                  <?php if ($section && !empty($section['gestion_planeurs'])) : ?>
                  <li><a class="dropdown-item" href="<?= controller_url("alarmes") ?>"><i class="fas fa-exclamation-triangle text-warning"></i> <?= translation("gvv_menu_validities") ?></a></li>
                  <?php endif; ?>
                  <?php if ($this->config->item('gestion_documentaire')) : ?>
                  <li><a class="dropdown-item" href="<?= controller_url("archived_documents/page") ?>"><i class="fas fa-archive text-info"></i> <?= translation("archived_documents_all_documents") ?></a></li>
                  <li><a class="dropdown-item" href="<?= controller_url("archived_documents/pending") ?>"><i class="fas fa-clock text-info"></i> <?= translation("archived_documents_pending_documents") ?></a></li>
                  <?php endif; ?>
                  <?php if (has_role('admin')) : ?>
                  <li><a class="dropdown-item" href="<?= controller_url("acceptance_admin/page") ?>"><i class="fas fa-clipboard-check text-info"></i> <?= translation("acceptance_admin_menu") ?></a></li>
                  <?php endif; ?>
                  <?php if (has_role('bureau')) : ?>
                    <li><a class="dropdown-item" href="<?= controller_url("rapports/financier") ?>"><i class="fas fa-file-invoice-dollar text-success"></i> <?= translation("gvv_menu_reports_financial_reports") ?></a></li>
                  <?php endif; ?>
                  <?php if (has_role('ca')) : ?>
                    <?php if ($section && !empty($section['gestion_planeurs'])) : ?>
                    <li><a class="dropdown-item" href="<?= controller_url("rapports/ffvv") ?>"><i class="fas fa-flag text-primary"></i> <?= translation("gvv_menu_reports_federal_report") ?></a></li>
                    <?php endif; ?>
                    <li><a class="dropdown-item" href="<?= controller_url("adherents_report") ?>"><i class="fas fa-users text-success"></i> <?= translation("gvv_menu_adherents_report") ?></a></li>
                  <?php endif; ?>
                  <?php if (has_role('admin')) : ?>
                    <li><a class="dropdown-item" href="<?= controller_url("rapports/dgac") ?>"><i class="fas fa-building text-danger"></i> <?= translation("gvv_menu_reports_admin_report") ?></a></li>
                  <?php endif; ?>

                </ul>
              </li>
              <?php endif; ?>

              <?php if (has_role('ca') && $section && !empty($section['gestion_planeurs'])) : ?>
                <li><a class="dropdown-item" href="#"><i class="fas fa-cloud text-primary"></i> <?= translation("HEVA") ?> &raquo;</a>
                  <ul class="submenu dropdown-menu">
                    <li><a class="dropdown-item" href="<?= controller_url("FFVV/association") ?>"><i class="fas fa-users text-primary"></i> <?= translation("Association") ?></a></li>
                    <li><a class="dropdown-item" href="<?= controller_url("FFVV/licences") ?>"><i class="fas fa-id-card text-success"></i> <?= translation("Licenciés") ?></a></li>
                    <li><a class="dropdown-item" href="<?= controller_url("FFVV/sales") ?>"><i class="fas fa-shopping-cart text-success"></i> <?= translation("Facturation club") ?></a></li>
                    <li><a class="dropdown-item" href="<?= controller_url("FFVV/players") ?>"><i class="fas fa-cash-register text-warning"></i> <?= translation("Vente Licences") ?></a></li>
                    <li><a class="dropdown-item" href="<?= controller_url("FFVV/qualif_types") ?>"><i class="fas fa-certificate text-info"></i> <?= translation("Types de qualif") ?></a></li>
                    <li><a class="dropdown-item" href="<?= controller_url("FFVV/facturation") ?>"><i class="fas fa-file-invoice text-danger"></i> <?= translation("Facturation") ?></a></li>
                  </ul>
                </li>
              <?php endif; ?>

              <?php if (has_role('ca')) : ?>
                <li><a class="dropdown-item" href="#"><i class="fas fa-cogs text-primary"></i> <?= translation("gvv_menu_admin_club") ?> &raquo;</a>
                  <ul class="submenu dropdown-menu">
                    <?php if (parametres_accessible()) : ?>
                    <?php $this->lang->load('parametres'); ?>
                    <li><a class="dropdown-item" href="<?= controller_url("parametres") ?>"><i class="fas fa-sliders-h text-primary"></i> <?= $this->lang->line('parametres_title') ?></a></li>
                    <?php endif; ?>
                    <?php if (has_role('club-admin')) : ?>
                    <?php if ($this->dx_auth->is_admin()): ?>
                    <li><a class="dropdown-item" href="<?= controller_url('paiements_en_ligne/admin_config') ?>"><i class="fas fa-credit-card text-success"></i> <?= translation("gvv_admin_config_title") ?></a></li>
                    <?php endif; ?>
                    <li><a class="dropdown-item" href="<?= controller_url("motd/page") ?>"><i class="fas fa-bullhorn text-warning"></i> <?= translation("motd_title") ?></a></li>
                    <?php endif; ?>
                    <li><a class="dropdown-item" href="<?= controller_url("email_lists") ?>"><i class="fas fa-envelope text-primary"></i> <?= translation("email_lists_menu") ?></a></li>
                    <li><a class="dropdown-item" href="<?= controller_url("gestion_roles") ?>"><i class="fas fa-users-cog text-warning"></i> <?= translation("gvv_menu_gestion_roles") ?></a></li>
                    <?php if (has_role('club-admin')) : ?>
                    <li><a class="dropdown-item" href="<?= controller_url("authorization") ?>"><i class="fas fa-shield-alt text-danger"></i> <?= translation("authorization_title") ?></a></li>
                    <?php endif; ?>
                    <li><a class="dropdown-item" href="<?= controller_url("terrains/page") ?>"><i class="fas fa-road text-success"></i> <?= translation("welcome_airfield_title") ?></a></li>
                    <?php if ($section && !empty($section['gestion_planeurs'])) : ?>
                    <li><a class="dropdown-item" href="<?= controller_url("historique") ?>"><i class="fas fa-history text-info"></i> <?= translation("welcome_history_title") ?></a></li>
                    <?php endif; ?>
                    <li><a class="dropdown-item" href="<?= controller_url("welcome/ca") ?>"><i class="fas fa-chart-bar text-primary"></i> <?= translation("welcome_reports_title") ?></a></li>
                    <?php if (has_role('club-admin')) : ?>
                    <?php $this->lang->load('pages'); ?>
                    <li><a class="dropdown-item" href="<?= controller_url('pages_admin/page') ?>"><i class="fas fa-file-alt text-primary"></i> <?= $this->lang->line('pages_admin_menu') ?></a></li>
                    <?php endif; ?>
                    <?php if ($section && !empty($section['gestion_planeurs'])) : ?>
                    <li><a class="dropdown-item" href="<?= controller_url("event/page") ?>"><i class="fas fa-certificate text-warning"></i> <?= translation("welcome_certificates") ?></a></li>
                    <?php endif; ?>
                    <?php if (has_role('club-admin') && $this->config->item('gestion_documentaire')) : ?>
                    <li><a class="dropdown-item" href="<?= controller_url("document_types/page") ?>"><i class="fas fa-file-alt text-info"></i> <?= translation("document_types_title") ?></a></li>
                    <?php endif; ?>
                    <?php if (has_role('club-admin') && $this->config->item('veille')) : ?>
                    <?php $this->lang->load('newsletter'); ?>
                    <li><a class="dropdown-item" href="<?= controller_url("newsletter_admin/editions") ?>"><i class="fas fa-newspaper text-info"></i> <?= $this->lang->line('nl_editions_title') ?></a></li>
                    <li><a class="dropdown-item" href="<?= controller_url("newsletter_admin") ?>"><i class="fas fa-users text-info"></i> <?= $this->lang->line('newsletter_admin_title') ?></a></li>
                    <?php endif; ?>
                  </ul>
                </li>

              <?php endif; ?>

              <?php if (has_role('tresorier')) : ?>

                <li><a class="dropdown-item" href="#"><i class="fas fa-calculator text-success"></i> <?= translation("gvv_menu_admin_accounting") ?> &raquo;</a>
                  <ul class="submenu dropdown-menu">

                    <?php if (has_role('super-tresorier')) : ?>
                    <li><a class="dropdown-item" href="<?= controller_url("comptes/cloture") ?>"><i class="fas fa-calendar-check text-danger"></i> <?= translation("welcome_database_endofyear_title") ?></a></li>
                    <?php endif; ?>
                    <?php $this->lang->load('clotures'); ?>
                    <li><a class="dropdown-item" href="<?= controller_url("comptes/historique_clotures") ?>"><i class="fas fa-history text-secondary"></i> <?= $this->lang->line('gvv_cloture_historique') ?></a></li>
                    <li><a class="dropdown-item" href="<?= controller_url("dbchecks/clotures") ?>"><i class="fas fa-check-double text-success"></i> <?= $this->lang->line('gvv_controle_titre') ?></a></li>

                    <li><a class="dropdown-item" href="<?= controller_url("plan_comptable/page") ?>"><i class="fas fa-book text-primary"></i> <?= translation("welcome_chart_of_account_title") ?></a></li>
                    <li><a class="dropdown-item" href="<?= controller_url("produits/page") ?>"><i class="fas fa-dollar-sign text-success"></i> <?= translation("welcome_price_list_title") ?></a></li>
                    <?php if ($this->config->item('gestion_tickets')) : ?>
                      <li><a class="dropdown-item" href="<?= controller_url("types_ticket/page") ?>"><i class="fas fa-ticket-alt text-warning"></i> <?= translation("welcome_ticket_types_title") ?></a></li>
                    <?php endif; ?>
                    <?php if (has_role('super-tresorier') || $this->dx_auth->is_admin()): ?>
                    <li><a class="dropdown-item" href="<?= controller_url("compta/create") ?>"><i class="fas fa-pencil-alt text-info"></i> <?= translation("welcome_global_entries_title") ?></a></li>
                    <li><a class="dropdown-item" href="<?= controller_url("compta/transfert") ?>"><i class="fas fa-exchange-alt text-warning"></i> <?= translation("gvv_transfert_menu") ?></a></li>
                    <li><a class="dropdown-item" href="<?= controller_url("compta/import_ecritures") ?>"><i class="fas fa-file-import text-warning"></i> <?= translation("gvv_import_title") ?></a></li>
                    <?php endif; ?>

                    <li><a class="dropdown-item" href="<?= controller_url("paiements_en_ligne/liste") ?>"><i class="fas fa-credit-card text-success"></i> <?= translation("gvv_liste_menu") ?></a></li>
                    <li><a class="dropdown-item" href="<?= controller_url("paiements_en_ligne/genere_bar_qrcode") ?>"><i class="fas fa-qrcode text-primary"></i> <?= translation("gvv_bar_qrcode_menu") ?></a></li>
                    <li><a class="dropdown-item" href="<?= controller_url("rapports/financier") ?>"><i class="fas fa-chart-line text-success"></i> <?= translation("welcome_global_financial_report") ?></a></li>
                    <?php if ($this->config->item('gestion_tickets')) : ?>
                      <li><a class="dropdown-item" href="<?= controller_url("tickets/page") ?>"><i class="fas fa-ticket-alt text-info"></i> <?= translation("gvv_menu_reports_tickets_usage") ?></a></li>
                      <li><a class="dropdown-item" href="<?= controller_url("tickets/solde") ?>"><i class="fas fa-coins text-warning"></i> <?= translation("gvv_menu_reports_remaining_tickets") ?></a></li>
                    <?php endif; ?>

                  </ul>
                </li>



              <?php endif; ?>

              <?php if (has_role('admin') || has_role('backup_db')) : ?>

                <li><a class="dropdown-item" href="#"><i class="fas fa-server text-danger"></i> <?= translation("gvv_menu_admin_system") ?> &raquo;</a>
                  <ul class="submenu dropdown-menu">
                    <li><a class="dropdown-item" href="<?= controller_url("admin/backup_form") ?>"><i class="fas fa-save text-primary"></i> Sauvegarde des données</a></li>
                    <?php if (has_role('admin')) : ?>
                    <li><a class="dropdown-item" href="<?= controller_url("admin/restore") ?>"><i class="fas fa-undo text-warning"></i> <?= translation("gvv_admin_menu_restore") ?></a></li>
                    <li><a class="dropdown-item" href="<?= controller_url("migration") ?>"><i class="fas fa-exchange-alt text-info"></i> <?= translation("gvv_admin_menu_migrate") ?></a></li>
                    <li><a class="dropdown-item" href="<?= controller_url("backend/users") ?>"><i class="fas fa-users text-primary"></i> <?= translation("gvv_admin_menu_users") ?></a></li>
                    <li><a class="dropdown-item" href="<?= controller_url('sections') ?>"><i class="fas fa-layer-group text-success"></i> <?= translation("gvv_sections_title") ?></a></li>
                    <?php endif; ?>
                  </ul>
                </li>

              <?php endif; ?>

              <?= pages_menu_entrees('gestion') ?>
          </ul>
          </li>
        <?php endif; ?>

        <?php if ($this->config->item('gestion_vd') && !has_role('ca') && has_vd_role()) : ?>
        <li class="nav-item dropdown">
          <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown"><i class="fas fa-plane-departure text-info"></i> <?= translation("gvv_menu_vols_decouverte") ?></a>
          <ul class="dropdown-menu">
            <li><a class="dropdown-item" href="<?= controller_url("vols_decouverte") ?>"><i class="fas fa-ticket-alt text-success"></i> <?= translation("gvv_menu_liste_des_bons") ?></a></li>
            <?php if (has_role('gestion_vd')) : ?>
            <li><a class="dropdown-item" href="<?= controller_url("vols_decouverte/create") ?>"><i class="fas fa-plus-circle text-warning"></i> <?= translation("gvv_menu_vendre_un_bon") ?></a></li>
            <?php endif; ?>
            <?php if ($current_section_id > 0) : ?>
            <li><a class="dropdown-item" href="<?= $public_vd_url ?>" target="_blank" rel="noopener noreferrer"><i class="fas fa-globe text-info"></i> <?= translation("gvv_menu_public_page") ?></a></li>
            <?php endif; ?>
            <li><a class="dropdown-item" href="<?= controller_url("vols_decouverte/select_by_id") ?>"><i class="fas fa-search text-primary"></i> <?= translation("gvv_menu_vols_decouverte_select") ?></a></li>
            <?= pages_menu_entrees('vols_decouverte') ?>
          </ul>
        </li>
        <?php endif; ?>

        <li class="nav-item dropdown">
          <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown"><?= translation("gvv_menu_membres") ?></a>
          <ul class="dropdown-menu">
            <li><a class="dropdown-item" href="<?= controller_url("membre/page") ?>"><i class="fas fa-users text-primary"></i> <?= translation("gvv_menu_membres") ?></a></li>
            <?php if (has_role('ca')) : ?>
              <li><a class="dropdown-item" href="<?= controller_url("licences/per_year") ?>"><i class="fas fa-id-card text-success"></i> <?= translation("gvv_menu_membres_licences") ?></a></li>
            <?php endif; ?>
            <?php if (has_role('club-admin')) : ?>
              <li><hr class="dropdown-divider"></li>
              <li><a class="dropdown-item" href="<?= controller_url("cartes_membre/generation") ?>"><i class="fas fa-id-badge text-primary"></i> <?= translation("gvv_menu_cartes_membre") ?></a></li>
              <li><a class="dropdown-item" href="<?= controller_url("cartes_membre/config") ?>"><i class="fas fa-cog text-secondary"></i> <?= translation("gvv_cartes_membre_config_title") ?></a></li>
            <?php endif; ?>
            <li><a class="dropdown-item" href="<?= controller_url("cartes_membre/carte") ?>"><i class="fas fa-id-card text-success"></i> <?= translation("gvv_cartes_membre_carte_title") ?></a></li>
            <li><a class="dropdown-item" href="<?= controller_url("membre/edit") ?>"><i class="fas fa-user-edit text-primary"></i> <?= translation("gvv_menu_membres_fiches") ?></a></li>
            <?php if (has_role('instructeur')) : ?>
              <li><a class="dropdown-item" href="<?= controller_url("membre/ma_signature") ?>"><i class="fas fa-signature text-primary"></i> <?= translation("membre_signature_title") ?></a></li>
            <?php endif; ?>
            <li><a class="dropdown-item" href="<?= controller_url("auth/change_password") ?>"><i class="fas fa-key text-warning"></i> <?= translation("gvv_menu_membres_password") ?></a></li>
            <li><a class="dropdown-item" href="<?= controller_url("compta/mon_compte") ?>"><i class="fas fa-file-invoice-dollar text-success"></i> <?= translation("gvv_menu_reports_my_bill") ?></a></li>
            <?php if ($this->config->item('gestion_documentaire')) : ?>
            <li><a class="dropdown-item" href="<?= controller_url("archived_documents/my_documents") ?>"><i class="fas fa-archive text-info"></i> <?= translation("archived_documents_my_documents") ?></a></li>
            <?php $this->lang->load('alarmes'); ?>
            <li><a class="dropdown-item" href="<?= controller_url("mes_alarmes") ?>"><i class="fas fa-bell text-warning"></i> <?= translation("alarm_menu_my_alarms") ?></a></li>
            <?php endif; ?>
            <?php if ($this->config->item('veille')) : ?>
            <?php $this->lang->load('newsletter'); ?>
            <li><a class="dropdown-item" href="<?= controller_url("newsletter") ?>"><i class="fas fa-newspaper text-primary"></i> <?= $this->lang->line('newsletter_archive_title') ?></a></li>
            <?php endif; ?>
            <li>
              <a class="dropdown-item" href="<?= controller_url("acceptance") ?>">
                <i class="fas fa-clipboard-check text-info"></i> <?= translation("acceptance_menu_my_acceptances") ?>
                <?php if ($acceptance_pending_count > 0) : ?>
                  <span class="badge bg-danger"><?= $acceptance_pending_count ?></span>
                <?php endif; ?>
              </a>
            </li>
            <?= pages_menu_entrees('membres') ?>

          </ul>
        </li>

        <?php if ($section && !empty($section['gestion_planeurs'])) : ?>
          <li class="nav-item dropdown">
            <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown"><?= translation("gvv_menu_glider") ?></a>
            <ul class="dropdown-menu">
              <li><a class="dropdown-item" href="<?= controller_url("calendar") ?>"><i class="fas fa-calendar-alt text-info"></i> <?= translation("gvv_menu_membres_calendar") ?></a></li>
              <li><a class="dropdown-item" href="<?= controller_url("vols_planeur/page") ?>"><i class="fas fa-list text-primary"></i> <?= translation("gvv_menu_glider_list") ?></a></li>
              <?php if (has_role('planchiste')) : ?>
                <li><a class="dropdown-item" href="<?= controller_url("vols_planeur/create") ?>"><i class="fas fa-plus text-success"></i> <?= translation("gvv_menu_glider_input") ?></a></li>
                <li><a class="dropdown-item" href="<?= controller_url("vols_planeur/plancheauto_select") ?>"><i class="fas fa-magic text-info"></i> <?= translation("gvv_menu_glider_input_automatic") ?></a></li>
              <?php endif; ?>
              <li><a class="dropdown-item" href="<?= controller_url("planeur/page") ?>"><i class="fas fa-plane text-success"></i> <?= translation("gvv_menu_glider_machines") ?></a></li>

              <li><a class="dropdown-item" href="#"><i class="fas fa-chart-bar text-info"></i> <?= translation("gvv_menu_statistic") ?> &raquo;</a>
                <ul class="submenu dropdown-menu">
                  <li><a class="dropdown-item" href="<?= controller_url("vols_planeur/statistic") ?>"><i class="fas fa-calendar-day text-primary"></i> <?= translation("gvv_menu_statistic_monthly") ?></a></li>
                  <li><a class="dropdown-item" href="<?= controller_url("vols_planeur/cumuls") ?>"><i class="fas fa-calendar-alt text-success"></i> <?= translation("gvv_menu_statistic_yearly") ?></a></li>
                  <li><a class="dropdown-item" href="<?= controller_url("vols_planeur/histo") ?>"><i class="fas fa-history text-info"></i> <?= translation("gvv_menu_statistic_history") ?></a></li>
                  <li><a class="dropdown-item" href="<?= controller_url("vols_planeur/age") ?>"><i class="fas fa-birthday-cake text-warning"></i> <?= translation("gvv_menu_statistic_age") ?></a></li>
                </ul>
              </li>
              <?= pages_menu_entrees('planeurs') ?>
            </ul>
          </li>
        <?php endif; ?>


        <?php if ($section && !empty($section['gestion_avions'])) : ?>
        <?php $menu_avions_label = !empty($section['libelle_menu_avions'])
            ? htmlspecialchars($section['libelle_menu_avions'])
            : translation("gvv_menu_airplane"); ?>
        <li class="nav-item dropdown">
          <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown"><?= texte_html($menu_avions_label) ?></a>
          <ul class="dropdown-menu">
            <?php if ($this->config->item('gestion_reservations')) : ?>
            <li><a class="dropdown-item" href="<?= controller_url("reservations/timeline") ?>"><i class="fas fa-clock text-info"></i> <?= translation("gvv_menu_airplane_reservations") ?></a></li>
            <?php endif; ?>
            <li><a class="dropdown-item" href="<?= controller_url("vols_avion/page") ?>"><i class="fas fa-list text-primary"></i> <?= translation("gvv_menu_airplane_list") ?></a></li>
            <?php $menu_is_planchiste = isset($is_planchiste) ? $is_planchiste : has_role('planchiste'); ?>
            <?php $menu_is_pilote_rem = isset($is_pilote_rem) ? $is_pilote_rem : has_role('pilote_rem'); ?>
            <?php $menu_can_input = $menu_is_planchiste
                || (isset($is_auto_planchiste) ? $is_auto_planchiste : has_role('auto_planchiste'))
                || ($menu_is_pilote_rem && !empty($section['gestion_planeurs'])); ?>
            <?php if ($menu_can_input) : ?>
              <li><a class="dropdown-item" href="<?= controller_url("vols_avion/create") ?>"><i class="fas fa-plus text-success"></i> <?= translation("gvv_menu_airplane_input") ?></a></li>
            <?php endif; ?>
            <?php if ($menu_is_planchiste) : ?>
              <li><a class="dropdown-item" href="<?= controller_url("avion/page") ?>"><i class="fas fa-plane-departure text-success"></i> <?= translation("gvv_menu_airplane_machines") ?></a></li>
            <?php endif; ?>

            <li><a class="dropdown-item" href="#"><i class="fas fa-chart-bar text-info"></i> <?= translation("gvv_menu_statistic") ?> &raquo;</a>
              <ul class="submenu dropdown-menu">

                <li><a class="dropdown-item" href="<?= controller_url("vols_avion/statistic") ?>"><i class="fas fa-calendar-day text-primary"></i> <?= translation("gvv_menu_statistic_monthly") ?></a></li>
                <li><a class="dropdown-item" href="<?= controller_url("vols_avion/cumuls") ?>"><i class="fas fa-calendar-alt text-success"></i> <?= translation("gvv_menu_statistic_yearly") ?></a></li>

              </ul>
            </li>
            <?php if ((has_role('admin')) &&  $this->config->item('gestion_pompes')) : ?>
              <li><a class="dropdown-item" href="<?= controller_url("pompes") ?>"><i class="fas fa-gas-pump text-warning"></i> <?= translation("Pompes") ?></a></li>
            <?php endif; ?>
            <?php if (has_role('club-admin') || has_role('ca')) : ?>
              <li><a class="dropdown-item" href="<?= controller_url('carnets_route/page') ?>"><i class="fas fa-book text-warning"></i> <?= translation('gvv_menu_carnets_route') ?></a></li>
            <?php endif; ?>
            <?= pages_menu_entrees('avions') ?>
          </ul>
        </li>
        <?php endif; ?>

        <?php if (has_role('ca') || has_role('bureau') || has_role('club-admin') || ($this->config->item('tresorers_can_access_others_sections') ? has_global_role('tresorier') : has_role('tresorier'))) : ?>
          <li class="nav-item dropdown">
            <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown"><?= translation("gvv_menu_accounting") ?></a>
            <ul class="dropdown-menu">

              <?php if (has_role('bureau') || has_role('club-admin') || ($this->config->item('tresorers_can_access_others_sections') ? has_global_role('tresorier') : has_role('tresorier'))) : ?>
                <li><a class="dropdown-item" href="<?= controller_url("compta/page") ?>"><i class="fas fa-book text-primary"></i> <?= translation("gvv_menu_accounting_journal") ?></a></li>
                <li><a class="dropdown-item" href="<?= controller_url("comptes/balance") ?>"><i class="fas fa-balance-scale text-info"></i> <?= translation("gvv_menu_accounting_balance") ?></a></li>
                <li><a class="dropdown-item" href="<?= controller_url("comptes/balance/512?start_expanded=true") ?>"><i class="fas fa-university text-primary"></i> <?= translation("gvv_menu_accounting_banking_accounts") ?></a></li>
                <li><a class="dropdown-item" href="<?= controller_url("comptes/balance/411?start_expanded=true") ?>"><i class="fas fa-user-check text-success"></i> <?= translation("gvv_menu_accounting_pilot_balance") ?></a></li>
                <li><a class="dropdown-item" href="<?= controller_url("comptes/resultat_avec_depreciation") ?>"><i class="fas fa-chart-bar text-warning"></i> <?= translation("gvv_menu_accounting_results_avec_depreciation") ?></a></li>
                <li><a class="dropdown-item" href="<?= controller_url("comptes/resultat_par_sections") ?>"><i class="fas fa-table text-info"></i> <?= translation("gvv_menu_accounting_results_by_sections") ?></a></li>
                <li><a class="dropdown-item" href="<?= controller_url("comptes/bilan") ?>"><i class="fas fa-calculator text-primary"></i> <?= translation("gvv_menu_accounting_bilan") ?></a></li>
              <?php endif; ?>

              <li><a class="dropdown-item" href="<?= controller_url("comptes/dashboard") ?>"><i class="fas fa-tachometer-alt text-primary"></i> <?= translation("gvv_menu_accounting_dashboard") ?></a></li>
              <li><a class="dropdown-item" href="<?= controller_url("comptes/tresorerie") ?>"><i class="fas fa-money-bill-wave text-success"></i> <?= translation("gvv_menu_accounting_cash") ?></a></li>

              <?php if (has_role('bureau') || has_role('club-admin') || has_role('tresorier')) : ?>
                <li>
                  <hr class="dropdown-divider">
                </li>
                <li><a class="dropdown-item" href="<?= controller_url("relances/index") ?>"><i class="fas fa-exclamation-circle text-danger"></i> <?= translation("gvv_menu_relances") ?></a></li>
                <li><a class="dropdown-item" href="<?= controller_url("achats/list_per_year") ?>"><i class="fas fa-shopping-bag text-success"></i> <?= translation("gvv_menu_accounting_sales") ?></a></li>
                <li><a class="dropdown-item" href="<?= controller_url('attachments') ?>"><i class="fas fa-paperclip text-info"></i> <?= translation("gvv_attachments_title") ?></a></li>
              <?php endif; ?>

              <?php if (has_role('tresorier')) : ?>
                <?php $this->lang->load('grilles'); ?>
                <li><a class="dropdown-item" href="<?= controller_url("grilles_tarifaires/page") ?>"><i class="fas fa-table text-primary"></i> <?= $this->lang->line('grilles_titre') ?></a></li>
                <?php $this->lang->load('types_vol'); ?>
                <li><a class="dropdown-item" href="<?= controller_url("types_vol/page") ?>"><i class="fas fa-tags text-primary"></i> <?= $this->lang->line('types_vol_titre') ?></a></li>
                <?php $this->lang->load('categories_facturation'); ?>
                <li><a class="dropdown-item" href="<?= controller_url("categories_facturation/page") ?>"><i class="fas fa-user-tag text-primary"></i> <?= $this->lang->line('cat_fact_titre') ?></a></li>
                <?php if ($this->config->item('gestion_rapprochements')) : ?>
                  <li><a class="dropdown-item" href="<?= controller_url('rapprochements/select_releve') ?>"><i class="fas fa-list-check text-warning"></i> <?= translation("gvv_menu_rapprochements") ?></a></li>
                <?php endif; ?>
              <?php endif; ?>
              <?= pages_menu_entrees('compta') ?>

            </ul>
          </li>
        <?php endif; ?>

        <?php if (has_role('tresorier') && ($section || ($total_real_sections < 2))) : ?>
          <li class="nav-item dropdown">
            <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown"><?= translation("gvv_menu_entries") ?></a>
            <?php
              // Les libellés du menu Ecritures embarquent parfois un détail de comptes
              // entre parenthèses (ex: "Dépenses (6xx - 5xx)"). Sur écran large (menu sur
              // 2 colonnes), on l'affiche en info-bulle pour garder l'entrée sur une ligne.
              // Sur smartphone (pas de survol, menu sur 1 colonne, place disponible), on
              // le réaffiche en clair, en petit texte discret.
              $entry_label = function ($text) {
                  if (preg_match('/^(.*?)\s*\(([^()]+)\)\s*$/u', $text, $m)) {
                      $label = htmlspecialchars($m[1], ENT_QUOTES, 'UTF-8');
                      $code = htmlspecialchars($m[2], ENT_QUOTES, 'UTF-8');
                      return '<span class="menu-tooltip" data-bs-placement="top" title="' . $code . '">' . $label . '</span>'
                          . '<small class="text-muted d-md-none ms-1">(' . $code . ')</small>';
                  }
                  return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
              };
            ?>
            <ul class="dropdown-menu dropdown-menu-2col">

              <li><a class="dropdown-item" href="<?= controller_url("compta/recettes") ?>"><i class="fas fa-arrow-circle-down text-success"></i> <?= $entry_label(translation("gvv_menu_entries_income")) ?></a></li>
              <li><a class="dropdown-item" href="<?= controller_url("compta/reglement_pilote") ?>"><i class="fas fa-hand-holding-usd text-success"></i> <?= $entry_label(translation("gvv_menu_entries_pilot_payment")) ?></a></li>
              <li><a class="dropdown-item" href="<?= controller_url("compta/factu_pilote") ?>"><i class="fas fa-file-invoice text-info"></i> <?= $entry_label(translation("gvv_menu_entries_pilot_billing")) ?></a></li>
              <li><a class="dropdown-item" href="<?= controller_url("compta/saisie_cotisation") ?>"><i class="fas fa-coins text-warning"></i> <?= $entry_label(translation("gvv_menu_entries_membership_fee")) ?></a></li>
              <li><a class="dropdown-item" href="<?= controller_url("compta/avoir_fournisseur") ?>"><i class="fas fa-receipt text-success"></i> <?= $entry_label(translation("gvv_menu_entries_supplier_credit")) ?></a></li>
              <li><a class="dropdown-item" href="<?= controller_url("paiements_en_ligne/paiement_generique") ?>"><i class="fas fa-credit-card text-primary"></i> <?= $entry_label(translation("gvv_paiement_generique_menu")) ?></a></li>

              <li class="dropdown-menu-2col-full">
                <hr class="dropdown-divider">
              </li>

              <li><a class="dropdown-item" href="<?= controller_url("compta/depenses") ?>"><i class="fas fa-arrow-circle-up text-danger"></i> <?= $entry_label(translation("gvv_menu_entries_expense")) ?></a></li>
              <li><a class="dropdown-item" href="<?= controller_url("compta/credit_pilote") ?>"><i class="fas fa-money-check-alt text-danger"></i> <?= $entry_label(translation("gvv_menu_entries_expense_paid")) ?></a></li>
              <li><a class="dropdown-item" href="<?= controller_url("compta/debit_pilote") ?>"><i class="fas fa-undo-alt text-warning"></i> <?= $entry_label(translation("gvv_menu_entries_pilot_refund")) ?></a></li>
              <li><a class="dropdown-item" href="<?= controller_url("compta/utilisation_avoir_fournisseur") ?>"><i class="fas fa-credit-card text-primary"></i> <?= $entry_label(translation("gvv_menu_entries_pay_with_supplier_credit")) ?></a></li>

              <li class="dropdown-menu-2col-full">
                <hr class="dropdown-divider">
              </li>

              <li><a class="dropdown-item" href="<?= controller_url("compta/virement") ?>"><i class="fas fa-exchange-alt text-info"></i> <?= $entry_label(translation("gvv_menu_entries_wire_transfer")) ?></a></li>

              <li><a class="dropdown-item" href="<?= controller_url("compta/depot_especes") ?>"><i class="fas fa-piggy-bank text-success"></i> <?= $entry_label(translation("gvv_menu_entries_wire_deposit")) ?></a></li>

              <li><a class="dropdown-item" href="<?= controller_url("compta/retrait_liquide") ?>"><i class="fas fa-money-bill-alt text-danger"></i> <?= $entry_label(translation("gvv_menu_entries_wire_withdrawal")) ?></a></li>

              <li class="dropdown-menu-2col-full">
                <hr class="dropdown-divider">
              </li>

              <li><a class="dropdown-item" href="<?= controller_url("compta/remb_capital") ?>"><i class="fas fa-coins text-warning"></i> <?= $entry_label(translation("gvv_menu_entries_wire_remb_capital")) ?></a></li>
              <li><a class="dropdown-item" href="<?= controller_url("compta/mise_a_disposition_emprunt") ?>"><i class="fas fa-university text-success"></i> <?= $entry_label(translation("gvv_menu_entries_wire_loan_disbursement")) ?></a></li>
              <li><a class="dropdown-item" href="<?= controller_url("compta/amortissement") ?>"><i class="fas fa-tools text-secondary"></i> <?= $entry_label(translation("gvv_menu_entries_depreciation")) ?></a></li>

              <?php if ($total_real_sections > 1) : ?>
                <li class="dropdown-menu-2col-full">
                  <hr class="dropdown-divider">
                </li>

                <li><a class="dropdown-item" href="<?= controller_url("compta/encaissement_pour_une_section") ?>"><i class="fas fa-building text-info"></i> <?= $entry_label(translation("gvv_menu_entries_section_collection")) ?></a></li>
                <li><a class="dropdown-item" href="<?= controller_url("compta/reversement_section") ?>"><i class="fas fa-exchange-alt text-secondary"></i> <?= $entry_label(translation("gvv_menu_entries_section_reversal")) ?></a></li>
              <?php endif; ?>

              <li class="dropdown-menu-2col-full">
                <hr class="dropdown-divider">
              </li>

              <li><a class="dropdown-item" href="<?= controller_url("ecritures") ?>"><i class="fas fa-ellipsis-h text-secondary"></i> <?= $entry_label(translation("gvv_menu_entries_autres")) ?></a></li>
              <?= pages_menu_entrees('ecritures', 'dropdown-menu-2col-full') ?>
            </ul>
          </li>
        <?php endif; ?>

        <?php
        // Chargement des sous menu spécifiques par club
        $club = $this->config->item('club');
        $view_name = 'bs_menu_' . $club;
        $menu_file = $view_name . '.php';
        $menu_path = join(DIRECTORY_SEPARATOR, array(
          getcwd(),
          'application',
          'views',
          $menu_file
        ));
        if (file_exists($menu_path)) {
          $this->load->view($view_name);
        } else {
          $msg = "menu not found $menu_path";
          gvv_error($msg);
        }
        ?>

        <?php if (has_global_role('club-admin')) : ?>
          <li class="nav-item dropdown">
            <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown">Dev</a>
            <ul class="dropdown-menu">
              <?php $this->lang->load('parametres'); ?>
              <li><a class="dropdown-item" href="<?= controller_url('parametres/index/systeme') ?>"><i class="fas fa-sliders-h text-primary"></i> <?= $this->lang->line('parametres_title') ?> — <?= $this->lang->line('parametres_tab_systeme') ?></a></li>
              <li><hr class="dropdown-divider"></li>
<li><a class="dropdown-item" href="<?= controller_url('admin/info') ?>"><i class="fas fa-info-circle text-info"></i> phpinfo</a></li>
              <li><a class="dropdown-item" href="<?= base_url() . '/user_guide' ?>"><i class="fas fa-book-open text-primary"></i> <?= translation("CodeIgniter") ?></a></li>
              <li><a class="dropdown-item" href="<?= controller_url('admin/metadata') ?>"><i class="fas fa-database text-warning"></i> <?= translation("Dump Metadata") ?></a></li>
              <li><a class="dropdown-item" href="https://legacy.datatables.net/api.html"><i class="fas fa-file-alt text-info"></i> Datatable 1.9.4</a></li>
              <li><a class="dropdown-item" href="<?= controller_url('oneshot') ?>"><i class="fas fa-bolt text-danger"></i> Opérations One-Shot</a></li>
              <?php if (outils_installation_accessibles()): ?>
              <li><a class="dropdown-item" href="http://gvv.net/build/test-dashboard.html"><i class="fas fa-vial text-success"></i> Test Dashboard</a></li>
              <?php endif; ?>
              <li><hr class="dropdown-divider"></li>
              <li><a class="dropdown-item" href="<?= controller_url('membres_fusion') ?>"><i class="fas fa-code-branch text-danger"></i> Fusion de membres</a></li>
              <li><a class="dropdown-item" href="<?= controller_url('membre/renommer') ?>"><i class="fas fa-edit text-warning"></i> Renommer un utilisateur</a></li>
              <?php if ($this->config->item('veille')): ?>
              <li><hr class="dropdown-divider"></li>
              <?php $this->lang->load('newsletter'); ?>
              <li><a class="dropdown-item" href="<?= controller_url('newsletter_admin/test_email') ?>"><i class="fas fa-paper-plane text-primary"></i> Newsletter — Test envoi email</a></li>
              <li><a class="dropdown-item" href="<?= controller_url('newsletter_admin/test_imap') ?>"><i class="fas fa-inbox text-success"></i> Newsletter — Test IMAP</a></li>
              <li><a class="dropdown-item" href="<?= controller_url('newsletter_admin/test_ai') ?>"><i class="fas fa-robot text-secondary"></i> Newsletter — Test IA (Anthropic)</a></li>
              <?php endif; ?>
              <?= pages_menu_entrees('dev') ?>
            </ul>
          </li>
        <?php endif; ?>


        </ul> <!-- Fin des sous menus gauche -->

        <!-- Nom, role et sous-menu utilisateur -->
        <?php
        $title = $this->config->item('nom_club');

        // echo form_open(controller_url("auth/logout")) . "\n";
        $gvv_user = $CI->dx_auth->get_username();

        // Récupérer le nom complet du membre pour affichage
        $CI->load->model('membres_model');
        $membre_data = $CI->membres_model->get_by_id('mlogin', $gvv_user);
        if (!empty($membre_data) && !empty($membre_data['mprenom']) && !empty($membre_data['mnom'])) {
            $gvv_display_name = $membre_data['mprenom'] . ' ' . $membre_data['mnom'];
        } else {
            $gvv_display_name = $gvv_user;
        }

        ?>

        </div>

        <!-- Partie droite : recherche, puis nom et section. Toujours visible :
             toute la largeur, alignée à gauche, sur écran étroit (menu
             replié) ; à droite, recherche au-dessus du nom, aux largeurs
             intermédiaires ; recherche et nom côte à côte sur grand écran. -->
        <div id="menu-droite" class="d-flex flex-column flex-xl-row align-items-stretch align-items-sm-end align-items-xl-center gap-2">
        <!-- Recherche dans le menu et les tableaux de bord -->
        <?php
        $menu_search_cle = md5($CI->dx_auth->get_username() . '|'
            . $this->session->userdata('section') . '|'
            . $this->config->item('language'));
        ?>
        <div id="menu-search" class="position-relative"
             data-url="<?= controller_url('welcome/recherche_menu') ?>"
             data-cle="<?= $menu_search_cle ?>"
             data-no-result="<?= htmlspecialchars(translation('gvv_menu_search_no_result'), ENT_QUOTES, 'UTF-8') ?>"
             data-loading="<?= htmlspecialchars(translation('gvv_menu_search_loading'), ENT_QUOTES, 'UTF-8') ?>"
             data-error="<?= htmlspecialchars(translation('gvv_menu_search_error'), ENT_QUOTES, 'UTF-8') ?>"
             data-more="<?= htmlspecialchars(translation('gvv_menu_search_more'), ENT_QUOTES, 'UTF-8') ?>">
          <div class="input-group input-group-sm">
            <span class="input-group-text"><i class="fas fa-search"></i></span>
            <input type="search" class="form-control" autocomplete="off"
                   aria-label="<?= htmlspecialchars(translation('gvv_menu_search_placeholder'), ENT_QUOTES, 'UTF-8') ?>"
                   placeholder="<?= htmlspecialchars(translation('gvv_menu_search_placeholder'), ENT_QUOTES, 'UTF-8') ?>">
          </div>
          <ul class="menu-search-results dropdown-menu dropdown-menu-end"></ul>
        </div>
        <script src="<?= base_url() ?>assets/javascript/menu_search.js?v=<?= filemtime(FCPATH . 'assets/javascript/menu_search.js') ?>"></script>

        <form class="d-flex justify-content-between bg-dark border-0">
          <div class="text-white bg-dark me-1 text-start text-sm-center">
            <?= texte_html($gvv_display_name) ?>
            <?php if ($CI->dx_auth->is_admin()): ?>
            <div class="text-black bg-danger me-1 text-center px-2 rounded fw-bold">admin</div>
            <?php endif; ?>

            <?php if ($total_real_sections > 1) : ?>
              <div class="mt-1">
                <?= $this->lang->line("gvv_sections_element") . ": " . dropdown_field('section', $this->session->userdata('section'), $section_selector, 'class="" onchange="' . ($selector_functional ? 'updateSection(this.value)' : 'warnSectionNotFunctional(this)') . '"') ?>
              </div>
              <?php if (!$selector_functional) : ?>
              <div id="section-selector-warning" class="alert alert-warning py-1 px-2 mt-2 mb-2 small" role="alert" style="display:none;">
                <?= $this->lang->line("gvv_section_selector_not_functional") ?>
              </div>
              <?php endif; ?>
            <?php endif; ?>

          </div>
          <script>
            function updateSection(value) {
              const currentPage = window.location.href;
              $.post('<?= site_url('user_roles_per_section/set_section') ?>', {
                section: value,
                current_url: currentPage
              }, function(response) {
                window.location.href = JSON.parse(response).redirect;
              });
            }
            function warnSectionNotFunctional(select) {
              select.value = '<?= $this->session->userdata('section') ?>';
              document.getElementById('section-selector-warning').style.display = 'block';
            }
            document.querySelectorAll('.menu-tooltip').forEach(function (el) {
              bootstrap.Tooltip.getOrCreateInstance(el, { trigger: 'hover focus' });
            });
          </script>

          <a class="btn btn-outline-light btn-sm ms-2" href="<?= controller_url("auth/logout") ?>">
            <i class="fas fa-sign-out-alt"></i> <?= translation("gvv_button_exit") ?>
          </a>

        </form>
        </div> <!-- Fin de la partie droite -->
      <?php endif; ?>

    </div>

  </nav>