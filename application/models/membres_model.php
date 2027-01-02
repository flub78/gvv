<?php
if (! defined('BASEPATH'))
    exit('No direct script access allowed');

$CI = & get_instance();
$CI->load->model('common_model');
$CI->load->model('event_model');
$CI->load->helper('statistic');

/**
 * Membres_model CRUD pattern.
 *
 * Everything is done in Common_Model except the table
 * name declaration
 */
class Membres_model extends Common_Model {
    public $table = 'membres';
    protected $primary_key = 'mlogin';

    /**
     * Retourne une chaine de caractère qui identifie une ligne de façon unique.
     * Cette chaine est utilisé dans les affichages.
     * Par défaut elle retourne la valeur de la clé, mais elle est conçue pour être
     * surchargée.
     *
     * @param $key -
     *            identifiant du pilote
     * @param $short -
     *            retourne le trigramme si non vide, sinon l'image normale
     */
    public function image($key, $short = false) {
        if ($key == "")
            return "";
        $vals = $this->get_by_id('mlogin', $key);
        if (array_key_exists('mprenom', $vals) && array_key_exists('mnom', $vals)) {
            if ($short && array_key_exists('trigramme', $vals) && ($vals ['trigramme'] != '')) {
                return $vals ['trigramme'];
            }
            return $vals ['mnom'] . " " . $vals ['mprenom'];
        } else {
            return "pilote inconnu $key";
        }
    }
    /**
     * Vrai si le trésorier a donné au membre la catégorie de facturation
     * « moins de 25 ans ». C'est lui qui la retire selon la règle du club :
     * - soit quand le membre dépasse 25 ans
     * - soit au moment de sa première licence plus de 25 ans
     */
    public function age($key) {
        if ($key == "")
            return "";
        return $this->db->from('membres')
            ->join('categories_facturation c',
                'c.id = membres.categorie_facturation')
            ->where('membres.mlogin', $key)
            ->where('c.role', 'moins_25_ans')
            ->count_all_results();
    }

    /**
     * Vrai si le membre a moins de 25 ans d'après sa date de naissance, pour
     * l'année de la date donnée
     */
    public function moins_25ans($key, $date) {
        if ($key == "")
            return "";

        gvv_debug("-25 ans $key $date");

        $date25 = date_m25ans(substr($date, 0, 4));

        $this->db->select("(mdaten > \"$date25\") as m25ans, year(mdaten) as year")->where('mlogin', $key);
        $vals = $this->db->get($this->table)->row_array();
        gvv_debug(var_export($vals, true));

        return $vals ['m25ans'];

        /*
         * if (!$vals['year']) {
         * return $vals['m25ans'];
         * } else {
         *
         * }
         * $birth_year = $vals['year'];
         * $bill_year = substr($date, 0, 4);
         * $m25 = (($bill_year - $birth_year) <= 25);
         * gvv_debug("-25 ans $key $birth_year $bill_year $m25");
         * return $m25;
         */
    }


    /**
     * Retourne le tableau tableau utilisé pour l'affichage par page
     *
     * @return objet La liste
     */
    public function select_page($nb = 1000, $debut = 0, $selection = array()) {
        $select = $this->db->select('mlogin, mprenom, trigramme, mnom, madresse, cp, ville, mtelf, mtelm, memail, mdaten, categorie_facturation, msexe, actif, exemption_solde, categorie, photo, place_of_birth, inscription_date, validation_date')->from($this->table)->order_by('mnom, mprenom')->where($selection)->
        // ->limit($nb, $debut)
        get()->result_array();

        $this->load->model('sections_model');
        $this->load->model('comptes_model');
        $sections = $this->sections_model->section_list();
        $categories = array_column(
            $this->db->get('categories_facturation')->result_array(),
            'nom', 'id');

        foreach ( $select as $key => $row ) {
            $categorie = $row['categorie_facturation'];
            $select[$key]['categorie_fact_nom'] = $categorie
                ? $categories[$categorie] : '';
            $select [$key] ['image'] = "le pilote " . $row ['mprenom'] . ' ' . $row ['mnom'];

            $pilote = $row ['mlogin'];

            // Get section IDs where member is registered using the efficient method
            $registered_section_ids = $this->registered_in_sections($pilote);

            // Build array of section details for registered sections
            $member_sections = array();
            foreach ($sections as $section) {
                if (in_array($section['id'], $registered_section_ids)) {
                    $member_sections[] = $section;
                }
            }
            $select[$key]['member_sections'] = $member_sections;

            $photo_path = self::photo_path($row['photo']);
            $photo_html = '';
            if ($photo_path) {
                $photo_url = site_url('membre/photo/' . rawurlencode($pilote)) . '?t=' . filemtime($photo_path);
                // Create custom attachment HTML for member photos with specific sizing
                $photo_html .= '<a href="' . $photo_url . '" target="_blank" title="Cliquer pour voir en taille réelle">';
                $photo_html .= '<img src="' . $photo_url . '" style="width: 100px; max-width: 100px; height: auto; border: 1px solid #dee2e6; border-radius: 0.25rem; padding: 0.25rem; background-color: #f8fafc;" />';
                $photo_html .= '</a>';
            }
            
            // Only show badges if there are sections in the database
            $badges = '';
            if (count($sections) > 0) {
                $badges = '<div class="d-flex justify-content-start mt-2">';
                foreach ($member_sections as $section) {
                    $badge_class = 'badge rounded-pill me-1';
                    $badge_style = '';
                    if (!empty($section['couleur'])) {
                        $badge_style = ' style="background-color: ' . texte_html($section['couleur']) . '; color: black; border: 1px solid black;"';
                    } else {
                        $badge_class .= ' bg-primary';
                    }
                    $badges .= '<span class="' . $badge_class . '" title="' . texte_html($section['nom']) . '"' . $badge_style . '>' . texte_html($section['acronyme']) . '</span>';
                }
                $badges .= '</div>';
            }
            $select[$key]['photo_with_badges'] = $photo_html . $badges;

            $select [$key] ['vols_avion'] = anchor(controller_url("vols_avion/vols_du_pilote/$pilote"), "avion");
            $select [$key] ['vols_planeur'] = anchor(controller_url("vols_planeur/vols_du_pilote/$pilote"), "planeur");

            $select [$key] ['liens'] = form_dropdown('goto', array (
                    'planeur' => "Vols planeur",
                    'avion' => "Vols avion",
                    'certificats' => "Certificats",
                    'compte' => "Compte",
                    'tickets' => 'Tickets'
            ), 'tickets', "id='goto' onchange=goto(\"$pilote\");");

            $list = array (
                    anchor(controller_url("vols_avion/vols_du_pilote/$pilote"), "Vols avion"),
                    anchor(controller_url("vols_planeur/vols_du_pilote/$pilote"), "Vols planeur"),
                    anchor(controller_url("membre/certificats/$pilote"), "Certificats")
            );

            $select [$key] ['vols_avion'] = ul($list);

            $msexe = texte_html($select [$key] ['msexe']);
            $select [$key] ['msexe'] = "<div class=\"gendre_$msexe\">" . $msexe . "</div>";

            // désactivé, pertube le tri par date
            // $mdaten = $select[$key]['mdaten'];
            // $class = "m25";
            // $select[$key]['mdaten'] = "<div class=\"$class\">" . $mdaten . "</div>";
            // var_dump($select[$key]);
        }

        $this->gvvmetadata->store_table($this->table, $select);
        return $select;
    }

