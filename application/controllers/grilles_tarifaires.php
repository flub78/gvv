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
 * être trésorier de toutes celles qui ont ces vols, ou super-trésorier.
 * Seul l'administrateur charge une configuration depuis un fichier.
 *
 * @see doc/design_notes/configuration_facturation_design.md
 */
class Grilles_tarifaires extends MY_Controller {

    /** Domaine => sections concernées : colonne de la table sections */
    const DOMAINES = array('avion' => 'gestion_avions',
        'planeur' => 'gestion_planeurs');

    /** Point de départ d'un brouillon : module équivalent */
    const REPRISES = array('avion' => array('generique'),
        'planeur' => array('accabs', 'cpta', 'dac', 'ulm'));

    /** Champs du simulateur nommés comme une colonne ou un autre champ */
    const LIBELLES = array('vamacid' => 'ed_col_machine',
        'vacategorie' => 'ed_col_type_vol',
        'vadc' => 'ed_col_double_commande', 'vpdate' => 'sim_vadate',
        'vppilid' => 'sim_vapilid', 'vpmacid' => 'ed_col_machine',
        'vpcategorie' => 'ed_col_type_vol',
        'vpautonome' => 'ed_col_lancement', 'vpaltrem' => 'ed_col_hauteur',
        'vplieudeco' => 'ed_col_terrain',
        'vpdc' => 'ed_col_double_commande');

    /** Vols concernés par la demande en cours */
    private $domaine = 'avion';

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
    public function page($domaine = '') {
        $this->_choisir_domaine($domaine);
        $sections = $this->_sections();
        $en_vigueur = array();
        foreach ($sections as $id => $nom) {
            $config = $this->grilles_tarifaires_model->en_vigueur(
                $this->domaine, $id, date('Y-m-d'));
            $en_vigueur[] = array('section' => $nom, 'config' => $config);
        }
        $versions = $this->grilles_tarifaires_model->lister($this->domaine);
        foreach ($versions as &$version) {
            $version['modifiable'] = $this->_peut_modifier($version['club']);
        }
        unset($version);
        $this->_afficher('grilles_tarifaires/bs_liste', array(
            'domaine' => $this->domaine,
            'domaines' => array_keys(self::DOMAINES),
            'reprises' => self::REPRISES[$this->domaine],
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
        $this->_choisir_domaine($this->input->post('domaine'));
        $club = (string) $this->input->post('club');
        $cibles = $this->_cibles();
        if (!isset($cibles[$club])) {
            $this->_retour('danger', 'grilles_refus_droits');
            return;
        }
        $club = $club === '' ? NULL : (int) $club;
        $source = $this->input->post('source');
        if (in_array($source, self::REPRISES[$this->domaine], TRUE)) {
            $config = $this->_reprise($source, $club);
        } else {
            $domaine = $this->domaine;
            $config = $this->_config($source);
            if (!$config) {
                return;
            }
            if ($config['domaine'] !== $domaine) {
                $this->_retour('danger', 'grilles_inconnue');
                return;
            }
            $config['commentaire'] = sprintf(
                $this->lang->line('grilles_copie_de'), $config['version']);
        }
        $config['club'] = $club;
        $this->_creer_brouillon($config, 'grilles_brouillon_cree');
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
                $saisie, $this->_connus($config)),
                'avertissements' => $this->_avertissements($saisie));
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
        try {
            $enregistre = $this->grilles_tarifaires_model
                ->modifier_brouillon($id, $saisie, $empreinte);
        } catch (RuntimeException $e) {
            gvv_error($e->getMessage());
            $this->_editeur($saisie, $empreinte, array(
                $this->lang->line('grilles_echec')));
            return;
        }
        if (!$enregistre) {
            $actuel = $this->grilles_tarifaires_model->charger((int) $id);
            if ($actuel && $actuel['statut'] === 'brouillon') {
                $this->_editeur($saisie, $empreinte, array(
                    $this->lang->line('grilles_refus_simultane')));
            } else {
                $this->_retour('warning', 'grilles_refus_statut');
            }
            return;
        }
        if (!$this->input->post('activer')) {
            $this->_retour('success', 'grilles_enregistre', 'edit/' . $id);
            return;
        }
        try {
            $erreurs = $this->grilles_tarifaires_model->activer($id);
        } catch (RuntimeException $e) {
            $this->_echec($e, 'edit/' . $id);
            return;
        }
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
            try {
                $this->grilles_tarifaires_model->supprimer_brouillon($id);
            } catch (RuntimeException $e) {
                $this->_echec($e);
                return;
            }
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
            try {
                $this->grilles_tarifaires_model->archiver($id);
            } catch (RuntimeException $e) {
                $this->_echec($e);
                return;
            }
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
        csv_file('', $this->grilles_echange->exporter($config,
            $this->_connus($config), $this->_nom_section($config['club'])),
            TRUE, FALSE, sprintf('grilles_%s_v%d', $this->domaine,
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
        $connus = $this->_connus(array('domaine' => $this->domaine,
            'club' => $club));
        $lu = $this->grilles_echange->importer(
            file_get_contents($fichier['tmp_name']), $this->domaine,
            $connus);
        $config = array('club' => $club) + $lu['config'];
        $actuelle = $lu['erreurs'] ? NULL
            : $this->grilles_tarifaires_model->en_vigueur($this->domaine,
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
                    $connus),
        ));
    }

