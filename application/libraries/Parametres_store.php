<?php if (!defined('BASEPATH')) exit('No direct script access allowed');
/**
 * Parametres_store
 *
 * Accès aux paramètres déclarés dans config/parametres_registry.php :
 * droits selon le profil, lecture de la valeur en vigueur, validation et écriture
 * dans le bon support (table configuration ou fichier de configuration).
 * L'utilisateur de la page Configuration n'a pas à savoir où un paramètre est stocké.
 *
 * @see doc/prds/configuration_unifiee_prd.md
 * @see doc/design_notes/configuration_unifiee_design.md
 */
class Parametres_store {

    /** Rang des profils : un profil a les droits de ceux de rang inférieur. */
    const RANKS = array('ca' => 1, 'club-admin' => 2, 'dev' => 3);

    /** Langues proposées pour les paramètres saisis par langue. */
    const LANGUAGES = array('french', 'english', 'dutch');

    /** Langue de repli quand une valeur n'existe pas dans la langue demandée. */
    const FALLBACK_LANGUAGE = 'french';

    protected $CI;
    protected $registry;
    protected $tabs;

    /** Rang forcé (tests) ; NULL = calculé d'après l'utilisateur connecté. */
    protected $forced_rank = NULL;

    /** Rang calculé, mémorisé pour la durée de la requête. */
    protected $cached_rank = NULL;

    /** Valeurs lues (clé|langue => résultat de get()), vidé à chaque écriture. */
    protected $values = array();

    /** Contenu des fichiers de configuration lus, vidé à chaque écriture. */
    protected $files = array();

    public function __construct($params = array()) {
        $this->CI = &get_instance();
        $this->CI->config->load('parametres_registry', TRUE);
        $this->registry = isset($params['registry'])
            ? $params['registry'] : $this->CI->config->item('parametres_registry', 'parametres_registry');
        $this->tabs = isset($params['tabs'])
            ? $params['tabs'] : $this->CI->config->item('parametres_tabs', 'parametres_registry');
        $this->CI->load->library('Config_file_writer');
        $this->CI->load->model('parametres_history_model');
    }

    // ------------------------------------------------------------------
    // Registre
    // ------------------------------------------------------------------

    public function registry() {
        return $this->registry;
    }

    public function tabs() {
        return $this->tabs;
    }

    public function definition($key) {
        return isset($this->registry[$key]) ? $this->registry[$key] : NULL;
    }

    /** Clés des paramètres d'un onglet, dans l'ordre du registre. */
    public function tab_keys($tab) {
        $keys = array();
        foreach ($this->registry as $key => $def) {
            if ($def['tab'] === $tab) {
                $keys[] = $key;
            }
        }
        return $keys;
    }

    // ------------------------------------------------------------------
    // Profils et droits
    // ------------------------------------------------------------------

    /** Force le rang de l'utilisateur (tests). NULL rétablit le calcul normal. */
    public function set_rank($rank) {
        $this->forced_rank = $rank;
    }

    /**
     * Rang de l'utilisateur connecté : 0 (aucun accès), 1 (CA), 2 (club-admin), 3 (dev_user).
     * Les profils se cumulent : on retient le plus élevé.
     */
    public function user_rank() {
        if ($this->forced_rank !== NULL) {
            return $this->forced_rank;
        }
        if ($this->cached_rank === NULL) {
            $this->cached_rank = $this->_compute_rank();
        }
        return $this->cached_rank;
    }

    /**
     * Calcul du rang (requêtes d'autorisation) ; fait une seule fois par requête.
     */
    private function _compute_rank() {
        if (!$this->CI->dx_auth->is_logged_in()) {
            return 0;
        }
        if (is_dev_user()) {
            return self::RANKS['dev'];
        }
        if (has_global_role('club-admin')) {
            return self::RANKS['club-admin'];
        }
        if (has_global_role('ca')) {
            return self::RANKS['ca'];
        }
        return 0;
    }

    private function _rank_of($profile) {
        return isset(self::RANKS[$profile]) ? self::RANKS[$profile] : PHP_INT_MAX;
    }

    public function can_read($key) {
        $def = $this->definition($key);
        return $def !== NULL && $this->user_rank() >= $this->_rank_of($def['read']);
    }

