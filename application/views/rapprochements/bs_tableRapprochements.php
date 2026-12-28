<!-- VIEW: application/views/rapprochements/bs_tableRapprochements.php -->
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
 * Vue table pour les rapprochements bancaires
 * 
 * @package vues
 * @file bs_tableRapprochements.php
 */

$this->load->view('bs_header');
$this->load->view('bs_menu');
$this->load->view('bs_banner');

$this->lang->load('openflyers');

echo '<div id="body" class="body container-fluid">';

echo heading("gvv_rapprochements_title", 3);

if ($status) {
    echo '<div class="border border-primary border-3 rounded p-2">';
    echo $status;
    echo '</div>';
}

if ($errors) {
    echo '<div class="border border-danger border-3 rounded p-2 mb-2">';
    foreach ($errors as $error) {
        echo '<div class="text-danger">' . $error . '</div>';
    }
    echo '</div>';
}

// Affiche l'en-tête
echo '<div class="border border-secondary border-3 rounded p-2 mb-3">';
echo table_from_array($header, ['class' => ' table border']);
echo '</div>';

echo '<h4>' . $this->lang->line("gvv_rapprochements_title_operations") . '</h4>';

?>


<!-- Filtre -->
<div class="accordion accordion-flush collapsed mb-3" id="accordionPanelsStayOpenExample">
    <div class="accordion-item">
        <h2 class="accordion-header" id="panelsStayOpen-headingOne">
            <button class="accordion-button" type="button" data-bs-toggle="collapse" data-bs-target="#panelsStayOpen-collapseOne" aria-expanded="true" aria-controls="panelsStayOpen-collapseOne">
                <?= $this->lang->line("gvv_str_filter") ?>
            </button>
        </h2>
        <div id="panelsStayOpen-collapseOne" class="accordion-collapse collapse  <?= $filter_active ? 'show' : '' ?>" aria-labelledby="panelsStayOpen-headingOne">
            <div class="accordion-body">
                <div>
                    <form action="<?= "filter/" ?>" method="post" accept-charset="utf-8" name="saisie">
                        <div>
                            <div class="row mb-3">
                                <div class="col">
                                    <label for="startDate" class="form-label">Date début affichage</label>
                                    <input type="date" class="form-control" id="startDate" name="startDate" value="<?= isset($startDate) ? $startDate : '' ?>">
                                </div>
                                <div class="col">
                                    <label for="endDate" class="form-label">Date fin affichage</label>
                                    <input type="date" class="form-control" id="endDate" name="endDate" value="<?= isset($endDate) ? $endDate : '' ?>">
                                </div>
                            </div>
                        </div>
                        <div class="row mb-3">
                            <div class="col-6">
                                <label class="form-label">Afficher</label>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="filter_type" id="filter_all" value="display_all" <?= (!isset($filter_type) || $filter_type == 'display_all') ? 'checked' : '' ?>>
                                    <label class="form-check-label" for="filter_all">Tout</label>
                                </div>

                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="filter_type" id="filter_matched" value="filter_matched" <?= (isset($filter_type) && $filter_type == 'filter_matched') ? 'checked' : '' ?>>
                                    <label class="form-check-label" for="filter_matched">Les écritures rapprochées</label>
                                </div>

                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="filter_type" id="filter_unmatched" value="filter_unmatched" <?= (isset($filter_type) && $filter_type == 'filter_unmatched') ? 'checked' : '' ?>>
                                    <label class="form-check-label" for="filter_unmatched">Les écritures non rapprochées</label>
                                </div>

                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="filter_type" id="filter_unmatched_1" value="filter_unmatched_1" <?= (isset($filter_type) && $filter_type == 'filter_unmatched_1') ? 'checked' : '' ?>>
                                    <label class="form-check-label" for="filter_unmatched_1">Non rapprochées, suggestion unique</label>
                                </div>

                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="filter_type" id="filter_unmatched_choices" value="filter_unmatched_choices" <?= (isset($filter_type) && $filter_type == 'filter_unmatched_choices') ? 'checked' : '' ?>>
                                    <label class="form-check-label" for="filter_unmatched_choices">Non rapprochées, plusieurs choix de rapprochement</label>
                                </div>

                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="filter_type" id="filter_unmatched_multi" value="filter_unmatched_multi" <?= (isset($filter_type) && $filter_type == 'filter_unmatched_multi') ? 'checked' : '' ?>>
                                    <label class="form-check-label" for="filter_unmatched_multi">Non rapprochées, suggestion de combinaisons</label>
                                </div>

                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="filter_type" id="filter_unmatched_0" value="filter_unmatched_0" <?= (isset($filter_type) && $filter_type == 'filter_unmatched_0') ? 'checked' : '' ?>>
                                    <label class="form-check-label" for="filter_unmatched_0">Non rapprochées sans suggestions</label>
                                </div>
                            </div>
                            <div class="col-6">
                                <label for="type_selector" class="form-label">Type d'opération</label>
                                <?= $type_dropdown ?>
                            </div>
                        </div>
                        <div>

                            <div class="mb-2 mt-2">
                                <?= filter_buttons($filter_active) ?>

                            </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Onglets -->