    /** Crée le brouillon montré par importer() */
    public function importer_confirmer() {
        $club = $this->_club_import();
        if ($club === FALSE) {
            return;
        }
        $saisie = $this->_saisie(array('domaine' => $this->domaine,
            'club' => $club));
        if (!$saisie) {
            $this->_retour('danger', 'grilles_refus_saisie');
            return;
        }
        $this->_creer_brouillon($saisie, 'grilles_importe');
    }

    // ------------------------------------------------------------------

    /** Enregistre un brouillon et l'ouvre dans l'éditeur */
    private function _creer_brouillon($config, $cle) {
        try {
            $id = $this->grilles_tarifaires_model->creer_brouillon($config);
        } catch (RuntimeException $e) {
            $this->_echec($e);
            return;
        }
        $this->_retour('success', $cle, 'edit/' . $id);
    }

    /** La base a refusé : rien n'est enregistré, et on le dit */
    private function _echec($exception, $page = 'page') {
        gvv_error($exception->getMessage());
        $this->_retour('danger', 'grilles_echec', $page);
    }

    /** Ce qui n'empêche pas d'activer, mais ferait refuser des vols */
    private function _avertissements($config) {
        $this->domaine = $config['domaine'];
        $textes = array();
        foreach ($this->grilles_tarifaires_model->produits_absents($config,
            $this->_sections()) as $section => $produits) {
            $textes[] = sprintf(
                $this->lang->line('grilles_produits_absents'), $section,
                implode(', ', $produits));
        }
        return $textes;
    }

    /** @return int|null|false section visée, FALSE si c'est refusé */
    private function _club_import() {
        $this->_choisir_domaine($this->input->post('domaine'));
        $club = (string) $this->input->post('club');
        if (!$this->user_has_role('club-admin')
            || !array_key_exists($club, $this->_cibles())) {
            $this->_retour('danger', 'grilles_refus_import');
            return FALSE;
        }
        return $club === '' ? NULL : (int) $club;
    }

    /** À défaut de demande valable, celui de la section affichée */
    private function _choisir_domaine($demande) {
        $this->domaine = 'avion';
        if (isset(self::DOMAINES[(string) $demande])) {
            $this->domaine = $demande;
            return;
        }
        $section = $this->sections_model->section();
        if ($section && empty($section['gestion_avions'])
            && !empty($section['gestion_planeurs'])) {
            $this->domaine = 'planeur';
        }
    }