    public function can_write($key) {
        $def = $this->definition($key);
        return $def !== NULL && $this->user_rank() >= $this->_rank_of($def['write']);
    }

    /** Onglets dont l'utilisateur peut lire au moins un paramètre, dans l'ordre déclaré. */
    public function visible_tabs() {
        $visible = array();
        foreach ($this->tabs as $tab => $info) {
            if ($this->links($tab)) {
                $visible[$tab] = $info;
                continue;
            }
            foreach ($this->tab_keys($tab) as $key) {
                if ($this->can_read($key)) {
                    $visible[$tab] = $info;
                    break;
                }
            }
        }
        return $visible;
    }

    /**
     * Liens d'un onglet vers les écrans spécialisés, accessibles à l'utilisateur :
     * profil suffisant et, si le lien en dépend, module actif.
     *
     * @return array liens du registre (url, icon, label, help, read, module)
     */
    public function links($tab) {
        if (empty($this->tabs[$tab]['links'])) {
            return array();
        }
        $links = array();
        foreach ($this->tabs[$tab]['links'] as $link) {
            if ($this->user_rank() < $this->_rank_of($link['read'])) {
                continue;
            }
            if (!empty($link['module']) && !$this->CI->config->item($link['module'])) {
                continue;
            }
            $links[] = $link;
        }
        return $links;
    }

    /**
     * Choix proposés pour un paramètre de type select : liste fixe (options) ou
     * calculée (options_source : modules de facturation, comptes de recettes,
     * produits).
     *
     * @return array valeur => libellé
     */
    public function options($key) {
        $def = $this->definition($key);
        if (!$def) {
            return array();
        }
        if (isset($def['options'])) {
            return $def['options'];
        }
        if (empty($def['options_source'])) {
            return array();
        }
        switch ($def['options_source']) {
            case 'facturation':
                $options = array();
                foreach (glob(APPPATH . 'libraries/Facturation_*.php') ?: array() as $file) {
                    $name = strtolower(substr(basename($file, '.php'), strlen('Facturation_')));
                    $options[$name] = $name;
                }
                return $options;
            case 'comptes_recettes':
                $this->CI->load->model('comptes_model');
                return $this->CI->comptes_model->selector_with_null(array('codec >=' => '700', 'codec <' => '800'), FALSE);
            case 'produits':
                $this->CI->load->model('produits_model');
                return array('' => '') + $this->CI->produits_model->selector();
        }
        return array();
    }

    public function can_write_tab($tab) {
        foreach ($this->tab_keys($tab) as $key) {
            if ($this->can_write($key)) {
                return TRUE;
            }
        }
        return FALSE;
    }

    // ------------------------------------------------------------------
    // Lecture
    // ------------------------------------------------------------------

    /**
     * Valeur en vigueur d'un paramètre.
     *
     * @param string      $key
     * @param string|null $lang langue, pour un paramètre saisi par langue
     * @return array value, is_default (rien n'est défini), updated_at, updated_by
     */
    public function get($key, $lang = NULL) {
        $cache_key = $key . '|' . $lang;
        if (!array_key_exists($cache_key, $this->values)) {
            $this->values[$cache_key] = $this->_read($key, $lang);
        }
        return $this->values[$cache_key];
    }

    /**
     * Lecture effective d'une valeur (voir get()).
     */
    private function _read($key, $lang) {
        $def = $this->definition($key);
        $default = ($def && isset($def['default'])) ? $def['default'] : '';
        $result = array('value' => $default, 'is_default' => TRUE, 'updated_at' => NULL, 'updated_by' => NULL);
        if (!$def) {
            return $result;
        }

        if (strpos($def['store'], 'info:') === 0) {
            $value = $this->_info(substr($def['store'], strlen('info:')));
            return array('value' => $value, 'is_default' => FALSE, 'updated_at' => NULL, 'updated_by' => NULL);
        }

        if ($def['store'] === 'db') {
            $row = $this->_db_row($key, empty($def['per_lang']) ? NULL : $lang);
            if ($row) {
                $result = array(
                    'value'      => (string) $row['valeur'],
                    'is_default' => FALSE,
                    'updated_at' => isset($row['updated_at']) ? $row['updated_at'] : NULL,
                    'updated_by' => isset($row['updated_by']) ? $row['updated_by'] : NULL,
                );
            }
            return $result;
        }

        // Fichier commun, puis celui du club en hébergement commun : la
        // dernière valeur trouvée l'emporte.
        $value = NULL;
        require_once APPPATH . 'libraries/Contexte_club.php';
        $nom = basename(substr($def['store'], strlen('file:')));
        $propre_au_club = in_array($key, Contexte_club::actuel()->reglages_propres_au_club($nom), TRUE);
        foreach ($this->_file_paths_read($def['store']) as $file) {
            // Réglage propre au club : jamais la valeur du fichier commun
            if ($propre_au_club && realpath($file) === realpath(Contexte_club::fichier_configuration_commun($nom))) {
                continue;
            }
            if (!array_key_exists($file, $this->files)) {
                $this->files[$file] = is_file($file) ? file_get_contents($file) : NULL;
            }
            $read = ($this->files[$file] === NULL) ? NULL
                : $this->CI->config_file_writer->read_content($this->files[$file], $key, NULL);
            if ($read !== NULL) {
                $value = $read;
            }
        }
        if ($value !== NULL) {
            $result['value'] = $value;
            $result['is_default'] = FALSE;
        }
        return $result;
    }

