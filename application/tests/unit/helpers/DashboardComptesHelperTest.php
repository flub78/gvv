<?php
/**
 * GVV Gestion vol à voile
 * Copyright (C) 2011 Philippe Boissel & Frédéric Peignot
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * @feature Tableau de bord
 * Règles d'affichage des cartes de compte et d'approvisionnement de l'espace personnel.
 */
class DashboardComptesHelperTest extends PHPUnit\Framework\TestCase {

    protected function setUp(): void {
        require_once APPPATH . 'helpers/dashboard_comptes_helper.php';
    }

    /**
     * Scénario: Un membre actif dans une section voit toujours son compte et peut l'approvisionner
     *   Étant donné un membre actif dans une section
     *   Et dont le compte dans cette section est soldé, créditeur ou débiteur
     *   Quand il ouvre son espace personnel
     *   Alors il voit la carte de son compte dans cette section
     *   Et il peut approvisionner ce compte
     */
    public function test_membre_actif_voit_toujours_ses_cartes() {
        foreach (array(0.0, 150.0, -80.0, null) as $solde) {
            $this->assertTrue(dashboard_carte_compte_visible($solde, true));
            $this->assertTrue(dashboard_carte_approvisionnement_visible($solde, true));
        }
    }

    /**
     * Scénario: Un ancien membre d'une section dont le compte est soldé n'en voit plus la carte
     *   Étant donné un membre qui n'est plus actif dans une section
     *   Et dont le compte dans cette section est à zéro, à trois euros près
     *   Quand il ouvre son espace personnel
     *   Alors il ne voit pas la carte de ce compte
     */
    public function test_ancien_membre_compte_solde_sans_carte() {
        foreach (array(0.0, 2.5, 3.0, -3.0, null) as $solde) {
            $this->assertFalse(dashboard_carte_compte_visible($solde, false), "solde $solde");
        }
    }

    /**
     * Scénario: Un ancien membre d'une section qui y a encore un solde voit son compte
     *   Étant donné un membre qui n'est plus actif dans une section
     *   Et dont le compte dans cette section est créditeur ou débiteur de plus de trois euros
     *   Quand il ouvre son espace personnel
     *   Alors il voit la carte de ce compte
     */
    public function test_ancien_membre_avec_solde_voit_son_compte() {
        foreach (array(3.01, 120.0, -3.01, -45.0) as $solde) {
            $this->assertTrue(dashboard_carte_compte_visible($solde, false), "solde $solde");
        }
    }

    /**
     * Scénario: On ne propose à un ancien membre d'approvisionner son compte que s'il est débiteur
     *   Étant donné un membre qui n'est plus actif dans une section
     *   Quand il ouvre son espace personnel
     *   Alors on lui propose d'approvisionner ce compte s'il est débiteur, même d'un faible montant
     *   Mais pas si ce compte est soldé ou créditeur
     */
    public function test_ancien_membre_approvisionne_seulement_si_debiteur() {
        foreach (array(-0.5, -45.0) as $solde) {
            $this->assertTrue(dashboard_carte_approvisionnement_visible($solde, false), "solde $solde");
        }
        foreach (array(0.0, 120.0, null) as $solde) {
            $this->assertFalse(dashboard_carte_approvisionnement_visible($solde, false), "solde $solde");
        }
    }
}
