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
 * @feature Tableau de bord
 */

class DashboardShortcutsHelperTest extends PHPUnit\Framework\TestCase {

    protected function setUp(): void {
        $CI = &get_instance();
        $CI->load->helper('dashboard_shortcuts');
    }

    /**
     * Scénario: Un raccourci vers une page du site est conservé tel quel
     *   Étant donné un raccourci désignant une page interne
     *   Quand on l'enregistre
     *   Alors son adresse est inchangée
     */
    public function test_relative_url_is_left_unchanged() {
        $this->assertSame(
            'forms_admin/submissions/14',
            normalize_dashboard_shortcut_url('forms_admin/submissions/14', 'http://gvv.net/')
        );
    }

    /**
     * Scénario: Un raccourci sans adresse reste vide
     *   Étant donné un raccourci sans adresse
     *   Quand on l'enregistre
     *   Alors son adresse reste vide
     */
    public function test_empty_url_is_left_unchanged() {
        $this->assertSame('', normalize_dashboard_shortcut_url('', 'http://gvv.net/'));
    }

    /**
     * Scénario: Un raccourci vers le site du club ne dépend pas du nom du site
     *   Étant donné un raccourci contenant l'adresse complète d'une page du site
     *   Quand on l'enregistre
     *   Alors seule la partie propre à la page est conservée
     */
    public function test_absolute_url_on_own_domain_is_made_relative() {
        $this->assertSame(
            'forms_admin/submissions/14',
            normalize_dashboard_shortcut_url(
                'https://gestion.aeroclub-abbeville.fr/forms_admin/submissions/14',
                'https://gestion.aeroclub-abbeville.fr/'
            )
        );
    }

    /**
     * Scénario: Un raccourci garde la partie de page visée
     *   Étant donné un raccourci vers un endroit précis d'une page du site
     *   Quand on l'enregistre
     *   Alors les précisions de l'adresse sont conservées
     */
    public function test_absolute_url_on_own_domain_keeps_query_and_fragment() {
        $this->assertSame(
            'forms_admin/submissions/14?tab=x#section',
            normalize_dashboard_shortcut_url(
                'https://gvv.net/forms_admin/submissions/14?tab=x#section',
                'http://gvv.net/'
            )
        );
    }

    /**
     * Scénario: Un raccourci fonctionne que le site soit sécurisé ou non
     *   Étant donné un raccourci vers une page du site avec un autre mode de connexion
     *   Quand on l'enregistre
     *   Alors il est reconnu comme une page du site
     */
    public function test_absolute_url_on_own_domain_matches_regardless_of_scheme() {
        $this->assertSame(
            'forms_admin/submissions/14',
            normalize_dashboard_shortcut_url(
                'http://gvv.net/forms_admin/submissions/14',
                'https://gvv.net/'
            )
        );
    }

    /**
     * Scénario: Un raccourci vers un autre site est conservé tel quel
     *   Étant donné un raccourci vers un site extérieur
     *   Quand on l'enregistre
     *   Alors son adresse complète est inchangée
     */
    public function test_absolute_url_on_other_domain_is_left_unchanged() {
        $external = 'https://www.aerovfr.com/some/page';
        $this->assertSame(
            $external,
            normalize_dashboard_shortcut_url($external, 'http://gvv.net/')
        );
    }

    /**
     * Scénario: Le site du club est reconnu d'après sa configuration
     *   Étant donné un club dont l'adresse du site est configurée
     *   Quand on enregistre un raccourci vers une page de ce site
     *   Alors seule la partie propre à la page est conservée
     */
    public function test_uses_config_base_url_when_none_given() {
        $CI = &get_instance();
        $CI->config->set_item('base_url', 'http://gvv.net/');

        $this->assertSame(
            'some/path',
            normalize_dashboard_shortcut_url('http://gvv.net/some/path')
        );
    }
}