    /**
     * Valeur pour une langue, avec repli sur la langue par défaut.
     * Rend une chaîne vide si rien n'est défini.
     */
    public function get_with_fallback($key, $lang) {
        $res = $this->get($key, $lang);
        if ($res['is_default'] && $lang !== self::FALLBACK_LANGUAGE) {
            $res = $this->get($key, self::FALLBACK_LANGUAGE);
        }
        return $res;
    }

    /**
     * État d'un onglet : 'incomplete' si un paramètre obligatoire manque,
     * 'optional' si rien n'y est défini, 'complete' sinon.
     */
    public function tab_status($tab) {
        if (!$this->tab_keys($tab)) {
            return 'none';  // onglet de liens seulement : pas d'état
        }
        $any_defined = FALSE;
        foreach ($this->tab_keys($tab) as $key) {
            $def = $this->definition($key);
            if ($def['write'] === 'none') {
                continue;  // affiché seulement, sans incidence sur l'état
            }
            $langs = empty($def['per_lang']) ? array(NULL) : self::LANGUAGES;
            $defined = FALSE;
            foreach ($langs as $lang) {
                $res = $this->get($key, $lang);
                if (!$res['is_default'] && $res['value'] !== '') {
                    $defined = TRUE;
                    break;
                }
            }
            if (!$defined && $this->is_missing($key)) {
                return 'incomplete';
            }
            $any_defined = $any_defined || $defined;
        }
        return $any_defined ? 'complete' : 'optional';
    }

    /**
     * TRUE si le paramètre est obligatoire : toujours (required), ou parce que
     * d'autres paramètres ont la valeur indiquée (required_if).
     */
    public function is_required($key) {
        $def = $this->definition($key);
        if (!$def) {
            return FALSE;
        }
        if (!empty($def['required'])) {
            return TRUE;
        }
        if (empty($def['required_if'])) {
            return FALSE;
        }
        foreach ($def['required_if'] as $other => $expected) {
            if ((string) $this->get($other)['value'] !== (string) $expected) {
                return FALSE;
            }
        }
        return TRUE;
    }

    /**
     * TRUE si le paramètre est obligatoire et vide.
     */
    public function is_missing($key) {
        $def = $this->definition($key);
        if (!$def || !$this->is_required($key)) {
            return FALSE;
        }
        $langs = empty($def['per_lang']) ? array(NULL) : self::LANGUAGES;
        foreach ($langs as $lang) {
            $value = $this->get($key, $lang)['value'];
            if ($value !== '' && $value !== NULL && $value !== FALSE) {
                return FALSE;
            }
        }
        return TRUE;
    }

    /**
     * Onglets à compléter pour un module actif dont des paramètres manquent
     * (EX-ENR-06). Rend un tableau vide si le module est inactif ou complet.
     *
     * @return array onglet => liste des clés manquantes
     */
    public function missing_requirements($key) {
        $def = $this->definition($key);
        if (!$def || empty($def['requires']) || !$this->get($key)['value']) {
            return array();
        }
        $missing = array();
        foreach ($def['requires'] as $required) {
            $rdef = $this->definition($required);
            if ($rdef && $this->is_missing($required)) {
                $missing[$rdef['tab']][] = $required;
            }
        }
        return $missing;
    }

