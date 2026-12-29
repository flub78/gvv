<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

/**
 * Comparaison de la facturation configurable avec un module historique, en
 * ligne de commande par bin/gvv_facturation_comparer.php (voir ce script
 * pour les options). Refusé depuis le web.
 */
class Facturation_cli extends CI_Controller {

    function __construct() {
        parent::__construct();
        if (!$this->input->is_cli_request()) {
            show_404();
        }
        $this->load->helper('validation');
        $this->load->model('vols_avion_model', 'gvv_model');
        foreach (array('vols_avion_model', 'avions_model', 'tarifs_model',
            'achats_model', 'sections_model', 'grilles_tarifaires_model')
            as $modele) {
            $this->load->model($modele);
        }
        $this->lang->load('grilles');
        foreach (array('Facturation' => 'facturation_generique',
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
        $config = $this->configuration($o);
        $debut = microtime(TRUE);

        $total = $this->compteurs();
        $refus = array();
        foreach ($this->sections_model->section_list() as $section) {
            $this->choisir_section($section);
            $compte = $this->compteurs();
            $vols = $this->db->where('club', $section['id'])
                ->order_by('vadate')->order_by('vaid')
                ->get('volsa')->result_array();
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

        $oublies = $this->db->count_all('volsa') - $total['vols'];
        if ($oublies) {
            echo "$oublies vols sans section connue, non comparés.\n";
        }
        exit($total['ecarts'] || $total['refuses'] || $oublies ? 1 : 0);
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
                array('vadate' => date('Y-m-d')) + $vol);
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
            if (!$config || $config['domaine'] !== 'avion') {
                $this->arreter("Configuration avion {$o['config']}"
                    . " introuvable.");
            }
        } else {
            $connus = $this->grilles_tarifaires_model->connus('avion', NULL);
            $config = $this->grilles_reprise->avion_generique(
                $connus['produits']);
        }
        $erreurs = $this->grilles_validation->erreurs($config,
            $this->grilles_tarifaires_model->connus('avion',
                $config['club']));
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
        return $this->comparateur->comparer(
            function () use ($vol) {
                return $this->facturation_generique->simuler_vol_avion($vol);
            },
            function () use ($config, $vol) {
                return $this->facturation_configurable->essayer_vol_avion(
                    $config, $vol);
            });
    }

    private function afficher($vol, $r) {
        echo "Écart, vol {$vol['vaid']} du {$vol['vadate']} :\n";
        foreach (array('ancien', 'nouveau') as $methode) {
            echo "  $methode :";
            if (is_string($r[$methode])) {
                echo " refusé, {$r[$methode]}\n";
                continue;
            }
            echo $r[$methode] ? "\n" : " rien\n";
            foreach ($r[$methode] as $a) {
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
