<?php
/**
 * Configuration model - manages application settings with multi-language and multi-club support.
 */
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

$CI = &get_instance();
$CI->load->model('common_model');

class Configuration_model extends Common_Model {
    public $table = 'configuration';
    protected $primary_key = 'id';

    /**
     * Returns configuration records for table display
     *
     * @param int $nb Maximum records (default 1000)
     * @param int $debut Starting offset (default 0)
     * @return object Database result
     */
    public function select_page($nb = 1000, $debut = 0) {
        $select = $this->select_columns('id, cle, valeur, file, lang, categorie, club, description');
        $this->gvvmetadata->store_table("vue_configuration", $select);
        return $select;
    }

    /**
     * Returns human-readable identifier for configuration record
     *
     * @param string|int $key Configuration ID
     * @return string Format: "key description"
     */
    public function image($key) {
        if ($key == "")
            return "";
        $vals = $this->get_by_id('id', $key);
        if (is_array($vals) && array_key_exists('cle', $vals) && array_key_exists('valeur', $vals)) {
            $description = array_key_exists('description', $vals) ? $vals['description'] : '';
            return $vals['cle'] . " " . $description;
        } else {
            return "configuration inconnue $key";
        }
    }

    /**
     * Réglage qui s'applique, du plus précis au plus général : section et
     * langue, section, langue, puis valeur générale. Les valeurs d'une autre
     * section ou d'une autre langue sont ignorées, sauf s'il n'existe qu'une
     * seule valeur pour la clé.
     *
     * @param string $key Configuration key
     * @param string|null $lang Language code (null = current language)
     * @return object|null
     */
    private function find_row($key, $lang) {
        if ($lang === null) {
            $lang = $this->config->item('language');
        }
        $section = $this->section();
        $club = $section ? (int) $section['id'] : 0;

        $rows = $this->db->where('cle', $key)
            ->get($this->table)->result();
        if (count($rows) === 1) {
            return $rows[0];
        }

        $found = null;
        $best = -1;
        foreach ($rows as $row) {
            if (($row->club && (int) $row->club !== $club)
                    || ($row->lang && $row->lang !== $lang)) {
                continue;
            }
            $rank = ($row->club ? 2 : 0) + ($row->lang ? 1 : 0);
            if ($rank > $best) {
                $found = $row;
                $best = $rank;
            }
        }
        return $found;
    }

    /**
     * Retrieves configuration value
     * Priority: club+lang > club > lang > global (see find_row)
     *
     * @param string $key Configuration key
     * @param string|null $lang Language code (null = current language)
     * @return mixed Configuration value or null
     */
    public function get_param($key, $lang = null) {
        $row = $this->find_row($key, $lang);
        return $row ? $row->valeur : null;
    }

    /**
     * Retrieves configuration file path
     * Priority: club+lang > club > lang > global (see find_row)
     *
     * @param string $key Configuration key
     * @param string|null $lang Language code (null = current language)
     * @return string|null chemin absolu vérifié du fichier, ou null s'il n'y
     *         en a pas ou s'il est absent du disque
     */
    public function get_file($key, $lang = null) {
        $row = $this->find_row($key, $lang);
        // Référence relative aux fichiers déposés (ou forme historique)
        return $row && !empty($row->file)
            ? gvv_file_path('uploads', $row->file) : null;
    }
}

/* End of file */
