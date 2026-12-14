<!-- VIEW: application/views/migration/bs_doublons_email.php -->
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
 * Adresses email partagées par plusieurs fiches, à corriger avant la
 * migration qui rend l'email unique : l'administrateur choisit pour chaque
 * adresse la fiche qui la garde.
 */

$this->load->view('bs_header');
$this->load->view('bs_menu');
$this->load->view('bs_banner');

$this->lang->load('migration');

echo '<div id="body" class="body container-fluid">';
echo heading('migration_doublons_title', 3);

echo '<div class="alert alert-warning">';
echo sprintf($this->lang->line('migration_doublons_explain'),
    count($doublons), (int) $target_level);
echo '</div>';

echo form_open('migration/doublons_email', array('id' => 'doublons_email'));

foreach ($doublons as $i => $groupe) {
    echo '<div class="card mb-3"><div class="card-header fw-bold">'
        . html_escape($groupe['email']) . '</div>';
    echo '<div class="card-body p-2">';
    echo form_hidden("email[$i]", $groupe['email']);
    echo '<table class="table table-sm mb-0"><thead><tr>'
        . '<th>' . $this->lang->line('migration_doublons_garde') . '</th>'
        . '<th>' . $this->lang->line('migration_doublons_membre') . '</th>'
        . '<th>' . $this->lang->line('migration_doublons_identifiant') . '</th>'
        . '<th>' . $this->lang->line('migration_doublons_actif') . '</th>'
        . '</tr></thead><tbody>';
    foreach ($groupe['fiches'] as $fiche) {
        $id = 'garde_' . $i . '_' . md5($fiche['mlogin']);
        $coche = ($fiche['mlogin'] === $groupe['proposition'])
            ? ' checked' : '';
        echo '<tr><td><input class="form-check-input" type="radio"'
            . ' name="garde[' . $i . ']" id="' . $id . '"'
            . ' value="' . html_escape($fiche['mlogin']) . '"' . $coche
            . '></td>';
        echo '<td><label for="' . $id . '">'
            . html_escape($fiche['mprenom'] . ' ' . $fiche['mnom'])
            . '</label></td>';
        echo '<td>' . html_escape($fiche['mlogin']) . '</td>';
        echo '<td>' . ($fiche['actif']
            ? $this->lang->line('migration_doublons_oui')
            : $this->lang->line('migration_doublons_non')) . '</td></tr>';
    }
    echo '</tbody></table></div></div>';
}

echo '<button type="submit" class="btn btn-primary me-2">'
    . $this->lang->line('migration_doublons_appliquer') . '</button>';
echo '<a href="' . controller_url('migration') . '" class="btn btn-secondary">'
    . $this->lang->line('migration_doublons_annuler') . '</a>';
echo form_close();

echo '</div>';