    /**
     * Retourne le tableau tableau utilisé pour l'affichage par page
     *
     * @return objet La liste
     */
    public function select_licences() {
        $this->db->distinct();
        $this->db->select("membres.mlogin, mprenom, mnom, madresse, cp, ville, mdaten, CONCAT(mnom, ' ', mprenom) as nom_prenom", FALSE);
        $this->db->from($this->table);
        $this->db->join('users u_actif', 'u_actif.username = membres.mlogin', 'inner');
        $this->db->join('user_roles_per_section urps_actif', 'urps_actif.user_id = u_actif.id', 'inner');
        $this->db->join('types_roles tr_actif', 'tr_actif.id = urps_actif.types_roles_id', 'inner');
        $this->db->where('tr_actif.nom', 'user');
        $this->db->where('urps_actif.revoked_at IS NULL');
        $this->db->order_by('mnom, mprenom');
        $select = $this->db->get()->result_array();

        $this->gvvmetadata->store_table($this->table, $select);

        return $select;
    }

    /**
     *
     * @return a default user, either the logged in one or the first one.
     */
    public function default_id() {
        $id = $this->dx_auth->get_username();
        $count = $this->count(array (
                'mlogin' => $id
        ));
        // echo "count=$count $id<br>";
        if ($count == 0) {
            return '';
        /**
         * $query = $this->db->select('mlogin')
         * ->from($this->table)
         * ->get()
         * ->result_array();
         * $row = $query[0];
         * $id = $row['mlogin'];
         */
        } else {
            return $id;
        }
    }

    /**
     * Temporaire tratement d'une date
     */
    function certif($mlogin, $id, $key, $value) {
        $select = $this->db->select('*')->from('events')->where(array (
                'emlogin' => $mlogin,
                'etype' => $id
        ))->get()->result_array();

        $count = count($select);
        if (! $count && ('0000-00-00' != $value))
            echo "$count $mlogin: $key => $value ... $id" . br();
    }

    /**
     * Fonction temporaire de migration des dates de certificats
     *
     * (14, 'Premier vol', 1),
     * (15, 'Laché planeur', 1),
     * (16, 'Vol 1h', 1),
     * (17, 'Vol 5h', 4),
     * (18, 'Gain de 1000m', 4),
     * (19, 'Gain de 3000m', 4),
     * (20, 'Gain de 5000m', 4),
     * (21, 'Distance de 50km', 4),
     * (22, 'Distance de 300km', 4),
     * (23, 'Distance de 500km', 4),
     * (24, 'Distance de 750km', 4),
     * (25, 'Distance de 1000km', 4),
     * (26, 'Visite médical', 0),
     * (27, 'BPP', 1),
     * (28, 'BIA', 0),
     * (29, 'Campagne', 1),
     * (30, 'Contôle de compétence', 1),
     * (31, 'Circuit de 300km FAI', 4),
     * (33, 'Théorique BPP', 1),
     * (34, 'Emport passager', 1),
     * (35, 'Laché avion', 2),
     * (36, 'BB', 2),
     * (37, 'PPL', 2);
     * (38, 'Validité licence avion', 2);
     * (39, 'FI Formateur instructeur', 2);
     * (40, 'FE Formateur examinateur', 2);
     * (41, 'Autorisation remorquage', 2);
     * (42, 'Premier vol avion', 1);
     *
     * (43, 'ITP', 1);
     * (44, 'ITV', 1);
     */
    public function export($nb = 1000, $debut = 0) {
        $select = $this->db->select('*')->from($this->table)->order_by('mnom, mprenom')->limit($nb, $debut)->get()->result_array();

        // var_dump($select);

        $certifs = array (
                'mbranum' => 37,
                'mbradat' => 37,
                'mbraval' => 38,
                'mbrpnum' => 27,
                'mbrpdat' => 27,
                'numinstavion' => 39,
                'dateinstavion' => 39,
                'numivv' => 43,
                'dateivv' => 43,
                'medical' => 26
        );
        /*
         */
        foreach ( $select as $row ) {
            $mlogin = $row ['mlogin'];
            foreach ( $row as $key => $value ) {
                if (array_key_exists($key, $certifs)) {
                    if ($value) {
                        $id = $certifs [$key];
                        $this->certif($mlogin, $id, $key, $value);
                    }
                }
            }
        }
    }

