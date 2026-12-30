<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

/**
 * Comparaison de la facturation configurable avec un module historique, en
 * ligne de commande par bin/gvv_facturation_comparer.php (voir ce script
 * pour les options). Refusé depuis le web.
 */
class Facturation_cli extends CI_Controller {

    /**
     * Modules que l'on sait comparer : domaine, module historique, et
     * fonction de Grilles_reprise qui donne la configuration équivalente
     */
    const MODULES = array(
        'generique' => array('avion', 'facturation_generique',
            'avion_generique'),
        'accabs' => array('planeur', 'facturation_accabs',
            'planeur_accabs'),
        'ulm' => array('planeur', 'facturation_ulm', 'planeur_ulm'),
        'cpta' => array('planeur', 'facturation_cpta', 'planeur_cpta'),
        'dac' => array('planeur', 'facturation_dac', 'planeur_dac'),
    );

    private $module;
    private $domaine;

    function __construct() {
        parent::__construct();
        if (!$this->input->is_cli_request()) {
            show_404();
        }
        $this->load->helper('validation');
        $this->load->model('vols_avion_model', 'gvv_model');
        foreach (array('vols_avion_model', 'avions_model', 'tarifs_model',
            'achats_model', 'sections_model', 'grilles_tarifaires_model',
            'vols_planeur_model', 'planeurs_model', 'membres_model',
            'tickets_model')
            as $modele) {
            $this->load->model($modele);
        }
        $this->lang->load('grilles');
        foreach (array('Facturation' => 'facturation_generique',
            'Facturation_accabs' => 'facturation_accabs',
            'Facturation_ulm' => 'facturation_ulm',
            'Facturation_cpta' => 'facturation_cpta',
            'Facturation_dac' => 'facturation_dac',
            'Facturation_configurable' => 'facturation_configurable',
            'Comparateur_facturation' => 'comparateur',
            'Grilles_validation' => 'grilles_validation',
            'Grilles_reprise' => 'grilles_reprise') as $classe => $nom) {
            $this->load->library($classe, '', $nom);
        }
    }

    public function index() {
        $this->comparer();
    }

    public function comparer() {
        $o = isset($GLOBALS['gvv_facturation'])
            ? $GLOBALS['gvv_facturation'] : array();
        $nom = isset($o['module']) ? $o['module'] : 'generique';
        if (!isset(self::MODULES[$nom])) {
            $this->arreter("Module inconnu : $nom. Modules possibles : "
                . implode(', ', array_keys(self::MODULES)) . '.');
        }
        $this->module = self::MODULES[$nom];
        $this->domaine = $this->module[0];
        $config = $this->configuration($o);
        $debut = microtime(TRUE);

        $total = $this->compteurs();
        $refus = array();
        foreach ($this->sections_model->section_list() as $section) {
            $this->choisir_section($section);
            $compte = $this->compteurs();
            $vols = $this->vols($section['id']);
            foreach ($vols as $vol) {
                $this->traiter($config, $vol, $compte, $refus,
                    $total['ecarts'] + $compte['ecarts'] < $o['max']);
            }
            if ($vols) {
                $this->bilan($section['nom'], $compte);
            }
            foreach ($compte as $cle => $n) {
                $total[$cle] += $n;
            }
        }
        if ($total['ecarts'] > $o['max']) {
            echo ($total['ecarts'] - $o['max'])
                . " écarts non affichés (--max).\n";
        }
        foreach ($refus as $message => $n) {
            echo "Refusés, $n vols : $message\n";
        }
        $this->bilan('Total', $total);
        printf("%d achats comparés en %.0f s.\n", $total['achats'],
            microtime(TRUE) - $debut);

        $oublies = $this->db->count_all($this->domaine === 'avion'
            ? 'volsa' : 'volsp') - $total['vols'];
        if ($oublies) {
            echo "$oublies vols sans section, pilote ou machine connus,"
                . " non comparés.\n";
        }
        exit($total['ecarts'] || $total['refuses'] || $oublies ? 1 : 0);
    }

    private function vols($section_id) {
        if ($this->domaine === 'avion') {
            return $this->db->where('club', $section_id)
                ->order_by('vadate')->order_by('vaid')
                ->get('volsa')->result_array();
        }
        // Un vol saisi toutes sections confondues suit celle du planeur
        $id = (int) $section_id;
        return $this->vols_planeur_model->donnees_facturation(
            "(volsp.club = $id or (coalesce(volsp.club, 0) = 0"
            . " and machinesp.club = $id))");
    }

    private function compteurs() {
        return array('vols' => 0, 'identiques' => 0, 'rejoues' => 0,
            'refuses' => 0, 'ecarts' => 0, 'achats' => 0);
    }

    private function bilan($nom, $compte) {
        echo "$nom : {$compte['vols']} vols, {$compte['identiques']}"
            . " identiques à leur date, {$compte['rejoues']} identiques aux"
            . " tarifs du jour, {$compte['refuses']} refusés,"
            . " {$compte['ecarts']} écarts\n";
    }

