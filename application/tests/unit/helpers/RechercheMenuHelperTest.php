<?php
/**
 * GVV Gestion vol à voile
 * Copyright (C) 2011 Philippe Boissel & Frédéric Peignot
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * @feature Recherche dans le menu
 */

class RechercheMenuHelperTest extends PHPUnit\Framework\TestCase {

    protected function setUp(): void {
        require_once APPPATH . 'helpers/recherche_menu_helper.php';
    }

    private function carte($titre, $lien) {
        return '<div class="col"><div class="sub-card text-center">'
            . '<i class="fas fa-book"></i>'
            . '<div class="card-title">' . $titre . '</div>'
            . '<div class="card-text text-muted">Description</div>'
            . $lien . '</div></div>';
    }

    /**
     * Scénario: Chaque carte d'un tableau de bord devient une proposition
     *   Étant donné un tableau de bord présentant deux cartes
     *   Quand on recherche parmi ses cartes
     *   Alors chacune est proposée sous son titre
     *   Et mène à la page que la carte ouvre
     */
    public function testCartes_TitreEtCible() {
        $html = '<div id="body">'
            . $this->carte('Sauvegarde',
                '<a href="http://gvv.net/index.php/admin/backup_form"'
                . ' class="btn">Accéder</a>')
            . $this->carte('Journal  des
                vols', '<a href="/vols" target="_blank">Voir</a>')
            . '</div>';

        $cartes = recherche_menu_cartes($html);

        $this->assertSame(array(
            array('titre' => 'Sauvegarde',
                'url' => 'http://gvv.net/index.php/admin/backup_form',
                'nouvel_onglet' => FALSE),
            array('titre' => 'Journal des vols', 'url' => '/vols',
                'nouvel_onglet' => TRUE),
        ), $cartes);
    }

    /**
     * Scénario: Une carte qui n'ouvre pas de page n'est pas proposée
     *   Étant donné un tableau de bord avec une carte sans lien
     *   Et une carte dont le lien ne mène nulle part
     *   Et une carte qui demande une confirmation avant d'agir
     *   Quand on recherche parmi ses cartes
     *   Alors aucune de ces cartes n'est proposée
     */
    public function testCartes_SansCibleOuAvecConfirmation_Ignorees() {
        $html = $this->carte('Verrouillage', '<input type="checkbox">')
            . $this->carte('Vide', '<a href="#">x</a>')
            . $this->carte('Script', '<a href="javascript:void(0)">x</a>')
            . $this->carte('Générer',
                '<a href="/gen" onclick="return confirm(\'Sûr ?\')">x</a>');

        $this->assertSame(array(), recherche_menu_cartes($html));
    }

    /**
     * Scénario: Les tableaux de bord accessibles sont proposés
     *   Étant donné la page d'accueil présentant deux tableaux de bord
     *   Quand on recherche parmi ses tuiles
     *   Alors chaque tableau de bord est proposé sous son titre
     */
    public function testTuiles_TitreEtCible() {
        $html = '<a class="section-tile user" href="/welcome/section/user">'
            . '<i class="fas fa-user"></i>'
            . '<div class="tile-title">Mon espace personnel</div></a>'
            . '<a class="section-tile admin" href="/welcome/section/admin_sys">'
            . '<div class="tile-title">Administration système</div></a>'
            . '<a class="autre" href="/ailleurs">Autre lien</a>';

        $this->assertSame(array(
            array('titre' => 'Mon espace personnel',
                'url' => '/welcome/section/user', 'nouvel_onglet' => FALSE),
            array('titre' => 'Administration système',
                'url' => '/welcome/section/admin_sys', 'nouvel_onglet' => FALSE),
        ), recherche_menu_tuiles($html));
    }
}
