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
 *    Facturation configurable, sans règle propre à un club
 */
if (! defined('BASEPATH'))
    exit('No direct script access allowed');

/**
 * Facturation pilotée par des grilles tarifaires, et non par du code de
 * club.
 *
 * Elle est choisie par le réglage « Module de facturation », comme les
 * modules historiques : on passe de l'une aux autres dans les deux sens.
 *
 * Le moteur décide quoi facturer ; les achats sont créés par les fonctions
 * communes de Facturation. Sans configuration en vigueur, un vol est refusé
 * plutôt qu'enregistré sans être facturé. C'est toujours le cas des vols
 * planeur, qui n'ont pas encore de grilles.
 *
 * Voir doc/design_notes/configuration_facturation_design.md
 */
class Facturation_configurable extends Facturation {

    /** Configuration à essayer à la place de celle en vigueur */
    private $a_essayer = NULL;

    function __construct() {
        parent::__construct();
        $this->CI->load->model('grilles_tarifaires_model');
        $this->CI->load->library('grilles_moteur');
        $this->CI->lang->load('grilles');
    }

    /**
     * Achats que donnerait une configuration, même en brouillon, sans rien
     * écrire
     */
    public function essayer_vol_avion($config, $vol) {
        $this->a_essayer = $config;
        try {
            return $this->simuler_vol_avion($vol);
        } finally {
            $this->a_essayer = NULL;
        }
    }

    /** Lignes de grille qu'une configuration applique à un vol */
    public function lignes_appliquees($config, $vol) {
        return $this->CI->grilles_moteur->lignes_appliquees($config,
            $this->vol_moteur($vol));
    }

    public function verifie_facturable($domaine, $vol) {
        if ($domaine !== 'avion') {
            $this->refuser();
        }
        $this->lignes_avion($this->configuration_avion($vol), $vol);
    }

    public function facture_vol_planeur($vol) {
        $this->refuser();
    }

    public function facture_vol_avion($vol) {
        $config = $this->configuration_avion($vol);
        $payeur = isset($vol['payeur']) ? $vol['payeur'] : '';
        $pourcentage = isset($vol['pourcentage']) ? $vol['pourcentage'] : 0;

        foreach ($this->lignes_avion($config, $vol) as $ligne) {
            $achat = array(
                'date' => $vol['vadate'],
                'produit' => $ligne['produit'],
                'quantite' => $ligne['quantite'],
                'description' => $ligne['description'],
                'pilote' => $vol['vapilid'],
                'machine' => $vol['vamacid'],
                'vol_avion' => $vol['vaid'],
                'facturation_config_id' =>
                    isset($config['id']) ? $config['id'] : NULL,
            );
            if ($this->CI->achats_model->en_simulation()) {
                $achat['origine'] = array(
                    'composante' => $ligne['composante'],
                    'rang' => $ligne['rang']);
            }
            if ($ligne['facture_a'] === 'pilote') {
                $this->nouvel_achat($achat);
            } else {
                $this->nouvel_achat_partage($achat, $vol['vapilid'], $payeur,
                    $pourcentage);
            }
        }
    }

    private function configuration_avion($vol) {
        if ($this->a_essayer) {
            return $this->a_essayer;
        }
        $section = $this->CI->sections_model->section();
        $section_id = !empty($vol['club']) ? $vol['club']
            : ($section ? $section['id'] : 0);
        $config = $this->CI->grilles_tarifaires_model->en_vigueur('avion',
            $section_id, $vol['vadate']);
        if (!$config) {
            $this->refuser();
        }
        return $config;
    }

    private function lignes_avion($config, $vol) {
        $date = $vol['vadate'];
        $fiche = $this->CI->avions_model->get_by_id('macimmat',
            $vol['vamacid']);
        try {
            return $this->CI->grilles_moteur->evaluer($config,
                $this->vol_moteur($vol), $fiche, function ($produit) use ($date) {
                return $this->CI->tarifs_model->get_tarif($produit, $date);
            });
        } catch (Cas_non_couvert_exception $e) {
            throw new Exception(sprintf(
                $this->CI->lang->line('grilles_cas_non_couvert'),
                $e->getMessage()));
        }
    }

    /** Vol tel que le moteur l'attend ; un vol fictif n'a pas de vaid */
    private function vol_moteur($vol) {
        return array(
            'type_vol' => (int) $vol['vacategorie'],
            'double_commande' => empty($vol['vadc']) ? 0 : 1,
            'machine' => $vol['vamacid'],
            'duree' => $vol['vaduree'],
            'image' => empty($vol['vaid'])
                ? $this->CI->vols_avion_model->image_vol($vol)
                : $this->CI->vols_avion_model->image($vol['vaid']),
        );
    }

    private function refuser() {
        throw new Exception(
            $this->CI->lang->line('facturation_no_configuration'));
    }
}
