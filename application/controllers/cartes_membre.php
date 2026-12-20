<?php
if (!defined('BASEPATH')) exit('No direct script access allowed');

/**
 * Contrôleur — Impression des cartes de membre
 *
 * Actions :
 *   index()          → redirige vers lot()
 *   lot()            → écran de sélection du lot (GET) / redirection PDF (POST)
 *   lot_pdf()        → génère et envoie le PDF recto/verso en lot
 *   config()         → gestion des fonds recto/verso par année (upload)
 */
class Cartes_membre extends MY_Controller {

    protected $controller = 'cartes_membre';

    public function __construct() {
        parent::__construct();

        if (!$this->dx_auth->is_logged_in()) {
            redirect('auth/login');
        }

        // carte() is accessible to any logged-in member; all other actions require admin privileges.
        $method = $this->router->fetch_method();
        if ($method !== 'carte') {
            $this->dx_auth->check_uri_permissions();
        }

        $this->load->model('cartes_membre_model');
        $this->lang->load('gvv');

        // Bouton retour par défaut → Administration du club (sauf carte individuelle)
        $this->lang->load('tableaux_de_bord');
        $this->load->vars([
            'nav_back_url'   => $this->session->userdata('nav_from_url')   ?: 'welcome/section/admin_club',
            'nav_back_label' => $this->session->userdata('nav_from_label') ?: $this->lang->line('db_section_admin_club'),
        ]);
    }

    /** Redirige vers la page de génération (onglets lot + individuelle). */
    public function index() {
        redirect(controller_url('cartes_membre/generation'));
    }

    /**
     * Génère ou affiche le formulaire pour une carte individuelle.
     *
     * GET sans $year  : affiche le formulaire de sélection d'année.
     * GET avec $year  : génère le PDF et l'envoie au navigateur.
     *
     * Accès membre    : limité à sa propre carte, uniquement pour les années cotisées.
     * Accès admin     : tout membre, toute année.
     *
     * @param string|null $mlogin  Login du membre (admin uniquement depuis l'URL).
     * @param int|null    $year    Année de la carte.
     */
    public function carte($mlogin = null, $year = null) {
        // La carte individuelle est accessible depuis Mon espace personnel
        $this->load->vars([
            'nav_back_url'   => $this->session->userdata('nav_from_url')   ?: 'welcome/section/user',
            'nav_back_label' => $this->session->userdata('nav_from_label') ?: $this->lang->line('db_section_personal'),
        ]);

        $current_user = $this->dx_auth->get_username();
        $is_admin     = has_role('ca');

        // Non-admin : accès limité à sa propre carte.
        if (!$is_admin) {
            $mlogin = $current_user;
        }

        // Lire année depuis GET si pas dans l'URL.
        if (empty($year)) {
            $year = (int)($this->input->get('year') ?: 0) ?: null;
        } else {
            $year = (int)$year;
        }

        // Admin sans login : lire depuis GET ou afficher formulaire de sélection.
        if ($is_admin && empty($mlogin)) {
            $mlogin = $this->input->get('mlogin') ?: null;
        }

        // --- Génération PDF ---
        if (!empty($mlogin) && !empty($year)) {
            $membre = $this->cartes_membre_model->get_membre($mlogin);
            if (!$membre) {
                show_error($this->lang->line('gvv_error_not_found'), 404);
                return;
            }

            // Membre : vérifier la cotisation pour l'année demandée.
            if (!$is_admin) {
                $years_cotisation = $this->cartes_membre_model->get_years_with_cotisation($mlogin);
                if (!in_array((int)$year, array_map('intval', $years_cotisation))) {
                    show_error($this->lang->line('gvv_cartes_membre_no_cotisation_year'), 403);
                    return;
                }
            }

            $fond_recto = $this->cartes_membre_model->get_fond_path($year, 'recto');
            $fond_verso = $this->cartes_membre_model->get_fond_path($year, 'verso');
            $layout     = $this->cartes_membre_model->get_layout($year);
            $nom_club   = $this->config->item('nom_club') ?: 'GVV';

            $membre['annee']        = $year;
            $membre['photo_path']   = $this->cartes_membre_model->get_photo_path($membre['photo'] ?? null);
            $membre['nom_club']     = $nom_club;
            $membre['numero_carte'] = 1;

            require_once(APPPATH . 'libraries/Cartes_membre_pdf.php');
            $pdf = new Cartes_membre_pdf();
            $pdf->generate_individuelle($membre, $layout, $fond_recto, $fond_verso);
            $filename = 'carte_' . preg_replace('/[^a-z0-9_-]/i', '_', $mlogin) . '_' . $year . '.pdf';
            $pdf->Output($filename, 'I');
            return;
        }

        // --- Formulaire de sélection ---
        $membre = !empty($mlogin) ? $this->cartes_membre_model->get_membre($mlogin) : null;

        if ($is_admin) {
            $years   = range((int)date('Y') + 1, 2010);
            $membres = $this->cartes_membre_model->get_all_membres_actifs();
        } else {
            $years   = $this->cartes_membre_model->get_years_with_cotisation($mlogin);
            $membres = array();
        }

        $year_default = !empty($years) ? $years[0] : (int)date('Y');

        $data = array(
            'controller' => $this->controller,
            'mlogin'     => $mlogin,
            'membre'     => $membre,
            'years'      => $years,
            'year'       => $year_default,
            'is_admin'   => $is_admin,
            'membres'    => $membres,
        );

        load_last_view('cartes_membre/bs_carte', $data);
    }