    /**
     * Retourne la liste des adresses emails selectionnées sour forme de chaine de caractères.
     *
     * @param unknown_type $where
     * @return unknown
     */
    public function emails($where = array()) {
        if ($where == '')
            $where = array ();
        if ($where == "solde < 0") {
            $where = array ();
            $debiteur = true;
        } else {
            $debiteur = false;
        }

        $select = $this->db->select("memail, memailparent, mlogin")->from($this->table)->where($where)->where(array (
                'actif' => 1
        ))->get()->result_array();

        $adresses = array ();
        foreach ( $select as $row ) {
            if ($debiteur) {
                // TODO: Il faudra faire qq chose de plus robuste
                $solde = $this->comptes_model->solde_pilote($row ['mlogin']);
                if ($solde >= 0) {
                    gvv_debug("solde positif $solde " . $row ['mlogin']);
                    continue;
                }
            }
            if (isset($row ['memail']) && $row ['memail'])
                $adresses [] = $row ['memail'];
            if (isset($row ['memailparent']) && $row ['memailparent'])
                $adresses [] = $row ['memailparent'];
        }
        $res = join(", ", $adresses);
        gvv_debug("emails = $res");
        return $res;
    }

    /**
     * selectionne les pilotes qui ont une adresse email donnée
     *
     * @param unknown_type $email
     * @return unknown
     */
    public function pilote_with_email($email) {
        $select = $this->db->select("mlogin, mprenom, mnom, madresse, cp, ville, mdaten, memail, memailparent", FALSE)->from($this->table)->order_by('mnom, mprenom')->where("actif = \"1\" and (memail = \"" . $email . "\" or memailparent = \"" . $email . "\") ")->get()->result_array();

        gvv_debug("sql: " . $this->db->last_query());
        $cnt = 0;
        foreach ( $select as $row ) {
            $select [$cnt] ['solde'] = $this->comptes_model->solde_pilote($row ['mlogin']);
            $cnt ++;
        }
        // gvv_debug("query result=" . var_export($select, true));
        return $select;
    }

    /**
     * Delete a membre with validation
     * Checks if the membre is referenced in other tables before deletion
     * 
     * @param array $where - selection criteria
     * @return boolean - TRUE if deleted, FALSE if blocked
     */
    function delete($where = array()) {
        // Get mlogin from where clause
        if (!isset($where['mlogin'])) {
            // If no mlogin specified, can't validate - abort
            return FALSE;
        }
        
        $mlogin = $where['mlogin'];
        
        // Get CodeIgniter instance for language support
        $CI =& get_instance();
        $CI->lang->load('membres');
        
        // Check if membre is referenced in other tables
        $references = array();
        
        // Check comptes.pilote
        $this->db->where('pilote', $mlogin);
        $count = $this->db->count_all_results('comptes');
        if ($count > 0) {
            $references[] = $CI->lang->line('membre_delete_ref_compte') . " ($count)";
        }
        
        // Check volsa.vapilid (airplane flights - pilot)
        $this->db->where('vapilid', $mlogin);
        $count = $this->db->count_all_results('volsa');
        if ($count > 0) {
            $references[] = $CI->lang->line('membre_delete_ref_volsa_pilot') . " ($count)";
        }
        
        // Check volsa.vainst (airplane flights - instructor)
        $this->db->where('vainst', $mlogin);
        $count = $this->db->count_all_results('volsa');
        if ($count > 0) {
            $references[] = $CI->lang->line('membre_delete_ref_volsa_instructor') . " ($count)";
        }
        
        // Check volsp.vppilid (glider flights - pilot)
        $this->db->where('vppilid', $mlogin);
        $count = $this->db->count_all_results('volsp');
        if ($count > 0) {
            $references[] = $CI->lang->line('membre_delete_ref_volsp_pilot') . " ($count)";
        }
        
        // Check volsp.vpinst (glider flights - instructor)
        $this->db->where('vpinst', $mlogin);
        $count = $this->db->count_all_results('volsp');
        if ($count > 0) {
            $references[] = $CI->lang->line('membre_delete_ref_volsp_instructor') . " ($count)";
        }
        
        // Check volsp.pilote_remorqueur (glider flights - tow pilot)
        $this->db->where('pilote_remorqueur', $mlogin);
        $count = $this->db->count_all_results('volsp');
        if ($count > 0) {
            $references[] = $CI->lang->line('membre_delete_ref_volsp_towpilot') . " ($count)";
        }
        
        // If there are references, block deletion with error message
        if (!empty($references)) {
            $CI->load->library('session');
            $unique_refs = array_unique($references);
            
            // Create detailed error message with mlogin
            $error_msg = sprintf($CI->lang->line('membre_delete_blocked'), $mlogin) . "\n\n";
            $error_msg .= $CI->lang->line('membre_delete_dependencies') . "\n";
            $error_msg .= "• " . implode("\n• ", $unique_refs);
            
            $CI->session->set_flashdata('error', $error_msg);
            $CI->session->set_flashdata('delete_failed_membre', $mlogin);
            return FALSE;
        }
        
        // If no references, proceed with deletion using parent method
        parent::delete($where);

        // Google Calendar synchronisation stops with the member record
        try {
            if ($this->db->table_exists('agenda_google_liaisons')
                && $this->db->where('mlogin', $mlogin)->count_all_results('agenda_google_liaisons') > 0) {
                $CI->load->library('Agenda_google_sync');
                $CI->agenda_google_sync->forget_member($mlogin);
            }
        } catch (Throwable $e) {
            gvv_error("membres_model: Google Calendar link of $mlogin not stopped: " . $e->getMessage());
        }
        return TRUE;
    }

    /**
     * A member is considered active if they still hold the 'user' role,
     * unrevoked, in at least one section. Replaces the legacy membres.actif
     * flag, which is being phased out in favour of per-section role activity.
     * Memoized per request: acceptance targeting resolves this for the same
     * logins across many items on the same page load.
     *
     * @param string $mlogin Member login (username)
     * @return bool
     */
    public function actif_dans_au_moins_une_section($mlogin)
    {
        static $cache = array();
        if (isset($cache[$mlogin])) {
            return $cache[$mlogin];
        }

        $this->db->from('user_roles_per_section urps');
        $this->db->join('users u', 'u.id = urps.user_id');
        $this->db->where('u.username', $mlogin);
        $this->db->where('urps.types_roles_id', 1);
        $this->db->where('urps.revoked_at IS NULL');
        $result = $this->db->count_all_results() > 0;

        $cache[$mlogin] = $result;
        return $result;
    }