    // ------------------------------------------------------------------
    // Écriture
    // ------------------------------------------------------------------

    /**
     * Valide et enregistre un paramètre.
     *
     * Pour un paramètre en base, une valeur vide supprime la valeur saisie :
     * le paramètre revient à sa valeur par défaut.
     * Pour un secret, une valeur vide conserve la valeur existante ; l'effacer
     * demande l'option 'clear' (EX-SEC-02).
     * Chaque enregistrement est tracé dans l'historique (EX-HIS-01).
     *
     * @param array $options clear (effacer un secret), action ('retour' depuis l'historique)
     * @return array status ('saved', 'unchanged', 'error'), error (clé de langue), detail
     */
    public function save($key, $value, $lang = NULL, $options = array()) {
        $def = $this->definition($key);
        if (!$def) {
            return $this->_error('parametres_err_unknown');
        }
        if (!$this->can_write($key)) {
            return $this->_error('parametres_err_forbidden');
        }
        if (!empty($def['per_lang'])) {
            if (!in_array($lang, self::LANGUAGES, TRUE)) {
                return $this->_error('parametres_err_language');
            }
        } else {
            $lang = NULL;
        }

        $value = $this->_normalize($def, $value);

        $current = $this->get($key, $lang);
        $clear = !empty($def['secret']) && !empty($options['clear']);
        if ($clear) {
            if ($current['is_default'] || $current['value'] === '') {
                return array('status' => 'unchanged', 'error' => '', 'detail' => '');
            }
            $value = '';
        } elseif (!empty($def['secret']) && $value === '') {
            return array('status' => 'unchanged', 'error' => '', 'detail' => '');
        }
        // Comparaison sur les formes normalisées : un texte enregistré ailleurs (fin de
        // ligne finale, retours chariot) n'est pas compté comme modifié s'il est renvoyé tel quel.
        $current_value = empty($def['secret']) ? $this->_normalize($def, $current['value']) : $current['value'];
        if ((string) $current_value === (string) $value && !($current['is_default'] && (string) $value !== '')) {
            return array('status' => 'unchanged', 'error' => '', 'detail' => '');
        }

        $error = $clear ? '' : $this->validate($def, $value, $key);
        if ($error !== '') {
            return $this->_error($error);
        }

        // Toute écriture peut changer d'autres lectures (obligations conditionnelles).
        $this->values = array();
        $this->files = array();
        $stored = $this->_stored_form($def, $value);
        if (strpos($def['store'], 'info:') === 0) {
            return $this->_error('parametres_err_forbidden');
        }
        if ($def['store'] === 'db') {
            if (!$this->_db_write($key, $lang, $stored)) {
                return $this->_error('parametres_err_db');
            }
        } else {
            $file = $this->_file_path_write($def['store']);
            $writer = $this->CI->config_file_writer;
            if (!$writer->create($file) || !$writer->write($file, $key, $stored)) {
                return $this->_error('parametres_err_file_' . $writer->error,
                    str_replace(FCPATH, '', $file));
            }
            $this->CI->config->set_item($key, $stored);
        }

        $action = isset($options['action']) ? $options['action'] : ($clear ? 'effacement' : 'modification');
        $this->_trace($key, $def, $lang, $current, $value, $action);
        return array('status' => 'saved', 'error' => '', 'detail' => '');
    }

    /**
     * Revient à la valeur précédant une modification de l'historique (EX-HIS-03).
     * La valeur est revalidée comme une saisie, et ce retour est lui-même tracé.
     * Un secret ne peut pas être restauré.
     *
     * @param int $history_id
     * @return array comme save()
     */
    public function restore($history_id) {
        $row = $this->CI->parametres_history_model->get_by_id($history_id);
        if (!$row) {
            return $this->_error('parametres_err_history_unknown');
        }
        $def = $this->definition($row['cle']);
        if (!$def) {
            return $this->_error('parametres_err_unknown');
        }
        if (!empty($def['secret']) || !empty($row['secret'])) {
            return $this->_error('parametres_err_restore_secret');
        }
        $value = $row['ancienne_valeur'];
        if ($value === NULL) {
            // Le paramètre n'était pas défini : retour à la valeur par défaut.
            $value = ($def['store'] === 'db') ? '' : (isset($def['default']) ? $def['default'] : '');
        }
        return $this->save($row['cle'], $value, $row['lang'], array('action' => 'retour'));
    }