    /**
     * Page de génération des cartes de membre — deux onglets :
     *   - "En lot"        : sélection d'un lot de membres et génération PDF groupé.
     *   - "Individuelle"  : génération de la carte d'un membre unique (admin).
     *
     * GET  : affiche la page avec l'onglet actif indiqué par ?tab=lot|individuelle.
     * POST : traite la soumission du formulaire lot et redirige vers lot_pdf.
     */
    public function generation() {
        if (!has_role('ca')) {
            show_error($this->lang->line('gvv_error_not_authorized'), 403);
        }

        $year = (int)($this->input->get('year') ?: $this->input->post('year') ?: date('Y'));

        // Onglet actif (persisté dans l'URL via GET ?tab=...)
        $active_tab = $this->input->get('tab') ?: 'lot';
        if (!in_array($active_tab, array('lot', 'individuelle'))) {
            $active_tab = 'lot';
        }

        // Filtre et option année précédente : POST quand le formulaire est soumis, GET sinon.
        // Le checkbox n'envoie rien quand décoché, donc on distingue POST vs GET pour
        // pouvoir lire l'absence du checkbox comme "décoché" dans un contexte POST.
        $is_post = ($this->input->post('year') !== null || $this->input->post('generate') !== null);
        if ($is_post) {
            $filtre           = $this->input->post('filtre') ?: 'cotisation';
            $annee_precedente = (bool)$this->input->post('annee_precedente');
        } else {
            $filtre           = $this->input->get('filtre') ?: 'cotisation';
            $annee_precedente = (bool)$this->input->get('annee_precedente');
        }

        if ($this->input->post('generate')) {
            $selected = $this->input->post('membres') ?: array();
            if (empty($selected)) {
                if ($filtre === 'tous') {
                    $all = $this->cartes_membre_model->get_all_membres_actifs();
                } elseif ($annee_precedente) {
                    $all = $this->cartes_membre_model->get_membres_actifs_deux_annees($year);
                } else {
                    $all = $this->cartes_membre_model->get_membres_actifs_annee($year);
                }
                $selected = array_column($all, 'mlogin');
            }
            $this->session->set_userdata('cartes_lot_membres', $selected);
            $this->session->set_userdata('cartes_lot_year', $year);
            redirect(controller_url('cartes_membre/lot_pdf'));
            return;
        }

        if ($filtre === 'tous') {
            $membres = $this->cartes_membre_model->get_all_membres_actifs();
        } elseif ($annee_precedente) {
            $membres = $this->cartes_membre_model->get_membres_actifs_deux_annees($year);
        } else {
            $membres = $this->cartes_membre_model->get_membres_actifs_annee($year);
        }

        $year_selector = array();
        for ($y = (int)date('Y') + 1; $y >= 2010; $y--) {
            $year_selector[$y] = $y;
        }

        // Persistance des coches : on mémorise quels membres étaient sélectionnés et quels
        // membres étaient dans la liste précédente, pour restaurer l'état après rechargement.
        // Un membre non présent dans membres_prev (nouveauté de la liste) est coché par défaut.
        if ($is_post) {
            $membres_selected = array_flip($this->input->post('membres') ?: array());
            $membres_prev     = array_flip($this->input->post('membres_prev') ?: array());
        } else {
            $membres_selected = array();
            $membres_prev     = array();
        }

        $all_membres = $this->cartes_membre_model->get_all_membres_actifs();

        $data = array(
            'controller'       => $this->controller,
            'active_tab'       => $active_tab,
            'year'             => $year,
            'year_selector'    => $year_selector,
            'membres'          => $membres,
            'all_membres'      => $all_membres,
            'filtre'           => $filtre,
            'annee_precedente' => $annee_precedente,
            'membres_selected' => $membres_selected,
            'membres_prev'     => $membres_prev,
        );

        load_last_view('cartes_membre/bs_generation', $data);
    }