    /** Grilles équivalentes à un module de facturation historique */
    private function _reprise($module, $club) {
        $this->load->library('Grilles_reprise');
        $connus = $this->grilles_tarifaires_model->connus($this->domaine,
            $club);
        // $module est l'un de ceux de REPRISES
        return $this->domaine === 'planeur'
            ? $this->grilles_reprise->{"planeur_$module"}($connus)
            : $this->grilles_reprise->avion_generique(
                $connus['produits']);
    }

    private function _nom_section($club) {
        return $club === NULL ? $this->lang->line('grilles_commune')
            : $this->sections_model->image($club);
    }

    /** Formulaire du simulateur et, s'il est envoyé, son résultat */
    private function _simulation($config, $section) {
        foreach (array('membres_model', 'avions_model', 'planeurs_model',
            'terrains_model', 'vols_avion_model', 'tarifs_model',
            'achats_model', 'tickets_model') as $modele) {
            $this->load->model($modele);
        }
        // Les tarifs cherchent la section dans le modèle de la page
        $this->gvv_model = $this->tarifs_model;
        $this->config->load('facturation');
        $connus = $this->_connus($config);
        $pilotes = $this->membres_model->section_pilots(0, TRUE, FALSE);
        $champs = $this->domaine === 'avion'
            ? $this->_champs_avion($connus, $pilotes)
            : $this->_champs_planeur($connus, $pilotes);
        if ($this->config->item('payeur_non_pilote')) {
            $champs['payeur'] = array('liste', '',
                array('' => '') + $pilotes);
            $champs['pourcentage'] = array('liste', 0,
                $this->config->item('partage')
                ? array(0 => '0 %', 50 => '50 %', 100 => '100 %')
                : array(0 => '0 %', 100 => '100 %'));
        }

        $libelles = array();
        foreach (array_keys($champs) as $champ) {
            $libelles[$champ] = $this->lang->line('grilles_'
                . (isset(self::LIBELLES[$champ]) ? self::LIBELLES[$champ]
                    : 'sim_' . $champ));
        }

        $data = array('champs' => $champs, 'pilotes' => $pilotes,
            'libelles' => $libelles,
            'saisie' => array_map(function ($champ) {
                return $champ[1];
            }, $champs), 'refus' => '', 'achats' => NULL,
            'tickets' => array(), 'appliquees' => array());
        if (!$this->input->post('simuler')) {
            return $data;
        }
        foreach (array_keys($champs) as $champ) {
            $data['saisie'][$champ] =
                trim((string) $this->input->post($champ));
        }
        $vol = $this->_vol_fictif($champs, $libelles, $data['saisie'],
            $data['refus']);
        if ($vol) {
            $vol += array('payeur' => '', 'pourcentage' => 0,
                'vaid' => 0, 'vpid' => 0, 'club' => $section['id']);
            $this->load->library('Facturation', '',
                'facturation_generique');
            $this->load->library('Facturation_configurable', '',
                'facturation_configurable');
            try {
                $data['appliquees'] = $this->facturation_configurable
                    ->lignes_appliquees($config, $vol);
                $data['achats'] = $this->facturation_configurable
                    ->{"essayer_vol_{$this->domaine}"}($config, $vol);
                foreach ($this->achats_model->tickets_simules() as $t) {
                    $data['tickets'][] = $t + array('nom' =>
                        $connus['noms_tickets'][$t['type']]);
                }
            } catch (Exception $e) {
                $data['refus'] = $e->getMessage();
            }
        }
        return $data;
    }

    /**
     * Champs du formulaire : nom => (type, valeur initiale, choix)
     */
    private function _champs_avion($connus, $pilotes) {
        return array(
            'vadate' => array('date', date('Y-m-d')),
            'vamacid' => array('obligatoire', '',
                $this->avions_model->selector_with_null(
                    array('actif' => 1))),
            'vapilid' => array('obligatoire', '',
                array('' => '') + $pilotes),
            'vacdeb' => array('nombre', '0,00'),
            'vaduree' => array('nombre', '1,00'),
            'vacategorie' => array('liste', 0, $connus['types_vol']),
            'vadc' => array('case', ''),
        );
    }

