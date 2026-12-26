<?php

use PHPUnit\Framework\TestCase;

/**
 * Textes de l'ajout d'un aérodrome pendant la saisie d'un vol. Le
 * comportement est testé par TerrainsAjoutRapideTest (droits, contrôles) et
 * par Playwright (terrain-ajout-depuis-saisie-vol.spec.js).
 */
class TerrainsTraductionsTest extends TestCase
{
    /**
     * @feature Terrains
     * Scénario: L'ajout d'un aérodrome est traduit dans toutes les langues de GVV
     *   Étant donné les trois langues proposées par GVV
     *   Quand on affiche l'ajout d'un aérodrome pendant la saisie d'un vol
     *   Alors chaque texte et chaque message d'erreur existe dans chaque langue
     */
    public function test_traductions_presentes_dans_les_trois_langues()
    {
        $keys = array(
            'gvv_terrains_ajax_add_title',
            'gvv_terrains_ajax_modal_title',
            'gvv_terrains_ajax_help',
            'gvv_terrains_ajax_submit',
            'gvv_terrains_ajax_cancel',
            'gvv_terrains_ajax_error_oaci_required',
            'gvv_terrains_ajax_error_oaci_too_long',
            'gvv_terrains_ajax_error_oaci_exists',
            'gvv_terrains_ajax_error_nom_required',
            'gvv_terrains_ajax_error_freq_invalid',
            'gvv_terrains_ajax_error_save',
            'gvv_terrains_ajax_error_network',
        );

        foreach (array('french', 'english', 'dutch') as $language) {
            $lang = array();
            require(APPPATH . 'language/' . $language . '/terrains_lang.php');
            foreach ($keys as $key) {
                $this->assertArrayHasKey($key, $lang, "Clé $key manquante en $language");
                $this->assertNotEmpty($lang[$key], "Clé $key vide en $language");
            }
        }
    }
}