    /**
     * Get list of section IDs where the member is registered.
     * Uses user_roles_per_section: a user belongs to a section if they have
     * at least one role assigned there.
     *
     * @param string $mlogin Member login (username)
     * @return array Array of section_id values (integers)
     */
    public function registered_in_sections($mlogin)
    {
        $this->db->select('urps.section_id');
        $this->db->from('user_roles_per_section urps');
        $this->db->join('users u', 'u.id = urps.user_id');
        $this->db->where('u.username', $mlogin);
        $this->db->where('urps.types_roles_id', 1);

        $query = $this->db->get();

        if ($query->num_rows() > 0) {
            return array_map('intval', array_column($query->result_array(), 'section_id'));
        }

        return array();
    }

    /**
     * Retourne un sélecteur des pilotes inscrits dans une section spécifique
     * Un pilote est considéré inscrit dans une section s'il possède un compte 411 actif dans cette section
     * 
     * @param int $section_id L'ID de la section (0 = section active)
     * @param bool $only_actif true pour ne retourner que les membres actifs, false pour tous
     * @param bool $require_compte_411 true pour filtrer sur l'existence d'un compte 411, false pour tous les membres de la section
     * @return array Sélecteur avec les pilotes de la section au format [mlogin => image]
     */
    public function section_pilots($section_id = 0, $only_actif = true, $require_compte_411 = true) {
        // Détermine la section à utiliser
        if ($section_id == 0) {
            $section_id = $this->section_id();
        }

        $this->db->distinct();
        $this->db->select('membres.mlogin');
        $this->db->from('membres');

        if ($require_compte_411) {
            $this->db->join('comptes', 'comptes.pilote = membres.mlogin', 'inner');
            $this->db->where('comptes.codec', '411');
            $this->db->where('comptes.club', $section_id);
            $this->db->where('comptes.actif', 1);
            $this->db->where('comptes.masked', 0);
        }

        if ($only_actif) {
            $this->db->join('users u_actif', 'u_actif.username = membres.mlogin', 'inner');
            $this->db->join('user_roles_per_section urps_actif', 'urps_actif.user_id = u_actif.id', 'inner');
            $this->db->join('types_roles tr_actif', 'tr_actif.id = urps_actif.types_roles_id', 'inner');
            $this->db->where('tr_actif.nom', 'user');
            $this->db->where('urps_actif.revoked_at IS NULL');
            if ($section_id) {
                $this->db->where('urps_actif.section_id', $section_id);
            }
        }

        $this->db->order_by('membres.mnom', 'ASC');
        $this->db->order_by('membres.mprenom', 'ASC');

        $query = $this->db->get();

        // Construire le sélecteur
        $selector = array('' => '');
        if ($query && $query->num_rows() > 0) {
            foreach ($query->result_array() as $row) {
                $mlogin = $row['mlogin'];
                $selector[$mlogin] = $this->image($mlogin);
            }
        }

        return $selector;
    }

    /**
     * Retourne un sélecteur des instructeurs inscrits dans une section spécifique
     * Un instructeur est considéré inscrit dans une section s'il:
     * - Possède un compte 411 actif dans cette section
     * - A le rôle "instructeur" (types_roles_id = 11) pour cette section
     *
     * @param int $section_id L'ID de la section (0 = section active)
     * @param bool $only_actif true pour ne retourner que les membres actifs, false pour tous
     * @return array Sélecteur avec les instructeurs de la section au format [mlogin => image]
     */
    public function inst_selector($section_id = 0, $only_actif = true) {
        // Détermine la section à utiliser
        if ($section_id == 0) {
            $section_id = $this->section_id();
        }

        // Sélectionne les membres qui ont un compte 411 actif dans la section
        // et qui ont le rôle instructeur pour cette section
        $this->db->distinct();
        $this->db->select('membres.mlogin');
        $this->db->from('membres');
        $this->db->join('comptes', 'comptes.pilote = membres.mlogin', 'inner');
        $this->db->join('users', 'users.username = membres.mlogin', 'inner');
        $this->db->join('user_roles_per_section urps', 'urps.user_id = users.id', 'inner');
        $this->db->where('comptes.codec', '411');
        $this->db->where('comptes.club', $section_id);
        $this->db->where('comptes.actif', 1);
        $this->db->where('comptes.masked', 0);
        $this->db->where('urps.types_roles_id', 11); // 11 = instructeur
        $this->db->where('urps.section_id', $section_id);
        $this->db->where('urps.revoked_at IS NULL');

        if ($only_actif) {
            $this->db->join('user_roles_per_section urps_actif', 'urps_actif.user_id = users.id', 'inner');
            $this->db->join('types_roles tr_actif', 'tr_actif.id = urps_actif.types_roles_id', 'inner');
            $this->db->where('tr_actif.nom', 'user');
            $this->db->where('urps_actif.revoked_at IS NULL');
            if ($section_id) {
                $this->db->where('urps_actif.section_id', $section_id);
            }
        }

        $this->db->order_by('membres.mnom', 'ASC');
        $this->db->order_by('membres.mprenom', 'ASC');

        $query = $this->db->get();

        // Construire le sélecteur
        $selector = array('' => '');
        if ($query && $query->num_rows() > 0) {
            foreach ($query->result_array() as $row) {
                $mlogin = $row['mlogin'];
                $selector[$mlogin] = $this->image($mlogin);
            }
        }

        return $selector;
    }