    /**
     * Génère le PDF recto/verso en lot et l'envoie au navigateur.
     * Les logins sélectionnés sont lus depuis la session (positionnés par lot()).
     */
    public function lot_pdf() {
        if (!has_role('ca')) {
            show_error($this->lang->line('gvv_error_not_authorized'), 403);
        }

        $selected = $this->session->userdata('cartes_lot_membres') ?: array();
        $year     = (int)($this->session->userdata('cartes_lot_year') ?: date('Y'));

        if (empty($selected)) {
            redirect(controller_url('cartes_membre/generation'));
            return;
        }

        $fond_recto = $this->cartes_membre_model->get_fond_path($year, 'recto');
        $fond_verso = $this->cartes_membre_model->get_fond_path($year, 'verso');
        $layout     = $this->cartes_membre_model->get_layout($year);
        $nom_club   = $this->config->item('nom_club') ?: 'GVV';

        $membres = array();
        $numero_carte = 1;
        foreach ($selected as $login) {
            $m = $this->cartes_membre_model->get_membre($login);
            if (!$m) continue;
            $m['annee']        = $year;
            $m['photo_path']   = $this->cartes_membre_model->get_photo_path($m['photo'] ?? null);
            $m['nom_club']     = $nom_club;
            $m['numero_carte'] = $numero_carte++;
            $membres[] = $m;
        }

        if (empty($membres)) {
            redirect(controller_url('cartes_membre/generation'));
            return;
        }

        require_once(APPPATH . 'libraries/Cartes_membre_pdf.php');

        $pdf = new Cartes_membre_pdf();
        $pdf->generate_lot($membres, $layout, $fond_recto, $fond_verso);
        $pdf->Output('cartes_membre_' . $year . '.pdf', 'I');
    }

    /**
     * Configuration des fonds recto/verso par année.
     * GET  : affiche le formulaire.
     * POST : traite l'upload et enregistre en configuration.
     */
    public function config() {
        if (!has_role('ca')) {
            show_error($this->lang->line('gvv_error_not_authorized'), 403);
        }

        $year = (int)($this->input->get('year') ?: $this->input->post('year') ?: date('Y'));
        $message = '';
        $error   = '';

        if ($this->input->post('upload')) {
            $face = $this->input->post('face');
            if (!in_array($face, array('recto', 'verso'))) {
                $error = $this->lang->line('gvv_cartes_membre_invalid_face');
            } else {
                $result = $this->_upload_fond($year, $face);
                if ($result['success']) {
                    $message = $this->lang->line('gvv_cartes_membre_upload_ok');
                } else {
                    $error = $result['error'];
                }
            }
        }

        $year_selector = array();
        for ($y = (int)date('Y') + 1; $y >= 2010; $y--) {
            $year_selector[$y] = $y;
        }

        $data = array(
            'controller'    => $this->controller,
            'year'          => $year,
            'year_selector' => $year_selector,
            'fond_recto'    => $this->cartes_membre_model->get_fond_path($year, 'recto'),
            'fond_verso'    => $this->cartes_membre_model->get_fond_path($year, 'verso'),
            'layout'        => $this->cartes_membre_model->get_layout($year),
            'has_config'    => $this->cartes_membre_model->has_config($year),
            'has_prev'      => $this->cartes_membre_model->has_config($year - 1),
            'message'       => $message,
            'error'         => $error,
        );

        load_last_view('cartes_membre/bs_config', $data);
    }

