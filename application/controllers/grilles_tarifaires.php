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
 * Seul l'administrateur charge une configuration depuis un fichier.
 *
 * @see doc/design_notes/configuration_facturation_design.md
 */
class Grilles_tarifaires extends MY_Controller {

    const DOMAINE = 'avion';

    protected $post_only_methods = array('creer', 'controler',
        'enregistrer', 'supprimer', 'archiver', 'importer',
        'importer_confirmer');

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
            'peut_importer' => $this->user_has_role('club-admin'),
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

    /** Essaie une version, même en brouillon, sur un vol fictif (CU2) */
    public function simulateur($id = 0) {
        $config = $this->_config($id);
        if (!$config) {
            return;
        }
        $section = $this->sections_model->section();
        $possible = $section && ($config['club'] === NULL
            || (int) $config['club'] === (int) $section['id']);
        $data = array(
            'grille' => $config,
            'section' => $this->_nom_section($config['club']),
            'possible' => $possible,
        );
        if ($possible) {
            $data += $this->_simulation($config, $section);
        }
        $this->_afficher('grilles_tarifaires/bs_simulateur', $data);
    }

    /** Fichier CSV d'une version, modifiable dans un tableur (EF16) */
    public function exporter($id = 0) {
        $config = $this->_config($id);
        if (!$config) {
            return;
        }
        $this->load->library('Grilles_echange');
        $this->load->helper('csv');
        $connus = $this->_connus($config);
        csv_file('', $this->grilles_echange->exporter($config,
            $connus['types_vol'], $this->_nom_section($config['club'])),
            TRUE, FALSE, sprintf('grilles_%s_v%d', self::DOMAINE,
            $config['version']));
    }

    /** Lit un fichier et montre ce qu'il changerait, sans rien écrire */
    public function importer() {
        $club = $this->_club_import();
        if ($club === FALSE) {
            return;
        }
        $fichier = isset($_FILES['fichier']) ? $_FILES['fichier'] : NULL;
        $this->load->library('Grilles_echange');
        if (!$fichier || $fichier['error'] !== UPLOAD_ERR_OK
            || $fichier['size'] > Grilles_echange::TAILLE_MAX
            || !is_uploaded_file($fichier['tmp_name'])) {
            $this->_retour('danger', 'grilles_echange_fichier');
            return;
        }
        $connus = $this->_connus(array('domaine' => self::DOMAINE,
            'club' => $club));
        $lu = $this->grilles_echange->importer(
            file_get_contents($fichier['tmp_name']), self::DOMAINE,
            $connus['types_vol']);
        $config = array('club' => $club) + $lu['config'];
        $actuelle = $lu['erreurs'] ? NULL
            : $this->grilles_tarifaires_model->en_vigueur(self::DOMAINE,
                (int) $club, $config['date_effet']);
        $this->_afficher('grilles_tarifaires/bs_import', array(
            'fichier' => $fichier['name'],
            'grille' => $config,
            'section' => $this->_nom_section($club),
            'erreurs' => $lu['erreurs'],
            'a_corriger' => $lu['erreurs'] ? array()
                : $this->grilles_validation->erreurs($config, $connus),
            'actuelle' => $actuelle,
            'differences' => $lu['erreurs'] ? array()
                : $this->grilles_echange->differences($actuelle, $config,
                    $connus['types_vol']),
        ));
    }

    /** Crée le brouillon montré par importer() */
    public function importer_confirmer() {
        $club = $this->_club_import();
        if ($club === FALSE) {
            return;
        }
        $saisie = $this->_saisie(array('domaine' => self::DOMAINE,
            'club' => $club));
        if (!$saisie) {
            $this->_retour('danger', 'grilles_refus_saisie');
            return;
        }
        $id = $this->grilles_tarifaires_model->creer_brouillon($saisie);
        $this->_retour('success', 'grilles_importe', 'edit/' . $id);
    }

    // ------------------------------------------------------------------