    public function treuillard_selector($section_id = 0, $only_actif = true) {
        if ($section_id == 0) {
            $section_id = $this->section_id();
        }

        $this->db->distinct();
        $this->db->select('membres.mlogin');
        $this->db->from('membres');
        $this->db->join('comptes', 'comptes.pilote = membres.mlogin', 'inner');
        $this->db->join('users', 'users.username = membres.mlogin', 'inner');
        $this->db->join('user_roles_per_section urps', 'urps.user_id = users.id', 'inner');
        $this->db->where('comptes.codec', '411');
        $this->db->where('comptes.club', $section_id);
        $this->db->where('comptes.actif', 1);
        $this->db->where('comptes.masked', 0);
        $this->db->where('urps.types_roles_id', 18); // 18 = treuillard
        $this->db->where('urps.section_id', $section_id);
        $this->db->where('urps.revoked_at IS NULL');

        if ($only_actif) {
            $this->db->join('user_roles_per_section urps_actif', 'urps_actif.user_id = users.id', 'inner');
            $this->db->join('types_roles tr_actif', 'tr_actif.id = urps_actif.types_roles_id', 'inner');
            $this->db->where('tr_actif.nom', 'user');
            $this->db->where('urps_actif.revoked_at IS NULL');
            if ($section_id) {
                $this->db->where('urps_actif.section_id', $section_id);
            }
        }

        $this->db->order_by('membres.mnom', 'ASC');
        $this->db->order_by('membres.mprenom', 'ASC');

        $query = $this->db->get();

        $selector = array('' => '');
        if ($query && $query->num_rows() > 0) {
            foreach ($query->result_array() as $row) {
                $mlogin = $row['mlogin'];
                $selector[$mlogin] = $this->image($mlogin);
            }
        }

        return $selector;
    }

    public function inst_selector_all($only_actif = true) {
        $this->db->distinct();
        $this->db->select('membres.mlogin');
        $this->db->from('membres');
        $this->db->join('users', 'users.username = membres.mlogin', 'inner');
        $this->db->join('user_roles_per_section urps', 'urps.user_id = users.id', 'inner');
        $this->db->where('urps.types_roles_id', 11); // 11 = instructeur
        $this->db->where('urps.revoked_at IS NULL');

        if ($only_actif) {
            $this->db->join('user_roles_per_section urps_actif', 'urps_actif.user_id = users.id', 'inner');
            $this->db->join('types_roles tr_actif', 'tr_actif.id = urps_actif.types_roles_id', 'inner');
            $this->db->where('tr_actif.nom', 'user');
            $this->db->where('urps_actif.revoked_at IS NULL');
            // No section filter: active in at least one section
        }

        $this->db->order_by('membres.mnom', 'ASC');
        $this->db->order_by('membres.mprenom', 'ASC');

        $query = $this->db->get();

        $selector = array('' => '');
        if ($query && $query->num_rows() > 0) {
            foreach ($query->result_array() as $row) {
                $mlogin = $row['mlogin'];
                $selector[$mlogin] = $this->image($mlogin);
            }
        }

        return $selector;
    }

    public function pilrem_selector($section_id = 0, $only_actif = true) {
        if ($section_id == 0) {
            $section_id = $this->section_id();
        }

        $this->db->distinct();
        $this->db->select('membres.mlogin');
        $this->db->from('membres');
        $this->db->join('comptes', 'comptes.pilote = membres.mlogin', 'inner');
        $this->db->join('users', 'users.username = membres.mlogin', 'inner');
        $this->db->join('user_roles_per_section urps', 'urps.user_id = users.id', 'inner');
        $this->db->where('comptes.codec', '411');
        $this->db->where('comptes.club', $section_id);
        $this->db->where('comptes.actif', 1);
        $this->db->where('comptes.masked', 0);
        $this->db->where('urps.types_roles_id', 17); // 17 = pilote_rem
        $this->db->where('urps.section_id', $section_id);
        $this->db->where('urps.revoked_at IS NULL');

        if ($only_actif) {
            $this->db->join('user_roles_per_section urps_actif', 'urps_actif.user_id = users.id', 'inner');
            $this->db->join('types_roles tr_actif', 'tr_actif.id = urps_actif.types_roles_id', 'inner');
            $this->db->where('tr_actif.nom', 'user');
            $this->db->where('urps_actif.revoked_at IS NULL');
            if ($section_id) {
                $this->db->where('urps_actif.section_id', $section_id);
            }
        }

        $this->db->order_by('membres.mnom', 'ASC');
        $this->db->order_by('membres.mprenom', 'ASC');

        $query = $this->db->get();

        $selector = array('' => '');
        if ($query && $query->num_rows() > 0) {
            foreach ($query->result_array() as $row) {
                $mlogin = $row['mlogin'];
                $selector[$mlogin] = $this->image($mlogin);
            }
        }

        return $selector;
    }

    /**
     * Retourne un sélecteur des pilotes vols de découverte d'une section.
     * Un pilote VD est un membre ayant le rôle 'pilote_vd' pour cette section.
     *
     * Note: cette méthode interroge uniquement user_roles_per_section (nouveau
     * système d'autorisation). Les utilisateurs non migrés vers le nouveau système
     * n'apparaîtront pas, même s'ils ont un rôle équivalent dans l'ancien système.
     * Dans ce cas, le contrôleur replie sur tous les membres actifs.
     *
     * @param int $section_id L'ID de la section (0 = section active)
     * @return array Sélecteur au format [mlogin => image], toujours initialisé avec une entrée vide [''=>'']
     */
    public function vd_pilots($section_id = 0) {
        if ($section_id == 0) {
            $section_id = $this->section_id();
        }

        $this->db->distinct();
        $this->db->select('membres.mlogin');
        $this->db->from('membres');
        $this->db->join('users', 'users.username = membres.mlogin', 'inner');
        $this->db->join('user_roles_per_section urps', 'urps.user_id = users.id', 'inner');
        $this->db->join('types_roles tr', 'tr.id = urps.types_roles_id', 'inner');
        $this->db->where('tr.nom', 'pilote_vd');
        $this->db->where('urps.section_id', $section_id);
        $this->db->where('urps.revoked_at IS NULL');
        $this->db->where('membres.actif', 1);
        $this->db->order_by('membres.mnom', 'ASC');
        $this->db->order_by('membres.mprenom', 'ASC');

        $query = $this->db->get();

        $selector = array('' => '');
        if ($query && $query->num_rows() > 0) {
            foreach ($query->result_array() as $row) {
                $mlogin = $row['mlogin'];
                $selector[$mlogin] = $this->image($mlogin);
            }
        }

        return $selector;
    }