    /**
     * Image du fond de carte d'une année, pour l'écran de configuration (CA).
     *
     * @param string $face  'recto' ou 'verso'
     * @param int    $annee
     */
    public function fond($face = '', $annee = 0) {
        if (!has_role('ca') || !in_array($face, array('recto', 'verso'), true)) {
            show_404();
            return;
        }
        $path = $this->cartes_membre_model->get_fond_path((int) $annee, $face);
        $this->load->library('file_response');
        if ($path === null || !$this->file_response->send('uploads', $path)) {
            show_404();
            return;
        }
        exit;
    }

    /**
     * Enregistre la configuration de mise en page (POST depuis bs_config).
     */
    public function layout_save() {
        if (!has_role('ca')) {
            show_error($this->lang->line('gvv_error_not_authorized'), 403);
        }

        $year   = (int)($this->input->post('year') ?: date('Y'));
        $layout = $this->_parse_layout_from_post();
        if ($this->cartes_membre_model->save_layout($year, $layout)) {
            $this->session->set_flashdata('layout_message', sprintf(
                $this->lang->line('gvv_cartes_membre_layout_save_ok'), $year));
        } else {
            $this->_flash_error(
                $this->lang->line('gvv_cartes_membre_write_error'));
        }
        redirect(controller_url('cartes_membre/config') . '?year=' . $year);
    }

    /**
     * Télécharge le fichier JSON de configuration de mise en page.
     */
    public function layout_export($annee = null) {
        if (!has_role('ca')) {
            show_error($this->lang->line('gvv_error_not_authorized'), 403);
        }

        $year   = (int)($annee ?: $this->input->get('year') ?: date('Y'));
        $config = $this->cartes_membre_model->export_config($year);
        $json   = json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

        $this->output
            ->set_content_type('application/json')
            ->set_header('Content-Disposition: attachment; filename="carte_layout_' . $year . '.json"')
            ->set_output($json);
    }

    /**
     * Importe une configuration (mise en page et, si présents, fonds) depuis
     * un fichier JSON uploadé, pour l'année affichée.
     */
    public function layout_import() {
        if (!has_role('ca')) {
            show_error($this->lang->line('gvv_error_not_authorized'), 403);
        }

        $year = (int)($this->input->post('year') ?: date('Y'));
        $code = isset($_FILES['layout_json'])
            ? $_FILES['layout_json']['error'] : UPLOAD_ERR_NO_FILE;

        if ($code === UPLOAD_ERR_INI_SIZE || $code === UPLOAD_ERR_FORM_SIZE) {
            $this->_flash_error(sprintf(
                $this->lang->line('gvv_cartes_membre_import_too_big'),
                ini_get('upload_max_filesize')));
        } elseif ($code !== UPLOAD_ERR_OK) {
            $this->_flash_error(
                $this->lang->line('gvv_cartes_membre_import_no_file'));
        } else {
            $raw    = file_get_contents($_FILES['layout_json']['tmp_name']);
            $result = $this->cartes_membre_model->import_config(
                $year, json_decode($raw, true));
            $this->_flash_result($result, $year,
                'gvv_cartes_membre_layout_import_ok');
        }

        redirect(controller_url('cartes_membre/config') . '?year=' . $year);
    }

    /**
     * Recopie la configuration de l'année précédente sur l'année affichée.
     */
    public function layout_copy() {
        if (!has_role('ca')) {
            show_error($this->lang->line('gvv_error_not_authorized'), 403);
        }

        $year   = (int)($this->input->post('year') ?: date('Y'));
        $result = $this->cartes_membre_model->copy_config($year - 1, $year);
        if (!$result['ok'] && $result['error'] === 'vide') {
            $this->_flash_error(sprintf(
                $this->lang->line('gvv_cartes_membre_copy_empty'), $year - 1));
        } else {
            $this->_flash_result($result, $year, 'gvv_cartes_membre_copy_ok');
        }

        redirect(controller_url('cartes_membre/config') . '?year=' . $year);
    }