<ul class="nav nav-tabs mt-3" id="myTab" role="tablist">
    <?php if ($releve_tab_visible): ?>
    <li class="nav-item" role="presentation">
        <button class="nav-link active" id="openflyers-tab" data-bs-toggle="tab" data-bs-target="#openflyers"
            type="button" role="tab" aria-controls="openflyers" aria-selected="true">
            Relevé de banque
        </button>
    </li>
    <?php endif; ?>
    <li class="nav-item" role="presentation">
        <button class="nav-link <?= $releve_tab_visible ? '' : 'active' ?>" id="gvv-tab" data-bs-toggle="tab" data-bs-target="#gvv" type="button" role="tab"
            aria-controls="gvv" aria-selected="<?= $releve_tab_visible ? 'false' : 'true' ?>">
            Ecritures GVV
        </button>
    </li>
    <!--
    <li class="nav-item" role="presentation">
        <button class="nav-link" id="saisie-tab" data-bs-toggle="tab" data-bs-target="#saisie" type="button" role="tab"
            aria-controls="saisie" aria-selected="false">
            Saisie assistée des écritures GVV
        </button>
    </li>
    -->
</ul>

<script>
    window.APP_BASE_URL = '<?php echo base_url(); ?>';
</script>

<style>
.cursor-pointer {
    cursor: pointer;
}

.supprimer-rapprochement-badge:hover {
    opacity: 0.8;
    transform: scale(1.05);
    transition: all 0.2s ease;
}

/* Highlight search terms */
.highlight {
    background-color: #ffff00;
    font-weight: bold;
    padding: 0 2px;
}
</style>

<script>
    window.CONFIRM_DELETE_RAPPROCHEMENT_ECRITURE = '<?= addslashes($this->lang->line('rapprochements_confirm_delete_ecriture')); ?>';
    window.CONFIRM_DELETE_RAPPROCHEMENT_ITEM = '<?= addslashes($this->lang->line('rapprochements_confirm_delete_item')); ?>';
</script>
<script src="<?= base_url('assets/javascript/selectall.js') ?>?v=<?= filemtime(FCPATH . 'assets/javascript/selectall.js') ?>"></script>
<script src="<?= base_url('assets/javascript/reconciliate.js'); ?>"></script>
<script src="<?= base_url('assets/javascript/bank_search.js'); ?>"></script>
<script src="<?= base_url('assets/javascript/tab_persistence.js'); ?>"></script>

