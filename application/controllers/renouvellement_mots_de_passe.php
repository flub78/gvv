<?php
if (!defined('BASEPATH')) exit('No direct script access allowed');

/**
 * Renouvellement des mots de passe : un administrateur du club exige que des
 * utilisateurs changent le leur.
 *
 *   index    choix des utilisateurs ou des rôles, demandes en attente
 *   verifier récapitulatif avant validation, où décocher des comptes
 *   demander enregistrement, et e-mails si demandé
 *   annuler  annulation de demandes en attente
 */
class Renouvellement_mots_de_passe extends MY_Controller {

    protected $post_only_methods = array('verifier', 'demander', 'annuler');

    /** @var Renouvellement_mot_de_passe */
    private $renouvellement;

    function __construct()
    {
        parent::__construct();
        $this->dx_auth->check_login();
        $this->require_roles(array('club-admin'));

        $this->lang->load('gvv');
        $this->lang->load('admin');
        $this->lang->load('renouvellement_mdp');
        $this->renouvellement = new Renouvellement_mot_de_passe();
        if (!$this->renouvellement->disponible()) {
            redirect('migration');
        }
        $this->load->vars(array('nav_back_url' => 'backend/users',
            'nav_back_label' => $this->lang->line('gvv_admin_menu_users')));
    }

    /** Aussi appelé en POST par « Modifier la sélection » */
    function index()
    {
        $this->afficher_choix($this->saisie());
    }

    function verifier()
    {
        $saisie = $this->saisie();
        $comptes = $this->comptes($saisie);
        $erreur = $this->erreur($saisie, $comptes);
        if ($erreur !== null) {
            $this->afficher_choix($saisie, $erreur);
            return;
        }
        $this->afficher_verification($saisie, $comptes, $comptes);
    }

    function demander()
    {
        $saisie = $this->saisie();
        // Exactement les comptes cochés, sans relire les rôles
        $comptes = $this->renouvellement->comptes(
            $this->entiers('comptes'), array());
        // Un compte exclu entre-temps, ou un formulaire que PHP a tronqué
        // (max_input_vars), ne doit pas réduire la demande sans le dire
        $nombre = (int) $this->input->post('nombre');
        $selection = $this->comptes($saisie);
        $erreur = $this->erreur($saisie, $selection);
        if ($erreur === null && (!$nombre || count($comptes) !== $nombre)) {
            $this->afficher_verification($saisie, $selection, $comptes, $nombre
                ? sprintf($this->lang->line('rmdp_ecart'), $nombre, count($comptes))
                : $this->lang->line('rmdp_aucun_coche'));
            return;
        }
        if ($erreur === null && !$this->renouvellement->demander(
            array_column($comptes, 'id'), $saisie['motif'],
            $this->dx_auth->get_username())) {
            $erreur = $this->lang->line('rmdp_echec');
        }
        if ($erreur !== null) {
            $this->afficher_choix($saisie, $erreur);
            return;
        }
        gvv_info('Changement de mot de passe exigé par '
            . $this->dx_auth->get_username() . ' : '
            . implode(', ', array_column($comptes, 'username')));
        $message = sprintf($this->lang->line('rmdp_fait'), count($comptes));
        if ($saisie['prevenir']) {
            $message .= "\n" . $this->prevenir($comptes, $saisie['motif']);
        }
        $this->session->set_flashdata('success', $message);
        redirect('renouvellement_mots_de_passe');
    }

    function annuler()
    {
        $nombre = $this->renouvellement->annuler($this->entiers('demandes'),
            $this->dx_auth->get_username());
        if ($nombre > 0) {
            gvv_info("Demandes de changement de mot de passe annulées par "
                . $this->dx_auth->get_username() . " : $nombre");
            $this->session->set_flashdata('success',
                sprintf($this->lang->line('rmdp_annule'), $nombre));
        } else {
            $this->session->set_flashdata('error',
                $this->lang->line('rmdp_annuler_aucune'));
        }
        redirect('renouvellement_mots_de_passe');
    }

    private function saisie()
    {
        return array(
            'utilisateurs' => $this->entiers('utilisateurs'),
            'roles' => $this->entiers('roles'),
            'ancien_format' => (bool) $this->input->post('ancien_format'),
            'motif' => trim((string) $this->input->post('motif')),
            'prevenir' => (bool) $this->input->post('prevenir'),
        );
    }

    /** @return int[] */
    private function entiers($champ)
    {
        $valeurs = $this->input->post($champ);
        return is_array($valeurs)
            ? array_values(array_filter(array_map('intval', $valeurs)))
            : array();
    }

    private function comptes(array $saisie)
    {
        return $this->renouvellement->comptes($saisie['utilisateurs'],
            $saisie['roles'], $saisie['ancien_format']);
    }

    /** @return string|null raison pour laquelle rien n'est demandé */
    private function erreur(array $saisie, array $comptes)
    {
        $max = Renouvellement_mot_de_passe::MOTIF_MAX;
        if (mb_strlen($saisie['motif'], 'UTF-8') > $max) {
            return sprintf($this->lang->line('rmdp_motif_long'), $max);
        }
        if (!$comptes) {
            $vide = !$saisie['utilisateurs'] && !$saisie['roles']
                && !$saisie['ancien_format'];
            return $this->lang->line($vide ? 'rmdp_aucun' : 'rmdp_personne');
        }
        return null;
    }

    /** @param array[] $coches ceux des comptes qui sont cochés */
    private function afficher_verification(array $saisie, array $comptes,
        array $coches, $erreur = null)
    {
        load_last_view('renouvellement_mots_de_passe/verification', array(
            'saisie' => $saisie,
            'comptes' => $comptes,
            'coches' => array_intersect(array_column($comptes, 'id'),
                array_column($coches, 'id')),
            'erreur' => $erreur,
            'utilisateur' => (int) $this->dx_auth->get_user_id(),
        ));
    }

    private function afficher_choix(array $saisie, $erreur = null)
    {
        load_last_view('renouvellement_mots_de_passe/choix', array(
            'saisie' => $saisie,
            'erreur' => $erreur,
            'roles' => $this->renouvellement->roles(),
            'comptes' => $this->renouvellement->tous_les_comptes(),
            'demandes' => $this->renouvellement->en_attente(),
        ));
    }

    /** @return string bilan des envois */
    private function prevenir(array $comptes, $motif)
    {
        $r = $this->renouvellement->prevenir($comptes, $motif,
            $this->lang->language);
        $bilan = sprintf($this->lang->line('rmdp_envois'), $r['envoyes']);
        return $r['echecs'] ? $bilan . "\n" . sprintf(
            $this->lang->line('rmdp_echecs'), count($r['echecs']),
            implode(', ', $r['echecs'])) : $bilan;
    }
}

/* End of file renouvellement_mots_de_passe.php */
