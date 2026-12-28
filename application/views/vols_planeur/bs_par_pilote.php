<!-- VIEW: application/views/vols_planeur/bs_par_pilote.php -->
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
 * Vue statistiques sur les vols planeur
 *
 * @package vues
 */
$this->load->view('bs_header');
$this->load->view('bs_menu');
$this->load->view('bs_banner');

$this->lang->load('vols_planeur');

$this->load->library('DataTable');

$controller = "vols_planeur";

echo '<div id="body" class="body container-fluid">';

echo heading("gvv_vols_planeur_title_per_pilot", 3);

// echo year_selector($controller, $year, $year_selector);
// echo br(2);
?>
<ul class="nav nav-tabs" role="tablist">
        <li class="nav-item" role="presentation"><button class="nav-link active" type="button" role="tab" data-bs-toggle="tab" data-bs-target="#tabs-1"><?php echo $this->lang->line("gvv_vols_planeur_tab_per_glider") ?></button></li>
        <li class="nav-item" role="presentation"><button class="nav-link" type="button" role="tab" data-bs-toggle="tab" data-bs-target="#tabs-2"><?php echo $this->lang->line("gvv_vols_planeur_tab_solo_per_glider") ?></button></li>
        <li class="nav-item" role="presentation"><button class="nav-link" type="button" role="tab" data-bs-toggle="tab" data-bs-target="#tabs-3"><?php echo $this->lang->line("gvv_vols_planeur_tab_yearly_hours") ?></button></li>
        <li class="nav-item" role="presentation"><button class="nav-link" type="button" role="tab" data-bs-toggle="tab" data-bs-target="#tabs-4"><?php echo $this->lang->line("gvv_vols_planeur_tab_yearly_flights") ?></button></li>
        <li class="nav-item" role="presentation"><button class="nav-link" type="button" role="tab" data-bs-toggle="tab" data-bs-target="#tabs-5"><?php echo $this->lang->line("gvv_vols_planeur_tab_dual") ?></button></li>
        <li class="nav-item" role="presentation"><button class="nav-link" type="button" role="tab" data-bs-toggle="tab" data-bs-target="#tabs-6"><?php echo $this->lang->line("gvv_vols_planeur_tab_solo") ?></button></li>
</ul>
<div class="tab-content">

        <?php
        function align_array($data) {
                $count = count($data[0]);
                $res = array(
                        'left'
                );
                for ($i = 0; $i < $count; $i++) {
                        $res[] = 'right';
                }
                return $res;
        }

        echo '<div id="tabs-1" class="tab-pane show active" role="tabpanel">' . heading("gvv_vols_planeur_title_yearly_machine", 4);
        $table = new DataTable(array(
                'title' => "",
                'values' => lignes_texte($total),
                'controller' => '',
                'class' => "datatable table",
                'create' => "",
                'first' => 0,
                'align' => align_array($total)
        ));
        $table->display();
        $bar = array(
                array(
                        'label' => "CSV",
                        'url' => "$controller/par_pilote_machine/csv/total"
                ),
                array(
                        'label' => "Pdf",
                        'url' => "$controller/par_pilote_machine/pdf/total"
                )
        );
        echo br() . button_bar4($bar);
        echo '</div>';

        echo '<div id="tabs-2" class="tab-pane" role="tabpanel">' . heading("gvv_vols_planeur_title_solo_machine", 4);
        $table = new DataTable(array(
                'title' => "",
                'values' => lignes_texte($total_solo),
                'controller' => '',
                'class' => "datatable table",
                'create' => "",
                'first' => 0,
                'align' => align_array($total)
        ));
        $table->display();
        $bar = array(
                array(
                        'label' => "CSV",
                        'url' => "$controller/par_pilote_machine/csv/total_solo"
                ),
                array(
                        'label' => "Pdf",
                        'url' => "$controller/par_pilote_machine/pdf/total_solo"
                )
        );
        echo br() . button_bar4($bar);
        echo '</div>';

        echo '<div id="tabs-3" class="tab-pane" role="tabpanel">' . heading("gvv_vols_planeur_title_yearly_hours", 4);
        $table = new DataTable(array(
                'title' => "",
                'values' => lignes_texte($hours_per_year),
                'controller' => '',
                'class' => "datatable table",
                'create' => "",
                'first' => 0,
                'align' => align_array($hours_per_year)
        ));
        $table->display();
        $bar = array(
                array(
                        'label' => "CSV",
                        'url' => "$controller/par_pilote_machine/csv/hours_per_year"
                ),
                array(
                        'label' => "Pdf",
                        'url' => "$controller/par_pilote_machine/pdf/hours_per_year"
                )
        );
        echo br() . button_bar4($bar);
        echo '</div>';

        echo '<div id="tabs-4" class="tab-pane" role="tabpanel">' . heading("gvv_vols_planeur_title_yearly_flights", 4);
        $table = new DataTable(array(
                'title' => "",
                'values' => lignes_texte($flights_per_year),
                'controller' => '',
                'class' => "datatable table",
                'create' => "",
                'first' => 0,
                'align' => align_array($flights_per_year)
        ));
        $table->display();
        $bar = array(
                array(
                        'label' => "CSV",
                        'url' => "$controller/par_pilote_machine/csv/flights_per_year"
                ),
                array(
                        'label' => "Pdf",
                        'url' => "$controller/par_pilote_machine/pdf/flights_per_year"
                )
        );
        echo br() . button_bar4($bar);
        echo '</div>';

        echo '<div id="tabs-5" class="tab-pane" role="tabpanel">' . heading("gvv_vols_planeur_title_yearly_dual", 4);
        $table = new DataTable(array(
                'title' => "",
                'values' => lignes_texte($double_per_year),
                'controller' => '',
                'class' => "datatable table",
                'create' => "",
                'first' => 0,
                'align' => align_array($double_per_year)
        ));
        $table->display();
        $bar = array(
                array(
                        'label' => "CSV",
                        'url' => "$controller/par_pilote_machine/csv/double_per_year"
                ),
                array(
                        'label' => "Pdf",
                        'url' => "$controller/par_pilote_machine/pdf/double_per_year"
                )
        );
        echo br() . button_bar4($bar);
        echo '</div>';

        echo '<div id="tabs-6" class="tab-pane" role="tabpanel">' . heading("gvv_vols_planeur_title_yearly_solo", 4);
        $table = new DataTable(array(
                'title' => "",
                'values' => lignes_texte($solo_per_year),
                'controller' => '',
                'class' => "datatable table",
                'create' => "",
                'first' => 0,
                'align' => align_array($solo_per_year)
        ));
        $table->display();
        $bar = array(
                array(
                        'label' => "CSV",
                        'url' => "$controller/par_pilote_machine/csv/solo_per_year"
                ),
                array(
                        'label' => "Pdf",
                        'url' => "$controller/par_pilote_machine/pdf/solo_per_year"
                )
        );
        echo br() . button_bar4($bar);
        echo '</div>';

        // ====================================================================================

        echo '</div></div>';
        echo '</div>'; // body
        ?>