    /**
     * Contrôle une valeur selon le type et les règles du paramètre.
     *
     * @return string clé de langue du message d'erreur, ou chaîne vide si la valeur est valide
     */
    public function validate($def, $value, $key = NULL) {
        $rules = isset($def['rules']) && $def['rules'] !== '' ? explode('|', $def['rules']) : array();
        if (!empty($def['required']) || ($key !== NULL && $this->is_required($key))) {
            $rules[] = 'required';
        }
        if ($def['type'] === 'select' && $key !== NULL && !array_key_exists((string) $value, $this->options($key))) {
            return 'parametres_err_option';
        }
        if ($def['type'] === 'select' && $key === NULL && isset($def['options'])
            && !array_key_exists((string) $value, $def['options'])) {
            return 'parametres_err_option';
        }
        if ($def['type'] === 'email') {
            $rules[] = 'valid_email';
        } elseif ($def['type'] === 'url') {
            $rules[] = 'valid_url';
        } elseif ($def['type'] === 'int') {
            $rules[] = 'integer';
        }

        $str = is_bool($value) ? ($value ? '1' : '') : (string) $value;
        foreach ($rules as $rule) {
            $arg = NULL;
            if (preg_match('/^(\w+)\[(.*)\]$/', $rule, $m)) {
                $rule = $m[1];
                $arg = $m[2];
            }
            switch ($rule) {
                case 'required':
                    if (trim($str) === '') return 'parametres_err_required';
                    break;
                case 'max_length':
                    if (mb_strlen($str) > (int) $arg) return 'parametres_err_max_length';
                    break;
                case 'valid_email':
                    if ($str !== '' && !filter_var($str, FILTER_VALIDATE_EMAIL)) return 'parametres_err_email';
                    break;
                case 'valid_url':
                    if ($str !== '' && !preg_match('#^https?://[^\s]+$#i', $str)) return 'parametres_err_url';
                    break;
                case 'integer':
                    if ($str !== '' && !preg_match('/^-?\d+$/', $str)) return 'parametres_err_integer';
                    break;
                case 'css_color':
                    if ($str !== '' && !preg_match('/^(#[0-9a-f]{3,8}|[a-z]{3,30})$/i', $str)) return 'parametres_err_color';
                    break;
                case 'oaci':
                    if ($str !== '' && !preg_match('/^[A-Z0-9]{4}$/', $str)) return 'parametres_err_oaci';
                    break;
                case 'contains_current_user':
                    // Ne pas se retirer soi-même un accès (PRD §8).
                    $users = array_filter(array_map('trim', explode(',', $str)));
                    $me = $this->CI->dx_auth->is_logged_in() ? $this->CI->dx_auth->get_username() : '';
                    if ($me !== '' && !in_array($me, $users, TRUE)) return 'parametres_err_self_removal';
                    break;
                case 'range':
                    list($min, $max) = array_map('intval', explode(',', $arg));
                    if ($str !== '' && (!preg_match('/^-?\d+$/', $str) || (int) $str < $min || (int) $str > $max)) {
                        return 'parametres_err_range';
                    }
                    break;
            }
        }
        return '';
    }

    // ------------------------------------------------------------------
    // Interne
    // ------------------------------------------------------------------

    /**
     * Trace une modification. Pour un secret, seules l'existence et la nature de
     * la modification sont conservées, jamais la valeur.
     */
    private function _trace($key, $def, $lang, $current, $value, $action) {
        if (!$this->CI->parametres_history_model->available()) {
            return;
        }
        $secret = !empty($def['secret']);
        $this->CI->parametres_history_model->trace(array(
            'cle'             => $key,
            'onglet'          => $def['tab'],
            'lang'            => $lang,
            'ancienne_valeur' => ($secret || $current['is_default']) ? NULL : $this->_to_text($current['value']),
            'nouvelle_valeur' => $secret ? NULL : $this->_to_text($value),
            'secret'          => $secret ? 1 : 0,
            'action'          => $action,
        ));
    }

