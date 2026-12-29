<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

/**
 * Grilles tarifaires de la facturation configurable : versions, éditeur et
 * activation.
 *
 * Les grilles ne sont pas un enregistrement simple (une version contient des
 * lignes et leurs critères) : l'éditeur n'utilise donc pas les formulaires
 * générés par gvvmetadata.
 *
 * Droits (ENF2) : le trésorier d'une section gère les grilles de cette
 * section. Les grilles communes s'appliquent aux autres sections : il faut
 * être trésorier de toutes celles qui ont des avions, ou super-trésorier.
 *
 * @see doc/design_notes/configuration_facturation_design.md
 */
class Grilles_tarifaires extends MY_Controller {

    const DOMAINE = 'avion';

    protected $post_only_methods = array('creer', 'controler',
        'enregistrer', 'supprimer', 'archiver');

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
        $this->lang->load('grilles');
        $this->lang->load('tableaux_de_bord');
        $this->load->helper('validation');
        $this->load->model('grilles_tarifaires_model');
        $this->load->model('sections_model');
        $this->load->library('Grilles_validation');
        $this->load->vars(array(
            'nav_back_url' => 'welcome/section/treasurer',
            'nav_back_label' => $this->lang->line('db_section_treasury'),
        ));
    }

    public function index() {
        $this->page();
    }

    /** Versions, et grilles appliquées aujourd'hui à chaque section */
    public function page() {
        $sections = $this->_sections_avion();
        $en_vigueur = array();
        foreach ($sections as $id => $nom) {
            $config = $this->grilles_tarifaires_model->en_vigueur(
                self::DOMAINE, $id, date('Y-m-d'));
            $en_vigueur[] = array('section' => $nom, 'config' => $config);
        }
        $versions = $this->grilles_tarifaires_model->lister(self::DOMAINE);
        foreach ($versions as &$version) {
            $version['modifiable'] = $this->_peut_modifier($version['club']);
        }
        unset($version);
        $this->_afficher('grilles_tarifaires/bs_liste', array(
            'en_vigueur' => $en_vigueur,
            'versions' => $versions,
            'cibles' => $this->_cibles(),
            'module_actif' =>
                $this->config->item('club') === 'configurable',
        ));
    }

    /**
     * Crée un brouillon, équivalent au module générique ou copie d'une
     * version existante (c'est ainsi qu'on restaure une ancienne version)
     */
    public function creer() {
        $club = (string) $this->input->post('club');
        $cibles = $this->_cibles();
        if (!isset($cibles[$club])) {
            $this->_retour('danger', 'grilles_refus_droits');
            return;
        }
        $club = $club === '' ? NULL : (int) $club;
        $source = $this->input->post('source');
        if ($source === 'generique') {
            $this->load->library('Grilles_reprise');
            $connus = $this->grilles_tarifaires_model->connus(self::DOMAINE,
                $club);
            $config = $this->grilles_reprise->avion_generique(
                $connus['produits']);
        } else {
            $config = $this->_config($source);
            if (!$config) {
                return;
            }
            $config['commentaire'] = sprintf(
                $this->lang->line('grilles_copie_de'), $config['version']);
        }
        $config['club'] = $club;
        $id = $this->grilles_tarifaires_model->creer_brouillon($config);
        $this->_retour('success', 'grilles_brouillon_cree', 'edit/' . $id);
    }

    /** Éditeur d'un brouillon, consultation d'une autre version */
    public function edit($id = 0) {
        $config = $this->_config($id);
        if ($config) {
            $this->_editeur($config,
                $this->grilles_tarifaires_model->empreinte($config));
        }
    }

    /** Contrôle des lignes pendant la saisie (JSON), sans rien enregistrer */
    public function controler($id = 0) {
        $config = $this->grilles_tarifaires_model->charger((int) $id);
        $saisie = $config ? $this->_saisie($config) : NULL;
        if ($saisie) {
            $reponse = array('erreurs' => $this->grilles_validation->details(
                $saisie, $this->_connus($config)));
        } else {
            $reponse = array('refus' => $this->lang->line($config
                ? 'grilles_refus_saisie' : 'grilles_inconnue'));
        }
        $this->output->set_content_type('application/json')
            ->set_output(json_encode($reponse));
    }

    /** Enregistre un brouillon, et l'active si c'est demandé */
    public function enregistrer($id = 0) {
        $config = $this->_config($id);
        if (!$config || !$this->_exiger_brouillon($config)) {
            return;
        }
        $empreinte = (string) $this->input->post('empreinte');
        $saisie = $this->_saisie($config);
        if (!$saisie) {
            $this->_editeur($config, $empreinte, array(
                $this->lang->line('grilles_refus_saisie')));
            return;
        }
        if ($empreinte
            !== $this->grilles_tarifaires_model->empreinte($config)) {
            $this->_editeur($saisie, $empreinte, array(
                $this->lang->line('grilles_refus_simultane')));
            return;
        }

        if (!$this->grilles_tarifaires_model->modifier_brouillon($id,
            $saisie)) {
            $this->_retour('warning', 'grilles_refus_statut');
            return;
        }
        if (!$this->input->post('activer')) {
            $this->_retour('success', 'grilles_enregistre', 'edit/' . $id);
            return;
        }
        $erreurs = $this->grilles_tarifaires_model->activer($id);
        if ($erreurs) {
            // Le détail est affiché par l'éditeur, qui contrôle la grille
            $this->_retour('warning', 'grilles_non_active', 'edit/' . $id);
            return;
        }
        $this->_retour('success', 'grilles_active');
    }

    public function supprimer($id = 0) {
        $config = $this->_config($id);
        if ($config && $this->_exiger_brouillon($config)) {
            $this->grilles_tarifaires_model->supprimer_brouillon($id);
            $this->_retour('success', 'grilles_supprime');
        }
    }

    public function archiver($id = 0) {
        $config = $this->_config($id);
        if (!$config) {
            return;
        }
        if (!$this->_peut_modifier($config['club'])) {
            $this->_retour('danger', 'grilles_refus_droits');
        } elseif ($config['statut'] !== 'active') {
            $this->_retour('warning', 'grilles_refus_statut');
        } else {
            $this->grilles_tarifaires_model->archiver($id);
            $this->_retour('success', 'grilles_archive');
        }
    }

    // ------------------------------------------------------------------

    private function _afficher($vue, $data) {
        $data['compte_rendu'] = $this->session->flashdata('grilles');
        $this->load->view('bs_header', $data);
        $this->load->view('bs_menu');
        $this->load->view('bs_banner');
        $this->load->view($vue, $data);
        $this->load->view('bs_footer');
    }

    private function _editeur($config, $empreinte, $erreurs = array()) {
        $connus = $this->_connus($config);
        $this->_afficher('grilles_tarifaires/bs_editeur', array(
            'grille' => $config,
            'empreinte' => $empreinte,
            'erreurs' => $erreurs,
            'modifiable' => $config['statut'] === 'brouillon'
                && $this->_peut_modifier($config['club']),
            'section' => $config['club'] === NULL
                ? $this->lang->line('grilles_commune')
                : $this->sections_model->image($config['club']),
            'connus' => $connus,
        ));
    }

    /** Configuration demandée ; à défaut, retour à la liste */
    private function _config($id) {
        $config = ctype_digit((string) $id)
            ? $this->grilles_tarifaires_model->charger((int) $id) : NULL;
        if (!$config || $config['domaine'] !== self::DOMAINE) {
            $this->_retour('danger', 'grilles_inconnue');
            return NULL;
        }
        return $config;
    }

    private function _exiger_brouillon($config) {
        if (!$this->_peut_modifier($config['club'])) {
            $this->_retour('danger', 'grilles_refus_droits');
            return FALSE;
        }
        if ($config['statut'] !== 'brouillon') {
            $this->_retour('warning', 'grilles_refus_statut');
            return FALSE;
        }
        return TRUE;
    }

    /** Configuration telle que saisie, NULL si la saisie est illisible */
    private function _saisie($config) {
        $lignes = Grilles_vocabulaire::lire_lignes($config['domaine'],
            json_decode((string) $this->input->post('lignes'), TRUE));
        $date = DateTime::createFromFormat('!Y-m-d',
            (string) $this->input->post('date_effet'));
        $commentaire = trim((string) $this->input->post('commentaire'));
        if ($lignes === NULL || !$date
            || $date->format('Y-m-d') !== $this->input->post('date_effet')
            || mb_strlen($commentaire, 'UTF-8') > 255) {
            return NULL;
        }
        return array(
            'date_effet' => $date->format('Y-m-d'),
            'commentaire' => $commentaire,
            'lignes' => $lignes,
        ) + $config;
    }

    private function _connus($config) {
        return $this->grilles_tarifaires_model->connus($config['domaine'],
            $config['club']);
    }

    /** Sections qui ont des avions ou des ULM : identifiant => nom */
    private function _sections_avion() {
        $sections = $this->db->where('gestion_avions', 1)
            ->order_by('ordre_affichage')->order_by('nom')
            ->get('sections')->result_array();
        return array_column($sections, 'nom', 'id');
    }

    /** Destinations où l'utilisateur peut créer une version */
    private function _cibles() {
        $cibles = array('' => $this->lang->line('grilles_commune'))
            + $this->_sections_avion();
        foreach (array_keys($cibles) as $club) {
            if (!$this->_peut_modifier($club === '' ? NULL : $club)) {
                unset($cibles[$club]);
            }
        }
        return $cibles;
    }

    private function _peut_modifier($club) {
        if ($this->user_has_role('super-tresorier')) {
            return TRUE;
        }
        $sections = $club === NULL
            ? array_keys($this->_sections_avion()) : array($club);
        foreach ($sections as $section) {
            if (!$this->gvv_authorization->has_role($this->user_id,
                'tresorier', (int) $section)) {
                return FALSE;
            }
        }
        return count($sections) > 0;
    }

    /** Compte rendu d'une action, affiché sur la page suivante */
    private function _retour($type, $cle, $page = 'page') {
        $this->session->set_flashdata('grilles',
            array('type' => $type, 'cle' => $cle));
        redirect('grilles_tarifaires/' . $page);
    }
}