    private function _champs_planeur($connus, $pilotes) {
        $lancements = array();
        foreach (Grilles_validation::LANCEMENTS as $l) {
            $lancements[$l] = $this->lang->line(
                'grilles_erreur_nom_lancement_' . $l);
        }
        return array(
            'vpdate' => array('date', date('Y-m-d')),
            'vpmacid' => array('obligatoire', '',
                $this->planeurs_model->selector_with_null(
                    array('actif' => 1), TRUE)),
            'vppilid' => array('obligatoire', '',
                array('' => '') + $pilotes),
            'vpcdeb' => array('heure', '14:00'),
            'vpduree' => array('duree', '1:00'),
            'vpcategorie' => array('liste', 0, $connus['types_vol']),
            'vpautonome' => array('liste', REM, $lancements),
            'vpaltrem' => array('entier', '500'),
            'vplieudeco' => array('liste', '',
                $this->terrains_model->selector_with_null()),
            'tempmoteur' => array('nombre', '0,00'),
            'pilote_remorqueur' => array('liste', '',
                array('' => '') + $pilotes),
            'vpdc' => array('case', ''),
        );
    }

    /**
     * Vol au format de la base
     *
     * @param string $refus motif, si la saisie est invalide
     * @return array|null
     */
    private function _vol_fictif($champs, $libelles, $saisie,
        &$refus) {
        $vol = array();
        foreach ($champs as $nom => $champ) {
            $valeur = $this->_valeur($champ, $saisie[$nom]);
            if ($valeur === NULL) {
                $refus = sprintf($this->lang->line('grilles_sim_invalide'),
                    $libelles[$nom],
                    $this->lang->line('grilles_sim_type_' . $champ[0]));
                return NULL;
            }
            $vol[$nom] = $valeur;
        }
        return $vol;
    }

    /** @return mixed valeur au format de la base, NULL si invalide */
    private function _valeur($champ, $texte) {
        switch ($champ[0]) {
            case 'case':
                return $texte === '' ? 0 : 1;
            case 'date':
                $date = DateTime::createFromFormat('!Y-m-d', $texte);
                return $date && $date->format('Y-m-d') === $texte
                    ? $texte : NULL;
            case 'nombre':
                $nombre = str_replace(',', '.', $texte);
                return preg_match('/^\d{1,6}(\.\d{1,2})?$/D', $nombre)
                    ? number_format((float) $nombre, 2, '.', '') : NULL;
            case 'entier':
                return preg_match('/^\d{1,5}$/D', $texte)
                    ? (int) $texte : NULL;
            case 'heure':
            case 'duree':
                if (!preg_match('/^(\d{1,2})[:h]([0-5]\d)$/D', $texte, $m)
                    || $m[1] > 23) {
                    return NULL;
                }
                // Une heure est enregistrée 14.05, une durée en minutes
                return $champ[0] === 'heure' ? "$m[1].$m[2]"
                    : (string) ($m[1] * 60 + $m[2]);
            case 'obligatoire':
                return $texte !== '' && isset($champ[2][$texte])
                    ? $texte : NULL;
            default:
                return isset($champ[2][$texte]) ? $texte : NULL;
        }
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
        if (!$config || !isset(self::DOMAINES[$config['domaine']])) {
            $this->_retour('danger', 'grilles_inconnue');
            return NULL;
        }
        $this->domaine = $config['domaine'];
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

    /** Sections qui ont ces vols : identifiant => nom */
    private function _sections() {
        $sections = $this->db->where(self::DOMAINES[$this->domaine], 1)
            ->order_by('ordre_affichage')->order_by('nom')
            ->get('sections')->result_array();
        return array_column($sections, 'nom', 'id');
    }

    /** Destinations où l'utilisateur peut créer une version */
    private function _cibles() {
        $cibles = array('' => $this->lang->line('grilles_commune'))
            + $this->_sections();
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
            ? array_keys($this->_sections()) : array($club);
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
        redirect('grilles_tarifaires/' . ($page === 'page'
            ? 'page/' . $this->domaine : $page));
    }
}