<div class="tab-content" id="myTabContent">
    <?php if ($releve_tab_visible): ?>
    <!-- Onglet Relevé de banque -->
    <div class="tab-pane fade show active" id="openflyers" role="tabpanel" aria-labelledby="openflyers-tab">

        <!-- Delta et smart mode -->
        <div class="border rounded p-2 mb-3 mt-3">

            <div class="row mb-3">
                <div class="col-md-8 d-flex align-items-center">
                    <label for="maxDays" class="form-label me-2 mb-0">Nombre de jours maximum entre le relevé et l'opération</label>
                    <input type="number" class="form-control" id="maxDays" name="maxDays" min="0" style="width: 5em;" onchange="maxDaysChanged(this);" value="<?= $maxDays ?>">
                </div>
                <div class="col-md-4">
                    <div class="form-check">
                        <label class="form-check-label" for="smartMode">Smart mode</label>
                        <input type="checkbox" class="form-check-input" id="smartMode" name="smartMode" onchange="smartModeChanged(this)" <?= $smartMode ? 'checked' : '' ?>>
                    </div>
                </div>
            </div>
        </div>

        <!-- Boutons de sélection -->
        <?php if ($count_selected): ?>

            <div class="actions mb-3 mt-3 d-flex justify-content-between align-items-center">
                <div>
                    <button type="button" class="btn btn-primary" onclick="selectAll()">Sélectionnez tout</button>
                    <button type="button" class="btn btn-primary" onclick="selectUniques()">Sélectionnez uniques</button>
                    <button type="button" class="btn btn-primary" onclick="deselectAll()">Dé-sélectionnez tout</button>
                </div>
                <div class="d-flex align-items-center">
                    <label for="searchReleveBanque" class="form-label me-2 mb-0">Recherche:</label>
                    <input type="text" class="form-control" id="searchReleveBanque" placeholder="Filtrer les opérations..." style="width: 300px;" onkeyup="filterBankOperations()">
                    <button type="button" class="btn btn-sm btn-secondary ms-2" onclick="clearBankSearch()" title="Effacer la recherche">
                        <i class="fas fa-times"></i>
                    </button>
                    <small id="searchStats" class="text-muted ms-2" style="display: none;"></small>
                </div>
            </div>
        <?php endif; ?>
        <?php
        echo form_open_multipart('rapprochements/rapprochez');
        echo $html_tables;

        if (!$count_selected) {
            echo p("La selection est vide.");
        }
        ?>
        <!-- Boutons de sélection -->
        <?php if ($count_selected): ?>
            <div class="actions mb-3">
                <button type="button" class="btn btn-primary" onclick="selectAll()">Sélectionnez tout</button>
                <button type="button" class="btn btn-primary" onclick="selectUniques()">Sélectionnez uniques</button>
                <button type="button" class="btn btn-primary" onclick="deselectAll()">Dé-sélectionnez tout</button>
            </div>
        <?php endif; ?>

        <!-- Boutons d'actions -->
        <?php
        if ($section && $count_selected) {
            echo form_input(array(
                'type' => 'submit',
                'name' => 'button',
                'value' => $this->lang->line("gvv_rapproche"),
                'class' => 'btn btn-primary mb-4 me-2'
            ));
            echo form_input(array(
                'type' => 'submit',
                'name' => 'button',
                'value' => $this->lang->line("gvv_delete_rapproche"),
                'class' => 'btn btn-danger mb-4'
            ));
        }
        echo form_close();

        ?>
    </div>
    <?php endif; ?>

    <!-- Onglet GVV -->
    <div class="tab-pane fade <?= $releve_tab_visible ? '' : 'show active' ?>" id="gvv" role="tabpanel" aria-labelledby="gvv-tab">
        <?php
        echo form_open_multipart('rapprochements/delete_all');
        ?>
        <div class="actions mb-3 mt-3">
            <button type="button" class="btn btn-primary" onclick="selectAll()">Sélectionnez tout</button>
            <button type="button" class="btn btn-primary" onclick="deselectAll()">Dé-sélectionnez tout</button>
        </div>
        <?php

        echo '<div class="mt-3">';
        echo table_from_array($gvv_lines, array(
            'fields' => array('Id', 'Date', 'Montant', 'Description', 'Référence', 'Compte', 'Compte', 'Gel'),
            'align' => array('', 'right', 'right', 'left', 'left', 'left', 'left', 'center'),
            'class' => 'datatable table'
        ));
        echo '</div>';
        ?>

        <?php
        // Export buttons for GVV ecritures
        $bar = array(
            array('label' => "CSV", 'url' => "rapprochements/export_ecritures/csv"),
            array('label' => "Pdf", 'url' => "rapprochements/export_ecritures/pdf"),
        );
        echo filtre_exports($filter_active, button_bar4($bar));
        ?>

        <div class="actions mb-3 mt-3">
            <button type="button" class="btn btn-primary" onclick="selectAll()">Sélectionnez tout</button>
            <button type="button" class="btn btn-primary" onclick="deselectAll()">Dé-sélectionnez tout</button>
        </div>

        <?php
        if ($section) {

            echo form_input(array(
                'type' => 'submit',
                'name' => 'button',
                'value' => "Supprimez les rapprochements sélectionnés",
                'class' => 'btn btn-danger mb-4'
            ));

            echo form_input(array(
                'type' => 'submit',
                'name' => 'button',
                'value' => "Supprimez les écritures sélectionnées",
                'class' => 'btn btn-danger ms-2 mb-4'
            ));
        }
        ?>

        <?php
        echo form_close();
        ?>
    </div>

    <!-- Onglet Saisie assistée -->
    <div class="tab-pane fade" id="saisie" role="tabpanel" aria-labelledby="saisie-tab">
        <p class="mt-2">Saisie assistée des écritures GVV</p>
        <?php
        echo form_open_multipart('rapprochements/auto_create_operations');
        ?>
        <div class="actions mb-3 mt-3">
            <button type="button" class="btn btn-primary" onclick="selectAll()">Sélectionnez tout</button>
            <button type="button" class="btn btn-primary" onclick="deselectAll()">Dé-sélectionnez tout</button>
        </div>
        <?php
        echo form_open_multipart('rapprochements/delete_all');

        echo '<div class="mt-3">';
        echo table_from_array($gvv_lines, array(
            'fields' => array('Id', 'Date', 'Montant', 'Description', 'Référence', 'Compte', 'Compte', 'Gel'),
            'align' => array('', 'right', 'right', 'left', 'left', 'left', 'left', 'center'),
            'class' => 'datatable table'
        ));
        echo '</div>';
        ?>

        <div class="actions mb-3 mt-3">
            <button type="button" class="btn btn-primary" onclick="selectAll()">Sélectionnez tout</button>
            <button type="button" class="btn btn-primary" onclick="deselectAll()">Dé-sélectionnez tout</button>
        </div>

        <?php
        if ($section) {

            echo form_input(array(
                'type' => 'submit',
                'name' => 'button',
                'value' => "Générer les écritures",
                'class' => 'btn btn-primary mb-4'
            ));
        }
        echo form_close();
        ?>
        <p>Les écritures sont générées et rapprochées.</p>
    </div>



    <?php
    echo '</div>';

    ?>