    /**
     * Forme enregistrée d'une valeur : chaîne pour un fichier lu comme texte
     * (as_string, booléen en '1' ou ''), encodée pour un secret qui l'exige.
     */
    private function _stored_form($def, $value) {
        if (!empty($def['as_string'])) {
            $value = is_bool($value) ? ($value ? '1' : '') : (string) $value;
        }
        if ($value !== '' && isset($def['encoding']) && $def['encoding'] === 'base64') {
            $value = base64_encode((string) $value);
        }
        return $value;
    }

    /**
     * Informations d'installation affichées en lecture seule (onglet Système).
     */
    private function _info($name) {
        switch ($name) {
            case 'base_url':
                return (string) $this->CI->config->item('base_url');
            case 'database':
                $db = $this->CI->db;
                return $db->hostname . ' / ' . $db->database;
            case 'version':
                $this->CI->config->load('version', TRUE, TRUE);
                $v = $this->CI->config->item('version');
                return is_array($v) ? trim(($v['commit'] ?? '') . ' ' . ($v['commit_date'] ?? '')) : '';
            case 'migration':
                $this->CI->config->load('migration', TRUE, TRUE);
                $target = $this->CI->config->item('migration_version', 'migration');
                $query = $this->CI->db->get('migrations');
                $current = ($query && $query->num_rows() > 0) ? $query->row()->version : '?';
                return $current . ' / ' . $target;
        }
        return '';
    }

    /** Représentation texte d'une valeur pour l'historique. */
    private function _to_text($value) {
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        return (string) $value;
    }

    private function _error($error, $detail = '') {
        return array('status' => 'error', 'error' => $error, 'detail' => $detail);
    }

    private function _normalize($def, $value) {
        if ($def['type'] === 'bool') {
            return (bool) $value;
        }
        if ($def['type'] === 'int') {
            $value = trim((string) $value);
            return preg_match('/^-?\d+$/', $value) ? (int) $value : $value;
        }
        $value = (string) $value;
        // Les textes longs gardent leurs espaces internes ; fins de ligne normalisées.
        if ($def['type'] === 'markdown' || $def['type'] === 'textarea') {
            return rtrim(str_replace("\r\n", "\n", $value));
        }
        return trim($value);
    }

    /**
     * Fichiers où lire un paramètre stocké dans un fichier, dans l'ordre :
     * le fichier commun, puis celui du club en hébergement commun.
     */
    private function _file_paths_read($store) {
        require_once APPPATH . 'libraries/Contexte_club.php';
        return Contexte_club::actuel()->fichiers_configuration(basename(substr($store, strlen('file:'))));
    }

    /**
     * Fichier où écrire : celui du club en hébergement commun (EF12), le
     * fichier de application/config/ en instance.
     */
    private function _file_path_write($store) {
        require_once APPPATH . 'libraries/Contexte_club.php';
        return Contexte_club::actuel()->fichier_configuration_a_ecrire(basename(substr($store, strlen('file:'))));
    }

    private function _db_row($key, $lang) {
        $this->CI->db->from('configuration')->where('cle', $key)->where('club IS NULL', NULL, FALSE);
        if ($lang === NULL) {
            $this->CI->db->where('lang IS NULL', NULL, FALSE);
        } else {
            $this->CI->db->where('lang', $lang);
        }
        $query = $this->CI->db->order_by('id', 'ASC')->limit(1)->get();
        return ($query && $query->num_rows() > 0) ? $query->row_array() : NULL;
    }

    private function _db_write($key, $lang, $value) {
        $row = $this->_db_row($key, $lang);
        $now = date('Y-m-d H:i:s');
        $user = $this->CI->dx_auth->is_logged_in() ? $this->CI->dx_auth->get_username() : NULL;

        if ($value === '') {
            return $row ? (bool) $this->CI->db->where('id', $row['id'])->delete('configuration') : TRUE;
        }
        if ($row) {
            return (bool) $this->CI->db->where('id', $row['id'])->update('configuration', array(
                'valeur' => $value, 'updated_at' => $now, 'updated_by' => $user,
            ));
        }
        return (bool) $this->CI->db->insert('configuration', array(
            'cle' => $key, 'valeur' => $value, 'lang' => $lang, 'club' => NULL,
            'categorie' => 'parametres',
            'created_at' => $now, 'updated_at' => $now, 'created_by' => $user, 'updated_by' => $user,
        ));
    }
}

/* End of file Parametres_store.php */