    /**
     * Override common_model::selector() to intercept actif=>1 and translate it
     * into a user_roles_per_section filter ('user' role).
     * The 23 controllers that call selector(array('actif'=>1)) are unchanged.
     */
    public function selector($where = array(), $order = "asc", $filter_section = FALSE) {
        if (array_key_exists('actif', $where)) {
            unset($where['actif']);
            $section_id = $this->section_id();
            $this->db->join('users u_actif', 'u_actif.username = membres.mlogin', 'inner');
            $this->db->join('user_roles_per_section urps_actif', 'urps_actif.user_id = u_actif.id', 'inner');
            $this->db->join('types_roles tr_actif', 'tr_actif.id = urps_actif.types_roles_id', 'inner');
            $this->db->where('tr_actif.nom', 'user');
            $this->db->where('urps_actif.revoked_at IS NULL');
            if ($section_id) {
                $this->db->where('urps_actif.section_id', $section_id);
            }
        }
        return parent::selector($where, $order, $filter_section);
    }

    /**
     * Get a selector array for all active members
     *
     * @param int $section_id Section ID (0 = current section)
     * @param bool $only_actif Only active members
     * @return array Selector array [mlogin => 'nom prenom']
     */
    public function get_selector($section_id = 0, $only_actif = true) {
        // Détermine la section à utiliser
        if ($section_id == 0) {
            $section_id = $this->section_id();
        }

        // Sélectionne les membres qui ont un compte 411 actif dans la section
        $this->db->distinct();
        $this->db->select('membres.mlogin');
        $this->db->from('membres');
        $this->db->join('comptes', 'comptes.pilote = membres.mlogin', 'inner');
        $this->db->where('comptes.codec', '411');
        $this->db->where('comptes.club', $section_id);
        $this->db->where('comptes.actif', 1);
        $this->db->where('comptes.masked', 0);

        if ($only_actif) {
            $this->db->join('users u_actif', 'u_actif.username = membres.mlogin', 'inner');
            $this->db->join('user_roles_per_section urps_actif', 'urps_actif.user_id = u_actif.id', 'inner');
            $this->db->join('types_roles tr_actif', 'tr_actif.id = urps_actif.types_roles_id', 'inner');
            $this->db->where('tr_actif.nom', 'user');
            $this->db->where('urps_actif.revoked_at IS NULL');
            if ($section_id) {
                $this->db->where('urps_actif.section_id', $section_id);
            }
        }

        $this->db->order_by('membres.mnom', 'ASC');
        $this->db->order_by('membres.mprenom', 'ASC');

        $query = $this->db->get();

        // Construire le sélecteur
        $selector = array('' => '');
        if ($query && $query->num_rows() > 0) {
            foreach ($query->result_array() as $row) {
                $mlogin = $row['mlogin'];
                $selector[$mlogin] = $this->image($mlogin);
            }
        }

        return $selector;
    }

    /**
     * Sélecteur des membres pilotes de *toutes* les sections (compte 411 actif
     * dans au moins une section). Pendant "toutes sections" de get_selector(),
     * qui lui est limité à une section précise.
     *
     * Utilisé par la page de génération de formulaires quand aucune section
     * n'est active ("Toutes") : on doit pouvoir viser un membre quelle que
     * soit sa section (ex. même attestation de formation pour des membres de
     * sections différentes).
     *
     * @param bool $only_actif true = uniquement les membres actifs (rôle
     *                          'user' non révoqué dans au moins une section)
     * @return array Sélecteur [mlogin => image], toujours initialisé avec ['' => '']
     */
    public function get_selector_all($only_actif = true) {
        $this->db->distinct();
        $this->db->select('membres.mlogin');
        $this->db->from('membres');
        $this->db->join('comptes', 'comptes.pilote = membres.mlogin', 'inner');
        $this->db->where('comptes.codec', '411');
        $this->db->where('comptes.actif', 1);
        $this->db->where('comptes.masked', 0);

        if ($only_actif) {
            $this->db->join('users u_actif', 'u_actif.username = membres.mlogin', 'inner');
            $this->db->join('user_roles_per_section urps_actif', 'urps_actif.user_id = u_actif.id', 'inner');
            $this->db->join('types_roles tr_actif', 'tr_actif.id = urps_actif.types_roles_id', 'inner');
            $this->db->where('tr_actif.nom', 'user');
            $this->db->where('urps_actif.revoked_at IS NULL');
            // Pas de filtre de section : actif dans au moins une section
        }

        $this->db->order_by('membres.mnom', 'ASC');
        $this->db->order_by('membres.mprenom', 'ASC');

        $query = $this->db->get();

        $selector = array('' => '');
        if ($query && $query->num_rows() > 0) {
            foreach ($query->result_array() as $row) {
                $mlogin = $row['mlogin'];
                $selector[$mlogin] = $this->image($mlogin);
            }
        }

        return $selector;
    }

    /**
     * Selector for the rename-user admin feature.
     * Returns all users from the `users` table regardless of section,
     * with name from the membres table when available.
     *
     * @return array [username => 'Nom Prénom (username)']
     */
    public function get_users_selector() {
        $sql = "SELECT u.username, m.mnom, m.mprenom
                FROM users u
                LEFT JOIN membres m ON m.mlogin = u.username
                ORDER BY COALESCE(m.mnom, u.username) ASC, m.mprenom ASC";
        $query = $this->db->query($sql);

        $selector = array('' => '');
        foreach ($query->result_array() as $row) {
            $username = $row['username'];
            if ($row['mnom'] !== null) {
                $label = trim($row['mnom'] . ' ' . $row['mprenom']) . ' (' . $username . ')';
            } else {
                $label = $username;
            }
            $selector[$username] = $label;
        }
        return $selector;
    }

