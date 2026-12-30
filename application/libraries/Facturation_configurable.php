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
 * plutôt qu'enregistré sans être facturé.
 *
 * Voir doc/design_notes/configuration_facturation_design.md
 */
class Facturation_configurable extends Facturation {

    /** Configuration à essayer à la place de celle en vigueur */
    private $a_essayer = NULL;

    /** Ajouté à chaque achat de la ligne en cours */
    private $contexte = array();

    function __construct() {
        parent::__construct();
        $this->CI->load->model('grilles_tarifaires_model');
        $this->CI->load->model('achats_model');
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

    /** Idem pour un vol planeur, tickets compris */
    public function essayer_vol_planeur($config, $vol) {
        $this->a_essayer = $config;
        try {
            return $this->simuler_vol_planeur($vol);
        } finally {
            $this->a_essayer = NULL;
        }
    }

    /** Lignes de grille qu'une configuration applique à un vol */
    public function lignes_appliquees($config, $vol) {
        return $this->CI->grilles_moteur->lignes_appliquees($config,
            $config['domaine'] === 'planeur'
                ? $this->vol_planeur($config, $vol)
                : $this->vol_avion($vol));
    }

    public function verifie_facturable($domaine, $vol) {
        $config = $this->configuration($domaine, $vol,
            $vol[$domaine === 'avion' ? 'vadate' : 'vpdate']);
        if ($domaine === 'avion') {
            $this->lignes_avion($config, $vol);
        } else {
            $this->lignes_planeur($config, $vol);
        }
    }

    public function facture_vol_avion($vol) {
        $config = $this->configuration('avion', $vol, $vol['vadate']);
        foreach ($this->lignes_avion($config, $vol) as $ligne) {
            $this->facturer($config, $ligne, array(
                'date' => $vol['vadate'],
                'pilote' => $vol['vapilid'],
                'machine' => $vol['vamacid'],
                'vol_avion' => $vol['vaid'],
            ), $vol);
        }
    }

    public function facture_vol_planeur($vol) {
        $config = $this->configuration('planeur', $vol, $vol['vpdate']);
        foreach ($this->lignes_planeur($config, $vol) as $ligne) {
            if ($ligne['composante'] === 'credits') {
                $this->crediter($ligne, $vol);
                continue;
            }
            $achat = array(
                'date' => $vol['vpdate'],
                'pilote' => $vol['vppilid'],
                'machine' => $vol['vpmacid'],
                'vol_planeur' => $vol['vpid'],
            );
            if (in_array($ligne['quantite_fonction'],
                Grilles_vocabulaire::DUREES, TRUE)) {
                $achat['format'] = 'time';
            }
            $this->facturer($config, $ligne, $achat, $vol);
        }
    }

    /** Donne des tickets au treuillard ou au remorqueur, s'il est connu */
    private function crediter($ligne, $vol) {
        if (empty($vol['pilote_remorqueur'])) {
            return;
        }
        $this->CI->tickets_model->create(array(
            'date' => $vol['vpdate'],
            'pilote' => $vol['pilote_remorqueur'],
            'quantite' => $ligne['quantite'],
            'description' => $ligne['description'],
            'saisie_par' => $this->CI->dx_auth->get_username(),
            // Sans section, comme les crédits du module historique
            'club' => 0,
            'type' => $ligne['ticket_type'],
            'vol' => $vol['vpid'],
        ));
    }

    /**
     * Crée les achats d'une ligne avec les fonctions communes
     *
     * @param array $achat ce qui ne dépend que du vol
     */
    private function facturer($config, $ligne, $achat, $vol) {
        $pilote = $achat['pilote'];
        $payeur = isset($vol['payeur']) ? $vol['payeur'] : '';
        $part = isset($vol['pourcentage']) ? $vol['pourcentage'] : 0;
        $achat += array(
            'produit' => $ligne['produit'],
            'quantite' => $ligne['quantite'],
            'description' => $ligne['description'],
        );
        $this->contexte = array('facturation_config_id' =>
            isset($config['id']) ? $config['id'] : NULL);
        if ($this->CI->achats_model->en_simulation()) {
            $this->contexte['origine'] = array(
                'composante' => $ligne['composante'],
                'rang' => $ligne['rang']);
        }
        if ($ligne['paiement'] === Grilles_vocabulaire::TICKET) {
            $this->decompte_ou_facture($achat['produit'],
                $ligne['ticket_type'], $achat['description'],
                $achat['vol_planeur'], $achat['date'], '',
                $achat['machine'], '', '', $pilote, $payeur, $part, '');
        } elseif ($ligne['facture_a'] === 'pilote') {
            $this->nouvel_achat($achat);
        } elseif ($ligne['facture_a'] === 'payeur_sans_mention'
            && $payeur && $part == 100) {
            $this->nouvel_achat(array('pilote' => $payeur) + $achat);
        } else {
            $this->nouvel_achat_partage($achat, $pilote, $payeur, $part);
        }
    }

    /** Chaque achat garde la configuration qui l'a produit */
    protected function nouvel_achat($data) {
        return parent::nouvel_achat($data + $this->contexte);
    }

    private function configuration($domaine, $vol, $date) {
        if ($this->a_essayer) {
            return $this->a_essayer;
        }
        $section = $this->CI->sections_model->section();
        $section_id = !empty($vol['club']) ? $vol['club']
            : ($section ? $section['id'] : 0);
        $config = $this->CI->grilles_tarifaires_model->en_vigueur($domaine,
            $section_id, $date);
        if (!$config) {
            throw new Exception(
                $this->CI->lang->line('facturation_no_configuration'));
        }
        return $config;
    }

    private function lignes_avion($config, $vol) {
        return $this->evaluer($config, $this->vol_avion($vol),
            $this->CI->avions_model->get_by_id('macimmat',
                $vol['vamacid']), $vol['vadate']);
    }

    private function lignes_planeur($config, $vol) {
        return $this->evaluer($config, $this->vol_planeur($config, $vol),
            $this->planeur($vol), $vol['vpdate'],
            function ($produit) use ($vol) {
                return $this->CI->achats_model->somme_achats(
                    $vol['vppilid'], $produit,
                    substr($vol['vpdate'], 0, 4));
            });
    }

    private function evaluer($config, $vol, $fiche, $date,
        $consomme = NULL) {
        try {
            return $this->CI->grilles_moteur->evaluer($config, $vol, $fiche,
                function ($produit) use ($date) {
                    return $this->CI->tarifs_model->get_tarif($produit,
                        $date);
                }, $consomme);
        } catch (Cas_non_couvert_exception $e) {
            throw new Exception(sprintf(
                $this->CI->lang->line('grilles_cas_non_couvert'),
                $e->getMessage(), $this->CI->lang->line(
                    'grilles_composante_' . $e->composante)));
        }
    }

    /** Vol tel que le moteur l'attend ; un vol fictif n'a pas de vaid */
    private function vol_avion($vol) {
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

    private function planeur($vol) {
        $this->CI->load->model('planeurs_model');
        return $this->CI->planeurs_model->get_by_id('mpimmat',
            $vol['vpmacid']);
    }

    private function vol_planeur($config, $vol) {
        $pilote = $vol['vppilid'];
        $membre = $this->CI->membres_model->get_by_id('mlogin', $pilote);
        $fiche = $this->planeur($vol);
        // 14.05 est 14 h 05. Tronqué et non arrondi, comme les modules
        // historiques, pour garder leurs libellés
        $heure = (int) $vol['vpcdeb'];
        $heure = sprintf('%02dh%02d', $heure,
            ($vol['vpcdeb'] - $heure) * 100);
        $prive = empty($fiche['banalise'])
            ? $fiche['mpprive'] == PROPRIO_PRIVE
            : $pilote == $fiche['proprio'];
        return array(
            'type_vol' => (int) $vol['vpcategorie'],
            'lancement' => (int) $vol['vpautonome'],
            'hauteur' => (int) $vol['vpaltrem'],
            'terrain' => (string) $vol['vplieudeco'],
            'double_commande' => empty($vol['vpdc']) ? 0 : 1,
            'machine' => $vol['vpmacid'],
            'propriete' => (int) $fiche['mpprive'],
            'titre_prive' => $prive ? 1 : 0,
            'moins_25ans' => $this->CI->membres_model->moins_25ans($pilote,
                $vol['vpdate']) ? 1 : 0,
            'categorie' => empty($membre['categorie_facturation'])
                ? 0 : (int) $membre['categorie_facturation'],
            'forfait' => $this->forfaits($config, 'forfait', $pilote,
                substr($vol['vpdate'], 0, 4)),
            'forfait_en_cours' => $this->forfaits($config,
                'forfait_en_cours', $pilote, date('Y')),
            'duree' => $vol['vpduree'] / 60,
            'temps_moteur' => isset($vol['tempmoteur'])
                ? $vol['tempmoteur'] : 0,
            'heure' => $heure,
            'uur' => str_replace('h', 'u', $heure),
            'image' => date_db2ht($vol['vpdate']) . ' ' . $heure . ' '
                . $vol['vpmacid'],
        );
    }

    /** Produits cités par un critère de forfait que le pilote a achetés */
    private function forfaits($config, $critere, $pilote, $annee) {
        $citees = Grilles_vocabulaire::valeurs_citees($config['lignes'],
            $critere);
        return array_values(array_filter($citees,
            function ($produit) use ($pilote, $annee) {
                return $this->CI->achats_model->a_achete($pilote, $produit,
                    $annee) > 0;
            }));
    }
}