    /**
     * Réinitialise la mise en page au défaut (supprime la clé configuration).
     */
    public function layout_reset() {
        if (!has_role('ca')) {
            show_error($this->lang->line('gvv_error_not_authorized'), 403);
        }

        $year = (int)($this->input->post('year') ?: date('Y'));
        $cle  = 'carte_layout_' . $year;
        $this->db->where('cle', $cle)->delete('configuration');

        $this->session->set_flashdata('layout_message', $this->lang->line('gvv_cartes_membre_layout_reset_ok'));
        redirect(controller_url('cartes_membre/config') . '?year=' . $year);
    }

    // -------------------------------------------------------------------------
    // Méthodes privées
    // -------------------------------------------------------------------------

    /**
     * Message (flash) décrivant le résultat d'un import ou d'une copie :
     * ce qui a été enregistré, ou la cause de l'échec.
     */
    private function _flash_result($result, $year, $ok_key) {
        if (!$result['ok']) {
            $errors = array(
                'structure' => 'gvv_cartes_membre_layout_import_err',
                'image'     => 'gvv_cartes_membre_import_bad_image',
                'ecriture'  => 'gvv_cartes_membre_write_error',
            );
            $this->_flash_error($this->lang->line($errors[$result['error']]
                ?? 'gvv_cartes_membre_layout_import_err'));
            return;
        }
        $faces = array();
        foreach ($result['fonds'] as $face) {
            $faces[] = $this->lang->line('gvv_cartes_membre_layout_' . $face);
        }
        $liste = implode(', ', $faces);
        if (!$result['layout']) {
            $detail = sprintf(
                $this->lang->line('gvv_cartes_membre_import_fonds_only'), $liste);
        } elseif ($faces) {
            $detail = sprintf(
                $this->lang->line('gvv_cartes_membre_import_with_fonds'), $liste);
        } else {
            $detail = $this->lang->line('gvv_cartes_membre_import_no_fonds');
        }
        $this->session->set_flashdata('layout_message', sprintf(
            $this->lang->line($ok_key), $year) . ' ' . $detail);
    }

    private function _flash_error($message) {
        $this->session->set_flashdata('layout_error', $message);
    }

