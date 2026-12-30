<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

/**
 * Types de vol, avion et planeur.
 *
 * Le numéro d'un type est enregistré dans les vols et ne change jamais. Les
 * numéros de SYSTEME ont un sens pour GVV (droits de saisie, statistiques,
 * modules de facturation historiques, voir config/constants.php) : ces types
 * peuvent être renommés, mais pas supprimés.
 *
 * Chargé sur toutes les pages, avant les métadonnées : ce modèle ne dérive
 * donc pas de Common_Model, qui les charge.
 */
class Types_vol_model extends CI_Model {
    public $table = 'types_vol';

    /** Table et colonne des vols de chaque domaine */
    const VOLS = array(
        'avion' => array('volsa', 'vacategorie'),
        'planeur' => array('volsp', 'vpcategorie'),
    );

    const SYSTEME = array(
        'avion' => array(STANDARD, VI, VE, REM, 4, PO, BIA, CONVOYAGE,
            REMISE_EN_VOL, STANDARDISATION, VOL_SOLO_SUPERVISE, VOL_DC),
        'planeur' => array(STANDARD, VI, VE, CONCOURS, VP_PO, VP_BIA),
    );

    /** Plus grand numéro que les colonnes des vols acceptent */
    const NUMERO_MAX = 127;

    public function __construct() {
        parent::__construct();
        $this->publier();
    }

    /** @return array le type, vide s'il n'existe pas */
    public function lire($id) {
        return $this->db->where('id', $id)->get($this->table)->row_array();
    }

    /** @return array types du domaine, par numéro */
    public function lister($domaine) {
        return $this->db->where('domaine', $domaine)->order_by('numero')
            ->get($this->table)->result_array();
    }

    /** @return array numéro => nom, inactifs compris */
    public function noms($domaine) {
        return array_column($this->lister($domaine), 'nom', 'numero');
    }

    /** @return array numéro => nom des types proposés à la saisie */
    public function actifs($domaine) {
        return array_column(array_filter($this->lister($domaine),
            function ($type) {
                return $type['actif'];
            }), 'nom', 'numero');
    }

    /**
     * Met les types à la place des listes de config/program.php, lues par
     * les écrans de vols. Sans la table (mise à jour pas encore faite), les
     * listes du fichier restent en place. Celles-ci sont gardées sous un
     * autre nom, pour la reprise faite par la migration 204.
     */
    private function publier() {
        // Pas table_exists() : la liste des tables qu'il garde en mémoire
        // tromperait les migrations lancées dans la même requête
        if (!$this->db->query("SHOW TABLES LIKE 'types_vol'")->num_rows()) {
            return;
        }
        $lus = $this->db->order_by('numero')->get($this->table);
        $listes = array();
        foreach ($lus->result_array() as $type) {
            $liste = 'categories_vol_' . $type['domaine'];
            $listes[$liste][$type['numero']] = $type['nom'];
            $listes[$liste . '_short'][$type['numero']] = $type['abrege'];
        }
        foreach ($listes as $liste => $types) {
            $this->config->set_item($liste . '_fichier',
                $this->config->item($liste));
            $this->config->set_item($liste, $types);
        }
    }

    public function est_systeme($type) {
        return in_array((int) $type['numero'],
            self::SYSTEME[$type['domaine']], TRUE);
    }

    /** @return int identifiant, avec le premier numéro jamais utilisé */
    public function creer($domaine, $valeurs) {
        list($table, $colonne) = self::VOLS[$domaine];
        $max = $this->db->query("SELECT GREATEST(
                (SELECT COALESCE(MAX(numero), 0) FROM types_vol
                    WHERE domaine = ?),
                (SELECT COALESCE(MAX(`$colonne`), 0) FROM `$table`)) AS n",
            array($domaine))->row_array();
        // Les numéros du système restent réservés, même absents
        $numero = max((int) $max['n'], max(self::SYSTEME[$domaine])) + 1;
        if ($numero > self::NUMERO_MAX) {
            throw new RuntimeException("Plus de numéro de type $domaine");
        }
        $this->exiger($this->db->insert($this->table, $valeurs + array(
            'domaine' => $domaine, 'numero' => $numero,
            'created_at' => date('Y-m-d H:i:s'),
            'created_by' => $this->utilisateur())));
        return (int) $this->db->insert_id();
    }

    public function modifier($id, $valeurs) {
        $this->exiger($this->db->where('id', $id)->update($this->table,
            $valeurs + array('updated_at' => date('Y-m-d H:i:s'),
                'updated_by' => $this->utilisateur())));
    }

    public function supprimer($id) {
        $this->exiger($this->db->delete($this->table, array('id' => $id)));
    }

    /** Un échec de la base ne doit pas passer pour une réussite */
    private function exiger($resultat) {
        if (!$resultat) {
            throw new RuntimeException("{$this->table} : "
                . $this->db->_error_message());
        }
    }

    public function nom_pris($domaine, $nom, $sauf_id = 0) {
        return $this->db->where('domaine', $domaine)->where('nom', $nom)
            ->where('id !=', $sauf_id)
            ->count_all_results($this->table) > 0;
    }

    private function utilisateur() {
        $CI = &get_instance();
        return isset($CI->dx_auth) ? $CI->dx_auth->get_username() : NULL;
    }

    /**
     * Où un type est utilisé (EF14)
     *
     * @return array vols (nombre) et versions de grilles (numéros)
     */
    public function utilisations($type) {
        list($table, $colonne) = self::VOLS[$type['domaine']];
        $versions = $this->db->distinct()->select('c.version')
            ->from('facturation_configs c')
            ->join('facturation_lignes l', 'l.config_id = c.id')
            ->join('facturation_criteres k', 'k.ligne_id = l.id')
            ->where('c.domaine', $type['domaine'])
            ->where('k.critere', 'type_vol')
            ->where('k.valeur', (string) $type['numero'])
            ->order_by('c.version')->get()->result_array();
        return array(
            'vols' => $this->db->where($colonne, $type['numero'])
                ->count_all_results($table),
            'versions' => array_column($versions, 'version'),
        );
    }
}