    /** @return int|null|false section visée, FALSE si c'est refusé */
    private function _club_import() {
        $club = (string) $this->input->post('club');
        if (!$this->user_has_role('club-admin')
            || !array_key_exists($club, $this->_cibles())) {
            $this->_retour('danger', 'grilles_refus_import');
            return FALSE;
        }
        return $club === '' ? NULL : (int) $club;
    }

    private function _nom_section($club) {
        return $club === NULL ? $this->lang->line('grilles_commune')
            : $this->sections_model->image($club);
    }

    /** Formulaire du simulateur et, s'il est envoyé, son résultat */
    private function _simulation($config, $section) {
        foreach (array('membres_model', 'avions_model', 'vols_avion_model',
            'tarifs_model', 'achats_model') as $modele) {
            $this->load->model($modele);
        }
        // Les tarifs cherchent la section dans le modèle de la page
        $this->gvv_model = $this->tarifs_model;
        $this->config->load('facturation');
        $partage = $this->config->item('partage');
        $connus = $this->_connus($config);
        $choix = array(
            'vamacid' => $this->avions_model->selector_with_null(
                array('actif' => 1)),
            'vapilid' => $this->membres_model->section_pilots(0, TRUE,
                FALSE),
            'vacategorie' => $connus['types_vol'],
            'pourcentage' => $partage
                ? array(0 => '0 %', 50 => '50 %', 100 => '100 %')
                : array(0 => '0 %', 100 => '100 %'),
        );
        $choix['payeur'] = $this->config->item('payeur_non_pilote')
            ? array('' => '') + $choix['vapilid'] : array('' => '');

        $vol = array('vadate' => date('Y-m-d'), 'vamacid' => '',
            'vapilid' => '', 'vacategorie' => 0, 'vadc' => 0,
            'vacdeb' => '0.00', 'vaduree' => '1.00', 'payeur' => '',
            'pourcentage' => 0, 'vaid' => 0, 'club' => $section['id']);
        $data = array('choix' => $choix, 'refus' => '', 'achats' => NULL,
            'appliquees' => array());
        if ($this->input->post('simuler')) {
            foreach (array_keys($vol) as $champ) {
                if (!in_array($champ, array('vaid', 'club'), TRUE)) {
                    $vol[$champ] = trim((string) $this->input->post($champ));
                }
            }
            $data['refus'] = $this->_vol_invalide($vol, $choix);
            if ($data['refus'] === '') {
                $this->load->library('Facturation', '',
                    'facturation_generique');
                $this->load->library('Facturation_configurable', '',
                    'facturation_configurable');
                try {
                    $data['appliquees'] = $this->facturation_configurable
                        ->lignes_appliquees($config, $vol);
                    $data['achats'] = $this->facturation_configurable
                        ->essayer_vol_avion($config, $vol);
                } catch (Exception $e) {
                    $data['refus'] = $e->getMessage();
                }
            }
        }
        $data['vol'] = $vol;
        return $data;
    }

    /** Met le vol au format de la base ; motif du refus s'il est invalide */
    private function _vol_invalide(&$vol, $choix) {
        $date = DateTime::createFromFormat('!Y-m-d', $vol['vadate']);
        foreach (array('vacdeb', 'vaduree') as $champ) {
            $nombre = str_replace(',', '.', $vol[$champ]);
            if (!preg_match('/^\d{1,6}(\.\d{1,2})?$/', $nombre)) {
                return $this->lang->line('grilles_sim_nombre');
            }
            $vol[$champ] = number_format((float) $nombre, 2, '.', '');
        }
        foreach ($choix as $champ => $valeurs) {
            if (!isset($valeurs[$vol[$champ]])) {
                return $this->lang->line('grilles_sim_incomplet');
            }
        }
        if (!$date || $date->format('Y-m-d') !== $vol['vadate']
            || $vol['vamacid'] === '' || $vol['vapilid'] === '') {
            return $this->lang->line('grilles_sim_incomplet');
        }
        $vol['vadc'] = $vol['vadc'] === '' ? 0 : 1;
        return '';
    }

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
            'section' => $this->_nom_section($config['club']),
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