    /**
     * Get a selector array for instructors only
     * Alias for inst_selector() for consistency with other models
     *
     * @param int $section_id Section ID (0 = current section)
     * @param bool $only_actif Only active instructors
     * @return array Selector array [mlogin => 'nom prenom']
     */
    public function get_selector_instructeurs($section_id = 0, $only_actif = true) {
        return $this->inst_selector($section_id, $only_actif);
    }

    /**
     * Crée un membre. La base lui attribue le numéro de membre suivant ;
     * un numéro fourni est ignoré.
     *
     * @param array $data Member data
     * @return mixed mlogin du membre créé, FALSE en cas d'échec
     */
    public function create($data) {
        // mnumero is AUTO_INCREMENT since migration 108 — let MySQL assign it
        // Using COUNT(*)+1 caused duplicates when members were deleted (COUNT < MAX)
        unset($data['mnumero']);
        // parent::create() renvoie le numéro généré, pas la clé du membre
        return parent::create($data) === FALSE ? FALSE : $data['mlogin'];
    }

    /**
     * Tables referencing mlogin as foreign key
     * Format: table_name => [column1, column2, ...]
     */
    const REFERENCING_TABLES = [
        // Logical references (no DB-level FK)
        'events'                       => ['emlogin'],
        'volsa'                        => ['vapilid', 'vainst'],
        'volsp'                        => ['vppilid', 'vpinst', 'pilote_remorqueur'],
        'tickets'                      => ['pilote'],
        'achats'                       => ['pilote'],
        'pompes'                       => ['ppilid'],
        'calendar'                     => ['mlogin'],
        'reservations'                 => ['pilot_member_id', 'instructor_member_id'],
        'formation_seances_theoriques' => ['membre'],
        'acceptance_items'             => ['created_by'],
        'paiements_en_ligne'           => ['membre_login'],
        'users'                        => ['username'],
        // FK CASCADE — must update manually when FK checks are disabled
        'formation_seances'            => ['pilote_id', 'instructeur_id'],
        'formation_autorisations_solo' => ['eleve_id', 'instructeur_id'],
        'formation_inscriptions'       => ['pilote_id', 'instructeur_referent_id'],
        'formation_seances_participants' => ['pilote_id'],
        'acceptance_records'           => ['user_login', 'linked_pilot_login', 'linked_by'],
        'archived_documents'           => ['pilot_login'],
        // FK RESTRICT — must update before membres.mlogin (handled via FK_CHECKS=0)
        'email_list_members'           => ['membre_id'],
        'agenda_google_liaisons'       => ['mlogin'],
    ];

    /**
     * Validate a new mlogin value
     *
     * @param string $new_mlogin New login to validate
     * @param string $old_mlogin Current login (to exclude from uniqueness check)
     * @return array ['valid' => bool, 'errors' => array of error messages]
     */
    public function validate_new_mlogin($new_mlogin, $old_mlogin) {
        $errors = [];

        // Check not empty
        if (empty($new_mlogin)) {
            $errors[] = "Le nouvel identifiant ne peut pas être vide.";
        }

        // Check format: only alphanumeric, dash, underscore
        if (!preg_match('/^[a-zA-Z0-9_-]+$/', $new_mlogin)) {
            $errors[] = "L'identifiant ne peut contenir que des lettres, chiffres, tirets et underscores.";
        }

        // Check not purely numeric
        if (is_numeric($new_mlogin)) {
            $errors[] = "L'identifiant ne peut pas être uniquement numérique.";
        }

        // Check uniqueness in membres table
        if ($new_mlogin !== $old_mlogin) {
            $count = $this->db->where('mlogin', $new_mlogin)->count_all_results('membres');
            if ($count > 0) {
                $errors[] = "Cet identifiant existe déjà dans la table membres.";
            }
        }

        // Check uniqueness in dx_auth_users table
        if ($new_mlogin !== $old_mlogin) {
            $count = $this->db->where('username', $new_mlogin)->count_all_results('users');
            if ($count > 0) {
                $errors[] = "Cet identifiant existe déjà dans la table des utilisateurs (dx_auth).";
            }
        }

        return [
            'valid' => empty($errors),
            'errors' => $errors
        ];
    }

    /**
     * Preview the impact of renaming a member login
     *
     * @param string $old_mlogin Current login
     * @param string $new_mlogin New login
     * @return array Impact details including member info, affected tables, sample records
     */
    public function preview_rename($old_mlogin, $new_mlogin) {
        $preview = [
            'old_mlogin' => $old_mlogin,
            'new_mlogin' => $new_mlogin,
            'member_info' => null,
            'dx_auth_exists' => false,
            'affected_tables' => [],
            'sample_records' => [],
            'total_records' => 0
        ];

        // Get member information
        $member = $this->get_by_id('mlogin', $old_mlogin);
        if (!$member) {
            $preview['error'] = "Membre introuvable: $old_mlogin";
            return $preview;
        }
        $preview['member_info'] = $member;

        // Check for dx_auth account
        $q = $this->db->query("SELECT COUNT(*) AS cnt FROM `users` WHERE `username` = ?", [$old_mlogin]);
        $preview['dx_auth_exists'] = ($q && (int)$q->row()->cnt > 0);

        // Count affected records in each referencing table
        foreach (self::REFERENCING_TABLES as $table => $columns) {
            if (!$this->db->table_exists($table)) continue;
            foreach ($columns as $column) {
                if (!$this->db->field_exists($column, $table)) continue;
                $q = $this->db->query(
                    "SELECT COUNT(*) AS cnt FROM `{$table}` WHERE `{$column}` = ?",
                    [$old_mlogin]
                );
                if (!$q) continue;
                $count = (int) $q->row()->cnt;
                if ($count > 0) {
                    $preview['affected_tables'][] = [
                        'table' => $table,
                        'column' => $column,
                        'count' => $count
                    ];
                    $preview['total_records'] += $count;
                }
            }
        }

        // Sample significant records (only if tables exist)
        if ($this->db->table_exists('volsp')) {
            $q = $this->db->query(
                "SELECT vpdate, vplieudeco, vplieuatt, vpmacid FROM volsp
                 WHERE vppilid = ? OR vpinst = ? OR pilote_remorqueur = ?
                 ORDER BY vpdate DESC LIMIT 3",
                [$old_mlogin, $old_mlogin, $old_mlogin]
            );
            if ($q && $q->num_rows() > 0) {
                $preview['sample_records']['vols_planeur'] = $q->result_array();
            }
        }

        if ($this->db->table_exists('volsa')) {
            $q = $this->db->query(
                "SELECT vadate, valieudeco, valieuatt FROM volsa
                 WHERE vapilid = ? OR vainst = ?
                 ORDER BY vadate DESC LIMIT 3",
                [$old_mlogin, $old_mlogin]
            );
            if ($q && $q->num_rows() > 0) {
                $preview['sample_records']['vols_avion'] = $q->result_array();
            }
        }

        if ($this->db->table_exists('tickets')) {
            $q = $this->db->query(
                "SELECT date, quantite, description FROM tickets
                 WHERE pilote = ? ORDER BY date DESC LIMIT 3",
                [$old_mlogin]
            );
            if ($q && $q->num_rows() > 0) {
                $preview['sample_records']['tickets'] = $q->result_array();
            }
        }

        return $preview;
    }

