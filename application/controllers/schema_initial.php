<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

/**
 * Génération du schéma initial (install/gvv_init.sql) à partir des
 * migrations : ligne de commande seulement, par bin/gvv_schema_initial.php
 * (voir ce script pour les options). Refusé depuis le web.
 */
class Schema_initial extends CI_Controller {

    function __construct() {
        parent::__construct();
        if (!$this->input->is_cli_request()) {
            show_404();
        }
    }

    public function index() {
        $this->generer();
    }

    public function generer() {
        $o = isset($GLOBALS['gvv_schema_initial']) && is_array($GLOBALS['gvv_schema_initial'])
            ? $GLOBALS['gvv_schema_initial'] : array();
        $defaut = FCPATH . 'install/gvv_init.sql';
        $source = isset($o['source']) ? $o['source'] : $defaut;
        $destination = isset($o['destination']) ? $o['destination'] : $source;
        // Fichier du poste, commun à tous les clubs d'une installation
        require_once APPPATH . 'libraries/Contexte_club.php';
        $parametres = isset($o['parametres']) ? $o['parametres']
            : Contexte_club::fichier_configuration_commun('schema_db');
        $migrations = isset($o['migrations']) ? $o['migrations'] : null;
        if (isset($o['niveau'])) {
            $niveau = (int) $o['niveau'];
        } else {
            $this->config->load('migration');
            $niveau = (int) $this->config->item('migration_version');
        }

        try {
            $this->load->library('Generateur_schema');
            $p = Generateur_schema::lire_parametres($parametres);
            echo "Base de travail {$p['database']} : chargement de $source, migrations jusqu'au niveau {$niveau}…\n";
            $r = $this->generateur_schema->generer($source, $destination, $p, $niveau, $migrations);
        } catch (Throwable $e) {
            fwrite(STDERR, "Échec : " . $e->getMessage() . "\n");
            fwrite(STDERR, "$destination n'a pas été modifié.\n");
            exit(1);
        }
        echo "Niveau {$r['depart']} → {$r['arrivee']}, {$r['tables']} tables.\n";
        if (!$r['modifie']) {
            echo "$destination inchangé.\n";
        } elseif (realpath($destination) === realpath($defaut)) {
            echo "$destination mis à jour : à committer avec la migration.\n";
        } else {
            echo "$destination écrit.\n";
        }
        exit(0);
    }
}
