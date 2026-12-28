<!-- VIEW: application/views/licences/bs_TablePerYear.php -->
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
 * Vue table pour les licences
 * 
 * @package vues
 */

$this->load->view('bs_header');
$this->load->view('bs_menu');
$this->load->view('bs_banner');
$this->load->library('DataTable');

echo '<div id="body" class="body container-fluid">';

echo heading("Licences et cotisations", 3);

// Les membres sont filtrés dans les deux vues, le reste dans une seule
echo filtre_carte_debut('licences', 'licences/per_year');
echo filtre_choix('membres', $this->lang->line('licences_filtre_membres'), array(
    'active' => $this->lang->line('licences_filtre_actifs'),
    'inactive' => $this->lang->line('licences_filtre_inactifs')), $filtre['membres']);
echo filtre_choix('cotisation', $this->lang->line('licences_filtre_cotisation'), array(
    '' => $this->lang->line('licences_filtre_toutes'),
    'paid' => $this->lang->line('licences_filtre_payee'),
    'unpaid' => $this->lang->line('licences_filtre_non_payee')), $filtre['cotisation']);
echo filtre_choix('section_id', $this->lang->line('licences_filtre_section'), array(
    '' => $this->lang->line('licences_filtre_toutes')) + $sections, $filtre['section_id']);
foreach (array('annee_min', 'annee_max') as $borne) {
    echo '<div class="col-md-2"><label for="' . $borne . '"'
        . ' class="form-label form-label-sm d-block">'
        . $this->lang->line('licences_filtre_' . $borne) . '</label>'
        . '<input type="number" class="form-control form-control-sm" id="' . $borne . '"'
        . ' name="' . $borne . '" min="' . $min_year_data . '" max="' . $max_year_data . '"'
        . ' value="' . $filtre[$borne] . '"></div>';
}
echo filtre_carte_fin();

?>
<!-- ===== Onglets principaux ===== -->
<ul class="nav nav-tabs mt-2" id="mainTabs" role="tablist">
    <li class="nav-item" role="presentation">
        <button class="nav-link" id="tab-global" data-bs-toggle="tab"
                data-bs-target="#pane-global" type="button" role="tab"
                aria-controls="pane-global" aria-selected="false">
            <i class="fas fa-table me-2"></i> Vue globale
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link active" id="tab-detail" data-bs-toggle="tab"
                data-bs-target="#pane-detail" type="button" role="tab"
                aria-controls="pane-detail" aria-selected="true">
            <i class="fas fa-calendar-alt me-2"></i> Vue par année
        </button>
    </li>
</ul>
<div class="tab-content" id="mainTabsContent">

    <!-- ============================= -->
    <!-- Onglet 1 : Vue globale        -->
    <!-- ============================= -->
    <div class="tab-pane fade" id="pane-global" role="tabpanel" aria-labelledby="tab-global">
<?php
// Sélecteur de type de licence
echo licence_selector($controller, $type);

echo br(1);
$dt = new DataTable(array(
	'title' => "",
	'values' => $table,
	'controller' => '',
	'class' => "datatable table table-striped",
	'create' => "",
    'first' => 0));

$dt->display();

// Afficher la ligne de total en dehors du DataTable
echo '<div class="row mt-2">';
echo '<div class="col-md-12">';
echo '<table class="table table-bordered table-sm" id="total-table">';
echo '<thead class="table-secondary">';
echo '<tr id="total-row">';
$col_index = 0;
foreach ($total as $value) {
    echo '<th class="text-center" data-col-index="' . $col_index . '">' . $value . '</th>';
    $col_index++;
}
echo '</tr>';
echo '</thead>';
echo '</table>';
echo '</div>';
echo '</div>';

?>
    </div><!-- /#pane-global -->

    <!-- ============================= -->
    <!-- Onglet 2 : Vue par année      -->
    <!-- ============================= -->
    <div class="tab-pane fade show active" id="pane-detail" role="tabpanel" aria-labelledby="tab-detail">

                <!-- Sélecteur d'année -->
                <div class="row mb-3 align-items-end">
                    <div class="col-md-3">
                        <label for="detail_year_selector" class="form-label fw-bold">Année :</label>
                        <select class="form-select" id="detail_year_selector">
                            <?php for ($y = $max_year_data; $y >= $min_year_data; $y--): ?>
                                <option value="<?php echo $y; ?>" <?php echo ($y == $detail_year) ? 'selected' : ''; ?>>
                                    <?php echo $y; ?>
                                </option>
                            <?php endfor; ?>
                        </select>
                    </div>
                </div>

                <!-- Tableau détaillé -->
                <div class="table-responsive">
                    <table id="detail-table" class="datatable table table-striped">
                        <thead class="table-dark">
                            <tr>
                                <th>Pilote</th>
                                <th>Email</th>
                                <th class="text-center">Cotisation</th>
                                <?php foreach ($detail_data['sections'] as $s): ?>
                                    <th class="text-center"><?php echo htmlspecialchars($s['nom']); ?></th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($detail_data['members'] as $m): ?>
                            <tr>
                                <td>
                                    <a href="<?php echo controller_url('event/page/' . htmlspecialchars($m['mlogin'])); ?>">
                                        <?php echo htmlspecialchars($m['nom'] . ' ' . $m['prenom']); ?>
                                    </a>
                                </td>
                                <td><?php echo htmlspecialchars($m['email']); ?></td>
                                <td class="text-center">
                                    <input type="checkbox" class="detail-checkbox"
                                           data-pilote="<?php echo htmlspecialchars($m['mlogin']); ?>"
                                           data-year="<?php echo $detail_year; ?>"
                                           data-type="0"
                                           <?php echo $m['cotisation'] ? 'checked' : ''; ?>>
                                </td>
                                <?php foreach ($detail_data['sections'] as $s): ?>
                                <td class="text-center">
                                    <input type="checkbox" class="detail-checkbox"
                                           data-pilote="<?php echo htmlspecialchars($m['mlogin']); ?>"
                                           data-year="<?php echo $detail_year; ?>"
                                           data-type="<?php echo $s['licence_type']; ?>"
                                           <?php echo $m['section_' . $s['id']] ? 'checked' : ''; ?>>
                                </td>
                                <?php endforeach; ?>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