    /**
     * Convertit une couleur CSS hexadécimale (#rrggbb) en tableau [r, g, b].
     *
     * @param string $hex
     * @return int[]
     */
    private function _hex_to_rgb($hex) {
        $hex = ltrim($hex, '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }
        return array(
            hexdec(substr($hex, 0, 2)),
            hexdec(substr($hex, 2, 2)),
            hexdec(substr($hex, 4, 2)),
        );
    }

    /**
     * Reconstruit un layout complet depuis les données POST du formulaire bs_layout.
     *
     * @return array
     */
    private function _parse_layout_from_post() {
        $layout = array('version' => 1, 'recto' => array(), 'verso' => array());

        foreach (array('recto', 'verso') as $face) {
            // Champs variables
            $variable_fields = array();
            $ids    = $this->input->post($face . '_var_id')      ?: array();
            $enab   = $this->input->post($face . '_var_enabled') ?: array();
            $xs     = $this->input->post($face . '_var_x')       ?: array();
            $ys     = $this->input->post($face . '_var_y')       ?: array();
            $fonts  = $this->input->post($face . '_var_font')    ?: array();
            $bolds  = $this->input->post($face . '_var_bold')    ?: array();
            $sizes  = $this->input->post($face . '_var_size')    ?: array();
            $colors = $this->input->post($face . '_var_color')   ?: array();
            $aligns = $this->input->post($face . '_var_align')   ?: array();
            $widths = $this->input->post($face . '_var_width')   ?: array();

            foreach ($ids as $i => $id) {
                $variable_fields[] = array(
                    'id'      => $id,
                    'enabled' => !empty($enab[$i]),
                    'x'       => (float)($xs[$i] ?? 0),
                    'y'       => (float)($ys[$i] ?? 0),
                    'font'    => $fonts[$i] ?? 'helvetica',
                    'bold'    => !empty($bolds[$i]),
                    'size'    => (int)($sizes[$i] ?? 7),
                    'color'   => $this->_hex_to_rgb($colors[$i] ?? '#000000'),
                    'align'   => $aligns[$i] ?? 'L',
                    'width'   => (float)($widths[$i] ?? 60),
                );
            }

            // Champs statiques
            $static_fields = array();
            $texts   = $this->input->post($face . '_st_text')  ?: array();
            $st_xs   = $this->input->post($face . '_st_x')     ?: array();
            $st_ys   = $this->input->post($face . '_st_y')     ?: array();
            $st_fonts= $this->input->post($face . '_st_font')  ?: array();
            $st_bolds= $this->input->post($face . '_st_bold')  ?: array();
            $st_sizes= $this->input->post($face . '_st_size')  ?: array();
            $st_colrs= $this->input->post($face . '_st_color') ?: array();
            $st_algns= $this->input->post($face . '_st_align') ?: array();
            $st_wdths= $this->input->post($face . '_st_width') ?: array();

            foreach ($texts as $i => $text) {
                if (trim($text) === '') continue;
                $static_fields[] = array(
                    'text'  => $text,
                    'x'     => (float)($st_xs[$i] ?? 0),
                    'y'     => (float)($st_ys[$i] ?? 0),
                    'font'  => $st_fonts[$i] ?? 'helvetica',
                    'bold'  => !empty($st_bolds[$i]),
                    'size'  => (int)($st_sizes[$i] ?? 7),
                    'color' => $this->_hex_to_rgb($st_colrs[$i] ?? '#000000'),
                    'align' => $st_algns[$i] ?? 'L',
                    'width' => (float)($st_wdths[$i] ?? 60),
                );
            }

            // Photo
            $photo = null;
            if ($face === 'recto') {
                $photo_enabled = $this->input->post('recto_photo_enabled');
                $photo = array(
                    'enabled' => (bool)$photo_enabled,
                    'x'       => (float)($this->input->post('recto_photo_x') ?: 62),
                    'y'       => (float)($this->input->post('recto_photo_y') ?: 14),
                    'w'       => (float)($this->input->post('recto_photo_w') ?: 20),
                    'h'       => (float)($this->input->post('recto_photo_h') ?: 25),
                );
            } else {
                $photo_enabled = $this->input->post('verso_photo_enabled');
                if ($photo_enabled) {
                    $photo = array(
                        'enabled' => true,
                        'x'       => (float)($this->input->post('verso_photo_x') ?: 62),
                        'y'       => (float)($this->input->post('verso_photo_y') ?: 14),
                        'w'       => (float)($this->input->post('verso_photo_w') ?: 20),
                        'h'       => (float)($this->input->post('verso_photo_h') ?: 25),
                    );
                }
            }

            $layout[$face] = array(
                'variable_fields' => $variable_fields,
                'static_fields'   => $static_fields,
                'photo'           => $photo,
            );
        }

        return $layout;
    }

    /**
     * Traite l'upload d'un fond de carte et l'enregistre dans la configuration.
     *
     * @param int    $year
     * @param string $face  'recto' ou 'verso'
     * @return array  ['success' => bool, 'error' => string]
     */
    private function _upload_fond($year, $face) {
        $upload_dir = gvv_upload_path('configuration/');

        $cle      = 'carte_' . $face . '_' . $year;
        $config   = array(
            'upload_path'   => $upload_dir,
            'allowed_types' => 'jpg|jpeg|png',
            'max_size'      => 4096,
            'file_name'     => $cle,
            'overwrite'     => true,
        );

        $this->load->library('upload', $config);
        if (!$this->upload->do_upload('fond_' . $face)) {
            return array('success' => false, 'error' => strip_tags($this->upload->display_errors()));
        }

        $upload_data = $this->upload->data();
        $this->cartes_membre_model->save_fond_path($year, $face, gvv_file_ref('uploads', $upload_data['full_path']));

        return array('success' => true);
    }
}
