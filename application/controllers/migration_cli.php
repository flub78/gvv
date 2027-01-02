<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

/**
 * Migration de la base du club en ligne de commande, par bin/gvv_migrer.php
 * (voir ce script pour les options). Refusé depuis le web.
 *
 * Sert quand la page de migration ne convient pas : base très ancienne dont
 * la migration dépasse la durée d'une requête web, serveur sans navigateur.
 */
class Migration_cli extends CI_Controller {

    function __construct() {
        parent::__construct();
        if (!$this->input->is_cli_request()) {
            show_404();
        }
    }

    public function index() {
        $this->migrer();
    }

    public function migrer() {
        $o = isset($GLOBALS['gvv_migrer']) && is_array($GLOBALS['gvv_migrer'])
            ? $GLOBALS['gvv_migrer'] : array();
        $this->config->load('migration');
        $niveau = isset($o['niveau'])
            ? (int) $o['niveau']
            : (int) $this->config->item('migration_version');

        $this->load->library('migration');
        $depart = (int) $this->migration->get_version();
        if ($depart === $niveau) {
            echo "Base {$this->db->database} déjà au niveau $niveau.\n";
            exit(0);
        }

        $this->load->library('migration_prealables');
        $doublons = $this->migration_prealables->doublons_email($depart,
            $niveau);
        if (!empty($doublons)) {
            fwrite(STDERR, "Migration non lancée : adresses email partagées"
                . " par plusieurs fiches, refusées à partir du niveau "
                . Migration_prealables::NIVEAU_EMAIL_UNIQUE . ".\n");
            foreach ($doublons as $groupe) {
                $logins = array_column($groupe['fiches'], 'mlogin');
                fwrite(STDERR, "  {$groupe['email']} : "
                    . implode(', ', $logins) . "\n");
            }
            fwrite(STDERR, "Choisissez la fiche qui garde chaque adresse sur"
                . " la page de migration du club, puis relancez.\n");
            exit(1);
        }

        echo "Base {$this->db->database} : migration du niveau $depart"
            . " au niveau {$niveau}…\n";
        try {
            if ($this->migration->version($niveau) === FALSE) {
                throw new Exception($this->migration->error_string());
            }
        } catch (Throwable $e) {
            fwrite(STDERR, "Échec : " . $e->getMessage() . "\n");
            fwrite(STDERR, "Niveau atteint : "
                . (int) $this->migration->get_version() . ".\n");
            exit(1);
        }
        $atteint = (int) $this->migration->get_version();
        if ($atteint !== $niveau) {
            fwrite(STDERR, "Niveau $niveau visé, niveau $atteint atteint.\n");
            exit(1);
        }
        echo "Base au niveau $atteint.\n";
        exit(0);
    }
}
