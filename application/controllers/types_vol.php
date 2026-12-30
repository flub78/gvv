<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

/**
 * Types de vol avion et planeur (CU4, EF13, EF14), gérés par le trésorier.
 *
 * @see doc/design_notes/configuration_facturation_design.md (§3.4)
 */
class Types_vol extends MY_Controller {

    protected $post_only_methods = array('enregistrer', 'supprimer');

    function __construct() {
        parent::__construct();
        if (!$this->dx_auth->is_logged_in()) {
            redirect('auth/login');
            return;
        }
        if (!$this->user_has_role('tresorier')
            && !$this->user_has_role('super-tresorier')) {
            $this->dx_auth->deny_access();
            return;
        }
        $this->lang->load('types_vol');
        $this->lang->load('grilles');
        $this->lang->load('tableaux_de_bord');
        $this->load->vars(array(
            'nav_back_url' => 'welcome/section/treasurer',
            'nav_back_label' => $this->lang->line('db_section_treasury'),
        ));
    }

    public function index() {
        $this->page();
    }

    public function page() {
        $domaines = array();
        foreach (array_keys(Types_vol_model::VOLS) as $domaine) {
            $types = $this->types_vol_model->lister($domaine);
            foreach ($types as &$type) {
                $type['systeme'] = $this->types_vol_model
                    ->est_systeme($type);
            }
            unset($type);
            $domaines[$domaine] = $types;
        }
        $this->_afficher('types_vol/bs_liste',
            array('domaines' => $domaines));
    }

    public function create($domaine = 'avion') {
        if (!isset(Types_vol_model::VOLS[$domaine])) {
            $this->_retour('danger', 'inconnu');
            return;
        }
        $this->_formulaire(array('id' => 0, 'domaine' => $domaine,
            'nom' => '', 'abrege' => '', 'actif' => 1));
    }

    public function edit($id = 0) {
        $type = $this->_type($id);
        if ($type) {
            $this->_formulaire($type);
        }
    }

    public function enregistrer($id = 0) {
        if ($id) {
            $type = $this->_type($id);
            if (!$type) {
                return;
            }
        } else {
            $type = array('id' => 0,
                'domaine' => (string) $this->input->post('domaine'));
            if (!isset(Types_vol_model::VOLS[$type['domaine']])) {
                $this->_retour('danger', 'inconnu');
                return;
            }
        }
        $saisie = array(
            'nom' => trim((string) $this->input->post('nom')),
            'abrege' => trim((string) $this->input->post('abrege')),
            'actif' => $this->input->post('actif') ? 1 : 0,
        );
        $erreur = $this->_erreur($saisie, $type);
        if ($erreur) {
            $this->_formulaire($saisie + $type, $erreur);
            return;
        }
        try {
            if ($id) {
                $this->types_vol_model->modifier($id, $saisie);
            } else {
                $this->types_vol_model->creer($type['domaine'], $saisie);
            }
        } catch (RuntimeException $e) {
            gvv_error($e->getMessage());
            $this->_formulaire($saisie + $type, 'echec');
            return;
        }
        $this->_retour('success', 'enregistre', $saisie['nom']);
    }

    public function supprimer($id = 0) {
        $type = $this->_type($id);
        if (!$type) {
            return;
        }
        if ($this->types_vol_model->est_systeme($type)) {
            $this->_retour('danger', 'refus_systeme', $type['nom']);
            return;
        }
        $utilise = $this->types_vol_model->utilisations($type);
        $ou = array();
        if ($utilise['vols']) {
            $ou[] = sprintf($this->lang->line('types_vol_dans_vols'),
                $utilise['vols']);
        }
        if ($utilise['versions']) {
            $ou[] = sprintf($this->lang->line('types_vol_dans_grilles'),
                implode(', ', $utilise['versions']));
        }
        if ($ou) {
            $this->_retour('danger', 'refus_utilise', $type['nom'],
                implode(' ; ', $ou));
            return;
        }
        try {
            $this->types_vol_model->supprimer($id);
        } catch (RuntimeException $e) {
            gvv_error($e->getMessage());
            $this->_retour('danger', 'echec');
            return;
        }
        $this->_retour('success', 'supprime', $type['nom']);
    }

    // ------------------------------------------------------------------

    private function _erreur($saisie, $type) {
        $trop_long = mb_strlen($saisie['nom'], 'UTF-8') > 64
            || mb_strlen($saisie['abrege'], 'UTF-8') > 10;
        if ($saisie['nom'] === '' || $saisie['abrege'] === ''
            || $trop_long) {
            return 'erreur_nom';
        }
        if ($this->types_vol_model->nom_pris($type['domaine'],
            $saisie['nom'], $type['id'])) {
            return 'erreur_pris';
        }
        // Le type standard est la valeur par défaut d'un vol
        if (!$saisie['actif'] && $type['id']
            && (int) $type['numero'] === STANDARD) {
            return 'erreur_standard';
        }
        return '';
    }

    private function _formulaire($type, $erreur = '') {
        $this->_afficher('types_vol/bs_formulaire',
            array('type' => $type, 'erreur' => $erreur));
    }

    private function _afficher($vue, $data) {
        $data['compte_rendu'] = $this->session->flashdata('types_vol');
        $this->load->view('bs_header', $data);
        $this->load->view('bs_menu');
        $this->load->view('bs_banner');
        $this->load->view($vue, $data);
        $this->load->view('bs_footer');
    }

    private function _type($id) {
        $type = ctype_digit((string) $id)
            ? $this->types_vol_model->lire((int) $id) : NULL;
        if (!$type) {
            $this->_retour('danger', 'inconnu');
            return NULL;
        }
        return $type;
    }

    private function _retour($alerte, $cle, $nom = '', $detail = '') {
        $this->session->set_flashdata('types_vol', array('type' => $alerte,
            'texte' => sprintf($this->lang->line('types_vol_' . $cle),
                $nom, $detail)));
        redirect('types_vol/page');
    }
}