<?php
$bar = array(
    array('label' => "CSV", 'url' => "licences/per_year_detail_csv"),
    array('label' => "Xlsx", 'url' => "licences/per_year_detail_xlsx"),
    array('label' => "Pdf",   'url' => "licences/per_year_detail_pdf"),
);
// La section et les années n'agissent que sur la vue globale
echo filtre_exports(filtre_actif('licences',
    array('section_id', 'annee_min', 'annee_max')), button_bar4($bar));
?>
    </div><!-- /#pane-detail -->

</div><!-- /#mainTabsContent -->

<?php echo '</div>'; /* #body */ ?>

<script type="text/javascript" src="<?php echo js_url('balance'); ?>"></script>
<script>
$(document).ready(function() {

    // Checkboxes Vue globale
    $('.licence-checkbox').on('change', function() {
        var cb = $(this);
        var pilote = cb.data('pilote');
        var year   = cb.data('year');
        var type   = cb.data('type');
        var checked = cb.is(':checked');
        cb.prop('disabled', true);
        var url = checked
            ? '<?php echo site_url('licences/set'); ?>/' + pilote + '/' + year + '/' + type
            : '<?php echo site_url('licences/switch_it'); ?>/' + pilote + '/' + year + '/' + type;
        $.ajax({
            url: url, type: 'POST', dataType: 'json',
            beforeSend: function(xhr) { xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest'); },
            success: function(r) {
                cb.prop('disabled', false);
                if (!r.success) {
                    alert('Erreur: ' + r.error);
                    cb.prop('checked', !checked);
                }
            },
            error: function(xhr, s, e) {
                cb.prop('disabled', false);
                cb.prop('checked', !checked);
                alert('Erreur lors de la mise à jour de la licence: ' + e);
            }
        });
    });

    // ============================================================
    // Vue par année – DataTable + sélecteur d'année + checkboxes
    // ============================================================
    // Ré-initialiser la DataTable quand l'onglet "Vue par année" devient visible
    // (nécessaire car le footer initialise les tables cachées sans calculer les colonnes)
    $('#tab-detail').on('shown.bs.tab', function () {
        if ($.fn.dataTable && $.fn.dataTable.fnIsDataTable(document.getElementById('detail-table'))) {
            $('#detail-table').dataTable().fnAdjustColumnSizing();
        }
    });

    // Après un filtre ou un changement d'année, rouvrir l'onglet utilisé
    const CLE_ONGLET = 'licences_onglet';
    $('#mainTabs button').on('shown.bs.tab', function () {
        sessionStorage.setItem(CLE_ONGLET, this.id);
    });
    if (sessionStorage.getItem(CLE_ONGLET) === 'tab-global') {
        bootstrap.Tab.getOrCreateInstance(document.getElementById('tab-global')).show();
    }

    // Sélecteur d'année
    $('#detail_year_selector').on('change', function() {
        var year = $(this).val();
        $.ajax({
            url: '<?php echo site_url('licences/set_detail_year'); ?>/' + year,
            type: 'GET', dataType: 'json',
            beforeSend: function(xhr) { xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest'); },
            success: function(r) { if (r.success) window.location.reload(); },
            error: function(xhr, s, e) { console.error('Erreur AJAX:', e); }
        });
    });

    // Checkboxes Vue par année
    $(document).on('change', '.detail-checkbox', function() {
        var cb = $(this);
        var pilote = cb.data('pilote');
        var year   = cb.data('year');
        var type   = cb.data('type');
        var checked = cb.is(':checked');
        cb.prop('disabled', true);
        var url = checked
            ? '<?php echo site_url('licences/set'); ?>/' + pilote + '/' + year + '/' + type
            : '<?php echo site_url('licences/switch_it'); ?>/' + pilote + '/' + year + '/' + type;
        $.ajax({
            url: url, type: 'POST', dataType: 'json',
            beforeSend: function(xhr) { xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest'); },
            success: function(r) {
                cb.prop('disabled', false);
                if (!r.success) {
                    alert('Erreur: ' + r.error);
                    cb.prop('checked', !checked);
                }
            },
            error: function(xhr, s, e) {
                cb.prop('disabled', false);
                cb.prop('checked', !checked);
                alert('Erreur lors de la mise à jour: ' + e);
            }
        });
    });
});
</script>