    /**
     * Compare un vol. Un vol que les deux méthodes refusent, en général
     * faute de tarif à sa date, ne prouve rien : il est comparé une seconde
     * fois comme s'il avait lieu aujourd'hui.
     */
    private function traiter($config, $vol, &$compte, &$refus, $detailler) {
        $compte['vols']++;
        $cle = 'identiques';
        $r = $this->comparer_vol($config, $vol);
        if ($r['resultat'] === Comparateur_facturation::REFUSE) {
            $cle = 'rejoues';
            $r = $this->comparer_vol($config,
                array($this->domaine === 'avion' ? 'vadate' : 'vpdate'
                    => date('Y-m-d')) + $vol);
        }
        if ($r['resultat'] === Comparateur_facturation::REFUSE) {
            $compte['refuses']++;
            $m = $r['ancien'];
            $refus[$m] = isset($refus[$m]) ? $refus[$m] + 1 : 1;
        } elseif ($r['resultat'] === Comparateur_facturation::ECART) {
            $compte['ecarts']++;
            if ($detailler) {
                $this->afficher($vol, $r);
            }
        } else {
            $compte[$cle]++;
            $compte['achats'] += count($r['nouveau']);
        }
    }

    /** Configuration à vérifier : enregistrée, ou celle de la reprise */
    private function configuration($o) {
        if (isset($o['config'])) {
            $config = $this->grilles_tarifaires_model->charger($o['config']);
            if (!$config || $config['domaine'] !== $this->domaine) {
                $this->arreter("Configuration {$this->domaine}"
                    . " {$o['config']} introuvable.");
            }
        } else {
            $connus = $this->grilles_tarifaires_model->connus(
                $this->domaine, NULL);
            $config = $this->grilles_reprise->{$this->module[2]}(
                $this->domaine === 'avion' ? $connus['produits'] : $connus);
        }
        $erreurs = array();
        foreach ($this->grilles_validation->details($config,
            $this->grilles_tarifaires_model->connus($this->domaine,
                $config['club'])) as $erreur) {
            if ($erreur['criteres'] === NULL) {
                $erreurs[] = $erreur['message'];
            } else {
                // Un cas oublié n'empêche pas de comparer : si un vol est
                // concerné, il apparaîtra comme un écart
                echo "Attention : {$erreur['message']}\n";
            }
        }
        if ($erreurs) {
            $this->arreter("Configuration invalide :\n  "
                . implode("\n  ", $erreurs));
        }
        if (!empty($o['brouillon'])) {
            $id = $this->grilles_tarifaires_model->creer_brouillon($config);
            $config = $this->grilles_tarifaires_model->charger($id);
            echo "Configuration $id enregistrée en brouillon.\n";
        }
        return $config;
    }

    /** Les tarifs et les achats dépendent de la section active */
    private function choisir_section($section) {
        foreach (get_object_vars($this) as $objet) {
            if ($objet instanceof Common_Model) {
                $objet->section_id = $section['id'];
                $objet->section = $section;
            }
        }
    }

    private function comparer_vol($config, $vol) {
        $module = $this->{$this->module[1]};
        $configurable = $this->facturation_configurable;
        if ($this->domaine === 'avion') {
            return $this->comparateur->comparer(
                function () use ($module, $vol) {
                    return $module->simuler_vol_avion($vol);
                },
                function () use ($configurable, $config, $vol) {
                    return $configurable->essayer_vol_avion($config, $vol);
                });
        }
        return $this->comparateur->comparer(
            function () use ($module, $vol) {
                return array_merge($module->simuler_vol_planeur($vol),
                    $this->achats_model->tickets_simules());
            },
            function () use ($configurable, $config, $vol) {
                return array_merge(
                    $configurable->essayer_vol_planeur($config, $vol),
                    $this->achats_model->tickets_simules());
            });
    }

    private function afficher($vol, $r) {
        echo $this->domaine === 'avion'
            ? "Écart, vol {$vol['vaid']} du {$vol['vadate']} :\n"
            : "Écart, vol {$vol['vpid']} du {$vol['vpdate']} :\n";
        foreach (array('ancien', 'nouveau') as $methode) {
            echo "  $methode :";
            if (is_string($r[$methode])) {
                echo " refusé, {$r[$methode]}\n";
                continue;
            }
            echo $r[$methode] ? "\n" : " rien\n";
            foreach ($r[$methode] as $a) {
                $a += array('produit' => 'ticket', 'prix' => 0);
                echo "    {$a['quantite']} x {$a['produit']} à {$a['prix']}"
                    . " pour {$a['pilote']} « {$a['description']} »\n";
            }
        }
    }

    private function arreter($message) {
        fwrite(STDERR, $message . "\n");
        exit(2);
    }
}