    /**
     * Execute atomic rename of member login across all referencing tables
     *
     * @param string $old_mlogin Current login
     * @param string $new_mlogin New login
     * @param string $performed_by Username of dev_user performing the operation
     * @return array ['success' => bool, 'message' => string, 'stats' => array]
     */
    public function execute_rename($old_mlogin, $new_mlogin, $performed_by) {
        $stats = [];
        $total_updated = 0;
        $reservations_ids = [];
        $this->load->model('reservations_model');

        // Start transaction
        $this->db->trans_start();

        try {
            // Disable FK checks so RESTRICT constraints don't block the rename
            // and CASCADE columns don't double-update (we handle all tables manually)
            $this->db->simple_query('SET FOREIGN_KEY_CHECKS=0');

            // Update all referencing tables FIRST (before primary key change)
            foreach (self::REFERENCING_TABLES as $table => $columns) {
                if ($table === 'membres') continue; // handled separately below
                if (!$this->db->table_exists($table)) continue;
                if ($table === 'reservations') {
                    // Single write point of the reservations table
                    foreach ($columns as $column) {
                        $count = $this->db->where($column, $old_mlogin)->count_all_results($table);
                        if ($count > 0) {
                            $stats[$table][$column] = $count;
                            $total_updated += $count;
                        }
                    }
                    $reservations_ids = $this->reservations_model->reassign_member($old_mlogin, $new_mlogin);
                    continue;
                }
                foreach ($columns as $column) {
                    if (!$this->db->field_exists($column, $table)) continue;
                    $this->db->where($column, $old_mlogin);
                    $this->db->update($table, [$column => $new_mlogin]);
                    $affected = $this->db->affected_rows();
                    if ($affected > 0) {
                        $stats[$table][$column] = $affected;
                        $total_updated += $affected;
                    }
                }
            }

            // Update primary key in membres table LAST
            $this->db->where('mlogin', $old_mlogin);
            $this->db->update('membres', ['mlogin' => $new_mlogin]);
            $membres_affected = $this->db->affected_rows();
            $stats['membres']['mlogin'] = $membres_affected;
            $total_updated += $membres_affected;

            // Re-enable FK checks
            $this->db->simple_query('SET FOREIGN_KEY_CHECKS=1');

            // Complete transaction
            $this->db->trans_complete();

            // Check transaction status
            if ($this->db->trans_status() === FALSE) {
                // Transaction failed, rollback occurred
                log_message('error', "RENAME_MEMBER: Transaction failed for {$old_mlogin} -> {$new_mlogin}");
                
                return [
                    'success' => false,
                    'message' => "Erreur lors du renommage : la transaction a échoué. Aucune modification n'a été appliquée.",
                    'stats' => []
                ];
            }

            // Transaction successful - notify the reservations that changed
            $this->reservations_model->notify_reassigned($reservations_ids, $performed_by);

            // Transaction successful - log the operation
            $log_data = [
                'user' => $performed_by,
                'old_mlogin' => $old_mlogin,
                'new_mlogin' => $new_mlogin,
                'tables_updated' => $stats,
                'total_records' => $total_updated,
                'timestamp' => date('Y-m-d H:i:s')
            ];
            
            log_message('info', 'RENAME_MEMBER: ' . json_encode($log_data));

            return [
                'success' => true,
                'message' => "Renommage réussi : $total_updated enregistrements mis à jour.",
                'stats' => $stats,
                'total_updated' => $total_updated
            ];

        } catch (Exception $e) {
            // Exception caught - ensure transaction is rolled back
            if ($this->db->trans_status() !== FALSE) {
                $this->db->trans_rollback();
            }
            
            log_message('error', "RENAME_MEMBER: Exception during rename {$old_mlogin} -> {$new_mlogin}: " . $e->getMessage());
            
            return [
                'success' => false,
                'message' => "Erreur lors du renommage : " . $e->getMessage(),
                'stats' => []
            ];
        }
    }

    /**
     * Fichier d'une photo de membre. La base n'enregistre que le nom du
     * fichier, rangé dans photos/ (ou à la racine des fichiers déposés pour
     * les photos les plus anciennes).
     *
     * @param string|null $photo valeur de membres.photo
     * @return string|null chemin absolu vérifié, null si absent
     */
    public static function photo_path($photo) {
        $name = basename((string) $photo);
        if ($name === '' || $name === '.' || $name === '..') {
            return null;
        }
        $path = gvv_file_path('uploads', 'photos/' . $name);
        return $path !== null ? $path : gvv_file_path('uploads', $name);
    }
}


/* End of file membres_model.php */
/* Location: ./application/models/membres_model.php */